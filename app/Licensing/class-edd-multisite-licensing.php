<?php
/**
 * EDD multisite licensing.
 *
 * The network licensing lives in Core\Abstract_EDD_Multisite_Licensing. This class adds the
 * copy of the network activations that versions before 2.5.0 read.
 *
 * @since      2.5.0
 * @package    MelapressLoginSecurity
 * @subpackage Licensing
 * @copyright  2026 Melapress
 * @license    https://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 * @link       https://melapress.com/wordpress-login-security/
 */

declare(strict_types=1);

namespace MLS\Licensing;

use MLS\Licensing\Core\Abstract_EDD_Multisite_Licensing;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\EDD_Multisite_Licensing' ) ) {

	/**
	 * EDD multisite licensing of Melapress Login Security.
	 *
	 * @since 2.5.0
	 */
	class EDD_Multisite_Licensing extends Abstract_EDD_Multisite_Licensing {

		/**
		 * Copies the network activations to the list versions before 2.5.0 read.
		 *
		 * A rollback to 2.4.x then still finds which sites are activated.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_network_sites_changed() {
			$legacy_activations = self::get_legacy_activations( self::get_network_sites_activation_entries() );

			if ( empty( $legacy_activations ) ) {
				\delete_site_option( Licensing_Config::LEGACY_NETWORK_ACTIVATIONS_OPTION );

				return;
			}

			\update_site_option( Licensing_Config::LEGACY_NETWORK_ACTIVATIONS_OPTION, $legacy_activations );
		}

		/**
		 * Clears this request's cached main site options, so the copies versions before 2.5.0 read are read again.
		 *
		 * Hardening change: before the 2.5.0 migration, the license and provider options are also read from the main site.
		 * Another request may have changed them while this one waited for the licensing lock.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_license_options_cache_cleared() {
			\switch_to_blog( \get_main_site_id() );

			\wp_cache_delete( 'alloptions', 'options' );

			\wp_cache_delete( 'notoptions', 'options' );

			\restore_current_blog();
		}

		/**
		 * Converts activation entries to the format versions before 2.5.0 use.
		 *
		 * @param array $activations - Activation entries keyed by site URL.
		 *
		 * @return array $legacy_activations - Entries with 'status' and 'activated_at' for active sites, or 'status' and 'error' for failed ones.
		 *
		 * @since 2.5.0
		 */
		public static function get_legacy_activations( array $activations ): array {
			$legacy_activations = array();

			foreach ( $activations as $site_url => $activation ) {
				$status = $activation['status'] ?? '';

				if ( 'active' === $status ) {
					$legacy_activations[ $site_url ] = array(
						'status'       => 'active',
						'activated_at' => (int) ( $activation['activated_at'] ?? time() ),
					);
				} elseif ( 'failed' === $status ) {
					$legacy_activations[ $site_url ] = array(
						'status' => 'failed',
						'error'  => (string) ( $activation['error']['message'] ?? '' ),
					);
				}
			}

			return $legacy_activations;
		}

		/**
		 * Converts activations saved by versions before 2.5.0 to activation entries.
		 *
		 * Only the sites saved as active are converted. The first Sync checks them with the store.
		 *
		 * @param array $legacy_activations - Entries keyed by site URL, as saved by versions before 2.5.0.
		 *
		 * @return array $activations - Activation entries keyed by site URL.
		 *
		 * @since 2.5.0
		 */
		public static function convert_legacy_activations( array $legacy_activations ): array {
			$activations = array();

			foreach ( $legacy_activations as $site_url => $legacy_activation ) {
				if ( ! is_array( $legacy_activation ) || 'active' !== ( $legacy_activation['status'] ?? '' ) ) {
					continue;
				}

				$activations[ (string) $site_url ] = array(
					'status'       => 'active',
					'batch'        => '',
					'activated_at' => (int) ( $legacy_activation['activated_at'] ?? time() ),
					'error'        => array(
						'code'    => '',
						'message' => '',
					),
				);
			}

			return $activations;
		}
	}
}
