<?php
/**
 * Plugin Name: ReactWoo Dynamic Price
 * Description: Live WooCommerce product prices (Geo Commerce currency/price-book aware) for pages: [rw_price] shortcode and an Elementor dynamic tag "RW Product Price" usable in V4 atomic paragraph/heading/button.
 * Version: 1.0.0
 * Author: ReactWoo
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Render a product price.
 * field: display (sale shows struck-through regular) | price | regular | sale | from (variable min)
 * Price 0 => $free text (default "Free"), no period.
 */
function rw_dynamic_price_render( $args ) {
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
		$out = '<del>' . $fmt( $reg ) . '</del> ' . $fmt( $price ) . rw_dynamic_price_kses( $a['period'] );
	} else {
		$out = $fmt( $amount ) . rw_dynamic_price_kses( $a['period'] );
	}
	return rw_dynamic_price_kses( $a['prefix'] ) . $out . rw_dynamic_price_kses( $a['suffix'] );
}

/** Allow only light inline markup (e.g. a tick span, &nbsp;) in prefix/suffix/period. */
function rw_dynamic_price_kses( $s ) {
	return wp_kses( (string) $s, array( 'span' => array(), 'b' => array(), 'strong' => array(), 'em' => array(), 'br' => array() ) );
}

add_shortcode( 'rw_price', static function ( $atts ) {
	return rw_dynamic_price_render( shortcode_atts( array( 'id' => 0, 'field' => 'display', 'period' => '', 'free' => 'Free', 'prefix' => '', 'suffix' => '' ), $atts, 'rw_price' ) );
} );

add_action( 'elementor/dynamic_tags/register', static function ( $tags ) {
	if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) { return; }
	if ( ! class_exists( 'RW_Dynamic_Price_Tag' ) ) {
		class RW_Dynamic_Price_Tag extends \Elementor\Core\DynamicTags\Tag {
			public function get_name() { return 'rw-product-price'; }
			public function get_title() { return 'RW Product Price'; }
			public function get_group() { return 'site'; }
			public function get_categories() { return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY ); }
			protected function register_controls() {
				$this->add_control( 'product_id', array( 'label' => 'Product ID', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '' ) );
				$this->add_control( 'field', array( 'label' => 'Field', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'display', 'options' => array( 'display' => 'Display (sale strikes regular)', 'price' => 'Current price', 'regular' => 'Regular', 'sale' => 'Sale', 'from' => 'From (variable min)' ) ) );
				$this->add_control( 'period', array( 'label' => 'Period', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '' ) );
				$this->add_control( 'prefix', array( 'label' => 'Prefix', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '' ) );
				$this->add_control( 'free', array( 'label' => 'Text when 0', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => 'Free' ) );
			}
			public function render() {
				$s = $this->get_settings();
				echo rw_dynamic_price_render( array( 'id' => $s['product_id'] ?? 0, 'field' => $s['field'] ?? 'display', 'period' => $s['period'] ?? '', 'prefix' => $s['prefix'] ?? '', 'free' => ( isset( $s['free'] ) && '' !== $s['free'] ) ? $s['free'] : 'Free' ) ); // phpcs:ignore
			}
		}
	}
	$tags->register( new RW_Dynamic_Price_Tag() );
} );
