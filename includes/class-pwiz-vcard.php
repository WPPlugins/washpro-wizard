<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Add to contacts": a vCard (.vcf) file with the customer's name, phone, email, property address and a note naming the
 * services and the quote number. Two ways in, both private:
 * - the owner alert email: a no-login link with its own long random token that expires with the other owner links;
 * - the quote screen in WordPress: a download for administrators, checked with a nonce.
 * The file holds only what the customer typed into the form. Nothing new is collected.
 */
class PWiz_VCard {

	const ACTION = 'vcard';

	public static function init() {
		add_filter( 'pwiz_public_actions', array( __CLASS__, 'public_action' ) );
		add_action( 'pwiz_public_action_' . self::ACTION, array( __CLASS__, 'serve_public' ), 10, 2 );
		add_action( 'admin_post_pwiz_vcard', array( __CLASS__, 'serve_admin' ) );
	}

	public static function public_action( $actions ) {
		$actions[] = self::ACTION;
		return $actions;
	}

	/** A fresh private link for the owner alert email. */
	public static function token_url( $id ) {
		$ttl = max( 1, (int) PWiz_Settings::get( 'token_ttl_days' ) );
		return PWiz_Tokens::url( $id, self::ACTION, PWiz_Tokens::create( $id, self::ACTION, $ttl ) );
	}

	/** The download link on the quote screen (administrators only). */
	public static function admin_url( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_vcard&quote=' . (int) $id ), 'pwiz_vcard_' . (int) $id );
	}

	/** Called by PWiz_Actions after the token has been checked. A wrong or expired token never reaches here. */
	public static function serve_public( $id, $token ) {
		self::send( (int) $id );
	}

	public static function serve_admin() {
		$id = isset( $_GET['quote'] ) ? absint( $_GET['quote'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked on the next line.
		check_admin_referer( 'pwiz_vcard_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'washpro-wizard' ), 403 );
		}
		self::send( $id );
	}

	/** vCard 3.0 text escaping: backslash, comma, semicolon and line breaks. */
	public static function esc( $v ) {
		$v = str_replace( array( '\\', ',', ';' ), array( '\\\\', '\\,', '\\;' ), (string) $v );
		return str_replace( array( "\r\n", "\r", "\n" ), '\\n', $v );
	}

	/** Long lines are folded at 75 bytes without splitting a character, as the vCard format asks. */
	public static function fold( $line ) {
		$out = '';
		$cur = '';
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			if ( strlen( $cur . $ch ) > 75 ) {
				$out .= $cur . "\r\n ";
				$cur  = '';
			}
			$cur .= $ch;
		}
		return $out . $cur . "\r\n";
	}

	/** The card itself. */
	public static function build( $id ) {
		$q     = PWiz_CPT::data( $id );
		$com   = get_post_meta( $id, '_pwiz_commercial', true );
		$com   = is_array( $com ) ? $com : array();
		$name  = trim( preg_replace( '/\s+/u', ' ', (string) $q['name'] ) );
		$parts = '' === $name ? array() : explode( ' ', $name );
		$last  = count( $parts ) > 1 ? array_pop( $parts ) : '';
		$first = implode( ' ', $parts );
		$tel   = preg_replace( '/[^0-9+]/', '', (string) $q['phone'] );
		$svc   = PWiz_Mailer::ack_services( $id, $q );
		$shop  = (string) PWiz_Settings::get( 'business_name' );
		$note  = trim( ( '' !== $svc ? 'Services: ' . $svc . '. ' : '' ) . 'Quote #' . (int) $id . ( '' !== $shop ? ' (' . $shop . ')' : '' ) . '.' );

		$lines   = array( 'BEGIN:VCARD', 'VERSION:3.0' );
		$lines[] = 'N;CHARSET=UTF-8:' . self::esc( $last ) . ';' . self::esc( $first ) . ';;;';
		$lines[] = 'FN;CHARSET=UTF-8:' . self::esc( '' !== $name ? $name : 'Quote #' . (int) $id );
		if ( ! empty( $com['company'] ) ) {
			$lines[] = 'ORG;CHARSET=UTF-8:' . self::esc( $com['company'] );
		}
		if ( '' !== $tel ) {
			$lines[] = 'TEL;TYPE=CELL:' . self::esc( $tel );
		}
		if ( is_email( $q['email'] ) ) {
			$lines[] = 'EMAIL;TYPE=INTERNET:' . self::esc( $q['email'] );
		}
		if ( '' !== trim( (string) $q['address'] ) ) {
			// The form keeps the address as one line, so it goes in the street part; phones show it in full and can map it.
			$lines[] = 'ADR;TYPE=HOME;CHARSET=UTF-8:;;' . self::esc( $q['address'] ) . ';;;;';
		}
		$lines[] = 'NOTE;CHARSET=UTF-8:' . self::esc( $note );
		$lines[] = 'END:VCARD';
		$out     = '';
		foreach ( $lines as $l ) {
			$out .= self::fold( $l );
		}
		return $out;
	}

	/** A safe file name from the customer's name. */
	public static function filename( $id ) {
		$q    = PWiz_CPT::data( $id );
		$base = sanitize_file_name( remove_accents( (string) $q['name'] ) );
		return ( '' !== $base ? $base : 'quote-' . (int) $id ) . '.vcf';
	}

	private static function send( $id ) {
		if ( 'pwiz_quote' !== get_post_type( $id ) ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/vcard; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $id ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::build( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- a vCard file, escaped by self::esc().
		exit;
	}
}
