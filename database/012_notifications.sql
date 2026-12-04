-- Notifications: remember when each cook last opened their notifications.
-- Notifications themselves are built from follows, likes, comments, "I made this" and saves.
-- Run once in the Supabase SQL editor (after 008_feed.sql and 011_messages.sql).
alter table profiles add column if not exists notif_seen_at timestamptz not null default now();
