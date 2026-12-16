# Production Deployment Guide

## 1. Build Production Vendor Directory

Never deploy dev dependencies (`phpunit/phpunit`, Playwright) to production:

```bash
composer install --no-dev --optimize-autoloader --classmap-authoritative
```

Exclude `tests/`, `.phpunit.cache/`, `node_modules/`, and `playwright.config.mjs` from production release archives.

## 2. Security Hardening Checklist

- **HTTPS Required**: Always serve the storefront and `/wp-json/` endpoints over TLS/HTTPS so `X-WP-Nonce` cookies and MCP bearer tokens are encrypted in transit.
- **Least-Privilege MCP Access**:
  - Generate a dedicated MCP bearer token in **WooCommerce → AI Bridge → MCP Settings** (only the SHA-256 hash is stored in `ngw_wc_ai_mcp_token_hash`).
  - Leave **Service Account User ID** at `0` unless the external MCP client specifically needs customer-scoped access on behalf of a dedicated low-privilege account.
  - Rotate or revoke the token immediately if compromised.
- **Tool Availability & Permissions**:
  - Disable `create_checkout` if you prefer AI agents to only prepare carts and hand off to the standard WooCommerce checkout page.
  - Restrict sensitive tools via **WooCommerce → AI Bridge → Permissions** (`public`, `customer`, `manager`, `administrator`).
- **Rate Limiting & Audit Logging**:
  - Keep `rate_limit_per_minute` enabled (default `60`).
  - Keep `audit_logging_enabled` enabled; PII (`email`, `phone`, `address_1`, `token`, `card_number`, `cvv`, `order_key`) is automatically redacted before writing to `{$wpdb->prefix}ngw_wc_ai_audit_logs`.
- **Checkout Safeguards**:
  - Keep `require_order_confirm` enabled (`confirm_order=true` required).
  - Clients should pass a unique `idempotency_key` on `create_checkout` to prevent duplicate orders on retries.

## 3. Caching & CDN Considerations

- Do **not** cache `/wp-json/nextgenware-ai/v1/*` REST responses at the CDN or page-cache layer.
- Preserve WooCommerce session cookies (`wp_woocommerce_session_*`, `woocommerce_items_in_cart`, `woocommerce_cart_hash`) for same-origin WebMCP requests.
