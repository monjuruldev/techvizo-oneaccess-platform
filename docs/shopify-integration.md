# Shopify Integration Guide — ShieldPass

Connect Shopify and Shopify Plus stores to ShieldPass using either the **Installable ShieldPass Shopify App (1-Click OAuth 2.0)**, a **Shopify Custom App Admin API Token**, or **Shopify Plus Multipass SSO**.

## Option A: Installable Shopify App (Recommended — 1-Click OAuth)
1. In [Shopify Partners](https://partners.shopify.com/), create an app named **ShieldPass Connect** (use **Custom Distribution** for private agency installs without App Store review, or public distribution for the Shopify App Store).
2. Configure these exact URLs in Shopify Partners (or deploy via `shopify.app.toml` from `/connectors/shopify/download`):
   - **App URL:** `https://YOUR_SHIELDPASS_DOMAIN/shopify/app`
   - **Allowed Redirection URL:** `https://YOUR_SHIELDPASS_DOMAIN/shopify/callback`
   - **Webhooks URI:** `https://YOUR_SHIELDPASS_DOMAIN/api/v1/shopify/webhooks`
   - **GDPR Compliance URI:** `https://YOUR_SHIELDPASS_DOMAIN/api/v1/shopify/gdpr`
3. Open **ShieldPass → Integration Settings → Shopify App**, save your **Client ID** and **Client Secret** (encrypted at rest).
4. Launch 1-click install directly from ShieldPass or send the merchant your scoped install link:
   ```text
   https://YOUR_SHIELDPASS_DOMAIN/shopify/install?shop=store-handle.myshopify.com&key=sp_api_YOUR_KEY
   ```
5. Shopify returns an HMAC-SHA256 verified OAuth callback; ShieldPass exchanges the permanent encrypted `shpat_...` token, syncs store plan & themes, and subscribes real-time webhooks (`app/uninstalled`, `shop/update`, `themes/publish`).

## Option B: Manual Custom App Token (Per Store)
1. In the store's **Shopify Admin → Settings → Apps and sales channels → Develop apps**, create a Custom App with `read_themes` and `read_content` Admin API scopes.
2. Install the app and copy the `shpat_...` Admin API access token.
3. In **ShieldPass → Client Websites → Add Website**, choose **Shopify**, enter the `.myshopify.com` domain and token, save, and click **Verify Connection**.

## Option C: Shopify Plus Multipass SSO
1. In Shopify Plus Admin → **Settings → Customer accounts → Multipass**, enable Multipass and copy the Multipass secret.
2. Under **Configure Shopify**, select **Shopify Plus Multipass SSO** and save the encrypted secret.
3. Clicking **Login** generates a spec-compliant AES-128-CBC + HMAC-SHA256 signed single-use Multipass redirect URL.
