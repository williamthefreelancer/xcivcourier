(() => {
	const modal = document.querySelector('[data-xciv-booking-modal]');
	if (!modal) return;

	const panel = modal.querySelector('[data-xciv-booking-panel]');
	const openers = document.querySelectorAll('[data-xciv-booking-open]');
	const closers = modal.querySelectorAll('[data-xciv-booking-close]');

	const focusable = () =>
		panel
			? panel.querySelectorAll(
					'a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])'
				)
			: [];

	const setFieldValue = (form, selectors, value) => {
		if (!value) return;
		for (const sel of selectors) {
			const el = form.querySelector(sel);
			if (el) {
				el.value = value;
				return el;
			}
		}
		return null;
	};

	const applyPrefill = (params) => {
		const form = modal.querySelector('[data-xciv-booking-form]');
		if (!form || !params) return;

		const service = params.get('xciv_service') || '';
		if (service) {
			const radio = form.querySelector(`[data-xciv-service][value="${CSS.escape(service)}"]`);
			if (radio) {
				radio.checked = true;
				radio.dispatchEvent(new Event('change', { bubbles: true }));
			}
		}

		const resolvedService =
			service ||
			(form.querySelector('[data-xciv-service]:checked') || {}).value ||
			'';

		const store = params.get('xciv_store') || '';
		const eventName = params.get('xciv_event') || '';
		const item = params.get('xciv_item') || '';
		const note = params.get('xciv_note') || '';

		// Drop / custom → event_name (+ brand_item). Store queues → store_name.
		if (resolvedService === 'hold_spot' || resolvedService === 'custom') {
			setFieldValue(
				form,
				['[data-xciv-field="event_name"] input', 'input[name="event_name"]'],
				eventName || store
			);
			setFieldValue(
				form,
				['[data-xciv-field="brand_item"] input', 'input[name="brand_item"]'],
				item || note
			);
			if (resolvedService === 'custom' && note) {
				setFieldValue(
					form,
					['[data-xciv-field="custom_details"] textarea', 'textarea[name="custom_details"]'],
					note
				);
			}
		} else {
			setFieldValue(
				form,
				['[data-xciv-field="store_name"] input', 'input[name="store_name"]'],
				store
			);
			if (resolvedService === 'personal_shop' && note) {
				setFieldValue(
					form,
					['[data-xciv-field="shopping_list"] textarea', 'textarea[name="shopping_list"]'],
					note
				);
			}
		}

		const loc = params.get('xciv_loc') || '';
		if (loc) {
			setFieldValue(form, ['input[name="location"]', 'textarea[name="location"]', '[data-xciv-location]'], loc);
		}

		const city = params.get('xciv_city') || '';
		if (city) {
			setFieldValue(form, ['input[name="city"]', '[data-xciv-city]'], city);
		}

		const venueId = params.get('xciv_venue') || '';
		const venueInput = form.querySelector('[data-xciv-venue-id], input[name="venue_id"]');
		if (venueInput) venueInput.value = venueId;

		form.dispatchEvent(
			new CustomEvent('xciv:venue-prefill', {
				bubbles: true,
				detail: {
					venueId,
					service: resolvedService,
					lockedService: Boolean(service),
				},
			})
		);
	};

	const open = (params) => {
		applyPrefill(params);
		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		document.body.classList.add('xciv-booking-modal-open');
		const first = focusable()[0];
		if (first) first.focus();
	};

	const close = () => {
		modal.classList.remove('is-open');
		modal.setAttribute('aria-hidden', 'true');
		document.body.classList.remove('xciv-booking-modal-open');
	};

	const paramsFromOpener = (btn) => {
		try {
			const href = btn.getAttribute('href') || '';
			if (href) return new URL(href, window.location.origin).searchParams;
		} catch (err) {
			/* ignore */
		}
		const service = btn.getAttribute('data-xciv-service') || '';
		if (service) {
			const p = new URLSearchParams();
			p.set('xciv_service', service);
			return p;
		}
		return new URLSearchParams();
	};

	openers.forEach((btn) => {
		btn.addEventListener('click', (event) => {
			event.preventDefault();
			open(paramsFromOpener(btn));
		});
	});

	closers.forEach((el) => {
		el.addEventListener('click', (event) => {
			if (el === modal && event.target !== modal) return;
			close();
		});
	});

	modal.addEventListener('click', (event) => {
		if (event.target === modal) close();
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && modal.classList.contains('is-open')) {
			close();
		}
	});

	if (window.location.hash === '#book') {
		open(new URLSearchParams(window.location.search));
	}
})();
