# Playmarket

Playmarket is a Laravel API in `backend/` and a React/Vite catalog in `frontend/`. PostgreSQL is required; the catalog migration enables PostgreSQL's `pg_trgm` extension before creating the trigram indexes.

## Local setup

Requirements: PHP 8.3+, Composer, Node.js, PostgreSQL, and PHP's `pdo_pgsql` extension.

1. Create a local PostgreSQL database and copy `backend/.env.example` to `backend/.env`.
2. Set `DB_CONNECTION=pgsql` and the database connection values in `backend/.env`; set a local `APP_KEY` with `php artisan key:generate`.
3. Install and start the API:

   ```powershell
   cd backend
   composer install
   php artisan migrate --seed
   php artisan serve --host 127.0.0.1 --port 8000
   ```

4. In another terminal, start the catalog:

   ```powershell
   cd frontend
   npm install
   npm run dev
   ```

The local Vite server proxies `/api` to `http://127.0.0.1:8000`. Catalog filter/search parameters are kept in the URL. The header's database indicator checks `/api/health`.

## Catalog API

- `GET /api/health` checks the database and returns `200` when available or `503` when unavailable.
- `GET /api/products` accepts `q`, `platform`, `region`, `min_price`, `max_price`, `sort`, `page`, and `per_page`.
- `GET /api/products/{slug}` returns active offers from active sellers.
- Price filter values are decimal USD amounts (for example, `min_price=10.00`); API offer prices are returned in integer minor units.
- Sort values are `price_asc`, `price_desc`, `name`, and `newest`. Search defaults to relevance when no sort is supplied.
- PostgreSQL `pg_trgm` indexes support typo-tolerant matching of product names and slugs. Queries shorter than four characters use exact/prefix matching to reduce unrelated results.
- Keys and stock counts are not part of the catalog milestone.

## Tests

Feature tests use PostgreSQL, not SQLite. Point the test environment to a disposable database whose role can install `pg_trgm`:

```powershell
cd backend
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '5432'
$env:DB_DATABASE = 'eneba_test'
$env:DB_USERNAME = 'postgres'
$env:DB_PASSWORD = '<your-local-test-password>'
php artisan test
```

The frontend checks are `npm run build` and `npm run lint` from `frontend/`.

## Deploying to Neon, Render, and Vercel

### Neon (PostgreSQL)

1. Create a Neon project and production database.
2. Copy the connection string for the application. Keep SSL enabled (`sslmode=require`) and do not commit it.
3. The Render blueprint uses `DB_URL` for the Neon connection string and `DB_CONNECTION=pgsql`.
4. The catalog migration runs `CREATE EXTENSION IF NOT EXISTS pg_trgm` before its trigram indexes. The runtime database role must be allowed to create the extension. If deploy logs show a permission error, connect to the database as its owner in the Neon SQL editor and run:

   ```sql
   CREATE EXTENSION IF NOT EXISTS pg_trgm;
   ```

   Confirm it with `SELECT extname FROM pg_extension WHERE extname = 'pg_trgm';`, then redeploy.

### Render (Laravel API)

1. Push this repository to GitHub and create a Render Blueprint from `render.yaml`.
2. In Render, set the unsynchronized values:
   - `DB_URL`: Neon connection string (with SSL required).
   - `APP_KEY`: generate a fresh key with `php artisan key:generate --show` inside `backend/`; keep it in Render's secret environment, never in the repository.
   - `APP_URL`: the Render API service's public HTTPS URL.
   - `CORS_ALLOWED_ORIGINS`: the Vercel production origin, and any preview origin you intend to use, comma-separated without paths or trailing slashes.
3. The Docker startup command runs `php artisan migrate --force`, then `php artisan db:seed --force`, then starts Apache. Render's health check uses `/api/health`. Keep the same `APP_KEY` across deployments so encrypted data stays decryptable.
4. Wait for the first deployment and confirm `/api/health` returns `{"status":"ok","checks":{"database":"ok"}}`.

### Vercel (React catalog)

1. Import the same Git repository as a Vercel project and set **Root Directory** to `frontend`.
2. Use the Vite defaults: install `npm install`, build `npm run build`, output directory `dist`.
3. Set `VITE_API_BASE_URL` to `https://<your-render-service>.onrender.com/api` (replace with your Render URL). This value is public and is embedded in the frontend build; do not put secrets in `VITE_*` variables.
4. Redeploy after setting the variable. Add the deployed Vercel origin to Render's `CORS_ALLOWED_ORIGINS`.
5. Test a direct refresh of a product URL and check that the header reports the database health.

The root `Dockerfile` is for the Render API only; deploy the frontend separately to Vercel.
