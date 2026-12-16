import { test, expect } from '@playwright/test';
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const bridgeJsPath = path.resolve(__dirname, '../../assets/js/webmcp-bridge.js');

let server;
let baseUrl;

test.beforeAll(async () => {
	const bridgeJs = await fs.readFile(bridgeJsPath, 'utf8');

	server = http.createServer(async (req, res) => {
		if (req.url === '/assets/js/webmcp-bridge.js') {
			res.writeHead(200, { 'Content-Type': 'application/javascript; charset=utf-8' });
			res.end(bridgeJs);
			return;
		}

		if (req.url === '/wp-json/nextgenware-ai/v1/webmcp/tools' && req.method === 'GET') {
			res.writeHead(200, { 'Content-Type': 'application/json' });
			res.end(
				JSON.stringify({
					tools: [
						{
							name: 'search_products',
							description: 'Search WooCommerce products.',
							inputSchema: {
								type: 'object',
								additionalProperties: false,
								properties: { query: { type: 'string' } },
							},
							annotations: { readonly: true },
						},
					],
				})
			);
			return;
		}

		if (req.url === '/wp-json/nextgenware-ai/v1/webmcp/tools/search_products/execute' && req.method === 'POST') {
			let body = '';
			for await (const chunk of req) {
				body += chunk;
			}
			const parsed = JSON.parse(body || '{}');
			const nonce = req.headers['x-wp-nonce'];
			res.writeHead(200, { 'Content-Type': 'application/json' });
			res.end(
				JSON.stringify({
					items: [{ id: 10, name: `Matched: ${parsed?.arguments?.query || ''}` }],
					nonceReceived: nonce,
				})
			);
			return;
		}

		if (req.url === '/storefront-with-webmcp') {
			res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
			res.end(`<!doctype html>
<html>
<head>
<script>
window.__registeredTools = [];
document.modelContext = {
	registerTool(tool) {
		window.__registeredTools.push(tool);
	}
};
window.ngwWcAiWebMcp = {
	toolsUrl: '${baseUrl}/wp-json/nextgenware-ai/v1/webmcp/tools',
	executeBaseUrl: '${baseUrl}/wp-json/nextgenware-ai/v1/webmcp/tools',
	nonce: 'wp-rest-nonce-xyz'
};
</script>
<script type="module" src="/assets/js/webmcp-bridge.js"></script>
</head>
<body><h1>Storefront</h1></body>
</html>`);
			return;
		}

		if (req.url === '/storefront-without-webmcp') {
			res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
			res.end(`<!doctype html>
<html>
<head>
<script>
window.ngwWcAiWebMcp = {
	toolsUrl: '${baseUrl}/wp-json/nextgenware-ai/v1/webmcp/tools',
	executeBaseUrl: '${baseUrl}/wp-json/nextgenware-ai/v1/webmcp/tools',
	nonce: 'wp-rest-nonce-xyz'
};
</script>
<script type="module" src="/assets/js/webmcp-bridge.js"></script>
</head>
<body><h1>Fallback Storefront</h1></body>
</html>`);
			return;
		}

		res.writeHead(404);
		res.end('Not found');
	});

	await new Promise((resolve) => {
		server.listen(0, '127.0.0.1', () => {
			const address = server.address();
			baseUrl = `http://127.0.0.1:${address.port}`;
			resolve();
		});
	});
});

test.afterAll(async () => {
	if (server) {
		await new Promise((resolve) => server.close(resolve));
	}
});

test('WebMCP ES module registers tools and executes same-origin REST calls when modelContext is available', async ({ page }) => {
	const pageErrors = [];
	page.on('pageerror', (err) => pageErrors.push(err.message));

	await page.goto(`${baseUrl}/storefront-with-webmcp`);
	await page.waitForFunction(() => window.__registeredTools.length === 1);

	const execText = await page.evaluate(async () => {
		const tool = window.__registeredTools[0];
		const res = await tool.execute({ query: 'Keyboard' });
		return res.content[0].text;
	});

	const parsed = JSON.parse(execText);
	expect(parsed.items[0].name).toBe('Matched: Keyboard');
	expect(parsed.nonceReceived).toBe('wp-rest-nonce-xyz');
	expect(pageErrors).toEqual([]);
});

test('WebMCP ES module falls back gracefully without errors when modelContext is unavailable', async ({ page }) => {
	const pageErrors = [];
	page.on('pageerror', (err) => pageErrors.push(err.message));

	await page.goto(`${baseUrl}/storefront-without-webmcp`);
	await expect(page.locator('h1')).toHaveText('Fallback Storefront');
	expect(pageErrors).toEqual([]);
});
