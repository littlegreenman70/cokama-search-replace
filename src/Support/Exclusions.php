<?php
/**
 * Preview-row exclusions: which shown cells to leave alone on Apply.
 *
 * @package IWorksIE\SearchReplace
 */

namespace IWorksIE\SearchReplace\Support;

/**
 * Builds, validates and matches (table, key, column) exclusion items.
 */
final class Exclusions {

	/**
	 * Stable identity for one cell.
	 *
	 * @param string                    $table  Table name.
	 * @param string                    $column Column name.
	 * @param array<string,mixed>|mixed $key    Primary key column => value, or JSON of that.
	 * @return string Empty when the item cannot be identified.
	 */
	public static function fingerprint( $table, $column, $key ) {
		$table  = (string) $table;
		$column = (string) $column;
		if ( '' === $table || '' === $column ) {
			return '';
		}
		$pairs = self::key_pairs( $key );
		if ( empty( $pairs ) ) {
			return '';
		}
		return $table . "\n" . $column . "\n" . implode( "\n", $pairs );
	}

	/**
	 * Allowed fingerprints from a preview's sample list.
	 *
	 * @param array<int,mixed> $samples Preview samples.
	 * @return array<string,true>
	 */
	public static function allowed_from_samples( array $samples ) {
		$allowed = array();
		foreach ( $samples as $sample ) {
			if ( ! is_array( $sample ) ) {
				continue;
			}
			$fp = self::fingerprint(
				isset( $sample['table'] ) ? (string) $sample['table'] : '',
				isset( $sample['column'] ) ? (string) $sample['column'] : '',
				isset( $sample['row_key'] ) ? $sample['row_key'] : array()
			);
			if ( '' !== $fp ) {
				$allowed[ $fp ] = true;
			}
		}
		return $allowed;
	}

	/**
	 * Keep items that match this preview's samples; collect the rest as rejected.
	 *
	 * @param array<int,mixed> $items   Raw exclude items (table, key, column).
	 * @param array<int,mixed> $samples Preview samples.
	 * @return array{items:array<int,array{table:string,column:string,key:array<string,string>}>,rejected:array<int,mixed>}
	 */
	public static function validate( array $items, array $samples ) {
		$allowed  = self::allowed_from_samples( $samples );
		$ok       = array();
		$rejected = array();
		$seen     = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				$rejected[] = $item;
				continue;
			}
			$table  = isset( $item['table'] ) && is_scalar( $item['table'] ) ? (string) $item['table'] : '';
			$column = isset( $item['column'] ) && is_scalar( $item['column'] ) ? (string) $item['column'] : '';
			$key    = self::key_array( isset( $item['key'] ) ? $item['key'] : array() );
			$fp     = self::fingerprint( $table, $column, $key );
			if ( '' === $fp || ! isset( $allowed[ $fp ] ) ) {
				$rejected[] = $item;
				continue;
			}
			if ( isset( $seen[ $fp ] ) ) {
				continue;
			}
			$seen[ $fp ] = true;
			$ok[]        = array(
				'table'  => $table,
				'column' => $column,
				'key'    => $key,
			);
		}

		return array(
			'items'    => $ok,
			'rejected' => $rejected,
		);
	}

	/**
	 * Whether this cell is in the exclusion list.
	 *
	 * @param array<int,array<string,mixed>> $exclusions Validated items.
	 * @param string                         $table      Table.
	 * @param string                         $column     Column.
	 * @param array<string,mixed>            $key        Primary key.
	 * @return bool
	 */
	public static function contains( array $exclusions, $table, $column, array $key ) {
		$fp = self::fingerprint( $table, $column, $key );
		if ( '' === $fp ) {
			return false;
		}
		foreach ( $exclusions as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item_fp = self::fingerprint(
				isset( $item['table'] ) ? (string) $item['table'] : '',
				isset( $item['column'] ) ? (string) $item['column'] : '',
				isset( $item['key'] ) ? $item['key'] : array()
			);
			if ( $fp === $item_fp ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalise a key to string => string.
	 *
	 * @param mixed $key Key array or JSON.
	 * @return array<string,string>
	 */
	public static function key_array( $key ) {
		if ( is_string( $key ) ) {
			$decoded = json_decode( $key, true );
			$key     = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $key ) ) {
			return array();
		}
		$out = array();
		foreach ( $key as $k => $v ) {
			if ( is_scalar( $v ) || null === $v ) {
				$out[ (string) $k ] = (string) $v;
			}
		}
		return $out;
	}

	/**
	 * Sorted k=v pairs for a fingerprint.
	 *
	 * @param mixed $key Key.
	 * @return array<int,string>
	 */
	private static function key_pairs( $key ) {
		$pairs = array();
		foreach ( self::key_array( $key ) as $k => $v ) {
			$pairs[] = $k . '=' . $v;
		}
		sort( $pairs, SORT_STRING );
		return $pairs;
	}
}
