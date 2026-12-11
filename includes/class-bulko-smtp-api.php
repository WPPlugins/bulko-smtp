<?php
/**
 * Optional Bulko API client (balance only).
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the credit balance. Only runs when the user clicks the button
 * and has saved an API key.
 */
final class Bulko_SMTP_API {

	const ENDPOINT = 'https://bulko.io/api/v1/account/balance';

	/**
	 * Fetch the balance.
	 *
	 * @return array {kind:string, ok:bool, error:string, credits:int, unlimited:bool}
	 */
	public static function fetch_balance() {
		$result = array(
			'kind'      => 'balance',
			'ok'        => false,
			'error'     => '',
			'credits'   => 0,
			'unlimited' => false,
		);

		$key = (string) Bulko_SMTP_Settings::get( 'api_key' );
		if ( '' === $key ) {
			$result['error'] = __( 'No API key is saved.', 'bulko-smtp' );
			return $result;
		}

		$response = wp_remote_get(
			self::ENDPOINT,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result['error'] = $response->get_error_message();
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 401 === $code ) {
			$result['error'] = __( 'Bulko did not accept this API key (401). Create a new key in the dashboard.', 'bulko-smtp' );
			return $result;
		}
		if ( 429 === $code ) {
			$result['error'] = __( 'Too many requests. Try again in a minute.', 'bulko-smtp' );
			return $result;
		}
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['balance'] ) || ! is_array( $data['balance'] ) ) {
			/* translators: %d: HTTP status code. */
			$result['error'] = sprintf( __( 'Unexpected answer from the Bulko API (HTTP %d).', 'bulko-smtp' ), $code );
			return $result;
		}

		$result['ok']        = true;
		$result['credits']   = isset( $data['balance']['email_credits'] ) ? (int) $data['balance']['email_credits'] : 0;
		$result['unlimited'] = ! empty( $data['balance']['unlimited'] );
		return $result;
	}
}
