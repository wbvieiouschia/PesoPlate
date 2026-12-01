-- Feed: likes, saves, "I made this", follows, and a public bucket for post photos.
-- Run once in the Supabase SQL editor (after 006_features.sql and 007_profile.sql).

create table if not exists post_likes (
  post_id int  not null references community_posts(id) on delete cascade,
  user_id uuid not null references profiles(id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (post_id, user_id)
);
create table if not exists post_saves (
  post_id int  not null references community_posts(id) on delete cascade,
  user_id uuid not null references profiles(id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (post_id, user_id)
);
create table if not exists post_made (
  post_id int  not null references community_posts(id) on delete cascade,
  user_id uuid not null references profiles(id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (post_id, user_id)
);
create table if not exists follows (
  follower_id uuid not null references profiles(id) on delete cascade,
  followee_id uuid not null references profiles(id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (follower_id, followee_id),
  check (follower_id <> followee_id)
);

create index if not exists community_posts_created_idx on community_posts (created_at desc);
create index if not exists post_comments_post_idx on post_comments (post_id, created_at);

alter table post_likes enable row level security;
alter table post_saves enable row level security;
alter table post_made  enable row level security;
alter table follows    enable row level security;
drop policy if exists "own likes"   on post_likes;
create policy "own likes"   on post_likes for all using (auth.uid() = user_id)     with check (auth.uid() = user_id);
drop policy if exists "own saves"   on post_saves;
create policy "own saves"   on post_saves for all using (auth.uid() = user_id)     with check (auth.uid() = user_id);
drop policy if exists "own made"    on post_made;
create policy "own made"    on post_made  for all using (auth.uid() = user_id)     with check (auth.uid() = user_id);
drop policy if exists "own follows" on follows;
create policy "own follows" on follows    for all using (auth.uid() = follower_id) with check (auth.uid() = follower_id);

-- Public bucket for post photos (the app uploads with the service key).
insert into storage.buckets (id, name, public) values ('post-photos', 'post-photos', true)
on conflict (id) do nothing;
