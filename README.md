# PesoPlate

## Setup
1. Create a Supabase project. In **SQL Editor** run, in order: `database/001_schema.sql`, `002_seed.sql`, `003_recipes.sql`, `004_products.sql`, `005_store_prices.sql`, `006_features.sql`, `007_profile.sql`.
2. Copy `.env.example` to `.env` and fill it in.
3. PHP 8.1+ with `pdo_pgsql` and `curl`.
4. `php -S localhost:8000 -t public`
5. Supabase > Authentication > Providers > Email: turn **Confirm email** off while developing.
6. Check http://localhost:8000/health.php, then sign up at /signup.php.

## Deploying (Render + Supabase)

1. Create a Supabase project. In **SQL Editor** run, in order: `database/001_schema.sql`, `002_seed.sql`, `003_recipes.sql`, `004_products.sql`, `005_store_prices.sql`, `006_features.sql`, `007_profile.sql`.
2. In Render, create a new **Web Service** from this repo (Docker). Render will build the `Dockerfile`.
3. Set the environment variables listed in `.env.example` (use the Supabase **Session pooler** connection string for `DB_*`, and your project URL/keys for `SUPABASE_*`). Set `APP_ENV=production`.
4. Render's health check hits `/health.php`.

## Notes
- Lowest supported budget is 50 pesos per meal (150 a day, 1,050 a week). See `MIN_MEAL_BUDGET` in `src/recipes.php`.
- Recipe costs come from the source article's 2024 estimates. Rice is added at 10 pesos per person (`RICE_PER_PERSON`).
- Re-running `003_recipes.sql` replaces the recipes it seeded.
- `004_products.sql` loads branded SRPs from the DTI bulletin effective 11 May 2026. Update it when DTI issues a new bulletin.
- `005_store_prices.sql` loads 277 food listings (SM Markets, Robinsons, Puregold, SM Mart) from the supplied catalog. They are not official SRPs and are not confirmed for Cebu.
- Budget auto-adjust: if a recipe costs more than the meal budget, `recipe_cost()` in `src/recipes.php` trims it instead of hiding it. Order: protein (down to 50%), veggies (50%), rice (60%), then seasoning (75%). Floors are `TRIM_FLOOR`; ingredient types come from `ing_role()`. Pantry items are never trimmed. Recipes that still don't fit at the floors are left out. Turn it off in the planner with the "Shrink recipes to fit my budget" checkbox.
- Recipe photos: emails listed in `DEV_EMAILS` (comma separated) are developer accounts. They see an upload form on each recipe page (and a 📷 button on planner cards). Photos go to the `post-photos` Supabase bucket under `recipes/` and the URL is saved in `recipes.image_url`. Re-running `003_recipes.sql` deletes and re-creates the recipes, which also clears their photos. Keep **Confirm email** on in production so nobody can sign up with a developer email they don't own.
