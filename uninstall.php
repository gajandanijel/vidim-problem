<?php
/**
 * Brisanjem plugina uklanjaju se samo podešavanja.
 * Prijave i fotografije ostaju u bazi, da se ne izgube slučajno.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'mzmp_settings' );
