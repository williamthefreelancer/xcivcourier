(() => {
	const cfg = window.xcivBooking || {};
	const forms = document.querySelectorAll('[data-xciv-booking-form]');
	if (!forms.length) return;

	const services = cfg.services || {};
	const addons = cfg.addons || {};
	const venues = cfg.venues || {};
	const hubs = cfg.hubs || {};
	const fareCfg = cfg.fare || {};
	const basePrice = Number(cfg.basePrice || 50);
	const extraRate = Number(cfg.extraHourRate || 25);
	const i18n = cfg.i18n || {};

	const requiredByService = {
		hold_spot: ['event_name'],
		queue_open: ['store_name'],
		secure_pickup: ['store_name', 'order_ref'],
		personal_shop: ['store_name', 'shopping_list'],
		custom: ['event_name', 'custom_details'],
	};

	const calcPrice = (startVal, endVal) => {
		if (!startVal || !endVal) {
			return { valid: false, hours: 0, billable: 0, price: 0, message: i18n.invalidWindow || 'Check your start and end times.' };
		}
		const start = new Date(startVal);
		const end = new Date(endVal);
		if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end <= start) {
			return { valid: false, hours: 0, billable: 0, price: 0, message: i18n.invalidWindow || 'Check your start and end times.' };
		}

		const hours = (end - start) / 3600000;
		const billable = Math.max(2, Math.ceil(hours * 2) / 2);
		const price = basePrice + Math.max(0, billable - 2) * extraRate;
		const dow = start.getDay(); // 0 Sun … 3 Wed
		if (dow < 0 || dow > 3) {
			return {
				valid: false,
				hours,
				billable,
				price,
				message: 'Bookings are available Sunday–Wednesday only.',
			};
		}
		return { valid: true, hours, billable, price, message: '' };
	};

	const addonAllowed = (when, service, billable) => {
		switch (when) {
			case 'always':
				return true;
			case 'hold_or_open':
				return service === 'hold_spot' || service === 'queue_open';
			case 'not_pickup':
				return service !== 'secure_pickup';
			case 'shop_or_not_pickup':
				return service === 'personal_shop' || service !== 'secure_pickup';
			case 'long_wait':
				return billable >= 4;
			default:
				return false;
		}
	};

	forms.forEach((form) => {
		if (form.dataset.xcivBound === '1') return;
		form.dataset.xcivBound = '1';

		const status = form.querySelector('[data-xciv-booking-status]');
		const estimate = form.querySelector('[data-xciv-estimate]');
		const estimateFinal = form.querySelector('[data-xciv-estimate-final]');
		const deliveryHint = form.querySelector('[data-xciv-delivery-hint]');
		const hubHint = form.querySelector('[data-xciv-hub-hint]');
		const venueIdInput = form.querySelector('[data-xciv-venue-id], input[name="venue_id"]');
		const fulfillmentInput = form.querySelector('[data-xciv-fulfillment-mode], input[name="fulfillment_mode"]');
		const hubIdInput = form.querySelector('[data-xciv-hub-id], input[name="hub_id"]');
		const locationInput = form.querySelector('[data-xciv-location], input[name="location"]');
		const cityInput = form.querySelector('[data-xciv-city], input[name="city"]');
		const serviceInputs = form.querySelectorAll('[data-xciv-service]');
		const startInput = form.querySelector('[data-xciv-start]');
		const endInput = form.querySelector('[data-xciv-end]');
		const claimantSelect = form.querySelector('[data-xciv-claimant]');
		const claimantFields = form.querySelector('[data-xciv-claimant-fields]');
		const claimantInputs = form.querySelectorAll('[data-xciv-claimant-input]');
		const phoneInput = form.querySelector('[data-xciv-phone]');
		const paymentAckWrap = form.querySelector('[data-xciv-payment-ack]');
		const paymentAckInput = paymentAckWrap
			? paymentAckWrap.querySelector('input[name="payment_ack"]')
			: null;
		const submitBtn = form.querySelector('[data-xciv-submit]');
		const nextBtn = form.querySelector('[data-xciv-next]');
		const prevBtn = form.querySelector('[data-xciv-prev]');
		const stepStatus = form.querySelector('[data-xciv-step-status]');
		const stepPanels = Array.from(form.querySelectorAll('[data-xciv-step-panel]'));
		const stepItems = Array.from(form.querySelectorAll('[data-xciv-step-item]'));
		const stepCount = Number(form.getAttribute('data-xciv-step-count') || stepPanels.length || 1);
		let currentStep = Number(form.getAttribute('data-xciv-step') || 1);

		let liveQuote = null;
		let quoteTimer = null;
		let quoteSeq = 0;
		let slotTimer = null;
		let slotSeq = 0;
		let slotState = { available: true, message: '', checking: false };
		let quoteFailed = false;

		const selectedVenue = () => {
			const id = venueIdInput ? String(venueIdInput.value || '').trim() : '';
			return id && venues[id] ? venues[id] : null;
		};

		const fulfillmentMode = () =>
			fulfillmentInput && fulfillmentInput.value === 'pickup' ? 'pickup' : 'delivery';

		const deliveryFeeAmount = () => {
			if (fulfillmentMode() === 'pickup') return 0;
			if (liveQuote && liveQuote.ok) return Number(liveQuote.fee || 0);
			const venue = selectedVenue();
			return venue ? Number(venue.fee || 0) : 0;
		};

		const paintDeliveryHint = (fee, miles, mins, loading) => {
			if (!deliveryHint) return;
			if (loading) {
				deliveryHint.textContent = i18n.deliveryLive || 'Getting live delivery quote…';
				deliveryHint.hidden = false;
				return;
			}
			if (fee > 0) {
				const tpl = i18n.deliveryHint || '+$%1$s delivery · %2$s mi · ~%3$s min from hub';
				deliveryHint.textContent = tpl
					.replace('%1$s', String(Math.round(fee)))
					.replace('%2$s', Number(miles || 0).toFixed(1))
					.replace('%3$s', String(mins || 0));
			} else {
				deliveryHint.textContent = i18n.deliveryFree || 'Within hub range · no delivery fee';
			}
			deliveryHint.hidden = false;
		};

		const requestLiveQuote = () => {
			if (!fareCfg.enabled || !cfg.ajaxUrl) {
				updateDeliveryHint();
				return;
			}
			const venue = selectedVenue();
			const hubId = hubIdInput ? String(hubIdInput.value || '') : '';
			if (!venue || fulfillmentMode() === 'pickup') {
				liveQuote = null;
				updateDeliveryHint();
				return;
			}

			const venueId = venueIdInput ? String(venueIdInput.value || '') : '';
			paintDeliveryHint(0, 0, 0, true);
			const seq = ++quoteSeq;

			clearTimeout(quoteTimer);
			quoteTimer = setTimeout(async () => {
				try {
					const body = new FormData();
					body.set('action', 'xciv_fare_quote');
					body.set('nonce', cfg.nonce || '');
					body.set('hub_id', hubId);
					body.set('venue_id', venueId);
					const res = await fetch(cfg.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body,
					});
					const json = await res.json();
					if (seq !== quoteSeq) return;
					if (json && json.success && json.data) {
						quoteFailed = false;
						liveQuote = { ok: true, ...json.data };
						if (venues[venueId]) {
							venues[venueId].fee = Number(liveQuote.fee || 0);
							venues[venueId].miles = Number(liveQuote.miles || venues[venueId].miles || 0);
							venues[venueId].travelMins = Number(
								liveQuote.mins || venues[venueId].travelMins || 0
							);
							venues[venueId].near = Number(liveQuote.fee || 0) <= 0;
						}
						paintDeliveryHint(liveQuote.fee, liveQuote.miles, liveQuote.mins, false);
						syncAddons();
						return;
					}
					liveQuote = null;
					quoteFailed = true;
					if (json && json.data && json.data.out_of_range) {
						if (deliveryHint) {
							deliveryHint.textContent =
								(json.data && json.data.message) ||
								i18n.deliveryOor ||
								'Outside service range for this hub.';
							deliveryHint.hidden = false;
						}
						syncAddons();
						return;
					}
					if (deliveryHint) {
						deliveryHint.textContent =
							(json && json.data && json.data.message) ||
							i18n.deliveryFailed ||
							'Could not get a live delivery quote. Try again.';
						deliveryHint.hidden = false;
					}
					syncAddons();
				} catch (err) {
					if (seq !== quoteSeq) return;
					liveQuote = null;
					quoteFailed = true;
					if (deliveryHint) {
						deliveryHint.textContent =
							i18n.deliveryFailed || 'Could not get a live delivery quote. Try again.';
						deliveryHint.hidden = false;
					}
					syncAddons();
				}
			}, 280);
		};

		const updateDeliveryHint = () => {
			if (!deliveryHint) return;
			if (fulfillmentMode() === 'pickup') {
				deliveryHint.hidden = true;
				deliveryHint.textContent = '';
				return;
			}
			const venue = selectedVenue();
			if (!venue) {
				deliveryHint.hidden = true;
				deliveryHint.textContent = '';
				return;
			}
			if (liveQuote && liveQuote.ok) {
				paintDeliveryHint(liveQuote.fee, liveQuote.miles, liveQuote.mins, false);
				return;
			}
			paintDeliveryHint(Number(venue.fee || 0), venue.miles, venue.travelMins, false);
		};

		const syncHubHint = (mode, hub) => {
			if (!hubHint) return;
			if (!hub) {
				hubHint.hidden = true;
				hubHint.textContent = '';
				return;
			}
			const label = hub.label || hub.id || '';
			const zip = hub.zip ? ` (${hub.zip})` : '';
			const tpl =
				mode === 'pickup'
					? i18n.hubPickup || 'Pickup hub: %s — meet / collect near this area (ZIP shown publicly).'
					: i18n.hubDelivery || 'Lead delivery from %s hub area.';
			hubHint.textContent = tpl.replace('%s', `${label}${zip}`);
			hubHint.hidden = false;
		};

		let serviceLocked = false;

		const applyFulfillment = (mode) => {
			const next = mode === 'pickup' ? 'pickup' : 'delivery';
			if (fulfillmentInput) fulfillmentInput.value = next;
			const hubId = hubIdInput ? String(hubIdInput.value || '') : '';
			syncHubHint(next, hubs[hubId] || null);
			liveQuote = null;

			// Pickup prefers secure_pickup only when the customer did not pick a specific service
			// (e.g. from a listing / shop card). Never overwrite a locked venue service.
			if (next === 'pickup' && !serviceLocked) {
				const checked = form.querySelector('[data-xciv-service]:checked');
				if (checked && checked.value === 'hold_spot') {
					const pickupRadio = form.querySelector('[data-xciv-service][value="secure_pickup"]');
					if (pickupRadio) {
						pickupRadio.checked = true;
						refresh();
						return;
					}
				}
			}
			requestLiveQuote();
		};

		const applyHub = (hubId, hub) => {
			const resolved = hub || hubs[hubId] || null;
			if (hubIdInput) hubIdInput.value = hubId || '';
			const mode = fulfillmentInput ? fulfillmentInput.value : 'delivery';
			syncHubHint(mode, resolved);
			liveQuote = null;

			if (resolved) {
				if (cityInput && !cityInput.value.trim()) {
					cityInput.value = resolved.label || '';
				}
				if (
					mode === 'pickup' &&
					locationInput &&
					!locationInput.value.trim() &&
					!venueIdInput?.value
				) {
					locationInput.value = resolved.zip
						? `${resolved.label} hub · ${resolved.zip}`
						: `${resolved.label} hub`;
				}
			}
			requestLiveQuote();
		};

		const setStatus = (message, isError = false) => {
			if (!status) return;
			status.hidden = !message;
			status.textContent = message;
			status.dataset.error = isError ? 'true' : 'false';
		};

		const setSlotUi = (available, message, checking) => {
			slotState = {
				available: available !== false,
				message: message || '',
				checking: !!checking,
			};
			if (checking) {
				setStatus(i18n.slotChecking || 'Checking slot availability…');
				return;
			}
			if (!slotState.available) {
				setStatus(
					slotState.message ||
						i18n.slotFull ||
						'That time window is fully booked. Pick another slot.',
					true
				);
				if (submitBtn) submitBtn.disabled = true;
				if (nextBtn) nextBtn.disabled = true;
				return;
			}
			if (slotState.message) {
				setStatus(slotState.message);
			}
			if (submitBtn) submitBtn.disabled = false;
			if (nextBtn) nextBtn.disabled = false;
		};

		const requestSlotCheck = () => {
			if (!cfg.ajaxUrl || !cfg.nonce) return;
			const startVal = startInput ? startInput.value : '';
			const endVal = endInput ? endInput.value : '';
			const calc = calcPrice(startVal, endVal);
			if (!startVal || !endVal || !calc.valid) {
				slotState = { available: true, message: '', checking: false };
				return;
			}
			const hubId = hubIdInput ? String(hubIdInput.value || '') : '';
			const seq = ++slotSeq;
			setSlotUi(true, '', true);
			clearTimeout(slotTimer);
			slotTimer = setTimeout(async () => {
				try {
					const body = new FormData();
					body.set('action', 'xciv_slot_check');
					body.set('nonce', cfg.nonce || '');
					body.set('start', startVal);
					body.set('end', endVal);
					body.set('hub_id', hubId);
					const res = await fetch(cfg.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body,
					});
					const json = await res.json();
					if (seq !== slotSeq) return;
					if (json && json.success && json.data) {
						if (json.data.pending) {
							setSlotUi(true, '', false);
							return;
						}
						setSlotUi(
							json.data.available !== false,
							json.data.message ||
								(json.data.available === false
									? i18n.slotFull
									: i18n.slotAvailable || 'This window is available.'),
							false
						);
						return;
					}
					setSlotUi(true, '', false);
				} catch (err) {
					if (seq !== slotSeq) return;
					setSlotUi(true, '', false);
				}
			}, 320);
		};

		const selectedService = () => {
			const checked = form.querySelector('[data-xciv-service]:checked');
			return checked ? checked.value : '';
		};

		const syncServiceFields = () => {
			const service = selectedService();
			const def = services[service] || { fields: [] };
			const visible = new Set(def.fields || []);
			const required = new Set(requiredByService[service] || []);

			form.querySelectorAll('[data-xciv-field]').forEach((row) => {
				const key = row.getAttribute('data-xciv-field');
				if (key === 'claimant') {
					row.hidden = !visible.has('claimant');
					return;
				}
				const show = visible.has(key);
				row.hidden = !show;
				const input = row.querySelector('input, textarea, select');
				if (!input || !input.hasAttribute('data-xciv-conditional')) return;
				input.required = show && required.has(key);
				if (!show) {
					input.value = '';
				}
			});
		};

		const syncClaimant = () => {
			const other = claimantSelect && claimantSelect.value === 'other';
			if (claimantFields) claimantFields.hidden = !other;
			claimantInputs.forEach((input) => {
				input.required = Boolean(other);
				if (!other) input.value = '';
			});
		};

		const getCalc = () =>
			calcPrice(startInput ? startInput.value : '', endInput ? endInput.value : '');

		const renderEstimate = (el, calc, addonTotal) => {
			if (!el) return;
			const delivery = deliveryFeeAmount();
			if (!startInput?.value || !endInput?.value) {
				let hint = i18n.minHint || '$50 / 2-hour minimum · $25 each extra hour · Sun–Wed';
				if (delivery > 0) {
					hint += ` · +$${delivery.toFixed(0)} ${i18n.deliveryFee || 'delivery fee'}`;
				}
				el.textContent = hint;
				el.dataset.error = 'false';
				return;
			}
			if (!calc.valid) {
				el.textContent = calc.message;
				el.dataset.error = 'true';
				return;
			}
			const total = calc.price + addonTotal + delivery;
			el.dataset.error = 'false';
			let text = `${i18n.estimate || 'Estimated total'}: $${total.toFixed(0)} · ${calc.billable} billable hr${calc.billable === 1 ? '' : 's'}`;
			if (delivery > 0) {
				text += ` · +$${delivery.toFixed(0)} ${i18n.deliveryFee || 'delivery fee'}`;
			}
			el.textContent = text;
		};

		const syncAddons = () => {
			const service = selectedService();
			const calc = getCalc();
			const perks = cfg.perks || {};
			let addonTotal = 0;
			let liveSelected = false;
			let purchaseSelected = false;

			form.querySelectorAll('[data-xciv-addon]').forEach((row) => {
				const when = row.getAttribute('data-xciv-addon-when') || 'always';
				const slug = row.getAttribute('data-xciv-addon');
				let allowed = addonAllowed(when, service, calc.billable || 0);
				const input = row.querySelector('[data-xciv-addon-input]');
				const priceEl = row.querySelector('[data-xciv-addon-price]');

				if (slug === 'purchase_assist' && !perks.purchase_assist) {
					allowed = false;
					row.title = i18n.perkLocked || 'Purple membership unlocks this add-on.';
				} else {
					row.removeAttribute('title');
				}

				row.hidden = !allowed;
				row.classList.toggle('is-disabled', !allowed);
				if (!allowed && input) {
					input.checked = false;
				}

				if (slug === 'live_updates' && perks.free_sms && allowed && input) {
					input.checked = true;
					input.disabled = true;
					if (priceEl) priceEl.textContent = i18n.smsIncluded || 'Included';
					liveSelected = true;
					return;
				}
				if (input) input.disabled = false;

				if (allowed && input && input.checked) {
					const price = addons[slug] ? Number(addons[slug].price || 0) : 0;
					addonTotal += price;
					if (slug === 'live_updates') liveSelected = true;
					if (slug === 'purchase_assist') purchaseSelected = true;
				}
			});

			if (phoneInput) {
				phoneInput.required = liveSelected || Boolean(perks.free_sms);
			}

			if (paymentAckWrap) {
				paymentAckWrap.hidden = !purchaseSelected;
			}
			if (paymentAckInput) {
				paymentAckInput.required = purchaseSelected;
				if (!purchaseSelected) paymentAckInput.checked = false;
			}

			renderEstimate(estimate, calc, addonTotal);
			renderEstimate(estimateFinal, calc, addonTotal);
		};

		const preferRiderForService = (service) => {
			// Goods / shopping → e-tricycle; line sits → Uber passenger.
			const goods = service === 'personal_shop' || service === 'secure_pickup';
			const mode = goods ? 'tricycle' : 'rideshare';
			try {
				document.documentElement.setAttribute('data-xciv-rider', mode);
				window.localStorage.setItem('xciv_rider_mode', mode);
				window.dispatchEvent(
					new CustomEvent('xciv:rider', {
						detail: { mode, source: 'booking-service' },
					})
				);
			} catch (e) {
				/* ignore */
			}
		};

		const refresh = () => {
			syncServiceFields();
			syncClaimant();
			updateDeliveryHint();
			syncAddons();
			requestSlotCheck();
		};

		form.addEventListener('xciv:venue-prefill', (event) => {
			const detail = (event && event.detail) || {};
			if (detail.lockedService) {
				serviceLocked = true;
			}
			if (detail.service) {
				preferRiderForService(detail.service);
			}
			liveQuote = null;
			refresh();
			requestLiveQuote();
		});

		if (venueIdInput) {
			venueIdInput.addEventListener('change', () => {
				liveQuote = null;
				requestLiveQuote();
			});
		}

		window.addEventListener('xciv:fulfillment', (event) => {
			const mode = event.detail && event.detail.mode;
			if (mode) applyFulfillment(mode);
		});

		window.addEventListener('xciv:hub', (event) => {
			const detail = event.detail || {};
			if (detail.hubId) applyHub(detail.hubId, detail.hub);
		});

		// Seed from header / admin defaults.
		try {
			const ffAttr = document.documentElement.getAttribute('data-xciv-fulfillment');
			const hubAttr = document.documentElement.getAttribute('data-xciv-hub');
			const ff = ffAttr || (cfg.fulfillment && cfg.fulfillment.default_mode) || 'delivery';
			const hubId =
				hubAttr || (cfg.fulfillment && cfg.fulfillment.default_hub) || Object.keys(hubs)[0] || '';
			applyFulfillment(ff);
			if (hubId) applyHub(hubId, hubs[hubId]);
		} catch (e) {
			/* ignore */
		}

		const showStep = (step) => {
			currentStep = Math.min(Math.max(1, step), stepCount);
			form.setAttribute('data-xciv-step', String(currentStep));

			stepPanels.forEach((panel) => {
				const n = Number(panel.getAttribute('data-xciv-step-panel'));
				panel.hidden = n !== currentStep;
			});

			stepItems.forEach((item) => {
				const n = Number(item.getAttribute('data-xciv-step-item'));
				item.classList.toggle('is-active', n === currentStep);
				item.classList.toggle('is-done', n < currentStep);
				item.setAttribute('aria-current', n === currentStep ? 'step' : 'false');
			});

			if (stepStatus) {
				const template = i18n.stepOf || 'Step %1$s of %2$s';
				stepStatus.textContent = template
					.replace('%1$s', String(currentStep))
					.replace('%2$s', String(stepCount));
			}

			if (prevBtn) prevBtn.hidden = currentStep <= 1;
			if (nextBtn) nextBtn.hidden = currentStep >= stepCount;
			if (submitBtn) submitBtn.hidden = currentStep < stepCount;

			setStatus('');
			const firstField = form.querySelector(
				`[data-xciv-step-panel="${currentStep}"] input:not([type="hidden"]):not([disabled]), [data-xciv-step-panel="${currentStep}"] textarea, [data-xciv-step-panel="${currentStep}"] select`
			);
			if (firstField && typeof firstField.focus === 'function') {
				try {
					firstField.focus({ preventScroll: true });
				} catch (e) {
					firstField.focus();
				}
			}
		};

		const validateStep = (step) => {
			const panel = form.querySelector(`[data-xciv-step-panel="${step}"]`);
			if (!panel) return true;

			if (step === 3) {
				const calc = getCalc();
				if (!calc.valid) {
					setStatus(calc.message || i18n.invalidWindow || 'Check your start and end times.', true);
					return false;
				}
				if (slotState.checking) {
					setStatus(i18n.slotChecking || 'Checking slot availability…', true);
					return false;
				}
				if (!slotState.available) {
					setStatus(
						slotState.message ||
							i18n.slotFull ||
							'That time window is fully booked. Pick another slot.',
						true
					);
					return false;
				}
			}

			if (step === 5) {
				const liveChecked = form.querySelector('[data-xciv-addon="live_updates"] [data-xciv-addon-input]:checked');
				if (liveChecked && phoneInput && !phoneInput.value.trim()) {
					// Phone required when Live SMS is selected; selection is on last step,
					// so re-check on submit. Here only enforce if already required.
				}
			}

			const fields = panel.querySelectorAll('input, textarea, select');
			for (const field of fields) {
				if (field.disabled || field.closest('[hidden]')) continue;
				if (!field.checkValidity()) {
					field.reportValidity();
					setStatus(i18n.required || 'Please complete the required fields.', true);
					return false;
				}
			}

			setStatus('');
			return true;
		};

		serviceInputs.forEach((input) =>
			input.addEventListener('change', () => {
				preferRiderForService(selectedService());
				refresh();
			})
		);
		if (startInput) startInput.addEventListener('change', refresh);
		if (endInput) endInput.addEventListener('change', refresh);
		if (startInput) startInput.addEventListener('input', requestSlotCheck);
		if (endInput) endInput.addEventListener('input', requestSlotCheck);
		if (claimantSelect) claimantSelect.addEventListener('change', refresh);
		form.querySelectorAll('[data-xciv-addon-input]').forEach((input) => {
			input.addEventListener('change', refresh);
		});

		if (nextBtn) {
			nextBtn.addEventListener('click', () => {
				if (!validateStep(currentStep)) return;
				showStep(currentStep + 1);
			});
		}

		if (prevBtn) {
			prevBtn.addEventListener('click', () => {
				showStep(currentStep - 1);
			});
		}

		refresh();
		showStep(currentStep);

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			setStatus('');

			if (currentStep < stepCount) {
				if (!validateStep(currentStep)) return;
				showStep(currentStep + 1);
				return;
			}

			for (let step = 1; step <= stepCount; step += 1) {
				if (!validateStep(step)) {
					showStep(step);
					return;
				}
			}

			const calc = getCalc();
			if (!calc.valid) {
				showStep(3);
				setStatus(calc.message || i18n.invalidWindow || 'Check your start and end times.', true);
				return;
			}

			if (!slotState.available || slotState.checking) {
				showStep(3);
				setStatus(
					slotState.message ||
						i18n.slotFull ||
						'That time window is fully booked. Pick another slot.',
					true
				);
				return;
			}

			if (
				fulfillmentMode() === 'delivery' &&
				selectedVenue() &&
				quoteFailed &&
				!(liveQuote && liveQuote.ok)
			) {
				setStatus(
					i18n.deliveryFailed || 'Could not get a live delivery quote. Try again.',
					true
				);
				return;
			}

			const agree = form.querySelector('input[name="agreement"]');
			if (agree && !agree.checked) {
				setStatus(i18n.agree || 'You must agree to the booking terms.', true);
				return;
			}

			const liveSelected = Boolean(
				form.querySelector('[data-xciv-addon="live_updates"] [data-xciv-addon-input]:checked')
			);
			if (liveSelected && phoneInput && !phoneInput.value.trim()) {
				showStep(5);
				setStatus(i18n.smsPhone || 'Live SMS updates require a phone number.', true);
				phoneInput.required = true;
				phoneInput.reportValidity();
				return;
			}

			if (!cfg.wooReady || !cfg.ajaxUrl) {
				setStatus(i18n.error || 'Could not start checkout. Please try again.', true);
				return;
			}

			const data = new FormData(form);
			data.set('action', 'xciv_booking_add_to_cart');
			data.set('nonce', cfg.nonce || '');
			try {
				const riderMode =
					document.documentElement.getAttribute('data-xciv-rider') ||
					document.documentElement.getAttribute('data-xciv-rider-mode') ||
					'';
				if (riderMode) data.set('rider_mode', riderMode);
				const milesAttr = document.documentElement.getAttribute('data-xciv-trip-miles');
				if (milesAttr) data.set('cargo_miles', milesAttr);
			} catch (e) {
				/* ignore */
			}

			if (submitBtn) {
				submitBtn.disabled = true;
			}
			if (nextBtn) nextBtn.disabled = true;
			setStatus(i18n.submitting || 'Adding booking to cart…');

			try {
				const res = await fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: data,
				});
				const json = await res.json();
				if (!json || !json.success) {
					const message =
						(json && json.data && json.data.message) ||
						i18n.error ||
						'Could not start checkout. Please try again.';
					setStatus(message, true);
					return;
				}
				window.location.href = json.data.checkoutUrl || cfg.checkoutUrl;
			} catch (err) {
				setStatus(i18n.error || 'Could not start checkout. Please try again.', true);
			} finally {
				if (submitBtn) submitBtn.disabled = false;
				if (nextBtn) nextBtn.disabled = false;
			}
		});
	});
})();
