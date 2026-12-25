<?php
/**
 * Commerce plugin updates.
 *
 * Geo Core's WordPress.org build ships RWGC_Satellite_Updater as a stub, so
 * register() does not offer an update. This class checks the ReactWoo API
 * itself in that case, and when Core is missing or inactive. A real Core
 * updater is still used, once, so the two do not both register.
 *
 * @package ReactWooGeoCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-contained update check for ReactWoo Geo Commerce.
 */
class RWGCM_Updater {

	const SLUG       = 'reactwoo-geo-commerce';
	const CHECK_PATH = '/api/v5/updates/check';
	const CHANNEL    = 'stable';
	const NOTICE     = 'Add your licence key to receive updates.';

	/**
	 * Update-check HTTP timeout. The plugins screen must not block on the old 15s call.
	 */
	const CHECK_TIMEOUT = 8;

	/**
	 * One fresh /updates/check when WordPress is about to download the zip.
	 */
	const DOWNLOAD_CHECK_TIMEOUT = 10;

	/**
	 * License login timeout on the update path. Other API calls keep their own timeout.
	 */
	const LOGIN_TIMEOUT = 10;

	/**
	 * How long a successful check (update or none) is reused. The signed URL is not stored.
	 */
	const OFFER_CACHE_TTL = 3600;

	/**
	 * How long a failed license login is remembered so the plugins screen does not retry it.
	 * Seconds, not minutes: 900 is 15 minutes.
	 */
	const LOGIN_FAIL_TTL = 900;

	/**
	 * Package value stored in update_plugins. Replaced with a new signed URL at download time.
	 */
	const PACKAGE_PLACEHOLDER = 'reactwoo-update://';

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * @var bool
	 */
	private static $using_own = false;

	/**
	 * Parsed update, or null, for this request. Keyed by version and host.
	 *
	 * @var array<string, array<string, string>|null>
	 */
	private static $remote_cache = array();

	/**
	 * @return void
	 */
	public static function reset_for_tests() {
		self::$booted       = false;
		self::$using_own    = false;
		self::$remote_cache = array();
	}

	/**
	 * Drop the in-request offer memo so a test can observe the hour cache.
	 *
	 * @return void
	 */
	public static function clear_request_cache_for_tests() {
		self::$remote_cache = array();
	}

	/**
	 * True when Geo Core's updater will actually perform the check.
	 *
	 * @return bool
	 */
	public static function core_updater_is_real() {
		if ( ! class_exists( 'RWGC_Satellite_Updater', false ) || ! method_exists( 'RWGC_Satellite_Updater', 'register' ) ) {
			return false;
		}
		if ( defined( 'RWGC_DISTRIBUTION' ) && 'wporg' === RWGC_DISTRIBUTION ) {
			return false;
		}
		if ( function_exists( 'rwgc_is_geo_core_active' ) && ! rwgc_is_geo_core_active() ) {
			return false;
		}
		if ( self::method_body_is_empty( 'RWGC_Satellite_Updater', 'register' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * A stub register() is empty, returns immediately, or only unsets its argument.
	 *
	 * @param string $class  Class name.
	 * @param string $method Method name.
	 * @return bool
	 */
	public static function method_body_is_empty( $class, $method ) {
		try {
			if ( ! class_exists( $class, false ) || ! method_exists( $class, $method ) ) {
				return true;
			}
			$ref   = new ReflectionMethod( $class, $method );
			$file  = $ref->getFileName();
			$start = $ref->getStartLine();
			$end   = $ref->getEndLine();
			if ( ! is_string( $file ) || ! is_readable( $file ) || $end < $start ) {
				return true;
			}
			$lines = file( $file );
			if ( ! is_array( $lines ) ) {
				return true;
			}
			$source = implode( '', array_slice( $lines, $start - 1, $end - $start + 1 ) );
			$source = preg_replace( '#/\*.*?\*/#s', '', $source );
			$source = preg_replace( '/\/\/.*$/m', '', (string) $source );
			$source = preg_replace( '/#.*$/m', '', (string) $source );
			$open   = strpos( (string) $source, '{' );
			$close  = strrpos( (string) $source, '}' );
			if ( false === $open || false === $close || $close <= $open ) {
				return true;
			}
			$body = substr( (string) $source, $open + 1, $close - $open - 1 );
			$body = strtolower( (string) preg_replace( '/\s+/', '', $body ) );
			if ( '' === $body || 'return;' === $body || 'returnnull;' === $body ) {
				return true;
			}
			return 1 === preg_match( '/^(unset\([^;]*\);)*(return;|returnnull;)?$/', $body );
		} catch ( Throwable $e ) {
			unset( $e );
			return true;
		}
	}

	/**
	 * Register with Core's updater, or install Commerce's own hooks.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'admin_notices', array( __CLASS__, 'maybe_notice' ) );

		if ( self::core_updater_is_real() ) {
			self::$using_own = false;
			RWGC_Satellite_Updater::register( self::core_updater_args() );
			return;
		}

		self::$using_own = true;
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'filter_update_transient' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'filter_plugins_api' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'filter_upgrader_pre_download' ), 10, 4 );
	}

	/**
	 * @return bool
	 */
	public static function is_using_own() {
		return self::$using_own;
	}

	/**
	 * Arguments previously passed to RWGC_Satellite_Updater::register().
	 *
	 * @return array<string, mixed>
	 */
	public static function core_updater_args() {
		return array(
			'basename'              => self::plugin_basename(),
			'version'               => defined( 'RWGCM_VERSION' ) ? RWGCM_VERSION : '',
			'catalog_slug'          => self::SLUG,
			'name'                  => self::translate( 'ReactWoo Geo Commerce' ),
			'description'           => self::translate( 'WooCommerce geo pricing, fees, and attribution on ReactWoo Geo Core.' ),
			'get_bearer_callback'   => array( 'RWGCM_Platform_Client', 'get_bearer_for_updates' ),
			'get_api_base_callback' => array( 'RWGCM_Platform_Client', 'get_api_base' ),
		);
	}

	/**
	 * @param mixed $transient Update-plugins transient.
	 * @return mixed
	 */
	public static function filter_update_transient( $transient ) {
		try {
			if ( ! is_object( $transient ) ) {
				return $transient;
			}
			if ( ! isset( $transient->checked ) || ! is_array( $transient->checked ) || array() === $transient->checked ) {
				return $transient;
			}
			// WordPress saves the existing object once, changing only last_checked, before it
			// calls api.wordpress.org. That save must not log in or call /updates/check.
			if ( self::save_only_updates_last_checked( $transient ) ) {
				return $transient;
			}
			$basename = self::plugin_basename();
			$current  = isset( $transient->checked[ $basename ] ) ? (string) $transient->checked[ $basename ] : ( defined( 'RWGCM_VERSION' ) ? RWGCM_VERSION : '' );
			$info     = self::offer_for_transient( $current );
			if ( ! is_array( $info ) || empty( $info['version'] ) ) {
				return $transient;
			}
			$offer = self::update_object( $info, $basename, $current );
			if ( version_compare( $info['version'], $current, '>' ) ) {
				if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
					$transient->response = array();
				}
				$transient->response[ $basename ] = $offer;
				if ( isset( $transient->no_update ) && is_array( $transient->no_update ) ) {
					unset( $transient->no_update[ $basename ] );
				}
				return $transient;
			}
			if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
				$transient->no_update = array();
			}
			$transient->no_update[ $basename ] = $offer;
			if ( isset( $transient->response ) && is_array( $transient->response ) ) {
				unset( $transient->response[ $basename ] );
			}
			return $transient;
		} catch ( Throwable $e ) {
			unset( $e );
			return $transient;
		}
	}

	/**
	 * @param mixed  $result Existing API result.
	 * @param string $action plugins_api action.
	 * @param mixed  $args   Request args.
	 * @return mixed
	 */
	public static function filter_plugins_api( $result, $action, $args ) {
		try {
			if ( 'plugin_information' !== $action ) {
				return $result;
			}
			$slug = '';
			if ( is_object( $args ) && isset( $args->slug ) ) {
				$slug = (string) $args->slug;
			} elseif ( is_array( $args ) && isset( $args['slug'] ) ) {
				$slug = (string) $args['slug'];
			}
			if ( self::SLUG !== $slug ) {
				return $result;
			}
			$current = defined( 'RWGCM_VERSION' ) ? RWGCM_VERSION : '';
			$info    = self::offer_for_transient( $current );
			if ( ! is_array( $info ) || empty( $info['version'] ) ) {
				return $result;
			}
			$api                = new stdClass();
			$api->name          = self::translate( 'ReactWoo Geo Commerce' );
			$api->slug          = self::SLUG;
			$api->version       = $info['version'];
			$api->download_link = self::package_placeholder( self::SLUG, $info['version'], $current );
			$api->homepage      = 'https://reactwoo.com/';
			$api->sections      = array(
				'description' => self::translate( 'WooCommerce geo pricing, fees, and attribution on ReactWoo Geo Core.' ),
			);
			self::apply_metadata( $api, $info, true );
			return $api;
		} catch ( Throwable $e ) {
			unset( $e );
			return $result;
		}
	}

	/**
	 * Accept download_url, package, or package_url, including a nested update or data object.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array{version: string, package: string}|null
	 */
	public static function parse_check_response( $data ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$candidates = array( $data );
		if ( isset( $data['update'] ) && is_array( $data['update'] ) ) {
			$candidates[] = $data['update'];
		}
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$candidates[] = $data['data'];
			if ( isset( $data['data']['update'] ) && is_array( $data['data']['update'] ) ) {
				$candidates[] = $data['data']['update'];
			}
		}
		foreach ( $candidates as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$version = '';
			if ( isset( $row['new_version'] ) && is_scalar( $row['new_version'] ) ) {
				$version = trim( (string) $row['new_version'] );
			} elseif ( isset( $row['version'] ) && is_scalar( $row['version'] ) ) {
				$version = trim( (string) $row['version'] );
			}
			$package = '';
			foreach ( array( 'download_url', 'package', 'package_url' ) as $key ) {
				if ( isset( $row[ $key ] ) && is_string( $row[ $key ] ) && '' !== trim( $row[ $key ] ) ) {
					$package = trim( $row[ $key ] );
					break;
				}
			}
			if ( '' === $version || '' === $package ) {
				continue;
			}
			if ( ! preg_match( '#^https?://#i', $package ) ) {
				continue;
			}
			$parsed = array(
				'version' => $version,
				'package' => $package,
			);
			foreach ( $candidates as $sha_row ) {
				if ( is_array( $sha_row ) && array_key_exists( 'sha256', $sha_row ) ) {
					$parsed['sha256'] = $sha_row['sha256'];
					break;
				}
			}
			return array_merge( $parsed, self::metadata_from_rows( $candidates ) );
		}
		return null;
	}

	/**
	 * @return string
	 */
	public static function site_host() {
		$home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';
		$host = '';
		if ( '' !== $home ) {
			if ( function_exists( 'wp_parse_url' ) ) {
				$host = wp_parse_url( $home, PHP_URL_HOST );
			} else {
				$host = parse_url( $home, PHP_URL_HOST );
			}
		}
		if ( is_string( $host ) && '' !== $host ) {
			return $host;
		}
		if ( isset( $_SERVER['HTTP_HOST'] ) ) {
			$raw = function_exists( 'wp_unslash' ) ? wp_unslash( $_SERVER['HTTP_HOST'] ) : $_SERVER['HTTP_HOST'];
			$raw = is_string( $raw ) ? $raw : '';
			return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw ) : trim( $raw );
		}
		return '';
	}

	/**
	 * Plugins screen, or a Geo Commerce admin screen.
	 *
	 * @return bool
	 */
	public static function is_update_screen() {
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( is_object( $screen ) && isset( $screen->id ) && '' !== (string) $screen->id ) {
				$id = (string) $screen->id;
				if ( 'plugins' === $id || 'plugins-network' === $id ) {
					return true;
				}
				if ( false !== strpos( $id, 'rwgcm' ) || false !== strpos( strtolower( $id ), 'commerce' ) ) {
					return true;
				}
				return false;
			}
		}
		if ( isset( $GLOBALS['pagenow'] ) && 'plugins.php' === $GLOBALS['pagenow'] ) {
			return true;
		}
		$page = '';
		if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw  = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['page'] ) : $_GET['page'];
			$page = function_exists( 'sanitize_key' ) ? sanitize_key( $raw ) : strtolower( (string) $raw );
		}
		if ( '' === $page ) {
			return false;
		}
		return 0 === strpos( $page, 'rwgcm' ) || false !== strpos( $page, 'commerce' );
	}

	/**
	 * @return string
	 */
	public static function notice_text() {
		return self::translate( self::NOTICE );
	}

	/**
	 * @return bool
	 */
	public static function should_show_notice() {
		if ( ! self::is_update_screen() || ! self::user_can_see_notice() ) {
			return false;
		}
		return ! self::licence_available();
	}

	/**
	 * @return void
	 */
	public static function maybe_notice() {
		if ( ! self::should_show_notice() ) {
			return;
		}
		$url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=rwgcm-license' ) : 'admin.php?page=rwgcm-license';
		echo '<div class="notice notice-warning"><p><a href="' . self::esc_url_text( $url ) . '">' . self::esc_html_text( self::notice_text() ) . '</a></p></div>';
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build_check_body( $current_version ) {
		return array(
			'slug'            => self::SLUG,
			'current_version' => (string) $current_version,
			'channel'         => self::CHANNEL,
			'site_host'       => self::site_host(),
		);
	}

	/**
	 * Cached offer for the plugins list. The signed download URL is never included.
	 *
	 * @param string $current_version Installed version.
	 * @return array{version: string}|null
	 */
	private static function offer_for_transient( $current_version ) {
		$key = (string) $current_version . '|' . self::site_host();
		if ( array_key_exists( $key, self::$remote_cache ) ) {
			return self::$remote_cache[ $key ];
		}
		$cached = self::read_offer_cache( $current_version );
		if ( ! empty( $cached['hit'] ) ) {
			self::$remote_cache[ $key ] = $cached['offer'];
			return $cached['offer'];
		}
		$result = self::perform_update_check( $current_version, self::CHECK_TIMEOUT, false, true );
		if ( ! empty( $result['cacheable'] ) ) {
			self::write_offer_cache( $current_version, $result['offer'] );
			self::$remote_cache[ $key ] = $result['offer'];
		}
		return $result['offer'];
	}

	/**
	 * @param string $current_version Installed version.
	 * @param int    $timeout Check timeout in seconds.
	 * @param bool   $keep_package Include download_url in the offer. Transient storage must pass false.
	 * @param bool   $honor_login_cache Skip login when a recent failure is cached.
	 * @return array{cacheable: bool, offer: array{version: string, package?: string}|null}
	 */
	private static function perform_update_check( $current_version, $timeout, $keep_package, $honor_login_cache ) {
		try {
			$token = self::bearer_for_check( $honor_login_cache );
			if ( null === $token ) {
				return array(
					'cacheable' => false,
					'offer'     => null,
				);
			}
			$base = self::api_base();
			$url  = $base . self::CHECK_PATH;
			$body = self::build_check_body( $current_version );
			$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body );
			$args = array(
				'timeout' => (int) $timeout,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				'body'    => $json,
			);

			$response = null;
			if ( function_exists( 'apply_filters' ) ) {
				$response = apply_filters( 'rwgcm_updater_http_post', null, $url, $args );
			}
			if ( null === $response ) {
				if ( ! function_exists( 'wp_remote_post' ) ) {
					return array(
						'cacheable' => false,
						'offer'     => null,
					);
				}
				$response = wp_remote_post( $url, $args );
			}
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
				return array(
					'cacheable' => false,
					'offer'     => null,
				);
			}

			$code = 0;
			$raw  = '';
			if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
				$code = (int) wp_remote_retrieve_response_code( $response );
			} elseif ( is_array( $response ) && isset( $response['response']['code'] ) ) {
				$code = (int) $response['response']['code'];
			}
			if ( function_exists( 'wp_remote_retrieve_body' ) ) {
				$raw = (string) wp_remote_retrieve_body( $response );
			} elseif ( is_array( $response ) && isset( $response['body'] ) ) {
				$raw = (string) $response['body'];
			}
			if ( $code < 200 || $code >= 300 ) {
				return array(
					'cacheable' => false,
					'offer'     => null,
				);
			}
			$decoded = json_decode( $raw, true );
			$parsed  = self::parse_check_response( $decoded );
			if ( is_array( $parsed ) && '' !== $parsed['version'] ) {
				$offer = array(
					'version' => $parsed['version'],
				);
				foreach ( self::METADATA_KEYS as $meta_key ) {
					if ( isset( $parsed[ $meta_key ] ) ) {
						$offer[ $meta_key ] = $parsed[ $meta_key ];
					}
				}
				if ( array_key_exists( 'sha256', $parsed ) ) {
					$offer['sha256'] = $parsed['sha256'];
				}
				if ( $keep_package ) {
					$offer['package'] = $parsed['package'];
				}
				return array(
					'cacheable' => true,
					'offer'     => $offer,
				);
			}
			if ( is_array( $decoded ) ) {
				return array(
					'cacheable' => true,
					'offer'     => null,
				);
			}
			return array(
				'cacheable' => false,
				'offer'     => null,
			);
		} catch ( Throwable $e ) {
			unset( $e );
			return array(
				'cacheable' => false,
				'offer'     => null,
			);
		}
	}

	/**
	 * Swap the placeholder for a newly signed URL, then download that zip.
	 *
	 * The signed R2 URL lives for about ten minutes. update_plugins can live for twelve hours,
	 * so the URL from the check that filled the transient is not used here.
	 *
	 * @param mixed  $reply      Short-circuit result. False continues the download.
	 * @param string $package    Package URL from the transient.
	 * @param mixed  $upgrader   Upgrader instance (unused).
	 * @param mixed  $hook_extra Extra hook data (unused).
	 * @return mixed Local file path, WP_Error, or the original reply.
	 */
	public static function filter_upgrader_pre_download( $reply, $package, $upgrader = null, $hook_extra = null ) {
		unset( $upgrader, $hook_extra );
		if ( false !== $reply || ! is_string( $package ) ) {
			return $reply;
		}
		$parsed = self::parse_package_placeholder( $package );
		if ( null === $parsed ) {
			return $reply;
		}
		if ( self::SLUG !== $parsed['slug'] ) {
			// Another ReactWoo plugin's placeholder (for example GeoCore Pro). Leave it
			// for that plugin's own updater instead of failing its download.
			return $reply;
		}
		$current = '' !== $parsed['current'] ? $parsed['current'] : ( defined( 'RWGCM_VERSION' ) ? RWGCM_VERSION : '' );
		$result  = self::perform_update_check( $current, self::DOWNLOAD_CHECK_TIMEOUT, true, false );
		$url     = ( is_array( $result['offer'] ) && ! empty( $result['offer']['package'] ) ) ? (string) $result['offer']['package'] : '';
		if ( '' === $url || ! preg_match( '#^https://#i', $url ) ) {
			return new WP_Error(
				'rwgcm_updater_no_package',
				self::translate( 'ReactWoo did not return a download link for this update. Open Plugins and try again.' )
			);
		}
		if ( ! function_exists( 'download_url' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'download_url' ) ) {
			return new WP_Error(
				'rwgcm_updater_no_download',
				self::translate( 'Could not download the ReactWoo update.' )
			);
		}
		$sha256 = ( is_array( $result['offer'] ) && array_key_exists( 'sha256', $result['offer'] ) ) ? $result['offer']['sha256'] : null;
		if ( null === $sha256 || '' === $sha256 ) {
			// 420a D13: no checksum, no download.
			return new WP_Error(
				'rwgcm_updater_sha256_missing',
				self::translate( 'ReactWoo did not send a checksum for this update, so it was not installed. Open Plugins and try again.' )
			);
		}
		if ( ! self::sha256_is_well_formed( $sha256 ) ) {
			// 420a D13: a non-string or non-64-hex checksum is refused before downloading.
			return new WP_Error(
				'rwgcm_updater_bad_sha256',
				self::translate( 'ReactWoo returned an invalid checksum for this update, so it was not downloaded.' )
			);
		}
		return self::verify_download( download_url( $url, 300 ), $sha256 );
	}

	/**
	 * Check a downloaded update zip against the sha256 published by reactwoo-api.
	 *
	 * reactwoo-api publishes a sha256 for every release (it refuses to publish
	 * without one), so a missing value fails closed (420a D13).
	 * When it sends one, the file must match; a malformed value fails closed.
	 *
	 * @param mixed $tmp_file Result of download_url(): local path or WP_Error.
	 * @param mixed $sha256   Expected sha256 from the API, or null when absent.
	 * @return mixed The verified local path, the original error, or a WP_Error.
	 */
	public static function verify_download( $tmp_file, $sha256 ) {
		if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $tmp_file ) ) || $tmp_file instanceof WP_Error || ! is_string( $tmp_file ) || '' === $tmp_file ) {
			return $tmp_file;
		}
		if ( null === $sha256 || '' === $sha256 ) {
			self::discard_download( $tmp_file );
			return new WP_Error(
				'rwgcm_updater_sha256_missing',
				self::translate( 'ReactWoo did not send a checksum for this update, so it was not installed. Open Plugins and try again.' )
			);
		}
		$expected = is_string( $sha256 ) ? strtolower( trim( $sha256 ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) ) {
			self::discard_download( $tmp_file );
			return new WP_Error(
				'rwgcm_updater_bad_sha256',
				self::translate( 'ReactWoo returned an invalid checksum for this update, so it was not installed.' )
			);
		}
		$actual = is_readable( $tmp_file ) ? hash_file( 'sha256', $tmp_file ) : false;
		if ( ! is_string( $actual ) || ! hash_equals( $expected, strtolower( $actual ) ) ) {
			self::discard_download( $tmp_file );
			return new WP_Error(
				'rwgcm_updater_sha256_mismatch',
				self::translate( 'The downloaded ReactWoo update did not match its published checksum, so it was not installed. Open Plugins and try again.' )
			);
		}
		return $tmp_file;
	}

	/**
	 * True when the value is a sha256 hex digest (64 hex characters).
	 *
	 * @param mixed $sha256 Value from the API.
	 * @return bool
	 */
	public static function sha256_is_well_formed( $sha256 ) {
		return is_string( $sha256 ) && 1 === preg_match( '/^[a-f0-9]{64}$/', strtolower( trim( $sha256 ) ) );
	}

	/**
	 * @param string $tmp_file Downloaded temp file.
	 * @return void
	 */
	private static function discard_download( $tmp_file ) {
		if ( is_string( $tmp_file ) && '' !== $tmp_file && file_exists( $tmp_file ) ) {
			unlink( $tmp_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * @param string $slug    Catalog slug.
	 * @param string $version Offered version.
	 * @param string $current Installed version.
	 * @return string
	 */
	public static function package_placeholder( $slug, $version, $current ) {
		return self::PACKAGE_PLACEHOLDER . rawurlencode( (string) $slug )
			. '?version=' . rawurlencode( (string) $version )
			. '&current=' . rawurlencode( (string) $current );
	}

	/**
	 * @param string $package Package string from the transient.
	 * @return array{slug: string, version: string, current: string}|null
	 */
	public static function parse_package_placeholder( $package ) {
		if ( ! is_string( $package ) || 0 !== strpos( $package, self::PACKAGE_PLACEHOLDER ) ) {
			return null;
		}
		$rest  = substr( $package, strlen( self::PACKAGE_PLACEHOLDER ) );
		$parts = explode( '?', $rest, 2 );
		$slug  = function_exists( 'sanitize_key' ) ? sanitize_key( rawurldecode( $parts[0] ) ) : strtolower( (string) rawurldecode( $parts[0] ) );
		$query = array();
		if ( isset( $parts[1] ) ) {
			parse_str( (string) $parts[1], $query );
		}
		if ( '' === $slug ) {
			return null;
		}
		return array(
			'slug'    => $slug,
			'version' => isset( $query['version'] ) && is_scalar( $query['version'] ) ? (string) $query['version'] : '',
			'current' => isset( $query['current'] ) && is_scalar( $query['current'] ) ? (string) $query['current'] : '',
		);
	}

	/**
	 * True when this set_site_transient only bumps last_checked on the object already stored.
	 *
	 * @param object $incoming Transient about to be saved.
	 * @return bool
	 */
	private static function save_only_updates_last_checked( $incoming ) {
		if ( ! is_object( $incoming ) || ! function_exists( 'get_site_transient' ) ) {
			return false;
		}
		$stored = get_site_transient( 'update_plugins' );
		if ( ! is_object( $stored ) ) {
			return false;
		}
		if ( $stored === $incoming ) {
			return true;
		}
		return self::without_last_checked( $stored ) == self::without_last_checked( $incoming ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}

	/**
	 * @param object $transient Transient object.
	 * @return object
	 */
	private static function without_last_checked( $transient ) {
		$copy = clone $transient;
		unset( $copy->last_checked );
		return $copy;
	}

	/**
	 * @param bool $honor_login_cache Whether a cached failure skips login.
	 * @return string|null
	 */
	private static function bearer_for_check( $honor_login_cache ) {
		$key = self::login_fail_key();
		if ( $honor_login_cache && function_exists( 'get_transient' ) ) {
			$failed = get_transient( $key );
			if ( false !== $failed && '' !== (string) $failed ) {
				return null;
			}
		}
		$attempted = self::login_would_be_attempted();
		$token     = self::bearer_token( self::LOGIN_TIMEOUT );
		if ( null === $token ) {
			if ( $attempted && function_exists( 'set_transient' ) ) {
				set_transient( $key, '1', self::LOGIN_FAIL_TTL );
			}
			return null;
		}
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}
		return $token;
	}

	/**
	 * A saved key means login will be attempted. An empty key must not be cached as a failure.
	 *
	 * @return bool
	 */
	private static function login_would_be_attempted() {
		if ( ! class_exists( 'RWGCM_Platform_Client', false ) || ! is_callable( array( 'RWGCM_Platform_Client', 'get_bearer_for_updates' ) ) ) {
			return false;
		}
		if ( is_callable( array( 'RWGCM_Platform_Client', 'is_configured' ) ) && ! RWGCM_Platform_Client::is_configured() ) {
			return false;
		}
		return true;
	}

	/**
	 * @return string
	 */
	private static function cache_generation() {
		if ( ! function_exists( 'get_option' ) ) {
			return '0';
		}
		$generation = get_option( 'rwgcm_upd_cache_gen', '0' );
		return is_scalar( $generation ) ? (string) $generation : '0';
	}

	/**
	 * @param string $current Installed version.
	 * @return string
	 */
	private static function offer_cache_key( $current ) {
		return 'rwgcm_uo_' . md5( 'meta1|' . self::cache_generation() . '|' . self::SLUG . '|' . (string) $current . '|' . self::site_host() . '|' . self::api_base() );
	}

	/**
	 * @return string
	 */
	private static function login_fail_key() {
		return 'rwgcm_ulf_' . md5( self::cache_generation() . '|' . self::SLUG );
	}

	/**
	 * @param string $current Installed version.
	 * @return array{hit: bool, offer: array{version: string}|null}
	 */
	private static function read_offer_cache( $current ) {
		if ( ! function_exists( 'get_transient' ) ) {
			return array(
				'hit'   => false,
				'offer' => null,
			);
		}
		$raw = get_transient( self::offer_cache_key( $current ) );
		if ( ! is_array( $raw ) || ! array_key_exists( 'offer', $raw ) ) {
			return array(
				'hit'   => false,
				'offer' => null,
			);
		}
		$offer = $raw['offer'];
		if ( is_array( $offer ) && isset( $offer['package'] ) ) {
			unset( $offer['package'] );
		}
		return array(
			'hit'   => true,
			'offer' => is_array( $offer ) ? $offer : null,
		);
	}

	/**
	 * @param string                          $current Installed version.
	 * @param array{version: string}|null     $offer   Offer without a download URL, or null when nothing is newer.
	 * @return void
	 */
	private static function write_offer_cache( $current, $offer ) {
		if ( ! function_exists( 'set_transient' ) ) {
			return;
		}
		if ( is_array( $offer ) && isset( $offer['package'] ) ) {
			unset( $offer['package'] );
		}
		set_transient(
			self::offer_cache_key( $current ),
			array(
				'offer' => $offer,
			),
			self::OFFER_CACHE_TTL
		);
	}

	/**
	 * @return string
	 */
	private static function api_base() {
		$base = 'https://api.reactwoo.com';
		if ( class_exists( 'RWGCM_Platform_Client', false ) && is_callable( array( 'RWGCM_Platform_Client', 'get_api_base' ) ) ) {
			$candidate = RWGCM_Platform_Client::get_api_base();
			if ( is_string( $candidate ) && '' !== $candidate ) {
				$base = $candidate;
			}
		}
		return function_exists( 'untrailingslashit' ) ? untrailingslashit( $base ) : rtrim( $base, '/' );
	}

	/**
	 * @param array{version: string} $info     Parsed update. The package URL is not copied.
	 * @param string                 $basename Plugin basename.
	 * @param string                 $current  Installed version.
	 * @return stdClass
	 */
	private static function update_object( $info, $basename, $current ) {
		$offer              = new stdClass();
		$offer->slug        = self::SLUG;
		$offer->plugin      = $basename;
		$offer->new_version = $info['version'];
		$offer->url         = 'https://reactwoo.com/';
		$offer->package     = self::package_placeholder( self::SLUG, $info['version'], $current );
		self::apply_metadata( $offer, $info, false );
		return $offer;
	}

	/**
	 * Release metadata keys carried from the update check to the Plugins screen.
	 */
	const METADATA_KEYS = array( 'icons', 'banners', 'tested', 'requires', 'requires_php', 'changelog_html' );

	/**
	 * Read icons, banners, tested/tested_up_to, requires/min_wp, min_php and changelog_html
	 * from the update check response. Missing or empty values are left out.
	 *
	 * @param array<int, mixed> $rows Response objects, outermost first.
	 * @return array<string, mixed>
	 */
	public static function metadata_from_rows( array $rows ) {
		$pick = static function ( $keys ) use ( $rows ) {
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				foreach ( $keys as $key ) {
					if ( isset( $row[ $key ] ) && '' !== $row[ $key ] && array() !== $row[ $key ] ) {
						return $row[ $key ];
					}
				}
			}
			return null;
		};
		$out  = array();
		$icons = self::sanitize_url_map( $pick( array( 'icons' ) ) );
		if ( $icons ) {
			$out['icons'] = $icons;
		}
		$banners = self::sanitize_url_map( $pick( array( 'banners' ) ) );
		if ( $banners ) {
			$out['banners'] = $banners;
		}
		$tested = $pick( array( 'tested_up_to', 'tested' ) );
		if ( is_scalar( $tested ) && '' !== trim( (string) $tested ) ) {
			$out['tested'] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $tested ) : trim( (string) $tested );
		}
		$requires = $pick( array( 'min_wp', 'requires' ) );
		if ( is_scalar( $requires ) && '' !== trim( (string) $requires ) ) {
			$out['requires'] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $requires ) : trim( (string) $requires );
		}
		$requires_php = $pick( array( 'min_php', 'requires_php' ) );
		if ( is_scalar( $requires_php ) && '' !== trim( (string) $requires_php ) ) {
			$out['requires_php'] = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $requires_php ) : trim( (string) $requires_php );
		}
		$changelog = $pick( array( 'changelog_html' ) );
		if ( is_string( $changelog ) && '' !== trim( $changelog ) ) {
			$out['changelog_html'] = function_exists( 'wp_kses_post' ) ? wp_kses_post( $changelog ) : $changelog;
		}
		return $out;
	}

	/**
	 * Keep only http(s) URLs from an icons or banners map.
	 *
	 * @param mixed $map Map of size => URL.
	 * @return array<string, string>
	 */
	private static function sanitize_url_map( $map ) {
		if ( is_string( $map ) && '' !== trim( $map ) ) {
			$map = array( 'default' => $map );
		}
		if ( ! is_array( $map ) ) {
			return array();
		}
		$out = array();
		foreach ( $map as $key => $url ) {
			if ( ! is_string( $key ) || ! is_string( $url ) || ! preg_match( '#^https?://#i', trim( $url ) ) ) {
				continue;
			}
			$clean = function_exists( 'esc_url_raw' ) ? esc_url_raw( trim( $url ) ) : trim( $url );
			if ( '' !== $clean ) {
				$out[ function_exists( 'sanitize_key' ) ? sanitize_key( $key ) : strtolower( (string) $key ) ] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Copy release metadata onto an update row or a plugin information object.
	 *
	 * @param stdClass             $target        Update row or plugins_api result.
	 * @param array<string, mixed> $info          Offer with optional metadata.
	 * @param bool                 $with_sections Also set sections['changelog'] (plugins_api).
	 * @return void
	 */
	private static function apply_metadata( $target, $info, $with_sections ) {
		if ( ! is_object( $target ) || ! is_array( $info ) ) {
			return;
		}
		foreach ( array( 'icons', 'banners' ) as $key ) {
			if ( ! empty( $info[ $key ] ) && is_array( $info[ $key ] ) ) {
				$target->{$key} = $info[ $key ];
			}
		}
		foreach ( array( 'tested', 'requires', 'requires_php' ) as $key ) {
			if ( ! empty( $info[ $key ] ) && is_scalar( $info[ $key ] ) ) {
				$target->{$key} = (string) $info[ $key ];
			}
		}
		if ( $with_sections && ! empty( $info['changelog_html'] ) && is_string( $info['changelog_html'] ) ) {
			if ( ! isset( $target->sections ) || ! is_array( $target->sections ) ) {
				$target->sections = array();
			}
			$target->sections['changelog'] = $info['changelog_html'];
		}
	}

	/**
	 * Pass the update-path login timeout when the callback accepts it.
	 *
	 * @param callable $callback      Bearer callback.
	 * @param int      $login_timeout Seconds.
	 * @return string|null
	 */
	private static function invoke_bearer_callback( $callback, $login_timeout ) {
		$parameters = 0;
		try {
			if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
				$parameters = ( new ReflectionMethod( $callback[0], (string) $callback[1] ) )->getNumberOfParameters();
			} elseif ( is_string( $callback ) || $callback instanceof Closure ) {
				$parameters = ( new ReflectionFunction( $callback ) )->getNumberOfParameters();
			}
		} catch ( Throwable $e ) {
			unset( $e );
			$parameters = 0;
		}
		$token = $parameters >= 1 ? call_user_func( $callback, $login_timeout ) : call_user_func( $callback );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		return null;
	}

	/**
	 * @param int|null $login_timeout Seconds. Null keeps the platform client's default.
	 * @return string|null
	 */
	private static function bearer_token( $login_timeout = null ) {
		if ( ! class_exists( 'RWGCM_Platform_Client', false ) || ! is_callable( array( 'RWGCM_Platform_Client', 'get_bearer_for_updates' ) ) ) {
			return null;
		}
		if ( is_callable( array( 'RWGCM_Platform_Client', 'is_configured' ) ) && ! RWGCM_Platform_Client::is_configured() ) {
			return null;
		}
		if ( null === $login_timeout ) {
			$token = RWGCM_Platform_Client::get_bearer_for_updates();
		} else {
			$token = self::invoke_bearer_callback( array( 'RWGCM_Platform_Client', 'get_bearer_for_updates' ), (int) $login_timeout );
		}
		if ( ! is_string( $token ) || '' === $token ) {
			return null;
		}
		return $token;
	}

	/**
	 * Empty key skips login. A saved key with no token still counts as unavailable.
	 *
	 * @return bool
	 */
	private static function licence_available() {
		if ( ! class_exists( 'RWGCM_Platform_Client', false ) ) {
			return false;
		}
		if ( is_callable( array( 'RWGCM_Platform_Client', 'is_configured' ) ) && ! RWGCM_Platform_Client::is_configured() ) {
			return false;
		}
		return null !== self::bearer_token();
	}

	/**
	 * @return bool
	 */
	private static function user_can_see_notice() {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		return current_user_can( 'update_plugins' ) || current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * @return string
	 */
	private static function plugin_basename() {
		$file = defined( 'RWGCM_FILE' ) ? RWGCM_FILE : '';
		if ( function_exists( 'plugin_basename' ) ) {
			$base = plugin_basename( $file );
			if ( is_string( $base ) && '' !== $base ) {
				return $base;
			}
		}
		return 'reactwoo-geo-commerce/reactwoo-geo-commerce.php';
	}

	/**
	 * @param string $text English copy.
	 * @return string
	 */
	private static function translate( $text ) {
		return function_exists( '__' ) ? __( $text, 'reactwoo-geo-commerce' ) : $text;
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private static function esc_html_text( $text ) {
		if ( function_exists( 'esc_html' ) ) {
			return esc_html( $text );
		}
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * @param string $url URL.
	 * @return string
	 */
	private static function esc_url_text( $url ) {
		if ( function_exists( 'esc_url' ) ) {
			return esc_url( $url );
		}
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}
