<?php
defined( 'ABSPATH' ) || exit;

/**
 * Export quotes and leads to a CSV file, any time.
 *
 * The file belongs to the shop: every request, price and customer detail saved on this site, one row per quote.
 * Administrators only (nonce and capability checked). Large lists are read in batches. Customer-entered text is
 * guarded against spreadsheet formula injection. Links, tokens and hashes are never exported.
 */
class PWiz_Export {

	const SLUG  = 'washprowizard-export';
	const BATCH = 200;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_pwiz_export', array( __CLASS__, 'download' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=pwiz_quote', 'Export quotes and leads', 'Export', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	/** Column key => heading, in file order. */
	public static function columns() {
		return array(
			'id'                => 'Quote ID',
			'created'           => 'Created',
			'status'            => 'Status',
			'type'              => 'Customer type',
			'name'              => 'Name',
			'email'             => 'Email',
			'phone'             => 'Phone',
			'address'           => 'Property address',
			'contact_pref'      => 'Preferred contact',
			'services'          => 'Services',
			'size_choices'      => 'Size choices',
			'line_items'        => 'Line items',
			'typical_low'       => 'Estimate low',
			'typical_high'      => 'Estimate high',
			'quoted_total'      => 'Quoted total',
			'won_value'         => 'Accepted value',
			'sent_at'           => 'Quote sent',
			'contacted_at'      => 'Contacted',
			'consent_time'      => 'Consent given',
			'utm_source'        => 'UTM source',
			'utm_medium'        => 'UTM medium',
			'utm_campaign'      => 'UTM campaign',
			'utm_term'          => 'UTM term',
			'utm_content'       => 'UTM content',
			'gclid'             => 'Google click ID',
			'landing_url'       => 'Landing page',
			'referrer'          => 'Referrer',
			'company'           => 'Company',
			'role'              => 'Role',
			'property_type'     => 'Property type',
			'property_count'    => 'Number of properties',
			'areas'             => 'Areas requested',
			'frequency'         => 'Frequency wanted',
			'timeline'          => 'Start timeline',
			'pain'              => 'Hardest to keep clean',
			'needs_coi'         => 'Wants proof of insurance',
			'needs_photos'      => 'Wants photo reports',
			'lead_score'        => 'Lead score (of 13)',
			'lead_band'         => 'Lead band',
			'bid_number'        => 'Bid number',
			'bid_yearly_total'  => 'Bid yearly total',
			'bid_accepted_by'   => 'Bid accepted by',
			'bid_accepted_title' => 'Bid acceptor title',
			'bid_accepted_at'   => 'Bid accepted',
		);
	}

	/** Clean the form values. Anything unexpected is dropped. */
	public static function filters_from( array $src ) {
		$date = function ( $k ) use ( $src ) {
			$v = isset( $src[ $k ] ) ? trim( (string) $src[ $k ] ) : '';
			return ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $v : '';
		};
		$f = array(
			'from'   => $date( 'from' ),
			'to'     => $date( 'to' ),
			'status' => isset( $src['status'] ) && array_key_exists( (string) $src['status'], PWiz_CPT::statuses() ) ? (string) $src['status'] : '',
			'type'   => isset( $src['type'] ) && in_array( (string) $src['type'], array( 'residential', 'commercial' ), true ) ? (string) $src['type'] : '',
		);
		if ( $f['from'] && $f['to'] && $f['from'] > $f['to'] ) {
			list( $f['from'], $f['to'] ) = array( $f['to'], $f['from'] );
		}
		return $f;
	}

	public static function query_args( array $f, $paged = 1 ) {
		$a = array(
			'post_type'              => 'pwiz_quote',
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => self::BATCH,
			'paged'                  => max( 1, (int) $paged ),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		$mq = array();
		if ( ! empty( $f['status'] ) ) {
			$mq[] = array( 'key' => '_pwiz_status', 'value' => $f['status'], 'compare' => '=' );
		}
		if ( ! empty( $f['type'] ) ) {
			$mq[] = array( 'key' => '_pwiz_ctype', 'value' => $f['type'], 'compare' => '=' );
		}
		if ( $mq ) {
			$a['meta_query'] = $mq; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only export, read in batches.
		}
		if ( ! empty( $f['from'] ) || ! empty( $f['to'] ) ) {
			$d = array( 'inclusive' => true );
			if ( ! empty( $f['from'] ) ) {
				$d['after'] = $f['from'] . ' 00:00:00';
			}
			if ( ! empty( $f['to'] ) ) {
				$d['before'] = $f['to'] . ' 23:59:59';
			}
			$a['date_query'] = array( $d );
		}
		return $a;
	}

	/** Guard against spreadsheet formulas. A cell that starts with = + - @ tab or return is turned into plain text. */
	public static function safe( $v ) {
		$v = (string) $v;
		if ( '' !== $v && preg_match( '/^[=+\-@\t\r]/', $v ) && ! preg_match( '/^-?\d+(\.\d+)?$/', $v ) ) {
			return "'" . $v;
		}
		return $v;
	}

	private static function when( $ts ) {
		return (int) $ts > 0 ? wp_date( 'Y-m-d H:i', (int) $ts ) : '';
	}

	private static function money( $n ) {
		return (float) $n > 0 ? (string) round( (float) $n, 2 ) : '';
	}

	/** One quote as a list of cells, in column order. */
	public static function row( $id ) {
		$q       = PWiz_CPT::data( $id );
		$com     = get_post_meta( $id, '_pwiz_commercial', true );
		$com     = is_array( $com ) ? $com : array();
		$in      = get_post_meta( $id, '_pwiz_inputs', true );
		$in      = is_array( $in ) ? $in : array();
		$bid     = get_post_meta( $id, '_pwiz_bid', true );
		$bid     = is_array( $bid ) && ! empty( $bid['sent'] ) ? $bid : array();
		$acc     = get_post_meta( $id, '_pwiz_bid_accept', true );
		$acc     = is_array( $acc ) ? $acc : array();
		$consent = get_post_meta( $id, '_pwiz_consent', true );
		$consent = is_array( $consent ) ? $consent : array();
		$a       = $q['attr'];
		$svc_lab = PWiz_Pricing::services();
		$ctype   = (string) get_post_meta( $id, '_pwiz_ctype', true );

		if ( $com ) {
			$services = implode( '; ', (array) ( $com['services'] ?? array() ) );
		} else {
			$services = implode( '; ', array_map( function ( $k ) use ( $svc_lab ) {
				return $svc_lab[ $k ] ?? $k;
			}, (array) ( $in['services'] ?? array() ) ) );
		}
		$sizes = array();
		foreach ( array( 'home_size' => 'home', 'stories' => 'stories', 'siding' => 'siding', 'patio_size' => 'patio', 'driveway_size' => 'driveway' ) as $k => $label ) {
			if ( ! empty( $in[ $k ] ) ) {
				$sizes[] = $label . ': ' . $in[ $k ];
			}
		}
		$home_in = PWiz_CPT::arr( get_post_meta( $id, '_pwiz_home', true ) ); // 0.5.3: the customer's own answers, including "not sure".
		foreach ( array( 'driveway_size' => 'driveway (customer)', 'patio_size' => 'patio (customer)' ) as $k => $label ) {
			if ( ! empty( $home_in[ $k ] ) && empty( $in[ $k ] ) ) {
				$sizes[] = $label . ': ' . $home_in[ $k ];
			}
		}
		if ( PWiz_Home::needs_review( $id ) ) {
			$sizes[] = 'needs review: ' . implode( '; ', PWiz_CPT::arr( get_post_meta( $id, '_pwiz_review', true ) ) );
		}
		$lines = array();
		foreach ( $q['items'] as $it ) {
			$lines[] = ( $it['label'] ?? '' ) . ( ! empty( $it['detail'] ) ? ' (' . $it['detail'] . ')' : '' ) . ( (float) ( $it['final'] ?? 0 ) > 0 ? ' ' . self::money( $it['final'] ) : '' );
		}
		$won   = in_array( $q['status'], array( 'accepted', 'won' ), true ) ? (float) get_post_meta( $id, '_pwiz_won_value', true ) : 0;
		$yearly = '';
		if ( $bid && ! empty( $bid['lines'] ) ) {
			$t      = PWiz_Bid::totals( (array) $bid['lines'], (float) ( $bid['snap']['discount_pct'] ?? 0 ), ! empty( $bid['apply_discount'] ) );
			$yearly = self::money( $t['yearly_after'] );
		}
		$g = function ( array $list, $k ) {
			return $list[ $k ] ?? '';
		};
		$cells = array(
			'id'                 => (string) $id,
			'created'            => (string) get_post_field( 'post_date', $id ),
			'status'             => PWiz_CPT::statuses()[ $q['status'] ] ?? $q['status'],
			'type'               => 'commercial' === $ctype ? 'Commercial' : 'Residential',
			'name'               => $q['name'],
			'email'              => $q['email'],
			'phone'              => $q['phone'],
			'address'            => $q['address'],
			'contact_pref'       => (string) get_post_meta( $id, '_pwiz_contact_pref', true ),
			'services'           => $services,
			'size_choices'       => implode( '; ', $sizes ),
			'line_items'         => implode( '; ', $lines ),
			'typical_low'        => self::money( $q['low'] ),
			'typical_high'       => self::money( $q['high'] ),
			'quoted_total'       => self::money( $q['final'] ),
			'won_value'          => self::money( $won ),
			'sent_at'            => self::when( get_post_meta( $id, '_pwiz_sent_at', true ) ),
			'contacted_at'       => self::when( get_post_meta( $id, '_pwiz_contacted_at', true ) ),
			'consent_time'       => self::when( $consent['time'] ?? 0 ),
			'utm_source'         => (string) ( $a['utm_source'] ?? '' ),
			'utm_medium'         => (string) ( $a['utm_medium'] ?? '' ),
			'utm_campaign'       => (string) ( $a['utm_campaign'] ?? '' ),
			'utm_term'           => (string) ( $a['utm_term'] ?? '' ),
			'utm_content'        => (string) ( $a['utm_content'] ?? '' ),
			'gclid'              => (string) ( $a['gclid'] ?? '' ),
			'landing_url'        => (string) ( $a['landing_url'] ?? '' ),
			'referrer'           => (string) ( $a['referrer'] ?? '' ),
			'company'            => (string) ( $com['company'] ?? '' ),
			'role'               => $g( PWiz_Commercial::roles(), $com['role'] ?? '' ),
			'property_type'      => $g( PWiz_Commercial::property_types(), $com['property_type'] ?? '' ),
			'property_count'     => $g( PWiz_Commercial::property_counts(), $com['property_count'] ?? '' ),
			'areas'              => $com ? implode( '; ', (array) ( $com['services'] ?? array() ) ) : '',
			'frequency'          => $g( PWiz_Commercial::frequencies(), $com['frequency'] ?? '' ),
			'timeline'           => $g( PWiz_Commercial::timelines(), $com['timeline'] ?? '' ),
			'pain'               => (string) ( $com['pain'] ?? '' ),
			'needs_coi'          => $com ? ( ! empty( $com['coi'] ) ? 'Yes' : 'No' ) : '',
			'needs_photos'       => $com ? ( ! empty( $com['docs'] ) ? 'Yes' : 'No' ) : '',
			'lead_score'         => $com ? (string) ( $com['points'] ?? '' ) : '',
			'lead_band'          => $com ? PWiz_Commercial::band_label( $com['band'] ?? '' ) : '',
			'bid_number'         => (string) ( $bid['number'] ?? '' ),
			'bid_yearly_total'   => $yearly,
			'bid_accepted_by'    => (string) ( $acc['name'] ?? '' ),
			'bid_accepted_title' => (string) ( $acc['title'] ?? '' ),
			'bid_accepted_at'    => self::when( $acc['time'] ?? 0 ),
		);
		$out = array();
		foreach ( array_keys( self::columns() ) as $k ) {
			$out[] = self::safe( $cells[ $k ] ?? '' );
		}
		return $out;
	}

	/**
	 * Write the whole file to a stream: a byte-order mark (so Excel reads accents correctly), the heading row, then
	 * one row per quote, in batches.
	 *
	 * @return int Number of quotes written.
	 */
	public static function write( $handle, array $f ) {
		fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming a download.
		fputcsv( $handle, array_values( self::columns() ), ',', '"', '' );
		$n    = 0;
		$page = 1;
		do {
			$ids = (array) get_posts( self::query_args( $f, $page ) );
			foreach ( $ids as $id ) {
				fputcsv( $handle, self::row( (int) $id ), ',', '"', '' );
				++$n;
			}
			++$page;
		} while ( count( $ids ) === self::BATCH );
		return $n;
	}

	public static function download() {
		check_admin_referer( 'pwiz_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$f = self::filters_from( PWiz_Input::post() ); // Nonce and capability checked above.
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="washprowizard-quotes-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		self::write( $out, $f );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$counts = wp_count_posts( 'pwiz_quote' );
		$total  = (int) ( $counts->publish ?? 0 ) + (int) ( $counts->private ?? 0 ) + (int) ( $counts->draft ?? 0 ) + (int) ( $counts->pending ?? 0 );
		echo '<div class="wrap"><h1>Export quotes and leads</h1>';
		echo '<p>Download every request saved on this site as a CSV file you can open in Excel, Google Sheets or any spreadsheet. It is your data: you can export it any time. You currently have <strong>' . (int) $total . '</strong> ' . ( 1 === $total ? 'quote' : 'quotes' ) . '.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pwiz_export">';
		wp_nonce_field( 'pwiz_export' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="pwiz-ex-from">From date</label></th><td><input type="date" id="pwiz-ex-from" name="from"> <span class="description">Optional. Leave both dates empty for everything.</span></td></tr>';
		echo '<tr><th scope="row"><label for="pwiz-ex-to">To date</label></th><td><input type="date" id="pwiz-ex-to" name="to"></td></tr>';
		echo '<tr><th scope="row"><label for="pwiz-ex-status">Status</label></th><td><select id="pwiz-ex-status" name="status"><option value="">All</option>';
		foreach ( PWiz_CPT::statuses() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="pwiz-ex-type">Customer type</label></th><td><select id="pwiz-ex-type" name="type"><option value="">Residential and commercial</option><option value="residential">Residential only</option><option value="commercial">Commercial only</option></select></td></tr>';
		echo '</tbody></table>';
		submit_button( 'Download CSV' );
		echo '</form>';
		echo '<h2>What is in the file</h2><p>One row per quote: the customer\'s name, email, phone and property address, what they asked for, the estimate and quoted price, whether they accepted, where the request came from (campaign details), and for Commercial requests the company, lead score and any bid. Private links and any satellite measurements are not included.</p>';
		echo '<p><strong>Keep the file safe.</strong> It contains customers\' personal details. Delete it when you no longer need it.</p>';
		do_action( 'pwiz_export_page_after' ); // Add-ons show more exports here.
		echo '</div>';
	}
}
