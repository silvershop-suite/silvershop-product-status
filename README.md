# SilverShop Product Status

Made-to-order / lead-time product availability for [SilverShop](https://github.com/silvershop/silvershop-core),
for **Silverstripe CMS 6**.

Mark a product **made to order**, give it a customer-facing **lead time** ("ships in 2-3 weeks"), and the module
shows it as a badge on the product card and PDP and **snapshots it onto the order line** — so the maker/packer (and
the customer's confirmation and receipt) always see what was promised, even if the product's lead time changes later.

This is **v1**: display + carry-to-order. It **augments** core + stock availability and never blocks a purchase —
made-to-order is "orderable with delay". The editable status list, the `canPurchase` gate and stock derivation are v2
(see [Scope](#scope-v1-vs-v2)).

## How it works

- **Flag** — a product gets a **Made to order** checkbox + a **Lead time** text field (and an optional expected date)
  in a new **Availability** tab in the CMS.
- **Display** — a made-to-order product exposes `$ProductStatusBadge` / `$ProductStatusLeadTime` to the theme. The
  storefront slots the badge into the product card and the PDP buy box, coordinated with the existing
  sold-out / low-stock badges (sold-out > made-to-order > low-stock > in-stock; at most one badge per card).
- **Carry to order** — at placement the status + lead time is frozen onto the order line
  (`SilverShop_OrderItem.StatusCode / StatusLabel / StatusColour / LeadTimeText / ExpectedDate`), mirroring how core
  freezes `ProductVersion` / `UnitPrice`. It is written once and never recomputed, so the order preserves the promise.
- **Variations** — v1 is product-level: a variation reports its parent product's status, so a variation purchase
  still carries the product's lead time onto the order line. (Per-variation statuses are v2.)

## Requirements

- PHP ^8.3
- silverstripe/framework ^6.0
- silvershop/core ^6

Everything else is a **suggestion** — the module is fully functional core-only (CMS fields + accessors + order
snapshot). The storefront badge surfaces come with **silvershop-suite/storefront**; **silvershop-suite/order-admin** and
**silvershop-suite/order-confirmation** surface the snapshotted lead time to the maker and the customer;
**tractorcow/silverstripe-fluent** localises the lead-time text per locale.

## Installation

```bash
composer require silvershop-suite/product-status
```

Then run `dev/build?flush=all`.

## Configuration

Set on `SilverShop\ProductStatus\Extension\ProductStatusExtension` (see `_config/product-status.yml`):

| Setting | Default | Purpose |
|---|---|---|
| `made_to_order_colour` | `#8a5a2b` | Badge colour (token or hex) handed to the theme as the `.badge--status` override. |
| `made_to_order_default_lead_time` | `''` | Fallback lead-time text when a product is made-to-order but has no per-product lead time. Empty = show the label only. |

## Template accessors

On a **Product** or **Variation** (the buyable):

| Accessor | Returns | Notes |
|---|---|---|
| `$ProductStatusBadge` | `ArrayData{Code, Label, Colour, LeadTime, ExpectedDate}` or `null` | The badge atom; `null` for a plain product. |
| `$ProductStatusLeadTime` | string | The "ships in 2-3 weeks" sentence (`''` when none). |
| `$ProductStatusBehaviour` | `OrderableNow` / `OrderableWithDelay` / `NotYetOrderable` | The 3-way axis the v2 purchasability gate will read. |
| `$ProductStatusNotify` | `null` / `BackInStock` / `Launch` | The v2 notify-gate seam (always `null` in v1). |

On an **OrderItem** (the placed line — same shape, read from the frozen snapshot):

| Accessor | Returns |
|---|---|
| `$ProductStatusBadge` | `ArrayData{Code, Label, Colour, LeadTime, ExpectedDate}` or `null` |
| `$HasProductStatus` | bool |
| `$StatusLabel` / `$LeadTimeText` / `$ExpectedDate` | the raw snapshot fields |

Example — a lead-time line in a template:

```html
<% if $ProductStatusBadge %>
    <p class="stock stock--leadtime">
        <strong>$ProductStatusBadge.Label</strong>
        <% if $ProductStatusBadge.LeadTime %>&mdash; $ProductStatusBadge.LeadTime<% end_if %>
    </p>
<% end_if %>
```

## Notifications seam (v2)

This module **drives** a notify gate; it does not send. `getProductStatusNotify()` returns `null` / `BackInStock` /
`Launch` so silvershop-suite/stock-alerts (and the future notifications layer) can later decide *whether* and *what*
notify-me control to offer, instead of their blunter `!canPurchase()` check. v1 made-to-order stays orderable and
carries no notify, so the accessor returns `null` today — the contract exists for v2 to fill, with no duplicated
subscription/send machinery here.

## Availability: augment, not replace

`Product::canPurchase()` composes its decorators with `min()`, so a status decorator can only ever **subtract**
(veto) availability — it can never force-sell over the stock module's veto. v1 therefore does **not** touch
`canPurchase`: made-to-order is display + lead time only. To sell a made-to-order item while physically out of stock,
use the existing stock mechanisms (leave it untracked by silvershop/stock, mark it unlimited, or set
`allow_out_of_stock_purchase`). The `NotYetOrderable` veto (Coming soon / Discontinued) arrives with the v2 gate.

## Scope: v1 vs v2

- **v1 (this release):** `MadeToOrder` + `LeadTime` on Product, badge + lead-time accessors, the immutable order-line
  snapshot, and the `getProductStatusNotify()` seam. Display + carry-to-order; no gate change.
- **v2:** an editable `ProductStatus` list (Coming soon / Pre-order / Back-order / Made-to-order / Discontinued …)
  + ModelAdmin + seeded defaults; a `canPurchase` gate (NotYetOrderable vetoes); stock derivation + precedence;
  the stock-alerts notify read; per-variation statuses.

## License

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.
