# ShieldPass Connect for Magento 2 & Adobe Commerce (`ShieldPass_Connect`)

Official ShieldPass connector module for **Magento Open Source 2.4.x** and **Adobe Commerce**.

## Features
- **Passwordless 1-Click Admin SSO** (`POST /shieldpass/sso/callback`) backed by HMAC-SHA256 signatures and atomic `shieldpass_used_tokens` replay protection
- **Encrypted Credential Storage** (`core_config_data` via `Magento\Framework\Encryption\EncryptorInterface`)
- **Live Edition, Version, Modules & Admin Users Telemetry** (`/rest/V1/shieldpass/verify` & `/rest/V1/shieldpass/health`)
- **Instant Remote Session & OAuth Revocation** (`/rest/V1/shieldpass/revoke`) — kills `admin_user_session`, deletes `oauth_token`, and deactivates offboarded accounts
- **Single-Command CLI Pairing** (`bin/magento shieldpass:connect "sp_api_..."`)

## Installation

1. Extract `shieldpass-magento-connect.zip` into `app/code/ShieldPass/Connect/`.
2. Enable the module and run schema upgrade:
```bash
bin/magento module:enable ShieldPass_Connect
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```
3. Pair with ShieldPass in one command:
```bash
bin/magento shieldpass:connect "sp_api_YOUR_KEY_HERE"
```
4. You can also inspect or adjust settings in **Stores → Configuration → ShieldPass → ShieldPass Connect**.
