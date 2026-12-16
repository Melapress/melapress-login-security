<?php
/**
 * Licensing factory base class.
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

use MLS\Licensing\Licensing_Config;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\Core\Abstract_Licensing_Factory' ) ) {

	/**
	 * Selects the licensing provider, routes license keys by their prefix and forwards license checks.
	 *
	 * The plugin's Licensing_Factory extends this class. Plugin-specific behaviour, such as where
	 * the license options are stored or which hooks run on init, comes from methods the subclass
	 * can override.
	 *
	 * @since 2.5.0
	 */
	abstract class Abstract_Licensing_Factory {

		/**
		 * Active provider class name.
		 *
		 * @var string|null
		 *
		 * @since 2.5.0
		 */
		private static $provider = null;

		/**
		 * Whether the active provider has been selected during this request.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $is_provider_resolved = false;

		/**
		 * Whether this site is connected to Freemius, checked once per request.
		 *
		 * @var bool|null
		 *
		 * @since 2.5.0
		 */
		private static $is_freemius_connected = null;

		/**
		 * Runs after the provider is initialized, for the plugin's own licensing hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_init() {
		}

		/**
		 * Initializes the active licensing provider and the plugin's licensing hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init() {
			$provider = static::get_provider();

			if ( null !== $provider ) {
				$provider::init();
			}

			static::on_init();
		}

		/**
		 * Checks whether this is the Premium build of the plugin.
		 *
		 * @return bool $is_premium_build - True in the Premium build.
		 *
		 * @since 2.5.0
		 */
		public static function is_premium_build(): bool {
			return true;
		}

		/**
		 * Returns the registered provider classes, keyed by provider name.
		 *
		 * @return array $providers - Provider class names keyed by provider name.
		 *
		 * @since 2.5.0
		 */
		protected static function get_providers(): array {
			return Licensing_Config::PROVIDERS;
		}

		/**
		 * Returns a registered provider class that can be used in this build.
		 *
		 * @param string $provider_name - Provider name.
		 *
		 * @return string|null $provider - Provider class name, or null when the provider is unknown or unavailable.
		 *
		 * @since 2.5.0
		 */
		protected static function get_available_provider( string $provider_name ) {
			$providers = static::get_providers();
			$provider  = $providers[ $provider_name ] ?? null;

			if ( null === $provider || ! class_exists( $provider ) ) {
				return null;
			}

			if ( ! $provider::is_available() ) {
				return null;
			}

			return $provider;
		}

		/**
		 * Reads a stored license option.
		 *
		 * @param string $option_name   - Option name.
		 * @param mixed  $default_value - Value returned when the option does not exist.
		 *
		 * @return mixed $value - Option value, or the default value.
		 *
		 * @since 2.5.0
		 */
		protected static function get_stored_option( string $option_name, $default_value = false ) {
			return \get_site_option( $option_name, $default_value );
		}

		/**
		 * Saves a stored license option.
		 *
		 * @param string $option_name - Option name.
		 * @param mixed  $value       - Option value.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function update_stored_option( string $option_name, $value ) {
			\update_site_option( $option_name, $value );
		}

		/**
		 * Deletes a stored license option.
		 *
		 * @param string $option_name - Option name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_stored_option( string $option_name ) {
			\delete_site_option( $option_name );
		}

		/**
		 * Returns the stored provider name.
		 *
		 * @return string $provider_name - Stored provider name, or an empty string when none is stored.
		 *
		 * @since 2.5.0
		 */
		public static function get_stored_provider_name(): string {
			$provider_name = static::get_stored_option( Licensing_Config::PROVIDER_OPTION, '' );

			if ( ! is_string( $provider_name ) ) {
				return '';
			}

			return $provider_name;
		}

		/**
		 * Stores the provider choice and selects the provider again on the next check.
		 *
		 * @param string $provider_name - Provider name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function store_provider_choice( string $provider_name ) {
			static::update_stored_option( Licensing_Config::PROVIDER_OPTION, $provider_name );

			static::reset_provider();
		}

		/**
		 * Deletes the stored provider choice and selects the provider again on the next check.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_provider_choice() {
			static::delete_stored_option( Licensing_Config::PROVIDER_OPTION );

			static::reset_provider();
		}

		/**
		 * Forgets the provider selected during this request, so the next check selects it again.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function reset_provider() {
			self::$provider              = null;
			self::$is_provider_resolved  = false;
			self::$is_freemius_connected = null;

			// The licensing banners follow the license state, so they are worked out again too.
			$edd_provider = Licensing_Config::PROVIDERS[ Licensing_Config::EDD_PROVIDER_NAME ] ?? '';

			if ( '' !== $edd_provider && class_exists( $edd_provider ) ) {
				$edd_provider::reset_banners();
			}
		}

		/**
		 * Checks whether an EDD license key is stored.
		 *
		 * @return bool $has_key - True when an EDD license key is stored.
		 *
		 * @since 2.5.0
		 */
		public static function has_edd_license_key(): bool {
			$license_key = static::get_stored_option( Licensing_Config::LICENSE_KEY_OPTION, '' );

			return ! empty( $license_key );
		}

		/**
		 * Checks whether Freemius was used on this site, based on its cached license option.
		 *
		 * @return bool $has_data - True when the Freemius license option exists.
		 *
		 * @since 2.5.0
		 */
		public static function has_freemius_license_data(): bool {
			return null !== static::get_stored_option( Licensing_Config::FREEMIUS_PREMIUM_OPTION, null );
		}

		/**
		 * Checks whether this site is connected to Freemius.
		 *
		 * The answer is kept until the end of the request. A stored Freemius choice and its
		 * cached license option survive a disconnect, and loading the SDK without a connection
		 * shows its own registration screen, where an EDD key can't be entered.
		 *
		 * @return bool $is_connected - True when Freemius can manage this site's license.
		 *
		 * @since 2.5.0
		 */
		public static function is_freemius_connected(): bool {
			if ( null === self::$is_freemius_connected ) {
				$providers = static::get_providers();
				$provider  = $providers[ Licensing_Config::FREEMIUS_PROVIDER_NAME ] ?? null;

				self::$is_freemius_connected = null !== $provider
					&& class_exists( $provider )
					&& method_exists( $provider, 'is_connected' )
					&& $provider::is_connected();
			}

			return self::$is_freemius_connected;
		}

		/**
		 * Checks whether this site is connected to Freemius with an active license.
		 *
		 * It reads the cached Freemius license state, so the SDK isn't loaded. On multisite it reads the
		 * main site's cache, because the provider choice is stored for the whole network and a subsite
		 * has no cache of its own.
		 *
		 * @return bool $is_active - True when the site is connected to Freemius and its cached license is valid.
		 *
		 * @since 2.5.0
		 */
		protected static function has_active_freemius_license(): bool {
			if ( ! static::is_freemius_connected() ) {
				return false;
			}

			$providers = static::get_providers();
			$provider  = $providers[ Licensing_Config::FREEMIUS_PROVIDER_NAME ] ?? null;

			if ( null === $provider || ! class_exists( $provider ) || ! method_exists( $provider, 'has_cached_network_license' ) ) {
				return false;
			}

			return (bool) $provider::has_cached_network_license();
		}

		/**
		 * Stores the provider choice when none is stored yet.
		 *
		 * Sites licensed before the provider choice was stored get it on their first check.
		 *
		 * @param string $provider_name - Provider name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function backfill_provider_choice( string $provider_name ) {
			if ( '' !== static::get_stored_provider_name() ) {
				return;
			}

			static::update_stored_option( Licensing_Config::PROVIDER_OPTION, $provider_name );
		}

		/**
		 * Selects the provider for this site.
		 *
		 * The stored provider choice wins, but Freemius only while the site is still connected to it.
		 * Without a usable choice, Freemius is used when the site is connected to it with an active
		 * license, so an EDD key left over from earlier testing doesn't take over. Then EDD is used
		 * when an EDD license key is stored, then Freemius when it was used on this site and is still
		 * connected. A site with no license gets no provider, so it shows the license form instead of
		 * a provider's own screens.
		 *
		 * @return string|null $provider - Provider class name, or null when no provider is available.
		 *
		 * @since 2.5.0
		 */
		private static function resolve_provider() {
			$stored_provider_name = static::get_stored_provider_name();

			if ( Licensing_Config::FREEMIUS_PROVIDER_NAME === $stored_provider_name && ! static::is_freemius_connected() ) {
				$stored_provider_name = '';
			}

			if ( '' !== $stored_provider_name ) {
				$provider = static::get_available_provider( $stored_provider_name );

				if ( null !== $provider ) {
					return $provider;
				}
			}

			// A site connected to Freemius with an active license keeps Freemius, even with an EDD key left over.
			if ( static::has_active_freemius_license() ) {
				$provider = static::get_available_provider( Licensing_Config::FREEMIUS_PROVIDER_NAME );

				if ( null !== $provider ) {
					self::backfill_provider_choice( Licensing_Config::FREEMIUS_PROVIDER_NAME );

					return $provider;
				}
			}

			if ( static::has_edd_license_key() ) {
				$provider = static::get_available_provider( Licensing_Config::EDD_PROVIDER_NAME );

				if ( null !== $provider ) {
					self::backfill_provider_choice( Licensing_Config::EDD_PROVIDER_NAME );

					return $provider;
				}
			}

			if ( static::has_freemius_license_data() && static::is_freemius_connected() ) {
				$provider = static::get_available_provider( Licensing_Config::FREEMIUS_PROVIDER_NAME );

				if ( null !== $provider ) {
					self::backfill_provider_choice( Licensing_Config::FREEMIUS_PROVIDER_NAME );

					return $provider;
				}
			}

			return null;
		}

		/**
		 * Returns the active provider class.
		 *
		 * @param bool $force_refresh - Whether to select the provider again, checking the Freemius connection again too.
		 *
		 * @return string|null $provider - Provider class name, or null when no provider is available.
		 *
		 * @since 2.5.0
		 */
		public static function get_provider( bool $force_refresh = false ) {
			if ( $force_refresh ) {
				static::reset_provider();
			}

			if ( ! self::$is_provider_resolved ) {
				self::$provider             = self::resolve_provider();
				self::$is_provider_resolved = true;
			}

			return self::$provider;
		}

		/**
		 * Returns the name of the active provider.
		 *
		 * @return string $provider_name - Provider name, or an empty string when no provider is active.
		 *
		 * @since 2.5.0
		 */
		public static function get_provider_name(): string {
			$provider = static::get_provider();

			if ( null === $provider ) {
				return '';
			}

			return $provider::get_provider_name();
		}

		/**
		 * Registers the uninstall callback with WordPress, unless Freemius handles the uninstall.
		 *
		 * WordPress keeps one uninstall callback per plugin. When Freemius is the active provider, its
		 * SDK registers its own callback and runs the plugin's cleanup through its after_uninstall
		 * action, so it must not be replaced.
		 *
		 * @param callable $callback - Uninstall callback.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function maybe_register_uninstall_hook( callable $callback ) {
			if ( Licensing_Config::FREEMIUS_PROVIDER_NAME === static::get_provider_name() ) {
				return;
			}

			\register_uninstall_hook( Licensing_Config::PLUGIN_FILE, $callback );
		}

		/**
		 * Frees the EDD license activations and removes the license data when the plugin is uninstalled.
		 *
		 * A deleted plugin must not keep using activations or leave its license key behind. The stored
		 * EDD license key decides, not the provider choice: a stale choice, for example "freemius" after
		 * the Freemius data was lost, or EDD disabled with its availability filter, must not skip it.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function remove_license_on_uninstall() {
			$providers = static::get_providers();
			$provider  = $providers[ Licensing_Config::EDD_PROVIDER_NAME ] ?? null;

			if ( null !== $provider && class_exists( $provider ) ) {
				if ( static::has_edd_license_key() ) {
					$provider::uninstall_cleanup();
				} else {
					// Without a key there is nothing to free at the store, but what an earlier license left behind still goes.
					$provider::delete_local_license_data();
				}

				static::delete_license_lock();
			}

			static::delete_provider_choice();
		}

		/**
		 * Deletes the network licensing lock, which a request that stopped while holding it may have left behind.
		 *
		 * The lock is a row in the options table of the main site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_license_lock() {
			if ( \is_multisite() ) {
				\delete_blog_option( \get_main_site_id(), Licensing_Config::LICENSE_LOCK_OPTION );

				return;
			}

			\delete_option( Licensing_Config::LICENSE_LOCK_OPTION );
		}

		/**
		 * Checks whether the Premium build has no licensing provider, so a license has to be activated first.
		 *
		 * @return bool $needs_activation - True when the license form must be shown instead of the plugin pages.
		 *
		 * @since 2.5.0
		 */
		public static function needs_license_activation(): bool {
			return static::is_premium_build() && null === static::get_provider();
		}

		/**
		 * Returns the provider name a license key belongs to, based on its prefix.
		 *
		 * @param string $license_key - License key.
		 *
		 * @return string $provider_name - Provider name, or an empty string when the key format is not recognised.
		 *
		 * @since 2.5.0
		 */
		public static function detect_provider_name( string $license_key ): string {
			$license_key = trim( $license_key );

			if ( 0 === strpos( $license_key, Licensing_Config::FREEMIUS_KEY_PREFIX ) ) {
				return Licensing_Config::FREEMIUS_PROVIDER_NAME;
			}

			if ( 0 === strpos( $license_key, Licensing_Config::EDD_KEY_PREFIX ) ) {
				return Licensing_Config::EDD_PROVIDER_NAME;
			}

			return '';
		}

		/**
		 * Returns the available provider class for a license key.
		 *
		 * @param string $license_key - License key.
		 *
		 * @return string|null $provider - Provider class name, or null when the key format is not recognised or the provider is unavailable.
		 *
		 * @since 2.5.0
		 */
		public static function get_provider_for_key( string $license_key ) {
			$provider_name = static::detect_provider_name( $license_key );

			if ( '' === $provider_name ) {
				return null;
			}

			return static::get_available_provider( $provider_name );
		}

		/**
		 * Checks whether the active license is valid.
		 *
		 * @return bool $is_valid - True when the active license is valid.
		 *
		 * @since 2.5.0
		 */
		public static function has_active_valid_license(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::has_active_valid_license();
		}

		/**
		 * Checks the cached license state without contacting the provider.
		 *
		 * @return bool $is_valid - True when the cached license state is valid.
		 *
		 * @since 2.5.0
		 */
		public static function has_cached_valid_license(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::has_cached_valid_license();
		}

		/**
		 * Checks whether premium code may be used, including during a trial.
		 *
		 * @return bool $can_use - True when premium code may be used.
		 *
		 * @since 2.5.0
		 */
		public static function can_use_premium_code(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::can_use_premium_code();
		}

		/**
		 * Checks whether premium settings are read-only while premium features keep running.
		 *
		 * @return bool $is_frozen - True when premium settings must not be edited.
		 *
		 * @since 2.5.0
		 */
		public static function is_premium_frozen(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::is_premium_frozen();
		}

		/**
		 * Checks whether the license is locked: premium features keep running, but settings are read-only and updates stop.
		 *
		 * The Free build is never locked. It has no license page, so license data kept from Premium could never be
		 * resolved there.
		 *
		 * @return bool $is_locked - True while the license is locked.
		 *
		 * @since 2.5.0
		 */
		public static function is_locked(): bool {
			$is_locked = false;


			return $is_locked;
		}

		/**
		 * Checks whether the plugin settings are read-only, which is the case while the license is locked.
		 *
		 * @return bool $is_read_only - True when settings must not be changed.
		 *
		 * @since 2.5.0
		 */
		public static function is_read_only(): bool {
			return static::is_locked();
		}

		/**
		 * Checks whether the current admin page is a plugin page whose settings are read-only.
		 *
		 * @return bool $is_read_only_page - True on the plugin's pages while the license is locked, except the exempt pages.
		 *
		 * @since 2.5.0
		 */
		public static function is_read_only_page(): bool {
			if ( ! static::is_read_only() ) {
				return false;
			}

			// Only the EDD provider locks a license, so the provider here is the EDD one.
			$provider = static::get_provider();

			return $provider::is_read_only_page();
		}

		/**
		 * Returns the message shown when a change is refused because the settings are read-only.
		 *
		 * @return string $message - Translated message.
		 *
		 * @since 2.5.0
		 */
		public static function get_read_only_message(): string {
			return \__( 'The license is locked, so these settings are read-only. Renew or fix the license to make changes.', 'melapress-login-security' );
		}

		/**
		 * Ends an AJAX request that tried to change read-only settings.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function send_read_only_error() {
			\wp_send_json_error(
				array(
					'code'    => 'license_locked',
					'message' => static::get_read_only_message(),
				),
				403
			);
		}

		/**
		 * Returns the license facts that explain why the license is locked.
		 *
		 * @return array $license_state - See the provider's get_frozen_license_state(), or an empty array when the license is not locked.
		 *
		 * @since 2.5.0
		 */
		public static function get_frozen_license_state(): array {
			$provider = static::get_provider();

			if ( null === $provider ) {
				return array();
			}

			return $provider::get_frozen_license_state();
		}

		/**
		 * Checks whether the site has no paid, features-enabled license.
		 *
		 * @return bool $is_free - True when the site uses the free plan or no provider is available.
		 *
		 * @since 2.5.0
		 */
		public static function is_free_plan(): bool {
			$provider = static::get_provider();

			return null === $provider || $provider::is_free_plan();
		}

		/**
		 * Returns the active plan name.
		 *
		 * @return string $plan_name - Plan name, or an empty string when there is no plan or no provider.
		 *
		 * @since 2.5.0
		 */
		public static function get_plan_name(): string {
			$provider = static::get_provider();

			if ( null === $provider ) {
				return '';
			}

			return $provider::get_plan_name();
		}

		/**
		 * Returns the plan name of the active trial.
		 *
		 * @return string $plan_name - Plan name, or an empty string when there is no active trial or no provider.
		 *
		 * @since 2.5.0
		 */
		public static function get_trial_plan_name(): string {
			$provider = static::get_provider();

			if ( null === $provider ) {
				return '';
			}

			return $provider::get_trial_plan_name();
		}

		/**
		 * Refreshes the cached license state from the active provider.
		 *
		 * @return bool $is_synchronized - True when synchronization completes.
		 *
		 * @since 2.5.0
		 */
		public static function sync_license(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::sync_license();
		}

		/**
		 * Deactivates the license through the active provider.
		 *
		 * @return bool $is_deactivated - True when deactivation completes.
		 *
		 * @since 2.5.0
		 */
		public static function deactivate_license(): bool {
			$provider = static::get_provider();

			return null !== $provider && $provider::deactivate_license();
		}

		/**
		 * Deletes the locally cached license data of the active provider.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_local_license_data() {
			$provider = static::get_provider();

			if ( null !== $provider ) {
				$provider::delete_local_license_data();
			}
		}
	}
}
