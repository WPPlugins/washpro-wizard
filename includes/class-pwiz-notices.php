<?php
defined( 'ABSPATH' ) || exit;

/**
 * Banners at the top of the plugin's own screens after something is saved or sent. A save that redirects (the setup wizard, sending a
 * quote, saving a bid) cannot show a message on the page it left, so the message is kept for a couple of minutes and shown on the next
 * plugin screen the same person opens. Success is green, a save that did not go through is red.
 */
class PWiz_Notices {

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'show' ) );
	}

	private static function key() {
		return 'pwiz_flash_' . (int) get_current_user_id();
	}

	/** @param string $type 'success' or 'error'. */
	public static function flash( $type, $message ) {
		$list   = get_transient( self::key() );
		$list   = is_array( $list ) ? $list : array();
		$list[] = array( 't' => 'error' === $type ? 'error' : 'success', 'm' => (string) $message );
		set_transient( self::key(), array_slice( $list, -5 ), 2 * MINUTE_IN_SECONDS );
	}

	public static function show() {
		if ( ! PWiz_AdminUI::is_ours() ) {
			return;
		}
		$list = get_transient( self::key() );
		if ( ! is_array( $list ) || ! $list ) {
			return;
		}
		delete_transient( self::key() );
		foreach ( $list as $n ) {
			printf( '<div class="notice notice-%s is-dismissible pwiz-notice" role="%s"><p>%s</p></div>', esc_attr( $n['t'] ), 'error' === $n['t'] ? 'alert' : 'status', esc_html( $n['m'] ) );
		}
	}
}
