/**
 * Zajedničke funkcije: pretraga adresa (OpenStreetMap Nominatim), granice grada, ikonice.
 * Nominatim se poziva samo na klik korisnika (ne dok kuca), u skladu sa pravilima korišćenja.
 */
(function (window) {
	'use strict';

	var C = window.MZMP_CFG || {};
	var NOMINATIM = 'https://nominatim.openstreetmap.org/';
	var S = C.bbox[0], W = C.bbox[1], N = C.bbox[2], E = C.bbox[3];

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function inBounds(lat, lng) {
		return lat >= S && lat <= N && lng >= W && lng <= E;
	}

	function bounds() {
		return L.latLngBounds([S, W], [N, E]);
	}

	function baseMap(el, opts) {
		var map = L.map(el, Object.assign({
			center: C.center,
			zoom: C.zoom,
			minZoom: 11,
			maxBounds: bounds().pad(0.3),
			scrollWheelZoom: false
		}, opts || {}));
		L.tileLayer(C.tiles, { maxZoom: 19, attribution: C.attribution }).addTo(map);
		// Točkić miša zumira tek kad korisnik klikne na mapu — da stranica normalno skroluje.
		map.on('click focus', function () { map.scrollWheelZoom.enable(); });
		map.getContainer().addEventListener('mouseleave', function () { map.scrollWheelZoom.disable(); });
		return map;
	}

	function pin(color, extraClass) {
		return L.divIcon({
			className: 'mzmp-pin' + (extraClass ? ' ' + extraClass : ''),
			html: '<span style="--c:' + esc(color) + '"></span>',
			iconSize: [30, 40],
			iconAnchor: [15, 38],
			popupAnchor: [0, -34]
		});
	}

	function shortAddress(a, fallback) {
		if (!a) { return fallback || ''; }
		var street = a.road || a.pedestrian || a.footway || a.square || a.neighbourhood || '';
		var place = a.city || a.town || a.village || a.suburb || '';
		var s = street ? street + (a.house_number ? ' ' + a.house_number : '') : '';
		if (place && place !== C.grad) { s = s ? s + ', ' + place : place; }
		return s || fallback || '';
	}

	function search(q) {
		var query = q;
		if (!/pan[cč]ev|панчев/i.test(q)) { query = q + ', ' + C.grad; }
		var url = NOMINATIM + 'search?format=jsonv2&addressdetails=1&limit=5&countrycodes=rs&bounded=1' +
			'&accept-language=sr-Latn,sr&viewbox=' + [W, N, E, S].join(',') + '&q=' + encodeURIComponent(query);
		return fetch(url, { headers: { 'Accept': 'application/json' } })
			.then(function (r) { return r.ok ? r.json() : []; })
			.then(function (list) {
				return (list || []).map(function (it) {
					return {
						lat: parseFloat(it.lat),
						lng: parseFloat(it.lon),
						label: shortAddress(it.address, it.display_name.split(',').slice(0, 2).join(',')),
						full: it.display_name
					};
				}).filter(function (it) { return inBounds(it.lat, it.lng); });
			});
	}

	function reverse(lat, lng) {
		var url = NOMINATIM + 'reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=sr-Latn,sr&lat=' + lat + '&lon=' + lng;
		return fetch(url, { headers: { 'Accept': 'application/json' } })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (it) { return it && it.address ? shortAddress(it.address, '') : ''; })
			.catch(function () { return ''; });
	}

	/**
	 * Prikazuje listu rezultata pretrage ispod polja i vraća izabrani rezultat kroz onPick.
	 */
	function showResults(box, results, onPick) {
		box.innerHTML = '';
		if (!results.length) { box.hidden = true; return; }
		var p = document.createElement('p');
		p.textContent = C.i18n.izaberiRez;
		box.appendChild(p);
		results.forEach(function (r) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'mzmp-rezultat';
			b.textContent = r.full;
			b.addEventListener('click', function () { box.hidden = true; onPick(r); });
			box.appendChild(b);
		});
		box.hidden = false;
	}

	/**
	 * GPS koordinate iz fotografije (EXIF), ako ih fotografija ima.
	 * Čita se samo u pregledaču; na server ne odlazi ništa više od same fotografije
	 * (a server pri čuvanju briše EXIF). Podržano: JPEG, PNG (eXIf) i WebP (EXIF).
	 * Vraća Promise sa { lat, lng } ili null.
	 */
	function exifGps(file) {
		return exifInfo(file).then(function (info) { return info.gps; });
	}

	/**
	 * GPS i vreme snimanja iz fotografije: { gps: {lat,lng}|null, taken: Date|null }.
	 * Android pri izboru slike iz galerije briše lokaciju, ali vreme snimanja obično ostaje.
	 */
	function exifInfo(file) {
		var empty = { gps: null, taken: null };
		if (!file || !file.arrayBuffer) { return Promise.resolve(empty); }
		var part = file.type === 'image/jpeg' ? file.slice(0, 512 * 1024) : file;
		return part.arrayBuffer().then(function (buf) {
			try { return readExif(new DataView(buf)) || empty; } catch (e) { return empty; }
		}).catch(function () { return empty; });
	}

	function ascii(v, off, len) {
		var s = '';
		for (var i = 0; i < len && off + i < v.byteLength; i++) { s += String.fromCharCode(v.getUint8(off + i)); }
		return s;
	}

	function tiffStart(v) {
		var n = v.byteLength;
		if (n > 4 && v.getUint16(0) === 0xFFD8) { // JPEG
			var o = 2;
			while (o + 4 <= n && v.getUint8(o) === 0xFF) {
				var marker = v.getUint8(o + 1), len = v.getUint16(o + 2);
				if (marker === 0xE1 && ascii(v, o + 4, 6) === 'Exif\0\0') { return o + 10; }
				if (marker === 0xDA) { break; }
				o += 2 + len;
			}
			return -1;
		}
		if (n > 8 && v.getUint32(0) === 0x89504E47) { // PNG
			var p = 8;
			while (p + 8 <= n) {
				var clen = v.getUint32(p), type = ascii(v, p + 4, 4);
				if (type === 'eXIf') { return p + 8; }
				if (type === 'IEND') { break; }
				p += 12 + clen;
			}
			return -1;
		}
		if (n > 12 && ascii(v, 0, 4) === 'RIFF' && ascii(v, 8, 4) === 'WEBP') { // WebP
			var w = 12;
			while (w + 8 <= n) {
				var wtype = ascii(v, w, 4), wlen = v.getUint32(w + 4, true);
				if (wtype === 'EXIF') { return ascii(v, w + 8, 6) === 'Exif\0\0' ? w + 14 : w + 8; }
				w += 8 + wlen + (wlen % 2);
			}
		}
		return -1;
	}

	function readExif(v) {
		var t = tiffStart(v);
		if (t < 0 || t + 8 > v.byteLength) { return null; }
		var le = v.getUint16(t) === 0x4949; // „II” = little endian
		var u16 = function (o) { return v.getUint16(t + o, le); };
		var u32 = function (o) { return v.getUint32(t + o, le); };
		if (u16(2) !== 42) { return null; }

		function findTag(ifd, tag) {
			var count = u16(ifd);
			for (var i = 0; i < count; i++) {
				var e = ifd + 2 + i * 12;
				if (u16(e) === tag) { return e; }
			}
			return -1;
		}
		var ifd0 = u32(4);

		// Vreme snimanja: Exif IFD (0x8769) → DateTimeOriginal (0x9003), „YYYY:MM:DD HH:MM:SS”, lokalno vreme.
		var taken = null;
		var exifPtr = findTag(ifd0, 0x8769);
		if (exifPtr >= 0) {
			var dt = findTag(u32(exifPtr + 8), 0x9003);
			if (dt >= 0 && u32(dt + 4) >= 19) {
				var m = /^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/.exec(ascii(v, t + u32(dt + 8), 19));
				if (m) { taken = new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5], +m[6]); }
			}
		}

		var gpsPtr = findTag(ifd0, 0x8825);
		if (gpsPtr < 0) { return { gps: null, taken: taken }; }
		var gps = u32(gpsPtr + 8);

		function ref(tag) {
			var e = findTag(gps, tag);
			return e < 0 ? '' : String.fromCharCode(v.getUint8(t + e + 8));
		}
		function coord(tag) {
			var e = findTag(gps, tag);
			if (e < 0 || u16(e + 2) !== 5 || u32(e + 4) < 3) { return NaN; }
			var o = u32(e + 8), val = 0;
			for (var k = 0; k < 3; k++) {
				var num = u32(o + k * 8), den = u32(o + k * 8 + 4);
				if (!den) { return NaN; }
				val += (num / den) / Math.pow(60, k);
			}
			return val;
		}
		var lat = coord(2), lng = coord(4);
		if (isNaN(lat) || isNaN(lng) || (lat === 0 && lng === 0)) { return { gps: null, taken: taken }; }
		if (ref(1) === 'S') { lat = -lat; }
		if (ref(3) === 'W') { lng = -lng; }
		return { gps: { lat: lat, lng: lng }, taken: taken };
	}

	/**
	 * Smanjuje fotografiju u pregledaču pre slanja: najviše 2000 px po dužoj strani, JPEG 85 %.
	 * Telefoni prave fotografije od 5–15 MB; posle smanjenja obično ispod 1 MB.
	 * Uz to se brišu EXIF podaci. Ako nešto ne uspe, vraća se original.
	 */
	function shrinkPhoto(file) {
		var MAX = 2000;
		if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) { return Promise.resolve(file); }
		return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () {
			return createImageBitmap(file);
		}).then(function (bmp) {
			var scale = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
			if (scale === 1 && file.size < 1.5 * 1048576) { return file; }
			var cv = document.createElement('canvas');
			cv.width = Math.round(bmp.width * scale);
			cv.height = Math.round(bmp.height * scale);
			var ctx = cv.getContext('2d');
			ctx.fillStyle = '#fff'; // providni PNG → bela pozadina umesto crne
			ctx.fillRect(0, 0, cv.width, cv.height);
			ctx.drawImage(bmp, 0, 0, cv.width, cv.height);
			if (bmp.close) { bmp.close(); }
			return new Promise(function (resolve) {
				cv.toBlob(function (blob) {
					if (!blob || blob.size >= file.size) { resolve(file); return; }
					var name = (file.name || 'fotografija').replace(/\.[^.]+$/, '') + '.jpg';
					try { resolve(new File([blob], name, { type: 'image/jpeg' })); } catch (e) { blob.name = name; resolve(blob); }
				}, 'image/jpeg', 0.85);
			});
		}).catch(function () { return file; });
	}

	window.MZMP = {
		cfg: C,
		esc: esc,
		inBounds: inBounds,
		baseMap: baseMap,
		pin: pin,
		search: search,
		reverse: reverse,
		showResults: showResults,
		exifGps: exifGps,
		exifInfo: exifInfo,
		shrinkPhoto: shrinkPhoto
	};
})(window);
