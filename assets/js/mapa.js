/**
 * Javna mapa odobrenih prijava: [mz_mapa]
 *
 * - Bliske tačke se grupišu u krug sa brojem (Leaflet.markercluster).
 * - Lista sa strane prikazuje samo prijave iz dela mape koji se trenutno vidi.
 * - Filteri (tip, period, pretraga, redosled) se upisuju u adresu stranice,
 *   pa se prikaz može podeliti linkom: ?tip=rupa-na-kolovozu&period=30&q=njegoseva
 * - „I ja vidim ovaj problem” — građani potvrđuju postojeće prijave.
 */
(function () {
	'use strict';

	var G = window.MZMP;
	if (!G || !window.L) { return; }
	var C = G.cfg, t = C.i18n, esc = G.esc;
	var LIST_MAX = 100; // više stavki od ovoga ne crtamo u listi — korisnik treba da zumira
	var DAY = 86400000;
	var STORE = 'mzmp_potvrde';

	var EYE = '<svg class="mzmp-oko" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M12 5C6.5 5 2.7 9.3 1.5 12c1.2 2.7 5 7 10.5 7s9.3-4.3 10.5-7C21.3 9.3 17.5 5 12 5zm0 11.5A4.5 4.5 0 1 1 12 7.5a4.5 4.5 0 0 1 0 9zm0-2.5a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>';

	document.querySelectorAll('.mzmp-mapa').forEach(init);

	// Pretraga bez obzira na velika slova i kvačice: „Njegoseva” nalazi „Njegoševa”.
	function norm(s) {
		return String(s || '').toLowerCase().replace(/đ/g, 'dj').normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		return str.replace(/%(\d)\$s/g, function (_, i) { return args[i - 1]; });
	}

	// Srpska množina: 1 / 2–4 / 5+ (11–14 idu u treću grupu).
	function plural(n, one, few, many) {
		var d = n % 10, dd = n % 100;
		if (d === 1 && dd !== 11) { return one; }
		if (d >= 2 && d <= 4 && (dd < 12 || dd > 14)) { return few; }
		return many;
	}

	function confirmedSet() {
		try { return new Set(JSON.parse(localStorage.getItem(STORE) || '[]')); } catch (e) { return new Set(); }
	}
	function rememberConfirmed(id) {
		try {
			var s = confirmedSet(); s.add(id);
			localStorage.setItem(STORE, JSON.stringify(Array.from(s).slice(-500)));
		} catch (e) { /* privatni režim i sl. — nije bitno */ }
	}

	function init(root) {
		var mapEl = root.querySelector('.mzmp-mapa__karta');
		var filtersEl = root.querySelector('.mzmp-mapa__filteri');
		var totalEl = root.querySelector('.mzmp-ukupno');
		var periodEl = root.querySelector('.mzmp-period');
		var shareEl = root.querySelector('.mzmp-podeli');
		var searchEl = root.querySelector('.mzmp-pretraga');
		var sortEl = root.querySelector('.mzmp-sort');
		var statusEl = root.querySelector('.mzmp-lista-status');
		var itemsEl = root.querySelector('.mzmp-lista-stavke');

		var map = G.baseMap(mapEl);
		var layer = L.markerClusterGroup ? L.markerClusterGroup({
			maxClusterRadius: 45,
			showCoverageOnHover: false,
			spiderfyOnMaxZoom: true,
			disableClusteringAtZoom: 18,
			iconCreateFunction: clusterIcon
		}) : L.layerGroup();
		layer.addTo(map);

		// Ako tema promeni širinu stranice posle učitavanja, mapa se prilagođava.
		if (window.ResizeObserver) {
			new ResizeObserver(function () { map.invalidateSize(); }).observe(mapEl);
		}

		var tipovi = {}, tipList = [], prijave = [], markers = {}, byId = {};
		var confirmed = confirmedSet();

		// Početno stanje: atributi shortcode-a, pa parametri iz adrese (imaju prednost).
		var params = new URLSearchParams(window.location.search);
		var state = {
			tip: (params.get('tip') || root.getAttribute('data-tip') || '').split(',').filter(Boolean),
			period: params.get('period') || root.getAttribute('data-period') || 'sve',
			q: params.get('q') || '',
			sort: params.get('sort') === 'potvrde' ? 'potvrde' : 'nove'
		};
		if (['sve', '30', '90', 'godina'].indexOf(state.period) === -1) { state.period = 'sve'; }
		var active = new Set();
		var query = norm(state.q);
		var shown = [];

		if (periodEl) { periodEl.value = state.period; }
		if (searchEl) { searchEl.value = state.q; }
		if (sortEl) { sortEl.value = state.sort; }

		fetch(C.rest + 'prijave', { headers: { 'Accept': 'application/json' } })
			.then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
			.then(function (data) {
				tipList = data.tipovi || [];
				var wanted = state.tip.length ? state.tip : null;
				tipList.forEach(function (tp) {
					tipovi[tp.id] = tp;
					if (!wanted || wanted.indexOf(tp.slug) !== -1) { active.add(tp.id); }
				});
				prijave = (data.prijave || []).map(function (p) {
					p._q = norm(p.adresa + ' ' + p.opis + ' ' + p.napomena);
					p._t = Date.parse(p.datum_iso) || 0;
					byId[p.id] = p;
					return p;
				});
				buildFilters();
				// Ako link vodi na konkretnu prijavu, ne uklapamo celu mapu — odmah zumiramo na nju.
				var h = /^#prijava-(\d+)$/.exec(window.location.hash);
				render(!(h && byId[h[1]]));
				openFromHash();
			})
			.catch(function () {
				if (statusEl) { statusEl.textContent = t.greskaUcit; }
			});

		window.addEventListener('hashchange', openFromHash);
		map.on('moveend', renderList);

		/* ---------- Detalji prijave: oblačić na računaru, panel sa dna na telefonu ---------- */
		var NARROW = 560;
		var LONG_TEXT = 260;
		var sheet = document.createElement('div');
		sheet.className = 'mzmp-panel';
		sheet.hidden = true;
		sheet.setAttribute('role', 'dialog');
		sheet.setAttribute('aria-label', t.detalji);
		mapEl.appendChild(sheet);
		L.DomEvent.disableClickPropagation(sheet);
		L.DomEvent.disableScrollPropagation(sheet);
		var current = null; // { p, m, popup }

		function isNarrow() { return mapEl.clientWidth < NARROW; }

		function setHash(id) {
			if (history.replaceState) { history.replaceState(null, '', window.location.pathname + window.location.search + '#prijava-' + id); }
		}

		function hideSheet() {
			if (sheet.hidden) { return; }
			sheet.hidden = true;
			sheet.innerHTML = '';
			mapEl.classList.remove('ima-panel');
			current = null;
		}

		function fillSheet(p) {
			sheet.innerHTML = '<button type="button" class="mzmp-panel__zatvori" aria-label="' + esc(t.zatvori) + '">' +
				'<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" fill="none"/></svg>' +
				'</button>' + popupHtml(p);
		}

		function showDetail(p, m) {
			if (isNarrow()) {
				map.closePopup();
				current = { p: p, m: m, popup: null };
				fillSheet(p);
				sheet.hidden = false;
				sheet.scrollTop = 0;
				mapEl.classList.add('ima-panel');
				// Tačka se pomera u gornji, vidljivi deo mape, iznad panela.
				var z = map.getZoom();
				var shift = Math.min(sheet.offsetHeight, mapEl.clientHeight * 0.72) / 2;
				map.panTo(map.unproject(map.project(m.getLatLng(), z).add([0, shift]), z));
			} else {
				hideSheet();
				var popup = L.popup({
					maxWidth: 320,
					minWidth: 240,
					maxHeight: Math.max(220, mapEl.clientHeight - 110),
					offset: [0, -27],
					autoPanPadding: [24, 24],
					className: 'mzmp-oblacic'
				}).setLatLng(m.getLatLng()).setContent(popupEl(p));
				current = { p: p, m: m, popup: popup };
				popup.openOn(map);
			}
			setHash(p.id);
		}

		function refreshDetail(p) {
			if (!current || current.p.id !== p.id) { return; }
			if (current.popup) { current.popup.setContent(popupEl(p)); } else { fillSheet(p); }
		}

		// Oblačić dobija element, a ne tekst, da ga popup.update() ne bi vratio na početni sadržaj.
		function popupEl(p) {
			var d = document.createElement('div');
			d.innerHTML = popupHtml(p);
			return d.firstChild;
		}

		map.on('click', hideSheet);
		map.on('popupclose', function (e) { if (current && current.popup === e.popup) { current = null; } });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hideSheet(); } });

		mapEl.addEventListener('click', function (e) {
			if (!e.target.closest) { return; }
			if (e.target.closest('.mzmp-panel__zatvori')) { hideSheet(); return; }
			var more = e.target.closest('.mzmp-vise');
			if (more && current) {
				current.p._vise = true;
				var box = more.parentNode;
				var op = box.querySelector('.mzmp-opis');
				if (op) { op.classList.remove('is-skraceno'); }
				more.remove();
				if (current.popup) { current.popup.update(); }
			}
		});

		if (searchEl) {
			var timer;
			searchEl.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					state.q = searchEl.value.trim();
					query = norm(state.q);
					render(!!query);
				}, 250);
			});
		}
		if (periodEl) {
			periodEl.addEventListener('change', function () { state.period = periodEl.value; render(true); });
		}
		if (sortEl) {
			sortEl.addEventListener('change', function () { state.sort = sortEl.value; syncUrl(); renderList(); });
		}
		if (shareEl) {
			shareEl.addEventListener('click', function () {
				var url = window.location.href.split('#')[0];
				var done = function () {
					shareEl.textContent = t.kopirano;
					setTimeout(function () { shareEl.textContent = t.kopiraj; }, 2500);
				};
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(url).then(done, function () { window.prompt('', url); });
				} else {
					window.prompt('', url);
				}
			});
		}

		// Klik na „I ja vidim ovaj problem” u oblačiću.
		mapEl.addEventListener('click', function (e) {
			var btn = e.target.closest && e.target.closest('.mzmp-potvrdi');
			if (!btn || btn.disabled) { return; }
			var id = parseInt(btn.getAttribute('data-id'), 10);
			var p = byId[id];
			if (!p) { return; }
			btn.disabled = true;
			fetch(C.rest + 'prijava/' + id + '/potvrdi', { method: 'POST', credentials: 'omit' })
				.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
				.then(function (res) {
					if (!res.ok || !res.body.ok) { throw new Error(res.body && res.body.message); }
					p.potvrde = res.body.potvrde;
					confirmed.add(id);
					rememberConfirmed(id);
					refreshDetail(p);
					renderList();
				})
				.catch(function (err) {
					btn.disabled = false;
					var msg = btn.parentNode.querySelector('.mzmp-potvrda-greska');
					if (msg) { msg.textContent = (err && err.message) || t.potvrdaGreska; }
				});
		});

		/* ---------- Fotografije: pregled i dodavanje svoje ---------- */
		var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
		var pickFor = null;
		var pickIn = fileInput('image/jpeg,image/png,image/webp', false);
		var camIn = fileInput('image/*', true);

		function fileInput(accept, camera) {
			var i = document.createElement('input');
			i.type = 'file';
			i.accept = accept;
			i.className = 'mzmp-kamera';
			i.tabIndex = -1;
			i.setAttribute('aria-hidden', 'true');
			if (camera) { i.setAttribute('capture', 'environment'); }
			i.addEventListener('change', function () {
				var f = i.files && i.files[0];
				i.value = '';
				if (!f || !pickFor) { return; }
				clearUpload(pickFor);
				pickFor._up = { korak: 'pregled', file: f, url: URL.createObjectURL(f), ok: false, greska: '' };
				redrawAddPhoto(pickFor);
			});
			root.appendChild(i);
			return i;
		}

		function clearUpload(p) {
			if (p._up && p._up.url) { URL.revokeObjectURL(p._up.url); }
			p._up = null;
		}

		function photosOf(p) {
			if (p.fotke) { return p.fotke; }
			return p.foto ? [{ mala: p.foto, srednja: p.foto, velika: p.foto_velika, dodata: '' }] : [];
		}

		function galleryHtml(p) {
			var list = photosOf(p);
			if (!list.length) { return ''; }
			var i = Math.min(p._fi || 0, list.length - 1), f = list[i];
			var h = '<div class="mzmp-galerija"><a href="' + esc(f.velika || f.srednja) + '" target="_blank" rel="noopener"><img src="' + esc(f.srednja) + '" alt="' + esc(fmt(t.fotoOd, i + 1, list.length)) + '"></a>';
			if (f.dodata) { h += '<p class="mzmp-meta">' + esc(fmt(t.dodata, f.dodata)) + '</p>'; }
			if (list.length > 1) {
				h += '<div class="mzmp-male">';
				list.forEach(function (x, n) {
					h += '<button type="button" class="mzmp-mala" data-n="' + n + '" aria-pressed="' + (n === i) + '" aria-label="' + esc(fmt(t.fotoOd, n + 1, list.length)) + '"><img src="' + esc(x.mala || x.srednja) + '" alt="" loading="lazy"></button>';
				});
				h += '</div>';
			}
			return h + '</div>';
		}

		function consentHtml() {
			function link(url, text) { return url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(text) + '</a>' : esc(text); }
			return fmt(esc(t.fotoSaglasnost), link(C.privacyUrl, t.politikom), link(C.rulesUrl, t.pravilima));
		}

		function addPhotoHtml(p) {
			var u = p._up || {}, h = '<div class="mzmp-dodaj" aria-live="polite">';
			function btn(cls, text, off) { return '<button type="button" class="mzmp-dugme ' + cls + '"' + (off ? ' disabled' : '') + '>' + esc(text) + '</button>'; }
			var cancel = '<button type="button" class="mzmp-link mzmp-foto-odustani">' + esc(t.odustani) + '</button>';
			if (u.korak === 'izbor') {
				h += '<div class="mzmp-dodaj__red">' + btn('mzmp-foto-kamera', t.slikajSada) + btn('mzmp-dugme--sek mzmp-foto-galerija', t.izGalerije) + cancel + '</div>';
			} else if (u.korak === 'pregled' || u.korak === 'salje') {
				var busy = u.korak === 'salje';
				h += '<img src="' + esc(u.url) + '" alt="' + esc(t.pregledFoto) + '"><p><strong>' + esc(t.pazite) + '</strong></p>';
				h += '<label class="mzmp-cek"><input type="checkbox" class="mzmp-foto-ok"' + (u.ok ? ' checked' : '') + (busy ? ' disabled' : '') + '><span>' + consentHtml() + '</span></label>';
				h += '<p class="mzmp-greska" role="alert">' + esc(u.greska) + '</p>';
				h += '<div class="mzmp-dodaj__red">' + btn('mzmp-foto-posalji', busy ? t.saljem : t.posaljiFoto, busy) + (busy ? '' : cancel) + '</div>';
			} else if (u.korak === 'gotovo') {
				h += '<p class="mzmp-dodaj__hvala">' + esc(u.poruka) + '</p><button type="button" class="mzmp-link mzmp-foto-dodaj">' + esc(t.dodajJos) + '</button>';
			} else {
				h += btn('mzmp-dugme--sek mzmp-foto-dodaj', t.dodajFoto);
			}
			return h + '</div>';
		}

		function redraw(p, sel, html) {
			if (!current || current.p.id !== p.id) { return null; }
			var el = mapEl.querySelector(sel);
			if (!el) { return null; }
			var tmp = document.createElement('div');
			tmp.innerHTML = html;
			var fresh = tmp.firstChild;
			el.parentNode.replaceChild(fresh, el);
			if (current.popup) { current.popup.update(); }
			return fresh;
		}

		function redrawAddPhoto(p) {
			var el = redraw(p, '.mzmp-dodaj', addPhotoHtml(p));
			if (!el) { return; }
			// Skroluje se samo oblačić ili panel, ne cela stranica.
			var box = el.closest('.leaflet-popup-content, .mzmp-panel');
			var bar = current.popup ? null : box.querySelector('.mzmp-vidim');
			var above = box.getBoundingClientRect().top + 52 - el.getBoundingClientRect().top;
			if (above > 0) { box.scrollTop -= above; }
			var over = el.getBoundingClientRect().bottom + 12 - (box.getBoundingClientRect().bottom - (bar ? bar.offsetHeight : 0));
			if (over > 0) { box.scrollTop += over; }
			var b = el.querySelector('button:not(:disabled), input:not(:disabled)');
			if (b) { b.focus({ preventScroll: true }); }
		}

		function sendPhoto(p) {
			var u = p._up;
			if (!u.ok) { u.greska = t.trebaSaglasnost; redrawAddPhoto(p); return; }
			u.korak = 'salje';
			u.greska = '';
			redrawAddPhoto(p);
			G.shrinkPhoto(u.file).then(function (photo) {
				if (photo.size > C.maxPhotoMb * 1048576) { throw { poruka: t.fotoVelika }; }
				var fd = new FormData();
				fd.append('foto', photo, photo.name || 'fotografija.jpg');
				fd.append('saglasnost', '1');
				return fetch(C.rest + 'prijava/' + p.id + '/fotografija', { method: 'POST', body: fd, credentials: 'omit' });
			}).then(function (r) {
				return r.json().then(function (j) {
					if (!r.ok || !j.ok) { throw { poruka: j.message }; }
					clearUpload(p);
					p._up = { korak: 'gotovo', poruka: j.poruka };
				});
			}).catch(function (err) {
				u.korak = 'pregled';
				u.greska = (err && err.poruka) || t.greska;
			}).then(function () { redrawAddPhoto(p); });
		}

		mapEl.addEventListener('change', function (e) {
			if (current && current.p._up && e.target.classList.contains('mzmp-foto-ok')) { current.p._up.ok = e.target.checked; }
		});

		mapEl.addEventListener('click', function (e) {
			var b = e.target.closest && e.target.closest('.mzmp-popup button');
			if (!b || !current) { return; }
			var p = current.p, is = function (c) { return b.classList.contains(c); };
			if (is('mzmp-mala')) {
				p._fi = parseInt(b.getAttribute('data-n'), 10);
				var g = redraw(p, '.mzmp-galerija', galleryHtml(p));
				if (g) { g.querySelectorAll('.mzmp-mala')[p._fi].focus({ preventScroll: true }); }
			} else if (is('mzmp-foto-dodaj')) {
				pickFor = p;
				// Na telefonu biranje slike često ne nudi kameru, pa dajemo oba izbora.
				if (touch) { p._up = { korak: 'izbor' }; redrawAddPhoto(p); } else { pickIn.click(); }
			} else if (is('mzmp-foto-kamera')) {
				pickFor = p; camIn.click();
			} else if (is('mzmp-foto-galerija')) {
				pickFor = p; pickIn.click();
			} else if (is('mzmp-foto-odustani')) {
				clearUpload(p); redrawAddPhoto(p);
			} else if (is('mzmp-foto-posalji')) {
				sendPhoto(p);
			}
		});

		function clusterIcon(cluster) {
			var n = cluster.getChildCount();
			var size = n < 10 ? 36 : (n < 50 ? 44 : 54);
			return L.divIcon({ html: '<span>' + n + '</span>', className: 'mzmp-klaster', iconSize: [size, size] });
		}

		function periodStart() {
			if (state.period === '30' || state.period === '90') { return Date.now() - parseInt(state.period, 10) * DAY; }
			if (state.period === 'godina') { return new Date(new Date().getFullYear(), 0, 1).getTime(); }
			return 0;
		}

		// Sve osim tipa — da brojevi na filterima pokazuju šta bi se dobilo uključivanjem tipa.
		function matchesBase(p, from) {
			if (p._t < from) { return false; }
			if (!query) { return true; }
			return query.split(/\s+/).every(function (w) { return p._q.indexOf(w) !== -1; });
		}

		function buildFilters() {
			filtersEl.innerHTML = '';
			tipList.forEach(function (tp) {
				if (!prijave.some(function (p) { return p.tip === tp.id; })) { return; }
				var on = active.has(tp.id);
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'mzmp-filter' + (on ? ' is-active' : '');
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				b.setAttribute('data-tip', tp.id);
				b.innerHTML = '<span class="mzmp-tacka" style="background:' + esc(tp.boja) + '"></span>' +
					esc(tp.naziv) + ' <span class="mzmp-broj"></span>';
				b.addEventListener('click', function () {
					var now = !active.has(tp.id);
					if (now) { active.add(tp.id); } else { active.delete(tp.id); }
					b.classList.toggle('is-active', now);
					b.setAttribute('aria-pressed', now ? 'true' : 'false');
					render(false);
				});
				filtersEl.appendChild(b);
			});
		}

		function peopleCount(p) { return 1 + (p.potvrde || 0); }

		function popupHtml(p) {
			var tp = tipovi[p.tip] || { naziv: '', boja: '#495057' };
			var n = peopleCount(p);
			var h = '<div class="mzmp-popup">';
			h += '<span class="mzmp-tip-oznaka"><span class="mzmp-tacka" style="background:' + esc(tp.boja) + '"></span>' + esc(tp.naziv) + '</span>';
			h += '<h3>' + esc(p.adresa) + '</h3>';
			h += galleryHtml(p) + addPhotoHtml(p);
			var dug = p.opis.length > LONG_TEXT && !p._vise;
			h += '<p class="mzmp-opis' + (dug ? ' is-skraceno' : '') + '">' + esc(p.opis).replace(/\n/g, '<br>') + '</p>';
			if (dug) { h += '<button type="button" class="mzmp-vise">' + esc(t.vise) + '</button>'; }
			h += '<p class="mzmp-meta">' + esc(t.prijavljeno) + ' ' + esc(p.datum) + '</p>';
			if (p.napomena) {
				h += '<p class="mzmp-napomena"><strong>' + esc(t.napomena) + ':</strong> ' + esc(p.napomena) + '</p>';
			}
			h += '<div class="mzmp-vidim">';
			h += '<p class="mzmp-vidim__broj">' + EYE + ' ' + esc(fmt(plural(n, t.vidi1, t.vidi2, t.vidi5), n)) + '</p>';
			if (confirmed.has(p.id)) {
				h += '<button type="button" class="mzmp-potvrdi is-potvrdjeno" disabled>' + esc(t.potvrdili) + '</button>';
			} else {
				h += '<button type="button" class="mzmp-potvrdi" data-id="' + p.id + '">' + esc(t.vidim) + '</button>';
			}
			h += '<p class="mzmp-potvrda-greska"></p></div>';
			return h + '</div>';
		}

		function syncUrl() {
			if (!history.replaceState) { return; }
			var u = new URL(window.location.href);
			var all = tipList.filter(function (tp) { return prijave.some(function (p) { return p.tip === tp.id; }); });
			var on = all.filter(function (tp) { return active.has(tp.id); });
			if (on.length && on.length < all.length) { u.searchParams.set('tip', on.map(function (tp) { return tp.slug; }).join(',')); } else { u.searchParams.delete('tip'); }
			if (state.period !== 'sve') { u.searchParams.set('period', state.period); } else { u.searchParams.delete('period'); }
			if (state.q) { u.searchParams.set('q', state.q); } else { u.searchParams.delete('q'); }
			if (state.sort !== 'nove') { u.searchParams.set('sort', state.sort); } else { u.searchParams.delete('sort'); }
			history.replaceState(null, '', u.pathname + u.search + u.hash);
		}

		function render(fit) {
			map.closePopup();
			hideSheet();
			layer.clearLayers();
			markers = {};
			var from = periodStart();
			var base = prijave.filter(function (p) { return matchesBase(p, from); });
			shown = base.filter(function (p) { return active.has(p.tip); });

			var list = shown.map(function (p) {
				var tp = tipovi[p.tip] || { boja: '#495057' };
				var m = L.marker([p.lat, p.lng], {
					icon: G.pin(tp.boja),
					title: p.adresa,
					riseOnHover: true
				});
				m.on('click', function () { showDetail(p, m); });
				markers[p.id] = m;
				return m;
			});
			if (layer.addLayers) { layer.addLayers(list); } else { list.forEach(function (m) { layer.addLayer(m); }); }

			// Brojevi na filterima prate period i pretragu.
			filtersEl.querySelectorAll('[data-tip]').forEach(function (b) {
				var id = parseInt(b.getAttribute('data-tip'), 10);
				b.querySelector('.mzmp-broj').textContent = base.filter(function (p) { return p.tip === id; }).length;
			});
			if (totalEl) { totalEl.textContent = shown.length + ' ' + plural(shown.length, t.ukupno1, t.ukupno2, t.ukupno5); }

			if (fit && shown.length) {
				if (shown.length === 1) {
					map.setView([shown[0].lat, shown[0].lng], 17);
				} else {
					map.fitBounds(L.latLngBounds(shown.map(function (p) { return [p.lat, p.lng]; })).pad(0.15), { maxZoom: 17 });
				}
			}
			syncUrl();
			renderList();
		}

		function renderList() {
			if (!itemsEl) { return; }
			var bounds = map.getBounds();
			var inView = shown.filter(function (p) { return bounds.contains([p.lat, p.lng]); });
			if (state.sort === 'potvrde') {
				inView = inView.slice().sort(function (a, b) { return (b.potvrde || 0) - (a.potvrde || 0) || b._t - a._t; });
			}

			statusEl.innerHTML = '';
			if (!shown.length) {
				statusEl.textContent = query ? t.nemaRezultata : t.nemaPrijava;
			} else if (inView.length === shown.length) {
				statusEl.textContent = fmt(t.sveVidljive, shown.length);
			} else {
				statusEl.appendChild(document.createTextNode(fmt(t.uOvomDelu, inView.length, shown.length) + ' '));
				var all = document.createElement('button');
				all.type = 'button';
				all.className = 'mzmp-link';
				all.textContent = t.prikaziSve;
				all.addEventListener('click', function () { render(true); });
				statusEl.appendChild(all);
			}

			itemsEl.innerHTML = '';
			if (!inView.length) { return; }
			var ul = document.createElement('ul');
			inView.slice(0, LIST_MAX).forEach(function (p) {
				var tp = tipovi[p.tip] || { naziv: '', boja: '#495057' };
				var n = peopleCount(p);
				var li = document.createElement('li');
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'mzmp-stavka';
				b.innerHTML = '<span class="mzmp-tacka" style="background:' + esc(tp.boja) + '"></span>' +
					'<span class="mzmp-stavka__tekst"><strong>' + esc(p.adresa) + '</strong>' +
					'<span>' + esc(tp.naziv) + ' · ' + esc(p.datum) + '</span></span>' +
					(n > 1 ? '<span class="mzmp-stavka__vidi" title="' + esc(fmt(plural(n, t.vidi1, t.vidi2, t.vidi5), n)) + '">' + EYE + n + '</span>' : '');
				b.addEventListener('click', function () { focus(p.id); });
				li.appendChild(b);
				ul.appendChild(li);
			});
			itemsEl.appendChild(ul);
			if (inView.length > LIST_MAX) {
				var more = document.createElement('p');
				more.className = 'mzmp-info';
				more.textContent = fmt(t.jos, inView.length - LIST_MAX);
				itemsEl.appendChild(more);
			}
		}

		function focus(id) {
			var m = markers[id];
			if (!m) { return; }
			var r = mapEl.getBoundingClientRect();
			if (r.top < 0 || r.bottom > window.innerHeight) {
				mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
			if (layer.zoomToShowLayer) {
				// Ako je tačka unutar grupe, mapa zumira dok se tačka ne pojavi.
				if (map.getZoom() < 17) { map.setView(m.getLatLng(), 17, { animate: false }); }
				layer.zoomToShowLayer(m, function () { showDetail(byId[id], m); });
			} else {
				map.setView(m.getLatLng(), Math.max(map.getZoom(), 17));
				showDetail(byId[id], m);
			}
		}

		function openFromHash() {
			var m = /^#prijava-(\d+)$/.exec(window.location.hash);
			if (!m) { return; }
			var id = parseInt(m[1], 10);
			var p = byId[id];
			if (!p) { return; }
			if (markers[id]) { focus(id); return; }
			// Prijava je sakrivena filterima — skloni ih da bi se videla.
			active.add(p.tip);
			var fb = filtersEl.querySelector('[data-tip="' + p.tip + '"]');
			if (fb) { fb.classList.add('is-active'); fb.setAttribute('aria-pressed', 'true'); }
			state.q = ''; query = ''; if (searchEl) { searchEl.value = ''; }
			state.period = 'sve'; if (periodEl) { periodEl.value = 'sve'; }
			render(false);
			focus(id);
		}
	}
})();
