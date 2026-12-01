<?php
defined( 'ABSPATH' ) || exit;

class PWiz_Form {

	public static function init() {
		add_shortcode( 'washprowizard', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Every public page (only when the owner turned it on): remember the ad click details (utm_ values and gclid) and where the visit
	 * started, for this browser tab only, and optionally count clicks on phone number links. See assets/capture.js. Nothing is sent to
	 * any third party unless the owner ticked "Send form and call events to my Google Analytics", and never for visitors who send
	 * Do Not Track or Global Privacy Control.
	 */
	public static function capture_script() {
		if ( is_admin() ) {
			return;
		}
		$capture = (int) PWiz_Settings::get( 'capture_on' ) && apply_filters( 'pwiz_capture_campaign', true );
		$calls   = (int) PWiz_Settings::get( 'call_on' ) && apply_filters( 'pwiz_count_calls', true );
		if ( ! $capture && ! $calls ) {
			return;
		}
		wp_enqueue_script( 'pwiz-capture', PWIZ_URL . 'assets/capture.js', array(), PWIZ_VERSION . '-' . PWIZ_BUILD, true );
		wp_localize_script(
			'pwiz-capture',
			'PWIZ_CAPTURE',
			array(
				'capture' => $capture ? '1' : '0',
				'calls'   => $calls ? '1' : '0',
				'ga'      => self::ga_on() ? '1' : '0',
				'events'  => esc_url_raw( rest_url( 'pwiz/v1/event' ) ),
			)
		);
	}

	/** Has the owner opted in to sending events to their own Google Analytics tag? Off by default. */
	public static function ga_on() {
		return (bool) (int) PWiz_Settings::get( 'ga_events_on' ) && (bool) apply_filters( 'pwiz_ga_events', true );
	}

	public static function routes() {
		// Which build is installed. Public and harmless (the same version is already in the page's script address).
		register_rest_route(
			'pwiz/v1',
			'/build',
			array(
				'methods'             => 'GET',
				'callback'            => function () {
					return rest_ensure_response( array( 'plugin' => 'WashProWizard', 'version' => PWIZ_VERSION, 'build' => PWIZ_BUILD, 'edition' => PWIZ_EDITION ) );
				},
				'permission_callback' => '__return_true',
			)
		);
		// Public form. Protected by honeypot, time trap and per-IP rate limits instead of a nonce,
		// because nonces break on fully cached pages.
		register_rest_route(
			'pwiz/v1',
			'/submit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'pwiz/v1',
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'event' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	private static function select( $name, $label, array $options ) {
		$h = '<div class="pwiz-field"><label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '"><option value="">Choose one</option>';
		foreach ( $options as $v => $l ) {
			$h .= '<option value="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</option>';
		}
		return $h . '</select></label></div>';
	}

	/**
	 * Which flow a page shows. Homes and businesses never share a form: each has its own page, its own steps and its own funnel
	 * on the Dashboard. A shop that takes only homes or only businesses has one flow. A shop that takes both uses
	 * [washprowizard] for homes and [washprowizard flow="commercial"] for businesses ([washprowizard flow="residential"] also works
	 * and is the same as the plain shortcode). There is no "home or business?" question.
	 *
	 * @return string 'residential' or 'commercial'.
	 */
	public static function resolve_flow( $mode, $requested ) {
		if ( 'commercial' === $mode ) {
			return 'commercial';
		}
		if ( 'off' === $mode ) {
			return 'residential';
		}
		return 'commercial' === $requested ? 'commercial' : 'residential';
	}

	/**
	 * Is this request from a home or a business, and does it get the bid path (no price, a call back)?
	 * A shop that takes only businesses treats everyone as a business; one that takes only homes, as a home.
	 * Otherwise the page the visitor is on decides (its hidden customer type).
	 *
	 * @return array ctype ('residential' or 'commercial') and bid (bool).
	 */
	public static function classify( $mode, $posted ) {
		$ctype = 'commercial' === $mode ? 'commercial' : ( ( 'off' !== $mode && 'commercial' === $posted ) ? 'commercial' : 'residential' );
		return array(
			'ctype' => $ctype,
			'bid'   => 'commercial' === $ctype && in_array( $mode, array( 'callback', 'commercial' ), true ),
		);
	}

	public static function shortcode( $atts = array() ) {
		$atts = shortcode_atts( array( 'flow' => '' ), (array) $atts, 'washprowizard' );
		if ( ! PWiz_Settings::ready() ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p><strong>WashProWizard is not set up yet.</strong> Still needed: ' . esc_html( implode( ', ', PWiz_Settings::missing() ) ) . '. <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-setup' ) ) . '">Finish setup</a>. Visitors do not see this form until setup is complete.</p>';
			}
			return '';
		}

		wp_enqueue_style( 'washprowizard', PWIZ_URL . 'assets/form.css', array(), PWIZ_VERSION . '-' . PWIZ_BUILD );
		wp_enqueue_script( 'washprowizard', PWIZ_URL . 'assets/form.js', array(), PWIZ_VERSION . '-' . PWIZ_BUILD, true );
		wp_localize_script(
			'washprowizard',
			'PWIZ_CFG',
			array(
				'rest'   => esc_url_raw( rest_url( 'pwiz/v1/submit' ) ),
				'suggest' => PWiz_Suggest::config(),
				'events' => esc_url_raw( rest_url( 'pwiz/v1/event' ) ),
				'ga'     => self::ga_on() ? '1' : '0', // Opt-in (Settings > Google Analytics 4). Off by default.
				'photo'  => esc_url_raw( rest_url( 'pwiz/v1/photo' ) ),
				'home'   => (string) apply_filters( 'pwiz_home_lookup_url', '' ), // Premium: property-record prefill. Empty in Free.
				'text'   => array(
					'submit'           => PWiz_Style::t( 'submit' ),
					'submit_biz'       => PWiz_Style::t( 'submit_biz' ),
					'contact_title'    => PWiz_Style::t( 'contact_title' ),
					'contact_title_biz' => PWiz_Style::t( 'contact_title_biz' ),
					'result_title'     => PWiz_Style::t( 'result_title' ),
					'result_title_biz' => PWiz_Style::t( 'result_title_biz' ),
					'result_title_typical' => PWiz_Style::t( 'result_title_typical' ),
					'result_lead_typical' => PWiz_Style::t( 'result_lead_typical' ),
					'form_title'       => PWiz_Style::t( 'form_title' ),
					'form_title_biz'   => PWiz_Style::t( 'form_title_biz' ),
					'review_label'     => PWiz_Style::t( 'review_label' ),
				),
			)
		);
		$extra_css = PWiz_Style::css();
		if ( '' !== $extra_css ) {
			wp_add_inline_style( 'washprowizard', $extra_css );
		}

		$s        = PWiz_Settings::get();
		$mode     = $s['customer_type_mode'];
		$flow     = self::resolve_flow( $mode, sanitize_key( (string) $atts['flow'] ) ); // 'residential' or 'commercial'.
		$addons   = PWiz_Settings::addons();
		$included = array();
		$has_paid = false;
		foreach ( $addons as $a ) {
			if ( $a['included'] ) {
				$included[] = $a['label'];
			} else {
				$has_paid = true;
			}
		}
		$offered      = PWiz_Pricing::offered();
		// 0.5.3: sizes, stories and siding moved to their own step ("Tell Us About Your Home"), printed by PWiz_Home.

		ob_start();
		?>
		<form class="pwiz-form <?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', (array) apply_filters( 'pwiz_form_classes', array() ) ) ) ); ?>" data-commercial-mode="<?php echo esc_attr( $mode ); ?>" data-flow="<?php echo esc_attr( $flow ); ?>" style="<?php echo esc_attr( PWiz_Style::style_attr() ); ?>" novalidate>
			<?php if ( '' !== $flow && 'off' !== $mode ) : ?>
				<input type="hidden" name="customer_type" value="<?php echo esc_attr( $flow ); ?>">
			<?php endif; ?>
			<div class="pwiz-progress">
				<div class="pwiz-head"><p class="pwiz-formtitle" role="heading" aria-level="2"><?php echo esc_html( PWiz_Style::t( 'commercial' === $flow ? 'form_title_biz' : 'form_title' ) ); ?></p><p class="pwiz-progress-label" aria-live="polite"></p></div>
				<div class="pwiz-bar"><span class="pwiz-bar-fill"></span></div>
			</div>

			<section class="pwiz-step" data-step="address">
				<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'address_title' ) ); ?></h3>
				<p class="pwiz-sub"><?php echo esc_html( PWiz_Style::t( 'address_sub' ) ); ?></p>
				<div class="pwiz-field"><label><?php echo esc_html( PWiz_Style::t( 'address_label' ) ); ?><input type="text" name="address" autocomplete="street-address" enterkeyhint="next" placeholder="<?php echo esc_attr( PWiz_Style::t( 'address_ph' ) ); ?>"></label></div>
				<p class="pwiz-msg" role="alert"></p>
				<div class="pwiz-nav"><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
				<?php echo PWiz_Reviews::badge(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside the badge. ?>
			</section>

			<?php if ( 'commercial' === $flow ) : // Only a business page has the business steps. ?>
				<section class="pwiz-step" data-step="c_who" hidden>
					<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'c_who_title' ) ); ?></h3>
					<div class="pwiz-field"><label>Company or property name<input type="text" name="company" autocomplete="organization"></label></div>
					<?php echo self::select( 'role', 'Your role', PWiz_Commercial::roles() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in select(). ?>
					<p class="pwiz-msg" role="alert"></p>
					<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
				</section>

				<section class="pwiz-step" data-step="c_prop" hidden>
					<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'c_prop_title' ) ); ?></h3>
					<?php
					echo self::select( 'property_type', 'Property type', PWiz_Commercial::property_types() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in select().
					echo self::select( 'property_count', 'How many properties?', PWiz_Commercial::property_counts() ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
					<p class="pwiz-msg" role="alert"></p>
					<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
				</section>

				<section class="pwiz-step" data-step="c_scope" hidden>
					<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'c_scope_title' ) ); ?></h3>
					<?php foreach ( PWiz_Commercial::services() as $i => $label ) : ?>
						<label class="pwiz-card"><input type="checkbox" name="c_services[]" value="<?php echo (int) $i; ?>"><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
					<fieldset>
						<legend>How often?</legend>
						<?php foreach ( PWiz_Commercial::frequencies() as $v => $l ) : ?>
							<label class="pwiz-card"><input type="radio" name="frequency" value="<?php echo esc_attr( $v ); ?>"><span><?php echo esc_html( $l ); ?></span></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="pwiz-msg" role="alert"></p>
					<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
				</section>

				<section class="pwiz-step" data-step="c_need" hidden>
					<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'c_need_title' ) ); ?></h3>
					<div class="pwiz-field"><label>Which areas are hardest to keep clean, and how often do you hear complaints about them?<textarea name="pain" rows="4" maxlength="1000"></textarea></label></div>
					<?php echo self::select( 'timeline', 'When do you want to start?', PWiz_Commercial::timelines() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<label class="pwiz-check"><input type="checkbox" name="coi" value="1"> We need proof of insurance or vendor paperwork</label>
					<label class="pwiz-check"><input type="checkbox" name="docs" value="1"> We want before-and-after photos as proof of completed work</label>
					<p class="pwiz-msg" role="alert"></p>
					<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
				</section>
			<?php endif; ?>

			<?php if ( 'residential' === $flow ) : // Only a homes page has the home details step. ?>
			<section class="pwiz-step" data-step="details" hidden>
				<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'details_title' ) ); ?></h3>
				<?php
				/**
				 * Lets an add-on show property details it has already found (for example, size and stories)
				 * for the customer to confirm, before they choose services.
				 */
				do_action( 'pwiz_details_before' );
				?>
				<?php foreach ( $offered as $key => $label ) : ?>
					<label class="pwiz-card"><input type="checkbox" name="services[]" value="<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>

				<div class="pwiz-priced">
					<?php if ( $has_paid ) : ?>
						<fieldset>
							<legend>Extras</legend>
							<?php foreach ( $addons as $i => $a ) : ?>
								<?php if ( ! $a['included'] ) : ?>
									<label class="pwiz-check"><input type="checkbox" name="addons[]" value="<?php echo (int) $i; ?>"> <?php echo esc_html( $a['label'] . ' (+' . PWiz_Pricing::money( $a['price'] ) . ')' ); ?></label>
								<?php endif; ?>
							<?php endforeach; ?>
						</fieldset>
					<?php endif; ?>

					<?php if ( $included ) : ?>
						<p class="pwiz-included"><?php echo esc_html( 'Included: ' . implode( ', ', $included ) . '.' ); ?></p>
					<?php endif; ?>

					<?php if ( $s['ask_shape'] ) : ?>
						<label class="pwiz-check"><input type="checkbox" name="unusual_shape" value="1"> The property has an unusual shape or layout</label>
					<?php endif; ?>
				</div>
				<p class="pwiz-msg" role="alert"></p>
				<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="button" class="pwiz-next"><?php echo esc_html( PWiz_Style::t( 'next' ) ); ?></button></div>
			</section>

			<?php echo PWiz_Home::step_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>

			<?php endif; // End of the residential steps. ?>

			<section class="pwiz-step" data-step="contact" hidden>
				<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'contact_title' ) ); ?></h3>
				<div class="pwiz-field"><label>Your name<input type="text" name="name" autocomplete="name" enterkeyhint="next"></label></div>
				<div class="pwiz-field"><label>Email<input type="email" name="email" autocomplete="email" enterkeyhint="next" autocapitalize="off"></label></div>
				<div class="pwiz-field"><label>Mobile phone<span class="pwiz-opt" hidden> (optional)</span><input type="tel" name="phone" autocomplete="tel" inputmode="tel" enterkeyhint="done"></label></div>
				<?php if ( $s['ask_contact_pref'] ) : ?>
					<div class="pwiz-field">
						<label>Best way to reach you
							<select name="contact_pref">
								<option value="call">Call</option>
								<option value="text">Text</option>
								<option value="email">Email</option>
							</select>
						</label>
					</div>
				<?php endif; ?>
				<label class="pwiz-check"><input type="checkbox" name="consent" value="1"> <?php echo esc_html( PWiz_Style::t( 'consent' ) ); ?></label>

				<div class="pwiz-hp" aria-hidden="true"><label>Website<input type="text" name="pwiz_website" tabindex="-1" autocomplete="off"></label></div>
				<input type="hidden" name="pwiz_ts" value="<?php echo esc_attr( time() ); ?>">

				<p class="pwiz-msg" role="alert"></p>
				<div class="pwiz-nav"><button type="button" class="pwiz-back"><?php echo esc_html( PWiz_Style::t( 'back' ) ); ?></button><button type="submit" class="pwiz-submit"><?php echo esc_html( PWiz_Style::t( 'submit' ) ); ?></button></div>
			</section>

			<section class="pwiz-step" data-step="result" hidden>
				<h3 class="pwiz-title" tabindex="-1"><?php echo esc_html( PWiz_Style::t( 'result_title' ) ); ?></h3>
				<div class="pwiz-result" role="status" aria-live="polite"></div>
				<div class="pwiz-nav"><a class="pwiz-sitelink" href="<?php echo esc_url( (string) apply_filters( 'pwiz_home_url', home_url( '/' ) ) ); ?>"><?php echo esc_html( PWiz_Style::t( 'home' ) ); ?></a><button type="button" class="pwiz-again"><?php echo esc_html( PWiz_Style::t( 'again' ) ); ?></button></div>
			</section>
		</form>
		<?php
		return ob_get_clean();
	}

	/** Visitor IP, used only for rate limiting and the consent record. Behind a proxy or CDN, return the real IP with the pwiz_client_ip filter. */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'pwiz_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** Anonymous funnel step counter (see PWiz_Events). Never returns an error the visitor could see. */
	public static function event( WP_REST_Request $req ) {
		$p   = (array) $req->get_json_params();
		$key = 'pwiz_ev_' . md5( self::client_ip() );
		$n   = (int) get_transient( $key );
		if ( $n >= 300 ) {
			return rest_ensure_response( array( 'ok' => false ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		PWiz_Events::record( sanitize_text_field( (string) ( $p['sid'] ?? '' ) ), sanitize_key( (string) ( $p['step'] ?? '' ) ), sanitize_key( (string) ( $p['ctype'] ?? '' ) ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function submit( WP_REST_Request $req ) {
		$p  = (array) $req->get_json_params();
		$ok = function ( $extra = array() ) {
			return rest_ensure_response( array_merge( array( 'ok' => true ), $extra ) );
		};

		// Honeypot and time trap: pretend success so bots learn nothing.
		if ( ! empty( $p['pwiz_website'] ) || ( time() - (int) ( $p['pwiz_ts'] ?? 0 ) ) < 3 ) {
			return $ok( array( 'low' => 0, 'high' => 0, 'message' => '' ) );
		}
		if ( ! PWiz_Settings::ready() ) {
			return new WP_Error( 'pwiz_not_ready', 'This form is not available right now. Please call us.', array( 'status' => 503 ) );
		}

		// Rate limit: 5 submissions per IP per hour.
		$rl_key = 'pwiz_rl_' . md5( self::client_ip() );
		$count  = (int) get_transient( $rl_key );
		if ( $count >= 5 ) {
			return new WP_Error( 'pwiz_rate', 'Too many requests. Please call us instead.', array( 'status' => 429 ) );
		}
		set_transient( $rl_key, $count + 1, HOUR_IN_SECONDS );

		$s       = PWiz_Settings::get();
		$name    = sanitize_text_field( $p['name'] ?? '' );
		$email   = sanitize_email( $p['email'] ?? '' );
		$phone   = sanitize_text_field( $p['phone'] ?? '' );
		$address = sanitize_text_field( $p['address'] ?? '' );

		// A phone number is needed unless the customer chose Email as the way to reach them. A number that is given must be complete.
		$p_digits = strlen( preg_replace( '/\D/', '', $phone ) );
		$by_email = ! empty( $s['ask_contact_pref'] ) && 'email' === sanitize_key( $p['contact_pref'] ?? '' );
		$phone_ok = $by_email ? ( 0 === $p_digits || $p_digits >= 10 ) : $p_digits >= 10;
		if ( ! $name || ! is_email( $email ) || ! $phone_ok || ! $address ) {
			return new WP_Error( 'pwiz_invalid', 'Please complete your name, email, phone and address.', array( 'status' => 400 ) );
		}
		if ( empty( $p['consent'] ) ) {
			return new WP_Error( 'pwiz_consent', 'Please agree to be contacted so we can send your quote.', array( 'status' => 400 ) );
		}

		// The shop's rules, all set in Settings.
		$mode       = $s['customer_type_mode'];
		$kind       = self::classify( $mode, sanitize_key( $p['customer_type'] ?? '' ) );
		$ctype      = $kind['ctype'];
		$commercial = $kind['bid'];
		$pref       = '';
		if ( $s['ask_contact_pref'] ) {
			$pref = sanitize_key( $p['contact_pref'] ?? '' );
			$pref = in_array( $pref, array( 'call', 'text', 'email' ), true ) ? $pref : '';
		}

		$com   = null;
		$shape = false;
		if ( $commercial ) {
			$com = PWiz_Commercial::sanitize( $p );
			if ( is_wp_error( $com ) ) {
				return $com;
			}
			$sizing   = false;
			$inputs   = array( 'commercial' => $com );
			$calc     = array( 'items' => PWiz_Commercial::items( $com['services'] ), 'low' => 0, 'high' => 0, 'mid' => 0 );
			$unpriced = true;
		} else {
			$services = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $p['services'] ?? array() ) ), array_keys( PWiz_Pricing::offered() ) ) );
			if ( ! $services ) {
				return new WP_Error( 'pwiz_empty', 'Choose at least one service.', array( 'status' => 400 ) );
			}
			$shape    = $s['ask_shape'] && ! empty( $p['unusual_shape'] );
			$unpriced = $shape;
			// 0.5.3: "Tell Us About Your Home". Customers tap cards (stories, siding, driveway and patio size); they never measure.
			$home = PWiz_Home::sanitize( $p );
			$miss = PWiz_Home::missing( $home, $services );
			if ( '' !== $miss ) {
				return new WP_Error( 'pwiz_empty', $miss, array( 'status' => 400 ) );
			}
			$photo_id  = absint( $p['photo_id'] ?? 0 );
			$photo_key = sanitize_text_field( (string) ( $p['photo_key'] ?? '' ) );
			$photo_ok  = $photo_id && PWiz_Home::photo_valid( $photo_id, $photo_key );
			$reasons   = PWiz_Home::review_reasons( $home, $services, $photo_ok );
			$review    = (bool) $reasons;
			// A pick counts only when the shop has priced that size; "not sure" leaves it blank for the owner.
			$drive  = in_array( $home['driveway_size'], PWiz_Pricing::priced_sizes( 'driveway' ), true ) ? $home['driveway_size'] : '';
			$patio  = in_array( $home['patio_size'], PWiz_Pricing::priced_sizes( 'patio' ), true ) ? $home['patio_size'] : '';
			$hsize  = isset( PWiz_Pricing::sizes( 'home' )[ $home['home_size'] ] ) ? $home['home_size'] : ''; // 0.5.4: approximate square footage.
			$inputs = array(
				'services'      => $services,
				'home_size'     => $hsize, // 0.5.4: the customer's approximate square footage ("not sure" stays blank).
				'stories'       => $home['stories'],
				'siding'        => $home['siding'],
				'patio_size'    => $patio,
				'driveway_size' => $drive,
				'addons'        => array_map( 'absint', (array) ( $p['addons'] ?? array() ) ),
			);
			$ask_sizes = (bool) $s['ask_sizes'];
			$has       = function ( $k ) use ( $services ) {
				return in_array( $k, $services, true );
			};
			// Unless customers pick sizes themselves, the owner sizes the property from the satellite map. The customer sees a typical range.
			// "Not sure" answers, the largest sizes and photos are always sized (and confirmed) by the owner.
			$sizing   = ! $ask_sizes || $shape || $review
				|| ( $has( 'house' ) && ! in_array( $hsize, PWiz_Pricing::priced_sizes( 'house' ), true ) )
				|| ( $has( 'roof' ) && ! in_array( $hsize, PWiz_Pricing::priced_sizes( 'roof' ), true ) )
				|| ( $has( 'driveway' ) && '' === $drive ) || ( $has( 'patio' ) && '' === $patio )
				|| (bool) array_filter( $services, array( 'PWiz_Pricing', 'uses_sqft' ) ); // A service priced by area is always sized by the owner.
			$unpriced = $sizing;
			$calc     = $unpriced ? PWiz_Pricing::unpriced( $inputs ) : PWiz_Pricing::calculate( $inputs );
			if ( $unpriced && ! $shape ) {
				$typ          = PWiz_Pricing::typical( $services );
				$calc['low']  = $typ['low'];
				$calc['high'] = $typ['high'];
				$per          = PWiz_Pricing::typical_items( $services );
				foreach ( $calc['items'] as $i => $it ) {
					if ( isset( $per[ $it['key'] ] ) ) {
						$calc['items'][ $i ]['low']    = $per[ $it['key'] ]['low'];
						$calc['items'][ $i ]['high']   = $per[ $it['key'] ]['high'];
						$calc['items'][ $i ]['detail'] = 'Typical range, to be sized';
					}
				}
			}
			if ( ! $calc['items'] ) {
				return new WP_Error( 'pwiz_empty', 'Choose at least one service.', array( 'status' => 400 ) );
			}
		}

		$attr = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'ga_client_id', 'landing_url', 'referrer' ) as $k ) {
			$attr[ $k ] = isset( $p[ $k ] ) ? mb_substr( sanitize_text_field( $p[ $k ] ), 0, 500 ) : '';
		}
		$attr['ga_session_id'] = PWiz_GA4::parse_session_id( sanitize_text_field( $p['ga_session_cookie'] ?? '' ) );

		$meta = array(
			'_pwiz_name'        => $name,
			'_pwiz_email'       => $email,
			'_pwiz_phone'       => $phone,
			'_pwiz_address'     => $address,
			'_pwiz_inputs'      => $inputs,
			'_pwiz_items'       => $calc['items'],
			'_pwiz_low'         => $calc['low'],
			'_pwiz_high'        => $calc['high'],
			'_pwiz_final'       => $calc['mid'],
			'_pwiz_status'      => 'pending_review',
			'_pwiz_ctype'       => $ctype,
			'_pwiz_unpriced'    => $unpriced ? 1 : 0,
			'_pwiz_shape'       => $shape ? 1 : 0,
			'_pwiz_sizing'      => ! empty( $sizing ) ? 1 : 0,
			'_pwiz_contact_pref' => $pref,
			'_pwiz_attribution' => $attr,
			'_pwiz_consent'     => array( 'text' => PWiz_Style::t( 'consent' ), 'time' => time(), 'ip' => self::client_ip() ),
		);
		if ( $com ) {
			$meta['_pwiz_commercial'] = $com;
		}
		if ( ! $commercial && isset( $home ) ) {
			$meta[ PWiz_Home::META ]        = $home;
			$meta[ PWiz_Home::REVIEW_META ] = $reasons;
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'pwiz_quote',
					'post_status' => 'publish',
					'post_title'  => ( $com ? $com['company'] . ' - ' : $name . ' - ' ) . $address,
					'meta_input'  => $meta,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'pwiz_save', 'Something went wrong. Please call us.', array( 'status' => 500 ) );
		}

		if ( ! empty( $photo_ok ) ) {
			PWiz_Home::claim( $id, $photo_id, $photo_key ); // The customer's photo joins the quote (media library, attached to it).
		}
		do_action( 'pwiz_before_owner_alert', $id ); // Add-ons can enrich the quote before the owner is emailed.
		$shown = ! $commercial && ! $shape && (float) $calc['high'] > 0 ? PWiz_Pricing::money( $calc['low'] ) . ' to ' . PWiz_Pricing::money( $calc['high'] ) : '';
		if ( ! empty( $review ) ) {
			PWiz_CPT::log( $id, 'needs review (' . implode( '; ', $reasons ) . '): customer told the price is confirmed after a quick call' );
		}
		if ( $commercial ) {
			$line = 'commercial request (' . PWiz_Commercial::band_label( $com['band'] ) . ' lead)';
		} elseif ( '' !== $shown && $unpriced ) {
			$line = 'quote requested: price range shown to the customer (' . $shown . '), to be sized from the satellite map';
		} elseif ( '' !== $shown ) {
			$line = 'quote requested: estimate shown to the customer (' . $shown . ')';
		} else {
			$line = 'call-back request (no price shown)';
		}
		PWiz_CPT::log( $id, $line );
		PWiz_Mailer::send_owner( $id );
		PWiz_Mailer::send_ack( $id ); // The customer hears back at once, even though the owner has not priced it yet.

		$hours = (float) $s['reminder_hours'];
		if ( $hours > 0 ) {
			wp_schedule_single_event( time() + (int) ( $hours * HOUR_IN_SECONDS ), 'pwiz_reminder', array( $id ) );
		}

		do_action( 'pwiz_quote_created', $id );

		// An add-on may have priced the quote automatically, so read the result back.
		$unpriced = (bool) get_post_meta( $id, '_pwiz_unpriced', true );
		$low      = (float) get_post_meta( $id, '_pwiz_low', true );
		$high     = (float) get_post_meta( $id, '_pwiz_high', true );
		$typical  = false;

		$when = PWiz_Mailer::hours_phrase( $s['response_hours'] ); // For example: within 2 hours.
		if ( $unpriced && ! $commercial && ! $shape && $high > 0 ) {
			$typical = true;
			$note    = sprintf( '%s will confirm your exact price %s.', $s['business_name'], $when );
			$message = str_replace( array( '{low}', '{high}' ), array( PWiz_Pricing::money( $low ), PWiz_Pricing::money( $high ) ), PWiz_Style::t( abs( $high - $low ) < 0.005 ? 'sizing_message_one' : 'sizing_message' ) ) . ' ' . $note;
		} elseif ( $unpriced ) {
			$note    = sprintf( '%s will reach out %s.', $s['business_name'], $when );
			$message = ( $commercial ? $s['commercial_message'] : $s['unusual_message'] ) . ' ' . $note;
		} else {
			$note    = sprintf( '%s will confirm your final quote %s.', $s['business_name'], $when );
			$message = sprintf( 'Your estimate is %s to %s. %s', PWiz_Pricing::money( $low ), PWiz_Pricing::money( $high ), $note );
		}

		$review = ! $commercial && ! empty( $review );
		$tel    = preg_replace( '/[^0-9+]/', '', (string) $s['owner_phone'] );
		if ( $review ) {
			$note    = sprintf( '%s will confirm your price with a quick call before anything\'s booked.', $s['business_name'] );
			if ( $typical ) {
				$message = str_replace( array( '{low}', '{high}' ), array( PWiz_Pricing::money( $low ), PWiz_Pricing::money( $high ) ), PWiz_Style::t( abs( $high - $low ) < 0.005 ? 'sizing_message_one' : 'sizing_message' ) ) . ' ' . $note;
			} elseif ( ! $unpriced ) {
				$message = sprintf( 'Your estimate is %s to %s. %s', PWiz_Pricing::money( $low ), PWiz_Pricing::money( $high ), $note );
			} else {
				$message = $note;
			}
		}

		return $ok(
			array(
				'review'  => $review,
				'call'    => $review && '' !== $tel ? array( 'tel' => $tel, 'label' => 'Call ' . $s['business_name'] . ( '' !== trim( (string) $s['owner_phone'] ) ? ' at ' . trim( (string) $s['owner_phone'] ) : '' ) ) : null,
				'low'     => $unpriced && ! $typical ? 0 : $low,
				'high'    => $unpriced && ! $typical ? 0 : $high,
				'typical' => $typical,
				'ctype'   => $ctype,
				'note'    => $note,
				'message' => $message,
			)
		);
	}
}
