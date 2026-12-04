<?php
const FORUMS = ['Dorm Cooking', 'Budget Hacks', 'General'];
// Rendering helpers for the community feed (Facebook-style post cards).

function time_ago(string $ts): string {
    $d = time() - strtotime($ts);
    if ($d < 60) return 'Just now';
    if ($d < 3600) return floor($d / 60) . 'm';
    if ($d < 86400) return floor($d / 3600) . 'h';
    if ($d < 604800) return floor($d / 86400) . 'd';
    return date('M j', strtotime($ts));
}

function author_label(array $r): string {
    return trim((string)($r['display_name'] ?? '')) ?: (trim((string)($r['username'] ?? '')) ?: 'PesoPlate cook');
}

function avatar_html(string $name, ?string $url = null, string $extra = ''): string {
    $cls = 'avatar' . ($extra ? ' ' . $extra : '');
    if ($url && preg_match('#^(https?://|/)#', $url)) return '<img class="' . $cls . '" src="' . h($url) . '" alt="" loading="lazy">';
    return '<span class="' . $cls . '" aria-hidden="true">' . h(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
}

function safe_url(?string $u): ?string {
    return ($u && preg_match('#^(https?://|/uploads/)#i', $u)) ? $u : null;
}

function feed_form(string $kind, int $postId, string $csrf, string $inner, string $extraHidden = '', string $cls = ''): string {
    return '<form method="post" action="/feed.php#post-' . $postId . '" data-ajax="' . $kind . '"' . ($cls ? ' class="' . $cls . '"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
        . '<input type="hidden" name="action" value="' . $kind . '">'
        . '<input type="hidden" name="post_id" value="' . $postId . '">' . $extraHidden . $inner . '</form>';
}

function render_comment(array $c, string $me, string $csrf): string {
    $own = $c['user_id'] === $me;
    $href = !empty($c['user_id']) ? '/profile.php?id=' . h((string)$c['user_id']) : '';
    $av = avatar_html($c['author'], $c['avatar_url'] ?? null, 'sm');
    $nm = h($c['author']);
    return '<div class="cmt" id="c-' . (int)$c['id'] . '">' . ($href ? '<a class="cmt-av" href="' . $href . '" aria-label="' . $nm . '">' . $av . '</a>' : $av)
        . '<div class="cmt-body"><p><b>' . ($href ? '<a class="cmt-author" href="' . $href . '">' . $nm . '</a>' : $nm) . '</b> ' . h($c['text']) . '</p>'
        . '<small>' . h(time_ago($c['created_at']))
        . ($own ? ' · ' . feed_form('delete_comment', (int)$c['post_id'], $csrf, '<button class="linkbtn" onclick="return confirm(\'Delete this comment?\')">Delete</button>', '<input type="hidden" name="comment_id" value="' . (int)$c['id'] . '">', 'inline') : '')
        . '</small></div></div>';
}

function render_post(array $p, array $comments, string $me, string $csrf): string {
    $id = (int)$p['id'];
    $name = author_label($p);
    $own = $p['user_id'] === $me;
    $cost = (float)$p['cost_total'];
    $serv = max(1, (int)$p['servings']);
    $photo = safe_url($p['photo_url'] ?? null);
    $src = safe_url($p['source_url'] ?? null);
    $likes = (int)$p['likes']; $made = (int)$p['made']; $nc = (int)$p['ncomments'];
    $liked = !empty($p['liked']); $saved = !empty($p['saved']); $madeByMe = !empty($p['made_by_me']);
    $on = fn(bool $b) => $b ? ' on' : '';

    ob_start(); ?>
<article class="fb-post card" id="post-<?= $id ?>">
  <header class="fb-head">
    <?= avatar_html($name, $p['avatar_url'] ?? null) ?>
    <div class="fb-who">
      <div class="fb-name"><b><?= $p['user_id'] ? '<a class="fb-author" href="/profile.php?id=' . h($p['user_id']) . '">' . h($name) . '</a>' : h($name) ?></b>
        <?php if (!$own && $p['user_id']): ?>
          <?= feed_form('follow', $id, $csrf, '<button class="follow-btn' . $on(!empty($p['following'])) . '" data-author="' . h($p['user_id']) . '" aria-pressed="' . (!empty($p['following']) ? 'true' : 'false') . '"><span class="f-off">Follow</span><span class="f-on">Following</span></button>', '<input type="hidden" name="author_id" value="' . h($p['user_id']) . '">', 'inline') ?>
        <?php endif; ?>
      </div>
      <small><?= h(time_ago($p['created_at'])) ?> · <a class="forum-link" href="/feed.php?forum=<?= urlencode((string)$p['forum']) ?>">#<?= h($p['forum'] ?: 'General') ?></a></small>
    </div>
    <?php if ($own): ?>
      <?= feed_form('delete_post', $id, $csrf, '<button class="linkbtn danger" onclick="return confirm(\'Delete this post?\')">Delete</button>', '', 'inline') ?>
    <?php endif; ?>
  </header>

  <div class="fb-text">
    <h3><?= h($p['title']) ?></h3>
    <?php if ($p['caption']): ?><p><?= nl2br(h($p['caption'])) ?></p><?php endif; ?>
  </div>

  <?php if ($photo): ?><img class="fb-photo" src="<?= h($photo) ?>" alt="<?= h($p['title']) ?>" loading="lazy"><?php endif; ?>

  <div class="fb-cost">
    <div><span>Total cost</span><b>₱<?= number_format($cost, 2) ?></b></div>
    <div><span>Good for</span><b><?= $serv ?> <?= $serv === 1 ? 'serving' : 'servings' ?></b></div>
    <div><span>Per serving</span><b>₱<?= number_format($cost / $serv, 2) ?></b></div>
  </div>

  <?php if (!empty($p['swap_callout'])): ?>
    <p class="fb-swap"><?= icon('swap', 18) ?><span><b>Ingredient swap:</b> <?= h($p['swap_callout']) ?></span></p>
  <?php endif; ?>
  <?php if (!empty($p['source_name'])): ?>
    <p class="fb-credit">Recipe credit: <?= $src ? '<a href="' . h($src) . '" target="_blank" rel="noopener noreferrer">' . h($p['source_name']) . ' ↗</a>' : h($p['source_name']) ?></p>
  <?php endif; ?>

  <div class="fb-counts">
    <span><?= icon('heart', 15) ?> <b data-count="likes"><?= $likes ?></b></span>
    <span><b data-count="made"><?= $made ?></b> made this</span>
    <span class="push"><b data-count="comments"><?= $nc ?></b>&nbsp;comment<span data-plural><?= $nc === 1 ? '' : 's' ?></span></span>
  </div>

  <div class="fb-actions">
    <?= feed_form('like', $id, $csrf, '<button class="act-btn like' . $on($liked) . '" aria-pressed="' . ($liked ? 'true' : 'false') . '">' . icon('heart', 19) . '<span>Like</span></button>') ?>
    <button type="button" class="act-btn" data-focus-comment="<?= $id ?>"><?= icon('comment', 19) ?><span>Comment</span></button>
    <?= feed_form('made', $id, $csrf, '<button class="act-btn made' . $on($madeByMe) . '" aria-pressed="' . ($madeByMe ? 'true' : 'false') . '">' . icon('chef', 19) . '<span>I made this</span></button>') ?>
    <?= feed_form('save', $id, $csrf, '<button class="act-btn save' . $on($saved) . '" aria-pressed="' . ($saved ? 'true' : 'false') . '" aria-label="Save post">' . icon('bookmark', 19) . '<span>Save</span></button>') ?>
  </div>

  <div class="fb-comments">
    <?php $older = array_slice($comments, 0, max(0, count($comments) - 3)); $recent = array_slice($comments, -3); ?>
    <?php if ($older): ?>
      <details class="cmt-more"><summary>View <?= count($older) ?> earlier comment<?= count($older) === 1 ? '' : 's' ?></summary>
        <?php foreach ($older as $c) echo render_comment($c, $me, $csrf); ?>
      </details>
    <?php endif; ?>
    <div class="cmt-list" data-comments="<?= $id ?>"><?php foreach ($recent as $c) echo render_comment($c, $me, $csrf); ?></div>
    <?= feed_form('comment', $id, $csrf, '<input type="text" name="text" maxlength="500" placeholder="Write a comment or ask where they bought the ingredients…" aria-label="Write a comment" required data-comment-input="' . $id . '"><button class="btn small">Post</button>', '', 'cmt-form') ?>
  </div>
</article>
<?php
    return ob_get_clean();
}
