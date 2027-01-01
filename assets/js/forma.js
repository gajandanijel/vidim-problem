/**
 * Javna forma za prijavu: [mz_prijava]
 */
(function () {
	'use strict';

	var G = window.MZMP;
	if (!G || !window.L) { return; }
	var C = G.cfg, t = C.i18n;

	document.querySelectorAll('.mzmp-forma').forEach(init);

	function init(root) {
		var form = root.querySelector('form');
		var mapEl = root.querySelector('.mzmp-forma__karta');
		var adresa = form.querySelector('[name="adresa"]');
		var latIn = form.querySelector('[name="lat"]');
		var lngIn = form.querySelector('[name="lng"]');
		var results = root.querySelector('.mzmp-rezultati');
		var status = root.querySelector('.mzmp-lokacija-status');
		var poruka = root.querySelector('.mzmp-poruka');
		var submit = root.querySelector('.mzmp-posalji');
		var uspeh = root.querySelector('.mzmp-uspeh');
		var started = Date.now();
		var autoAddress = true; // adresu popunjava mapa dok je korisnik sam ne promeni

		var map = G.baseMap(mapEl, { zoom: Math.max(C.zoom - 1, 13) });
		var marker = null;

		/* ---------- Provera da li je problem već prijavljen ---------- */
		var RADIUS = 75; // metara
		var dupBox = root.querySelector('.mzmp-duplikati');
		var tipSel = form.querySelector('[name="tip"]');
		var existingLayer = L.layerGroup().addTo(map);
		var existing = null, tipColors = {};

		function loadExisting() {
			if (existing) { return Promise.resolve(existing); }
			return fetch(C.rest + 'prijave', { headers: { 'Accept': 'application/json' } })
				.then(function (r) { return r.ok ? r.json() : { prijave: [], tipovi: [] }; })
				.then(function (d) {
					(d.tipovi || []).forEach(function (tp) { tipColors[tp.id] = tp.boja; });
					existing = d.prijave || [];
					return existing;
				})
				.catch(function () { existing = []; return existing; });
		}

		function meters(lat1, lng1, lat2, lng2) {
			var R = 6371000, r = Math.PI / 180;
			var dLat = (lat2 - lat1) * r, dLng = (lng2 - lng1) * r;
			var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(lat1 * r) * Math.cos(lat2 * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
			return 2 * R * Math.asin(Math.sqrt(a));
		}

		function normAddr(s) {
			return String(s || '').toLowerCase().replace(/đ/g, 'dj').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
				.replace(/[^a-z0-9]+/g, ' ').trim();
		}

		function confirmedSet() {
			try { return new Set(JSON.parse(localStorage.getItem('mzmp_potvrde') || '[]')); } catch (e) { return new Set(); }
		}

		function refreshExisting() {
			var tip = parseInt(tipSel.value, 10) || 0;
			loadExisting().then(function (list) {
				// Postojeće prijave istog tipa, bledo na mapi.
				existingLayer.clearLayers();
				if (tip) {
					list.forEach(function (p) {
						if (p.tip !== tip) { return; }
						L.marker([p.lat, p.lng], { icon: G.pin(tipColors[p.tip] || '#868e96', 'mzmp-pin--postojeca'), keyboard: false })
							.bindTooltip(G.esc(t.postojeca + ': ' + p.adresa))
							.addTo(existingLayer);
					});
				}
				checkDuplicates(list, tip);
			});
		}

		function checkDuplicates(list, tip) {
			var lat = parseFloat(latIn.value), lng = parseFloat(lngIn.value);
			if (!tip || isNaN(lat) || isNaN(lng)) { dupBox.hidden = true; dupBox.innerHTML = ''; return; }
			var adr = normAddr(adresa.value);
			var matches = list.filter(function (p) { return p.tip === tip; }).map(function (p) {
				return { p: p, d: meters(lat, lng, p.lat, p.lng) };
			}).filter(function (m) {
				return m.d <= RADIUS || (adr.length > 4 && normAddr(m.p.adresa) === adr);
			}).sort(function (a, b) { return a.d - b.d; }).slice(0, 3);

			if (!matches.length) { dupBox.hidden = true; dupBox.innerHTML = ''; return; }

			var done = confirmedSet();
			var esc = G.esc;
			var h = '<p class="mzmp-duplikati__naslov">' + esc(t.dupNaslov) + '</p><p>' + esc(t.dupTekst) + '</p><ul>';
			matches.forEach(function (m) {
				var p = m.p, n = 1 + (p.potvrde || 0);
				var dist = m.d < 10 ? t.naIstomMestu : t.udaljeno.replace('%1$s', Math.max(10, Math.round(m.d / 5) * 5));
				var vidi = (n % 10 === 1 && n % 100 !== 11) ? t.vidi1 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? t.vidi2 : t.vidi5);
				var opis = p.opis.length > 140 ? p.opis.slice(0, 140) + '…' : p.opis;
				h += '<li class="mzmp-dup">';
				if (p.foto) { h += '<img src="' + esc(p.foto) + '" alt="" loading="lazy">'; }
				h += '<div class="mzmp-dup__tekst"><strong>' + esc(p.adresa) + '</strong>';
				h += '<span class="mzmp-dup__meta">' + esc(dist) + ' · ' + esc(t.prijavljeno) + ' ' + esc(p.datum) + ' · ' + esc(vidi.replace('%1$s', n)) + '</span>';
				h += '<span class="mzmp-dup__opis">' + esc(opis) + '</span>';
				h += '<span class="mzmp-dup__akcije">';
				if (done.has(p.id)) {
					h += '<button type="button" class="mzmp-dugme mzmp-dugme--sek" disabled>' + esc(t.vecPotvrdili) + '</button>';
				} else {
					h += '<button type="button" class="mzmp-dugme mzmp-dup-potvrdi" data-id="' + p.id + '">' + esc(t.vidim) + '</button>';
				}
				if (C.mapUrl) {
					h += '<a href="' + esc(C.mapUrl.replace(/#.*$/, '').replace(/\/?$/, '/') + '#prijava-' + p.id) + '" target="_blank" rel="noopener">' + esc(t.naMapi) + ' ↗</a>';
				}
				h += '</span><span class="mzmp-dup__greska"></span></div></li>';
			});
			h += '</ul><p class="mzmp-pomoc">' + esc(t.dupDalje) + '</p>';
			dupBox.innerHTML = h;
			dupBox.hidden = false;
		}

		dupBox.addEventListener('click', function (e) {
			var btn = e.target.closest && e.target.closest('.mzmp-dup-potvrdi');
			if (!btn || btn.disabled) { return; }
			var id = parseInt(btn.getAttribute('data-id'), 10);
			btn.disabled = true;
			fetch(C.rest + 'prijava/' + id + '/potvrdi', { method: 'POST', credentials: 'omit' })
				.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
				.then(function (res) {
					if (!res.ok || !res.body.ok) { throw new Error(res.body && res.body.message); }
					try {
						var s = confirmedSet(); s.add(id);
						localStorage.setItem('mzmp_potvrde', JSON.stringify(Array.from(s).slice(-500)));
					} catch (err) { /* nije bitno */ }
					existing.forEach(function (p) { if (p.id === id) { p.potvrde = res.body.potvrde; } });
					form.hidden = true;
					uspeh.querySelector('.mzmp-uspeh__tekst').textContent = t.hvalaPotvrda;
					offerS48({});
					uspeh.hidden = false;
					root.scrollIntoView({ behavior: 'smooth', block: 'start' });
				})
				.catch(function (err) {
					btn.disabled = false;
					var g = btn.closest('.mzmp-dup').querySelector('.mzmp-dup__greska');
					g.textContent = (err && err.message) || t.potvrdaGreska;
				});
		});

		/* ---------- Lokacija iz fotografije ---------- */
		var fotoIn = form.querySelector('[name="foto"]');
		var fotoLok = root.querySelector('.mzmp-foto-lokacija');
		var fotoPoint = null;

		function hideFotoLok() { fotoLok.hidden = true; fotoLok.innerHTML = ''; }

		fotoIn.addEventListener('change', function () {
			hideFotoLok();
			fotoPoint = null;
			var f = fotoIn.files && fotoIn.files[0];
			if (!f) { return; }
			// Fotografija upravo snimljena dugmetom „Slikaj problem sada” — lokacija dolazi iz telefona.
			if (capturedNow) { capturedNow = false; return; }
			G.exifInfo(f).then(function (info) {
				if (fotoIn.files[0] !== f) { return; }
				var gp = info.gps;
				if (!gp) {
					// Android i aplikacije za poruke brišu lokaciju iz fotografije. Ako je slika sveža,
					// osoba je verovatno još na tom mestu — istakni trenutnu lokaciju.
					var minuta = info.taken ? Math.round((Date.now() - info.taken.getTime()) / 60000) : null;
					var sveza = minuta !== null && minuta >= -5 && minuta <= 60;
					var h;
					if (sveza) {
						h = '<p class="mzmp-pomoc">' + G.esc(t.fotoSveza.replace('%1$s', Math.max(1, minuta))) + '</p>';
					} else {
						h = '<p class="mzmp-pomoc">' + G.esc(t.fotoBezLokacije) + '</p>';
					}
					if (latIn.value === '' && navigator.geolocation) {
						h += '<button type="button" class="' + (sveza ? 'mzmp-dugme mzmp-dugme--sek' : 'mzmp-link') + ' mzmp-foto-geo">' + G.esc(t.fotoGeo) + '</button>';
					}
					fotoLok.innerHTML = h;
					fotoLok.hidden = false;
					return;
				}
				if (!G.inBounds(gp.lat, gp.lng)) {
					fotoLok.innerHTML = '<p class="mzmp-pomoc">' + G.esc(t.fotoVanGrada) + '</p>';
					fotoLok.hidden = false;
					return;
				}
				fotoPoint = gp;
				var lat = parseFloat(latIn.value), lng = parseFloat(lngIn.value);
				if (isNaN(lat) || isNaN(lng)) {
					// Mesto još nije označeno — preuzmi ga iz fotografije.
					setPoint(gp.lat, gp.lng, { reverse: true });
					setStatus(t.izFotografije, false);
					return;
				}
				var d = meters(lat, lng, gp.lat, gp.lng);
				if (d > 30) {
					fotoLok.innerHTML = '<p class="mzmp-pomoc">' + G.esc(t.fotoDrugde.replace('%1$s', Math.round(d / 10) * 10)) + '</p>' +
						'<button type="button" class="mzmp-link mzmp-koristi-foto">' + G.esc(t.koristiFoto) + '</button>';
					fotoLok.hidden = false;
				}
			});
		});

		/* ---------- „Slikaj problem sada”: kamera + lokacija telefona u istom trenutku ---------- */
		var snimi = root.querySelector('.mzmp-slikaj');
		var kamera = root.querySelector('.mzmp-kamera');
		var capturedNow = false;
		var geoNow = null;
		var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
		if (snimi && kamera && touch) {
			snimi.closest('.mzmp-slikaj-red').hidden = false;
			snimi.addEventListener('click', function () {
				// Lokaciju tražimo odmah, dok se kamera otvara — kad se osoba vrati, obično je već stigla.
				geoNow = null;
				if (navigator.geolocation && latIn.value === '') {
					geoNow = new Promise(function (resolve) {
						navigator.geolocation.getCurrentPosition(function (pos) {
							resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude });
						}, function () { resolve(null); }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 30000 });
					});
				}
				kamera.click();
			});
			kamera.addEventListener('change', function () {
				var f = kamera.files && kamera.files[0];
				if (!f) { return; }
				try {
					var dt = new DataTransfer();
					dt.items.add(f);
					capturedNow = true;
					fotoIn.files = dt.files;
					fotoIn.dispatchEvent(new Event('change'));
				} catch (err) {
					capturedNow = false;
					return;
				}
				kamera.value = '';
				if (!geoNow) { return; }
				setStatus(t.trazim, false);
				geoNow.then(function (gp) {
					if (!gp) { setStatus(t.geoGreska, true); return; }
					setPoint(gp.lat, gp.lng, { reverse: true });
					if (G.inBounds(gp.lat, gp.lng)) { setStatus(t.izTelefona, false); }
				});
			});
		}

		fotoLok.addEventListener('click', function (e) {
			if (!e.target.closest) { return; }
			if (e.target.closest('.mzmp-foto-geo')) {
				hideFotoLok();
				moja.click();
				mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
				return;
			}
			if (!e.target.closest('.mzmp-koristi-foto') || !fotoPoint) { return; }
			autoAddress = true;
			setPoint(fotoPoint.lat, fotoPoint.lng, { reverse: true });
			setStatus(t.izFotografije, false);
			hideFotoLok();
			mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
		});

		tipSel.addEventListener('change', refreshExisting);
		adresa.addEventListener('change', refreshExisting);

		adresa.addEventListener('input', function () { autoAddress = adresa.value.trim() === ''; });

		function setPoint(lat, lng, opts) {
			opts = opts || {};
			if (!G.inBounds(lat, lng)) {
				setStatus(t.vanGrada, true);
				return;
			}
			latIn.value = lat.toFixed(7);
			lngIn.value = lng.toFixed(7);
			if (!marker) {
				marker = L.marker([lat, lng], { draggable: true, icon: G.pin('#d6336c') }).addTo(map);
				marker.on('dragend', function () {
					var p = marker.getLatLng();
					setPoint(p.lat, p.lng, { reverse: true, noPan: true });
				});
			} else {
				marker.setLatLng([lat, lng]);
			}
			if (!opts.noPan) { map.setView([lat, lng], Math.max(map.getZoom(), 17)); }
			setStatus(t.lokacijaOk, false);
			clearError('lokacija');
			refreshExisting();
			if (opts.reverse && autoAddress) {
				G.reverse(lat, lng).then(function (a) {
					if (a && autoAddress) { adresa.value = a; clearError('adresa'); }
				});
			}
		}

		function setStatus(msg, bad) {
			status.textContent = msg;
			status.classList.toggle('is-greska', !!bad);
		}

		map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, { reverse: true, noPan: true }); });

		// Pretraga adrese.
		var trazi = root.querySelector('.mzmp-trazi');
		function doSearch() {
			var q = adresa.value.trim();
			if (q.length < 3) { adresa.focus(); return; }
			trazi.disabled = true;
			setStatus(t.trazim, false);
			G.search(q).then(function (list) {
				trazi.disabled = false;
				if (!list.length) { setStatus(t.nijePronadjeno, true); results.hidden = true; return; }
				if (list.length === 1) { setPoint(list[0].lat, list[0].lng); results.hidden = true; return; }
				setStatus(t.izaberiRez, false);
				G.showResults(results, list, function (r) { setPoint(r.lat, r.lng); });
			}).catch(function () {
				trazi.disabled = false;
				setStatus(t.nijePronadjeno, true);
			});
		}
		trazi.addEventListener('click', doSearch);
		adresa.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') { e.preventDefault(); doSearch(); }
		});

		// Trenutna lokacija (telefon na licu mesta).
		var moja = root.querySelector('.mzmp-moja-lokacija');
		if (!navigator.geolocation) { moja.hidden = true; }
		moja.addEventListener('click', function () {
			setStatus(t.trazim, false);
			navigator.geolocation.getCurrentPosition(function (pos) {
				setPoint(pos.coords.latitude, pos.coords.longitude, { reverse: true });
			}, function () {
				setStatus(t.geoGreska, true);
			}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
		});

		// Greške po poljima.
		function showError(field, msg) {
			var el = root.querySelector('.mzmp-greska[data-za="' + field + '"]');
			if (el) { el.textContent = msg; }
			var input = form.querySelector('[name="' + field + '"]');
			if (input) { input.setAttribute('aria-invalid', 'true'); }
			if (field === 'lokacija') { mapEl.classList.add('is-greska'); }
		}
		function clearError(field) {
			var el = root.querySelector('.mzmp-greska[data-za="' + field + '"]');
			if (el) { el.textContent = ''; }
			var input = form.querySelector('[name="' + field + '"]');
			if (input) { input.removeAttribute('aria-invalid'); }
			if (field === 'lokacija') { mapEl.classList.remove('is-greska'); }
		}
		function clearAll() {
			root.querySelectorAll('.mzmp-greska').forEach(function (el) { el.textContent = ''; });
			form.querySelectorAll('[aria-invalid]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
			mapEl.classList.remove('is-greska');
			poruka.hidden = true;
		}
		form.addEventListener('input', function (e) { if (e.target.name) { clearError(e.target.name); } });

		function validate() {
			var ok = true, first = null;
			function bad(field, msg, el) { showError(field, msg); ok = false; if (!first) { first = el; } }
			if (!form.tip.value) { bad('tip', t.izaberiTip, form.tip); }
			if (!adresa.value.trim()) { bad('adresa', t.unesiAdresu, adresa); }
			if (!latIn.value) { bad('lokacija', t.oznaciNaMapi, mapEl); }
			var opis = form.opis.value.trim();
			if (opis.length < 10) { bad('opis', t.opisKratak, form.opis); }
			if (!form.saglasnost.checked) { bad('saglasnost', t.saglasnost, form.saglasnost); }
			if (first) {
				(first.scrollIntoView ? first : mapEl).scrollIntoView({ behavior: 'smooth', block: 'center' });
				if (first.focus && first !== mapEl) { first.focus({ preventScroll: true }); }
			}
			return ok;
		}

		/* ---------- Sistem 48: ista prijava i gradu, jednim dugmetom ---------- */
		var s48 = root.querySelector('.mzmp-s48');
		var s48Hvala = root.querySelector('.mzmp-s48-hvala');
		var s48For = null; // { id, kljuc } prijave koja je upravo poslata

		function offerS48(body) {
			s48For = body.s48 ? { id: body.id, kljuc: body.s48 } : null;
			s48Hvala.hidden = true;
			s48.hidden = !s48For;
			s48.querySelector('.mzmp-greska').textContent = '';
			s48.ime.value = form.ime.value;
			s48.kontakt.value = form.kontakt.value;
		}

		s48.addEventListener('submit', function (e) {
			e.preventDefault();
			var za = s48For, b = s48.querySelector('.mzmp-s48__posalji'), g = s48.querySelector('.mzmp-greska');
			if (!za || b.disabled) { return; }
			var fd = new FormData(s48);
			fd.append('kljuc', za.kljuc);
			b.disabled = true;
			b.textContent = t.saljem;
			g.textContent = '';
			fetch(C.rest + 'prijava/' + za.id + '/sistem48', { method: 'POST', body: fd, credentials: 'omit' })
				.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
				.then(function (res) {
					if (s48For !== za) { return; }
					if (!res.ok || !res.body.ok) { g.textContent = res.body.message || t.greska; return; }
					s48For = null;
					s48.hidden = true;
					s48Hvala.textContent = res.body.poruka;
					s48Hvala.hidden = false;
				})
				.catch(function () { g.textContent = t.greska; })
				.then(function () { b.disabled = false; b.textContent = t.posaljiS48; });
		});

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			clearAll();
			if (!validate()) { return; }

			var fd = new FormData(form);
			fd.append('t', Math.round((Date.now() - started) / 1000));
			submit.disabled = true;
			submit.textContent = t.saljem;

			var orig = form.foto.files && form.foto.files[0];
			(orig ? G.shrinkPhoto(orig) : Promise.resolve(null))
				.then(function (photo) {
					if (photo) {
						if (photo.size > C.maxPhotoMb * 1048576) {
							var err = new Error(t.fotoVelika);
							err.polje = 'foto';
							throw err;
						}
						fd.set('foto', photo, photo.name || 'fotografija.jpg');
					}
					return fetch(C.rest + 'prijava', { method: 'POST', body: fd, credentials: 'omit' });
				})
				.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, body: j }; }); })
				.then(function (res) {
					if (res.ok && res.body && res.body.ok) {
						form.hidden = true;
						uspeh.querySelector('.mzmp-uspeh__tekst').textContent = res.body.poruka;
						offerS48(res.body);
						uspeh.hidden = false;
						root.scrollIntoView({ behavior: 'smooth', block: 'start' });
						return;
					}
					var b = res.body || {};
					var polja = b.data && b.data.polja;
					if (polja) { Object.keys(polja).forEach(function (k) { showError(k, polja[k]); }); }
					poruka.textContent = b.message || t.greska;
					poruka.hidden = false;
				})
				.catch(function (err) {
					if (err && err.polje) { showError(err.polje, err.message); }
					poruka.textContent = (err && err.polje) ? err.message : t.greska;
					poruka.hidden = false;
				})
				.then(function () {
					submit.disabled = false;
					submit.textContent = t.posalji;
				});
		});

		root.querySelector('.mzmp-jos').addEventListener('click', function () {
			form.reset();
			latIn.value = '';
			lngIn.value = '';
			if (marker) { map.removeLayer(marker); marker = null; }
			existingLayer.clearLayers();
			hideFotoLok();
			fotoPoint = null;
			dupBox.hidden = true;
			dupBox.innerHTML = '';
			autoAddress = true;
			started = Date.now();
			setStatus('', false);
			uspeh.hidden = true;
			form.hidden = false;
			setTimeout(function () { map.invalidateSize(); }, 50);
		});
	}
})();
