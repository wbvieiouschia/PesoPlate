-- Feature tables: cooked recipes history, pantry, community feed.
create table if not exists cooked_recipes (
  id serial primary key,
  user_id uuid not null references profiles(id) on delete cascade,
  recipe_id int references recipes(id) on delete set null,
  title text not null,
  emoji text,
  date_cooked text,
  actual_cost numeric(10,2),
  servings int not null default 2,
  source_name text,
  source_url text,
  notes text,
  posted boolean not null default false,
  created_at timestamptz not null default now()
);
create table if not exists pantry_items (
  id serial primary key,
  user_id uuid not null references profiles(id) on delete cascade,
  ingredient_id int references ingredients(id) on delete set null,
  name text not null,
  qty_text text,
  expires_in_days int,
  status text,
  created_at timestamptz not null default now()
);
create table if not exists community_posts (
  id serial primary key,
  user_id uuid not null references profiles(id) on delete cascade,
  title text not null,
  forum text,
  source_name text,
  source_url text,
  cost_total numeric(10,2),
  servings int not null default 2,
  swap_callout text,
  caption text,
  photo_url text,
  rating numeric(3,2) default 5.0,
  likes_count int not null default 0,
  made_this_count int not null default 0,
  created_at timestamptz not null default now()
);
create table if not exists post_comments (
  id serial primary key,
  post_id int not null references community_posts(id) on delete cascade,
  user_id uuid not null references profiles(id) on delete cascade,
  author_name text,
  text text not null,
  created_at timestamptz not null default now()
);
alter table cooked_recipes enable row level security;
alter table pantry_items enable row level security;
alter table community_posts enable row level security;
alter table post_comments enable row level security;
drop policy if exists "own cooked" on cooked_recipes;
create policy "own cooked" on cooked_recipes for all using (auth.uid() = user_id) with check (auth.uid() = user_id);
drop policy if exists "own pantry" on pantry_items;
create policy "own pantry" on pantry_items for all using (auth.uid() = user_id) with check (auth.uid() = user_id);
drop policy if exists "public read posts" on community_posts;
create policy "public read posts" on community_posts for select using (true);
drop policy if exists "own posts" on community_posts;
create policy "own posts" on community_posts for all using (auth.uid() = user_id) with check (auth.uid() = user_id);
drop policy if exists "public read comments" on post_comments;
create policy "public read comments" on post_comments for select using (true);
drop policy if exists "own comments" on post_comments;
create policy "own comments" on post_comments for all using (auth.uid() = user_id) with check (auth.uid() = user_id);