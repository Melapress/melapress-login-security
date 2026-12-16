<?php
/**
 * License page of Melapress Login Security.
 *
 * The page, menus and AJAX handlers live in Core\Abstract_License_Page. This class adds what is
 * specific to this plugin.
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

use MLS\Licensing\Core\Abstract_License_Page;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\License_Page' ) ) {

	/**
	 * License page of Melapress Login Security.
	 *
	 * @since 2.5.0
	 */
	class License_Page extends Abstract_License_Page {

		/**
		 * Returns the title of the license form menu, translated.
		 *
		 * @return string $title - Menu title.
		 *
		 * @since 2.5.0
		 */
		protected static function get_menu_title(): string {
			return \__( 'Login Security', 'melapress-login-security' );
		}

		/**
		 * Returns the key and expiry of the Freemius license, for the license page.
		 *
		 * @return array $details - 'license_key' and 'expires', empty when there is no Freemius license.
		 *
		 * @since 2.5.0
		 */
		protected static function get_freemius_license_details(): array {
			$freemius = Freemius_Provider::get_provider_instance();

			if ( ! $freemius || ! $freemius->is_registered() ) {
				return array();
			}

			$license = $freemius->_get_license();

			if ( ! is_object( $license ) ) {
				return array();
			}

			return array(
				'license_key' => (string) ( $license->secret_key ?? '' ),
				'expires'     => (string) ( $license->expiration ?? '' ),
			);
		}
	}
}
