/**
 * Nextgenware WooCommerce AI Bridge - Admin Dashboard AJAX Controller.
 */
(function () {
	'use strict';

	const config = window.ngwWcAiAdmin || {};
	if (!config.ajaxUrl || !config.nonce) {
		return;
	}

	const root = document.getElementById('ngw-ai-dashboard-root');
	if (!root) {
		return;
	}

	const panelContainer = document.getElementById('ngw-ai-panel-container');
	const globalProcessing = document.getElementById('ngw-ai-global-processing');
	const toastStack = document.getElementById('ngw-ai-toast-stack');

	function showFlash(message, type = 'success') {
		if (!toastStack || !message) {
			return;
		}
		const toast = document.createElement('div');
		toast.className = `ngw-ai-toast ${type === 'error' ? 'ngw-ai-toast--error' : ''}`;
		toast.setAttribute('role', 'status');

		const text = document.createElement('span');
		text.textContent = message;

		const closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'ngw-ai-toast-close';
		closeBtn.setAttribute('aria-label', 'Dismiss');
		closeBtn.textContent = '×';
		closeBtn.addEventListener('click', () => toast.remove());

		toast.appendChild(text);
		toast.appendChild(closeBtn);
		toastStack.appendChild(toast);

		window.setTimeout(() => {
			if (toast.parentNode) {
				toast.remove();
			}
		}, 4500);
	}

	function setProcessing(isBusy, formEl = null) {
		if (globalProcessing) {
			globalProcessing.classList.toggle('is-visible', isBusy);
		}
		if (panelContainer) {
			panelContainer.classList.toggle('is-loading', isBusy);
		}
		if (formEl) {
			const buttons = formEl.querySelectorAll('button[type="submit"], input[type="submit"]');
			buttons.forEach((btn) => {
				if (isBusy) {
					btn.dataset.originalLabel = btn.tagName === 'INPUT' ? btn.value : btn.textContent;
					if (btn.tagName === 'INPUT') {
						btn.value = 'Processing...';
					} else {
						btn.textContent = 'Processing...';
					}
					btn.disabled = true;
				} else {
					if (btn.dataset.originalLabel) {
						if (btn.tagName === 'INPUT') {
							btn.value = btn.dataset.originalLabel;
						} else {
							btn.textContent = btn.dataset.originalLabel;
						}
					}
					btn.disabled = false;
				}
			});
		}
	}

	function updateActiveTabNav(tabSlug) {
		const tabs = root.querySelectorAll('.ngw-ai-tab');
		tabs.forEach((el) => {
			el.classList.toggle('is-active', el.dataset.tab === tabSlug);
		});
	}

	async function loadTab(tabSlug, pushUrl = true) {
		setProcessing(true);
		try {
			const body = new URLSearchParams({
				action: 'ngw_wc_ai_load_tab',
				nonce: config.nonce,
				tab: tabSlug,
			});

			const response = await fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
			});

			const json = await response.json();
			if (!response.ok || !json.success) {
				showFlash(json?.data?.message || 'Failed to load tab.', 'error');
				return;
			}

			if (panelContainer && typeof json.data.html === 'string') {
				panelContainer.innerHTML = json.data.html;
			}
			updateActiveTabNav(json.data.tab || tabSlug);

			if (pushUrl && window.history && window.history.replaceState) {
				const url = new URL(window.location.href);
				url.searchParams.set('tab', json.data.tab || tabSlug);
				url.searchParams.delete('updated');
				window.history.replaceState({}, '', url.toString());
			}
		} catch (err) {
			showFlash('Network error while switching tabs.', 'error');
		} finally {
			setProcessing(false);
		}
	}

	async function submitAjaxForm(form) {
		const actionInput = form.querySelector('input[name="action"]');
		const rawAction = actionInput ? actionInput.value : '';
		if (!rawAction.startsWith('ngw_wc_ai_')) {
			return;
		}

		setProcessing(true, form);
		try {
			const formData = new FormData(form);
			formData.set('action', 'ngw_wc_ai_save_action');
			formData.set('sub_action', rawAction);
			formData.set('nonce', config.nonce);

			const response = await fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData,
			});

			const json = await response.json();
			if (!response.ok || !json.success) {
				showFlash(json?.data?.message || 'Failed to save settings.', 'error');
				return;
			}

			if (panelContainer && typeof json.data.html === 'string') {
				panelContainer.innerHTML = json.data.html;
			}
			if (json.data.tab) {
				updateActiveTabNav(json.data.tab);
			}
			showFlash(json.data.message || 'Settings saved successfully.', 'success');
		} catch (err) {
			showFlash('Network error while saving settings.', 'error');
		} finally {
			setProcessing(false, form);
		}
	}

	root.addEventListener('click', (event) => {
		const tabLink = event.target.closest('.ngw-ai-tab');
		if (tabLink && tabLink.dataset.tab) {
			event.preventDefault();
			loadTab(tabLink.dataset.tab, true);
		}
	});

	root.addEventListener('submit', (event) => {
		const form = event.target.closest('form.ngw-ai-ajax-form');
		if (form) {
			event.preventDefault();
			submitAjaxForm(form);
		}
	});
})();
