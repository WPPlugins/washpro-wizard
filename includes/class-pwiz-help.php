<?php
defined( 'ABSPATH' ) || exit;

/**
 * The Help screen inside the plugin, so the Help link always opens a page that loads. Articles are kept as plain files in
 * includes/help/. The Connect Google Analytics 4 article was rewritten in 0.5.15 for the opt-in (originally approved by Rob on 11/02/2026); the list of event names is filled in
 * from the plugin's own list, so it cannot drift from what the plugin sends.
 */
class PWiz_Help {

	const SLUG = 'washprowizard-help';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=pwiz_quote', 'WashProWizard help', 'Help', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function url() {
		return admin_url( 'edit.php?post_type=pwiz_quote&page=' . self::SLUG );
	}

	private static function events_html() {
		$h = '';
		foreach ( PWiz_GA4::events() as $group => $list ) {
			$h .= '<p><strong>' . esc_html( $group ) . '</strong></p><ul>';
			foreach ( $list as $name => $what ) {
				$h .= '<li><code>' . esc_html( $name ) . '</code>: ' . esc_html( $what ) . '</li>';
			}
			$h .= '</ul>';
		}
		return $h;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$file = PWIZ_DIR . 'includes/help/ga4-article.php';
		$ga4  = is_readable( $file ) ? (string) include $file : '';
		$ga4  = str_replace( '{{EVENTS}}', self::events_html(), $ga4 );
		$kses = array(
			'h2' => array(), 'h3' => array(), 'p' => array(), 'ol' => array(), 'ul' => array(), 'li' => array(), 'strong' => array(), 'code' => array(), 'a' => array( 'href' => true ),
		);
		echo '<div class="wrap pwiz-help" style="max-width:860px"><h1>WashProWizard help</h1>';
		echo '<p>On this page: <a href="#pwiz-help-save">Saving your settings</a> &middot; <a href="#pwiz-help-funnels">The Dashboard funnels</a> &middot; <a href="#pwiz-help-email">Email</a> &middot; <a href="#pwiz-help-copies">Updating or removing an old copy</a> &middot; <a href="#pwiz-help-ga4">Connect Google Analytics 4</a></p>';

		echo '<div id="pwiz-help-save"><h2>Saving your settings</h2>';
		echo '<p>When you click Save Changes, a green banner at the top of the page says Settings saved. If a value is not valid, for example an email address that is not an email address, a red banner names it and keeps the old value. The setup wizard shows a banner after every step in the same way, and so do the screens where you send a quote or a bid.</p></div>';

		echo '<div id="pwiz-help-funnels"><h2>The Dashboard funnels</h2>';
		echo '<p>The Dashboard shows a funnel only for the kinds of customer you serve, because Residential and Commercial customers go through different steps. If you serve Residential customers only, you see only the Residential funnel. If you serve Commercial customers only, you see only the Commercial funnel. If you serve both, you see both, with buttons to show All requests, Residential or Commercial. Change who you serve under Settings, Who you serve.</p></div>';

		echo '<div id="pwiz-help-email"><h2>Email</h2>';
		echo '<p>WashProWizard sends an alert to you, and an instant reply to the customer, whenever a request comes in. Under Settings, Email delivery, the Send test email button sends a message to the address you are signed in with and says whether WordPress handed it over, and how. If no SMTP mail plugin is set up, a warning shows, because many hosts block plain PHP mail and many inboxes send it to spam.</p></div>';

		// 0.5.11, copy approved by Rob on 11/08/2026.
		echo '<div id="pwiz-help-copies"><h2>Updating or removing an old copy</h2>';
		echo '<h3>Updating to a new version</h3>';
		echo '<p>Upload the new zip under Plugins, Add New, Upload Plugin, then click <strong>Replace current with uploaded</strong>. Your quotes and settings stay put.</p>';
		echo '<h3>Removing an old or extra copy</h3>';
		echo '<p>WashPro Wizard Free and Premium share the same quotes and settings. Before you delete any copy, open <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings&tab=company#pwiz_delete_data' ) ) . '">Settings, Your data</a> and make sure <strong>Delete all WashProWizard data when the plugin is deleted</strong> is off. If it is on, deleting any copy erases your quotes and settings for every copy.</p>';
		echo '<p>Moving from Free to Premium? Install and activate Premium first, check that your quotes are there, and then delete Free.</p></div>';

		echo '<div id="pwiz-help-ga4">' . wp_kses( $ga4, $kses ) . '</div>';
		echo '<p class="description">Version ' . esc_html( PWIZ_VERSION ) . ', build ' . esc_html( PWIZ_BUILD ) . ' (' . esc_html( PWIZ_EDITION ) . ').</p></div>';
	}
}
