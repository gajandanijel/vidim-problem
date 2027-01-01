<?php
/**
 * Podešavanja plugina.
 */

defined( 'ABSPATH' ) || exit;

function mzmp_defaults() {
	return array(
		'naziv'          => 'Vidim problem!',
		'center_lat'     => 44.8708,
		'center_lng'     => 20.6403,
		'zoom'           => 15,
		// jug, zapad, sever, istok — opština Pančevo sa okolnim naseljima.
		'bbox'           => '44.70,20.50,45.10,20.95',
		'notify_email'   => get_option( 'admin_email' ),
		'notify_mods'    => 1,
		'map_page_url'   => '',
		'form_page_url'  => '',
		'privacy_url'    => '',
		'rules_url'      => '',
		'form_notice'    => 'Ovo nije hitna služba. Ako postoji neposredna opasnost po život ili zdravlje, pozovite 192 (policija), 193 (vatrogasci) ili 194 (hitna pomoć).',
		'max_photo_mb'   => 8,
		'rate_limit'     => 5,
		// Zvanična adresa Sistema 48 (pancevo.rs/usluge/sistem-48). Prazno: bez dugmeta.
		's48_email'      => 'sistem.48@pancevo.rs',
	);
}

function mzmp_opt( $key ) {
	$saved    = get_option( 'mzmp_settings', array() );
	$defaults = mzmp_defaults();
	if ( is_array( $saved ) && isset( $saved[ $key ] ) && '' !== $saved[ $key ] ) {
		return $saved[ $key ];
	}
	return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
}

/**
 * Granice prihvatljivih lokacija: [jug, zapad, sever, istok].
 */
/**
 * Napomena iznad forme. Za razliku od ostalih podešavanja, prazna vrednost znači „ne prikazuj”.
 */
function mzmp_form_notice() {
	$saved = get_option( 'mzmp_settings', array() );
	if ( is_array( $saved ) && array_key_exists( 'form_notice', $saved ) ) {
		return (string) $saved['form_notice'];
	}
	return mzmp_defaults()['form_notice'];
}

function mzmp_bbox() {
	$parts = array_map( 'floatval', array_map( 'trim', explode( ',', (string) mzmp_opt( 'bbox' ) ) ) );
	if ( 4 !== count( $parts ) || $parts[0] >= $parts[2] || $parts[1] >= $parts[3] ) {
		$parts = array_map( 'floatval', explode( ',', mzmp_defaults()['bbox'] ) );
	}
	return $parts;
}

function mzmp_in_bbox( $lat, $lng ) {
	list( $s, $w, $n, $e ) = mzmp_bbox();
	return $lat >= $s && $lat <= $n && $lng >= $w && $lng <= $e;
}

add_action( 'admin_init', 'mzmp_register_settings' );
function mzmp_register_settings() {
	register_setting(
		'mzmp_settings_group',
		'mzmp_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mzmp_sanitize_settings',
			'default'           => mzmp_defaults(),
		)
	);
}

function mzmp_sanitize_settings( $in ) {
	$d   = mzmp_defaults();
	$in  = is_array( $in ) ? $in : array();
	$out = array();

	$out['naziv']      = isset( $in['naziv'] ) && '' !== trim( $in['naziv'] ) ? sanitize_text_field( $in['naziv'] ) : $d['naziv'];
	$out['center_lat'] = isset( $in['center_lat'] ) ? max( -90, min( 90, (float) $in['center_lat'] ) ) : $d['center_lat'];
	$out['center_lng'] = isset( $in['center_lng'] ) ? max( -180, min( 180, (float) $in['center_lng'] ) ) : $d['center_lng'];
	$out['zoom']       = isset( $in['zoom'] ) ? max( 10, min( 19, (int) $in['zoom'] ) ) : $d['zoom'];

	$bbox = isset( $in['bbox'] ) ? preg_replace( '/[^0-9.,\-]/', '', $in['bbox'] ) : '';
	$out['bbox'] = 4 === count( explode( ',', $bbox ) ) ? $bbox : $d['bbox'];

	$out['notify_email']  = isset( $in['notify_email'] ) ? implode( ',', array_filter( array_map( 'sanitize_email', explode( ',', $in['notify_email'] ) ) ) ) : $d['notify_email'];
	$out['notify_mods']   = empty( $in['notify_mods'] ) ? 0 : 1;
	$out['map_page_url']  = isset( $in['map_page_url'] ) ? esc_url_raw( trim( $in['map_page_url'] ) ) : '';
	$out['form_page_url'] = isset( $in['form_page_url'] ) ? esc_url_raw( trim( $in['form_page_url'] ) ) : '';
	$out['privacy_url']   = isset( $in['privacy_url'] ) ? esc_url_raw( trim( $in['privacy_url'] ) ) : '';
	$out['rules_url']     = isset( $in['rules_url'] ) ? esc_url_raw( trim( $in['rules_url'] ) ) : '';
	// Prazna napomena je namerna (sakriva je), pa se čuva i prazna.
	$out['form_notice']   = isset( $in['form_notice'] ) ? sanitize_textarea_field( $in['form_notice'] ) : $d['form_notice'];
	$out['max_photo_mb']  = isset( $in['max_photo_mb'] ) ? max( 1, min( 20, (int) $in['max_photo_mb'] ) ) : $d['max_photo_mb'];
	$out['rate_limit']    = isset( $in['rate_limit'] ) ? max( 1, min( 100, (int) $in['rate_limit'] ) ) : $d['rate_limit'];

	// Prazna adresa je namerna (isključuje dugme), pa se čuva i prazna.
	$out['s48_email']     = isset( $in['s48_email'] ) ? sanitize_email( $in['s48_email'] ) : $d['s48_email'];

	return $out;
}

add_action( 'admin_menu', 'mzmp_settings_menu' );
function mzmp_settings_menu() {
	add_submenu_page(
		'edit.php?post_type=' . MZMP_CPT,
		__( 'Podešavanja mape', 'mz-mapa-problema' ),
		__( 'Podešavanja', 'mz-mapa-problema' ),
		'manage_options',
		'mzmp-podesavanja',
		'mzmp_render_settings_page'
	);
}

function mzmp_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$f = function ( $key ) {
		return esc_attr( (string) mzmp_opt( $key ) );
	};
	$name = function ( $key ) {
		return 'mzmp_settings[' . $key . ']';
	};
	?>
	<div class="wrap">
		<h1><?php echo esc_html( mzmp_opt( 'naziv' ) ); ?> — <?php esc_html_e( 'podešavanja', 'mz-mapa-problema' ); ?></h1>

		<div class="mzmp-help">
			<p><strong><?php esc_html_e( 'Kako se koristi:', 'mz-mapa-problema' ); ?></strong>
			<?php esc_html_e( 'Na stranicu mape dodajte shortcode', 'mz-mapa-problema' ); ?> <code>[mz_mapa]</code>,
			<?php esc_html_e( 'a na stranicu za prijavu', 'mz-mapa-problema' ); ?> <code>[mz_prijava]</code>.
			<?php esc_html_e( 'Mogu biti i na istoj stranici.', 'mz-mapa-problema' ); ?></p>
			<p><?php esc_html_e( 'Opcije mape:', 'mz-mapa-problema' ); ?> <code>[mz_mapa visina="70vh" lista="ne"]</code></p>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'mzmp_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Naziv projekta', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $name( 'naziv' ) ); ?>" value="<?php echo $f( 'naziv' ); ?>">
						<p class="description"><?php esc_html_e( 'Prikazuje se u meniju administracije i u mejlovima.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Centar mape', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="text" name="<?php echo esc_attr( $name( 'center_lat' ) ); ?>" value="<?php echo $f( 'center_lat' ); ?>" size="10"> ,
						<input type="text" name="<?php echo esc_attr( $name( 'center_lng' ) ); ?>" value="<?php echo $f( 'center_lng' ); ?>" size="10">
						<p class="description"><?php esc_html_e( 'Geografska širina i dužina. Podrazumevano: centar Pančeva.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Početni zum', 'mz-mapa-problema' ); ?></th>
					<td><input type="number" min="10" max="19" name="<?php echo esc_attr( $name( 'zoom' ) ); ?>" value="<?php echo $f( 'zoom' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Dozvoljena oblast', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $name( 'bbox' ) ); ?>" value="<?php echo $f( 'bbox' ); ?>">
						<p class="description"><?php esc_html_e( 'jug, zapad, sever, istok — prijave van ovog pravougaonika se odbijaju, a pretraga adresa se ograničava na njega.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Obaveštenja o novim prijavama', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $name( 'notify_email' ) ); ?>" value="<?php echo $f( 'notify_email' ); ?>">
						<p class="description"><?php esc_html_e( 'Jedna ili više adresa odvojenih zarezom.', 'mz-mapa-problema' ); ?></p>
						<input type="hidden" name="<?php echo esc_attr( $name( 'notify_mods' ) ); ?>" value="0">
						<p><label><input type="checkbox" name="<?php echo esc_attr( $name( 'notify_mods' ) ); ?>" value="1" <?php checked( (int) mzmp_opt( 'notify_mods' ), 1 ); ?>> <?php esc_html_e( 'Obaveštenja šalji i svim korisnicima sa ulogom „Moderator prijava”', 'mz-mapa-problema' ); ?></label></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Mejl Sistema 48', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="email" class="regular-text" name="<?php echo esc_attr( $name( 's48_email' ) ); ?>" value="<?php echo esc_attr( mzmp_s48_email() ); ?>">
						<p class="description"><?php esc_html_e( 'Ovde stižu prijave koje građani pošalju gradu dugmetom posle prijave. Ostavite prazno da se dugme ne prikazuje. Dok probate, upišite svoju adresu.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Adresa stranice sa mapom', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="url" class="regular-text" name="<?php echo esc_attr( $name( 'map_page_url' ) ); ?>" value="<?php echo $f( 'map_page_url' ); ?>" placeholder="https://mapa.example.rs/">
						<p class="description"><?php esc_html_e( 'Koristi se u mejlovima građanima kada im prijava bude objavljena.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Adresa stranice sa formom', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="url" class="regular-text" name="<?php echo esc_attr( $name( 'form_page_url' ) ); ?>" value="<?php echo $f( 'form_page_url' ); ?>">
						<p class="description"><?php esc_html_e( 'Kuda vodi dugme „Prijavi problem” iznad mape. Ako je forma na istoj stranici, ostavite prazno.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Politika privatnosti', 'mz-mapa-problema' ); ?></th>
					<td><input type="url" class="regular-text" name="<?php echo esc_attr( $name( 'privacy_url' ) ); ?>" value="<?php echo $f( 'privacy_url' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Pravila objave', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="url" class="regular-text" name="<?php echo esc_attr( $name( 'rules_url' ) ); ?>" value="<?php echo $f( 'rules_url' ); ?>">
						<p class="description"><?php esc_html_e( 'Linkovi ka politici privatnosti i pravilima objave prikazuju se u tekstu saglasnosti u formi.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Napomena iznad forme', 'mz-mapa-problema' ); ?></th>
					<td>
						<textarea class="large-text" rows="3" name="<?php echo esc_attr( $name( 'form_notice' ) ); ?>"><?php echo esc_textarea( mzmp_form_notice() ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Istaknuto upozorenje na vrhu forme. Ostavite prazno da se ne prikazuje.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Najveća fotografija (MB)', 'mz-mapa-problema' ); ?></th>
					<td><input type="number" min="1" max="20" name="<?php echo esc_attr( $name( 'max_photo_mb' ) ); ?>" value="<?php echo $f( 'max_photo_mb' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Najviše prijava po satu', 'mz-mapa-problema' ); ?></th>
					<td>
						<input type="number" min="1" max="100" name="<?php echo esc_attr( $name( 'rate_limit' ) ); ?>" value="<?php echo $f( 'rate_limit' ); ?>">
						<p class="description"><?php esc_html_e( 'Sa jedne IP adrese — zaštita od spama.', 'mz-mapa-problema' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Sačuvaj podešavanja', 'mz-mapa-problema' ) ); ?>
		</form>
	</div>
	<?php
}
