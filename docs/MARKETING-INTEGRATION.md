# Connection with the Marketing dashboard

Executive stays the only place where sales, costs and profit are recorded. The Marketing dashboard reads them, and it
sends its list of campaigns, so that ad costs can be booked on a campaign here. Nothing is counted in two places.

| Part | Where |
| --- | --- |
| Campaign list and campaigns of ad costs | `marketing-bootstrap.php`, used by `accounting-bootstrap.php` and `api/accounting/` |
| What the Marketing dashboard may read | `marketing-feed-bootstrap.php`, `api/marketing/` |
| Campaign link of a website order | `website-commerce-bootstrap.php` |
| Pages for staff | `profit-loss/accounting.js`, `accounting-campaigns/` |

New tables: `marketing_campaigns`, `accounting_campaign_allocations`, `marketing_spend_marks` and
`website_order_attribution`. They are made when they are first needed. No existing table changes.

## Setup

1. Make two different random tokens, for example with `openssl rand -hex 32`.
2. Add them to the ignored `config.runtime.php` on the server (or set the environment variables). Never commit them.

   | `config.runtime.php` | Environment | Allows |
   | --- | --- | --- |
   | `marketing_read_token` | `JG_MARKETING_READ_TOKEN` | reading the figures |
   | `marketing_write_token` | `JG_MARKETING_WRITE_TOKEN` | sending the list of campaigns |

3. Give both tokens to the Marketing dashboard. It sends its campaigns first. From then on an ad cost needs a campaign.
4. Check it: `curl -H "Authorization: Bearer <read token>" "https://<executive>/api/marketing/?action=status"`

Until the tokens exist, `api/marketing/` answers 503. Until the first campaign arrives, Accounting asks for nothing new.

## Campaigns of ad costs

- A cost can belong to a campaign when its category counts as ads (`ad_cost`) or as other marketing (`marketing`) in the
  settings of Profit and Loss.
- With a campaign list, every new or changed entry in an ad category needs campaigns or the mark "not for a campaign".
  Entries that are not touched stay as they are and appear on the page "Ads without a campaign" (`accounting-campaigns/`).
- For other marketing, such as creators and affiliates, a campaign is optional. A cost without one counts for its brand only.
  These costs are a second part of the same page, below the ads. The figures at the top and the number of open entries per
  month are about ads only.
- A cost can be shared over several campaigns. The parts may be lower than the cost, never higher. The rest stays visible
  as not assigned.
- A cost of one brand only takes campaigns of that brand. A cost of "General / Shared" takes campaigns of every brand.
- A bill counts through its payments, never twice. Every payment carries its share of the campaigns of the bill, and the
  last payment takes the rounding, so the parts always add up.
- Removed entries keep their campaigns, but they no longer count.
- A refund lowers the result of its order, and so of the campaign of that order, only when its order number is right. When no
  order has the number, the form says so once; saving again keeps it.
- `action=save_campaign_allocations` changes only the campaigns. It also works for paid bills and other entries that
  cannot be edited any more. Every change is in the audit log of Accounting.

## Campaign link of a website order

A checkout may contain `attribution` with `link`, `campaign`, `source`, `medium`, `content`, `term`, `landing`, `referrer`,
`at`, `first_link` and `first_at`. It is cleaned and saved beside the order, after the order itself is saved. A mistake in it
never stops a checkout and never changes the answer to the customer. Email addresses and phone numbers in these fields are
left out. A checkout that is sent twice keeps what was saved first. The affiliate fields are not touched.

## What can be read

`GET /api/marketing/?action=…` with the read token. Days and months are those of Jakarta, amounts are whole rupiah,
moments are milliseconds. `null` means unknown, never zero. No answer contains a name, phone number, address, email
address or IP address.

| Action | Period | Content |
| --- | --- | --- |
| `status` | | version, clock, brands, and `gaps`: what Executive knows to be missing |
| `orders` | days of payment | paid website orders with their lines, campaign link, new or returning customer, returned units; next page with `cursor` |
| `refunds` | days | refunds from Accounting, with the order number when it is a real one |
| `sales` | days | orders, units, sales, product cost and packing per day, brand and channel |
| `spend` | months | every ad and marketing cost with its campaigns, and `committed`: bills that are not paid yet |
| `company` | months | the lines of Profit and Loss |

A period is `from` and `to`, at most 400 days or 36 months. `POST ?action=campaigns` with the write token stores campaigns.
A lower version never replaces a higher one, and a list with one mistake is not saved at all.

The databases of Executive, of the products and of the partners refuse every change while the feed reads.

### How the figures fit together

For a finished month, from 20 May 2026 on:

- `company` equals the Profit and Loss page.
- `revenue` = all `sales.net` + other income - all `refunds`. Other income has no sale behind it, so it is only in `company`.
- `product_cost` = all `sales.cost`, `packing` = all `sales.packing`.
- `ads` = `spend` with `counted` and kind `ads` or `tax`. `other_marketing` = `spend` with `counted` and kind `campaign_cost`.
- Marketplace fees are already off in `sales.net`. They must not be subtracted again.
- Partner orders count as units, cost and packing on the day of the order. Their money counts on the day the partner paid.

What cannot be equal, and why:

- **Before 20 May 2026** Profit and Loss uses totals that were typed in. There are no orders behind them.
- **Marketplace sales** in Profit and Loss come from the summary of the marketplace service, and per day from the orders that
  Executive copied. When a copy is behind, the difference is in `gaps` (checked for the last two finished months, at most
  once an hour, from a difference of 0.1 percent).
- **Product cost** can differ by a few rupiah when a cost per unit has cents, because the page rounds per product.
- **The fee of the payment provider** is in `variable` when Executive records it with the order (`payment_fee` in
  `zero_commerce_orders`). Until then `variable` is `null` and `gaps` says so. When the fee is also booked in Accounting, it
  is in `operations` of `company` too, so the two must not be added up.

### Ad wallets

Topping up an ad account is a deposit, not a cost (`kind: "deposit"`, `counted: false`).

Shopee ads and affiliate fees that were paid from the shop balance are only in Profit and Loss when somebody books them. The
feed lists the ones that are not booked with `counted: false` and the reason, and `gaps` names the amount per month. One is
seen as booked when Accounting has its transaction number, when a cost of the same amount and brand is at most two days
away, or when the Shopee costs of that brand in that month cover the whole amount.

`gaps` looks at every shop that has orders. TikTok ads from the shop balance are not imported at all, so every TikTok shop is
named. Another shop is named when its wallet was never imported, and for every month with seven or more days in a row without
an import.

## Switching it off

- Remove `marketing_read_token`: nothing can be read any more (503). Remove `marketing_write_token`: no more campaigns arrive.
- To stop asking for a campaign as well, empty the table `marketing_campaigns`. The campaigns that were already chosen stay
  saved, and their names are back as soon as the list is sent again. Only an entry that is changed so that its campaigns no
  longer fit (a lower amount, another brand) loses them.
- Nothing else depends on this connection. Accounting and the checkouts also work when the new tables are missing.

## Testing

```
php tests/marketing-campaign-costs-test.php
php tests/marketing-attribution-test.php
php tests/marketing-feed-test.php
```

The tests copy the code without the real settings to a temp folder, start a private MariaDB and a web server there, and use
invented data only. They need `mariadb-server`, PHP with `pdo_mysql`, and Node for the comparison with the formula of the
Profit and Loss page. Without MariaDB they say "skipped".
