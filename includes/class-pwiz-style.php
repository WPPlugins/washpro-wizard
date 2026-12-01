<?php
defined( 'ABSPATH' ) || exit;

/**
 * Look and wording. Free: accent color, corner style, headline, subheadline and final button text.
 * Premium adds more through the filters below (pwiz_style_vars, pwiz_texts, pwiz_custom_css, pwiz_email_*),
 * so nothing in the free plugin depends on premium code.
 */
class PWiz_Style {

	/** Every customer-facing string on the form, with its default. */
	public static function defaults() {
		return array(
			'address_title'     => 'Where is the property?',
			'address_sub'       => 'Get your free estimate in a few steps.',
			'address_label'     => 'Property address',
			'address_ph'        => 'Street, city, state',
			'details_title'     => 'What would you like cleaned?',
			'form_title'        => 'Get a Quote',
			'form_title_biz'    => 'Get a Quote',
			'c_who_title'       => 'Who is this for?',
			'c_prop_title'      => 'Tell us about the property',
			'c_scope_title'     => 'What needs cleaning?',
			'c_need_title'      => 'What matters most?',
			'contact_title'     => 'Where should we send your quote?',
			'contact_title_biz' => 'Where should we reach you?',
			'consent'           => 'I agree to be contacted about this quote by email, phone or text.',
			'next'              => 'Continue',
			'back'              => 'Back',
			'submit'            => 'Get my estimate',
			'submit_biz'        => 'Send my request',
			'result_title'      => 'Your initial estimate',
			'result_title_biz'  => 'Thanks, we have your request',
			'again'             => 'Start another quote',
			'home'              => 'Back to our website',
			'sizing_message'    => 'Our prices for jobs like yours run from {low} to {high}. We look at your property on the satellite map to confirm your exact price, so you never have to measure anything.',
			'sizing_message_one' => 'Our price for a job like yours is {high}. We look at your property on the satellite map to confirm your exact price, so you never have to measure anything.',
			'result_title_typical' => 'Your initial estimate',
			'result_lead_typical' => 'Prices for jobs like yours',
			'home_size_title'   => 'How big is the house?',
			'stories_title'     => 'How many stories?',
			'patio_size_title'  => 'How big is the patio or deck?',
			'driveway_size_title' => 'How big is the driveway?',
			// 0.5.3/0.5.4: Residential home steps (copy approved by Rob, 11/05/2026).
			'home_title'        => 'Tell Us About Your Home',
			'home_sub'          => 'A few quick taps help us get your price right the first time.',
			'stories_q'         => 'How many stories is your home?',
			'siding_q'          => 'What\'s the siding?',
			'home_size_q'       => 'About how big is your home?',
			'home_size_hint'    => 'A rough guess is fine. Your tax bill or a real estate listing usually shows it.',
			'drive_title'       => 'Your Driveway',
			'driveway_q'        => 'How many cars fit on your driveway?',
			'driveway_hint'     => 'Count side by side and end to end.',
			'patio_title'       => 'Your Patio or Deck',
			'patio_q'           => 'How big is your patio or deck?',
			'home_extra_q'      => 'Anything we should know? (optional)',
			'home_extra_sub'    => 'Add a photo or a note.',
			'home_notsure'      => 'Picked "not sure"? No problem. We\'ll confirm your price with a quick call before anything\'s booked.',
			'review_label'      => 'Estimate, confirmed after a quick call',
		);
	}

	public static function texts() {
		$t = self::defaults();
		$s = PWiz_Settings::get();
		foreach ( array( 'ui_title' => 'address_title', 'ui_subtitle' => 'address_sub', 'ui_submit_text' => 'submit' ) as $setting => $key ) {
			if ( ! empty( $s[ $setting ] ) ) {
				$t[ $key ] = $s[ $setting ];
			}
		}
		$t = apply_filters( 'pwiz_texts', $t );
		foreach ( $t as $k => $v ) {
			$t[ $k ] = is_string( $v ) && '' !== trim( $v ) ? $v : ( self::defaults()[ $k ] ?? '' );
		}
		return $t;
	}

	public static function t( $key ) {
		$t = self::texts();
		return $t[ $key ] ?? '';
	}

	/** The accent color, always a valid hex. */
	public static function accent() {
		$c = sanitize_hex_color( (string) PWiz_Settings::get( 'ui_accent' ) );
		return $c ? $c : '#1F5BD6';
	}

	/** Accent used on buttons in emails. Premium can override it. */
	public static function accent_email() {
		$c = sanitize_hex_color( (string) apply_filters( 'pwiz_email_accent', self::accent() ) );
		return $c ? $c : self::accent();
	}

	private static function luminance( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		foreach ( $rgb as $i => $c ) {
			$c         = $c / 255;
			$rgb[ $i ] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
	}

	/** White or near-black text, whichever is easier to read on this background. */
	public static function contrast_text( $bg ) {
		$bg = sanitize_hex_color( (string) $bg );
		if ( ! $bg ) {
			return '#ffffff';
		}
		$l     = self::luminance( $bg );
		$white = 1.05 / ( $l + 0.05 );
		$dark  = ( $l + 0.05 ) / ( self::luminance( '#1d2327' ) + 0.05 );
		return $white >= $dark ? '#ffffff' : '#1d2327';
	}

	public static function radius_px() {
		$map = array( 'square' => 2, 'soft' => 8, 'round' => 16 );
		return $map[ PWiz_Settings::get( 'ui_radius' ) ] ?? 8;
	}

	public static function vars() {
		$accent = self::accent();
		$vars   = array(
			'--pwiz-accent'      => $accent,
			'--pwiz-accent-text' => self::contrast_text( $accent ),
			'--pwiz-radius'      => self::radius_px() . 'px',
		);
		return (array) apply_filters( 'pwiz_style_vars', $vars );
	}

	/** Inline style for the form element. Only --pwiz-* properties with plain values get through. */
	public static function style_attr() {
		$out = '';
		foreach ( self::vars() as $k => $v ) {
			if ( is_string( $k ) && preg_match( '/^--pwiz-[a-z-]+$/', $k ) && is_scalar( $v ) && preg_match( '/^[#a-zA-Z0-9 ,.%()\'"-]{1,120}$/', (string) $v ) ) {
				$out .= $k . ':' . $v . ';';
			}
		}
		return $out;
	}

	/** Extra CSS (premium). Cleaned again here, so a bad value can never break out of the style tag. */
	public static function css() {
		$css = (string) apply_filters( 'pwiz_custom_css', '' );
		return self::clean_css( $css );
	}

	public static function clean_css( $css ) {
		$css = wp_strip_all_tags( (string) $css );
		$css = preg_replace( '/@import[^;]*;?/i', '', $css );
		$css = preg_replace( '/(expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding)/i', '', $css );
		$css = str_replace( array( '</', '<!--', '-->' ), '', $css );
		return trim( mb_substr( $css, 0, 6000 ) );
	}
}
