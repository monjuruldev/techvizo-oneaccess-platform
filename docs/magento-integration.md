# Magento 2 / Adobe Commerce Integration Guide — ShieldPass

Connect **Magento Open Source 2.4.x** and **Adobe Commerce** stores using the official **`ShieldPass_Connect`** module (full passwordless Admin SSO + instant revocation) or **Magento 2 REST API Integration Bearer Token** mode.

## Option A: Official `ShieldPass_Connect` Module (Recommended — 1-Click Admin SSO)
1. Download **`shieldpass-magento-connect.zip`** from **ShieldPass → Connectors / Integration Settings** (`/connectors/magento/download`).
2. Extract the archive into `app/code/ShieldPass/Connect/` inside your Magento root directory.
3. Enable the module, run declarative schema setup (`shieldpass_used_tokens`), compile DI, and flush caches:
   ```bash
   bin/magento module:enable ShieldPass_Connect
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento cache:flush
   ```
4. Pair the store in one command using your ShieldPass `sp_api_...` key:
   ```bash
   bin/magento shieldpass:connect "sp_api_YOUR_KEY_HERE"
   ```
   The site secret is stored encrypted inside `core_config_data` via `Magento\Framework\Encryption\EncryptorInterface`.

## Protocol & Security Endpoints
- **SSO Callback:** `POST /shieldpass/sso/callback` (verifies HMAC-SHA256 token + consumes `jti` in `shieldpass_used_tokens`, initializes `Magento\Backend\Model\Auth\Session`, redirects to Magento Admin startup page)
- **Signed WebAPI:** `POST /rest/V1/shieldpass/{verify,health,revoke,restore,provision-user,rotate-secret,disconnect}`
- **Instant Revocation:** Deletes `admin_user_session` and `oauth_token` rows and sets `is_active = 0` on the offboarded admin user.

## Option B: Magento 2 REST API Integration Token (Zero Module Install)
1. In Magento Admin → **System → Extensions → Integrations**, add a new integration with **Stores → Settings** read permission and copy the **Access Token**.
2. In **ShieldPass → Client Websites → Add Website**, choose **Magento / Adobe Commerce**, select **Magento 2 REST API Token**, enter your custom Admin Frontname and Bearer Token, and click **Verify Connection**.

### Match Magento Admin roles

The connector maps ShieldPass `administrator` to Magento’s built-in `Administrators` role by default. Configure an exact role name before provisioning any other ShieldPass role. For example, map `editor` to a Magento Admin role named `Content Editors`:

```sh
bin/magento config:set shieldpass_connect/roles/editor 'Content Editors'
```

If the named role does not exist, provisioning stops. An existing user must already belong to the mapped role.
