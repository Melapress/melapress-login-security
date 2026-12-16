<?php
/**
 * EDD multisite licensing base class.
 *
 * Ported from WP Activity Log. Shared licensing code: keep it free of plugin-specific values,
 * which belong in Licensing_Config.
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

if ( ! class_exists( '\MLS\Licensing\Core\Abstract_EDD_Multisite_Licensing' ) ) {

	/**
	 * Activates and deactivates an EDD license for every site of a multisite network.
	 *
	 * Each site of the network uses one activation of the license. The network administrator
	 * manages the license in the network admin, and the sites are activated in batches. The
	 * plugin's EDD_Multisite_Licensing extends this class.
	 *
	 * @since 2.5.0
	 */
	abstract class Abstract_EDD_Multisite_Licensing {

		/**
		 * Site option storing the activation entry of each network site, keyed by site URL.
		 *
		 * It may not contain every site of the network: a site only gets an entry once the plugin has tried to
		 * activate it, so sites created while the license had no free activation have none. It may also
		 * still hold deleted sites, until Sync frees their activation and removes them.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const NETWORK_ACTIVATIONS_OPTION = Licensing_Config::NETWORK_SITES_OPTION;

		/**
		 * Every status a network activation entry can have.
		 *
		 * Active: the store activated the site.
		 * Failed: the activation attempt didn't succeed.
		 * Unknown: no entry was saved, so the site may be activated.
		 *
		 * @var string[]
		 *
		 * @since 2.5.0
		 */
		public const NETWORK_ACTIVATION_STATUSES = array(
			'active',
			'failed',
			'unknown',
		);

		/**
		 * Site option storing activations of deleted sites and replaced license keys that still have to be freed.
		 *
		 * Keyed by license key, each entry holds the EDD product ID and the site URLs still activated,
		 * with the ID of the batch that last tried each URL, the time each URL was queued, and the time
		 * the regular license check last retried the queue.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const PENDING_DEACTIVATIONS_OPTION = Licensing_Config::PENDING_DEACTIVATIONS_OPTION;

		/**
		 * Seconds after which a queued deactivation the store never freed is dropped, without contacting the store again.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const PENDING_DEACTIVATION_MAX_AGE = 30 * DAY_IN_SECONDS;

		/**
		 * Site option storing the ID of the license batch an administrator started last.
		 *
		 * Each site is tried once per batch, so a site the store keeps rejecting can't keep a batch running.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const BATCH_ID_OPTION = Licensing_Config::BATCH_ID_OPTION;

		/**
		 * Site transient storing the URLs of deleted sites whose activation was freed, until the network admin shows it.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const REMOVED_SITES_TRANSIENT = Licensing_Config::REMOVED_SITES_TRANSIENT;

		/**
		 * Error code returned when the stored key can't be confirmed before its network activation resumes.
		 *
		 * The license status the store confirmed during that check is kept, see self::edd()::activate_license().
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_CHECK_FAILED_ERROR = 'network_license_check_failed';

		/**
		 * WP-Cron hook that activates the license for a new site, with the site ID as argument.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const NEW_SITE_ACTIVATION_HOOK = Licensing_Config::NEW_SITE_ACTIVATION_HOOK;

		/**
		 * WP-Cron hook that frees the activation of a deleted site, with the site URL as argument.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const DELETED_SITE_DEACTIVATION_HOOK = Licensing_Config::DELETED_SITE_DEACTIVATION_HOOK;

		/**
		 * WP-Cron hook that retries freeing the queued activations of the current license key, scheduled by the regular license check.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const QUEUED_DEACTIVATIONS_HOOK = Licensing_Config::QUEUED_DEACTIVATIONS_HOOK;

		/**
		 * Site meta key storing when a new site's license activation was requested, until the activation has finished.
		 *
		 * Each site has its own meta row, so requests changing different sites at the same time can't overwrite each other.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const ACTIVATION_REQUESTED_META = Licensing_Config::ACTIVATION_REQUESTED_META;

		/**
		 * Maximum number of site requests to the store per batch request.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const BATCH_SIZE = 20;

		/**
		 * Seconds after which a batch request starts no new store request.
		 *
		 * A store request that has already started can take Abstract_EDD_Provider::REQUEST_TIMEOUT more, so a
		 * batch request stays below the usual 30 second PHP time limit.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const BATCH_TIME_LIMIT = 10;

		/**
		 * Seconds the uninstall routine spends freeing activations before it removes the license data anyway.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const UNINSTALL_TIME_LIMIT = 15;

		/**
		 * Main site option that holds the licensing lock, with the time it expires, while a licensing job is running.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_LOCK_OPTION = Licensing_Config::LICENSE_LOCK_OPTION;

		/**
		 * Seconds after which another request can take over a lock left by a request that stopped.
		 *
		 * A licensing job contacts the store a few times, and each request takes at most Abstract_EDD_Provider::REQUEST_TIMEOUT seconds.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_LOCK_TIMEOUT = 5 * MINUTE_IN_SECONDS;

		/**
		 * Seconds a request creating or deleting a site waits for the licensing lock before leaving its job for later.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_LOCK_WAIT = 5;

		/**
		 * Error code of a license operation that couldn't start, because another licensing job holds the lock.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const LICENSE_BUSY_ERROR = 'license_busy';

		/**
		 * Error code of a batch request that isn't continued, because another browser tab or window started a new batch.
		 *
		 * @var string
		 *
		 * @since 2.5.0
		 */
		public const STALE_BATCH_ERROR = 'license_batch_stale';

		/**
		 * Whether this request continues the batch started by an earlier request.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $is_continuation = false;

		/**
		 * Whether this request started a new batch.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $is_new_batch = false;

		/**
		 * Time the batch work of this request started, from microtime().
		 *
		 * @var float
		 *
		 * @since 2.5.0
		 */
		private static $batch_started_at = 0.0;

		/**
		 * Site requests sent to the store by the batch work of this request.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		private static $batch_requests = 0;

		/**
		 * Maximum site requests the batch work of this request may send.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		private static $max_batch_requests = self::BATCH_SIZE;

		/**
		 * Seconds the batch work of this request may start store requests for.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		private static $batch_time_limit = self::BATCH_TIME_LIMIT;

		/**
		 * Progress of the batch work done by this request, or null when none was done.
		 *
		 * @var array|null
		 *
		 * @since 2.5.0
		 */
		private static $batch_progress = null;

		/**
		 * How many times this request has taken the licensing lock, because a job can run inside another job.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		private static $license_lock_depth = 0;

		/**
		 * Expiry time saved in the lock row by this request, so it only ever deletes its own lock.
		 *
		 * @var int
		 *
		 * @since 2.5.0
		 */
		private static $license_lock_expires_at = 0;

		/**
		 * Whether this request has registered the shutdown function that releases the licensing lock.
		 *
		 * @var bool
		 *
		 * @since 2.5.0
		 */
		private static $is_shutdown_release_registered = false;

		/**
		 * Returns the plugin's EDD provider class.
		 *
		 * @return string $provider - EDD provider class name.
		 *
		 * @since 2.5.0
		 */
		protected static function get_edd_provider(): string {
			return Licensing_Config::PROVIDERS[ Licensing_Config::EDD_PROVIDER_NAME ];
		}

		/**
		 * Returns the plugin's EDD provider class, for calls in this class.
		 *
		 * @return string $provider - EDD provider class name.
		 *
		 * @since 2.5.0
		 */
		private static function edd(): string {
			return static::get_edd_provider();
		}

		/**
		 * Runs after the activation entries of the network sites changed, for plugins that keep a copy elsewhere.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_network_sites_changed() {
		}

		/**
		 * Marks this request as the continuation of the batch started by an earlier request.
		 *
		 * Hardening change: the license page sends back the ID of the batch it started. If another browser tab or window
		 * started a new batch in between, the IDs differ and the request isn't continued, because it would work on the
		 * other tab's license state. Callers check this while holding the licensing lock.
		 *
		 * @param string $batch_id - Batch ID the license page got from the previous request.
		 *
		 * @return bool $is_continued - True when the batch is still the current one, false when the request is stale.
		 *
		 * @since 2.5.0
		 */
		public static function continue_batch( string $batch_id ): bool {
			$stored_batch_id = (string) self::get_site_option_from_database( self::BATCH_ID_OPTION );

			if ( '' === $batch_id || $batch_id !== $stored_batch_id ) {
				return false;
			}

			self::$is_continuation = true;

			return true;
		}

		/**
		 * Returns the message shown when a batch request is stale, because another browser tab or window changed the license.
		 *
		 * @return string $message - Translated message.
		 *
		 * @since 2.5.0
		 */
		public static function get_stale_batch_message(): string {
			return \__( 'The license was changed in another browser tab or window. Please reload this page and try again.', 'melapress-login-security' );
		}

		/**
		 * Returns the ID of the current batch, starting a new batch unless this request continues one.
		 *
		 * @return string $batch_id - Batch ID.
		 *
		 * @since 2.5.0
		 */
		private static function get_batch_id(): string {
			// The time limit also covers the store requests made before the sites are processed.
			if ( 0.0 === self::$batch_started_at ) {
				self::$batch_started_at = microtime( true );
			}

			$batch_id = (string) \get_site_option( self::BATCH_ID_OPTION, '' );

			if ( self::$is_continuation && '' !== $batch_id ) {
				return $batch_id;
			}

			$batch_id = \wp_generate_uuid4();

			\update_site_option( self::BATCH_ID_OPTION, $batch_id );

			// The rest of this request works on the batch it just started.
			self::$is_continuation = true;
			self::$is_new_batch    = true;

			return $batch_id;
		}

		/**
		 * Checks whether the batch work of this request may send another site request to the store.
		 *
		 * The first site request is always allowed, so every batch request makes progress.
		 *
		 * @return bool $has_room - True while the request is under its request and time limits.
		 *
		 * @since 2.5.0
		 */
		private static function has_batch_room(): bool {
			if ( 0 === self::$batch_requests ) {
				return true;
			}

			$elapsed = microtime( true ) - self::$batch_started_at;

			return self::$batch_requests < self::$max_batch_requests && $elapsed < self::$batch_time_limit;
		}

		/**
		 * Counts a site request sent to the store by the batch work of this request.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function count_batch_request() {
			++self::$batch_requests;
		}

		/**
		 * Stores the progress of the batch work done by this request.
		 *
		 * @param int  $total       - Number of sites of the network.
		 * @param int  $completed   - Number of sites the batch is done with.
		 * @param bool $is_complete - Whether the batch has no store request left to send.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function set_batch_progress( int $total, int $completed, bool $is_complete ) {
			self::$batch_progress = array(
				'total'       => $total,
				'completed'   => max( 0, min( $total, $completed ) ),
				'is_complete' => $is_complete,
				'batch_id'    => (string) \get_site_option( self::BATCH_ID_OPTION, '' ),
			);
		}

		/**
		 * Returns the progress of the batch work done by this request.
		 *
		 * @return array|null $progress - Progress with 'total', 'completed', 'is_complete' and 'batch_id', or null when no batch work was done.
		 *
		 * @since 2.5.0
		 */
		public static function get_batch_progress() {
			return self::$batch_progress;
		}

		/**
		 * Registers the hooks for sites being created and deleted.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function init() {
			/**
			 * We set the action wp_initialize_site with priority 20, because the on_site_created() function may need the
			 * new site's home URL. Which only exists after WordPress has set up the site in its own wp_initialize_site callback at priority 10.
			 */
			\add_action( 'wp_initialize_site', array( static::class, 'on_site_created' ), 20 );

			\add_action( 'wp_delete_site', array( static::class, 'on_site_deleted' ) );

			\add_action( self::NEW_SITE_ACTIVATION_HOOK, array( static::class, 'activate_new_site' ) );

			\add_action( self::DELETED_SITE_DEACTIVATION_HOOK, array( static::class, 'deactivate_deleted_site' ), 10, 2 );

			\add_action( self::QUEUED_DEACTIVATIONS_HOOK, array( static::class, 'free_queued_deactivations' ) );
		}

		/**
		 * Refreshes the network license and resolves its product before any activation changes.
		 *
		 * @param string $license_key - Stored EDD license key.
		 * @param int    $item_id     - Stored product ID, or 0 when unknown.
		 *
		 * @return array|false $license_data - Confirmed valid or inactive license, or false when changes must wait.
		 *
		 * @since 2.5.0
		 */
		private static function refresh_network_license( string $license_key, int $item_id ) {
			if ( 0 === $item_id ) {
				$license_data = self::resolve_license_data( $license_key );
			} else {
				$license_data = self::edd()::request_license_check_with_product_lookup( $license_key, $item_id, \network_home_url( '', Licensing_Helper::get_network_scheme() ), Abstract_EDD_Provider::REQUEST_TIMEOUT );
			}

			self::edd()::apply_license_check( $license_data );

			$usable_statuses = array_merge( array( 'valid' ), Abstract_EDD_Provider::INACTIVE_SITE_STATUSES );

			if ( \is_wp_error( $license_data ) || ! in_array( $license_data['license'] ?? '', $usable_statuses, true ) ) {
				return false;
			}

			return $license_data;
		}

		/**
		 * Reads a network option from the database, not from a copy cached earlier in this request.
		 *
		 * Other requests can change the license records at any time, so a change is always saved on their latest version.
		 *
		 * @param string $option - Network option name.
		 *
		 * @return mixed $value - Saved value, or an empty array when the option doesn't exist.
		 *
		 * @since 2.5.0
		 */
		private static function get_site_option_from_database( string $option ) {
			$network_id = \get_current_network_id();

			\wp_cache_delete( $network_id . ':' . $option, 'site-options' );

			\wp_cache_delete( $network_id . ':notoptions', 'site-options' );

			return \get_site_option( $option, array() );
		}

		/**
		 * Returns the activation entries of the network sites, read from the database.
		 *
		 * @return array $activations - Activation entries keyed by site URL.
		 *
		 * @since 2.5.0
		 */
		private static function get_activation_entries_from_database(): array {
			$activations = self::get_site_option_from_database( self::NETWORK_ACTIVATIONS_OPTION );

			return is_array( $activations ) ? $activations : array();
		}

		/**
		 * Saves the activation entry of one site on the latest saved entries, so entries saved by other requests are kept.
		 *
		 * @param string $site_url - Site URL.
		 * @param array  $entry    - Activation entry.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function save_activation_entry( string $site_url, array $entry ) {
			$activations = self::get_activation_entries_from_database();

			$activations[ $site_url ] = $entry;

			self::save_activation_entries( $activations );

			/**
			 * A site that got an activation is no longer waiting for the renewal date. A site the store refused because the
			 * last activation was taken meanwhile waits for it, with the current renewal date. So does a site the store
			 * didn't answer for, since it is still unlicensed, like a site whose license check failed.
			 */
			if ( 'active' === ( $entry['status'] ?? '' ) ) {
				self::remove_unlicensed_site( $site_url );
			} elseif ( 'no_activations_left' === ( $entry['error']['code'] ?? '' ) || Licensing_Helper::is_unanswered_activation( $entry ) ) {
				self::add_unlicensed_site( $site_url );
			}
		}

		/**
		 * Records a site left unlicensed, for example added while the license had no free activation, with the renewal
		 * date that locks the license if the site is still unlicensed then.
		 *
		 * The renewal date is the license expiry when the site was added. A lifetime license has none, so it never locks.
		 *
		 * @param string $site_url - Site URL.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function add_unlicensed_site( string $site_url ) {
			self::add_unlicensed_sites( array( $site_url ) );
		}

		/**
		 * Records sites added while the license had no free activation, with one write for all of them.
		 *
		 * Sync can record every site of a large network at once, so the list is read and saved only once.
		 *
		 * @param array $site_urls - Site URLs.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function add_unlicensed_sites( array $site_urls ) {
			$unlicensed_sites = self::get_unlicensed_sites();
			$renewal_at       = self::edd()::get_stored_expiry_timestamp();
			$is_changed       = false;

			foreach ( $site_urls as $site_url ) {
				// The first record keeps its renewal date, so adding the site again can't move it later.
				if ( isset( $unlicensed_sites[ $site_url ] ) ) {
					continue;
				}

				$unlicensed_sites[ $site_url ] = array(
					'added_at'   => time(),
					'renewal_at' => $renewal_at,
				);

				$is_changed = true;
			}

			if ( ! $is_changed ) {
				return;
			}

			\update_site_option( Licensing_Config::UNLICENSED_SITES_OPTION, $unlicensed_sites );
		}

		/**
		 * Removes the record of a site added without a free activation.
		 *
		 * @param string $site_url - Site URL.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function remove_unlicensed_site( string $site_url ) {
			self::remove_unlicensed_sites( array( $site_url ) );
		}

		/**
		 * Removes the records of sites added without a free activation, with one write for all of them.
		 *
		 * @param array $site_urls - Site URLs.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function remove_unlicensed_sites( array $site_urls ) {
			$unlicensed_sites = self::get_unlicensed_sites();
			$recorded_urls    = array_intersect( $site_urls, array_keys( $unlicensed_sites ) );

			if ( empty( $recorded_urls ) ) {
				return;
			}

			/**
			 * A lock that started at the renewal date changed no license option, so it may not be stored yet. It is stored
			 * before the records go, and checked again after, so a lock that ends here is recorded as "active again".
			 */
			self::edd()::update_locked_reason();

			foreach ( $recorded_urls as $site_url ) {
				unset( $unlicensed_sites[ $site_url ] );
			}

			if ( empty( $unlicensed_sites ) ) {
				\delete_site_option( Licensing_Config::UNLICENSED_SITES_OPTION );
			} else {
				\update_site_option( Licensing_Config::UNLICENSED_SITES_OPTION, $unlicensed_sites );
			}

			self::edd()::update_locked_reason();
		}

		/**
		 * Returns the sites left unlicensed, for example added while the license had no free activation.
		 *
		 * @return array $unlicensed_sites - 'added_at' and 'renewal_at' timestamps, keyed by site URL.
		 *
		 * @since 2.5.0
		 */
		public static function get_unlicensed_sites(): array {
			$unlicensed_sites = \get_site_option( Licensing_Config::UNLICENSED_SITES_OPTION, array() );

			if ( ! is_array( $unlicensed_sites ) ) {
				return array();
			}

			return $unlicensed_sites;
		}

		/**
		 * Checks whether a site added without a free activation is still unlicensed after its renewal date.
		 *
		 * It runs on every locked status check, so it reads only the 2 stored options and no list of sites. Deleted sites
		 * lose their record when their activation entry is removed.
		 *
		 * @return bool $is_past_renewal - True when such a site exists.
		 *
		 * @since 2.5.0
		 */
		public static function has_unlicensed_sites_past_renewal(): bool {
			$unlicensed_sites = self::get_unlicensed_sites();

			if ( empty( $unlicensed_sites ) ) {
				return false;
			}

			$activations = self::get_network_sites_activation_entries();

			foreach ( $unlicensed_sites as $site_url => $record ) {
				$renewal_at = (int) ( $record['renewal_at'] ?? 0 );

				if ( 0 === $renewal_at || time() < $renewal_at ) {
					continue;
				}

				if ( 'active' !== ( $activations[ $site_url ]['status'] ?? '' ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Removes the activation entry of one site from the latest saved entries, so entries saved by other requests are kept.
		 *
		 * @param string $site_url - Site URL.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function remove_activation_entry( string $site_url ) {
			// A site added without a free activation has no entry, only this record.
			self::remove_unlicensed_site( $site_url );

			$activations = self::get_activation_entries_from_database();

			// If the site has no entry, there is nothing to remove.
			if ( ! isset( $activations[ $site_url ] ) ) {
				return;
			}

			unset( $activations[ $site_url ] );

			self::save_activation_entries( $activations );
		}

		/**
		 * Saves the activation entries of the network sites.
		 *
		 * @param array $activations - Activation entries keyed by site URL.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function save_activation_entries( array $activations ) {
			\update_site_option( self::NETWORK_ACTIVATIONS_OPTION, $activations );

			static::on_network_sites_changed();
		}

		/**
		 * Returns the sites of this network whose license activation was requested and hasn't finished.
		 *
		 * @return array $pending_activations - Times the activations were requested, keyed by site ID.
		 *
		 * @since 2.5.0
		 */
		private static function get_pending_activations(): array {
			// If the network's database has no site meta table yet, no activation can be recorded as waiting.
			if ( ! \is_site_meta_supported() ) {
				return array();
			}

			// The query has no time in it, so WordPress can cache it until a site meta row changes.
			$blog_ids = \get_sites(
				array(
					'fields'     => 'ids',
					'number'     => 0,
					'network_id' => \get_current_network_id(),
					'meta_key'   => self::ACTIVATION_REQUESTED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the few sites waiting for an activation have this key.
				)
			);

			$pending_activations = array();

			foreach ( $blog_ids as $blog_id ) {
				$pending_activations[ (int) $blog_id ] = (int) \get_site_meta( (int) $blog_id, self::ACTIVATION_REQUESTED_META, true );
			}

			return $pending_activations;
		}

		/**
		 * Records that the license activation of a new site was requested, and deletes records left behind for over an hour.
		 *
		 * @param int $blog_id - ID of the new site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function add_pending_activation( int $blog_id ) {
			foreach ( self::get_pending_activations() as $pending_blog_id => $requested_at ) {
				// If an activation was requested over an hour ago, it never finished, and it no longer counts as waiting.
				if ( $requested_at < time() - HOUR_IN_SECONDS ) {
					\delete_site_meta( $pending_blog_id, self::ACTIVATION_REQUESTED_META );
				}
			}

			\update_site_meta( $blog_id, self::ACTIVATION_REQUESTED_META, time() );
		}

		/**
		 * Deletes the record of a site's requested license activation.
		 *
		 * @param int $blog_id - ID of the site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function remove_pending_activation( int $blog_id ) {
			\delete_site_meta( $blog_id, self::ACTIVATION_REQUESTED_META );
		}

		/**
		 * Clears this request's cached copies of the license options, so they are read again from the database.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function clear_cached_license_options() {
			$network_id = \get_current_network_id();
			$options    = array( self::NETWORK_ACTIVATIONS_OPTION, self::PENDING_DEACTIVATIONS_OPTION, Licensing_Config::LICENSE_KEY_OPTION, Licensing_Config::LICENSE_DATA_OPTION, Licensing_Config::LICENSE_STATUS_OPTION, Licensing_Config::PROVIDER_OPTION, Licensing_Config::LOCKED_REASON_OPTION, Licensing_Config::LICENSE_ACTIVE_AGAIN_OPTION, Licensing_Config::UNLICENSED_SITES_OPTION, 'notoptions' );

			foreach ( $options as $option ) {
				\wp_cache_delete( $network_id . ':' . $option, 'site-options' );
			}

			static::on_license_options_cache_cleared();
		}

		/**
		 * Runs after this request's cached copies of the license options were cleared, for plugins that keep a copy elsewhere.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		protected static function on_license_options_cache_cleared() {
		}

		/**
		 * Takes the licensing lock, so only one licensing job runs at a time on this network.
		 *
		 * The lock is a row in the main site's options table. The database only inserts it when the row doesn't exist yet,
		 * so two requests can never both take it. A lock left by a request that stopped is taken over once it has expired.
		 *
		 * @return bool $has_lock - True when this request holds the lock.
		 *
		 * @since 2.5.0
		 */
		private static function acquire_license_lock(): bool {
			global $wpdb;

			// If this request already holds the lock, a job running inside another job keeps using it.
			if ( 0 < self::$license_lock_depth ) {
				++self::$license_lock_depth;

				return true;
			}

			$table      = $wpdb->get_blog_prefix( \get_main_site_id() ) . 'options';
			$expires_at = time() + self::LICENSE_LOCK_TIMEOUT;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The lock must be one atomic insert; the table name is built by WordPress.
			$has_lock = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$table}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", self::LICENSE_LOCK_OPTION, (string) $expires_at ) );

			// If another request holds the lock, it is only taken over once it has expired.
			if ( ! $has_lock ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The takeover must be one atomic update; the table name is built by WordPress.
				$has_lock = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET option_value = %s WHERE option_name = %s AND CAST( option_value AS UNSIGNED ) < %d", (string) $expires_at, self::LICENSE_LOCK_OPTION, time() ) );
			}

			if ( ! $has_lock ) {
				return false;
			}

			self::$license_lock_depth      = 1;
			self::$license_lock_expires_at = $expires_at;

			// Other requests may have changed the license options before this request took the lock.
			self::clear_cached_license_options();

			return true;
		}

		/**
		 * Waits a few seconds for the licensing lock, for requests where a person is waiting for the page.
		 *
		 * @return bool $has_lock - True when this request holds the lock.
		 *
		 * @since 2.5.0
		 */
		private static function wait_for_license_lock(): bool {
			$deadline = microtime( true ) + self::LICENSE_LOCK_WAIT;

			while ( ! self::acquire_license_lock() ) {
				// If the waiting time is over, the caller leaves its job for later.
				if ( microtime( true ) >= $deadline ) {
					return false;
				}

				usleep( 250000 );
			}

			return true;
		}

		/**
		 * Releases the licensing lock once the outermost job of this request has finished.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function release_license_lock() {
			global $wpdb;

			// If a job inside another job finishes, the outer job still needs the lock.
			if ( 1 < self::$license_lock_depth ) {
				--self::$license_lock_depth;

				return;
			}

			// If this request doesn't hold the lock, there is nothing to release.
			if ( 1 !== self::$license_lock_depth ) {
				return;
			}

			self::$license_lock_depth = 0;

			// Deleted only while it still has this request's expiry, so a lock taken over by another request stays.
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The lock row is never cached.
				$wpdb->get_blog_prefix( \get_main_site_id() ) . 'options',
				array(
					'option_name'  => self::LICENSE_LOCK_OPTION,
					'option_value' => (string) self::$license_lock_expires_at,
				)
			);
		}

		/**
		 * Takes the licensing lock for a license operation started from the license page: activation, deactivation, sync or change.
		 *
		 * Hardening change: without the lock, a site job running at the same time could write an old key's results into the
		 * new or cleared license state. The lock covers one request; each request of a batch takes it again.
		 *
		 * @return bool $has_lock - True when this request holds the lock, false when another licensing job kept it.
		 *
		 * @since 2.5.0
		 */
		public static function lock_license_operation(): bool {
			if ( ! self::wait_for_license_lock() ) {
				return false;
			}

			self::register_shutdown_release();

			return true;
		}

		/**
		 * Takes the licensing lock without waiting, for background work that can run again on a later page load.
		 *
		 * @return bool $has_lock - True when this request holds the lock, false when another licensing job holds it.
		 *
		 * @since 2.5.0
		 */
		public static function try_lock_license_operation(): bool {
			if ( ! self::acquire_license_lock() ) {
				return false;
			}

			self::register_shutdown_release();

			return true;
		}

		/**
		 * Releases the licensing lock taken by lock_license_operation() or try_lock_license_operation().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function unlock_license_operation() {
			self::release_license_lock();
		}

		/**
		 * Returns the message shown when a license operation couldn't start because another licensing job holds the lock.
		 *
		 * @return string $message - Translated message.
		 *
		 * @since 2.5.0
		 */
		public static function get_license_busy_message(): string {
			return \__( 'Another licensing task is running on the network. Please try again in a minute.', 'melapress-login-security' );
		}

		/**
		 * Registers, once per request, the shutdown function that releases the licensing lock.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function register_shutdown_release() {
			if ( self::$is_shutdown_release_registered ) {
				return;
			}

			self::$is_shutdown_release_registered = true;

			register_shutdown_function( array( static::class, 'release_lock_on_shutdown' ) );
		}

		/**
		 * Releases the licensing lock when the request ends while still holding it.
		 *
		 * Hardening change: a request that stops with a fatal error would otherwise keep the lock until LICENSE_LOCK_TIMEOUT.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function release_lock_on_shutdown() {
			if ( 0 === self::$license_lock_depth ) {
				return;
			}

			// The outermost job has stopped, so the lock is released whatever the depth.
			self::$license_lock_depth = 1;

			self::release_license_lock();
		}

		/**
		 * Schedules a licensing job to run again a minute later, because another licensing job holds the lock.
		 *
		 * @param string $hook - WP-Cron hook.
		 * @param array  $args - Arguments of the hook.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function schedule_license_event_again( string $hook, array $args ) {
			\switch_to_blog( \get_main_site_id() );

			\wp_schedule_single_event( time() + MINUTE_IN_SECONDS, $hook, $args );

			\restore_current_blog();
		}

		/**
		 * Runs the license events still waiting in the current site's WP-Cron, oldest first, the way WP-Cron would.
		 *
		 * Events left when the batch time limit is reached stay scheduled for the next fallback, or for Sync.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function run_waiting_license_events() {
			$started_at  = microtime( true );
			$cron_events = \_get_cron_array();

			foreach ( is_array( $cron_events ) ? $cron_events : array() as $timestamp => $hooks ) {
				// If the event's run time hasn't come yet, it isn't waiting.
				if ( $timestamp > time() ) {
					continue;
				}

				foreach ( array( self::NEW_SITE_ACTIVATION_HOOK, self::DELETED_SITE_DEACTIVATION_HOOK ) as $license_hook ) {
					foreach ( $hooks[ $license_hook ] ?? array() as $event ) {
						// If the time limit is reached, no new event starts, so the request stays below the usual PHP time limit.
						if ( microtime( true ) - $started_at >= self::$batch_time_limit ) {
							return;
						}

						// Removed before it runs, as WP-Cron does, so it can't run twice.
						\wp_unschedule_event( $timestamp, $license_hook, $event['args'] );

						\do_action_ref_array( $license_hook, $event['args'] );
					}
				}
			}
		}

		/**
		 * Schedules a generic event on the main site, or runs it right away when WP-Cron isn't running.
		 *
		 * ! Used for scheduling licensing actions only on multisite installs.
		 *
		 * @param string $hook - WP-Cron hook.
		 * @param array  $args - Arguments of the hook.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function schedule_generic_action_or_run_it_now( string $hook, array $args ) {
			/**
			 * Switch to the main site, because WP-Cron events are saved in each site's own database tables, and the
			 * current site may be the one being deleted: a site administrator can delete their own site from
			 * Tools > Delete Site, and by the time this runs WordPress has already dropped that site's tables, so the
			 * event couldn't be saved there. The main site always exists, so the event can always be saved and run there.
			 */
			\switch_to_blog( \get_main_site_id() );

			// Events whose run time has passed, oldest first, keyed by that time.
			$due_events    = \wp_get_ready_cron_jobs();
			$oldest_due_at = empty( $due_events ) ? time() : (int) array_key_first( $due_events );

			$is_wp_cron_running = $oldest_due_at >= time() - HOUR_IN_SECONDS;

			// If WP-Cron runs, or another licensing job keeps the lock for a few seconds, the job is scheduled for later.
			if ( $is_wp_cron_running || ! self::wait_for_license_lock() ) {
				\wp_schedule_single_event( time(), $hook, $args );

				\restore_current_blog();

				return;
			}

			// An event still waiting an hour after its run time means nothing runs WP-Cron, so the store is contacted right away.
			try {
				// License events scheduled before WP-Cron stopped would never run, so they run first, in their original order.
				self::run_waiting_license_events();

				\do_action_ref_array( $hook, $args );
			} finally {
				self::release_license_lock();
			}

			\restore_current_blog();
		}

		/**
		 * Activates the license of a new site through WP-Cron, so creating the site doesn't wait for the store.
		 *
		 * @param \WP_Site $new_site - The new site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function on_site_created( $new_site ) {
			// The stored status is used, because a network over its limit must still license new sites once slots are free.
			if ( ! self::edd()::has_valid_license_status() ) {
				return;
			}

			// Recorded before the activation is scheduled or run, so the site counts as waiting until its result is saved.
			self::add_pending_activation( (int) $new_site->blog_id );

			self::schedule_generic_action_or_run_it_now( self::NEW_SITE_ACTIVATION_HOOK, array( (int) $new_site->blog_id ) );
		}

		/**
		 * Activates the license for a new site when activations are available.
		 *
		 * @param int $blog_id - ID of the new site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function activate_new_site( int $blog_id ) {
			// If another licensing job is running, this one runs a minute later, so two jobs never change the same records at once.
			if ( ! self::acquire_license_lock() ) {
				self::schedule_license_event_again( self::NEW_SITE_ACTIVATION_HOOK, array( $blog_id ) );

				return;
			}

			try {
				// The site may have been deleted before the scheduled activation ran.
				if ( null === \get_site( $blog_id ) ) {
					return;
				}

				$site_url = self::get_site_url( $blog_id );

				// If an earlier run of this job already activated the site, asking the store again could only replace that success with an error.
				if ( 'active' === ( self::get_network_sites_activation_entries()[ $site_url ]['status'] ?? '' ) ) {
					return;
				}

				if ( ! self::edd()::has_valid_license_status() ) {
					return;
				}

				$license_key = self::edd()::get_license_key();
				$item_id     = self::edd()::get_stored_item_id();

				if ( '' === $license_key || 0 === $item_id ) {
					return;
				}

				$license_data = self::refresh_network_license( $license_key, $item_id );

				// Without a store answer the site stays unlicensed too, so it is recorded with the last known renewal date.
				if ( false === $license_data ) {
					self::add_unlicensed_site( $site_url );

					return;
				}

				// No free activation: the site stays unlicensed until a sync finds one, and is recorded for the renewal date.
				if ( 1 > Licensing_Helper::get_available_activations( $license_data ) ) {
					self::add_unlicensed_site( $site_url );

					return;
				}

				// The check may have found that the key now belongs to another product.
				$item_id = (int) $license_data['item_id'];
				$result  = self::edd()::try_activate_license( $license_key, $item_id, $site_url, false );

				self::save_activation_entry( $site_url, Licensing_Helper::get_activation_entry_multisite( $result ) );

				self::edd()::check_license( $license_key );
			} finally {
				/**
				 * Removed only here, after any return above, because WP-Cron deletes the scheduled event before running it:
				 * while the store is being contacted, this record is the only sign that the site is still waiting.
				 */
				self::remove_pending_activation( $blog_id );

				self::release_license_lock();
			}
		}

		/**
		 * Adds a deleted site whose activation was freed to the transient, so the next Network Admin page shows its notice.
		 *
		 * @param string $site_url - URL of the deleted site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function add_deleted_site_to_transient( string $site_url ) {
			$deleted_sites = \get_site_transient( self::REMOVED_SITES_TRANSIENT );
			$deleted_sites = is_array( $deleted_sites ) ? $deleted_sites : array();

			$deleted_sites[] = $site_url;

			\set_site_transient( self::REMOVED_SITES_TRANSIENT, $deleted_sites, DAY_IN_SECONDS );
		}

		/**
		 * Removes the deleted sites from the transient and returns them, so each site's notice shows only once.
		 *
		 * @return string[] $deleted_sites - URLs of the deleted sites whose activation was freed, empty when there are none.
		 *
		 * @since 2.5.0
		 */
		public static function remove_deleted_sites_from_transient(): array {
			$deleted_sites = \get_site_transient( self::REMOVED_SITES_TRANSIENT );

			if ( ! is_array( $deleted_sites ) ) {
				return array();
			}

			\delete_site_transient( self::REMOVED_SITES_TRANSIENT );

			return $deleted_sites;
		}

		/**
		 * Queues the deactivation of a deleted site and frees it through WP-Cron, so deleting the site doesn't wait for the store.
		 *
		 * @param \WP_Site $old_site - The deleted site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function on_site_deleted( $old_site ) {
			/**
			 * The activation records change below, so the lock keeps licensing jobs from changing them at the same time.
			 * If another job keeps it for a few seconds, the records aren't changed here; see below.
			 */
			$has_lock = self::wait_for_license_lock();

			if ( ! $has_lock ) {
				self::clear_cached_license_options();
			}

			try {
				$license_key = self::edd()::get_license_key();
				$item_id     = self::edd()::get_stored_item_id();

				if ( '' === $license_key ) {
					return;
				}

				$activations = self::get_activation_entries_from_database();

				/**
				 * WordPress has already dropped the deleted site's tables when this hook runs, so its home URL can't be read.
				 * Find the URL it was activated under by its domain and path instead.
				 */
				$site_url = Licensing_Helper::find_activation_url_multisite( $activations, (string) $old_site->domain, (string) $old_site->path );

				if ( '' === $site_url ) {
					$site_url = \untrailingslashit( \esc_url_raw( Licensing_Helper::get_network_scheme() . '://' . $old_site->domain . $old_site->path ) );
				}

				/**
				 * Hardening change: if another licensing job still holds the lock, the records it is saving could overwrite a
				 * change made here, and the queued deactivation would be lost. So nothing is changed here; the deleted-site job
				 * queues the URL and removes its entry once it holds the lock. Until then the site's entry stays, so Sync also
				 * frees it if that job never runs.
				 */
				if ( ! $has_lock ) {
					self::schedule_license_event_again( self::DELETED_SITE_DEACTIVATION_HOOK, array( $site_url, false ) );

					return;
				}

				// Queued before the site leaves the network's active count, so its deactivation is never lost.
				self::queue_deactivations( $license_key, $item_id, array( $site_url ) );

				self::remove_unlicensed_records_of_deleted_site( (string) $old_site->domain, (string) $old_site->path );

				self::remove_activation_entry( $site_url );

				self::schedule_generic_action_or_run_it_now( self::DELETED_SITE_DEACTIVATION_HOOK, array( $site_url ) );
			} finally {
				if ( $has_lock ) {
					self::release_license_lock();
				}
			}
		}

		/**
		 * Queues the deactivation of a site deleted while another job held the lock, and removes its activation entry.
		 *
		 * Hardening change: only called while this request holds the lock, so no other job can overwrite these records.
		 *
		 * @param string $site_url - URL the deleted site was activated under.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function queue_deleted_site( string $site_url ) {
			$license_key = self::edd()::get_license_key();

			if ( '' === $license_key ) {
				return;
			}

			// If a new site already uses the URL, its entry and activation belong to that site, so nothing is queued.
			if ( in_array( $site_url, self::get_all_site_urls(), true ) ) {
				return;
			}

			self::queue_deactivations( $license_key, self::edd()::get_stored_item_id(), array( $site_url ) );

			self::remove_unlicensed_records_of_deleted_site( (string) \wp_parse_url( $site_url, PHP_URL_HOST ), (string) \wp_parse_url( $site_url, PHP_URL_PATH ) );

			self::remove_activation_entry( $site_url );
		}

		/**
		 * Removes the renewal records of a deleted site under any scheme, with one write.
		 *
		 * A site recorded before the network moved from http to https keeps its old URL in the record, while the deleted
		 * site's URL is built with the current scheme.
		 *
		 * @param string $domain - Domain of the deleted site.
		 * @param string $path   - Path of the deleted site.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function remove_unlicensed_records_of_deleted_site( string $domain, string $path ) {
			self::remove_unlicensed_sites( Licensing_Helper::get_site_urls_by_domain_multisite( self::get_unlicensed_sites(), $domain, $path ) );
		}

		/**
		 * Moves the renewal records saved under another scheme to the current URL of their site, with their dates, in one write.
		 *
		 * After a network moves from http to https, the records still use the old URLs. Without this, Sync would see
		 * them as deleted sites, and a site still without an activation would get a new record with a later date.
		 * When a site has records under both URLs, the first one added is kept.
		 *
		 * @param string[] $current_sites - Current URLs of the network sites.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function move_unlicensed_records_to_current_urls( array $current_sites ) {
			$unlicensed_sites = self::get_unlicensed_sites();
			$current_urls     = array();
			$is_changed       = false;

			foreach ( $current_sites as $site_url ) {
				$current_urls[ Licensing_Helper::get_site_key_multisite( $site_url ) ] = $site_url;
			}

			foreach ( $unlicensed_sites as $site_url => $record ) {
				$current_url = $current_urls[ Licensing_Helper::get_site_key_multisite( (string) $site_url ) ] ?? '';

				// The record already uses the current URL, or its site was deleted.
				if ( '' === $current_url || $current_url === $site_url ) {
					continue;
				}

				$current_record = $unlicensed_sites[ $current_url ] ?? null;

				if ( null === $current_record || (int) ( $record['added_at'] ?? 0 ) < (int) ( $current_record['added_at'] ?? 0 ) ) {
					$unlicensed_sites[ $current_url ] = $record;
				}

				unset( $unlicensed_sites[ $site_url ] );

				$is_changed = true;
			}

			if ( ! $is_changed ) {
				return;
			}

			\update_site_option( Licensing_Config::UNLICENSED_SITES_OPTION, $unlicensed_sites );
		}

		/**
		 * Stores activations of deleted sites and replaced license keys that still have to be freed.
		 *
		 * @param array $pending - Entries from get_pending_deactivations().
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function save_pending_deactivations( array $pending ) {
			if ( empty( $pending ) ) {
				\delete_site_option( self::PENDING_DEACTIVATIONS_OPTION );

				return;
			}

			\update_site_option( self::PENDING_DEACTIVATIONS_OPTION, $pending );
		}

		/**
		 * Returns activations of deleted sites and replaced license keys that still have to be freed.
		 *
		 * @return array $pending - Entries keyed by license key, with 'item_id', 'site_urls' (site URL => ID of the batch that last tried it), 'queued_at' (site URL => time it was queued) and 'retried_at' (time of the last retry).
		 *
		 * @since 2.5.0
		 */
		private static function get_pending_deactivations(): array {
			$pending = self::get_site_option_from_database( self::PENDING_DEACTIVATIONS_OPTION );

			return is_array( $pending ) ? $pending : array();
		}

		/**
		 * Queues activations to free after a site is deleted or its license key is replaced.
		 *
		 * @param string   $license_key - EDD license key.
		 * @param int      $item_id     - EDD product ID, 0 when unknown.
		 * @param string[] $site_urls   - Site URLs to deactivate.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function queue_deactivations( string $license_key, int $item_id, array $site_urls ) {
			if ( '' === $license_key || empty( $site_urls ) ) {
				return;
			}

			$pending   = self::get_pending_deactivations();
			$queued    = $pending[ $license_key ]['site_urls'] ?? array();
			$queued_at = $pending[ $license_key ]['queued_at'] ?? array();

			foreach ( $site_urls as $site_url ) {
				$queued[ (string) $site_url ]    = $queued[ (string) $site_url ] ?? '';
				$queued_at[ (string) $site_url ] = $queued_at[ (string) $site_url ] ?? time();
			}

			/**
			 * The time of the last retry is kept when more URLs are queued, so deleting sites often can't postpone the retry.
			 * A new entry starts the timer now, because the URLs queued with it are tried right away.
			 */
			$pending[ $license_key ] = array(
				'item_id'    => $item_id > 0 ? $item_id : (int) ( $pending[ $license_key ]['item_id'] ?? 0 ),
				'site_urls'  => $queued,
				'queued_at'  => $queued_at,
				'retried_at' => (int) ( $pending[ $license_key ]['retried_at'] ?? time() ),
			);

			self::save_pending_deactivations( $pending );
		}

		/**
		 * Removes site URLs from the deactivation queue of a license key.
		 *
		 * @param string   $license_key - EDD license key.
		 * @param string[] $site_urls   - Site URLs to remove.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function unqueue_deactivations( string $license_key, array $site_urls ) {
			$pending = self::get_pending_deactivations();

			foreach ( $site_urls as $site_url ) {
				unset( $pending[ $license_key ]['site_urls'][ $site_url ], $pending[ $license_key ]['queued_at'][ $site_url ] );
			}

			if ( empty( $pending[ $license_key ]['site_urls'] ) ) {
				unset( $pending[ $license_key ] );
			}

			self::save_pending_deactivations( $pending );
		}

		/**
		 * Asks the store whether a URL it didn't deactivate holds nothing left to free for a license key.
		 *
		 * Nothing is left when the store reports the URL inactive, or the key disabled or revoked, so it can never be used again.
		 * An expired key keeps its activations, because they count again once the license is renewed.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int    $item_id     - EDD product ID, 0 when unknown.
		 * @param string $site_url    - Site URL the store didn't deactivate.
		 *
		 * @return bool $has_nothing_to_free - True when the store confirms there is nothing left to free.
		 *
		 * @since 2.5.0
		 */
		private static function has_nothing_to_free( string $license_key, int $item_id, string $site_url ): bool {
			$license_data = self::edd()::request_license_check( $license_key, $item_id, $site_url, Abstract_EDD_Provider::CHECK_TIMEOUT );

			// If the store gave no usable answer, the URL may still hold an activation.
			if ( \is_wp_error( $license_data ) ) {
				return false;
			}

			$statuses_with_nothing_to_free = array_merge( Abstract_EDD_Provider::INACTIVE_SITE_STATUSES, array( 'disabled', 'revoked' ) );

			return in_array( $license_data['license'] ?? '', $statuses_with_nothing_to_free, true );
		}

		/**
		 * Asks the store to free one queued URL, and removes it from the queue when it's freed or nothing is left to free.
		 *
		 * When the product ID was never saved, it is 0, and the request is sent with only the license key and URL, which the store also accepts.
		 *
		 * @param string $license_key - EDD license key the URL is queued under.
		 * @param int    $item_id     - EDD product ID, 0 when unknown.
		 * @param string $site_url    - Queued site URL.
		 *
		 * @return bool $is_freed - True when the store freed the activation.
		 *
		 * @since 2.5.0
		 */
		private static function free_queued_url( string $license_key, int $item_id, string $site_url ): bool {
			$is_freed = self::edd()::try_deactivate_for_url( $license_key, $item_id, $site_url );

			if ( $is_freed ) {
				self::unqueue_deactivations( $license_key, array( $site_url ) );

				self::add_deleted_site_to_transient( $site_url );
			} elseif ( self::has_nothing_to_free( $license_key, $item_id, $site_url ) ) {
				// The store freed nothing because nothing was left to free, so the notice about a freed activation isn't shown.
				self::unqueue_deactivations( $license_key, array( $site_url ) );
			}

			return $is_freed;
		}

		/**
		 * Frees the queued activation of a deleted site, then refreshes the license.
		 *
		 * An activation the store doesn't free stays queued, unless the store confirms that there is nothing left to free.
		 * The queue is retried after each regular license check interval, and by the next Sync.
		 *
		 * @param string $site_url  - URL the deleted site was activated under.
		 * @param bool   $is_queued - False when the site was deleted while another job held the lock, so its URL isn't queued yet.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function deactivate_deleted_site( string $site_url, bool $is_queued = true ) {
			/**
			 * If another licensing job is running, this one runs a minute later. While the lock is held, no new site can be
			 * activated at this URL between the check below and the request to the store.
			 */
			if ( ! self::acquire_license_lock() ) {
				self::schedule_license_event_again( self::DELETED_SITE_DEACTIVATION_HOOK, array( $site_url, $is_queued ) );

				return;
			}

			try {
				if ( ! $is_queued ) {
					self::queue_deleted_site( $site_url );
				}

				$stored_key       = self::edd()::get_license_key();
				$active_site_urls = Licensing_Helper::get_active_site_urls_multisite( self::get_network_sites_activation_entries() );

				// The URL is reused when a site of this network is active at it again; the list of sites is only read when needed.
				$is_url_reused = in_array( $site_url, $active_site_urls, true ) && in_array( $site_url, self::get_all_site_urls(), true );

				// The license key may have changed since the deletion, so each queued key is used.
				foreach ( self::get_pending_deactivations() as $license_key => $entry ) {
					// If the deleted site's URL is not in this license key's queue of pending deactivations.
					if ( ! isset( $entry['site_urls'][ $site_url ] ) ) {
						continue;
					}

					/**
					 * If a new site was activated at the deleted site's URL with the current key, before this event ran, freeing the
					 * URL would deactivate that new site at the store. The queued deactivation is dropped instead.
					 */
					if ( (string) $license_key === $stored_key && $is_url_reused ) {
						self::unqueue_deactivations( (string) $license_key, array( $site_url ) );

						continue;
					}

					self::free_queued_url( (string) $license_key, (int) ( $entry['item_id'] ?? 0 ), $site_url );
				}

				if ( '' !== $stored_key ) {
					self::edd()::check_license( $stored_key );
				}
			} finally {
				self::release_license_lock();
			}
		}

		/**
		 * Checks whether a license change on the network stopped before it finished.
		 *
		 * A change queues the activations of the replaced key and frees them once every site was tried
		 * with the new key, so activations of another key still in the queue mean the change didn't finish.
		 *
		 * @param string $license_key - Stored EDD license key.
		 *
		 * @return bool $is_unfinished - True when activations of another key are still queued to be freed.
		 *
		 * @since 2.5.0
		 */
		public static function has_unfinished_license_change( string $license_key ): bool {
			foreach ( array_keys( self::get_pending_deactivations() ) as $queued_key ) {
				if ( (string) $queued_key !== $license_key ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Checks whether a queued deactivation has waited longer than PENDING_DEACTIVATION_MAX_AGE.
		 *
		 * @param array  $entry    - Queue entry of a license key.
		 * @param string $site_url - Queued site URL.
		 *
		 * @return bool $is_expired - True when the URL was queued longer ago than the limit.
		 *
		 * @since 2.5.0
		 */
		private static function is_deactivation_expired( array $entry, string $site_url ): bool {
			$queued_at = (int) ( $entry['queued_at'][ $site_url ] ?? 0 );

			// If the URL was queued by an earlier version, it has no date yet, and its waiting time starts when it is first tried.
			if ( 0 === $queued_at ) {
				return false;
			}

			return $queued_at < time() - self::PENDING_DEACTIVATION_MAX_AGE;
		}

		/**
		 * Marks a queued deactivation as tried in the current batch, on the latest saved queue.
		 *
		 * @param string $license_key - EDD license key.
		 * @param string $site_url    - Queued site URL.
		 * @param string $batch_id    - ID of the current batch.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function mark_deactivation_tried( string $license_key, string $site_url, string $batch_id ) {
			$pending = self::get_pending_deactivations();

			// If another request already removed the URL from the queue, it stays removed.
			if ( ! isset( $pending[ $license_key ]['site_urls'][ $site_url ] ) ) {
				return;
			}

			$pending[ $license_key ]['site_urls'][ $site_url ] = $batch_id;

			// A URL queued by an earlier version gets its date here, so its waiting time starts now.
			$pending[ $license_key ]['queued_at'][ $site_url ] = $pending[ $license_key ]['queued_at'][ $site_url ] ?? time();

			self::save_pending_deactivations( $pending );
		}

		/**
		 * Retries freeing the queued activations of the current license key, then refreshes the license when one was freed.
		 *
		 * Activations queued under a replaced license key are left to the license change and to Sync. A URL the store doesn't
		 * free stays queued for the next regular license check, until it's older than PENDING_DEACTIVATION_MAX_AGE.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function free_queued_deactivations() {
			// If another licensing job is running, this one runs a minute later.
			if ( ! self::acquire_license_lock() ) {
				self::schedule_license_event_again( self::QUEUED_DEACTIVATIONS_HOOK, array() );

				return;
			}

			try {
				$stored_key = self::edd()::get_license_key();
				$entry      = self::get_pending_deactivations()[ $stored_key ] ?? array();
				$site_urls  = (array) ( $entry['site_urls'] ?? array() );

				if ( '' === $stored_key || empty( $site_urls ) ) {
					return;
				}

				$item_id = (int) ( $entry['item_id'] ?? 0 );

				// If the queue has no product ID, the stored product of the current key is used.
				if ( 0 === $item_id ) {
					$item_id = self::edd()::get_stored_item_id();
				}

				$active_site_urls = array_intersect( self::get_all_site_urls(), Licensing_Helper::get_active_site_urls_multisite( self::get_network_sites_activation_entries() ) );
				$started_at       = microtime( true );
				$has_freed        = false;

				foreach ( $site_urls as $site_url => $tried_in_batch ) {
					$site_url = (string) $site_url;

					// If the time limit is reached, the remaining URLs wait for the next regular license check.
					if ( microtime( true ) - $started_at >= self::$batch_time_limit ) {
						break;
					}

					/**
					 * If the URL has waited longer than the time limit, or a site of this network is active at it again, it leaves the
					 * queue without contacting the store, so the activation of the new site at that URL is kept.
					 */
					if ( self::is_deactivation_expired( $entry, $site_url ) || in_array( $site_url, $active_site_urls, true ) ) {
						self::unqueue_deactivations( $stored_key, array( $site_url ) );

						continue;
					}

					if ( self::free_queued_url( $stored_key, $item_id, $site_url ) ) {
						$has_freed = true;

						continue;
					}

					// A URL queued by an earlier version gets its date here, so it leaves the queue once it's older than the time limit.
					self::mark_deactivation_tried( $stored_key, $site_url, (string) $tried_in_batch );
				}

				if ( $has_freed ) {
					self::edd()::check_license( $stored_key );
				}
			} finally {
				self::release_license_lock();
			}
		}

		/**
		 * Schedules the retry of the current license key's queued activations, when it has any and the last retry was
		 * longer ago than the regular license check interval.
		 *
		 * The retry has its own timer, because creating or deleting a site also refreshes the license check, which would
		 * otherwise keep postponing the retry.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function maybe_retry_queued_deactivations() {
			$stored_key = self::edd()::get_license_key();

			// Read from the cache, because this runs on every admin page load of the main site.
			$cached_pending = (array) \get_site_option( self::PENDING_DEACTIVATIONS_OPTION, array() );
			$entry          = $cached_pending[ $stored_key ] ?? array();

			if ( empty( $entry['site_urls'] ) ) {
				return;
			}

			// If the queue was retried less than LICENSE_CHECK_INTERVAL ago.
			if ( (int) ( $entry['retried_at'] ?? 0 ) > time() - Abstract_EDD_Provider::LICENSE_CHECK_INTERVAL ) {
				return;
			}

			/**
			 * Hardening change: the queue is saved below, so another licensing job must not change it at the same time.
			 * If one holds the lock, the retry waits for a later page load.
			 */
			if ( ! self::acquire_license_lock() ) {
				return;
			}

			try {
				$pending = self::get_pending_deactivations();

				// If another request freed the queued URLs meanwhile, there is nothing to retry.
				if ( empty( $pending[ $stored_key ]['site_urls'] ) ) {
					return;
				}

				// Saved before the retry is scheduled, so the next page loads don't schedule it again.
				$pending[ $stored_key ]['retried_at'] = time();

				self::save_pending_deactivations( $pending );

				// A retry still waiting from an earlier check is replaced, so only one is ever scheduled.
				\switch_to_blog( \get_main_site_id() );

				\wp_clear_scheduled_hook( self::QUEUED_DEACTIVATIONS_HOOK );

				\restore_current_blog();

				self::schedule_generic_action_or_run_it_now( self::QUEUED_DEACTIVATIONS_HOOK, array() );
			} finally {
				self::release_license_lock();
			}
		}

		/**
		 * Tries to free queued activations, within the limits of this batch request.
		 *
		 * A URL leaves the queue when the store deactivates it or confirms there is nothing left to free, or when it was
		 * queued longer ago than PENDING_DEACTIVATION_MAX_AGE. Any other URL stays queued for the next batch.
		 *
		 * @param string $batch_id - ID of the current batch.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function process_pending_deactivations( string $batch_id ) {
			$pending          = self::get_pending_deactivations();
			$stored_key       = self::edd()::get_license_key();
			$active_site_urls = array();

			// If the current key has URLs queued for deactivation, collect its active sites, so a new site created at a deleted site's URL keeps its activation.
			if ( isset( $pending[ $stored_key ] ) ) {
				$active_site_urls = array_intersect( self::get_all_site_urls(), Licensing_Helper::get_active_site_urls_multisite( self::get_network_sites_activation_entries() ) );
			}

			foreach ( $pending as $license_key => $entry ) {
				$site_urls = $entry['site_urls'] ?? array();
				$site_urls = is_array( $site_urls ) ? $site_urls : array();
				$item_id   = (int) ( $entry['item_id'] ?? 0 );

				// If this queued entry has no product ID and belongs to the current license key.
				if ( 0 === $item_id && (string) $license_key === $stored_key ) {
					$item_id = self::edd()::get_stored_item_id();
				}

				foreach ( $site_urls as $site_url => $tried_in_batch ) {
					// If this batch already tried to free this site's activation, continue.
					if ( $batch_id === $tried_in_batch ) {
						continue;
					}

					// If the store hasn't freed the URL within the time limit, it leaves the queue without contacting the store again.
					if ( self::is_deactivation_expired( $entry, (string) $site_url ) ) {
						self::unqueue_deactivations( (string) $license_key, array( (string) $site_url ) );

						continue;
					}

					// If this queued URL belongs to the current key and is one of its active sites.
					if ( (string) $license_key === $stored_key && in_array( $site_url, $active_site_urls, true ) ) {
						// This URL was activated again after deletion: discard its old retry without freeing the new activation.
						$is_deactivated = true;
					} else {
						if ( ! self::has_batch_room() ) {
							return;
						}

						$is_deactivated = self::edd()::try_deactivate_for_url( (string) $license_key, $item_id, (string) $site_url );

						self::count_batch_request();

						// If the store didn't free it, the URL still leaves the queue when the store confirms there is nothing left to free.
						if ( ! $is_deactivated && self::has_batch_room() ) {
							$is_deactivated = self::has_nothing_to_free( (string) $license_key, $item_id, (string) $site_url );

							self::count_batch_request();
						}
					}

					// Saved after every site, so an interrupted request keeps what it freed.
					if ( $is_deactivated ) {
						self::unqueue_deactivations( (string) $license_key, array( (string) $site_url ) );
					} else {
						self::mark_deactivation_tried( (string) $license_key, (string) $site_url, $batch_id );
					}
				}
			}
		}

		/**
		 * Counts queued activations that the current batch has not tried yet.
		 *
		 * @param string $batch_id - ID of the current batch.
		 *
		 * @return int $count - Number of site URLs still to try.
		 *
		 * @since 2.5.0
		 */
		private static function count_untried_deactivations( string $batch_id ): int {
			$count = 0;

			foreach ( self::get_pending_deactivations() as $entry ) {
				foreach ( (array) ( $entry['site_urls'] ?? array() ) as $tried_in_batch ) {
					if ( $batch_id !== $tried_in_batch ) {
						++$count;
					}
				}
			}

			return $count;
		}

		/**
		 * Counts queued activations that the store failed to free in the current batch.
		 *
		 * @return int $count - Number of site URLs whose deactivation failed.
		 *
		 * @since 2.5.0
		 */
		public static function count_failed_deactivations(): int {
			$batch_id = (string) \get_site_option( self::BATCH_ID_OPTION, '' );
			$count    = 0;

			foreach ( self::get_pending_deactivations() as $entry ) {
				foreach ( (array) ( $entry['site_urls'] ?? array() ) as $tried_in_batch ) {
					if ( '' !== $batch_id && $batch_id === $tried_in_batch ) {
						++$count;
					}
				}
			}

			return $count;
		}

		/**
		 * Checks that a new license key can cover the whole network, then saves it as the network's key.
		 *
		 * @param string $license_key  - EDD license key being activated.
		 * @param array  $license_data - Answer of the product lookup for this key.
		 * @param int    $site_count   - Number of sites of the network.
		 *
		 * @return bool|\WP_Error $result - True when the key was saved, or the reason it was refused.
		 *
		 * @since 2.5.0
		 */
		private static function validate_and_store_network_license_key( string $license_key, array $license_data, int $site_count ) {
			$license_status = (string) ( $license_data['license'] ?? '' );

			if ( in_array( $license_status, Abstract_EDD_Provider::AUTHORITATIVE_NEGATIVE_STATUSES, true ) ) {
				return new \WP_Error( $license_status, self::edd()::get_activation_error_message( $license_status ) );
			}

			$slots_available = Licensing_Helper::get_available_activations( $license_data );

			if ( false === $slots_available ) {
				return new \WP_Error( 'check_failed', \__( 'Unable to verify license status. Please try again.', 'melapress-login-security' ) );
			}

			if ( $slots_available < $site_count ) {
				return new \WP_Error(
					'insufficient_slots',
					Licensing_Helper::get_insufficient_activations_message_multisite( Licensing_Config::PLUGIN_NAME, $site_count, $slots_available ),
					array(
						'site_count'            => $site_count,
						'activations_available' => $slots_available,
					)
				);
			}

			self::edd()::update_license_option( Licensing_Config::LICENSE_KEY_OPTION, $license_key );

			// The saved activations of a previous key go, so they are never taken for this key's.
			self::save_activation_entries( array() );

			// The renewal records belong to the previous key, and this key covers every site.
			\delete_site_option( Licensing_Config::UNLICENSED_SITES_OPTION );

			return true;
		}

		/**
		 * Activates the license for the given sites, one store request each, within the limits of this batch request.
		 *
		 * Each answer is saved at once, so an interrupted request keeps the activations it made.
		 *
		 * @param string   $license_key - EDD license key.
		 * @param int      $item_id     - EDD product ID.
		 * @param string[] $site_urls   - URLs of the sites to activate.
		 * @param array    $activations - Activation entries keyed by site URL.
		 * @param string   $batch_id    - ID of the current batch.
		 *
		 * @return array $activations - Activation entries, with the answers of the sites tried.
		 *
		 * @since 2.5.0
		 */
		private static function activate_sites( string $license_key, int $item_id, array $site_urls, array $activations, string $batch_id ): array {
			foreach ( $site_urls as $site_url ) {
				if ( ! self::has_batch_room() ) {
					break;
				}

				// Answers about single sites must not replace the network's license state, the caller refreshes it with check_license().
				$result = self::edd()::try_activate_license( $license_key, $item_id, $site_url, false );

				self::count_batch_request();

				$activations[ $site_url ] = Licensing_Helper::get_activation_entry_multisite( $result, $batch_id );

				self::save_activation_entry( $site_url, $activations[ $site_url ] );
			}

			return $activations;
		}

		/**
		 * Activates the license for every site of the network, one batch request at a time.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return bool|\WP_Error $result - True on success, also when some sites failed or remain, or the reason activation failed.
		 *
		 * @since 2.5.0
		 */
		public static function activate_network_license( string $license_key ) {
			$batch_id    = self::get_batch_id();
			$sites       = self::get_all_site_urls();
			$site_count  = count( $sites );
			$stored_key  = self::edd()::get_license_key();
			$is_resuming = $license_key === $stored_key;
			$activations = $is_resuming ? self::get_network_sites_activation_entries() : array();

			if ( $is_resuming ) {
				$license_data = self::refresh_network_license( $license_key, self::edd()::get_stored_item_id() );

				if ( false === $license_data ) {
					return new \WP_Error( self::LICENSE_CHECK_FAILED_ERROR, \__( 'The license could not be confirmed. Please use Sync License and try again.', 'melapress-login-security' ) );
				}
			} else {
				$license_data = self::resolve_license_data( $license_key );

				if ( \is_wp_error( $license_data ) ) {
					return $license_data;
				}
			}

			$item_id = (int) $license_data['item_id'];

			if ( ! $is_resuming ) {
				$result = self::validate_and_store_network_license_key( $license_key, $license_data, $site_count );

				if ( \is_wp_error( $result ) ) {
					return $result;
				}
			}

			$sites_to_activate = Licensing_Helper::get_sites_to_activate_multisite( $sites, $activations, $batch_id );
			$activations       = self::activate_sites( $license_key, $item_id, $sites_to_activate, $activations, $batch_id );

			$active_count = count( Licensing_Helper::get_active_site_urls_multisite( $activations ) );

			// Nothing was activated, so this is a failure and not a partial success.
			if ( 0 === $active_count ) {
				return new \WP_Error( 'activation_failed', \__( 'The license could not be activated on any site.', 'melapress-login-security' ) );
			}

			self::edd()::store_license_status( 'valid' );

			$untried_sites = Licensing_Helper::get_sites_to_activate_multisite( $sites, $activations, $batch_id );

			// The activations of a replaced key are freed once every site was tried with this key.
			if ( empty( $untried_sites ) ) {
				self::process_pending_deactivations( $batch_id );
			}

			$is_complete = empty( $untried_sites ) && 0 === self::count_untried_deactivations( $batch_id );

			self::set_batch_progress( $site_count, $site_count - count( $untried_sites ), $is_complete );

			if ( ! $is_complete ) {
				return true;
			}

			self::edd()::check_license( $license_key );

			return true;
		}

		/**
		 * Queues an activation the store didn't free in the current batch, so the batch reports it as failed.
		 *
		 * The URL is marked as tried in this batch, so the rest of the batch doesn't send it again.
		 *
		 * @param string $license_key - EDD license key.
		 * @param int    $item_id     - EDD product ID, 0 when unknown.
		 * @param string $site_url    - Site URL the store didn't deactivate.
		 * @param string $batch_id    - ID of the current batch.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		private static function queue_failed_deactivation( string $license_key, int $item_id, string $site_url, string $batch_id ) {
			$pending = self::get_pending_deactivations();

			$pending[ $license_key ]['item_id']                = $item_id;
			$pending[ $license_key ]['site_urls'][ $site_url ] = $batch_id;
			$pending[ $license_key ]['queued_at'][ $site_url ] = $pending[ $license_key ]['queued_at'][ $site_url ] ?? time();

			self::save_pending_deactivations( $pending );
		}

		/**
		 * Frees the activations of the network, one batch request at a time, and removes the local license data once all were tried.
		 *
		 * Each activation is tried once, whatever the store answers, because the administrator chose to deactivate.
		 * Activations the store doesn't free are queued as failed in this batch, so the result reports them.
		 *
		 * @return bool $is_deactivated - True when the store freed every activation this batch tried, false when it didn't or no license was stored.
		 *
		 * @since 2.5.0
		 */
		public static function deactivate_network_license(): bool {
			$license_key = self::edd()::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			$batch_id    = self::get_batch_id();
			$item_id     = self::edd()::get_item_id_for_deactivation( $license_key );
			$activations = self::get_activation_entries_from_database();

			// Without saved activations, any site of the network may still be activated.
			if ( self::$is_new_batch && empty( $activations ) ) {
				foreach ( self::get_all_site_urls() as $site_url ) {
					$activations[ $site_url ] = array(
						'status'       => 'unknown',
						'batch'        => '',
						'activated_at' => null,
						'error'        => array(
							'code'    => '',
							'message' => '',
						),
					);
				}

				// Saved, so the next requests of this batch continue with the sites this request doesn't reach.
				self::save_activation_entries( $activations );
			}

			self::process_pending_deactivations( $batch_id );

			$urls_holding_activation = Licensing_Helper::get_site_urls_holding_activation_multisite( $activations );

			foreach ( $activations as $site_url => $activation ) {
				if ( ! self::has_batch_room() ) {
					break;
				}

				// A site the store refused to activate holds no activation, and freeing it would only report a failure.
				$has_activation = in_array( (string) $site_url, $urls_holding_activation, true );

				if ( $has_activation ) {
					// Deactivation also accepts an unknown product ID, using just the key and URL.
					$is_freed = self::edd()::try_deactivate_for_url( $license_key, $item_id, (string) $site_url );

					self::count_batch_request();

					// If the store didn't free it but confirms there is nothing left to free, the site isn't reported as failed.
					if ( ! $is_freed && self::has_batch_room() ) {
						$is_freed = self::has_nothing_to_free( $license_key, $item_id, (string) $site_url );

						self::count_batch_request();
					}

					// Queued before the site leaves the activations, so the result still reports it.
					if ( ! $is_freed ) {
						self::queue_failed_deactivation( $license_key, $item_id, (string) $site_url, $batch_id );
					}
				}

				unset( $activations[ $site_url ] );

				// Saved after every site, so an interrupted request keeps what it freed.
				self::remove_activation_entry( (string) $site_url );
			}

			$site_count   = self::get_site_count();
			$is_complete  = empty( $activations ) && 0 === self::count_untried_deactivations( $batch_id );
			$failed_count = self::count_failed_deactivations();

			self::set_batch_progress( $site_count, $site_count - count( $activations ), $is_complete );

			// Local data goes once every activation was tried, whatever the store answered.
			if ( $is_complete ) {
				self::edd()::delete_local_license_data();
			}

			return 0 === $failed_count;
		}

		/**
		 * Frees as many activations of the network as the uninstall time allows.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function free_activations_on_uninstall() {
			self::$max_batch_requests = PHP_INT_MAX;
			self::$batch_time_limit   = self::UNINSTALL_TIME_LIMIT;

			/**
			 * Hardening change: waits a few seconds for a licensing job that is still running. If it keeps the lock, the
			 * activations are freed anyway, because the plugin is being deleted and nothing would free them later.
			 */
			$has_lock = self::wait_for_license_lock();

			try {
				self::deactivate_network_license();
			} finally {
				if ( $has_lock ) {
					self::release_license_lock();
				}
			}
		}

		/**
		 * Brings the store activations in line with the sites of the network, one batch request at a time.
		 *
		 * Deleted sites are deactivated, queued activations of replaced keys are freed, and sites without
		 * an activation are activated while the license has free activations. Sites the store didn't
		 * answer for are tried again even without free activations. The license data is refreshed once
		 * the batch is complete.
		 *
		 * @return bool $is_synchronized - True when a license was stored and its product is known.
		 *
		 * @since 2.5.0
		 */
		public static function sync_network_license(): bool {
			$license_key = self::edd()::get_license_key();

			if ( '' === $license_key ) {
				return false;
			}

			$stored_item_id = self::edd()::get_stored_item_id();
			$batch_id       = self::get_batch_id();
			$license_data   = self::refresh_network_license( $license_key, $stored_item_id );

			if ( false === $license_data ) {
				return false;
			}

			$item_id                 = (int) $license_data['item_id'];
			$current_sites           = self::get_all_site_urls();
			$activations             = self::get_activation_entries_from_database();
			$removed_site_urls       = array_diff( array_keys( $activations ), $current_sites );
			$network_url             = \untrailingslashit( \network_home_url( '', Licensing_Helper::get_network_scheme() ) );
			$has_new_product         = $stored_item_id !== $item_id;
			$is_network_url_inactive = in_array( $license_data['license'], Abstract_EDD_Provider::INACTIVE_SITE_STATUSES, true ) && in_array( $network_url, $current_sites, true );

			if ( $has_new_product && $is_network_url_inactive ) {
				// Only the checked URL is confirmed inactive; other sites keep their activation records.
				$activations[ $network_url ] = Licensing_Helper::get_activation_entry_multisite( new \WP_Error( 'site_inactive' ) );

				self::save_activation_entry( $network_url, $activations[ $network_url ] );
			}

			// Persist deleted URLs before dropping them from the active count; failed requests stay queued.
			self::queue_deactivations( $license_key, $item_id, $removed_site_urls );

			// Records saved before the network moved to another scheme belong to sites that still exist, so they keep their dates.
			self::move_unlicensed_records_to_current_urls( $current_sites );

			/**
			 * The renewal records of deleted sites go with one write, including sites deleted while the plugin wasn't
			 * running, which have no activation entry.
			 */
			self::remove_unlicensed_sites( array_diff( array_keys( self::get_unlicensed_sites() ), $current_sites ) );

			foreach ( $removed_site_urls as $removed_site_url ) {
				unset( $activations[ $removed_site_url ] );

				self::remove_activation_entry( (string) $removed_site_url );
			}

			self::process_pending_deactivations( $batch_id );

			$site_urls          = Licensing_Helper::get_sites_to_activate_multisite( $current_sites, $activations, $batch_id );
			$unanswered_urls    = array_values( array_intersect( $site_urls, Licensing_Helper::get_unanswered_site_urls_multisite( $activations ) ) );
			$is_store_reachable = true;
			$has_free_slots     = true;

			if ( ! empty( $site_urls ) && self::has_batch_room() ) {
				// Ask again, because the deactivations above may have freed activations.
				$license_data       = self::refresh_network_license( $license_key, $item_id );
				$is_store_reachable = false !== $license_data;
				$slots_available    = $is_store_reachable ? Licensing_Helper::get_available_activations( $license_data ) : 0;
				$has_free_slots     = $slots_available > 0;

				if ( $is_store_reachable ) {
					$item_id = (int) $license_data['item_id'];
				}

				// The store may already count the sites it didn't answer for, and activating them again uses no free activation, so they don't need one.
				$sites_to_try = $is_store_reachable ? $unanswered_urls : array();

				// The other sites need a free activation. Without one, they stay unlicensed until the next sync.
				if ( $has_free_slots ) {
					$other_urls   = array_values( array_diff( $site_urls, $unanswered_urls ) );
					$sites_to_try = array_merge( $sites_to_try, array_slice( $other_urls, 0, $slots_available ) );
				}

				$activations = self::activate_sites( $license_key, $item_id, $sites_to_try, $activations, $batch_id );
			}

			$untried_sites = array();

			// Without a store answer about free activations, the sites wait for the next sync.
			if ( $is_store_reachable ) {
				$untried_sites = Licensing_Helper::get_sites_to_activate_multisite( $current_sites, $activations, $batch_id );
			}

			// Without a free activation, only the sites the store didn't answer for are still tried.
			if ( ! $has_free_slots ) {
				$untried_sites = array_intersect( $untried_sites, Licensing_Helper::get_unanswered_site_urls_multisite( $activations ) );
			}

			// The store confirmed there is no free activation, so the sites still without one wait for the renewal date.
			if ( $is_store_reachable && ! $has_free_slots ) {
				$unlicensed_urls = array();

				foreach ( $current_sites as $site_url ) {
					if ( 'active' !== ( $activations[ $site_url ]['status'] ?? '' ) ) {
						$unlicensed_urls[] = $site_url;
					}
				}

				self::add_unlicensed_sites( $unlicensed_urls );
			}

			$site_count  = count( $current_sites );
			$is_complete = empty( $untried_sites ) && 0 === self::count_untried_deactivations( $batch_id );

			self::set_batch_progress( $site_count, $site_count - count( $untried_sites ), $is_complete );

			if ( ! $is_complete ) {
				return true;
			}

			$license_data = self::refresh_network_license( $license_key, $item_id );

			return false !== $license_data && 'valid' === $license_data['license'];
		}

		/**
		 * Returns the saved activation entries of the network sites, keyed by site URL.
		 *
		 * It may not contain every site of the network: a site only gets an entry once the plugin has tried to
		 * activate it, so sites created while the license had no free activation have none. It may also
		 * still hold deleted sites, until Sync frees their activation and removes them.
		 *
		 * @return array $activations - Activation entries keyed by site URL.
		 *
		 * @since 2.5.0
		 */
		public static function get_network_sites_activation_entries(): array {
			$activations = \get_site_option( self::NETWORK_ACTIVATIONS_OPTION, array() );

			return is_array( $activations ) ? $activations : array();
		}

		/**
		 * Deletes the network activation data and the scheduled licensing events.
		 *
		 * The events would only act on the license that was just removed.
		 *
		 * @return void
		 *
		 * @since 2.5.0
		 */
		public static function delete_network_data() {
			foreach ( array_keys( self::get_pending_activations() ) as $blog_id ) {
				self::remove_pending_activation( $blog_id );
			}

			\delete_site_option( self::NETWORK_ACTIVATIONS_OPTION );

			\delete_site_option( self::PENDING_DEACTIVATIONS_OPTION );

			\delete_site_option( self::BATCH_ID_OPTION );

			\delete_site_option( Licensing_Config::UNLICENSED_SITES_OPTION );

			\delete_site_transient( self::REMOVED_SITES_TRANSIENT );

			// Licensing events are always scheduled on the main site.
			\switch_to_blog( \get_main_site_id() );

			foreach ( array( self::NEW_SITE_ACTIVATION_HOOK, self::DELETED_SITE_DEACTIVATION_HOOK, self::QUEUED_DEACTIVATIONS_HOOK ) as $hook ) {
				\wp_unschedule_hook( $hook );
			}

			\restore_current_blog();

			static::on_network_sites_changed();
		}

		/**
		 * Returns the URLs of the network sites without an active activation.
		 *
		 * @return string[] $unlicensed_sites - Site URLs, empty when every site is activated.
		 *
		 * @since 2.5.0
		 */
		public static function get_unlicensed_site_urls(): array {
			return Licensing_Helper::get_unlicensed_site_urls_multisite( self::get_all_site_urls(), self::get_network_sites_activation_entries() );
		}

		/**
		 * Counts new sites whose license activation hasn't finished yet.
		 *
		 * An activation requested more than an hour ago is not counted, because nothing is running it then.
		 *
		 * @return int $pending_count - Number of new sites waiting for their activation.
		 *
		 * @since 2.5.0
		 */
		public static function count_pending_new_site_activations(): int {
			$pending_count = 0;

			foreach ( self::get_pending_activations() as $requested_at ) {
				// If the activation was requested less than an hour ago, the site is still waiting for it.
				if ( $requested_at >= time() - HOUR_IN_SECONDS ) {
					++$pending_count;
				}
			}

			return $pending_count;
		}

		/**
		 * Checks whether the network has fewer active activations than sites.
		 *
		 * This runs on every license check, front end included, so it compares counts and does not
		 * read the home URL of each site. Deleted sites are removed from the activations in
		 * on_site_deleted(), so the counts stay comparable.
		 *
		 * @return bool $has_missing_activations - True when at least one site has no active activation.
		 *
		 * @since 2.5.0
		 */
		public static function has_missing_activations(): bool {
			$active_count = count( Licensing_Helper::get_active_site_urls_multisite( self::get_network_sites_activation_entries() ) );
			$site_count   = self::get_site_count();

			// If every site has an activation, no site is missing one, so we return false early.
			if ( $active_count >= $site_count ) {
				return false;
			}

			// We return true or false based on whether the number of active activations plus pending new site activations is less than the total site count.
			return $active_count + self::count_pending_new_site_activations() < $site_count;
		}

		/**
		 * Checks whether the store refused a site of the network because the license had no activations left.
		 *
		 * The stored activations_left can be out of date, so this tells the notices that the license is really full.
		 *
		 * @return bool $has_error - True when a site that is not active has the no_activations_left error.
		 *
		 * @since 2.5.0
		 */
		public static function has_no_activations_left_error(): bool {
			foreach ( self::get_network_sites_activation_entries() as $entry ) {
				if ( 'active' === ( $entry['status'] ?? '' ) ) {
					continue;
				}

				if ( 'no_activations_left' === ( $entry['error']['code'] ?? '' ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Checks whether more activations are in use than the license allows.
		 *
		 * A license that is exactly full is not over its limit, and an unlimited license never is.
		 *
		 * @return bool $is_over_limit - True when the stored activations_left is negative.
		 *
		 * @since 2.5.0
		 */
		public static function is_over_activation_limit(): bool {
			$activations_left = self::edd()::get_license_data()['activations_left'] ?? null;

			return is_numeric( $activations_left ) && (int) $activations_left < 0;
		}

		/**
		 * Checks whether the network has more sites than the license covers.
		 *
		 * @return bool $is_over_limit - True on multisite when a site is not activated or the license is over its limit.
		 *
		 * @since 2.5.0
		 */
		public static function is_network_over_limit(): bool {
			if ( ! \is_multisite() ) {
				return false;
			}

			if ( self::is_over_activation_limit() ) {
				return true;
			}

			return self::has_missing_activations();
		}

		/**
		 * Returns the number of sites of the current network.
		 *
		 * @return int $site_count - Number of sites.
		 *
		 * @since 2.5.0
		 */
		public static function get_site_count(): int {
			return (int) \get_sites(
				array(
					'count'      => true,
					'network_id' => \get_current_network_id(),
				)
			);
		}

		/**
		 * Returns the URLs of all sites of the current network.
		 *
		 * @return string[] $urls - Site URLs.
		 *
		 * @since 2.5.0
		 */
		private static function get_all_site_urls(): array {
			// Sites of this network only: other networks of the same installation are licensed separately.
			$sites = \get_sites(
				array(
					'number'     => 0,
					'network_id' => \get_current_network_id(),
				)
			);

			$urls = array();

			foreach ( $sites as $site ) {
				$urls[] = self::get_site_url( (int) $site->blog_id );
			}

			return $urls;
		}

		/**
		 * Returns the URL a site is activated under on the store.
		 *
		 * @param int $blog_id - Site ID.
		 *
		 * @return string $url - Site home URL without a trailing slash.
		 *
		 * @since 2.5.0
		 */
		private static function get_site_url( int $blog_id ): string {
			return \untrailingslashit( \get_home_url( $blog_id, '', Licensing_Helper::get_network_scheme() ) );
		}

		/**
		 * Finds the EDD product a license key belongs to and stores the store's answer, without using an activation.
		 *
		 * @param string $license_key - EDD license key.
		 *
		 * @return array|\WP_Error $license_data - Store answer with the matched item_id, or the reason no product matched.
		 *
		 * @since 2.5.0
		 */
		private static function resolve_license_data( string $license_key ) {
			$license_data = self::edd()::find_license_product( $license_key, self::edd()::get_item_ids(), \network_home_url( '', Licensing_Helper::get_network_scheme() ), Abstract_EDD_Provider::REQUEST_TIMEOUT );

			if ( ! \is_wp_error( $license_data ) ) {
				self::edd()::update_license_option( Licensing_Config::LICENSE_DATA_OPTION, $license_data );
			}

			return $license_data;
		}
	}
}
