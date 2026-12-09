<?php
/**
 * Elementor dynamic tag — visitor shopping weather facets.
 *
 * @package ReactWoo_Geo_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outputs current visitor weather facet slugs or labels in Elementor templates.
 */
class RWGCM_Elementor_Visitor_Weather_Facets extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'rwgcm-visitor-weather-facets';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Visitor Weather Facets', 'reactwoo-geo-commerce' );
	}

	/**
	 * @return string
	 */
	public function get_group() {
		return 'woocommerce';
	}

	/**
	 * @return string[]
	 */
	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	/**
	 * @return void
	 */
	protected function register_controls() {
		$this->add_control(
			'format',
			array(
				'label'   => __( 'Format', 'reactwoo-geo-commerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'labels',
				'options' => array(
					'labels' => __( 'Human labels', 'reactwoo-geo-commerce' ),
					'slugs'  => __( 'Facet slugs', 'reactwoo-geo-commerce' ),
				),
			)
		);
		$this->add_control(
			'separator',
			array(
				'label'   => __( 'Separator', 'reactwoo-geo-commerce' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => ', ',
			)
		);
		// Not named 'fallback': Elementor's Tag::register_advanced_section() adds its own
		// 'fallback' control after register_controls(), and a duplicate name is rejected.
		$this->add_control(
			'rwgcm_facets_fallback',
			array(
				'label'   => __( 'When unavailable', 'reactwoo-geo-commerce' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
	}

	/**
	 * Text for when the visitor has no weather facets.
	 *
	 * Reads the renamed control first. Tags saved before the rename stored this
	 * text under 'fallback', which is also Elementor's own Advanced > Fallback key,
	 * so that value is used when the new control is empty. Elementor itself only
	 * applies Advanced > Fallback when the rendered output is empty, so printing
	 * the saved text here keeps the old output, including Before/After wrapping.
	 *
	 * @return string
	 */
	protected function get_unavailable_text() {
		$text = $this->get_settings( 'rwgcm_facets_fallback' );
		if ( ! is_scalar( $text ) || '' === (string) $text ) {
			$text = $this->get_settings( 'fallback' );
		}
		return is_scalar( $text ) ? (string) $text : '';
	}

	/**
	 * @return void
	 */
	public function render() {
		$facets = RWGCM_Weather_Affinity::get_visitor_facets();
		if ( empty( $facets ) ) {
			echo esc_html( $this->get_unavailable_text() );
			return;
		}
		$sep = (string) $this->get_settings( 'separator' );
		if ( 'slugs' === $this->get_settings( 'format' ) ) {
			echo esc_html( implode( $sep, $facets ) );
			return;
		}
		$labels = array();
		foreach ( $facets as $slug ) {
			$labels[] = RWGCM_Weather_Affinity::format_facet_value_label( $slug );
		}
		echo esc_html( implode( $sep, $labels ) );
	}
}
