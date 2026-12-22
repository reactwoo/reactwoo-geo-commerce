<?php
/**
 * Guard for WordPress functions that read the main query.
 *
 * WordPress creates `$wp_query` in wp-settings.php after `plugins_loaded`. Code that runs on
 * `plugins_loaded` (for example another plugin calling `get_woocommerce_currency()`) can reach
 * Geo Commerce before that, when `$GLOBALS['wp_query']` is unset or null. Most conditional
 * tags (`is_page()`, `is_cart()`, `is_feed()`, ...) check `isset( $wp_query )` and return false,
 * but `get_query_var()`, `get_queried_object()` and `get_queried_object_id()` call a method on
 * it directly and fatal with "Call to a member function get() on null".
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe readers for the main query.
 */
final class RWGCM_Query_Guard {

	/**
	 * Whether `$GLOBALS['wp_query']` can answer query calls.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		if ( ! isset( $GLOBALS['wp_query'] ) || ! is_object( $GLOBALS['wp_query'] ) ) {
			return false;
		}
		$query = $GLOBALS['wp_query'];
		if ( class_exists( 'WP_Query', false ) ) {
			return $query instanceof WP_Query;
		}
		// Unit tests without WordPress: a stand-in that can answer query calls.
		return method_exists( $query, 'get' ) || method_exists( $query, 'get_queried_object_id' );
	}

	/**
	 * get_query_var() that returns the default before the main query exists.
	 *
	 * @param string $query_var     Query variable name.
	 * @param mixed  $default_value Value when the variable or the query is missing.
	 * @return mixed
	 */
	public static function query_var( $query_var, $default_value = '' ) {
		if ( ! function_exists( 'get_query_var' ) || ! self::is_ready() ) {
			return $default_value;
		}
		return get_query_var( $query_var, $default_value );
	}

	/**
	 * get_queried_object_id() that returns 0 before the main query exists.
	 *
	 * @return int
	 */
	public static function queried_object_id() {
		if ( ! function_exists( 'get_queried_object_id' ) || ! self::is_ready() ) {
			return 0;
		}
		return (int) get_queried_object_id();
	}

	/**
	 * get_queried_object() that returns null before the main query exists.
	 *
	 * @return object|null
	 */
	public static function queried_object() {
		if ( ! function_exists( 'get_queried_object' ) || ! self::is_ready() ) {
			return null;
		}
		$object = get_queried_object();
		return is_object( $object ) ? $object : null;
	}
}
