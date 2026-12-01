<?php
defined( 'ABSPATH' ) || exit;

/**
 * Residential step "Tell Us About Your Home" (0.5.3).
 *
 * Rule: the customer never measures anything; measuring is the owner's job. Customers answer a few picture cards (stories, siding,
 * driveway and patio size by plain descriptions), may add a note or one photo, and that is all. Any "not sure", the largest size, or
 * a photo marks the request for review: the customer sees "Estimate, confirmed after a quick call" with a call button, and the owner
 * gets a needs-review alert. Photos go into the WordPress media library, attached to the quote.
 */
class PWiz_Home {

	const META        = '_pwiz_home';     // Customer answers: stories, siding, driveway_size, patio_size, note, record_confirm.
	const REVIEW_META = '_pwiz_review';   // Why the request needs a quick call (list of short reasons). Empty when it does not.
	const PHOTO_META  = '_pwiz_photo_id'; // Attachment ID of the customer's photo.
	const MAX_BYTES   = 10485760;         // 10 MB per photo.

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'pwiz_photo_purge', array( __CLASS__, 'purge' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_photo' ) );
		add_action( 'pwiz_quote_box_after', array( __CLASS__, 'admin_box' ), 5 );
		add_action( 'pwiz_dashboard_top', array( __CLASS__, 'nudge' ) );
		if ( ! wp_next_scheduled( 'pwiz_photo_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwiz_photo_purge' );
		}
	}

	/* ---------------- The choices ---------------- */

	/**
	 * Every card: value => [label, small line]. Home size, driveway and patio values reuse the size keys the shop prices
	 * (small, medium, large, xl), so a pick lines up with the shop's own prices. Copy approved by Rob, 11/05/2026 (0.5.4).
	 */
	public static function choices( $group ) {
		$all = array(
			'stories'  => array(
				'1'     => array( '1', '' ),
				'2'     => array( '2', '' ),
				'3plus' => array( '3+', '' ),
			),
			'home'     => array(
				'small'    => array( 'Under 1,500 sq ft', '' ),
				'medium'   => array( '1,500–2,300 sq ft', '' ),
				'large'    => array( '2,300–3,200 sq ft', '' ),
				'xl'       => array( 'Over 3,200 sq ft', '' ),
				'not_sure' => array( 'Not sure', '' ),
			),
			'siding'   => array(
				'vinyl'    => array( 'Vinyl', '' ),
				'brick'    => array( 'Brick', '' ),
				'stucco'   => array( 'Stucco', '' ),
				'wood'     => array( 'Wood', '' ),
				'not_sure' => array( 'Not sure', '' ),
			),
			'driveway' => array(
				'small'    => array( '1–2 cars', '1 wide, or 2 side by side' ),
				'medium'   => array( '3–4 cars', 'For example, 2 wide and 2 long' ),
				'large'    => array( '5–6 cars', 'For example, 2 wide and 3 long' ),
				'xl'       => array( '7+ cars, or a long driveway', '' ),
				'not_sure' => array( 'Not sure', '' ),
			),
			'patio'    => array(
				'small'  => array( 'Small (bistro table)', '' ),
				'medium' => array( 'Medium (table, chairs, grill)', '' ),
				'large'  => array( 'Large (room for a sectional and a dining set)', '' ),
				'xl'     => array( 'Extra large / not sure', '' ),
			),
		);
		$c = (array) apply_filters( 'pwiz_home_choices', $all );
		return isset( $c[ $group ] ) && is_array( $c[ $group ] ) ? $c[ $group ] : array();
	}

	/** Which card groups a set of services needs. House and roof wash ask about the home; driveway and patio ask their size. */
	public static function groups_for( array $services ) {
		$g = array();
		if ( in_array( 'house', $services, true ) || in_array( 'roof', $services, true ) ) {
			$g[] = 'stories';
			$g[] = 'home';
			$g[] = 'siding';
		}
		if ( in_array( 'driveway', $services, true ) ) {
			$g[] = 'driveway';
		}
		if ( in_array( 'patio', $services, true ) ) {
			$g[] = 'patio';
		}
		return $g;
	}

	/** True for two or more stories (old quotes stored "2plus"). */
	public static function multi_story( $stories ) {
		return in_array( (string) $stories, array( '2', '3plus', '2plus' ), true );
	}

	/** How many floors a stories answer means, for living-area estimates (0 when unknown). */
	public static function floors( $stories ) {
		$map = array( '1' => 1, '2' => 2, '2plus' => 2, '3plus' => 3 );
		return $map[ (string) $stories ] ?? 0;
	}

	/** Plain label for one answer, for emails and the quote screen. */
	public static function label( $group, $value ) {
		if ( 'stories' === $group ) {
			$map = array( '1' => '1 story', '2' => '2 stories', '3plus' => '3 or more stories', '2plus' => '2 or more stories' );
			return $map[ (string) $value ] ?? '';
		}
		$c = self::choices( $group );
		return isset( $c[ $value ] ) ? $c[ $value ][0] : '';
	}

	/* ---------------- Reading the answers ---------------- */

	/**
	 * The answers from a form post, cleaned. Unknown values become blank.
	 *
	 * @return array stories, home_size, siding, driveway_size, patio_size, note, record_confirm
	 */
	public static function sanitize( array $p ) {
		$pick = function ( $name, $group ) use ( $p ) {
			$v = sanitize_key( (string) ( $p[ $name ] ?? '' ) );
			return isset( self::choices( $group )[ $v ] ) ? $v : '';
		};
		$note = sanitize_textarea_field( (string) ( $p['home_note'] ?? '' ) );
		$conf = sanitize_key( (string) ( $p['record_confirm'] ?? '' ) );
		return array(
			'stories'        => $pick( 'stories', 'stories' ),
			'home_size'      => $pick( 'home_size', 'home' ),
			'siding'         => $pick( 'siding', 'siding' ),
			'driveway_size'  => $pick( 'driveway_size', 'driveway' ),
			'patio_size'     => $pick( 'patio_size', 'patio' ),
			'note'           => mb_substr( $note, 0, 1000 ),
			'record_confirm' => in_array( $conf, array( 'yes', 'edited' ), true ) ? $conf : '',
		);
	}

	/** The first missing answer for the services chosen, as a message for the customer, or ''. */
	public static function missing( array $home, array $services ) {
		$msg = array(
			'stories'  => array( 'stories', 'Choose how many stories your home has.' ),
			'home'     => array( 'home_size', 'Choose about how big your home is, or Not sure.' ),
			'siding'   => array( 'siding', 'Choose the siding, or Not sure.' ),
			'driveway' => array( 'driveway_size', 'Choose how many cars fit on your driveway, or Not sure.' ),
			'patio'    => array( 'patio_size', 'Choose the size of your patio or deck.' ),
		);
		foreach ( self::groups_for( $services ) as $g ) {
			if ( '' === (string) ( $home[ $msg[ $g ][0] ] ?? '' ) ) {
				return $msg[ $g ][1];
			}
		}
		return '';
	}

	/**
	 * Why a request needs a quick call before the price is firm: any "not sure", the largest size, or a photo.
	 *
	 * @return string[] Short reasons, empty when none.
	 */
	public static function review_reasons( array $home, array $services, $has_photo ) {
		$r = array();
		$g = self::groups_for( $services );
		if ( in_array( 'home', $g, true ) ) {
			if ( 'not_sure' === $home['home_size'] ) {
				$r[] = 'Home size: not sure';
			} elseif ( 'xl' === $home['home_size'] ) {
				$r[] = 'Home size: largest (over 3,200 sq ft)';
			}
		}
		if ( in_array( 'siding', $g, true ) && 'not_sure' === $home['siding'] ) {
			$r[] = 'Siding: not sure';
		}
		if ( in_array( 'driveway', $g, true ) ) {
			if ( 'not_sure' === $home['driveway_size'] ) {
				$r[] = 'Driveway size: not sure';
			} elseif ( 'xl' === $home['driveway_size'] ) {
				$r[] = 'Driveway: largest size (7+ cars, or a long driveway)';
			}
		}
		if ( in_array( 'patio', $g, true ) && 'xl' === $home['patio_size'] ) {
			$r[] = 'Patio or deck: extra large or not sure';
		}
		if ( $has_photo ) {
			$r[] = 'The customer added a photo';
		}
		return (array) apply_filters( 'pwiz_review_reasons', $r, $home, $services, $has_photo );
	}

	/** True when a reason is about size (counts toward the Free dashboard note). */
	private static function size_reason( $reason ) {
		return false !== stripos( $reason, 'size' ) || false !== stripos( $reason, 'driveway' ) || false !== stripos( $reason, 'patio' );
	}

	public static function needs_review( $id ) {
		return (bool) PWiz_CPT::arr( get_post_meta( $id, self::REVIEW_META, true ) );
	}

	/* ---------------- The step on the form ---------------- */

	/** Small line drawings for the cards. Decorative only (aria-hidden), drawn in the text color. */
	private static function icon( $group, $value ) {
		$s = '<svg class="pwiz-hc-img" viewBox="0 0 64 48" aria-hidden="true" focusable="false">';
		$e = '</svg>';
		$q = '<text x="32" y="33" text-anchor="middle" font-size="22" font-weight="700" fill="currentColor">?</text>';
		switch ( $group ) {
			case 'stories':
				$n = array( '1' => 1, '2' => 2, '3plus' => 3 )[ $value ] ?? 1;
				$h = 10 * $n;
				$y = 44 - $h;
				$d = '<path d="M14 ' . $y . 'L32 ' . ( $y - 12 ) . 'L50 ' . $y . '" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>';
				$d .= '<rect x="18" y="' . $y . '" width="28" height="' . $h . '" fill="none" stroke="currentColor" stroke-width="2.5"/>';
				for ( $i = 1; $i < $n; $i++ ) {
					$d .= '<line x1="18" x2="46" y1="' . ( $y + 10 * $i ) . '" y2="' . ( $y + 10 * $i ) . '" stroke="currentColor" stroke-width="1.5"/>';
				}
				return $s . $d . $e;
			case 'siding':
				$p = array(
					'vinyl'  => '<g stroke="currentColor" stroke-width="2">' . implode( '', array_map( function ( $y ) { return '<line x1="8" x2="56" y1="' . $y . '" y2="' . $y . '"/>'; }, array( 10, 18, 26, 34, 42 ) ) ) . '</g>',
					'brick'  => '<g fill="none" stroke="currentColor" stroke-width="1.8"><rect x="8" y="6" width="48" height="38"/><line x1="8" x2="56" y1="15.5" y2="15.5"/><line x1="8" x2="56" y1="25" y2="25"/><line x1="8" x2="56" y1="34.5" y2="34.5"/><line x1="24" x2="24" y1="6" y2="15.5"/><line x1="40" x2="40" y1="6" y2="15.5"/><line x1="16" x2="16" y1="15.5" y2="25"/><line x1="32" x2="32" y1="15.5" y2="25"/><line x1="48" x2="48" y1="15.5" y2="25"/><line x1="24" x2="24" y1="25" y2="34.5"/><line x1="40" x2="40" y1="25" y2="34.5"/><line x1="16" x2="16" y1="34.5" y2="44"/><line x1="32" x2="32" y1="34.5" y2="44"/><line x1="48" x2="48" y1="34.5" y2="44"/></g>',
					'stucco' => '<rect x="8" y="6" width="48" height="38" fill="none" stroke="currentColor" stroke-width="1.8"/><g fill="currentColor">' . implode( '', array_map( function ( $c ) { return '<circle cx="' . $c[0] . '" cy="' . $c[1] . '" r="1.4"/>'; }, array( array( 14, 12 ), array( 26, 16 ), array( 38, 11 ), array( 49, 17 ), array( 18, 26 ), array( 31, 29 ), array( 44, 25 ), array( 13, 38 ), array( 27, 39 ), array( 41, 37 ), array( 51, 33 ) ) ) ) . '</g>',
					'wood'   => '<g fill="none" stroke="currentColor" stroke-width="2"><rect x="8" y="6" width="48" height="38"/><line x1="20" x2="20" y1="6" y2="44"/><line x1="32" x2="32" y1="6" y2="44"/><line x1="44" x2="44" y1="6" y2="44"/></g><path d="M12 14q2 4 0 8M36 26q2 4 0 8" fill="none" stroke="currentColor" stroke-width="1.2"/>',
				);
				return $s . ( $p[ $value ] ?? $q ) . $e;
			case 'home':
				$n = array( 'small' => 0.55, 'medium' => 0.7, 'large' => 0.85, 'xl' => 1.0 )[ $value ] ?? 0;
				if ( ! $n ) {
					return $s . $q . $e;
				}
				$w  = round( 40 * $n, 1 );
				$h  = round( 26 * $n, 1 );
				$x  = round( 32 - $w / 2, 1 );
				$y  = round( 44 - $h, 1 );
				$d  = '<path d="M' . ( $x - 3 ) . ' ' . $y . 'L32 ' . round( $y - 14 * $n, 1 ) . 'L' . ( $x + $w + 3 ) . ' ' . $y . '" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>';
				$d .= '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" fill="none" stroke="currentColor" stroke-width="2.5"/>';
				return $s . $d . $e;
			case 'driveway':
				// Seen from above: rows are cars side by side, columns are cars end to end.
				$grid = array( 'small' => array( 2, 1 ), 'medium' => array( 2, 2 ), 'large' => array( 2, 3 ), 'xl' => array( 2, 4 ) )[ $value ] ?? null;
				if ( ! $grid ) {
					return $s . $q . $e;
				}
				list( $rows, $cols ) = $grid;
				$cw = 12;
				$ch = 11;
				$gw = $cols * $cw + ( $cols - 1 ) * 2;
				$x0 = ( 64 - $gw ) / 2;
				$y0 = 24 - ( $rows * $ch + 3 ) / 2;
				$d  = '<rect x="' . ( $x0 - 3 ) . '" y="' . ( $y0 - 3 ) . '" width="' . ( $gw + 6 ) . '" height="' . ( $rows * $ch + 9 ) . '" rx="2" fill="none" stroke="currentColor" stroke-width="1.3" stroke-dasharray="3 2"/>';
				for ( $r = 0; $r < $rows; $r++ ) {
					for ( $c = 0; $c < $cols; $c++ ) {
						$d .= '<rect x="' . ( $x0 + $c * ( $cw + 2 ) ) . '" y="' . ( $y0 + $r * ( $ch + 3 ) ) . '" width="' . $cw . '" height="' . $ch . '" rx="2" fill="currentColor" opacity=".8"/>';
					}
				}
				if ( 'xl' === $value ) {
					$d .= '<path d="M58 24h4M60 21.5l2.5 2.5l-2.5 2.5" fill="none" stroke="currentColor" stroke-width="1.5"/>';
				}
				return $s . $d . $e;
			case 'patio':
				$n = array( 'small' => 1, 'medium' => 2, 'large' => 3 )[ $value ] ?? 0;
				if ( ! $n ) {
					return $s . '<rect x="4" y="6" width="56" height="38" rx="3" fill="none" stroke="currentColor" stroke-width="1.5"/>' . $q . $e;
				}
				$d = '<rect x="4" y="6" width="56" height="38" rx="3" fill="none" stroke="currentColor" stroke-width="1.5"/>';
				$spots = array( array( 18, 25 ), array( 44, 18 ), array( 42, 34 ) );
				for ( $i = 0; $i < $n; $i++ ) {
					$d .= '<circle cx="' . $spots[ $i ][0] . '" cy="' . $spots[ $i ][1] . '" r="6" fill="currentColor" opacity=".8"/>';
				}
				return $s . $d . $e;
		}
		return '';
	}

	private static function cards( $name, $group, $legend, $cols, $hint = '' ) {
		$h = '<fieldset class="pwiz-field pwiz-hc"><legend>' . esc_html( $legend ) . '</legend>' . ( '' !== $hint ? '<p class="pwiz-hint">' . esc_html( $hint ) . '</p>' : '' ) . '<div class="pwiz-hc-grid pwiz-hc-' . (int) $cols . '">';
		foreach ( self::choices( $group ) as $v => $c ) {
			$h .= '<label class="pwiz-card pwiz-hc-card"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v ) . '">'
				. self::icon( $group, $v )
				. '<span><strong>' . esc_html( $c[0] ) . '</strong>' . ( '' !== $c[1] ? '<small>' . esc_html( $c[1] ) . '</small>' : '' ) . '</span></label>';
		}
		return $h . '</div></fieldset>';
	}

	private static function section( $step, $title, $sub, $body ) {
		return '<section class="pwiz-step" data-step="' . esc_attr( $step ) . '" hidden>'
			. '<h3 class="pwiz-title" tabindex="-1">' . esc_html( $title ) . '</h3>'
			. ( '' !== $sub ? '<p class="pwiz-sub">' . esc_html( $sub ) . '</p>' : '' )
			. $body
			. '<p class="pwiz-msg" role="alert"></p>'
			. '<div class="pwiz-nav"><button type="button" class="pwiz-back">' . esc_html( PWiz_Style::t( 'back' ) ) . '</button><button type="button" class="pwiz-next">' . esc_html( PWiz_Style::t( 'next' ) ) . '</button></div>'
			. '</section>';
	}

	/**
	 * The Residential home steps (0.5.4: one screen per topic). Printed by PWiz_Form for Residential pages only. The form shows
	 * "home" only for house or roof washing, "drive" only for a driveway, "patio" only for a patio or deck; "extra" always.
	 */
	public static function step_html() {
		$home = '<div class="pwiz-record" role="status" aria-live="polite" hidden></div>'
			. self::cards( 'stories', 'stories', PWiz_Style::t( 'stories_q' ), 3 )
			. self::cards( 'home_size', 'home', PWiz_Style::t( 'home_size_q' ), 2, PWiz_Style::t( 'home_size_hint' ) )
			. self::cards( 'siding', 'siding', PWiz_Style::t( 'siding_q' ), 3 );
		$extra = '<label class="pwiz-file">Photo<input type="file" name="home_photo" accept="image/jpeg,image/png,image/webp"></label>'
			. '<label>Note<textarea name="home_note" rows="3" maxlength="1000"></textarea></label>'
			. '<p class="pwiz-reassure">' . esc_html( PWiz_Style::t( 'home_notsure' ) ) . '</p>'
			. '<input type="hidden" name="record_confirm" value="">';
		return self::section( 'home', PWiz_Style::t( 'home_title' ), PWiz_Style::t( 'home_sub' ), $home )
			. self::section( 'drive', PWiz_Style::t( 'drive_title' ), '', self::cards( 'driveway_size', 'driveway', PWiz_Style::t( 'driveway_q' ), 2, PWiz_Style::t( 'driveway_hint' ) ) )
			. self::section( 'patio', PWiz_Style::t( 'patio_title' ), '', self::cards( 'patio_size', 'patio', PWiz_Style::t( 'patio_q' ), 2 ) )
			. self::section( 'extra', PWiz_Style::t( 'home_extra_q' ), PWiz_Style::t( 'home_extra_sub' ), $extra );
	}

	/* ---------------- Photo upload (public, rate limited) ---------------- */

	public static function routes() {
		register_rest_route(
			'pwiz/v1',
			'/photo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'upload' ),
				'permission_callback' => '__return_true', // Public form; protected by size, type and per-IP limits, like /submit.
			)
		);
	}

	/**
	 * One customer photo, uploaded just before the request is sent. It is saved to the media library as "pending" with a one-time key;
	 * the request then claims it with that key. Unclaimed photos are deleted after a day.
	 */
	public static function upload( WP_REST_Request $req ) {
		if ( ! PWiz_Settings::ready() || ! PWiz_Settings::residential_on() ) {
			return new WP_Error( 'pwiz_photo', 'Photos cannot be added right now.', array( 'status' => 503 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip  = (string) apply_filters( 'pwiz_client_ip', $ip );
		$key = 'pwiz_ph_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			return new WP_Error( 'pwiz_photo_rate', 'Too many photos. Please send your request without one, or call us.', array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$files = $req->get_file_params();
		$f     = isset( $files['photo'] ) && is_array( $files['photo'] ) ? $files['photo'] : null;
		if ( $f && in_array( (int) ( $f['error'] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return new WP_Error( 'pwiz_photo', 'That photo is too large for this website. Please choose a smaller one or leave it out.', array( 'status' => 400 ) );
		}
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new WP_Error( 'pwiz_photo', 'The photo did not arrive. Please try again or leave it out.', array( 'status' => 400 ) );
		}
		if ( (int) $f['size'] <= 0 || (int) $f['size'] > self::MAX_BYTES ) {
			return new WP_Error( 'pwiz_photo', 'That photo is too large. Please choose one under 10 MB.', array( 'status' => 400 ) );
		}
		$mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		$check = wp_check_filetype_and_ext( $f['tmp_name'], (string) $f['name'], $mimes );
		$info  = function_exists( 'getimagesize' ) ? @getimagesize( $f['tmp_name'] ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a non-image is an expected case.
		if ( empty( $check['type'] ) || ! $info || ! in_array( $info['mime'], array_values( $mimes ), true ) ) {
			return new WP_Error( 'pwiz_photo', 'Please choose a JPG, PNG or WebP photo.', array( 'status' => 400 ) );
		}

		$f['name'] = 'quote-photo-' . strtolower( wp_generate_password( 12, false ) ) . '.' . $check['ext']; // Never the customer's own file name.
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_handle_upload(), used on the next line.
		}
		$moved = wp_handle_upload( $f, array( 'test_form' => false, 'mimes' => $mimes ) );
		if ( empty( $moved['file'] ) || ! empty( $moved['error'] ) ) {
			return new WP_Error( 'pwiz_photo', 'The photo could not be saved. Please leave it out or call us.', array( 'status' => 500 ) );
		}
		$aid = wp_insert_attachment(
			array(
				'post_mime_type' => $moved['type'],
				'post_title'     => 'Quote photo (waiting for the request)',
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$moved['file'],
			0,
			true
		);
		if ( is_wp_error( $aid ) ) {
			wp_delete_file( $moved['file'] );
			return new WP_Error( 'pwiz_photo', 'The photo could not be saved. Please leave it out or call us.', array( 'status' => 500 ) );
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php'; // wp_generate_attachment_metadata(), used on the next line.
		}
		wp_update_attachment_metadata( $aid, wp_generate_attachment_metadata( $aid, $moved['file'] ) );
		$secret = wp_generate_password( 32, false );
		update_post_meta( $aid, '_pwiz_photo_pending', time() );
		update_post_meta( $aid, '_pwiz_photo_key', wp_hash( $secret ) );
		return rest_ensure_response( array( 'ok' => true, 'id' => (int) $aid, 'key' => $secret ) );
	}

	/** True when a pending photo exists and the key the browser sent matches it. */
	public static function photo_valid( $photo_id, $key ) {
		$photo_id = absint( $photo_id );
		$key      = (string) $key;
		if ( ! $photo_id || '' === $key || 'attachment' !== get_post_type( $photo_id ) ) {
			return false;
		}
		$hash = (string) get_post_meta( $photo_id, '_pwiz_photo_key', true );
		return (bool) get_post_meta( $photo_id, '_pwiz_photo_pending', true ) && '' !== $hash && hash_equals( $hash, wp_hash( $key ) );
	}

	/** Attach a pending photo to a quote when the key matches. Returns the attachment ID, or 0. */
	public static function claim( $quote_id, $photo_id, $key ) {
		$photo_id = absint( $photo_id );
		if ( ! self::photo_valid( $photo_id, $key ) ) {
			return 0;
		}
		wp_update_post(
			array(
				'ID'          => $photo_id,
				'post_parent' => (int) $quote_id,
				'post_title'  => 'Quote photo #' . (int) $quote_id,
			)
		);
		delete_post_meta( $photo_id, '_pwiz_photo_pending' );
		delete_post_meta( $photo_id, '_pwiz_photo_key' );
		update_post_meta( $photo_id, '_pwiz_photo_for', (int) $quote_id );
		update_post_meta( $quote_id, self::PHOTO_META, $photo_id );
		return $photo_id;
	}

	/** Daily: delete photos that were uploaded but never sent with a request. */
	public static function purge() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- small daily job.
					array(
						'key'     => '_pwiz_photo_pending',
						'value'   => time() - DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $ids as $aid ) {
			wp_delete_attachment( $aid, true );
		}
	}

	/** When a quote is deleted for good (by the owner or a privacy erasure request), its photo goes too. */
	public static function delete_photo( $post_id ) {
		if ( 'pwiz_quote' !== get_post_type( $post_id ) ) {
			return;
		}
		$aid = (int) get_post_meta( $post_id, self::PHOTO_META, true );
		if ( $aid && (int) get_post_meta( $aid, '_pwiz_photo_for', true ) === (int) $post_id ) {
			wp_delete_attachment( $aid, true );
		}
	}

	/* ---------------- What the owner sees ---------------- */

	/** Rows of home details for a quote: label => value. */
	public static function rows( $id ) {
		$h    = PWiz_CPT::arr( get_post_meta( $id, self::META, true ) );
		$rows = array();
		if ( ! $h ) {
			return $rows;
		}
		foreach ( array( 'stories' => 'Stories', 'home_size' => 'Home size', 'siding' => 'Siding', 'driveway_size' => 'Driveway', 'patio_size' => 'Patio or deck' ) as $k => $l ) {
			$g = array( 'stories' => 'stories', 'home_size' => 'home', 'siding' => 'siding', 'driveway_size' => 'driveway', 'patio_size' => 'patio' )[ $k ];
			$v = self::label( $g, (string) ( $h[ $k ] ?? '' ) );
			if ( '' !== $v ) {
				$rows[ $l ] = $v;
			}
		}
		if ( '' !== (string) ( $h['note'] ?? '' ) ) {
			$rows['Customer note'] = (string) $h['note'];
		}
		return (array) apply_filters( 'pwiz_home_rows', $rows, $id );
	}

	/** The block for the owner alert: needs-review reasons, home details and the photo. */
	public static function email_block( $id, $measure_url = '' ) {
		$reasons = PWiz_CPT::arr( get_post_meta( $id, self::REVIEW_META, true ) );
		$rows    = self::rows( $id );
		$aid     = (int) get_post_meta( $id, self::PHOTO_META, true );
		$html    = '';
		if ( $reasons ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:12px 0"><tr><td style="border-left:4px solid #996800;background:#fcf9e8;padding:10px 14px;font-size:15px;line-height:1.5">'
				. '<strong>Needs review: confirm the size with a quick call.</strong> The customer was told their price is an estimate, confirmed after a quick call.<br>'
				. esc_html( implode( ' · ', $reasons ) ) . '</td></tr></table>';
			if ( '' !== $measure_url ) {
				$html .= '<p>' . PWiz_Mailer::button( $measure_url, 'Measure on the satellite image', PWiz_Style::accent_email() ) . '</p>';
			}
		}
		if ( $rows ) {
			$html .= '<p style="margin:12px 0 4px"><strong>About the home</strong></p><table role="presentation" cellpadding="0" cellspacing="0" style="font-size:15px;line-height:1.5">';
			foreach ( $rows as $l => $v ) {
				$html .= '<tr><td style="padding:2px 14px 2px 0;color:#50575e;vertical-align:top">' . esc_html( $l ) . '</td><td style="padding:2px 0">' . nl2br( esc_html( $v ) ) . '</td></tr>';
			}
			$html .= '</table>';
		}
		if ( $aid ) {
			$src  = (string) wp_get_attachment_image_url( $aid, 'medium' );
			$full = (string) wp_get_attachment_url( $aid );
			if ( '' !== $full ) {
				$html .= '<p style="margin:12px 0"><a href="' . esc_url( $full ) . '">' . ( '' !== $src ? '<img src="' . esc_url( $src ) . '" alt="Photo from the customer" width="280" style="display:block;max-width:280px;height:auto;border-radius:6px">' : 'Open the customer\'s photo' ) . '</a></p>';
			}
		}
		return $html;
	}

	/** The same details on the quote screen in wp-admin. */
	public static function admin_box( $id ) {
		$reasons = PWiz_CPT::arr( get_post_meta( $id, self::REVIEW_META, true ) );
		$rows    = self::rows( $id );
		$aid     = (int) get_post_meta( $id, self::PHOTO_META, true );
		if ( ! $reasons && ! $rows && ! $aid ) {
			return;
		}
		echo '<h4>About the home</h4>';
		if ( $reasons ) {
			echo '<p style="border-left:4px solid #996800;background:#fcf9e8;padding:8px 12px"><strong>Needs review:</strong> ' . esc_html( implode( ' · ', $reasons ) ) . '. The customer was told their price is an estimate, confirmed after a quick call.';
			$measure = (string) apply_filters( 'pwiz_review_measure_admin_url', '', $id );
			if ( '' !== $measure ) {
				echo ' <a href="' . esc_url( $measure ) . '">Measure on the satellite image</a>';
			}
			echo '</p>';
		}
		if ( $rows ) {
			echo '<table class="widefat striped" style="max-width:640px"><tbody>';
			foreach ( $rows as $l => $v ) {
				echo '<tr><th scope="row" style="width:160px">' . esc_html( $l ) . '</th><td>' . nl2br( esc_html( $v ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $aid ) {
			$src = (string) wp_get_attachment_image_url( $aid, 'medium' );
			echo '<p><a href="' . esc_url( (string) wp_get_attachment_url( $aid ) ) . '" target="_blank" rel="noopener noreferrer">' . ( '' !== $src ? '<img src="' . esc_url( $src ) . '" alt="Photo from the customer" style="max-width:300px;height:auto;border-radius:6px;display:block">' : 'Open the customer\'s photo' ) . '</a></p>';
		}
	}

	/* ---------------- Free: a note on the Dashboard (owner only, never visitors) ---------------- */

	/** Of the last 10 Residential requests, how many needed a call to confirm size. */
	public static function recent_size_calls() {
		$ids = get_posts(
			array(
				'post_type'      => 'pwiz_quote',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 10,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- 10 rows, admin screen only.
					array(
						'key'   => '_pwiz_ctype',
						'value' => 'residential',
					),
				),
			)
		);
		$n = 0;
		foreach ( $ids as $id ) {
			foreach ( PWiz_CPT::arr( get_post_meta( $id, self::REVIEW_META, true ) ) as $r ) {
				if ( self::size_reason( (string) $r ) ) {
					++$n;
					break;
				}
			}
		}
		return array( 'flagged' => $n, 'total' => count( $ids ) );
	}

	public static function nudge() {
		if ( ! class_exists( 'PWiz_Upsell' ) || ! PWiz_Upsell::is_free() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c = self::recent_size_calls();
		if ( $c['flagged'] < 1 || $c['total'] < 3 ) {
			return;
		}
		$lead = sprintf( '%d of your last %d quotes needed a call to confirm size.', $c['flagged'], $c['total'] );
		echo '<div class="pwiz-note pwiz-home-nudge"><p style="margin:0">' . esc_html( $lead . ' Premium measures driveways and patios from satellite and fills in home details for you.' )
			. ' <a href="' . esc_url( PWiz_Upsell::upgrade_url( 'home_nudge' ) ) . '" target="_blank" rel="noopener noreferrer">See Premium</a></p></div>';
	}
}
