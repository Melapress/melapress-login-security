<?php
/**
 * License page base class.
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

if ( ! class_exists( '\MLS\Licensing\Core\Abstract_License_Page' ) ) {

	/**
	 * The license page: its menus, assets, markup and AJAX handlers.
	 *
	 * One form accepts Freemius ("sk_") and EDD ("edd_") keys; the key is routed to its provider on the server. Without
	 * a licensing provider, the form replaces the plugin menu. With an EDD license, a "Manage License" submenu shows the
	 * license and its actions. Freemius keeps its own Account page.
	 *
	 * @since 2.5.0
	 */
	abstract class Abstract_License_Page {

		/**
		 * Name of the JavaScript object that holds the license page settings.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const JS_OBJECT_NAME = 'melapressLicense';

		/**
		 * Registers the license page menus, the AJAX handlers and the plugins screen link.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init() {
			$factory   = static::factory();
			$menu_hook = \is_multisite() ? 'network_admin_menu' : 'admin_menu';

			if ( $factory::needs_license_activation() ) {
				\add_action( $menu_hook, array( static::class, 'register_license_page' ), 900 );
			} else {
				if ( Licensing_Config::FREEMIUS_PROVIDER_NAME !== $factory::get_provider_name() ) {
					\add_action( $menu_hook, array( static::class, 'register_license_submenu' ), 50 );
				}

				// Keep the license or account submenu as the last item.
				\add_action( $menu_hook, array( static::class, 'reorder_license_submenu_last' ), 99999 );
			}

			\add_action( 'wp_ajax_' . Licensing_Config::UNIFIED_AJAX_ACTIVATE, array( static::class, 'ajax_activate_license' ) );
			\add_action( 'wp_ajax_' . Licensing_Config::UNIFIED_AJAX_DEACTIVATE, array( static::class, 'ajax_deactivate_license' ) );
			\add_action( 'wp_ajax_' . Licensing_Config::UNIFIED_AJAX_SYNC, array( static::class, 'ajax_sync_license' ) );
			\add_action( 'wp_ajax_' . Licensing_Config::UNIFIED_AJAX_CHANGE, array( static::class, 'ajax_change_license' ) );

			// The "Manage License" link on the plugins screen is for EDD licenses, as Freemius has its own Account page.
			if ( Licensing_Config::EDD_PROVIDER_NAME === $factory::get_provider_name() ) {
				$links_filter = \is_multisite() ? 'network_admin_plugin_action_links_' : 'plugin_action_links_';

				\add_filter( $links_filter . \plugin_basename( Licensing_Config::PLUGIN_FILE ), array( static::class, 'add_action_link' ) );
			}
		}

		/**
		 * Returns the license page URL: the license form while no license is activated, otherwise the "Manage License" page.
		 *
		 * @return string $url - License page URL.
		 *
		 * @since 2.5.0
		 */
		public static function get_license_page_url(): string {
			$factory   = static::factory();
			$page_slug = $factory::needs_license_activation() ? Licensing_Config::MENU_SLUG : Licensing_Config::UNIFIED_LICENSE_PAGE_SLUG;

			return \network_admin_url( 'admin.php?page=' . $page_slug );
		}

		/**
		 * Adds the "Manage License" link to the plugin's links on the plugins screen.
		 *
		 * @param array $links - Plugin action links.
		 *
		 * @return array $links - Plugin action links, with the license link.
		 *
		 * @since 2.5.0
		 */
		public static function add_action_link( array $links ): array {
			$links['edd_license'] = '<a href="' . \esc_url( static::get_license_page_url() ) . '">' . \esc_html__( 'Manage License', 'melapress-login-security' ) . '</a>';

			$edd          = static::edd();
			$warning_link = $edd::get_plugin_row_link_html();

			// While the license needs attention, a warning link leads to the fix: renew, upgrade or the license page.
			if ( '' !== $warning_link ) {
				$links['edd_license_warning'] = $warning_link;
			}

			return $links;
		}

		/*
		|----------------------------------------------------------------------
		| Plugin classes and plugin-specific values.
		|----------------------------------------------------------------------
		*/

		/**
		 * Returns the plugin's licensing factory class.
		 *
		 * @return string $class_name - Licensing factory class.
		 *
		 * @since 2.5.0
		 */
		protected static function factory(): string {
			return Licensing_Config::FACTORY_CLASS;
		}

		/**
		 * Returns the plugin's EDD provider class.
		 *
		 * @return string $class_name - EDD provider class.
		 *
		 * @since 2.5.0
		 */
		protected static function edd(): string {
			return Licensing_Config::PROVIDERS[ Licensing_Config::EDD_PROVIDER_NAME ];
		}

		/**
		 * Returns the plugin's EDD network licensing class.
		 *
		 * @return string $class_name - EDD network licensing class.
		 *
		 * @since 2.5.0
		 */
		protected static function network(): string {
			return Licensing_Config::MULTISITE_LICENSING_CLASS;
		}

		/**
		 * Returns the capability needed to see the license page and use its actions.
		 *
		 * @return string $capability - Capability.
		 *
		 * @since 2.5.0
		 */
		protected static function get_capability(): string {
			return 'manage_options';
		}

		/**
		 * Checks whether the current user can see the license page and use its actions.
		 *
		 * @return bool $can_manage - True when the user can manage the license.
		 *
		 * @since 2.5.0
		 */
		protected static function current_user_can_manage(): bool {
			return \current_user_can( static::get_capability() );
		}

		/**
		 * Returns the title of the license form menu, shown while no license is activated.
		 *
		 * @return string $title - Menu title.
		 *
		 * @since 2.5.0
		 */
		protected static function get_menu_title(): string {
			return Licensing_Config::MENU_TITLE;
		}

		/**
		 * Returns the icon of the license form menu.
		 *
		 * @return string $icon - Dashicons class, data URI, or ' ' when the icon comes from CSS.
		 *
		 * @since 2.5.0
		 */
		protected static function get_menu_icon(): string {
			return ' ';
		}

		/**
		 * Returns the position of the license form menu.
		 *
		 * @return int|float $position - Menu position.
		 *
		 * @since 2.5.0
		 */
		protected static function get_menu_position() {
			return 99;
		}

		/**
		 * Returns the URL of the logo shown on the license page.
		 *
		 * @return string $url - Logo URL.
		 *
		 * @since 2.5.0
		 */
		protected static function get_logo_url(): string {
			return Licensing_Config::PLUGIN_URL . Licensing_Config::LOGO_PATH;
		}

		/**
		 * Returns the plugin name shown on the license page.
		 *
		 * @return string $name - Plugin name.
		 *
		 * @since 2.5.0
		 */
		protected static function get_display_name(): string {
			return Licensing_Config::PLUGIN_NAME;
		}

		/**
		 * Returns the key and expiry of the Freemius license, for the license page.
		 *
		 * @return array $details - 'license_key' and 'expires', empty when there is no Freemius license.
		 *
		 * @since 2.5.0
		 */
		protected static function get_freemius_license_details(): array {
			return array();
		}

		/*
		|----------------------------------------------------------------------
		| Menus.
		|----------------------------------------------------------------------
		*/

		/**
		 * Replaces the plugin menu with the license form, while no license is activated.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function register_license_page() {
			global $_registered_pages, $_parent_pages, $admin_page_hooks;

			$menu_slug = Licensing_Config::MENU_SLUG;

			/**
			 * Freemius registers its submenu pages (such as the Account page) with a hook name derived from
			 * admin_page_hooks[ menu slug ]. That value is kept, so WordPress can still check access to those pages.
			 */
			$saved_page_hook = isset( $admin_page_hooks[ $menu_slug ] ) ? $admin_page_hooks[ $menu_slug ] : null;

			// Remove any page registered at this slug before, by Freemius or by the plugin.
			\remove_menu_page( $menu_slug );

			// Also remove the callbacks hooked to that page.
			$hookname = \get_plugin_page_hookname( $menu_slug, '' );

			if ( ! empty( $hookname ) ) {
				\remove_all_actions( $hookname );
			}

			unset( $_registered_pages[ $hookname ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			unset( $_parent_pages[ $menu_slug ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			$hook = \add_menu_page(
				static::get_menu_title(),
				static::get_menu_title(),
				static::get_capability(),
				$menu_slug,
				array( static::class, 'render_page' ),
				static::get_menu_icon(),
				static::get_menu_position()
			);

			if ( null !== $saved_page_hook ) {
				$admin_page_hooks[ $menu_slug ] = $saved_page_hook; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}

			// The menu icon styles, when a callback is configured.
			if ( ! empty( Licensing_Config::MENU_ICON_CLASS ) && method_exists( Licensing_Config::MENU_ICON_CLASS, Licensing_Config::MENU_ICON_METHOD ) ) {
				\add_action( 'admin_head', array( Licensing_Config::MENU_ICON_CLASS, Licensing_Config::MENU_ICON_METHOD ) );
			}

			\add_action( "load-{$hook}", array( static::class, 'enqueue_assets' ) );

			// Remove the submenus other modules registered, so only the license form can be opened.
			$menu_hook = \is_multisite() ? 'network_admin_menu' : 'admin_menu';

			\add_action( $menu_hook, array( static::class, 'remove_all_submenus' ), 999 );
		}

		/**
		 * Adds the "Manage License" submenu, once a license is activated.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function register_license_submenu() {
			$hook = \add_submenu_page(
				Licensing_Config::MENU_SLUG,
				\__( 'Manage License', 'melapress-login-security' ),
				\__( 'Manage License', 'melapress-login-security' ),
				static::get_capability(),
				Licensing_Config::UNIFIED_LICENSE_PAGE_SLUG,
				array( static::class, 'render_page' ),
				100
			);

			\add_action( "load-{$hook}", array( static::class, 'enqueue_assets' ) );
		}

		/**
		 * Moves the license or account submenu to the end of the plugin menu.
		 *
		 * Handles both the "Manage License" page (EDD) and the Freemius "Account" page.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function reorder_license_submenu_last() {
			global $submenu;

			$menu_slug = Licensing_Config::MENU_SLUG;

			if ( empty( $submenu[ $menu_slug ] ) ) {
				return;
			}

			// Slugs of the license and account submenus.
			$license_slugs = array(
				Licensing_Config::UNIFIED_LICENSE_PAGE_SLUG,
				$menu_slug . '-account',
			);

			$license_index = null;

			foreach ( $submenu[ $menu_slug ] as $index => $item ) {
				if ( isset( $item[2] ) && in_array( $item[2], $license_slugs, true ) ) {
					$license_index = $index;

					break;
				}
			}

			if ( null === $license_index ) {
				return;
			}

			$license_item = $submenu[ $menu_slug ][ $license_index ];

			unset( $submenu[ $menu_slug ][ $license_index ] );

			$submenu[ $menu_slug ][] = $license_item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		/**
		 * Removes the submenus of the plugin menu, so only the license form can be opened while no license is activated.
		 *
		 * The Freemius Account page is kept for a site connected to Freemius: without it, WordPress can't find the
		 * page's parent, and the Freemius disconnect form can't be processed.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function remove_all_submenus() {
			global $submenu;

			$menu_slug = Licensing_Config::MENU_SLUG;

			if ( ! isset( $submenu[ $menu_slug ] ) ) {
				return;
			}

			$factory      = static::factory();
			$account_slug = $menu_slug . '-account';
			$preserved    = array();
			$is_freemius  = Licensing_Config::FREEMIUS_PROVIDER_NAME === $factory::get_provider_name() || 'yes' === \get_option( Licensing_Config::FREEMIUS_PREMIUM_OPTION, '' );

			if ( $is_freemius ) {
				foreach ( $submenu[ $menu_slug ] as $key => $item ) {
					if ( isset( $item[2] ) && $account_slug === $item[2] ) {
						$preserved[ $key ] = $item;
					}
				}
			}

			$submenu[ $menu_slug ] = $preserved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		/*
		|----------------------------------------------------------------------
		| Page.
		|----------------------------------------------------------------------
		*/

		/**
		 * Loads the license page styles and script, with the script's settings and texts.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function enqueue_assets() {
			$assets_url = Licensing_Config::PLUGIN_URL . 'app/Licensing/Core/';

			\wp_enqueue_style( Licensing_Config::STYLE_HANDLE, $assets_url . 'license-page.css', array(), Licensing_Config::PLUGIN_VERSION );

			\wp_enqueue_script( Licensing_Config::UNIFIED_SCRIPT_HANDLE, $assets_url . 'license-page.js', array(), Licensing_Config::PLUGIN_VERSION, true );

			\wp_localize_script(
				Licensing_Config::UNIFIED_SCRIPT_HANDLE,
				self::JS_OBJECT_NAME,
				array(
					'ajaxUrl'     => \admin_url( 'admin-ajax.php' ),
					'nonce'       => \wp_create_nonce( Licensing_Config::UNIFIED_NONCE_ACTION ),
					'redirectUrl' => \network_admin_url( 'admin.php?page=' . Licensing_Config::MENU_SLUG ),
					'prefix'      => Licensing_Config::SLUG_PREFIX,
					'actions'     => array(
						'activate'   => Licensing_Config::UNIFIED_AJAX_ACTIVATE,
						'deactivate' => Licensing_Config::UNIFIED_AJAX_DEACTIVATE,
						'sync'       => Licensing_Config::UNIFIED_AJAX_SYNC,
						'change'     => Licensing_Config::UNIFIED_AJAX_CHANGE,
					),
					'i18n'        => array(
						'activatingText'     => \esc_html__( 'Activating...', 'melapress-login-security' ),
						'deactivatingText'   => \esc_html__( 'Deactivating...', 'melapress-login-security' ),
						'syncingText'        => \esc_html__( 'Syncing...', 'melapress-login-security' ),
						'enterLicenseKey'    => \esc_html__( 'Please enter a license key.', 'melapress-login-security' ),
						'activateBtn'        => \esc_html__( 'Activate License', 'melapress-login-security' ),
						'deactivateBtn'      => \esc_html__( 'Deactivate', 'melapress-login-security' ),
						'syncBtn'            => \esc_html__( 'Sync License', 'melapress-login-security' ),
						'activateNewBtn'     => \esc_html__( 'Activate New', 'melapress-login-security' ),
						'cancelBtn'          => \esc_html__( 'Cancel', 'melapress-login-security' ),
						'newKeyPlaceholder'  => \esc_html__( 'Paste your new license key', 'melapress-login-security' ),
						'changingText'       => \esc_html__( 'Changing...', 'melapress-login-security' ),
						'changedSuccess'     => \esc_html__( 'License changed successfully.', 'melapress-login-security' ),
						'changeFailed'       => \esc_html__( 'License change failed.', 'melapress-login-security' ),
						'networkError'       => \esc_html__( 'A network error occurred. Please try again.', 'melapress-login-security' ),
						'activatedSuccess'   => \esc_html__( 'License activated successfully.', 'melapress-login-security' ),
						'activationFailed'   => \esc_html__( 'Activation failed.', 'melapress-login-security' ),
						'deactivatedSuccess' => \esc_html__( 'License deactivated successfully.', 'melapress-login-security' ),
						'deactivationFailed' => \esc_html__( 'Deactivation failed.', 'melapress-login-security' ),
						'syncedSuccess'      => \esc_html__( 'License synced successfully.', 'melapress-login-security' ),
						'syncFailed'         => \esc_html__( 'Sync failed.', 'melapress-login-security' ),
						/* translators: 1: processed sites, 2: all sites */
						'processingSites'    => \esc_html__( 'Processing sites: %1$d of %2$d', 'melapress-login-security' ),
					),
				)
			);
		}

		/**
		 * Hides all but the last 4 characters of a license key, so the page never shows the whole key.
		 *
		 * @param string $license_key - License key.
		 *
		 * @return string $masked_key - The key with all but its last 4 characters replaced by "*", or only "*" for a key of 4 characters or fewer.
		 *
		 * @since 2.5.0
		 */
		public static function mask_license_key( string $license_key ): string {
			$length = strlen( $license_key );

			if ( $length <= 4 ) {
				return str_repeat( '*', $length );
			}

			return str_repeat( '*', $length - 4 ) . substr( $license_key, -4 );
		}

		/**
		 * Returns the license details shown on the page.
		 *
		 * @param string $provider_name - Name of the licensing provider.
		 *
		 * @return array $details - 'license_key', 'status', 'item_name' and 'expires', empty strings when unknown.
		 *
		 * @since 2.5.0
		 */
		protected static function get_license_details( string $provider_name ): array {
			$details = array(
				'license_key' => '',
				'status'      => '',
				'item_name'   => '',
				'expires'     => '',
			);

			if ( Licensing_Config::EDD_PROVIDER_NAME === $provider_name ) {
				$edd          = static::edd();
				$license_data = $edd::get_license_data();

				$details['license_key'] = $edd::get_license_key();
				$details['status']      = $edd::get_license_status();
				$details['item_name']   = (string) ( $license_data['item_name'] ?? '' );
				$details['expires']     = (string) ( $license_data['expires'] ?? '' );
			} elseif ( Licensing_Config::FREEMIUS_PROVIDER_NAME === $provider_name ) {
				$details = array_merge( $details, static::get_freemius_license_details() );
			}

			return $details;
		}

		/**
		 * Keeps a warning for the current user, shown on the license page after it reloads.
		 *
		 * @param string $warning - Warning text.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function set_page_warning( string $warning ) {
			\set_site_transient( Licensing_Config::PAGE_WARNING_TRANSIENT_PREFIX . \get_current_user_id(), $warning, 5 * MINUTE_IN_SECONDS );
		}

		/**
		 * Returns the warning kept for the current user and removes it, so it is shown once.
		 *
		 * @return string $warning - Warning text, or an empty string when there is none.
		 *
		 * @since 2.5.0
		 */
		protected static function pull_page_warning(): string {
			$transient = Licensing_Config::PAGE_WARNING_TRANSIENT_PREFIX . \get_current_user_id();
			$warning   = \get_site_transient( $transient );

			if ( ! is_string( $warning ) || '' === $warning ) {
				return '';
			}

			\delete_site_transient( $transient );

			return $warning;
		}

		/**
		 * Prints the license page.
		 *
		 * Without a stored key, it shows the activation form. With a key, it shows the license, its status and its
		 * actions, also when the license expired or isn't active, so it can be synced after renewing.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function render_page() {
			if ( ! static::current_user_can_manage() ) {
				return;
			}

			$factory       = static::factory();
			$provider_name = $factory::get_provider_name();
			$is_edd        = Licensing_Config::EDD_PROVIDER_NAME === $provider_name;
			$is_active     = $factory::has_active_valid_license();
			$details       = static::get_license_details( $provider_name );
			$status        = $details['status'];
			$prefix        = Licensing_Config::SLUG_PREFIX;
			$warning       = static::pull_page_warning();

			// An EDD key is managed here whatever its status; a Freemius license only while it is active.
			$has_key = '' !== $details['license_key'] && ( $is_edd || $is_active );

			$expiry_display = '';

			if ( 'lifetime' === $details['expires'] ) {
				$expiry_display = \__( 'Lifetime', 'melapress-login-security' );
			} elseif ( '' !== $details['expires'] ) {
				$expiry_display = \wp_date( \get_option( 'date_format' ), strtotime( $details['expires'] ) );
			}

			$badge_class = 'inactive';
			$badge_text  = \__( 'Not activated', 'melapress-login-security' );

			if ( $is_active ) {
				$badge_class = 'active';
				$badge_text  = \__( 'Active', 'melapress-login-security' );
			} elseif ( $is_edd && $factory::is_locked() ) {
				// Premium features keep running, but settings are read-only and updates stop.
				$badge_class = 'locked';
				$badge_text  = \__( 'Locked', 'melapress-login-security' );
			} elseif ( 'expired' === $status ) {
				$badge_class = 'expired';
				$badge_text  = \__( 'Expired', 'melapress-login-security' );
			}

			$message_classes = $prefix . '-license-notice';

			if ( '' !== $warning ) {
				$message_classes .= ' ' . $prefix . '-license-notice--warning';
			}

			$display_name = '<strong>' . \esc_html( static::get_display_name() ) . '</strong>';
			?>
			<div class="<?php echo \esc_attr( $prefix ); ?>-license-wrap">
				<h2>
					<?php
					if ( $has_key ) {
						\esc_html_e( 'Manage your license', 'melapress-login-security' );
					} else {
						\esc_html_e( 'Activate your license key', 'melapress-login-security' );
					}
					?>
				</h2>

				<div class="<?php echo \esc_attr( $prefix ); ?>-license-card">
					<img src="<?php echo \esc_url( static::get_logo_url() ); ?>"
						alt="<?php echo \esc_attr( static::get_display_name() ); ?>"
						class="<?php echo \esc_attr( $prefix ); ?>-license-logo" />

					<div id="<?php echo \esc_attr( $prefix ); ?>-license-message" class="<?php echo \esc_attr( $message_classes ); ?>" role="status" aria-live="polite"><?php echo \wp_kses( $warning, static::get_message_allowed_html() ); ?></div>

					<div id="<?php echo \esc_attr( $prefix ); ?>-license-progress" class="<?php echo \esc_attr( $prefix ); ?>-license-progress">
						<p><span id="<?php echo \esc_attr( $prefix ); ?>-license-progress-text"></span></p>
						<progress id="<?php echo \esc_attr( $prefix ); ?>-license-progress-bar" max="100" value="0"></progress>
					</div>

					<?php if ( ! $has_key ) : ?>
						<p class="<?php echo \esc_attr( $prefix ); ?>-license-card-title">
							<?php
							printf(
								/* translators: %s: plugin name */
								\esc_html__( 'To get started with %s, please enter your license key below:', 'melapress-login-security' ),
								$display_name // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built above.
							);
							?>
						</p>

						<div class="<?php echo \esc_attr( $prefix ); ?>-license-input-row">
							<label for="<?php echo \esc_attr( $prefix ); ?>-license-key" class="screen-reader-text"><?php \esc_html_e( 'License key', 'melapress-login-security' ); ?></label>
							<input type="text"
								id="<?php echo \esc_attr( $prefix ); ?>-license-key"
								name="license_key"
								placeholder="<?php \esc_attr_e( 'Paste your license key', 'melapress-login-security' ); ?>"
								value=""
								autocomplete="off" />
							<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-activate" class="<?php echo \esc_attr( $prefix ); ?>-license-btn">
								<?php \esc_html_e( 'Activate License', 'melapress-login-security' ); ?>
							</button>
						</div>

						<p class="<?php echo \esc_attr( $prefix ); ?>-license-help">
							<?php
							printf(
								/* translators: %s: contact link */
								\esc_html__( "Can't find your license key? %s so we can assist you.", 'melapress-login-security' ),
								'<a href="' . \esc_url( Licensing_Config::SUPPORT_URL, array( 'mailto', 'https', 'http' ) ) . '">' . \esc_html__( 'Contact us', 'melapress-login-security' ) . '</a>'
							);
							?>
						</p>
					<?php else : ?>
						<p class="<?php echo \esc_attr( $prefix ); ?>-license-card-title">
							<?php
							if ( $is_active ) {
								printf(
									/* translators: %s: plugin name */
									\esc_html__( 'Your %s license is active.', 'melapress-login-security' ),
									$display_name // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built above.
								);
							} else {
								printf(
									/* translators: %s: plugin name */
									\esc_html__( 'Manage your %s license.', 'melapress-login-security' ),
									$display_name // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built above.
								);
							}
							?>
						</p>

						<div class="<?php echo \esc_attr( $prefix ); ?>-license-input-row">
							<label for="<?php echo \esc_attr( $prefix ); ?>-license-key" class="screen-reader-text"><?php \esc_html_e( 'License key', 'melapress-login-security' ); ?></label>
							<input type="password"
								id="<?php echo \esc_attr( $prefix ); ?>-license-key"
								name="license_key"
								value="<?php echo \esc_attr( static::mask_license_key( $details['license_key'] ) ); ?>"
								autocomplete="off"
								readonly />
							<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-deactivate" class="<?php echo \esc_attr( $prefix ); ?>-license-btn">
								<?php \esc_html_e( 'Deactivate', 'melapress-login-security' ); ?>
							</button>
						</div>

						<div class="<?php echo \esc_attr( $prefix ); ?>-license-actions">
							<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-sync" class="<?php echo \esc_attr( $prefix ); ?>-license-btn-secondary">
								<?php \esc_html_e( 'Sync License', 'melapress-login-security' ); ?>
							</button>
							<?php if ( $is_edd ) : ?>
								<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-change" class="<?php echo \esc_attr( $prefix ); ?>-license-btn-secondary">
									<?php \esc_html_e( 'Change License', 'melapress-login-security' ); ?>
								</button>
							<?php endif; ?>
						</div>

						<dialog id="<?php echo \esc_attr( $prefix ); ?>-license-deactivate-dialog" class="<?php echo \esc_attr( $prefix ); ?>-license-dialog" aria-labelledby="<?php echo \esc_attr( $prefix ); ?>-license-deactivate-dialog-title">
							<div class="<?php echo \esc_attr( $prefix ); ?>-license-dialog-content">
								<h3 id="<?php echo \esc_attr( $prefix ); ?>-license-deactivate-dialog-title"><?php \esc_html_e( 'Are you sure you want to deactivate your license?', 'melapress-login-security' ); ?></h3>
								<p><?php \esc_html_e( 'Deactivating your license will disable all premium features. You can activate the license again at any time.', 'melapress-login-security' ); ?></p>
								<div>
									<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-deactivate-confirm" class="<?php echo \esc_attr( $prefix ); ?>-license-btn"><?php \esc_html_e( 'Yes', 'melapress-login-security' ); ?></button>
									<button type="button" id="<?php echo \esc_attr( $prefix ); ?>-license-deactivate-cancel" class="<?php echo \esc_attr( $prefix ); ?>-license-btn-secondary <?php echo \esc_attr( $prefix ); ?>-license-btn-cancel" autofocus><?php \esc_html_e( 'No, close this prompt', 'melapress-login-security' ); ?></button>
								</div>
							</div>
						</dialog>
					<?php endif; ?>

					<hr class="<?php echo \esc_attr( $prefix ); ?>-license-divider" />

					<div class="<?php echo \esc_attr( $prefix ); ?>-license-status-row">
						<span class="<?php echo \esc_attr( $prefix ); ?>-license-status-label"><?php \esc_html_e( 'Status', 'melapress-login-security' ); ?></span>
						<span id="<?php echo \esc_attr( $prefix ); ?>-license-status" class="<?php echo \esc_attr( $prefix . '-license-badge ' . $prefix . '-license-badge--' . $badge_class ); ?>"><?php echo \esc_html( $badge_text ); ?></span>
					</div>

					<?php if ( $is_active && ( '' !== $details['item_name'] || '' !== $expiry_display ) ) : ?>
						<div class="<?php echo \esc_attr( $prefix ); ?>-license-details">
							<dl class="<?php echo \esc_attr( $prefix ); ?>-license-details-table">
								<?php if ( '' !== $details['item_name'] ) : ?>
									<div class="<?php echo \esc_attr( $prefix ); ?>-license-detail-row">
										<dt><?php \esc_html_e( 'Plan', 'melapress-login-security' ); ?></dt>
										<dd><?php echo \esc_html( $details['item_name'] ); ?></dd>
									</div>
								<?php endif; ?>
								<?php if ( '' !== $expiry_display ) : ?>
									<div class="<?php echo \esc_attr( $prefix ); ?>-license-detail-row">
										<dt><?php \esc_html_e( 'Expires', 'melapress-login-security' ); ?></dt>
										<dd><?php echo \esc_html( $expiry_display ); ?></dd>
									</div>
								<?php endif; ?>
							</dl>
						</div>
					<?php endif; ?>
				</div>

				<p class="<?php echo \esc_attr( $prefix ); ?>-license-footer">
					<?php
					printf(
						/* translators: 1: plugin name, 2: bold server name */
						\esc_html__( 'For license management, and to deliver security & feature updates, %1$s connects to the %2$s.', 'melapress-login-security' ),
						\esc_html( static::get_display_name() ),
						'<strong>' . \esc_html__( 'Melapress licensing servers', 'melapress-login-security' ) . '</strong>'
					);
					?>
				</p>
			</div>
			<?php
		}

		/*
		|----------------------------------------------------------------------
		| AJAX handlers.
		|----------------------------------------------------------------------
		*/

		/**
		 * Stops an AJAX request whose nonce is not valid, or whose user can't manage the license.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function check_ajax_request() {
			if ( false === \check_ajax_referer( Licensing_Config::UNIFIED_NONCE_ACTION, 'nonce', false ) ) {
				\wp_send_json_error( array( 'message' => \__( 'Your session has expired. Please reload the page and try again.', 'melapress-login-security' ) ), 403 );
			}

			if ( ! static::current_user_can_manage() ) {
				\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'melapress-login-security' ) ), 403 );
			}
		}

		/**
		 * Activates a license key from the license form.
		 *
		 * Routes the key by its prefix: "sk_" keys to Freemius, "edd_" keys to EDD. The provider choice is stored only
		 * after a successful activation.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function ajax_activate_license() {
			static::check_ajax_request();

			$factory     = static::factory();
			$license_key = static::get_posted_license_key();

			if ( '' === $license_key ) {
				\wp_send_json_error( array( 'message' => \__( 'License key is required.', 'melapress-login-security' ) ) );
			}

			if ( ! static::is_valid_license_key_format( $license_key ) ) {
				\wp_send_json_error( array( 'message' => static::get_invalid_key_message() ) );
			}

			$key_type = $factory::detect_provider_name( $license_key );

			if ( '' === $key_type ) {
				\wp_send_json_error( array( 'message' => static::get_invalid_key_message() ) );
			}

			$provider = $factory::get_provider_for_key( $license_key );

			if ( null === $provider ) {
				if ( Licensing_Config::FREEMIUS_PROVIDER_NAME === $key_type ) {
					\wp_send_json_error( array( 'message' => \__( 'Freemius licensing is not available in this build.', 'melapress-login-security' ) ) );
				}

				\wp_send_json_error( array( 'message' => \__( 'EDD licensing is not available in this build.', 'melapress-login-security' ) ) );
			}

			$is_edd          = Licensing_Config::EDD_PROVIDER_NAME === $key_type;
			$is_continuation = static::is_continuation_request();
			$is_stale        = false;
			$is_success      = false;

			if ( ! static::lock_network_license( $is_edd ) ) {
				static::send_license_busy_response();
			}

			/**
			 * Hardening change: the provider choice is read, stored and put back while the lock is held, so a request that
			 * waited for the lock can't put back a choice another tab or window changed meanwhile.
			 */
			try {
				// Read again, because another request may have changed it while this one waited for the lock.
				$factory::reset_provider();

				/**
				 * The provider choice before this attempt is kept, so a failed activation can put it back. The EDD provider
				 * puts its own license options back after a failed activation.
				 */
				$stored_provider_name = $factory::get_stored_provider_name();

				$result = static::run_license_activation( $provider, $license_key, $is_edd, $is_continuation );

				// Network activation reports a partial success as an array with 'success' set to true.
				$is_success = true === $result || ( is_array( $result ) && ! empty( $result['success'] ) );

				if ( $is_edd && \is_wp_error( $result ) ) {
					$network  = static::network();
					$is_stale = $network::STALE_BATCH_ERROR === $result->get_error_code();
				}

				if ( $is_success ) {
					$factory::store_provider_choice( $key_type );
				} elseif ( ! $is_stale ) {
					// A stale request changed nothing, so the choice the other tab or window made stays.
					static::restore_provider_choice( $stored_provider_name );
				}
			} finally {
				static::unlock_network_license( $is_edd );
			}

			if ( $is_success ) {
				$message = \__( 'License activated successfully.', 'melapress-login-security' );

				if ( is_array( $result ) && isset( $result['message'] ) ) {
					$message = (string) $result['message'];
				}

				static::send_success_response( $message );
			}

			if ( $is_stale ) {
				static::send_stale_batch_response();
			}

			\wp_send_json_error( static::get_result_error_data( $result, \__( 'License activation failed.', 'melapress-login-security' ) ) );
		}

		/**
		 * Deactivates the license from the license page.
		 *
		 * The EDD license data is removed whatever the store answers, because the administrator chose to deactivate.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function ajax_deactivate_license() {
			static::check_ajax_request();

			$factory         = static::factory();
			$is_edd          = Licensing_Config::EDD_PROVIDER_NAME === $factory::get_provider_name();
			$is_continuation = static::is_continuation_request();
			$is_stale        = false;
			$result          = false;

			if ( ! static::lock_network_license( $is_edd ) ) {
				static::send_license_busy_response();
			}

			try {
				// A continuation of a batch another tab or window replaced must not free the sites of the new license.
				$is_stale = $is_edd && $is_continuation && ! static::continue_network_batch();

				if ( ! $is_stale ) {
					$result = $factory::deactivate_license();
				}

				/**
				 * Hardening change: the provider choice is deleted while the lock is held, so it can't delete a choice another
				 * tab or window stores once the lock is released. The EDD license data is removed whatever the store answered,
				 * once every site was tried, so the license form is shown again.
				 */
				$is_finished = ! $is_stale && ! static::has_unfinished_batch() && ( $result || $is_edd );

				if ( $is_finished ) {
					$factory::delete_provider_choice();
				}
			} finally {
				static::unlock_network_license( $is_edd );
			}

			if ( $is_stale ) {
				static::send_stale_batch_response();
			}

			// The network license stays until every site was tried.
			if ( $is_edd ) {
				static::send_batch_progress_response();
			}

			if ( $result ) {
				\wp_send_json_success( array( 'message' => \__( 'License deactivated successfully.', 'melapress-login-security' ) ) );
			}

			if ( $is_edd ) {
				static::send_success_response( '', static::get_unconfirmed_deactivation_warning() );
			}

			\wp_send_json_error( array( 'message' => \__( 'Failed to deactivate license.', 'melapress-login-security' ) ) );
		}

		/**
		 * Returns the warning shown when the store couldn't confirm a license deactivation.
		 *
		 * The license is already removed locally, so the warning tells the administrator where the activations can be freed.
		 *
		 * @return string $warning - Escaped HTML with the store account and support links.
		 *
		 * @since 2.5.0
		 */
		protected static function get_unconfirmed_deactivation_warning(): string {
			$notices      = Licensing_Config::LICENSE_NOTICES_CLASS;
			$account_link = $notices::get_link( Licensing_Config::MY_ACCOUNT_URL, \__( 'Melapress store account', 'melapress-login-security' ), true );
			$support_link = $notices::get_link( Licensing_Config::DEACTIVATION_SUPPORT_PAGE_URL, \__( 'contact our support team', 'melapress-login-security' ), true );

			if ( \is_multisite() ) {
				return sprintf(
					/* translators: 1: store account link, 2: support link */
					\esc_html__( 'The license was removed from the network, but the license server couldn\'t confirm that some sites were deactivated. You can free their activations in your %1$s, or %2$s.', 'melapress-login-security' ),
					$account_link,
					$support_link
				);
			}

			return sprintf(
				/* translators: 1: store account link, 2: support link */
				\esc_html__( 'The license was removed from this site, but the license server couldn\'t confirm the deactivation. You can free the activation in your %1$s, or %2$s.', 'melapress-login-security' ),
				$account_link,
				$support_link
			);
		}

		/**
		 * Syncs the license with the store from the license page.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function ajax_sync_license() {
			static::check_ajax_request();

			$factory = static::factory();
			$is_edd  = Licensing_Config::EDD_PROVIDER_NAME === $factory::get_provider_name();

			// A single site licensed with EDD is activated again when the store reports it as inactive.
			if ( $is_edd && ! \is_multisite() ) {
				$edd    = static::edd();
				$result = $edd::sync_single_site_license_manually();

				if ( true === $result ) {
					\wp_send_json_success( array( 'message' => \__( 'License synced successfully.', 'melapress-login-security' ) ) );
				}

				\wp_send_json_error( array( 'message' => static::get_result_error_message( $result, \__( 'Failed to sync license data.', 'melapress-login-security' ) ) ) );
			}

			$is_continuation = static::is_continuation_request();
			$is_stale        = false;
			$result          = false;

			if ( ! static::lock_network_license( $is_edd ) ) {
				static::send_license_busy_response();
			}

			try {
				$is_stale = $is_edd && $is_continuation && ! static::continue_network_batch();

				if ( ! $is_stale ) {
					$result = $factory::sync_license();
				}
			} finally {
				static::unlock_network_license( $is_edd );
			}

			if ( $is_stale ) {
				static::send_stale_batch_response();
			}

			if ( $result ) {
				static::send_success_response( \__( 'License synced successfully.', 'melapress-login-security' ) );
			}

			if ( $is_edd && \get_site_transient( Licensing_Config::PRODUCT_MISMATCH_TRANSIENT ) ) {
				$edd = static::edd();

				\wp_send_json_error( array( 'message' => $edd::get_product_mismatch_message() ) );
			}

			\wp_send_json_error( array( 'message' => \__( 'Failed to sync license data.', 'melapress-login-security' ) ) );
		}

		/**
		 * Replaces the EDD license key from the license page.
		 *
		 * Activates the new key first, then frees the old key's activations. If the new key can't be activated, the old
		 * license stays as it was.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function ajax_change_license() {
			static::check_ajax_request();

			$factory = static::factory();

			if ( Licensing_Config::EDD_PROVIDER_NAME !== $factory::get_provider_name() ) {
				\wp_send_json_error( array( 'message' => \__( 'License change is not supported for this provider.', 'melapress-login-security' ) ) );
			}

			$new_key = static::get_posted_license_key();

			if ( '' === $new_key ) {
				\wp_send_json_error( array( 'message' => \__( 'License key is required.', 'melapress-login-security' ) ) );
			}

			if ( ! static::is_valid_license_key_format( $new_key ) || Licensing_Config::EDD_PROVIDER_NAME !== $factory::detect_provider_name( $new_key ) ) {
				\wp_send_json_error( array( 'message' => static::get_invalid_key_message() ) );
			}

			$is_continuation = static::is_continuation_request();

			if ( ! static::lock_network_license( true ) ) {
				static::send_license_busy_response();
			}

			try {
				$change = static::run_license_change( $new_key, $is_continuation );
			} finally {
				static::unlock_network_license( true );
			}

			if ( $change['is_stale'] ) {
				static::send_stale_batch_response();
			}

			if ( '' !== $change['error'] ) {
				\wp_send_json_error( $change['error_data'] ?? array( 'message' => $change['error'] ) );
			}

			static::send_batch_progress_response();

			$edd       = static::edd();
			$all_freed = true;

			if ( \is_multisite() ) {
				$network   = static::network();
				$all_freed = 0 === $network::count_failed_deactivations();
			} elseif ( '' !== $change['old_key'] ) {
				$all_freed = $edd::try_deactivate_for_url( $change['old_key'], $change['old_item_id'], \home_url() );
			}

			if ( ! $all_freed ) {
				static::send_success_response( '', \__( 'License changed successfully. Note: the previous license could not be fully deactivated. Please contact support if activation slots are not freed.', 'melapress-login-security' ) );
			}

			static::send_success_response( \__( 'License changed successfully.', 'melapress-login-security' ) );
		}

		/*
		|----------------------------------------------------------------------
		| AJAX helpers.
		|----------------------------------------------------------------------
		*/

		/**
		 * Returns the error message shown for a license key with an unknown format.
		 *
		 * @return string $message - Error message.
		 *
		 * @since 2.5.0
		 */
		protected static function get_invalid_key_message(): string {
			return \__( 'This license key is not valid. Please check it and try again.', 'melapress-login-security' );
		}

		/**
		 * Returns the license key posted by the license form.
		 *
		 * Freemius keys contain special characters like "%", "<", "&" and "+". sanitize_text_field() removes "%"
		 * followed by two hex characters and anything that looks like a tag, so a valid key would reach the provider
		 * shortened. The key is only trimmed here and checked with is_valid_license_key_format() before it is used.
		 *
		 * @return string $license_key - The posted license key, or an empty string when it is missing.
		 *
		 * @since 2.5.0
		 */
		protected static function get_posted_license_key(): string {
			if ( ! isset( $_POST['license_key'] ) || ! is_string( $_POST['license_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked by the AJAX handlers that call this method.
				return '';
			}

			// The key is validated by the caller and never changed, sanitizing would break valid Freemius keys. It is only output escaped.
			return trim( \wp_unslash( $_POST['license_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		/**
		 * Checks that a license key has a valid format: printable ASCII characters without spaces, up to 255 characters.
		 *
		 * @param string $license_key - The license key to check.
		 *
		 * @return bool $is_valid - True when the key has a valid format.
		 *
		 * @since 2.5.0
		 */
		protected static function is_valid_license_key_format( string $license_key ): bool {
			return 1 === preg_match( '/^[\x21-\x7E]{1,255}$/', $license_key );
		}

		/**
		 * Activates a license key, while the network licensing lock is held. Sends no response.
		 *
		 * Hardening change: on a multisite network licensed with EDD, the activate form can be out of date, for example
		 * when another browser tab activated a key meanwhile. A different key that is still valid is never replaced from
		 * the activate form. An expired or invalid key is replaced as a license change, so its sites' activations are
		 * queued and freed instead of being dropped.
		 *
		 * @param string $provider        - Provider class of the key.
		 * @param string $license_key     - License key to activate.
		 * @param bool   $is_edd          - Whether the key is an EDD key.
		 * @param bool   $is_continuation - Whether this request continues a network batch.
		 *
		 * @return bool|array|\WP_Error $result - Result of the provider's activation, or the reason it wasn't run.
		 *
		 * @since 2.5.0
		 */
		protected static function run_license_activation( string $provider, string $license_key, bool $is_edd, bool $is_continuation ) {
			if ( $is_edd && $is_continuation && ! static::continue_network_batch() ) {
				$network = static::network();

				return new \WP_Error( $network::STALE_BATCH_ERROR, $network::get_stale_batch_message() );
			}

			if ( $is_continuation || ! $is_edd || ! \is_multisite() ) {
				return $provider::activate_license( $license_key );
			}

			$edd        = static::edd();
			$stored_key = $edd::get_license_key();

			// If no other key is stored, this is a first activation, or the stored key's interrupted activation going on.
			if ( '' === $stored_key || $stored_key === $license_key ) {
				return $provider::activate_license( $license_key );
			}

			if ( $edd::has_active_valid_license() ) {
				return new \WP_Error( 'license_already_active', \__( 'A license is already active on this network. Please reload this page and use Change License.', 'melapress-login-security' ) );
			}

			$change = static::run_license_change( $license_key, false );

			if ( '' !== $change['error'] ) {
				return new \WP_Error( 'activation_failed', $change['error'] );
			}

			return true;
		}

		/**
		 * Activates the new license key of a license change, and queues the old key's network sites to be freed.
		 *
		 * Runs while the network licensing lock is held, and sends no response, so the caller can release the lock first.
		 *
		 * @param string $new_key         - New EDD license key.
		 * @param bool   $is_continuation - Whether this request continues a network batch.
		 *
		 * @return array $change - 'error' (empty string on success), 'error_data' (the error response data, when the activation failed), 'is_stale' (true when another tab or window replaced the batch), 'old_key' and 'old_item_id' of the replaced license.
		 *
		 * @since 2.5.0
		 */
		protected static function run_license_change( string $new_key, bool $is_continuation ): array {
			$edd = static::edd();

			// Capture old license details before activation overwrites them.
			$old_key        = $edd::get_license_key();
			$old_item_id    = $edd::get_item_id_for_deactivation( $old_key );
			$old_site_urls  = array();
			$queues_old_key = false;
			$change         = array(
				'error'       => '',
				'is_stale'    => false,
				'old_key'     => $old_key,
				'old_item_id' => $old_item_id,
			);

			if ( $is_continuation ) {
				// Hardening change: a continuation of a batch another tab or window replaced must not activate its key over the new one.
				if ( ! static::continue_network_batch() ) {
					$network = static::network();

					$change['error']    = $network::get_stale_batch_message();
					$change['is_stale'] = true;

					return $change;
				}
			} elseif ( $new_key === $old_key ) {
				// The stored key entered again can only finish a network license change that stopped before the end.
				$network = static::network();

				if ( ! \is_multisite() || ! $network::has_unfinished_license_change( $new_key ) ) {
					$change['error'] = \__( 'The new license key is the same as the current one.', 'melapress-login-security' );

					return $change;
				}
			} elseif ( \is_multisite() ) {
				$network = static::network();

				/**
				 * The old key's sites are freed once every site was tried with the new key.
				 * Hardening change: every site that may hold an activation is queued, the same sites a network deactivation
				 * frees, not only active ones. A site whose activation request got no answer may be activated at the store.
				 */
				$queues_old_key = true;
				$old_site_urls  = Licensing_Helper::get_site_urls_holding_activation_multisite( $network::get_network_sites_activation_entries() );

				$network::queue_deactivations( $old_key, $old_item_id, $old_site_urls );
			}

			// Try activating the new license first. A failed activation puts the old license options back.
			$result = $edd::activate_license( $new_key );

			if ( true !== $result ) {
				// Keep the old key's current sites activated, without dropping retries for deleted sites.
				if ( $queues_old_key ) {
					$network = static::network();

					$network::unqueue_deactivations( $old_key, $old_site_urls );
				}

				$change['error_data'] = static::get_result_error_data( $result, \__( 'License activation failed.', 'melapress-login-security' ) );
				$change['error']      = $change['error_data']['message'];
			}

			return $change;
		}

		/**
		 * Checks whether the license page sent this request to continue a network batch.
		 *
		 * @return bool $is_continuation - True for a continuation request.
		 *
		 * @since 2.5.0
		 */
		protected static function is_continuation_request(): bool {
			return isset( $_POST['continue'] ) && '1' === \sanitize_key( \wp_unslash( $_POST['continue'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked by the AJAX handlers that call this method.
		}

		/**
		 * Marks the request as the continuation of a network batch, when the batch the license page sent back is still the current one.
		 *
		 * Called while the network licensing lock is held, so no other request can start a new batch before the work runs.
		 *
		 * @return bool $is_continued - True when the request can continue, false when another tab or window started a new batch.
		 *
		 * @since 2.5.0
		 */
		protected static function continue_network_batch(): bool {
			if ( ! \is_multisite() ) {
				return true;
			}

			$network  = static::network();
			$batch_id = isset( $_POST['batch'] ) ? \sanitize_text_field( \wp_unslash( $_POST['batch'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked by the AJAX handlers that call this method.

			return $network::continue_batch( $batch_id );
		}

		/**
		 * Takes the network licensing lock for an EDD license operation on multisite.
		 *
		 * Hardening change: the site jobs of the network (new and deleted sites, queued deactivations) take the same lock,
		 * so they can't change the license records while this request does.
		 *
		 * @param bool $is_edd - Whether the operation uses the EDD provider.
		 *
		 * @return bool $has_lock - True when the operation can run: the lock is held, or no lock is needed.
		 *
		 * @since 2.5.0
		 */
		protected static function lock_network_license( bool $is_edd ): bool {
			if ( ! $is_edd || ! \is_multisite() ) {
				return true;
			}

			$network = static::network();

			return $network::lock_license_operation();
		}

		/**
		 * Releases the network licensing lock taken by lock_network_license().
		 *
		 * Called before the response is sent, because sending it ends the request without running "finally" blocks.
		 *
		 * @param bool $is_edd - Whether the operation uses the EDD provider.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function unlock_network_license( bool $is_edd ) {
			if ( ! $is_edd || ! \is_multisite() ) {
				return;
			}

			$network = static::network();

			$network::unlock_license_operation();
		}

		/**
		 * Sends the error of a license operation that couldn't start because another licensing job holds the lock.
		 *
		 * The license page sends the same request again a few seconds later when it gets this error code.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function send_license_busy_response() {
			$network = static::network();

			\wp_send_json_error(
				array(
					'message' => $network::get_license_busy_message(),
					'code'    => $network::LICENSE_BUSY_ERROR,
				)
			);
		}

		/**
		 * Sends the error of a batch request that is stale, because another browser tab or window changed the license.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function send_stale_batch_response() {
			$network = static::network();

			\wp_send_json_error(
				array(
					'message' => $network::get_stale_batch_message(),
					'code'    => $network::STALE_BATCH_ERROR,
				)
			);
		}

		/**
		 * Checks whether this request left network sites for the next batch request.
		 *
		 * @return bool $is_unfinished - True when a network batch is not complete yet.
		 *
		 * @since 2.5.0
		 */
		protected static function has_unfinished_batch(): bool {
			if ( ! \is_multisite() ) {
				return false;
			}

			$network  = static::network();
			$progress = $network::get_batch_progress();

			return null !== $progress && ! $progress['is_complete'];
		}

		/**
		 * Sends the batch progress while network sites are left for the next batch request. Does nothing otherwise.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function send_batch_progress_response() {
			if ( ! static::has_unfinished_batch() ) {
				return;
			}

			$network  = static::network();
			$progress = $network::get_batch_progress();

			\wp_send_json_success(
				array(
					'message'  => \__( 'Processing the network sites…', 'melapress-login-security' ),
					'progress' => $progress,
				)
			);
		}

		/**
		 * Sends the response of a license request that succeeded.
		 *
		 * While network sites are left for the next batch request, the response has the batch progress, and the license
		 * page sends the request again. A warning is also kept for the page shown next.
		 *
		 * @param string $message - Success message.
		 * @param string $warning - Warning shown instead of the message, and again on the page shown next. Empty for none.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function send_success_response( string $message, string $warning = '' ) {
			static::send_batch_progress_response();

			if ( '' !== $warning ) {
				static::set_page_warning( $warning );

				// The warning may have links: 'html' shows them, 'message' is the plain text, with entities such as &#039; decoded.
				\wp_send_json_success(
					array(
						'message' => html_entity_decode( \wp_strip_all_tags( $warning ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
						'html'    => \wp_kses( $warning, static::get_message_allowed_html() ),
						'type'    => 'warning',
					)
				);
			}

			\wp_send_json_success( array( 'message' => $message ) );
		}

		/**
		 * Puts the provider choice back as it was before a failed activation.
		 *
		 * @param string $provider_name - Provider name stored before the activation, or an empty string when none was stored.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function restore_provider_choice( string $provider_name ) {
			$factory = static::factory();

			if ( '' === $provider_name ) {
				$factory::delete_provider_choice();

				return;
			}

			$factory::store_provider_choice( $provider_name );
		}

		/**
		 * Returns the error message of a failed license operation.
		 *
		 * @param mixed  $result          - Result of the provider: a WP_Error, or an array with a 'message' key.
		 * @param string $default_message - Message used when the result has none.
		 *
		 * @return string $message - Error message.
		 *
		 * @since 2.5.0
		 */
		protected static function get_result_error_message( $result, string $default_message ): string {
			$message = '';

			if ( \is_wp_error( $result ) ) {
				$message = $result->get_error_message();
			} elseif ( is_array( $result ) && isset( $result['message'] ) ) {
				$message = (string) $result['message'];
			}

			if ( '' === $message ) {
				return $default_message;
			}

			return $message;
		}

		/**
		 * Returns the error response data of a failed license activation.
		 *
		 * @param mixed  $result          - Result of the provider: a WP_Error, or an array with a 'message' key.
		 * @param string $default_message - Message used when the result has none.
		 *
		 * @return array $data - 'message', and 'html' when the result has a longer message for the license page.
		 *
		 * @since 2.5.0
		 */
		protected static function get_result_error_data( $result, string $default_message ): array {
			$data = array(
				'message' => static::get_result_error_message( $result, $default_message ),
			);

			$html = '';

			if ( \is_wp_error( $result ) ) {
				$error_data = $result->get_error_data();
				$html       = is_array( $error_data ) ? (string) ( $error_data['html'] ?? '' ) : '';
			} elseif ( is_array( $result ) ) {
				$html = (string) ( $result['html'] ?? '' );
			}

			if ( '' !== $html ) {
				$data['html'] = \wp_kses( $html, static::get_message_allowed_html() );
			}

			return $data;
		}

		/**
		 * Returns the HTML allowed in the messages of the license page.
		 *
		 * @return array $allowed_html - Allowed tags and attributes, in the wp_kses() format.
		 *
		 * @since 2.5.0
		 */
		protected static function get_message_allowed_html(): array {
			return array(
				'a'      => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
				'strong' => array(),
				'br'     => array(),
				'p'      => array(),
			);
		}
	}
}
