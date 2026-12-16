<?php
/**
 * EDD Software Licensing plugin updater.
 *
 * Based on the EDD Software Licensing updater, rewritten as a static class.
 * Shared licensing code: keep it free of plugin-specific values, which belong in Licensing_Config.
 *
 * @since      2.5.0
 * @package    MelapressLoginSecurity
 * @subpackage Licensing
 * @copyright  2026 Melapress
 * @license    https://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 * @link       https://easydigitaldownloads.com/docs/software-licensing-updater-implementation-for-wordpress-plugins/
 */

declare(strict_types=1);

namespace MLS\Licensing\Core;

use MLS\Licensing\Licensing_Config;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\Core\EDD_Plugin_Updater' ) ) {

	/**
	 * Delivers plugin updates from the Melapress store.
	 *
	 * @since 2.5.0
	 */
	class EDD_Plugin_Updater {

		/**
		 * Store API URL.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		private static $api_url = '';

		/**
		 * Data sent with every store request.
		 *
		 * @var array
		 *
		 * @since 2.5.0
		 */
		private static $api_data = array();

		/**
		 * Whether to offer beta versions.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $beta = false;

		/**
		 * Option name remembering a failed store request.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		private static $failed_request_cache_key = '';

		/**
		 * Whether the updater hooks have been registered.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $initialized = false;

		/**
		 * Returns the plugin slug (directory name).
		 *
		 * @return string $slug - Plugin slug.
		 *
		 * @since 2.5.0
		 */
		public static function get_plugin_slug(): string {
			return Licensing_Config::PLUGIN_SLUG;
		}

		/**
		 * Sets up the updater and registers its hooks.
		 *
		 * @param string     $api_url  - Store API URL.
		 * @param array|null $api_data - Data sent with every store request.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function setup( string $api_url, ?array $api_data = null ) {
			global $edd_plugin_data;

			self::$api_url                  = \trailingslashit( $api_url );
			self::$api_data                 = $api_data ?? array();
			self::$beta                     = ! empty( self::$api_data['beta'] );
			self::$failed_request_cache_key = Abstract_EDD_Provider::CACHE_KEY_PREFIX . md5( self::$api_url );

			$edd_plugin_data[ self::get_plugin_slug() ] = self::$api_data;

			/**
			 * Fires after the EDD plugin data is set up.
			 *
			 * @param array $edd_plugin_data - EDD Software Licensing data of all plugins.
			 *
			 * @since 2.5.0
			 */
			\do_action( 'post_edd_sl_plugin_updater_setup', $edd_plugin_data );

			self::init();
		}

		/**
		 * Registers the WordPress update hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init() {
			if ( self::$initialized ) {
				return;
			}

			self::$initialized = true;

			\add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_update' ) );
			\add_filter( 'plugins_api', array( __CLASS__, 'plugins_api_filter' ), 10, 3 );

			/**
			 * Package downloads are not changed, unlike the stock EDD updater, which applies the
			 * edd_sl_api_request_verify_ssl filter to them through http_request_args. They always
			 * use the WordPress default certificate check, as before 2.5.0.
			 */
			\add_action( 'after_plugin_row', array( __CLASS__, 'show_subsite_update_notice' ), 10, 2 );
			\add_action( 'admin_init', array( __CLASS__, 'show_changelog' ) );

			// While the license is locked, a new version is shown, but it can't be downloaded.
			\add_filter( 'site_transient_update_plugins', array( __CLASS__, 'remove_locked_package' ) );
			\add_action( 'in_plugin_update_message-' . Licensing_Config::PLUGIN_BASENAME, array( __CLASS__, 'show_locked_update_message' ), 10, 2 );
			\add_filter( 'auto_update_plugin', array( __CLASS__, 'skip_locked_auto_update' ), 10, 2 );
		}

		/**
		 * Turns off the automatic update of this plugin while the license is locked.
		 *
		 * The update has no package while locked, so it would fail and WordPress would email the admin about it.
		 *
		 * @param bool|null $update - Whether to update the plugin automatically.
		 * @param object    $item   - Update information of the plugin.
		 *
		 * @return bool|null $update - False for this plugin while the license is locked.
		 *
		 * @since 2.5.0
		 */
		public static function skip_locked_auto_update( $update, $item ) {
			if ( ! is_object( $item ) || Licensing_Config::PLUGIN_BASENAME !== ( $item->plugin ?? '' ) ) {
				return $update;
			}

			if ( self::is_locked() ) {
				return false;
			}

			return $update;
		}

		/**
		 * Checks whether the license is locked, which stops updates.
		 *
		 * @return bool $is_locked - True while the license is locked.
		 *
		 * @since 2.5.0
		 */
		private static function is_locked(): bool {
			$provider = Licensing_Config::PROVIDERS[ Licensing_Config::EDD_PROVIDER_NAME ];

			return $provider::is_locked();
		}

		/**
		 * Removes the download package of this plugin from the stored update information while the license is locked.
		 *
		 * The stored update information can be up to 12 hours old, so it can still hold a package from before the lock.
		 * Everything that installs updates reads it through this filter: the update screens, bulk updates and auto-updates.
		 *
		 * @param mixed $value - Update information of all plugins.
		 *
		 * @return mixed $value - The update information, without this plugin's package while the license is locked.
		 *
		 * @since 2.5.0
		 */
		public static function remove_locked_package( $value ) {
			if ( ! is_object( $value ) || empty( $value->response[ Licensing_Config::PLUGIN_BASENAME ] ) ) {
				return $value;
			}

			if ( ! is_object( $value->response[ Licensing_Config::PLUGIN_BASENAME ] ) || ! self::is_locked() ) {
				return $value;
			}

			// Clones, so reading the update information doesn't change it for anyone else.
			$value = clone $value;
			$value->response[ Licensing_Config::PLUGIN_BASENAME ] = clone $value->response[ Licensing_Config::PLUGIN_BASENAME ];

			$value->response[ Licensing_Config::PLUGIN_BASENAME ]->package = '';

			return $value;
		}

		/**
		 * Adds the renew message to this plugin's update notice on the plugins screen while the license is locked.
		 *
		 * @param array  $plugin_data - Plugin data.
		 * @param object $response    - Update information of the plugin.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function show_locked_update_message( $plugin_data, $response ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			if ( ! self::is_locked() ) {
				return;
			}

			$provider = Licensing_Config::PROVIDERS[ Licensing_Config::EDD_PROVIDER_NAME ];

			echo ' ' . \esc_html__( 'Renew your license to receive updates.', 'melapress-login-security' ) . ' ';
			echo \wp_kses_post( $provider::get_plugin_row_link_html() );
		}

		/**
		 * Adds the store's update information to the plugin update transient.
		 *
		 * @param mixed $transient_data - Update data built by WordPress.
		 *
		 * @return object $transient_data - Update data with this plugin's information.
		 *
		 * @since 2.5.0
		 */
		public static function check_update( $transient_data ) {
			if ( ! is_object( $transient_data ) ) {
				$transient_data = new \stdClass();
			}

			if ( ! empty( $transient_data->response ) && ! empty( $transient_data->response[ Licensing_Config::PLUGIN_BASENAME ] ) ) {
				return $transient_data;
			}

			// ! An unexpected store answer must never break the update check of every plugin.
			try {
				$current = self::get_update_transient_data();

				if ( is_object( $current ) && isset( $current->new_version ) ) {
					if ( version_compare( Licensing_Config::PLUGIN_VERSION, $current->new_version, '<' ) ) {
						$transient_data->response[ Licensing_Config::PLUGIN_BASENAME ] = $current;
					} else {
						$transient_data->no_update[ Licensing_Config::PLUGIN_BASENAME ] = $current;
					}
				}
			} catch ( \Throwable $error ) {
				\do_action( 'melapress_licensing_log', Licensing_Config::PLUGIN_NAME . ' update check failed: ' . $error->getMessage(), array() );
			}

			$transient_data->last_checked              = time();
			$transient_data->checked[ Licensing_Config::PLUGIN_BASENAME ] = Licensing_Config::PLUGIN_VERSION;

			return $transient_data;
		}

		/**
		 * Returns the store's version information, from the cache when possible.
		 *
		 * @return object|false $version_info - Version information, or false when unavailable.
		 *
		 * @since 2.5.0
		 */
		public static function get_repo_api_data() {
			$version_info = self::get_cached_version_info();

			if ( false !== $version_info ) {
				return $version_info;
			}

			$version_info = self::api_request();

			if ( ! is_object( $version_info ) ) {
				return false;
			}

			$version_info->plugin = Licensing_Config::PLUGIN_BASENAME;
			$version_info->id     = Licensing_Config::PLUGIN_BASENAME;
			$version_info->tested = self::get_tested_version( $version_info );

			if ( ! isset( $version_info->requires ) ) {
				$version_info->requires = '';
			}

			if ( ! isset( $version_info->requires_php ) ) {
				$version_info->requires_php = '';
			}

			self::set_version_info_cache( $version_info );

			return $version_info;
		}

		/**
		 * Returns the part of the version information that goes into the update transient.
		 *
		 * @return \stdClass|false $update_data - Update data, or false when unavailable.
		 *
		 * @since 2.5.0
		 */
		private static function get_update_transient_data() {
			$version_info = self::get_repo_api_data();

			if ( ! is_object( $version_info ) ) {
				return false;
			}

			$update_data               = new \stdClass();
			$update_data->slug         = self::get_plugin_slug();
			$update_data->plugin       = Licensing_Config::PLUGIN_BASENAME;
			$update_data->url          = $version_info->url ?? '';
			$update_data->package      = self::is_locked() ? '' : ( $version_info->package ?? '' );
			$update_data->icons        = self::convert_object_to_array( $version_info->icons ?? array() );
			$update_data->banners      = self::convert_object_to_array( $version_info->banners ?? array() );
			$update_data->new_version  = $version_info->new_version ?? '';
			$update_data->tested       = $version_info->tested;
			$update_data->requires     = $version_info->requires;
			$update_data->requires_php = $version_info->requires_php;

			return $update_data;
		}

		/**
		 * Returns the WordPress version the plugin is tested with, adjusted to the current minor release.
		 *
		 * @param object $version_info - Version information from the store.
		 *
		 * @return string|null $tested - Tested WordPress version, or null when unknown.
		 *
		 * @since 2.5.0
		 */
		private static function get_tested_version( $version_info ) {
			if ( empty( $version_info->tested ) ) {
				return null;
			}

			list( $current_wp_version ) = explode( '-', \get_bloginfo( 'version' ) );

			if ( version_compare( $version_info->tested, $current_wp_version, '>=' ) ) {
				return $version_info->tested;
			}

			$current_version_parts = explode( '.', $current_wp_version );
			$tested_parts          = explode( '.', $version_info->tested );

			if ( isset( $current_version_parts[2], $tested_parts[1] ) && $current_version_parts[0] === $tested_parts[0] && $current_version_parts[1] === $tested_parts[1] ) {
				$tested_parts[2] = $current_version_parts[2];
			}

			return implode( '.', $tested_parts );
		}

		/**
		 * Shows the update notification on the plugins screen of multisite sites.
		 *
		 * @param string $file   - Plugin file.
		 * @param array  $plugin - Plugin data.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function show_subsite_update_notice( $file, $plugin ) {
			if ( \is_network_admin() || ! \is_multisite() ) {
				return;
			}

			if ( ! \current_user_can( 'activate_plugins' ) ) {
				return;
			}

			if ( Licensing_Config::PLUGIN_BASENAME !== $file ) {
				return;
			}

			$update_cache = \get_site_transient( 'update_plugins' );

			if ( ! is_object( $update_cache ) ) {
				$update_cache = new \stdClass();
			}

			// ! An unexpected store answer must never break the plugins screen.
			try {
				if ( ! isset( $update_cache->response[ Licensing_Config::PLUGIN_BASENAME ] ) ) {
					$update_cache->response[ Licensing_Config::PLUGIN_BASENAME ] = self::get_repo_api_data();
				}

				$update = $update_cache->response[ Licensing_Config::PLUGIN_BASENAME ];

				if ( ! is_object( $update ) || empty( $update->new_version ) || version_compare( Licensing_Config::PLUGIN_VERSION, $update->new_version, '>=' ) ) {
					return;
				}
			} catch ( \Throwable $error ) {
				\do_action( 'melapress_licensing_log', Licensing_Config::PLUGIN_NAME . ' update notice failed: ' . $error->getMessage(), array() );

				return;
			}

			// The version information can come straight from the store, with its package, so the lock is checked here too.
			$has_package = ! empty( $update->package ) && ! self::is_locked();

			$changelog_link = '';

			if ( ! empty( $update->sections->changelog ) ) {
				$changelog_link = \add_query_arg(
					array(
						'edd_sl_action' => 'view_plugin_changelog',
						'plugin'        => rawurlencode( Licensing_Config::PLUGIN_BASENAME ),
						'slug'          => rawurlencode( self::get_plugin_slug() ),
						'TB_iframe'     => 'true',
						'width'         => 77,
						'height'        => 911,
					),
					\self_admin_url( 'index.php' )
				);
			}

			$update_link = \wp_nonce_url(
				\add_query_arg(
					array(
						'action' => 'upgrade-plugin',
						'plugin' => rawurlencode( Licensing_Config::PLUGIN_BASENAME ),
					),
					\self_admin_url( 'update.php' )
				),
				'upgrade-plugin_' . $file
			);

			printf(
				'<tr class="plugin-update-tr %1$s" id="%2$s-update" data-slug="%2$s" data-plugin="%3$s"><td colspan="3" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>',
				\esc_attr( in_array( Licensing_Config::PLUGIN_BASENAME, self::get_active_plugins(), true ) ? 'active' : 'inactive' ),
				\esc_attr( self::get_plugin_slug() ),
				\esc_attr( $file )
			);

			printf(
				/* translators: %s: plugin name */
				\esc_html__( 'There is a new version of %s available.', 'melapress-login-security' ),
				\esc_html( $plugin['Name'] ?? '' )
			);

			if ( ! \current_user_can( 'update_plugins' ) ) {
				echo ' ';
				\esc_html_e( 'Contact your network administrator to install the update.', 'melapress-login-security' );
			} elseif ( ! $has_package && '' !== $changelog_link ) {
				echo ' ';
				printf(
					/* translators: 1: opening anchor tag, 2: the new plugin version, 3: closing anchor tag */
					\esc_html__( '%1$sView version %2$s details%3$s.', 'melapress-login-security' ),
					'<a target="_blank" class="thickbox open-plugin-details-modal" href="' . \esc_url( $changelog_link ) . '">',
					\esc_html( $update->new_version ),
					'</a>'
				);
			} elseif ( '' !== $changelog_link ) {
				echo ' ';
				printf(
					/* translators: 1: opening anchor tag, 2: the new plugin version, 3: closing anchor tag, 4: opening anchor tag, 5: closing anchor tag */
					\esc_html__( '%1$sView version %2$s details%3$s or %4$supdate now%5$s.', 'melapress-login-security' ),
					'<a target="_blank" class="thickbox open-plugin-details-modal" href="' . \esc_url( $changelog_link ) . '">',
					\esc_html( $update->new_version ),
					'</a>',
					'<a target="_blank" class="update-link" href="' . \esc_url( $update_link ) . '">',
					'</a>'
				);
			} elseif ( $has_package ) {
				echo ' <a target="_blank" class="update-link" href="' . \esc_url( $update_link ) . '">' . \esc_html__( 'Update now.', 'melapress-login-security' ) . '</a>';
			}

			\do_action( "in_plugin_update_message-{$file}", $plugin, $plugin ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hook name.

			echo '</p></div></td></tr>';
		}

		/**
		 * Returns the active plugins of the site and the network.
		 *
		 * @return array $active_plugins - Plugin basenames.
		 *
		 * @since 2.5.0
		 */
		private static function get_active_plugins(): array {
			$active_plugins         = (array) \get_option( 'active_plugins' );
			$active_network_plugins = (array) \get_site_option( 'active_sitewide_plugins' );

			return array_merge( $active_plugins, array_keys( $active_network_plugins ) );
		}

		/**
		 * Returns the store's plugin information for the "View details" modal.
		 *
		 * @param mixed  $data   - Plugin information.
		 * @param string $action - Requested information type.
		 * @param object $args   - Request arguments.
		 *
		 * @return mixed $data - Plugin information.
		 *
		 * @since 2.5.0
		 */
		public static function plugins_api_filter( $data, $action = '', $args = null ) {
			if ( 'plugin_information' !== $action ) {
				return $data;
			}

			if ( ! is_object( $args ) || ! isset( $args->slug ) || self::get_plugin_slug() !== $args->slug ) {
				return $data;
			}

			// ! An unexpected store answer must never break the "View details" modal.
			try {
				$version_info = self::get_repo_api_data();
			} catch ( \Throwable $error ) {
				\do_action( 'melapress_licensing_log', Licensing_Config::PLUGIN_NAME . ' plugin details failed: ' . $error->getMessage(), array() );

				return $data;
			}

			if ( ! is_object( $version_info ) ) {
				return $data;
			}

			$data = clone $version_info;

			// While the license is locked the details show the new version, but there is nothing to install.
			if ( self::is_locked() ) {
				$data->download_link = '';
				$data->package       = '';
			}

			foreach ( array( 'sections', 'banners', 'icons', 'contributors' ) as $property ) {
				if ( isset( $data->$property ) && ! is_array( $data->$property ) ) {
					$data->$property = self::convert_object_to_array( $data->$property );
				}
			}

			if ( ! isset( $data->plugin ) ) {
				$data->plugin = Licensing_Config::PLUGIN_BASENAME;
			}

			if ( ! isset( $data->version ) && ! empty( $data->new_version ) ) {
				$data->version = $data->new_version;
			}

			return $data;
		}

		/**
		 * Converts objects to arrays, as the plugin update API expects.
		 *
		 * @param mixed $data - Object or array.
		 *
		 * @return array $converted - Converted data.
		 *
		 * @since 2.5.0
		 */
		private static function convert_object_to_array( $data ): array {
			if ( ! is_array( $data ) && ! is_object( $data ) ) {
				return array();
			}

			$converted = array();

			foreach ( $data as $key => $value ) {
				$converted[ $key ] = is_object( $value ) ? self::convert_object_to_array( $value ) : $value;
			}

			return $converted;
		}

		/**
		 * Requests the latest version information from the store.
		 *
		 * @return object|false $version_info - Version information, or false when unavailable.
		 *
		 * @since 2.5.0
		 */
		private static function api_request() {
			if ( \trailingslashit( \home_url() ) === self::$api_url ) {
				return false;
			}

			if ( self::request_recently_failed() ) {
				return false;
			}

			return self::get_version_from_remote();
		}

		/**
		 * Checks whether a store request failed within the last hour.
		 *
		 * @return bool $recently_failed - True when requests are paused after a failure.
		 *
		 * @since 2.5.0
		 */
		private static function request_recently_failed(): bool {
			$failed_until = \get_option( self::$failed_request_cache_key );

			if ( empty( $failed_until ) || ! is_numeric( $failed_until ) ) {
				return false;
			}

			if ( time() > (int) $failed_until ) {
				\delete_option( self::$failed_request_cache_key );

				return false;
			}

			return true;
		}

		/**
		 * Pauses store requests for one hour after a failure.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function log_failed_request() {
			\update_option( self::$failed_request_cache_key, time() + HOUR_IN_SECONDS, false );
		}

		/**
		 * Shows the changelog in the "View version details" modal of multisite sites.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function show_changelog() {
			// No nonce: this only displays public changelog data, and requires the update_plugins capability.
			$action = \sanitize_key( \wp_unslash( $_GET['edd_sl_action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$slug   = \sanitize_text_field( \wp_unslash( $_GET['slug'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$plugin = \sanitize_text_field( \wp_unslash( $_GET['plugin'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( 'view_plugin_changelog' !== $action || '' === $plugin || self::get_plugin_slug() !== $slug ) {
				return;
			}

			if ( ! \current_user_can( 'update_plugins' ) ) {
				\wp_die( \esc_html__( 'You do not have permission to install plugin updates', 'melapress-login-security' ), \esc_html__( 'Error', 'melapress-login-security' ), array( 'response' => 403 ) );
			}

			$version_info = self::get_repo_api_data();

			if ( is_object( $version_info ) && isset( $version_info->sections ) ) {
				$sections = self::convert_object_to_array( $version_info->sections );

				if ( ! empty( $sections['changelog'] ) ) {
					echo '<div style="background:#fff;padding:10px;">' . \wp_kses_post( $sections['changelog'] ) . '</div>';
				}
			}

			exit;
		}

		/**
		 * Requests the current version information from the store.
		 *
		 * @return object|false $version_info - Version information, or false when unavailable.
		 *
		 * @since 2.5.0
		 */
		private static function get_version_from_remote() {
			$api_params = array(
				'edd_action'  => 'get_version',
				'license'     => self::$api_data['license'] ?? '',
				'item_id'     => self::$api_data['item_id'] ?? false,
				'version'     => self::$api_data['version'] ?? false,
				'slug'        => self::get_plugin_slug(),
				'author'      => self::$api_data['author'] ?? '',
				'url'         => \home_url(),
				'beta'        => self::$beta,
				'php_version' => phpversion(),
				'wp_version'  => \get_bloginfo( 'version' ),
			);

			/**
			 * Filters the parameters sent with the version request.
			 *
			 * @param array  $api_params  - Request parameters.
			 * @param array  $api_data    - Updater data.
			 * @param string $plugin_file - Plugin file.
			 *
			 * @since 2.5.0
			 */
			$api_params = \apply_filters( 'edd_sl_plugin_updater_api_params', $api_params, self::$api_data, Licensing_Config::PLUGIN_FILE );

			$response = \wp_remote_post(
				self::$api_url,
				array(
					'timeout'   => 15,
					'sslverify' => self::verify_ssl(),
					'body'      => $api_params,
				)
			);

			if ( \is_wp_error( $response ) || 200 !== (int) \wp_remote_retrieve_response_code( $response ) ) {
				self::log_failed_request();

				return false;
			}

			$version_info = json_decode( \wp_remote_retrieve_body( $response ) );

			// An unusable answer pauses requests too, so each admin page load doesn't ask the store again.
			if ( ! is_object( $version_info ) || ! isset( $version_info->sections ) ) {
				self::log_failed_request();

				return false;
			}

			// The version fields go into version_compare() and explode(), which only accept strings in this file.
			foreach ( array( 'new_version', 'tested', 'requires', 'requires_php' ) as $property ) {
				if ( isset( $version_info->$property ) ) {
					$version_info->$property = is_scalar( $version_info->$property ) ? (string) $version_info->$property : '';
				}
			}

			if ( '' === ( $version_info->new_version ?? '' ) ) {
				self::log_failed_request();

				return false;
			}

			$version_info->sections = self::safe_unserialize( $version_info->sections );

			if ( isset( $version_info->banners ) ) {
				$version_info->banners = self::safe_unserialize( $version_info->banners );
			}

			if ( isset( $version_info->icons ) ) {
				$version_info->icons = self::safe_unserialize( $version_info->icons );
			}

			if ( ! empty( $version_info->sections ) && ( is_array( $version_info->sections ) || is_object( $version_info->sections ) ) ) {
				foreach ( $version_info->sections as $key => $section ) {
					$version_info->$key = (array) $section;
				}
			}

			return $version_info;
		}

		/**
		 * Returns the cached version information.
		 *
		 * @return object|false $version_info - Cached version information, or false when missing or expired.
		 *
		 * @since 2.5.0
		 */
		public static function get_cached_version_info() {
			$cache = \get_site_option( self::get_cache_key() );

			if ( ! is_array( $cache ) || empty( $cache['timeout'] ) || time() > $cache['timeout'] || ! isset( $cache['value'] ) ) {
				return false;
			}

			$version_info = json_decode( (string) $cache['value'] );

			if ( ! is_object( $version_info ) ) {
				return false;
			}

			if ( ! empty( $version_info->icons ) ) {
				$version_info->icons = (array) $version_info->icons;
			}

			return $version_info;
		}

		/**
		 * Caches the version information for three hours, once for the whole network on multisite.
		 *
		 * @param mixed $value - Version information.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function set_version_info_cache( $value ) {
			$cache = array(
				'timeout' => time() + 3 * HOUR_IN_SECONDS,
				'value'   => \wp_json_encode( $value ),
			);

			// Network options are never autoloaded.
			if ( \is_multisite() ) {
				\update_site_option( self::get_cache_key(), $cache );

				return;
			}

			// The cache holds the whole changelog, so it is only loaded when the update check reads it, as before 2.5.0.
			\update_option( self::get_cache_key(), $cache, false );
		}

		/**
		 * Returns whether the store's SSL certificate is verified.
		 *
		 * @return bool $verify - True when SSL is verified.
		 *
		 * @since 2.5.0
		 */
		private static function verify_ssl(): bool {
			return (bool) \apply_filters( 'edd_sl_api_request_verify_ssl', true, __CLASS__ );
		}

		/**
		 * Returns the option name the version information is cached under.
		 *
		 * @return string $cache_key - Option name.
		 *
		 * @since 2.5.0
		 */
		private static function get_cache_key(): string {
			return self::build_cache_key( (string) ( self::$api_data['license'] ?? '' ), self::$beta );
		}

		/**
		 * Builds the option name the version information of a license key is cached under.
		 *
		 * @param string $license_key - EDD license key.
		 * @param bool   $beta        - Whether beta versions are offered.
		 *
		 * @return string $cache_key - Option name.
		 *
		 * @since 2.5.0
		 */
		private static function build_cache_key( string $license_key, bool $beta ): string {
			return 'edd_sl_' . md5( self::get_plugin_slug() . $license_key . ( $beta ? '1' : '0' ) );
		}

		/**
		 * Deletes the cached version information of a license key.
		 *
		 * The failed request flag is shared with other plugins that use the same store, so it is kept.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_cache( string $license_key ) {
			\delete_site_option( self::build_cache_key( $license_key, false ) );
			\delete_site_option( self::build_cache_key( $license_key, true ) );
		}

		/**
		 * Unserializes a value from the store without instantiating any classes.
		 *
		 * The maybe_unserialize() function would create any class the payload names, which turns a
		 * spoofed store answer into PHP object injection. These fields only hold strings and arrays.
		 *
		 * @param mixed $value - Value from the store answer.
		 *
		 * @return mixed $value - Unserialized value.
		 *
		 * @since 2.5.0
		 */
		private static function safe_unserialize( $value ) {
			if ( ! is_string( $value ) || ! \is_serialized( $value ) ) {
				return $value;
			}

			$result = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Classes are not allowed.

			return ( false === $result && 'b:0;' !== $value ) ? array() : $result;
		}
	}
}
