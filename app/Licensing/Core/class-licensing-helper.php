<?php
/**
 * Licensing helper.
 *
 * Shared licensing code: keep it free of plugin-specific values, which belong in Licensing_Config.
 *
 * @since      2.5.0
 * @package    MelapressLoginSecurity
 * @subpackage Licensing
 * @copyright  2026 Melapress
 * @license    https://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 * @link       https://melapress.com/wordpress-login-security/
 */

declare(strict_types=1);

namespace MLS\Licensing\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\Core\Licensing_Helper' ) ) {

	/**
	 * Helper methods for network licensing that work only on the values they receive.
	 *
	 * Apart from get_network_scheme(), they read and store nothing, so licensing classes and tests can use them freely.
	 *
	 * @since 2.5.0
	 */
	class Licensing_Helper {

		/**
		 * Error codes of store requests that got no answer, or one that could not be read.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		private const UNANSWERED_ERROR_CODES = array(
			'store_unreachable',
			'store_invalid_response',
		);

		/**
		 * Returns the URL scheme the network is set up with, taken from the main site's saved home URL.
		 *
		 * WordPress builds URLs with "https" during HTTPS requests, but with the saved scheme in WP-CLI or in WP-Cron called
		 * over http. Passing this scheme to URL functions gives the same URL for a site in every request.
		 *
		 * @return string $scheme - "https" or "http".
		 *
		 * @since 2.5.0
		 */
		public static function get_network_scheme(): string {
			$main_site_home = (string) \get_blog_option( \get_main_site_id(), 'home' );

			return 'https' === \wp_parse_url( $main_site_home, PHP_URL_SCHEME ) ? 'https' : 'http';
		}

		/**
		 * Returns the URLs of the sites with an active activation.
		 *
		 * @param array $activations - Activation entries keyed by site URL.
		 *
		 * @return string[] $site_urls - Site URLs.
		 *
		 * @since 2.5.0
		 */
		public static function get_active_site_urls_multisite( array $activations ): array {
			$site_urls = array();

			foreach ( $activations as $site_url => $activation ) {
				if ( 'active' === ( $activation['status'] ?? '' ) ) {
					$site_urls[] = (string) $site_url;
				}
			}

			return $site_urls;
		}

		/**
		 * Returns the URLs of the network sites without an active activation.
		 *
		 * @param string[] $sites       - Site URLs of the network.
		 * @param array    $activations - Activation entries keyed by site URL.
		 *
		 * @return string[] $site_urls - Site URLs without an active activation, empty when every site is activated.
		 *
		 * @since 2.5.0
		 */
		public static function get_unlicensed_site_urls_multisite( array $sites, array $activations ): array {
			$site_urls = array();

			foreach ( $sites as $site_url ) {
				if ( 'active' !== ( $activations[ $site_url ]['status'] ?? '' ) ) {
					$site_urls[] = $site_url;
				}
			}

			return $site_urls;
		}

		/**
		 * Finds the stored activation URL of a site by its domain and path.
		 *
		 * The letter case of the domain and a trailing slash in the path are ignored.
		 *
		 * @param array  $activations - Activation entries keyed by site URL.
		 * @param string $domain      - Site domain.
		 * @param string $path        - Site path.
		 *
		 * @return string $site_url - Matching activation URL, or an empty string when none matches.
		 *
		 * @since 2.5.0
		 */
		public static function find_activation_url_multisite( array $activations, string $domain, string $path ): string {
			$site_urls = self::get_site_urls_by_domain_multisite( $activations, $domain, $path );

			return $site_urls[0] ?? '';
		}

		/**
		 * Returns every stored URL of a site by its domain and path, under any scheme.
		 *
		 * The letter case of the domain and a trailing slash in the path are ignored. A network that moved from http to
		 * https may still hold entries of a site under both schemes.
		 *
		 * @param array  $entries - Entries keyed by site URL.
		 * @param string $domain  - Site domain.
		 * @param string $path    - Site path.
		 *
		 * @return string[] $site_urls - Matching site URLs.
		 *
		 * @since 2.5.0
		 */
		public static function get_site_urls_by_domain_multisite( array $entries, string $domain, string $path ): array {
			$wanted    = strtolower( $domain ) . \untrailingslashit( $path );
			$site_urls = array();

			foreach ( array_keys( $entries ) as $site_url ) {
				if ( self::get_site_key_multisite( (string) $site_url ) === $wanted ) {
					$site_urls[] = (string) $site_url;
				}
			}

			return $site_urls;
		}

		/**
		 * Returns the key of a site URL without its scheme: the lower-case domain and the path without a trailing slash.
		 *
		 * @param string $site_url - Site URL.
		 *
		 * @return string $site_key - Domain and path.
		 *
		 * @since 2.5.0
		 */
		public static function get_site_key_multisite( string $site_url ): string {
			$host = (string) \wp_parse_url( $site_url, PHP_URL_HOST );
			$path = (string) \wp_parse_url( $site_url, PHP_URL_PATH );

			return strtolower( $host ) . \untrailingslashit( $path );
		}

		/**
		 * Returns the sites a batch still has to activate.
		 *
		 * A site needs an activation when it has no active one, and is skipped when the batch already tried it.
		 *
		 * @param string[] $sites       - Site URLs of the network.
		 * @param array    $activations - Activation entries keyed by site URL.
		 * @param string   $batch_id    - ID of the batch.
		 *
		 * @return string[] $site_urls - Site URLs to activate.
		 *
		 * @since 2.5.0
		 */
		public static function get_sites_to_activate_multisite( array $sites, array $activations, string $batch_id ): array {
			$site_urls = array();

			foreach ( $sites as $site_url ) {
				$status         = $activations[ $site_url ]['status'] ?? '';
				$tried_in_batch = $activations[ $site_url ]['batch'] ?? '';

				if ( 'active' === $status || $batch_id === $tried_in_batch ) {
					continue;
				}

				$site_urls[] = $site_url;
			}

			return $site_urls;
		}

		/**
		 * Builds the stored activation entry for an activation result.
		 *
		 * @param bool|\WP_Error $result   - Result of the EDD provider's try_activate_license().
		 * @param string         $batch_id - ID of the batch that tried the site, empty outside a batch.
		 *
		 * @return array $entry - Activation entry with 'status', 'batch', 'activated_at' (null when not active), and 'error' holding 'code' and 'message' (empty when active).
		 *
		 * @since 2.5.0
		 */
		public static function get_activation_entry_multisite( $result, string $batch_id = '' ): array {
			$is_active     = true === $result;
			$error_code    = '';
			$error_message = '';

			if ( \is_wp_error( $result ) ) {
				$error_code    = (string) $result->get_error_code();
				$error_message = $result->get_error_message();
			} elseif ( ! $is_active ) {
				$error_message = \__( 'Unknown error', 'melapress-login-security' );
			}

			return array(
				'status'       => $is_active ? 'active' : 'failed',
				'batch'        => $batch_id,
				'activated_at' => $is_active ? time() : null,
				'error'        => array(
					'code'    => $error_code,
					'message' => $error_message,
				),
			);
		}

		/**
		 * Returns the sites whose last activation attempt got no answer from the store.
		 *
		 * The store may have activated these sites although its answer never arrived. Activating a site
		 * the store already counts uses no free activation, so they can be tried again at any time.
		 *
		 * @param array $activations - Activation entries keyed by site URL.
		 *
		 * @return string[] $site_urls - Site URLs.
		 *
		 * @since 2.5.0
		 */
		public static function get_unanswered_site_urls_multisite( array $activations ): array {
			$site_urls = array();

			foreach ( $activations as $site_url => $activation ) {
				if ( self::is_unanswered_activation( (array) $activation ) ) {
					$site_urls[] = (string) $site_url;
				}
			}

			return $site_urls;
		}

		/**
		 * Checks whether an activation attempt got no answer from the store, because it timed out or the answer was unreadable.
		 *
		 * @param array $activation - Activation entry of one site.
		 *
		 * @return bool $is_unanswered - True when the store didn't answer.
		 *
		 * @since 2.5.0
		 */
		public static function is_unanswered_activation( array $activation ): bool {
			if ( 'failed' !== ( $activation['status'] ?? '' ) ) {
				return false;
			}

			return in_array( $activation['error']['code'] ?? '', self::UNANSWERED_ERROR_CODES, true );
		}

		/**
		 * Returns the sites that may still hold an activation at the store.
		 *
		 * Every site counts except the ones whose activation the store refused: active sites, sites in an unknown state
		 * (for example while a network deactivation runs), and sites whose activation request got no answer.
		 *
		 * @param array $activations - Activation entries keyed by site URL.
		 *
		 * @return string[] $site_urls - Site URLs.
		 *
		 * @since 2.5.0
		 */
		public static function get_site_urls_holding_activation_multisite( array $activations ): array {
			$unanswered_urls = self::get_unanswered_site_urls_multisite( $activations );
			$site_urls       = array();

			foreach ( $activations as $site_url => $activation ) {
				$is_refused = 'failed' === ( $activation['status'] ?? '' ) && ! in_array( (string) $site_url, $unanswered_urls, true );

				if ( ! $is_refused ) {
					$site_urls[] = (string) $site_url;
				}
			}

			return $site_urls;
		}

		/**
		 * Returns the number of available activations from a store answer.
		 *
		 * @param array $license_data - License data returned by the store.
		 *
		 * @return int|false $activations - Available activations, PHP_INT_MAX for unlimited, or false when unknown.
		 *
		 * @since 2.5.0
		 */
		public static function get_available_activations( array $license_data ) {
			if ( isset( $license_data['activations_left'] ) ) {
				if ( 'unlimited' === $license_data['activations_left'] ) {
					return PHP_INT_MAX;
				}

				return (int) $license_data['activations_left'];
			}

			// A license limit of 0 means unlimited.
			if ( isset( $license_data['license_limit'] ) && 0 === (int) $license_data['license_limit'] ) {
				return PHP_INT_MAX;
			}

			return false;
		}

		/**
		 * Returns the message shown when a network has more sites than the license has activations available.
		 *
		 * @param string $plugin_name           - Plugin name shown to the user.
		 * @param int    $site_count            - Number of sites of the network.
		 * @param int    $available_activations - Activations the license has available.
		 *
		 * @return string $message - Plain text message, escaped where it is printed.
		 *
		 * @since 2.5.0
		 */
		public static function get_insufficient_activations_message_multisite( string $plugin_name, int $site_count, int $available_activations ): string {
			return sprintf(
				/* translators: 1: number of sites of the network, 2: plugin name, 3: available license activations */
				\_n( 'This network has %1$d sites, but your %2$s license only has %3$d activation available. Upgrade your license or remove sites from the network, then try again.', 'This network has %1$d sites, but your %2$s license only has %3$d activations available. Upgrade your license or remove sites from the network, then try again.', $available_activations, 'melapress-login-security' ),
				$site_count,
				$plugin_name,
				$available_activations
			);
		}
	}
}
