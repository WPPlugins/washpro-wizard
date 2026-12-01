<?php
defined( 'ABSPATH' ) || exit;

/**
 * Email delivery checks. A quote tool is only as good as the emails it sends, so this keeps a short log of every email the plugin
 * sends (who it went to, in masked form, and whether WordPress handed it over), offers a "Send test email" button, and shows a
 * warning when no SMTP mail plugin seems to be set up (many hosts block or spam-folder PHP mail).
 *
 * "Sent" means WordPress handed the message to its mail system. It cannot prove the message reached an inbox, so the test email
 * says to check the inbox and the spam folder.
 */
class PWiz_MailCheck {

	const LOG = 'pwiz_mail_log';
	const MAX = 40;

	private static $mailer = '';
	private static $host   = '';
	private static $error  = '';

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'on_phpmailer' ), 99999 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ) );
		add_action( 'admin_post_pwiz_mail_test', array( __CLASS__, 'send_test' ) );
		add_action( 'admin_notices', array( __CLASS__, 'warn' ) );
	}

	public static function on_phpmailer( $m ) {
		self::$mailer = is_object( $m ) && isset( $m->Mailer ) ? (string) $m->Mailer : '';
		self::$host   = 'smtp' === self::$mailer && ! empty( $m->Host ) ? (string) $m->Host : '';
	}

	public static function on_failed( $err ) {
		self::$error = is_wp_error( $err ) ? $err->get_error_message() : '';
	}

	/** Call just before wp_mail(). */
	public static function begin() {
		self::$mailer = '';
		self::$host   = '';
		self::$error  = '';
	}

	/** Call just after wp_mail(): remember what happened. Returns the log entry. */
	public static function end( $to, $subject, $ok ) {
		$via = 'smtp' === self::$mailer ? 'SMTP' . ( '' !== self::$host ? ' (' . self::$host . ')' : '' ) : ( in_array( self::$mailer, array( 'mail', 'sendmail', 'qmail' ), true ) ? 'PHP mail' : '' );
		$e   = array(
			't'   => time(),
			'to'  => self::mask( $to ),
			's'   => mb_substr( wp_strip_all_tags( (string) $subject ), 0, 80 ),
			'ok'  => (bool) $ok,
			'via' => $via,
			'err' => $ok ? '' : mb_substr( self::$error, 0, 200 ),
		);
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, $e );
		update_option( self::LOG, array_slice( $log, 0, self::MAX ), false );
		return $e;
	}

	public static function mask( $email ) {
		$email = (string) $email;
		$at    = strrpos( $email, '@' );
		if ( false === $at || $at < 1 ) {
			return '***';
		}
		return mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	public static function log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/** Mail plugins that take over sending. */
	public static function known_plugins() {
		return array(
			'fluent-smtp/fluent-smtp.php'                           => 'FluentSMTP',
			'wp-mail-smtp/wp_mail_smtp.php'                         => 'WP Mail SMTP',
			'wp-mail-smtp-pro/wp_mail_smtp.php'                     => 'WP Mail SMTP',
			'post-smtp/postman-smtp.php'                            => 'Post SMTP',
			'easy-wp-smtp/easy-wp-smtp.php'                         => 'Easy WP SMTP',
			'smtp-mailer/main.php'                                  => 'SMTP Mailer',
			'mailgun/mailgun.php'                                   => 'Mailgun',
			'sendgrid-email-delivery-simplified/wpsendgrid.php'     => 'SendGrid',
			'wp-ses/wp-ses.php'                                     => 'WP SES',
			'brevo-for-woocommerce/brevo-for-woocommerce.php'       => 'Brevo',
			'mailin/sendinblue.php'                                 => 'Brevo',
			'suremails/suremails.php'                               => 'SureMails',
		);
	}

	/**
	 * What we can tell about sending. 'smtp' (a test or a send went through SMTP), 'plugin' (a mail plugin seems active),
	 * 'php_mail' (a send used PHP mail), or 'none' (nothing found). Only 'php_mail' and 'none' show the warning.
	 */
	public static function status() {
		$log = self::log();
		foreach ( $log as $e ) {
			if ( ! empty( $e['via'] ) ) {
				return 0 === strpos( $e['via'], 'SMTP' ) ? array( 'kind' => 'smtp', 'label' => 'Sending through ' . $e['via'] ) : array( 'kind' => 'php_mail', 'label' => 'The last email was sent with PHP mail' );
			}
		}
		$active = (array) get_option( 'active_plugins', array() );
		foreach ( self::known_plugins() as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				return array( 'kind' => 'plugin', 'label' => $name . ' is active' );
			}
		}
		if ( has_action( 'phpmailer_init' ) > 0 && has_action( 'phpmailer_init' ) !== false && self::other_phpmailer_hooks() ) {
			return array( 'kind' => 'plugin', 'label' => 'A mail plugin is set up' );
		}
		if ( has_filter( 'pre_wp_mail' ) ) {
			return array( 'kind' => 'plugin', 'label' => 'A mail plugin is set up' );
		}
		return array( 'kind' => 'none', 'label' => 'No SMTP mail plugin found' );
	}

	/** Is anything other than this plugin hooked to phpmailer_init? (That is how most SMTP plugins configure sending.) */
	private static function other_phpmailer_hooks() {
		global $wp_filter;
		if ( empty( $wp_filter['phpmailer_init'] ) ) {
			return false;
		}
		foreach ( $wp_filter['phpmailer_init']->callbacks as $prio => $cbs ) {
			foreach ( $cbs as $cb ) {
				$f = $cb['function'];
				if ( is_array( $f ) && isset( $f[0] ) && ( 'PWiz_MailCheck' === $f[0] || ( is_object( $f[0] ) && 'PWiz_MailCheck' === get_class( $f[0] ) ) ) ) {
					continue;
				}
				return true;
			}
		}
		return false;
	}

	public static function needs_warning() {
		$st = self::status();
		return (bool) apply_filters( 'pwiz_mail_warning', in_array( $st['kind'], array( 'none', 'php_mail' ), true ), $st );
	}

	/** The warning, on the plugin's own screens. */
	public static function warn() {
		if ( ! current_user_can( 'manage_options' ) || ! PWiz_AdminUI::is_ours() || ! self::needs_warning() ) {
			return;
		}
		$st  = self::status();
		$msg = 'none' === $st['kind']
			? 'No SMTP mail plugin was found, so WordPress is probably sending with PHP mail. Many hosts block it and many inboxes send it to spam, which can stop your quote alerts and customer emails.'
			: 'The last email was sent with PHP mail. Many hosts block it and many inboxes send it to spam, which can stop your quote alerts and customer emails.';
		echo '<div class="notice notice-warning"><p><strong>Email may not be delivered.</strong> ' . esc_html( $msg ) . ' Connect an SMTP mail plugin, then <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings&tab=company#pwiz-mail' ) ) . '">send a test email</a>.</p></div>';
	}

	/** The Send test email button and the recent-sends table, for the top of the Settings screen. */
	public static function panel() {
		$st = self::status();
		echo '<div class="pwiz-mailcheck" id="pwiz-mail" style="margin:12px 0 18px"><h2>Email delivery</h2>';
		echo '<p>' . esc_html( $st['label'] ) . '. ' . ( self::needs_warning() ? '<strong>' . esc_html( 'Quote emails may land in spam or not arrive.' ) . '</strong> ' : '' ) . 'The test email goes to the address you are signed in with.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pwiz_mail_test">';
		wp_nonce_field( 'pwiz_mail_test' );
		submit_button( 'Send test email', 'secondary', 'pwiz_mail_test_btn', false ); // A name of its own, so the page has one Save button with the id "submit".
		echo '</form>';
		$log = array_slice( self::log(), 0, 8 );
		if ( $log ) {
			echo '<div style="overflow-x:auto;max-width:100%"><table class="widefat striped" style="margin-top:12px;max-width:900px"><thead><tr><th>When</th><th>To</th><th>Subject</th><th>Result</th><th>Sent with</th></tr></thead><tbody>';
			foreach ( $log as $e ) {
				echo '<tr><td>' . esc_html( wp_date( 'F j, g:i a', (int) $e['t'] ) ) . '</td><td>' . esc_html( $e['to'] ) . '</td><td>' . esc_html( $e['s'] ) . '</td><td>' . ( $e['ok'] ? 'Sent' : esc_html( 'Failed' . ( $e['err'] ? ': ' . $e['err'] : '' ) ) ) . '</td><td>' . esc_html( '' !== $e['via'] ? $e['via'] : 'Unknown' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}

	public static function send_test() {
		check_admin_referer( 'pwiz_mail_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$u  = wp_get_current_user();
		$to = ( $u && is_email( $u->user_email ) ) ? $u->user_email : (string) get_option( 'admin_email' );
		$ok = PWiz_Mailer::mail(
			$to,
			'WashProWizard test email',
			'<p>This is a test email from WashProWizard on ' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '.</p><p>If you can read it, your quote alerts and customer emails can reach this inbox. If it landed in spam, mark it as not spam, and connect an SMTP mail plugin so the real emails do not.</p>',
			(string) PWiz_Settings::get( 'owner_email' )
		);
		$e   = self::log() ? self::log()[0] : array( 'via' => '', 'err' => '' );
		$via = ! empty( $e['via'] ) ? $e['via'] : 'a method WordPress did not name';
		$msg = $ok
			? 'Test email handed to WordPress mail for ' . $to . ', sent with ' . $via . '. Check that inbox now, and the spam folder. "Handed over" is not the same as "delivered".'
			: 'The test email could not be sent to ' . $to . '. ' . ( ! empty( $e['err'] ) ? 'WordPress said: ' . $e['err'] : 'WordPress gave no reason.' ) . ' Connect an SMTP mail plugin and try again.';
		set_transient( 'pwiz_mail_test', array( 'ok' => (bool) $ok, 'msg' => $msg ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings&tab=company#pwiz-mail' ) );
		exit;
	}
}
