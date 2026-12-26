/**
 * Mapa za ispravku lokacije na ekranu „Provera prijave”.
 */
(function () {
	'use strict';

	var G = window.MZMP;
	var box = document.querySelector('.mzmp-admin-karta');
	if (!G || !window.L || !box) { return; }

	var latIn = document.querySelector('[name="mzmp_lat"]');
	var lngIn = document.querySelector('[name="mzmp_lng"]');
	var adresa = document.querySelector('[name="mzmp_adresa"]');
	var results = document.querySelector('#mzmp_lokacija .mzmp-rezultati');

	var lat = parseFloat(latIn.value), lng = parseFloat(lngIn.value);
	var has = !isNaN(lat) && !isNaN(lng);
	var map = G.baseMap(box, has ? { center: [lat, lng], zoom: 17 } : {});
	var marker = null;

	function place(la, ln, pan) {
		latIn.value = la.toFixed(7);
		lngIn.value = ln.toFixed(7);
		if (!marker) {
			marker = L.marker([la, ln], { draggable: true, icon: G.pin('#d6336c') }).addTo(map);
			marker.on('dragend', function () { var p = marker.getLatLng(); place(p.lat, p.lng, false); });
		} else {
			marker.setLatLng([la, ln]);
		}
		if (pan) { map.setView([la, ln], Math.max(map.getZoom(), 17)); }
	}

	if (has) { place(lat, lng, false); }
	map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng, false); });

	[latIn, lngIn].forEach(function (el) {
		el.addEventListener('change', function () {
			var a = parseFloat(latIn.value), b = parseFloat(lngIn.value);
			if (!isNaN(a) && !isNaN(b)) { place(a, b, true); }
		});
	});

	function search() {
		var q = adresa.value.trim();
		if (q.length < 3) { return; }
		G.search(q).then(function (list) {
			if (!list.length) { window.alert(G.cfg.i18n.nijePronadjeno); return; }
			if (list.length === 1) { place(list[0].lat, list[0].lng, true); results.hidden = true; return; }
			G.showResults(results, list, function (r) { place(r.lat, r.lng, true); });
		});
	}
	document.querySelector('.mzmp-admin-trazi').addEventListener('click', search);
	adresa.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });

	// Metabox može biti skupljen ili se iscrtava posle učitavanja — osveži veličinu.
	setTimeout(function () { map.invalidateSize(); }, 300);
	document.addEventListener('click', function (e) {
		if (e.target.closest && e.target.closest('#mzmp_lokacija .handlediv, #mzmp_lokacija .hndle')) {
			setTimeout(function () { map.invalidateSize(); }, 50);
		}
	});
})();
