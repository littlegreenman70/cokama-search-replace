<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package Cokama\SearchReplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'COKAMA_SR_VERSION' ) ) {
	define( 'COKAMA_SR_VERSION', '1.2.20' );
}
if ( ! defined( 'COKAMA_SR_FILE' ) ) {
	define( 'COKAMA_SR_FILE', '/tmp/cokama-search-replace/cokama-search-replace.php' );
}
if ( ! defined( 'COKAMA_SR_PATH' ) ) {
	define( 'COKAMA_SR_PATH', '/tmp/cokama-search-replace/' );
}
if ( ! defined( 'COKAMA_SR_URL' ) ) {
	define( 'COKAMA_SR_URL', 'https://example.com/wp-content/plugins/cokama-search-replace/' );
}
if ( ! defined( 'COKAMA_SR_MIN_PHP' ) ) {
	define( 'COKAMA_SR_MIN_PHP', '7.4' );
}
if ( ! defined( 'COKAMA_SR_MIN_WP' ) ) {
	define( 'COKAMA_SR_MIN_WP', '6.5' );
}

if ( ! class_exists( '\Cokama\SearchReplace\Vendor\Cokama\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
