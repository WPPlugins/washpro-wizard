<?php
defined( 'ABSPATH' ) || exit;

/**
 * No-login token pages: approve (owner), edit (owner), view/accept (customer).
 *
 * Email scanners open every link in a message, so a GET never changes anything.
 * Each action shows a page; only the POST button on that page does the work.
 */
class PWiz_Actions {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 1 );
	}

	/** One request field, sanitized. Read from the form on a POST, otherwise from the link. */
	private static function param( $key ) {
		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
		if ( $is_post ) {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- reads only the link's own id, token and page type; the form nonce is checked in handle() before anything is changed.
		}
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a private link; the secret token is checked in handle().

	}

	public static function handle() {
		$action  = sanitize_key( self::param( 'pwiz_action' ) );
		$core    = array( 'approve', 'edit', 'view' );
		$allowed = array_merge( $core, (array) apply_filters( 'pwiz_public_actions', array() ) ); // Add-ons can add their own private-link pages.
		if ( ! in_array( $action, $allowed, true ) ) {
			// A link to a Premium page (booking, calendar file, photo report) that this build does not serve, for example after
			// a downgrade: say so plainly instead of dropping the customer on the home page.
			if ( in_array( $action, array( 'book', 'ics', 'report', 'photo' ), true ) ) {
				nocache_headers();
				header( 'X-Robots-Tag: noindex, nofollow' );
				$phone = trim( (string) PWiz_Settings::get( 'owner_phone' ) );
				self::page( 'This page is not available', '<p>This link no longer works. Please contact ' . esc_html( PWiz_Settings::get( 'business_name' ) ) . ( '' !== $phone ? ' at ' . esc_html( $phone ) : '' ) . '.</p>' );
			}
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' ); // The Approve button must never sit inside someone else's page.
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'X-Content-Type-Options: nosniff' );

		$id    = absint( self::param( 'pwiz_q' ) );
		$token = self::param( 'pwiz_t' );
		$post  = 'pwiz_quote' === get_post_type( $id ) ? get_post( $id ) : null;

		$token_action = (string) apply_filters( 'pwiz_token_action', $action ); // An add-on page can accept another page's link.
		if ( ! $post || ! PWiz_Tokens::valid( $id, $token_action, $token ) ) {
			self::page( 'This link has expired', '<p>This link is no longer valid. It may have expired or already been used.</p>' . ( 'view' === $action ? '<p>Please contact ' . esc_html( PWiz_Settings::get( 'business_name' ) ) . '.</p>' : '<p>Open the quote in your WordPress dashboard under WashProWizard.</p>' . self::dashboard_link() ) );
		}

		status_header( 200 ); // A valid private link is a success, even if WordPress marked this address as not found (for example when the home page is not published).
		$is_post = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET' );
		$q       = PWiz_CPT::data( $id );
		if ( $is_post ) {
			self::check_form_nonce( $action, $id );
		}
		$fields = $is_post ? PWiz_Input::post() : array(); // Every posted field, sanitized once, here.

		if ( ! in_array( $action, $core, true ) ) {
			do_action( 'pwiz_public_action_' . $action, $id, $token ); // The add-on shows its page and stops.
			self::page( 'This page is not available', '<p>This link did not lead anywhere. Please contact ' . esc_html( PWiz_Settings::get( 'business_name' ) ) . '.</p>' );
		}

		if ( 'approve' === $action ) {
			if ( $q['final'] <= 0 ) {
				self::page( 'Price needed', '<p>This request has no price yet. Use the Set Price link in your email to enter one.</p>' );
			}
			if ( $is_post ) {
				self::send_quote( $id, 'approved by email link' );
				self::page( 'Quote sent', '<p>Sent the ' . esc_html( PWiz_Pricing::money( get_post_meta( $id, '_pwiz_final', true ) ) ) . ' quote to ' . esc_html( $q['name'] ) . '.</p>' . self::dashboard_link() );
			}
			if ( 'pending_review' !== $q['status'] ) {
				self::page( 'Already handled', '<p>This quote was already sent.</p>' . self::dashboard_link() );
			}
			self::page(
				'Send quote?',
				'<p>Send <strong>' . esc_html( PWiz_Pricing::money( $q['final'] ) ) . '</strong> to ' . esc_html( $q['name'] ) . ' at ' . esc_html( $q['address'] ) . '?</p>'
				. self::form_open( $action, $id, $token ) . '<button class="pwiz-btn">Confirm and send</button></form>'
			);
		}

		if ( 'edit' === $action ) {
			if ( PWiz_Bid::is_commercial( $id ) ) {
				PWiz_Bid::token_builder( $id, $token, $is_post, $fields );
			}
			if ( get_post_meta( $id, '_pwiz_sizing', true ) ) {
				PWiz_Sizing::token_page( $id, $token, $is_post, $fields );
			}
			if ( 'pending_review' !== $q['status'] ) {
				self::page( 'Already handled', '<p>This quote was already sent.</p>' . self::dashboard_link() );
			}
			if ( $is_post ) {
				$amounts = isset( $fields['amount'] ) && is_array( $fields['amount'] ) ? array_map( 'floatval', $fields['amount'] ) : array();
				$items   = $q['items'];
				foreach ( $items as $i => $it ) {
					if ( isset( $amounts[ $i ] ) ) {
						$items[ $i ]['final'] = max( 0, $amounts[ $i ] );
					}
				}
				$total = array_sum( wp_list_pluck( $items, 'final' ) );
				if ( $total <= 0 ) {
					self::page( 'Enter a price', '<p>Enter an amount for at least one item. Go back, add a price, and send again.</p>' );
				}
				update_post_meta( $id, '_pwiz_items', $items );
				update_post_meta( $id, '_pwiz_final', $total );
				update_post_meta( $id, '_pwiz_unpriced', 0 );
				update_post_meta( $id, '_pwiz_note', wp_slash( sanitize_textarea_field( (string) ( $fields['note'] ?? '' ) ) ) );
				self::send_quote( $id, 'edited and sent by email link' );
				self::page( 'Quote sent', '<p>Sent the updated quote to ' . esc_html( $q['name'] ) . '.</p>' . self::dashboard_link() );
			}
			$rows = '';
			foreach ( $q['items'] as $i => $it ) {
				$rows .= '<label>' . esc_html( $it['label'] . ' (' . $it['detail'] . ')' . ( ( $it['low'] || $it['high'] ) ? ' - estimate ' . PWiz_Pricing::money( $it['low'] ) . ( $it['low'] == $it['high'] ? '' : '-' . PWiz_Pricing::money( $it['high'] ) ) : '' ) ) . '<input type="number" step="5" min="0" name="amount[' . (int) $i . ']" value="' . esc_attr( $it['final'] ) . '"></label>';
			}
			ob_start();
			do_action( 'pwiz_owner_page_top', $id, $token ); // Add-ons show their panels here (for example, satellite view).
			$top = ob_get_clean();
			self::page(
				'Edit quote',
				'<p>' . esc_html( $q['name'] ) . ' &middot; ' . esc_html( $q['address'] ) . '</p>' . $top
				. self::form_open( $action, $id, $token ) . $rows
				. '<label>Note to customer (optional)<textarea name="note" rows="3">' . esc_textarea( $q['note'] ) . '</textarea></label>'
				. '<button class="pwiz-btn">Send quote</button></form>'
			);
		}

		// Customer view / accept.
		if ( ! $is_post ) {
			do_action( 'pwiz_quote_viewed', $id ); // Add-ons can record that the customer opened the quote.
		}
		if ( ! $is_post && '1' === self::param( 'pwiz_pdf' ) ) {
			do_action( 'pwiz_quote_pdf', $id ); // Add-ons can send a PDF of the quote or bid here.
		}
		if ( PWiz_Bid::has_bid( $id ) ) {
			PWiz_Bid::customer_page( $id, $token, $is_post, $fields );
		}
		if ( $is_post && 'sent' === $q['status'] ) {
			PWiz_CPT::set_status( $id, 'accepted', 'accepted by customer' );
			PWiz_GA4::send( $id, 'quote_accepted', array( 'value' => $q['final'] ) );
			PWiz_Mailer::send_owner_accepted( $id );
			do_action( 'pwiz_quote_accepted', $id );
			$q['status'] = 'accepted';
		}
		$rows = '';
		foreach ( $q['items'] as $it ) {
			$rows .= '<tr><td>' . esc_html( $it['label'] ) . '<br><small>' . esc_html( $it['detail'] ) . '</small></td><td>' . esc_html( PWiz_Pricing::money( $it['final'] ) ) . '</td></tr>';
		}
		$body = '<p>' . esc_html( $q['address'] ) . '</p><table>' . $rows . '<tr><th>Total</th><th>' . esc_html( PWiz_Pricing::money( $q['final'] ) ) . '</th></tr></table>';
		if ( $q['note'] ) {
			$body .= '<p>' . nl2br( esc_html( $q['note'] ) ) . '</p>';
		}
		ob_start();
		do_action( 'pwiz_customer_view_links', $id, $token ); // Links from add-ons, for example a PDF download.
		$body .= ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the add-on that outputs it.
		if ( 'accepted' === $q['status'] ) {
			$body .= '<p><strong>Accepted.</strong> ' . esc_html( PWiz_Settings::get( 'business_name' ) ) . ' will contact you to schedule.</p>';
			ob_start();
			do_action( 'pwiz_customer_view_accepted', $id, $token ); // Add-ons can offer next steps, for example choosing a day.
			$body .= ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the add-on that outputs it.
		} elseif ( 'declined' === $q['status'] ) {
			$body .= '<p>You told us this quote is not right for now. If that changes, just reply to our email.</p>';
		} else {
			$body .= self::form_open( 'view', $id, $token ) . '<button class="pwiz-btn">Accept this quote</button></form>';
			ob_start();
			do_action( 'pwiz_customer_view_after_accept', $id, $token ); // Extra buttons from add-ons.
			$body .= ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the add-on that outputs it.
		}
		self::page( 'Your quote from ' . PWiz_Settings::get( 'business_name' ), $body );
	}

	/** Mark sent, email the customer, fire GA4 + hook. Safe to call once per quote. */
	public static function send_quote( $id, $event ) {
		// add_post_meta with $unique = true is the lock: only one request can create the row.
		if ( ! add_post_meta( $id, '_pwiz_send_lock', time(), true ) ) {
			return false;
		}
		try {
			if ( 'pending_review' !== get_post_meta( $id, '_pwiz_status', true ) ) {
				return false;
			}
			if ( (float) get_post_meta( $id, '_pwiz_final', true ) <= 0 ) {
				return false; // A quote needs a price before it can go to the customer.
			}
			PWiz_CPT::set_status( $id, 'sent', $event );
			update_post_meta( $id, '_pwiz_sent_at', time() );
			if ( ! (int) get_post_meta( $id, '_pwiz_contacted_at', true ) ) {
				update_post_meta( $id, '_pwiz_contacted_at', time() );
			}
			PWiz_Tokens::revoke( $id, array( 'approve', 'edit' ) );
			PWiz_Mailer::send_customer( $id );
			PWiz_GA4::send( $id, 'quote_approved', array( 'value' => (float) get_post_meta( $id, '_pwiz_final', true ) ) );
			do_action( 'pwiz_quote_approved', $id );
			return true;
		} finally {
			delete_post_meta( $id, '_pwiz_send_lock' );
		}
	}

	/** Nonce action for a private-link form: one per page type and quote. */
	public static function nonce_action( $action, $id ) {
		return 'pwiz_link_' . sanitize_key( $action ) . '_' . absint( $id );
	}

	/**
	 * Every form sent from a private link must carry the nonce that form_open() printed, on top of the link's own secret token.
	 * Stops the page if it is missing or stale (pages older than a day), and says what to do.
	 */
	private static function check_form_nonce( $action, $id ) {
		$nonce = isset( $_POST['_pwiz_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_pwiz_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $action, $id ) ) ) {
			self::page( 'Please try again', '<p>This page was open too long, or the form did not come from it. Open the link from your email again and repeat the step.</p>' );
		}
	}

	public static function form_open( $action, $id, $token ) {
		return '<form method="post" action="' . esc_url( home_url( '/' ) ) . '"><input type="hidden" name="pwiz_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="pwiz_q" value="' . (int) $id . '"><input type="hidden" name="pwiz_t" value="' . esc_attr( $token ) . '">' . wp_nonce_field( self::nonce_action( $action, $id ), '_pwiz_nonce', false, false );
	}

	/** A button back to the plugin's Dashboard, for the pages the owner lands on at the end of approving a quote or bid. (Not shown to customers.) */
	public static function dashboard_link() {
		return '<p class="noprint"><a class="pwiz-btn" href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-dashboard' ) ) . '">Return to WashProWizard Dashboard</a></p>'
			. '<p class="noprint"><a class="pwiz-btn pwiz-btn-2" href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote' ) ) . '">View all quotes</a></p>';
	}

	public static function page( $title, $body, $wide = false ) {
		status_header( 200 );
		// Stand-alone private page (owner links and customer bid links). Its CSS goes through wp_add_inline_style()
		// and is printed with wp_print_styles(), together with anything the page body added through PWiz_Assets.
		PWiz_Assets::css( 'page', ''
			. 'body{font:17px/1.5 system-ui,sans-serif;margin:0;background:#f6f7f7;color:#1d2327}main{max-width:' . ( $wide ? '860px' : '520px' ) . ';margin:0 auto;padding:24px 16px}'
			. 'h1{font-size:22px}label{display:block;margin:12px 0;font-weight:600}input,textarea{display:block;width:100%;box-sizing:border-box;font:inherit;font-size:max(16px,1em);padding:10px;margin-top:4px;border:1px solid #8c8f94;border-radius:6px}'
			. 'h2.bid{font-size:18px;margin:26px 0 6px}.sub{color:#50575e;font-size:15px}ul{padding-left:20px}fieldset.pwiz-line{border:1px solid #c3c4c7;border-radius:8px;padding:10px 12px;margin:0 0 12px;min-width:0}.pwiz-pair{display:grid;grid-template-columns:1fr 1fr;gap:10px}'
			. 'table.bid th.n,table.bid td.n{text-align:right;white-space:nowrap}table.bid td{vertical-align:top;padding:10px 8px}table.bid th{padding:10px 8px}'
			. '@media (max-width:640px){table.bid thead{display:none}table.bid tr{display:block;padding:10px 0;border-bottom:1px solid #ddd}table.bid td{display:flex;justify-content:space-between;gap:12px;border:0;padding:3px 0;text-align:right}table.bid td::before{content:attr(data-l);font-weight:600;text-align:left}table.bid td.first{display:block;text-align:left;font-weight:700}table.bid td.first::before{content:none}.pwiz-pair{grid-template-columns:1fr}}'
			. '@media print{body{background:#fff}main{max-width:none;padding:0}.noprint,.pwiz-btn,form{display:none}}'
			. 'table{width:100%;border-collapse:collapse}td,th{padding:8px 0;border-bottom:1px solid #ddd;text-align:left}td:last-child,th:last-child{text-align:right}'
			. '.pwiz-btn{background:' . esc_attr( PWiz_Style::accent() ) . ';color:' . esc_attr( PWiz_Style::contrast_text( PWiz_Style::accent() ) ) . ';border:0;border-radius:6px;padding:14px 20px;min-height:52px;font:inherit;font-weight:600;margin-top:12px;width:100%;cursor:pointer}'
			. 'a.pwiz-btn.pwiz-btn-2{background:#ffffff;color:#1d2327;border:2px solid #1d2327}'
			. 'a.pwiz-btn{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;text-decoration:none;margin-top:8px}'
			);
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>' . esc_html( $title ) . '</title>';
		PWiz_Assets::print_styles();
		echo '</head><body><main><h1>' . esc_html( $title ) . '</h1>' . $body . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput -- body is escaped at construction.
		PWiz_Assets::print_scripts();
		echo '</body></html>';
		exit;
	}
}
