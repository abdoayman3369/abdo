# Retail accounting API

Laravel 13 JSON API for multi-store clothing retail: inventory, customer and manufacturer ledgers, invoices, returns, cash, and reports.

## Requirements

- PHP 8.4
- MySQL 8
- Composer

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Set MySQL credentials in `.env`, then:

```bash
php artisan migrate --seed
php artisan serve
```

Demo owner: `owner@nilewear.test` / `password`.

Authenticated store requests send `Authorization: Bearer <token>` and `X-Store-Id`. Invoice, payment, and settlement writes also send `Idempotency-Key`.

`GET /api/v1/auth/tokens` lists the current user's tokens. `DELETE /api/v1/auth/tokens/{id}` revokes one of them. Offset payments go through `POST /api/v1/settlements/offset`, including same-party مقاصة.

## Tests

Tests run against MySQL database `retail_api_test`:

```bash
php artisan test
```

## Docs

- OpenAPI: `openapi/openapi.yaml`
- Postman: `postman/retail-api.postman_collection.json`

## Balance labels

- Customer `current_balance` positive means **لينا**.
- Manufacturer `current_balance` positive means **علينا**.
- API resources also return `balance_label_ar`.
