# Nextgenware WooCommerce AI Bridge

Production-ready WooCommerce AI Bridge supporting WebMCP, MCP, WordPress Abilities API, WooCommerce Store API, and WooCommerce CRUD API.

## Requirements

- **PHP**: 8.2 or higher
- **WordPress**: 6.9 or higher (with built-in Abilities API)
- **WooCommerce**: 9.0 or higher (tested up to 11.3.2, HPOS compatible)
- **Composer**: 2.x for PSR-4 autoloading and `wordpress/mcp-adapter`

## Documentation

- [Installation Guide](docs/installation-guide.md)
- [Architecture Overview](docs/architecture.md)
- [Developer Documentation](docs/developer-documentation.md)
- [Production Deployment Guide](docs/production-deployment-guide.md)

## Quick Start (Development)

```powershell
cd wp-content/plugins/nextgenware-woocommerce-ai-bridge
composer install
composer test
node --test tests/js/webmcp-bridge.test.mjs
```
