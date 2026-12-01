<?php
defined( 'ABSPATH' ) || exit;

/**
 * The reviews badge on the first step of the form, as a trust signal.
 *
 * 0.5.2: the badge shows only numbers that come from the review service itself. Nothing is typed by hand (the old rating,
 * count and source fields are gone). The source is the shop's own Trustpilot TrustBox: the shop pastes the TrustBox code
 * from Trustpilot Business, the plugin keeps only the widget's settings, and the visitor's browser loads the widget from
 * Trustpilot, which shows the current star rating and review count and keeps them up to date. If the widget cannot load,
 * nothing shows (the fallback link inside the widget is hidden). No review markup for search engines is added.
 */
class PWiz_Reviews {

	const SCRIPT = 'https://widget.trustpilot.com/bootstrap/v5/tp.widget.bootstrap.min.js';

	/** The TrustBox settings that are kept from pasted code. Anything else (scripts, styles, other tags) is dropped. */
	public static function allowed_attrs() {
		return array(
			'data-locale', 'data-template-id', 'data-businessunit-id', 'data-style-height', 'data-style-width', 'data-theme',
			'data-stars', 'data-token', 'data-font-family', 'data-text-color', 'data-review-languages', 'data-min-review-count',
			'data-without-reviews-preferred-string-id', 'data-tags', 'data-style-alignment', 'data-scroll-to-list',
		);
	}

	/**
	 * Read pasted TrustBox code. Returns array( 'attrs' => [...], 'url' => 'https://www.trustpilot.com/review/...' ) or null.
	 * Works on the code itself, never runs it.
	 */
	public static function parse_trustbox( $code ) {
		$code = (string) $code;
		if ( ! preg_match( '#<div\b([^>]*\bclass\s*=\s*["\'][^"\']*\btrustpilot-widget\b[^"\']*["\'][^>]*)>(.*?)</div>#is', $code, $m ) ) {
			return null;
		}
		$attrs = array();
		if ( preg_match_all( '#\b(data-[a-z0-9-]+)\s*=\s*(["\'])(.*?)\2#is', $m[1], $am, PREG_SET_ORDER ) ) {
			foreach ( $am as $a ) {
				$k = strtolower( $a[1] );
				if ( in_array( $k, self::allowed_attrs(), true ) ) {
					$attrs[ $k ] = mb_substr( sanitize_text_field( html_entity_decode( $a[3], ENT_QUOTES, 'UTF-8' ) ), 0, 200 );
				}
			}
		}
		if ( empty( $attrs['data-template-id'] ) || empty( $attrs['data-businessunit-id'] )
			|| ! preg_match( '/^[a-f0-9]{24}$/i', $attrs['data-template-id'] ) || ! preg_match( '/^[a-f0-9]{24}$/i', $attrs['data-businessunit-id'] ) ) {
			return null;
		}
		$url = '';
		if ( preg_match( '#href\s*=\s*["\'](https://[a-z0-9.-]*trustpilot\.com/[^"\']*)["\']#i', $m[2], $um ) ) {
			$u = esc_url_raw( html_entity_decode( $um[1], ENT_QUOTES, 'UTF-8' ), array( 'https' ) );
			if ( preg_match( '#^https://([a-z0-9-]+\.)?trustpilot\.com/#i', $u ) ) {
				$url = $u;
			}
		}
		return array(
			'attrs' => $attrs,
			'url'   => $url,
		);
	}

	/** The saved widget, or null when the badge is off or no valid TrustBox is saved. */
	public static function data() {
		if ( ! (int) PWiz_Settings::get( 'reviews_on' ) ) {
			return null;
		}
		$saved = json_decode( (string) PWiz_Settings::get( 'reviews_trustbox' ), true );
		if ( ! is_array( $saved ) || empty( $saved['attrs'] ) ) {
			return null;
		}
		// Re-check what was saved, so a hand-edited option can never put anything else on the page.
		$rebuilt = self::parse_trustbox( self::markup_from( $saved ) );
		return $rebuilt ? $rebuilt : null;
	}

	/** Clean TrustBox markup from saved settings (also used to show the saved code back in Settings). */
	public static function markup_from( array $saved ) {
		$out = '<div class="trustpilot-widget"';
		foreach ( (array) ( $saved['attrs'] ?? array() ) as $k => $v ) {
			if ( in_array( $k, self::allowed_attrs(), true ) ) {
				$out .= ' ' . $k . '="' . esc_attr( $v ) . '"';
			}
		}
		$url  = (string) ( $saved['url'] ?? '' );
		$out .= '>' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Trustpilot</a>' : '' ) . '</div>';
		return $out;
	}

	/** The badge, or an empty string. Loads Trustpilot's widget script only when a badge is on the page. */
	public static function badge() {
		$d = self::data();
		if ( ! $d ) {
			return '';
		}
		wp_enqueue_script( 'pwiz-trustpilot', self::SCRIPT, array(), null, array( 'in_footer' => true, 'strategy' => 'async' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Trustpilot's own versioned path.
		return '<div class="pwiz-reviews pwiz-reviews-tp" role="group" aria-label="Customer reviews from Trustpilot">' . self::markup_from( $d ) . '</div>';
	}
}
