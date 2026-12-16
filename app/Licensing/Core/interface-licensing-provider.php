<?php
/**
 * Licensing provider interface.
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

if ( ! interface_exists( '\MLS\Licensing\Core\Licensing_Provider' ) ) {

	/**
	 * Defines the common API implemented by licensing providers.
	 *
	 * Providers only report license facts. Provider selection and the license key
	 * format checks live in the licensing factory, so every provider follows the
	 * same rules.
	 *
	 * @since 2.5.0
	 */
	interface Licensing_Provider {

		/**
		 * Initializes the licensing provider and registers its hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init();

		/**
		 * Checks whether the provider can be used in the current build.
		 *
		 * @return bool $is_available - True when the provider is available.
		 *
		 * @since 2.5.0
		 */
		public static function is_available(): bool;

		/**
		 * Returns the provider name stored as the selected licensing provider.
		 *
		 * @return string $provider_name - Provider name.
		 *
		 * @since 2.5.0
		 */
		public static function get_provider_name(): string;

		/**
		 * Checks whether the license is active and valid.
		 *
		 * @return bool $is_valid - True when the license is active and valid.
		 *
		 * @since 2.5.0
		 */
		public static function has_active_valid_license(): bool;

		/**
		 * Checks the cached license state without contacting the provider.
		 *
		 * Safe to call early in the request and on the front end.
		 *
		 * @return bool $is_valid - True when the cached license state is valid.
		 *
		 * @since 2.5.0
		 */
		public static function has_cached_valid_license(): bool;

		/**
		 * Checks whether premium code may be used, including during a trial.
		 *
		 * @return bool $can_use - True when premium code may be used.
		 *
		 * @since 2.5.0
		 */
		public static function can_use_premium_code(): bool;

		/**
		 * Checks whether the site has no paid, features-enabled license.
		 *
		 * @return bool $is_free - True when the site uses the free plan.
		 *
		 * @since 2.5.0
		 */
		public static function is_free_plan(): bool;

		/**
		 * Returns the active plan name.
		 *
		 * @return string $plan_name - Plan name, or an empty string when there is no plan.
		 *
		 * @since 2.5.0
		 */
		public static function get_plan_name(): string;

		/**
		 * Returns the plan name of the active trial.
		 *
		 * @return string $plan_name - Plan name, or an empty string when there is no active trial.
		 *
		 * @since 2.5.0
		 */
		public static function get_trial_plan_name(): string;

		/**
		 * Checks whether premium settings are read-only while premium features keep running.
		 *
		 * @return bool $is_frozen - True when premium settings must not be edited.
		 *
		 * @since 2.5.0
		 */
		public static function is_premium_frozen(): bool;

		/**
		 * Returns the license facts that explain why premium settings are read-only.
		 *
		 * @return array $license_state - License facts, or an empty array when premium settings are not frozen.
		 *
		 * @since 2.5.0
		 */
		public static function get_frozen_license_state(): array;

		/**
		 * Refreshes the cached license state from the provider.
		 *
		 * @return bool $is_synchronized - True when synchronization completes.
		 *
		 * @since 2.5.0
		 */
		public static function sync_license(): bool;

		/**
		 * Deletes locally cached provider license data.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_local_license_data();

		/**
		 * Activates a license key.
		 *
		 * @param string $license_key - License key to activate.
		 *
		 * @return bool|array|\WP_Error $result - True when the license is activated, or the reason it failed.
		 *
		 * @since 2.5.0
		 */
		public static function activate_license( string $license_key );

		/**
		 * Deactivates the current license.
		 *
		 * @return bool $is_deactivated - True when deactivation completes.
		 *
		 * @since 2.5.0
		 */
		public static function deactivate_license(): bool;

		/**
		 * Registers the callback that removes plugin data when the plugin is uninstalled.
		 *
		 * @param callable $callback - Uninstall callback.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function register_uninstall_handler( callable $callback );
	}
}
