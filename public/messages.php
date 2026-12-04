<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/feed_view.php';
require_login();
$user = current_user();
$me = $user['id'];
$mine = get_profile($me);
if (!$mine || !$mine['situation']) redirect('/onboarding.php');

function pname(?array $p): string {
    return trim((string)($p['display_name'] ?? '')) ?: (trim((string)($p['username'] ?? '')) ?: 'PesoPlate cook');
}

$with = (string)($_GET['id'] ?? '');
if ($with !== '' && !preg_match('/^[0-9a-f-]{36}$/i', $with)) $with = '';
if ($with === $me) redirect('/messages.php');

$error = null;

// Send a message.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $to = (string)($_POST['to'] ?? '');
    $body = trim((string)($_POST['body'] ?? ''));
    if (!preg_match('/^[0-9a-f-]{36}$/i', $to) || $to === $me || !get_profile($to)) {
        redirect('/messages.php');
    }
    if ($body !== '' && mb_strlen($body) <= 1000) {
        try {
            db()->prepare('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?,?,?)')->execute([$me, $to, $body]);
        } catch (Throwable $e) {
            error_log('message send failed: ' . $e->getMessage());
            $error = 'Messages need database/011_messages.sql to be run in Supabase.';
        }
    }
    if (!$error) redirect('/messages.php?id=' . urlencode($to) . '#end');
    $with = $to;
}

$other = $with !== '' ? get_profile($with) : null;
if ($with !== '' && !$other) { http_response_code(404); page_head('Not found', 'app'); echo '<p>That person does not exist. <a href="/messages.php">Back to messages</a></p>'; page_foot(); exit; }

$thread = []; $convos = [];
try {
    if ($other) {
        db()->prepare('UPDATE messages SET read_at = now() WHERE recipient_id=? AND sender_id=? AND read_at IS NULL')->execute([$me, $with]);
        $s = db()->prepare('SELECT * FROM (SELECT * FROM messages WHERE (sender_id=? AND recipient_id=?) OR (sender_id=? AND recipient_id=?) ORDER BY created_at DESC LIMIT 200) t ORDER BY created_at');
        $s->execute([$me, $with, $with, $me]);
        $thread = $s->fetchAll();
    } else {
        $s = db()->prepare("SELECT DISTINCT ON (partner) partner, body, created_at, sender_id, read_at FROM (
                SELECT CASE WHEN sender_id=? THEN recipient_id ELSE sender_id END AS partner, body, created_at, sender_id, read_at
                FROM messages WHERE sender_id=? OR recipient_id=?) m
            ORDER BY partner, created_at DESC");
        $s->execute([$me, $me, $me]);
        $convos = $s->fetchAll();
        usort($convos, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
        foreach ($convos as &$c) { $c['profile'] = get_profile((string)$c['partner']); }
        unset($c);
    }
} catch (Throwable $e) {
    error_log('messages load failed: ' . $e->getMessage());
    $error = $error ?: 'Messages need database/011_messages.sql to be run in Supabase.';
}

page_head($other ? pname($other) : 'Messages', 'app');
?>
<div class="msg">
<?php if ($other): $oname = pname($other); ?>
  <section class="card msg-box">
    <header class="msg-head">
      <a class="msg-back" href="/messages.php" aria-label="All messages">←</a>
      <a class="msg-who" href="/profile.php?id=<?= h($with) ?>"><?= avatar_html($oname, $other['avatar_url'] ?? null, 'sm') ?><b><?= h($oname) ?></b></a>
    </header>
    <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
    <div class="msg-list">
      <?php if (!$thread && !$error): ?><p class="hint msg-empty">No messages yet. Say hi to <?= h($oname) ?>!</p><?php endif; ?>
      <?php foreach ($thread as $m): $mineMsg = $m['sender_id'] === $me; ?>
        <div class="msg-row<?= $mineMsg ? ' me' : '' ?>">
          <p class="msg-bubble"><?= nl2br(h($m['body'])) ?></p>
          <small><?= h(date('M j, g:i a', strtotime($m['created_at']))) ?></small>
        </div>
      <?php endforeach; ?>
      <span id="end"></span>
    </div>
    <form method="post" action="/messages.php?id=<?= h($with) ?>" class="msg-form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="to" value="<?= h($with) ?>">
      <input type="text" name="body" maxlength="1000" placeholder="Write a message…" autocomplete="off" required>
      <button class="btn">Send</button>
    </form>
  </section>
<?php else: ?>
  <section class="card msg-box">
    <h2 class="msg-title">Messages</h2>
    <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if (!$convos && !$error): ?><p class="hint msg-empty">No conversations yet. Open someone’s profile and tap Message.</p><?php endif; ?>
    <?php foreach ($convos as $c): $pp = $c['profile']; $pn = pname($pp); $unread = $c['sender_id'] !== $me && !$c['read_at']; ?>
      <a class="msg-convo<?= $unread ? ' unread' : '' ?>" href="/messages.php?id=<?= h((string)$c['partner']) ?>">
        <?= avatar_html($pn, $pp['avatar_url'] ?? null) ?>
        <span><b><?= h($pn) ?></b><small><?= $c['sender_id'] === $me ? 'You: ' : '' ?><?= h(mb_strimwidth((string)$c['body'], 0, 70, '…')) ?></small></span>
      </a>
    <?php endforeach; ?>
  </section>
<?php endif; ?>
</div>
<?php page_foot(); ?>
