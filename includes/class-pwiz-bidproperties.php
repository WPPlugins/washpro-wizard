<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shows a bid that covers several properties.
 *
 * Building one is a Premium feature (see PWiz_MultiProperty). Showing one is not: a customer who was sent a bid for
 * several properties must keep seeing it the way it was sent, with each property named and its own subtotal, even if the
 * owner later downgrades or the Premium license lapses. A bid for one property is stored and shown exactly as before.
 * Each area carries the number of the property it belongs to ('p'); the bid keeps a list of properties (name, address).
 */
class PWiz_BidProperties {

	public static function init() {
		add_filter( 'pwiz_bid_scope_html', array( __CLASS__, 'scope_html' ), 10, 4 );
		add_filter( 'pwiz_bid_prepared_for', array( __CLASS__, 'prepared_for' ), 10, 3 );
		add_filter( 'pwiz_bid_cover_intro', array( __CLASS__, 'cover_intro' ), 10, 3 );
		add_filter( 'pwiz_bid_summary_extra', array( __CLASS__, 'summary_extra' ), 10, 3 );
	}

	public static function is_multi( array $bid ) {
		return ! empty( $bid['properties'] ) && is_array( $bid['properties'] ) && count( $bid['properties'] ) > 1;
	}

	/** The properties of a bid. Always at least one; the first falls back to the address on the request. */
	public static function properties( array $bid, $id ) {
		$props = ! empty( $bid['properties'] ) && is_array( $bid['properties'] ) ? array_values( $bid['properties'] ) : array( array( 'name' => '', 'address' => '' ) );
		foreach ( $props as $i => $p ) {
			$props[ $i ] = array( 'name' => (string) ( $p['name'] ?? '' ), 'address' => (string) ( $p['address'] ?? '' ) );
		}
		if ( '' === $props[0]['address'] ) {
			$q                    = PWiz_CPT::data( $id );
			$props[0]['address'] = (string) $q['address'];
		}
		return $props;
	}

	public static function title( array $p, $i ) {
		return '' !== $p['name'] ? $p['name'] : 'Property ' . ( (int) $i + 1 );
	}

	/** @return array[] each: index, name, address, title, lines, yearly */
	public static function grouped( array $bid, $id ) {
		$props = self::properties( $bid, $id );
		$out   = array();
		foreach ( $props as $i => $p ) {
			$out[ $i ] = array( 'index' => $i, 'name' => $p['name'], 'address' => $p['address'], 'title' => self::title( $p, $i ), 'lines' => array(), 'yearly' => 0.0 );
		}
		foreach ( (array) ( $bid['lines'] ?? array() ) as $l ) {
			$k = isset( $l['p'] ) ? (int) $l['p'] : 0;
			if ( ! isset( $out[ $k ] ) ) {
				$k = 0;
			}
			$out[ $k ]['lines'][] = $l;
			$out[ $k ]['yearly'] += (float) $l['per_visit'] * (int) $l['visits'];
		}
		return array_values( $out );
	}

	public static function join_and( array $items ) {
		$n = count( $items );
		if ( $n < 2 ) {
			return implode( '', $items );
		}
		return implode( ', ', array_slice( $items, 0, -1 ) ) . ( $n > 2 ? ',' : '' ) . ' and ' . end( $items );
	}

	/* ---------------- What the customer sees ---------------- */

	public static function scope_html( $default, $id, $bid, $t ) {
		$bid = (array) $bid;
		if ( ! self::is_multi( $bid ) ) {
			return $default;
		}
		$h = '';
		foreach ( self::grouped( $bid, $id ) as $g ) {
			$h .= '<h3 class="bid">' . esc_html( $g['title'] ) . '</h3>' . ( '' !== $g['address'] ? '<p class="sub">' . esc_html( $g['address'] ) . '</p>' : '' );
			$h .= PWiz_Bid::lines_table_html( $g['lines'] );
			$h .= '<p class="sub">Subtotal for ' . esc_html( $g['title'] ) . ': ' . esc_html( PWiz_Bid::money( $g['yearly'] ) ) . ' a year.</p>';
		}
		return $h;
	}

	public static function prepared_for( $html, $id, $bid ) {
		$bid = (array) $bid;
		if ( ! self::is_multi( $bid ) ) {
			return $html;
		}
		$q     = PWiz_CPT::data( $id );
		$com   = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_commercial', true ) );
		$roles = PWiz_Commercial::roles();
		return '<p>Prepared for <strong>' . esc_html( $q['name'] . ( isset( $roles[ $com['role'] ?? '' ] ) ? ', ' . $roles[ $com['role'] ] : '' ) ) . '</strong><br>' . count( $bid['properties'] ) . ' properties, listed below</p>';
	}

	public static function cover_intro( $html, $id, $bid ) {
		$bid = (array) $bid;
		if ( ! self::is_multi( $bid ) ) {
			return $html;
		}
		$names = array();
		foreach ( self::grouped( $bid, $id ) as $g ) {
			$names[] = '' !== $g['name'] ? $g['name'] : ( '' !== $g['address'] ? $g['address'] : $g['title'] );
		}
		return '<p>Thank you for the details. You asked us to cover ' . count( $names ) . ' properties (' . esc_html( self::join_and( $names ) ) . '), so I built one bid around all of them.</p>';
	}

	public static function summary_extra( $html, $id, $bid ) {
		$bid = (array) $bid;
		if ( ! self::is_multi( $bid ) ) {
			return $html;
		}
		$h = '<ul>';
		foreach ( self::grouped( $bid, $id ) as $g ) {
			$h .= '<li>' . esc_html( $g['title'] ) . ': ' . esc_html( PWiz_Bid::money( $g['yearly'] ) ) . ' a year</li>';
		}
		return $html . $h . '</ul>';
	}
}
