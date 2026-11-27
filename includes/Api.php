<?php
/**
 * HTTP client for the DigiMail API.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to api.digimail.vn over HTTPS.
 */
final class Api {

	/**
	 * Calls the API.
	 *
	 * @param string     $method  GET or POST.
	 * @param string     $path    Path such as /v1/wp/status.
	 * @param array|null $body    JSON body.
	 * @param bool       $auth    Send the site key.
	 * @param int        $timeout Seconds.
	 * @return array{ok:bool,code:int,data:array,error:string,retry:bool,body?:string}
	 */
	public static function request( $method, $path, $body = null, $auth = true, $timeout = 15 ) {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'DigiMail-SMTP/' . DIGIMAIL_SMTP_VERSION . '; WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
		);
		if ( $auth ) {
			$headers['Authorization'] = 'Bearer ' . Options::token();
		}
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( Options::api_base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'data'  => array(),
				/* translators: %s: network error. */
				'error' => sprintf( __( 'Could not reach DigiMail: %s', 'digimail-smtp' ), $response->get_error_message() ),
				'retry' => true,
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		$data = is_array( $data ) ? $data : array();
		$ok   = $code >= 200 && $code < 300;
		$msg  = '';
		if ( ! $ok ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : sprintf(
				/* translators: %d: HTTP status. */
				__( 'DigiMail returned HTTP error %d.', 'digimail-smtp' ),
				$code
			);
		}
		if ( 401 === $code && $auth && Options::connected() ) {
			// The key was revoked on digimail.vn.
			update_option( 'digimail_smtp_revoked', time(), false );
		}
		return array(
			'ok'    => $ok,
			'code'  => $code,
			'data'  => $data,
			'error' => $msg,
			'body'  => $raw,
			'retry' => 0 === $code || 429 === $code || $code >= 500,
		);
	}

	/**
	 * GET with the site key.
	 *
	 * @param string $path  Path.
	 * @param array  $query Query string.
	 * @return array
	 */
	public static function get( $path, array $query = array() ) {
		if ( $query ) {
			$path .= '?' . http_build_query( $query );
		}
		return self::request( 'GET', $path );
	}

	/**
	 * POST with the site key.
	 *
	 * @param string $path Path.
	 * @param array  $body Body.
	 * @return array
	 */
	public static function post( $path, array $body = array() ) {
		return self::request( 'POST', $path, $body );
	}

	/**
	 * Refreshes the cached status (sender, quota).
	 *
	 * @return array Result of the call.
	 */
	public static function refresh_status() {
		$r = self::get( '/v1/wp/status' );
		if ( $r['ok'] ) {
			Options::set_status( $r['data'] );
			delete_option( 'digimail_smtp_revoked' );
		}
		return $r;
	}
}
