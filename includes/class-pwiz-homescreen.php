<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lets each administrator choose the WashProWizard Dashboard as their home screen in WordPress.
 *
 * When it is on for a person: signing in lands on the WashProWizard Dashboard (unless they were on their way somewhere
 * else, for example a link to another screen), and opening the main WordPress Dashboard (wp-admin) goes there too. The
 * WordPress Dashboard is still one click away ("Open the WordPress Dashboard"), and nothing is changed for anyone else.
 * The choice is saved per person (user meta), so one owner can have it and an editor does not.
 */
class PWiz_HomeScreen {

	const META   = 'pwiz_home_screen';
	const BYPASS = 'pwiz_wp_home';
	const ACTION = 'pwiz_home_screen';

	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'load-index.php', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile' ) );
	}

	public static function dashboard_url() {
		return admin_url( 'edit.php?post_type=pwiz_quote&page=' . PWiz_Dashboard::SLUG );
	}

	/** On for this person, and they are still allowed to open the WashProWizard Dashboard. */
	public static function enabled( $user_id ) {
		return $user_id > 0 && user_can( $user_id, 'manage_options' ) && '1' === (string) get_user_meta( $user_id, self::META, true );
	}

	/** Pure rule for the main WordPress Dashboard: should this visit be sent to WashProWizard? */
	public static function should_redirect( $user_id, array $query, $doing_ajax ) {
		return ! $doing_ajax && array() === $query && self::enabled( (int) $user_id );
	}

	public static function maybe_redirect() {
		$query = array_map( 'sanitize_key', array_keys( (array) wp_unslash( $_GET ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- only checks whether the address has any parameters; no value is read or changed.
		if ( ! self::should_redirect( get_current_user_id(), $query, function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			return;
		}
		wp_safe_redirect( self::dashboard_url() );
		exit;
	}

	/** After sign-in. A link to a specific screen is always honored; only the plain "go to wp-admin" case is changed. */
	public static function login_redirect( $to, $requested, $user ) {
		if ( ! ( $user instanceof WP_User ) || ! self::enabled( (int) $user->ID ) ) {
			return $to;
		}
		$plain = array( '', untrailingslashit( admin_url() ), untrailingslashit( admin_url( 'index.php' ) ) );
		if ( in_array( untrailingslashit( (string) $requested ), $plain, true ) ) {
			return self::dashboard_url();
		}
		return $to;
	}

	private static function link( $on ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&on=' . ( $on ? '1' : '0' ) ), self::ACTION );
	}

	/** The switch, shown at the top of the WashProWizard Dashboard. */
	public static function toggle() {
		$uid = get_current_user_id();
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wp = admin_url( 'index.php?' . self::BYPASS . '=1' );
		if ( self::enabled( $uid ) ) {
			echo '<p class="pwiz-start" style="margin:6px 0 14px">This is your start screen: you land here when you sign in and when you open the WordPress Dashboard. '
				. '<a href="' . esc_url( self::link( false ) ) . '">Use the WordPress Dashboard instead</a> &middot; <a href="' . esc_url( $wp ) . '">Open the WordPress Dashboard</a></p>';
			return;
		}
		echo '<p class="pwiz-start" style="margin:6px 0 14px"><a class="button" href="' . esc_url( self::link( true ) ) . '">Make this my start screen</a> '
			. '<span class="description">Sign in straight to this page instead of the WordPress Dashboard. You can switch back any time.</span></p>';
	}

	public static function handle() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$on = isset( $_GET['on'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['on'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		if ( $on ) {
			update_user_meta( get_current_user_id(), self::META, '1' );
		} else {
			delete_user_meta( get_current_user_id(), self::META );
		}
		wp_safe_redirect( self::dashboard_url() );
		exit;
	}

	/** The same choice on the person's own profile screen. */
	public static function profile_field( $user ) {
		if ( ! ( $user instanceof WP_User ) || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		echo '<h2>WashProWizard</h2><table class="form-table" role="presentation"><tr><th scope="row">Start screen</th><td><label><input type="checkbox" name="' . esc_attr( self::META ) . '" value="1" ' . checked( self::enabled( (int) $user->ID ), true, false ) . '> Open the WashProWizard Dashboard when I sign in and when I open the WordPress Dashboard</label></td></tr></table>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped above.
	}

	public static function save_profile( $user_id ) {
		if ( ! current_user_can( 'manage_options' ) || (int) $user_id !== get_current_user_id() ) {
			return;
		}
		// The profile form's own nonce, checked here too (WordPress also checks it before this action runs).
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'update-user_' . $user_id ) ) {
			return;
		}
		if ( ! empty( $_POST[ self::META ] ) ) {
			update_user_meta( $user_id, self::META, '1' );
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}
}
