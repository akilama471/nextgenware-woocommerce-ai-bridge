import test from 'node:test';
import assert from 'node:assert/strict';
import { detectModelContext, registerWebMcpTools } from '../../assets/js/webmcp-bridge.js';

test('detectModelContext returns null when WebMCP is unavailable', () => {
	assert.equal(detectModelContext({}, {}), null);
});

test('detectModelContext prefers document.modelContext and falls back to navigator.modelContext', () => {
	const docCtx = { registerTool() {} };
	const navCtx = { registerTool() {} };

	assert.equal(detectModelContext({ modelContext: docCtx }, { modelContext: navCtx }), docCtx);
	assert.equal(detectModelContext({}, { modelContext: navCtx }), navCtx);
});

test('registerWebMcpTools falls back gracefully when WebMCP is unavailable', async () => {
	const result = await registerWebMcpTools(
		{ toolsUrl: '/wp-json/nextgenware-ai/v1/webmcp/tools', executeBaseUrl: '/wp-json/nextgenware-ai/v1/webmcp/tools', nonce: 'abc' },
		{ doc: {}, nav: {} }
	);

	assert.deepEqual(result, { supported: false, registered: [] });
});

test('registerWebMcpTools registers tools and executes via same-origin fetch with nonce', async () => {
	const registeredTools = [];
	const fetchCalls = [];

	const doc = {
		modelContext: {
			registerTool(tool) {
				registeredTools.push(tool);
			},
		},
	};

	const mockFetch = async (url, options) => {
		fetchCalls.push({ url, options });
		if (options.method === 'GET') {
			return {
				ok: true,
				async json() {
					return {
						tools: [
							{
								name: 'search_products',
								description: 'Search products',
								inputSchema: { type: 'object', properties: { query: { type: 'string' } } },
								annotations: { readonly: true },
							},
						],
					};
				},
			};
		}

		return {
			ok: true,
			async json() {
				return { items: [{ id: 1, name: 'Laptop' }] };
			},
		};
	};

	const result = await registerWebMcpTools(
		{
			toolsUrl: 'https://store.test/wp-json/nextgenware-ai/v1/webmcp/tools',
			executeBaseUrl: 'https://store.test/wp-json/nextgenware-ai/v1/webmcp/tools',
			nonce: 'nonce-123',
		},
		{ doc, nav: {}, fetchFn: mockFetch }
	);

	assert.equal(result.supported, true);
	assert.deepEqual(result.registered, ['search_products']);
	assert.equal(registeredTools.length, 1);

	const execResult = await registeredTools[0].execute({ query: 'Laptop' });
	assert.equal(fetchCalls[0].options.headers, undefined);
	assert.equal(fetchCalls[1].options.credentials, 'same-origin');
	assert.equal(fetchCalls[1].options.headers['X-WP-Nonce'], 'nonce-123');
	assert.match(execResult.content[0].text, /Laptop/);
});

test('registerWebMcpTools falls back to navigator.modelContext.provideContext', async () => {
	let providedPayload = null;
	const nav = {
		modelContext: {
			async provideContext(payload) {
				providedPayload = payload;
			},
		},
	};

	const mockFetch = async () => ({
		ok: true,
		async json() {
			return {
				tools: [
					{
						name: 'get_store_info',
						description: 'Store info',
						inputSchema: { type: 'object', properties: {} },
						annotations: { readonly: true },
					},
				],
			};
		},
	});

	const result = await registerWebMcpTools(
		{
			toolsUrl: 'https://store.test/wp-json/nextgenware-ai/v1/webmcp/tools',
			executeBaseUrl: 'https://store.test/wp-json/nextgenware-ai/v1/webmcp/tools',
			nonce: 'nonce-456',
		},
		{ doc: {}, nav, win: {}, fetchFn: mockFetch }
	);

	assert.equal(result.supported, true);
	assert.deepEqual(result.registered, ['get_store_info']);
	assert.equal(providedPayload.tools.length, 1);
	assert.equal(providedPayload.tools[0].annotations.readOnlyHint, true);
});
