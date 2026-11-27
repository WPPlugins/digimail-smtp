<?php
/**
 * Local queue: background sending, retries when DigiMail cannot be reached,
 * and a record of emails that never reached DigiMail.
 *
 * Everything that reaches DigiMail is logged there (with delivery status,
 * opens and clicks), so this table stays small.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * The {prefix}digimail_smtp_queue table.
 */
final class Queue {

	const MAX_ATTEMPTS = 8;

	/**
	 * True while the queue is being sent (sends must not re-queue).
	 *
	 * @var bool
	 */
	public static $processing = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( Plugin::CRON_QUEUE, array( __CLASS__, 'process' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'digimail_smtp_queue';
	}

	/**
	 * Creates or updates the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				status varchar(12) NOT NULL,
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				next_try datetime NULL,
				recipients text NOT NULL,
				subject text NOT NULL,
				source varchar(80) NOT NULL DEFAULT '',
				origin varchar(12) NOT NULL DEFAULT '',
				raw longtext NULL,
				error text NULL,
				PRIMARY KEY  (id),
				KEY status_next (status, next_try)
			) {$charset};"
		);
	}

	/**
	 * Sends one item to DigiMail now.
	 *
	 * @param array $item {raw, recipients, subject, source, origin}.
	 * @return array{ok:bool,retry:bool,limit:bool,blocked:bool,error:string}
	 */
	public static function deliver( array $item ) {
		$tags = array( 'source' => (string) $item['source'] );
		if ( ! empty( $item['origin'] ) ) {
			$tags['origin'] = (string) $item['origin'];
			// The site's own admin is never an unfamiliar recipient: say which
			// recipient that is, so DigiMail does not screen it.
			$admin = strtolower( (string) get_option( 'admin_email' ) );
			if ( '' !== $admin && in_array( $admin, (array) $item['recipients'], true ) ) {
				$tags['site_admin'] = $admin;
			}
		}
		$r = Api::request(
			'POST',
			'/v1/emails/raw',
			array(
				'raw'        => base64_encode( $item['raw'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- MIME transport.
				'recipients' => $item['recipients'],
				'stream'     => 'transactional',
				'tags'       => $tags,
			),
			true,
			25
		);
		$code  = isset( $r['data']['error']['code'] ) ? (string) $r['data']['error']['code'] : '';
		$limit = in_array( $code, array( 'daily_limit', 'monthly_limit', 'shared_daily_limit' ), true );
		if ( $limit ) {
			// For the notice on the admin screens: the limit is the reason, upgrading the fix.
			update_option( 'digimail_smtp_limit_hit', array( 'at' => time(), 'code' => $code ), false );
		}
		if ( 207 === $r['code'] ) {
			// Some recipients refused (for example unsubscribed): the rest went out.
			$r['ok'] = true;
		}
		if ( $r['ok'] ) {
			Review::count();
		}
		return array(
			'ok'      => $r['ok'],
			'retry'   => $r['retry'] && ! $limit,
			'limit'   => $limit,
			'blocked' => ! $r['ok'] && 'recipient_blocked' === $code,
			'error'   => $r['error'],
		);
	}

	/**
	 * Stores an item.
	 *
	 * @param array  $item   Message.
	 * @param string $status queued | failed | backup | blocked.
	 * @param string $error  Why.
	 */
	public static function record( array $item, $status, $error ) {
		global $wpdb;
		$keep_raw = in_array( $status, array( 'queued', 'failed' ), true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'status'     => $status,
				'attempts'   => 'queued' === $status && '' !== $error ? 1 : 0,
				'next_try'   => 'queued' === $status ? gmdate( 'Y-m-d H:i:s', time() + ( '' !== $error ? 60 : 0 ) ) : null,
				'recipients' => implode( ', ', $item['recipients'] ),
				'subject'    => mb_substr( (string) $item['subject'], 0, 500 ),
				'source'     => (string) $item['source'],
				'origin'     => isset( $item['origin'] ) ? (string) $item['origin'] : '',
				'raw'        => $keep_raw ? $item['raw'] : null,
				'error'      => $error,
			)
		);
		if ( 'failed' === $status ) {
			update_option( 'digimail_smtp_last_failure', array( 'at' => time(), 'error' => $error, 'subject' => $item['subject'] ), false );
		}
	}

	/**
	 * Schedules a run of the queue.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function kick( $delay = 0 ) {
		if ( ! wp_next_scheduled( Plugin::CRON_QUEUE ) ) {
			wp_schedule_single_event( time() + $delay, Plugin::CRON_QUEUE );
		}
		if ( 0 === $delay && ! wp_doing_cron() && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
	}

	/**
	 * Sends what is due. Runs from WP-Cron.
	 *
	 * @return array{sent:int,failed:int,left:int}
	 */
	public static function process() {
		global $wpdb;
		if ( get_transient( 'digimail_smtp_queue_lock' ) ) {
			return array( 'sent' => 0, 'failed' => 0, 'left' => self::count( 'queued' ) );
		}
		set_transient( 'digimail_smtp_queue_lock', 1, 120 );
		self::$processing = true;
		$table = self::table();
		$sent  = 0;
		$fail  = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'queued' AND next_try <= %s ORDER BY id LIMIT 30", $table, current_time( 'mysql', true ) ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$item = array(
				'raw'        => (string) $row['raw'],
				'recipients' => array_filter( array_map( 'trim', explode( ',', $row['recipients'] ) ) ),
				'subject'    => $row['subject'],
				'source'     => $row['source'],
				'origin'     => isset( $row['origin'] ) ? $row['origin'] : '',
			);
			$r = Mail::active() ? self::deliver( $item ) : array( 'ok' => false, 'retry' => false, 'limit' => false, 'blocked' => false, 'error' => __( 'This website is not connected to DigiMail.', 'digimail-smtp' ) );
			if ( $r['ok'] ) {
				// It is in DigiMail's log now.
				$wpdb->delete( $table, array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
				++$sent;
				continue;
			}
			if ( $r['blocked'] ) {
				$wpdb->update( $table, array( 'status' => 'blocked', 'raw' => null, 'error' => $r['error'] ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
				continue;
			}
			$attempts = (int) $row['attempts'] + 1;
			$backup   = Options::get( 'backup' );
			if ( ( $r['limit'] || $attempts >= 2 || ! Mail::active() ) && $backup['enabled'] && true === Backup::send( $item['raw'], $item['recipients'], '' ) ) {
				$wpdb->update( $table, array( 'status' => 'backup', 'raw' => null, 'error' => $r['error'] ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
				++$sent;
				continue;
			}
			if ( ! $r['retry'] || $attempts >= self::MAX_ATTEMPTS ) {
				$wpdb->update( $table, array( 'status' => 'failed', 'attempts' => $attempts, 'error' => $r['error'] ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
				update_option( 'digimail_smtp_last_failure', array( 'at' => time(), 'error' => $r['error'], 'subject' => $row['subject'] ), false );
				++$fail;
				continue;
			}
			// 1, 2, 4, 8… minutes, at most 2 hours.
			$wait = min( 7200, 60 * ( 2 ** ( $attempts - 1 ) ) );
			$wpdb->update( $table, array( 'attempts' => $attempts, 'error' => $r['error'], 'next_try' => gmdate( 'Y-m-d H:i:s', time() + $wait ) ), array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
		}
		self::$processing = false;
		delete_transient( 'digimail_smtp_queue_lock' );
		self::purge();
		$left = self::count( 'queued' );
		if ( $left > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$next = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(next_try) FROM %i WHERE status = 'queued'", $table ) );
			wp_schedule_single_event( max( time() + 30, strtotime( $next . ' UTC' ) ), Plugin::CRON_QUEUE );
		}
		return array( 'sent' => $sent, 'failed' => $fail, 'left' => $left );
	}

	/**
	 * Drops old records.
	 */
	public static function purge() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('failed', 'backup', 'blocked') AND created_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Number of items with a status.
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function count( $status ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = %s", $table, $status ) );
	}

	/**
	 * Items for the admin screen (without the message body).
	 *
	 * @return array
	 */
	public static function items() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, status, attempts, next_try, recipients, subject, source, error FROM %i ORDER BY id DESC LIMIT 100", $table ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				$r['id']         = (int) $r['id'];
				$r['attempts']   = (int) $r['attempts'];
				$r['created_at'] = mysql2date( 'c', $r['created_at'], false );
				$r['next_try']   = $r['next_try'] ? mysql2date( 'c', $r['next_try'], false ) : null;
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Puts failed items back in line.
	 *
	 * @param int|null $id One item, or all failed ones.
	 * @return int Items queued.
	 */
	public static function retry( $id = null ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$n = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_try = %s WHERE id = %d AND raw IS NOT NULL AND status IN ('failed', 'queued')", $table, $now, $id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$n = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_try = %s WHERE raw IS NOT NULL AND status IN ('failed', 'queued')", $table, $now ) );
		}
		self::kick();
		return (int) $n;
	}

	/**
	 * Deletes items.
	 *
	 * @param int|null $id One item, or every finished one.
	 */
	public static function remove( $id = null ) {
		global $wpdb;
		$table = self::table();
		if ( $id ) {
			$wpdb->delete( $table, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue writes, nothing to cache.
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('failed', 'backup', 'blocked')", $table ) );
	}
}
