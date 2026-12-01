<?php
/**
 * Plugin Name:       Cokama Search & Replace
 * Plugin URI:        https://iworks.ie/wp-tools/search-replace/
 * Description:       Search and replace across your database with a free row-by-row preview, a Change domain preset, serialized-safe editing and one-click undo.
 * Version:           1.2.20
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://iworks.ie/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-search-replace
 * Domain Path:       /languages
 *
 * @package Cokama\SearchReplace
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_SR_VERSION', '1.2.20' );
define( 'COKAMA_SR_FILE', __FILE__ );
define( 'COKAMA_SR_PATH', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_SR_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_SR_MIN_PHP', '7.4' );
define( 'COKAMA_SR_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function cokama_sr_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, COKAMA_SR_MIN_PHP, '<' ) ) {
	cokama_sr_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'Cokama Search & Replace requires PHP %1$s or higher. This site is running PHP %2$s.', 'cokama-search-replace' ),
			COKAMA_SR_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, COKAMA_SR_MIN_WP, '<' ) ) {
	cokama_sr_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'Cokama Search & Replace requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'cokama-search-replace' ),
			COKAMA_SR_MIN_WP,
			$wp_version
		)
	);
	return;
}

$cokama_sr_prefixed = COKAMA_SR_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $cokama_sr_prefixed ) ) {
	cokama_sr_requirements_notice(
		__( 'Cokama Search & Replace is missing its vendor-prefixed library. Run composer install, or install the release zip from wordpress.org.', 'cokama-search-replace' )
	);
	return;
}
require_once $cokama_sr_prefixed;

$cokama_sr_autoload = COKAMA_SR_PATH . 'vendor/autoload.php';
if ( is_readable( $cokama_sr_autoload ) ) {
	require_once $cokama_sr_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'Cokama\\SearchReplace\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = COKAMA_SR_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook(
	__FILE__,
	static function () {
		\Cokama\SearchReplace\Database\BackupStore::install();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\Cokama\SearchReplace\Vendor\Cokama\Core\Core' ) ) {
			cokama_sr_requirements_notice(
				__( 'Cokama Search & Replace could not load its shared tools library.', 'cokama-search-replace' )
			);
			return;
		}
		// Boot after init so translations are not loaded too early (WP 6.7+).
		add_action(
			'init',
			static function () {
				\Cokama\SearchReplace\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);
