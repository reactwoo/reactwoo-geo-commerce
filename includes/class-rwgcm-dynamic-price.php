<?php
/**
 * Compatible [rw_price] shortcode and the renderer for the rw-product-price Elementor tag.
 *
 * Uses WooCommerce's filtered product getters, so Geo Commerce currency and price-book
 * filters apply. Output matches the former rw-dynamic-price mu-plugin.
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic product price.
 */
final class RWGCM_Dynamic_Price {

	const SHORTCODE = 'rw_price';
	const TAG       = 'rw-product-price';

	/** @var bool */
	private static $shortcode_initialized = false;

	/**
	 * The former mu-plugin provides both entry points while it remains installed.
	 *
	 * @return bool
	 */
	public static function legacy_loaded() {
		return function_exists( 'rw_dynamic_price_render' );
	}

	/**
	 * Register the shortcode unless another implementation already owns it.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$shortcode_initialized ) {
			return;
		}
		self::$shortcode_initialized = true;
		if ( self::legacy_loaded() || shortcode_exists( self::SHORTCODE ) ) {
			return;
		}
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register the Elementor tag after the existing Geo Commerce dynamic tags.
	 *
	 * @param object $tags Elementor dynamic tags manager.
	 * @return void
	 */
	public static function register_dynamic_tag( $tags ) {
		if ( ! is_object( $tags ) || ! method_exists( $tags, 'register' ) ) {
			return;
		}
		if ( self::legacy_loaded() ) {
			return; // The mu-plugin registers the tag on the same Elementor action.
		}
		if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) {
			return;
		}

		$existing = null;
		if ( method_exists( $tags, 'get_tag_info' ) ) {
			$existing = $tags->get_tag_info( self::TAG );
		} elseif ( method_exists( $tags, 'get_tags' ) ) {
			$all      = $tags->get_tags();
			$existing = is_array( $all ) && ! empty( $all[ self::TAG ] ) ? $all[ self::TAG ] : null;
		}
		if ( $existing ) {
			return;
		}

		// An existing legacy class is left untouched; the migrated tag has its own class name.
		require_once RWGCM_PATH . 'includes/integrations/elementor/class-rwgcm-elementor-dynamic-price.php';
		$tags->register( new RWGCM_Elementor_Dynamic_Price() );
	}

	/**
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render(
			shortcode_atts(
				array(
					'id'     => 0,
					'field'  => 'display',
					'period' => '',
					'free'   => 'Free',
					'prefix' => '',
					'suffix' => '',
				),
				$atts,
				self::SHORTCODE
			)
		);
	}

	public static function render( $args ) {
		$a = wp_parse_args( $args, array( 'id' => 0, 'field' => 'display', 'period' => '', 'free' => 'Free', 'prefix' => '', 'suffix' => '' ) );
		if ( ! function_exists( 'wc_get_product' ) ) { return ''; }
		$p = wc_get_product( absint( $a['id'] ) );
		if ( ! $p ) { return ''; }
		$fmt = static function ( $n ) {
			$n = (float) $n;
			$dec = ( abs( $n - round( $n ) ) < 0.005 ) ? 0 : wc_get_price_decimals();
			return wc_price( $n, array( 'decimals' => $dec ) );
		};
		$field = $a['field'];
		if ( 'from' === $field && $p->is_type( array( 'variable', 'variable-subscription' ) ) ) {
			$price = (float) $p->get_variation_price( 'min', true );
			$reg   = $price;
		} else {
			$price = (float) $p->get_price();
			$reg   = (float) $p->get_regular_price();
		}
		$sale = $p->is_on_sale() && $reg > $price;
		switch ( $field ) {
		case 'regular': $amount = $reg; break;
		case 'sale': $amount = $sale ? $price : $reg; break;
		default: $amount = $price;
		}
		if ( $amount <= 0 && in_array( $field, array( 'display', 'price', 'from' ), true ) ) {
			$out = esc_html( $a['free'] );
		} elseif ( 'display' === $field && $sale ) {
			$out = '<del>' . $fmt( $reg ) . '</del> ' . $fmt( $price ) . self::kses( $a['period'] );
		} else {
			$out = $fmt( $amount ) . self::kses( $a['period'] );
		}
		return self::kses( $a['prefix'] ) . $out . self::kses( $a['suffix'] );
	}

	/** Allow only light inline markup (e.g. a tick span, &nbsp;) in prefix/suffix/period. */
	public static function kses( $s ) {
		return wp_kses( (string) $s, array( 'span' => array(), 'b' => array(), 'strong' => array(), 'em' => array(), 'br' => array() ) );
	}

}
