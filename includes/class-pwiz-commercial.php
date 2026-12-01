<?php
defined( 'ABSPATH' ) || exit;

/**
 * Commercial job funnel: the questions property managers and owners answer, lead scoring,
 * and the summary block in the owner email. Commercial requests never show a price; the owner follows up.
 */
class PWiz_Commercial {

	public static function roles() {
		return array(
			'property_manager' => 'Property manager',
			'owner'            => 'Property owner',
			'facility'         => 'Facility or maintenance manager',
			'hoa'              => 'HOA or community board',
			'other'            => 'Other',
		);
	}

	public static function property_types() {
		return array(
			'multifamily' => 'Apartments or multifamily',
			'retail'      => 'Retail or shopping center',
			'office'      => 'Office',
			'hoa'         => 'HOA or community',
			'industrial'  => 'Industrial or warehouse',
			'restaurant'  => 'Restaurant, service station or fast food',
			'other'       => 'Other',
		);
	}

	public static function property_counts() {
		return array(
			'1'    => '1 property',
			'2-5'  => '2 to 5 properties',
			'6-20' => '6 to 20 properties',
			'20+'  => 'More than 20 properties',
		);
	}

	public static function frequencies() {
		return array(
			'once'      => 'One time',
			'seasonal'  => 'Seasonal (once or twice a year)',
			'quarterly' => 'Quarterly',
			'monthly'   => 'Monthly or more',
			'unsure'    => 'Not sure yet',
		);
	}

	public static function timelines() {
		return array(
			'now'      => 'This week or next',
			'month'    => 'Within a month',
			'quarter'  => 'In the next 1 to 3 months',
			'planning' => 'Just planning',
			'unsure'   => 'Not sure',
		);
	}

	/** Services the shop offers to commercial clients, one per line in Settings. */
	public static function services() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) PWiz_Settings::get( 'commercial_services' ) ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	public static function default_services() {
		return "Sidewalks, walkways and entrances\nDumpster pads and trash enclosures\nBuilding soft washing (siding and exterior)\nParking lots and garages\nBreezeways, stairwells and entryways\nPool decks, patios and amenities\nWindows and storefronts\nOther or not sure";
	}

	/**
	 * Score a request so the owner calls the best leads first.
	 * Recurring work, more properties, more services, a near timeline and a decision-maker all add points.
	 *
	 * @return array points, band (hot, warm or cool)
	 */
	public static function score( array $d ) {
		$freq  = array( 'monthly' => 4, 'quarterly' => 3, 'seasonal' => 2, 'once' => 1, 'unsure' => 0 );
		$props = array( '20+' => 3, '6-20' => 2, '2-5' => 1, '1' => 0 );
		$time  = array( 'now' => 3, 'month' => 2, 'quarter' => 1, 'planning' => 0, 'unsure' => 0 );
		$n     = count( (array) ( $d['services'] ?? array() ) );
		$pts   = ( $freq[ $d['frequency'] ?? '' ] ?? 0 )
			+ ( $props[ $d['property_count'] ?? '' ] ?? 0 )
			+ ( $time[ $d['timeline'] ?? '' ] ?? 0 )
			+ ( $n >= 4 ? 2 : ( $n >= 2 ? 1 : 0 ) )
			+ ( in_array( $d['role'] ?? '', array( 'property_manager', 'owner', 'hoa', 'facility' ), true ) ? 1 : 0 );
		$band  = $pts >= 9 ? 'hot' : ( $pts >= 5 ? 'warm' : 'cool' );
		return array( 'points' => $pts, 'band' => $band );
	}

	/**
	 * Validate and clean the commercial answers from the form.
	 *
	 * @return array|WP_Error
	 */
	public static function sanitize( array $p ) {
		$pick = function ( $key, array $allowed ) use ( $p ) {
			$v = isset( $p[ $key ] ) ? sanitize_text_field( (string) $p[ $key ] ) : '';
			return array_key_exists( $v, $allowed ) ? $v : '';
		};
		$d = array(
			'company'        => sanitize_text_field( $p['company'] ?? '' ),
			'role'           => $pick( 'role', self::roles() ),
			'property_type'  => $pick( 'property_type', self::property_types() ),
			'property_count' => $pick( 'property_count', self::property_counts() ),
			'frequency'      => $pick( 'frequency', self::frequencies() ),
			'timeline'       => $pick( 'timeline', self::timelines() ),
			'pain'           => sanitize_textarea_field( mb_substr( (string) ( $p['pain'] ?? '' ), 0, 1000 ) ),
			'coi'            => ! empty( $p['coi'] ) ? 1 : 0,
			'docs'           => ! empty( $p['docs'] ) ? 1 : 0,
			'services'       => array(),
		);
		$all = self::services();
		foreach ( array_map( 'absint', (array) ( $p['services'] ?? array() ) ) as $i ) {
			if ( isset( $all[ $i ] ) ) {
				$d['services'][] = $all[ $i ];
			}
		}
		$d['services'] = array_values( array_unique( $d['services'] ) );

		if ( '' === $d['company'] || '' === $d['role'] || '' === $d['property_type'] || '' === $d['property_count'] ) {
			return new WP_Error( 'pwiz_com_who', 'Please tell us your organization, your role, the property type and how many properties.', array( 'status' => 400 ) );
		}
		if ( ! $d['services'] || '' === $d['frequency'] ) {
			return new WP_Error( 'pwiz_com_scope', 'Please choose at least one service and how often you need it.', array( 'status' => 400 ) );
		}
		$s         = self::score( $d );
		$d['points'] = $s['points'];
		$d['band']   = $s['band'];
		return $d;
	}

	/** Line items for the quote record: the requested services, no price. */
	public static function items( array $services ) {
		$items = array();
		foreach ( $services as $i => $label ) {
			$items[] = array( 'key' => 'c' . $i, 'label' => $label, 'detail' => 'To be quoted', 'low' => 0, 'high' => 0, 'final' => 0 );
		}
		return $items;
	}

	public static function band_label( $band ) {
		return array( 'hot' => 'Hot', 'warm' => 'Warm', 'cool' => 'Cool' )[ $band ] ?? '';
	}

	/** Answers as label => value rows, for the owner email and the quote screen. */
	public static function rows( array $d ) {
		$g    = function ( array $list, $k ) {
			return $list[ $k ] ?? '';
		};
		$docs = array();
		if ( ! empty( $d['coi'] ) ) {
			$docs[] = 'Proof of insurance (COI) or vendor paperwork';
		}
		if ( ! empty( $d['docs'] ) ) {
			$docs[] = 'Before-and-after photos / proof of completed work';
		}
		return array(
			'Organization'         => $d['company'] ?? '',
			'Role'                 => $g( self::roles(), $d['role'] ?? '' ),
			'Property type'        => $g( self::property_types(), $d['property_type'] ?? '' ),
			'Properties'           => $g( self::property_counts(), $d['property_count'] ?? '' ),
			'Services'             => implode( '; ', (array) ( $d['services'] ?? array() ) ),
			'How often'            => $g( self::frequencies(), $d['frequency'] ?? '' ),
			'Timeline'             => $g( self::timelines(), $d['timeline'] ?? '' ),
			'They need'            => implode( '; ', $docs ),
			'Hardest to keep clean' => $d['pain'] ?? '',
		);
	}

	public static function email_block( array $d ) {
		$colors = array( 'hot' => '#b32d2e', 'warm' => '#996800', 'cool' => '#50575e' );
		$band   = $d['band'] ?? 'cool';
		$html   = '<p><span style="display:inline-block;background:' . esc_attr( $colors[ $band ] ?? '#50575e' ) . ';color:#fff;font-weight:700;padding:3px 10px;border-radius:12px;font-size:13px">' . esc_html( self::band_label( $band ) . ' lead' ) . '</span> <span style="color:#646970;font-size:13px">score ' . (int) ( $d['points'] ?? 0 ) . ' of 13</span></p>';
		$html  .= '<table style="border-collapse:collapse;width:100%;margin:8px 0">';
		foreach ( self::rows( $d ) as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$html .= '<tr><td class="pw-rule pw-muted" style="padding:5px 12px 5px 0;border-bottom:1px solid #ddd;color:#646970;vertical-align:top;white-space:nowrap">' . esc_html( $label ) . '</td><td class="pw-rule" style="padding:5px 0;border-bottom:1px solid #ddd">' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
		return $html . '</table>';
	}
}
