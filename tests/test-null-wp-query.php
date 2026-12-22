<?php
/**
 * Null $wp_query on early hooks (run with: php tests/test-null-wp-query.php).
 *
 * WordPress creates $wp_query in wp-settings.php after plugins_loaded. Another plugin
 * (google-listings-and-ads on aplenty.co.uk) called get_woocommerce_currency() during
 * plugins_loaded, and Geo Commerce reached get_query_var() while $GLOBALS['wp_query'] was
 * still null: "Call to a member function get() on null".
 *
 * The query stubs below copy WordPress core: get_query_var(), get_queried_object() and
 * get_queried_object_id() call the query directly; conditional tags check isset().
 *
 * @package ReactWoo_Geo_Commerce
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['rw'] = array();

function rw_reset() { // phpcs:ignore
	$GLOBALS['rw'] = array(
		'geo'          => 'ZA',
		'user'         => 0,
		'meta'         => array(),
		'session'      => array(),
		'cart'         => array(),
		'allowed'      => array( 'ZA' => 'South Africa', 'GB' => 'United Kingdom' ),
		'books'        => array(),
		'checkout'     => false,
		'cart_page'    => false,
		'pay_page'     => false,
		'product_page' => false,
		'wp_done'      => false,
		'orders'       => array(),
		'subs'         => array(),
	);
	$_GET  = array();
	$_POST = array();
}
rw_reset();

/** Query stand-in. */
class RW_Query { // phpcs:ignore
	public $vars = array();
	public $queried = 0;
	public function get( $k, $d = '' ) {
		return array_key_exists( $k, $this->vars ) ? $this->vars[ $k ] : $d;
	}
	public function get_queried_object_id() {
		return $this->queried;
	}
	public function get_queried_object() {
		return $this->queried ? (object) array( 'ID' => $this->queried ) : null;
	}
}

// WordPress core semantics.
function get_query_var( $k, $d = '' ) { // phpcs:ignore
	global $wp_query;
	return $wp_query->get( $k, $d );
}
function get_queried_object_id() { // phpcs:ignore
	global $wp_query;
	return $wp_query->get_queried_object_id();
}
function get_queried_object() { // phpcs:ignore
	global $wp_query;
	return $wp_query->get_queried_object();
}
function is_checkout() { // phpcs:ignore
	global $wp_query;
	if ( ! isset( $wp_query ) ) {
		return false;
	}
	return ! empty( $GLOBALS['rw']['checkout'] );
}
function is_cart() { // phpcs:ignore
	global $wp_query;
	if ( ! isset( $wp_query ) ) {
		return false;
	}
	return ! empty( $GLOBALS['rw']['cart_page'] );
}
function is_order_received_page() { // phpcs:ignore
	return false;
}
function is_checkout_pay_page() { // phpcs:ignore
	global $wp, $wp_query;
	if ( ! isset( $wp_query ) ) {
		return false;
	}
	return ! empty( $GLOBALS['rw']['pay_page'] );
}
function is_product() { // phpcs:ignore
	global $wp_query;
	if ( ! isset( $wp_query ) ) {
		return false;
	}
	return ! empty( $GLOBALS['rw']['product_page'] );
}
function is_feed() { // phpcs:ignore
	global $wp_query;
	if ( ! isset( $wp_query ) ) {
		return false;
	}
	return false;
}
function is_shop() { // phpcs:ignore
	global $wp_query;
	return isset( $wp_query );
}
function is_product_category() { // phpcs:ignore
	return false;
}
function did_action( $hook ) { // phpcs:ignore
	return 'wp' === $hook ? (int) ! empty( $GLOBALS['rw']['wp_done'] ) : 1;
}

function __( $t, $d = 'default' ) { unset( $d ); return $t; } // phpcs:ignore
function apply_filters( $tag, $value ) { unset( $tag ); return $value; } // phpcs:ignore
function add_filter() {} // phpcs:ignore
function add_action() {} // phpcs:ignore
function is_admin() { return false; } // phpcs:ignore
function wp_unslash( $v ) { return $v; } // phpcs:ignore
function absint( $v ) { return abs( (int) $v ); } // phpcs:ignore
function sanitize_key( $v ) { return strtolower( (string) $v ); } // phpcs:ignore
function wc_clean( $v ) { return $v; } // phpcs:ignore
function get_current_user_id() { return (int) $GLOBALS['rw']['user']; } // phpcs:ignore
function get_user_meta( $id, $k, $s = false ) { unset( $s ); return isset( $GLOBALS['rw']['meta'][ $id ][ $k ] ) ? $GLOBALS['rw']['meta'][ $id ][ $k ] : ''; } // phpcs:ignore
function get_post_meta( $id, $k, $s = false ) { unset( $k, $s ); return isset( $GLOBALS['rw']['books'][ $id ] ) ? $GLOBALS['rw']['books'][ $id ] : ''; } // phpcs:ignore
function rwgc_get_visitor_country() { return $GLOBALS['rw']['geo']; } // phpcs:ignore
function get_option( $k, $d = false ) { // phpcs:ignore
	$o = array(
		'woocommerce_currency'               => 'GBP',
		'rwgcm_price_book_country_map'       => array( 'ZA' => 'ZAR', 'GB' => 'GBP' ),
		'rwgcm_price_book_fallback_currency' => '',
	);
	return isset( $o[ $k ] ) ? $o[ $k ] : $d;
}
function wp_json_encode( $v ) { return json_encode( $v ); } // phpcs:ignore

class RW_Order { // phpcs:ignore
	private $c;
	public function __construct( $c ) { $this->c = $c; }
	public function get_currency() { return $this->c; }
	public function get_billing_country() { return 'GB'; }
}
function wc_get_order( $id ) { return isset( $GLOBALS['rw']['orders'][ $id ] ) ? $GLOBALS['rw']['orders'][ $id ] : false; } // phpcs:ignore
function wcs_get_subscription( $id ) { return isset( $GLOBALS['rw']['subs'][ $id ] ) ? $GLOBALS['rw']['subs'][ $id ] : false; } // phpcs:ignore
function wcs_order_contains_renewal( $id ) { unset( $id ); return false; } // phpcs:ignore

class RW_Session { public function get( $k ) { return isset( $GLOBALS['rw']['session'][ $k ] ) ? $GLOBALS['rw']['session'][ $k ] : null; } public function set( $k, $v ) { $GLOBALS['rw']['session'][ $k ] = $v; } public function save_data() {} } // phpcs:ignore
class RW_Cart { public function get_cart() { return $GLOBALS['rw']['cart']; } public function needs_shipping() { return false; } } // phpcs:ignore
class RW_Countries { public function get_allowed_countries() { return $GLOBALS['rw']['allowed']; } public function get_shipping_countries() { return $GLOBALS['rw']['allowed']; } } // phpcs:ignore
class RW_Customer { public function get_billing_country() { return 'GB'; } public function get_shipping_country() { return ''; } } // phpcs:ignore
class RW_P { public $id; public function __construct( $id ) { $this->id = $id; } public function get_id() { return $this->id; } } // phpcs:ignore
function WC() { // phpcs:ignore
	static $wc = null;
	if ( null === $wc ) {
		$wc            = new stdClass();
		$wc->session   = new RW_Session();
		$wc->cart      = new RW_Cart();
		$wc->countries = new RW_Countries();
		$wc->customer  = new RW_Customer();
	}
	return $wc;
}

require_once dirname( __DIR__ ) . '/includes/class-rwgcm-price-book.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-price-book-currency.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-gateway-currency.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-gateway-availability.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-price-book-store-api.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-cache-safe-price.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-catalog-weather-boost.php';
require_once dirname( __DIR__ ) . '/includes/class-rwgcm-shipping-prices.php';

$passed = 0;
$failed = 0;
function ok( $label, $cond ) { // phpcs:ignore
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "PASS: {$label}\n";
		return;
	}
	++$failed;
	echo "FAIL: {$label}\n";
}

/** Call and report a fatal as a string instead of dying. */
function attempt( callable $fn ) { // phpcs:ignore
	try {
		return $fn();
	} catch ( \Throwable $e ) {
		return 'THREW ' . get_class( $e ) . ': ' . $e->getMessage();
	}
}
function threw( $r ) { // phpcs:ignore
	return is_string( $r ) && 0 === strpos( $r, 'THREW' );
}

function priv( $class, $method, ...$args ) { // phpcs:ignore
	$m = new ReflectionMethod( $class, $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}

function rw_cart( array $ids ) { // phpcs:ignore
	$GLOBALS['rw']['cart'] = array();
	foreach ( $ids as $id ) {
		$GLOBALS['rw']['cart'][ 'k' . $id ] = array( 'data' => new RW_P( $id ), 'quantity' => 1 );
	}
}
function rw_books() { // phpcs:ignore
	$GLOBALS['rw']['books'][3655] = RWGCM_Price_Book::sanitize_book( array( 'ZAR' => array( 'regular' => '699' ), 'GBP' => array( 'regular' => '39' ) ) );
}

/** plugins_loaded: $wp_query not created yet. */
function stage_pre_query( $mode ) { // phpcs:ignore
	if ( 'unset' === $mode ) {
		unset( $GLOBALS['wp_query'] );
	} else {
		$GLOBALS['wp_query'] = null;
	}
	$GLOBALS['rw']['wp_done'] = false;
}
/** After the main query ran (template_redirect, checkout). */
function stage_query_ready( array $vars = array(), $queried = 0 ) { // phpcs:ignore
	$q          = new RW_Query();
	$q->vars    = $vars;
	$q->queried = $queried;
	$GLOBALS['wp_query']      = $q;
	$GLOBALS['rw']['wp_done'] = true;
}

// Sanity: the stub really fatals like core when the query is null.
stage_pre_query( 'null' );
ok( 'stub: get_query_var() on null $wp_query throws like WordPress core', threw( attempt( function () { return get_query_var( 'order-pay' ); } ) ) );
stage_pre_query( 'unset' );
ok( 'stub: get_queried_object_id() on unset $wp_query throws like WordPress core', threw( attempt( function () { return get_queried_object_id(); } ) ) );

// --- Guard -----------------------------------------------------------------
foreach ( array( 'null', 'unset' ) as $mode ) {
	stage_pre_query( $mode );
	ok( "guard: not ready when \$wp_query is {$mode}", false === RWGCM_Query_Guard::is_ready() );
	ok( "guard: query_var returns default when {$mode}", '' === RWGCM_Query_Guard::query_var( 'order-pay' ) && 'd' === RWGCM_Query_Guard::query_var( 'order-pay', 'd' ) );
	ok( "guard: queried_object_id returns 0 when {$mode}", 0 === RWGCM_Query_Guard::queried_object_id() );
	ok( "guard: queried_object returns null when {$mode}", null === RWGCM_Query_Guard::queried_object() );
}
$GLOBALS['wp_query'] = 'not an object';
ok( 'guard: not ready when $wp_query is not an object', false === RWGCM_Query_Guard::is_ready() );
$GLOBALS['wp_query'] = new stdClass();
ok( 'guard: stand-in without get() is not ready (no WP_Query class)', false === RWGCM_Query_Guard::is_ready() );
stage_query_ready( array( 'order-pay' => '77' ), 12 );
ok( 'guard: ready once the query exists', true === RWGCM_Query_Guard::is_ready() );
ok( 'guard: query_var reads the query when ready', '77' === RWGCM_Query_Guard::query_var( 'order-pay' ) );
ok( 'guard: queried_object_id reads the query when ready', 12 === RWGCM_Query_Guard::queried_object_id() );

// --- Currency: plugins_loaded + get_woocommerce_currency() ------------------
foreach ( array( 'null', 'unset' ) as $mode ) {
	rw_reset(); rw_books(); rw_cart( array( 3655 ) );
	RWGCM_Price_Book_Currency::reset_shipping_state_cache();
	stage_pre_query( $mode );
	$r = attempt( function () { return RWGCM_Price_Book_Currency::filter_currency( 'GBP' ); } );
	ok( "filter_currency() with {$mode} \$wp_query does not fatal (ZA visitor: ZAR)", 'ZAR' === $r );

	$r = attempt( function () { return RWGCM_Price_Book_Currency::change_payment_subscription_id(); } );
	ok( "change_payment_subscription_id() with {$mode} \$wp_query returns 0", 0 === $r );

	$r = attempt( function () { return priv( 'RWGCM_Price_Book_Currency', 'change_payment_currency' ); } );
	ok( "change_payment_currency() with {$mode} \$wp_query returns ''", '' === $r );

	$r = attempt( function () { return priv( 'RWGCM_Price_Book_Currency', 'resolve_active_currency', 'GBP' ); } );
	ok( "resolve_active_currency() with {$mode} \$wp_query does not fatal", 'ZAR' === $r );

	$r = attempt( function () { return RWGCM_Price_Book_Currency::entered_billing_country(); } );
	ok( "entered_billing_country() with {$mode} \$wp_query does not fatal", ! threw( $r ) );

	$GLOBALS['rw']['pay_page'] = true; // a pay page can't be known before the query; still must not fatal.
	$r = attempt( function () { return priv( 'RWGCM_Price_Book_Currency', 'pay_for_order_currency' ); } );
	ok( "pay_for_order_currency() with {$mode} \$wp_query does not fatal", '' === $r );

	// GET change_payment_method still works before the query exists.
	$_GET = array( 'change_payment_method' => '501' );
	$GLOBALS['rw']['subs'][501] = new RW_Order( 'EUR' );
	$r = attempt( function () { return RWGCM_Price_Book_Currency::change_payment_subscription_id(); } );
	ok( "change_payment_subscription_id() reads ?change_payment_method before the query ({$mode})", 501 === $r );
	$r = attempt( function () { return RWGCM_Price_Book_Currency::filter_currency( 'GBP' ); } );
	ok( "filter_currency() keeps the subscription currency EUR before the query ({$mode})", 'EUR' === $r );
}

// --- Other guarded call sites ------------------------------------------------
foreach ( array( 'null', 'unset' ) as $mode ) {
	rw_reset();
	stage_pre_query( $mode );
	$r = attempt( function () { return priv( 'RWGCM_Gateway_Currency', 'payment_currency' ); } );
	ok( "gateway currency payment_currency() with {$mode} \$wp_query does not fatal", ! threw( $r ) && is_string( $r ) );
	$r = attempt( function () { return RWGCM_Gateway_Currency::filter_currency( 'GBP' ); } );
	ok( "RWGCM_Gateway_Currency::filter_currency() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
	$r = attempt( function () { return priv( 'RWGCM_Gateway_Availability', 'is_renewal_pay_page' ); } );
	ok( "gateway availability is_renewal_pay_page() with {$mode} \$wp_query returns false", false === $r );
	$r = attempt( function () { return priv( 'RWGCM_Gateway_Availability', 'current_flags' ); } );
	ok( "gateway availability current_flags() with {$mode} \$wp_query does not fatal", is_array( $r ) );
	$r = attempt( function () { return RWGCM_Gateway_Availability::filter_gateways( array( 'paystack' => 'p' ) ); } );
	ok( "gateway availability filter_gateways() with {$mode} \$wp_query does not fatal", is_array( $r ) );

	// Rank Math says it is a product page, but the query is gone: must not fatal.
	$GLOBALS['rw']['product_page'] = true;
	stage_pre_query( $mode );
	$GLOBALS['wp_query'] = null; // is_product stub returns false on null; force the branch below instead.
	$data = array( 'x' => array( '@type' => 'Product' ) );
	$r = attempt( function () use ( $data ) { return RWGCM_Price_Book_Store_Api::filter_rank_math_json_ld( $data ); } );
	ok( "Rank Math JSON-LD filter with {$mode} \$wp_query does not fatal", ! threw( $r ) );

	// Conditionals that core already guards: unchanged, return false, no fatal.
	stage_pre_query( $mode );
	$r = attempt( function () { return priv( 'RWGCM_Cache_Safe_Price', 'is_background_request' ); } );
	ok( "cache-safe price is_background_request() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
	$r = attempt( function () { return priv( 'RWGCM_Cache_Safe_Price', 'request_stays_server_rendered' ); } );
	ok( "cache-safe price request_stays_server_rendered() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
	$r = attempt( function () { return priv( 'RWGCM_Catalog_Weather_Boost', 'resolve_catalog_surface' ); } );
	ok( "catalog weather boost resolve_catalog_surface() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
	$r = attempt( function () { return RWGCM_Price_Book_Currency::mark_transactional_pages_uncached(); } );
	ok( "mark_transactional_pages_uncached() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
	$r = attempt( function () { return RWGCM_Shipping_Prices::is_block_cart_or_checkout_page(); } );
	ok( "shipping is_block_cart_or_checkout_page() with {$mode} \$wp_query does not fatal", ! threw( $r ) );
}

// Rank Math on a product page whose query object is missing while is_product() is filtered true.
rw_reset();
$GLOBALS['rw']['product_page'] = true;
stage_query_ready();
$GLOBALS['wp_query'] = null;
$r = attempt( function () { return RWGCM_Query_Guard::queried_object_id(); } );
ok( 'Rank Math path: queried_object_id guard returns 0 when the query is null', 0 === $r );

// --- Normal behaviour once the query exists ----------------------------------
rw_reset(); rw_books(); rw_cart( array( 3655 ) );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_query_ready( array( 'subscription-payment-method' => '502' ) );
$GLOBALS['rw']['subs'][502] = new RW_Order( 'USD' );
ok( 'query ready: subscription-payment-method query var is read (502)', 502 === RWGCM_Price_Book_Currency::change_payment_subscription_id() );
ok( 'query ready: change payment keeps the subscription currency USD', 'USD' === RWGCM_Price_Book_Currency::filter_currency( 'GBP' ) );

rw_reset(); rw_books(); rw_cart( array( 3655 ) );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_query_ready( array( 'order-pay' => '900' ) );
$GLOBALS['rw']['pay_page'] = true;
$GLOBALS['rw']['orders'][900] = new RW_Order( 'EUR' );
ok( 'query ready: order-pay page uses the order currency EUR', 'EUR' === RWGCM_Price_Book_Currency::filter_currency( 'GBP' ) );
ok( 'query ready: gateway payment_currency() uses the order-pay order currency', 'EUR' === priv( 'RWGCM_Gateway_Currency', 'payment_currency' ) );

rw_reset(); rw_books(); rw_cart( array( 3655 ) );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_query_ready();
$GLOBALS['rw']['checkout'] = true;
ok( 'query ready: ZA checkout with nothing chosen stays ZAR', 'ZAR' === RWGCM_Price_Book_Currency::filter_currency( 'GBP' ) );

// --- Early call must not poison later resolution -----------------------------
// Logged-in ZA visitor whose saved billing is GB. Before the query, checkout is unknown, so the
// saved billing is ignored (ZAR). On checkout after the query, saved GB billing gives GBP.
rw_reset(); rw_books(); rw_cart( array( 3655 ) );
$GLOBALS['rw']['user'] = 7;
$GLOBALS['rw']['meta'][7] = array( 'billing_country' => 'GB' );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_pre_query( 'null' );
$early = attempt( function () { return RWGCM_Price_Book_Currency::filter_currency( 'GBP' ); } );
ok( 'poisoning: early plugins_loaded call resolves ZAR (checkout unknown)', 'ZAR' === $early );
stage_query_ready();
$GLOBALS['rw']['checkout'] = true;
$late = attempt( function () { return RWGCM_Price_Book_Currency::filter_currency( 'GBP' ); } );
ok( 'poisoning: checkout after the query uses saved GB billing (GBP), not the early ZAR', 'GBP' === $late );

// Control: same checkout without an early call.
rw_reset(); rw_books(); rw_cart( array( 3655 ) );
$GLOBALS['rw']['user'] = 7;
$GLOBALS['rw']['meta'][7] = array( 'billing_country' => 'GB' );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_query_ready();
$GLOBALS['rw']['checkout'] = true;
ok( 'control: checkout without an early call is GBP', 'GBP' === RWGCM_Price_Book_Currency::filter_currency( 'GBP' ) );

// Catalog page after an early call keeps the catalog answer.
rw_reset(); rw_books(); rw_cart( array( 3655 ) );
$GLOBALS['rw']['user'] = 7;
$GLOBALS['rw']['meta'][7] = array( 'billing_country' => 'GB' );
RWGCM_Price_Book_Currency::reset_shipping_state_cache();
stage_pre_query( 'unset' );
RWGCM_Price_Book_Currency::filter_currency( 'GBP' );
stage_query_ready();
ok( 'catalog after an early call still ignores saved billing (ZAR)', 'ZAR' === RWGCM_Price_Book_Currency::filter_currency( 'GBP' ) );

// --- Static audit: no unguarded direct calls remain ---------------------------
$root  = dirname( __DIR__ );
$bad   = array();
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	$path = $file->getPathname();
	if ( 'php' !== pathinfo( $path, PATHINFO_EXTENSION ) ) {
		continue;
	}
	$rel = substr( $path, strlen( $root ) + 1 );
	if ( 0 === strpos( $rel, 'tests/' ) || 'includes/class-rwgcm-query-guard.php' === $rel ) {
		continue;
	}
	foreach ( file( $path ) as $n => $line ) {
		$trim = ltrim( $line );
		if ( 0 === strpos( $trim, '*' ) || 0 === strpos( $trim, '//' ) || 0 === strpos( $trim, '/*' ) ) {
			continue;
		}
		if ( preg_match( '/(?<![\w>:])(get_query_var|get_queried_object|get_queried_object_id)\s*\(/', $line ) ) {
			$bad[] = $rel . ':' . ( $n + 1 );
		}
	}
}
ok( 'audit: no direct get_query_var/get_queried_object calls outside the guard' . ( $bad ? ' (' . implode( ', ', $bad ) . ')' : '' ), array() === $bad );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
