<?php
/**
 * RG-15 notice fixes (run with: php tests/test-notice-fixes.php).
 *
 * 1. Commerce admin screens register through rwgc_register_app_route() on Geo Core 1.9.6+,
 *    and only use the deprecated rw_geo_register_app_route() when the new name is missing.
 * 2. The Visitor Weather Facets dynamic tag no longer declares a control named 'fallback',
 *    which clashed with Elementor's own Tag::register_advanced_section() 'fallback'.
 *    Text saved under the old key is still shown.
 *
 * The route scenarios run in subprocesses (argument: --route=new|old|none) because a
 * PHP function cannot be undefined between scenarios.
 *
 * @package ReactWoo_Geo_Commerce
 */

namespace Elementor\Core\DynamicTags {
	class Tag {
		public $controls = array();
		public $settings = array();

		/**
		 * Mirrors Elementor: settings section, subclass controls, then the advanced section.
		 */
		final protected function init_controls() {
			$this->register_controls();
			$this->register_advanced_section();
		}

		protected function register_controls() {}

		/**
		 * Same control names as Elementor\Core\DynamicTags\Tag::register_advanced_section() (4.4.x).
		 */
		protected function register_advanced_section() {
			$this->add_control( 'before', array() );
			$this->add_control( 'after', array() );
			$this->add_control( 'fallback', array() );
		}

		public function add_control( $id, $args ) {
			if ( isset( $this->controls[ $id ] ) ) {
				$GLOBALS['rw_notices'][] = 'Cannot redeclare control with same name "' . $id . '"';
				return;
			}
			$this->controls[ $id ] = $args;
		}

		public function get_settings( $setting = null ) {
			if ( null === $setting ) {
				return $this->settings;
			}
			return isset( $this->settings[ $setting ] ) ? $this->settings[ $setting ] : null;
		}

		public function build() {
			$this->init_controls();
		}
	}
}

namespace Elementor {
	class Controls_Manager {
		const TEXT   = 'text';
		const SELECT = 'select';
	}
}

namespace Elementor\Modules\DynamicTags {
	class Module {
		const TEXT_CATEGORY = 'text';
	}
}

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', __DIR__ . '/' );
	}

	$GLOBALS['rw_notices'] = array();
	$GLOBALS['rw_calls']   = array();
	$GLOBALS['rw_facets']  = array();

	function __( $text, $domain = 'default' ) { // phpcs:ignore
		unset( $domain );
		return $text;
	}
	function esc_html( $text ) { // phpcs:ignore
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
	function wp_parse_args( $args, $defaults ) { // phpcs:ignore
		return array_merge( $defaults, $args );
	}
	function current_user_can( $cap ) { // phpcs:ignore
		unset( $cap );
		return true;
	}
	function sanitize_key( $key ) { // phpcs:ignore
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
	function add_submenu_page() { // phpcs:ignore
		$GLOBALS['rw_calls'][] = 'add_submenu_page';
		return 'add_submenu_page';
	}
	function __return_true() { // phpcs:ignore
		return true;
	}

	$route_mode = '';
	foreach ( $argv as $arg ) {
		if ( 0 === strpos( $arg, '--route=' ) ) {
			$route_mode = substr( $arg, 8 );
		}
	}
	if ( 'new' === $route_mode || 'old' === $route_mode ) {
		/**
		 * Stand-in for Geo Core's deprecated alias.
		 */
		function rw_geo_register_app_route( $args ) { // phpcs:ignore
			unset( $args );
			$GLOBALS['rw_calls'][] = 'rw_geo';
			return 'rw_geo';
		}
	}
	if ( 'new' === $route_mode ) {
		/**
		 * Stand-in for Geo Core 1.9.6+ rwgc_register_app_route().
		 */
		function rwgc_register_app_route( $args ) { // phpcs:ignore
			unset( $args );
			$GLOBALS['rw_calls'][] = 'rwgc';
			return 'rwgc';
		}
	}

	class RWGCM_Weather_Affinity {
		public static function get_visitor_facets() {
			return $GLOBALS['rw_facets'];
		}
		public static function format_facet_value_label( $slug ) {
			return ucfirst( $slug );
		}
	}

	require_once dirname( __DIR__ ) . '/includes/class-rwgcm-admin.php';

	if ( '' !== $route_mode ) {
		$m = new ReflectionMethod( 'RWGCM_Admin', 'register_app_route' );
		$m->setAccessible( true );
		$m->invoke( null, array( 'menu_slug' => 'rwgcm-pricing', 'label' => 'Rules', 'callback' => '__return_true' ) );
		echo implode( ',', $GLOBALS['rw_calls'] );
		exit( 0 );
	}

	require_once dirname( __DIR__ ) . '/includes/integrations/elementor/class-rwgcm-elementor-visitor-weather-facets.php';

	$passed = 0;
	$failed = 0;
	function rg15_assert( $label, $ok ) {
		global $passed, $failed;
		if ( $ok ) {
			++$passed;
			echo "PASS: {$label}\n";
			return;
		}
		++$failed;
		echo "FAIL: {$label}\n";
	}

	function rg15_route_calls( $mode ) {
		$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --route=' . escapeshellarg( $mode );
		return trim( (string) shell_exec( $cmd ) );
	}

	rg15_assert( 'Geo Core 1.9.6+: only rwgc_register_app_route() is called', 'rwgc' === rg15_route_calls( 'new' ) );
	rg15_assert( 'older Geo Core: falls back to rw_geo_register_app_route()', 'rw_geo' === rg15_route_calls( 'old' ) );
	rg15_assert( 'no Geo Core route API: falls back to add_submenu_page()', 'add_submenu_page' === rg15_route_calls( 'none' ) );

	$tag = new RWGCM_Elementor_Visitor_Weather_Facets();
	$tag->build();
	rg15_assert( 'building the Visitor Weather Facets tag raises no "Cannot redeclare control" notice', array() === $GLOBALS['rw_notices'] );
	rg15_assert( 'the tag declares rwgcm_facets_fallback', isset( $tag->controls['rwgcm_facets_fallback'] ) );
	rg15_assert( 'Elementor keeps its own advanced fallback control', isset( $tag->controls['fallback'] ) );

	$render = function ( $settings, $facets ) use ( $tag ) {
		$tag->settings    = $settings;
		$GLOBALS['rw_facets'] = $facets;
		ob_start();
		$tag->render();
		return ob_get_clean();
	};

	rg15_assert( 'no facets: the renamed control text is shown', 'No weather today' === $render( array( 'rwgcm_facets_fallback' => 'No weather today' ), array() ) );
	rg15_assert( 'no facets: text saved under the old fallback key is still shown', 'Saved before rename' === $render( array( 'fallback' => 'Saved before rename' ), array() ) );
	rg15_assert( 'no facets: the renamed control wins over the old key', 'New' === $render( array( 'rwgcm_facets_fallback' => 'New', 'fallback' => 'Old' ), array() ) );
	rg15_assert( 'no facets and no text: output stays empty', '' === $render( array(), array() ) );
	rg15_assert( 'with facets: facet labels are shown, not the fallback', 'Sunny' === $render( array( 'rwgcm_facets_fallback' => 'x', 'separator' => ', ' ), array( 'sunny' ) ) );

	echo "\n{$passed} passed, {$failed} failed\n";
	exit( $failed > 0 ? 1 : 0 );
}
