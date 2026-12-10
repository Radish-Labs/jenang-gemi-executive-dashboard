# Zero Foods hub store: one cart for ZERO, ZFIT and Jenang Gemi

`/api/zerofoods-commerce/` is the store behind zerofoods.id. A shopper fills one
cart with products from any brand, pays once through Duitku, and gets one parcel
through Biteship. Deploying this code opens nothing: checkout stays off until
`zerofoods_commerce_enabled` is set to `true`.

The older ZERO-only checkout (`/api/zero-commerce/`, see `ZERO_COMMERCE_SETUP.md`)
keeps working unchanged. Both use the same Duitku and Biteship settings.

## What happens to an order

1. The site reads `GET ?action=catalog`. Product pages (text, ingredients, lab
   report, photos) come from `zerofoods_products`. Prices, stock and discounts
   come from each brand's existing store tables, so the hub can never show a
   price the brand store does not have.
2. `GET ?action=areas&q=...` finds the shopper's area. `POST ?action=voucher`
   checks a code. `POST ?action=rates` returns courier prices, each with a signed
   quote that is good for 15 minutes.
3. `POST ?action=checkout` works every price out again on the server, refuses a
   quote that no longer matches the cart, writes one `website_orders` row per
   brand store (`zero_website` for ZERO and ZFIT, `jenang_gemi_website` for
   Jenang Gemi) so each brand's sales and COGS stay separate, and returns the
   Duitku payment link.
4. Duitku calls `POST ?action=duitku_callback`. The call must come from a Duitku
   address, carry Duitku's signature and match the order's amount. Only then is
   the order marked paid and the courier booked.
5. Biteship calls `POST ?action=biteship_webhook` with status, price and waybill
   updates.
6. The shopper follows the parcel on `GET ?action=track` (order number plus the
   link token or the checkout phone). The page closes 24 hours after delivery and
   answers 410 from then on.
7. Staff print `GET ?action=label&order=ZF-...` (A5) once the courier is booked.

If the courier cannot be booked when the payment arrives, the order stays paid,
the reason is stored on the order and written to the server log, and
`POST ?action=admin_retry_shipment` books it again.

## Settings

Add to the git-ignored `config.runtime.php` on the server (or as environment
variables, shown in brackets). `config.local.php` is tracked in git, so no
secret goes there.

```php
<?php
return [
    // The hub's own switch. Leave it out (or 'false') until everything below is ready.
    'zerofoods_commerce_enabled' => 'true',                    // JG_ZEROFOODS_COMMERCE_ENABLED
    'zerofoods_public_site_url' => 'https://zerofoods.id',     // JG_ZEROFOODS_PUBLIC_SITE_URL
    'zerofoods_api_url' => 'https://admin.jenanggemi.com/api/zerofoods-commerce/', // JG_ZEROFOODS_API_URL

    // Optional. Other websites whose browsers may call the public routes, comma separated.
    // zerofoods.id, every *.zerofoods.id and jenanggemi.com are always allowed.
    'zerofoods_extra_origins' => '',                           // JG_ZEROFOODS_EXTRA_ORIGINS

    // Optional. Minutes a Duitku payment page stays open (5 to 1440, default 60).
    'zerofoods_payment_expiry_minutes' => '60',                // JG_ZEROFOODS_PAYMENT_EXPIRY_MINUTES

    // Packed weights in grams for anything the ZERO table below does not cover.
    // A key is "store:item_key", an item_key, or a size label without spaces.
    'zerofoods_shipping_weights_json' => json_encode([         // JG_ZEROFOODS_SHIPPING_WEIGHTS_JSON
        'jenanggemi:bubur:original:10sachet' => 350,
        '30sachet' => 820,
    ]),
];
```

Shared with the ZERO checkout, and described in `ZERO_COMMERCE_SETUP.md`:
`zero_commerce_mode` (`sandbox` or `production`), `zero_commerce_signing_secret`
(32 or more characters), `zero_shipping_weights_json`, `duitku_merchant_code`,
`duitku_merchant_key`, `duitku_callback_ip_allowlist`, `biteship_api_token`,
`biteship_origin_area_id`, `biteship_origin_contact_name`,
`biteship_origin_contact_phone`, `biteship_origin_address`, `biteship_couriers`,
`biteship_webhook_header`, `biteship_webhook_secret`.

`GET ?action=admin_overview` (dashboard sign-in or GOD key) returns a
`readiness` list that names every setting still missing and every product size
on sale that has no weight. It never returns a secret.

### Weights

In `sandbox` a sachet box without a weight gets an estimate so testing is not
blocked. In `production` nothing is guessed: a product without a weight cannot be
quoted or shipped, and the shopper is told so. Weigh every packed size before
going live.

### Biteship webhook

Biteship keeps one webhook address per account. Point it at

```
https://admin.jenanggemi.com/api/zerofoods-commerce/?action=biteship_webhook
```

with the header named in `biteship_webhook_header` set to
`biteship_webhook_secret`. That address handles hub orders and passes older
ZERO website orders on to the ZERO checkout, and the old address
(`/api/zero-commerce/?action=biteship_webhook`) does the same the other way
round, so either one works.

### Duitku

Nothing to change in the Duitku dashboard: each payment carries its own callback
address. Test with sandbox credentials first; `zero_commerce_mode` chooses the
sandbox or live Duitku address.

## Vouchers

Hub vouchers live in `zerofoods_vouchers`, saved through
`POST ?action=admin_voucher_save`. A code is stored only as a hash and shown as a
hint. Each has a percentage, a date range, a scope (all stores, ZERO and ZFIT
only, or Jenang Gemi only), an optional minimum spend and an optional number of
uses. The older single ZERO event voucher still works, for ZERO products only.

A use is counted when the order is paid, so a code with a limit can go slightly
over it if several shoppers start a checkout at the same moment.

## Who may call what

- Shoppers' browsers: only from zerofoods.id, its subdomains, jenanggemi.com and
  `zerofoods_extra_origins`. Each visitor address is limited per 15 minutes:
  20 voucher checks, 40 rate requests, 12 checkouts, 12 phone lookups of an order.
- Dashboard routes (`admin_*`, `label`): a dashboard sign-in (with its CSRF token
  on changes) or the GOD key.
- `duitku_callback` and `biteship_webhook`: only the provider's own proof. The
  GOD key cannot fake a payment.

Every route, with its inputs, is in the GOD route list (`/god/` or
`GET /api/god/apis`).

## Tables

Created on first use.

- Main database: `zerofoods_checkouts`, `zerofoods_checkout_orders`,
  `zerofoods_shipment_events`, `zerofoods_reseller_inquiries`,
  `zerofoods_rate_limits`.
- SKU database: `zerofoods_products` (seeded once from
  `data/zerofoods-catalog-seed.json`), `zerofoods_vouchers`,
  `zerofoods_voucher_redemptions`.

## Tests

```
php tests/zerofoods-commerce-test.php
```

runs anywhere and checks the rules that need no database.

```
JG_TEST_MYSQL_HOST=127.0.0.1 JG_TEST_MYSQL_PORT=3306 \
JG_TEST_MYSQL_USER=... JG_TEST_MYSQL_PASSWORD=... \
php tests/zerofoods-commerce-http-test.php
```

runs the whole path on a real MySQL or MariaDB server: catalog, vouchers, rates,
checkout, payment, courier booking, tracking, label, dashboard routes and the
GOD key. It needs a user that may create and drop databases named
`zf_test_...`, creates two for the run and drops them afterwards. Duitku and
Biteship are stood in for by `tests/fixtures/zerofoods-http-prepend.php`, so no
real payment or shipment is made. Without `JG_TEST_MYSQL_HOST` it skips and says
so. Never point it at the live database server.
