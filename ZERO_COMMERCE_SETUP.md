# ZERO Commerce Sandbox Setup

This integration keeps the Biteship, Duitku and DOKU credentials on
`admin.jenanggemi.com`. The Official ZERO website only calls the public,
sanitized ZERO commerce routes.

The payment goes through Duitku unless `zero_payment_provider` says `doku`. The
next chapters describe Duitku. What is different with DOKU is in
[Payment through DOKU](#payment-through-doku).

## Flow

1. Browser searches `GET /api/zero-commerce/?action=areas`.
2. ZERO server calls Biteship `GET /v1/maps/areas`.
3. Browser requests `POST /api/zero-commerce/?action=rates`.
4. ZERO server validates SKUs, prices, vouchers, and configured weights, then
   calls Biteship `POST /v1/rates/couriers`.
5. Browser selects a signed 15-minute quote and requests
   `POST /api/zero-commerce/?action=checkout`.
6. ZERO server creates the website order and calls Duitku POP
   `POST /api/merchant/createInvoice`.
7. Duitku posts the verified payment result to
   `POST /api/zero-commerce/?action=duitku_callback`.
8. Only after a valid paid callback, ZERO calls Biteship `POST /v1/orders`.
9. Biteship posts `order.status`, `order.price`, and `order.waybill_id` events to
   `POST /api/zero-commerce/?action=biteship_webhook`.
10. An authenticated admin prints
   `GET /api/zero-commerce/?action=label&order=ORDER_ID` on A5.

Biteship does not provide a shipping-label API. The last endpoint is our own
label renderer built from the Biteship order response.

## Sandbox configuration

Add these values to the ignored deployment-only `config.runtime.php`:

```php
<?php
return [
    'zero_commerce_enabled' => 'true',
    'zero_commerce_mode' => 'sandbox',
    'zero_commerce_signing_secret' => 'generate-a-random-secret-at-least-32-characters',
    'zero_public_site_url' => 'https://zerofoods.id',
    'zero_commerce_api_url' => 'https://admin.jenanggemi.com/api/zero-commerce/',

    'biteship_api_token' => 'biteship_test.REPLACE_ME',
    'biteship_origin_area_id' => 'REPLACE_WITH_BITESHIP_AREA_ID',
    'biteship_origin_contact_name' => 'ZERO Fulfillment',
    'biteship_origin_contact_phone' => 'REPLACE_WITH_PICKUP_PHONE',
    'biteship_origin_address' => 'Jl. Jombor Tegal No.124 A, Sleman, Yogyakarta',
    'biteship_couriers' => 'jne,sicepat,anteraja,jnt,tiki',
    'biteship_webhook_header' => 'X-Zero-Webhook-Secret',
    'biteship_webhook_secret' => 'generate-a-random-webhook-secret',

    'duitku_merchant_code' => 'REPLACE_WITH_SANDBOX_MERCHANT_CODE',
    'duitku_merchant_key' => 'REPLACE_WITH_SANDBOX_MERCHANT_KEY',
    // Optional override. Defaults to Duitku's documented sandbox IPs.
    'duitku_callback_ip_allowlist' => '182.23.85.11,182.23.85.12,103.177.101.187,103.177.101.188',

    // Packed weights in grams. Replace every test estimate after weighing.
    'zero_shipping_weights_json' => json_encode([
        '5ml' => 30,
        '10ml' => 50,
        '30ml' => 100,
        '50ml' => 120,
        '100ml' => 220,
        '250ml' => 480,
        '550ml' => 900,
    ]),
];
```

The weights above are sandbox estimates, not approved production weights.
Weigh each packed SKU or size and replace them before production.

In the Biteship dashboard, add this HTTPS webhook:

```text
URL: https://admin.jenanggemi.com/api/zero-commerce/?action=biteship_webhook
Events: order.status, order.price, order.waybill_id
Headers Signature Key: X-Zero-Webhook-Secret
Headers Signature Secret: the random value in biteship_webhook_secret
```

The Biteship "Key" field is the HTTP header name; its "Secret" field is the
value sent in that header. Set the same header name and secret in
`config.runtime.php`. Use separate secrets for sandbox and production.
The endpoint returns HTTP 200 for Biteship's empty JSON installation probe;
non-empty shipment events still require the configured secret header.
Biteship webhook installation and shipment-status events do not require Duitku
credentials, so they can be tested while Duitku merchant verification is
pending.

Build the Official ZERO website with:

```dotenv
VITE_ZERO_COMMERCE_ENABLED=true
VITE_ZERO_COMMERCE_API_URL=https://admin.jenanggemi.com/api/zero-commerce/
```

## Sandbox test checklist

- Search at least one destination in Yogyakarta and one outside Java.
- Quote a single small bottle and a multi-bottle/carton order.
- Confirm the displayed total equals products + selected Biteship price.
- Confirm changing cart quantity invalidates the shipping quote.
- Complete a Duitku sandbox success, pending/close, failure, and expiry.
- Confirm the customer return page does not mark a payment paid by itself.
- Confirm one paid callback creates exactly one Biteship test order.
- Retry the same callback and confirm no second shipment is created.
- Replay each Biteship webhook event and confirm status, actual price, and
  waybill update without creating another shipment.
- Print the authenticated label at A5, 100% scale, with browser headers off.
- Scan the Code 128 waybill barcode and compare it to Biteship.
- Ask the test courier/Biteship support to confirm the custom A5 layout is
  accepted; use the dashboard-downloaded label if a courier requires its own
  official template.

## Payment through DOKU

The customer pays on DOKU's own page (DOKU Checkout). The money goes to the
owner of the DOKU account, which can be another company than ZERO Foods. The
customer reads that name before paying, and Executive keeps the money on that
name until it reaches our bank (Finance > Online payments).

### Before you start

Ask DOKU in writing whether this account may collect for `zerofoods.id`. As far
as we know, one account can hold several brands only when they belong to the
same company. Two companies need two accounts.

### Settings

Add these to `config.runtime.php`. The Biteship settings, the signing secret and
`zero_commerce_mode` above are used as well. The Duitku settings are not needed.

```php
    'zero_payment_provider' => 'doku',
    'doku_client_id' => 'REPLACE_WITH_CLIENT_ID',
    'doku_secret_key' => 'REPLACE_WITH_SECRET_KEY',
    // Who receives the money first. Customers read this name.
    'zero_payment_held_by' => 'EZkart',

    // Optional. How long a payment page stays open: 10 to 1440 minutes.
    'doku_payment_minutes' => '60',
    // Optional. Leave it out to offer everything that is active on the account.
    'doku_payment_methods' => 'QRIS,VIRTUAL_ACCOUNT_BCA',
```

`zero_commerce_mode` decides which DOKU is used: `sandbox` or `production`. Each
has its own Client ID and Secret Key. A missing or wrong setting closes the
checkout before an order is made, and the reason is in the PHP error log.

### Notification address

```text
https://admin.jenanggemi.com/api/zero-commerce/doku/
```

We send this address along with every payment, so nothing has to be changed in
the DOKU account, and the account owner's own notifications keep going where they
go today. DOKU must be able to reach it without a login, a redirect or a list of
allowed senders: the signature is the check. When DOKU gets no answer it sends
the message again. Its own pages differ on how often: three times within a day,
or six times within a week.

### What happens

1. The checkout makes the order and opens a payment page with the order number
   as invoice number. A second page for the same order gets `-2`, then `-3`.
   A number is never used twice.
2. The customer pays and comes back to `/payment-status`. Coming back proves
   nothing.
3. The order is paid when DOKU says so: in a message with a valid signature, or
   in its answer when we ask. The status page asks at most once a minute.
   "Check with DOKU" in Executive asks at once.
4. The courier is booked after that, once.

When a message never arrives and the customer does not come back either,
Executive asks DOKU itself, from five minutes after the payment page closed. No
scheduled task is needed: every visit does a little of it, after its own answer.
A visit is a customer in the checkout, a message from DOKU, or staff who open
Finance > Online payments. On a quiet day, opening that page is enough.

DOKU gets the products, the amount, and the customer's name, email and phone
number, but not the delivery address. From DOKU's messages we keep the invoice
number, the status, the amount, the way of paying and the date, but no names and
no account numbers.

Some payments wait for a person under Finance > Online payments:

| Stored as | What happened |
|---|---|
| `amount_differs` | Another amount came in. The order is not marked as paid. |
| `order_missing` | The order was removed, or it is not known here. |
| `paid_twice` | The order was already paid, on another page or by hand. |
| `refund_reported` | DOKU gave the money back or cancelled it. |

Each of them says what to do and has a "Done" button. After "Done" on another
amount, the customer can pay the order again. A paid order without a courier is
listed there as well, with "Book the courier" and "Sent another way".

### What the website can ask

All answers are JSON with `ok`. The first two work with Duitku too.

| Request | Answer |
|---|---|
| `GET ?action=options` | `provider`, `paid_through`, `mode`, `enabled` |
| `GET ?action=status&order=…&token=…` | `order` with the fields below |
| `POST ?action=pay_again` with `{"order", "token"}` | `checkout` with a `payment_url` |

- `state` is `waiting`, `paid`, `test_paid`, `expired` or `failed`.
- `payment_url` is empty when the page can no longer be used.
- `can_pay_again` tells whether to show "Pay again".
- `needs_help` means that another amount came in. The customer must not pay
  again and should contact us. It ends when staff press "Done".

When `checkout` or `pay_again` is refused, `code` says why. `start_again: true`
means that this order cannot be continued: the website has to use a new
`idempotency_key` and a new `public_token`.

| `code` | Meaning | `start_again` |
|---|---|---|
| `payment_unavailable` | DOKU did not open a page. Trying again is safe. | no |
| `busy` | The same order is being handled right now. | no |
| `cannot_check` | DOKU does not answer, and the last page may have been paid. | no |
| `order_paid` | Nothing left to pay. | no |
| `needs_help` | Another amount came in. | no |
| `checkout_changed` | Cart, address, courier or price differ from the first try. | yes |
| `order_too_old` | The order is older than 24 hours. | yes |
| `order_removed` | The order was removed in Executive. | yes |
| `too_many_tries` | 20 pages were opened for this order. | yes |
| `start_again` | DOKU was switched off in the meantime. | yes |

### Test payments

In sandbox mode a payment is stored as `test_paid`. The order stays unpaid: no
books, no stock, no courier.

Only on a test installation **with its own databases**, this makes test payments
behave like real ones, up to a Biteship test order:

```php
    'zero_test_payments_count' => 'true',
```

In sandbox mode the API also accepts a website on `http://localhost:5173`. Test
with that one. If the public website used the sandbox, real customers would
"pay" with test money.

### Without the internet

`tests/fixtures/fake-payment-company.php` stands in for DOKU and Biteship. It has
a test payment page with the buttons Pay, Pay a different amount, Fail and Let it
run out.

```bash
php tests/zero-doku-test.php             # signature, amounts, settings, outcomes
php tests/zero-doku-run-test.php         # everything for real, needs MariaDB
php tests/zero-doku-run-test.php --keep  # the same, then stays open to click through
```

The run test works on a copy without any local settings file and with databases
of its own. To use the stand-in with another installation, set `JG_DOKU_TEST_URL`
and `JG_BITESHIP_TEST_URL` in its environment. They are refused in production
mode and for every address that is not on the same computer.

### Check in DOKU's sandbox

Our code follows DOKU's published pages, but it has never talked to DOKU itself.
Do these before going live:

- Pay with every method that will be offered. The order must turn into a test
  payment within seconds, with the right amount.
- Check who pays DOKU's fee. If the customer pays it on top, the amount in the
  message may differ from the order, and every such order ends in
  `amount_differs`. The fee must be on the account owner's side.
- Compare the closing time on DOKU's page with the one on our status page.
- Let one payment fail and then pay on the same page.
- Let one page run out, press "Pay again" and pay.
- Press "Check with DOKU" for a page where nobody has chosen a way to pay yet.
- Put in a wrong Secret Key. The checkout must refuse, and DOKU's reason must be
  in the PHP error log.
- Leave pay-later methods out with `doku_payment_methods`, or test them first.
  Some may need more details than we send.
- Make a payment of the account owner's own shop and confirm that it still
  arrives there.

### Going back or closing

- `'zero_payment_provider' => 'duitku'` sends new orders to Duitku again.
- `'zero_commerce_enabled' => 'false'` stops new orders.

In both cases payment pages that are already open can still be paid. Leave the
DOKU keys in place for at least a week, because without them we refuse DOKU's
messages about those payments.

## Production gate

Do not switch modes until:

- every packed weight is measured and configured;
- the Biteship live Order API is activated and the account has balance;
- the origin area/contact/address is verified;
- Duitku production verification is complete, or with DOKU: DOKU has confirmed
  that the account may collect for `zerofoods.id`, and every check in DOKU's
  sandbox has passed;
- callback URL is publicly reachable over HTTPS;
- provider credentials are changed to `biteship_live.*` and production Duitku or
  DOKU credentials;
- `zero_test_payments_count` is not set;
- sandbox orders, payments, labels, callback retries, and failure recovery have
  passed.

Production mode rejects a test Biteship token and refuses to use fallback
weights.
