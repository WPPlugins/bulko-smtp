<?php
/**
 * Email log stored in a custom table.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records the latest sent and failed emails.
 */
final class Bulko_SMTP_Log {

	const DB_VERSION_OPTION = 'bulko_smtp_db_version';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_success' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failure' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bulko_smtp_log';
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			recipient text NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT '',
			error text NOT NULL,
			PRIMARY KEY  (id)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, BULKO_SMTP_VERSION, false );
	}

	/**
	 * Run install again when the plugin was updated without activation.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== BULKO_SMTP_VERSION ) {
			self::install();
		}
	}

	/**
	 * Whether logging is on.
	 *
	 * @return bool
	 */
	private static function enabled() {
		return Bulko_SMTP_Settings::is_active() && ! empty( Bulko_SMTP_Settings::get( 'log_enabled' ) );
	}

	/**
	 * Handle a successful send.
	 *
	 * @param array $mail_data Data passed by wp_mail_succeeded.
	 * @return void
	 */
	public static function on_success( $mail_data ) {
		if ( ! self::enabled() ) {
			return;
		}
		self::insert( is_array( $mail_data ) ? $mail_data : array(), 'sent', '' );
	}

	/**
	 * Handle a failed send.
	 *
	 * @param WP_Error $error Error from wp_mail_failed.
	 * @return void
	 */
	public static function on_failure( $error ) {
		if ( ! self::enabled() || ! is_wp_error( $error ) ) {
			return;
		}
		$data = $error->get_error_data();
		self::insert( is_array( $data ) ? $data : array(), 'failed', $error->get_error_message() );
	}

	/**
	 * Insert a row and trim old ones.
	 *
	 * @param array  $mail_data Mail data (to, subject).
	 * @param string $status    sent or failed.
	 * @param string $error     Error text.
	 * @return void
	 */
	private static function insert( array $mail_data, $status, $error ) {
		global $wpdb;

		$to = isset( $mail_data['to'] ) ? $mail_data['to'] : '';
		if ( is_array( $to ) ) {
			$to = implode( ', ', array_map( 'strval', $to ) );
		}
		$subject = isset( $mail_data['subject'] ) ? (string) $mail_data['subject'] : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table.
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'recipient'  => self::cut( wp_strip_all_tags( (string) $to ), 1000 ),
				'subject'    => self::cut( wp_strip_all_tags( $subject ), 255 ),
				'status'     => 'failed' === $status ? 'failed' : 'sent',
				'error'      => self::cut( wp_strip_all_tags( (string) $error ), 1000 ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		self::trim();
	}

	/**
	 * Shorten a string.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max length.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Keep only the newest N rows.
	 *
	 * @return void
	 */
	public static function trim() {
		global $wpdb;

		$limit = max( 10, (int) Bulko_SMTP_Settings::get( 'log_limit' ) );
		$table = esc_sql( self::table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
		$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $limit - 1 ) );
		if ( $cutoff ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id < %d", (int) $cutoff ) );
		}
	}

	/**
	 * Latest rows, newest first.
	 *
	 * @param int $count Number of rows.
	 * @return array
	 */
	public static function recent( $count = 100 ) {
		global $wpdb;
		$table = esc_sql( self::table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, recipient, subject, status, error FROM {$table} ORDER BY id DESC LIMIT %d", absint( $count ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete every row.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;
		$table = esc_sql( self::table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is built from $wpdb->prefix.
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
}
