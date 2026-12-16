<?php
/**
 * Licensing Factory for Melapress Login Security plugin.
 *
 * Central entry point for licensing operations. Provider selection, key routing and
 * license checks come from the shared Core\Abstract_Licensing_Factory; this class adds
 * what is specific to this plugin: where the license options are stored, and Freemius
 * plan checks. The license page is License_Page.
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

use MLS\Licensing\Core\Abstract_Licensing_Factory;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\Licensing_Factory' ) ) {

	/**
	 * Licensing factory of Melapress Login Security.
	 *
	 * @since 2.0.0
	 */
	class Licensing_Factory extends Abstract_Licensing_Factory {

		/**
		 * Registers the license page, its menus and AJAX handlers.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_init() {
			License_Page::init();
		}

		/**
		 * Reads a stored license option, network-wide on multisite.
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
		protected static function get_stored_option( string $option_name, $default_value = false ) {
			$value = \get_site_option( $option_name, null );

			if ( ( null === $value || '' === $value ) && \is_multisite() ) {
				$value = \get_blog_option( \get_main_site_id(), $option_name, null );
			}

			if ( null === $value ) {
				return $default_value;
			}

			return $value;
		}

		/**
		 * Saves a stored license option, on multisite also for the main site, where versions before 2.5.0 read it.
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

			if ( \is_multisite() ) {
				\update_blog_option( \get_main_site_id(), $option_name, $value );
			}
		}

		/**
		 * Deletes a stored license option, on multisite also for the main site.
		 *
		 * @param string $option_name - Option name.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function delete_stored_option( string $option_name ) {
			\delete_site_option( $option_name );

			if ( \is_multisite() ) {
				\delete_blog_option( \get_main_site_id(), $option_name );
			}
		}

		/**
		 * Checks whether Freemius was used on this site, based on its cached license option.
		 *
		 * The Freemius options are stored per site. On multisite, a site without its own value
		 * uses the main site's value.
		 *
		 * @return bool $has_data - True when the Freemius license option exists.
		 *
		 * @since 2.5.0
		 */
		public static function has_freemius_license_data(): bool {
			$value = \get_option( Licensing_Config::FREEMIUS_PREMIUM_OPTION, null );

			if ( ( null === $value || '' === $value ) && \is_multisite() ) {
				$value = \get_blog_option( \get_main_site_id(), Licensing_Config::FREEMIUS_PREMIUM_OPTION, null );
			}

			return null !== $value;
		}

		/**
		 * Checks whether the active license allows premium modules: a paid license, or a trial.
		 *
		 * With Freemius, this is the SDK's paying or trial state, which excludes expired licenses that
		 * still have features enabled.
		 *
		 * @return bool $has_license - True when the license is paid or in a trial.
		 *
		 * @since 2.5.0
		 */
		public static function has_paid_or_trial_license(): bool {
			$provider = self::get_provider();

			if ( null === $provider ) {
				return false;
			}

			if ( Licensing_Config::FREEMIUS_PROVIDER_NAME === self::get_provider_name() ) {
				return Freemius_Provider::is_paying() || Freemius_Provider::is_trial();
			}

			return $provider::can_use_premium_code();
		}

		/**
		 * Returns the license page URL.
		 *
		 * @return string $url - License page URL.
		 *
		 * @since 2.4.0
		 * @since 2.5.0 - Returns the URL of License_Page::get_license_page_url().
		 */
		public static function get_license_page_url(): string {
			return License_Page::get_license_page_url();
		}
	}
}
