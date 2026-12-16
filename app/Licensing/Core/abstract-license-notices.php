<?php
/**
 * License notices base class.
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

if ( ! class_exists( '\MLS\Licensing\Core\Abstract_License_Notices' ) ) {

	/**
	 * Texts and markup of the license admin notices.
	 *
	 * The EDD provider decides which notice to show; this class only holds what each notice says. Each notice has its
	 * own method, so its text can change without touching the others.
	 *
	 * @since 2.5.0
	 */
	abstract class Abstract_License_Notices {

		/**
		 * No license key is stored.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const NO_LICENSE_KEY = 'no-license-key';

		/**
		 * The store could not confirm which product the license key belongs to.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PRODUCT_MISMATCH = 'product-mismatch';

		/**
		 * The license has expired.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_EXPIRED = 'license-expired';

		/**
		 * The license was refunded, revoked or disabled in the store, so the plugin is locked.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_REVOKED = 'license-revoked';

		/**
		 * The store couldn't confirm the license for the grace period, so the plugin is locked.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_UNVERIFIED = 'license-unverified';

		/**
		 * The license has fewer activations than the sites that use it, so the plugin is locked.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LOCKED_NO_ACTIVATIONS = 'locked-no-activations';

		/**
		 * The license has no activations left.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const ACTIVATION_LIMIT_REACHED = 'activation-limit-reached';

		/**
		 * The license is not active for this site.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const INACTIVE_SITE = 'inactive-site';

		/**
		 * The license key is invalid, disabled or revoked.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const INVALID_KEY = 'invalid-key';

		/**
		 * A deleted site of the network freed its activation.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const SITE_REMOVED = 'site-removed';

		/**
		 * The network has more sites than the license covers.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const TOO_MANY_SITES = 'too-many-sites';

		/**
		 * Some sites of the network couldn't be activated, while the license still has free activations.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const FAILED_SITE_ACTIVATIONS = 'failed-site-activations';

		/**
		 * Some sites of the network have no activation, and the license has no free activations.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const MISSING_SITE_ACTIVATIONS = 'missing-site-activations';

		/**
		 * A locked license became active again.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const ACTIVE_AGAIN = 'active-again';

		/**
		 * Prints a licensing banner: our own markup, so other plugins that clear the admin notices don't remove it.
		 *
		 * @param string $notice_id   - Notice ID, one of the constants of this class.
		 * @param array  $values      - Values the notice text needs, see get_notice_data().
		 * @param bool   $dismissible - Whether the banner gets a close button.
		 * @param bool   $read_only   - Whether to add that the settings of the current page are read-only.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function render_banner( string $notice_id, array $values = array(), bool $dismissible = false, bool $read_only = false ) {
			$notice = static::get_notice_data( $notice_id, $values );

			if ( empty( $notice ) ) {
				return;
			}

			$prefix = Licensing_Config::SLUG_PREFIX . '-license-banner';
			$type   = static::get_banner_type( $notice['classes'] );
			$text   = $notice['text'];

			if ( $read_only ) {
				$text .= '<br><strong>' . \esc_html__( 'While the license is locked, the settings on this page are read-only.', 'melapress-login-security' ) . '</strong>';
			}

			echo '<div class="' . \esc_attr( $prefix . ' ' . $prefix . '--' . $type ) . '" data-banner="' . \esc_attr( $notice_id ) . '">';
			echo '<div class="' . \esc_attr( $prefix . '__text' ) . '">';
			echo \wp_kses( $text, static::get_allowed_html() );
			echo '</div>';

			if ( $dismissible ) {
				echo '<button type="button" class="' . \esc_attr( $prefix . '__dismiss' ) . '" aria-label="' . \esc_attr__( 'Dismiss this message', 'melapress-login-security' ) . '">&times;</button>';
			}

			echo '</div>';
		}

		/**
		 * Returns the banner type of a notice from its classes.
		 *
		 * @param string $classes - Notice classes, such as 'notice-error'.
		 *
		 * @return string $type - 'error', 'warning', 'success' or 'info'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_banner_type( string $classes ): string {
			foreach ( array( 'error', 'warning', 'success' ) as $type ) {
				if ( false !== strpos( $classes, 'notice-' . $type ) ) {
					return $type;
				}
			}

			return 'info';
		}

		/**
		 * Returns the one-line message shown under the plugin on the Plugins screen.
		 *
		 * @param string $notice_id - Notice ID, one of the constants of this class.
		 *
		 * @return string $message - Message, or an empty string for a notice that isn't a licensing problem.
		 *
		 * @since 2.5.0
		 */
		public static function get_short_message( string $notice_id ): string {
			$name = static::get_display_name();

			switch ( $notice_id ) {
				case self::LICENSE_EXPIRED:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your license has expired, so %s is locked: settings are read-only and updates have stopped.', 'melapress-login-security' ), $name );
				case self::LICENSE_REVOKED:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your license is no longer valid, so %s is locked: settings are read-only and updates have stopped.', 'melapress-login-security' ), $name );
				case self::LICENSE_UNVERIFIED:
					/* translators: %s: plugin name */
					return sprintf( \__( '%s could not verify your license for 7 days, so it is locked: settings are read-only and updates have stopped.', 'melapress-login-security' ), $name );
				case self::LOCKED_NO_ACTIVATIONS:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your license has no activations left, so %s is locked: settings are read-only and updates have stopped.', 'melapress-login-security' ), $name );
				case self::NO_LICENSE_KEY:
					/* translators: %s: plugin name */
					return sprintf( \__( '%s has no license key. Activate your license to receive updates and support.', 'melapress-login-security' ), $name );
				case self::PRODUCT_MISMATCH:
					/* translators: %s: plugin name */
					return sprintf( \__( 'The store could not confirm the product of your %s license key.', 'melapress-login-security' ), $name );
				case self::ACTIVATION_LIMIT_REACHED:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your %s license has reached its activation limit.', 'melapress-login-security' ), $name );
				case self::INACTIVE_SITE:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your %s license is not active for this site.', 'melapress-login-security' ), $name );
				case self::INVALID_KEY:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Your %s license key is invalid.', 'melapress-login-security' ), $name );
				case self::TOO_MANY_SITES:
				case self::FAILED_SITE_ACTIVATIONS:
				case self::MISSING_SITE_ACTIVATIONS:
					/* translators: %s: plugin name */
					return sprintf( \__( 'Some sites of the network have no %s license activation.', 'melapress-login-security' ), $name );
				default:
					return '';
			}
		}

		/**
		 * Prints a notice.
		 *
		 * @param string $notice_id - Notice ID, one of the constants of this class.
		 * @param array  $values    - Values the notice text needs, see get_notice_data().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function render( string $notice_id, array $values = array() ) {
			$notice = static::get_notice_data( $notice_id, $values );

			if ( empty( $notice ) ) {
				return;
			}

			echo '<div class="notice ' . \esc_attr( $notice['classes'] ) . '"><p>';
			echo \wp_kses( $notice['text'], static::get_allowed_html() );
			echo '</p></div>';
		}

		/**
		 * Returns the classes and the HTML text of a notice.
		 *
		 * @param string $notice_id - Notice ID, one of the constants of this class.
		 * @param array  $values    - Values the notice text needs: 'license_url', 'account_url', 'pricing_url', 'site_url', 'activations_left', 'license_limit', 'site_count' and 'failed_count', depending on the notice.
		 *
		 * @return array $notice - 'classes' and 'text' (escaped HTML), or an empty array for an unknown notice ID.
		 *
		 * @since 2.5.0
		 */
		public static function get_notice_data( string $notice_id, array $values = array() ): array {
			switch ( $notice_id ) {
				case self::NO_LICENSE_KEY:
					return static::get_no_license_key_notice( $values );
				case self::PRODUCT_MISMATCH:
					return static::get_product_mismatch_notice( $values );
				case self::LICENSE_EXPIRED:
					return static::get_license_expired_notice( $values );
				case self::LICENSE_REVOKED:
					return static::get_license_revoked_notice( $values );
				case self::LICENSE_UNVERIFIED:
					return static::get_license_unverified_notice( $values );
				case self::LOCKED_NO_ACTIVATIONS:
					return static::get_locked_no_activations_notice( $values );
				case self::ACTIVATION_LIMIT_REACHED:
					return static::get_activation_limit_notice( $values );
				case self::INACTIVE_SITE:
					return static::get_inactive_site_notice( $values );
				case self::INVALID_KEY:
					return static::get_invalid_key_notice( $values );
				case self::SITE_REMOVED:
					return static::get_site_removed_notice( $values );
				case self::TOO_MANY_SITES:
					return static::get_too_many_sites_notice( $values );
				case self::FAILED_SITE_ACTIVATIONS:
					return static::get_failed_site_activations_notice( $values );
				case self::MISSING_SITE_ACTIVATIONS:
					return static::get_missing_site_activations_notice( $values );
				case self::ACTIVE_AGAIN:
					return static::get_active_again_notice( $values );
				default:
					return array();
			}
		}

		/**
		 * Returns the notice shown when a locked license became active again.
		 *
		 * @param array $values - Not used.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_active_again_notice( array $values ): array {
			unset( $values );

			$name = \esc_html( static::get_display_name() );

			return array(
				'classes' => 'notice-success',
				'text'    => static::get_titled_text(
					sprintf(
						/* translators: %s: plugin name */
						\esc_html__( 'License for %s is active', 'melapress-login-security' ),
						$name
					),
					array(
						sprintf(
							/* translators: %s: plugin name */
							\esc_html__( 'Your %s license is active again, and all features have been restored.', 'melapress-login-security' ),
							$name
						),
					)
				),
			);
		}

		/**
		 * Returns the message shown when the store could not confirm the product of the license key.
		 *
		 * @return string $message - Product mismatch message.
		 *
		 * @since 2.5.0
		 */
		public static function get_product_mismatch_message(): string {
			return \__( 'The store could not confirm the product for this license key. If you recently changed your plan, check your license key in your Melapress account, then use Sync License. If the problem continues, contact support.', 'melapress-login-security' );
		}

		/**
		 * Returns the HTML tags and attributes the notice texts may contain.
		 *
		 * @return array $allowed_html - Allowed tags and attributes, in the wp_kses() format.
		 *
		 * @since 2.5.0
		 */
		protected static function get_allowed_html(): array {
			return array(
				'a'      => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
				'strong' => array(),
				'br'     => array(),
			);
		}

		/**
		 * Returns the plugin name used in the notices.
		 *
		 * @return string $name - Plugin name.
		 *
		 * @since 2.5.0
		 */
		protected static function get_display_name(): string {
			return Licensing_Config::PLUGIN_NAME;
		}

		/**
		 * Returns an escaped link.
		 *
		 * @param string $url           - Link URL.
		 * @param string $text          - Link text.
		 * @param bool   $opens_new_tab - Whether the link opens in a new tab.
		 *
		 * @return string $link - Escaped link HTML.
		 *
		 * @since 2.5.0
		 */
		public static function get_link( string $url, string $text, bool $opens_new_tab = false ): string {
			$target = $opens_new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';

			return '<a href="' . \esc_url( $url ) . '"' . $target . '>' . \esc_html( $text ) . '</a>';
		}

		/**
		 * Returns the notice shown when no license key is stored.
		 *
		 * @param array $values - 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_no_license_key_notice( array $values ): array {
			return array(
				'classes' => 'notice-info',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: license page link */
					\esc_html__( '%1$s — please %2$s to receive updates and support.', 'melapress-login-security' ),
					\esc_html( static::get_display_name() ),
					static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'activate your license', 'melapress-login-security' ) )
				),
			);
		}

		/**
		 * Returns the notice shown when the store could not confirm the product of the license key.
		 *
		 * @param array $values - 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_product_mismatch_notice( array $values ): array {
			return array(
				'classes' => 'notice-warning',
				'text'    => \esc_html( static::get_product_mismatch_message() ) . ' ' . static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'Visit the license page', 'melapress-login-security' ) ),
			);
		}

		/**
		 * Returns the "Need assistance?" line with the support email link.
		 *
		 * @return string $line - Escaped HTML.
		 *
		 * @since 2.5.0
		 */
		public static function get_support_line(): string {
			$email = str_replace( 'mailto:', '', Licensing_Config::SUPPORT_URL );

			return sprintf(
				/* translators: %s: support email link */
				\esc_html__( 'Need assistance? Contact us at %s.', 'melapress-login-security' ),
				static::get_link( Licensing_Config::SUPPORT_URL, $email )
			);
		}

		/**
		 * Returns a notice text made of a bold title and paragraphs.
		 *
		 * @param string   $title      - Escaped title.
		 * @param string[] $paragraphs - Escaped HTML paragraphs.
		 *
		 * @return string $text - Escaped HTML.
		 *
		 * @since 2.5.0
		 */
		protected static function get_titled_text( string $title, array $paragraphs ): string {
			return '<strong>' . $title . '</strong><br>' . implode( '<br>', $paragraphs );
		}

		/**
		 * Returns the message shown on the license page when an activation failed for a reason the user can fix.
		 *
		 * @param string $error_code - Error code of the failed activation.
		 * @param array  $values     - Error details: 'site_count' and 'activations_available' for a network with too few free activations.
		 *
		 * @return string $html - Escaped HTML, or an empty string when the error has no own message.
		 *
		 * @since 2.5.0
		 */
		public static function get_activation_error_html( string $error_code, array $values = array() ): string {
			if ( 'no_activations_left' === $error_code || 'insufficient_slots' === $error_code ) {
				return static::get_no_activations_error_html( $values );
			}

			if ( 'store_unreachable' === $error_code || 'store_invalid_response' === $error_code ) {
				return static::get_store_unreachable_error_html();
			}

			return '';
		}

		/**
		 * Returns the message shown when the license key has no activations left for this site or network.
		 *
		 * A network with some free activations, but fewer than its sites, is told how many are free.
		 *
		 * @param array $values - 'site_count' and 'activations_available' for a network with too few free activations.
		 *
		 * @return string $html - Escaped HTML.
		 *
		 * @since 2.5.0
		 */
		protected static function get_no_activations_error_html( array $values = array() ): string {
			$upgrade_link          = static::get_link( Licensing_Config::MY_ACCOUNT_URL, \__( 'upgrade your license', 'melapress-login-security' ), true );
			$activations_available = (int) ( $values['activations_available'] ?? 0 );

			if ( 0 < $activations_available ) {
				$first_line = sprintf(
					/* translators: 1: number of sites of the network, 2: number of free license activations, 3: upgrade license link */
					\esc_html__( 'Your license key doesn\'t have enough activations for all %1$d sites of this network (%2$d available). To activate it on this network, %3$s.', 'melapress-login-security' ),
					(int) ( $values['site_count'] ?? 0 ),
					$activations_available,
					$upgrade_link
				);
			} else {
				$first_line = sprintf(
					/* translators: %s: upgrade license link */
					\esc_html__( 'Your license key has no activations remaining. To activate it on this website, %s.', 'melapress-login-security' ),
					$upgrade_link
				);
			}

			return static::get_titled_text(
				sprintf(
					/* translators: %s: plugin name */
					\esc_html__( 'No license activations available for %s', 'melapress-login-security' ),
					\esc_html( static::get_display_name() )
				),
				array(
					$first_line,
					\esc_html__( 'Once upgraded, return to this page and activate your license key again.', 'melapress-login-security' ),
					static::get_support_line(),
				)
			);
		}

		/**
		 * Returns the message shown when the license server could not be reached during activation.
		 *
		 * @return string $html - Escaped HTML.
		 *
		 * @since 2.5.0
		 */
		protected static function get_store_unreachable_error_html(): string {
			return static::get_titled_text(
				sprintf(
					/* translators: %s: plugin name */
					\esc_html__( 'License server for %s unreachable', 'melapress-login-security' ),
					\esc_html( static::get_display_name() )
				),
				array(
					\esc_html__( 'We couldn\'t contact the licensing server to activate your license key. Please ensure your website can connect to store.melapress.com.', 'melapress-login-security' ),
					static::get_support_line(),
				)
			);
		}

		/**
		 * Returns the notice shown when the license has expired and the plugin is locked.
		 *
		 * @param array $values - 'account_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_license_expired_notice( array $values ): array {
			return array(
				'classes' => 'notice-error',
				'text'    => static::get_titled_text(
					sprintf(
						/* translators: %s: plugin name */
						\esc_html__( 'Your %s license has expired', 'melapress-login-security' ),
						\esc_html( static::get_display_name() )
					),
					array(
						\esc_html__( 'Your license has expired, so the plugin has entered locked status. All features will continue working, but their settings cannot be changed, and you will no longer receive plugin security and maintenance updates.', 'melapress-login-security' ),
						sprintf(
							/* translators: %s: renew link */
							\esc_html__( '%s to retain Premium features, resume receiving maintenance and security updates, and get support.', 'melapress-login-security' ),
							static::get_link( (string) ( $values['account_url'] ?? '' ), \__( 'Renew your license key', 'melapress-login-security' ), true )
						),
						static::get_support_line(),
					)
				),
			);
		}

		/**
		 * Returns the notice shown when the license was refunded, revoked or disabled, and the plugin is locked.
		 *
		 * @param array $values - Not used.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_license_revoked_notice( array $values ): array {
			unset( $values );

			$name  = \esc_html( static::get_display_name() );
			$email = str_replace( 'mailto:', '', Licensing_Config::SUPPORT_URL );

			return array(
				'classes' => 'notice-error',
				'text'    => static::get_titled_text(
					sprintf(
						/* translators: %s: plugin name */
						\esc_html__( 'License for %s is no longer valid', 'melapress-login-security' ),
						$name
					),
					array(
						sprintf(
							/* translators: %s: plugin name */
							\esc_html__( 'Your %s license is no longer valid, so the plugin has entered locked status. Your settings have been retained but cannot be changed, and you will no longer receive plugin maintenance and security updates.', 'melapress-login-security' ),
							$name
						),
						\esc_html__( 'This may happen if your payment was refunded or your license key was revoked or disabled.', 'melapress-login-security' ),
						sprintf(
							/* translators: %s: support email link */
							\esc_html__( 'If you believe this is a mistake or need assistance, contact our support team at %s.', 'melapress-login-security' ),
							static::get_link( Licensing_Config::SUPPORT_URL, $email )
						),
					)
				),
			);
		}

		/**
		 * Returns the notice shown when the store couldn't confirm the license for the grace period, and the plugin is locked.
		 *
		 * @param array $values - Not used.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_license_unverified_notice( array $values ): array {
			unset( $values );

			$name = \esc_html( static::get_display_name() );

			return array(
				'classes' => 'notice-error',
				'text'    => static::get_titled_text(
					sprintf(
						/* translators: %s: plugin name */
						\esc_html__( 'Unable to verify the %s license', 'melapress-login-security' ),
						$name
					),
					array(
						sprintf(
							/* translators: %s: plugin name */
							\esc_html__( '%s has been unable to verify your license for the past 7 days, so the plugin has entered locked status. Your settings have been retained but cannot be changed, and you will no longer receive plugin maintenance and security updates.', 'melapress-login-security' ),
							$name
						),
						\esc_html__( 'Please ensure your website can connect to the Melapress licensing server at store.melapress.com to restore full functionality and resume receiving updates.', 'melapress-login-security' ),
						static::get_support_line(),
					)
				),
			);
		}

		/**
		 * Returns the notice shown when a license check found fewer activations than sites, and the plugin is locked.
		 *
		 * @param array $values - 'account_url' and 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_locked_no_activations_notice( array $values ): array {
			return array(
				'classes' => 'notice-error',
				'text'    => static::get_titled_text(
					sprintf(
						/* translators: %s: plugin name */
						\esc_html__( 'No license activations available for %s', 'melapress-login-security' ),
						\esc_html( static::get_display_name() )
					),
					array(
						\esc_html__( 'Your license key has no activations remaining, so the plugin has entered locked status. Your settings have been retained but cannot be changed, and you will no longer receive plugin maintenance and security updates.', 'melapress-login-security' ),
						// The key is already stored, so the license page shows Sync License rather than an activation form.
						sprintf(
							/* translators: 1: upgrade link, 2: license page link */
							\esc_html__( 'To activate the plugin on this website, %1$s. Once upgraded, go to the %2$s and click Sync License.', 'melapress-login-security' ),
							static::get_link( (string) ( $values['account_url'] ?? '' ), \__( 'upgrade your license', 'melapress-login-security' ), true ),
							static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'license page', 'melapress-login-security' ) )
						),
						static::get_support_line(),
					)
				),
			);
		}

		/**
		 * Returns the notice shown when the license has no activations left.
		 *
		 * @param array $values - 'pricing_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_activation_limit_notice( array $values ): array {
			return array(
				'classes' => 'notice-warning',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: pricing page link */
					\esc_html__( 'Your %1$s license has reached its activation limit. Please %2$s or deactivate it on another site.', 'melapress-login-security' ),
					\esc_html( static::get_display_name() ),
					static::get_link( (string) ( $values['pricing_url'] ?? '' ), \__( 'upgrade your license', 'melapress-login-security' ), true )
				),
			);
		}

		/**
		 * Returns the notice shown when the license is not active for this site.
		 *
		 * @param array $values - 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_inactive_site_notice( array $values ): array {
			return array(
				'classes' => 'notice-warning',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: license page link */
					\esc_html__( 'Your %1$s license is not active for this site. Please %2$s to reactivate it.', 'melapress-login-security' ),
					\esc_html( static::get_display_name() ),
					static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'visit the license page', 'melapress-login-security' ) )
				),
			);
		}

		/**
		 * Returns the notice shown when the license key is invalid, disabled or revoked.
		 *
		 * @param array $values - 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_invalid_key_notice( array $values ): array {
			return array(
				'classes' => 'notice-warning',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: license page link */
					\esc_html__( 'Your %1$s license is invalid. Please %2$s or contact support.', 'melapress-login-security' ),
					\esc_html( static::get_display_name() ),
					static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'check your license key', 'melapress-login-security' ) )
				),
			);
		}

		/**
		 * Returns the notice shown when a deleted site of the network freed its activation.
		 *
		 * @param array $values - 'site_url' and 'activations_left'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_site_removed_notice( array $values ): array {
			$activations_left = (int) ( $values['activations_left'] ?? 0 );

			return array(
				'classes' => 'notice-success',
				'text'    => sprintf(
					/* translators: 1: site URL, 2: plugin name, 3: free license activations */
					\esc_html( \_n( 'The site %1$s was deleted, so its %2$s license activation was freed. Your license now has %3$d free activation.', 'The site %1$s was deleted, so its %2$s license activation was freed. Your license now has %3$d free activations.', $activations_left, 'melapress-login-security' ) ),
					\esc_html( (string) ( $values['site_url'] ?? '' ) ),
					\esc_html( static::get_display_name() ),
					$activations_left
				),
			);
		}

		/**
		 * Returns the notice shown when the network has more sites than the license covers.
		 *
		 * @param array $values - 'license_limit', 'site_count', 'pricing_url' and 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_too_many_sites_notice( array $values ): array {
			$license_limit = (int) ( $values['license_limit'] ?? 0 );

			return array(
				'classes' => 'notice-warning',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: sites the license covers, 3: sites of the network, 4: upgrade link, 5: license page link */
					\esc_html( \_n( 'Your %1$s license covers %2$d site, but this network has %3$d. Some sites are not licensed. Please %4$s, then go to %5$s and click Sync License.', 'Your %1$s license covers %2$d sites, but this network has %3$d. Some sites are not licensed. Please %4$s, then go to %5$s and click Sync License.', $license_limit, 'melapress-login-security' ) ),
					\esc_html( static::get_display_name() ),
					$license_limit,
					(int) ( $values['site_count'] ?? 0 ),
					static::get_link( (string) ( $values['pricing_url'] ?? '' ), \__( 'upgrade your license', 'melapress-login-security' ), true ),
					static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'Manage License', 'melapress-login-security' ) )
				),
			);
		}

		/**
		 * Returns the notice shown when some sites of the network couldn't be activated, while free activations are left.
		 *
		 * @param array $values - 'failed_count' and 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_failed_site_activations_notice( array $values ): array {
			$failed_count = (int) ( $values['failed_count'] ?? 0 );

			$text = sprintf(
				/* translators: 1: number of sites that failed to activate, 2: plugin name, 3: license page link */
				\esc_html( \_n( '%1$d site of this network couldn\'t be activated with your %2$s license. To fix it, go to %3$s and click Sync License.', '%1$d sites of this network couldn\'t be activated with your %2$s license. To fix it, go to %3$s and click Sync License.', $failed_count, 'melapress-login-security' ) ),
				$failed_count,
				\esc_html( static::get_display_name() ),
				static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'Manage License', 'melapress-login-security' ) )
			);

			return array(
				'classes' => 'notice-warning',
				'text'    => $text . ' ' . static::get_support_line(),
			);
		}

		/**
		 * Returns the notice shown when some sites of the network have no activation and no free activations are left.
		 *
		 * @param array $values - 'pricing_url' and 'license_url'.
		 *
		 * @return array $notice - 'classes' and 'text'.
		 *
		 * @since 2.5.0
		 */
		protected static function get_missing_site_activations_notice( array $values ): array {
			return array(
				'classes' => 'notice-warning',
				'text'    => sprintf(
					/* translators: 1: plugin name, 2: upgrade link, 3: support link, 4: license page link */
					\esc_html__( 'Some sites of this network have no %1$s license activation, because your license has no remaining activations. Please %2$s, free a slot by deactivating another site, or %3$s. Then go to %4$s and click Sync License.', 'melapress-login-security' ),
					\esc_html( static::get_display_name() ),
					static::get_link( (string) ( $values['pricing_url'] ?? '' ), \__( 'upgrade your license', 'melapress-login-security' ), true ),
					static::get_link( Licensing_Config::SUPPORT_PAGE_URL, \__( 'contact our support team', 'melapress-login-security' ), true ),
					static::get_link( (string) ( $values['license_url'] ?? '' ), \__( 'Manage License', 'melapress-login-security' ) )
				),
			);
		}
	}
}
