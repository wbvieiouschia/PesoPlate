<?php
// Small inline icon set (stroke icons, 24x24) used by the app shell and dashboard.
require_once __DIR__ . '/notify.php';

function icon(string $name, int $size = 22): string {
    static $p = [
        'home'    => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10"/><path d="M10 20v-5h4v5"/>',
        'plan'    => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'prices'  => '<path d="M3.5 12.5V4.5h8l9 9-8 8-9-9z"/><circle cx="8" cy="9" r="1.2"/>',
        'grocery' => '<circle cx="9.5" cy="20" r="1.4"/><circle cx="17.5" cy="20" r="1.4"/><path d="M2.5 3.5h3l2.4 11.5h11l1.8-8H6.2"/>',
        'cooked'  => '<path d="M4 11h16v3a6 6 0 0 1-6 6h-4a6 6 0 0 1-6-6v-3z"/><path d="M8 7c0-1.5 1.5-1.5 1.5-3M12 7c0-1.5 1.5-1.5 1.5-3M16 7c0-1.5 1.5-1.5 1.5-3"/>',
        'pantry'  => '<rect x="4" y="3.5" width="16" height="17" rx="2"/><path d="M4 12h16M9 7.5h6M9 16h6"/>',
        'feed'    => '<path d="M20.5 12a8 8 0 0 1-11.7 7.1L3.5 20.5l1.5-4.6A8 8 0 1 1 20.5 12z"/>',
        'more'    => '<circle cx="5.5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="18.5" cy="12" r="1.4"/>',
        'logout'  => '<path d="M9.5 20.5h-5v-17h5M15.5 16.5l4.5-4.5-4.5-4.5M20 12H9.5"/>',
        'plus'    => '<path d="M12 5v14M5 12h14"/>',
        'heart'   => '<path d="M12 20.5S3.5 15.4 3.5 9.2A4.7 4.7 0 0 1 12 6.6a4.7 4.7 0 0 1 8.5 2.6c0 6.2-8.5 11.3-8.5 11.3z"/>',
        'comment' => '<path d="M4 5.5h16v10.5H9.5L5.5 20v-4H4z"/>',
        'chef'    => '<path d="M7 14.5a3.8 3.8 0 0 1-.6-7.5 4.5 4.5 0 0 1 8.7-.6A3.8 3.8 0 0 1 17 14.5z"/><path d="M7 14.5V20h10v-5.5M7 17.5h10"/>',
        'bookmark'=> '<path d="M6.5 3.5h11v17L12 16.5l-5.5 4z"/>',
        'image'   => '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="m4 18 5-5 3.5 3.5L16 13l4 4.5"/>',
        'swap'    => '<path d="M4 8h14l-3.5-3.5M20 16H6l3.5 3.5"/>',
        'arrow'   => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'users'   => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3 20c0-3.3 2.7-5.6 6-5.6s6 2.3 6 5.6"/><path d="M15.5 5.6a3.2 3.2 0 0 1 0 5.8M17.5 14.7c2.2.6 3.5 2.4 3.5 5.3"/>',
        'wallet'  => '<path d="M4 8V6.5A1.5 1.5 0 0 1 5.5 5H17a1 1 0 0 1 1 1v2"/><rect x="3.5" y="7.5" width="17" height="12.5" rx="2.5"/><path d="M15.5 13.75h2.5"/>',
        'search'  => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'info'    => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8h.01"/>',
        'x'       => '<path d="M6 6l12 12M18 6 6 18"/>',
        'camera'  => '<path d="M4 8.5h3l1.5-2.5h7L17 8.5h3v11H4z"/><circle cx="12" cy="13.5" r="3.2"/>',
        'clock'   => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'external'=> '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'utensils'=> '<path d="M7 3v8M4.5 3v5a2.5 2.5 0 0 0 5 0V3M7 11v10M17 21V3c-2.2 1.2-3.5 3.8-3.5 7v3H17"/>',
        'spark'   => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/>',
        'check'   => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'bell'    => '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>',
        'mail'    => '<rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="m4 7.5 8 6 8-6"/>',
        'book'    => '<path d="M12 6.5C10.3 5.2 8 4.7 3.5 4.7v13c4.5 0 6.8.5 8.5 1.8 1.7-1.3 4-1.8 8.5-1.8v-13C16 4.7 13.7 5.2 12 6.5z"/><path d="M12 6.5v13"/>',
    ];
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

function nav_items(): array {
    // label, href, icon, pages that count as "inside" this item
    return [
        ['Feed',    '/feed.php',     'feed',    ['feed.php']],
        ['Plan',    '/planner.php',  'plan',    ['planner.php', 'recipe.php']],
        ['Prices',  '/prices.php',   'prices',  ['prices.php', 'store_prices.php']],
        ['Grocery', '/grocery.php',  'grocery', ['grocery.php']],
        ['Recipes', '/cooked.php',   'cooked',  ['cooked.php']],
    ];
}

// Items for the sub-header bar: Feed | Planner | + | Recipes (n) | Grocery (n).
// label, href, icon, pages that count as "inside" this item, badge key (or null)
function subnav_items(): array {
    return [
        ['Feed',    '/feed.php',    'users',   ['feed.php'],                  null],
        ['Planner', '/planner.php', 'wallet',  ['planner.php', 'recipe.php'], null],
        ['Recipes', '/cooked.php',  'book',    ['cooked.php'],                'recipes'],
        ['Grocery', '/grocery.php', 'grocery', ['grocery.php'],               'grocery'],
    ];
}

// Badge numbers for the sub-header. Best-effort: a missing table must never break a page.
function nav_counts(string $uid): array {
    $out = ['recipes' => 0, 'grocery' => 0];
    try {
        $s = db()->prepare('SELECT COUNT(*) FROM cooked_recipes WHERE user_id=?');
        $s->execute([$uid]);
        $out['recipes'] = (int)$s->fetchColumn();
    } catch (Throwable $e) {}
    try {
        $s = db()->prepare('SELECT COUNT(*) FROM grocery_items gi JOIN grocery_lists gl ON gl.id = gi.list_id WHERE gl.user_id=? AND NOT gi.checked');
        $s->execute([$uid]);
        $out['grocery'] = (int)$s->fetchColumn();
    } catch (Throwable $e) {}
    return $out;
}

function page_head(string $title, string $body = ''): void {
    $u = current_user();
    $shell = $u && !in_array($body, ['auth', 'onboard'], true);
    $GLOBALS['__pp_shell'] = $shell;
    if ($shell) {
        try { db()->prepare("UPDATE profiles SET last_seen_at = now() WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < now() - interval '1 minute')")->execute([(string)$u['id']]); } catch (Throwable $e) {}
    }
    $cur = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $bodyClass = trim(($shell ? 'inside ' : '') . $body);
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= h($title) ?> · PesoPlate</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="icon" type="image/png" href="/assets/logo1.png">
<link rel="stylesheet" href="/assets/style.css">
<?php if ($u): ?><link rel="stylesheet" href="/assets/app.css"><?php endif; ?>
  <script>document.documentElement.classList.add('js')</script>
  <script src="/assets/app.js" defer></script>
</head>
<body class="<?= h($bodyClass) ?>">
<?php if ($shell):
    $name = ucfirst(strstr($u['email'] ?? '', '@', true) ?: 'You');
    // Top-right chip: profile photo and username (falls back to display name, then the part of the email before the @).
    $meLabel = $name; $meAvatar = null;
    try {
        $mp = get_profile((string)$u['id']);
        if ($mp) {
            $meLabel = trim((string)($mp['username'] ?? '')) ?: (trim((string)($mp['display_name'] ?? '')) ?: $name);
            $av = trim((string)($mp['avatar_url'] ?? ''));
            if ($av !== '' && preg_match('#^(https?://|/uploads/)#i', $av)) $meAvatar = $av;
        }
    } catch (Throwable $e) {}
    $items = nav_items();
    $counts = nav_counts((string)$u['id']);
    $hd = hd_buttons(notif_counts((string)$u['id'], $mp ?? null));
?>
<div class="shell">
  <div id="hd-panel" class="hd-panel" role="region" aria-label="Notifications and messages" hidden></div>
  <header class="topbar">
    <a class="logo" href="/dashboard.php"><img src="/assets/logo1.png" alt="" class="logo-img"><span class="logo-text"><span class="logo-peso">PESO</span><span class="logo-plate">PLATE</span></span></a>
    <form class="top-search" action="/search.php" method="get" role="search">
      <?= icon('search', 18) ?>
      <input type="search" name="q" placeholder="Search people, recipes or posts" aria-label="Search people, recipes and posts" value="<?= h((string)($_GET['q'] ?? '')) ?>" autocomplete="off">
      <button class="top-search-go" aria-label="Search">Search</button>
    </form>
    <div class="top-user">
      <?= $hd ?>
      <a class="who" href="/profile.php" title="My profile">
        <?php if ($meAvatar): ?><img class="who-av" src="<?= h($meAvatar) ?>" alt=""><?php else: ?><i><?= h(mb_strtoupper(mb_substr($meLabel, 0, 1))) ?></i><?php endif; ?>
        <span><?= h($meLabel) ?></span></a>
      <form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button class="side-out"><?= icon('logout', 18) ?><span>Log out</span></button></form>
    </div>
  </header>

  <nav class="subnav" aria-label="Primary">
    <div class="subnav-in">
      <?php foreach (subnav_items() as $i => [$label, $href, $ic, $pages, $badge]): ?>
        <?php if ($i === 2): ?>
          <div class="sn-mid"><a class="sn-add" href="/new_post.php" <?= $cur === 'new_post.php' ? 'aria-current="page"' : '' ?> aria-label="Create a post or recipe" title="Share a meal"><?= icon('plus', 26) ?></a></div>
        <?php endif; ?>
        <a class="sn-item<?= $badge ? ' has-badge' : '' ?>" href="<?= $href ?>" <?= in_array($cur, $pages, true) ? 'aria-current="page"' : '' ?>>
          <?= icon($ic, 18) ?><span><?= $label ?></span>
          <?php if ($badge): ?><em class="sn-badge sn-<?= $badge ?>"><?= (int)$counts[$badge] ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </nav>

  <nav class="tabbar" aria-label="Main">
    <?php foreach ($items as [$label, $href, $ic, $pages]): ?>
      <a href="<?= $href ?>" <?= in_array($cur, $pages, true) ? 'aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= $label ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div id="more" popover class="more-menu">
    <a href="/dashboard.php" <?= $cur === 'dashboard.php' ? 'aria-current="page"' : '' ?>><?= icon('home', 20) ?>Dashboard</a>
    <a href="/profile.php" <?= $cur === 'profile.php' ? 'aria-current="page"' : '' ?>><?= icon('users', 20) ?>My profile</a>
    <a href="/pantry.php" <?= $cur === 'pantry.php' ? 'aria-current="page"' : '' ?>><?= icon('pantry', 20) ?>Pantry</a>
    <form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button><?= icon('logout', 20) ?>Log out</button></form>
  </div>

  <div class="stage">
    <header class="mbar"><a class="logo" href="/dashboard.php"><img src="/assets/logo1.png" alt="" class="logo-img"><span class="logo-text"><span class="logo-peso">PESO</span><span class="logo-plate">PLATE</span></span></a><?= $hd ?><a class="mbar-search" href="/search.php" aria-label="Search"><?= icon('search', 22) ?></a><button type="button" popovertarget="more" class="tab-more" aria-label="Menu"><?= icon('more') ?></button></header>
<main>
<?php else: ?>
<header class="top">
  <a class="logo" href="/"><img src="/assets/logo1.png" alt="PesoPlate" class="logo-img"><span class="logo-text"><span class="logo-peso">PESO</span><span class="logo-plate">PLATE</span></span></a>
  <?php if ($u): ?>
    <nav><a href="/feed.php">Feed</a><a href="/planner.php">Plan</a><a href="/prices.php">Prices</a><a href="/grocery.php">Grocery</a><a href="/cooked.php">Recipes</a><a href="/pantry.php">Pantry</a><a href="/profile.php" class="profile-link" title="Profile">👤</a><form method="post" action="/logout.php"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button class="link">Log out</button></form></nav>
  <?php endif; ?>
</header>
<main>
<?php endif;
}

function page_foot(): void {
    echo !empty($GLOBALS['__pp_shell']) ? "</main>\n  </div>\n</div>\n</body>\n</html>" : "</main>\n</body>\n</html>";
}
