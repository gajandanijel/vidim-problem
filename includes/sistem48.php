<?php
/**
 * Sistem 48: posle poslate prijave građanin jednim dugmetom istu prijavu šalje i gradu.
 *
 * Sistem 48 nema javni API, pa prijava ide na njegovu zvaničnu mejl adresu, sa fotografijom
 * u prilogu. Ime i kontakt šalju se samo ako ih građanin upiše u taj okvir.
 * Jednokratni ključ dobija samo onaj ko je prijavu upravo poslao; važi 24 sata.
 */

defined( 'ABSPATH' ) || exit;

/** Adresa iz podešavanja. Prazno je namerno: dugme se tada ne prikazuje. */
function mzmp_s48_email() {
	$saved = get_option( 'mzmp_settings', array() );
	$mail  = is_array( $saved ) && array_key_exists( 's48_email', $saved ) ? $saved['s48_email'] : mzmp_defaults()['s48_email'];
	return is_email( $mail ) ? $mail : '';
}

/** Ključ za slanje tek primljene prijave, ili prazan tekst ako je opcija isključena. */
function mzmp_s48_token( $post_id ) {
	if ( ! mzmp_s48_email() ) {
		return '';
	}
	$token = wp_generate_password( 32, false );
	set_transient( 'mzmp_s48_' . $post_id, wp_hash( $token ), DAY_IN_SECONDS );
	return $token;
}

add_action( 'rest_api_init', 'mzmp_register_s48_route' );
function mzmp_register_s48_route() {
	register_rest_route(
		'mzmp/v1',
		'/prijava/(?P<id>\d+)/sistem48',
		array(
			'methods'             => 'POST',
			'callback'            => 'mzmp_rest_s48',
			'permission_callback' => '__return_true', // proverava se jednokratni ključ
		)
	);
}

function mzmp_rest_s48( WP_REST_Request $req ) {
	$id    = (int) $req['id'];
	$post  = get_post( $id );
	$hash  = (string) get_transient( 'mzmp_s48_' . $id );
	$token = $req->get_param( 'kljuc' );
	if ( ! $post || MZMP_CPT !== $post->post_type || 'trash' === $post->post_status || ! mzmp_s48_email()
		|| '' === $hash || ! is_string( $token ) || ! hash_equals( $hash, wp_hash( $token ) ) ) {
		return mzmp_err( 'mzmp_s48_kljuc', __( 'Ova prijava više ne može da se pošalje odavde.', 'mz-mapa-problema' ), 403 );
	}
	$ime     = mb_substr( sanitize_text_field( (string) $req->get_param( 'ime' ) ), 0, 100 );
	$kontakt = mb_substr( sanitize_text_field( (string) $req->get_param( 'kontakt' ) ), 0, 150 );

	// Trag se upisuje pre slanja i jedinstven je, pa dvostruki klik ne šalje dva mejla.
	if ( ! add_post_meta( $id, '_mzmp_s48', time(), true ) ) {
		return mzmp_err( 'mzmp_s48_vec', __( 'Prijava je već poslata Sistemu 48.', 'mz-mapa-problema' ), 409 );
	}
	if ( ! mzmp_s48_send( $post, $ime, $kontakt ) ) {
		delete_post_meta( $id, '_mzmp_s48' );
		return mzmp_err( 'mzmp_s48_greska', __( 'Slanje nije uspelo. Pokušajte ponovo malo kasnije.', 'mz-mapa-problema' ), 502 );
	}
	delete_transient( 'mzmp_s48_' . $id );

	return rest_ensure_response(
		array(
			'ok'     => true,
			'poruka' => __( '✓ Prijava je poslata na mejl Sistema 48.', 'mz-mapa-problema' ),
		)
	);
}

function mzmp_s48_send( $post, $ime, $kontakt ) {
	$id     = $post->ID;
	$term   = mzmp_get_post_type_term( $id );
	$tip    = $term ? $term->name : 'Komunalni problem';
	$adresa = (string) get_post_meta( $id, '_mzmp_adresa', true );
	$lat    = (float) get_post_meta( $id, '_mzmp_lat', true );
	$lng    = (float) get_post_meta( $id, '_mzmp_lng', true );
	$tacka  = number_format( $lat, 6, '.', '' ) . ',' . number_format( $lng, 6, '.', '' );
	$file   = get_attached_file( (int) get_post_meta( $id, '_mzmp_foto', true ) );
	$prilog = $file && file_exists( $file ) ? array( $file ) : array();

	$body  = "Poštovani,\n\n";
	$body .= sprintf( "građanin/ka prijavljuje komunalni problem preko sajta „%s” (%s) i traži da prijavu evidentirate u Sistemu 48.\n\n", mzmp_opt( 'naziv' ), home_url( '/' ) );
	$body .= 'Vrsta problema: ' . $tip . "\n";
	$body .= 'Adresa: ' . $adresa . "\n";
	$body .= 'Mesto na mapi: https://www.google.com/maps/search/?api=1&query=' . $tacka . "\n\n";
	$body .= "Opis problema:\n" . wp_strip_all_tags( $post->post_content ) . "\n\n";
	$body .= 'Fotografija: ' . ( $prilog ? 'u prilogu' : 'nije priložena' ) . "\n\n";
	$body .= 'Ime podnosioca: ' . ( $ime ? $ime : 'nije navedeno' ) . "\n";
	$body .= 'Kontakt za odgovor: ' . ( $kontakt ? $kontakt : 'nije naveden' ) . "\n";

	$headers = is_email( $kontakt ) ? array( 'Reply-To: ' . $kontakt ) : array();
	$subject = wp_specialchars_decode( sprintf( 'Prijava komunalnog problema: %s, %s', $tip, $adresa ), ENT_QUOTES );

	return wp_mail( mzmp_s48_email(), $subject, $body, $headers, $prilog );
}

/** Tekst za administraciju: kada je prijava poslata, ili prazno. */
function mzmp_s48_sent( $post_id ) {
	$ts = (int) get_post_meta( $post_id, '_mzmp_s48', true );
	/* translators: %s: datum i vreme */
	return $ts ? sprintf( __( 'Poslato Sistemu 48 %s', 'mz-mapa-problema' ), wp_date( 'j. n. Y. H:i', $ts ) ) : '';
}
