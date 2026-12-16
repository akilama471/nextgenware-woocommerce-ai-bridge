# Architecture Overview (Phase 1)

## Module Structure

All plugin code lives under `src/` and is autoloaded via PSR-4 (`Nextgenware\WooCommerceAiBridge\`):

- `src/Core/` — Plugin bootstrap orchestrator (`Plugin`), dependency injection container (`Container`), environment & dependency checks (`Dependencies`), and lifecycle handlers (`Activator`, `Deactivator`).
- `src/Abilities/` — WordPress Abilities API category and ability registrations (Phase 3).
- `src/WebMCP/` — Browser-side WebMCP integration and asset loader (Phase 5).
- `src/MCP/` — WordPress MCP Adapter integration (Phase 4).
- `src/Services/` — Shared business logic services for Products, Inventory, Cart, Checkout, Orders, and Store (Phase 2).
- `src/Security/` — Authorization, nonce/session validation, rate limiting, and idempotency (Phase 6).
- `src/REST/` — Same-origin REST API endpoints for WebMCP / Store API bridging (Phase 5 & 6).
- `src/Admin/` — WordPress admin dashboard, settings, tool management, permissions, logs, and system status (Phase 7).
- `src/Logging/` — Structured audit logging without sensitive customer/payment data (Phase 6).

## Lifecycle & Boot Sequence

1. `nextgenware-woocommerce-ai-bridge.php` defines plugin constants, loads `vendor/autoload.php` (showing an admin notice if missing), and registers top-level `Activator::activate` and `Deactivator::deactivate` hooks.
2. On `plugins_loaded` (priority `20`), `Plugin::instance()->boot()` runs:
   - Declares WooCommerce HPOS (`custom_order_tables`) compatibility on `before_woocommerce_init`.
   - Loads translations on `init`.
   - Verifies PHP, WordPress, WooCommerce, and WordPress Abilities API via `Dependencies`.
   - If dependencies are unmet, renders admin notices and halts module loading safely.
   - Otherwise, fires `do_action( 'ngw_wc_ai_loaded', $container )` for downstream modules.

## Dependency Injection Container

`Core\Container` provides:
- `singleton( string $id, callable|object $concrete )` — Shared instance resolved once.
- `bind( string $id, callable $concrete )` — Factory binding resolved on every `get()`.
- `instance( string $id, object $instance )` — Pre-built singleton instance.
- Circular dependency detection (`RuntimeException`) and missing service protection (`InvalidArgumentException`).

## Phase 2: Shared Business Logic Services (`src/Services/`)

All 25 AI tools (exposed via WordPress Abilities API, MCP, and WebMCP) delegate to six shared domain services registered as singletons in `Core\Container`:

- `WooCommerceContext` — Thin injectable adapter wrapping WooCommerce/WordPress globals (`WC()`, `wc_get_products()`, `wc_get_product()`, `wc_get_order()`, `wc_get_orders()`, etc.).
- `ServiceException` — Structured domain exception carrying `error_code`, HTTP-friendly `status_code`, and non-sensitive `context`.
- `ProductService` — `search_products`, `get_product_details`, `get_product_variations`, `get_product_categories`, `get_related_products`, `get_product_reviews`.
- `InventoryService` — `check_stock`, `check_product_price`, `check_product_availability`.
- `CartService` — `get_cart`, `add_to_cart`, `update_cart_item`, `remove_cart_item`, `apply_coupon`, `calculate_cart_totals`.
- `CheckoutService` — `get_checkout_details`, `validate_checkout`, `get_shipping_methods`, `create_checkout` (requires explicit `confirm_order=true` and supports `idempotency_key`).
- `OrderService` — `get_my_orders`, `get_order_details`, `track_order` (enforces customer ownership or valid `order_key`).
- `StoreService` — `get_store_info`, `get_shipping_policy`, `get_return_policy`.

## Phase 3: WordPress Abilities API (`src/Abilities/`)

- `ToolCatalog` — Canonical registry of all 25 tools with strict JSON schemas (`additionalProperties: false`), `output_schema`, `annotations` (`readonly`, `destructive`, `idempotent`), access levels (`public` vs `customer`), and WordPress Ability names (`nextgenware-woocommerce/{kebab-name}` matching `/^[a-z0-9-]+\/[a-z0-9-]+$/`).
- `AbilityRegistrar` — Hooks into `wp_abilities_api_categories_init` (`nextgenware-woocommerce` category) and `wp_abilities_api_init`, skips any tools disabled via `ngw_wc_ai_disabled_tools`, enforces `permission_callback`, and dispatches `execute_callback` to the shared Phase 2 services, converting `ServiceException` into `WP_Error`.

## Phase 4: WordPress MCP Adapter Integration (`src/MCP/`)

- Bundled `wordpress/mcp-adapter` (`v0.7.3`) via Composer.
- `McpAuthenticator` — Least-privilege transport authentication supporting a dedicated SHA-256 hashed MCP bearer token (`Authorization: Bearer` or `X-NGW-MCP-Token`) or an authenticated WordPress user (`read` capability), gated by the `mcp_enabled` setting.
- `McpServerRegistrar` — Initializes `WP\MCP\Core\McpAdapter::instance()`, hooks into `mcp_adapter_init`, and registers the `nextgenware-wc-ai-bridge` server at `/wp-json/nextgenware-ai/v1/mcp` using `HttpTransport`, `ErrorLogMcpErrorHandler`, enabled abilities from `ToolCatalog`, and `McpAuthenticator::authenticate_request()`.

## Phase 5: WebMCP Browser Integration (`src/WebMCP/`, `src/REST/`, `assets/js/`)

- `WebMcpController` (`src/REST/WebMcpController.php`) — Exposes same-origin REST endpoints:
  - `GET /wp-json/nextgenware-ai/v1/webmcp/tools` — Lists enabled tools and JSON schemas for the current session.
  - `POST /wp-json/nextgenware-ai/v1/webmcp/tools/{tool}/execute` — Validates schema via `rest_validate_value_from_schema()`, enforces `X-WP-Nonce` (`wp_rest`) on state-changing or customer-scoped tools, and dispatches via `AbilityRegistrar`.
- `WebMcpLoader` (`src/WebMCP/WebMcpLoader.php`) — Conditionally enqueues `assets/js/webmcp-bridge.js` as `type="module"` on storefront pages when `webmcp_enabled` is true, passing only same-origin URLs and `wp_rest` nonce (zero secrets).
- `assets/js/webmcp-bridge.js` — ES module detecting `document.modelContext` / `navigator.modelContext`, registering tools via `registerTool()`, executing via same-origin `fetch()` (`credentials: 'same-origin'`), and falling back gracefully when WebMCP is unavailable.

## Phase 6: Checkout & Security Hardening (`src/Security/`, `src/Logging/`)

- `AuditLogger` (`src/Logging/AuditLogger.php`) — Creates `{$wpdb->prefix}ngw_wc_ai_audit_logs` via `dbDelta()` on activation, logs tool executions (`channel`, `tool_name`, `user_id`, `ip_hash`, `status`, `error_code`, `duration_ms`), and recursively redacts sensitive PII/payment keys (`email`, `phone`, `address_1`, `token`, `secret`, `card_number`, `cvv`, `order_key`).
- `RateLimiter` (`src/Security/RateLimiter.php`) — Transient-backed per-minute rate limiter keyed by authenticated `user:{id}` or SHA-256 hashed IP.
- `IdempotencyManager` (`src/Security/IdempotencyManager.php`) — Prevents duplicate order creation in `CheckoutService::create_checkout()` by checking 24-hour transient cache and HPOS-compatible WooCommerce CRUD meta (`_ngw_wc_ai_idempotency_key`).
- `PaymentVerifier` (`src/Security/PaymentVerifier.php`) — Verifies order payment status (`is_paid`, `needs_payment`, `gateway_available`, `has_transaction_id`) with ownership enforcement and without exposing gateway secrets.
- `PermissionPolicy` (`src/Security/PermissionPolicy.php`) — Enforces `public`, `customer`, `manager` (`manage_woocommerce`), and `administrator` (`manage_options`) permission separation with per-tool admin overrides.

## Phase 7: Admin Dashboard (`src/Admin/`)

- `AdminController` (`src/Admin/AdminController.php`) — Registers `WooCommerce -> AI Bridge` submenu (`manage_options`) and `admin_post_ngw_wc_ai_*` handlers protected by `current_user_can( 'manage_options' )` and `check_admin_referer()`.
- `AdminViews` (`src/Admin/AdminViews.php`) — Renders the 7 dashboard tabs (`dashboard`, `webmcp`, `mcp`, `tools`, `permissions`, `logs`, `status`) with strict output escaping.
- `SettingsSanitizer` (`src/Admin/SettingsSanitizer.php`) — Sanitizes WebMCP/MCP settings, tool availability toggles, and per-tool permission overrides.






