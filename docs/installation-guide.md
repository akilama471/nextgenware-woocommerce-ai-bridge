# Installation Guide

## Prerequisites

- **PHP**: `8.2` or higher (with `json`, `mbstring`, and `openssl` extensions)
- **WordPress**: `6.9` or higher (includes built-in WordPress Abilities API)
- **WooCommerce**: `9.0` or higher (tested up to `11.3.2`, HPOS compatible)
- **Composer**: `2.x`

## 1. Install Dependencies

From the plugin directory (`wp-content/plugins/nextgenware-woocommerce-ai-bridge`):

```bash
composer install --no-dev --optimize-autoloader
```

For development and running tests, include dev dependencies:

```bash
composer install
npm install
```

## 2. Activate the Plugin

1. Open **WordPress Admin → Plugins → Installed Plugins**.
2. Locate **Nextgenware WooCommerce AI Bridge** and click **Activate**.
3. On activation, the plugin:
   - Verifies PHP, WordPress, WooCommerce, and Abilities API requirements.
   - Initializes default settings in `ngw_wc_ai_settings`.
   - Creates the `{$wpdb->prefix}ngw_wc_ai_audit_logs` database table via `dbDelta()`.

> [!NOTE]
> If `vendor/autoload.php` is missing, the plugin safely halts loading and displays an admin notice instructing you to run `composer install`.

## 3. Initial Configuration

1. Navigate to **WooCommerce → AI Bridge**.
2. Open **System Status** to confirm all environment checks are green.
3. Open **WebMCP Settings** to enable browser-side WebMCP tool registration if desired.
4. Open **MCP Settings** to enable the MCP server and generate a dedicated least-privilege bearer token.
5. Use **Tool Management** and **Permissions** to restrict sensitive tools or adjust role access (`public`, `customer`, `manager`, `administrator`).
