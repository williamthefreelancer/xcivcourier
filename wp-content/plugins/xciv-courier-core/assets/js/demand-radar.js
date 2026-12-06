(function () {
	'use strict';

	var milesToMeters = 1609.344;
	var bootCfg = window.xcivDemandRadar || {};

	function qs(root, sel) {
		return root.querySelector(sel);
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function bucketColor(bucket) {
		switch (bucket) {
			case 'live':
				return '#ff4d3a';
			case 'hot':
				return '#e85d4c';
			case 'warm':
				return '#c4a35a';
			case 'quiet':
				return '#6b9ac4';
			default:
				return '#5a6570';
		}
	}

	function pulseRadius(intensity, privateMode) {
		var base = privateMode ? 10 : 12;
		var extra = Math.round((Number(intensity) || 0) * 22);
		return Math.max(6, base + extra);
	}

	function venuePopupHtml(v, privateMode, i18n) {
		var parts = [
			'<strong>' + escapeHtml(v.name || '') + '</strong>',
			escapeHtml(v.area || v.address || ''),
			'<em>' + escapeHtml(v.label || '') + '</em>',
		];
		if (v.live) {
			parts.push(
				'<span class="xciv-radar-popup-live">' +
					escapeHtml((i18n && i18n.live) || 'Live now') +
					'</span>'
			);
		}
		if (privateMode && typeof v.liveCount === 'number' && v.liveCount > 0) {
			parts.push(
				escapeHtml(String(v.liveCount)) +
					' ' +
					escapeHtml((i18n && i18n.sits) || 'active sits')
			);
		}
		if (privateMode && typeof v.count === 'number') {
			parts.push(
				escapeHtml(String(v.count)) +
					' ' +
					escapeHtml((i18n && i18n.bookings) || 'bookings')
			);
		}
		return parts.join('<br>');
	}

	function circleGeoJSON(lng, lat, radiusMeters, steps) {
		steps = steps || 64;
		var coords = [];
		var earth = 6378137;
		var i;
		for (i = 0; i <= steps; i += 1) {
			var bearing = (i / steps) * 2 * Math.PI;
			var lat1 = (lat * Math.PI) / 180;
			var lng1 = (lng * Math.PI) / 180;
			var angDist = radiusMeters / earth;
			var lat2 = Math.asin(
				Math.sin(lat1) * Math.cos(angDist) +
					Math.cos(lat1) * Math.sin(angDist) * Math.cos(bearing)
			);
			var lng2 =
				lng1 +
				Math.atan2(
					Math.sin(bearing) * Math.sin(angDist) * Math.cos(lat1),
					Math.cos(angDist) - Math.sin(lat1) * Math.sin(lat2)
				);
			coords.push([(lng2 * 180) / Math.PI, (lat2 * 180) / Math.PI]);
		}
		return {
			type: 'Feature',
			geometry: { type: 'Polygon', coordinates: [coords] },
		};
	}

	function renderTopStrip(root, top, privateMode, i18n) {
		var el = qs(root, '[data-xciv-radar-top]');
		if (!el) {
			return;
		}
		el.innerHTML = '';
		(top || []).slice(0, 4).forEach(function (row) {
			var li = document.createElement('li');
			li.className = 'xciv-demand-radar__chip xciv-demand-radar__chip--' + (row.bucket || 'idle');
			var countBit = '';
			if (privateMode && row.live && typeof row.liveCount === 'number') {
				countBit = ' · ' + row.liveCount + ' ' + ((i18n && i18n.sits) || 'active sits');
			} else if (privateMode && typeof row.count === 'number') {
				countBit = ' · ' + row.count + ' ' + ((i18n && i18n.bookings) || 'bookings');
			}
			li.innerHTML =
				'<strong>' +
				escapeHtml(row.name || '') +
				'</strong><span>' +
				escapeHtml(row.label || '') +
				escapeHtml(countBit) +
				'</span>';
			el.appendChild(li);
		});
	}

	function renderLivePill(root, data) {
		var label = qs(root, '[data-xciv-radar-live-label]');
		var pill = qs(root, '[data-xciv-radar-live-pill]');
		if (!label || !pill) {
			return;
		}
		var i18n = data.i18n || {};
		var liveVenues = Number(data.liveVenues) || 0;
		pill.classList.toggle('is-active', liveVenues > 0);
		if (liveVenues > 0) {
			var sits =
				data.private && typeof data.liveSits === 'number'
					? ' · ' + data.liveSits + ' ' + (i18n.sits || 'active sits')
					: '';
			label.textContent =
				(i18n.live || 'Live now') +
				' · ' +
				liveVenues +
				' venue' +
				(liveVenues === 1 ? '' : 's') +
				sits;
		} else {
			label.textContent = i18n.updated || 'Live · updates every 20s';
		}
	}

	function renderRankList(root, venues, privateMode, i18n) {
		var list = qs(root, '[data-xciv-radar-rank]');
		var empty = qs(root, '[data-xciv-radar-empty]');
		if (!list) {
			return;
		}
		list.innerHTML = '';
		var ranked = (venues || []).filter(function (v) {
			return (Number(v.intensity) || 0) > 0 || v.live;
		});
		if (!ranked.length) {
			if (empty) {
				empty.hidden = false;
				empty.textContent = (i18n && i18n.empty) || '';
			}
			return;
		}
		if (empty) {
			empty.hidden = true;
		}
		ranked.slice(0, 8).forEach(function (v, idx) {
			var li = document.createElement('li');
			li.className = 'xciv-demand-radar__rank-item' + (v.live ? ' is-live' : '');
			var meta = v.label || '';
			if (privateMode && v.live && typeof v.liveCount === 'number') {
				meta = v.liveCount + ' ' + ((i18n && i18n.sits) || 'active sits');
			} else if (privateMode && typeof v.count === 'number' && !v.live) {
				meta = v.count + ' ' + ((i18n && i18n.bookings) || 'bookings');
			}
			li.innerHTML =
				'<span class="xciv-demand-radar__rank-n">' +
				(idx + 1) +
				'</span><span class="xciv-demand-radar__rank-body"><strong>' +
				escapeHtml(v.name || '') +
				'</strong><small>' +
				escapeHtml(v.area || '') +
				'</small></span><span class="xciv-demand-radar__rank-meta xciv-demand-radar__chip--' +
				escapeHtml(v.bucket || 'idle') +
				'">' +
				escapeHtml(meta) +
				'</span>';
			list.appendChild(li);
		});
	}

	function clearLoading(canvas) {
		var loading = canvas.querySelector('.xciv-demand-radar__loading');
		if (loading) {
			loading.remove();
		}
	}

	function initMapbox(root, canvas, data) {
		if (!window.mapboxgl) {
			return null;
		}
		mapboxgl.accessToken = data.token;
		var center = data.center || [-80.6998, 35.3186];
		var map = new mapboxgl.Map({
			container: canvas,
			style: data.style || 'mapbox://styles/mapbox/dark-v11',
			center: center,
			zoom: data.zoom || 11,
		});
		map.addControl(new mapboxgl.NavigationControl({ visualizePitch: false }), 'top-right');

		var privateMode = root.getAttribute('data-xciv-radar-private') === '1';
		var markers = [];

		function paintVenues(venues) {
			markers.forEach(function (m) {
				m.remove();
			});
			markers = [];
			(venues || []).forEach(function (v) {
				if (v.lat == null || v.lng == null) {
					return;
				}
				var el = document.createElement('div');
				el.className =
					'xciv-radar-pulse xciv-radar-pulse--' +
					(v.bucket || 'idle') +
					(Number(v.intensity) > 0 || v.live ? ' is-active' : '') +
					(v.live ? ' is-live-now' : '');
				el.style.width = pulseRadius(v.intensity, privateMode) * 2 + 'px';
				el.style.height = pulseRadius(v.intensity, privateMode) * 2 + 'px';
				el.title = (v.name || '') + (v.live ? ' · Live' : '');
				var marker = new mapboxgl.Marker({ element: el })
					.setLngLat([v.lng, v.lat])
					.setPopup(
						new mapboxgl.Popup({ offset: 14 }).setHTML(
							venuePopupHtml(v, privateMode, data.i18n)
						)
					)
					.addTo(map);
				markers.push(marker);
			});
		}

		map.on('load', function () {
			clearLoading(canvas);
			var freeM = (Number(data.freeRadiusMiles) || 10) * milesToMeters;
			map.addSource('xciv-radar-free', {
				type: 'geojson',
				data: circleGeoJSON(center[0], center[1], freeM),
			});
			map.addLayer({
				id: 'xciv-radar-free-fill',
				type: 'fill',
				source: 'xciv-radar-free',
				paint: {
					'fill-color': '#7dcea0',
					'fill-opacity': 0.06,
				},
			});
			map.addLayer({
				id: 'xciv-radar-free-line',
				type: 'line',
				source: 'xciv-radar-free',
				paint: {
					'line-color': '#7dcea0',
					'line-width': 1.5,
					'line-opacity': 0.55,
				},
			});
			paintVenues(data.venues);
		});

		root._xcivRadarMap = map;
		root._xcivRadarPaint = paintVenues;
		root._xcivRadarResize = function () {
			map.resize();
		};
		return map;
	}

	function initLeaflet(root, canvas, data) {
		if (!window.L) {
			return null;
		}
		if (data.leafletImagePath && L.Icon && L.Icon.Default) {
			L.Icon.Default.imagePath = data.leafletImagePath;
		}

		var center = data.center || [-80.6998, 35.3186];
		var map = L.map(canvas, { scrollWheelZoom: false }).setView(
			[center[1], center[0]],
			data.zoom || 11
		);

		L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
			attribution:
				'&copy; <a href="https://www.openstreetmap.org/copyright">OSM</a> &copy; <a href="https://carto.com/">CARTO</a>',
			subdomains: 'abcd',
			maxZoom: 19,
		}).addTo(map);

		var freeM = (Number(data.freeRadiusMiles) || 10) * milesToMeters;
		L.circle([center[1], center[0]], {
			radius: freeM,
			color: '#7dcea0',
			weight: 1.5,
			fillColor: '#7dcea0',
			fillOpacity: 0.06,
		}).addTo(map);

		var layerGroup = L.layerGroup().addTo(map);
		var privateMode = root.getAttribute('data-xciv-radar-private') === '1';

		function paintVenues(venues) {
			layerGroup.clearLayers();
			(venues || []).forEach(function (v) {
				if (v.lat == null || v.lng == null) {
					return;
				}
				var r = pulseRadius(v.intensity, privateMode);
				var color = bucketColor(v.bucket);
				var marker = L.circleMarker([v.lat, v.lng], {
					radius: Math.max(5, r * 0.45),
					color: v.live ? '#fff' : '#f2efe8',
					fillColor: color,
					fillOpacity: Number(v.intensity) > 0 || v.live ? 0.95 : 0.45,
					weight: v.live ? 2.5 : 1.5,
					className:
						'xciv-radar-leaflet' +
						(Number(v.intensity) > 0 || v.live ? ' is-active' : '') +
						(v.live ? ' is-live-now' : '') +
						' xciv-radar-leaflet--' +
						(v.bucket || 'idle'),
				}).bindPopup(venuePopupHtml(v, privateMode, data.i18n));

				if (Number(v.intensity) > 0 || v.live) {
					L.circleMarker([v.lat, v.lng], {
						radius: r * (v.live ? 1.15 : 1),
						color: color,
						fillColor: color,
						fillOpacity: v.live ? 0.28 : 0.18,
						weight: 0,
						interactive: false,
						className: 'xciv-radar-leaflet-halo' + (v.live ? ' is-live-now' : ''),
					}).addTo(layerGroup);
				}
				marker.addTo(layerGroup);
			});
		}

		clearLoading(canvas);
		paintVenues(data.venues);

		setTimeout(function () {
			map.invalidateSize();
		}, 80);

		root._xcivRadarMap = map;
		root._xcivRadarPaint = paintVenues;
		root._xcivRadarResize = function () {
			map.invalidateSize();
		};
		return map;
	}

	function applyPayload(root, data) {
		var privateMode = root.getAttribute('data-xciv-radar-private') === '1';
		data.private = privateMode || !!data.private;
		renderLivePill(root, data);
		renderTopStrip(root, data.top || [], privateMode, data.i18n);
		renderRankList(root, data.venues || [], privateMode, data.i18n);
		if (typeof root._xcivRadarPaint === 'function') {
			root._xcivRadarPaint(data.venues || []);
		}
	}

	function fetchWindow(root, windowSlug) {
		if (!bootCfg.restUrl) {
			return Promise.reject(new Error('No REST URL'));
		}
		var url = bootCfg.restUrl;
		url += (url.indexOf('?') >= 0 ? '&' : '?') + 'window=' + encodeURIComponent(windowSlug);

		return fetch(url, {
			credentials: 'same-origin',
			headers: {
				Accept: 'application/json',
				'X-WP-Nonce': bootCfg.nonce || '',
			},
		}).then(function (r) {
			if (!r.ok) {
				throw new Error('Radar request failed');
			}
			return r.json();
		});
	}

	function bindWindowToggle(root) {
		var buttons = root.querySelectorAll('[data-xciv-radar-window-btn]');
		Array.prototype.forEach.call(buttons, function (btn) {
			btn.addEventListener('click', function () {
				var win = btn.getAttribute('data-xciv-radar-window-btn') || '30d';
				Array.prototype.forEach.call(buttons, function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				root.setAttribute('data-xciv-radar-window', win);
				root.classList.add('is-loading');
				fetchWindow(root, win)
					.then(function (data) {
						applyPayload(root, data);
					})
					.catch(function () {
						/* keep previous paint */
					})
					.finally(function () {
						root.classList.remove('is-loading');
					});
			});
		});
	}

	function startLivePolling(root) {
		if (root._xcivRadarPoll) {
			return;
		}
		var pollMs = Number(bootCfg.pollMs) || 20000;
		root._xcivRadarPoll = window.setInterval(function () {
			if (document.hidden) {
				return;
			}
			var win = root.getAttribute('data-xciv-radar-window') || '30d';
			fetchWindow(root, win)
				.then(function (data) {
					applyPayload(root, data);
				})
				.catch(function () {
					/* keep previous paint */
				});
		}, pollMs);

		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) {
				var win = root.getAttribute('data-xciv-radar-window') || '30d';
				fetchWindow(root, win)
					.then(function (data) {
						applyPayload(root, data);
					})
					.catch(function () {
						/* ignore */
					});
			}
		});
	}

	function boot(root) {
		var canvas = qs(root, '[data-xciv-radar-canvas]');
		if (!canvas || root._xcivRadarReady) {
			return;
		}
		root._xcivRadarReady = true;

		var data = Object.assign({}, bootCfg);
		var privateMode = root.getAttribute('data-xciv-radar-private') === '1';
		data.private = privateMode;

		applyPayload(root, data);
		bindWindowToggle(root);
		startLivePolling(root);

		if (data.provider === 'mapbox' && data.token && window.mapboxgl) {
			initMapbox(root, canvas, data);
		} else {
			initLeaflet(root, canvas, data);
		}

		window.addEventListener('resize', function () {
			if (typeof root._xcivRadarResize === 'function') {
				root._xcivRadarResize();
			}
		});
	}

	function initAll() {
		var roots = document.querySelectorAll('[data-xciv-demand-radar]');
		Array.prototype.forEach.call(roots, boot);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAll);
	} else {
		initAll();
	}
})();
