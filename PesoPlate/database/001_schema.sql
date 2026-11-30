-- PesoPlate MVP schema. Run in Supabase > SQL Editor.

create table profiles (
  id uuid primary key references auth.users(id) on delete cascade,
  display_name text,
  situation text check (situation in ('dorm_student','family','solo','other')),
  dietary text[] not null default '{}',
  allergies text[] not null default '{}',
  equipment text[] not null default '{}',
  weekly_budget numeric(10,2),
  created_at timestamptz not null default now()
);

create table ingredients (
  id serial primary key,
  name text not null unique,
  unit text not null,
  category text
);

create table ingredient_prices (
  id serial primary key,
  ingredient_id int not null references ingredients(id) on delete cascade,
  srp_min numeric(10,2) not null,
  srp_max numeric(10,2) not null,
  region text not null default 'PH',
  source text,
  updated_at date not null default current_date,
  check (srp_max >= srp_min)
);
create index on ingredient_prices (ingredient_id, updated_at desc);

-- Recipes come from real sources, always with credit and a link
create table recipes (
  id serial primary key,
  title text not null,
  source_name text not null,
  source_url text not null,
  image_url text,
  cook_time_min int,
  base_servings int not null default 1,
  equipment text[] not null default '{}',
  dietary text[] not null default '{}',
  allergens text[] not null default '{}',
  created_at timestamptz not null default now()
);

create table recipe_ingredients (
  id serial primary key,
  recipe_id int not null references recipes(id) on delete cascade,
  ingredient_id int not null references ingredients(id),
  quantity numeric(10,3) not null default 0,
  unit text not null default '',
  est_cost numeric(8,2) not null default 0,
  unique (recipe_id, ingredient_id)
);

create table grocery_lists (
  id serial primary key,
  user_id uuid not null references profiles(id) on delete cascade,
  name text not null default 'My list',
  budget numeric(10,2),
  created_at timestamptz not null default now()
);

create table grocery_items (
  id serial primary key,
  list_id int not null references grocery_lists(id) on delete cascade,
  ingredient_id int references ingredients(id),
  custom_name text,
  quantity numeric(10,3) not null default 1,
  srp_estimate numeric(10,2),
  actual_price numeric(10,2),
  checked boolean not null default false
);

-- Row Level Security
alter table profiles enable row level security;
alter table grocery_lists enable row level security;
alter table grocery_items enable row level security;
alter table ingredients enable row level security;
alter table ingredient_prices enable row level security;
alter table recipes enable row level security;
alter table recipe_ingredients enable row level security;

create policy "own profile" on profiles for all using (auth.uid() = id) with check (auth.uid() = id);
create policy "own lists" on grocery_lists for all using (auth.uid() = user_id) with check (auth.uid() = user_id);
create policy "own items" on grocery_items for all
  using (exists (select 1 from grocery_lists l where l.id = list_id and l.user_id = auth.uid()))
  with check (exists (select 1 from grocery_lists l where l.id = list_id and l.user_id = auth.uid()));
create policy "public read" on ingredients for select using (true);
create policy "public read" on ingredient_prices for select using (true);
create policy "public read" on recipes for select using (true);
create policy "public read" on recipe_ingredients for select using (true);
