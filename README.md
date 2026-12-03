# BuxAPI for OpenCart

A crypto payment extension for OpenCart 4, built on
[BuxAPI](https://buxapi.com). Your customers pay in Bitcoin, Litecoin, or USDC,
USDT or DAI on Base, Ethereum, Polygon, BNB Chain or Solana, on a hosted
checkout page, and the order is completed from a signed webhook.

There is nothing to sign up for. A BuxAPI wallet is a keypair you make in a few
seconds at [buxapi.com/create](https://buxapi.com/create). The fee is 0.5% of a
confirmed payment, with no monthly fee.

## Install

1. Download `buxapi-opencart.ocmod.zip` from [buxapi.com/plugins](https://buxapi.com/plugins).
2. In the admin: Extensions, Installer, Upload, choose the zip.
3. Extensions, choose Payments, find BuxAPI, install, then edit.
4. Create a wallet at [buxapi.com/create](https://buxapi.com/create) and keep
   the private key, the webhook secret and the recovery phrase. They are shown
   once.
5. Paste the private key and the webhook secret, set the order statuses,
   enable.

Requires OpenCart 4.x. OpenCart 3.x lays extensions out differently, so this
code does not load there.

## How a payment goes

1. The customer confirms the order. The order exists in OpenCart first, then
   the extension creates a BuxAPI invoice for its total.
2. The customer is sent to the hosted checkout page and pays in the coin and
   chain they prefer.
3. BuxAPI calls the store back with a signed webhook and the extension moves
   the order.

| Event | What the extension does |
|---|---|
| `invoice.detected` | Adds a note to the order. Seen on-chain, not yet a payment. |
| `invoice.paid` | Marks the order paid |
| `invoice.overpaid` | Marks the order paid and notes the overpayment |
| `invoice.partially_paid` | Holds the order for you to review |
| `invoice.expired` | Cancels the order, unless it is already paid |

## Good to know

- **Store currency: USD.** BuxAPI prices in USD and does no currency
  conversion, so the extension stays out of the checkout on any other currency
  rather than charge the wrong amount, and says why on its settings screen.
- **A public site.** The store must be reachable from the internet so the
  webhook can be delivered.
- **A table of its own.** Installing creates `buxapi_invoice`, which maps an
  invoice to an order, so a webhook resolves to exactly one order.
- **Refunds.** BuxAPI has no refund endpoint. A refund is a send from your
  BuxAPI wallet to an address the customer gives you.
- **The amount is checked.** Before marking anything paid, the extension
  compares what the webhook says was invoiced with what the order totals, and
  holds the order for review on a mismatch.

## This repository

This is the source of the extension, as it ships in the archive on
[buxapi.com/plugins](https://buxapi.com/plugins). Install from that archive
rather than from GitHub's "Download ZIP", which OpenCart's installer does not
accept.

## About BuxAPI

[BuxAPI](https://buxapi.com) is a crypto payment gateway and API: invoices with
a hosted checkout, deposit addresses of your own, and on-chain sends, all from
a wallet that is a keypair made with one API call.

- Documentation: [buxapi.com/docs](https://buxapi.com/docs)
- The plugins for WooCommerce and PrestaShop: [buxapi.com/plugins](https://buxapi.com/plugins)
- A question or a request: [buxapi.com/contact](https://buxapi.com/contact)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
