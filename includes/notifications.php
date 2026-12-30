<?php
/**
 * Mejl obaveštenja: administratorima o novoj prijavi, građaninu kada je prijava objavljena.
 */

defined( 'ABSPATH' ) || exit;

function mzmp_admin_recipients() {
	$to = array_filter( array_map( 'trim', explode( ',', (string) mzmp_opt( 'notify_email' ) ) ) );
	if ( (int) mzmp_opt( 'notify_mods' ) ) {
		foreach ( get_users( array( 'role' => 'mzmp_moderator', 'fields' => array( 'user_email' ) ) ) as $u ) {
			$to[] = $u->user_email;
		}
	}
	return array_unique( array_map( 'strtolower', $to ) );
}

/** Građanin je dodao fotografiju na postojeću prijavu. */
function mzmp_notify_admins_photo( $post_id ) {
	$to = mzmp_admin_recipients();
	if ( empty( $to ) ) {
		return;
	}
	$adresa  = get_post_meta( $post_id, '_mzmp_adresa', true );
	$subject = sprintf( '[%s] Nova fotografija: %s', mzmp_opt( 'naziv' ), $adresa );
	$body    = "Neko je dodao fotografiju na postojeću prijavu. Na mapi će se videti tek kada je objavite.\n\n";
	$body   .= 'Prijava: ' . $adresa . "\n\n";
	$body   .= "Pregledajte fotografiju:\n" . mzmp_photos_page_url() . "\n";

	wp_mail( $to, $subject, $body );
}

function mzmp_notify_admins_new( $post_id ) {
	$to = mzmp_admin_recipients();
	if ( empty( $to ) ) {
		return;
	}
	$term   = mzmp_get_post_type_term( $post_id );
	$adresa = get_post_meta( $post_id, '_mzmp_adresa', true );
	$post   = get_post( $post_id );

	$subject = sprintf( '[%s] Nova prijava: %s', mzmp_opt( 'naziv' ), $term ? $term->name : 'problem' );
	$body    = "Stigla je nova prijava i čeka proveru.\n\n";
	$body   .= 'Tip: ' . ( $term ? $term->name : '—' ) . "\n";
	$body   .= 'Adresa: ' . $adresa . "\n\n";
	$body   .= "Opis:\n" . $post->post_content . "\n\n";
	$body   .= "Pregledajte i odobrite prijavu:\n" . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . "\n";

	wp_mail( $to, $subject, $body );
}

function mzmp_notify_reporter( $post_id ) {
	if ( '1' !== (string) get_post_meta( $post_id, '_mzmp_obavesti', true ) ) {
		return;
	}
	$email = get_post_meta( $post_id, '_mzmp_kontakt', true );
	if ( ! is_email( $email ) ) {
		return;
	}
	$adresa = get_post_meta( $post_id, '_mzmp_adresa', true );
	$site   = mzmp_opt( 'naziv' );
	$map    = mzmp_opt( 'map_page_url' );
	$link   = $map ? trailingslashit( $map ) . '#prijava-' . $post_id : '';

	$subject = sprintf( '[%s] Vaša prijava je objavljena na mapi', $site );
	$body    = "Poštovani,\n\nhvala vam na prijavi problema na adresi {$adresa}. Proverili smo je i objavili na mapi.";
	if ( $link ) {
		$body .= "\n\nPogledajte na mapi: " . $link;
	}
	$body .= "\n\n— " . $site;

	wp_mail( $email, $subject, $body );
}

add_action( 'transition_post_status', 'mzmp_on_status_change', 10, 3 );
function mzmp_on_status_change( $new, $old, $post ) {
	if ( MZMP_CPT !== $post->post_type ) {
		return;
	}
	if ( 'publish' === $new && 'publish' !== $old && 'pending' === $old ) {
		mzmp_notify_reporter( $post->ID );
	}
}
