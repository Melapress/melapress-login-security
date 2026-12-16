<?php
/**
 * License notices of Melapress Login Security.
 *
 * The notice texts live in Core\Abstract_License_Notices.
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

use MLS\Licensing\Core\Abstract_License_Notices;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\MLS\Licensing\License_Notices' ) ) {

	/**
	 * License notices of Melapress Login Security.
	 *
	 * @since 2.5.0
	 */
	class License_Notices extends Abstract_License_Notices {
	}
}
