-- Profile: username + display name edits.
alter table profiles add column if not exists username text unique;
alter table profiles add column if not exists avatar_url text;