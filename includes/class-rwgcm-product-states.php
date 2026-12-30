<?php
/**
 * Configurable product states, product shortcodes, landing redirects and approximate local prices.
 *
 * Migrated from the rw-product-states mu-plugin. Disabled unless configured.
 *
 * WordPress option `rwgcm_product_states` (array), also settable through WP-CLI:
 *
 * - `enabled`          null (default): enable automatically when any list below is non-empty.
 *                      true: enable product states even with empty lists. false: disable everything.
 * - `product_ids`      array()     Product IDs. Empty means every product when the feature is enabled;
 *                                  otherwise only these products and their variations are affected.
 * - `landing_map`      array()     Product ID => local landing-page path, e.g. array( 123 => '/landing/' ).
 * - `waitlist_goals`   array()     Product ID => contact-form goal, used as /contact/?goal=...
 * - `local_currencies` array()     Currency => array( 'symbol' => '$', 'rate' => 1.2, 'round' => 'unit'|'r99' ).
 *                                  Rates convert from GBP. 'r99' rounds to the nearest 100 minus 1.
 * - `template_styles`  false (default). Set true to output the reactwoo.com Elementor template CSS.
 * - `base_currency`    'GBP' (default). Currency that the local_currencies rates convert from.
 *
 * Filters replace the corresponding stored value:
 *
 * - `rwgcm_product_states_enabled`          ( bool|null $enabled )
 * - `rwgcm_product_states_product_ids`      ( int[] $product_ids )
 * - `rwgcm_product_states_landing_map`      ( array $map )       also legacy `rw_ps_landing_map`
 * - `rwgcm_product_states_waitlist_goals`   ( array $goals )     also legacy `rw_ps_waitlist_goals`
 * - `rwgcm_product_states_local_currencies` ( array $table )     also legacy `rw_ps_local_currencies`
 * - `rwgcm_product_states_base_currency`    ( string $currency )
 * - `rwgcm_product_states_template_styles`  ( bool $enabled )
 * - `rwgcm_product_states_css`              ( string $css )
 *
 * Add filters before Geo Commerce boots (`plugins_loaded`, priority 20), for example in a
 * must-use plugin or a plugin's main file. Stored options need no code.
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opt-in product availability and product-page helpers.
 */
final class RWGCM_Product_States {

	const OPTION_KEY      = 'rwgcm_product_states';
	const COMING_SOON_TAG = 'coming-soon';

	/** @var bool */
	private static $registered = false;

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'          => null,
			'product_ids'      => array(),
			'landing_map'      => array(),
			'waitlist_goals'   => array(),
			'local_currencies' => array(),
			'template_styles'  => false,
			'base_currency'    => 'GBP',
		);
	}

	/**
	 * Register the sanitized option.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'rwgcm_product_states_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * @param mixed $value Stored settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ) {
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		$value = array_merge( self::defaults(), array_intersect_key( $value, self::defaults() ) );
		$out   = self::defaults();
		$out['enabled']          = self::sanitize_switch( $value['enabled'] );
		$out['product_ids']      = self::sanitize_list( 'product_ids', $value['product_ids'] );
		$out['landing_map']      = self::sanitize_list( 'landing_map', $value['landing_map'] );
		$out['waitlist_goals']   = self::sanitize_list( 'waitlist_goals', $value['waitlist_goals'] );
		$out['local_currencies'] = self::sanitize_list( 'local_currencies', $value['local_currencies'] );
		$out['template_styles']  = true === self::sanitize_switch( $value['template_styles'] );
		$base                    = is_string( $value['base_currency'] ) ? strtoupper( trim( $value['base_currency'] ) ) : '';
		$out['base_currency']    = preg_match( '/^[A-Z]{3}$/', $base ) ? $base : 'GBP';
		return $out;
	}

	/**
	 * @param mixed $value Switch value.
	 * @return bool|null
	 */
	private static function sanitize_switch( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}
		if ( ! is_scalar( $value ) ) {
			return false;
		}
		return in_array( $value, array( true, 1, '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * @param string $key Option sub-key.
	 * @return mixed
	 */
	private static function stored( $key ) {
		$all      = get_option( self::OPTION_KEY, array() );
		$defaults = self::defaults();
		return is_array( $all ) && array_key_exists( $key, $all ) ? $all[ $key ] : $defaults[ $key ];
	}

	/**
	 * @param string $key   List name.
	 * @param mixed  $value Raw list.
	 * @return array
	 */
	private static function sanitize_list( $key, $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $id => $item ) {
			if ( 'product_ids' === $key ) {
				if ( is_numeric( $item ) && (int) $item > 0 ) {
					$out[] = (int) $item;
				}
				continue;
			}
			if ( 'local_currencies' === $key ) {
				$code = strtoupper( trim( (string) $id ) );
				if ( ! preg_match( '/^[A-Z]{3}$/', $code ) || ! is_array( $item ) || ! isset( $item['symbol'], $item['rate'] ) ) {
					continue;
				}
				if ( ! is_string( $item['symbol'] ) || ! is_numeric( $item['rate'] ) || ! is_finite( (float) $item['rate'] ) || (float) $item['rate'] <= 0 ) {
					continue;
				}
				$round         = isset( $item['round'] ) && 'r99' === $item['round'] ? 'r99' : 'unit';
				$out[ $code ] = array(
					'symbol' => sanitize_text_field( $item['symbol'] ),
					'rate'   => (float) $item['rate'],
					'round'  => $round,
				);
				continue;
			}
			if ( ! is_numeric( $id ) || (int) $id <= 0 || ! is_string( $item ) ) {
				continue;
			}
			if ( 'landing_map' === $key ) {
				$path = trim( $item );
				// Local paths only: no scheme, host, query, fragment or traversal.
				if ( ! preg_match( '#^/?[A-Za-z0-9_\-/%]+$#D', $path ) || false !== strpos( $path, '//' ) ) {
					continue;
				}
				$out[ (int) $id ] = '/' . trim( $path, '/' ) . '/';
			} elseif ( 'waitlist_goals' === $key ) {
				$goal = sanitize_text_field( $item );
				if ( '' !== $goal ) {
					$out[ (int) $id ] = $goal;
				}
			}
		}
		return 'product_ids' === $key ? array_values( array_unique( $out ) ) : $out;
	}

	/**
	 * The legacy mu-plugin owns this feature while it is still installed.
	 *
	 * @return bool
	 */
	public static function legacy_loaded() {
		if ( defined( 'RW_PS_COMING_SOON_TAG' ) ) {
			return true;
		}
		foreach ( array( 'rw_ps_state', 'rw_ps_landing_map', 'rw_ps_local_price', 'rw_ps_has_book', 'rw_ps_product' ) as $fn ) {
			if ( function_exists( $fn ) ) {
				return true;
			}
		}
		if ( function_exists( 'shortcode_exists' ) && shortcode_exists( 'rw_product_state' ) && ! self::$registered ) {
			return true;
		}
		return false;
	}

	/**
	 * @return bool
	 */
	public static function is_enabled() {
		$enabled = self::sanitize_switch( apply_filters( 'rwgcm_product_states_enabled', self::stored( 'enabled' ) ) );
		if ( null !== $enabled ) {
			return $enabled;
		}
		return (bool) ( self::product_ids() || self::landing_map() || self::waitlist_goals() || self::local_currencies() );
	}

	/**
	 * @return bool
	 */
	private static function active() {
		return ! self::legacy_loaded() && self::is_enabled();
	}

	/**
	 * @return int[]
	 */
	public static function product_ids() {
		return self::sanitize_list( 'product_ids', apply_filters( 'rwgcm_product_states_product_ids', self::stored( 'product_ids' ) ) );
	}

	/**
	 * @return array<int, string>
	 */
	public static function landing_map() {
		$value = apply_filters( 'rwgcm_product_states_landing_map', self::stored( 'landing_map' ) );
		return self::sanitize_list( 'landing_map', apply_filters( 'rw_ps_landing_map', $value ) );
	}

	/**
	 * @return array<int, string>
	 */
	public static function waitlist_goals() {
		$value = apply_filters( 'rwgcm_product_states_waitlist_goals', self::stored( 'waitlist_goals' ) );
		return self::sanitize_list( 'waitlist_goals', apply_filters( 'rw_ps_waitlist_goals', $value ) );
	}

	/**
	 * @return array<string, array{symbol: string, rate: float, round: string}>
	 */
	public static function local_currencies() {
		$value = apply_filters( 'rwgcm_product_states_local_currencies', self::stored( 'local_currencies' ) );
		return self::sanitize_list( 'local_currencies', apply_filters( 'rw_ps_local_currencies', $value ) );
	}

	/**
	 * Whether this feature may change the given product.
	 *
	 * @param mixed $product Product, ID or null.
	 * @return bool
	 */
	public static function applies_to( $product = null ) {
		if ( ! self::active() ) {
			return false;
		}
		$p = self::product( $product );
		if ( ! $p ) {
			return false;
		}
		$ids = self::product_ids();
		return ! $ids || in_array( (int) self::parent_id( $p ), $ids, true ) || in_array( (int) $p->get_id(), $ids, true );
	}

	/**
	 * Register hooks once, only when configured and the legacy mu-plugin is absent.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$registered || self::legacy_loaded() || ! self::is_enabled() ) {
			return;
		}
		self::$registered = true;

		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'filter_purchasable' ), 99, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'filter_variation_purchasable' ), 99, 2 );
		add_filter( 'woocommerce_product_is_on_sale', array( __CLASS__, 'filter_on_sale' ), 99, 2 );
		add_filter( 'woocommerce_sale_flash', array( __CLASS__, 'filter_sale_flash' ), 99, 3 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_price_html' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_subscriptions_product_price_string', array( __CLASS__, 'filter_subscription_price' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_get_stock_html', array( __CLASS__, 'filter_stock_html' ), 99, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'filter_loop_button' ), 99, 2 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_summary' ), 30 );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_filter( 'body_class', array( __CLASS__, 'filter_body_class' ) );
		add_action( 'wp_head', array( __CLASS__, 'render_styles' ) );
		add_filter( 'rank_math/snippet/rich_snippet_product_entity', array( __CLASS__, 'filter_schema' ), 99 );
		if ( self::landing_map() ) {
			add_action( 'template_redirect', array( __CLASS__, 'redirect_landing' ), 1 );
			add_filter( 'rank_math/sitemap/entry', array( __CLASS__, 'filter_sitemap_entry' ), 10, 3 );
			add_action( 'init', array( __CLASS__, 'flush_sitemap' ), 99 );
		}

		$shortcodes = array(
			'rw_product_state'        => 'state',
			'rw_product_state_label'  => 'state_label',
			'rw_product_cta_label'    => 'cta_label',
			'rw_product_cta_url'      => 'cta_url',
			'rw_product_note'         => 'note',
			'rw_product_price_amount' => 'price_amount',
			'rw_product_price_period' => 'price_period',
			'rw_product_price_local'  => 'local_price',
			'rw_product_tagline'      => 'tagline',
			'rw_product_category'     => 'category',
		);
		foreach ( $shortcodes as $tag => $method ) {
			if ( 'local_price' === $method && ! self::local_currencies() ) {
				continue;
			}
			if ( function_exists( 'shortcode_exists' ) && shortcode_exists( $tag ) ) {
				continue;
			}
			add_shortcode(
				$tag,
				static function ( $atts ) use ( $method, $tag ) {
					$atts = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), $tag );
					$id   = is_numeric( $atts['id'] ) ? absint( $atts['id'] ) : 0;
					$p    = self::product( $id ? $id : null );
					if ( ! $p || ! self::applies_to( $p ) ) {
						return '';
					}
					$out = self::$method( $p );
					return 'cta_url' === $method ? esc_url( $out ) : esc_html( $out );
				}
			);
		}
	}

	public static function product( $product = null ) {
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		if ( is_numeric( $product ) && $product ) {
			return wc_get_product( (int) $product );
		}
		global $product;
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		$id = get_the_ID();
		if ( ! $id || 'product' !== get_post_type( $id ) ) {
			$id = RWGCM_Query_Guard::queried_object_id();
		}
		return ( $id && 'product' === get_post_type( $id ) ) ? wc_get_product( $id ) : null;
	}

	public static function parent_id( WC_Product $p ) {
		return $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
	}

	public static function is_coming_soon( $product ) {
		$p = self::product( $product );
		return $p ? has_term( self::COMING_SOON_TAG, 'product_tag', self::parent_id( $p ) ) : false;
	}

	public static function state( $product = null ) {
		$p = self::product( $product );
		if ( ! $p ) {
			return 'unavailable';
		}
		if ( self::is_coming_soon( $p ) ) {
			return 'soon';
		}
		// External products with a product URL (e.g. WordPress.org) are free downloads, not "unavailable".
		if ( $p->is_type( 'external' ) && '' !== (string) $p->get_product_url() ) {
			return 'free';
		}
		if ( ! $p->is_purchasable() || ! $p->is_in_stock() ) {
			return 'unavailable';
		}
		if ( ! $p->is_type( array( 'variable', 'variable-subscription' ) ) && 0.0 === (float) $p->get_price() ) {
			return 'free';
		}
		return 'buy';
	}

	public static function is_variable( WC_Product $p ) {
		return $p->is_type( array( 'variable', 'variable-subscription' ) );
	}

	public static function rwcc_blocks( WC_Product $p ) {
		if ( ! class_exists( 'RWCC_Product_Copy' ) || ! method_exists( 'RWCC_Product_Copy', 'blocks' ) ) {
			return array();
		}
		$type = strtolower( str_replace( '-', '_', (string) get_post_meta( self::parent_id( $p ), '_rw_cloud_product_type', true ) ) );
		return 'decision_cloud' === $type ? (array) RWCC_Product_Copy::blocks() : array();
	}

	public static function filter_purchasable( $ok, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $ok;
		}
		return self::is_coming_soon( $product ) ? false : $ok;
	}

	public static function filter_variation_purchasable( $ok, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $ok;
		}
		return self::is_coming_soon( $product ) ? false : $ok;
	}

	public static function pill( $state ) {
		$labels = array( 'soon' => 'Coming soon', 'unavailable' => 'Currently unavailable' );
		return '<span class="rw-ps-pill rw-ps-pill--' . esc_attr( $state ) . '">' . esc_html( $labels[ $state ] ) . '</span>';
	}

	public static function hidden_price_state( $product ) {
		if ( ! self::applies_to( $product ) ) {
			return '';
		}
		$p = self::product( $product );
		if ( ! $p ) {
			return '';
		}
		$s = self::state( $p );
		return in_array( $s, array( 'soon', 'unavailable' ), true ) ? $s : '';
	}

	public static function filter_on_sale( $on, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $on;
		}
		return self::hidden_price_state( $product ) ? false : $on;
	}

	public static function filter_sale_flash( $html, $post, $product ) {
		if ( ! self::applies_to( $product ) ) {
			return $html;
		}
		return self::hidden_price_state( $product ) ? '' : $html;
	}

	public static function filter_price_html( $html, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $html;
		}
		$s = self::hidden_price_state( $product );
		if ( $s ) {
			return self::pill( $s );
		}
		if ( $product instanceof WC_Product && 'free' === self::state( $product ) ) {
			return '<span class="rw-ps-free">Free</span>';
		}
		return $html;
	}

	public static function filter_subscription_price( $html, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $html;
		}
		$s = self::hidden_price_state( $product );
		return $s ? self::pill( $s ) : $html;
	}

	public static function filter_stock_html( $html, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $html;
		}
		return self::hidden_price_state( $product ) ? '' : $html;
	}

	public static function filter_loop_button( $html, $product ) {
		if ( ! $product instanceof WC_Product || ! self::applies_to( $product ) ) {
			return $html;
		}
		$s = self::hidden_price_state( $product );
		if ( ! $s ) {
			return $html;
		}
		return sprintf( '<a href="%s" class="button rw-ps-loop-button">%s</a>', esc_url( self::cta_url( $product ) ), esc_html( self::cta_label( $product ) ) );
	}

	public static function render_summary() {
		if ( ! self::applies_to() ) {
			return;
		}
		$p = self::product();
		if ( ! $p || ! self::hidden_price_state( $p ) ) {
			return;
		}
		printf( '<div class="rw-ps-summary"><p>%s</p><a class="button alt" href="%s">%s</a></div>', esc_html( self::note( $p ) ), esc_url( self::cta_url( $p ) ), esc_html( self::cta_label( $p ) ) );
	}

	public static function cta_label( $product = null ) {
		$p = self::product( $product );
		$s = self::state( $p );
		if ( 'soon' === $s ) {
			return 'Join the waitlist';
		}
		if ( 'unavailable' === $s ) {
			return 'Ask about availability';
		}
		if ( 'free' === $s ) {
			if ( $p && $p->is_type( 'external' ) ) {
				$btn = trim( (string) $p->get_button_text() );
				return '' !== $btn ? $btn : 'Download from WordPress.org';
			}
			return 'Download free';
		}
		return ( $p && self::is_variable( $p ) ) ? 'Choose a plan' : 'Buy now';
	}

	public static function cta_url( $product = null ) {
		$p = self::product( $product );
		$s = self::state( $p );
		if ( 'soon' === $s ) {
			$goals = self::waitlist_goals();
			$id    = $p ? self::parent_id( $p ) : 0;
			return isset( $goals[ $id ] ) ? home_url( '/contact/?goal=' . rawurlencode( $goals[ $id ] ) ) : home_url( '/contact/' );
		}
		if ( 'unavailable' === $s || ! $p ) {
			return home_url( '/contact/' );
		}
		if ( 'free' === $s && $p->is_type( 'external' ) ) {
			$url = (string) $p->get_product_url();
			return '' !== $url ? $url : home_url( '/contact/' );
		}
		if ( self::is_variable( $p ) ) {
			return '#rw-plans';
		}
		return add_query_arg( array( 'add-to-cart' => $p->get_id(), 'quantity' => 1 ), wc_get_checkout_url() );
	}

	public static function note( $product = null ) {
		$notes = array(
			'buy'         => 'Secure checkout',
			'free'        => 'Free checkout · no card needed',
			'soon'        => 'Not on sale yet. We will tell you when it launches.',
			'unavailable' => 'This product cannot be bought right now.',
		);
		return $notes[ self::state( $product ) ];
	}

	public static function state_label( $product = null ) {
		$labels = array( 'buy' => 'Available now', 'free' => 'Free download', 'soon' => 'Coming soon', 'unavailable' => 'Currently unavailable' );
		return $labels[ self::state( $product ) ];
	}

	public static function price_source( WC_Product $p ) {
		if ( ! self::is_variable( $p ) ) {
			return $p;
		}
		$best = null;
		foreach ( $p->get_children() as $cid ) {
			$v = wc_get_product( $cid );
			if ( ! $v || ! $v->is_purchasable() || ! $v->is_in_stock() || '' === $v->get_price() ) {
				continue;
			}
			if ( ! $best || (float) $v->get_price() < (float) $best->get_price() ) {
				$best = $v;
			}
		}
		return $best ? $best : $p;
	}

	public static function has_book( $p ) {
		if ( ! $p instanceof WC_Product || ! function_exists( 'get_woocommerce_currency' ) ) {
			return false;
		}
		$cur  = get_woocommerce_currency();
		$book = $p->get_meta( '_rwgcm_price_book' );
		if ( is_array( $book ) && isset( $book[ $cur ]['regular'] ) && '' !== (string) $book[ $cur ]['regular'] ) {
			return true;
		}
		// Converted price present or active for the visitor's (active) currency.
		if ( class_exists( 'RWGCM_Exchange', false ) && method_exists( 'RWGCM_Exchange', 'prices_for_product' ) ) {
			$converted = RWGCM_Exchange::prices_for_product( $p, $cur );
			if ( is_array( $converted ) && isset( $converted['active'] ) && '' !== (string) $converted['active'] ) {
				return true;
			}
		}
		return false;
	}

	public static function money( $amount, $p = null ) {
		$amount   = (float) $amount;
		$decimals = ( abs( $amount - round( $amount ) ) < 0.001 ) ? 0 : 2;
		$args     = array( 'decimals' => $decimals );
		if ( $p instanceof WC_Product && ! self::has_book( $p ) ) {
			$store = (string) get_option( 'woocommerce_currency' );
			if ( '' !== $store && function_exists( 'get_woocommerce_currency' ) && get_woocommerce_currency() !== $store ) {
				$args['currency'] = $store;
			}
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
	}

	public static function period_text( WC_Product $v ) {
		$period   = $v->get_meta( '_subscription_period' );
		$interval = (int) $v->get_meta( '_subscription_period_interval' );
		if ( ! $period ) {
			return 'one-off payment';
		}
		return $interval > 1 ? sprintf( 'every %d %ss', $interval, $period ) : 'per ' . $period;
	}

	public static function price_amount( $product = null ) {
		$p = self::product( $product );
		if ( ! $p ) {
			return '';
		}
		$src = self::price_source( $p );
		return self::money( $src->get_price(), $src );
	}

	public static function price_period( $product = null ) {
		$p = self::product( $product );
		if ( ! $p ) {
			return '';
		}
		if ( 'free' === self::state( $p ) ) {
			return 'free';
		}
		$t = self::period_text( self::price_source( $p ) );
		return self::is_variable( $p ) && count( $p->get_children() ) > 1 ? $t . ' · starting price' : $t;
	}

	/**
	 * Normalize a currency code.
	 *
	 * @param mixed $code Currency code.
	 * @return string
	 */
	private static function currency_code( $code ) {
		return is_string( $code ) ? strtoupper( trim( $code ) ) : '';
	}

	/**
	 * The store's base currency, unaffected by Geo Commerce visitor-currency filters.
	 *
	 * @return string
	 */
	public static function store_currency() {
		$store = self::currency_code( get_option( 'woocommerce_currency', '' ) );
		if ( '' === $store && class_exists( 'RWGCM_Price_Book_Currency', false ) ) {
			$store = self::currency_code( RWGCM_Price_Book_Currency::base_currency() );
		}
		return '' !== $store ? $store : 'GBP';
	}

	public static function local_price( $product = null ) {
		if ( ! self::applies_to( $product ) ) {
			return '';
		}
		$p = self::product( $product );
		if ( ! $p || 'buy' !== self::state( $p ) || ! function_exists( 'rwgc_get_visitor_country' ) ) {
			return '';
		}
		$country  = strtoupper( (string) rwgc_get_visitor_country() );
		$currency = function_exists( 'rwgc_get_visitor_currency' ) ? strtoupper( trim( (string) rwgc_get_visitor_currency() ) ) : '';
		$table    = self::local_currencies();
		if ( ! $country || 'GB' === $country || ! isset( $table[ $currency ] ) ) {
			return '';
		}
		$src = self::price_source( $p );
		if ( self::has_book( $src ) ) {
			return ''; // Geo Commerce price book or converted price: the main price is already local.
		}

		// A price book for the visitor currency is also final if the active currency differs.
		$book = $src->get_meta( '_rwgcm_price_book' );
		if ( is_array( $book ) ) {
			foreach ( $book as $code => $entry ) {
				if ( self::currency_code( (string) $code ) === $currency && is_array( $entry ) && isset( $entry['regular'] ) && '' !== (string) $entry['regular'] ) {
					return '';
				}
			}
		}

		/*
		 * The store price, including a Geo Commerce rule in the store currency
		 * (RWGCM_Exchange::ruled_store_prices()), is already the visitor's price
		 * when the visitor currency equals the store currency. Exchange conversion
		 * deliberately returns null in that case, so has_book() cannot detect it.
		 */
		$store = self::store_currency();
		if ( $store === $currency ) {
			return '';
		}

		$base = self::currency_code( apply_filters( 'rwgcm_product_states_base_currency', self::stored( 'base_currency' ) ) );
		if ( '' === $base ) {
			$base = 'GBP';
		}
		$amount = (float) $src->get_price();
		$c      = $table[ $currency ];
		if ( $store === $base ) {
			$raw = $amount * $c['rate'];
		} elseif ( isset( $table[ $store ] ) ) {
			// Both rates are relative to the table's base currency: cross-convert.
			$raw = $amount / $table[ $store ]['rate'] * $c['rate'];
		} else {
			return ''; // No valid rate from this store currency.
		}
		$val = 'r99' === $c['round'] ? max( 0, round( $raw / 100 ) * 100 - 1 ) : round( $raw );
		return sprintf( '≈ %s%s %s. Approximate price.', $c['symbol'], number_format( $val ), self::period_text( $src ) );
	}

	public static function tagline( $product = null ) {
		$p = self::product( $product );
		if ( ! $p ) {
			return '';
		}
		$t = trim( wp_strip_all_tags( $p->get_short_description() ) );
		if ( '' === $t ) {
			// First paragraph of the description (headings skipped).
			if ( preg_match( '#<p[^>]*>(.*?)</p>#is', wpautop( $p->get_description() ), $m ) ) {
				$t = trim( wp_strip_all_tags( $m[1] ) );
			} elseif ( $blocks = self::rwcc_blocks( $p ) ) {
				$t = (string) $blocks[0]['body'];
			}
		}
		return html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	}

	public static function category( $product = null ) {
		$p = self::product( $product );
		if ( ! $p ) {
			return '';
		}
		$terms = get_the_terms( self::parent_id( $p ), 'product_cat' );
		return ( $terms && ! is_wp_error( $terms ) ) ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
	}

	public static function filter_content( $content ) {
		if ( ! is_singular( 'product' ) || ! self::applies_to( RWGCM_Query_Guard::queried_object_id() ) ) {
			return $content;
		}
		if ( ! is_singular( 'product' ) || ! in_the_loop() && ! did_action( 'elementor/theme/before_do_single' ) ) {
			return $content;
		}
		$p = self::product( RWGCM_Query_Guard::queried_object_id() );
		if ( ! $p || (int) get_the_ID() !== $p->get_id() ) {
			return $content;
		}
		$blocks = self::rwcc_blocks( $p );
		if ( $blocks && false === strpos( $content, 'rw-ps-copy' ) ) {
			$cards = '';
			foreach ( $blocks as $bl ) {
				$cards .= '<div class="rw-ps-copy__card"><h3>' . esc_html( $bl['title'] ) . '</h3><p>' . esc_html( $bl['body'] ) . '</p></div>';
			}
			$content .= '<div class="rw-ps-copy">' . $cards . '</div>';
		}
		if ( ! self::is_variable( $p ) || 'buy' !== self::state( $p ) ) {
			return $content;
		}
		$rows = '';
		foreach ( $p->get_children() as $cid ) {
			$v = wc_get_product( $cid );
			if ( ! $v || ! $v->is_purchasable() || ! $v->is_in_stock() || '' === $v->get_price() ) {
				continue;
			}
			$attrs = array_filter( array_map( function ( $val ) {
				return html_entity_decode( (string) $val, ENT_QUOTES, 'UTF-8' );
			}, $v->get_variation_attributes( false ) ) );
			$url   = add_query_arg( array( 'add-to-cart' => $v->get_id(), 'quantity' => 1 ), wc_get_checkout_url() );
			$rows .= sprintf(
				'<div class="rw-plan"><span class="rw-plan__name">%s</span><span class="rw-plan__price">%s <small>%s</small></span><a class="rw-plan__buy" href="%s">Buy</a></div>',
				esc_html( implode( ' · ', array_map( 'ucfirst', $attrs ) ) ),
				esc_html( self::money( $v->get_price(), $v ) ),
				esc_html( self::period_text( $v ) ),
				esc_url( $url )
			);
		}
		if ( ! $rows ) {
			return $content;
		}
		return $content . '<div id="rw-plans" class="rw-plans"><h3 class="rw-plans__title">Plans</h3>' . $rows . '</div>';
	}

	public static function filter_body_class( $classes ) {
		if ( ! is_singular( 'product' ) || ! self::applies_to( RWGCM_Query_Guard::queried_object_id() ) ) {
			return $classes;
		}
		if ( is_singular( 'product' ) ) {
			$p = self::product( RWGCM_Query_Guard::queried_object_id() );
			if ( $p ) {
				$classes[] = 'rw-ps-state-' . self::state( $p );
				if ( self::is_variable( $p ) ) {
					$classes[] = 'rw-ps-variable';
				}
			}
		}
		return $classes;
	}

	public static function render_styles() {
		if ( ! self::active() || ! is_woocommerce() ) {
			return;
		}
		$css = ''
			. '.rw-ps-pill{display:inline-block;width:auto;padding:6px 12px;border-radius:18px;font-size:11px;font-weight:600;letter-spacing:.4px;line-height:1.4;text-transform:uppercase;vertical-align:middle}'
			. '.rw-ps-pill--soon{background:#33254f;color:#c8a7ff}.rw-ps-pill--unavailable{background:#f1f2f5;color:#4a4f5c}'
			. '.rw-ps-summary{margin:8px 0 24px}.rw-ps-summary p{margin:0 0 14px}'
			. '.rw-ps-copy{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:0 0 8px}'
			. '.rw-ps-copy__card{border:1px solid #e6e8ee;border-radius:16px;padding:22px;background:#fff}'
			. '.rw-ps-copy__card h3{margin:0 0 8px;font-family:Inter,sans-serif;font-size:18px;font-weight:600;line-height:1.3;color:#11121a}.rw-ps-copy__card p{margin:0;font-size:15px;line-height:1.6;color:#4a4f5c}'
			. '@media(max-width:767px){.rw-ps-copy{grid-template-columns:minmax(0,1fr)}}'
		// Plans table.
			. '.rw-plans{margin-top:32px;border:1px solid #e6e8ee;border-radius:16px;overflow:hidden;background:#fff}'
			. '.rw-plans__title{margin:0;padding:18px 20px;font-family:Montserrat,sans-serif;font-size:20px;font-weight:700;color:#11121a;border-bottom:1px solid #e6e8ee}'
			. '.rw-plan{display:flex;align-items:center;gap:16px;padding:14px 20px;border-bottom:1px solid #e6e8ee;font-size:15px}'
			. '.rw-plan__name{flex:1;font-weight:600;color:#11121a}.rw-plan__price{font-weight:700;color:#11121a}.rw-plan__price small{font-weight:400;color:#666a73}'
			. '.rw-plan__buy{background:#090a0f;color:#fff !important;font-size:12px;font-weight:600;text-transform:uppercase;padding:10px 16px;border-radius:8px;text-decoration:none}'
			. '.rw-plans__note{margin:0;padding:12px 20px;font-size:13px;color:#666a73}'
			. '@media(max-width:767px){.rw-plan{flex-wrap:wrap}.rw-plan__name{flex:1 1 100%}}'
			. '';

		$template_styles = self::sanitize_switch( apply_filters( 'rwgcm_product_states_template_styles', self::stored( 'template_styles' ) ) );
		if ( true === $template_styles ) {
			$template = ''
			// Elementor single-product template (_cssid hooks).
				. 'body.rw-ps-state-soon #rw-ps-price,body.rw-ps-state-unavailable #rw-ps-price,body.rw-ps-state-soon #rw-ps-local,body.rw-ps-state-unavailable #rw-ps-local{display:none}'
				. 'body.rw-ps-state-soon #rw-ps-price-label,body.rw-ps-state-unavailable #rw-ps-price-label{display:none}body.rw-ps-state-free #rw-ps-price-label{display:none}'
				. 'body:not(.rw-ps-state-soon):not(.rw-ps-state-unavailable) #rw-ps-avail-label{display:none}'
				. '#rw-ps-local:empty,#rw-ps-tagline:empty{display:none}'
				. '#rw-ps-state-pill{background:#dff7ee !important;color:#0e6b4d !important}'
				. 'body.rw-ps-state-free #rw-ps-state-pill{background:#eef0ff !important;color:#7d4dff !important}'
				. 'body.rw-ps-state-soon #rw-ps-state-pill{background:#33254f !important;color:#c8a7ff !important}'
				. 'body.rw-ps-state-unavailable #rw-ps-state-pill{background:#f1f2f5 !important;color:#4a4f5c !important}'
				. 'body.rw-ps-state-soon #rw-ps-cta-main{background:#7d4dff !important;border-color:#7d4dff !important;color:#fff !important}'
				. '.single-product .elementor-widget-theme-post-content{font-family:Inter,sans-serif;color:#666a73;font-size:16px;line-height:1.65}'
				. '.single-product .elementor-widget-theme-post-content h1,.single-product .elementor-widget-theme-post-content h2{font-family:Montserrat,sans-serif;font-size:28px;line-height:1.25;font-weight:700;color:#11121a;margin:36px 0 12px;text-transform:none}'
				. '.single-product .elementor-widget-theme-post-content h1:first-child{display:none}'
				. '.single-product .elementor-widget-theme-post-content h3{font-family:Inter,sans-serif;font-size:20px;line-height:1.3;font-weight:600;color:#11121a;margin:28px 0 10px}'
				. '.single-product .elementor-widget-theme-post-content p{margin:0 0 14px}'
				. '.single-product .elementor-widget-theme-post-content ul{margin:0 0 18px;padding-left:22px}.single-product .elementor-widget-theme-post-content li{margin:0 0 6px}'
				. '@media(max-width:767px){.single-product .elementor-widget-theme-post-content h1,.single-product .elementor-widget-theme-post-content h2{font-size:24px}}'
				. '';
			$css .= $template;
		}
		$css = apply_filters( 'rwgcm_product_states_css', $css );
		if ( is_string( $css ) && '' !== $css ) {
			// Prevent a filtered stylesheet from closing the style element.
			$css = (string) preg_replace( '/[<>]/', '', $css );
			echo '<style id="rw-product-states">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Angle brackets removed above.
		}
	}

	public static function landing_url( $product_id ) {
		if ( ! self::active() ) {
			return '';
		}
		$map = self::landing_map();
		if ( empty( $map[ $product_id ] ) ) {
			return '';
		}
		$ids = self::product_ids();
		if ( $ids && ! in_array( (int) $product_id, $ids, true ) ) {
			return '';
		}
		$page = get_page_by_path( trim( $map[ $product_id ], '/' ) );
		return ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : '';
	}

	public static function redirect_landing() {
		if ( is_admin() || is_preview() || is_customize_preview() || ! is_singular( 'product' ) || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview_id'] ) ) {
			return;
		}
		$target = self::landing_url( RWGCM_Query_Guard::queried_object_id() );
		if ( ! $target ) {
			return;
		}
		$args  = array_diff_key( wp_unslash( $_GET ), array_flip( array( 'add-to-cart', 'quantity', 'p', 'product', 'post_type' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect preserves public query parameters.
		$clean = array();
		foreach ( $args as $key => $value ) {
			if ( is_string( $value ) || is_int( $value ) ) {
				$clean[ $key ] = rawurlencode( (string) $value );
			}
		}
		wp_safe_redirect( $clean ? add_query_arg( $clean, $target ) : $target, 301, 'ReactWoo product landing' );
		exit;
	}

	public static function filter_sitemap_entry( $url, $type, $post ) {
		if ( 'post' === $type && is_object( $post ) && isset( $post->ID ) && 'product' === get_post_type( (int) $post->ID ) && self::landing_url( (int) $post->ID ) ) {
			return false;
		}
		return $url;
	}

	public static function filter_schema( $entity ) {
		if ( ! is_singular( 'product' ) || ! self::applies_to( RWGCM_Query_Guard::queried_object_id() ) ) {
			return $entity;
		}
		if ( is_singular( 'product' ) && self::hidden_price_state( RWGCM_Query_Guard::queried_object_id() ) ) {
			unset( $entity['offers'] );
		}
		return $entity;
	}

	public static function flush_sitemap() {
		if ( ! self::active() || ! self::landing_map() ) {
			return;
		}
		$ver = '2026-10-11-2';
		if ( get_option( 'rw_ps_sitemap_flushed' ) === $ver || ! class_exists( '\RankMath\Sitemap\Cache' ) || ! method_exists( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) {
			return;
		}
		\RankMath\Sitemap\Cache::invalidate_storage();
		update_option( 'rw_ps_sitemap_flushed', $ver, false );
	}

}
