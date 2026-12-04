<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_once __DIR__ . '/../src/feed_view.php';
require_once __DIR__ . '/../src/uploads.php';
require_login();
$user = current_user();
$me = $user['id'];
$mine = get_profile($me);
if (!$mine || !$mine['situation']) redirect('/onboarding.php');

// Whose profile: ?id=<user id> shows another cook, otherwise your own.
$vid = (string)($_GET['id'] ?? $me);
if (!preg_match('/^[0-9a-f-]{36}$/i', $vid)) $vid = $me;
$own = $vid === $me;
$p = $own ? $mine : get_profile($vid);
if (!$p) { http_response_code(404); page_head('Not found', 'app'); echo '<p>That profile does not exist. <a href="/feed.php">Back to the feed</a></p>'; page_foot(); exit; }

$msg = '';
if ($own && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_profile') {
    csrf_check();
    $display = trim($_POST['display_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $username)) {
        $msg = 'Username must be 3-30 chars: letters, numbers, _ or .';
    } else {
        [$newAvatar, $e1] = save_post_photo($_FILES['avatar'] ?? null, 'avatars');
        [$newCover, $e2] = save_post_photo($_FILES['cover'] ?? null, 'covers');
        if ($e1 || $e2) {
            $msg = $e1 ?: $e2;
        } else {
            try {
                $set = ['display_name=?', 'username=?']; $args = [$display === '' ? null : $display, $username === '' ? null : $username];
                if ($newAvatar) { $set[] = 'avatar_url=?'; $args[] = $newAvatar; } elseif (!empty($_POST['remove_avatar'])) { $set[] = 'avatar_url=NULL'; }
                if ($newCover)  { $set[] = 'cover_url=?';  $args[] = $newCover; }  elseif (!empty($_POST['remove_cover']))  { $set[] = 'cover_url=NULL'; }
                $args[] = $me;
                db()->prepare('UPDATE profiles SET ' . implode(', ', $set) . ' WHERE id=?')->execute($args);
                $msg = 'Profile updated.';
                $p = get_profile($me);
            } catch (Throwable $e) {
                error_log('profile save failed: ' . $e->getMessage());
                $msg = str_contains($e->getMessage(), 'cover_url') ? 'Cover photos need database/010_profile_cover.sql to be run in Supabase.' : 'That username may already be taken.';
            }
        }
    }
}

$tabs = $own ? ['posts' => 'Posts', 'recipes' => 'Recipes', 'cooked' => 'Cooked', 'edit' => 'Edit profile'] : ['posts' => 'Posts', 'recipes' => 'Recipes'];
$tab = array_key_exists($_GET['tab'] ?? ($msg !== '' ? 'edit' : ''), $tabs) ? ($_GET['tab'] ?? 'edit') : 'posts';
$self = fn(string $t) => '/profile.php?' . http_build_query(array_filter(['id' => $own ? null : $vid, 'tab' => $t === 'posts' ? null : $t]));

$name = trim((string)($p['display_name'] ?? '')) ?: (trim((string)($p['username'] ?? '')) ?: ($own ? ucfirst(strstr($user['email'] ?? '', '@', true) ?: 'You') : 'PesoPlate cook'));
$handle = trim((string)($p['username'] ?? ''));
$myName = trim((string)($mine['display_name'] ?? '')) ?: (trim((string)($mine['username'] ?? '')) ?: 'You');

$count = function (string $sql, array $args): int { try { $s = db()->prepare($sql); $s->execute($args); return (int)$s->fetchColumn(); } catch (Throwable $e) { return 0; } };
$nPosts = $count('SELECT COUNT(*) FROM community_posts WHERE user_id=?', [$vid]);
$nRecipes = $count('SELECT COUNT(*) FROM recipes WHERE owner_id=?' . ($own ? '' : ' AND is_shared'), [$vid]);
$nFollowers = $count('SELECT COUNT(*) FROM follows WHERE followee_id=?', [$vid]);
$nFollowing = $count('SELECT COUNT(*) FROM follows WHERE follower_id=?', [$vid]);
$following = !$own && $count('SELECT COUNT(*) FROM follows WHERE follower_id=? AND followee_id=?', [$me, $vid]) > 0;
$peso = fn(float $n) => '₱' . (floor($n) == $n ? number_format($n) : number_format($n, 2));

$posts = []; $comments = []; $recipes = []; $cooked = []; $loadError = null;
try {
    if ($tab === 'posts') {
        $s = db()->prepare("SELECT p.*, pr.display_name, pr.username, pr.avatar_url,
            p.likes_count + (SELECT COUNT(*) FROM post_likes WHERE post_id=p.id) AS likes,
            p.made_this_count + (SELECT COUNT(*) FROM post_made WHERE post_id=p.id) AS made,
            (SELECT COUNT(*) FROM post_comments WHERE post_id=p.id) AS ncomments,
            EXISTS (SELECT 1 FROM post_likes WHERE post_id=p.id AND user_id=?) AS liked,
            EXISTS (SELECT 1 FROM post_saves WHERE post_id=p.id AND user_id=?) AS saved,
            EXISTS (SELECT 1 FROM post_made  WHERE post_id=p.id AND user_id=?) AS made_by_me,
            EXISTS (SELECT 1 FROM follows WHERE follower_id=? AND followee_id=p.user_id) AS following
            FROM community_posts p LEFT JOIN profiles pr ON pr.id = p.user_id
            WHERE p.user_id = ? ORDER BY p.created_at DESC LIMIT 50");
        $s->execute([$me, $me, $me, $me, $vid]);
        $posts = $s->fetchAll();
        if ($posts) {
            $ids = pg_array(array_map(fn($r) => (string)(int)$r['id'], $posts));
            $c = db()->prepare("SELECT c.id, c.post_id, c.user_id, c.text, c.created_at, COALESCE(NULLIF(pr.display_name,''), NULLIF(pr.username,''), NULLIF(c.author_name,''), 'PesoPlate cook') AS author, pr.avatar_url
                FROM post_comments c LEFT JOIN profiles pr ON pr.id = c.user_id WHERE c.post_id = ANY(?::int[]) ORDER BY c.created_at");
            $c->execute([$ids]);
            foreach ($c->fetchAll() as $row) $comments[(int)$row['post_id']][] = $row;
        }
    } elseif ($tab === 'recipes') {
        $s = db()->prepare('SELECT r.*, (SELECT COALESCE(SUM(est_cost),0) FROM recipe_ingredients WHERE recipe_id=r.id) AS cost
            FROM recipes r WHERE r.owner_id = ?' . ($own ? '' : ' AND r.is_shared') . ' ORDER BY r.created_at DESC');
        $s->execute([$vid]);
        $recipes = $s->fetchAll();
    } elseif ($tab === 'cooked') {
        $s = db()->prepare('SELECT * FROM cooked_recipes WHERE user_id=? ORDER BY created_at DESC');
        $s->execute([$me]);
        $cooked = $s->fetchAll();
    }
} catch (Throwable $e) {
    error_log('profile load failed: ' . $e->getMessage());
    $loadError = $tab === 'recipes'
        ? 'Recipes could not load. Run database/009_user_recipes.sql in the Supabase SQL editor.'
        : 'This could not load. If you just added these features, run database/008_feed.sql in the Supabase SQL editor.';
}

page_head($name, 'app');
?>
<div id="feed-posts" class="pf">
<section class="card pf-head">
  <?php $cover = safe_url($p['cover_url'] ?? null); ?>
  <div class="pf-cover<?= $cover ? ' has-img' : '' ?>" aria-hidden="true"><?php if ($cover): ?><img src="<?= h($cover) ?>" alt=""><?php endif; ?></div>
  <div class="pf-bar">
    <?= avatar_html($name, $p['avatar_url'] ?? null, 'pf-avatar') ?>
    <div class="pf-id">
      <h1><?= h($name) ?></h1>
      <p class="pf-meta"><b><?= $nFollowers ?></b> follower<?= $nFollowers === 1 ? '' : 's' ?> · <b><?= $nFollowing ?></b> following</p>
      <?php if ($handle !== ''): ?><p class="pf-handle">@<?= h($handle) ?></p><?php endif; ?>
    </div>
    <div class="pf-actions">
      <?php if ($own): ?>
        <a class="pf-btn primary" href="/new_post.php"><?= icon('plus', 16) ?> Create</a>
        <a class="pf-btn" href="<?= h($self('edit')) ?>">Edit profile</a>
      <?php else: ?>
        <?= feed_form('follow', 0, csrf_token(), '<button class="follow-btn pf-follow' . ($following ? ' on' : '') . '" data-author="' . h($vid) . '" aria-pressed="' . ($following ? 'true' : 'false') . '"><span class="f-off">Follow</span><span class="f-on">Following</span></button>', '<input type="hidden" name="author_id" value="' . h($vid) . '">', 'inline') ?>
        <a class="pf-btn" href="/messages.php?id=<?= h($vid) ?>"><?= icon('comment', 16) ?> Message</a>
      <?php endif; ?>
    </div>
  </div>
  <nav class="pf-tabs" aria-label="Profile sections">
    <?php foreach ($tabs as $k => $label): ?>
      <a href="<?= h($self($k)) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
  </nav>
</section>

<div class="pf-body">
<aside class="card pf-intro" aria-label="Intro">
  <h2>Intro</h2>
  <ul>
    <?php if ($handle !== ''): ?><li><?= icon('chef', 20) ?><span>@<?= h($handle) ?></span></li><?php endif; ?>
    <?php if ($own && !empty($user['email'])): ?><li><?= icon('info', 20) ?><span><?= h($user['email']) ?></span></li><?php endif; ?>
    <li><?= icon('feed', 20) ?><span><b><?= $nPosts ?></b> post<?= $nPosts === 1 ? '' : 's' ?></span></li>
    <li><?= icon('book', 20) ?><span><b><?= $nRecipes ?></b> recipe<?= $nRecipes === 1 ? '' : 's' ?></span></li>
    <li><?= icon('users', 20) ?><span><b><?= $nFollowers ?></b> follower<?= $nFollowers === 1 ? '' : 's' ?></span></li>
    <li><?= icon('users', 20) ?><span><b><?= $nFollowing ?></b> following</span></li>
  </ul>
</aside>
<div class="pf-main">

<?php if ($loadError): ?><p class="alert" role="alert"><?= h($loadError) ?></p><?php endif; ?>

<?php if ($tab === 'posts'): ?>
  <?php foreach ($posts as $post) echo render_post($post, $comments[(int)$post['id']] ?? [], $me, csrf_token()); ?>
  <?php if (!$posts && !$loadError): ?>
    <section class="card feed-empty">
      <h2>No posts yet</h2>
      <p class="empty"><?= $own ? 'Share a meal you cooked and it will show up here.' : h($name) . ' has not posted yet.' ?></p>
      <?php if ($own): ?><a class="btn small" href="/new_post.php">Create a post</a><?php endif; ?>
    </section>
  <?php endif; ?>

<?php elseif ($tab === 'recipes'): ?>
  <?php if ($recipes): ?>
  <div class="pf-grid">
    <?php foreach ($recipes as $r):
        $serv = max(1, (int)$r['base_servings']); $cost = (float)$r['cost'];
        $gear = array_map('recipe_pretty', pg_list($r['equipment'])); $diet = array_map('recipe_pretty', pg_list($r['dietary'])); ?>
      <a class="card pf-recipe" href="/recipe.php?id=<?= (int)$r['id'] ?>&people=<?= min(12, $serv) ?>">
        <span class="pf-emoji"><?= h(recipe_emoji($r['title'])) ?></span>
        <div>
          <h2><?= h($r['title']) ?></h2>
          <p><?= $peso($cost) ?> · <?= $serv ?> serving<?= $serv === 1 ? '' : 's' ?> · <?= $peso($cost / $serv) ?> each</p>
          <p class="pf-tags"><?php foreach (array_merge($gear, $diet) as $t): ?><span><?= h($t) ?></span><?php endforeach; ?><?php if ($own): ?><span class="<?= !empty($r['is_shared']) ? 'pub' : 'priv' ?>"><?= !empty($r['is_shared']) ? 'Shared' : 'Private' ?></span><?php endif; ?></p>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php elseif (!$loadError): ?>
    <section class="card feed-empty">
      <h2>No recipes yet</h2>
      <p class="empty"><?= $own ? 'Write your own recipe and it will be listed here.' : h($name) . ' has not shared a recipe yet.' ?></p>
      <?php if ($own): ?><a class="btn small" href="/new_post.php?tab=recipe">Create a recipe</a><?php endif; ?>
    </section>
  <?php endif; ?>

<?php elseif ($tab === 'cooked'): ?>
  <section class="card pf-list">
    <h2>Cooked recipes</h2>
    <?php if (!$cooked): ?><p class="hint">Nothing logged yet. Tap “I made this” on a recipe to add it.</p><?php endif; ?>
    <?php foreach ($cooked as $c): ?>
      <article>
        <b><?= h($c['emoji'] ?: '🍲') ?> <?= h($c['title']) ?></b>
        <p class="hint"><?= $peso((float)$c['actual_cost']) ?> for <?= (int)$c['servings'] ?> · <?= h($c['date_cooked'] ?: date('M j, Y', strtotime($c['created_at']))) ?></p>
      </article>
    <?php endforeach; ?>
  </section>

<?php elseif ($tab === 'edit'): ?>
  <section class="card pf-edit">
    <h2>Edit profile</h2>
    <?php if ($msg): ?><p class="alert ok" role="status"><?= h($msg) ?></p><?php endif; ?>
    <form method="post" action="<?= h($self('edit')) ?>" enctype="multipart/form-data" class="pf-form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="save_profile">

      <div class="pf-pick">
        <div class="pf-pick-head"><b>Cover photo</b>
          <label class="pf-up"><?= icon('camera', 16) ?> <span>Change cover</span><input type="file" name="cover" accept="image/jpeg,image/png,image/webp" hidden data-pf-file="cover"></label></div>
        <div class="pf-cover-edit<?= $cover ? ' has-img' : '' ?>" data-pf-preview="cover"><?php if ($cover): ?><img src="<?= h($cover) ?>" alt="Current cover photo"><?php endif; ?></div>
        <?php if ($cover): ?><label class="pf-rm"><input type="checkbox" name="remove_cover" value="1"> Remove cover photo</label><?php endif; ?>
      </div>

      <div class="pf-pick">
        <div class="pf-pick-head"><b>Profile photo</b>
          <label class="pf-up"><?= icon('camera', 16) ?> <span>Change photo</span><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" hidden data-pf-file="avatar"></label></div>
        <div class="pf-avatar-edit" data-pf-preview="avatar"><?= avatar_html($name, $p['avatar_url'] ?? null, 'pf-avatar') ?></div>
        <?php if (!empty($p['avatar_url'])): ?><label class="pf-rm"><input type="checkbox" name="remove_avatar" value="1"> Remove profile photo</label><?php endif; ?>
      </div>
      <p class="hint">JPG, PNG or WebP, up to 5 MB each.</p>

      <label>Display name <input type="text" name="display_name" value="<?= h($p['display_name'] ?? '') ?>" maxlength="80"></label>
      <label>Username <input type="text" name="username" value="<?= h($handle) ?>" maxlength="30" placeholder="e.g. juan_cooks"></label>
      <button class="btn full" style="margin-top:1rem">Save changes</button>
    </form>
  </section>
<?php endif; ?>
</div>
</div>
</div>
<?php page_foot(); ?>
