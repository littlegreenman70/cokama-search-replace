<?php
/**
 * Dedicated sanitisers for search/replace text.
 *
 * Core text sanitisers (sanitize_text_field, sanitize_textarea_field, wp_kses*)
 * strip tags, decode or remove %XX sequences and normalise & entities, which
 * would make it impossible to search for markup such as
 * `<iframe src="http://old-site.com">`, URL-encoded text such as
 * `https%3A%2F%2Fold-site.com`, or literals such as `AT&T`.
 *
 * @package Cokama\SearchReplace
 */

namespace Cokama\SearchReplace\Support;

/**
 * Search / replace term sanitiser.
 */
final class Sanitize {

	/**
	 * Whether the last term() call rejected invalid UTF-8.
	 *
	 * @var bool
	 */
	public static $last_invalid_utf8 = false;

	/**
	 * Sanitize a search or replace string for storage and matching.
	 *
	 * Keeps the text byte-for-byte aside from invalid UTF-8 (rejected),
	 * stripped control characters, and a hard length cap. Values longer than
	 * MAX_LENGTH are returned as MAX_LENGTH+1 characters so RunConfig can
	 * still report the "too long" UI error before anything is stored.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function term( $value ) {
		self::$last_invalid_utf8 = false;

		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}

		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$checked = \wp_check_invalid_utf8( $value );
			if ( '' === $checked ) {
				self::$last_invalid_utf8 = true;
				return '';
			}
			$value = $checked;
		} elseif ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $value, 'UTF-8' ) ) {
			self::$last_invalid_utf8 = true;
			return '';
		}

		$cleaned = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		if ( ! is_string( $cleaned ) ) {
			return '';
		}
		$value = $cleaned;

		$max = RunConfig::MAX_LENGTH;
		if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $value, 'UTF-8' ) > $max ) {
				return mb_substr( $value, 0, $max + 1, 'UTF-8' );
			}
			return $value;
		}
		if ( strlen( $value ) > $max ) {
			return substr( $value, 0, $max + 1 );
		}
		return $value;
	}
}
