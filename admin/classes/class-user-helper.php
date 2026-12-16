<?php
/**
 * Helper for user related admin UI actions (quick actions + bulk actions).
 *
 * @package MelapressLoginSecurity
 * @since 2.0.0
 */

declare(strict_types=1);

namespace MLS\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MLS\Helpers\OptionsHelper;

/**
 * Class User_Helper
 *
 * Static helper to add quick row actions and bulk actions to the Users admin.
 *
 * @since 2.0.0
 */
if ( ! class_exists( '\MLS\Admin\User_Helper' ) ) {
	/**
	 * User Helper Class.
	 *
	 * @since 2.0.0
	 */
	class User_Helper {

		const USER_LOCKED_REASON     = 'mls_locked_reason';
		const USER_LOCKED_META       = 'mls_locked';
		const USER_LOCKED_SINCE_META = 'mls_locked_since';

		/**
		 * Valid reasons for locking a user.
		 *
		 * @var array
		 *
		 * @since 2.0.0
		 */
		private static $user_locked_reasons = array( 'manual' );

		/**
		 * Initialise hooks for this helper.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function init() {
			\add_filter( 'user_row_actions', array( __CLASS__, 'add_quick_user_action' ), 10, 2 );
			\add_filter( 'bulk_actions-users', array( __CLASS__, 'register_bulk_actions' ) );
			\add_filter( 'handle_bulk_actions-users', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
			\add_action( 'admin_notices', array( __CLASS__, 'display_admin_notices' ) );

			\add_action( 'mls_user_locked_due_to_inactivity_unlocked', array( __CLASS__, 'unlock_user' ) );

			// The gate that makes a lock mean anything. Without it the lock state
			// is recorded and then ignored at login.
			\add_filter( 'authenticate', array( __CLASS__, 'check_user_is_locked' ), 999999, 3 );
		}

		/**
		 * Check if correct user name is used.
		 *
		 * @param \WP_User $user - User to check.
		 * @param string   $username - Username.
		 * @param string   $password - Password.
		 *
		 * @return \WP_User|\WP_Error
		 *
		 * @since 2.0.0
		 */
		public static function check_user_is_locked( $user, $username, $password ) {
			// When password validation fails, $user is a WP_Error with no roles.
			// Resolve the user from $username so locked accounts still see the lock message.
			if ( ! isset( $user->roles ) ) {
				if ( empty( $username ) ) {
					return $user;
				}

				$looked_up = \get_user_by( 'login', $username );
				if ( ! $looked_up ) {
					$looked_up = \get_user_by( 'email', $username );
				}

				if ( ! $looked_up ) {
					return $user;
				}

				if ( self::exemption_permits_login( $looked_up->ID ) ) {
					return $user;
				}

				$lock_error = self::get_lock_error( $looked_up->ID );
				if ( $lock_error ) {
					return $lock_error;
				}

				return $user;
			}

			if ( self::exemption_permits_login( $user->ID ) ) {
				return $user;
			}

			$lock_error = self::get_lock_error( $user->ID );
			if ( $lock_error ) {
				return $lock_error;
			}

			return $user;
		}

		/**
		 * Whether an exemption lets this account past the lock check.
		 *
		 * Exemption excuses an account from the *policies* — it is how an
		 * administrator says "do not apply password rules, inactivity or the
		 * failed-login throttle to this role". A lock an administrator applied by
		 * hand is not a policy outcome; it is a deliberate instruction about one
		 * account, and it used to be discarded along with everything else.
		 *
		 * The reported effect: exclude Subscriber, lock a subscriber by hand, and
		 * the account appears on the Locked Users screen as "Manually locked by
		 * ..." while still signing in normally. The screen and the login gate
		 * disagreed, which is worse than either answer on its own.
		 *
		 * Locking by hand now holds regardless of exemption. Policy-driven locks
		 * are unchanged: an exempt account is still not locked out by failed
		 * logins or inactivity.
		 *
		 * @param int $user_id - Account being authenticated.
		 *
		 * @return bool True when the lock check should be skipped entirely.
		 *
		 * @since 2.4.2
		 */
		private static function exemption_permits_login( $user_id ): bool {
			if ( ! \MLS_Core::is_user_exempted( $user_id ) ) {
				return false;
			}

			// Exempt, but held by hand: the instruction outlives the exemption.
			return ! self::is_user_locked( $user_id );
		}

		/**
		 * Return a WP_Error with the appropriate lock message, or null if not locked.
		 *
		 * @param int $user_id User ID.
		 *
		 * @return \WP_Error|null
		 *
		 * @since 2.4.0
		 */
		private static function get_lock_error( int $user_id ) {
			/*
			 * Request scope, not 'any'.
			 *
			 * This is only ever called from check_user_is_locked(), an
			 * `authenticate` filter, so its answer decides a login — and the
			 * predicate's own contract says of 'any': "Never use it to decide a
			 * login." Passing it here reinstated the account-wide lockout that the
			 * per-source throttle exists to avoid: any single source that burned
			 * the allowance locked the account for **everybody**, so an
			 * unauthenticated attacker could deny a known username access to its
			 * own account from anywhere, and the owner was refused even with the
			 * correct password.
			 *
			 * Only the failed-login branch is scope-dependent. A manual lock set by
			 * an administrator and an inactivity lock are both deliberate,
			 * account-level states and are still returned regardless of source.
			 *
			 * The Locked Users screen keeps using 'any', which is what it is for —
			 * an administrator has to be able to see and clear a lockout that a
			 * different source caused.
			 */
			$lock_type = OptionsHelper::is_user_locked_by_any_mechanism( $user_id );
			if ( ! $lock_type ) {
				return null;
			}

			switch ( $lock_type ) {
				case 'failed_logins':
					/*
					 * Two different states share this lock type, and they need
					 * different wording.
					 *
					 * The per-source throttle is scoped to a device or network and
					 * lifts by itself, which is what the default message says. A
					 * lock carried over from 2.3.x is account-level and does not
					 * lift, so that message would tell the user to wait or change
					 * network when what they actually need is the account unlocked.
					 *
					 * The error code stays the same either way: the security
					 * prompt and the plugin's own refusal handling key off it.
					 */
					$template  = \MLS\Failed_Logins::has_legacy_account_lock( $user_id )
						? 'account_locked_failed_logins_message'
						: 'user_exceeded_failed_logins_count_message';
					$error_key = MLS_PREFIX . '_login_attempts_exceeded';
					break;
				case 'inactivity':
					$template  = 'inactive_user_account_locked_message';
					$error_key = 'inactive_user';
					break;
				default: // manual.
					$template  = 'user_locked_failure_message';
					$error_key = 'ppm_login_error';
					break;
			}

			$error_content = \MLS\EmailAndMessageStrings::replace_email_strings(
				\MLS\EmailAndMessageStrings::get_email_template_setting( $template ),
				$user_id
			);

			do_action( 'mls_user_login_blocked_due_to_locked_status', $user_id );

			return new \WP_Error( $error_key, $error_content );
		}

		/**
		 * Add quick Lock/Unlock action to the user row actions.
		 *
		 * @param array    $actions Current actions.
		 * @param \WP_User $user    User object.
		 *
		 * @return array Modified actions.
		 *
		 * @since 2.0.0
		 */
		public static function add_quick_user_action( $actions, $user ) {
			if ( ! isset( $user->ID ) ) {
				return $actions;
			}

			if ( ! \current_user_can( 'edit_user', $user->ID ) ) {
				return $actions;
			}

			// Locking and unlocking here is not available while the license is locked; the Locked Users screen still unlocks.
			if ( \MLS\Licensing\Licensing_Factory::is_read_only() ) {
				return $actions;
			}

			$is_inactive = (bool) OptionsHelper::is_user_locked_by_any_mechanism( $user->ID, 'any' );

			// You can not lock your own account.
			if ( ! $is_inactive && ! self::can_lock_user( (int) $user->ID ) ) {
				return $actions;
			}

			$action = $is_inactive ? 'unlock' : 'lock';
			$label       = $is_inactive ? \esc_html__( 'Unlock', 'melapress-login-security' ) : \esc_html__( 'Lock', 'melapress-login-security' );

			$url = \wp_nonce_url(
				\add_query_arg(
					array(
						'action'  => 'mls_' . $action . '_user',
						'user_id' => $user->ID,
					),
					\admin_url( 'users.php' )
				),
				'mls_' . $action . '_user_' . $user->ID
			);

			$actions[ 'mls_' . $action ] = '<a href="' . \esc_url( $url ) . '">' . \esc_html( $label ) . '</a>';

			return $actions;
		}

		/**
		 * Register bulk actions for users list.
		 *
		 * @param array $bulk_actions Existing bulk actions.
		 *
		 * @return array Modified bulk actions.
		 *
		 * @since 2.0.0
		 */
		public static function register_bulk_actions( $bulk_actions ) {
			if ( \MLS\Licensing\Licensing_Factory::is_read_only() ) {
				return $bulk_actions;
			}

			$bulk_actions['mls_lock_users']   = \esc_html__( 'Lock Users', 'melapress-login-security' );
			$bulk_actions['mls_unlock_users'] = \esc_html__( 'Unlock Users', 'melapress-login-security' );
			return $bulk_actions;
		}

		/**
		 * Handle bulk actions submitted from the users list screen.
		 *
		 * @param string $redirect_to URL to redirect to after processing.
		 * @param string $doaction    The action being taken.
		 * @param array  $user_ids    Array of user IDs selected.
		 *
		 * @return string Redirect URL.
		 *
		 * @since 2.0.0
		 */
		public static function handle_bulk_actions( $redirect_to, $doaction, $user_ids ) {
			// Only handle our custom actions.
			if ( ! in_array( $doaction, array( 'mls_lock_users', 'mls_unlock_users' ), true ) ) {
				return $redirect_to;
			}

			if ( empty( $user_ids ) || ! is_array( $user_ids ) ) {
				return $redirect_to;
			}

			if ( \MLS\Licensing\Licensing_Factory::is_read_only() ) {
				return $redirect_to;
			}

			$processed = 0;

			if ( 'mls_lock_users' === $doaction ) {
				$inactive_users = OptionsHelper::get_inactive_users();

				foreach ( $user_ids as $user_id ) {
					$user_id = (int) $user_id;

					if ( \get_current_user_id() === $user_id ) {
						$redirect_to = add_query_arg( 'mls_lock_self_skipped', 1, $redirect_to );
						continue;
					}

					if ( ! self::can_lock_user( $user_id ) ) {
						continue;
					}

					// Set user as inactive (adds usermeta flag).
					self::lock_user( $user_id );
					self::set_user_locked_reason(
						$user_id,
						array(
							'reason'  => 'manual',
							'user_id' => get_current_user_id(),
						)
					);

					// Add to global inactive users array for admin UI display.
					if ( ! in_array( $user_id, $inactive_users, true ) ) {
						$inactive_users[] = $user_id;
					}

					++$processed;
				}

				// Update the site option with all locked users.
				OptionsHelper::set_inactive_users_array( $inactive_users );

				$redirect_to = add_query_arg( 'mls_locked', $processed, $redirect_to );
			}

			if ( 'mls_unlock_users' === $doaction ) {

				foreach ( $user_ids as $user_id ) {
					$user_id = (int) $user_id;

					if ( ! \current_user_can( 'edit_user', $user_id ) ) {
						continue;
					}

					// R1 — Single unlock: fully clear ALL lock types.
					OptionsHelper::fully_unlock_user( $user_id );

					++$processed;
				}

				$redirect_to = add_query_arg( 'mls_unlocked', $processed, $redirect_to );
			}

			return $redirect_to;
		}

		/**
		 * Lock a user and end the sessions they already have, on every device.
		 *
		 * The lock is checked when a user logs in, so without ending the sessions a
		 * browser that is already logged in would keep working until its session
		 * expires.
		 *
		 * @param int $user_id - The user ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function lock_user( $user_id ) {
			\update_user_meta( $user_id, self::USER_LOCKED_META, true );
			\update_user_meta( $user_id, self::USER_LOCKED_SINCE_META, time() );

			\WP_Session_Tokens::get_instance( (int) $user_id )->destroy_all();
		}

		/**
		 * Checks if the current user may lock the given user: they can edit them, and it is not their own account.
		 *
		 * Locking ends the user's sessions, so locking your own account would log you
		 * out and lock you out of the site straight away.
		 *
		 * @param int $user_id - The user to lock.
		 *
		 * @return bool $can_lock - True if the current user may lock that user.
		 *
		 * @since 2.4.4
		 */
		public static function can_lock_user( int $user_id ): bool {
			if ( \get_current_user_id() === $user_id ) {
				return false;
			}

			return \current_user_can( 'edit_user', $user_id );
		}

		/**
		 * Unlock a user.
		 *
		 * @param int $user_id The user ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function unlock_user( $user_id ) {
			\delete_user_meta( $user_id, self::USER_LOCKED_META );
			\delete_user_meta( $user_id, self::USER_LOCKED_SINCE_META );
		}

		/**
		 * Every account an administrator has locked by hand.
		 *
		 * The Locked Users screen used to learn about these only indirectly: the
		 * lock actions also push the account into the inactive-users list, and
		 * the screen read that. Anything that locked an account without touching
		 * that list left it off the screen entirely, and the list belongs to the
		 * inactivity feature, which rewrites it. A lock applied by hand is its
		 * own state and is now read as such.
		 *
		 * @return int[] User IDs.
		 *
		 * @since 2.4.1
		 */
		public static function get_all_manually_locked_users() {
			global $wpdb;

			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prepare(
					"SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value NOT IN ( '', '0' )",
					self::USER_LOCKED_META
				)
			);

			return array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		}

		/**
		 * Check if a user is locked.
		 *
		 * @param int $user_id The user ID.
		 *
		 * @return bool True if locked, false otherwise.
		 *
		 * @since 2.0.0
		 */
		public static function is_user_locked( $user_id ) {
			return (bool) \get_user_meta( $user_id, self::USER_LOCKED_META, true );
		}

		/**
		 * Get the valid reasons for locking a user.
		 *
		 * @return array
		 *
		 * @since 2.0.0
		 */
		public static function get_user_locked_reasons() {
			self::$user_locked_reasons = array(
				// Read on its own and after "Locked — ", so it has to say how the
				// lock came about, not merely repeat that there is one.
				'manual'        => __( 'manually locked', 'melapress-login-security' ),
				'failed_logins' => __( 'failed login attempts', 'melapress-login-security' ),
			);

			if ( class_exists( '\MLS\InactiveUsers' ) ) {
				self::$user_locked_reasons['inactivity'] = __( 'inactivity', 'melapress-login-security' );
			}

			return self::$user_locked_reasons;
		}

		/**
		 * Get the label for the reason a user was locked.
		 *
		 * @param int $user The user ID.
		 *
		 * @return string|false The label for the reason, or false if the user is not locked.
		 *
		 * @since 2.0.0
		 */
		public static function get_user_locked_reason_label( $user ) {
			$reasons  = self::get_user_locked_reasons();
			$detected = OptionsHelper::is_user_locked_by_any_mechanism( (int) $user, 'any' );

			if ( false === $detected ) {
				return false;
			}

			// Check stored reason metadata (only set for manual locks).
			$reason_data = (array) self::get_user_locked_reason( (int) $user );
			$reason_data = reset( $reason_data );

			if ( is_array( $reason_data ) && isset( $reason_data['reason'], $reasons[ $reason_data['reason'] ] ) ) {
				if ( isset( $reason_data['user_id'] ) ) {
					$locked_by_user = get_user_by( 'id', (int) $reason_data['user_id'] );
					if ( $locked_by_user ) {
						return sprintf(
							/* translators: 1: Reason the account is locked. 2: Display name of the administrator who locked it. */
							__( '%1$s by %2$s', 'melapress-login-security' ),
							$reasons[ $reason_data['reason'] ],
							$locked_by_user->display_name
						);
					}
				}

				return $reasons[ $reason_data['reason'] ];
			}

			// No stored reason or unknown key — use the detected mechanism.
			return isset( $reasons[ $detected ] ) ? $reasons[ $detected ] : __( 'locked', 'melapress-login-security' );
		}

		/**
		 * Set the reason for locking a user.
		 *
		 * @param int   $user_id The user ID.
		 * @param array $reason  The reason for locking the user.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function set_user_locked_reason( $user_id, $reason ) {
			\update_user_meta( $user_id, self::USER_LOCKED_REASON, $reason );
		}

		/**
		 * Get the reason for locking a user.
		 *
		 * @param int $user_id The user ID.
		 *
		 * @return mixed The reason for locking the user.
		 *
		 * @since 2.0.0
		 */
		public static function get_user_locked_reason( $user_id ) {
			return \get_user_meta( $user_id, self::USER_LOCKED_REASON );
		}

		/**
		 * Remove the reason for locking a user.
		 *
		 * @param int $user_id The user ID.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function remove_user_locked_reason( $user_id ) {
			\delete_user_meta( $user_id, self::USER_LOCKED_REASON );
		}

		/**
		 * Prints the notice shown when someone tries to lock their own account.
		 *
		 * @return void
		 *
		 * @since 2.4.4
		 */
		public static function print_self_lock_notice() {
			echo '<div class="notice notice-error is-dismissible"><p>';
			\esc_html_e( 'You can\'t lock your own account.', 'melapress-login-security' );
			echo '</p></div>';
		}

		/**
		 * Display admin notices for lock/unlock actions.
		 *
		 * @return void
		 *
		 * @since 2.0.0
		 */
		public static function display_admin_notices() {
			// Check if we're on the users page or a user profile page.
			$screen = \get_current_screen();
			if ( ! $screen ) {
				return;
			}

			if ( in_array( $screen->id, array( 'users', 'user-edit', 'profile' ), true ) && isset( $_GET['mls_lock_self_skipped'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				self::print_self_lock_notice();
			}

			// Handle lock/unlock notices on user profile pages.
			if ( in_array( $screen->id, array( 'user-edit', 'profile' ), true ) ) {
				if ( isset( $_GET['mls_user_locked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					echo '<div class="notice notice-success is-dismissible"><p>';
					\esc_html_e( 'User has been locked.', 'melapress-login-security' );
					echo '</p></div>';
				}
				if ( isset( $_GET['mls_user_unlocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					echo '<div class="notice notice-success is-dismissible"><p>';
					\esc_html_e( 'User has been unlocked.', 'melapress-login-security' );
					echo '</p></div>';
				}
			}

			if ( 'users' !== $screen->id ) {
				return;
			}

			// Handle quick action redirects. Not available while the license is locked.
			if ( isset( $_GET['action'], $_GET['user_id'], $_GET['_wpnonce'] ) && ! \MLS\Licensing\Licensing_Factory::is_read_only() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$action  = \sanitize_text_field( \wp_unslash( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$user_id = (int) $_GET['user_id'];
				$nonce   = \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) );

				if ( 'mls_lock_user' === $action && \wp_verify_nonce( $nonce, 'mls_lock_user_' . $user_id ) ) {
					if ( \get_current_user_id() === $user_id ) {
						self::print_self_lock_notice();
					} elseif ( self::can_lock_user( $user_id ) ) {
						$inactive_users = OptionsHelper::get_inactive_users();

						self::lock_user( $user_id );
						self::set_user_locked_reason(
							$user_id,
							array(
								'reason'  => 'manual',
								'user_id' => get_current_user_id(),
							)
						);

						if ( ! in_array( $user_id, $inactive_users, true ) ) {
							$inactive_users[] = $user_id;
							OptionsHelper::set_inactive_users_array( $inactive_users );
						}

						echo '<div class="notice notice-success is-dismissible"><p>';
						esc_html_e( 'User has been locked.', 'melapress-login-security' );
						echo '</p></div>';
					}
				} elseif ( 'mls_unlock_user' === $action && \wp_verify_nonce( $nonce, 'mls_unlock_user_' . $user_id ) ) {
					if ( \current_user_can( 'edit_user', $user_id ) ) {
						// R1 — Single unlock: fully clear ALL lock types.
						OptionsHelper::fully_unlock_user( $user_id );

						echo '<div class="notice notice-success is-dismissible"><p>';
						\esc_html_e( 'User has been unlocked.', 'melapress-login-security' );
						echo '</p></div>';
					}
				}
			}

			// Display bulk action results.
			if ( isset( $_GET['mls_locked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$count = (int) $_GET['mls_locked'];
				echo '<div class="notice notice-success is-dismissible"><p>';
				/* translators: %d: Number of users locked */
				echo \esc_html( sprintf( \_n( '%d user has been locked.', '%d users have been locked.', $count, 'melapress-login-security' ), $count ) );
				echo '</p></div>';
			}

			if ( isset( $_GET['mls_unlocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$count = (int) $_GET['mls_unlocked'];
				echo '<div class="notice notice-success is-dismissible"><p>';
				/* translators: %d: Number of users unlocked */
				echo \esc_html( sprintf( \_n( '%d user has been unlocked.', '%d users have been unlocked.', $count, 'melapress-login-security' ), $count ) );
				echo '</p></div>';
			}
		}
	}
}
