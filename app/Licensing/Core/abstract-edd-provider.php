<?php
/**
 * EDD licensing provider base class.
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

if ( ! class_exists( '\MLS\Licensing\Core\Abstract_EDD_Provider' ) ) {

	/**
	 * Licenses the plugin through the Melapress store (EDD Software Licensing).
	 *
	 * License state belongs to the whole installation, so on multisite it is stored as network
	 * (site) options and transients. The plugin's EDD_Provider extends this class and adds the
	 * plugin-specific parts: notices, network licensing and storage kept for older versions.
	 *
	 * @since 2.5.0
	 */
	abstract class Abstract_EDD_Provider implements Licensing_Provider {

		/**
		 * How often the license is checked with the store.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_CHECK_INTERVAL = 2 * DAY_IN_SECONDS;

		/**
		 * How long a previously valid license keeps working while the store can't be reached or answers inconclusively.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const CHECK_GRACE_PERIOD = 7 * DAY_IN_SECONDS;

		/**
		 * How long to wait before checking again after an inconclusive answer.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const CHECK_RETRY_INTERVAL = HOUR_IN_SECONDS;

		/**
		 * Timeout of the background license check, in seconds.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const CHECK_TIMEOUT = 5;

		/**
		 * Timeout of store requests made while an administrator waits, in seconds.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const REQUEST_TIMEOUT = 15;

		/**
		 * Statuses that are a definite statement about the license itself and are applied immediately.
		 *
		 * Every other non-valid status may be about one request (a proxy, a truncated payload, a
		 * store-side error), so it goes through the grace period instead.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		public const AUTHORITATIVE_NEGATIVE_STATUSES = array( 'expired', 'disabled', 'revoked' );

		/**
		 * Statuses the store reports for a license key that works but is not activated for this site's URL.
		 *
		 * - "site_inactive": the license is in use, but not on this URL.
		 * - "inactive": the license is not active on any site.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		public const INACTIVE_SITE_STATUSES = array( 'site_inactive', 'inactive' );

		/**
		 * Status stored when the store couldn't confirm the license for the whole grace period and the stored expiry date has passed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNVERIFIED_STATUS = 'unverified';

		/**
		 * Locked reason: the license has expired.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_EXPIRED = 'expired';

		/**
		 * Locked reason: the license was refunded, revoked or disabled in the store.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_REVOKED = 'revoked';

		/**
		 * Locked reason: the store couldn't confirm the license for the grace period, and the stored expiry date has passed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_UNVERIFIED = 'unverified';

		/**
		 * Locked reason: the license has fewer activations than the sites that use it.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_NO_ACTIVATIONS = 'no_activations';

		/**
		 * Store errors after which the next product is tried: the key belongs to another product, or the store did not find it.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		public const PRODUCT_MISMATCH_ERRORS = array( 'key_mismatch', 'item_name_mismatch', 'invalid_item_id', 'missing' );

		/**
		 * Option name prefix the updater uses to remember failed store requests.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const CACHE_KEY_PREFIX = 'edd_sl_failed_http_';

		/**
		 * Whether the provider hooks have been registered.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $initialized = false;

		/**
		 * Licensing banners of this request, from get_license_banners(). Null until they are worked out.
		 *
		 * @var array|null
		 *
		 * @since 2.5.0
		 */
		private static $banners = null;

		/**
		 * How long the "license active again" message is shown, at most.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const ACTIVE_AGAIN_PERIOD = 7 * DAY_IN_SECONDS;

		/**
		 * Banner dismissal mode: licensing problem banners can't be dismissed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const BANNER_DISMISSAL_NONE = 'none';

		/**
		 * Banner dismissal mode: licensing problem banners can be dismissed for the current login session.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const BANNER_DISMISSAL_SESSION = 'session';

		/*
		|----------------------------------------------------------------------
		| Setup and identity.
		|----------------------------------------------------------------------
		*/

		/**
		 * Registers the EDD license hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init() {
			if ( self::$initialized || ! static::is_available() ) {
				return;
			}

			self::$initialized = true;

			\add_action( 'admin_init', array( static::class, 'maybe_check_license' ) );

			// Update checks also run in WP-Cron, WP-CLI, REST and remote managers, where admin_init never fires.
			if ( \did_action( 'init' ) ) {
				static::setup_updater();
			} else {
				\add_action( 'init', array( static::class, 'setup_updater' ), 0 );
			}

			\add_filter( 'plugins_api', array( static::class, 'override_plugin_homepage' ), 20, 3 );

			/**
			 * Licensing messages are our own banners, printed at the top of every admin screen. They don't use the admin
			 * notices hooks, because other plugins can clear those.
			 */
			\add_action( 'in_admin_header', array( static::class, 'license_notices' ) );

			\add_action( 'admin_enqueue_scripts', array( static::class, 'enqueue_banner_assets' ) );

			\add_action( 'wp_ajax_' . self::get_dismiss_action(), array( static::class, 'ajax_dismiss_license_banner' ) );

			// Runs after the plugin menus, including the license submenu that is moved last.
			\add_action( \is_multisite() ? 'network_admin_menu' : 'admin_menu', array( static::class, 'add_menu_badge' ), 100000 );

			\add_action( 'after_plugin_row_' . \plugin_basename( Licensing_Config::PLUGIN_FILE ), array( static::class, 'render_plugin_row' ) );

			static::on_init();
		}

		/**
		 * Runs after the provider hooks are registered, for the plugin's own EDD hooks.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_init() {
		}

		/**
		 * Checks whether EDD licensing can be used.
		 *
		 * @return bool $is_available - True unless disabled with the EDD availability filter.
		 *
		 * @since 2.5.0
		 */
		public static function is_available(): bool {
			/**
			 * Filters whether EDD licensing is available.
			 *
			 * @param bool $is_available - Whether EDD licensing can be used.
			 *
			 * @since 2.4.0
			 */
			return (bool) \apply_filters( Licensing_Config::EDD_AVAILABLE_FILTER, true );
		}

		/**
		 * Returns the provider name.
		 *
		 * @return string $provider_name - EDD provider name.
		 *
		 * @since 2.5.0
		 */
		public static function get_provider_name(): string {
			return Licensing_Config::EDD_PROVIDER_NAME;
		}

		/**
		 * Returns the pricing page URL.
		 *
		 * @return string $url - Pricing page URL.
		 *
		 * @since 2.5.0
		 */
		public static function get_pricing_url(): string {
			return Licensing_Config::PRICING_URL;
		}

		/**
		 * Returns the store account page URL, where licenses are renewed.
		 *
		 * @return string $url - Account page URL.
		 *
		 * @since 2.5.0
		 */
		public static function get_account_url(): string {
			return Licensing_Config::MY_ACCOUNT_URL;
		}

		/**
		 * Checks whether the current user can see and manage the license.
		 *
		 * @return bool $can_manage - True when the current user can manage the license.
		 *
		 * @since 2.5.0
		 */
		protected static function current_user_can_manage(): bool {
			// A network's license is managed in the network admin, so site admins of a network can't act on it.
			if ( \is_multisite() ) {
				return \current_user_can( 'manage_network_options' );
			}

			return \current_user_can( 'manage_options' );
		}

		/*
		|----------------------------------------------------------------------
		| Storage.
		|----------------------------------------------------------------------
		*/

		/**
		 * Reads a license option, network-wide on multisite.
		 *
		 * @param string $option_name   - Option name.
		 * @param mixed  $default_value - Value returned when the option does not exist.
		 *
		 * @return mixed $value - Option value, or the default value.
		 *
		 * @since 2.5.0
		 */
		protected static function get_stored_value( string $option_name, $default_value = false ) {
			return \get_site_option( $option_name, $default_value );
		}

		/**
		 * Saves a license option, network-wide on multisite.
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
		}

		/**
		 * Deletes a license option, network-wide on multisite.
		 *
		 * @param string $option_name - Option name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_stored_value( string $option_name ) {
			\delete_site_option( $option_name );
		}

		/**
		 * Saves a license option, for license code outside the provider, such as network licensing.
		 *
		 * @param string $option_name - Option name.
		 * @param mixed  $value       - Option value.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function update_license_option( string $option_name, $value ) {
			static::update_stored_value( $option_name, $value );

			self::license_options_changed();
		}

		/**
		 * Runs after the license key, status or data changed.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function license_options_changed() {
			static::reset_banners();

			self::update_locked_reason();

			static::on_license_options_changed();
		}

		/**
		 * Stores the current locked reason, and records when a locked license became active again.
		 *
		 * The reason is compared with the one stored at the last change, because the status and the license data are
		 * written one after the other and neither write alone tells whether the license left the locked status.
		 * The 2.5.0 migration also calls it, to store the reason of a site that was already locked before the update.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function update_locked_reason() {
			$previous_reason = (string) static::get_stored_value( Licensing_Config::LOCKED_REASON_OPTION, '' );
			$reason          = static::get_locked_reason();

			if ( '' !== $reason ) {
				static::delete_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION );
			} elseif ( '' !== $previous_reason && static::has_active_valid_license() ) {
				static::update_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION, time() );

				// Update data saved while locked has no package, and the update check would keep it until it expires.
				EDD_Plugin_Updater::delete_cache( static::get_license_key() );
				\delete_site_transient( 'update_plugins' );

				// Dismissed banners are forgotten, so a later lock shows again, also within the same login session.
				\delete_metadata( 'user', 0, self::get_dismissed_meta_key(), '', true );
			}

			if ( $reason === $previous_reason ) {
				return;
			}

			if ( '' === $reason ) {
				static::delete_stored_value( Licensing_Config::LOCKED_REASON_OPTION );

				return;
			}

			static::update_stored_value( Licensing_Config::LOCKED_REASON_OPTION, $reason );
		}

		/**
		 * Runs after the license key, status or data changed, for plugins that keep a copy elsewhere.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_license_options_changed() {
		}

		/**
		 * Returns the stored license key.
		 *
		 * @return string $license_key - License key, or an empty string when none is stored.
		 *
		 * @since 2.5.0
		 */
		public static function get_license_key(): string {
			$license_key = static::get_stored_value( Licensing_Config::LICENSE_KEY_OPTION, '' );

			return is_string( $license_key ) ? $license_key : '';
		}

		/**
		 * Returns the license status last reported by the store.
		 *
		 * @return string $status - License status, or an empty string when none is stored.
		 *
		 * @since 2.5.0
		 */
		public static function get_license_status(): string {
			$status = static::get_stored_value( Licensing_Config::LICENSE_STATUS_OPTION, '' );

			return is_string( $status ) ? $status : '';
		}

		/**
		 * Returns the license data last returned by the store.
		 *
		 * @return array $license_data - License data, or an empty array when none is stored.
		 *
		 * @since 2.5.0
		 */
		public static function get_license_data(): array {
			$license_data = static::get_stored_value( Licensing_Config::LICENSE_DATA_OPTION, array() );

			return is_array( $license_data ) ? $license_data : array();
		}

		/*
		|----------------------------------------------------------------------
		| License state.
		|----------------------------------------------------------------------
		*/

		/**
		 * Checks whether the license is active and valid.
		 *
		 * @return bool $is_valid - True when the stored license status is valid, the network is within the license limit, and the license is not locked.
		 *
		 * @since 2.5.0
		 */
		public static function has_active_valid_license(): bool {
			if ( ! static::has_valid_license_status() ) {
				return false;
			}

			if ( static::is_network_over_limit() ) {
				return false;
			}

			// A valid license used on more sites than it covers is locked, not active.
			return ! static::is_locked();
		}

		/**
		 * Checks whether the store reported the license as valid.
		 *
		 * @return bool $is_valid - True when the stored license status is valid.
		 *
		 * @since 2.5.0
		 */
		public static function has_valid_license_status(): bool {
			return 'valid' === static::get_license_status();
		}

		/**
		 * Checks whether the network has more sites than the license covers.
		 *
		 * @return bool $is_over_limit - Always false here, network licensing can override it.
		 *
		 * @since 2.5.0
		 */
		protected static function is_network_over_limit(): bool {
			return false;
		}

		/**
		 * Returns why the license is locked: premium features keep running, but settings are read-only and updates stop.
		 *
		 * @return string $reason - One of the LOCKED_* constants, or an empty string when the license is not locked.
		 *
		 * @since 2.5.0
		 */
		public static function get_locked_reason(): string {
			if ( '' === static::get_license_key() ) {
				return '';
			}

			$status = static::get_license_status();

			if ( 'expired' === $status ) {
				return self::LOCKED_EXPIRED;
			}

			if ( 'disabled' === $status || 'revoked' === $status ) {
				return self::LOCKED_REVOKED;
			}

			if ( self::UNVERIFIED_STATUS === $status ) {
				return self::LOCKED_UNVERIFIED;
			}

			// A valid license used on more sites than it covers, for example after a downgrade.
			$activations_left = static::get_license_data()['activations_left'] ?? null;

			if ( 'valid' === $status && is_numeric( $activations_left ) && 0 > (int) $activations_left ) {
				return self::LOCKED_NO_ACTIVATIONS;
			}

			// Network sites added without a free activation lock the license once the renewal date has passed.
			if ( 'valid' === $status && static::has_unlicensed_sites_past_renewal() ) {
				return self::LOCKED_NO_ACTIVATIONS;
			}

			return '';
		}

		/**
		 * Checks whether network sites added without a free activation are still unlicensed after the renewal date.
		 *
		 * @return bool $is_past_renewal - Always false here, network licensing can override it.
		 *
		 * @since 2.5.0
		 */
		protected static function has_unlicensed_sites_past_renewal(): bool {
			return false;
		}

		/**
		 * Checks whether the license is locked.
		 *
		 * @return bool $is_locked - True when premium features keep running, but settings are read-only and updates stop.
		 *
		 * @since 2.5.0
		 */
		public static function is_locked(): bool {
			return '' !== static::get_locked_reason();
		}

		/**
		 * Checks whether premium settings are read-only while premium features keep running.
		 *
		 * @return bool $is_frozen - True while the license is locked.
		 *
		 * @since 2.5.0
		 */
		public static function is_premium_frozen(): bool {
			return static::is_locked();
		}

		/**
		 * Returns the license facts that explain why the license is locked.
		 *
		 * The keys up to 'license_page_url' are the ones other Melapress plugins already use.
		 *
		 * @return array $license_state - 'is_expired', 'expires_at', 'license_limit', 'site_count', 'failed_count', 'fix_url', 'license_page_url', 'reason', 'activations_left', 'renew_url' and 'upgrade_url', or an empty array when the license is not locked.
		 *
		 * @since 2.5.0
		 */
		public static function get_frozen_license_state(): array {
			$reason = static::get_locked_reason();

			if ( '' === $reason ) {
				return array();
			}

			$license_data = static::get_license_data();
			$site_count   = 1;
			$failed_count = 0;

			if ( \is_multisite() ) {
				$network      = Licensing_Config::MULTISITE_LICENSING_CLASS;
				$site_count   = $network::get_site_count();
				$active_count = count( Licensing_Helper::get_active_site_urls_multisite( $network::get_network_sites_activation_entries() ) );
				$failed_count = max( 0, $site_count - $active_count );
			}

			return array(
				'is_expired'       => self::LOCKED_EXPIRED === $reason,
				'expires_at'       => (string) ( $license_data['expires'] ?? '' ),
				'license_limit'    => (int) ( $license_data['license_limit'] ?? 0 ),
				'site_count'       => (int) $site_count,
				'failed_count'     => (int) $failed_count,
				'fix_url'          => static::get_account_url(),
				'license_page_url' => static::get_license_page_url(),
				'reason'           => $reason,
				'activations_left' => $license_data['activations_left'] ?? null,
				'renew_url'        => static::get_account_url(),
				'upgrade_url'      => static::get_account_url(),
			);
		}

		/**
		 * Checks whether premium code may be used.
		 *
		 * @return bool $can_use - True when the license is valid, or premium settings are read-only.
		 *
		 * @since 2.5.0
		 */
		public static function can_use_premium_code(): bool {
			return static::has_active_valid_license() || static::is_premium_frozen();
		}

		/**
		 * Checks the cached license state without contacting the store.
		 *
		 * @return bool $is_valid - True when premium code may run.
		 *
		 * @since 2.5.0
		 */
		public static function has_cached_valid_license(): bool {
			// The EDD license checks only read stored data and never contact the store, so the regular check is already the cached one.
			return static::can_use_premium_code();
		}

		/**
		 * Checks whether the site has no valid license.
		 *
		 * @return bool $is_free - True when premium code may not run.
		 *
		 * @since 2.5.0
		 */
		public static function is_free_plan(): bool {
			return ! static::can_use_premium_code();
		}

		/**
		 * Returns the plan granted by the licensed EDD product.
		 *
		 * @return string $plan_name - Plan name, or an empty string when premium code may not run.
		 *
		 * @since 2.5.0
		 */
		public static function get_plan_name(): string {
			if ( ! static::can_use_premium_code() ) {
				return '';
			}

			$item_id = static::get_stored_item_id();

			if ( isset( Licensing_Config::EDD_PRODUCT_PLANS[ $item_id ] ) ) {
				return Licensing_Config::EDD_PRODUCT_PLANS[ $item_id ];
			}

			return static::get_plan_name_fallback();
		}

		/**
		 * Returns the plan name when the stored license data has no known product ID.
		 *
		 * @return string $plan_name - Always an empty string here, plugins with older license data can override it.
		 *
		 * @since 2.5.0
		 */
		protected static function get_plan_name_fallback(): string {
			return '';
		}

		/**
		 * Returns the plan of the active trial.
		 *
		 * @return string $plan_name - Always empty, EDD licenses have no trials.
		 *
		 * @since 2.5.0
		 */
		public static function get_trial_plan_name(): string {
			return '';
		}

		/**
		 * Returns the EDD product IDs this plugin can be licensed with, in the order they are tried.
		 *
		 * @return int[] $item_ids - EDD product IDs.
		 *
		 * @since 2.5.0
		 */
		public static function get_item_ids(): array {
			return array_keys( Licensing_Config::EDD_PRODUCT_PLANS );
		}

		/**
		 * Returns the EDD product ID stored with the license data.
		 *
		 * @return int $item_id - EDD product ID, or 0 when unknown.
		 *
		 * @since 2.5.0
		 */
		public static function get_stored_item_id(): int {
			$license_data = static::get_license_data();

			return (int) ( $license_data['item_id'] ?? 0 );
		}

		/**
		 * Returns the EDD product ID to deactivate a license key with.
		 *
		 * License data stored by older versions may have no product ID. The store is then asked which
		 * product the key belongs to, without using an activation, so the deactivation can free it.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return int $item_id - EDD product ID, or 0 when the store can't confirm one.
		 *
		 * @since 2.5.0
		 */
		public static function get_item_id_for_deactivation( string $license_key ): int {
			$item_id = static::get_stored_item_id();

			if ( $item_id > 0 || '' === $license_key ) {
				return $item_id;
			}

			$license_data = static::find_license_product( $license_key, static::get_item_ids(), '', self::REQUEST_TIMEOUT );

			if ( \is_wp_error( $license_data ) ) {
				return 0;
			}

			return (int) ( $license_data['item_id'] ?? 0 );
		}

		/*
		|----------------------------------------------------------------------
		| Activation and deactivation.
		|----------------------------------------------------------------------
		*/

		/**
		 * Refreshes the license state from the store.
		 *
		 * @return bool $is_synchronized - True when the license is valid after the check.
		 *
		 * @since 2.5.0
		 */
		public static function sync_license(): bool {
			/**
			 * A lock can start without any license change, for example at the renewal date of a network with unlicensed
			 * sites. It is stored first, so the sync records that the license is active again when it lifts the lock.
			 */
			static::update_locked_reason();

			if ( \is_multisite() ) {
				return static::sync_network_license();
			}

			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			return static::check_license( $license_key );
		}

		/**
		 * Refreshes the license state of the whole network from the store.
		 *
		 * @return bool $is_synchronized - True when the license is valid after the check.
		 *
		 * @since 2.5.0
		 */
		protected static function sync_network_license(): bool {
			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			return static::check_license( $license_key );
		}

		/**
		 * Activates a license key, for every site of the network on multisite.
		 *
		 * Callers must check permissions and nonces before calling this method. A failed attempt puts the
		 * license options back exactly as they were, because the store's answer is stored before it is
		 * checked and a rejected key must not leave license data behind.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool|array|\WP_Error $result - True when the license is activated, an array with 'success' and 'message' for a partial network activation, or the reason it failed.
		 *
		 * @since 2.5.0
		 */
		public static function activate_license( string $license_key ) {
			$snapshot = self::get_license_options_snapshot();

			if ( \is_multisite() ) {
				$result = static::activate_network_license( $license_key );
			} else {
				$result = static::activate_single_site_license( $license_key );
			}

			// A partial network activation still licenses the network.
			if ( true === $result || ( is_array( $result ) && ! empty( $result['success'] ) ) ) {
				return $result;
			}

			// A failed check of the stored network key must keep the status the store just confirmed.
			if ( ! \is_wp_error( $result ) || Abstract_EDD_Multisite_Licensing::LICENSE_CHECK_FAILED_ERROR !== $result->get_error_code() ) {
				self::restore_license_options_snapshot( $snapshot );
			}

			$error_code   = 'activation_failed';
			$message      = '';
			$error_values = array();

			if ( \is_wp_error( $result ) ) {
				$error_code = (string) $result->get_error_code();
				$message    = $result->get_error_message();

				// For example the site count and the free activations of a network with too few.
				if ( is_array( $result->get_error_data() ) ) {
					$error_values = $result->get_error_data();
				}
			}

			if ( empty( $message ) ) {
				$message = \__( 'The license could not be activated.', 'melapress-login-security' );
			}

			// Errors the user can fix get a longer message for the license page, with what to do next.
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;
			$html    = $notices::get_activation_error_html( $error_code, $error_values );

			if ( '' !== $html ) {
				return new \WP_Error( $error_code, $message, array( 'html' => $html ) );
			}

			return new \WP_Error( $error_code, $message );
		}

		/**
		 * Activates a license key for every site of the network.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool|array|\WP_Error $result - True on success, or the reason activation failed.
		 *
		 * @since 2.5.0
		 */
		protected static function activate_network_license( string $license_key ) {
			return static::activate_single_site_license( $license_key );
		}

		/**
		 * Returns the names of the options an activation attempt can write, which a failed attempt puts back.
		 *
		 * @return string[] $option_names - Option names.
		 *
		 * @since 2.5.0
		 */
		protected static function get_snapshot_option_names(): array {
			return array(
				Licensing_Config::LICENSE_KEY_OPTION,
				Licensing_Config::LICENSE_STATUS_OPTION,
				Licensing_Config::LICENSE_DATA_OPTION,
				Licensing_Config::LAST_VALID_OPTION,
				Licensing_Config::NETWORK_SITES_OPTION,
				// A new network key deletes the renewal records of the previous one.
				Licensing_Config::UNLICENSED_SITES_OPTION,
				/**
				 * Hardening change: the locked reason and the "active again" record belong to the license state. They are put
				 * back with it, so a rejected key leaves no locked or "active again" record behind, and removes none.
				 */
				Licensing_Config::LOCKED_REASON_OPTION,
				Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION,
			);
		}

		/**
		 * Returns the options an activation attempt can write, with their current values.
		 *
		 * @return array $snapshot - Option values keyed by option name, null for options that do not exist.
		 *
		 * @since 2.5.0
		 */
		private static function get_license_options_snapshot(): array {
			$snapshot = array();

			// Read through the provider, so the values restored are the ones the provider used.
			foreach ( static::get_snapshot_option_names() as $option_name ) {
				$snapshot[ $option_name ] = static::get_stored_value( $option_name, null );
			}

			return $snapshot;
		}

		/**
		 * Puts the license options back as they were before an activation attempt.
		 *
		 * @param array $snapshot - Values from get_license_options_snapshot().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function restore_license_options_snapshot( array $snapshot ) {
			foreach ( $snapshot as $option_name => $value ) {
				if ( null === $value ) {
					static::delete_stored_value( $option_name );
				} else {
					static::update_stored_value( $option_name, $value );
				}
			}

			// The cached answer belongs to the failed attempt, so the next check asks the store again.
			\delete_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT );

			self::license_options_changed();
		}

		/**
		 * Activates a license key on a single site, trying each EDD product until one accepts the key.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool|\WP_Error $result - True on success, or the reason activation failed.
		 *
		 * @since 2.5.0
		 */
		public static function activate_single_site_license( string $license_key ) {
			$is_unknown_key = true;

			foreach ( static::get_item_ids() as $item_id ) {
				$result = static::try_activate_license( $license_key, $item_id );

				if ( true === $result ) {
					static::check_license( $license_key );

					return true;
				}

				$error_code = $result->get_error_code();

				// The key belongs to another product, try the next one.
				if ( in_array( $error_code, self::PRODUCT_MISMATCH_ERRORS, true ) ) {
					if ( 'missing' !== $error_code ) {
						$is_unknown_key = false;
					}

					continue;
				}

				return $result;
			}

			// No product knows the key, so it was mistyped or does not exist.
			if ( $is_unknown_key ) {
				return new \WP_Error( 'missing', static::get_activation_error_message( 'missing' ) );
			}

			return new \WP_Error( 'item_name_mismatch', static::get_activation_error_message( 'item_name_mismatch' ) );
		}

		/**
		 * Stores a license status, with the time of a valid answer, and schedules the next license check.
		 *
		 * @param string $status - Status reported by the store.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function store_license_status( string $status ) {
			static::update_stored_value( Licensing_Config::LICENSE_STATUS_OPTION, $status );

			if ( 'valid' === $status ) {
				static::update_stored_value( Licensing_Config::LAST_VALID_OPTION, time() );
			}

			\set_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT, true, self::LICENSE_CHECK_INTERVAL );

			self::license_options_changed();
		}

		/**
		 * Stores confirmed license data and refreshes the updater when its product changes.
		 *
		 * @param array $license_data - Confirmed license data.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function store_confirmed_license_data( array $license_data ) {
			$previous_item_id = static::get_stored_item_id();

			static::update_stored_value( Licensing_Config::LICENSE_DATA_OPTION, $license_data );

			\delete_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT );

			if ( static::get_stored_item_id() !== $previous_item_id ) {
				EDD_Plugin_Updater::delete_cache( static::get_license_key() );

				static::setup_updater();
			}

			self::license_options_changed();
		}

		/**
		 * Activates a license key for one EDD product and site URL.
		 *
		 * @param string $license_key  - EDD license key.
		 * @param int    $item_id      - EDD product ID.
		 * @param string $url          - Site URL to activate, the current home URL when empty.
		 * @param bool   $store_result - Whether to store the answer as this installation's license state. Network code activating single sites passes false.
		 *
		 * @return bool|\WP_Error $result - True on success, or the reason activation failed.
		 *
		 * @since 2.5.0
		 */
		public static function try_activate_license( string $license_key, int $item_id, string $url = '', bool $store_result = true ) {
			if ( '' === $url ) {
				$url = \home_url();
			}

			$license_data = static::store_request(
				array(
					'edd_action' => 'activate_license',
					'license'    => $license_key,
					'item_id'    => $item_id,
					'url'        => $url,
				),
				self::REQUEST_TIMEOUT
			);

			if ( \is_wp_error( $license_data ) ) {
				return $license_data;
			}

			$is_valid = 'valid' === ( $license_data['license'] ?? '' );

			// A successful activation identifies the product even when the store omits it from the answer.
			if ( $is_valid && empty( $license_data['item_id'] ) ) {
				$license_data['item_id'] = $item_id;
			}

			// An answer about one site of a network must not replace the whole network's license state.
			if ( $store_result ) {
				static::update_stored_value( Licensing_Config::LICENSE_KEY_OPTION, $license_key );

				if ( $is_valid ) {
					self::store_confirmed_license_data( $license_data );
				} else {
					static::update_stored_value( Licensing_Config::LICENSE_DATA_OPTION, $license_data );
				}

				static::store_license_status( (string) ( $license_data['license'] ?? 'invalid' ) );
			}

			if ( $is_valid ) {
				return true;
			}

			$error_code = (string) ( $license_data['error'] ?? '' );

			// WP_Error ignores an empty code, so a failure without a store error uses activation_failed.
			if ( empty( $error_code ) ) {
				$error_code = 'activation_failed';
			}

			return new \WP_Error( $error_code, static::get_activation_error_message( $error_code ) );
		}

		/**
		 * Deactivates the license, for every site of the network on multisite, and removes the local license data.
		 *
		 * @return bool $is_deactivated - True when the store confirmed the deactivation.
		 *
		 * @since 2.5.0
		 */
		public static function deactivate_license(): bool {
			if ( \is_multisite() ) {
				return static::deactivate_network_license();
			}

			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			$is_deactivated = static::try_deactivate_for_url( $license_key, static::get_item_id_for_deactivation( $license_key ), \home_url() );

			// The administrator chose to deactivate, so local license data goes even when the store can't be reached.
			static::delete_local_license_data();

			return $is_deactivated;
		}

		/**
		 * Deactivates the license for every site of the network and removes the local license data.
		 *
		 * @return bool $is_deactivated - True when the store confirmed the deactivation.
		 *
		 * @since 2.5.0
		 */
		protected static function deactivate_network_license(): bool {
			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			$is_deactivated = static::try_deactivate_for_url( $license_key, static::get_item_id_for_deactivation( $license_key ), \home_url() );

			static::delete_local_license_data();

			return $is_deactivated;
		}

		/**
		 * Deactivates a license key for one site URL.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int    $item_id     - EDD product ID, 0 when unknown.
		 * @param string $url         - Site URL to deactivate.
		 *
		 * @return bool $is_deactivated - True when the store confirmed the deactivation.
		 *
		 * @since 2.5.0
		 */
		public static function try_deactivate_for_url( string $license_key, int $item_id, string $url ): bool {
			$api_params = array(
				'edd_action' => 'deactivate_license',
				'license'    => $license_key,
				'url'        => $url,
			);

			if ( $item_id > 0 ) {
				$api_params['item_id'] = $item_id;
			}

			$license_data = static::store_request( $api_params, self::REQUEST_TIMEOUT );

			return is_array( $license_data ) && isset( $license_data['license'] ) && 'deactivated' === $license_data['license'];
		}

		/**
		 * Deletes the locally stored license data.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_local_license_data() {
			$license_key = static::get_license_key();

			if ( '' !== $license_key ) {
				EDD_Plugin_Updater::delete_cache( $license_key );
			}

			static::delete_stored_value( Licensing_Config::LICENSE_STATUS_OPTION );

			static::delete_stored_value( Licensing_Config::LICENSE_KEY_OPTION );

			static::delete_stored_value( Licensing_Config::LICENSE_DATA_OPTION );

			static::delete_stored_value( Licensing_Config::LAST_VALID_OPTION );

			// The "active again" message belongs to the license that was removed.
			static::delete_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION );

			\delete_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT );

			\delete_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT );

			// Banners dismissed for the removed license don't apply to a later one.
			\delete_metadata( 'user', 0, self::get_dismissed_meta_key(), '', true );

			static::delete_network_data();

			self::license_options_changed();
		}

		/**
		 * Deletes the network licensing data, such as the activation of each site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_network_data() {
		}

		/**
		 * Frees the store activations and removes the local license data when the plugin is uninstalled.
		 *
		 * Runs whether or not the "delete data" setting is enabled, and also when EDD is disabled with
		 * the EDD availability filter: a deleted plugin must not keep using activations or leave its
		 * license key behind.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function uninstall_cleanup() {
			if ( '' !== static::get_license_key() ) {
				if ( \is_multisite() ) {
					static::free_network_activations_on_uninstall();
				} else {
					static::deactivate_license();
				}
			}

			static::delete_local_license_data();
		}

		/**
		 * Frees the store activations of every site of the network when the plugin is uninstalled.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function free_network_activations_on_uninstall() {
			static::deactivate_network_license();
		}

		/**
		 * Registers the callback that removes plugin data when the plugin is uninstalled.
		 *
		 * @param callable $callback - Uninstall callback.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function register_uninstall_handler( callable $callback ) {
			\register_uninstall_hook( Licensing_Config::PLUGIN_FILE, $callback );
		}

		/*
		|----------------------------------------------------------------------
		| License checks.
		|----------------------------------------------------------------------
		*/

		/**
		 * Asks the store about a license, without using an activation.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int    $item_id     - EDD product ID, the stored one when 0.
		 * @param string $url         - Site URL to check, the current home URL when empty.
		 * @param int    $timeout     - Request timeout, in seconds.
		 *
		 * @return array|\WP_Error $license_data - Decoded answer, or an error when the store gave no usable answer.
		 *
		 * @since 2.5.0
		 */
		public static function request_license_check( string $license_key, int $item_id = 0, string $url = '', int $timeout = self::CHECK_TIMEOUT ) {
			$api_params = array(
				'edd_action' => 'check_license',
				'license'    => $license_key,
				'url'        => '' === $url ? \home_url() : $url,
			);

			if ( 0 === $item_id ) {
				$item_id = static::get_stored_item_id();
			}

			if ( $item_id > 0 ) {
				$api_params['item_id'] = $item_id;
			}

			$license_data = static::store_request( $api_params, $timeout );

			// Keep the product used for this check when the store does not repeat it in the answer.
			if ( is_array( $license_data ) && empty( $license_data['item_id'] ) && $item_id > 0 ) {
				$license_data['item_id'] = $item_id;
			}

			return $license_data;
		}

		/**
		 * Checks whether an answer explicitly identifies a product mismatch rather than an unknown key.
		 *
		 * @param array $license_data - Store answer.
		 *
		 * @return bool $is_mismatch - Whether another supported product can be checked.
		 *
		 * @since 2.5.0
		 */
		private static function is_product_mismatch( array $license_data ): bool {
			$status         = is_string( $license_data['license'] ?? null ) ? $license_data['license'] : '';
			$known_statuses = array_merge( array( 'valid' ), self::AUTHORITATIVE_NEGATIVE_STATUSES, self::INACTIVE_SITE_STATUSES );

			if ( in_array( $status, $known_statuses, true ) ) {
				return false;
			}

			// A missing key is not evidence that an existing license changed products.
			$mismatch_codes = array_diff( self::PRODUCT_MISMATCH_ERRORS, array( 'missing' ) );

			return in_array( $status, $mismatch_codes, true ) || in_array( $license_data['error'] ?? '', $mismatch_codes, true );
		}

		/**
		 * Asks the store about a license for each given product, without using an activation, until one product confirms the key.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int[]  $item_ids    - Products to check, in order.
		 * @param string $url         - Site URL to check, the current home URL when empty.
		 * @param int    $timeout     - Timeout of each request, in seconds.
		 *
		 * @return array|\WP_Error $license_data - Answer of the product that confirmed the key, or why none did: "store_unreachable" when an answer was missing or unusable, "missing" when no product knows the key, "item_name_mismatch" when the key belongs to another product.
		 *
		 * @since 2.5.0
		 */
		public static function find_license_product( string $license_key, array $item_ids, string $url = '', int $timeout = self::CHECK_TIMEOUT ) {
			$lookup_failed  = false;
			$is_unknown_key = true;
			$known_statuses = array_merge( array( 'valid' ), self::AUTHORITATIVE_NEGATIVE_STATUSES, self::INACTIVE_SITE_STATUSES );

			foreach ( $item_ids as $item_id ) {
				$license_data = static::request_license_check( $license_key, $item_id, $url, $timeout );

				if ( \is_wp_error( $license_data ) ) {
					$lookup_failed = true;

					continue;
				}

				$status = is_string( $license_data['license'] ?? null ) ? $license_data['license'] : '';

				if ( in_array( $status, $known_statuses, true ) && in_array( (int) ( $license_data['item_id'] ?? 0 ), static::get_item_ids(), true ) ) {
					return $license_data;
				}

				if ( self::is_product_mismatch( $license_data ) ) {
					$is_unknown_key = false;

					continue;
				}

				// "invalid" means the store doesn't know the key; any other answer can't be judged.
				if ( 'invalid' !== $status ) {
					$lookup_failed = true;
				}
			}

			// No product matched and an answer was unusable, so the key can't be judged as unknown or as belonging to another product.
			if ( $lookup_failed ) {
				return new \WP_Error( 'store_unreachable', \__( 'Could not reach the license server. Please try again.', 'melapress-login-security' ) );
			}

			if ( $is_unknown_key ) {
				return new \WP_Error( 'missing', static::get_activation_error_message( 'missing' ) );
			}

			return new \WP_Error( 'item_name_mismatch', static::get_activation_error_message( 'item_name_mismatch' ) );
		}

		/**
		 * Checks a license and tries the other supported products only after an explicit product mismatch.
		 *
		 * No activation is used, and each product is checked at most once. A failed lookup cannot turn
		 * an unreachable product into a definitive rejection of a previously valid license.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int    $item_id     - Product to check first, the stored product when 0.
		 * @param string $url         - Site URL to check, the current home URL when empty.
		 * @param int    $timeout     - Timeout of each request, in seconds.
		 *
		 * @return array|\WP_Error $license_data - Confirmed answer, original mismatch, or an inconclusive lookup error.
		 *
		 * @since 2.5.0
		 */
		public static function request_license_check_with_product_lookup( string $license_key, int $item_id = 0, string $url = '', int $timeout = self::CHECK_TIMEOUT ) {
			if ( 0 === $item_id ) {
				$item_id = static::get_stored_item_id();
			}

			$license_data = static::request_license_check( $license_key, $item_id, $url, $timeout );

			if ( \is_wp_error( $license_data ) || ! self::is_product_mismatch( $license_data ) ) {
				return $license_data;
			}

			$other_item_ids = array_values( array_diff( static::get_item_ids(), array( $item_id ) ) );
			$other_product  = static::find_license_product( $license_key, $other_item_ids, $url, $timeout );

			if ( ! \is_wp_error( $other_product ) ) {
				return $other_product;
			}

			if ( 'store_unreachable' === $other_product->get_error_code() ) {
				return new \WP_Error( 'product_lookup_failed', static::get_product_mismatch_message() );
			}

			// No product confirmed the key. Keep the original product and the grace period.
			return $license_data;
		}

		/**
		 * Stores the answer of a license check.
		 *
		 * @param array|\WP_Error $license_data - Answer from a license check.
		 *
		 * @return bool $is_valid - True while the license is valid or still within the grace period.
		 *
		 * @since 2.5.0
		 */
		public static function apply_license_check( $license_data ): bool {
			if ( \is_wp_error( $license_data ) ) {
				$is_product_mismatch = 'product_lookup_failed' === $license_data->get_error_code();
			} else {
				$is_product_mismatch = self::is_product_mismatch( $license_data );
			}

			$conclusive_statuses = array_merge( array( 'valid', 'invalid' ), self::AUTHORITATIVE_NEGATIVE_STATUSES, self::INACTIVE_SITE_STATUSES );
			$is_conclusive       = is_array( $license_data ) && in_array( $license_data['license'] ?? '', $conclusive_statuses, true );

			if ( $is_product_mismatch ) {
				\set_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT, true, self::LICENSE_CHECK_INTERVAL );
			} elseif ( $is_conclusive ) {
				\delete_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT );
			}

			// No usable answer from the licensing API (connection error, non-200, invalid JSON), so decide nothing.
			if ( \is_wp_error( $license_data ) || ! is_string( $license_data['license'] ?? null ) ) {
				return self::handle_inconclusive_check();
			}

			$status = $license_data['license'];

			// A valid answer, or a definite statement about the license itself, is applied immediately.
			if ( 'valid' === $status || in_array( $status, self::AUTHORITATIVE_NEGATIVE_STATUSES, true ) ) {
				self::store_confirmed_license_data( $license_data );

				static::store_license_status( $status );

				return 'valid' === $status;
			}

			return self::handle_inconclusive_check( $status, $license_data );
		}

		/**
		 * Checks the license with the store and stores the answer.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool $is_valid - True while the license is valid or still within the grace period.
		 *
		 * @since 2.5.0
		 */
		public static function check_license( string $license_key ): bool {
			return static::apply_license_check( static::request_license_check_with_product_lookup( $license_key ) );
		}

		/**
		 * Syncs the license of a single site when an administrator clicks Sync License, and activates it again when the store reports this site as inactive.
		 *
		 * @return bool|\WP_Error $result - True when the license is valid, or the reason it is not.
		 *
		 * @since 2.5.0
		 */
		public static function sync_single_site_license_manually() {
			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return new \WP_Error( 'license_key_missing', \__( 'There is no license key to sync.', 'melapress-login-security' ) );
			}

			$license_data = static::request_license_check_with_product_lookup( $license_key );
			$status       = '';

			if ( is_array( $license_data ) && is_string( $license_data['license'] ?? null ) ) {
				$status = $license_data['license'];
			}

			static::apply_license_check( $license_data );

			if ( in_array( $status, self::INACTIVE_SITE_STATUSES, true ) ) {
				$item_id = (int) ( $license_data['item_id'] ?? 0 );

				if ( 0 === $item_id ) {
					return static::activate_license( $license_key );
				}

				// The check already identified the product, so only activate that product for this URL.
				$snapshot = self::get_license_options_snapshot();
				$result   = static::try_activate_license( $license_key, $item_id );

				if ( true === $result ) {
					static::check_license( $license_key );

					return true;
				}

				self::restore_license_options_snapshot( $snapshot );

				return $result;
			}

			if ( is_array( $license_data ) && self::is_product_mismatch( $license_data ) ) {
				return new \WP_Error( 'product_mismatch', static::get_product_mismatch_message() );
			}

			if ( \is_wp_error( $license_data ) && 'product_lookup_failed' === $license_data->get_error_code() ) {
				return new \WP_Error( 'product_mismatch', $license_data->get_error_message() );
			}

			if ( 'valid' === $status ) {
				return true;
			}

			if ( '' === $status ) {
				return new \WP_Error( 'store_unreachable', \__( 'The license could not be synced. Please try again.', 'melapress-login-security' ) );
			}

			return new \WP_Error( $status, static::get_activation_error_message( $status ) );
		}

		/**
		 * Handles a license check that did not produce a trustworthy answer.
		 *
		 * A license that was valid keeps working for CHECK_GRACE_PERIOD, so a store outage or a proxy
		 * error page can't disconnect a paying customer. When the store still can't be reached after
		 * that, the stored expiry date decides. A short retry transient stops an unreachable store from
		 * causing a blocking request on every admin page load.
		 *
		 * @param string     $status       - Status reported by the store, if any.
		 * @param array|null $license_data - Data returned by the store, if any.
		 *
		 * @return bool $is_valid - True while the license is still honored.
		 *
		 * @since 2.5.0
		 */
		private static function handle_inconclusive_check( string $status = '', $license_data = null ): bool {
			$was_valid = static::has_valid_license_status();

			if ( $was_valid && ! self::grace_period_expired() ) {
				/**
				 * Keep the last good answer and try again sooner. The stored license data is kept: an
				 * error payload would remove the item_id the next check and the plan need.
				 */
				\set_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT, true, self::CHECK_RETRY_INTERVAL );

				return true;
			}

			if ( '' === $status ) {
				/**
				 * After the grace period, a license the store can't confirm is locked on its stored expiry date. It is stored
				 * as unverified rather than expired, so the message says the license couldn't be checked, and the next answer
				 * from the store replaces it.
				 */
				if ( $was_valid && self::stored_license_has_expired() ) {
					static::store_license_status( self::UNVERIFIED_STATUS );
				}

				// Nothing usable came back: keep the stored status, but stop asking the store on every request.
				\set_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT, true, self::CHECK_RETRY_INTERVAL );

				return false;
			}

			if ( is_array( $license_data ) ) {
				static::update_stored_value( Licensing_Config::LICENSE_DATA_OPTION, $license_data );
			}

			static::store_license_status( $status );

			return false;
		}

		/**
		 * Checks whether the expiry date in the stored license data has passed.
		 *
		 * The store sends the expiry as a date string in license checks, and as a Unix timestamp in
		 * some other answers, so both are read.
		 *
		 * @return bool $has_expired - True when the stored expiry date is in the past; false for lifetime licenses and missing or unreadable dates.
		 *
		 * @since 2.5.0
		 */
		private static function stored_license_has_expired(): bool {
			$expires_at = static::get_stored_expiry_timestamp();

			return 0 < $expires_at && $expires_at < time();
		}

		/**
		 * Returns the expiry date in the stored license data as a Unix timestamp.
		 *
		 * The store sends the expiry as a date string in license checks, and as a Unix timestamp in some other answers,
		 * so both are read.
		 *
		 * @return int $expires_at - Unix timestamp, or 0 for lifetime licenses and missing or unreadable dates.
		 *
		 * @since 2.5.0
		 */
		public static function get_stored_expiry_timestamp(): int {
			$license_data = static::get_license_data();
			$expires      = (string) ( $license_data['expires'] ?? '' );

			if ( '' === $expires || 'lifetime' === $expires ) {
				return 0;
			}

			if ( ctype_digit( $expires ) ) {
				return (int) $expires;
			}

			$expires_at = strtotime( $expires );

			if ( false === $expires_at ) {
				return 0;
			}

			return $expires_at;
		}

		/**
		 * Checks whether the grace period of a previously valid license has run out.
		 *
		 * @return bool $is_expired - True when the last valid answer is older than CHECK_GRACE_PERIOD.
		 *
		 * @since 2.5.0
		 */
		private static function grace_period_expired(): bool {
			$last_valid = (int) static::get_stored_value( Licensing_Config::LAST_VALID_OPTION, 0 );

			// Without a recorded time, the grace period starts with the first inconclusive check.
			if ( $last_valid <= 0 ) {
				$last_valid = time();

				static::update_stored_value( Licensing_Config::LAST_VALID_OPTION, $last_valid );
			}

			return ( time() - $last_valid ) > self::CHECK_GRACE_PERIOD;
		}

		/**
		 * Checks the license with the store when the cached answer has expired.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function maybe_check_license() {
			if ( \wp_doing_ajax() ) {
				return;
			}

			// The network license is checked from the main site only.
			if ( \is_multisite() && ! \is_main_site() ) {
				return;
			}

			$license_key = static::get_license_key();

			if ( '' === $license_key ) {
				return;
			}

			/**
			 * Activations of deleted sites the store didn't free yet are tried again in the background. This is checked before
			 * the cached license check, because creating or deleting a site refreshes that cache.
			 */
			if ( \is_multisite() ) {
				static::maybe_retry_network_deactivations();
			}

			if ( false !== \get_site_transient( Licensing_Config::LICENSE_CHECK_TRANSIENT ) ) {
				return;
			}

			/**
			 * Hardening change: on multisite the check changes the same license records as the other licensing jobs. If one of
			 * them holds the lock, this page load skips the check and the next page load runs it. The lock is only taken here,
			 * once the cached answer has expired, so most page loads don't write to the database.
			 */
			if ( ! static::try_lock_network_check() ) {
				return;
			}

			try {
				// The key is read again, because another job may have changed it before this request took the lock.
				$license_key = static::get_license_key();

				if ( '' !== $license_key ) {
					static::check_license( $license_key );
				}
			} finally {
				static::unlock_network_check();
			}
		}

		/**
		 * Takes the network licensing lock without waiting, for the regular license check on multisite.
		 *
		 * @return bool $has_lock - True when the check can run: the lock is held, or no lock is needed.
		 *
		 * @since 2.5.0
		 */
		protected static function try_lock_network_check(): bool {
			return true;
		}

		/**
		 * Releases the network licensing lock taken by try_lock_network_check().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function unlock_network_check() {
		}

		/**
		 * Retries freeing the queued activations of deleted sites, from the regular license check.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function maybe_retry_network_deactivations() {
		}

		/*
		|----------------------------------------------------------------------
		| Updater and store.
		|----------------------------------------------------------------------
		*/

		/**
		 * Sets up plugin updates from the store.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function setup_updater() {
			$license_key = static::get_license_key();
			$item_id     = static::get_stored_item_id();

			if ( '' === $license_key || 0 === $item_id ) {
				return;
			}

			EDD_Plugin_Updater::setup(
				Licensing_Config::STORE_URL,
				array(
					'license' => $license_key,
					'item_id' => $item_id,
					'version' => Licensing_Config::PLUGIN_VERSION,
					'author'  => 'Melapress',
					'beta'    => false,
				)
			);
		}

		/**
		 * Removes the store download page from the homepage link of the "View details" modal.
		 *
		 * @param false|object|array $result - Plugin information.
		 * @param string             $action - Requested information type.
		 * @param object             $args   - Plugin API arguments.
		 *
		 * @return false|object|array $result - Plugin information.
		 *
		 * @since 2.5.0
		 */
		public static function override_plugin_homepage( $result, $action, $args ) {
			if ( 'plugin_information' !== $action ) {
				return $result;
			}

			if ( ! is_object( $args ) || ! isset( $args->slug ) || EDD_Plugin_Updater::get_plugin_slug() !== $args->slug ) {
				return $result;
			}

			if ( is_object( $result ) && isset( $result->homepage ) ) {
				$result->homepage = '';
			}

			return $result;
		}

		/**
		 * Returns the licensing banners for the current license state, in the order they are shown.
		 *
		 * The texts come from the license notices class in Licensing_Config::LICENSE_NOTICES_CLASS. Nothing is printed or
		 * consumed here, so the menu badge, the Plugins screen and the banners can all ask. The answer is kept for the request.
		 *
		 * @return array $banners - Banners, each with 'id' (a notice ID) and 'values' (what its text needs).
		 *
		 * @since 2.5.0
		 */
		public static function get_license_banners(): array {
			if ( null !== self::$banners ) {
				return self::$banners;
			}

			$notices     = Licensing_Config::LICENSE_NOTICES_CLASS;
			$license_url = static::get_license_page_url();

			if ( '' === static::get_license_key() ) {
				// No license key stored — prompt to activate.
				$banners = array( self::get_banner( $notices::NO_LICENSE_KEY, array( 'license_url' => $license_url ) ) );
			} else {
				$banners = self::get_locked_and_mismatch_banners( $license_url );

				if ( empty( $banners ) ) {
					$banners = self::get_license_state_banners( $license_url );
				}
			}

			if ( ! self::has_problem( $banners ) ) {
				$active_again = self::get_active_again_banner();

				if ( ! empty( $active_again ) ) {
					$banners[] = $active_again;
				}
			}

			self::$banners = $banners;

			return $banners;
		}

		/**
		 * Forgets the licensing banners worked out in this request, so they are worked out again.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function reset_banners() {
			self::$banners = null;
		}

		/**
		 * Returns the banners of a locked license and of a key whose product the store could not confirm.
		 *
		 * The locked banner comes first, so the read-only plugin pages always say why they can't be changed.
		 *
		 * @param string $license_url - License page URL.
		 *
		 * @return array $banners - Banners, each with 'id' and 'values'.
		 *
		 * @since 2.5.0
		 */
		private static function get_locked_and_mismatch_banners( string $license_url ): array {
			$notices       = Licensing_Config::LICENSE_NOTICES_CLASS;
			$locked_reason = static::get_locked_reason();
			$banners       = array();

			if ( '' !== $locked_reason ) {
				// A locked license keeps its premium features, so the banner explains what is read-only and how to fix it.
				$banners[] = self::get_banner(
					self::get_locked_notice_id( $locked_reason ),
					array(
						'account_url' => static::get_account_url(),
						'license_url' => $license_url,
					)
				);
			}

			if ( \get_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT ) ) {
				// The store could not confirm which product the key belongs to.
				$banners[] = self::get_banner( $notices::PRODUCT_MISMATCH, array( 'license_url' => $license_url ) );
			}

			return $banners;
		}

		/**
		 * Returns the banners of a license that is not locked: no activations left, an inactive site, an invalid key, or
		 * the network banners of a valid license.
		 *
		 * @param string $license_url - License page URL.
		 *
		 * @return array $banners - Banners, each with 'id' and 'values'.
		 *
		 * @since 2.5.0
		 */
		private static function get_license_state_banners( string $license_url ): array {
			$notices      = Licensing_Config::LICENSE_NOTICES_CLASS;
			$status       = static::get_license_status();
			$license_data = static::get_license_data();
			$error_code   = $license_data['error'] ?? '';

			if ( 'no_activations_left' === $error_code ) {
				return array( self::get_banner( $notices::ACTIVATION_LIMIT_REACHED, array( 'pricing_url' => static::get_pricing_url() ) ) );
			}

			if ( in_array( $status, self::INACTIVE_SITE_STATUSES, true ) ) {
				return array( self::get_banner( $notices::INACTIVE_SITE, array( 'license_url' => $license_url ) ) );
			}

			if ( 'invalid' === $status ) {
				return array( self::get_banner( $notices::INVALID_KEY, array( 'license_url' => $license_url ) ) );
			}

			if ( 'valid' === $status && \is_multisite() ) {
				return self::get_network_banners( $license_data, $license_url );
			}

			return array();
		}

		/**
		 * Returns a banner entry.
		 *
		 * @param string $notice_id - Notice ID.
		 * @param array  $values    - Values the notice text needs.
		 *
		 * @return array $banner - 'id' and 'values'.
		 *
		 * @since 2.5.0
		 */
		private static function get_banner( string $notice_id, array $values ): array {
			return array(
				'id'     => $notice_id,
				'values' => $values,
			);
		}

		/**
		 * Returns the notice ID that explains a locked reason.
		 *
		 * @param string $locked_reason - One of the LOCKED_* constants.
		 *
		 * @return string $notice_id - Notice ID.
		 *
		 * @since 2.5.0
		 */
		private static function get_locked_notice_id( string $locked_reason ): string {
			$notices        = Licensing_Config::LICENSE_NOTICES_CLASS;
			$locked_notices = array(
				self::LOCKED_EXPIRED        => $notices::LICENSE_EXPIRED,
				self::LOCKED_REVOKED        => $notices::LICENSE_REVOKED,
				self::LOCKED_UNVERIFIED     => $notices::LICENSE_UNVERIFIED,
				self::LOCKED_NO_ACTIVATIONS => $notices::LOCKED_NO_ACTIVATIONS,
			);

			return $locked_notices[ $locked_reason ] ?? $notices::LICENSE_EXPIRED;
		}

		/**
		 * Returns the network banners: freed sites, and sites the license doesn't cover.
		 *
		 * They are warnings only. Premium features and settings keep working. A freed site is reported in the network admin
		 * only, where the transient is emptied once its banner is printed.
		 *
		 * @param array  $license_data - License data last returned by the store.
		 * @param string $license_url  - License page URL.
		 *
		 * @return array $banners - Banners, each with 'id' and 'values'.
		 *
		 * @since 2.5.0
		 */
		private static function get_network_banners( array $license_data, string $license_url ): array {
			$notices          = Licensing_Config::LICENSE_NOTICES_CLASS;
			$network          = Licensing_Config::MULTISITE_LICENSING_CLASS;
			$activations_left = $license_data['activations_left'] ?? null;
			$banners          = array();

			// An unlimited license has no number of free activations to report.
			if ( is_numeric( $activations_left ) && \is_network_admin() ) {
				$deleted_sites = \get_site_transient( Licensing_Config::REMOVED_SITES_TRANSIENT );

				foreach ( is_array( $deleted_sites ) ? $deleted_sites : array() as $site_url ) {
					$banners[] = self::get_banner(
						$notices::SITE_REMOVED,
						array(
							'site_url'         => (string) $site_url,
							'activations_left' => (int) $activations_left,
						)
					);
				}
			}

			$site_count = $network::get_site_count();

			if ( $network::is_over_activation_limit() ) {
				$banners[] = self::get_banner(
					$notices::TOO_MANY_SITES,
					array(
						'license_limit' => (int) ( $license_data['license_limit'] ?? 0 ),
						'site_count'    => (int) $site_count,
						'pricing_url'   => static::get_pricing_url(),
						'license_url'   => $license_url,
					)
				);

				return $banners;
			}

			if ( ! $network::has_missing_activations() ) {
				return $banners;
			}

			/**
			 * With free activations, Sync License can activate the sites that are missing one. A site the store refused
			 * with no_activations_left means the stored count is out of date, so the no-activations notice is shown.
			 */
			if ( 0 < (int) Licensing_Helper::get_available_activations( $license_data ) && ! $network::has_no_activations_left_error() ) {
				$active_count = count( Licensing_Helper::get_active_site_urls_multisite( $network::get_network_sites_activation_entries() ) );
				$failed_count = max( 1, $site_count - $active_count - $network::count_pending_new_site_activations() );

				$banners[] = self::get_banner(
					$notices::FAILED_SITE_ACTIVATIONS,
					array(
						'failed_count' => $failed_count,
						'license_url'  => $license_url,
					)
				);

				return $banners;
			}

			$banners[] = self::get_banner(
				$notices::MISSING_SITE_ACTIVATIONS,
				array(
					'pricing_url' => static::get_pricing_url(),
					'license_url' => $license_url,
				)
			);

			return $banners;
		}

		/**
		 * Returns the "license active again" banner while it is due.
		 *
		 * The record is deleted once it is older than ACTIVE_AGAIN_PERIOD, so the message doesn't stay forever.
		 *
		 * @return array $banner - 'id' and 'values', or an empty array when no message is due.
		 *
		 * @since 2.5.0
		 */
		private static function get_active_again_banner(): array {
			$active_since = (int) static::get_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION, 0 );

			if ( 0 >= $active_since ) {
				return array();
			}

			if ( self::ACTIVE_AGAIN_PERIOD < time() - $active_since ) {
				static::delete_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION );

				return array();
			}

			if ( ! static::has_active_valid_license() ) {
				return array();
			}

			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			return self::get_banner( $notices::ACTIVE_AGAIN, array() );
		}

		/**
		 * Checks whether a notice reports a licensing problem, rather than good news or a freed site.
		 *
		 * @param string $notice_id - Notice ID.
		 *
		 * @return bool $is_problem - True for a licensing problem.
		 *
		 * @since 2.5.0
		 */
		public static function is_problem_notice( string $notice_id ): bool {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			return ! in_array( $notice_id, array( $notices::ACTIVE_AGAIN, $notices::SITE_REMOVED ), true );
		}

		/**
		 * Checks whether a list of banners reports a licensing problem.
		 *
		 * @param array $banners - Banners from get_license_banners().
		 *
		 * @return bool $has_problem - True when at least one banner reports a problem.
		 *
		 * @since 2.5.0
		 */
		private static function has_problem( array $banners ): bool {
			return '' !== self::get_problem_notice_id( $banners );
		}

		/**
		 * Returns the first licensing problem of a list of banners.
		 *
		 * @param array $banners - Banners from get_license_banners().
		 *
		 * @return string $notice_id - Notice ID, or an empty string when no banner reports a problem.
		 *
		 * @since 2.5.0
		 */
		private static function get_problem_notice_id( array $banners ): string {
			foreach ( $banners as $banner ) {
				if ( static::is_problem_notice( $banner['id'] ) ) {
					return $banner['id'];
				}
			}

			return '';
		}

		/**
		 * Checks whether a notice explains a locked license.
		 *
		 * @param string $notice_id - Notice ID.
		 *
		 * @return bool $is_locked_notice - True for a locked license notice.
		 *
		 * @since 2.5.0
		 */
		private static function is_locked_notice( string $notice_id ): bool {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			return in_array( $notice_id, array( $notices::LICENSE_EXPIRED, $notices::LICENSE_REVOKED, $notices::LICENSE_UNVERIFIED, $notices::LOCKED_NO_ACTIVATIONS ), true );
		}

		/**
		 * Prints the licensing banners at the top of the admin screen.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function license_notices() {
			if ( ! static::current_user_can_manage() ) {
				return;
			}

			$notices          = Licensing_Config::LICENSE_NOTICES_CLASS;
			$printed_any      = false;
			$printed_freed    = false;
			$dismissal_mode   = static::get_banner_dismissal();
			$is_plugin_screen = static::is_plugin_screen();

			foreach ( static::get_license_banners() as $banner ) {
				if ( self::is_banner_dismissed( $banner['id'], $dismissal_mode, $is_plugin_screen ) ) {
					continue;
				}

				if ( ! $printed_any ) {
					echo '<div class="' . \esc_attr( Licensing_Config::SLUG_PREFIX ) . '-license-banners">';

					$printed_any = true;
				}

				$read_only = self::is_locked_notice( $banner['id'] ) && static::is_read_only_page();

				$notices::render_banner( $banner['id'], $banner['values'], self::can_dismiss_banner( $banner['id'], $dismissal_mode, $is_plugin_screen ), $read_only );

				if ( $notices::SITE_REMOVED === $banner['id'] ) {
					$printed_freed = true;
				}
			}

			if ( $printed_any ) {
				echo '</div>';
			}

			// Each freed site is reported once.
			if ( $printed_freed ) {
				$network = Licensing_Config::MULTISITE_LICENSING_CLASS;

				$network::remove_deleted_sites_from_transient();
			}
		}

		/**
		 * Checks whether the current admin screen is one of the plugin's own pages.
		 *
		 * @return bool $is_plugin_screen - True on the plugin's pages.
		 *
		 * @since 2.5.0
		 */
		protected static function is_plugin_screen(): bool {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which admin page is shown.
			$page = isset( $_GET['page'] ) ? \sanitize_key( \wp_unslash( $_GET['page'] ) ) : '';

			return 0 === strpos( $page, Licensing_Config::SLUG_PREFIX . '-' );
		}

		/**
		 * Checks whether the current admin page is a plugin page whose settings are read-only because the license is locked.
		 *
		 * @return bool $is_read_only_page - True on locked plugin pages, except the pages in READ_ONLY_EXEMPT_PAGES.
		 *
		 * @since 2.5.0
		 */
		public static function is_read_only_page(): bool {
			if ( ! static::is_locked() || ! static::is_plugin_screen() ) {
				return false;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which admin page is shown.
			$page = isset( $_GET['page'] ) ? \sanitize_key( \wp_unslash( $_GET['page'] ) ) : '';

			return ! in_array( $page, Licensing_Config::READ_ONLY_EXEMPT_PAGES, true );
		}

		/*
		|----------------------------------------------------------------------
		| Banner dismissal.
		|----------------------------------------------------------------------
		*/

		/**
		 * Returns how licensing problem banners can be dismissed.
		 *
		 * @return string $mode - BANNER_DISMISSAL_NONE or BANNER_DISMISSAL_SESSION.
		 *
		 * @since 2.5.0
		 */
		protected static function get_banner_dismissal(): string {
			return Licensing_Config::BANNER_DISMISSAL;
		}

		/**
		 * Checks whether a banner can be dismissed.
		 *
		 * The "active again" banner always can. Problem banners only with session dismissal, and a locked license banner
		 * never on the plugin's own pages, where it explains why the settings are read-only.
		 *
		 * @param string $notice_id        - Notice ID.
		 * @param string $dismissal_mode   - BANNER_DISMISSAL_NONE or BANNER_DISMISSAL_SESSION.
		 * @param bool   $is_plugin_screen - Whether the banner is shown on one of the plugin's pages.
		 *
		 * @return bool $can_dismiss - True when the banner gets a close button.
		 *
		 * @since 2.5.0
		 */
		private static function can_dismiss_banner( string $notice_id, string $dismissal_mode, bool $is_plugin_screen ): bool {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			if ( $notices::ACTIVE_AGAIN === $notice_id ) {
				return true;
			}

			if ( self::BANNER_DISMISSAL_SESSION !== $dismissal_mode ) {
				return false;
			}

			return ! ( $is_plugin_screen && self::is_locked_notice( $notice_id ) );
		}

		/**
		 * Checks whether the current user dismissed a banner in this login session, for the current license state.
		 *
		 * @param string $notice_id        - Notice ID.
		 * @param string $dismissal_mode   - BANNER_DISMISSAL_NONE or BANNER_DISMISSAL_SESSION.
		 * @param bool   $is_plugin_screen - Whether the banner is shown on one of the plugin's pages.
		 *
		 * @return bool $is_dismissed - True when the banner is hidden.
		 *
		 * @since 2.5.0
		 */
		private static function is_banner_dismissed( string $notice_id, string $dismissal_mode, bool $is_plugin_screen ): bool {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			// Dismissing "active again" deletes its record, so it is never hidden here.
			if ( $notices::ACTIVE_AGAIN === $notice_id || ! self::can_dismiss_banner( $notice_id, $dismissal_mode, $is_plugin_screen ) ) {
				return false;
			}

			$session_key = self::get_session_key();

			if ( '' === $session_key ) {
				return false;
			}

			$dismissed = \get_user_meta( \get_current_user_id(), self::get_dismissed_meta_key(), true );

			return is_array( $dismissed ) && self::get_banner_state_hash() === ( $dismissed[ $session_key ][ $notice_id ] ?? '' );
		}

		/**
		 * Dismisses a banner for the current user.
		 *
		 * "Active again" is dismissed for everyone, by deleting its record. A problem banner is dismissed for the current
		 * login session and license state, and only with session dismissal.
		 *
		 * @param string $notice_id      - Notice ID.
		 * @param string $dismissal_mode - BANNER_DISMISSAL_NONE or BANNER_DISMISSAL_SESSION.
		 *
		 * @return bool $is_dismissed - True when the banner was dismissed.
		 *
		 * @since 2.5.0
		 */
		private static function dismiss_banner( string $notice_id, string $dismissal_mode ): bool {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			if ( $notices::ACTIVE_AGAIN === $notice_id ) {
				static::delete_stored_value( Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION );

				self::$banners = null;

				return true;
			}

			$session_key = self::get_session_key();

			if ( ! self::can_dismiss_banner( $notice_id, $dismissal_mode, false ) || '' === $session_key ) {
				return false;
			}

			$user_id   = \get_current_user_id();
			$dismissed = \get_user_meta( $user_id, self::get_dismissed_meta_key(), true );
			$dismissed = is_array( $dismissed ) ? $dismissed : array();

			// Dismissals of login sessions that have ended are no longer needed.
			$sessions  = \get_user_meta( $user_id, 'session_tokens', true );
			$dismissed = array_intersect_key( $dismissed, is_array( $sessions ) ? $sessions : array() );

			$dismissed[ $session_key ][ $notice_id ] = self::get_banner_state_hash();

			\update_user_meta( $user_id, self::get_dismissed_meta_key(), $dismissed );

			return true;
		}

		/**
		 * Dismisses a licensing banner from its close button.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function ajax_dismiss_license_banner() {
			\check_ajax_referer( self::get_dismiss_action(), 'nonce' );

			if ( ! static::current_user_can_manage() ) {
				\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'melapress-login-security' ) ), 403 );
			}

			$notice_id = isset( $_POST['banner'] ) ? \sanitize_key( \wp_unslash( $_POST['banner'] ) ) : '';

			if ( ! self::dismiss_banner( $notice_id, static::get_banner_dismissal() ) ) {
				\wp_send_json_error( array( 'message' => \__( 'This message cannot be dismissed.', 'melapress-login-security' ) ), 400 );
			}

			\wp_send_json_success();
		}

		/**
		 * Returns the AJAX action, also used as the nonce action, that dismisses a banner.
		 *
		 * @return string $action - AJAX action name.
		 *
		 * @since 2.5.0
		 */
		private static function get_dismiss_action(): string {
			return Licensing_Config::SLUG_PREFIX . '_dismiss_license_banner';
		}

		/**
		 * Returns the user meta key of the dismissed banners.
		 *
		 * @return string $meta_key - User meta key.
		 *
		 * @since 2.5.0
		 */
		private static function get_dismissed_meta_key(): string {
			return Licensing_Config::SLUG_PREFIX . '_license_banners_dismissed';
		}

		/**
		 * Returns the key of the current login session, as WordPress stores it in the user's session tokens.
		 *
		 * @return string $session_key - Hashed session token, or an empty string without a login session.
		 *
		 * @since 2.5.0
		 */
		private static function get_session_key(): string {
			$token = \wp_get_session_token();

			if ( '' === $token ) {
				return '';
			}

			return hash( 'sha256', $token );
		}

		/**
		 * Returns a hash of the license state, so a dismissed banner shows again when the state changes.
		 *
		 * @return string $state_hash - Hash of the status, the locked reason and the store error.
		 *
		 * @since 2.5.0
		 */
		private static function get_banner_state_hash(): string {
			$license_data = static::get_license_data();

			return md5( static::get_license_status() . '|' . static::get_locked_reason() . '|' . (string) ( $license_data['error'] ?? '' ) );
		}

		/*
		|----------------------------------------------------------------------
		| Banner assets, menu badge and Plugins screen.
		|----------------------------------------------------------------------
		*/

		/**
		 * Loads the banner styles, and the dismiss script when a banner can be dismissed.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function enqueue_banner_assets() {
			if ( ! static::current_user_can_manage() ) {
				return;
			}

			$banners = static::get_license_banners();

			if ( empty( $banners ) ) {
				return;
			}

			$handle         = Licensing_Config::SLUG_PREFIX . '-license-banner';
			$dismissal_mode = static::get_banner_dismissal();

			\wp_enqueue_style( $handle, \plugin_dir_url( __FILE__ ) . 'license-banner.css', array(), Licensing_Config::PLUGIN_VERSION );

			foreach ( $banners as $banner ) {
				if ( ! self::can_dismiss_banner( $banner['id'], $dismissal_mode, static::is_plugin_screen() ) ) {
					continue;
				}

				\wp_enqueue_script( $handle, \plugin_dir_url( __FILE__ ) . 'license-banner.js', array(), Licensing_Config::PLUGIN_VERSION, true );

				\wp_localize_script(
					$handle,
					'melapressLicenseBanner',
					array(
						'ajaxUrl' => \admin_url( 'admin-ajax.php' ),
						'action'  => self::get_dismiss_action(),
						'nonce'   => \wp_create_nonce( self::get_dismiss_action() ),
						'prefix'  => Licensing_Config::SLUG_PREFIX,
					)
				);

				return;
			}
		}

		/**
		 * Adds a red count next to the plugin's menu while a licensing problem needs attention.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function add_menu_badge() {
			global $menu;

			if ( ! is_array( $menu ) || ! static::current_user_can_manage() || ! self::has_problem( static::get_license_banners() ) ) {
				return;
			}

			foreach ( $menu as $position => $item ) {
				if ( isset( $item[2] ) && Licensing_Config::MENU_SLUG === $item[2] ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The menu title is extended, like the core update count.
					$menu[ $position ][0] .= ' <span class="awaiting-mod count-1"><span class="pending-count">1</span></span>';

					return;
				}
			}
		}

		/**
		 * Returns the link that fixes the current licensing problem, for the Plugins screen.
		 *
		 * @return array $link - 'text', 'url' and 'new_tab', or an empty array when there is no licensing problem.
		 *
		 * @since 2.5.0
		 */
		public static function get_plugin_row_link(): array {
			$notices   = Licensing_Config::LICENSE_NOTICES_CLASS;
			$notice_id = self::get_problem_notice_id( static::get_license_banners() );

			if ( '' === $notice_id ) {
				return array();
			}

			if ( $notices::LICENSE_EXPIRED === $notice_id ) {
				return array(
					'text'    => \__( 'Renew license', 'melapress-login-security' ),
					'url'     => static::get_account_url(),
					'new_tab' => true,
				);
			}

			if ( in_array( $notice_id, array( $notices::LOCKED_NO_ACTIVATIONS, $notices::ACTIVATION_LIMIT_REACHED, $notices::TOO_MANY_SITES, $notices::MISSING_SITE_ACTIVATIONS ), true ) ) {
				return array(
					'text'    => \__( 'Upgrade license', 'melapress-login-security' ),
					'url'     => static::get_account_url(),
					'new_tab' => true,
				);
			}

			return array(
				'text'    => \__( 'Fix license', 'melapress-login-security' ),
				'url'     => static::get_license_page_url(),
				'new_tab' => false,
			);
		}

		/**
		 * Returns the HTML of the link that fixes the current licensing problem.
		 *
		 * @return string $html - Link HTML, or an empty string when there is no licensing problem.
		 *
		 * @since 2.5.0
		 */
		public static function get_plugin_row_link_html(): string {
			$link = static::get_plugin_row_link();

			if ( empty( $link ) ) {
				return '';
			}

			$target = $link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '';

			return '<a class="' . \esc_attr( Licensing_Config::SLUG_PREFIX ) . '-license-link--warning" href="' . \esc_url( $link['url'] ) . '"' . $target . '>' . \esc_html( $link['text'] ) . '</a>';
		}

		/**
		 * Prints a warning row under the plugin on the Plugins screen while a licensing problem needs attention.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function render_plugin_row() {
			global $wp_list_table;

			// A network's license is shown on the network Plugins screen only.
			if ( \is_multisite() && ! \is_network_admin() ) {
				return;
			}

			if ( ! static::current_user_can_manage() ) {
				return;
			}

			$notices   = Licensing_Config::LICENSE_NOTICES_CLASS;
			$notice_id = self::get_problem_notice_id( static::get_license_banners() );

			if ( '' === $notice_id ) {
				return;
			}

			$colspan = ( $wp_list_table instanceof \WP_List_Table ) ? $wp_list_table->get_column_count() : 4;

			printf(
				'<tr class="plugin-update-tr active %1$s-license-row"><td colspan="%2$d" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>%3$s %4$s</p></div></td></tr>',
				\esc_attr( Licensing_Config::SLUG_PREFIX ),
				(int) $colspan,
				\esc_html( $notices::get_short_message( $notice_id ) ),
				\wp_kses(
					static::get_plugin_row_link_html(),
					array(
						'a' => array(
							'class'  => array(),
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				)
			);
		}

		/**
		 * Returns the URL of the license page the notices link to.
		 *
		 * @return string $url - License page URL.
		 *
		 * @since 2.5.0
		 */
		protected static function get_license_page_url(): string {
			$license_page = Licensing_Config::LICENSE_PAGE_CLASS;

			return $license_page::get_license_page_url();
		}

		/**
		 * Returns the message shown when the store could not confirm the product of the license key.
		 *
		 * @return string $message - Product mismatch message.
		 *
		 * @since 2.5.0
		 */
		public static function get_product_mismatch_message(): string {
			$notices = Licensing_Config::LICENSE_NOTICES_CLASS;

			return $notices::get_product_mismatch_message();
		}

		/**
		 * Sends a request to the store's licensing API.
		 *
		 * @param array $api_params - Request parameters.
		 * @param int   $timeout    - Request timeout, in seconds.
		 *
		 * @return array|\WP_Error $license_data - Decoded answer, or an error when the store gave no usable answer.
		 *
		 * @since 2.5.0
		 */
		public static function store_request( array $api_params, int $timeout ) {
			$response = \wp_remote_post(
				Licensing_Config::STORE_URL,
				array(
					'timeout'   => $timeout,
					'sslverify' => true,
					'body'      => $api_params,
				)
			);

			if ( \is_wp_error( $response ) ) {
				return new \WP_Error( 'store_unreachable', \__( 'Could not reach the license server. Please try again.', 'melapress-login-security' ) );
			}

			// Anything other than a 200 is a web server, proxy or firewall answering, not the licensing API.
			if ( 200 !== (int) \wp_remote_retrieve_response_code( $response ) ) {
				return new \WP_Error( 'store_unreachable', \__( 'Could not reach the license server. Please try again.', 'melapress-login-security' ) );
			}

			$license_data = json_decode( \wp_remote_retrieve_body( $response ), true );

			if ( ! is_array( $license_data ) ) {
				return new \WP_Error( 'store_invalid_response', \__( 'Invalid response from license server.', 'melapress-login-security' ) );
			}

			return $license_data;
		}

		/**
		 * Returns a readable message for an EDD activation error code.
		 *
		 * @param string $error_code - EDD error code.
		 *
		 * @return string $message - Error message.
		 *
		 * @since 2.5.0
		 */
		public static function get_activation_error_message( string $error_code ): string {
			switch ( $error_code ) {
				case 'expired':
					return \__( 'Your license key has expired. Please renew your license.', 'melapress-login-security' );

				case 'disabled':
				case 'revoked':
					return \__( 'Your license key has been disabled. Please contact support.', 'melapress-login-security' );

				case 'missing':
					return \__( 'The license key you entered is invalid.', 'melapress-login-security' );

				case 'invalid':
				case 'site_inactive':
					return \__( 'Your license key is not active for this site.', 'melapress-login-security' );

				case 'no_activations_left':
					return \__( 'Your license key has reached its activation limit. Please upgrade your license or deactivate it on another site.', 'melapress-login-security' );

				case 'item_name_mismatch':
				case 'invalid_item_id':
					return \__( 'This license key is not valid for this product.', 'melapress-login-security' );

				case 'key_mismatch':
					return \__( 'The license key does not match the expected product.', 'melapress-login-security' );

				default:
					return \__( 'License activation failed. Please check your license key and try again.', 'melapress-login-security' );
			}
		}
	}
}
