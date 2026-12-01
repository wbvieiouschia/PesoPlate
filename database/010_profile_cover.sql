-- Cover photo on profiles. (avatar_url already exists from 007_profile.sql.)
-- Run once in the Supabase SQL editor.
alter table profiles add column if not exists avatar_url text;
alter table profiles add column if not exists cover_url text;
