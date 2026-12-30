<?php
/**
 * Configurable product states migration tests (run with: php tests/test-product-states.php).
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! isset( $argv[1] ) ) {
	$scenarios = array( 'default', 'settings', 'filters', 'legacy-filters', 'disabled', 'enabled-all', 'fx', 'legacy-constant', 'legacy-function', 'legacy-shortcode', 'legacy-full', 'redirect', 'redirect-default', 'redirect-preview' );
	$failed    = 0;
	$total     = 0;
	foreach ( $scenarios as $scenario ) {
		$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1';
		exec( $cmd, $out, $code );
		$n = 0;
		foreach ( $out as $line ) {
			if ( 0 === strpos( $line, 'PASS: ' ) ) {
				++$n;
			} else {
				echo $line, "\n";
			}
		}
		$total += $n;
		echo ( $code ? 'FAIL' : 'OK' ), ' ', $scenario, ' (', $n, " checks)\n";
		if ( $code ) {
			++$failed;
		}
		$out = array();
	}
	echo $total, ' checks passed, ', $failed, " scenarios failed.\n";
	exit( $failed ? 1 : 0 );
}

$scenario = $argv[1];
define( 'ABSPATH', __DIR__ . '/' );
error_reporting( E_ALL );
set_error_handler(
	static function ( $no, $str, $file, $line ) {
		throw new ErrorException( $str, 0, $no, $file, $line );
	}
);

$GLOBALS['options']  = array( 'woocommerce_currency' => 'GBP' );
$GLOBALS['hooks']    = array();
$GLOBALS['sc']       = array();
$GLOBALS['products'] = array();
$GLOBALS['current']  = 101;
$GLOBALS['country']  = 'ZA';
$GLOBALS['visitor']  = 'ZAR';
$GLOBALS['active']   = '';
$GLOBALS['pages']    = array();

function add_filter( $hook, $cb, $priority = 10, $accepted = 1 ) { // phpcs:ignore
	$GLOBALS['hooks'][ $hook ][ $priority ][] = array( $cb, $accepted );
}
function add_action( $hook, $cb, $priority = 10, $accepted = 1 ) { add_filter( $hook, $cb, $priority, $accepted ); } // phpcs:ignore
function apply_filters( $hook, $value, ...$args ) { // phpcs:ignore
	if ( empty( $GLOBALS['hooks'][ $hook ] ) ) {
		return $value;
	}
	$hooks = $GLOBALS['hooks'][ $hook ];
	ksort( $hooks );
	foreach ( $hooks as $list ) {
		foreach ( $list as $h ) {
			$value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $args ), 0, $h[1] ) );
		}
	}
	return $value;
}
function do_action( $hook, ...$args ) { // phpcs:ignore
	if ( empty( $GLOBALS['hooks'][ $hook ] ) ) {
		return;
	}
	$hooks = $GLOBALS['hooks'][ $hook ];
	ksort( $hooks );
	foreach ( $hooks as $list ) {
		foreach ( $list as $h ) {
			call_user_func_array( $h[0], array_slice( $args, 0, $h[1] ) );
		}
	}
}
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['options'] ) ? $GLOBALS['options'][ $key ] : $default; } // phpcs:ignore
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; return true; } // phpcs:ignore
function register_setting( $group, $name, $args ) { $GLOBALS['settings'][ $name ] = $args; } // phpcs:ignore
function add_shortcode( $tag, $cb ) { $GLOBALS['sc'][ $tag ] = $cb; } // phpcs:ignore
function shortcode_exists( $tag ) { return isset( $GLOBALS['sc'][ $tag ] ); } // phpcs:ignore
function shortcode_atts( $pairs, $atts, $tag = '' ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); } // phpcs:ignore
function render_sc( $tag, $id = 0 ) { return call_user_func( $GLOBALS['sc'][ $tag ], $id ? array( 'id' => $id ) : '' ); } // phpcs:ignore
function __( $s, $d = '' ) { return $s; } // phpcs:ignore
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); } // phpcs:ignore
function esc_attr( $s ) { return esc_html( $s ); } // phpcs:ignore
function esc_url( $s ) { return (string) $s; } // phpcs:ignore
function absint( $v ) { return abs( (int) $v ); } // phpcs:ignore
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); } // phpcs:ignore
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); } // phpcs:ignore
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } // phpcs:ignore
function wp_autop( $s ) { return (string) $s; } // phpcs:ignore
function home_url( $path = '' ) { return 'https://shop.test' . $path; } // phpcs:ignore
function wc_get_checkout_url() { return 'https://shop.test/checkout/'; } // phpcs:ignore
function add_query_arg( $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); } // phpcs:ignore
function wp_unslash( $v ) { return $v; } // phpcs:ignore
function wc_get_product( $id ) { return $GLOBALS['products'][ (int) $id ] ?? null; } // phpcs:ignore
function get_the_ID() { return $GLOBALS['current']; } // phpcs:ignore
function get_queried_object_id() { return $GLOBALS['current']; } // phpcs:ignore
function get_post_type( $id ) { return isset( $GLOBALS['products'][ (int) $id ] ) ? 'product' : ''; } // phpcs:ignore
function get_post_meta( $id, $key, $single = false ) { return wc_get_product( $id ) ? wc_get_product( $id )->get_meta( $key ) : ''; } // phpcs:ignore
function has_term( $term, $tax, $id ) { return wc_get_product( $id ) && in_array( $term, wc_get_product( $id )->tags, true ); } // phpcs:ignore
function get_the_terms( $id, $tax ) { return array( (object) array( 'name' => 'Domains &amp; Hosting' ) ); } // phpcs:ignore
function is_wp_error( $v ) { return false; } // phpcs:ignore
function is_admin() { return false; } // phpcs:ignore
function is_preview() { return ! empty( $GLOBALS['preview'] ); } // phpcs:ignore
function is_customize_preview() { return false; } // phpcs:ignore
function is_singular( $type = '' ) { return true; } // phpcs:ignore
function in_the_loop() { return true; } // phpcs:ignore
function did_action( $hook = '' ) { return 0; } // phpcs:ignore
function is_woocommerce() { return true; } // phpcs:ignore
function get_page_by_path( $path ) { return $GLOBALS['pages'][ $path ] ?? null; } // phpcs:ignore
function get_permalink( $page ) { return home_url( '/' . $page->path . '/' ); } // phpcs:ignore
function wp_safe_redirect( $url, $status = 302, $label = '' ) { echo 'PASS: redirect ', $status, ' ', $url, "\n"; } // phpcs:ignore
function rwgc_get_visitor_country() { return $GLOBALS['country']; } // phpcs:ignore
function rwgc_get_visitor_currency() { return $GLOBALS['visitor']; } // phpcs:ignore
function get_woocommerce_currency() { return '' !== $GLOBALS['active'] ? $GLOBALS['active'] : $GLOBALS['options']['woocommerce_currency']; } // phpcs:ignore
function get_woocommerce_currency_symbol( $code = '' ) { return $code; } // phpcs:ignore
function wc_get_price_decimals() { return 2; } // phpcs:ignore
function wc_format_decimal( $n, $dp = '' ) { return (string) $n; } // phpcs:ignore
function wc_price( $amount, $args = array() ) { // phpcs:ignore
	$cur = $args['currency'] ?? get_woocommerce_currency();
	return '<span>' . $cur . ' ' . number_format( (float) $amount, $args['decimals'] ?? 2 ) . '</span>';
}

class WC_Product { // phpcs:ignore
	public $id;
	public $parent = 0;
	public $price = '10';
	public $type = 'simple';
	public $stock = true;
	public $tags = array();
	public $meta = array();
	public $children = array();
	public $domain = false;

	public function __construct( $id, array $data = array() ) {
		$this->id = $id;
		foreach ( $data as $k => $v ) {
			$this->$k = $v;
		}
		$GLOBALS['products'][ $id ] = $this;
	}
	public function get_id() { return $this->id; }
	public function get_parent_id() { return $this->parent; }
	public function is_type( $t ) { return in_array( $this->type, (array) $t, true ); }
	public function is_purchasable() {
		return apply_filters( $this->parent ? 'woocommerce_variation_is_purchasable' : 'woocommerce_is_purchasable', true, $this );
	}
	public function is_in_stock() { return $this->stock; }
	public function get_meta( $key, $single = true ) { return $this->meta[ $key ] ?? ''; }
	public function get_price( $context = 'view' ) {
		if ( 'edit' === $context || empty( $GLOBALS['real_pricing'] ) ) {
			return $this->price;
		}
		$price = RWGCM_Catalog_Price::filter_product_price( $this->price, $this );
		return RWGCM_Price_Book_Apply::filter_price( $price, $this );
	}
	public function get_regular_price( $context = 'view' ) { return $this->price; }
	public function get_sale_price( $context = 'view' ) { return ''; }
	public function is_on_sale() { return false; }
	public function get_children() { return $this->children; }
	public function get_variation_attributes( $visible = false ) { return array( 'plan' => 'annual' ); }
	public function get_product_url() { return 'https://download.test/'; }
	public function get_button_text() { return 'Get it'; }
	public function get_short_description() { return '<b>Welcome</b>'; }
	public function get_description() { return ''; }
}

$buy      = new WC_Product( 101 );
$soon     = new WC_Product( 102, array( 'tags' => array( 'coming-soon' ) ) );
$soon2    = new WC_Product( 103, array( 'tags' => array( 'coming-soon' ) ) );
$out      = new WC_Product( 104, array( 'stock' => false ) );
$free     = new WC_Product( 105, array( 'price' => '0' ) );
$v1       = new WC_Product( 111, array( 'parent' => 110, 'price' => '20', 'meta' => array( '_subscription_period' => 'year' ) ) );
$v2       = new WC_Product( 112, array( 'parent' => 110, 'price' => '10', 'meta' => array( '_subscription_period' => 'month' ) ) );
$variable = new WC_Product( 110, array( 'type' => 'variable', 'children' => array( 111, 112 ) ) );
$soonvar  = new WC_Product( 113, array( 'parent' => 102, 'price' => '10' ) );
foreach ( array( 2388, 2294, 3527, 3494, 2891 ) as $id ) {
	new WC_Product( $id, array( 'tags' => array( 'coming-soon' ) ) );
}
foreach ( array( 'geo-core', 'geo-core-pro', 'atomic', 'atomic/compare', 'geo-optimise', 'launch', 'other' ) as $path ) {
	$GLOBALS['pages'][ $path ] = (object) array( 'path' => $path, 'post_status' => 'publish' );
}
$GLOBALS['pages']['draft'] = (object) array( 'path' => 'draft', 'post_status' => 'draft' );

$fx = array(
	'USD' => array( 'symbol' => '$', 'rate' => 1.2, 'round' => 'unit' ),
	'EUR' => array( 'symbol' => '€', 'rate' => 1.2, 'round' => 'unit' ),
	'ZAR' => array( 'symbol' => 'R', 'rate' => 22.45, 'round' => 'r99' ),
);
$config = array(
	'product_ids'      => array( 101, 102, 110 ),
	'landing_map'      => array( 101 => '/launch/' ),
	'waitlist_goals'   => array( 102 => 'launch-list' ),
	'local_currencies' => $fx,
);

function eq( $expected, $actual, $label ) { // phpcs:ignore
	if ( $expected !== $actual ) {
		echo 'FAIL: ', $label, "\nexpected: ", var_export( $expected, true ), "\nactual: ", var_export( $actual, true ), "\n";
		exit( 1 );
	}
	echo 'PASS: ', $label, "\n";
}
function check( $condition, $label ) { eq( true, (bool) $condition, $label ); } // phpcs:ignore
function hook_count() { // phpcs:ignore
	$n = 0;
	foreach ( $GLOBALS['hooks'] as $priorities ) {
		foreach ( $priorities as $list ) {
			$n += count( $list );
		}
	}
	return $n;
}
function cls_hooks() { // phpcs:ignore
	$found = array();
	foreach ( $GLOBALS['hooks'] as $hook => $priorities ) {
		foreach ( $priorities as $list ) {
			foreach ( $list as $h ) {
				if ( is_array( $h[0] ) && 'RWGCM_Product_States' === $h[0][0] ) {
					$found[] = $hook;
				}
			}
		}
	}
	return $found;
}

function load_fixture_legacy() {
	// Shape of the former mu-plugin: global constant, functions, hooks and shortcode.
	require __DIR__ . '/fixtures/legacy-product-states.php';
}

$inc = dirname( __DIR__ ) . '/includes/';
require_once $inc . 'class-rwgcm-query-guard.php';
$GLOBALS['wp_query'] = new class() {
	public function get_queried_object_id() { return $GLOBALS['current']; }
};
require_once $inc . 'class-rwgcm-price-book.php';
require_once $inc . 'class-rwgcm-price-book-currency.php';
require_once $inc . 'class-rwgcm-exchange.php';
require_once $inc . 'class-rwgcm-price-book-apply.php';
require_once $inc . 'class-rwgcm-price-book-store-api.php';
require_once $inc . 'class-rwgcm-pricing-calc.php';
require_once $inc . 'class-rwgcm-pricing-rules.php';
require_once $inc . 'class-rwgcm-pricing-resolution.php';
require_once $inc . 'class-rwgcm-catalog-price.php';

if ( 0 === strpos( $scenario, 'legacy-' ) && 'legacy-filters' !== $scenario ) {
	$GLOBALS['options']['rwgcm_product_states'] = $config;
	if ( 'legacy-constant' === $scenario ) {
		define( 'RW_PS_COMING_SOON_TAG', 'coming-soon' );
	} elseif ( 'legacy-function' === $scenario ) {
		function rw_ps_state( $p = null ) { return 'legacy'; } // phpcs:ignore
	} elseif ( 'legacy-shortcode' === $scenario ) {
		add_shortcode( 'rw_product_state', static function () { return 'legacy'; } );
	} else {
		load_fixture_legacy();
	}
	$before_hooks = hook_count();
	$before_sc    = $GLOBALS['sc'];
	require_once $inc . 'class-rwgcm-product-states.php';
	RWGCM_Product_States::init();
	RWGCM_Product_States::init();
	eq( true, RWGCM_Product_States::legacy_loaded(), 'legacy installation detected' );
	eq( $before_hooks, hook_count(), 'no duplicate hooks' );
	eq( array(), cls_hooks(), 'migrated class registers no hooks' );
	eq( count( $before_sc ), count( $GLOBALS['sc'] ), 'no duplicate shortcodes' );
	check( $before_sc === $GLOBALS['sc'], 'existing shortcodes unchanged' );
	eq( true, RWGCM_Product_States::filter_purchasable( true, $soon ), 'migrated purchasability callback is inert' );
	eq( 'original', RWGCM_Product_States::filter_price_html( 'original', $soon ), 'migrated price callback is inert' );
	eq( '', RWGCM_Product_States::landing_url( 101 ), 'migrated redirect is inert' );
	eq( '', RWGCM_Product_States::local_price( $buy ), 'migrated local price is inert' );
	exit( 0 );
}

require_once $inc . 'class-rwgcm-product-states.php';

if ( in_array( $scenario, array( 'default', 'redirect-default' ), true ) ) {
	eq( array(), RWGCM_Product_States::product_ids(), 'default product IDs empty' );
	eq( array(), RWGCM_Product_States::landing_map(), 'default landing map empty' );
	eq( array(), RWGCM_Product_States::waitlist_goals(), 'default waitlist goals empty' );
	eq( array(), RWGCM_Product_States::local_currencies(), 'default FX table empty' );
	eq( false, RWGCM_Product_States::is_enabled(), 'default disabled' );
	$options_before = $GLOBALS['options'];
	RWGCM_Product_States::init();
	eq( array(), $GLOBALS['hooks'], 'default registers no hooks' );
	eq( array(), $GLOBALS['sc'], 'default registers no shortcodes' );

	foreach ( $GLOBALS['products'] as $p ) {
		$GLOBALS['current'] = $p->get_id();
		eq( true, RWGCM_Product_States::filter_purchasable( true, $p ), 'purchasability unchanged ' . $p->id );
		eq( true, RWGCM_Product_States::filter_variation_purchasable( true, $p ), 'variation purchasability unchanged ' . $p->id );
		eq( true, RWGCM_Product_States::filter_on_sale( true, $p ), 'sale unchanged ' . $p->id );
		eq( 'Sale!', RWGCM_Product_States::filter_sale_flash( 'Sale!', null, $p ), 'sale flash unchanged ' . $p->id );
		eq( 'price', RWGCM_Product_States::filter_price_html( 'price', $p ), 'price unchanged ' . $p->id );
		eq( 'subscription', RWGCM_Product_States::filter_subscription_price( 'subscription', $p ), 'subscription unchanged ' . $p->id );
		eq( 'stock', RWGCM_Product_States::filter_stock_html( 'stock', $p ), 'stock unchanged ' . $p->id );
		eq( 'buy', RWGCM_Product_States::filter_loop_button( 'buy', $p ), 'button unchanged ' . $p->id );
		eq( 'content', RWGCM_Product_States::filter_content( 'content' ), 'content unchanged ' . $p->id );
		eq( array( 'body' ), RWGCM_Product_States::filter_body_class( array( 'body' ) ), 'body unchanged ' . $p->id );
		eq( array( 'offers' => 1 ), RWGCM_Product_States::filter_schema( array( 'offers' => 1 ) ), 'schema unchanged ' . $p->id );
		eq( '', RWGCM_Product_States::landing_url( $p->id ), 'no landing link ' . $p->id );
		eq( array( 'loc' => 'x' ), RWGCM_Product_States::filter_sitemap_entry( array( 'loc' => 'x' ), 'post', (object) array( 'ID' => $p->id ) ), 'sitemap unchanged ' . $p->id );
		eq( '', RWGCM_Product_States::local_price( $p ), 'no local FX ' . $p->id );
		RWGCM_Product_States::redirect_landing();
	}
	ob_start();
	$GLOBALS['current'] = 102;
	RWGCM_Product_States::render_summary();
	RWGCM_Product_States::render_styles();
	RWGCM_Product_States::flush_sitemap();
	eq( '', ob_get_clean(), 'no summary or styles' );
	eq( $options_before, $GLOBALS['options'], 'default writes no options' );

	$source = file_get_contents( $inc . 'class-rwgcm-product-states.php' );
	foreach ( array( '2388', '2294', '3527', '3494', '2891', '/geo-core/', '/atomic/', '22.45' ) as $needle ) {
		eq( false, strpos( $source, $needle ), 'no site-specific default ' . $needle );
	}
	require_once $inc . 'class-rwgcm-settings.php';
	RWGCM_Settings::register_settings();
	check( isset( $GLOBALS['settings']['rwgcm_product_states'] ), 'WordPress setting registered' );
	eq( RWGCM_Product_States::defaults(), $GLOBALS['settings']['rwgcm_product_states']['default'], 'registered setting defaults are empty' );
	exit( 0 );
}

if ( 'disabled' === $scenario ) {
	$config['enabled'] = false;
	$GLOBALS['options']['rwgcm_product_states'] = $config;
	RWGCM_Product_States::init();
	eq( array(), $GLOBALS['hooks'], 'explicit disable registers no hooks' );
	eq( array(), $GLOBALS['sc'], 'explicit disable registers no shortcodes' );
	eq( 'price', RWGCM_Product_States::filter_price_html( 'price', $soon ), 'disabled price unchanged' );
	exit( 0 );
}

if ( 'filters' === $scenario || 'legacy-filters' === $scenario ) {
	$prefix = 'filters' === $scenario ? 'rwgcm_product_states_' : 'rw_ps_';
	if ( 'filters' === $scenario ) {
		add_filter( 'rwgcm_product_states_product_ids', static function () use ( $config ) { return $config['product_ids']; } );
	}
	foreach ( array( 'landing_map', 'waitlist_goals', 'local_currencies' ) as $key ) {
		add_filter( $prefix . $key, static function () use ( $config, $key ) { return $config[ $key ]; } );
	}
	if ( 'legacy-filters' === $scenario ) {
		add_filter( 'rwgcm_product_states_product_ids', static function () use ( $config ) { return $config['product_ids']; } );
	}
} elseif ( 'enabled-all' === $scenario ) {
	$GLOBALS['options']['rwgcm_product_states'] = array( 'enabled' => true );
} elseif ( 'fx' === $scenario ) {
	$GLOBALS['options']['rwgcm_product_states'] = array( 'local_currencies' => $fx );
} elseif ( 0 === strpos( $scenario, 'redirect' ) ) {
	$GLOBALS['options']['rwgcm_product_states'] = $config;
	$GLOBALS['preview'] = 'redirect-preview' === $scenario;
} else {
	$GLOBALS['options']['rwgcm_product_states'] = $config;
}

RWGCM_Product_States::init();
$registered_count = hook_count();
RWGCM_Product_States::init();
eq( $registered_count, hook_count(), 'repeated initialization does not duplicate hooks' );

if ( 0 === strpos( $scenario, 'redirect' ) ) {
	$_GET = array( 'utm_source' => 'mail', 'add-to-cart' => '101', 'nested' => array( 'x' ) );
	do_action( 'template_redirect' );
	eq( true, true, 'preview does not redirect' );
	exit( 0 );
}

if ( 'enabled-all' === $scenario ) {
	eq( 9, count( $GLOBALS['sc'] ), 'no local-price shortcode without an FX table' );
	eq( false, apply_filters( 'woocommerce_is_purchasable', true, $soon2 ), 'explicit enable applies to every product' );
	eq( array(), array_values( array_intersect( cls_hooks(), array( 'template_redirect', 'rank_math/sitemap/entry' ) ) ), 'no landing hooks without a landing map' );
	eq( '', render_sc( 'rw_product_state', 999 ), 'missing product shortcode is empty' );
	eq( 'https://shop.test/contact/', render_sc( 'rw_product_cta_url', 102 ), 'waitlist without mapping uses contact page' );

	$clean = RWGCM_Product_States::sanitize_settings(
		array(
			'enabled'          => '1',
			'product_ids'      => array( '7', 7, -1, 'bad' ),
			'landing_map'      => array( 1 => 'launch', 2 => 'https://evil.test/', 3 => '//evil.test/', 4 => '/../evil', 5 => 'javascript:alert(1)' ),
			'waitlist_goals'   => array( 1 => '<b>join</b>', 2 => array() ),
			'local_currencies' => array( 'usd' => array( 'symbol' => '<i>$</i>', 'rate' => '2' ), 'EUR' => array( 'symbol' => '€', 'rate' => 0 ), 'bad' => array() ),
			'unknown'          => 'ignored',
		)
	);
	eq( array( 7 ), $clean['product_ids'], 'sanitize product IDs' );
	eq( array( 1 => '/launch/' ), $clean['landing_map'], 'sanitize landing paths' );
	eq( array( 1 => 'join' ), $clean['waitlist_goals'], 'sanitize waitlist goals' );
	eq( array( 'USD' => array( 'symbol' => '$', 'rate' => 2.0, 'round' => 'unit' ) ), $clean['local_currencies'], 'sanitize FX table' );
	eq( array(), array_diff( array_keys( $clean ), array_keys( RWGCM_Product_States::defaults() ) ), 'drop unknown settings' );
	exit( 0 );
}

if ( 'fx' === $scenario ) {
	$domain = new WC_Product( 200, array( 'price' => '199', 'domain' => true, 'meta' => array( '_subscription_period' => 'year' ) ) );

	// GBP store retains the original approximate-price calculation.
	$copy = new WC_Product( 201, array( 'price' => '10', 'meta' => array( '_subscription_period' => 'year' ) ) );
	eq( '≈ R199 per year. Approximate price.', RWGCM_Product_States::local_price( $copy ), 'GBP store converts to rounded ZAR' );
	$GLOBALS['visitor'] = 'USD';
	$GLOBALS['country'] = 'US';
	eq( '≈ $239 per year. Approximate price.', render_sc( 'rw_product_price_local', 200 ), 'GBP store converts to USD' );
	$GLOBALS['visitor'] = 'EUR';
	$GLOBALS['country'] = 'DE';
	eq( '≈ €239 per year. Approximate price.', RWGCM_Product_States::local_price( $domain ), 'GBP store converts to EUR' );
	$GLOBALS['country'] = 'GB';
	eq( '', RWGCM_Product_States::local_price( $domain ), 'GB visitor sees no approximation' );
	$GLOBALS['country'] = '';
	eq( '', RWGCM_Product_States::local_price( $domain ), 'unknown country sees no approximation' );

	// Staging: ZAR is the store currency. A domain product has no price book.
	$GLOBALS['country'] = 'ZA';
	$GLOBALS['visitor'] = 'ZAR';
	$GLOBALS['options']['woocommerce_currency'] = 'ZAR';
	$GLOBALS['real_pricing'] = true;
	eq( false, RWGCM_Product_States::has_book( $domain ), 'ZAR store domain has no price book or conversion' );
	eq( null, RWGCM_Exchange::prices_for_product( $domain, 'ZAR' ), 'exchange does not convert into the store currency' );
	eq( '', RWGCM_Product_States::local_price( $domain ), 'ZAR store price is already local' );
	eq( '', render_sc( 'rw_product_price_local', 200 ), 'ZAR shortcode omits approximate price' );

	$GLOBALS['options']['rwgcm_pricing'] = array(
		'enabled' => 1,
		'rules'   => array(
			array( 'country' => 'ZA', 'type' => 'percent', 'value' => -15, 'active' => 1 ),
		),
	);
	RWGCM_Pricing_Resolution::flush_request_cache();
	$ruled = RWGCM_Exchange::ruled_store_prices( $domain );
	check( is_array( $ruled ) && abs( (float) $ruled['active'] - 169.15 ) < 0.001, 'real Geo Commerce rule produces a ZAR store price' );
	eq( false, RWGCM_Product_States::has_book( $domain ), 'ruled ZAR price is still not a price book' );
	eq( null, RWGCM_Exchange::prices_for_product( $domain, 'ZAR' ), 'ruled ZAR price is not a converted price' );
	check( abs( (float) $domain->get_price() - 169.15 ) < 0.001, 'displayed domain price includes the ZAR rule' );
	eq( '', RWGCM_Product_States::local_price( $domain ), 'ruled ZAR domain price has no approximate line' );
	eq( 'ZAR 169.15', RWGCM_Product_States::price_amount( $domain ), 'main price remains the ruled ZAR price' );

	$dv = new WC_Product( 210, array( 'type' => 'variable', 'children' => array( 211 ) ) );
	new WC_Product( 211, array( 'parent' => 210, 'price' => '149', 'meta' => array( '_subscription_period' => 'year' ) ) );
	eq( '', RWGCM_Product_States::local_price( $dv ), 'variable ZAR domain has no approximate line' );

	$GLOBALS['visitor'] = 'zar';
	$GLOBALS['options']['woocommerce_currency'] = 'zar';
	eq( '', RWGCM_Product_States::local_price( $domain ), 'currency comparison is case-insensitive' );

	// A ZAR store visitor who wants USD gets a cross-converted amount, not ZAR treated as GBP.
	$GLOBALS['options']['woocommerce_currency'] = 'ZAR';
	$GLOBALS['options']['rwgcm_pricing']['enabled'] = 0;
	RWGCM_Pricing_Resolution::flush_request_cache();
	$GLOBALS['country'] = 'US';
	$GLOBALS['visitor'] = 'USD';
	$zar = new WC_Product( 220, array( 'price' => '224.50' ) );
	eq( '≈ $12 one-off payment. Approximate price.', RWGCM_Product_States::local_price( $zar ), 'ZAR store cross-converts to a different visitor currency' );

	$GLOBALS['options']['woocommerce_currency'] = 'AUD';
	eq( '', RWGCM_Product_States::local_price( $zar ), 'no approximation without a rate from the store currency' );

	// Existing price-book and conversion suppression remains.
	$GLOBALS['options']['woocommerce_currency'] = 'GBP';
	$GLOBALS['country'] = 'ZA';
	$GLOBALS['visitor'] = 'ZAR';
	$GLOBALS['active']  = 'ZAR';
	$book = new WC_Product( 230, array( 'price' => '10', 'meta' => array( '_rwgcm_price_book' => array( 'ZAR' => array( 'regular' => '199' ) ) ) ) );
	eq( '', RWGCM_Product_States::local_price( $book ), 'fixed price book suppresses approximation' );
	$GLOBALS['active'] = 'GBP';
	eq( '', RWGCM_Product_States::local_price( $book ), 'visitor-currency price book suppresses approximation' );

	$converted = new WC_Product( 240, array( 'price' => '10' ) );
	$GLOBALS['options']['rwgcm_exchange_settings'] = array(
		'mode' => 'auto', 'source' => 'manual', 'provider' => 'ecb', 'api_key' => '', 'rounding' => 'none', 'markup' => '0',
	);
	$GLOBALS['options']['rwgcm_exchange_rates'] = array( 'base' => 'GBP', 'rates' => array( 'ZAR' => '22.1' ) );
	$GLOBALS['active'] = 'ZAR';
	check( RWGCM_Product_States::has_book( $converted ), 'real Geo Commerce conversion is recognised' );
	eq( '', RWGCM_Product_States::local_price( $converted ), 'converted price suppresses approximation' );

	$GLOBALS['active'] = '';
	eq( '', RWGCM_Product_States::local_price( $soon ), 'coming-soon product has no approximation' );
	eq( '', RWGCM_Product_States::local_price( $free ), 'free product has no approximation' );
	eq( '≈ R199 per month. Approximate price.', RWGCM_Product_States::local_price( $variable ), 'variable product uses cheapest variation' );
	exit( 0 );
}

// Configured through the WordPress option or filters.
eq( array( 101, 102, 110 ), RWGCM_Product_States::product_ids(), 'configured product IDs' );
eq( array( 101 => '/launch/' ), RWGCM_Product_States::landing_map(), 'configured landing map' );
eq( array( 102 => 'launch-list' ), RWGCM_Product_States::waitlist_goals(), 'configured waitlist goals' );
eq( 10, count( $GLOBALS['sc'] ), 'all ten shortcodes registered' );

$GLOBALS['current'] = 102;
eq( false, apply_filters( 'woocommerce_is_purchasable', true, $soon ), 'selected coming-soon product is not purchasable' );
eq( false, apply_filters( 'woocommerce_variation_is_purchasable', true, $soonvar ), 'variation inherits parent scope' );
eq( true, apply_filters( 'woocommerce_is_purchasable', true, $soon2 ), 'unselected product remains purchasable' );
eq( 'price', apply_filters( 'woocommerce_get_price_html', 'price', $soon2 ), 'unselected price unchanged' );
eq( '', render_sc( 'rw_product_state', 103 ), 'unselected shortcode is empty' );
eq( 'soon', render_sc( 'rw_product_state', 102 ), 'state shortcode' );
eq( 'Coming soon', render_sc( 'rw_product_state_label', 102 ), 'state label shortcode' );
eq( 'Join the waitlist', render_sc( 'rw_product_cta_label', 102 ), 'waitlist label' );
eq( 'https://shop.test/contact/?goal=launch-list', render_sc( 'rw_product_cta_url', 102 ), 'configured waitlist URL' );
eq( 'https://shop.test/contact/?goal=launch-list', render_sc( 'rw_product_cta_url', 113 ), 'variation uses parent waitlist goal' );
check( false !== strpos( apply_filters( 'woocommerce_get_price_html', 'price', $soon ), 'Coming soon' ), 'coming-soon price replaced' );
eq( false, apply_filters( 'woocommerce_product_is_on_sale', true, $soon ), 'coming-soon sale disabled' );
check( false !== strpos( apply_filters( 'woocommerce_loop_add_to_cart_link', 'buy', $soon ), 'goal=launch-list' ), 'loop button links to waitlist' );
eq( array(), apply_filters( 'rank_math/snippet/rich_snippet_product_entity', array( 'offers' => 1 ) ), 'unavailable offer removed from schema' );
eq( array( 'rw-ps-state-soon' ), apply_filters( 'body_class', array() ), 'body class added' );

$GLOBALS['current'] = 101;
eq( 'https://shop.test/launch/', RWGCM_Product_States::landing_url( 101 ), 'configured landing URL' );
eq( false, apply_filters( 'rank_math/sitemap/entry', array( 'loc' => 'x' ), 'post', (object) array( 'ID' => 101 ) ), 'redirected product omitted from sitemap' );
eq( '', RWGCM_Product_States::landing_url( 2388 ), 'former site-specific ID has no landing page' );
eq( 'GBP 10', render_sc( 'rw_product_price_amount', 101 ), 'price amount shortcode' );
eq( '≈ R199 one-off payment. Approximate price.', render_sc( 'rw_product_price_local', 101 ), 'configured FX shortcode' );
eq( 'Welcome', render_sc( 'rw_product_tagline', 101 ), 'tagline shortcode' );
eq( 'Domains &amp; Hosting', render_sc( 'rw_product_category', 101 ), 'category shortcode escaped' );

$GLOBALS['current'] = 110;
check( false !== strpos( apply_filters( 'the_content', 'Description' ), 'id="rw-plans"' ), 'variable product plans appended' );
eq( 'per month · starting price', render_sc( 'rw_product_price_period', 110 ), 'variable period' );

ob_start();
RWGCM_Product_States::render_styles();
$css = ob_get_clean();
check( false !== strpos( $css, '.rw-ps-pill' ), 'generic styles rendered' );
eq( false, strpos( $css, '#rw-ps-price' ), 'site-specific template styles off by default' );
add_filter( 'rwgcm_product_states_template_styles', static function () { return true; } );
add_filter( 'rwgcm_product_states_css', static function ( $css ) { return $css . '</style><script>'; } );
ob_start();
RWGCM_Product_States::render_styles();
$css = ob_get_clean();
check( false !== strpos( $css, '#rw-ps-price' ), 'template styles can be enabled' );
eq( 1, substr_count( $css, '</style>' ), 'filtered CSS cannot close the style element' );

add_filter( 'rwgcm_product_states_landing_map', static function () { return array( 101 => '/draft/' ); }, 20 );
add_filter( 'rw_ps_landing_map', static function () { return array( 101 => '/draft/' ); }, 20 );
eq( '', RWGCM_Product_States::landing_url( 101 ), 'unpublished landing page is not used' );

add_filter( 'rwgcm_product_states_enabled', static function () { return false; } );
$GLOBALS['current'] = 102;
eq( true, apply_filters( 'woocommerce_is_purchasable', true, $soon ), 'runtime disable filter stops overrides' );
eq( '', render_sc( 'rw_product_state', 102 ), 'runtime disable filter stops shortcodes' );
