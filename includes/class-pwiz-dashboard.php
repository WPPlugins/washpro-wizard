<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dashboard: funnel stages, drop-offs and conversions, for residential, commercial or both.
 *
 * Early stages (saw the form, started, each step) come from the anonymous step counter.
 * Later stages (request, contacted, quote sent, accepted or won) come from the quotes themselves.
 */
class PWiz_Dashboard {

	const SLUG = 'washprowizard-dashboard';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'reorder' ), 999 );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=pwiz_quote', 'WashProWizard dashboard', 'Dashboard', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/** Put Dashboard first in the WashProWizard menu. */
	public static function reorder() {
		global $submenu;
		$k = 'edit.php?post_type=pwiz_quote';
		if ( empty( $submenu[ $k ] ) ) {
			return;
		}
		foreach ( $submenu[ $k ] as $i => $item ) {
			if ( isset( $item[2] ) && self::SLUG === $item[2] ) {
				unset( $submenu[ $k ][ $i ] );
				array_unshift( $submenu[ $k ], $item );
				break;
			}
		}
	}

	/* ---- Data ---- */

	/** One array per quote in the range. */
	public static function quotes( $from_ts, $type, $to_ts = 0 ) {
		$ids = get_posts(
			array(
				'post_type'     => 'pwiz_quote',
				'post_status'   => 'any',
				'fields'        => 'ids',
				'nopaging'      => true,
				'no_found_rows' => true,
				'date_query'    => array( array_filter( array( 'after' => gmdate( 'Y-m-d H:i:s', $from_ts ), 'before' => $to_ts ? gmdate( 'Y-m-d H:i:s', $to_ts ) : '', 'column' => 'post_date_gmt', 'inclusive' => true ) ) ),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$ctype = get_post_meta( $id, '_pwiz_ctype', true ) ?: 'residential';
			if ( $type && $ctype !== $type ) {
				continue;
			}
			$status   = (string) get_post_meta( $id, '_pwiz_status', true );
			$final    = (float) get_post_meta( $id, '_pwiz_final', true );
			$won_val  = (float) get_post_meta( $id, '_pwiz_won_value', true );
			$sent     = (int) get_post_meta( $id, '_pwiz_sent_at', true ) > 0;
			$com      = get_post_meta( $id, '_pwiz_commercial', true );
			$accepted = in_array( $status, array( 'accepted', 'won' ), true );
			$out[]    = array(
				'id'        => (int) $id,
				'ts'        => (int) get_post_time( 'U', true, $id ),
				'ctype'     => $ctype,
				'status'    => $status,
				'final'     => $final,
				'sent'      => $sent || in_array( $status, array( 'sent', 'accepted', 'declined' ), true ),
				'contacted' => (int) get_post_meta( $id, '_pwiz_contacted_at', true ) > 0 || $sent || in_array( $status, array( 'contacted', 'sent', 'accepted', 'won', 'declined', 'lost' ), true ),
				'accepted'  => $accepted,
				'viewed'    => (int) get_post_meta( $id, '_pwiz_viewed_at', true ) > 0,
				'booked'    => '' !== (string) get_post_meta( $id, '_pwiz_booking_date', true ),
				'lost'      => in_array( $status, array( 'lost', 'declined' ), true ),
				'value'     => $accepted ? ( $won_val > 0 ? $won_val : $final ) : 0,
				'source'    => PWiz_Mailer::source_label( PWiz_CPT::arr( get_post_meta( $id, '_pwiz_attribution', true ) ) ),
				'band'      => is_array( $com ) ? ( $com['band'] ?? '' ) : '',
			);
		}
		return $out;
	}

	/** Ordered funnel stages for the chosen visitor type. */
	public static function stages( $type, $from_ts, array $q ) {
		$ev    = PWiz_Events::counts( $from_ts, $type );
		$e     = function ( $k ) use ( $ev ) {
			return (int) ( $ev[ $k ] ?? 0 );
		};
		$n     = function ( $key ) use ( $q ) {
			return count( array_filter( $q, function ( $r ) use ( $key ) {
				return ! empty( $r[ $key ] );
			} ) );
		};
		$com   = 'commercial' === $type;
		$st    = array(
			array( 'key' => 'view', 'label' => 'Saw the form', 'count' => $e( 'view' ) ),
			array( 'key' => 'start', 'label' => 'Started the form', 'count' => $e( 'start' ) ),
			array( 'key' => 'address', 'label' => 'Entered an address', 'count' => $e( 'address' ) ),
		);
		if ( 'commercial' === $type ) {
			$st[] = array( 'key' => 'c_who', 'label' => 'Told us who they are', 'count' => $e( 'c_who' ) );
			$st[] = array( 'key' => 'c_prop', 'label' => 'Described the property', 'count' => $e( 'c_prop' ) );
			$st[] = array( 'key' => 'c_scope', 'label' => 'Chose services and frequency', 'count' => $e( 'c_scope' ) );
			$st[] = array( 'key' => 'c_need', 'label' => 'Shared needs and timeline', 'count' => $e( 'c_need' ) );
		} elseif ( 'residential' === $type ) {
			$st[] = array( 'key' => 'details', 'label' => 'Chose services', 'count' => $e( 'details' ) );
			$st[] = array( 'key' => 'extra', 'label' => 'Told us about the home', 'count' => $e( 'extra' ), 'optional' => true ); // Last home step, which every Residential visitor passes (0.5.4). Hidden until someone reaches it.
		} else {
			$st[] = array( 'key' => 'project', 'label' => 'Described the project', 'count' => PWiz_Events::union_count( array( 'details', 'c_prop' ), $from_ts, '' ) );
		}
		$st[] = array( 'key' => 'contact', 'label' => 'Reached contact details', 'count' => $e( 'contact' ) );
		$st[] = array( 'key' => 'lead', 'label' => 'Submitted a request', 'count' => count( $q ) );
		if ( $com ) {
			$st[] = array( 'key' => 'contacted', 'label' => 'You made contact', 'count' => $n( 'contacted' ) );
			$st[] = array( 'key' => 'sent', 'label' => 'Bid sent', 'count' => $n( 'sent' ) );
			$st[] = array( 'key' => 'accepted', 'label' => 'Won', 'count' => $n( 'accepted' ) );
		} else {
			$st[] = array( 'key' => 'sent', 'label' => 'Quote sent', 'count' => $n( 'sent' ) );
			$st[] = array( 'key' => 'accepted', 'label' => 'Quote accepted', 'count' => $n( 'accepted' ) );
		}
		$st = (array) apply_filters( 'pwiz_dashboard_stages', $st, $type, $q ); // Add-ons can insert stages.
		// Drop optional stages nobody reached (for example, a shop that does not ask residential or commercial).
		return array_values(
			array_filter(
				$st,
				function ( $s ) {
					return empty( $s['optional'] ) || $s['count'] > 0;
				}
			)
		);
	}

	/**
	 * Add conversion and drop-off numbers to each stage. Pure function, no WordPress needed.
	 * The stage that loses the biggest share of people (at least 5 people entering it, first step excluded) is flagged.
	 */
	public static function funnel_rows( array $stages ) {
		$rows  = array();
		$top   = null;
		$prev  = null;
		$worst = null;
		$wpct  = -1;
		foreach ( $stages as $i => $s ) {
			$c = max( 0, (int) $s['count'] );
			if ( null === $top ) {
				$top = $c;
			}
			$row = $s + array(
				'count'     => $c,
				'of_top'    => $top > 0 ? min( 100, (int) round( $c / $top * 100 ) ) : 0,
				'conv_prev' => null,
				'drop'      => 0,
				'drop_pct'  => 0,
			);
			if ( null !== $prev ) {
				$row['conv_prev'] = $prev > 0 ? min( 100, (int) round( $c / $prev * 100 ) ) : 0;
				$row['drop']      = max( 0, $prev - $c );
				$row['drop_pct']  = $prev > 0 ? (int) round( $row['drop'] / $prev * 100 ) : 0;
				// Seeing the form without starting it is normal, so the first step is not flagged.
				if ( $i >= 2 && $prev >= 5 && $row['drop'] > 0 && $row['drop_pct'] > $wpct ) {
					$wpct  = $row['drop_pct'];
					$worst = $i;
				}
			}
			$rows[ $i ] = $row;
			$prev       = $c;
		}
		if ( null !== $worst ) {
			$rows[ $worst ]['worst'] = true;
		}
		return array_values( $rows );
	}

	public static function kpis( array $q ) {
		$leads    = count( $q );
		$sent     = count( array_filter( $q, function ( $r ) { return $r['sent']; } ) );
		$won      = count( array_filter( $q, function ( $r ) { return $r['accepted']; } ) );
		$won_val  = array_sum( wp_list_pluck( array_filter( $q, function ( $r ) { return $r['accepted']; } ), 'value' ) );
		$open     = array_filter( $q, function ( $r ) { return 'sent' === $r['status']; } );
		$sent_val = array_filter( $q, function ( $r ) { return $r['sent'] && $r['final'] > 0; } );
		$pct      = function ( $a, $b ) {
			return $b > 0 ? (int) round( $a / $b * 100 ) : null;
		};
		return array(
			'leads'         => $leads,
			'sent'          => $sent,
			'won'           => $won,
			'lead_to_sent'  => $pct( $sent, $leads ),
			'sent_to_won'   => $pct( $won, $sent ),
			'lead_to_won'   => $pct( $won, $leads ),
			'won_value'     => (float) $won_val,
			'open_pipeline' => (float) array_sum( wp_list_pluck( $open, 'final' ) ),
			'avg_quote'     => $sent_val ? array_sum( wp_list_pluck( $sent_val, 'final' ) ) / count( $sent_val ) : null,
		);
	}

	/* ---- Page ---- */

	private static function url( $args ) {
		return add_query_arg( array_merge( array( 'post_type' => 'pwiz_quote', 'page' => self::SLUG ), $args ), admin_url( 'edit.php' ) );
	}

	private static function pill( $label, $url, $on ) {
		return '<a href="' . esc_url( $url ) . '" class="pwiz-pill' . ( $on ? ' on' : '' ) . '">' . esc_html( $label ) . '</a>';
	}

	private static function money( $n ) {
		return null === $n ? '-' : PWiz_Pricing::money( $n );
	}

	/** One funnel: heading, the "tracking began" note, the steps, and the biggest drop-off. */
	private static function funnel_block( $heading, $stage_type, $from, $since, $filter = null, $q = null ) {
		$q    = null === $q ? self::quotes( $from, $stage_type ) : $q;
		$rows = self::funnel_rows( self::stages( $stage_type, $from, $q ) );
		echo '<h2>' . esc_html( $heading ) . '</h2>';
		if ( $since && $from < $since ) {
			echo '<p class="description">Step counts start on ' . esc_html( wp_date( 'F j, Y', $since ) ) . ', when tracking began. Requests and later stages cover the whole period.</p>';
		}
		echo '<div class="pwiz-funnel">';
		foreach ( $rows as $r ) {
			echo '<div class="pwiz-row' . ( ! empty( $r['worst'] ) ? ' worst' : '' ) . '">';
			echo '<div class="lab">' . esc_html( $r['label'] ) . '</div>';
			echo '<div class="barwrap"><div class="bar" style="width:' . (int) max( 2, $r['of_top'] ) . '%"></div><span class="count">' . esc_html( number_format_i18n( $r['count'] ) ) . '</span></div>';
			echo '<div class="conv">' . ( null === $r['conv_prev'] ? '' : esc_html( $r['conv_prev'] . '% continue' ) ) . '</div>';
			echo '<div class="drop">' . ( $r['drop'] > 0 ? esc_html( '-' . number_format_i18n( $r['drop'] ) . ' (' . $r['drop_pct'] . '%)' ) : '' ) . '</div>';
			echo '</div>';
		}
		echo '</div>';
		foreach ( $rows as $r ) {
			if ( ! empty( $r['worst'] ) ) {
				$form_keys = array( 'address', 'details', 'extra', 'project', 'c_who', 'c_prop', 'c_scope', 'c_need', 'contact', 'lead' );
				$advice    = in_array( $r['key'], $form_keys, true )
					? 'That is the first place to look for friction in the form: fewer questions, clearer wording, or a simpler choice.'
					: ( in_array( $r['key'], array( 'contacted', 'sent' ), true ) ? 'This one depends on how quickly you respond and send your price.' : 'This one depends on your price and your follow-up.' );
				echo '<p class="pwiz-note"><strong>Biggest drop-off:</strong> ' . esc_html( $r['drop_pct'] . '% of the people before "' . $r['label'] . '" did not reach it. ' . $advice ) . '</p>';
			}
		}
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$days = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$type = in_array( $type, array( 'residential', 'commercial' ), true ) ? $type : '';

		$both  = PWiz_Settings::residential_on() && PWiz_Settings::commercial_on();
		if ( ! $both ) {
			$type = ''; // Only one kind of customer: no filter to choose.
		}
		$split      = $both && '' === $type;
		$stage_type = $both ? $type : ( PWiz_Settings::residential_on() ? 'residential' : 'commercial' );

		$from  = time() - $days * DAY_IN_SECONDS;
		$q     = self::quotes( $from, $type );
		$rows  = self::funnel_rows( self::stages( $both ? $type : $stage_type, $from, $q ) );
		$k     = self::kpis( $q );
		$since = (int) get_option( 'pwiz_events_since' );

		echo '<div class="wrap pwiz-dash"><h1>Dashboard</h1>';
		self::styles();
		do_action( 'pwiz_dashboard_top' ); // 0.5.3: Free shows one line about requests that needed a call to confirm size.
		PWiz_HomeScreen::toggle();

		echo '<div class="pwiz-filters">';
		if ( $both ) {
			echo '<span>Show</span>';
			foreach ( array( '' => 'All requests', 'residential' => 'Residential', 'commercial' => 'Commercial' ) as $v => $l ) {
				echo self::pill( $l, self::url( array( 'range' => $days, 'type' => $v ) ), $type === $v ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '<span class="gap">Last</span>';
		foreach ( array( 7, 30, 90 ) as $d ) {
			echo self::pill( $d . ' days', self::url( array( 'range' => $d, 'type' => $type ) ), $days === $d ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';

		if ( ! $q && ! array_sum( wp_list_pluck( $rows, 'count' ) ) ) {
			echo '<p class="pwiz-empty">No activity yet in this period. Once visitors use your quote form, the funnel appears here.</p></div>';
			return;
		}

		// KPI cards.
		$cards = array(
			array( 'Requests', (string) $k['leads'], 'in the last ' . $days . ' days' ),
			array( 'Quotes sent', (string) $k['sent'], null !== $k['lead_to_sent'] ? $k['lead_to_sent'] . '% of requests' : '' ),
			array( 'Accepted or won', (string) $k['won'], null !== $k['sent_to_won'] ? $k['sent_to_won'] . '% of quotes sent' : '' ),
			array( 'Request to win', null !== $k['lead_to_won'] ? $k['lead_to_won'] . '%' : '-', 'of all requests' ),
			array( 'Won value', self::money( $k['won_value'] ), 'accepted quotes' ),
			array( 'Open quotes', self::money( $k['open_pipeline'] ), 'sent, waiting for an answer' ),
			array( 'Phone clicks', (string) (int) ( PWiz_Events::counts( $from )['call'] ?? 0 ), 'visits that tapped a phone number' ),
		);
		$cards = (array) apply_filters( 'pwiz_dashboard_cards', $cards, $days, $type, $k ); // Add-ons can add comparisons.
		echo '<div class="pwiz-cards">';
		foreach ( $cards as $c ) {
			echo '<div class="pwiz-card2"><div class="v">' . esc_html( $c[1] ) . '</div><div class="t">' . esc_html( $c[0] ) . '</div><div class="s">' . esc_html( $c[2] ) . '</div></div>';
		}
		echo '</div>';

		// Funnel(s): a shop that takes both homes and businesses on All requests gets one funnel for each, because they are different journeys.
		if ( $split ) {
			echo '<p class="description">Residential and Commercial requests go through different steps, so each has its own funnel.</p>';
			self::funnel_block( 'Residential funnel', 'residential', $from, $since );
			self::funnel_block( 'Commercial funnel', 'commercial', $from, $since );
		} else {
			self::funnel_block( 'Funnel', $stage_type, $from, $since, $type, $q );
		}

		// Requests per day.
		$by_day = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$by_day[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( $q as $r ) {
			$d = wp_date( 'Y-m-d', $r['ts'] );
			if ( isset( $by_day[ $d ] ) ) {
				$by_day[ $d ]++;
			}
		}
		$max = max( 1, max( $by_day ) );
		echo '<h2>Requests per day</h2><div class="pwiz-trend">';
		foreach ( $by_day as $d => $n ) {
			echo '<div class="col" title="' . esc_attr( wp_date( 'F j', strtotime( $d ) ) . ': ' . $n ) . '"><div class="b" style="height:' . (int) round( $n / $max * 100 ) . '%"></div></div>';
		}
		echo '</div>';

		// Sources.
		$src = array();
		foreach ( $q as $r ) {
			$s = $r['source'];
			$src[ $s ] = $src[ $s ] ?? array( 'leads' => 0, 'sent' => 0, 'won' => 0, 'value' => 0 );
			$src[ $s ]['leads']++;
			$src[ $s ]['sent'] += $r['sent'] ? 1 : 0;
			$src[ $s ]['won']  += $r['accepted'] ? 1 : 0;
			$src[ $s ]['value'] += $r['value'];
		}
		uasort( $src, function ( $a, $b ) {
			return $b['leads'] <=> $a['leads'];
		} );
		if ( $src ) {
			echo '<h2>Where requests come from</h2><table class="widefat striped pwiz-tbl"><thead><tr><th>Source</th><th>Requests</th><th>Quotes sent</th><th>Accepted or won</th><th>Won value</th></tr></thead><tbody>';
			foreach ( $src as $name => $v ) {
				echo '<tr><td>' . esc_html( $name ) . '</td><td>' . (int) $v['leads'] . '</td><td>' . (int) $v['sent'] . '</td><td>' . (int) $v['won'] . '</td><td>' . esc_html( self::money( $v['value'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		// Commercial pipeline.
		if ( 'residential' !== $type ) {
			$biz = array_filter( $q, function ( $r ) {
				return 'commercial' === $r['ctype'];
			} );
			if ( $biz ) {
				$bands = array( 'hot' => array(), 'warm' => array(), 'cool' => array() );
				foreach ( $biz as $r ) {
					$b = isset( $bands[ $r['band'] ] ) ? $r['band'] : 'cool';
					$stage = $r['accepted'] ? 'won' : ( $r['lost'] ? 'lost' : ( $r['sent'] ? 'bid' : ( $r['contacted'] ? 'contacted' : 'new' ) ) );
					$bands[ $b ][ $stage ] = ( $bands[ $b ][ $stage ] ?? 0 ) + 1;
				}
				echo '<h2>Commercial pipeline</h2><table class="widefat striped pwiz-tbl"><thead><tr><th>Lead score</th><th>New</th><th>Contacted</th><th>Bid sent</th><th>Won</th><th>Lost</th></tr></thead><tbody>';
				foreach ( $bands as $b => $c ) {
					echo '<tr><td>' . esc_html( PWiz_Commercial::band_label( $b ) ) . '</td>';
					foreach ( array( 'new', 'contacted', 'bid', 'won', 'lost' ) as $stg ) {
						echo '<td>' . (int) ( $c[ $stg ] ?? 0 ) . '</td>';
					}
					echo '</tr>';
				}
				echo '</tbody></table>';
				$avg = (float) PWiz_Settings::get( 'avg_commercial_value' );
				if ( $avg > 0 ) {
					$open_good = ( $bands['hot']['new'] ?? 0 ) + ( $bands['hot']['contacted'] ?? 0 ) + ( $bands['hot']['bid'] ?? 0 ) + ( $bands['warm']['new'] ?? 0 ) + ( $bands['warm']['contacted'] ?? 0 ) + ( $bands['warm']['bid'] ?? 0 );
					echo '<p class="pwiz-note">' . (int) $open_good . ' hot or warm commercial requests are still open. At a typical account value of ' . esc_html( PWiz_Pricing::money( $avg ) ) . ' a year, that is about ' . esc_html( PWiz_Pricing::money( $open_good * $avg ) ) . ' a year if you win them all, so call the hot ones first.</p>';
				}
			}
		}
		do_action( 'pwiz_dashboard_after' ); // Add-ons and previews can add a panel at the bottom.
		echo '</div>';
	}

	private static function styles() {
		PWiz_Assets::css( 'dashboard', '
.pwiz-dash .pwiz-filters{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:12px 0 18px}
.pwiz-dash .pwiz-filters .gap{margin-left:16px}
.pwiz-dash .pwiz-pill{padding:5px 12px;border:1px solid #8c8f94;border-radius:16px;text-decoration:none;color:#1d2327;background:#fff}
.pwiz-dash .pwiz-pill.on{background:#1F5BD6;border-color:#1F5BD6;color:#fff}
.pwiz-dash .pwiz-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:8px}
.pwiz-dash .pwiz-card2{background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:14px 16px}
.pwiz-dash .pwiz-card2 .v{font-size:26px;font-weight:700;line-height:1.1;color:#0B2A6B}
.pwiz-dash .pwiz-card2 .t{margin-top:4px;font-weight:600}
.pwiz-dash .pwiz-card2 .s{color:#646970;font-size:12px;min-height:16px}
.pwiz-dash .pwiz-funnel{background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:8px 16px}
.pwiz-dash .pwiz-row{display:grid;grid-template-columns:minmax(150px,1.1fr) 3fr 110px 110px;gap:12px;align-items:center;padding:9px 0;border-bottom:1px solid #f0f0f1}
.pwiz-dash .pwiz-row:last-child{border-bottom:0}
.pwiz-dash .pwiz-row .barwrap{position:relative;background:#eef2f9;border-radius:4px;height:26px}
.pwiz-dash .pwiz-row .bar{background:#1F5BD6;height:100%;border-radius:4px}
.pwiz-dash .pwiz-row .count{position:absolute;left:10px;top:3px;font-weight:700;color:#fff;mix-blend-mode:normal;text-shadow:0 0 3px #0B2A6B}
.pwiz-dash .pwiz-row .conv{color:#1d2327}
.pwiz-dash .pwiz-row .drop{color:#b32d2e;font-weight:600}
.pwiz-dash .pwiz-row.worst{background:#fcf0f1;margin:0 -16px;padding-left:16px;padding-right:16px}
.pwiz-dash .pwiz-note{background:#fff;border-left:4px solid #1F5BD6;padding:10px 14px;margin:12px 0}
.pwiz-dash .pwiz-trend{display:flex;align-items:flex-end;gap:2px;height:90px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:10px}
.pwiz-dash .pwiz-trend .col{flex:1;height:100%;display:flex;align-items:flex-end}
.pwiz-dash .pwiz-trend .b{width:100%;min-height:2px;background:#1F5BD6;border-radius:2px 2px 0 0}
.pwiz-dash .pwiz-tbl{max-width:900px;display:block;overflow-x:auto}
.pwiz-dash .pwiz-empty{background:#fff;border:1px solid #c3c4c7;padding:18px;border-radius:8px}
@media (max-width:782px){.pwiz-dash .pwiz-row{grid-template-columns:1fr 1fr}.pwiz-dash .pwiz-row .barwrap{grid-column:1/-1}}
' );
	}
}
