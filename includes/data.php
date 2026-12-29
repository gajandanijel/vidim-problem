<?php
/**
 * Tip sadržaja „Prijava”, taksonomija „Tip problema” i pomoćne funkcije.
 *
 * Statusi prijave:
 *   pending  – stigla od građana, čeka proveru (ne vidi se javno)
 *   publish  – odobrena, prikazuje se na mapi
 *   trash    – odbijena
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mzmp_register_types' );

function mzmp_register_types() {
	register_post_type(
		MZMP_CPT,
		array(
			'labels'              => array(
				'name'               => __( 'Prijave problema', 'mz-mapa-problema' ),
				'singular_name'      => __( 'Prijava', 'mz-mapa-problema' ),
				'menu_name'          => mzmp_opt( 'naziv' ),
				'all_items'          => __( 'Sve prijave', 'mz-mapa-problema' ),
				'add_new'            => __( 'Dodaj prijavu', 'mz-mapa-problema' ),
				'add_new_item'       => __( 'Nova prijava', 'mz-mapa-problema' ),
				'edit_item'          => __( 'Provera prijave', 'mz-mapa-problema' ),
				'search_items'       => __( 'Pretraži prijave', 'mz-mapa-problema' ),
				'not_found'          => __( 'Nema prijava.', 'mz-mapa-problema' ),
				'not_found_in_trash' => __( 'Nema prijava u otpadu.', 'mz-mapa-problema' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-location-alt',
			'supports'            => array( 'title' ),
			// Posebna ovlašćenja, da moderatori prijava ne dobiju pristup stranicama i člancima sajta.
			'capability_type'     => array( 'mzmp_prijava', 'mzmp_prijave' ),
			'map_meta_cap'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
		)
	);

	register_taxonomy(
		MZMP_TAX,
		MZMP_CPT,
		array(
			'labels'            => array(
				'name'          => __( 'Tipovi problema', 'mz-mapa-problema' ),
				'singular_name' => __( 'Tip problema', 'mz-mapa-problema' ),
				'menu_name'     => __( 'Tipovi problema', 'mz-mapa-problema' ),
				'add_new_item'  => __( 'Dodaj tip problema', 'mz-mapa-problema' ),
				'edit_item'     => __( 'Uredi tip problema', 'mz-mapa-problema' ),
				'search_items'  => __( 'Pretraži tipove', 'mz-mapa-problema' ),
				'not_found'     => __( 'Nema tipova.', 'mz-mapa-problema' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_rest'      => false,
			'show_admin_column' => false,
			'hierarchical'      => false,
			'meta_box_cb'       => false,
			'rewrite'           => false,
			'capabilities'      => array(
				'manage_terms' => 'manage_mzmp_tipovi',
				'edit_terms'   => 'manage_mzmp_tipovi',
				'delete_terms' => 'manage_mzmp_tipovi',
				'assign_terms' => 'edit_mzmp_prijave',
			),
		)
	);
}

function mzmp_default_types() {
	return array(
		'rupa-na-kolovozu'       => array( 'Rupa na kolovozu', '#d6336c' ),
		'neobezbedjeno-gradiliste' => array( 'Neobezbeđeno gradilište', '#e8590c' ),
		'ruinirana-zgrada'       => array( 'Ruinirana zgrada ili opasna fasada', '#800f2f' ),
		'otvoren-saht'           => array( 'Otvoren ili oštećen šaht', '#c92a2a' ),
		'ostecen-trotoar'        => array( 'Oštećen trotoar', '#9c36b5' ),
		'zauzet-prolaz'          => array( 'Zauzet ili zatvoren trotoar ili ulica', '#087f5b' ),
		'opasna-raskrsnica'      => array( 'Opasna raskrsnica ili pešački prelaz', '#1c9fe0' ),
		'rasveta'                => array( 'Neispravna javna rasveta', '#f59f00' ),
		'signalizacija'          => array( 'Oštećena saobraćajna signalizacija', '#1971c2' ),
		'drvo'                   => array( 'Opasno drvo ili grana', '#2f9e44' ),
		'smece'                  => array( 'Divlja deponija ili smeće', '#795548' ),
		'pristupacnost'          => array( 'Prepreka za osobe sa invaliditetom', '#0c8599' ),
		'zelenilo'               => array( 'Zapuštena zelena površina', '#66a80f' ),
		'buka'                   => array( 'Buka', '#7048e8' ),
		'parkiranje'             => array( 'Nepropisno parkiranje', '#364fc7' ),
		'ostalo'                 => array( 'Ostalo', '#495057' ),
	);
}

function mzmp_insert_default_types() {
	$existing = get_terms( array( 'taxonomy' => MZMP_TAX, 'hide_empty' => false, 'fields' => 'ids' ) );
	if ( ! is_wp_error( $existing ) && ! empty( $existing ) ) {
		return;
	}
	$order = 0;
	foreach ( mzmp_default_types() as $slug => $t ) {
		$res = wp_insert_term( $t[0], MZMP_TAX, array( 'slug' => $slug ) );
		if ( ! is_wp_error( $res ) ) {
			update_term_meta( $res['term_id'], 'mzmp_boja', $t[1] );
			update_term_meta( $res['term_id'], 'mzmp_redosled', $order++ );
		}
	}
}

/**
 * Nadogradnja: tipovi dodati u novijim verzijama ubacuju se jednom,
 * bez diranja tipova koje je administrator već menjao ili obrisao.
 */
add_action( 'init', 'mzmp_maybe_upgrade', 20 );
function mzmp_maybe_upgrade() {
	$ver = (int) get_option( 'mzmp_db_version', 1 );
	if ( $ver >= 4 ) {
		return;
	}
	if ( $ver < 3 ) {
		mzmp_install_roles();
	}
	if ( $ver < 2 ) {
		mzmp_add_missing_types( array( 'pristupacnost', 'zelenilo', 'buka', 'parkiranje' ), 100 );
	}
	mzmp_add_missing_types( array( 'ruinirana-zgrada', 'zauzet-prolaz', 'opasna-raskrsnica' ), 110 );
	update_option( 'mzmp_db_version', 4 );
}

function mzmp_add_missing_types( $slugs, $order ) {
	$existing = get_terms( array( 'taxonomy' => MZMP_TAX, 'hide_empty' => false, 'fields' => 'ids' ) );
	if ( is_wp_error( $existing ) || empty( $existing ) ) {
		return;
	}
	$defaults = mzmp_default_types();
	foreach ( $slugs as $slug ) {
		if ( get_term_by( 'slug', $slug, MZMP_TAX ) ) {
			continue;
		}
		$res = wp_insert_term( $defaults[ $slug ][0], MZMP_TAX, array( 'slug' => $slug ) );
		if ( ! is_wp_error( $res ) ) {
			update_term_meta( $res['term_id'], 'mzmp_boja', $defaults[ $slug ][1] );
			update_term_meta( $res['term_id'], 'mzmp_redosled', $order++ );
		}
	}
}

/* -------------------------------------------------------------------------
 * Uloge i ovlašćenja
 * ---------------------------------------------------------------------- */

function mzmp_post_caps() {
	return array(
		'edit_mzmp_prijave',
		'edit_others_mzmp_prijave',
		'edit_published_mzmp_prijave',
		'edit_private_mzmp_prijave',
		'publish_mzmp_prijave',
		'read_private_mzmp_prijave',
		'delete_mzmp_prijave',
		'delete_others_mzmp_prijave',
		'delete_published_mzmp_prijave',
		'delete_private_mzmp_prijave',
	);
}

/**
 * Uloga „Moderator prijava”: proverava, ispravlja, objavljuje i odbija prijave,
 * vidi statistiku i izvozi CSV. Nema pristup stranicama, člancima, temi,
 * dodacima, tipovima problema ni podešavanjima.
 * Administrator i Urednik dobijaju ista ovlašćenja; tipove menja samo administrator.
 */
function mzmp_install_roles() {
	$caps = array_fill_keys( mzmp_post_caps(), true );
	$caps['read'] = true;
	remove_role( 'mzmp_moderator' );
	add_role( 'mzmp_moderator', 'Moderator prijava', $caps );

	foreach ( array( 'administrator', 'editor' ) as $name ) {
		$role = get_role( $name );
		if ( ! $role ) {
			continue;
		}
		foreach ( mzmp_post_caps() as $cap ) {
			$role->add_cap( $cap );
		}
		if ( 'administrator' === $name ) {
			$role->add_cap( 'manage_mzmp_tipovi' );
		}
	}
}

/**
 * Moderator posle prijave ide pravo na prijave koje čekaju proveru.
 */
add_filter( 'login_redirect', 'mzmp_moderator_login_redirect', 10, 3 );
function mzmp_moderator_login_redirect( $redirect_to, $requested, $user ) {
	if ( $user instanceof WP_User && in_array( 'mzmp_moderator', (array) $user->roles, true ) && ( ! $requested || admin_url() === $redirect_to ) ) {
		return admin_url( 'edit.php?post_type=' . MZMP_CPT . '&post_status=pending' );
	}
	return $redirect_to;
}

/**
 * Naziv ulice iz adrese, bez kućnog broja: „Njegoševa 12a” → „Njegoševa”.
 */
function mzmp_street_name( $adresa ) {
	$a = trim( preg_replace( '/\s+/u', ' ', (string) $adresa ) );
	$a = preg_replace( '/,.*$/u', '', $a );
	$a = preg_replace( '/\s+(br\.?\s*)?(\d+[\p{L}]?(\/\d+)?|bb|b\.b\.)$/iu', '', $a );
	return $a ? $a : (string) $adresa;
}

function mzmp_distance_m( $lat1, $lng1, $lat2, $lng2 ) {
	$r    = M_PI / 180;
	$dlat = ( $lat2 - $lat1 ) * $r;
	$dlng = ( $lng2 - $lng1 ) * $r;
	$a    = sin( $dlat / 2 ) ** 2 + cos( $lat1 * $r ) * cos( $lat2 * $r ) * sin( $dlng / 2 ) ** 2;
	return 2 * 6371000 * asin( min( 1, sqrt( $a ) ) );
}

function mzmp_type_color( $term_id ) {
	$c = sanitize_hex_color( (string) get_term_meta( $term_id, 'mzmp_boja', true ) );
	return $c ? $c : '#495057';
}

/**
 * Svi tipovi problema, sortirani (Ostalo uvek na kraju).
 */
function mzmp_get_types() {
	$terms = get_terms( array( 'taxonomy' => MZMP_TAX, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $t ) {
		$out[] = array(
			'id'    => (int) $t->term_id,
			'slug'  => $t->slug,
			'naziv' => $t->name,
			'boja'  => mzmp_type_color( $t->term_id ),
			'_red'  => 'ostalo' === $t->slug ? 9999 : (int) get_term_meta( $t->term_id, 'mzmp_redosled', true ),
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $a['_red'] === $b['_red'] ? strcmp( $a['naziv'], $b['naziv'] ) : $a['_red'] - $b['_red'];
		}
	);
	foreach ( $out as &$o ) {
		unset( $o['_red'] );
	}
	return $out;
}

function mzmp_get_post_type_term( $post_id ) {
	$terms = get_the_terms( $post_id, MZMP_TAX );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
}

/**
 * Javni podaci o prijavi — BEZ ličnih podataka podnosioca.
 */
function mzmp_public_data( $post ) {
	$post   = get_post( $post );
	$term   = mzmp_get_post_type_term( $post->ID );
	$foto   = (int) get_post_meta( $post->ID, '_mzmp_foto', true );
	$foto_s = $foto ? wp_get_attachment_image_url( $foto, 'medium_large' ) : '';
	$foto_l = $foto ? wp_get_attachment_image_url( $foto, 'large' ) : '';

	return array(
		'id'          => $post->ID,
		'lat'         => (float) get_post_meta( $post->ID, '_mzmp_lat', true ),
		'lng'         => (float) get_post_meta( $post->ID, '_mzmp_lng', true ),
		'adresa'      => (string) get_post_meta( $post->ID, '_mzmp_adresa', true ),
		'tip'         => $term ? (int) $term->term_id : 0,
		'opis'        => wp_strip_all_tags( $post->post_content ),
		'datum'       => get_the_date( 'j. n. Y.', $post ),
		'datum_iso'   => get_the_date( 'c', $post ),
		'napomena'    => (string) get_post_meta( $post->ID, '_mzmp_napomena', true ),
		'potvrde'     => (int) get_post_meta( $post->ID, '_mzmp_potvrde', true ),
		'foto'        => $foto_s ? $foto_s : '',
		'foto_velika' => $foto_l ? $foto_l : '',
	);
}

/**
 * Kada se prijava trajno obriše, briše se i njena fotografija.
 */
add_action( 'before_delete_post', 'mzmp_delete_attached_photo' );
function mzmp_delete_attached_photo( $post_id ) {
	if ( MZMP_CPT !== get_post_type( $post_id ) ) {
		return;
	}
	$foto = (int) get_post_meta( $post_id, '_mzmp_foto', true );
	if ( $foto ) {
		wp_delete_attachment( $foto, true );
	}
}
