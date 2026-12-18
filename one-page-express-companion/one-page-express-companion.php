<?php
/*
 *  Plugin Name: One Page Express Companion
 *  Author: Horea Radu
 *  Description: The One Page Express Companion plugin adds drag and drop page builder functionality to the One Page Express theme.
 *
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.en.html
 * Version: 1.6.64
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Text Domain: one-page-express-companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Makse sure that the companion is not already active from another theme
if ( ! defined( 'OPE_COMPANION_AUTOLOAD' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
	define( 'OPE_COMPANION_AUTOLOAD', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- existing constant, also checked by the One Page Express theme.
}

// Making an inner page editable in the Customizer is not part of this plugin ( only the front page is ). This tells
// the One Page Express PRO theme that it has to provide it itself; with older companions PRO keeps relying on them.
if ( ! defined( 'ONE_PAGE_EXPRESS_COMPANION_INNER_PAGES_IN_THEME' ) ) {
	define( 'ONE_PAGE_EXPRESS_COMPANION_INNER_PAGES_IN_THEME', true );
}

OnePageExpress\Companion::load( __FILE__ );


function one_page_express_get_edit_in_one_page_express_label() {
	/* translators: %s: theme name */
	return sprintf( __( 'Edit with %s', 'one-page-express-companion' ), 'One Page Express' );
}
