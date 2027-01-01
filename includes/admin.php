<?php
/**
 * Administratorski deo: lista prijava, provera i odobravanje, boje tipova.
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Broj prijava na čekanju u meniju
 * ---------------------------------------------------------------------- */
add_action( 'admin_menu', 'mzmp_pending_submenu' );
function mzmp_pending_submenu() {
	$count = (int) wp_count_posts( MZMP_CPT )->pending;
	add_submenu_page(
		'edit.php?post_type=' . MZMP_CPT,
		__( 'Čeka proveru', 'mz-mapa-problema' ),
		__( 'Čeka proveru', 'mz-mapa-problema' ) . ( $count ? ' <span class="awaiting-mod"><span class="pending-count">' . $count . '</span></span>' : '' ),
		'edit_mzmp_prijave',
		'edit.php?post_type=' . MZMP_CPT . '&post_status=pending',
		'',
		1
	);
}

add_action( 'admin_menu', 'mzmp_menu_bubble', 99 );
function mzmp_menu_bubble() {
	global $menu;
	$count = (int) wp_count_posts( MZMP_CPT )->pending + count( mzmp_pending_photos() );
	if ( ! $count || ! is_array( $menu ) ) {
		return;
	}
	foreach ( $menu as $i => $item ) {
		if ( isset( $item[2] ) && 'edit.php?post_type=' . MZMP_CPT === $item[2] ) {
			$menu[ $i ][0] .= ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . $count . '</span></span>';
			break;
		}
	}
}

/* -------------------------------------------------------------------------
 * Lista prijava
 * ---------------------------------------------------------------------- */
add_filter( 'manage_' . MZMP_CPT . '_posts_columns', 'mzmp_columns' );
function mzmp_columns( $cols ) {
	return array(
		'cb'           => $cols['cb'],
		'mzmp_foto'    => '',
		'title'        => __( 'Prijava', 'mz-mapa-problema' ),
		'mzmp_tip'     => __( 'Tip', 'mz-mapa-problema' ),
		'mzmp_adresa'  => __( 'Adresa', 'mz-mapa-problema' ),
		'mzmp_stanje'  => __( 'Stanje', 'mz-mapa-problema' ),
		'mzmp_potvrde' => __( 'Potvrde', 'mz-mapa-problema' ),
		'date'         => __( 'Datum', 'mz-mapa-problema' ),
	);
}

add_action( 'manage_' . MZMP_CPT . '_posts_custom_column', 'mzmp_column_content', 10, 2 );
function mzmp_column_content( $col, $post_id ) {
	switch ( $col ) {
		case 'mzmp_foto':
			$foto = (int) get_post_meta( $post_id, '_mzmp_foto', true );
			if ( $foto ) {
				echo wp_get_attachment_image( $foto, array( 60, 60 ), false, array( 'class' => 'mzmp-thumb' ) );
			}
			break;
		case 'mzmp_tip':
			$term = mzmp_get_post_type_term( $post_id );
			if ( $term ) {
				printf(
					'<span class="mzmp-tip-oznaka"><span class="mzmp-tacka" style="background:%s"></span>%s</span>',
					esc_attr( mzmp_type_color( $term->term_id ) ),
					esc_html( $term->name )
				);
			}
			break;
		case 'mzmp_potvrde':
			echo (int) get_post_meta( $post_id, '_mzmp_potvrde', true );
			break;
		case 'mzmp_adresa':
			echo esc_html( get_post_meta( $post_id, '_mzmp_adresa', true ) );
			break;
		case 'mzmp_stanje':
			$status = get_post_status( $post_id );
			if ( 'pending' === $status ) {
				echo '<span class="mzmp-znacka mzmp-znacka--ceka">' . esc_html__( 'Čeka proveru', 'mz-mapa-problema' ) . '</span>';
			} elseif ( 'publish' === $status ) {
				echo '<span class="mzmp-znacka mzmp-znacka--aktivan">' . esc_html__( 'Na mapi', 'mz-mapa-problema' ) . '</span>';
			} else {
				echo esc_html( get_post_status_object( $status ) ? get_post_status_object( $status )->label : $status );
			}
			if ( mzmp_s48_sent( $post_id ) ) {
				echo '<br><small>' . esc_html( mzmp_s48_sent( $post_id ) ) . '</small>';
			}
			if ( mzmp_foto_ids( $post_id, '_mzmp_foto_ceka' ) ) {
				echo '<br><a class="mzmp-znacka mzmp-znacka--ceka" href="' . esc_url( mzmp_photos_page_url() ) . '">' . esc_html__( 'Nova fotografija', 'mz-mapa-problema' ) . '</a>';
			}
			break;
	}
}

/* Sortiranje po broju potvrda. */
add_filter( 'manage_edit-' . MZMP_CPT . '_sortable_columns', 'mzmp_sortable_columns' );
function mzmp_sortable_columns( $cols ) {
	$cols['mzmp_potvrde'] = 'mzmp_potvrde';
	return $cols;
}

/* Filter po tipu. */
add_action( 'restrict_manage_posts', 'mzmp_type_filter' );
function mzmp_type_filter( $post_type ) {
	if ( MZMP_CPT !== $post_type ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$current = isset( $_GET['mzmp_tip'] ) ? (int) $_GET['mzmp_tip'] : 0;
	echo '<select name="mzmp_tip"><option value="0">' . esc_html__( 'Svi tipovi', 'mz-mapa-problema' ) . '</option>';
	foreach ( mzmp_get_types() as $t ) {
		printf( '<option value="%d" %s>%s</option>', (int) $t['id'], selected( $current, $t['id'], false ), esc_html( $t['naziv'] ) );
	}
	echo '</select>';
}

add_action( 'pre_get_posts', 'mzmp_apply_type_filter' );
function mzmp_apply_type_filter( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || MZMP_CPT !== $q->get( 'post_type' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tip = isset( $_GET['mzmp_tip'] ) ? (int) $_GET['mzmp_tip'] : 0;
	if ( $tip ) {
		$q->set( 'tax_query', array( array( 'taxonomy' => MZMP_TAX, 'terms' => $tip ) ) );
	}
	if ( 'mzmp_potvrde' === $q->get( 'orderby' ) ) {
		$q->set(
			'meta_query',
			array(
				'relation' => 'OR',
				'p'        => array( 'key' => '_mzmp_potvrde', 'type' => 'NUMERIC' ),
				'bez'      => array( 'key' => '_mzmp_potvrde', 'compare' => 'NOT EXISTS' ),
			)
		);
		$q->set( 'orderby', array( 'p' => $q->get( 'order' ) ? $q->get( 'order' ) : 'DESC', 'date' => 'DESC' ) );
	}
}

/* Brza akcija u redu: Odobri. */
add_filter( 'post_row_actions', 'mzmp_row_actions', 10, 2 );
function mzmp_row_actions( $actions, $post ) {
	if ( MZMP_CPT !== $post->post_type || ! current_user_can( 'publish_mzmp_prijave' ) ) {
		return $actions;
	}
	unset( $actions['inline hide-if-no-js'] );
	$base = admin_url( 'admin-post.php?post=' . $post->ID );
	if ( 'pending' === $post->post_status ) {
		$actions = array(
			'mzmp_odobri' => sprintf( '<a href="%s" style="font-weight:600">%s</a>', esc_url( wp_nonce_url( $base . '&action=mzmp_odobri', 'mzmp_odobri_' . $post->ID ) ), esc_html__( 'Odobri i objavi', 'mz-mapa-problema' ) ),
		) + $actions;
	}
	if ( isset( $actions['trash'] ) && 'pending' === $post->post_status ) {
		$actions['trash'] = str_replace( '>' . __( 'Trash' ) . '<', '>' . esc_html__( 'Odbij', 'mz-mapa-problema' ) . '<', $actions['trash'] );
	}
	return $actions;
}

add_action( 'admin_post_mzmp_odobri', 'mzmp_handle_approve' );
function mzmp_handle_approve() {
	$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
	check_admin_referer( 'mzmp_odobri_' . $id );
	if ( ! $id || MZMP_CPT !== get_post_type( $id ) || ! current_user_can( 'publish_post', $id ) ) {
		wp_die( esc_html__( 'Nemate dozvolu.', 'mz-mapa-problema' ) );
	}
	wp_publish_post( $id );
	wp_safe_redirect( add_query_arg( 'mzmp_msg', 'odobreno', wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . MZMP_CPT ) ) );
	exit;
}

add_action( 'admin_notices', 'mzmp_admin_notices' );
function mzmp_admin_notices() {
	$screen = get_current_screen();
	if ( ! $screen || MZMP_CPT !== $screen->post_type ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$msg  = isset( $_GET['mzmp_msg'] ) ? sanitize_key( $_GET['mzmp_msg'] ) : '';
	$msgs = array(
		'odobreno'        => __( 'Prijava je odobrena i prikazuje se na mapi.', 'mz-mapa-problema' ),
		'foto_objavljena' => __( 'Fotografija je objavljena i prikazuje se na mapi.', 'mz-mapa-problema' ),
		'foto_obrisana'   => __( 'Fotografija je obrisana.', 'mz-mapa-problema' ),
		'foto_nema'       => __( 'Fotografija je u međuvremenu već obrađena.', 'mz-mapa-problema' ),
	);
	if ( isset( $msgs[ $msg ] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $msg ] ) . '</p></div>';
	}

	if ( 'post' === $screen->base ) {
		global $post;
		if ( $post && 'pending' === $post->post_status ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Ova prijava čeka proveru.', 'mz-mapa-problema' ) . '</strong> ' .
				esc_html__( 'Proverite lokaciju, tip i opis (po potrebi ih ispravite), pa kliknite „Objavi” da se prikaže na mapi. Neprikladnu prijavu pomerite u otpad.', 'mz-mapa-problema' ) . '</p></div>';
		}
	}
}

/* -------------------------------------------------------------------------
 * Ekran za proveru prijave
 * ---------------------------------------------------------------------- */
add_action( 'add_meta_boxes_' . MZMP_CPT, 'mzmp_meta_boxes' );
function mzmp_meta_boxes() {
	remove_meta_box( 'slugdiv', MZMP_CPT, 'normal' );
	add_meta_box( 'mzmp_detalji', __( 'Prijava', 'mz-mapa-problema' ), 'mzmp_box_details', MZMP_CPT, 'normal', 'high' );
	add_meta_box( 'mzmp_lokacija', __( 'Lokacija', 'mz-mapa-problema' ), 'mzmp_box_location', MZMP_CPT, 'normal', 'high' );
	add_meta_box( 'mzmp_slicne', __( 'Slične prijave u blizini', 'mz-mapa-problema' ), 'mzmp_box_nearby', MZMP_CPT, 'side', 'high' );
	add_meta_box( 'mzmp_podnosilac', __( 'Podnosilac (privatno)', 'mz-mapa-problema' ), 'mzmp_box_reporter', MZMP_CPT, 'side', 'default' );
}

function mzmp_box_details( $post ) {
	wp_nonce_field( 'mzmp_save', 'mzmp_nonce' );
	$term = mzmp_get_post_type_term( $post->ID );
	$cur  = $term ? (int) $term->term_id : 0;
	$foto = (int) get_post_meta( $post->ID, '_mzmp_foto', true );
	?>
	<p>
		<label for="mzmp_tip"><strong><?php esc_html_e( 'Tip problema', 'mz-mapa-problema' ); ?></strong></label><br>
		<select name="mzmp_tip" id="mzmp_tip">
			<option value="0">—</option>
			<?php foreach ( mzmp_get_types() as $t ) : ?>
				<option value="<?php echo (int) $t['id']; ?>" <?php selected( $cur, $t['id'] ); ?>><?php echo esc_html( $t['naziv'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<?php if ( mzmp_s48_sent( $post->ID ) ) : ?>
		<p><strong><?php echo esc_html( mzmp_s48_sent( $post->ID ) ); ?></strong></p>
	<?php endif; ?>
	<?php $potvrde = (int) get_post_meta( $post->ID, '_mzmp_potvrde', true ); ?>
	<?php if ( 'publish' === $post->post_status ) : ?>
		<p><strong><?php esc_html_e( 'Potvrde građana:', 'mz-mapa-problema' ); ?></strong> <?php echo (int) $potvrde; ?>
		<span class="description">— <?php esc_html_e( 'koliko je još ljudi kliknulo „I ja vidim ovaj problem”.', 'mz-mapa-problema' ); ?></span></p>
	<?php endif; ?>
	<p>
		<label for="mzmp_opis"><strong><?php esc_html_e( 'Opis (javno)', 'mz-mapa-problema' ); ?></strong></label>
		<textarea name="mzmp_opis" id="mzmp_opis" rows="6" class="large-text"><?php echo esc_textarea( $post->post_content ); ?></textarea>
	</p>
	<p>
		<label for="mzmp_napomena"><strong><?php esc_html_e( 'Napomena (javno)', 'mz-mapa-problema' ); ?></strong></label>
		<textarea name="mzmp_napomena" id="mzmp_napomena" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'npr. Prijavljeno JKP „Higijena” 12. 12. — bez odgovora.', 'mz-mapa-problema' ); ?>"><?php echo esc_textarea( get_post_meta( $post->ID, '_mzmp_napomena', true ) ); ?></textarea>
		<span class="description"><?php esc_html_e( 'Npr. kojoj instituciji je problem prosleđen i kada.', 'mz-mapa-problema' ); ?></span>
	</p>
	<div>
		<strong><?php esc_html_e( 'Fotografija (javno)', 'mz-mapa-problema' ); ?></strong>
		<?php if ( $foto ) : ?>
			<p><a href="<?php echo esc_url( wp_get_attachment_url( $foto ) ); ?>" target="_blank" rel="noopener"><?php echo wp_get_attachment_image( $foto, 'medium', false, array( 'class' => 'mzmp-admin-foto' ) ); ?></a></p>
			<label><input type="checkbox" name="mzmp_ukloni_foto" value="1"> <?php esc_html_e( 'Ukloni fotografiju (npr. ako se vide lica ili tablice)', 'mz-mapa-problema' ); ?></label>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Nema fotografije.', 'mz-mapa-problema' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

function mzmp_box_location( $post ) {
	$lat    = get_post_meta( $post->ID, '_mzmp_lat', true );
	$lng    = get_post_meta( $post->ID, '_mzmp_lng', true );
	$adresa = get_post_meta( $post->ID, '_mzmp_adresa', true );
	?>
	<p>
		<label for="mzmp_adresa"><strong><?php esc_html_e( 'Adresa (javno)', 'mz-mapa-problema' ); ?></strong></label>
		<span class="mzmp-admin-red">
			<input type="text" name="mzmp_adresa" id="mzmp_adresa" class="large-text" value="<?php echo esc_attr( $adresa ); ?>">
			<button type="button" class="button mzmp-admin-trazi"><?php esc_html_e( 'Pronađi', 'mz-mapa-problema' ); ?></button>
		</span>
	</p>
	<div class="mzmp-rezultati" hidden></div>
	<div class="mzmp-admin-karta"></div>
	<p class="description"><?php esc_html_e( 'Prevucite oznaku ili kliknite na mapu da ispravite lokaciju.', 'mz-mapa-problema' ); ?></p>
	<p>
		<label><?php esc_html_e( 'Širina', 'mz-mapa-problema' ); ?> <input type="text" name="mzmp_lat" value="<?php echo esc_attr( $lat ); ?>" size="12"></label>
		<label><?php esc_html_e( 'Dužina', 'mz-mapa-problema' ); ?> <input type="text" name="mzmp_lng" value="<?php echo esc_attr( $lng ); ?>" size="12"></label>
	</p>
	<?php
}

/**
 * Prijave istog tipa u krugu od 100 m — da se lako prepozna duplikat.
 */
function mzmp_box_nearby( $post ) {
	$lat  = (float) get_post_meta( $post->ID, '_mzmp_lat', true );
	$lng  = (float) get_post_meta( $post->ID, '_mzmp_lng', true );
	$term = mzmp_get_post_type_term( $post->ID );
	if ( ! $lat || ! $lng || ! $term ) {
		echo '<p class="description">' . esc_html__( 'Prikazuje se kada prijava ima tip i lokaciju.', 'mz-mapa-problema' ) . '</p>';
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => MZMP_CPT,
			'post_status'    => array( 'publish', 'pending' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post__not_in'   => array( $post->ID ),
			'no_found_rows'  => true,
			'tax_query'      => array( array( 'taxonomy' => MZMP_TAX, 'terms' => (int) $term->term_id ) ),
		)
	);
	$near = array();
	foreach ( $ids as $id ) {
		$d = mzmp_distance_m( $lat, $lng, (float) get_post_meta( $id, '_mzmp_lat', true ), (float) get_post_meta( $id, '_mzmp_lng', true ) );
		if ( $d <= 100 ) {
			$near[] = array( 'id' => $id, 'd' => $d );
		}
	}
	usort(
		$near,
		function ( $a, $b ) {
			return $a['d'] <=> $b['d'];
		}
	);
	if ( ! $near ) {
		echo '<p class="description">' . esc_html__( 'Nema drugih prijava istog tipa u krugu od 100 m.', 'mz-mapa-problema' ) . '</p>';
		return;
	}
	echo '<p class="description">' . esc_html__( 'Isti tip, u krugu od 100 m. Ako je isti problem, ovu prijavu odbijte, a podatke (npr. fotografiju) po potrebi prenesite u postojeću.', 'mz-mapa-problema' ) . '</p><ul class="mzmp-slicne">';
	foreach ( array_slice( $near, 0, 8 ) as $n ) {
		$status = get_post_status( $n['id'] );
		printf(
			'<li><a href="%s"><strong>%s</strong></a><br><span>%s · %s · %s</span></li>', // phpcs:ignore
			esc_url( get_edit_post_link( $n['id'] ) ),
			esc_html( get_post_meta( $n['id'], '_mzmp_adresa', true ) ),
			esc_html( $n['d'] < 10 ? __( 'isto mesto', 'mz-mapa-problema' ) : sprintf( __( '%d m', 'mz-mapa-problema' ), round( $n['d'] ) ) ),
			esc_html( get_the_date( 'j. n. Y.', $n['id'] ) ),
			'pending' === $status
				? '<em>' . esc_html__( 'čeka proveru', 'mz-mapa-problema' ) . '</em>'
				: esc_html( sprintf( __( 'na mapi, %d potvrda', 'mz-mapa-problema' ), (int) get_post_meta( $n['id'], '_mzmp_potvrde', true ) ) )
		);
	}
	echo '</ul>';
}

function mzmp_box_reporter( $post ) {
	$ime      = get_post_meta( $post->ID, '_mzmp_ime', true );
	$kontakt  = get_post_meta( $post->ID, '_mzmp_kontakt', true );
	$obavesti = '1' === (string) get_post_meta( $post->ID, '_mzmp_obavesti', true );
	?>
	<p><label for="mzmp_ime"><?php esc_html_e( 'Ime', 'mz-mapa-problema' ); ?></label><br>
	<input type="text" class="widefat" name="mzmp_ime" id="mzmp_ime" value="<?php echo esc_attr( $ime ); ?>"></p>
	<p><label for="mzmp_kontakt"><?php esc_html_e( 'Mejl ili telefon', 'mz-mapa-problema' ); ?></label><br>
	<input type="text" class="widefat" name="mzmp_kontakt" id="mzmp_kontakt" value="<?php echo esc_attr( $kontakt ); ?>"></p>
	<p><label><input type="checkbox" name="mzmp_obavesti" value="1" <?php checked( $obavesti ); ?>> <?php esc_html_e( 'Želi obaveštenja mejlom', 'mz-mapa-problema' ); ?></label></p>
	<p class="description"><?php esc_html_e( 'Ovi podaci se nikada ne prikazuju javno.', 'mz-mapa-problema' ); ?></p>
	<?php
}

add_action( 'save_post_' . MZMP_CPT, 'mzmp_save_post', 10, 2 );
function mzmp_save_post( $post_id, $post ) {
	if ( ! isset( $_POST['mzmp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mzmp_nonce'] ) ), 'mzmp_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$p = wp_unslash( $_POST );

	$tip = isset( $p['mzmp_tip'] ) ? (int) $p['mzmp_tip'] : 0;
	wp_set_object_terms( $post_id, $tip ? array( $tip ) : array(), MZMP_TAX );

	if ( isset( $p['mzmp_adresa'] ) ) {
		update_post_meta( $post_id, '_mzmp_adresa', sanitize_text_field( $p['mzmp_adresa'] ) );
	}
	foreach ( array( 'lat', 'lng' ) as $k ) {
		if ( isset( $p[ 'mzmp_' . $k ] ) && is_numeric( $p[ 'mzmp_' . $k ] ) ) {
			update_post_meta( $post_id, '_mzmp_' . $k, round( (float) $p[ 'mzmp_' . $k ], 7 ) );
		}
	}
	update_post_meta( $post_id, '_mzmp_ime', isset( $p['mzmp_ime'] ) ? sanitize_text_field( $p['mzmp_ime'] ) : '' );
	update_post_meta( $post_id, '_mzmp_kontakt', isset( $p['mzmp_kontakt'] ) ? sanitize_text_field( $p['mzmp_kontakt'] ) : '' );
	update_post_meta( $post_id, '_mzmp_obavesti', empty( $p['mzmp_obavesti'] ) ? '0' : '1' );
	update_post_meta( $post_id, '_mzmp_napomena', isset( $p['mzmp_napomena'] ) ? sanitize_textarea_field( $p['mzmp_napomena'] ) : '' );

	if ( ! empty( $p['mzmp_ukloni_foto'] ) ) {
		$foto = (int) get_post_meta( $post_id, '_mzmp_foto', true );
		if ( $foto ) {
			wp_delete_attachment( $foto, true );
		}
		delete_post_meta( $post_id, '_mzmp_foto' );
	}

	// Opis se čuva kao čist tekst u post_content.
	if ( isset( $p['mzmp_opis'] ) ) {
		$opis = sanitize_textarea_field( $p['mzmp_opis'] );
		if ( $opis !== $post->post_content ) {
			remove_action( 'save_post_' . MZMP_CPT, 'mzmp_save_post', 10 );
			wp_update_post( array( 'ID' => $post_id, 'post_content' => $opis ) );
			add_action( 'save_post_' . MZMP_CPT, 'mzmp_save_post', 10, 2 );
		}
	}
}

/* -------------------------------------------------------------------------
 * Skripte i stil za admin
 * ---------------------------------------------------------------------- */
add_action( 'admin_enqueue_scripts', 'mzmp_admin_assets' );
function mzmp_admin_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	if ( MZMP_CPT === $screen->post_type || ( isset( $screen->taxonomy ) && MZMP_TAX === $screen->taxonomy ) || false !== strpos( $hook, 'mzmp-podesavanja' ) ) {
		wp_enqueue_style( 'mzmp-admin', MZMP_URL . 'assets/css/admin.css', array(), MZMP_VERSION );
	}
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && MZMP_CPT === $screen->post_type ) {
		wp_enqueue_style( 'mzmp-leaflet' );
		wp_enqueue_script( 'mzmp-admin', MZMP_URL . 'assets/js/admin.js', array( 'mzmp-geo' ), MZMP_VERSION, true );
	}
}

/* -------------------------------------------------------------------------
 * Boja za svaki tip problema
 * ---------------------------------------------------------------------- */
add_action( MZMP_TAX . '_add_form_fields', 'mzmp_term_add_fields' );
function mzmp_term_add_fields() {
	wp_nonce_field( 'mzmp_term', 'mzmp_term_nonce' );
	?>
	<div class="form-field">
		<label for="mzmp_boja"><?php esc_html_e( 'Boja na mapi', 'mz-mapa-problema' ); ?></label>
		<input type="color" name="mzmp_boja" id="mzmp_boja" value="#1971c2">
	</div>
	<?php
}

add_action( MZMP_TAX . '_edit_form_fields', 'mzmp_term_edit_fields' );
function mzmp_term_edit_fields( $term ) {
	wp_nonce_field( 'mzmp_term', 'mzmp_term_nonce' );
	?>
	<tr class="form-field">
		<th scope="row"><label for="mzmp_boja"><?php esc_html_e( 'Boja na mapi', 'mz-mapa-problema' ); ?></label></th>
		<td><input type="color" name="mzmp_boja" id="mzmp_boja" value="<?php echo esc_attr( mzmp_type_color( $term->term_id ) ); ?>"></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="mzmp_redosled"><?php esc_html_e( 'Redosled', 'mz-mapa-problema' ); ?></label></th>
		<td><input type="number" name="mzmp_redosled" id="mzmp_redosled" value="<?php echo esc_attr( (int) get_term_meta( $term->term_id, 'mzmp_redosled', true ) ); ?>" style="width:6em"></td>
	</tr>
	<?php
}

add_action( 'created_' . MZMP_TAX, 'mzmp_save_term' );
add_action( 'edited_' . MZMP_TAX, 'mzmp_save_term' );
function mzmp_save_term( $term_id ) {
	if ( ! isset( $_POST['mzmp_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mzmp_term_nonce'] ) ), 'mzmp_term' ) || ! current_user_can( 'manage_mzmp_tipovi' ) ) {
		return;
	}
	if ( isset( $_POST['mzmp_boja'] ) ) {
		$c = sanitize_hex_color( wp_unslash( $_POST['mzmp_boja'] ) );
		if ( $c ) {
			update_term_meta( $term_id, 'mzmp_boja', $c );
		}
	}
	if ( isset( $_POST['mzmp_redosled'] ) ) {
		update_term_meta( $term_id, 'mzmp_redosled', (int) $_POST['mzmp_redosled'] );
	}
}

add_filter( 'manage_edit-' . MZMP_TAX . '_columns', 'mzmp_term_columns' );
function mzmp_term_columns( $cols ) {
	$new = array();
	foreach ( $cols as $k => $v ) {
		if ( 'name' === $k ) {
			$new['mzmp_boja'] = '';
		}
		$new[ $k ] = $v;
	}
	unset( $new['description'], $new['slug'] );
	$new['posts'] = __( 'Prijava', 'mz-mapa-problema' );
	return $new;
}

add_filter( 'manage_' . MZMP_TAX . '_custom_column', 'mzmp_term_column', 10, 3 );
function mzmp_term_column( $out, $col, $term_id ) {
	if ( 'mzmp_boja' === $col ) {
		return '<span class="mzmp-tacka mzmp-tacka--velika" style="background:' . esc_attr( mzmp_type_color( $term_id ) ) . '"></span>';
	}
	return $out;
}
