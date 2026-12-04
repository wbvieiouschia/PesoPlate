<?php
// Header notifications + messages: counts, the event query, and the two icon buttons.

function notif_name(?array $p): string {
    return trim((string)($p['display_name'] ?? '')) ?: (trim((string)($p['username'] ?? '')) ?: 'Someone');
}

// Everything other people did that involves me, newest first (5 args: my id, once per branch).
function notif_union(): string {
    return "SELECT 'follow'::text AS kind, f.follower_id AS actor, NULL::int AS post_id, NULL::text AS title, f.created_at
              FROM follows f WHERE f.followee_id = ?
            UNION ALL
            SELECT 'like', l.user_id, p.id, p.title, l.created_at
              FROM post_likes l JOIN community_posts p ON p.id = l.post_id WHERE p.user_id = ? AND l.user_id <> p.user_id
            UNION ALL
            SELECT 'comment', c.user_id, p.id, p.title, c.created_at
              FROM post_comments c JOIN community_posts p ON p.id = c.post_id WHERE p.user_id = ? AND c.user_id <> p.user_id
            UNION ALL
            SELECT 'made', m.user_id, p.id, p.title, m.created_at
              FROM post_made m JOIN community_posts p ON p.id = m.post_id WHERE p.user_id = ? AND m.user_id <> p.user_id
            UNION ALL
            SELECT 'save', s.user_id, p.id, p.title, s.created_at
              FROM post_saves s JOIN community_posts p ON p.id = s.post_id WHERE p.user_id = ? AND s.user_id <> p.user_id";
}

// ['notifs' => unseen notifications, 'msgs' => unread messages]. Never throws.
function notif_counts(string $uid, ?array $profile): array {
    $out = ['notifs' => 0, 'msgs' => 0];
    $seen = $profile['notif_seen_at'] ?? null;
    if ($seen) {
        try {
            $s = db()->prepare('SELECT COUNT(*) FROM (' . notif_union() . ') u WHERE u.created_at > ?');
            $s->execute([$uid, $uid, $uid, $uid, $uid, $seen]);
            $out['notifs'] = (int)$s->fetchColumn();
        } catch (Throwable $e) {}
    }
    try {
        $s = db()->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND read_at IS NULL');
        $s->execute([$uid]);
        $out['msgs'] = (int)$s->fetchColumn();
    } catch (Throwable $e) {}
    return $out;
}

function hd_buttons(array $c): string {
    $b = fn(string $panel, string $label, string $ic, int $n) =>
        '<button type="button" class="hd-ic" data-panel="' . $panel . '" aria-label="' . $label . '" aria-expanded="false" aria-controls="hd-panel">'
        . icon($ic, 20) . '<em class="hd-badge" data-badge="' . $panel . '"' . ($n > 0 ? '' : ' hidden') . '>' . ($n > 99 ? '99+' : $n) . '</em></button>';
    return $b('notifs', 'Notifications', 'bell', $c['notifs']) . $b('msgs', 'Messages', 'mail', $c['msgs']);
}
