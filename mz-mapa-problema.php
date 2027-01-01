<?php
/**
 * Plugin Name:       Vidim problem! — mapa problema
 * Plugin URI:        https://github.com/gajandanijel/vidim-problem
 * Description:       Interaktivna mapa gradskih problema u Pančevu: građani prijavljuju i potvrđuju probleme, administratori proveravaju i objavljuju, a statistika pomaže u izboru tema za javne kampanje.
 * Version:           1.10.0
 * Author:            Zbor MZ Centar Pančevo
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       mz-mapa-problema
 *
 * Shortcode-ovi:
 *   [mz_mapa]     – mapa sa odobrenim prijavama (atributi: visina="650px" lista="da" forma_link="/prijava/")
 *   [mz_prijava]  – javna forma za prijavu problema
 */

defined( 'ABSPATH' ) || exit;

define( 'MZMP_VERSION', '1.10.0' );
define( 'MZMP_FILE', __FILE__ );
define( 'MZMP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MZMP_URL', plugin_dir_url( __FILE__ ) );
define( 'MZMP_CPT', 'mzmp_prijava' );
define( 'MZMP_TAX', 'mzmp_tip' );

require_once MZMP_DIR . 'includes/settings.php';
require_once MZMP_DIR . 'includes/data.php';
require_once MZMP_DIR . 'includes/notifications.php';
require_once MZMP_DIR . 'includes/rest.php';
require_once MZMP_DIR . 'includes/fotografije.php';
require_once MZMP_DIR . 'includes/sistem48.php';
require_once MZMP_DIR . 'includes/frontend.php';
require_once MZMP_DIR . 'includes/admin.php';
require_once MZMP_DIR . 'includes/stats.php';

register_activation_hook( __FILE__, 'mzmp_activate' );

function mzmp_activate() {
	mzmp_install_roles();
	mzmp_register_types();
	mzmp_insert_default_types();
	if ( false === get_option( 'mzmp_settings' ) ) {
		add_option( 'mzmp_settings', mzmp_defaults() );
	}
	flush_rewrite_rules();
}
