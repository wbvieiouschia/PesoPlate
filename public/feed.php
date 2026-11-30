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

const FORUMS = ['Dorm Cooking', 'Budget Hacks', 'General'];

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
        if ($act === 'create_post') {
            $title = trim($_POST['title'] ?? '');
            if ($title === '') { $error = 'Give your post a title.'; }
            else {
                [$photo, $err] = save_post_photo($_FILES['photo'] ?? null);
                if ($err) { $error = $err; }
                else {
                    $forum = in_array($_POST['forum'] ?? '', FORUMS, true) ? $_POST['forum'] : 'General';
                    $src = trim($_POST['source_url'] ?? '');
                    run('INSERT INTO community_posts (user_id, title, forum, caption, cost_total, servings, photo_url, swap_callout, source_name, source_url) VALUES (?,?,?,?,?,?,?,?,?,?)', [
                        $me, mb_substr($title, 0, 120), $forum, mb_substr(trim($_POST['caption'] ?? ''), 0, 2000),
                        max(0, min(100000, (float)($_POST['cost_total'] ?? 0))), max(1, min(100, (int)($_POST['servings'] ?? 2))),
                        $photo, mb_substr(trim($_POST['swap_callout'] ?? ''), 0, 200) ?: null,
                        mb_substr(trim($_POST['source_name'] ?? ''), 0, 100) ?: null,
                        preg_match('#^https?://#i', $src) ? mb_substr($src, 0, 500) : null,
                    ]);
                    redirect('/feed.php');
                }
            }
        } elseif ($pid && $act === 'like') {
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
            $c = ['id' => $cid, 'post_id' => $pid, 'user_id' => $me, 'author' => $myName, 'text' => $text, 'created_at' => date('c')];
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

$posts = []; $comments = []; $loadError = null;
try {
    $where = ''; $args = [$me, $me, $me, $me];
    if ($tab === 'following') { $where .= ' AND EXISTS (SELECT 1 FROM follows WHERE follower_id=? AND followee_id=p.user_id)'; $args[] = $me; }
    if ($tab === 'saved')     { $where .= ' AND EXISTS (SELECT 1 FROM post_saves WHERE post_id=p.id AND user_id=?)'; $args[] = $me; }
    if ($forum !== 'All')     { $where .= ' AND p.forum = ?'; $args[] = $forum; }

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
        $c = db()->prepare("SELECT c.id, c.post_id, c.user_id, c.text, c.created_at, COALESCE(NULLIF(c.author_name,''), pr.display_name, 'PesoPlate cook') AS author
            FROM post_comments c LEFT JOIN profiles pr ON pr.id = c.user_id WHERE c.post_id = ANY(?::int[]) ORDER BY c.created_at");
        $c->execute([$ids]);
        foreach ($c->fetchAll() as $row) $comments[(int)$row['post_id']][] = $row;
    }
} catch (Throwable $e) {
    error_log('feed load failed: ' . $e->getMessage());
    $loadError = 'The feed could not load. If you just added these features, run database/008_feed.sql in the Supabase SQL editor.';
}

function feed_url(string $tab, string $forum): string {
    $q = array_filter(['tab' => $tab === 'foryou' ? null : $tab, 'forum' => $forum === 'All' ? null : $forum]);
    return '/feed.php' . ($q ? '?' . http_build_query($q) : '');
}

page_head('Feed', 'app');
?>
<header class="page-head">
  <h1>Feed</h1>
  <p class="hint">See what the community is cooking, and share your own budget meals.</p>
</header>

<?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($loadError): ?><p class="alert" role="alert"><?= h($loadError) ?></p><?php endif; ?>

<div class="feed-layout">
  <div class="feed-main">

    <section class="card composer">
      <div class="composer-row">
        <?= avatar_html($myName, $p['avatar_url'] ?? null) ?>
        <button type="button" class="composer-input" data-open-composer>Share what you cooked today, <?= h($myName) ?>…</button>
      </div>
      <div class="composer-tools">
        <button type="button" data-open-composer="photo"><?= icon('image', 19) ?> Photo</button>
        <button type="button" data-open-composer><?= icon('chef', 19) ?> Share a meal</button>
        <a href="/cooked.php"><?= icon('cooked', 19) ?> My recipes</a>
      </div>
    </section>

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
          <h2>No posts yet</h2><p class="empty">Be the first to share a meal with the community.</p>
        <?php endif; ?>
        <button type="button" class="btn small" data-open-composer>Share a meal</button>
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
  </aside>
</div>

<dialog id="composer" class="composer-dialog">
  <form method="post" enctype="multipart/form-data" class="form-grid">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="create_post">
    <div class="dlg-head span"><h2>Share a meal</h2><button type="button" class="linkbtn" data-close-composer aria-label="Close">✕</button></div>
    <label class="span">What did you cook? <input type="text" name="title" maxlength="120" required placeholder="e.g. Ginisang munggo with malunggay"></label>
    <label class="span">Caption <textarea name="caption" rows="3" maxlength="2000" placeholder="What made it good? Any tips?"></textarea></label>
    <div class="span photo-pick">
      <label class="photo-drop" for="photo-input"><?= icon('image', 22) ?><span data-photo-label>Add a photo (JPG, PNG or WebP, up to 5 MB)</span></label>
      <input type="file" id="photo-input" name="photo" accept="image/jpeg,image/png,image/webp" hidden>
      <img class="photo-preview" alt="" hidden>
    </div>
    <label>Total cost (₱) <input type="number" name="cost_total" min="0" step="0.01" value="0"></label>
    <label>Servings <input type="number" name="servings" min="1" max="100" value="2"></label>
    <label>Forum <select name="forum"><?php foreach (FORUMS as $f): ?><option><?= h($f) ?></option><?php endforeach; ?></select></label>
    <label>Ingredient swap <input type="text" name="swap_callout" maxlength="200" placeholder="e.g. Used kangkong instead of spinach"></label>
    <label>Recipe credit <input type="text" name="source_name" maxlength="100" placeholder="Where is the recipe from?"></label>
    <label>Credit link <input type="url" name="source_url" placeholder="https://"></label>
    <button class="btn span">Post</button>
  </form>
</dialog>
<?php page_foot(); ?>
