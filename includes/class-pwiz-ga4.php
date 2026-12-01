<?php
defined( 'ABSPATH' ) || exit;

/**
 * Google Analytics 4 in the free plugin: browser events only, and only when the site owner opts in
 * (Settings > Google Analytics 4 > "Send form and call events to my Google Analytics", off by default).
 * The browser events are added to the Google tag that is already on the site; this plugin never loads
 * Google scripts and never sends anything from wp-admin. Server-side events (Measurement Protocol) are
 * not part of the free plugin.
 */
class PWiz_GA4 {

	public static function init() {
	}

	/** The events the plugin sends. The browser sends the first group while a visitor uses the form; this site sends the second group. */
	public static function events() {
		return array(
			'From the visitor\'s browser' => array(
				'quote_started'       => 'The visitor began the form. Sent once per visit.',
				'address_entered'     => 'The visitor finished the address step.',
				'quote_step'          => 'The visitor moved to another step. Contains step_number, step_name, customer_type (residential or commercial), direction (forward or back) and total_steps.',
				'quote_step_back'     => 'The visitor went back a step. Contains the same details as quote_step.',
				'quote_abandon'       => 'The visitor started the form and left before sending it (on phones, switching to another app also counts). Sent once per visit. Contains last_step_name, step_number, customer_type and total_steps.',
				'services_selected'   => 'The visitor chose services. Contains services (a comma-separated list), and frequency for Commercial requests.',
				'lead_captured'       => 'The request was sent. Contains the estimate value, currency, customer_type and a lead score for Commercial requests. Mark this one as a key event.',
				'call_click'          => 'The visitor clicked a phone number link. Contains the page, and the campaign source when there is one.',
			),
			'From this site, after the visitor has left (WashPro Wizard Premium only)' => array(
				'quote_approved'      => 'You approved and sent a quote. Contains quote_id and value.',
				'quote_accepted'      => 'The customer accepted. Contains quote_id and value.',
				'quote_declined'      => 'The customer declined (Premium follow-up). Contains quote_id and value.',
				'bid_sent'            => 'You sent a Commercial bid. Contains quote_id and the yearly value.',
				'quote_followup_sent' => 'A follow-up email went out (Premium). Contains quote_id and step.',
			),
		);
	}

	/** Server-side events are a Premium feature; the free plugin sends nothing from the server. */
	public static function configured() {
		return (bool) apply_filters( 'pwiz_ga4_server_configured', false );
	}

	/** Hands a server-side event to Premium, if it is installed and licensed. The free plugin itself sends nothing. */
	public static function send( $quote_id, $event, $extra = array() ) {
		do_action( 'pwiz_ga4_server_send', $quote_id, $event, $extra );
	}

	/** The Analytics section at the top of the Settings screen. */
	public static function panel() {
		echo '<div class="pwiz-ga4check" id="pwiz-ga4" style="margin:12px 0 18px"><h2>Analytics events</h2>';
		echo '<p>' . ( PWiz_Form::ga_on() ? 'On: the quote form adds events to the Google Analytics or Tag Manager tag already on your site, except for visitors who send Do Not Track or Global Privacy Control.' : 'Off. Nothing is sent to Google Analytics. To turn it on, tick "Send form and call events to my Google Analytics" under Google Analytics 4 below.' ) . '</p>';
		do_action( 'pwiz_ga4_panel' );
		echo '<details style="margin-top:10px"><summary><strong>Event names and what each one contains</strong></summary>';
		foreach ( self::events() as $group => $list ) {
			echo '<h3>' . esc_html( $group ) . '</h3><div style="overflow-x:auto;max-width:100%"><table class="widefat striped" style="max-width:900px"><tbody>';
			foreach ( $list as $name => $what ) {
				echo '<tr><td style="width:200px"><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( $what ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</details></div>';
	}

	/** Session id from a _ga_<ID> cookie value (GS1 and GS2 formats). */
	public static function parse_session_id( $cookie ) {
		if ( preg_match( '/^GS1\.\d+\.(\d+)\./', $cookie, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/\.s(\d+)\$/', $cookie, $m ) ) {
			return $m[1];
		}
		return '';
	}
}
