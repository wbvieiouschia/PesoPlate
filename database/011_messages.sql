-- Direct messages between two cooks.
-- Run once in the Supabase SQL editor.
create table if not exists messages (
  id bigserial primary key,
  sender_id    uuid not null references profiles(id) on delete cascade,
  recipient_id uuid not null references profiles(id) on delete cascade,
  body text not null check (char_length(body) between 1 and 1000),
  created_at timestamptz not null default now(),
  read_at timestamptz,
  check (sender_id <> recipient_id)
);
create index if not exists messages_pair_idx on messages (sender_id, recipient_id, created_at desc);
create index if not exists messages_recipient_idx on messages (recipient_id, read_at);
alter table messages enable row level security;
drop policy if exists "own messages" on messages;
create policy "own messages" on messages for all
  using (auth.uid() = sender_id or auth.uid() = recipient_id)
  with check (auth.uid() = sender_id);
