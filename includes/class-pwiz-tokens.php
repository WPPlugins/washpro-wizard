<?php
defined( 'ABSPATH' ) || exit;

/**
 * One-quote, one-action tokens for no-login links.
 * Only a SHA-256 hash is stored; the raw token exists only in the email.
 * Several tokens per action can be live at once (a later email never breaks an earlier link).
 */
class PWiz_Tokens {

	const META = '_pwiz_tokens';

	private static function load( $quote_id ) {
		$tokens = get_post_meta( $quote_id, self::META, true );
		return is_array( $tokens ) ? $tokens : array();
	}

	/** Create a token for an action. Returns the raw token. Keeps up to four older live tokens. */
	public static function create( $quote_id, $action, $ttl_days ) {
		$raw    = bin2hex( random_bytes( 32 ) );
		$tokens = self::load( $quote_id );
		$now    = time();
		$list   = isset( $tokens[ $action ] ) && is_array( $tokens[ $action ] ) ? $tokens[ $action ] : array();
		$list   = array_values(
			array_filter(
				$list,
				function ( $t ) use ( $now ) {
					return is_array( $t ) && ! empty( $t['hash'] ) && empty( $t['used'] ) && (int) $t['exp'] > $now;
				}
			)
		);
		$list   = array_slice( $list, -4 );
		$list[] = array(
			'hash' => hash( 'sha256', $raw ),
			'exp'  => $now + (int) $ttl_days * DAY_IN_SECONDS,
			'used' => false,
		);
		$tokens[ $action ] = $list;
		update_post_meta( $quote_id, self::META, $tokens );
		return $raw;
	}

	public static function valid( $quote_id, $action, $raw ) {
		if ( ! is_string( $raw ) || ! preg_match( '/^[a-f0-9]{64}$/', $raw ) ) {
			return false;
		}
		$tokens = self::load( $quote_id );
		if ( empty( $tokens[ $action ] ) || ! is_array( $tokens[ $action ] ) ) {
			return false;
		}
		$hash = hash( 'sha256', $raw );
		$now  = time();
		foreach ( $tokens[ $action ] as $t ) {
			if ( is_array( $t ) && empty( $t['used'] ) && (int) $t['exp'] >= $now && hash_equals( (string) $t['hash'], $hash ) ) {
				return true;
			}
		}
		return false;
	}

	public static function revoke( $quote_id, $actions ) {
		$tokens = self::load( $quote_id );
		foreach ( (array) $actions as $a ) {
			if ( ! empty( $tokens[ $a ] ) && is_array( $tokens[ $a ] ) ) {
				foreach ( $tokens[ $a ] as $i => $t ) {
					$tokens[ $a ][ $i ]['used'] = true;
				}
			}
		}
		update_post_meta( $quote_id, self::META, $tokens );
	}

	public static function url( $quote_id, $action, $raw ) {
		return add_query_arg(
			array(
				'pwiz_action' => $action,
				'pwiz_q'      => (int) $quote_id,
				'pwiz_t'      => $raw,
			),
			home_url( '/' )
		);
	}
}
