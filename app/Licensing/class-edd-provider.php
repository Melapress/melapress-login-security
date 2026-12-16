<?php
/**
 * Easy Digital Downloads (EDD) Licensing Provider.
 *
 * The store client lives in Core\Abstract_EDD_Provider. This class adds what is specific to
 * this plugin: network licensing and the license options kept for older
 * versions of the plugin.
 *
 * @since      2.0.0
 * @package    MelapressLoginSecurity
 * @subpackage Licensing
 * @copyright  2026 Melapress
 * @license    https://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 * @link       https://melapress.com/wordpress-login-security/
 */

declare(strict_types=1);

namespace MLS\Licensing;

use MLS\Licensing\Core\Abstract_EDD_Provider;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\EDD_Provider' ) ) {

	/**
	 * EDD licensing provider of Melapress Login Security.
	 *
	 * @since 2.0.0
	 */
	class EDD_Provider extends Abstract_EDD_Provider {

		/**
		 * Registers the network licensing hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_init() {
			if ( \is_multisite() ) {
				EDD_Multisite_Licensing::init();
			}
		}

		/*
		|----------------------------------------------------------------------
		| Storage kept for older versions.
		|----------------------------------------------------------------------
		*/

		/**
		 * Returns the license options that versions before 2.5.0 stored per site.
		 *
		 * @return string[] $option_names - Option names.
		 *
		 * @since 2.5.0
		 */
		public static function get_legacy_option_names(): array {
			return array(
				Licensing_Config::LICENSE_KEY_OPTION,
				Licensing_Config::LICENSE_STATUS_OPTION,
				Licensing_Config::LICENSE_DATA_OPTION,
				Licensing_Config::LAST_VALID_OPTION,
			);
		}

		/**
		 * Reads a license option, network-wide on multisite.
		 *
		 * Before the 2.5.0 migration copies them, a network's license options are only stored on
		 * the main site, so that copy is read when the network option does not exist yet.
		 *
		 * @param string $option_name   - Option name.
		 * @param mixed  $default_value - Value returned when the option does not exist.
		 *
		 * @return mixed $value - Option value, or the default value.
		 *
		 * @since 2.5.0
		 */
		protected static function get_stored_value( string $option_name, $default_value = false ) {
			$value = \get_site_option( $option_name, null );

			if ( null === $value && \is_multisite() ) {
				$value = \get_blog_option( \get_main_site_id(), $option_name, null );
			}

			if ( null === $value ) {
				return $default_value;
			}

			return $value;
		}

		/**
		 * Saves a license option network-wide, and on multisite also where versions before 2.5.0 read it.
		 *
		 * Each option is copied when it is written, so an option that has not been written since
		 * the update keeps its old copy, which is read until the 2.5.0 migration runs.
		 *
		 * @param string $option_name - Option name.
		 * @param mixed  $value       - Option value.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function update_stored_value( string $option_name, $value ) {
			\update_site_option( $option_name, $value );

			if ( \is_multisite() && in_array( $option_name, self::get_legacy_option_names(), true ) ) {
				self::write_legacy_option( $option_name, $value );
			}
		}

		/**
		 * Deletes a license option network-wide, and on multisite also where versions before 2.5.0 read it.
		 *
		 * @param string $option_name - Option name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_stored_value( string $option_name ) {
			\delete_site_option( $option_name );

			if ( \is_multisite() && in_array( $option_name, self::get_legacy_option_names(), true ) ) {
				self::write_legacy_option( $option_name, null );
			}
		}

		/**
		 * Returns the names of the options an activation attempt can write, which a failed attempt puts back.
		 *
		 * Hardening change for a rollback to 2.4.x: on multisite, a network activation also rewrites the list of activated
		 * sites that versions before 2.5.0 read. It is put back exactly as it was, and deleted when it didn't exist.
		 *
		 * @return string[] $option_names - Option names.
		 *
		 * @since 2.5.0
		 */
		protected static function get_snapshot_option_names(): array {
			$option_names = parent::get_snapshot_option_names();

			if ( \is_multisite() ) {
				$option_names[] = Licensing_Config::LEGACY_NETWORK_ACTIVATIONS_OPTION;
			}

			return $option_names;
		}

		/**
		 * Updates the premium status option that versions before 2.5.0 read.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_license_options_changed() {
			$premium_status = null;

			if ( '' !== static::get_license_key() ) {
				$premium_status = 'valid' === static::get_license_status() ? 'yes' : 'no';
			}

			self::write_legacy_option( Licensing_Config::PREMIUM_OPTION, $premium_status );
		}

		/**
		 * Writes a license option where versions before 2.5.0 read it: the main site on multisite.
		 *
		 * @param string $option_name - Option name.
		 * @param mixed  $value       - Option value, null to delete the option.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function write_legacy_option( string $option_name, $value ) {
			if ( \is_multisite() ) {
				$main_site_id = \get_main_site_id();

				if ( null === $value ) {
					\delete_blog_option( $main_site_id, $option_name );
				} else {
					\update_blog_option( $main_site_id, $option_name, $value );
				}

				return;
			}

			if ( null === $value ) {
				\delete_option( $option_name );
			} else {
				\update_option( $option_name, $value );
			}
		}

		/**
		 * Returns the plan name from the product name, for license data stored without a known product ID.
		 *
		 * @return string $plan_name - Plan name.
		 *
		 * @since 2.5.0
		 */
		protected static function get_plan_name_fallback(): string {
			return EDD_Plan::get_plan_name();
		}

		/*
		|----------------------------------------------------------------------
		| Network licensing.
		|----------------------------------------------------------------------
		*/

		/**
		 * Activates a license key for every site of the network, one batch request at a time.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool|\WP_Error $result - True on success, also when sites remain for the next batch request, or the reason activation failed.
		 *
		 * @since 2.5.0
		 */
		protected static function activate_network_license( string $license_key ) {
			return EDD_Multisite_Licensing::activate_network_license( $license_key );
		}

		/**
		 * Frees the activations of the network, one batch request at a time, and removes the local license data once all were tried.
		 *
		 * @return bool $is_deactivated - True when the store freed every activation this batch tried.
		 *
		 * @since 2.5.0
		 */
		protected static function deactivate_network_license(): bool {
			return EDD_Multisite_Licensing::deactivate_network_license();
		}

		/**
		 * Brings the store activations in line with the sites of the network, one batch request at a time.
		 *
		 * @return bool $is_synchronized - True when a license is stored and its product is known.
		 *
		 * @since 2.5.0
		 */
		protected static function sync_network_license(): bool {
			return EDD_Multisite_Licensing::sync_network_license();
		}

		/**
		 * Frees as many activations of the network as the uninstall time allows.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function free_network_activations_on_uninstall() {
			EDD_Multisite_Licensing::free_activations_on_uninstall();
		}

		/**
		 * Checks whether network sites added without a free activation are still unlicensed after the renewal date.
		 *
		 * @return bool $is_past_renewal - True when such a site exists and the renewal date has passed.
		 *
		 * @since 2.5.0
		 */
		protected static function has_unlicensed_sites_past_renewal(): bool {
			if ( ! \is_multisite() ) {
				return false;
			}

			return EDD_Multisite_Licensing::has_unlicensed_sites_past_renewal();
		}

		/**
		 * Retries freeing the queued activations of deleted sites, from the regular license check.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function maybe_retry_network_deactivations() {
			EDD_Multisite_Licensing::maybe_retry_queued_deactivations();
		}

		/**
		 * Takes the network licensing lock without waiting, for the regular license check.
		 *
		 * @return bool $has_lock - True when the check can run: the lock is held, or the site isn't a multisite network.
		 *
		 * @since 2.5.0
		 */
		protected static function try_lock_network_check(): bool {
			if ( ! \is_multisite() ) {
				return true;
			}

			return EDD_Multisite_Licensing::try_lock_license_operation();
		}

		/**
		 * Releases the network licensing lock taken by try_lock_network_check().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function unlock_network_check() {
			if ( ! \is_multisite() ) {
				return;
			}

			EDD_Multisite_Licensing::unlock_license_operation();
		}

		/**
		 * Deletes the network licensing data, including what versions before 2.5.0 stored.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_network_data() {
			if ( ! \is_multisite() ) {
				return;
			}

			EDD_Multisite_Licensing::delete_network_data();

			\delete_site_option( Licensing_Config::LEGACY_NETWORK_ACTIVATIONS_OPTION );

			\delete_site_option( Licensing_Config::LEGACY_NETWORK_ACTIVATION_FAILED_FLAG );

			\delete_site_transient( Licensing_Config::LEGACY_NETWORK_PROGRESS_TRANSIENT );
		}
	}
}
