# Developer Documentation

## Architecture Overview

Nextgenware WooCommerce AI Bridge separates business logic from protocol adapters:

- **Core (`src/Core/`)**: `Plugin` orchestrator, `Container` (singleton/factory DI with circular-dependency detection), `Dependencies`, `Activator`, `Deactivator`.
- **Services (`src/Services/`)**: Shared domain services (`ProductService`, `InventoryService`, `CartService`, `CheckoutService`, `OrderService`, `StoreService`) backed by `WooCommerceContext` (WooCommerce CRUD/Cart/Checkout/Order APIs).
- **Abilities (`src/Abilities/`)**: `ToolCatalog` (25 canonical tools with strict JSON schemas and annotations) and `AbilityRegistrar` (registers `nextgenware-woocommerce` category and abilities on `wp_abilities_api_init`).
- **MCP (`src/MCP/`)**: `McpServerRegistrar` (integrates `wordpress/mcp-adapter` at `/wp-json/nextgenware-ai/v1/mcp`) and `McpAuthenticator` (SHA-256 hashed bearer tokens + WordPress user fallback).
- **WebMCP & REST (`src/WebMCP/`, `src/REST/`, `assets/js/`)**: `WebMcpController` (`/wp-json/nextgenware-ai/v1/webmcp/tools`) and `assets/js/webmcp-bridge.js` ES module.
- **Security & Logging (`src/Security/`, `src/Logging/`)**: `RateLimiter`, `IdempotencyManager`, `PaymentVerifier`, `PermissionPolicy`, and `AuditLogger` (with automatic PII/secret redaction).
- **Admin (`src/Admin/`)**: `AdminController`, `AdminViews`, `SettingsSanitizer`.

## All 25 Registered Tools

| Domain | Tool Name | WP Ability Name | Default Access |
| :--- | :--- | :--- | :--- |
| Products | `search_products` | `nextgenware-woocommerce/search-products` | `public` |
| Products | `get_product_details` | `nextgenware-woocommerce/get-product-details` | `public` |
| Products | `get_product_variations` | `nextgenware-woocommerce/get-product-variations` | `public` |
| Products | `get_product_categories` | `nextgenware-woocommerce/get-product-categories` | `public` |
| Products | `get_related_products` | `nextgenware-woocommerce/get-related-products` | `public` |
| Products | `get_product_reviews` | `nextgenware-woocommerce/get-product-reviews` | `public` |
| Inventory | `check_stock` | `nextgenware-woocommerce/check-stock` | `public` |
| Inventory | `check_product_price` | `nextgenware-woocommerce/check-product-price` | `public` |
| Inventory | `check_product_availability` | `nextgenware-woocommerce/check-product-availability` | `public` |
| Cart | `get_cart` | `nextgenware-woocommerce/get-cart` | `public` |
| Cart | `add_to_cart` | `nextgenware-woocommerce/add-to-cart` | `public` |
| Cart | `update_cart_item` | `nextgenware-woocommerce/update-cart-item` | `public` |
| Cart | `remove_cart_item` | `nextgenware-woocommerce/remove-cart-item` | `public` |
| Cart | `apply_coupon` | `nextgenware-woocommerce/apply-coupon` | `public` |
| Cart | `calculate_cart_totals` | `nextgenware-woocommerce/calculate-cart-totals` | `public` |
| Checkout | `get_checkout_details` | `nextgenware-woocommerce/get-checkout-details` | `public` |
| Checkout | `validate_checkout` | `nextgenware-woocommerce/validate-checkout` | `public` |
| Checkout | `get_shipping_methods` | `nextgenware-woocommerce/get-shipping-methods` | `public` |
| Checkout | `create_checkout` | `nextgenware-woocommerce/create-checkout` | `public` |
| Orders | `get_my_orders` | `nextgenware-woocommerce/get-my-orders` | `customer` |
| Orders | `get_order_details` | `nextgenware-woocommerce/get-order-details` | `customer` |
| Orders | `track_order` | `nextgenware-woocommerce/track-order` | `public` |
| Store | `get_store_info` | `nextgenware-woocommerce/get-store-info` | `public` |
| Store | `get_shipping_policy` | `nextgenware-woocommerce/get-shipping-policy` | `public` |
| Store | `get_return_policy` | `nextgenware-woocommerce/get-return-policy` | `public` |

## Hooks & Filters

- `do_action( 'ngw_wc_ai_loaded', Container $container )` — Fires after core services, abilities, MCP, WebMCP, and admin hooks are initialized.

## Running Automated Tests

```bash
# PHPUnit unit test suite
composer test

# Node.js ES module tests for WebMCP
node --test tests/js/webmcp-bridge.test.mjs

# Playwright browser tests
npx playwright test
```

## Verifying MCP Discovery with MCP Inspector

Once `mcp_enabled` is turned on in **WooCommerce → AI Bridge → MCP Settings** and a bearer token is generated:

```bash
npx @modelcontextprotocol/inspector
```

Connect using **Streamable HTTP** to `https://your-site.test/wp-json/nextgenware-ai/v1/mcp` with header `Authorization: Bearer <your-generated-token>`.
