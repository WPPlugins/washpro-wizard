<?php
defined( 'ABSPATH' ) || exit;

/**
 * Address suggestions for the form's address field, from OpenStreetMap data (the Photon search service run by komoot).
 *
 * The visitor's browser never talks to the search service. It asks this site (GET /wp-json/pwiz/v1/suggest?q=...), and this site asks
 * the service, so the visitor's address and browser details are not shared with it, the shop can cache answers, and a failure or a
 * slow service never blocks the form (it simply shows no suggestions). Only the letters typed are sent.
 *
 * Premium can choose another provider (see PWiz_SuggestPro) through the pwiz_suggest_providers and pwiz_suggest_provider filters.
 * Providers return plain address lines ("1840 Willow Creek Drive, Greensboro, NC 27410") and the credit that must be shown with them.
 */
class PWiz_Suggest {

	const MIN_CHARS = 3;
	const MAX_CHARS = 120;
	const LIMIT     = 5;
	const PER_MIN   = 40;      // Requests one visitor (one IP address) may make a minute, enough for fast typing.
	const DAY_CAP   = 2000;    // Requests to the outside service a day, as a safety net (Premium can change it).
	const CACHE     = 21600;   // Six hours.

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'pwiz/v1',
			'/suggest',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true', // Public, like the form itself. Limited by rate, a daily cap and a cache instead of a nonce (cached pages break nonces).
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/** Is the feature on? One switch in Settings (off by default; the owner must opt in, per WordPress.org guideline 7). */
	public static function enabled() {
		return (bool) PWiz_Settings::get( 'suggest_on' ) && 'off' !== self::provider_id();
	}

	public static function providers() {
		$p = array(
			'photon' => array(
				'label'  => 'OpenStreetMap (Photon)',
				'fetch'  => array( __CLASS__, 'fetch_photon' ),
				'credit' => array( array( 'Address suggestions © ', '' ), array( 'OpenStreetMap contributors', 'https://www.openstreetmap.org/copyright' ) ),
			),
		);
		return (array) apply_filters( 'pwiz_suggest_providers', $p );
	}

	/** The provider in use. The free plugin always uses OpenStreetMap; Premium can pick another. */
	public static function provider_id() {
		$id = (string) apply_filters( 'pwiz_suggest_provider', 'photon' );
		return 'off' === $id || isset( self::providers()[ $id ] ) ? $id : 'photon';
	}

	public static function country() {
		$c = strtoupper( (string) apply_filters( 'pwiz_suggest_country', 'US' ) );
		return preg_match( '/^[A-Z]{2}$/', $c ) ? $c : 'US';
	}

	/** What the form script needs, or an empty array when suggestions are off. */
	public static function config() {
		return self::enabled() ? array( 'url' => esc_url_raw( rest_url( 'pwiz/v1/suggest' ) ) ) : array();
	}

	/* ---------------- The request ---------------- */

	public static function clean_query( $q ) {
		$q = wp_strip_all_tags( (string) $q );
		$q = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $q );
		$q = trim( (string) preg_replace( '/\s+/u', ' ', (string) $q ) );
		return mb_substr( $q, 0, self::MAX_CHARS );
	}

	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'pwiz_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	private static function rate_ok() {
		$key = 'pwiz_sg_r_' . md5( self::client_ip() ) . '_' . (int) floor( time() / 60 );
		$n   = (int) get_transient( $key );
		if ( $n >= self::PER_MIN ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/** Count a call to the outside service against today's cap. False (and nothing counted) when the cap is reached. */
	public static function spend() {
		$limit = max( 0, (int) apply_filters( 'pwiz_suggest_daily_limit', self::DAY_CAP ) );
		$day   = gmdate( 'Y-m-d' );
		$u     = get_option( 'pwiz_sg_usage', array() );
		$n     = ( is_array( $u ) && ( $u['d'] ?? '' ) === $day ) ? (int) $u['n'] : 0;
		if ( $n >= $limit ) {
			return false;
		}
		update_option( 'pwiz_sg_usage', array( 'd' => $day, 'n' => $n + 1 ), false );
		return true;
	}

	private static function reply( array $items, $provider ) {
		$credit = isset( self::providers()[ $provider ]['credit'] ) ? (array) self::providers()[ $provider ]['credit'] : array();
		return rest_ensure_response( array( 'items' => array_values( $items ), 'credit' => $credit ) );
	}

	public static function rest( WP_REST_Request $req ) {
		$provider = self::provider_id();
		if ( ! self::enabled() ) {
			return self::reply( array(), $provider );
		}
		$q = self::clean_query( (string) $req->get_param( 'q' ) );
		if ( mb_strlen( $q ) < self::MIN_CHARS ) {
			return self::reply( array(), $provider );
		}
		if ( ! self::rate_ok() ) {
			return new WP_Error( 'pwiz_rate', 'Too many requests.', array( 'status' => 429 ) );
		}
		$country = self::country();
		$ckey    = 'pwiz_sg_c_' . md5( $provider . '|' . $country . '|' . mb_strtolower( $q ) );
		$cached  = get_transient( $ckey );
		if ( is_array( $cached ) ) {
			return self::reply( $cached, $provider );
		}
		$fetch = self::providers()[ $provider ]['fetch'] ?? null;
		if ( ! is_callable( $fetch ) || ! self::spend() ) {
			return self::reply( array(), $provider );
		}
		$items = call_user_func( $fetch, $q, $country );
		if ( ! is_array( $items ) ) {
			return self::reply( array(), $provider ); // The service failed or was slow: no suggestions, and do not cache a failure.
		}
		$items = self::tidy( $items );
		set_transient( $ckey, $items, self::CACHE );
		return self::reply( $items, $provider );
	}

	/** Plain, unique, short lines only. */
	public static function tidy( array $lines ) {
		$out  = array();
		$seen = array();
		foreach ( $lines as $l ) {
			$l = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $l ) ) );
			$k = mb_strtolower( $l );
			if ( '' === $l || mb_strlen( $l ) > 200 || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = $l;
			if ( count( $out ) >= self::LIMIT ) {
				break;
			}
		}
		return $out;
	}

	/* ---------------- The outside request ---------------- */

	/** Add query values to an address. add_query_arg() does not encode values, and a visitor chooses what is typed, so every value is encoded here. */
	public static function url( $base, array $params ) {
		$enc = array();
		foreach ( $params as $k => $v ) {
			$enc[ $k ] = rawurlencode( (string) $v );
		}
		return add_query_arg( $enc, $base );
	}

	/** GET or POST JSON. Returns the decoded body, or false on any failure. Uses the safe HTTP functions, so private addresses are refused. */
	public static function http_json( $url, array $args = array() ) {
		$args = array_merge(
			array(
				'timeout'             => 3,
				'redirection'         => 0,
				'limit_response_size' => 262144,
				'user-agent'          => 'WashProWizard/' . ( defined( 'PWIZ_VERSION' ) ? PWIZ_VERSION : '0' ) . '; ' . home_url(),
				'headers'             => array( 'Accept' => 'application/json' ),
			),
			$args
		);
		$res = 'POST' === ( $args['method'] ?? 'GET' ) ? wp_safe_remote_post( $url, $args ) : wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $j ) ? $j : false;
	}

	/** US states: full name to postal abbreviation. */
	public static function states() {
		return array(
			'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA', 'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE',
			'district of columbia' => 'DC', 'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA',
			'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME', 'maryland' => 'MD', 'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN',
			'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE', 'nevada' => 'NV', 'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM',
			'new york' => 'NY', 'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK', 'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI',
			'south carolina' => 'SC', 'south dakota' => 'SD', 'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA',
			'west virginia' => 'WV', 'wisconsin' => 'WI', 'wyoming' => 'WY',
		);
	}

	/**
	 * Build "1840 Willow Creek Drive, Greensboro, NC 27410" from address parts. Street-level results (OpenStreetMap often has no house
	 * number) borrow the number the visitor already typed, so they can pick the street and keep their number.
	 */
	public static function line( array $a, $typed_number = '' ) {
		$street = trim( (string) ( $a['street'] ?? '' ) );
		if ( '' === $street ) {
			return '';
		}
		$num   = trim( (string) ( $a['number'] ?? '' ) );
		$num   = '' !== $num ? $num : (string) $typed_number;
		$city  = trim( (string) ( $a['city'] ?? '' ) );
		$state = trim( (string) ( $a['state'] ?? '' ) );
		$abbr  = self::states()[ mb_strtolower( $state ) ] ?? $state;
		$zip   = trim( (string) ( $a['zip'] ?? '' ) );
		$tail  = trim( $abbr . ' ' . $zip );
		return trim( implode( ', ', array_filter( array( trim( $num . ' ' . $street ), $city, $tail ), 'strlen' ) ) );
	}

	public static function fetch_photon( $q, $country ) {
		$base = (string) apply_filters( 'pwiz_suggest_photon_url', 'https://photon.komoot.io/api/' );
		$url  = self::url(
			$base,
			array(
				'q'     => $q,
				'limit' => 10, // Ask for more than are shown: some results are not addresses, or are in another country.
				'lang'  => 'en',
			)
		);
		$j = self::http_json( $url );
		if ( false === $j || ! isset( $j['features'] ) || ! is_array( $j['features'] ) ) {
			return false;
		}
		return self::photon_lines( $j['features'], $q, $country );
	}

	/** Turn Photon features into address lines: right country, with a street, house numbers first. */
	public static function photon_lines( array $features, $q, $country ) {
		$typed = preg_match( '/^\s*(\d+[A-Za-z]?)\b/u', $q, $m ) ? $m[1] : '';
		$with  = array();
		$no    = array();
		foreach ( $features as $f ) {
			$p = isset( $f['properties'] ) && is_array( $f['properties'] ) ? $f['properties'] : array();
			if ( strtoupper( (string) ( $p['countrycode'] ?? '' ) ) !== $country || '' === trim( (string) ( $p['street'] ?? '' ) ) ) {
				continue;
			}
			$line = self::line(
				array(
					'number' => $p['housenumber'] ?? '',
					'street' => $p['street'],
					'city'   => $p['city'] ?? ( $p['town'] ?? ( $p['village'] ?? ( $p['locality'] ?? '' ) ) ),
					'state'  => $p['state'] ?? '',
					'zip'    => $p['postcode'] ?? '',
				),
				$typed
			);
			if ( '' === $line ) {
				continue;
			}
			if ( '' !== trim( (string) ( $p['housenumber'] ?? '' ) ) ) {
				$with[] = $line;
			} else {
				$no[] = $line;
			}
		}
		return array_merge( $with, $no );
	}
}
