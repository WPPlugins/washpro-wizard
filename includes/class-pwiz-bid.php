<?php
defined( 'ABSPATH' ) || exit;

/**
 * Bids for commercial jobs, priced per visit.
 *
 * The owner turns a commercial request into a bid: a price per visit and a number of visits a year for each
 * area. The customer gets a bid page with the scope, schedule, terms and a typed acceptance. Terms are
 * snapshotted when the bid is sent, so later changes to Settings never alter a bid a customer already has.
 * The wording is a starting point: have an attorney review it before use.
 */
class PWiz_Bid {

	const META = '_pwiz_bid';

	public static function init() {
		add_filter( 'pwiz_settings_fields', array( __CLASS__, 'fields' ) );
		add_action( 'pwiz_quote_box_after', array( __CLASS__, 'box' ) );
		add_action( 'admin_post_pwiz_bid_save', array( __CLASS__, 'admin_save' ) );
		add_action( 'admin_post_pwiz_bid_preview', array( __CLASS__, 'admin_preview' ) );
	}

	/* ---- Settings ---- */

	public static function fields( $f ) {
		$f['h_bid']              = array( 'Bids for commercial jobs', 'heading' );
		$f['bid_owner_name']     = array( 'Name on bids and emails', 'text', '', 'Your name as the one point of contact. Empty uses your company name.' );
		$f['bid_valid_days']     = array( 'A bid is valid for (days)', 'number', 30, '' );
		$f['bid_term_months']    = array( 'Agreement length (months)', 'number', 12, '' );
		$f['bid_notice_days']    = array( 'Notice to end early or change prices (days)', 'number', 30, '' );
		$f['bid_payment_terms']  = array( 'Payment terms', 'text', 'Net 30 days', '' );
		$f['bid_billing']        = array(
			'Billing',
			'select',
			'monthly',
			'',
			array(
				'monthly'   => 'Monthly',
				'visit'     => 'After each visit',
				'quarterly' => 'Quarterly',
			),
		);
		$f['bid_weather_days']   = array( 'Reschedule weather delays within (days)', 'number', 7, '' );
		$f['bid_discount_pct']   = array( 'Agreement discount (%)', 'number', '', 'Optional. Offered when you choose it on a bid.' );
		$f['bid_show_insurance'] = array( 'Mention insurance on bids', 'checkbox', 0, 'Only turn this on if it is true for your company.' );
		$f['bid_insurance_text'] = array( 'Insurance statement', 'text', '', 'For example: We carry general liability insurance.' );
		$f['bid_show_wastewater'] = array( 'Mention how you handle wash water', 'checkbox', 0, 'Only turn this on if it is true for your company.' );
		$f['bid_wastewater_text'] = array( 'Wash water statement', 'text', '', 'Describe what you actually do.' );
		$f['bid_show_photos']    = array( 'Promise before-and-after photos after every visit', 'checkbox', 0, 'Only turn this on if you will provide them.' );
		$f['bid_liability_text'] = array( 'Liability wording', 'textarea', '', 'Have an attorney write or review this. Empty leaves it out of the bid.' );
		$f['bid_extra_terms']    = array( 'Other terms', 'textarea', '', 'One per line. Shown in the terms section.' );
		return $f;
	}

	/* ---- Pure helpers (no WordPress needed) ---- */

	public static function money( $n ) {
		$n = (float) $n;
		return abs( $n - round( $n ) ) < 0.005 ? '$' . number_format( $n, 0 ) : '$' . number_format( $n, 2 );
	}

	public static function visits_for( $frequency ) {
		$map = array( 'monthly' => 12, 'quarterly' => 4, 'seasonal' => 2, 'once' => 1, 'unsure' => 1 );
		return $map[ $frequency ] ?? 1;
	}

	/** Starting wording for each area. The owner can edit it on every bid. */
	public static function describe( $label ) {
		$map = array(
			'Sidewalks, walkways and entrances'            => 'Pressure wash to remove dirt, gum, algae and stains, and treat slippery growth.',
			'Dumpster pads and trash enclosures'           => 'Degrease and wash the pad and enclosure to remove food residue, grease and odors.',
			'Building soft washing (siding and exterior)'  => 'Low-pressure cleaning with methods suited to the surface to remove mildew, algae and weather streaks.',
			'Parking lots and garages'                     => 'Wash drive lanes, stalls and garage floors, with spot treatment for oil.',
			'Breezeways, stairwells and entryways'         => 'Wash shared walkways, stairs and landings on a schedule that keeps resident access open.',
			'Pool decks, patios and amenities'             => 'Seasonal deep cleaning of pool decks, patios and seating areas, with attention to slip resistance.',
			'Windows and storefronts'                      => 'Exterior window and entrance detailing.',
			'Other or not sure'                            => 'Walk the property together and agree on the scope.',
		);
		return $map[ $label ] ?? 'Clean this area using methods suited to the surface.';
	}

	/**
	 * Yearly total from per-visit prices, with an optional agreement discount.
	 *
	 * @param array $lines each: per_visit, visits
	 * @return array yearly, discount, yearly_after, monthly, per_visit_total (null when lines have different visit counts)
	 */
	public static function totals( array $lines, $discount_pct = 0, $apply = false ) {
		$yearly = 0.0;
		$pv     = 0.0;
		$counts = array();
		foreach ( $lines as $l ) {
			$yearly  += (float) $l['per_visit'] * (int) $l['visits'];
			$pv      += (float) $l['per_visit'];
			$counts[] = (int) $l['visits'];
		}
		$disc  = $apply && $discount_pct > 0 ? round( $yearly * min( 100, (float) $discount_pct ) / 100, 2 ) : 0.0;
		$after = round( $yearly - $disc, 2 );
		return array(
			'yearly'          => round( $yearly, 2 ),
			'discount'        => $disc,
			'yearly_after'    => $after,
			'monthly'         => round( $after / 12, 2 ),
			'per_visit_total' => ( $counts && 1 === count( array_unique( $counts ) ) ) ? round( $pv, 2 ) : null,
		);
	}

	public static function frequency_phrase( array $lines ) {
		$v = array_unique( array_map( function ( $l ) { return (int) $l['visits']; }, $lines ) );
		if ( 1 === count( $v ) ) {
			$map = array( 12 => 'every month', 4 => 'every quarter', 2 => 'twice a year', 1 => 'once' );
			if ( isset( $map[ $v[0] ] ) ) {
				return $map[ $v[0] ];
			}
		}
		return 'on the schedule shown above';
	}

	/* ---- Data ---- */

	public static function is_commercial( $id ) {
		return is_array( get_post_meta( $id, '_pwiz_commercial', true ) );
	}

	public static function get( $id ) {
		$b = get_post_meta( $id, self::META, true );
		return is_array( $b ) ? $b : array();
	}

	/** True once a bid has been sent to the customer. */
	public static function has_bid( $id ) {
		$b = self::get( $id );
		return ! empty( $b['sent'] );
	}

	private static function next_number() {
		$n = (int) get_option( 'pwiz_bid_seq', 0 ) + 1;
		update_option( 'pwiz_bid_seq', $n );
		return 'BID-' . wp_date( 'Y' ) . '-' . str_pad( (string) $n, 4, '0', STR_PAD_LEFT );
	}

	/** Starting lines: one per requested area, with typical visits for the chosen frequency. */
	public static function default_lines( $id ) {
		$com   = get_post_meta( $id, '_pwiz_commercial', true );
		$com   = is_array( $com ) ? $com : array();
		$lines = array();
		foreach ( (array) ( $com['services'] ?? array() ) as $label ) {
			$lines[] = array( 'label' => $label, 'what' => self::describe( $label ), 'per_visit' => '', 'visits' => self::visits_for( $com['frequency'] ?? '' ) );
		}
		return $lines;
	}

	private static function owner_name() {
		$n = trim( (string) PWiz_Settings::get( 'bid_owner_name' ) );
		return '' !== $n ? $n : (string) PWiz_Settings::get( 'business_name' );
	}

	/** The terms as they stand in Settings now. Frozen into the bid when it is sent. */
	public static function snapshot_terms() {
		$s = PWiz_Settings::get();
		return array(
			'owner_name'     => self::owner_name(),
			'notice_days'    => max( 1, (int) $s['bid_notice_days'] ),
			'payment_terms'  => (string) $s['bid_payment_terms'],
			'billing'        => (string) $s['bid_billing'],
			'weather_days'   => max( 1, (int) $s['bid_weather_days'] ),
			'response_hours' => (string) $s['response_hours'],
			'insurance'      => $s['bid_show_insurance'] ? trim( (string) $s['bid_insurance_text'] ) : '',
			'wastewater'     => $s['bid_show_wastewater'] ? trim( (string) $s['bid_wastewater_text'] ) : '',
			'photos'         => (bool) $s['bid_show_photos'],
			'liability'      => trim( (string) $s['bid_liability_text'] ),
			'extra'          => trim( (string) $s['bid_extra_terms'] ),
			'discount_pct'   => (float) $s['bid_discount_pct'],
		);
	}

	/* ---- Save and send ---- */

	/** Clean the rows of an area table from a form. Rows without an area name are dropped. */
	public static function parse_lines( array $rows ) {
		$lines = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$lines[] = array(
				'label'     => mb_substr( $label, 0, 120 ),
				'what'      => mb_substr( sanitize_textarea_field( (string) ( $row['what'] ?? '' ) ), 0, 400 ),
				'per_visit' => round( max( 0, min( 1000000, (float) ( $row['per_visit'] ?? 0 ) ) ), 2 ),
				'visits'    => max( 0, min( 366, (int) ( $row['visits'] ?? 0 ) ) ),
			);
		}
		return $lines;
	}

	/** The scope table for a list of areas. Shared with add-ons so every table looks the same. */
	public static function lines_table_html( array $lines ) {
		$h = '<table class="bid"><thead><tr><th>Area</th><th>What we do</th><th class="n">Per visit</th><th class="n">Visits a year</th><th class="n">Yearly</th></tr></thead><tbody>';
		foreach ( $lines as $l ) {
			$h .= '<tr><td class="first" data-l="Area">' . esc_html( $l['label'] ) . '</td><td data-l="What we do">' . esc_html( $l['what'] ) . '</td><td class="n" data-l="Per visit">' . esc_html( self::money( $l['per_visit'] ) ) . '</td><td class="n" data-l="Visits a year">' . (int) $l['visits'] . '</td><td class="n" data-l="Yearly">' . esc_html( self::money( $l['per_visit'] * $l['visits'] ) ) . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	/**
	 * Validate the builder form and store the bid (as a draft, or sent).
	 *
	 * @return array ok, msg, sent
	 */
	public static function process( $id, array $post, $send = false ) {
		if ( ! self::is_commercial( $id ) ) {
			return array( 'ok' => false, 'msg' => 'This is not a commercial request.', 'sent' => false );
		}
		$status = (string) get_post_meta( $id, '_pwiz_status', true );
		if ( ! in_array( $status, array( 'pending_review', 'contacted' ), true ) || self::has_bid( $id ) ) {
			return array( 'ok' => false, 'msg' => 'This bid has already been sent.', 'sent' => false );
		}

		$lines = self::parse_lines( (array) ( $post['lines'] ?? array() ) );
		if ( ! $lines ) {
			return array( 'ok' => false, 'msg' => 'Add at least one area.', 'sent' => false );
		}

		$start = (string) ( $post['start_date'] ?? '' );
		$valid = preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $start, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		$bid   = self::get( $id );
		$bid   = array(
			'number'         => $bid['number'] ?? self::next_number(),
			'lines'          => $lines,
			'term_months'    => max( 1, min( 60, (int) ( $post['term_months'] ?? PWiz_Settings::get( 'bid_term_months' ) ) ) ),
			'start_date'     => $valid ? $start : '',
			'valid_days'     => max( 1, min( 120, (int) ( $post['valid_days'] ?? PWiz_Settings::get( 'bid_valid_days' ) ) ) ),
			'apply_discount' => ! empty( $post['apply_discount'] ),
			'created'        => time(),
		);

		$bid = (array) apply_filters( 'pwiz_bid_before_save', $bid, $post, $id ); // Add-ons can add properties and their areas.
		if ( $send ) {
			foreach ( $bid['lines'] as $l ) {
				if ( $l['per_visit'] <= 0 || $l['visits'] <= 0 ) {
					update_post_meta( $id, self::META, $bid );
					return array( 'ok' => false, 'msg' => 'Every area needs a price per visit and at least one visit a year. Draft saved.', 'sent' => false );
				}
			}
			if ( ! $valid ) {
				update_post_meta( $id, self::META, $bid );
				return array( 'ok' => false, 'msg' => 'Choose a start date. Draft saved.', 'sent' => false );
			}
			return self::send( $id, $bid );
		}
		update_post_meta( $id, self::META, $bid );
		return array( 'ok' => true, 'msg' => 'Draft saved.', 'sent' => false );
	}

	private static function send( $id, array $bid ) {
		if ( ! add_post_meta( $id, '_pwiz_send_lock', time(), true ) ) {
			return array( 'ok' => false, 'msg' => 'This bid is already being sent.', 'sent' => false );
		}
		try {
			$snap               = self::snapshot_terms();
			$tot                = self::totals( $bid['lines'], $snap['discount_pct'], $bid['apply_discount'] );
			$bid['snap']        = $snap;
			$bid['valid_until'] = time() + $bid['valid_days'] * DAY_IN_SECONDS;
			$bid['sent']        = time();
			update_post_meta( $id, self::META, $bid );
			update_post_meta( $id, '_pwiz_final', $tot['yearly_after'] );
			update_post_meta( $id, '_pwiz_unpriced', 0 );
			PWiz_CPT::set_status( $id, 'sent', 'bid ' . $bid['number'] . ' sent' );
			update_post_meta( $id, '_pwiz_sent_at', time() );
			if ( ! (int) get_post_meta( $id, '_pwiz_contacted_at', true ) ) {
				update_post_meta( $id, '_pwiz_contacted_at', time() );
			}
			PWiz_Tokens::revoke( $id, array( 'approve', 'edit' ) );
			self::email_cover( $id );
			PWiz_GA4::send( $id, 'bid_sent', array( 'value' => $tot['yearly_after'] ) );
			do_action( 'pwiz_quote_approved', $id ); // Starts follow-up reminders when the Premium add-on is active.
			return array( 'ok' => true, 'msg' => 'Bid sent.', 'sent' => true );
		} finally {
			delete_post_meta( $id, '_pwiz_send_lock' );
		}
	}

	private static function list_and( array $items ) {
		$n = count( $items );
		if ( $n < 2 ) {
			return implode( '', $items );
		}
		return implode( ', ', array_slice( $items, 0, -1 ) ) . ( $n > 2 ? ',' : '' ) . ' and ' . end( $items );
	}

	public static function email_cover( $id ) {
		$s    = PWiz_Settings::get();
		$q    = PWiz_CPT::data( $id );
		$com  = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_commercial', true ) );
		$bid  = self::get( $id );
		$raw  = PWiz_Tokens::create( $id, 'view', max( 30, (int) $bid['valid_days'] ) );
		$link = PWiz_Tokens::url( $id, 'view', $raw );
		$first = strtok( trim( $q['name'] ), ' ' ) ?: $q['name'];
		$areas = array_map( function ( $l ) { return strtolower( $l['label'] ); }, $bid['lines'] );
		$owner = $bid['snap']['owner_name'] ?? self::owner_name();

		$subject = wp_strip_all_tags( 'Your exterior cleaning bid for ' . ( $com['company'] ?? $q['name'] ) );
		$html    = '<p>Hi ' . esc_html( $first ) . ',</p>';
		$html   .= (string) apply_filters( 'pwiz_bid_cover_intro', '<p>Thank you for the details on ' . esc_html( $q['address'] ) . '. You asked us to cover ' . esc_html( self::list_and( $areas ) ) . ', so I built the bid around those.</p>', $id, $bid );
		$html   .= '<p>It shows the price for each area, the schedule, and what you get after every visit.</p>';
		$html   .= '<p>' . PWiz_Mailer::button( $link, 'View your bid', PWiz_Style::accent_email() ) . '</p>';
		$html   .= '<p>The bid is valid until ' . esc_html( wp_date( 'F j, Y', (int) $bid['valid_until'] ) ) . '. To change anything, reply to this email' . ( $s['owner_phone'] ? ' or call me at ' . esc_html( $s['owner_phone'] ) : '' ) . '.</p>';
		$html   .= '<p>' . esc_html( $owner ) . ( $owner !== $s['business_name'] ? ', ' . esc_html( $s['business_name'] ) : '' ) . '</p>';
		return PWiz_Mailer::mail( $q['email'], $subject, $html, $s['owner_email'] );
	}

	/* ---- Builder (owner) ---- */

	/** The form fields, shared by the quote screen and the phone page. */
	public static function builder_fields( $id ) {
		$bid   = self::get( $id );
		$lines = ! empty( $bid['lines'] ) ? $bid['lines'] : self::default_lines( $id );
		$lines[] = array( 'label' => '', 'what' => '', 'per_visit' => '', 'visits' => '' );   // room for one more area
		$lines[] = array( 'label' => '', 'what' => '', 'per_visit' => '', 'visits' => '' );
		$s     = PWiz_Settings::get();
		$h     = '<p class="sub">Price each area per visit, then say how many visits a year. The yearly total is worked out for you.</p>';
		foreach ( $lines as $i => $l ) {
			$h .= '<fieldset class="pwiz-line"><label>Area<input type="text" name="lines[' . (int) $i . '][label]" maxlength="120" value="' . esc_attr( $l['label'] ) . '"></label>';
			$h .= '<label>What we do<textarea name="lines[' . (int) $i . '][what]" rows="2" maxlength="400">' . esc_textarea( $l['what'] ) . '</textarea></label>';
			$h .= '<div class="pwiz-pair"><label>Price per visit ($)<input type="number" inputmode="decimal" step="0.01" min="0" name="lines[' . (int) $i . '][per_visit]" value="' . esc_attr( $l['per_visit'] ) . '"></label>';
			$h .= '<label>Visits a year<input type="number" inputmode="numeric" step="1" min="0" max="366" name="lines[' . (int) $i . '][visits]" value="' . esc_attr( $l['visits'] ) . '"></label></div></fieldset>';
		}
		$h    .= (string) apply_filters( 'pwiz_bid_builder_extra', '', $id, $bid ); // Add-ons can add more properties here.
		$term  = (int) ( $bid['term_months'] ?? $s['bid_term_months'] );
		$valid = (int) ( $bid['valid_days'] ?? $s['bid_valid_days'] );
		$start = (string) ( $bid['start_date'] ?? '' );
		$h    .= '<div class="pwiz-pair"><label>Agreement length (months)<input type="number" inputmode="numeric" min="1" max="60" name="term_months" value="' . esc_attr( $term ) . '"></label>';
		$h    .= '<label>Start date<input type="date" name="start_date" value="' . esc_attr( $start ) . '"></label></div>';
		$h    .= '<label>Bid is valid for (days)<input type="number" inputmode="numeric" min="1" max="120" name="valid_days" value="' . esc_attr( $valid ) . '"></label>';
		if ( (float) $s['bid_discount_pct'] > 0 ) {
			$h .= '<label class="pwiz-checkrow"><input type="checkbox" name="apply_discount" value="1" ' . checked( ! empty( $bid['apply_discount'] ), true, false ) . '> Offer ' . esc_html( rtrim( rtrim( number_format( (float) $s['bid_discount_pct'], 1 ), '0' ), '.' ) ) . '% off the yearly total with a full agreement</label>';
		}
		if ( ! trim( (string) $s['bid_liability_text'] ) ) {
			$h .= '<p class="sub"><strong>Note:</strong> no liability wording is set, so the bid leaves that line out. Add it in Settings after an attorney reviews it.</p>';
		}
		return $h;
	}

	/** Saved totals, shown under the builder. */
	public static function summary_html( $id ) {
		$bid = self::get( $id );
		if ( empty( $bid['lines'] ) ) {
			return '';
		}
		$pct = (float) PWiz_Settings::get( 'bid_discount_pct' );
		$t   = self::totals( $bid['lines'], $bid['snap']['discount_pct'] ?? $pct, ! empty( $bid['apply_discount'] ) );
		$h   = '<p><strong>Draft total: ' . esc_html( self::money( $t['yearly_after'] ) ) . ' a year</strong> (about ' . esc_html( self::money( $t['monthly'] ) ) . ' a month)';
		if ( $t['discount'] > 0 ) {
			$h .= ', after a ' . esc_html( self::money( $t['discount'] ) ) . ' agreement discount';
		}
		return $h . '</p>' . (string) apply_filters( 'pwiz_bid_summary_extra', '', $id, $bid );
	}

	/** Builder in the WordPress quote screen. */
	public static function box( $id ) {
		if ( ! self::is_commercial( $id ) ) {
			return;
		}
		$bid = self::get( $id );
		echo '<h4>Bid</h4>';
		if ( self::has_bid( $id ) ) {
			$t = self::totals( $bid['lines'], $bid['snap']['discount_pct'] ?? 0, ! empty( $bid['apply_discount'] ) );
			echo '<p>Bid ' . esc_html( $bid['number'] ) . ' sent ' . esc_html( wp_date( 'F j, Y', (int) $bid['sent'] ) ) . '. Valid until ' . esc_html( wp_date( 'F j, Y', (int) $bid['valid_until'] ) ) . '. Yearly total <strong>' . esc_html( self::money( $t['yearly_after'] ) ) . '</strong>.</p>';
			$acc = get_post_meta( $id, '_pwiz_bid_accept', true );
			if ( is_array( $acc ) ) {
				echo '<p><strong>Accepted</strong> by ' . esc_html( $acc['name'] ) . ', ' . esc_html( $acc['title'] ) . ', on ' . esc_html( wp_date( 'F j, Y g:i a', (int) $acc['time'] ) ) . '.</p>';
			}
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="pwiz-bidform"><input type="hidden" name="action" value="pwiz_bid_save"><input type="hidden" name="quote_id" value="' . (int) $id . '">';
		wp_nonce_field( 'pwiz_bid_save_' . $id );
		PWiz_Assets::css( 'bid-builder', '.pwiz-line{border:1px solid #c3c4c7;border-radius:6px;padding:10px 12px;margin:0 0 10px;max-width:640px}.pwiz-line label,.pwiz-bidform>label{display:block;margin:6px 0;font-weight:600}.pwiz-line input[type=text],.pwiz-line textarea,.pwiz-line input[type=number],.pwiz-bidform input[type=number],.pwiz-bidform input[type=date]{width:100%;max-width:100%}.pwiz-pair{display:grid;grid-template-columns:1fr 1fr;gap:10px;max-width:640px}.pwiz-checkrow{font-weight:400!important}' );
		echo self::builder_fields( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built.
		echo self::summary_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><button class="button" name="bid_btn" value="save">Save draft</button> <button class="button button-primary" name="bid_btn" value="send" onclick="return confirm(\'Send this bid to the customer?\')">Save and send bid</button>';
		echo ' <a class="button" target="_blank" rel="noopener" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_bid_preview&quote_id=' . (int) $id ), 'pwiz_bid_preview_' . $id ) ) . '">Preview</a></p></form>';
	}

	public static function admin_save() {
		$id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		check_admin_referer( 'pwiz_bid_save_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$post = PWiz_Input::post(); // Nonce and capability checked above.
		$send = isset( $post['bid_btn'] ) && 'send' === $post['bid_btn'];
		$res  = self::process( $id, $post, $send );
		PWiz_Notices::flash( ! empty( $res['ok'] ) ? 'success' : 'error', ! empty( $res['msg'] ) ? (string) $res['msg'] : ( $send ? 'Bid sent to the customer.' : 'Bid draft saved.' ) );
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	public static function admin_preview() {
		$id = isset( $_GET['quote_id'] ) ? absint( $_GET['quote_id'] ) : 0;
		check_admin_referer( 'pwiz_bid_preview_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		self::customer_page( $id, '', false, array(), true );
	}

	/** Builder on the no-login phone page opened from the owner email. */
	public static function token_builder( $id, $token, $is_post, array $post ) {
		$note = '';
		if ( $is_post ) {
			$btn = (string) ( $post['bid_btn'] ?? 'save' );
			$res = self::process( $id, $post, 'send' === $btn );
			if ( $res['sent'] ) {
				PWiz_Actions::page( 'Bid sent', '<p>Your bid was sent to ' . esc_html( PWiz_CPT::data( $id )['name'] ) . '.</p>' . PWiz_Actions::dashboard_link() );
			}
			if ( 'preview' === $btn && $res['ok'] ) {
				self::customer_page( $id, '', false, array(), true );
			}
			$note = '<p class="' . ( $res['ok'] ? 'ok' : 'err' ) . '" role="status" style="font-weight:600;color:' . ( $res['ok'] ? '#1d6b3c' : '#b32d2e' ) . '">' . esc_html( $res['msg'] ) . '</p>';
		}
		$q    = PWiz_CPT::data( $id );
		$com  = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_commercial', true ) );
		ob_start();
		do_action( 'pwiz_owner_page_top', $id, $token ); // Add-ons show their panels here (for example, satellite view).
		$top  = ob_get_clean();
		$body = $note . '<p>' . esc_html( ( $com['company'] ?? '' ) . ' - ' . $q['address'] ) . '</p>' . $top
			. PWiz_Actions::form_open( 'edit', $id, $token )
			. self::builder_fields( $id ) . self::summary_html( $id )
			. '<button class="pwiz-btn" name="bid_btn" value="send">Send bid</button>'
			. '<button class="pwiz-btn" style="background:transparent;color:#1d2327;border:1px solid #8c8f94" name="bid_btn" value="save">Save draft</button>'
			. '<button class="pwiz-btn" style="background:transparent;color:#1d2327;border:1px solid #8c8f94" name="bid_btn" value="preview">Preview</button></form>';
		PWiz_Actions::page( 'Build the bid', $body, true );
	}

	/* ---- Customer bid page ---- */

	public static function terms_lines( array $snap, array $bid, array $t ) {
		$term  = (int) $bid['term_months'];
		$start = $bid['start_date'] ? wp_date( 'F j, Y', strtotime( $bid['start_date'] . ' 12:00:00' ) ) : 'the agreed date';
		$bill  = array( 'monthly' => 'monthly', 'visit' => 'after each visit', 'quarterly' => 'quarterly' )[ $snap['billing'] ] ?? 'monthly';
		$out   = array(
			'Term: ' . $term . ' month' . ( 1 === $term ? '' : 's' ) . ' starting ' . $start . '.',
			'Ending early: either of us can end the agreement with ' . (int) $snap['notice_days'] . ' days\' written notice.',
			'Payment: ' . $snap['payment_terms'] . ', billed ' . $bill . '.',
			'Prices: fixed for the term. Any price change after the term needs ' . (int) $snap['notice_days'] . ' days\' notice.',
			'Access: you provide water access and tell us about any areas to avoid.',
		);
		if ( $t['discount'] > 0 ) {
			$out[] = 'Agreement discount: ' . self::money( $t['discount'] ) . ' off the yearly total.';
		}
		if ( '' !== $snap['liability'] ) {
			$out[] = 'Liability: ' . $snap['liability'];
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $snap['extra'] ) as $l ) {
			if ( '' !== trim( $l ) ) {
				$out[] = trim( $l );
			}
		}
		return $out;
	}

	public static function render_body( $id, $token, array $bid, $status, $error, $preview ) {
		$q    = PWiz_CPT::data( $id );
		$com  = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_commercial', true ) );
		$snap = $bid['snap'] ?? self::snapshot_terms();
		$t    = self::totals( $bid['lines'], $snap['discount_pct'], ! empty( $bid['apply_discount'] ) );
		$until = ! empty( $bid['valid_until'] ) ? (int) $bid['valid_until'] : time() + (int) $bid['valid_days'] * DAY_IN_SECONDS;
		$roles = PWiz_Commercial::roles();
		$ptype = PWiz_Commercial::property_types();
		$pcnt  = PWiz_Commercial::property_counts();
		$freq  = PWiz_Commercial::frequencies();
		$time  = PWiz_Commercial::timelines();

		$h = '';
		if ( $preview ) {
			$h .= '<p class="noprint" style="background:#fff8e5;border:1px solid #dba617;padding:10px 12px;border-radius:6px"><strong>Preview.</strong> This is what the customer will see, with the acceptance form at the bottom.</p>';
		}
		$h .= (string) apply_filters( 'pwiz_bid_header', '' );
		$h .= (string) apply_filters( 'pwiz_bid_links', '', $id, $token, $preview ); // Links from add-ons, for example a PDF download.
		$h .= '<p class="sub">' . esc_html( 'Bid ' . $bid['number'] . ' - ' . wp_date( 'F j, Y', (int) ( $bid['sent'] ?? $bid['created'] ) ) . ' - Valid until ' . wp_date( 'F j, Y', $until ) ) . '</p>';
		$prepared = '<p>Prepared for <strong>' . esc_html( $q['name'] . ( isset( $roles[ $com['role'] ?? '' ] ) ? ', ' . $roles[ $com['role'] ] : '' ) ) . '</strong><br>Property: ' . esc_html( $q['address'] ) . ' (' . esc_html( ( $ptype[ $com['property_type'] ?? '' ] ?? '' ) . ( isset( $pcnt[ $com['property_count'] ?? '' ] ) ? ', ' . strtolower( $pcnt[ $com['property_count'] ] ) : '' ) ) . ')</p>';
		$h .= (string) apply_filters( 'pwiz_bid_prepared_for', $prepared, $id, $bid );
		$intro = (string) apply_filters( 'pwiz_bid_intro', '' );
		if ( '' !== trim( $intro ) ) {
			$h .= '<p>' . nl2br( esc_html( $intro ) ) . '</p>';
		}

		$h .= '<h2 class="bid">1. What we heard</h2>';
		if ( ! empty( $com['pain'] ) ) {
			$h .= '<p>You told us the hardest areas to keep clean are: ' . esc_html( $com['pain'] ) . '</p>';
		}
		if ( isset( $freq[ $com['frequency'] ?? '' ] ) ) {
			$h .= '<p>You asked for service: ' . esc_html( strtolower( $freq[ $com['frequency'] ] ) ) . ( isset( $time[ $com['timeline'] ?? '' ] ) ? ', starting ' . esc_html( strtolower( $time[ $com['timeline'] ] ) ) : '' ) . '.</p>';
		}

		$h .= '<h2 class="bid">2. Scope and price</h2>' . (string) apply_filters( 'pwiz_bid_scope_html', self::lines_table_html( $bid['lines'] ), $id, $bid, $t );
		if ( $t['discount'] > 0 ) {
			$h .= '<p>Subtotal ' . esc_html( self::money( $t['yearly'] ) ) . '. Agreement discount -' . esc_html( self::money( $t['discount'] ) ) . '.</p>';
		}
		$h .= '<p style="font-size:20px"><strong>Yearly total: ' . esc_html( self::money( $t['yearly_after'] ) ) . '</strong> <span class="sub">(about ' . esc_html( self::money( $t['monthly'] ) ) . ' a month' . ( null !== $t['per_visit_total'] ? '; ' . esc_html( self::money( $t['per_visit_total'] ) ) . ' per visit for all areas' : '' ) . ')</span></p>';

		$h .= '<h2 class="bid">3. Schedule</h2><p>We will clean ' . esc_html( self::frequency_phrase( $bid['lines'] ) ) . ' on a calendar we agree with you in advance. We tell you the day before, keep walkways passable, and use caution signs on wet surfaces. If weather delays a visit, we reschedule within ' . (int) $snap['weather_days'] . ' days at no charge.</p>';
		$n = 4;
		if ( $snap['photos'] ) {
			$h .= '<h2 class="bid">' . $n++ . '. Proof the work was done</h2><p>After every visit you get a short report with before-and-after photos of each area, so you can show owners and tenants the work was done.</p>';
		}
		$h .= '<h2 class="bid">' . $n++ . '. One point of contact</h2><p>' . esc_html( $snap['owner_name'] ) . ' is your single contact for scheduling, questions and complaints. We respond within ' . esc_html( $snap['response_hours'] ) . ' hours.</p>';
		$h .= '<h2 class="bid">' . $n++ . '. How we work</h2><ul><li>We choose the cleaning method for each surface, with soft washing for siding.</li>';
		if ( '' !== $snap['insurance'] ) {
			$h .= '<li>' . esc_html( $snap['insurance'] ) . '</li>';
		}
		if ( '' !== $snap['wastewater'] ) {
			$h .= '<li>' . esc_html( $snap['wastewater'] ) . '</li>';
		}
		$h .= '</ul>';
		$h .= '<h2 class="bid">' . $n++ . '. What cleaning cannot fix</h2><p>Cleaning removes surface staining. If we see signs of water intrusion, rot or damaged material, we will tell you and send photos so you can arrange repairs. Repairs are not included.</p>';
		$h .= '<h2 class="bid">' . $n++ . '. Terms</h2><ul>';
		foreach ( self::terms_lines( $snap, $bid, $t ) as $line ) {
			$h .= '<li>' . esc_html( $line ) . '</li>';
		}
		$h .= '</ul>';
		$closing = (string) apply_filters( 'pwiz_bid_closing', '' );
		if ( '' !== trim( $closing ) ) {
			$h .= '<p>' . nl2br( esc_html( $closing ) ) . '</p>';
		}

		$h .= '<h2 class="bid">' . $n . '. Accept</h2>';
		$acc = get_post_meta( $id, '_pwiz_bid_accept', true );
		if ( 'accepted' === $status && is_array( $acc ) ) {
			$h .= '<p><strong>Accepted</strong> by ' . esc_html( $acc['name'] . ', ' . $acc['title'] ) . ' on ' . esc_html( wp_date( 'F j, Y', (int) $acc['time'] ) ) . '. ' . esc_html( $snap['owner_name'] ) . ' will contact you to confirm the first visit.</p>';
		} elseif ( 'declined' === $status ) {
			$h .= '<p>You told us this bid is not right for now. If that changes, just reply to our email.</p>';
		} elseif ( $preview ) {
			$h .= '<p class="noprint">The acceptance form appears here for the customer.</p>';
		} elseif ( time() > $until ) {
			$h .= '<p>This bid expired on ' . esc_html( wp_date( 'F j, Y', $until ) ) . '. Please contact us for an updated bid.</p>';
		} else {
			if ( '' !== $error ) {
				$h .= '<p role="alert" style="color:#b32d2e;font-weight:600">' . esc_html( $error ) . '</p>';
			}
			$h .= PWiz_Actions::form_open( 'view', $id, $token )
				. '<label>Your name<input type="text" name="signer_name" maxlength="120" autocomplete="name"></label>'
				. '<label>Your title<input type="text" name="signer_title" maxlength="120" autocomplete="organization-title"></label>'
				. '<label style="font-weight:400;display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="authorized" value="1" style="width:22px;height:22px;flex:none;margin-top:2px"> I am authorized to accept this bid for ' . esc_html( $com['company'] ?? 'my organization' ) . '.</label>'
				. '<p class="sub">We save your name, title, the time and your IP address as a record of your acceptance. Accepting makes this bid our agreement, starting ' . esc_html( $bid['start_date'] ? wp_date( 'F j, Y', strtotime( $bid['start_date'] . ' 12:00:00' ) ) : 'on the agreed date' ) . '.</p>'
				. '<button class="pwiz-btn">Accept this bid</button></form>';
			ob_start();
			do_action( 'pwiz_customer_view_after_accept', $id, $token ); // The Premium add-on adds "Not now" here.
			$h .= ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the add-on that outputs it.
		}
		$s  = PWiz_Settings::get();
		$h .= '<p class="sub" style="margin-top:28px">' . esc_html( $s['business_name'] . ( $s['owner_phone'] ? ' - ' . $s['owner_phone'] : '' ) ) . '</p>';
		return $h;
	}

	/**
	 * Record the customer's acceptance. Returns an error message, or an empty string when accepted.
	 * Needs the bid to be sent and still open, a name and title, and the authorization box ticked.
	 */
	public static function try_accept( $id, array $post ) {
		if ( 'sent' !== (string) get_post_meta( $id, '_pwiz_status', true ) || ! self::has_bid( $id ) ) {
			return 'This bid has already been answered.';
		}
		$bid   = self::get( $id );
		$name  = mb_substr( sanitize_text_field( (string) ( $post['signer_name'] ?? '' ) ), 0, 120 );
		$title = mb_substr( sanitize_text_field( (string) ( $post['signer_title'] ?? '' ) ), 0, 120 );
		$until = (int) ( $bid['valid_until'] ?? 0 );
		if ( '' === $name || '' === $title || empty( $post['authorized'] ) ) {
			return 'Please enter your name and title, and confirm you are authorized to accept.';
		}
		if ( $until && time() > $until ) {
			return 'This bid has expired.';
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		update_post_meta( $id, '_pwiz_bid_accept', array( 'name' => $name, 'title' => $title, 'time' => time(), 'ip' => $ip ) );
		update_post_meta( $id, '_pwiz_won_value', (float) get_post_meta( $id, '_pwiz_final', true ) );
		PWiz_CPT::set_status( $id, 'accepted', 'bid accepted by ' . $name . ', ' . $title );
		PWiz_GA4::send( $id, 'quote_accepted', array( 'value' => (float) get_post_meta( $id, '_pwiz_final', true ) ) );
		PWiz_Mailer::send_owner_accepted( $id );
		do_action( 'pwiz_quote_accepted', $id );
		return '';
	}

	/** The customer's bid page (also used for owner previews). Outputs a page and exits. */
	public static function customer_page( $id, $token, $is_post, array $post, $preview = false ) {
		$bid    = self::get( $id );
		$q      = PWiz_CPT::data( $id );
		$com    = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_commercial', true ) );
		$error  = '';
		if ( $is_post && ! $preview ) {
			$error = self::try_accept( $id, $post );
		}
		$status = (string) get_post_meta( $id, '_pwiz_status', true );
		PWiz_Actions::page( 'Exterior Cleaning Bid for ' . ( $com['company'] ?? $q['name'] ), self::render_body( $id, $token, $bid, $status, $error, $preview ), true );
	}
}
