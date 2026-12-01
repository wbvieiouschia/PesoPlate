-- Recipes created by people in the app (new_post.php > Create Recipe).
-- Run once in the Supabase SQL editor (after 008_feed.sql).
alter table recipes add column if not exists owner_id  uuid references profiles(id) on delete cascade;
alter table recipes add column if not exists is_shared boolean not null default false;

-- User recipes have no outside article to credit.
alter table recipes alter column source_url  drop not null;
alter table recipes alter column source_name drop not null;

create index if not exists recipes_owner_idx on recipes (owner_id);

-- Premade recipes have owner_id = null and stay visible to everyone (existing "public read" policy).
drop policy if exists "own recipes" on recipes;
create policy "own recipes" on recipes for all using (auth.uid() = owner_id) with check (auth.uid() = owner_id);
