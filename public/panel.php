<?php
// HTML fragments for the header dropdowns: ?type=notifs or ?type=msgs
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/layout.php';
require_once __DIR__ . '/../src/feed_view.php';
require_once __DIR__ . '/../src/notify.php';
if (!current_user()) { http_response_code(401); exit; }
$me = (string)current_user()['id'];
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$type = $_GET['type'] ?? '';

if ($type === 'notifs') {
    echo '<div class="hd-head"><b>Notifications</b></div>';
    try {
        $mine = get_profile($me);
        $seen = $mine['notif_seen_at'] ?? null;
        if (!$seen) throw new RuntimeException('no notif_seen_at');
        $s = db()->prepare('SELECT u.*, pr.display_name, pr.username, pr.avatar_url FROM (' . notif_union() . ') u
            LEFT JOIN profiles pr ON pr.id = u.actor ORDER BY u.created_at DESC LIMIT 20');
        $s->execute([$me, $me, $me, $me, $me]);
        $rows = $s->fetchAll();
        if (!$rows) echo '<p class="hd-empty">Nothing yet. Likes, comments and new followers will show up here.</p>';
        $verbs = ['like' => 'liked your post', 'comment' => 'commented on your post', 'made' => 'made your recipe', 'save' => 'saved your post'];
        foreach ($rows as $r) {
            $n = notif_name($r);
            $new = strtotime($r['created_at']) > strtotime((string)$seen);
            $href = $r['kind'] === 'follow' ? '/profile.php?id=' . urlencode((string)$r['actor']) : '/profile.php#post-' . (int)$r['post_id'];
            $text = $r['kind'] === 'follow'
                ? '<b>' . h($n) . '</b> started following you'
                : '<b>' . h($n) . '</b> ' . $verbs[$r['kind']] . ($r['title'] ? ' “' . h(mb_strimwidth((string)$r['title'], 0, 40, '…')) . '”' : '');
            echo '<a class="hd-item' . ($new ? ' new' : '') . '" href="' . h($href) . '">' . avatar_html($n, $r['avatar_url'] ?? null, 'sm')
               . '<span>' . $text . '<small>' . h(time_ago($r['created_at'])) . '</small></span></a>';
        }
        db()->prepare('UPDATE profiles SET notif_seen_at = now() WHERE id = ?')->execute([$me]);
    } catch (Throwable $e) {
        error_log('notifications failed: ' . $e->getMessage());
        echo '<p class="hd-empty">Notifications need database/012_notifications.sql to be run in Supabase.</p>';
    }
} elseif ($type === 'msgs') {
    echo '<div class="hd-head"><b>Messages</b></div>';
    try {
        $s = db()->prepare("SELECT DISTINCT ON (partner) partner, body, created_at, sender_id, read_at FROM (
                SELECT CASE WHEN sender_id=? THEN recipient_id ELSE sender_id END AS partner, body, created_at, sender_id, read_at
                FROM messages WHERE sender_id=? OR recipient_id=?) m ORDER BY partner, created_at DESC");
        $s->execute([$me, $me, $me]);
        $rows = $s->fetchAll();
        usort($rows, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
        $rows = array_slice($rows, 0, 8);
        if (!$rows) echo '<p class="hd-empty">No conversations yet. Open someone’s profile and tap Message.</p>';
        foreach ($rows as $r) {
            $p = get_profile((string)$r['partner']); $n = notif_name($p) === 'Someone' ? 'PesoPlate cook' : notif_name($p);
            $unread = $r['sender_id'] !== $me && !$r['read_at'];
            echo '<a class="hd-item' . ($unread ? ' new' : '') . '" href="/messages.php?id=' . h((string)$r['partner']) . '">' . avatar_html($n, $p['avatar_url'] ?? null, 'sm')
               . '<span><b>' . h($n) . '</b>' . ($r['sender_id'] === $me ? 'You: ' : '') . h(mb_strimwidth((string)$r['body'], 0, 50, '…'))
               . '<small>' . h(time_ago($r['created_at'])) . '</small></span></a>';
        }
    } catch (Throwable $e) {
        error_log('messages panel failed: ' . $e->getMessage());
        echo '<p class="hd-empty">Messages need database/011_messages.sql to be run in Supabase.</p>';
    }
    echo '<a class="hd-all" href="/messages.php">See all messages</a>';
} else {
    http_response_code(400);
}
