# Catalog Marketplace Implementation Plan

## Problem and approach

Build a focused game-key marketplace without administrative or seller-management surfaces. Laravel REST API and PostgreSQL will own catalog, offer, inventory, order, Stripe, and key-allocation rules. React/Vite will keep the cart in local storage and treat the API as the source of truth for prices and availability.

The proposed design:

- Use Laravel Sanctum bearer tokens for authentication.
- Store the cart in browser local storage; do not create server-side cart records.
- Use Stripe-hosted Checkout Sessions.
- Show purchased keys only on the authenticated order-details page.
- Seed sellers, products, offers, homepage blocks, and keys for development.
- Keep all write-side business logic in Laravel services and expose reads through API resources.

## Data model

### Users

`users`

- `id`
- `name`
- `email` (unique)
- `password`
- `email_verified_at` nullable
- `remember_token` nullable
- timestamps

Authentication is bearer-token based. Email verification is not required unless it is added explicitly later.

### Sellers

`sellers`

- `id`
- `name`
- `slug` (unique)
- `status` enum: `active`, `inactive`
- timestamps

There is no seller account or seller dashboard in scope. Sellers are seeded and read-only catalog entities.

### Products

`products`

- `id`
- `name`
- `slug` (unique)
- `platform`
- `description`
- `image_url`
- `status` enum: `draft`, `active`, `archived`
- timestamps

`platform` is required catalog metadata, for example `steam`, `xbox`, `playstation`, or `pc`. PostgreSQL `pg_trgm` supports typo-tolerant name search. The search index should target normalized name and slug values.

### Offers

`offers`

- `id`
- `product_id` foreign key to `products`
- `seller_id` foreign key to `sellers`
- `price_minor` unsigned/big integer
- `currency` fixed ISO code, initially `USD`
- `region` ISO/region code, non-null, default `GLOBAL`
- `status` enum: `active`, `inactive`
- timestamps

Every offer belongs to one product and one seller. Enforce one active offer per product/seller/region/currency combination with a partial unique index. Region and currency are required in the order offer snapshot to avoid cross-region or mixed-currency checkout.

The API should calculate availability from keys, not a denormalized stock count. This prevents stale inventory. A `COUNT` by key status is only a read optimization if a later load test justifies it.

### Keys

`keys`

- `id`
- `offer_id` foreign key to `offers`
- `encrypted_code` text
- `code_hash` string (unique; used to detect duplicate source keys)
- `status` enum: `available`, `reserved`, `sold`
- `reserved_until` timestamp nullable
- `order_item_id` nullable foreign key to `order_items`
- timestamps

The plaintext key must never be persisted or returned before payment. Laravel encryption can protect `encrypted_code`. `code_hash` must be an HMAC of the normalized source key using a server secret, for example `hash_hmac('sha256', $normalizedCode, config('app.key'))`; it is not a plain or unsalted hash. The unique constraint detects duplicate source keys without storing a useful reversible identifier.

Set `reserved_until` to the Stripe Checkout Session `expires_at` value when reserving a key. The session expires after 31 minutes, and `reserved_until` stores the same timestamp. Clear `reserved_until` when the reservation succeeds to `sold` or fails and the key returns to `available`. A successful payment is the only transition from reserved to sold.

Do not expose `encrypted_code`, `code_hash`, or reserved/sold state outside the owning paid order.

### Orders

`orders`

- `id`
- `user_id` foreign key to `users`
- `status` enum: `pending`, `paid`, `failed`, `canceled`
- `currency`
- `subtotal_minor`
- `total_minor`
- `stripe_checkout_session_id` nullable, unique
- `stripe_payment_intent_id` nullable, unique
- timestamps

The pending order and order items are created before Stripe Checkout Session creation. The Stripe session and payment intent IDs support webhook idempotency. Session ID is nullable because it is assigned after Stripe succeeds. Amounts are integer minor units, never floats.

### Order items

`order_items`

- `id`
- `order_id`
- `offer_id`
- `product_id`
- `seller_id`
- `quantity`
- `unit_price_minor`
- `currency`
- `product_name_snapshot`
- `seller_name_snapshot`
- timestamps

Offer and seller identity are snapshot fields so historical orders remain readable after catalog changes. `quantity` equals the number of allocated keys. The maximum quantity is the current available-key count.

A separate pivot is unnecessary because each key already references `order_item_id`.

### Homepage banners

`home_banners`

- `id`
- `title` nullable
- `subtitle` nullable
- `image_url`
- `link_url` nullable
- `status` enum: `draft`, `active`
- `sort_position`
- timestamps

The API controls active banners and ordering. React renders the returned banner fields only.

### Homepage deals

`home_deals`

- `id`
- `product_id` foreign key to `products`
- `offer_id` foreign key to `offers`
- `label` nullable
- `status` enum: `draft`, `active`
- `sort_position`
- timestamps

Enforce a unique active `(product_id, offer_id)` combination as needed. The API resolves the current product and offer snapshot; React renders only the returned deal payload. Bestsellers have no separate table and are derived in the bestsellers service from paid order items.

## Relationships and edge cases

- User has many orders.
- Product has many offers and can appear in active homepage deal records.
- Seller has many offers.
- Offer belongs to one product and seller and has many keys.
- Order belongs to one user and has many order items.
- Order item belongs to an order, offer, product, and seller snapshots, and has many keys.
- Key belongs to an offer and can optionally belong to an order item.

Important invariants:

- Checkout creates and validates the pending order and order items in one transaction, then locks candidate available keys with PostgreSQL `SELECT ... FOR UPDATE SKIP LOCKED` and reserves the whole requested quantity. Insufficient stock rolls back the full order transaction.
- Reservations set `status=reserved`, `reserved_until` to the same timestamp used as Stripe `expires_at`, and `order_item_id` in the same transaction. All requested quantities for an order must be reserved atomically; partial reservations do not remain when the transaction rolls back.
- The transaction commits before the Stripe Checkout Session is called. `stripe_checkout_session_id` remains nullable until Stripe succeeds.
- Set Stripe Checkout `expires_at` to 31 minutes from creation and set every reserved key's `reserved_until` to that exact timestamp.
- If Stripe session creation fails, mark the pending order failed/canceled and release all reserved keys by setting `status=available`, `order_item_id=null`, and `reserved_until=null`.
- At the start of every checkout, clean up expired reservations. Before releasing a key, retrieve the matching Stripe Checkout Session and inspect `payment_status`; never release if `payment_status=paid`. Paid sessions must remain paid and their keys must become sold or remain sold.
- There is no cron or scheduled cleanup. Expired reservations are cleaned only as part of the checkout-start path.
- Releasing a key sets `status=available`, `order_item_id=null`, and `reserved_until=null`.
- `checkout.session.completed` converts only the matching reserved keys to `sold` and clears `reserved_until` only when `payment_status=paid`. If Stripe reports completion after a cleanup or expiry race, the order and key states must remain consistent and paid keys must never be released.
- Stripe Checkout accepts card payments only.
- Cart preview revalidates prices, offer status, region/currency compatibility, and availability.
- A Stripe webhook is idempotent and race-safe. Payment, key-allocation, and order updates happen in a transaction.
- Checkout success does not grant keys unless the matching webhook receives `checkout.session.completed` and confirms `payment_status=paid`.
- A key can have only one sold/reserved association; a database foreign key and status transitions enforce this.
- Missing, duplicate, or stale webhook events must not alter a paid order twice.
- A canceled or failed payment does not mark a key sold.
- Mixed currencies and sellers are allowed only if the line items all share the order currency and Stripe session is configured consistently.
- Deleting or changing a product/seller is avoided because historical names and keys may refer to it; use status/archive fields.
- Search is scoped to active products and active offers; products without an active offer can be hidden.
- Fuzzy search uses PostgreSQL trigram similarity plus exact/prefix matching. Short queries require exact/prefix matches to reduce noise.

## API endpoints

All endpoints use `/api`; protected endpoints use bearer authentication.

### Authentication

- `POST /auth/register`
- `POST /auth/login`
- `POST /auth/logout` protected
- `GET /auth/me` protected

Authentication responses should include the user and a Sanctum plain-text token from login/register. Logout revokes the current token.

### Home and catalog

- `GET /home/banners`
- `GET /home/bestsellers`
- `GET /home/deals`
- `GET /products?q=&platform=&region=&min_price=&max_price=&sort=&page=&per_page=`
- `GET /products/{slug}`

`GET /home/banners` is backed by a dedicated `BannersService` and returns active, ordered banner resources.

`GET /home/bestsellers` is backed by a dedicated `BestsellersService` and derives active products from paid order items, ordered by sold quantity.

`GET /home/deals` is backed by a dedicated `DealsService` and returns active, ordered deal resources backed by the minimum `home_deals` schema.

React renders the returned homepage payloads without hardcoded homepage content or a shared `/home` contract.

`GET /products` supports typo-tolerant `q`, `platform`, `region`, minimum and maximum offer price filters, sorting, and pagination. Region defaults to `GLOBAL` for offers and can be filtered explicitly. Sorting values are `price_asc`, `price_desc`, `name`, and `newest`. It returns products that have active offers matching the filters. `GET /products/{slug}` includes active offers, each seller, price, currency, region, and available-key count. It must not include key codes or key identifiers.

### Local-cart validation

- `POST /cart/preview`

Request: offer IDs and quantities.

The response contains revalidated line items, current prices, availability, currency, total, and validation errors. This endpoint does not create a cart or reserve keys. The localStorage cart remains the browser state.

If a cart item has expired or changed, the response must return structured validation errors and an updated line representation rather than silently accepting stale values.

### Checkout and Stripe

- `POST /checkout/sessions` protected
- `POST /stripe/webhook`
- `GET /checkout/sessions/{sessionId}` protected

`POST /checkout/sessions` accepts the local-cart contents and first cleans up expired reservations. It then uses one transaction to create the pending order and order items, lock and reserve keys with `FOR UPDATE SKIP LOCKED`, and commit. After the transaction, it creates a Stripe Checkout Session configured for card payments only with 31-minute expiry. The session ID is stored only after Stripe succeeds. If Stripe fails, the keys are released and the order is marked failed/canceled.

`GET /checkout/sessions/{sessionId}` is limited to the authenticated order owner and returns pending/paid/canceled status. It must not reveal keys unless the order is paid.

`POST /stripe/webhook` verifies the Stripe signature and processes only supported events: `checkout.session.completed` and `checkout.session.expired`. It checks `payment_status=paid` before marking an order paid or converting reserved keys to sold. Refund/payment-failure handling is out of scope. Checkout expiration processing releases reserved keys only after checking Stripe session payment status and only when it is not paid.

### Orders

- `GET /orders` protected
- `GET /orders/{id}` protected
- `GET /orders/{id}/keys` protected

The order collection is paginated and contains summary fields only. The order detail contains line snapshots and status. The keys endpoint returns decrypted codes only when the authenticated owner has a paid order; all other states return no keys.

### Seed-only seller access

No public seller list or seller detail endpoint is required for this scope. Seller names are nested on product offers.

## Response conventions

- Laravel API resources wrap all successful model responses.
- Validation errors use Laravel Form Request status `422` with field and line-specific messages.
- Authentication errors use `401`; ownership or record visibility failures use `403` or `404` consistently.
- Stripe and webhook failures return logs and safe API messages; raw Stripe secrets or internal IDs must not leak.
- Pagination follows a consistent `{data, meta, links}` shape.

## Implementation status (2026-12-29)

- **Milestone 1 — complete; Render image build remains unverified locally because Docker is unavailable.**
  - Already present from the catalog implementation: Laravel and React/Vite scaffolds, PostgreSQL defaults and PostgreSQL test configuration, Laravel `APP_KEY` encryption support, API resources/Form Requests, PostgreSQL feature-test setup, local README, and `pg_trgm` creation in the catalog migration.
  - Added Sanctum bearer-token support and its token-table migration, a database-aware `GET /api/health`, a React database-health indicator, configurable CORS, a Render Dockerfile/Blueprint with startup migration and seeding, and a Vercel SPA rewrite.
  - Deployment documentation now covers Neon connection/extension permissions, Render secrets and startup, and Vercel API/CORS configuration.
  - Verified PostgreSQL 18 migration and seeding, `pg_trgm`, health success/failure, Sanctum token creation, catalog feature tests, local API/frontend routes, CORS preflight, frontend build/lint, and PHP formatting.
- **Milestone 2 — complete.** Catalog/search/product page, PostgreSQL trigram search, filters, sorting, pagination, and multi-seller detail are implemented and covered by PostgreSQL feature tests. Per request, key data and stock counts remain deferred to milestone 3.
- **Milestones 3 and 4 — pending.**

## Milestones

1. **Skeleton and deploy — complete**
   - Scaffold Laravel `/backend` and React/Vite `/frontend`.
   - Configure PostgreSQL, Sanctum, encrypted secrets, API resources, Form Requests, and base feature-test setup.
   - Add migrations and seeders only for entities introduced by this milestone.
   - Establish deployment configuration, database health endpoint, and README setup/deployment instructions.

2. **Catalog, search, and product page — complete**
   - Add product/platform, offer/region, and seller migrations and seeders; defer key and stock schemas until milestone 3.
   - Implement typo-tolerant `GET /products` filtering, sorting, pagination, and `GET /products/{slug}`.
   - Enable PostgreSQL trigram support and relevant indexes.
   - Build catalog and product-detail React pages.
   - Test active/archived visibility, filters, sorting, search ranking, pagination, and resource shape.

3. **Auth, cart, checkout, keys, and order history — pending**
   - Implement register, login, logout, and current-user endpoints.
   - Add React bearer-token auth state and localStorage cart state.
   - Implement cart preview and transactional checkout with SKIP LOCKED reservations.
   - Configure card-only Stripe Checkout Sessions at 31 minutes, webhooks, paid-key allocation, and key release.
   - Implement order list, detail, and paid-key reveal endpoints and React pages.
   - Add reservation cleanup at checkout start and Stripe status checks before release.
   - Test auth, ownership, cart validation, oversell protection, Stripe state transitions, and webhook idempotency.

4. **Homepage, styling, tests, and README — pending**
   - Add homepage banner/deal migrations and seeders only as needed.
   - Implement dedicated `BannersService`, `BestsellersService`, and `DealsService` endpoints.
   - Build and style the homepage and remaining responsive React UI.
   - Keep React rendering entirely data-driven from API resources.
   - Complete endpoint feature tests, the frontend build, Stripe test flows, and race-sensitive verification.
   - Finish README setup, test commands, environment variables, seed credentials, and deploy steps without committing secrets.

