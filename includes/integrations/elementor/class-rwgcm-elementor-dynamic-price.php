<?php
/**
 * Elementor dynamic tag — RW Product Price (rw-product-price).
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a live product price in Elementor.
 */
class RWGCM_Elementor_Dynamic_Price extends \Elementor\Core\DynamicTags\Tag {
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
		echo RWGCM_Dynamic_Price::render( array( 'id' => $s['product_id'] ?? 0, 'field' => $s['field'] ?? 'display', 'period' => $s['period'] ?? '', 'prefix' => $s['prefix'] ?? '', 'free' => ( isset( $s['free'] ) && '' !== $s['free'] ) ? $s['free'] : 'Free' ) ); // phpcs:ignore
	}
}
