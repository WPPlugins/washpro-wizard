<?php
defined( 'ABSPATH' ) || exit;

class PWiz_Pricing {

	public static function services() {
		return array(
			'house'    => 'House wash',
			'driveway' => 'Driveway',
			'patio'    => 'Patio / deck',
			'roof'     => 'Roof wash',
		);
	}

	/**
	 * Size choices a customer can answer without measuring anything. Each has a short label and a plain description.
	 * 'home' is shared by house wash and roof wash.
	 */
	public static function sizes( $group ) {
		$all = array(
			'home'     => array(
				'small'  => array( 'Small', 'Under 1,500 sq ft' ),
				'medium' => array( 'Medium', '1,500 to 2,300 sq ft' ),
				'large'  => array( 'Large', '2,300 to 3,200 sq ft' ),
				'xl'     => array( 'Extra large', 'Over 3,200 sq ft' ),
			),
			'patio'    => array(
				'small'  => array( 'Small', 'Fits a table and chairs' ),
				'medium' => array( 'Medium', 'Fits a table, chairs and a grill' ),
				'large'  => array( 'Large', 'Fits two or more seating areas' ),
				'xl'     => array( 'Extra large', 'A big backyard patio or a very large deck' ),
			),
			'driveway' => array(
				'small'  => array( 'Small', '1 to 2 cars' ),
				'medium' => array( 'Medium', '3 to 4 cars' ),
				'large'  => array( 'Large', '5 to 6 cars' ),
				'xl'     => array( 'Extra large', '7 or more cars, or a long driveway' ),
			),
		);
		return $all[ $group ] ?? array();
	}

	/** Which size question a service uses. */
	public static function group_for( $svc ) {
		return array( 'house' => 'home', 'roof' => 'home', 'patio' => 'patio', 'driveway' => 'driveway' )[ $svc ] ?? '';
	}

	/** "Medium (1,500 to 2,300 sq ft)" */
	public static function size_label( $group, $key ) {
		$z = self::sizes( $group )[ $key ] ?? null;
		return $z ? $z[0] . ' (' . lcfirst( $z[1] ) . ')' : '';
	}

	/** Sizes the shop has priced for a service. */
	public static function priced_sizes( $svc ) {
		$s   = PWiz_Settings::get();
		$out = array();
		foreach ( array_keys( self::sizes( self::group_for( $svc ) ) ) as $k ) {
			if ( (float) ( $s[ $svc . '_' . $k ] ?? 0 ) > 0 ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/** Driveway sizes the shop has priced (a driveway may be priced for only some sizes). */
	public static function offered_driveway_sizes() {
		$out = array();
		foreach ( self::priced_sizes( 'driveway' ) as $k ) {
			$out[ $k ] = self::size_label( 'driveway', $k );
		}
		return $out;
	}

	/** Services the shop has priced. House, roof and patio need all four sizes priced; a blank service is not offered. */
	public static function offered() {
		$out = array();
		foreach ( self::services() as $k => $label ) {
			$n = count( self::priced_sizes( $k ) );
			if ( ( 'driveway' === $k && $n > 0 ) || 4 === $n ) {
				$out[ $k ] = $label;
			}
		}
		return (array) apply_filters( 'pwiz_offered_services', $out );
	}

	/** True when the form asks how many stories the house has. Since 0.5.3 the "Tell Us About Your Home" step always asks. */
	public static function ask_stories() {
		return (bool) apply_filters( 'pwiz_ask_stories', true );
	}

	/** True when a service is priced by area (Premium) instead of by size. The owner enters the area; customers never measure. */
	public static function uses_sqft( $svc ) {
		return (bool) apply_filters( 'pwiz_uses_sqft', false, $svc );
	}

	private static function r5( $n ) {
		return round( $n / 5 ) * 5;
	}

	/**
	 * The shop's price for one service at one size (two or more stories adds the shop's percentage to house wash).
	 *
	 * @return array|null price, detail   (null when that size is not priced)
	 */
	public static function price_for( $svc, $size, $stories = '' ) {
		$s = PWiz_Settings::get();
		if ( ! isset( self::services()[ $svc ] ) || ! in_array( $size, self::priced_sizes( $svc ), true ) ) {
			return null;
		}
		$group  = self::group_for( $svc );
		$base   = (float) $s[ $svc . '_' . $size ];
		$detail = self::size_label( $group, $size );
		$multi = 'house' === $svc && PWiz_Home::multi_story( $stories ); // 2 or 3+ stories (old quotes say "2plus").
		$flat  = $multi ? (float) apply_filters( 'pwiz_stories_flat', 0.0 ) : 0.0; // Premium: a flat amount instead of the percentage.
		if ( $flat > 0 ) {
			$base  += $flat;
			$detail .= ', ' . PWiz_Home::label( 'stories', $stories ) . ' (+$' . number_format( $flat, floor( $flat ) === $flat ? 0 : 2 ) . ')'; // Cents are shown only when there are some.
		} elseif ( $multi && (float) $s['stories_pct'] > 0 ) {
			$base  *= 1 + (float) $s['stories_pct'] / 100;
			$detail .= ', ' . PWiz_Home::label( 'stories', $stories );
		} elseif ( 'roof' === $svc ) {
			$detail = 'House size: ' . $detail;
		}
		return array( 'price' => $base, 'detail' => $detail );
	}

	/**
	 * A typical range for the services chosen, with no size known: the lowest to the highest price the shop has set for each,
	 * and never below the minimum job. This is what a customer sees when the shop sizes the property itself.
	 *
	 * @return array low, high
	 */
	public static function typical( array $services ) {
		$s    = PWiz_Settings::get();
		$low  = 0;
		$high = 0;
		foreach ( $services as $svc ) {
			$own = apply_filters( 'pwiz_typical_range', null, $svc );
			if ( is_array( $own ) ) {
				$low  += (float) $own['low'];
				$high += (float) $own['high'];
				continue;
			}
			$prices = array();
			foreach ( self::priced_sizes( $svc ) as $z ) {
				$prices[] = (float) $s[ $svc . '_' . $z ];
			}
			if ( $prices ) {
				$low  += min( $prices );
				$high += max( $prices );
			}
		}
		$min = (float) $s['min_job'];
		return array( 'low' => $low || $high ? self::r5( max( $low, $min ) ) : 0, 'high' => $low || $high ? self::r5( max( $high, $min ) ) : 0 );
	}

	/**
	 * @param array $in Sanitized inputs: services[], home_size, stories ('1', '2' or '3plus'; old quotes '2plus'), patio_size, driveway_size, addons[].
	 * @return array items[], low, high, mid
	 */
	public static function calculate( array $in ) {
		$in   += array( 'services' => array(), 'home_size' => '', 'stories' => '', 'patio_size' => '', 'driveway_size' => '', 'addons' => array() );
		$s     = PWiz_Settings::get();
		$pct   = (float) $s['range_pct'] / 100;
		$items = array();

		foreach ( (array) $in['services'] as $svc ) {
			if ( ! isset( self::services()[ $svc ] ) ) {
				continue;
			}
			$group  = self::group_for( $svc );
			$chosen = (string) $in[ 'home' === $group ? 'home_size' : $group . '_size' ];
			$priced = self::priced_sizes( $svc );
			// A size that is missing or not priced falls back to the first priced size, so a quote never goes out blank.
			$size   = in_array( $chosen, $priced, true ) ? $chosen : ( $priced[0] ?? '' );
			$p      = '' === $size ? null : self::price_for( $svc, $size, (string) $in['stories'] );
			if ( ! $p || $p['price'] <= 0 ) {
				continue;
			}
			$base    = $p['price'];
			$items[] = array(
				'key'    => $svc,
				'label'  => self::services()[ $svc ],
				'detail' => $p['detail'],
				'low'    => self::r5( $base * ( 1 - $pct ) ),
				'high'   => self::r5( $base * ( 1 + $pct ) ),
				'final'  => self::r5( $base ),
			);
		}

		// Paid add-ons the customer ticked (flat price, no range).
		$picked = array_map( 'absint', (array) ( $in['addons'] ?? array() ) );
		foreach ( PWiz_Settings::addons() as $i => $a ) {
			if ( $a['included'] || ! in_array( $i, $picked, true ) ) {
				continue;
			}
			$items[] = array(
				'key'    => 'addon_' . $i,
				'label'  => $a['label'],
				'detail' => 'Add-on',
				'low'    => $a['price'],
				'high'   => $a['price'],
				'final'  => $a['price'],
			);
		}

		$low  = array_sum( wp_list_pluck( $items, 'low' ) );
		$high = array_sum( wp_list_pluck( $items, 'high' ) );
		$mid  = array_sum( wp_list_pluck( $items, 'final' ) );
		$min  = (float) $s['min_job'];

		if ( $items ) {
			$low  = max( $low, $min );
			$high = max( $high, $min );
			$mid  = max( $mid, $min );
		}

		return compact( 'items', 'low', 'high', 'mid' );
	}

	/** Line items with no price, for call-back and unusual-shape requests. The owner sets the price later. */
	public static function unpriced( array $in ) {
		$items = array();
		foreach ( (array) $in['services'] as $svc ) {
			if ( isset( self::services()[ $svc ] ) ) {
				$items[] = array(
					'key'    => $svc,
					'label'  => self::services()[ $svc ],
					'detail' => 'To be quoted',
					'low'    => 0,
					'high'   => 0,
					'final'  => 0,
				);
			}
		}
		return array( 'items' => $items, 'low' => 0, 'high' => 0, 'mid' => 0 );
	}

	/** The typical range for each chosen service, so the quote details can show what the customer was shown, line by line. */
	public static function typical_items( array $services ) {
		$s   = PWiz_Settings::get();
		$out = array();
		foreach ( $services as $svc ) {
			$own = apply_filters( 'pwiz_typical_range', null, $svc );
			if ( is_array( $own ) ) {
				$out[ $svc ] = array( 'low' => self::r5( (float) $own['low'] ), 'high' => self::r5( (float) $own['high'] ) );
				continue;
			}
			$prices = array();
			foreach ( self::priced_sizes( $svc ) as $z ) {
				$prices[] = (float) $s[ $svc . '_' . $z ];
			}
			if ( $prices ) {
				$out[ $svc ] = array( 'low' => self::r5( min( $prices ) ), 'high' => self::r5( max( $prices ) ) );
			}
		}
		return $out;
	}

	public static function money( $n ) {
		return '$' . number_format( (float) $n, 0 );
	}
}
