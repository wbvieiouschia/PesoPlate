<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/uploads.php';
require_once __DIR__ . '/../src/feed_view.php';
require_login();
$user = current_user();
$me = $user['id'];
$p = get_profile($me);
if (!$p || !$p['situation']) redirect('/onboarding.php');
$myName = trim((string)($p['display_name'] ?? '')) ?: (trim((string)($p['username'] ?? '')) ?: 'You');

function wants_json(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }
function reply(array $data, ?string $back = null): never {
    if (wants_json()) { header('Content-Type: application/json'); echo json_encode($data); exit; }
    redirect($back ?? '/feed.php');
}
function one(string $sql, array $args) { $s = db()->prepare($sql); $s->execute($args); return $s->fetchColumn(); }
function run(string $sql, array $args): int { $s = db()->prepare($sql); $s->execute($args); return $s->rowCount(); }

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $pid = (int)($_POST['post_id'] ?? 0);
    $back = '/feed.php' . ($pid ? '#post-' . $pid : '');

    try {
        if ($pid && $act === 'like') {
            $on = run('DELETE FROM post_likes WHERE post_id=? AND user_id=?', [$pid, $me]) === 0;
            if ($on) run('INSERT INTO post_likes (post_id, user_id) VALUES (?,?) ON CONFLICT DO NOTHING', [$pid, $me]);
            reply(['ok' => true, 'on' => $on, 'likes' => (int)one('SELECT likes_count + (SELECT COUNT(*) FROM post_likes WHERE post_id=?) FROM community_posts WHERE id=?', [$pid, $pid])], $back);
        } elseif ($pid && $act === 'save') {
            $on = run('DELETE FROM post_saves WHERE post_id=? AND user_id=?', [$pid, $me]) === 0;
            if ($on) run('INSERT INTO post_saves (post_id, user_id) VALUES (?,?) ON CONFLICT DO NOTHING', [$pid, $me]);
            reply(['ok' => true, 'on' => $on], $back);
        } elseif ($pid && $act === 'made') {
            $on = run('DELETE FROM post_made WHERE post_id=? AND user_id=?', [$pid, $me]) === 0;
            if ($on && run('INSERT INTO post_made (post_id, user_id) VALUES (?,?) ON CONFLICT DO NOTHING', [$pid, $me])) {
                // Also log it under Recipes (cooked) so it counts against the weekly budget.
                $post = db()->prepare('SELECT title, cost_total, servings FROM community_posts WHERE id=?');
                $post->execute([$pid]);
                if ($row = $post->fetch()) {
                    run('INSERT INTO cooked_recipes (user_id, title, emoji, actual_cost, servings, notes) VALUES (?,?,?,?,?,?)',
                        [$me, $row['title'], '🍲', (float)$row['cost_total'], (int)$row['servings'], 'Cooked from the community feed']);
                }
            }
            reply(['ok' => true, 'on' => $on, 'made' => (int)one('SELECT made_this_count + (SELECT COUNT(*) FROM post_made WHERE post_id=?) FROM community_posts WHERE id=?', [$pid, $pid])], $back);
        } elseif ($act === 'follow') {
            $aid = (string)($_POST['author_id'] ?? '');
            if ($aid === $me || !preg_match('/^[0-9a-f-]{36}$/i', $aid)) reply(['ok' => false], $back);
            $on = run('DELETE FROM follows WHERE follower_id=? AND followee_id=?', [$me, $aid]) === 0;
            if ($on) run('INSERT INTO follows (follower_id, followee_id) VALUES (?,?) ON CONFLICT DO NOTHING', [$me, $aid]);
            reply(['ok' => true, 'on' => $on], $back);
        } elseif ($pid && $act === 'comment') {
            $text = trim($_POST['text'] ?? '');
            if ($text === '') reply(['ok' => false], $back);
            $text = mb_substr($text, 0, 500);
            $s = db()->prepare('INSERT INTO post_comments (post_id, user_id, author_name, text) VALUES (?,?,?,?) RETURNING id');
            $s->execute([$pid, $me, $myName, $text]);
            $cid = (int)$s->fetchColumn();
            $c = ['id' => $cid, 'post_id' => $pid, 'user_id' => $me, 'author' => $myName, 'avatar_url' => $p['avatar_url'] ?? null, 'text' => $text, 'created_at' => date('c')];
            reply(['ok' => true, 'html' => render_comment($c, $me, csrf_token()), 'count' => (int)one('SELECT COUNT(*) FROM post_comments WHERE post_id=?', [$pid])], $back);
        } elseif ($pid && $act === 'delete_comment') {
            run('DELETE FROM post_comments WHERE id=? AND user_id=?', [(int)($_POST['comment_id'] ?? 0), $me]);
            reply(['ok' => true, 'count' => (int)one('SELECT COUNT(*) FROM post_comments WHERE post_id=?', [$pid])], $back);
        } elseif ($pid && $act === 'delete_post') {
            run('DELETE FROM community_posts WHERE id=? AND user_id=?', [$pid, $me]);
            reply(['ok' => true], '/feed.php');
        }
    } catch (Throwable $e) {
        error_log('feed action failed: ' . $e->getMessage());
        if (wants_json()) { http_response_code(500); reply(['ok' => false]); }
        $error = 'Something went wrong. If this keeps happening, make sure database/008_feed.sql has been run.';
    }
}

// ---------- Load the feed ----------
$tab = in_array($_GET['tab'] ?? '', ['following', 'saved'], true) ? $_GET['tab'] : 'foryou';
$forum = in_array($_GET['forum'] ?? '', FORUMS, true) ? $_GET['forum'] : 'All';

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$posts = []; $comments = []; $loadError = null;
try {
    $where = ''; $args = [$me, $me, $me, $me];
    if ($tab === 'following') { $where .= ' AND EXISTS (SELECT 1 FROM follows WHERE follower_id=? AND followee_id=p.user_id)'; $args[] = $me; }
    if ($tab === 'saved')     { $where .= ' AND EXISTS (SELECT 1 FROM post_saves WHERE post_id=p.id AND user_id=?)'; $args[] = $me; }
    if ($forum !== 'All')     { $where .= ' AND p.forum = ?'; $args[] = $forum; }

    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where .= ' AND (p.title ILIKE ? OR p.caption ILIKE ? OR p.swap_callout ILIKE ? OR pr.display_name ILIKE ? OR pr.username ILIKE ?)';
        array_push($args, $like, $like, $like, $like, $like);
    }

    $s = db()->prepare("SELECT p.*, pr.display_name, pr.username, pr.avatar_url,
        p.likes_count + (SELECT COUNT(*) FROM post_likes WHERE post_id=p.id) AS likes,
        p.made_this_count + (SELECT COUNT(*) FROM post_made WHERE post_id=p.id) AS made,
        (SELECT COUNT(*) FROM post_comments WHERE post_id=p.id) AS ncomments,
        EXISTS (SELECT 1 FROM post_likes WHERE post_id=p.id AND user_id=?) AS liked,
        EXISTS (SELECT 1 FROM post_saves WHERE post_id=p.id AND user_id=?) AS saved,
        EXISTS (SELECT 1 FROM post_made  WHERE post_id=p.id AND user_id=?) AS made_by_me,
        EXISTS (SELECT 1 FROM follows WHERE follower_id=? AND followee_id=p.user_id) AS following
        FROM community_posts p LEFT JOIN profiles pr ON pr.id = p.user_id
        WHERE TRUE $where ORDER BY p.created_at DESC LIMIT 30");
    $s->execute($args);
    $posts = $s->fetchAll();

    if ($posts) {
        $ids = pg_array(array_map(fn($r) => (string)(int)$r['id'], $posts));
        $c = db()->prepare("SELECT c.id, c.post_id, c.user_id, c.text, c.created_at, COALESCE(NULLIF(pr.display_name,''), NULLIF(pr.username,''), NULLIF(c.author_name,''), 'PesoPlate cook') AS author, pr.avatar_url
            FROM post_comments c LEFT JOIN profiles pr ON pr.id = c.user_id WHERE c.post_id = ANY(?::int[]) ORDER BY c.created_at");
        $c->execute([$ids]);
        foreach ($c->fetchAll() as $row) $comments[(int)$row['post_id']][] = $row;
    }
} catch (Throwable $e) {
    error_log('feed load failed: ' . $e->getMessage());
    $loadError = 'The feed could not load. If you just added these features, run database/008_feed.sql in the Supabase SQL editor.';
}

function feed_url(string $tab, string $forum): string {
    $q = array_filter(['tab' => $tab === 'foryou' ? null : $tab, 'forum' => $forum === 'All' ? null : $forum, 'q' => $GLOBALS['q'] ?? '']);
    return '/feed.php' . ($q ? '?' . http_build_query($q) : '');
}

page_head('Feed', 'app');
?>
<?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($loadError): ?><p class="alert" role="alert"><?= h($loadError) ?></p><?php endif; ?>

<?php
// Active friends: people I follow who were on the site in the last 24 hours (online = last 10 minutes).
$activeFriends = [];
try {
    $af = db()->prepare("SELECT pr.id, pr.display_name, pr.username, pr.avatar_url, pr.last_seen_at,
            (pr.last_seen_at > now() - interval '10 minutes') AS online
        FROM follows f JOIN profiles pr ON pr.id = f.followee_id
        WHERE f.follower_id = ? AND pr.last_seen_at > now() - interval '24 hours'
        ORDER BY pr.last_seen_at DESC LIMIT 8");
    $af->execute([$me]);
    $activeFriends = $af->fetchAll();
} catch (Throwable $e) { error_log('active friends failed: ' . $e->getMessage()); }
?>
<div class="feed-layout">
  <div class="feed-main">

    <section class="card composer">
      <div class="composer-row">
        <?= avatar_html($myName, $p['avatar_url'] ?? null) ?>
        <a class="composer-input" href="/new_post.php">Share what you cooked today, <?= h($myName) ?>…</a>
      </div>
      <div class="composer-tools">
        <a href="/new_post.php"><?= icon('image', 19) ?> Photo</a>
        <a href="/new_post.php"><?= icon('chef', 19) ?> Share a meal</a>
        <a href="/cooked.php"><?= icon('cooked', 19) ?> My recipes</a>
      </div>
    </section>

    <form class="feed-search" action="/search.php" method="get" role="search">
      <?= icon('search', 18) ?>
      <input type="search" name="q" placeholder="Search people, recipes or posts" aria-label="Search the community feed" value="<?= h($q) ?>" autocomplete="off"<?= isset($_GET['find']) ? ' autofocus' : '' ?>>
      <?php if ($tab !== 'foryou'): ?><input type="hidden" name="tab" value="<?= h($tab) ?>"><?php endif; ?>
      <?php if ($forum !== 'All'): ?><input type="hidden" name="forum" value="<?= h($forum) ?>"><?php endif; ?>
    </form>
    <?php if ($q !== ''): ?><p class="feed-q">Results for “<?= h($q) ?>” · <a href="<?= h(feed_url($tab, $forum) === '/feed.php' ? '/feed.php' : preg_replace('/([?&])q=[^&]*&?/', '$1', feed_url($tab, $forum))) ?>">Clear</a></p><?php endif; ?>

    <nav class="feed-filters" aria-label="Feed filters">
      <div class="seg" role="tablist">
        <a href="<?= h(feed_url('foryou', $forum)) ?>" <?= $tab === 'foryou' ? 'aria-current="page"' : '' ?>>For You</a>
        <a href="<?= h(feed_url('following', $forum)) ?>" <?= $tab === 'following' ? 'aria-current="page"' : '' ?>>Following</a>
        <a href="<?= h(feed_url('saved', $forum)) ?>" <?= $tab === 'saved' ? 'aria-current="page"' : '' ?>>Saved</a>
      </div>
      <div class="chips">
        <?php foreach (array_merge(['All'], FORUMS) as $f): ?>
          <a class="chip" href="<?= h(feed_url($tab, $f)) ?>" <?= $forum === $f ? 'aria-current="true"' : '' ?>>#<?= h($f) ?></a>
        <?php endforeach; ?>
      </div>
    </nav>

    <div id="feed-posts">
      <?php foreach ($posts as $post) echo render_post($post, $comments[(int)$post['id']] ?? [], $me, csrf_token()); ?>
    </div>

    <?php if (!$posts && !$loadError): ?>
      <section class="card feed-empty">
        <?php if ($tab === 'following'): ?>
          <h2>Nobody followed yet</h2><p class="empty">Follow cooks from For You and their meals will show up here.</p>
        <?php elseif ($tab === 'saved'): ?>
          <h2>Nothing saved yet</h2><p class="empty">Tap Save on a post to keep it for later.</p>
        <?php else: ?>
          <?php if ($q !== ''): ?><h2>No matches</h2><p class="empty">Nothing found for “<?= h($q) ?>”. Try a shorter word.</p><?php else: ?><h2>No posts yet</h2><p class="empty">Be the first to share a meal with the community.</p><?php endif; ?>
        <?php endif; ?>
        <a class="btn small" href="/new_post.php">Share a meal</a>
      </section>
    <?php endif; ?>
  </div>

  <aside class="feed-side">
    <section class="panel">
      <div class="panel-head"><h2>Community rules</h2></div>
      <ul class="rules">
        <li>Credit and link the original recipe.</li>
        <li>Flag allergens in swaps (peanuts, soy, seafood).</li>
        <li>Share the real cost so others can budget with it.</li>
      </ul>
    </section>
    <section class="panel af">
      <div class="panel-head"><h2>Active friends</h2></div>
      <?php if (!$activeFriends): ?>
        <p class="hint">No one you follow has been active lately.</p>
      <?php endif; ?>
      <?php foreach ($activeFriends as $f): $fn = author_label($f); $on = !empty($f['online']); ?>
        <div class="af-row">
          <a class="af-who" href="/profile.php?id=<?= h((string)$f['id']) ?>">
            <span class="af-av"><?= avatar_html($fn, $f['avatar_url'] ?? null, 'sm') ?><i class="af-dot<?= $on ? ' on' : '' ?>"></i></span>
            <span class="af-name"><b><?= h($fn) ?></b><small><?= $on ? 'Active now' : 'Active ' . h(time_ago($f['last_seen_at'])) . ' ago' ?></small></span>
          </a>
          <a class="af-msg" href="/messages.php?id=<?= h((string)$f['id']) ?>" aria-label="Message <?= h($fn) ?>" title="Message"><?= icon('mail', 18) ?></a>
        </div>
      <?php endforeach; ?>
    </section>
  </aside>
</div>

<?php page_foot(); ?>
