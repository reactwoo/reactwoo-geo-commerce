<?php
namespace {
/**
 * [rw_price] and rw-product-price migration tests (run with: php tests/test-dynamic-price.php).
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! isset( $argv[1] ) ) {
	function run_case( $scenario ) { // phpcs:ignore
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $out, $code );
		return array( $code, implode( "\n", $out ) );
	}
	$failed = 0;
	$total  = 0;
	list( $c1, $legacy ) = run_case( 'legacy' );
	list( $c2, $new )    = run_case( 'new' );
	foreach ( array( 'legacy' => array( $c1, $legacy ), 'new' => array( $c2, $new ) ) as $name => $result ) {
		if ( $result[0] ) {
			echo "FAIL {$name}\n", $result[1], "\n";
			exit( 1 );
		}
	}
	$a = json_decode( $legacy, true );
	$b = json_decode( $new, true );
	if ( ! is_array( $a ) || ! is_array( $b ) ) {
		echo "FAIL: invalid output\n", $legacy, "\n", $new, "\n";
		exit( 1 );
	}
	foreach ( $a as $key => $value ) {
		++$total;
		if ( ! array_key_exists( $key, $b ) || $b[ $key ] !== $value ) {
			++$failed;
			echo "FAIL: {$key}\nlegacy: ", json_encode( $value ), "\nnew: ", json_encode( $b[ $key ] ?? null ), "\n";
		}
	}
	if ( count( $a ) !== count( $b ) ) {
		++$failed;
		echo "FAIL: output case counts differ\n";
	}
	echo 'Parity: ', $total, ' output and registration cases compared with the original mu-plugin.', "\n";

	foreach ( array( 'double', 'double-reverse', 'shortcode', 'tag', 'function', 'kses', 'class', 'late', 'no-elementor', 'no-woocommerce' ) as $scenario ) {
		list( $code, $out ) = run_case( $scenario );
		$n = 0;
		foreach ( explode( "\n", $out ) as $line ) {
			if ( 0 === strpos( $line, 'PASS: ' ) ) {
				++$n;
			} elseif ( '' !== $line ) {
				echo $line, "\n";
			}
		}
		$total += $n;
		echo ( $code ? 'FAIL ' : 'OK ' ), $scenario, ' (', $n, " checks)\n";
		if ( $code ) {
			++$failed;
		}
	}
	echo $total, ' checks, ', $failed, " failures.\n";
	exit( $failed ? 1 : 0 );
}

}
namespace Elementor\Core\DynamicTags {
	abstract class Base_Tag {}
	abstract class Tag extends Base_Tag {
		public $settings = array();
		public $controls = array();
		public function get_settings() { return $this->settings; }
		protected function add_control( $name, $args ) { $this->controls[ $name ] = $args; }
		public function controls() {
			$this->register_controls();
			return $this->controls;
		}
	}
	class Manager {
		public $tags = array();
		public $registrations = array();
		public function register( Base_Tag $tag ) {
			$this->tags[ $tag->get_name() ]         = array(
				'class'    => get_class( $tag ),
				'instance' => $tag,
			);
			$this->registrations[ $tag->get_name() ] = ( $this->registrations[ $tag->get_name() ] ?? 0 ) + 1;
		}
		public function get_tag_info( $name ) { return $this->tags[ $name ] ?? null; }
	}
}
namespace Elementor\Modules\DynamicTags {
	class Module {
		const TEXT_CATEGORY = 'text';
	}
}
namespace Elementor {
	class Controls_Manager {
		const TEXT   = 'text';
		const SELECT = 'select';
	}
}

namespace {
	$scenario = $argv[1];
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'RWGCM_PATH', dirname( __DIR__ ) . '/' );
	error_reporting( E_ALL );
	set_error_handler(
		static function ( $no, $str, $file, $line ) {
			throw new \ErrorException( $str, 0, $no, $file, $line );
		}
	);

	$GLOBALS['hooks']    = array();
	$GLOBALS['sc']       = array();
	$GLOBALS['currency'] = 'GBP';
	$GLOBALS['decimals'] = 2;
	$GLOBALS['done']     = array();

	function add_action( $hook, $cb, $priority = 10, $accepted = 1 ) { // phpcs:ignore
		$GLOBALS['hooks'][ $hook ][ $priority ][] = $cb;
	}
	function do_action( $hook, ...$args ) { // phpcs:ignore
		$GLOBALS['done'][ $hook ] = ( $GLOBALS['done'][ $hook ] ?? 0 ) + 1;
		$hooks = $GLOBALS['hooks'][ $hook ] ?? array();
		ksort( $hooks );
		foreach ( $hooks as $list ) {
			foreach ( $list as $cb ) {
				call_user_func_array( $cb, $args );
			}
		}
	}
	function did_action( $hook ) { return $GLOBALS['done'][ $hook ] ?? 0; } // phpcs:ignore
	function hook_count( $hook ) { // phpcs:ignore
		$n = 0;
		foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $list ) {
			$n += count( $list );
		}
		return $n;
	}
	function add_shortcode( $tag, $cb ) { $GLOBALS['sc'][ $tag ] = $cb; } // phpcs:ignore
	function shortcode_exists( $tag ) { return array_key_exists( $tag, $GLOBALS['sc'] ); } // phpcs:ignore
	function wp_parse_args( $args, $defaults = array() ) { // phpcs:ignore
		if ( is_object( $args ) ) {
			$args = get_object_vars( $args );
		} elseif ( is_string( $args ) ) {
			parse_str( $args, $result );
			$args = $result ? $result : array();
		} else {
			$args = (array) $args;
		}
		return is_array( $defaults ) ? array_merge( $defaults, $args ) : $args;
	}
	function shortcode_atts( $pairs, $atts, $shortcode = '' ) { // phpcs:ignore
		$atts = (array) $atts;
		$out  = array();
		foreach ( $pairs as $name => $default ) {
			$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
		}
		return $out;
	}
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); } // phpcs:ignore
	function absint( $v ) { return abs( (int) $v ); } // phpcs:ignore
	function wp_kses( $s, $allowed ) { // phpcs:ignore
		// Enforce the allow-list passed by the renderer.
		return preg_replace_callback(
			'/<\\/?([a-z0-9]+)\\b[^>]*>/i',
			static function ( $m ) use ( $allowed ) {
				$tag = strtolower( $m[1] );
				if ( ! array_key_exists( $tag, $allowed ) ) {
					return '';
				}
				return '</' === substr( $m[0], 0, 2 ) ? '</' . $tag . '>' : '<' . $tag . '>';
			},
			$s
		);
	}
	function wc_get_price_decimals() { return $GLOBALS['decimals']; } // phpcs:ignore
	function wc_price( $n, $args = array() ) { // phpcs:ignore
		$symbols  = array( 'GBP' => '&pound;', 'ZAR' => 'R', 'USD' => '$', 'EUR' => '&euro;', 'JPY' => '&yen;' );
		$currency = $GLOBALS['currency'];
		$amount   = number_format( (float) abs( $n ), $args['decimals'] ?? wc_get_price_decimals() );
		$price    = 'JPY' === $currency || 'EUR' === $currency ? $amount . ' ' . $symbols[ $currency ] : $symbols[ $currency ] . $amount;
		return '<span class="woocommerce-Price-amount amount"><bdi>' . ( $n < 0 ? '-' : '' ) . $price . '</bdi></span>';
	}

	class Test_Price_Product {
		public $price;
		public $regular;
		public $sale;
		public $type;
		public $min;
		public $calls = array();

		public function __construct( $price, $regular = null, $sale = false, $type = 'simple', $min = '0' ) {
			$this->price   = $price;
			$this->regular = null === $regular ? $price : $regular;
			$this->sale    = $sale;
			$this->type    = $type;
			$this->min     = $min;
		}
		public function is_type( $type ) { return in_array( $this->type, (array) $type, true ); }
		public function get_price() {
			// Simulate Geo Commerce filters already applied to WooCommerce getters.
			$factor = array( 'GBP' => 1, 'ZAR' => 20, 'USD' => 1.25, 'EUR' => 1.2, 'JPY' => 190 )[ $GLOBALS['currency'] ];
			return is_numeric( $this->price ) && 1 !== $factor ? (float) $this->price * $factor : $this->price;
		}
		public function get_regular_price() {
			$factor = array( 'GBP' => 1, 'ZAR' => 20, 'USD' => 1.25, 'EUR' => 1.2, 'JPY' => 190 )[ $GLOBALS['currency'] ];
			return is_numeric( $this->regular ) && 1 !== $factor ? (float) $this->regular * $factor : $this->regular;
		}
		public function is_on_sale() { return $this->sale; }
		public function get_variation_price( $which = 'min', $for_display = false ) {
			$this->calls[] = array( $which, $for_display );
			return $this->min;
		}
	}

	$GLOBALS['products'] = array(
		1  => new Test_Price_Product( '49' ),
		2  => new Test_Price_Product( '19.95' ),
		3  => new Test_Price_Product( '29', '49', true ),
		4  => new Test_Price_Product( '0' ),
		5  => new Test_Price_Product( '' ),
		6  => new Test_Price_Product( '-5' ),
		7  => new Test_Price_Product( '30', '30', true, 'variable', '12.50' ),
		8  => new Test_Price_Product( '8', '10', true, 'variable-subscription', '7.99' ),
		9  => new Test_Price_Product( '10', '10', false, 'variable', '0' ),
		10 => new Test_Price_Product( '10', '5', true ),
		11 => new Test_Price_Product( '10.004' ),
		12 => new Test_Price_Product( '10.006' ),
		13 => new Test_Price_Product( '1234.5' ),
		14 => new Test_Price_Product( '0', '49', true ),
	);
	if ( 'no-woocommerce' !== $scenario ) {
		function wc_get_product( $id ) { return $GLOBALS['products'][ $id ] ?? false; } // phpcs:ignore
	}

	function eq( $expected, $actual, $label ) { // phpcs:ignore
		if ( $expected !== $actual ) {
			echo 'FAIL: ', $label, "\nexpected: ", var_export( $expected, true ), "\nactual: ", var_export( $actual, true ), "\n";
			exit( 1 );
		}
		echo 'PASS: ', $label, "\n";
	}
	function render_tag( $manager, array $settings ) { // phpcs:ignore
		$tag           = $manager->tags['rw-product-price']['instance'];
		$tag->settings = $settings;
		ob_start();
		$tag->render();
		return ob_get_clean();
	}
	function load_new() { // phpcs:ignore
		require_once RWGCM_PATH . 'includes/class-rwgcm-dynamic-price.php';
		RWGCM_Dynamic_Price::init();
		RWGCM_Dynamic_Price::init();
		require_once RWGCM_PATH . 'includes/integrations/elementor/class-rwgcm-elementor.php';
		if ( empty( $GLOBALS['elementor_hooked'] ) ) {
			$GLOBALS['elementor_hooked'] = true;
			add_action( 'elementor/dynamic_tags/register', array( 'RWGCM_Elementor', 'register_dynamic_tags' ) );
		}
	}
	function load_legacy() { require_once __DIR__ . '/fixtures/legacy-dynamic-price.php'; } // phpcs:ignore

	$manager = new \Elementor\Core\DynamicTags\Manager();

	if ( 'legacy' === $scenario || 'new' === $scenario ) {
		if ( 'legacy' === $scenario ) {
			load_legacy();
		} else {
			load_new();
		}
		do_action( 'elementor/dynamic_tags/register', $manager );
		$result = array();
		$attributes = array(
			array(),
			array( 'period' => ' / year' ),
			array( 'prefix' => '<span class="tick">✓</span> ', 'suffix' => '<br><strong>today</strong>' ),
			array( 'free' => '<b>No cost</b> & easy', 'prefix' => '<a href="https://evil.test">From</a>', 'suffix' => '<script>x</script>' ),
			array( 'free' => '', 'period' => '<em> per month</em>', 'unknown' => 'ignored' ),
			array( 'free' => '0', 'prefix' => "\u{00A0}", 'suffix' => '<i>x</i>' ),
		);
		foreach ( array( 'GBP' => 2, 'ZAR' => 2, 'USD' => 2, 'EUR' => 3, 'JPY' => 0 ) as $currency => $decimals ) {
			$GLOBALS['currency'] = $currency;
			$GLOBALS['decimals'] = $decimals;
			foreach ( array_merge( array_keys( $GLOBALS['products'] ), array( 0, -1, 999, 'abc', '2' ) ) as $id ) {
				foreach ( array( 'display', 'price', 'regular', 'sale', 'from', 'unknown' ) as $field ) {
					foreach ( $attributes as $index => $attrs ) {
						$atts = array_merge( array( 'id' => $id, 'field' => $field ), $attrs );
						$key  = "{$currency}/{$id}/{$field}/{$index}";
						$result[ 'shortcode/' . $key ] = call_user_func( $GLOBALS['sc']['rw_price'], $atts );
						if ( 0 === $index || 2 === $index || 3 === $index ) {
							$settings = array(
								'product_id' => $id,
								'field'      => $field,
								'period'     => $attrs['period'] ?? '',
								'prefix'     => $attrs['prefix'] ?? '',
								'suffix'     => $attrs['suffix'] ?? '',
							);
							if ( array_key_exists( 'free', $attrs ) ) {
								$settings['free'] = $attrs['free'];
							}
							$result[ 'tag/' . $key ] = render_tag( $manager, $settings );
						}
					}
				}
			}
		}
		$result['shortcode/empty']    = call_user_func( $GLOBALS['sc']['rw_price'], '' );
		$result['shortcode/default']  = call_user_func( $GLOBALS['sc']['rw_price'], array( 'id' => 3 ) );
		$result['tag/empty']          = render_tag( $manager, array() );
		$result['tag/product-only']   = render_tag( $manager, array( 'product_id' => 1 ) );
		$tag                          = $manager->tags['rw-product-price']['instance'];
		$result['metadata']           = array( $tag->get_name(), $tag->get_title(), $tag->get_group(), $tag->get_categories(), $tag->controls() );
		$result['registrations']      = $manager->registrations['rw-product-price'];
		$result['variation calls']    = $GLOBALS['products'][7]->calls[0];

		if ( 'new' === $scenario ) {
			$GLOBALS['currency'] = 'GBP';
			$GLOBALS['decimals'] = 2;
			$expected = array(
				'GBP/3/display/1' => '<del><span class="woocommerce-Price-amount amount"><bdi>&pound;49</bdi></span></del> <span class="woocommerce-Price-amount amount"><bdi>&pound;29</bdi></span> / year',
				'GBP/4/display/0' => 'Free',
				'GBP/999/price/0' => '',
			);
			foreach ( $expected as $key => $value ) {
				if ( $result[ 'shortcode/' . $key ] !== $value ) {
					echo 'FAIL: expected output ', $key, ' ', $result[ 'shortcode/' . $key ];
					exit( 1 );
				}
			}
			if ( 'RWGCM_Elementor_Dynamic_Price' !== get_class( $tag ) || array( 'RWGCM_Dynamic_Price', 'shortcode' ) !== $GLOBALS['sc']['rw_price'] ) {
				echo 'FAIL: migrated implementations were not registered';
				exit( 1 );
			}
		}
		echo json_encode( $result );
		exit( 0 );
	}

	if ( 'no-woocommerce' === $scenario ) {
		load_new();
		do_action( 'elementor/dynamic_tags/register', $manager );
		eq( '', call_user_func( $GLOBALS['sc']['rw_price'], array( 'id' => 1 ) ), 'shortcode without WooCommerce is empty' );
		eq( '', render_tag( $manager, array( 'product_id' => 1 ) ), 'tag without WooCommerce is empty' );
		exit( 0 );
	}

	if ( 'no-elementor' === $scenario ) {
		require_once RWGCM_PATH . 'includes/class-rwgcm-dynamic-price.php';
		RWGCM_Dynamic_Price::init();
		RWGCM_Dynamic_Price::register_dynamic_tag( null );
		RWGCM_Dynamic_Price::register_dynamic_tag( new \stdClass() );
		eq( true, shortcode_exists( 'rw_price' ), 'shortcode works without Elementor' );
		eq( false, class_exists( 'RWGCM_Elementor_Dynamic_Price', false ), 'Elementor tag class is not loaded unnecessarily' );
		exit( 0 );
	}

	$existing_shortcode = null;
	if ( 'double' === $scenario ) {
		load_legacy();
		$existing_shortcode = $GLOBALS['sc']['rw_price'];
		load_new();
	} elseif ( 'double-reverse' === $scenario ) {
		load_new();
		load_legacy();
	} elseif ( 'shortcode' === $scenario ) {
		$existing_shortcode = static function () { return 'existing shortcode'; };
		add_shortcode( 'rw_price', $existing_shortcode );
		load_new();
	} elseif ( 'tag' === $scenario ) {
		class Existing_Price_Tag extends \Elementor\Core\DynamicTags\Tag {
			public function get_name() { return 'rw-product-price'; }
			public function render() { echo 'existing tag'; } // phpcs:ignore
		}
		$existing_tag = new Existing_Price_Tag();
		$manager->register( $existing_tag );
		load_new();
	} elseif ( 'function' === $scenario ) {
		function rw_dynamic_price_render( $args ) { return 'existing function'; } // phpcs:ignore
		load_new();
	} elseif ( 'kses' === $scenario ) {
		function rw_dynamic_price_kses( $s ) { return 'existing kses'; } // phpcs:ignore
		load_new();
	} elseif ( 'class' === $scenario ) {
		class RW_Dynamic_Price_Tag extends \Elementor\Core\DynamicTags\Tag {
			public function get_name() { return 'rw-product-price'; }
		}
		load_new();
	} elseif ( 'late' === $scenario ) {
		require_once RWGCM_PATH . 'includes/class-rwgcm-dynamic-price.php';
		RWGCM_Dynamic_Price::init();
	}

	do_action( 'elementor/dynamic_tags/register', $manager );

	if ( 'late' === $scenario ) {
		eq( false, isset( $manager->tags['rw-product-price'] ), 'tag absent before late Elementor initialization' );
		eval( 'namespace Elementor; class Plugin { public static $instance; public $dynamic_tags; public $widgets_manager; }' );
		\Elementor\Plugin::$instance = new \Elementor\Plugin();
		\Elementor\Plugin::$instance->dynamic_tags = $manager;
		require_once RWGCM_PATH . 'includes/integrations/elementor/class-rwgcm-elementor.php';
		RWGCM_Elementor::init();
		RWGCM_Elementor::init();
		eq( 'RWGCM_Elementor_Dynamic_Price', $manager->tags['rw-product-price']['class'] ?? null, 'late Elementor initialization registers migrated tag' );
	}

	if ( in_array( $scenario, array( 'double' ), true ) ) {
		eq( 1, hook_count( 'elementor/dynamic_tags/register' ) - 1, 'one legacy Elementor registration callback' );
		eq( array( 'rw_price' ), array_keys( $GLOBALS['sc'] ), 'one legacy price shortcode' );
		eq( $existing_shortcode, $GLOBALS['sc']['rw_price'], 'existing legacy shortcode preserved' );
		eq( 'RW_Dynamic_Price_Tag', $manager->tags['rw-product-price']['class'], 'legacy Elementor tag preserved' );
		eq( 1, $manager->registrations['rw-product-price'], 'legacy tag registered once' );
	}
	if ( 'function' === $scenario ) {
		eq( false, shortcode_exists( 'rw_price' ), 'legacy renderer owns registration' );
		eq( false, isset( $manager->tags['rw-product-price'] ), 'legacy renderer prevents duplicate tag' );
		eq( 'existing function', rw_dynamic_price_render( array() ), 'legacy function unchanged' );
		exit( 0 );
	}

	if ( 'shortcode' === $scenario ) {
		eq( 'existing shortcode', call_user_func( $GLOBALS['sc']['rw_price'], array() ), 'custom shortcode not overwritten' );
		eq( 'RWGCM_Elementor_Dynamic_Price', $manager->tags['rw-product-price']['class'], 'missing Elementor tag still provided' );
	} else {
		eq( RWGCM_Dynamic_Price::render( array( 'id' => 3 ) ), call_user_func( $GLOBALS['sc']['rw_price'], array( 'id' => 3 ) ), 'shortcode output unchanged' );
	}

	if ( 'tag' === $scenario ) {
		eq( 'existing tag', render_tag( $manager, array() ), 'existing Elementor tag not overwritten' );
	} else {
		eq( RWGCM_Dynamic_Price::render( array( 'id' => 1 ) ), render_tag( $manager, array( 'product_id' => 1 ) ), 'Elementor output unchanged' );
	}
	eq( 1, $manager->registrations['rw-product-price'], 'Elementor tag registered exactly once' );

	RWGCM_Dynamic_Price::register_dynamic_tag( $manager );
	eq( 1, $manager->registrations['rw-product-price'], 'repeated or late registration does not duplicate tag' );
	eq( 1, hook_count( 'elementor/dynamic_tags/register' ) - ( in_array( $scenario, array( 'double', 'double-reverse' ), true ) ? 1 : 0 ), 'initialization does not duplicate hooks' );

	$plugin = file_get_contents( RWGCM_PATH . 'includes/class-rwgcm-plugin.php' );
	eq( 1, substr_count( $plugin, 'RWGCM_Dynamic_Price::init();' ), 'Geo Commerce bootstrap initializes dynamic price once' );
}
