<?php
/**
 * Licensing configuration for Melapress Login Security.
 *
 * Holds every value of the licensing code that is specific to this plugin: names, slugs,
 * option names, store product IDs and URLs. The rest of the Licensing folder reads these
 * constants, so the same licensing code can be reused in other Melapress plugins by
 * changing only this file.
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

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\Licensing_Config' ) ) {

	/**
	 * Plugin-specific licensing configuration.
	 *
	 * @since 2.5.0
	 */
	class Licensing_Config {

		/*
		|----------------------------------------------------------------------
		| Plugin.
		|----------------------------------------------------------------------
		*/

		/**
		 * Text domain used for translations.
		 *
		 * For reference only: translation calls use the literal text domain, as gettext requires.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const TEXT_DOMAIN = 'melapress-login-security';

		/**
		 * Plugin name shown in admin notices.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_NAME = 'Melapress Login Security';

		/**
		 * Absolute path to the main plugin file.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_FILE = MLS_FILE;

		/**
		 * Absolute path to the plugin directory, with a trailing slash.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_PATH = MLS_PATH;

		/**
		 * URL of the plugin directory, with a trailing slash.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_URL = MLS_PLUGIN_URL;

		/**
		 * Current plugin version.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_VERSION = MLS_VERSION;

		/**
		 * Plugin basename (folder and main file).
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_BASENAME = MLS_BASENAME;

		/**
		 * Plugin folder name, used as the slug of the plugin updater.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_SLUG = 'melapress-login-security-premium';

		/*
		|----------------------------------------------------------------------
		| Admin menu.
		|----------------------------------------------------------------------
		*/

		/**
		 * Slug of the plugin's top-level admin menu.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MENU_SLUG = MLS_MENU_SLUG;

		/**
		 * Title of the top-level admin menu.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MENU_TITLE = 'Login Security';

		/**
		 * Class of the callback that prints the admin menu icon styles, or an empty string for none.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MENU_ICON_CLASS = '\MLS\Admin\Admin';

		/**
		 * Method of the callback that prints the admin menu icon styles.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MENU_ICON_METHOD = 'render_menu_icon_styles';

		/**
		 * Short prefix of the license page AJAX actions, nonce, script handle and HTML IDs.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const SLUG_PREFIX = 'mls';

		/*
		|----------------------------------------------------------------------
		| Pricing and account URLs.
		|----------------------------------------------------------------------
		*/

		/**
		 * Pricing page URL used in EDD license notices.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PRICING_URL = 'https://melapress.com/wordpress-login-security/pricing/?utm_source=plugin&utm_medium=mls&utm_campaign=edd_pricing';

		/**
		 * Pricing page URL used when no licensing provider is available.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FALLBACK_PRICING_URL = 'https://melapress.com/wordpress-login-security/pricing/';

		/**
		 * Account page URL used when no licensing provider is available.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FALLBACK_ACCOUNT_URL = 'https://melapress.com/account/';

		/**
		 * Store account page URL, where licenses are renewed and upgraded.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MY_ACCOUNT_URL = 'https://store.melapress.com/my-account/?utm_source=plugin&utm_medium=mls&utm_campaign=edd_my_account';

		/*
		|----------------------------------------------------------------------
		| Licensing provider choice.
		|----------------------------------------------------------------------
		*/

		/**
		 * Option that stores the licensing provider of this site.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PROVIDER_OPTION = 'mls_licensing_provider';

		/**
		 * Name of the Freemius licensing provider.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PROVIDER_NAME = 'freemius';

		/**
		 * Name of the EDD licensing provider.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const EDD_PROVIDER_NAME = 'edd';

		/**
		 * Licensing provider classes, keyed by provider name.
		 *
		 * @var array
		 *
		 * @since 2.5.0
		 */
		public const PROVIDERS = array(
			self::FREEMIUS_PROVIDER_NAME => Freemius_Provider::class,
			self::EDD_PROVIDER_NAME      => EDD_Provider::class,
		);

		/**
		 * Prefix of Freemius license keys.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_KEY_PREFIX = 'sk_';

		/**
		 * Prefix of EDD license keys.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const EDD_KEY_PREFIX = 'edd_';

		/*
		|----------------------------------------------------------------------
		| License page.
		|----------------------------------------------------------------------
		*/

		/**
		 * Nonce action of the license page AJAX requests.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_NONCE_ACTION = 'mls_unified_license';

		/**
		 * Handle of the license page script.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_SCRIPT_HANDLE = 'mls-unified-licensing';

		/**
		 * Slug of the "Manage License" admin page.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_LICENSE_PAGE_SLUG = 'mls-license';

		/**
		 * AJAX action that activates a license.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_AJAX_ACTIVATE = 'mls_unified_activate_license';

		/**
		 * AJAX action that deactivates the license.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_AJAX_DEACTIVATE = 'mls_unified_deactivate_license';

		/**
		 * AJAX action that syncs the license with the store.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_AJAX_SYNC = 'mls_unified_sync_license';

		/**
		 * AJAX action that replaces the EDD license key.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNIFIED_AJAX_CHANGE = 'mls_unified_change_license';

		/**
		 * Handle of the license page stylesheet.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const STYLE_HANDLE = 'mls-license-page';

		/**
		 * Path of the logo shown on the license page, relative to the plugin directory.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOGO_PATH = 'assets/images/password-policy-manager.png';

		/**
		 * Support link shown on the license page.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const SUPPORT_URL = 'mailto:support@melapress.com';

		/**
		 * Web support page, linked from the multisite no-activations notice.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const SUPPORT_PAGE_URL = 'https://melapress.com/support/?utm_source=plugin&utm_medium=mls&utm_campaign=multisite_no_remaining_activations';

		/**
		 * Web support page, linked from the warning shown when the store couldn't confirm a license deactivation.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const DEACTIVATION_SUPPORT_PAGE_URL = 'https://melapress.com/support/?utm_source=plugin&utm_medium=mls&utm_campaign=license_deactivation_unconfirmed';

		/**
		 * Prefix of the site transient that keeps a license page warning for one user until the page is shown again.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PAGE_WARNING_TRANSIENT_PREFIX = 'mls_license_warning_';

		/**
		 * How licensing problem banners can be dismissed: 'none' (they stay until the license is fixed) or 'session'
		 * (dismissed for the current login session). The "license active again" banner can always be dismissed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const BANNER_DISMISSAL = 'none';

		/**
		 * Plugin pages with nothing to configure, or that stay usable while the license is locked, so they get no read-only note.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		public const READ_ONLY_EXEMPT_PAGES = array( 'mls-locked-users', 'mls-license', 'mls-reports' );

		/*
		|----------------------------------------------------------------------
		| Plugin classes used by the shared licensing code.
		|----------------------------------------------------------------------
		*/

		/**
		 * Licensing factory of this plugin.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FACTORY_CLASS = Licensing_Factory::class;

		/**
		 * License page of this plugin.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_PAGE_CLASS = License_Page::class;

		/**
		 * License notices of this plugin.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_NOTICES_CLASS = License_Notices::class;

		/**
		 * EDD network licensing of this plugin.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MULTISITE_LICENSING_CLASS = EDD_Multisite_Licensing::class;

		/*
		|----------------------------------------------------------------------
		| EDD store.
		|----------------------------------------------------------------------
		*/

		/**
		 * EDD store URL.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const STORE_URL = 'https://store.melapress.com/';

		/**
		 * EDD product ID of the Premium plan.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const ITEM_ID_PREMIUM = 22;

		/**
		 * EDD product ID of the Enterprise plan.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const ITEM_ID_ENTERPRISE = 116;

		/**
		 * Plans granted by each EDD product, keyed by product ID, in the order products are tried.
		 *
		 * @var array
		 *
		 * @since 2.5.0
		 */
		public const EDD_PRODUCT_PLANS = array(
			self::ITEM_ID_PREMIUM    => 'premium',
			self::ITEM_ID_ENTERPRISE => 'enterprise',
		);

		/**
		 * Filter that can turn the EDD licensing provider off.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const EDD_AVAILABLE_FILTER = 'mls_edd_provider_available';

		/*
		|----------------------------------------------------------------------
		| EDD license storage.
		|----------------------------------------------------------------------
		*/

		/**
		 * Option that stores the EDD license key.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_KEY_OPTION = 'mls_edd_license_key';

		/**
		 * Option that stores the EDD license status.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_STATUS_OPTION = 'mls_edd_license_status';

		/**
		 * Option that stores the license data returned by the store.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_DATA_OPTION = 'mls_edd_license_data';

		/**
		 * Transient that caches the result of the last license check.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_CHECK_TRANSIENT = 'mls_edd_license_check';

		/**
		 * Transient that records a product mismatch the store did not resolve, without replacing the last confirmed license.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PRODUCT_MISMATCH_TRANSIENT = 'mls_edd_product_mismatch';

		/**
		 * Option that held the premium status before 2.5.0. Kept up to date so a rollback to 2.4.x still works.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PREMIUM_OPTION = 'mls_edd_premium';

		/**
		 * Option that stores the time of the last "valid" answer from the store.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LAST_VALID_OPTION = 'mls_edd_license_last_valid';

		/**
		 * Option that stores why the license was locked when it was last written, so a return to active can be detected.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_REASON_OPTION = 'mls_edd_locked_reason';

		/**
		 * Option that stores when a locked license became active again, for the "license active again" message.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_ACTIVE_AGAIN_OPTION = 'mls_edd_license_active_again';

		/*
		|----------------------------------------------------------------------
		| EDD network licensing.
		|----------------------------------------------------------------------
		*/

		/**
		 * Network option that stores the activation entry of each network site, keyed by site URL.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const NETWORK_SITES_OPTION = 'mls_edd_network_sites';

		/**
		 * Network option that stores the network sites added while the license had no free activation, keyed by site URL,
		 * with the time each was added and the renewal date that locks the license if the site is still unlicensed then.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const UNLICENSED_SITES_OPTION = 'mls_edd_unlicensed_sites';

		/**
		 * Network option that stores activations of deleted sites and replaced license keys that still have to be freed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PENDING_DEACTIVATIONS_OPTION = 'mls_edd_pending_deactivations';

		/**
		 * Network option that stores the ID of the license batch an administrator started last.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const BATCH_ID_OPTION = 'mls_edd_batch_id';

		/**
		 * Network transient that stores the URLs of deleted sites whose activation was freed.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const REMOVED_SITES_TRANSIENT = 'mls_edd_removed_sites';

		/**
		 * Main site option that holds the licensing lock while a licensing job runs.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_LOCK_OPTION = 'mls_edd_license_lock';

		/**
		 * Site meta key that stores when a new site's license activation was requested.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const ACTIVATION_REQUESTED_META = 'mls_edd_activation_requested_at';

		/**
		 * WP-Cron hook that activates the license for a new site.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const NEW_SITE_ACTIVATION_HOOK = 'mls_edd_activate_new_site';

		/**
		 * WP-Cron hook that frees the activation of a deleted site.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const DELETED_SITE_DEACTIVATION_HOOK = 'mls_edd_deactivate_deleted_site';

		/**
		 * WP-Cron hook that retries freeing the queued activations of the current license key.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const QUEUED_DEACTIVATIONS_HOOK = 'mls_edd_free_queued_deactivations';

		/**
		 * Network option where versions before 2.5.0 store the activation of each network site.
		 *
		 * Kept up to date so a rollback to 2.4.x still finds the activated sites.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LEGACY_NETWORK_ACTIVATIONS_OPTION = 'mls_edd_network_activations';

		/**
		 * Network transient where versions before 2.5.0 track the progress of a network activation. Only deleted on uninstall.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LEGACY_NETWORK_PROGRESS_TRANSIENT = 'mls_edd_activation_progress';

		/**
		 * Network option where versions before 2.5.0 flag a new site that could not be activated. Only deleted on uninstall.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LEGACY_NETWORK_ACTIVATION_FAILED_FLAG = 'mls_edd_subsite_activation_failed';

		/*
		|----------------------------------------------------------------------
		| Freemius.
		|----------------------------------------------------------------------
		*/

		/**
		 * Freemius plugin ID.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PLUGIN_ID = '4028';

		/**
		 * Freemius internal slug (with underscores).
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_INTERNAL_SLUG = 'melapress_login_security';

		/**
		 * Freemius slug (with hyphens).
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_SLUG = 'melapress-login-security';

		/**
		 * Freemius public key.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PUBLIC_KEY = 'pk_9abad03ceb8172d40170994a44140';

		/**
		 * Option and transient that hold the Freemius premium status.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PREMIUM_OPTION = 'fs_mls_premium';

		/**
		 * Option that stores the time of the last "licensed" answer from the Freemius SDK.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_LAST_VALID_OPTION = 'mls_fs_license_last_valid';

		/**
		 * Plugin icon path for Freemius, relative to the plugin folder.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PLUGIN_ICON_PATH = 'assets/images/mls-square.jpg';

		/**
		 * Pricing page URL passed to Freemius.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PRICING_URL = 'https://melapress.com/wordpress-login-security/pricing/?utm_source=plugin&utm_medium=mls&utm_campaign=priciing_url';

		/**
		 * Pricing page URL that the Freemius pricing page redirects to.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_PRICING_REDIRECT_URL = 'https://melapress.com/wordpress-login-security/pricing/?utm_source=plugin&utm_medium=mls&utm_campaign=redirect_to_external_price_page';

		/**
		 * Plugin URL used in the Freemius opt-in message.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FREEMIUS_OPTIN_URL = 'https://melapress.com/wordpress-login-security/?utm_source=plugin&utm_medium=mls&utm_campaign=optin_message';

		/**
		 * Disclaimer shown in the Freemius opt-in messages.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const OPTIN_DISCLAIMER = 'NO LOGIN SECURITY DATA IS SENT BACK TO OUR SERVERS.';
	}
}
