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
 * @returns {{ registerTool?: Function, provideContext?: Function }|null}
 */
export function detectModelContext(doc, nav) {
	const candidate =
		arguments.length === 0
			? (typeof document !== 'undefined' && document.modelContext) ||
				(typeof navigator !== 'undefined' && navigator.modelContext) ||
				null
			: doc?.modelContext || nav?.modelContext || null;

	if (
		!candidate ||
		(typeof candidate.registerTool !== 'function' && typeof candidate.provideContext !== 'function')
	) {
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
 * Inject WebMCP discovery meta tags into document.head when running in a browser.
 *
 * @param {Document|undefined} doc
 * @param {string} toolsUrl
 */
function injectDiscoveryMetaTags(doc, toolsUrl) {
	if (!doc?.head || typeof doc.createElement !== 'function') {
		return;
	}

	if (!doc.head.querySelector?.('meta[name="webmcp-manifest"]')) {
		const metaManifest = doc.createElement('meta');
		metaManifest.name = 'webmcp-manifest';
		metaManifest.content = toolsUrl;
		doc.head.appendChild(metaManifest);
	}

	if (!doc.head.querySelector?.('meta[name="webmcp-version"]')) {
		const metaVersion = doc.createElement('meta');
		metaVersion.name = 'webmcp-version';
		metaVersion.content = '1.0';
		doc.head.appendChild(metaVersion);
	}
}

/**
 * Expose a lightweight same-origin fallback API on window for browser agents.
 *
 * @param {Window|undefined} win
 * @param {string} toolsUrl
 * @param {Array<{ name: string, description: string, inputSchema: object, execute: Function }>} toolDefinitions
 */
function exposePublicFallback(win, toolsUrl, toolDefinitions) {
	if (!win || typeof win !== 'object') {
		return;
	}

	const toolMap = {};
	for (const tool of toolDefinitions) {
		toolMap[tool.name] = {
			description: tool.description,
			inputSchema: tool.inputSchema,
			call: (args) => tool.execute(args),
		};
	}

	win.ngwWcAiTools = {
		manifestUrl: toolsUrl,
		tools: toolMap,
		list: () => toolDefinitions.map((t) => t.name),
		call: (toolName, args) => {
			if (!toolMap[toolName]) {
				return Promise.reject(new Error(`Unknown WebMCP tool: ${toolName}`));
			}
			return toolMap[toolName].call(args);
		},
	};
}

/**
 * Discover enabled tools and register them with WebMCP if supported.
 *
 * @param {{ toolsUrl: string, executeBaseUrl: string, nonce: string }} config
 * @param {{ doc?: Document, nav?: Navigator, win?: Window, fetchFn?: typeof fetch }} deps
 * @returns {Promise<{ supported: boolean, registered: string[] }>}
 */
export async function registerWebMcpTools(config, deps = {}) {
	const hasExplicitDocOrNav = deps.doc !== undefined || deps.nav !== undefined;
	const doc = hasExplicitDocOrNav ? deps.doc : typeof document !== 'undefined' ? document : undefined;
	const nav = hasExplicitDocOrNav ? deps.nav : typeof navigator !== 'undefined' ? navigator : undefined;
	const win = deps.win !== undefined ? deps.win : typeof window !== 'undefined' ? window : undefined;

	const modelContext = hasExplicitDocOrNav ? detectModelContext(deps.doc, deps.nav) : detectModelContext();
	const aiTools = win?.ai?.tools ?? nav?.ai?.tools ?? null;
	const hasLegacyAiTools = Boolean(aiTools && typeof aiTools.register === 'function');

	if (!modelContext && !hasLegacyAiTools) {
		return { supported: false, registered: [] };
	}

	if (!config?.toolsUrl || !config?.executeBaseUrl) {
		return { supported: true, registered: [] };
	}

	const fetchFn = deps.fetchFn || fetch;
	const listResponse = await fetchFn(config.toolsUrl, {
		method: 'GET',
		credentials: 'same-origin',
		cache: 'no-store',
	});

	if (!listResponse.ok) {
		if (typeof console !== 'undefined' && typeof console.warn === 'function') {
			console.warn(`[WebMCP] Failed to load tools (${listResponse.status}).`);
		}
		return { supported: true, registered: [] };
	}

	const data = await listResponse.json();
	const tools = Array.isArray(data?.tools) ? data.tools : [];
	const toolDefinitions = [];

	for (const tool of tools) {
		if (!tool?.name || !tool?.inputSchema) {
			continue;
		}

		const annotations = tool.annotations
			? {
					readOnlyHint: Boolean(tool.annotations.readOnlyHint ?? tool.annotations.readonly),
				}
			: undefined;

		toolDefinitions.push({
			name: tool.name,
			description: tool.description || '',
			inputSchema: tool.inputSchema,
			annotations,
			execute: (args) => executeRestTool(config.executeBaseUrl, config.nonce || '', tool.name, args, fetchFn),
		});
	}

	injectDiscoveryMetaTags(doc, config.toolsUrl);
	exposePublicFallback(win, config.toolsUrl, toolDefinitions);

	const registered = [];

	if (modelContext && typeof modelContext.registerTool === 'function') {
		for (const toolDef of toolDefinitions) {
			try {
				await modelContext.registerTool(toolDef);
				registered.push(toolDef.name);
			} catch (err) {
				if (typeof console !== 'undefined' && typeof console.warn === 'function') {
					console.warn(`[WebMCP] Failed to register tool "${toolDef.name}":`, err);
				}
			}
		}
		if (typeof console !== 'undefined' && typeof console.info === 'function') {
			console.info(`[WebMCP] Registered ${registered.length} tools via modelContext.registerTool().`);
		}
		return { supported: true, registered };
	}

	if (modelContext && typeof modelContext.provideContext === 'function') {
		try {
			await modelContext.provideContext({ tools: toolDefinitions });
			return { supported: true, registered: toolDefinitions.map((t) => t.name) };
		} catch (err) {
			if (typeof console !== 'undefined' && typeof console.warn === 'function') {
				console.warn('[WebMCP] modelContext.provideContext() failed:', err);
			}
		}
	}

	if (hasLegacyAiTools) {
		try {
			await aiTools.register({
				name: 'WooCommerce AI Bridge',
				tools: toolDefinitions,
			});
			return { supported: true, registered: toolDefinitions.map((t) => t.name) };
		} catch (err) {
			if (typeof console !== 'undefined' && typeof console.warn === 'function') {
				console.warn('[WebMCP] Legacy ai.tools.register() failed:', err);
			}
		}
	}

	return { supported: true, registered };
}

/**
 * Resolve WebMCP client config from window.ngwWcAiWebMcp, script data attributes, or <link rel="webmcp-manifest">.
 *
 * @param {Document|undefined} doc
 * @param {Window|undefined} win
 * @returns {{ toolsUrl: string, executeBaseUrl: string, nonce: string }|null}
 */
export function resolveClientConfig(
	doc = typeof document !== 'undefined' ? document : undefined,
	win = typeof window !== 'undefined' ? window : undefined
) {
	if (win?.ngwWcAiWebMcp?.toolsUrl) {
		return win.ngwWcAiWebMcp;
	}

	const scriptEl = doc?.getElementById?.('ngw-wc-ai-webmcp-bridge-js');
	if (scriptEl?.dataset?.toolsUrl) {
		return {
			toolsUrl: scriptEl.dataset.toolsUrl,
			executeBaseUrl: scriptEl.dataset.executeBaseUrl || scriptEl.dataset.toolsUrl,
			nonce: scriptEl.dataset.nonce || '',
		};
	}

	const manifestHref = doc?.querySelector?.('link[rel="webmcp-manifest"]')?.getAttribute?.('href');
	if (manifestHref) {
		return {
			toolsUrl: manifestHref,
			executeBaseUrl: manifestHref,
			nonce: '',
		};
	}

	return null;
}

// Auto-initialize in browser environments when config or script tag is present.
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
	const boot = () => {
		const config = resolveClientConfig(document, window);
		if (!config) {
			return;
		}
		registerWebMcpTools(config).catch((err) => {
			if (typeof console !== 'undefined' && typeof console.warn === 'function') {
				console.warn('[WebMCP] Initialization failed:', err);
			}
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
}
