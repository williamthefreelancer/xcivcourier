(() => {
	'use strict';

	const cfg = window.xcivDispatch || {};
	const root = document.querySelector('[data-xciv-dispatch]');
	if (!root || !cfg.restUrl) return;

	const listEl = root.querySelector('[data-xciv-dispatch-list]');
	const stages =
		cfg.stages ||
		(() => {
			try {
				const el = root.querySelector('[data-xciv-dispatch-stages]');
				return el ? JSON.parse(el.textContent || '{}') : {};
			} catch (e) {
				return {};
			}
		})();

	const full = root.getAttribute('data-xciv-dispatch-full') === '1';

	async function api(path, options = {}) {
		const res = await fetch(cfg.restUrl.replace(/\/?$/, '/') + path.replace(/^\//, ''), {
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce || '',
			},
			...options,
		});
		const data = await res.json().catch(() => ({}));
		if (!res.ok) {
			throw new Error((data && data.message) || cfg.i18n?.error || 'Error');
		}
		return data;
	}

	function stageOptions(current) {
		return Object.keys(stages)
			.map((key) => {
				const label = stages[key]?.label || key;
				const sel = key === current ? ' selected' : '';
				return `<option value="${key}"${sel}>${label}</option>`;
			})
			.join('');
	}

	function renderRow(order) {
		const badge =
			order.family === 'courier-purple'
				? 'Purple'
				: order.family === 'courier-one'
					? 'One'
					: 'Open';
		const ping = order.track?.has_ping
			? `${Number(order.track.lat).toFixed(4)}, ${Number(order.track.lng).toFixed(4)}`
			: '—';
		return `
			<article class="xciv-dispatch-row" data-order-id="${order.id}">
				<div class="xciv-dispatch-row__main">
					<strong>#${order.id}</strong>
					<span class="xciv-dispatch-badge">${badge}${order.dedicated ? ' · dedicated' : ''}</span>
					<span>${order.customer || ''}</span>
					<span>${order.service || ''}</span>
					<span>${order.location || ''}</span>
					<span>${order.start || ''}</span>
					<span class="xciv-dispatch-ping">${ping}</span>
				</div>
				<div class="xciv-dispatch-row__actions">
					<select data-xciv-status>${stageOptions(order.status)}</select>
					<button type="button" class="button" data-xciv-assign>${cfg.i18n?.assign || 'Assign me'}</button>
					<button type="button" class="button" data-xciv-ping>${cfg.i18n?.ping || 'Ping GPS'}</button>
					${full ? `<button type="button" class="button" data-xciv-thread>Chat</button>` : ''}
					<a class="button" href="${order.edit_url || '#'}" target="_blank" rel="noopener">Woo</a>
				</div>
			</article>
		`;
	}

	async function load() {
		if (!listEl) return;
		try {
			const data = await api('dispatch');
			const orders = data.orders || [];
			if (!orders.length) {
				listEl.innerHTML = `<p class="xciv-dispatch-empty">${cfg.i18n?.empty || 'No open bookings.'}</p>`;
				return;
			}
			listEl.innerHTML = orders.map(renderRow).join('');
		} catch (err) {
			listEl.innerHTML = `<p class="xciv-dispatch-empty">${err.message || cfg.i18n?.error}</p>`;
		}
	}

	async function pingGps(orderId) {
		if (!navigator.geolocation) {
			alert('Geolocation unavailable');
			return;
		}
		navigator.geolocation.getCurrentPosition(
			async (pos) => {
				await api(`orders/${orderId}/ping`, {
					method: 'POST',
					body: JSON.stringify({
						lat: pos.coords.latitude,
						lng: pos.coords.longitude,
					}),
				});
				await load();
			},
			() => alert('Could not read GPS'),
			{ enableHighAccuracy: true, timeout: 12000 }
		);
	}

	listEl?.addEventListener('change', async (event) => {
		const select = event.target.closest('[data-xciv-status]');
		if (!select) return;
		const row = select.closest('[data-order-id]');
		const id = row?.getAttribute('data-order-id');
		if (!id) return;
		try {
			await api(`orders/${id}/status`, {
				method: 'POST',
				body: JSON.stringify({ status: select.value }),
			});
		} catch (err) {
			alert(err.message || cfg.i18n?.error);
			load();
		}
	});

	listEl?.addEventListener('click', async (event) => {
		const row = event.target.closest('[data-order-id]');
		const id = row?.getAttribute('data-order-id');
		if (!id) return;

		if (event.target.closest('[data-xciv-assign]')) {
			try {
				await api(`orders/${id}/assign`, { method: 'POST', body: '{}' });
				await load();
			} catch (err) {
				alert(err.message || cfg.i18n?.error);
			}
			return;
		}

		if (event.target.closest('[data-xciv-ping]')) {
			pingGps(id);
			return;
		}

		if (event.target.closest('[data-xciv-thread]')) {
			openThread(id, row);
		}
	});

	const dialog = root.querySelector('[data-xciv-dispatch-thread]');
	let threadOrderId = 0;

	async function openThread(id, row) {
		if (!dialog) return;
		threadOrderId = Number(id);
		const title = dialog.querySelector('[data-xciv-thread-title]');
		if (title) title.textContent = `Order #${id}`;
		dialog.hidden = false;
		if (typeof dialog.showModal === 'function') dialog.showModal();
		await refreshThread();
	}

	async function refreshThread() {
		const box = dialog?.querySelector('[data-xciv-thread-messages]');
		if (!box || !threadOrderId) return;
		const data = await api(`orders/${threadOrderId}/thread`);
		const msgs = data.messages || [];
		box.innerHTML = msgs
			.map(
				(m) =>
					`<p><strong>${m.name || m.role}</strong> <span>${m.at || ''}</span><br>${m.message || ''}</p>`
			)
			.join('');
	}

	dialog?.querySelector('[data-xciv-thread-send]')?.addEventListener('click', async () => {
		const input = dialog.querySelector('[data-xciv-thread-input]');
		const message = (input?.value || '').trim();
		if (!message || !threadOrderId) return;
		await api(`orders/${threadOrderId}/thread`, {
			method: 'POST',
			body: JSON.stringify({ message }),
		});
		if (input) input.value = '';
		await refreshThread();
	});

	root.querySelector('[data-xciv-dispatch-refresh]')?.addEventListener('click', load);

	load();
	setInterval(load, 30000);
})();
