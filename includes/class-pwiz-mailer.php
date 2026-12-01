<?php
defined( 'ABSPATH' ) || exit;

class PWiz_Mailer {

	public static function init() {
		add_action( 'pwiz_reminder', array( __CLASS__, 'reminder' ) );
	}

	public static function reminder( $id ) {
		if ( 'pending_review' === get_post_meta( $id, '_pwiz_status', true ) ) {
			self::send_owner( $id, true );
		}
	}

	public static function source_label( $attr ) {
		if ( ! empty( $attr['gclid'] ) ) {
			return 'Google Ads';
		}
		if ( ! empty( $attr['utm_source'] ) ) {
			return $attr['utm_source'] . ( ! empty( $attr['utm_medium'] ) ? ' / ' . $attr['utm_medium'] : '' );
		}
		return 'Direct or organic';
	}

	public static function street( $address ) {
		$parts = explode( ',', $address );
		return trim( $parts[0] );
	}

	/** Plain Google Maps link (no API key). Opens the property in satellite view. */
	public static function map_url( $address ) {
		return 'https://www.google.com/maps?q=' . rawurlencode( $address ) . '&t=k&z=20';
	}

	public static function button( $url, $label, $bg ) {
		return '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $bg ) . ';color:' . esc_attr( PWiz_Style::contrast_text( $bg ) ) . ';text-decoration:none;font-weight:600;padding:14px 20px;border-radius:6px;margin:0 8px 10px 0;min-width:44px;text-align:center">' . esc_html( $label ) . '</a>';
	}

	/** The first word of a customer's name, for a greeting. */
	public static function first_name( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		return ( $parts && '' !== $parts[0] ) ? mb_substr( $parts[0], 0, 40 ) : 'there';
	}

	/** Plain text for the first line of the inbox list. */
	private static function auto_preheader( $inner ) {
		$t = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( preg_replace( '#<h1[^>]*>.*?</h1>#is', '', (string) $inner ) ), ENT_QUOTES, 'UTF-8' ) ) );
		return mb_substr( $t, 0, 110 );
	}

	/**
	 * Every email the plugin sends goes inside this one frame: a header (the company name, or the logo in Premium), the message, and a footer.
	 * Built from tables with every style written inline, so it holds up in mail programs that drop style sheets. A small style block only
	 * adds a dark mode for programs that support one.
	 *
	 * @param string $inner     The message, as HTML.
	 * @param string $audience  'customer' or 'owner' (the footer says who the email is for).
	 * @param string $preheader The line shown after the subject in an inbox list.
	 */
	public static function wrap( $inner, $audience = 'customer', $preheader = '' ) {
		$s      = PWiz_Settings::get();
		$shop   = (string) $s['business_name'];
		$accent = PWiz_Style::accent_email();
		$on     = PWiz_Style::contrast_text( $accent );
		$logo   = PWiz_Settings::logo_url(); // The logo chosen in Settings (Free and Premium), secure images only.
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$phone  = trim( (string) $s['owner_phone'] );
		$extra  = trim( (string) apply_filters( 'pwiz_email_footer_text', '' ) );
		$pre    = '' !== trim( (string) $preheader ) ? trim( (string) $preheader ) : self::auto_preheader( $inner );

		if ( $logo ) {
			$head = '<tr><td class="pw-logo" style="background:#ffffff;border-bottom:4px solid ' . esc_attr( $accent ) . ';padding:22px 32px"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $shop ) . '" width="200" style="display:block;border:0;outline:none;height:auto;max-width:200px"></td></tr>';
		} else {
			$head = '<tr><td style="background:' . esc_attr( $accent ) . ';padding:22px 32px"><span style="font-size:20px;line-height:1.3;font-weight:700;color:' . esc_attr( $on ) . '">' . esc_html( $shop ) . '</span></td></tr>';
		}
		$reason = 'owner' === $audience
			? 'This is a notification from the quote form on ' . $host . '.'
			: 'You are getting this email because you asked for a quote on ' . $host . '.';
		$foot   = '';
		if ( '' !== $extra ) {
			$foot .= '<p class="pw-muted" style="margin:0 0 8px;font-size:13px;line-height:1.5;color:#50575e">' . esc_html( $extra ) . '</p>';
		}
		$foot .= '<p class="pw-muted" style="margin:0;font-size:13px;line-height:1.5;color:#50575e"><strong class="pw-text" style="color:#1d2327">' . esc_html( $shop ) . '</strong>' . ( '' !== $phone ? ' &middot; ' . esc_html( $phone ) : '' ) . '<br>' . esc_html( $reason ) . '</p>';

		$dark = '@media (prefers-color-scheme:dark){.pw-bg{background:#111418!important}.pw-card{background:#1c2026!important}.pw-text{color:#f0f1f3!important}.pw-muted{color:#aeb4bb!important}.pw-rule{border-color:#343a42!important}.pw-top{border-top-color:#f0f1f3!important}.pw-foot{background:#15181c!important}.pw-link{color:#8ab4ff!important}.pw-warn{color:#f0b429!important}.pw-bad{color:#ff8a80!important}}';

		$html  = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"><title>' . esc_html( $shop ) . '</title><style>' . $dark . '</style></head>';
		$html .= '<body class="pw-bg" style="margin:0;padding:0;background:#eef0f3">';
		$html .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#eef0f3;font-size:1px;line-height:1px">' . esc_html( $pre ) . str_repeat( '&#8199;&#847;', 24 ) . '</div>';
		$html .= '<table role="presentation" class="pw-bg" width="100%" cellpadding="0" cellspacing="0" style="background:#eef0f3"><tr><td align="center" style="padding:24px 12px">';
		$html .= '<table role="presentation" class="pw-card" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:10px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;color:#1d2327">';
		$html .= $head;
		$html .= '<tr><td class="pw-text" style="padding:30px 32px 28px;font-size:16px;line-height:1.5;color:#1d2327">' . $inner . '</td></tr>';
		$html .= '<tr><td class="pw-foot pw-rule" style="background:#f6f7f9;padding:20px 32px;border-top:1px solid #e3e5e8">' . $foot . '</td></tr>';
		$html .= '</table></td></tr></table></body></html>';
		return (string) apply_filters( 'pwiz_email_html', $html, $inner );
	}

	/** A plain-text version of an email, sent alongside the HTML. Links keep their address, so the button still works. */
	public static function html_to_text( $html ) {
		$t = (string) $html;
		$t = preg_replace( '#<(head|style|script)\b.*?</\1>#is', '', $t );
		$t = preg_replace( '#<div style="display:none.*?</div>#is', '', $t );
		$t = preg_replace_callback( '#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', function ( $m ) {
			$label = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[2] ) ) );
			$url   = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
			if ( 0 === strpos( $url, 'tel:' ) || '' === $label || $label === $url ) {
				return $label;
			}
			return $label . ' (' . $url . ')';
		}, $t );
		$t = preg_replace( '#<br\s*/?>#i', "\n", $t );
		$t = preg_replace( '#</(p|h1|h2|h3|div|tr|table)>#i', "\n\n", $t );
		$t = preg_replace( '#</td>#i', '  ', $t );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' );
		$t = str_replace( "\xC2\xA0", ' ', $t );
		$t = preg_replace( '/[ \t]+/', ' ', $t );
		$t = preg_replace( "/ *\n */", "\n", $t );
		$t = preg_replace( "/\n{3,}/", "\n\n", $t );
		return trim( $t ) . "\n";
	}

	public static function items_table( $items, $mode, $total = '' ) {
		$html = '<table role="presentation" class="pw-top" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%;margin:16px 0;border-top:2px solid #1d2327">';
		foreach ( $items as $it ) {
			if ( 'range' === $mode ) {
				if ( ! $it['low'] && ! $it['high'] ) {
					$amt = 'To be quoted';
				} elseif ( $it['low'] == $it['high'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
					$amt = PWiz_Pricing::money( $it['low'] );
				} else {
					$amt = PWiz_Pricing::money( $it['low'] ) . '-' . PWiz_Pricing::money( $it['high'] );
				}
			} else {
				$amt = PWiz_Pricing::money( $it['final'] );
			}
			$detail = str_replace( 'sq ft', 'sq&nbsp;ft', esc_html( $it['detail'] ) ); // Keep "sq ft" together at the end of a line.
			$html  .= '<tr><td class="pw-rule" style="padding:14px 0;border-bottom:1px solid #e3e5e8;vertical-align:top"><div style="font-size:16px;font-weight:600">' . esc_html( $it['label'] ) . '</div><div class="pw-muted" style="font-size:14px;line-height:1.4;color:#50575e;padding-top:3px">' . $detail . '</div></td>';
			$html  .= '<td class="pw-rule" align="right" style="padding:14px 0 14px 16px;border-bottom:1px solid #e3e5e8;vertical-align:top;font-size:16px;font-weight:600;white-space:nowrap">' . esc_html( $amt ) . '</td></tr>';
		}
		if ( '' !== $total ) {
			$html .= '<tr><td style="padding:16px 0 4px;font-size:16px;font-weight:600">Total</td><td align="right" style="padding:16px 0 4px 16px;font-size:26px;line-height:1.2;font-weight:700;white-space:nowrap">' . esc_html( $total ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	/** A full-width button that holds up in mail programs that ignore most styling. */
	public static function button_block( $url, $label, $bg ) {
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0 8px"><tr><td align="center" bgcolor="' . esc_attr( $bg ) . '" style="border-radius:8px"><a href="' . esc_url( $url ) . '" style="display:block;padding:16px 24px;font-size:17px;font-weight:700;line-height:1.2;color:' . esc_attr( PWiz_Style::contrast_text( $bg ) ) . ';text-decoration:none;border-radius:8px">' . esc_html( $label ) . '</a></td></tr></table>';
	}

	public static function mail( $to, $subject, $html, $reply_to = '', $preheader = '' ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		$subject  = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $subject ) ) ); // A subject is plain text on one line, whatever a customer typed.
		$audience = 0 === strcasecmp( (string) $to, (string) PWiz_Settings::get( 'owner_email' ) ) ? 'owner' : 'customer';
		$body     = self::wrap( $html, $audience, $preheader );
		$alt      = self::html_to_text( $body );
		$set_alt  = function ( $mailer ) use ( $alt ) {
			$mailer->AltBody = $alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- a property of PHPMailer.
		};
		// The sender name is the company name, not "WordPress". Only the name changes; the address stays what the site or its mail plugin uses.
		$shop      = trim( wp_strip_all_tags( (string) PWiz_Settings::get( 'business_name' ) ) );
		$from_name = function ( $name ) use ( $shop ) {
			return '' !== $shop ? $shop : $name;
		};
		add_filter( 'wp_mail_from_name', $from_name, 99 );
		add_action( 'phpmailer_init', $set_alt );
		PWiz_MailCheck::begin();
		$ok = wp_mail( $to, $subject, $body, $headers );
		PWiz_MailCheck::end( $to, $subject, $ok );
		remove_action( 'phpmailer_init', $set_alt );
		remove_filter( 'wp_mail_from_name', $from_name, 99 );
		return $ok;
	}

	/** "within 2 hours", "within 1 hour", "within 30 minutes", or "as soon as we can" when no time is promised. */
	public static function hours_phrase( $hours ) {
		$h = (float) $hours;
		if ( $h <= 0 ) {
			return 'as soon as we can';
		}
		if ( $h < 1 ) {
			return 'within ' . max( 5, (int) ( round( $h * 60 / 5 ) * 5 ) ) . ' minutes';
		}
		if ( abs( $h - 1 ) < 0.005 ) {
			return 'within 1 hour';
		}
		return 'within ' . rtrim( rtrim( number_format( $h, 1, '.', '' ), '0' ), '.' ) . ' hours';
	}

	/** What the customer asked for, as a plain list: the services of a home quote, or of a business request. */
	public static function ack_services( $id, array $q ) {
		$labels = array();
		foreach ( (array) $q['items'] as $it ) {
			if ( ! empty( $it['label'] ) ) {
				$labels[] = (string) $it['label'];
			}
		}
		if ( ! $labels ) {
			$com = get_post_meta( $id, '_pwiz_commercial', true );
			foreach ( is_array( $com ) ? (array) ( $com['services'] ?? array() ) : array() as $l ) {
				if ( is_string( $l ) && '' !== $l ) {
					$labels[] = $l;
				}
			}
		}
		return implode( ', ', array_slice( $labels, 0, 12 ) );
	}

	/**
	 * The instant reply: sent the moment a request is saved, once per request. A shop that is slow to price a quote still answers
	 * within seconds. Replies go to the shop's email. At most two of these go to one address an hour, so the form cannot be used to
	 * fill someone else's inbox.
	 */
	public static function send_ack( $id ) {
		$s = PWiz_Settings::get();
		if ( ! (int) $s['ack_on'] || get_post_meta( $id, '_pwiz_ack', true ) ) {
			return false;
		}
		$q = PWiz_CPT::data( $id );
		if ( ! is_email( $q['email'] ) ) {
			return false;
		}
		$key = 'pwiz_ack_' . md5( strtolower( $q['email'] ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 2 ) {
			PWiz_CPT::log( $id, 'instant reply not sent (this email address already received two in the last hour)' );
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$parts = preg_split( '/\s+/', trim( $q['name'] ) );
		$first = ( $parts && '' !== $parts[0] ) ? mb_substr( $parts[0], 0, 40 ) : 'there';
		$biz   = (string) $s['business_name'];
		$when  = self::hours_phrase( $s['response_hours'] );
		$com   = get_post_meta( $id, '_pwiz_commercial', true );
		if ( ! empty( $com ) ) {
			$next = trim( (string) $s['commercial_message'] . ' ' . $biz . ' will reach out ' . $when . '.' ); // A business gets a bid, not a price, so use the shop's own words.
		} elseif ( get_post_meta( $id, '_pwiz_unpriced', true ) && (float) get_post_meta( $id, '_pwiz_high', true ) <= 0 ) {
			$next = trim( (string) $s['unusual_message'] . ' ' . $biz . ' will reach out ' . $when . '.' );
		} elseif ( PWiz_Home::needs_review( $id ) ) {
			$next = 'Your price is an estimate, confirmed after a quick call. ' . $biz . ' will call you ' . $when . ' to confirm it before anything\'s booked.';
		} else {
			$next = $biz . ' will look at your property and confirm your exact price ' . $when . '.';
		}
		$svc   = self::ack_services( $id, $q );
		$phone = trim( (string) $s['owner_phone'] );

		$html  = '<p>Hi ' . esc_html( $first ) . ',</p>';
		$html .= '<p>Thanks for asking ' . esc_html( $biz ) . ' for a quote. Here’s what we received:</p>';
		$html .= '<p><strong>Address:</strong> ' . esc_html( $q['address'] ) . ( '' !== $svc ? '<br><strong>Services:</strong> ' . esc_html( $svc ) : '' ) . '</p>';
		$html .= '<p>' . esc_html( $next ) . ( '' !== $phone ? ' You can call us any time at ' . esc_html( $phone ) . '.' : '' ) . '</p>';

		$subject = 'We got your request, ' . preg_replace( '/[\r\n]+/', ' ', $first );
		$sent    = self::mail( $q['email'], $subject, $html, (string) $s['owner_email'] );
		if ( $sent ) {
			update_post_meta( $id, '_pwiz_ack', time() );
			PWiz_CPT::log( $id, 'instant reply emailed to the customer' );
		} else {
			$last = PWiz_MailCheck::log();
			PWiz_CPT::log( $id, 'instant reply could not be sent' . ( ! empty( $last[0]['err'] ) ? ': ' . $last[0]['err'] : '' ) );
		}
		return (bool) $sent;
	}

	/** Owner alert. Priced quotes get Approve / Edit / Call / Satellite; call-back requests get Call / Text / Satellite / Set Price. Fresh tokens each time. */
	public static function send_owner( $id, $reminder = false ) {
		$s        = PWiz_Settings::get();
		$q        = PWiz_CPT::data( $id );
		$ttl      = (int) $s['token_ttl_days'];
		$unpriced = $q['final'] <= 0 && (bool) get_post_meta( $id, '_pwiz_unpriced', true );
		$ctype    = (string) get_post_meta( $id, '_pwiz_ctype', true );
		$pref     = (string) get_post_meta( $id, '_pwiz_contact_pref', true );
		$shape    = (bool) get_post_meta( $id, '_pwiz_shape', true );
		$sizing   = (bool) get_post_meta( $id, '_pwiz_sizing', true ) && ! $shape;
		$digits   = preg_replace( '/[^0-9+]/', '', $q['phone'] );
		$review   = PWiz_Home::needs_review( $id ); // 0.5.3: "not sure", the largest size, or a photo.

		$edit = PWiz_Tokens::url( $id, 'edit', PWiz_Tokens::create( $id, 'edit', $ttl ) );
		$com  = get_post_meta( $id, '_pwiz_commercial', true );
		$com  = is_array( $com ) ? $com : null;

		if ( $com ) {
			$subject = sprintf(
				'%s[%s] Commercial request: %s (%s)',
				$reminder ? 'Reminder: ' : '',
				strtoupper( PWiz_Commercial::band_label( $com['band'] ) ),
				$com['company'],
				PWiz_Commercial::roles()[ $com['role'] ] ?? 'contact'
			);
		} elseif ( $sizing ) {
			$subject = sprintf( '%sNew quote request to size: %s, %s', $reminder ? 'Reminder: ' : '', $q['name'], self::street( $q['address'] ) );
		} elseif ( $unpriced ) {
			$subject = sprintf( '%sNew call-back request: %s, %s', $reminder ? 'Reminder: ' : '', $q['name'], self::street( $q['address'] ) );
		} else {
			$subject = sprintf(
				'%sNew quote request: %s, %s (%s-%s est.)',
				$reminder ? 'Reminder: ' : '',
				$q['name'],
				self::street( $q['address'] ),
				PWiz_Pricing::money( $q['low'] ),
				PWiz_Pricing::money( $q['high'] )
			);
		}

		if ( $review && ! $com ) {
			$subject = 'Needs review: ' . $subject;
		}

		$html  = '<p><strong>' . esc_html( $q['name'] ) . '</strong> ' . ( $com ? 'asked for a bid on' : 'requested a quote for' ) . ' <strong>' . esc_html( $q['address'] ) . '</strong><br>';
		$html .= 'Phone: ' . esc_html( '' !== trim( $q['phone'] ) ? $q['phone'] : 'not given' ) . ' &middot; Email: ' . esc_html( $q['email'] ) . ' &middot; Source: ' . esc_html( self::source_label( $q['attr'] ) );
		if ( 'commercial' === $ctype ) {
			$html .= ' &middot; Commercial property';
		}
		if ( $pref ) {
			$html .= ' &middot; Prefers: ' . esc_html( $pref );
		}
		$html .= '</p>';

		if ( $com ) {
			$html .= PWiz_Commercial::email_block( $com );
			$html .= '<p style="color:#b32d2e"><strong>No price was shown.</strong> Call to set up a site walk, then send your bid.</p>';
		} elseif ( $sizing ) {
			$html .= '<p class="pw-warn" style="color:#996800"><strong>No price yet.</strong> The customer saw a typical range of ' . esc_html( PWiz_Pricing::money( $q['low'] ) . '-' . PWiz_Pricing::money( $q['high'] ) ) . '. Check the property on the satellite map, tap a size for each service, and send.</p>';
		} elseif ( $unpriced ) {
			$why   = $shape ? 'Unusual property shape. Check the satellite map, then set a price.' : 'Commercial property. Call the customer, then set a price.';
			$html .= '<p class="pw-bad" style="color:#b32d2e"><strong>No price was shown to the customer.</strong> ' . esc_html( $why ) . '</p>';
		}

		if ( ! $com ) {
			// Premium links a flagged request straight to the satellite measuring tool on the sizing page.
			$html .= PWiz_Home::email_block( $id, $review ? (string) apply_filters( 'pwiz_review_measure_url', '', $id, $edit ) : '' );
			$html .= self::items_table( $q['items'], 'range' );
		}

		if ( ! $unpriced ) {
			$html .= '<p style="font-size:18px"><strong>Total range: ' . esc_html( PWiz_Pricing::money( $q['low'] ) . '-' . PWiz_Pricing::money( $q['high'] ) ) . '</strong></p>';
		}

		$html = (string) apply_filters( 'pwiz_owner_email_extra', $html, $id ); // Add-ons (for example, the satellite check) add a section here.

		$buttons = '';
		if ( ! $unpriced ) {
			$approve  = PWiz_Tokens::url( $id, 'approve', PWiz_Tokens::create( $id, 'approve', $ttl ) );
			$buttons .= self::button( $approve, 'Approve & Send ' . PWiz_Pricing::money( $q['final'] ), PWiz_Style::accent_email() ) . self::button( $edit, 'Edit Quote', '#2c3338' );
		}
		if ( '' !== $digits ) {
			$buttons .= self::button( 'tel:' . $digits, 'Call Customer', '#2c3338' );
		}
		if ( 'text' === $pref && '' !== $digits ) {
			$buttons .= self::button( 'sms:' . $digits, 'Text Customer', '#2c3338' );
		}
		$buttons .= self::button( self::map_url( $q['address'] ), 'View on Satellite Map', '#2c3338' );
		$buttons .= self::button( PWiz_VCard::token_url( $id ), 'Add to Contacts', '#2c3338' );
		if ( $unpriced ) {
			$buttons .= self::button( $edit, ( $com ? 'Build & Send Bid' : ( $sizing ? 'Size & Send Quote' : 'Set Price & Send' ) ), PWiz_Style::accent_email() );
		}
		$html .= '<p>' . $buttons . '</p>';
		$html .= '<p class="pw-muted" style="color:#646970;font-size:14px">' . ( $unpriced ? 'Setting a price sends the customer your final quote.' : 'Approving sends the customer your final quote.' ) . ' Links expire in ' . $ttl . ' days.</p>';

		return self::mail( $s['owner_email'], $subject, $html, $q['email'] );
	}

	/** Final quote to the customer, with a tokenized view/accept link. */
	public static function send_customer( $id ) {
		$s      = PWiz_Settings::get();
		$q      = PWiz_CPT::data( $id );
		$days   = 30; // The customer's link lasts 30 days (decision D3); the email says until when.
		$url    = PWiz_Tokens::url( $id, 'view', PWiz_Tokens::create( $id, 'view', $days ) );
		$until  = wp_date( 'F j, Y', time() + $days * DAY_IN_SECONDS );
		$o_mail = (string) $s['owner_email'];
		$accent = PWiz_Style::accent_email();
		$phone  = trim( (string) $s['owner_phone'] );

		$subject = sprintf( 'Your %s quote for %s: %s', $s['business_name'], self::street( $q['address'] ), PWiz_Pricing::money( $q['final'] ) );

		$html  = '<h1 style="margin:0 0 12px;font-size:26px;line-height:1.25;font-weight:700">Your quote is ready</h1>';
		$html .= '<p style="margin:0 0 6px">Hi ' . esc_html( self::first_name( $q['name'] ) ) . ',</p>';
		$html .= '<p style="margin:0">Here is your quote for <strong>' . esc_html( $q['address'] ) . '</strong>.</p>';
		$html .= self::items_table( $q['items'], 'final', PWiz_Pricing::money( $q['final'] ) );
		if ( $q['note'] ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0 0"><tr><td style="border-left:4px solid ' . esc_attr( $accent ) . ';padding:4px 0 4px 14px;font-size:15px;line-height:1.55"><div class="pw-muted" style="font-size:13px;font-weight:600;color:#50575e;padding-bottom:3px">A note from ' . esc_html( $s['business_name'] ) . '</div>' . nl2br( esc_html( $q['note'] ) ) . '</td></tr></table>';
		}
		$html .= self::button_block( $url, 'View and accept your quote', $accent );
		$html .= '<p class="pw-muted" style="margin:0;font-size:14px;line-height:1.5;color:#50575e;text-align:center">This quote is valid until ' . esc_html( $until ) . '.</p>';
		$next  = trim( (string) apply_filters( 'pwiz_email_quote_extra', '' ) );
		if ( '' !== $next ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 0"><tr><td class="pw-foot" style="background:#f6f7f9;border-radius:8px;padding:16px 18px;font-size:14px;line-height:1.5"><strong>What happens next</strong><br>' . esc_html( $next ) . '</td></tr></table>';
		}
		$digits = preg_replace( '/[^0-9+]/', '', $phone );
		$mail_a = is_email( $o_mail ) ? '<a class="pw-link" href="mailto:' . esc_attr( $o_mail ) . '" style="color:' . esc_attr( $accent ) . ';font-weight:600;text-decoration:underline">' . esc_html( $o_mail ) . '</a>' : '';
		$html  .= '<p style="margin:22px 0 0;font-size:15px;line-height:1.55">' . ( '' !== $phone && '' !== $digits
			? 'Questions? Reply to this email' . ( '' !== $mail_a ? ' (' . $mail_a . ')' : '' ) . ' or call <a class="pw-link" href="tel:' . esc_attr( $digits ) . '" style="color:' . esc_attr( $accent ) . ';font-weight:600;text-decoration:underline;white-space:nowrap">' . esc_html( $phone ) . '</a>.'
			: 'Questions? Reply to this email' . ( '' !== $mail_a ? ' (' . $mail_a . ')' : '' ) . '.' ) . '</p>';

		$pre = sprintf( 'Your quote for %s is %s. Open it to see the details and accept.', self::street( $q['address'] ), PWiz_Pricing::money( $q['final'] ) );
		return self::mail( $q['email'], $subject, $html, $s['owner_email'], $pre );
	}

	public static function send_owner_accepted( $id ) {
		$s = PWiz_Settings::get();
		$q = PWiz_CPT::data( $id );
		$html  = '<p><strong>' . esc_html( $q['name'] ) . '</strong> accepted the ' . esc_html( PWiz_Pricing::money( $q['final'] ) ) . ' quote for ' . esc_html( $q['address'] ) . '.</p>';
		$tel   = preg_replace( '/[^0-9+]/', '', $q['phone'] );
		$html .= '<p>Phone: ' . esc_html( '' !== $tel ? $q['phone'] : 'not given' ) . ' &middot; Email: ' . esc_html( $q['email'] ) . '</p>';
		$html .= '<p>' . ( '' !== $tel ? self::button( 'tel:' . $tel, 'Call to schedule', PWiz_Style::accent_email() ) : self::button( 'mailto:' . $q['email'], 'Email to schedule', PWiz_Style::accent_email() ) ) . '</p>';
		return self::mail( $s['owner_email'], 'Quote accepted: ' . $q['name'] . ', ' . self::street( $q['address'] ) . ' (' . PWiz_Pricing::money( $q['final'] ) . ')', $html, $q['email'] );
	}
}
