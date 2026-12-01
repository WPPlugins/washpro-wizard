<?php
defined( 'ABSPATH' ) || exit;

/**
 * A slim reminder to review the plugin on WordPress.org, in both the free and Premium plugins.
 *
 * Shown only on WashProWizard's own admin screens, only to administrators, and only after two weeks of use and at least
 * five quote requests. "Maybe later" waits 30 days; "I already did" and "Leave a review" stop it for good.
 */
class PWiz_Review {

	const OPTION    = 'pwiz_review';
	const INSTALLED = 'pwiz_installed_at';
	const AFTER     = 14 * DAY_IN_SECONDS;
	const MIN_QUOTES = 5;
	const SNOOZE    = 30 * DAY_IN_SECONDS;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'stamp' ) );
		add_action( 'admin_notices', array( __CLASS__, 'bar' ) );
		add_action( 'admin_post_pwiz_review', array( __CLASS__, 'handle' ) );
	}

	public static function review_url() {
		return (string) apply_filters( 'pwiz_review_url', defined( 'PWIZ_REVIEW_URL' ) ? PWIZ_REVIEW_URL : 'https://wordpress.org/support/plugin/washprowizard/reviews/#new-post' );
	}

	/** Remember when the plugin was first used. */
	public static function stamp() {
		if ( ! get_option( self::INSTALLED ) ) {
			add_option( self::INSTALLED, time(), '', false );
		}
	}

	/** Pure: should the bar be shown? $state is the saved choice, if any. */
	public static function eligible( $installed, $quotes, $state, $now ) {
		if ( (int) $installed <= 0 || $now - (int) $installed < self::AFTER || (int) $quotes < self::MIN_QUOTES ) {
			return false;
		}
		$state = is_array( $state ) ? $state : array();
		if ( in_array( $state['state'] ?? '', array( 'done', 'never' ), true ) ) {
			return false;
		}
		return 'later' !== ( $state['state'] ?? '' ) || $now >= (int) ( $state['until'] ?? 0 );
	}

	/** Pure: the saved choice after a click. */
	public static function next_state( $choice, $now ) {
		if ( 'later' === $choice ) {
			return array( 'state' => 'later', 'until' => $now + self::SNOOZE );
		}
		return array( 'state' => 'review' === $choice ? 'done' : 'never', 'until' => 0 );
	}

	private static function on_our_screen() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && ( 'pwiz_quote' === $s->post_type || false !== strpos( (string) $s->id, 'washprowizard' ) );
	}

	private static function link( $choice ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_review&choice=' . $choice ), 'pwiz_review' );
	}

	public static function bar() {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_our_screen() ) {
			return;
		}
		$n = count( (array) get_posts( array( 'post_type' => 'pwiz_quote', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => self::MIN_QUOTES, 'no_found_rows' => true ) ) );
		if ( ! self::eligible( (int) get_option( self::INSTALLED, 0 ), $n, get_option( self::OPTION, array() ), time() ) ) {
			return;
		}
		echo '<div class="notice notice-info pwiz-review" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px"><p style="margin:.6em 0"><strong>Enjoying WashProWizard?</strong> A quick review on WordPress.org helps other pressure washers find it.</p>'
			. '<span><a class="button button-primary" href="' . esc_url( self::link( 'review' ) ) . '" target="_blank" rel="noopener">Leave a review</a> '
			. '<a class="button" href="' . esc_url( self::link( 'later' ) ) . '">Maybe later</a> '
			. '<a href="' . esc_url( self::link( 'never' ) ) . '">I already did</a></span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped above.
	}

	public static function handle() {
		check_admin_referer( 'pwiz_review' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		if ( ! in_array( $choice, array( 'review', 'later', 'never' ), true ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		update_option( self::OPTION, self::next_state( $choice, time() ), false );
		if ( 'review' === $choice ) {
			wp_redirect( self::review_url() ); // phpcs:ignore WordPress.Security.SafeRedirect -- a fixed address set by the plugin, never from a visitor.
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=pwiz_quote' ) );
		exit;
	}
}
