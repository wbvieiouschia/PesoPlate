<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/recipes.php';
require_once __DIR__ . '/../src/feed_view.php';
require_login();
$user = current_user();
$me = $user['id'];
$mine = get_profile($me);
if (!$mine || !$mine['situation']) redirect('/onboarding.php');

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$type = in_array($_GET['type'] ?? '', ['people', 'recipes', 'posts'], true) ? $_GET['type'] : 'all';
$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
$peso = fn(float $n) => '₱' . (floor($n) == $n ? number_format($n) : number_format($n, 2));
$url = fn(string $t) => '/search.php?' . http_build_query(array_filter(['q' => $q, 'type' => $t === 'all' ? null : $t]));

$people = $recipes = $posts = [];
$errors = [];
$limit = fn(string $t, int $all, int $full) => $type === 'all' ? $all : $full;

if ($q !== '') {
    // People
    if ($type === 'all' || $type === 'people') {
        try {
            $s = db()->prepare("SELECT pr.id, pr.display_name, pr.username, pr.avatar_url,
                (SELECT COUNT(*) FROM follows WHERE followee_id = pr.id) AS followers,
                (SELECT COUNT(*) FROM community_posts WHERE user_id = pr.id) AS nposts,
                EXISTS (SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = pr.id) AS following
                FROM profiles pr
                WHERE (pr.display_name ILIKE ? OR pr.username ILIKE ?)
                ORDER BY (pr.id = ?) DESC, followers DESC, pr.display_name LIMIT " . $limit('people', 4, 30));
            $s->execute([$me, $like, $like, $me]);
            $people = $s->fetchAll();
        } catch (Throwable $e) { error_log('search people failed: ' . $e->getMessage()); $errors[] = 'People could not load. Run database/007_profile.sql and 008_feed.sql in Supabase.'; }
    }
    // Recipes: by title or by an ingredient in them. Your own and shared recipes count, other people's private ones do not.
    if ($type === 'all' || $type === 'recipes') {
        $base = 'SELECT r.*, (SELECT COALESCE(SUM(est_cost),0) FROM recipe_ingredients WHERE recipe_id=r.id) AS cost
                 FROM recipes r WHERE (r.title ILIKE ? OR EXISTS (SELECT 1 FROM recipe_ingredients ri JOIN ingredients i ON i.id = ri.ingredient_id WHERE ri.recipe_id = r.id AND i.name ILIKE ?))';
        $tail = ' ORDER BY (r.owner_id IS NULL) DESC, r.title LIMIT ' . $limit('recipes', 4, 30);
        try {
            $s = db()->prepare($base . ' AND (r.owner_id IS NULL OR r.is_shared OR r.owner_id = ?)' . $tail);
            $s->execute([$like, $like, $me]);
        } catch (Throwable $e) {   // 009_user_recipes.sql not run yet: only premade recipes exist
            $s = db()->prepare($base . $tail);
            $s->execute([$like, $like]);
        }
        try { $recipes = $s->fetchAll(); } catch (Throwable $e) { error_log('search recipes failed: ' . $e->getMessage()); }
    }
    // Posts
    if ($type === 'all' || $type === 'posts') {
        try {
            $s = db()->prepare("SELECT p.*, pr.display_name, pr.username, pr.avatar_url,
                p.likes_count + (SELECT COUNT(*) FROM post_likes WHERE post_id=p.id) AS likes,
                p.made_this_count + (SELECT COUNT(*) FROM post_made WHERE post_id=p.id) AS made,
                (SELECT COUNT(*) FROM post_comments WHERE post_id=p.id) AS ncomments,
                EXISTS (SELECT 1 FROM post_likes WHERE post_id=p.id AND user_id=?) AS liked,
                EXISTS (SELECT 1 FROM post_saves WHERE post_id=p.id AND user_id=?) AS saved,
                EXISTS (SELECT 1 FROM post_made  WHERE post_id=p.id AND user_id=?) AS made_by_me,
                EXISTS (SELECT 1 FROM follows WHERE follower_id=? AND followee_id=p.user_id) AS following
                FROM community_posts p LEFT JOIN profiles pr ON pr.id = p.user_id
                WHERE (p.title ILIKE ? OR p.caption ILIKE ? OR p.swap_callout ILIKE ?)
                ORDER BY p.created_at DESC LIMIT " . $limit('posts', 3, 30));
            $s->execute([$me, $me, $me, $me, $like, $like, $like]);
            $posts = $s->fetchAll();
        } catch (Throwable $e) { error_log('search posts failed: ' . $e->getMessage()); $errors[] = 'Posts could not load. Run database/008_feed.sql in Supabase.'; }
    }
}
$total = count($people) + count($recipes) + count($posts);

page_head($q !== '' ? 'Search: ' . $q : 'Search', 'app');
?>
<div id="feed-posts" class="sr">
  <form class="sr-form" action="/search.php" method="get" role="search">
    <?= icon('search', 20) ?>
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search people, recipes and posts" aria-label="Search" autocomplete="off" <?= $q === '' ? 'autofocus' : '' ?>>
    <?php if ($type !== 'all'): ?><input type="hidden" name="type" value="<?= h($type) ?>"><?php endif; ?>
    <button class="btn small">Search</button>
  </form>

  <?php if ($q !== ''): ?>
  <nav class="sr-tabs" aria-label="Result types">
    <?php foreach (['all' => 'All', 'people' => 'People', 'recipes' => 'Recipes', 'posts' => 'Posts'] as $k => $label): ?>
      <a href="<?= h($url($k)) ?>" <?= $type === $k ? 'aria-current="page"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php foreach ($errors as $e): ?><p class="alert" role="alert"><?= h($e) ?></p><?php endforeach; ?>

  <?php if ($q === ''): ?>
    <section class="card feed-empty"><h2>Search PesoPlate</h2><p class="empty">Find cooks by name or @username, recipes by title or ingredient, and posts by what people wrote.</p></section>
  <?php elseif (!$total && !$errors): ?>
    <section class="card feed-empty"><h2>No results</h2><p class="empty">Nothing found for “<?= h($q) ?>”. Try a shorter word or another spelling.</p></section>
  <?php endif; ?>

  <?php if ($people): ?>
  <section class="sr-sec">
    <div class="sr-head"><h2>People</h2><?php if ($type === 'all'): ?><a href="<?= h($url('people')) ?>">See all</a><?php endif; ?></div>
    <div class="card sr-people">
      <?php foreach ($people as $u):
          $uname = trim((string)($u['display_name'] ?? '')) ?: (trim((string)($u['username'] ?? '')) ?: 'PesoPlate cook');
          $isMe = $u['id'] === $me; ?>
        <div class="sr-person">
          <a class="sr-person-main" href="/profile.php<?= $isMe ? '' : '?id=' . h($u['id']) ?>">
            <?= avatar_html($uname, $u['avatar_url'] ?? null) ?>
            <span><b><?= h($uname) ?><?= $isMe ? ' (you)' : '' ?></b>
              <small><?= !empty($u['username']) ? '@' . h($u['username']) . ' · ' : '' ?><?= (int)$u['followers'] ?> follower<?= (int)$u['followers'] === 1 ? '' : 's' ?> · <?= (int)$u['nposts'] ?> post<?= (int)$u['nposts'] === 1 ? '' : 's' ?></small></span>
          </a>
          <?php if (!$isMe): ?>
            <?= feed_form('follow', 0, csrf_token(), '<button class="follow-btn pf-follow' . (!empty($u['following']) ? ' on' : '') . '" data-author="' . h($u['id']) . '" aria-pressed="' . (!empty($u['following']) ? 'true' : 'false') . '"><span class="f-off">Follow</span><span class="f-on">Following</span></button>', '<input type="hidden" name="author_id" value="' . h($u['id']) . '">', 'inline') ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($recipes): ?>
  <section class="sr-sec">
    <div class="sr-head"><h2>Recipes</h2><?php if ($type === 'all'): ?><a href="<?= h($url('recipes')) ?>">See all</a><?php endif; ?></div>
    <div class="pf-grid">
      <?php foreach ($recipes as $r):
          $serv = max(1, (int)$r['base_servings']); $cost = (float)$r['cost']; ?>
        <a class="card pf-recipe" href="/recipe.php?id=<?= (int)$r['id'] ?>&people=<?= min(12, $serv) ?>">
          <span class="pf-emoji"><?= h(recipe_emoji($r['title'])) ?></span>
          <div>
            <h2><?= h($r['title']) ?></h2>
            <p><?= $peso($cost) ?> · <?= $serv ?> serving<?= $serv === 1 ? '' : 's' ?> · <?= $peso($cost / $serv) ?> each</p>
            <p class="pf-tags"><?php foreach (array_merge(array_map('recipe_pretty', pg_list($r['equipment'])), array_map('recipe_pretty', pg_list($r['dietary']))) as $t): ?><span><?= h($t) ?></span><?php endforeach; ?><?php if (!empty($r['owner_id'])): ?><span class="pub">Community</span><?php endif; ?></p>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($posts): ?>
  <section class="sr-sec">
    <div class="sr-head"><h2>Posts</h2><?php if ($type === 'all'): ?><a href="<?= h($url('posts')) ?>">See all</a><?php endif; ?></div>
    <?php foreach ($posts as $post) echo render_post($post, [], $me, csrf_token()); ?>
  </section>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
