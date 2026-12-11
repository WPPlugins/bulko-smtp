<?php
/**
 * Settings storage and access.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, validates and sanitizes plugin settings.
 */
final class Bulko_SMTP_Settings {

	const OPTION       = 'bulko_smtp_settings';
	const DEFAULT_HOST = 'smtp.bulko.io';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'     => 0,
			'user'        => '',
			'pass'        => '',
			'connection'  => '587',
			'from_email'  => '',
			'from_name'   => '',
			'force_from'  => 0,
			'host'        => '',
			'log_enabled' => 1,
			'log_limit'   => 100,
			'api_key'     => '',
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * One setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether the username comes from wp-config.php.
	 *
	 * @return bool
	 */
	public static function user_locked() {
		return defined( 'BULKO_SMTP_USER' ) && '' !== (string) constant( 'BULKO_SMTP_USER' );
	}

	/**
	 * Whether the password comes from wp-config.php.
	 *
	 * @return bool
	 */
	public static function pass_locked() {
		return defined( 'BULKO_SMTP_PASS' ) && '' !== (string) constant( 'BULKO_SMTP_PASS' );
	}

	/**
	 * Effective SMTP username.
	 *
	 * @return string
	 */
	public static function user() {
		if ( self::user_locked() ) {
			return (string) constant( 'BULKO_SMTP_USER' );
		}
		return (string) self::get( 'user' );
	}

	/**
	 * Effective SMTP password.
	 *
	 * @return string
	 */
	public static function pass() {
		if ( self::pass_locked() ) {
			return (string) constant( 'BULKO_SMTP_PASS' );
		}
		return (string) self::get( 'pass' );
	}

	/**
	 * Effective SMTP host.
	 *
	 * @return string
	 */
	public static function host() {
		$host = (string) self::get( 'host' );
		return '' !== $host ? $host : self::DEFAULT_HOST;
	}

	/**
	 * Port and PHPMailer encryption mode for the chosen connection.
	 *
	 * @return array {port:int, secure:string}
	 */
	public static function connection() {
		$choice = (string) self::get( 'connection' );
		if ( '465' === $choice ) {
			return array(
				'port'   => 465,
				'secure' => 'ssl',
			);
		}
		if ( '2525' === $choice ) {
			return array(
				'port'   => 2525,
				'secure' => 'tls',
			);
		}
		return array(
			'port'   => 587,
			'secure' => 'tls',
		);
	}

	/**
	 * Available connection choices.
	 *
	 * @return array value => label
	 */
	public static function connection_choices() {
		return array(
			'587'  => __( '587 with STARTTLS (default)', 'bulko-smtp' ),
			'465'  => __( '465 with SSL/TLS', 'bulko-smtp' ),
			'2525' => __( '2525 with STARTTLS (use if 587 is blocked)', 'bulko-smtp' ),
		);
	}

	/**
	 * Whether credentials are present.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::user() && '' !== self::pass();
	}

	/**
	 * Whether mail should be routed through Bulko.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return ! empty( self::get( 'enabled' ) ) && self::is_configured();
	}

	/**
	 * Sanitize the settings array submitted from the settings page.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = self::all();
		$out = self::defaults();

		if ( ! is_array( $input ) ) {
			return $old;
		}

		$out['enabled']    = empty( $input['enabled'] ) ? 0 : 1;
		$out['force_from'] = empty( $input['force_from'] ) ? 0 : 1;

		// The log checkbox is always rendered, so an absent value means unchecked.
		$out['log_enabled'] = empty( $input['log_enabled'] ) ? 0 : 1;

		// Fields locked by constants are not rendered, so keep what is stored.
		if ( isset( $input['user'] ) ) {
			$out['user'] = sanitize_text_field( $input['user'] );
		} else {
			$out['user'] = $old['user'];
		}

		$pass = isset( $input['pass'] ) ? self::clean_secret( $input['pass'] ) : '';
		// A blank password field means "keep the saved one".
		$out['pass'] = '' !== $pass ? $pass : $old['pass'];

		$api_key        = isset( $input['api_key'] ) ? self::clean_secret( $input['api_key'] ) : '';
		$out['api_key'] = '' !== $api_key ? $api_key : $old['api_key'];
		if ( ! empty( $input['api_key_clear'] ) ) {
			$out['api_key'] = '';
		}

		$connection        = isset( $input['connection'] ) ? (string) $input['connection'] : '587';
		$out['connection'] = array_key_exists( $connection, self::connection_choices() ) ? $connection : '587';

		$from_email        = isset( $input['from_email'] ) ? sanitize_email( $input['from_email'] ) : '';
		$out['from_email'] = is_email( $from_email ) ? $from_email : '';
		$out['from_name']  = isset( $input['from_name'] ) ? sanitize_text_field( $input['from_name'] ) : '';

		$host        = isset( $input['host'] ) ? strtolower( trim( sanitize_text_field( $input['host'] ) ) ) : '';
		$valid_host  = (bool) preg_match( '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host );
		$out['host'] = ( $valid_host && self::DEFAULT_HOST !== $host ) ? $host : '';

		$limit            = isset( $input['log_limit'] ) ? absint( $input['log_limit'] ) : 100;
		$out['log_limit'] = max( 10, min( 1000, $limit ? $limit : 100 ) );

		return $out;
	}

	/**
	 * Clean a secret value without altering its characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean_secret( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
		return trim( (string) $value );
	}
}
