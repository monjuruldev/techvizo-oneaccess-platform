# ShieldPass Connect — Installable Shopify App

Deploy this manifest using **Shopify Partners** or **Shopify CLI** (`shopify app deploy`) to give your agency clients a **1-click native Shopify App installation** powered directly by your ShieldPass server.

## Quick Setup (5 Minutes)

1. Sign in to [Shopify Partners](https://partners.shopify.com/) → **Apps → Create app → Create app manually** named **ShieldPass Connect**.
2. In Shopify Partners → **Configuration**, set:
   - **App URL:** `https://YOUR_SHIELDPASS_DOMAIN/shopify/app`
   - **Allowed redirection URL(s):** `https://YOUR_SHIELDPASS_DOMAIN/shopify/callback`
   - **GDPR Compliance Webhooks:** `https://YOUR_SHIELDPASS_DOMAIN/api/v1/shopify/gdpr`
3. Copy your **Client ID** and **Client Secret** from Shopify Partners → **Overview**.
4. Open **ShieldPass → Integration Settings → Shopify App**, paste your Client ID & Client Secret (stored AES-256 encrypted at rest), and click **Save Shopify App Settings**.
5. Optional (Shopify CLI): Replace `YOUR_CLIENT_ID` and `YOUR_SHIELDPASS_DOMAIN` in `shopify.app.toml` and run:
   ```bash
   shopify app deploy
   ```
6. Install on any client store with 1 click:
   ```text
   https://YOUR_SHIELDPASS_DOMAIN/shopify/install?shop=client-store.myshopify.com&key=sp_api_YOUR_WORKSPACE_KEY
   ```
   When the merchant clicks **Install**, ShieldPass verifies the OAuth HMAC-SHA256 callback, exchanges the permanent encrypted `shpat_...` Admin API token, registers the store automatically under your Company/Branch, pulls live plan/theme telemetry, and subscribes real-time webhooks (`app/uninstalled`, `shop/update`, `themes/publish`).
