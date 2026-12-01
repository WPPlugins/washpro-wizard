<?php
defined( 'ABSPATH' ) || exit;

/**
 * The owner sizes the property and sends the quote.
 *
 * Customers never measure anything. A request arrives with the services they want and a typical range. The owner looks at the
 * satellite map and taps a size for each service; the shop's own price for that size fills in, and one more tap sends the quote.
 * (Premium can suggest the sizes from the satellite image, or price the quote automatically.) Prices always come from the
 * shop's settings on the server, never from the browser.
 */
class PWiz_Sizing {

	public static function init() {
		add_action( 'admin_post_pwiz_admin_size', array( __CLASS__, 'admin_size' ) );
	}

	/** Services in a quote that need a size. */
	private static function lines( array $items ) {
		$out = array();
		foreach ( $items as $i => $it ) {
			if ( isset( PWiz_Pricing::services()[ $it['key'] ?? '' ] ) ) {
				$out[ $i ] = $it;
			}
		}
		return $out;
	}

	/** Paid extras the customer ticked, as quote lines. */
	public static function extras( $id ) {
		$in    = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_inputs', true ) );
		$picks = array_map( 'absint', (array) ( $in['addons'] ?? array() ) );
		$out   = array();
		foreach ( PWiz_Settings::addons() as $i => $a ) {
			if ( ! $a['included'] && in_array( $i, $picks, true ) ) {
				$out[] = array( 'key' => 'addon_' . $i, 'label' => $a['label'], 'detail' => 'Add-on', 'low' => $a['price'], 'high' => $a['price'], 'final' => $a['price'] );
			}
		}
		return $out;
	}

	/**
	 * Price the quote from the sizes the owner tapped.
	 *
	 * @param array $post size[i] (a size, or "custom"), amount[i] (used with "custom"), note.
	 * @return array ok, msg
	 */
	public static function apply( $id, array $post ) {
		$status = (string) get_post_meta( $id, '_pwiz_status', true );
		if ( 'pending_review' !== $status || ! get_post_meta( $id, '_pwiz_sizing', true ) ) {
			return array( 'ok' => false, 'msg' => 'This quote was already sent.' );
		}
		$q       = PWiz_CPT::data( $id );
		$in      = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_inputs', true ) );
		$stories = (string) ( $in['stories'] ?? '' );
		$sizes   = (array) ( $post['size'] ?? array() );
		$amounts = (array) ( $post['amount'] ?? array() );
		$items   = array();
		foreach ( self::lines( $q['items'] ) as $i => $it ) {
			$choice = sanitize_key( (string) ( $sizes[ $i ] ?? '' ) );
			$own    = apply_filters( 'pwiz_sizing_line', null, $it, $i, $post, $id ); // An add-on may price this line itself (Premium: by area).
			$extra  = array();
			if ( is_array( $own ) ) {
				if ( ! empty( $own['error'] ) ) {
					return array( 'ok' => false, 'msg' => (string) $own['error'] );
				}
				$price  = (float) $own['price'];
				$detail = (string) $own['detail'];
				$extra  = (array) ( $own['extra'] ?? array() );
			} elseif ( 'custom' === $choice ) {
				$price  = round( max( 0, min( 1000000, (float) ( $amounts[ $i ] ?? 0 ) ) ), 2 );
				$detail = 'Custom price';
			} else {
				$p      = PWiz_Pricing::price_for( $it['key'], $choice, $stories );
				$price  = $p ? (float) $p['price'] : 0;
				$detail = $p ? $p['detail'] : '';
			}
			if ( $price <= 0 ) {
				return array( 'ok' => false, 'msg' => 'Choose a size or enter a price for ' . strtolower( $it['label'] ) . '.' );
			}
			$items[] = array_merge( $extra, array( 'key' => $it['key'], 'label' => $it['label'], 'detail' => $detail, 'low' => $price, 'high' => $price, 'final' => $price ) );
		}
		if ( ! $items ) {
			return array( 'ok' => false, 'msg' => 'There is nothing to price.' );
		}
		$items = array_merge( $items, self::extras( $id ) );
		$total = max( array_sum( wp_list_pluck( $items, 'final' ) ), (float) PWiz_Settings::get( 'min_job' ) );
		update_post_meta( $id, '_pwiz_items', $items );
		update_post_meta( $id, '_pwiz_final', $total );
		update_post_meta( $id, '_pwiz_low', $total );
		update_post_meta( $id, '_pwiz_high', $total );
		update_post_meta( $id, '_pwiz_unpriced', 0 );
		update_post_meta( $id, '_pwiz_sizing', 0 );
		update_post_meta( $id, '_pwiz_note', wp_slash( sanitize_textarea_field( (string) ( $post['note'] ?? '' ) ) ) );
		return array( 'ok' => true, 'msg' => 'Priced.' );
	}

	/** The size chips for every service, with the shop's own prices. */
	public static function form_fields( $id, array $chosen = array(), array $post = array() ) {
		$q       = PWiz_CPT::data( $id );
		$in      = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_inputs', true ) );
		$stories = (string) ( $in['stories'] ?? '' );
		$sug     = (array) apply_filters( 'pwiz_size_suggestions', array(), $id );
		$extras  = self::extras( $id );
		$min     = (float) PWiz_Settings::get( 'min_job' );
		$home    = PWiz_CPT::arr( get_post_meta( $id, PWiz_Home::META, true ) ); // The customer's own size cards, as a starting point.

		PWiz_Assets::css( 'sizing', '.pwiz-chips{border:1px solid #c3c4c7;border-radius:8px;padding:10px 12px;margin:0 0 14px;min-width:0}.pwiz-chips legend{font-weight:700;padding:0 4px}.pwiz-chip{display:flex;align-items:center;gap:12px;margin:8px 0;padding:12px;border:1px solid #8c8f94;border-radius:8px;font-weight:600;min-height:52px;background:#fff;cursor:pointer}.pwiz-chip input{display:inline-block;width:22px;height:22px;margin:0;flex:none}.pwiz-chip span{display:flex;flex-direction:column;flex:1}.pwiz-chip small{font-weight:400;color:#50575e}.pwiz-chip b{font-weight:700;white-space:nowrap}.pwiz-sugg{display:inline-block;font-size:12px;background:#1F5BD6;color:#fff;border-radius:10px;padding:1px 8px;margin-left:6px;font-weight:600}.pwiz-chip input[type=number]{width:120px;display:inline-block;margin:0}.pwiz-total{font-size:20px;margin:16px 0}.pwiz-mapbtn{display:block;text-align:center;text-decoration:none;border:1px solid #1F5BD6;color:#1F5BD6;border-radius:8px;padding:12px;font-weight:700;margin:10px 0 16px}' );
		$h = '';
		foreach ( self::lines( $q['items'] ) as $i => $it ) {
			$svc   = $it['key'];
			$group = PWiz_Pricing::group_for( $svc );
			$mine  = in_array( $svc, array( 'driveway', 'patio' ), true ) ? (string) ( $home[ $svc . '_size' ] ?? '' ) : ( in_array( $svc, array( 'house', 'roof' ), true ) ? (string) ( $home['home_size'] ?? '' ) : '' );
			$mine  = in_array( $mine, PWiz_Pricing::priced_sizes( $svc ), true ) ? $mine : '';
			$pick  = (string) ( $chosen[ $i ] ?? ( $sug[ $svc ] ?? $mine ) );
			$own   = (string) apply_filters( 'pwiz_sizing_fieldset', '', $svc, $i, $it, $id, $post ); // An add-on may supply the whole input block for this service.
			if ( '' !== $own ) {
				$h .= $own;
				continue;
			}
			$h    .= '<fieldset class="pwiz-chips"><legend>' . esc_html( $it['label'] ) . '</legend>';
			foreach ( PWiz_Pricing::priced_sizes( $svc ) as $k ) {
				$p  = PWiz_Pricing::price_for( $svc, $k, $stories );
				$z  = PWiz_Pricing::sizes( $group )[ $k ];
				$h .= '<label class="pwiz-chip"><input type="radio" name="size[' . (int) $i . ']" value="' . esc_attr( $k ) . '" data-price="' . esc_attr( (string) $p['price'] ) . '"' . checked( $pick, $k, false ) . '><span>' . esc_html( $z[0] ) . ( ( $sug[ $svc ] ?? '' ) === $k ? '<em class="pwiz-sugg">Suggested</em>' : '' ) . '<small>' . esc_html( $z[1] ) . '</small></span><b>' . esc_html( PWiz_Pricing::money( $p['price'] ) ) . '</b></label>';
			}
			$h .= '<label class="pwiz-chip"><input type="radio" name="size[' . (int) $i . ']" value="custom" data-price="0"' . checked( $pick, 'custom', false ) . '><span>Other price</span><input type="number" name="amount[' . (int) $i . ']" min="0" step="5" inputmode="decimal" aria-label="Other price for ' . esc_attr( strtolower( $it['label'] ) ) . '"></label></fieldset>';
		}
		if ( $extras ) {
			$h .= '<p class="sub">Extras the customer chose: ' . esc_html( implode( ', ', array_map( function ( $e ) { return $e['label'] . ' (+' . PWiz_Pricing::money( $e['final'] ) . ')'; }, $extras ) ) ) . '</p>';
		}
		$h .= '<p class="pwiz-total" data-min="' . esc_attr( (string) $min ) . '" data-extras="' . esc_attr( (string) array_sum( wp_list_pluck( $extras, 'final' ) ) ) . '">Quote total: <strong>$0</strong></p>';
		$h .= '<label>Note to customer (optional)<textarea name="note" rows="3">' . esc_textarea( $q['note'] ) . '</textarea></label>';
		// Adds up the chosen sizes as you tap. Prices are re-read on the server when you send, so this is only a preview.
		PWiz_Assets::js( 'sizing', 'sizing.js' );
		return $h;
	}

	/** The phone page opened from the owner email. Outputs a page and exits. */
	public static function token_page( $id, $token, $is_post, array $post ) {
		$q = PWiz_CPT::data( $id );
		if ( 'pending_review' !== $q['status'] ) {
			PWiz_Actions::page( 'Already handled', '<p>This quote was already sent.</p>' . PWiz_Actions::dashboard_link() );
		}
		$note = '';
		if ( $is_post ) {
			$res = self::apply( $id, $post );
			if ( $res['ok'] ) {
				PWiz_Actions::send_quote( $id, 'sized and sent by email link' );
				PWiz_Actions::page( 'Quote sent', '<p>Sent the quote to ' . esc_html( $q['name'] ) . '.</p>' . PWiz_Actions::dashboard_link() );
			}
			$note = '<p role="alert" style="color:#b32d2e;font-weight:600">' . esc_html( $res['msg'] ) . '</p>';
		}
		ob_start();
		do_action( 'pwiz_owner_page_top', $id, $token ); // Premium shows the satellite view and measuring tool here.
		$top = ob_get_clean();
		$com = '<a class="pwiz-mapbtn" href="' . esc_url( PWiz_Mailer::map_url( $q['address'] ) ) . '" target="_blank" rel="noopener noreferrer">Open the satellite map</a>';
		PWiz_Actions::page(
			'Size and send the quote',
			$note . '<p>' . esc_html( $q['name'] . ' - ' . $q['address'] ) . '</p>' . PWiz_Home::email_block( $id ) . $com . $top
			. PWiz_Actions::form_open( 'edit', $id, $token )
			. '<p class="sub">Look at the property, tap a size for each service, and send. The prices are yours from Settings.</p>'
			. self::form_fields( $id, $is_post ? array_map( 'sanitize_key', (array) ( $post['size'] ?? array() ) ) : array(), $is_post ? $post : array() )
			. '<button class="pwiz-btn">Send quote</button></form>',
			true
		);
	}

	/** wp-admin: open the phone sizing page without needing the owner email. */
	public static function admin_size() {
		$id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		check_admin_referer( 'pwiz_admin_size_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$ttl = (int) PWiz_Settings::get( 'token_ttl_days' );
		wp_safe_redirect( PWiz_Tokens::url( $id, 'edit', PWiz_Tokens::create( $id, 'edit', $ttl ) ) );
		exit;
	}
}
