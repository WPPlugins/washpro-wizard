<?php
defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes form input once, where it is received, before any of it reaches plugin code or a filter.
 */
class PWiz_Input {

	/**
	 * Cleans a posted value of any depth. Strings keep their line breaks (sanitize_textarea_field) and lose tags; keys that are not
	 * plain letters, digits, dashes or underscores are dropped; anything that is not a string, number or array becomes ''.
	 * Callers still validate each field for its own meaning (a size from the allowed list, a number, an email address).
	 *
	 * @param mixed $value Raw value, already unslashed.
	 * @return array|string
	 */
	public static function clean( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( ! is_int( $k ) && ! preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', (string) $k ) ) {
					continue;
				}
				$out[ $k ] = self::clean( $v );
			}
			return $out;
		}
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}

	/**
	 * Every posted field, unslashed and cleaned. Call it only after the request has been authorized: a nonce plus a capability check
	 * for admin screens, or a nonce plus the secret link token for the owner's and customer's private pages.
	 *
	 * @return array
	 */
	public static function post() {
		return isset( $_POST ) && is_array( $_POST ) ? self::clean( wp_unslash( $_POST ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- callers verify the nonce first (see the docblock); sanitized by clean().
	}
}
