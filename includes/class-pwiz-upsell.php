<?php
defined( 'ABSPATH' ) || exit;

/**
 * Blurred previews of Premium features, shown only in the free plugin and only on WashProWizard's own admin screens.
 *
 * Each preview is a static picture made of sample text (no customer data, no features, nothing locked), with a link to
 * the pricing page. Every preview can be hidden with one click, and hiding is remembered per person. Nothing here runs
 * once Premium is installed, and nothing is shown to visitors.
 */
class PWiz_Upsell {

	const HIDDEN = 'pwiz_upsell_hidden';

	private static $styled = false;

	/** True when Premium is not active: in the free plugin, or in a Premium build without an active license. */
	public static function is_free() {
		return ! ( class_exists( 'PWiz_License' ) && PWiz_License::licensed() );
	}

	public static function hidden() {
		return (bool) get_user_meta( get_current_user_id(), self::HIDDEN, true );
	}

	public static function active() {
		return is_admin() && self::is_free() && ! self::hidden() && current_user_can( 'manage_options' );
	}

	public static function init() {
		if ( ! self::is_free() ) {
			return;
		}
		// 0.5.13 (WordPress.org guideline 11): Premium previews appear in two places only, both inside this plugin's own screens:
		// the bottom of the Dashboard and the bottom of Settings. "Hide Premium previews" removes both for good, for that user.
		add_action( 'pwiz_dashboard_after', array( __CLASS__, 'show_dashboard' ) );
		add_action( 'pwiz_settings_after_form', array( __CLASS__, 'show_settings' ) );
		add_action( 'admin_post_pwiz_upsell_hide', array( __CLASS__, 'handle_hide' ) );
		add_action( 'admin_post_pwiz_upsell_show', array( __CLASS__, 'handle_show' ) );
	}

	public static function upgrade_url( $key ) {
		$base = (string) apply_filters( 'pwiz_upgrade_url', defined( 'PWIZ_UPGRADE_URL' ) ? PWIZ_UPGRADE_URL : 'https://washprowizard.com/pricing/' );
		return add_query_arg( array( 'utm_source' => 'plugin', 'utm_medium' => 'preview', 'utm_campaign' => sanitize_key( $key ) ), $base ) . '#compare';
	}

	/** The words for each preview. */
	public static function copy( $key ) {
		$c = array(
			'dashboard' => array( 'See how you are trending', 'Premium compares every number with the previous period, and adds "Customer opened the quote" and "Booked a day" to your funnel.' ),
			'export'    => array( 'Export your clients, proposals and a full backup', 'Premium adds a client list, proposals and bids, line items, a complete backup file, and a spreadsheet emailed to you every week or month.' ),
			'settings'  => array( 'More ways to win and keep jobs', 'Premium adds satellite measuring and automatic pricing, Housecall Pro and Jobber connections, follow-up emails, online booking, advanced customization and branded emails.' ),
			'bid'       => array( 'Bid several properties at once', 'Premium lets one bid cover up to 25 properties, each with its own prices and subtotal, and adds a PDF download of every bid and quote.' ),
			'quote'     => array( 'Photo reports and online booking', 'Premium lets you send before-and-after photos after a job, and lets customers choose a day.' ),
		);
		return $c[ $key ] ?? array( '', '' );
	}

	/* ---------------- The pictures (sample text only) ---------------- */

	private static function cards( array $rows ) {
		$h = '<div style="display:flex;flex-wrap:wrap;gap:10px">';
		foreach ( $rows as $r ) {
			$h .= '<div class="pwiz-mk-card"><div style="font-size:24px;font-weight:600">' . esc_html( $r[0] ) . '</div><div>' . esc_html( $r[1] ) . '</div><div style="color:#1a7f37;font-size:12px">' . esc_html( $r[2] ) . '</div></div>';
		}
		return $h . '</div>';
	}

	private static function bars( array $rows ) {
		$h = '';
		foreach ( $rows as $r ) {
			$h .= '<div style="display:flex;align-items:center;gap:10px;margin:8px 0"><div style="width:190px">' . esc_html( $r[0] ) . '</div><div style="flex:1;background:#e5e7eb;border-radius:4px"><div style="height:16px;border-radius:4px;background:#2271b1;width:' . (int) $r[1] . '%"></div></div><div style="width:30px;text-align:right">' . esc_html( $r[2] ) . '</div></div>';
		}
		return $h;
	}

	private static function field( $label, $value ) {
		return '<div style="margin:8px 0"><div style="font-weight:600">' . esc_html( $label ) . '</div><div class="pwiz-mk-field">' . esc_html( $value ) . '</div></div>';
	}

	private static function group( $title, $inner ) {
		return '<div style="border:1px solid #ccd0d4;border-radius:6px;padding:10px 12px;margin:0 0 10px"><div style="font-weight:700;margin-bottom:4px">' . esc_html( $title ) . '</div>' . $inner . '</div>';
	}

	private static function mock( $key ) {
		switch ( $key ) {
			case 'dashboard':
				return self::cards( array( array( '24', 'Requests', '+6 vs the previous 30 days' ), array( '18', 'Quotes sent', '+3 vs the previous 30 days' ), array( '7', 'Accepted or won', '+2 vs the previous 30 days' ), array( '$2,450', 'Won value', '+$600 vs the previous 30 days' ) ) )
					. '<div style="margin-top:12px">' . self::bars( array( array( 'Quote sent', 100, '18' ), array( 'Customer opened the quote', 83, '15' ), array( 'Quote accepted', 39, '7' ), array( 'Booked a day', 28, '5' ) ) ) . '</div>';
			case 'export':
				return '<div style="display:flex;flex-wrap:wrap;gap:8px"><span class="pwiz-mk-btn">Clients (CSV)</span><span class="pwiz-mk-btn">Proposals and bids (CSV)</span><span class="pwiz-mk-btn">Proposal line items (CSV)</span><span class="pwiz-mk-btn">Everything (JSON backup)</span></div>'
					. self::field( 'Email me a spreadsheet', 'Every Monday' ) . '<div>One row per client, with requests, accepted jobs and where they came from.</div>';
			case 'settings':
				return self::group( 'Satellite analysis', self::field( 'Turn on satellite analysis', 'On' ) . self::field( 'Price house and roof washes automatically', 'On' ) )
					. self::group( 'Follow-up', self::field( 'Send automatic follow-ups', 'On' ) . self::field( 'Earliest send hour', '8' ) )
					. self::group( 'Online booking', self::field( 'Work on', 'Mon  Tue  Wed  Thu  Fri' ) . self::field( 'Jobs you can take per window', '2' ) )
					. self::group( 'Advanced customization', self::field( 'Font', 'Theme default' ) . self::field( 'Email logo', 'https://example.com/logo.png' ) );
			case 'bid':
				return self::group( 'Property 1: Main office', self::field( 'Address', '400 Oak Ave' ) . self::field( 'Sidewalks and entrances', '$250 x 12 visits' ) )
					. self::group( 'Property 2: North building', self::field( 'Address', '12 Elm St' ) . self::field( 'Dumpster pads', '$90 x 12 visits' ) )
					. '<div><strong>Subtotal for Main office: $3,000 a year</strong></div>';
			case 'quote':
				return '<div style="font-weight:700">Photo reports</div><div style="display:flex;gap:8px;margin:6px 0"><div class="pwiz-mk-photo">Before</div><div class="pwiz-mk-photo">After</div></div><div style="font-weight:700;margin-top:8px">Booking</div><div>Thursday, November 5, Morning (8 to 12)</div>';
		}
		return '';
	}

	/* ---------------- The panel ---------------- */

	private static function styles() {
		if ( self::$styled ) {
			return '';
		}
		self::$styled = true;
		return PWiz_Assets::css( 'upsell', '.pwiz-upsell{position:relative;margin:20px 0;border:1px solid #c3c4c7;border-radius:8px;overflow:hidden;background:#fff;max-width:980px}'
			. '.pwiz-upsell .mock{filter:blur(5px);padding:16px;pointer-events:none;user-select:none;min-height:170px;color:#1d2327}'
			. '.pwiz-upsell .cta{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:16px;text-align:center;background:rgba(255,255,255,.62)}'
			. '.pwiz-upsell .cta strong{font-size:16px;color:#1d2327}.pwiz-upsell .cta span.d{max-width:560px;color:#1d2327}'
			. '.pwiz-upsell .tag{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#1d2327;background:#f0c33c;border-radius:3px;padding:2px 6px}'
			. '.pwiz-upsell .hide{font-size:12px}.pwiz-mk-card{border:1px solid #ccd0d4;border-radius:6px;padding:10px 14px;min-width:150px}'
			. '.pwiz-mk-btn{display:inline-block;border:1px solid #2271b1;color:#2271b1;border-radius:3px;padding:4px 10px}.pwiz-mk-field{border:1px solid #8c8f94;border-radius:4px;padding:5px 8px;max-width:340px}'
			. '.pwiz-mk-photo{width:90px;height:60px;background:#dcdcde;border-radius:4px;display:flex;align-items:center;justify-content:center}'
			. '@media (max-width:600px){.pwiz-upsell .cta{position:static;background:#fff}.pwiz-upsell .mock{display:none}}' );
	}

	/** The preview for one place, as HTML. Empty when it should not be shown. */
	public static function box( $key ) {
		if ( ! self::active() ) {
			return '';
		}
		$c = self::copy( $key );
		if ( '' === $c[0] ) {
			return '';
		}
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_upsell_hide' ), 'pwiz_upsell' );
		return self::styles()
			. '<div class="pwiz-upsell"><div class="mock" aria-hidden="true" inert>' . self::mock( $key ) . '</div>'
			. '<div class="cta"><span class="tag">Premium</span><strong>' . esc_html( $c[0] ) . '</strong><span class="d">' . esc_html( $c[1] ) . '</span>'
			. '<a class="button button-primary" href="' . esc_url( self::upgrade_url( $key ) ) . '" target="_blank" rel="noopener">See what is in Premium</a>'
			. '<a class="hide" href="' . esc_url( $hide ) . '">Hide these previews</a></div></div>';
	}

	private static function out( $key ) {
		echo self::box( $key ); // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped inside box().
	}

	public static function show_export() {
		self::out( 'export' );
	}

	public static function show_dashboard() {
		self::out( 'dashboard' );
	}

	public static function show_settings() {
		if ( self::active() ) {
			self::out( 'settings' );
		} elseif ( self::is_free() && self::hidden() && current_user_can( 'manage_options' ) ) {
			echo '<p class="description">Premium previews are hidden. <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_upsell_show' ), 'pwiz_upsell' ) ) . '">Show them again</a></p>';
		}
	}

	public static function bid_preview( $html, $id, $bid ) {
		return $html . self::box( 'bid' );
	}

	public static function quote_box() {
		if ( self::active() ) {
			add_meta_box( 'pwiz_upsell_quote', 'Photos and booking', array( __CLASS__, 'quote_box_body' ), 'pwiz_quote', 'side', 'low' );
		}
	}

	public static function quote_box_body( $post ) {
		if ( in_array( (string) get_post_meta( $post->ID, '_pwiz_status', true ), array( 'accepted', 'won' ), true ) ) {
			self::out( 'quote' );
		} else {
			echo '<p class="description">After a customer accepts, Premium lets you send before-and-after photos and lets them choose a day.</p>';
		}
	}

	/* ---------------- Hide and show ---------------- */

	private static function back() {
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=pwiz_quote' ) );
		exit;
	}

	public static function handle_hide() {
		check_admin_referer( 'pwiz_upsell' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		update_user_meta( get_current_user_id(), self::HIDDEN, 1 );
		self::back();
	}

	public static function handle_show() {
		check_admin_referer( 'pwiz_upsell' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		delete_user_meta( get_current_user_id(), self::HIDDEN );
		self::back();
	}
}
