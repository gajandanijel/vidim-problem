<?php
/**
 * REST API:
 *   GET  /wp-json/mzmp/v1/prijave  – odobrene prijave i tipovi (javno, bez ličnih podataka)
 *   POST /wp-json/mzmp/v1/prijava  – nova prijava građana (ide na proveru)
 * Dodavanje fotografije na postojeću prijavu je u fotografije.php.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'mzmp_register_routes' );

function mzmp_register_routes() {
	register_rest_route(
		'mzmp/v1',
		'/prijave',
		array(
			'methods'             => 'GET',
			'callback'            => 'mzmp_rest_list',
			'permission_callback' => '__return_true',
		)
	);
	register_rest_route(
		'mzmp/v1',
		'/prijava/(?P<id>\d+)/potvrdi',
		array(
			'methods'             => 'POST',
			'callback'            => 'mzmp_rest_confirm',
			'permission_callback' => '__return_true',
		)
	);
	register_rest_route(
		'mzmp/v1',
		'/prijava',
		array(
			'methods'             => 'POST',
			'callback'            => 'mzmp_rest_submit',
			'permission_callback' => '__return_true',
		)
	);
}

function mzmp_rest_list() {
	$ids = get_posts(
		array(
			'post_type'      => MZMP_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$prijave = array();
	foreach ( $ids as $id ) {
		$d = mzmp_public_data( $id );
		if ( $d['lat'] && $d['lng'] ) {
			$prijave[] = $d;
		}
	}
	$res = rest_ensure_response(
		array(
			'tipovi'  => mzmp_get_types(),
			'prijave' => $prijave,
		)
	);
	$res->header( 'Cache-Control', 'public, max-age=60' );
	return $res;
}

/**
 * „I ja vidim ovaj problem” — potvrda postojeće prijave.
 * Ista IP adresa može da potvrdi istu prijavu jednom u 24 sata (pregledač to pamti i trajno),
 * a ukupno najviše 60 potvrda na sat — dovoljno za građane, nezgodno za naduvavanje brojeva.
 */
function mzmp_rest_confirm( WP_REST_Request $req ) {
	$id   = (int) $req['id'];
	$post = get_post( $id );
	if ( ! $post || MZMP_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
		return mzmp_err( 'mzmp_nema', __( 'Prijava ne postoji.', 'mz-mapa-problema' ), 404 );
	}
	$ip    = mzmp_client_ip_key();
	$once  = 'mzmp_pv_' . md5( $ip . '|' . $id );
	$count = (int) get_post_meta( $id, '_mzmp_potvrde', true );

	if ( get_transient( $once ) ) {
		return rest_ensure_response( array( 'ok' => true, 'potvrde' => $count, 'vec' => true ) );
	}
	$lim_key = 'mzmp_pl_' . md5( $ip );
	$n       = (int) get_transient( $lim_key );
	if ( $n >= 60 ) {
		return mzmp_err( 'mzmp_limit', __( 'Previše potvrda u kratkom roku. Pokušajte kasnije.', 'mz-mapa-problema' ), 429 );
	}

	$count++;
	update_post_meta( $id, '_mzmp_potvrde', $count );
	set_transient( $once, 1, DAY_IN_SECONDS );
	set_transient( $lim_key, $n + 1, HOUR_IN_SECONDS );

	return rest_ensure_response( array( 'ok' => true, 'potvrde' => $count ) );
}

function mzmp_err( $code, $msg, $status = 400 ) {
	return new WP_Error( $code, $msg, array( 'status' => $status ) );
}

function mzmp_client_ip_key() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'nepoznato';
	// IP adresa se ne čuva — samo kratkotrajni heš za ograničenje broja prijava.
	return 'mzmp_rl_' . md5( $ip . wp_salt( 'nonce' ) );
}

function mzmp_rest_submit( WP_REST_Request $req ) {
	// 1) Zamka za botove: skriveno polje mora ostati prazno. Botu glumimo uspeh.
	if ( '' !== trim( (string) $req->get_param( 'website' ) ) ) {
		return rest_ensure_response( array( 'ok' => true, 'poruka' => __( 'Hvala! Prijava je primljena.', 'mz-mapa-problema' ) ) );
	}
	// 2) Forma popunjena nerealno brzo.
	if ( (int) $req->get_param( 't' ) < 3 ) {
		return mzmp_err( 'mzmp_brzo', __( 'Forma je poslata prebrzo. Pokušajte ponovo za nekoliko sekundi.', 'mz-mapa-problema' ) );
	}
	// 3) Ograničenje broja prijava po IP adresi.
	$rl_key = mzmp_client_ip_key();
	$count  = (int) get_transient( $rl_key );
	if ( $count >= (int) mzmp_opt( 'rate_limit' ) ) {
		return mzmp_err( 'mzmp_limit', __( 'Poslali ste previše prijava u kratkom roku. Pokušajte ponovo za sat vremena.', 'mz-mapa-problema' ), 429 );
	}

	// Polja.
	$adresa  = sanitize_text_field( (string) $req->get_param( 'adresa' ) );
	$lat     = (float) $req->get_param( 'lat' );
	$lng     = (float) $req->get_param( 'lng' );
	$tip     = (int) $req->get_param( 'tip' );
	$opis    = sanitize_textarea_field( (string) $req->get_param( 'opis' ) );
	$ime     = sanitize_text_field( (string) $req->get_param( 'ime' ) );
	$kontakt = sanitize_text_field( (string) $req->get_param( 'kontakt' ) );
	$obavesti   = ! empty( $req->get_param( 'obavesti' ) );
	$saglasnost = ! empty( $req->get_param( 'saglasnost' ) );

	$errors = array();
	if ( '' === $adresa || mb_strlen( $adresa ) > 200 ) {
		$errors['adresa'] = __( 'Unesite adresu ili opis mesta (najviše 200 znakova).', 'mz-mapa-problema' );
	}
	if ( ! $lat || ! $lng || ! mzmp_in_bbox( $lat, $lng ) ) {
		$errors['lokacija'] = __( 'Označite mesto problema na mapi (u okviru Pančeva).', 'mz-mapa-problema' );
	}
	$term = $tip ? get_term( $tip, MZMP_TAX ) : null;
	if ( ! $term || is_wp_error( $term ) ) {
		$errors['tip'] = __( 'Izaberite tip problema.', 'mz-mapa-problema' );
	}
	$len = mb_strlen( $opis );
	if ( $len < 10 || $len > 2000 ) {
		$errors['opis'] = __( 'Opis treba da ima između 10 i 2000 znakova.', 'mz-mapa-problema' );
	}
	if ( mb_strlen( $ime ) > 100 ) {
		$errors['ime'] = __( 'Ime je predugačko.', 'mz-mapa-problema' );
	}
	if ( mb_strlen( $kontakt ) > 150 ) {
		$errors['kontakt'] = __( 'Kontakt je predugačak.', 'mz-mapa-problema' );
	}
	if ( $obavesti && ! is_email( $kontakt ) ) {
		$errors['kontakt'] = __( 'Za obaveštenja je potrebna ispravna mejl adresa.', 'mz-mapa-problema' );
	}
	if ( ! $saglasnost ) {
		$errors['saglasnost'] = __( 'Potrebna je saglasnost za obradu podataka.', 'mz-mapa-problema' );
	}

	// Fotografija (opciono).
	$files = $req->get_file_params();
	$foto  = ( isset( $files['foto'] ) && UPLOAD_ERR_NO_FILE !== (int) $files['foto']['error'] ) ? $files['foto'] : null;
	if ( $foto ) {
		$foto_err = mzmp_validate_photo( $foto );
		if ( $foto_err ) {
			$errors['foto'] = $foto_err;
		}
	}

	if ( $errors ) {
		return new WP_Error(
			'mzmp_validacija',
			__( 'Proverite označena polja.', 'mz-mapa-problema' ),
			array( 'status' => 400, 'polja' => $errors )
		);
	}

	$post_id = wp_insert_post(
		array(
			'post_type'    => MZMP_CPT,
			'post_status'  => 'pending',
			'post_title'   => wp_strip_all_tags( $term->name . ' — ' . $adresa ),
			'post_content' => $opis,
			'post_author'  => 0,
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return mzmp_err( 'mzmp_greska', __( 'Prijava nije sačuvana zbog greške na serveru. Pokušajte kasnije.', 'mz-mapa-problema' ), 500 );
	}

	wp_set_object_terms( $post_id, array( (int) $term->term_id ), MZMP_TAX );
	update_post_meta( $post_id, '_mzmp_lat', round( $lat, 7 ) );
	update_post_meta( $post_id, '_mzmp_lng', round( $lng, 7 ) );
	update_post_meta( $post_id, '_mzmp_adresa', $adresa );
	update_post_meta( $post_id, '_mzmp_ime', $ime );
	update_post_meta( $post_id, '_mzmp_kontakt', $kontakt );
	update_post_meta( $post_id, '_mzmp_obavesti', $obavesti ? '1' : '0' );

	if ( $foto ) {
		$att = mzmp_store_photo( $foto, $post_id );
		if ( $att ) {
			update_post_meta( $post_id, '_mzmp_foto', $att );
		}
	}

	set_transient( $rl_key, $count + 1, HOUR_IN_SECONDS );
	mzmp_notify_admins_new( $post_id );

	return rest_ensure_response(
		array(
			'ok'     => true,
			'poruka' => __( 'Hvala! Prijava je primljena. Pojaviće se na mapi kada je administrator proveri.', 'mz-mapa-problema' ),
			'id'     => $post_id,
			's48'    => mzmp_s48_token( $post_id ),
		)
	);
}

function mzmp_validate_photo( $file ) {
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return __( 'Fotografija nije uspešno poslata. Pokušajte sa manjom slikom.', 'mz-mapa-problema' );
	}
	$max = (int) mzmp_opt( 'max_photo_mb' ) * MB_IN_BYTES;
	if ( (int) $file['size'] > $max ) {
		/* translators: %d: MB */
		return sprintf( __( 'Fotografija je veća od %d MB.', 'mz-mapa-problema' ), (int) mzmp_opt( 'max_photo_mb' ) );
	}
	$allowed = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed );
	$info  = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( empty( $check['type'] ) || ! $info || ! in_array( $info['mime'], $allowed, true ) ) {
		return __( 'Dozvoljene su samo fotografije u formatu JPG, PNG ili WEBP.', 'mz-mapa-problema' );
	}
	return '';
}

/**
 * Briše skrivene podatke iz fotografije (GPS lokacija, model telefona, vreme snimanja).
 * WordPress ih pri smanjivanju ne briše uvek: sa Imagick bibliotekom ih namerno zadržava.
 * JPEG se menja bez gubitka kvaliteta — izbacuju se samo delovi fajla sa tim podacima.
 */
function mzmp_strip_metadata( $path ) {
	$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $info ) {
		return false;
	}
	if ( 'image/jpeg' === $info['mime'] ) {
		$in  = (string) file_get_contents( $path );
		$out = "\xFF\xD8";
		$len = strlen( $in );
		$pos = 2;
		while ( $pos + 4 <= $len ) {
			if ( "\xFF" !== $in[ $pos ] ) {
				return false;
			}
			$marker = ord( $in[ $pos + 1 ] );
			if ( 0xFF === $marker ) { // dopuna između delova
				$pos++;
				continue;
			}
			if ( 0xDA === $marker ) { // odavde počinje sama slika
				$slika = substr( $in, $pos );
				$kraj  = strrpos( $slika, "\xFF\xD9" );
				$out  .= false === $kraj ? $slika : substr( $slika, 0, $kraj + 2 );
				return $out === $in || false !== file_put_contents( $path, $out, LOCK_EX );
			}
			$size = unpack( 'n', substr( $in, $pos + 2, 2 ) )[1];
			if ( $size < 2 ) {
				return false;
			}
			// APP1 (EXIF, XMP), APP3–APP13, APP15 i komentari. Ostaju JFIF, profil boja i Adobe oznaka.
			$skini = 0xE1 === $marker || ( $marker >= 0xE3 && $marker <= 0xED ) || 0xEF === $marker || 0xFE === $marker;
			if ( ! $skini ) {
				$out .= substr( $in, $pos, 2 + $size );
			}
			$pos += 2 + $size;
		}
		return false;
	}
	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick( $path );
			$im->stripImage();
			$ok = $im->writeImage( $path );
			$im->clear();
			return (bool) $ok;
		} catch ( Exception $e ) {
			return false;
		}
	}
	return true; // GD pri čuvanju PNG i WEBP slika odbacuje ove podatke.
}

/**
 * Čisti ranije sačuvane fotografije, sa svim njihovim veličinama. Radi u delovima od po 30.
 * Vraća true kada nema više šta da se očisti.
 */
function mzmp_clean_old_photos() {
	$ids = get_posts(
		array(
			'post_type'      => MZMP_CPT,
			'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'trash' ),
			'posts_per_page' => 30,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array( 'key' => '_mzmp_foto', 'compare' => 'EXISTS' ),
				array( 'key' => '_mzmp_foto_cista', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	foreach ( $ids as $id ) {
		$file = get_attached_file( (int) get_post_meta( $id, '_mzmp_foto', true ) );
		if ( $file && file_exists( $file ) ) {
			$stem = preg_replace( '/(-scaled)?\.[^.]+$/', '', $file );
			foreach ( (array) glob( $stem . '*.*' ) as $f ) {
				mzmp_strip_metadata( $f );
			}
		}
		add_post_meta( $id, '_mzmp_foto_cista', 1, true );
	}
	return count( $ids ) < 30;
}

/**
 * Samo veličine koje mapa i administracija koriste. Bez ostalih (npr. 1536 px i veličina
 * koje dodaje tema) fotografija zauzima oko trećinu manje prostora na serveru.
 */
function mzmp_photo_sizes( $sizes ) {
	return array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium', 'medium_large', 'large' ) ) );
}

/**
 * Smanjuje fotografiju (najviše 1600 px) — usput se uklanjaju EXIF podaci o telefonu —
 * i dodaje je u medijateku, vezanu za prijavu.
 */
function mzmp_store_photo( $file, $post_id, $post_data = array() ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$info = getimagesize( $file['tmp_name'] );
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
	$ext  = isset( $ext[ $info['mime'] ] ) ? $ext[ $info['mime'] ] : 'jpg';
	$base = wp_tempnam( 'mzmp-foto' );
	$tmp  = $base . '.' . $ext;
	wp_delete_file( $base ); // wp_tempnam pravi prazan fajl; koristimo samo ime.

	$editor = wp_get_image_editor( $file['tmp_name'] );
	if ( ! is_wp_error( $editor ) ) {
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		$editor->resize( 1600, 1600, false );
		$editor->set_quality( 82 );
		$saved = $editor->save( $tmp, $info['mime'] );
		if ( is_wp_error( $saved ) ) {
			return 0;
		}
		$tmp = $saved['path'];
		if ( ! mzmp_strip_metadata( $tmp ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
	} else {
		// Bez obrade ne bismo mogli da uklonimo lokaciju i podatke o telefonu.
		return 0;
	}

	$name = 'prijava-' . $post_id . '-' . wp_generate_password( 6, false ) . '.' . $ext;
	add_filter( 'intermediate_image_sizes_advanced', 'mzmp_photo_sizes' );
	$att  = media_handle_sideload(
		array(
			'name'     => $name,
			'tmp_name' => $tmp,
		),
		$post_id,
		sprintf( 'Prijava #%d', $post_id ),
		$post_data
	);
	remove_filter( 'intermediate_image_sizes_advanced', 'mzmp_photo_sizes' );
	if ( is_wp_error( $att ) ) {
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return 0;
	}
	return (int) $att;
}
