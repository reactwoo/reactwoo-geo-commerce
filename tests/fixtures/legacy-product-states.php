<?php
/**
 * Test double for the former rw-product-states mu-plugin.
 */
const RW_PS_COMING_SOON_TAG = 'coming-soon';
function rw_ps_state( $product = null ) { return 'buy'; } // phpcs:ignore
add_filter( 'woocommerce_is_purchasable', static function ( $ok ) { return $ok; } );
add_shortcode( 'rw_product_state', static function () { return 'legacy'; } );
