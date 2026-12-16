/**
 * Nextgenware WooCommerce AI Bridge - WebMCP ES Module.
 *
 * Detects browser WebMCP availability (document.modelContext / navigator.modelContext),
 * fetches enabled tool schemas from the same-origin WordPress REST bridge,
 * and registers them with graceful fallback when WebMCP is unavailable.
 */

/**
 * Detect a compliant WebMCP ModelContext API on document or navigator.
 *
 * @param {Document|undefined} doc
 * @param {Navigator|undefined} nav
 * @returns {{ registerTool: Function }|null}
 */
export function detectModelContext(
	doc = typeof document !== 'undefined' ? document : undefined,
	nav = typeof navigator !== 'undefined' ? navigator : undefined
) {
	const candidate = doc?.modelContext || nav?.modelContext || null;
	if (!candidate || typeof candidate.registerTool !== 'function') {
		return null;
	}
	return candidate;
}

/**
 * Execute a WooCommerce AI tool via the same-origin WordPress REST bridge.
 *
 * @param {string} executeBaseUrl
 * @param {string} nonce
 * @param {string} toolName
 * @param {Record<string, unknown>} args
 * @param {typeof fetch} fetchFn
 * @returns {Promise<{ content: Array<{ type: string, text: string }>, isError?: boolean }>}
 */
export async function executeRestTool(
	executeBaseUrl,
	nonce,
	toolName,
	args = {},
	fetchFn = fetch
) {
	const url = `${executeBaseUrl.replace(/\/$/, '')}/${encodeURIComponent(toolName)}/execute`;

	const response = await fetchFn(url, {
		method: 'POST',
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': nonce,
		},
		body: JSON.stringify({ arguments: args ?? {} }),
	});

	const payload = await response.json();

	if (!response.ok) {
		const message = payload?.message || `Tool execution failed (${response.status}).`;
		return {
			isError: true,
			content: [{ type: 'text', text: JSON.stringify({ error: true, code: payload?.code || 'rest_error', message }) }],
		};
	}

	return {
		content: [{ type: 'text', text: JSON.stringify(payload) }],
	};
}

/**
 * Discover enabled tools and register them with WebMCP if supported.
 *
 * @param {{ toolsUrl: string, executeBaseUrl: string, nonce: string }} config
 * @param {{ doc?: Document, nav?: Navigator, fetchFn?: typeof fetch }} deps
 * @returns {Promise<{ supported: boolean, registered: string[] }>}
 */
export async function registerWebMcpTools(config, deps = {}) {
	const modelContext = detectModelContext(deps.doc, deps.nav);
	if (!modelContext) {
		return { supported: false, registered: [] };
	}

	if (!config?.toolsUrl || !config?.executeBaseUrl) {
		return { supported: true, registered: [] };
	}

	const fetchFn = deps.fetchFn || fetch;
	const listResponse = await fetchFn(config.toolsUrl, {
		method: 'GET',
		credentials: 'same-origin',
		headers: {
			'X-WP-Nonce': config.nonce || '',
		},
	});

	if (!listResponse.ok) {
		return { supported: true, registered: [] };
	}

	const data = await listResponse.json();
	const tools = Array.isArray(data?.tools) ? data.tools : [];
	const registered = [];

	for (const tool of tools) {
		if (!tool?.name || !tool?.inputSchema) {
			continue;
		}

		modelContext.registerTool({
			name: tool.name,
			description: tool.description || '',
			inputSchema: tool.inputSchema,
			annotations: tool.annotations || undefined,
			execute: (args) => executeRestTool(config.executeBaseUrl, config.nonce || '', tool.name, args, fetchFn),
		});

		registered.push(tool.name);
	}

	return { supported: true, registered };
}

// Auto-initialize in browser environments when localized config is present.
if (typeof window !== 'undefined' && typeof document !== 'undefined' && window.ngwWcAiWebMcp) {
	const boot = () => {
		registerWebMcpTools(window.ngwWcAiWebMcp).catch(() => {
			// Graceful fallback: do not disrupt storefront UX if WebMCP registration fails.
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
}
