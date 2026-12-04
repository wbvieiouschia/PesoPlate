-- "Active friends" on the feed: remember when each cook was last on the site.
-- Run once in the Supabase SQL editor.
alter table profiles add column if not exists last_seen_at timestamptz;
