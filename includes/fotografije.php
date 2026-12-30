<?php
/**
 * Dodatne fotografije: posetilac može da doda svoju fotografiju na već objavljenu prijavu.
 *
 * Fotografija prvo čeka proveru, kao i nova prijava. Na prijavi se čuva kao meta podatak
 * (po jedan red za svaku fotografiju, vrednost je ID iz medijateke):
 *   _mzmp_foto        – fotografija poslata uz prijavu (najviše jedna)
 *   _mzmp_foto_dodata – naknadno dodate i odobrene, prikazuju se javno
 *   _mzmp_foto_ceka   – naknadno dodate, čekaju proveru (u medijateci imaju status „private”)
 */

defined( 'ABSPATH' ) || exit;

define( 'MZMP_MAX_DODATIH', 20 );   // odobrenih i onih na čekanju, po prijavi
define( 'MZMP_FOTO_NA_SAT', 10 );   // po IP adresi

/* -------------------------------------------------------------------------
 * Podaci
 * ---------------------------------------------------------------------- */

function mzmp_foto_ids( $post_id, $key ) {
	return array_values( array_filter( array_map( 'intval', (array) get_post_meta( $post_id, $key, false ) ) ) );
}

/**
 * Sve javne fotografije prijave: prvo ona uz prijavu, pa naknadno dodate, redom kojim su stigle.
 */
function mzmp_public_photos( $post_id ) {
	$glavna = mzmp_foto_ids( $post_id, '_mzmp_foto' );
	$dodate = mzmp_foto_ids( $post_id, '_mzmp_foto_dodata' );
	sort( $dodate );
	$out = array();
	foreach ( array_merge( $glavna, $dodate ) as $id ) {
		$srednja = wp_get_attachment_image_url( $id, 'medium_large' );
		if ( ! $srednja ) {
			continue;
		}
		$out[] = array(
			'mala'    => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'srednja' => (string) $srednja,
			'velika'  => (string) wp_get_attachment_image_url( $id, 'large' ),
			// Datum samo za naknadno dodate; prva fotografija ima datum prijave.
			'dodata'  => in_array( $id, $dodate, true ) ? get_the_date( 'j. n. Y.', $id ) : '',
		);
	}
	return $out;
}

/**
 * Fotografije koje čekaju proveru, najstarije prve: [ [ 'foto' => ID, 'prijava' => ID ], … ].
 */
function mzmp_pending_photos() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pm.meta_value AS foto, pm.post_id AS prijava
			FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_mzmp_foto_ceka' AND p.post_type = %s AND p.post_status <> 'trash'
			ORDER BY pm.meta_id ASC",
			MZMP_CPT
		),
		ARRAY_A
	);
	return array_map(
		function ( $r ) {
			return array( 'foto' => (int) $r['foto'], 'prijava' => (int) $r['prijava'] );
		},
		(array) $rows
	);
}

/** Kada se prijava trajno obriše, brišu se i sve njene fotografije. */
add_action( 'before_delete_post', 'mzmp_delete_attached_photos' );
function mzmp_delete_attached_photos( $post_id ) {
	if ( MZMP_CPT !== get_post_type( $post_id ) ) {
		return;
	}
	foreach ( array( '_mzmp_foto', '_mzmp_foto_dodata', '_mzmp_foto_ceka' ) as $key ) {
		foreach ( mzmp_foto_ids( $post_id, $key ) as $foto ) {
			wp_delete_attachment( $foto, true );
		}
	}
}

/** Kada se fotografija obriše (i iz medijateke), nestaje i sa prijave. */
add_action( 'delete_attachment', 'mzmp_forget_photo' );
function mzmp_forget_photo( $att_id ) {
	foreach ( array( '_mzmp_foto', '_mzmp_foto_dodata', '_mzmp_foto_ceka' ) as $key ) {
		delete_metadata( 'post', 0, $key, (string) $att_id, true );
	}
}

/* -------------------------------------------------------------------------
 * Slanje: POST /wp-json/mzmp/v1/prijava/{id}/fotografija
 * ---------------------------------------------------------------------- */
add_action( 'rest_api_init', 'mzmp_register_photo_route' );
function mzmp_register_photo_route() {
	register_rest_route(
		'mzmp/v1',
		'/prijava/(?P<id>\d+)/fotografija',
		array(
			'methods'             => 'POST',
			'callback'            => 'mzmp_rest_add_photo',
			'permission_callback' => '__return_true',
		)
	);
}

function mzmp_rest_add_photo( WP_REST_Request $req ) {
	$id   = (int) $req['id'];
	$post = get_post( $id );
	if ( ! $post || MZMP_CPT !== $post->post_type || 'publish' !== $post->post_status ) {
		return mzmp_err( 'mzmp_nema', __( 'Prijava ne postoji.', 'mz-mapa-problema' ), 404 );
	}
	$lim_key = 'mzmp_fl_' . md5( mzmp_client_ip_key() );
	$n       = (int) get_transient( $lim_key );
	if ( $n >= MZMP_FOTO_NA_SAT ) {
		return mzmp_err( 'mzmp_limit', __( 'Poslali ste previše fotografija u kratkom roku. Pokušajte ponovo za sat vremena.', 'mz-mapa-problema' ), 429 );
	}
	if ( empty( $req->get_param( 'saglasnost' ) ) ) {
		return mzmp_err( 'mzmp_saglasnost', __( 'Potrebna je saglasnost za objavu fotografije.', 'mz-mapa-problema' ) );
	}
	if ( count( mzmp_foto_ids( $id, '_mzmp_foto_dodata' ) ) + count( mzmp_foto_ids( $id, '_mzmp_foto_ceka' ) ) >= MZMP_MAX_DODATIH ) {
		return mzmp_err( 'mzmp_puno', __( 'Ova prijava već ima dovoljno fotografija. Hvala!', 'mz-mapa-problema' ), 409 );
	}

	$files = $req->get_file_params();
	if ( ! isset( $files['foto'] ) || ! is_string( $files['foto']['tmp_name'] ) || UPLOAD_ERR_NO_FILE === (int) $files['foto']['error'] ) {
		return mzmp_err( 'mzmp_foto', __( 'Izaberite fotografiju.', 'mz-mapa-problema' ) );
	}
	$err = mzmp_validate_photo( $files['foto'] );
	if ( $err ) {
		return mzmp_err( 'mzmp_foto', $err );
	}

	set_transient( $lim_key, $n + 1, HOUR_IN_SECONDS );
	// Do provere je „private”, da se ne može otvoriti ni kao stranica priloga.
	$att = mzmp_store_photo( $files['foto'], $id, array( 'post_status' => 'private' ) );
	if ( ! $att ) {
		return mzmp_err( 'mzmp_greska', __( 'Fotografija nije sačuvana. Pokušajte sa drugom slikom.', 'mz-mapa-problema' ), 500 );
	}
	add_post_meta( $id, '_mzmp_foto_ceka', $att );
	mzmp_notify_admins_photo( $id );

	return rest_ensure_response(
		array(
			'ok'     => true,
			'poruka' => __( 'Hvala! Fotografija će se pojaviti ovde kada je administrator proveri.', 'mz-mapa-problema' ),
		)
	);
}

/* -------------------------------------------------------------------------
 * Provera u administraciji
 * ---------------------------------------------------------------------- */

function mzmp_photo_action_url( $foto, $radnja ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=mzmp_foto&radnja=' . $radnja . '&foto=' . (int) $foto ), 'mzmp_foto_' . (int) $foto );
}

function mzmp_photos_page_url() {
	return admin_url( 'edit.php?post_type=' . MZMP_CPT . '&page=mzmp-fotografije' );
}

add_action( 'admin_menu', 'mzmp_photos_menu' );
function mzmp_photos_menu() {
	$n = count( mzmp_pending_photos() );
	add_submenu_page(
		'edit.php?post_type=' . MZMP_CPT,
		__( 'Nove fotografije', 'mz-mapa-problema' ),
		__( 'Nove fotografije', 'mz-mapa-problema' ) . ( $n ? ' <span class="awaiting-mod"><span class="pending-count">' . $n . '</span></span>' : '' ),
		'publish_mzmp_prijave',
		'mzmp-fotografije',
		'mzmp_photos_page',
		2
	);
}

/** Jedna fotografija sa dugmadima „Objavi” (ako čeka proveru) i „Obriši”. */
function mzmp_photo_card( $foto, $ceka ) {
	?>
	<div class="mzmp-foto-kartica<?php echo $ceka ? ' ceka' : ''; ?>">
		<a href="<?php echo esc_url( wp_get_attachment_url( $foto ) ); ?>" target="_blank" rel="noopener"><?php echo wp_get_attachment_image( $foto, 'medium' ); ?></a>
		<span><?php echo esc_html( sprintf( /* translators: %s: datum */ __( 'Poslata %s', 'mz-mapa-problema' ), get_the_date( 'j. n. Y. H:i', $foto ) ) ); ?></span>
		<span class="mzmp-foto-kartica__akcije">
			<?php if ( $ceka ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( mzmp_photo_action_url( $foto, 'objavi' ) ); ?>"><?php esc_html_e( 'Objavi', 'mz-mapa-problema' ); ?></a>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( mzmp_photo_action_url( $foto, 'obrisi' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Trajno obrisati ovu fotografiju?', 'mz-mapa-problema' ) ); ?>')"><?php esc_html_e( 'Obriši', 'mz-mapa-problema' ); ?></a>
		</span>
	</div>
	<?php
}

function mzmp_photos_page() {
	$grupe = array();
	foreach ( mzmp_pending_photos() as $r ) {
		$grupe[ $r['prijava'] ][] = $r['foto'];
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Nove fotografije', 'mz-mapa-problema' ); ?></h1>
		<p><?php esc_html_e( 'Fotografije koje su građani dodali na postojeće prijave. Na mapi se vide tek kada ih objavite. Nemojte objavljivati one na kojima se vide lica ili tablice.', 'mz-mapa-problema' ); ?></p>
		<?php if ( ! $grupe ) : ?>
			<p><strong><?php esc_html_e( 'Nema fotografija koje čekaju proveru.', 'mz-mapa-problema' ); ?></strong></p>
		<?php endif; ?>
		<?php foreach ( $grupe as $prijava => $fotke ) : ?>
			<?php
			$glavna = (int) get_post_meta( $prijava, '_mzmp_foto', true );
			$term   = mzmp_get_post_type_term( $prijava );
			?>
			<div class="mzmp-foto-prijava">
				<h2><a href="<?php echo esc_url( get_edit_post_link( $prijava ) ); ?>"><?php echo esc_html( get_post_meta( $prijava, '_mzmp_adresa', true ) ); ?></a></h2>
				<p><strong><?php echo esc_html( $term ? $term->name : '—' ); ?></strong> · <?php echo esc_html( wp_trim_words( get_post_field( 'post_content', $prijava ), 40 ) ); ?></p>
				<div class="mzmp-foto-red">
					<?php if ( $glavna ) : ?>
						<div class="mzmp-foto-kartica">
							<?php echo wp_get_attachment_image( $glavna, 'medium' ); ?>
							<span><?php esc_html_e( 'Fotografija iz prijave, za poređenje', 'mz-mapa-problema' ); ?></span>
						</div>
					<?php endif; ?>
					<?php
					foreach ( $fotke as $foto ) {
						mzmp_photo_card( $foto, true );
					}
					?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

add_action( 'add_meta_boxes_' . MZMP_CPT, 'mzmp_photos_meta_box' );
function mzmp_photos_meta_box( $post ) {
	if ( mzmp_foto_ids( $post->ID, '_mzmp_foto_ceka' ) || mzmp_foto_ids( $post->ID, '_mzmp_foto_dodata' ) ) {
		add_meta_box( 'mzmp_dodate', __( 'Fotografije koje su dodali građani', 'mz-mapa-problema' ), 'mzmp_box_photos', MZMP_CPT, 'normal', 'high' );
	}
}

function mzmp_box_photos( $post ) {
	$grupe = array(
		array( mzmp_foto_ids( $post->ID, '_mzmp_foto_ceka' ), __( 'Čekaju proveru', 'mz-mapa-problema' ), true ),
		array( mzmp_foto_ids( $post->ID, '_mzmp_foto_dodata' ), __( 'Na mapi', 'mz-mapa-problema' ), false ),
	);
	echo '<p class="description">' . esc_html__( 'Ako ste menjali prijavu, prvo je sačuvajte: ova dugmad odmah osvežavaju stranicu.', 'mz-mapa-problema' ) . '</p>';
	foreach ( $grupe as $g ) {
		if ( ! $g[0] ) {
			continue;
		}
		echo '<p><strong>' . esc_html( $g[1] ) . '</strong></p><div class="mzmp-foto-red">';
		foreach ( $g[0] as $foto ) {
			mzmp_photo_card( $foto, $g[2] );
		}
		echo '</div>';
	}
}

add_action( 'admin_post_mzmp_foto', 'mzmp_handle_photo' );
function mzmp_handle_photo() {
	$foto = isset( $_GET['foto'] ) ? (int) $_GET['foto'] : 0;
	check_admin_referer( 'mzmp_foto_' . $foto );
	$radnja  = isset( $_GET['radnja'] ) ? sanitize_key( $_GET['radnja'] ) : '';
	$prijava = (int) wp_get_post_parent_id( $foto );
	if ( ! current_user_can( 'publish_mzmp_prijave' ) || ( $prijava && ! current_user_can( 'edit_post', $prijava ) ) ) {
		wp_die( esc_html__( 'Nemate dozvolu.', 'mz-mapa-problema' ) );
	}
	$ceka   = $prijava && in_array( $foto, mzmp_foto_ids( $prijava, '_mzmp_foto_ceka' ), true );
	$dodata = $prijava && in_array( $foto, mzmp_foto_ids( $prijava, '_mzmp_foto_dodata' ), true );
	$msg    = 'foto_nema'; // npr. drugi moderator ju je već obradio

	if ( 'objavi' === $radnja && $ceka && delete_post_meta( $prijava, '_mzmp_foto_ceka', $foto ) ) {
		wp_update_post( array( 'ID' => $foto, 'post_status' => 'inherit' ) );
		add_post_meta( $prijava, '_mzmp_foto_dodata', $foto );
		$msg = 'foto_objavljena';
	} elseif ( 'obrisi' === $radnja && ( $ceka || $dodata ) ) {
		wp_delete_attachment( $foto, true );
		$msg = 'foto_obrisana';
	}
	$nazad = wp_get_referer() ? wp_get_referer() : mzmp_photos_page_url();
	wp_safe_redirect( add_query_arg( 'mzmp_msg', $msg, $nazad ) );
	exit;
}
