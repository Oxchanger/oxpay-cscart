# OxPay Crypto Payment Gateway for CS-Cart / Multi-Vendor 4.x

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Accept **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, BTC & more** in **CS-Cart / Multi-Vendor 4.x** with **0.5% flat fee**, **zero KYC**, and **optional Non-Custodial Direct Wallet settlement** via **OxPay / OxWallet**.

## Features

- **Automatic Processor Registration:** Installs and removes the `OxPay Crypto Payment Gateway` processor cleanly in `cscart_payment_processors`.
- **HMAC-SHA256 Verified Webhooks:** Validates `X-OxPay-Timestamp` + `X-OxPay-Signature` using `hash_equals`.
- **Automated Order Status Lifecycle:**
  - `PAID` / `OVERPAID`: Marks order as Processed (`P`) idempotently and stores `txHash`.
  - `PARTIALLY_PAID`: Marks order as Open (`O`) with a partial payment review note.
  - `EXPIRED` / `FAILED`: Cancels (`I`) pending/open orders automatically.
  - `webhook.test`: Responds with HTTP 200 verification JSON.

## Installation

1. Copy the `app/`, `design/`, and `var/` directories into your CS-Cart root folder (or package as a ZIP and upload via **Add-ons -> Manage add-ons -> Manual installation**).
2. Navigate to **Add-ons -> Manage add-ons**, locate **OxPay Crypto Payment Gateway**, and click **Install**.
3. Go to **Administration -> Payment methods -> Add payment method**.
4. Select **OxPay Crypto Payment Gateway (OxWallet)** as the Processor and open the **Configure** tab.
5. Enter your **API Key (`X-OxPay-Key`)**, **Webhook Secret**, and **Custody Mode** from [OxWallet Merchant Hub](https://oxwallet.app/oxpay).
6. Set your Webhook URL in OxPay Merchant Hub to:
   `https://yourstore.com/index.php?dispatch=payment_notification.webhook&payment=oxpay`
   and click **Test Webhook**.

## Links

- **OxPay Merchant Portal:** [https://oxwallet.app/oxpay](https://oxwallet.app/oxpay)
- **Repository:** [https://github.com/Oxchanger/oxpay-cscart](https://github.com/Oxchanger/oxpay-cscart)

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_cscart)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_cscart)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_cscart)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_cscart)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).
