<?php
defined( 'ABSPATH' ) || exit;

class PWiz_Settings {

	const OPTION = 'pwiz_settings';

	/**
	 * key => [label, type, default, help, options]
	 * Types: heading, text, email, number, password, textarea, checkbox, select.
	 * Everything about how a shop prices and routes quotes lives here, so each business sets its own rules.
	 */
	public static function fields() {
		$fields = array(
			'h_business'         => array( 'Company', 'heading' ),
			'business_name'      => array( 'Company name', 'text', get_bloginfo( 'name' ), '' ),
			'owner_email'        => array( 'Owner email (quote alerts)', 'email', get_option( 'admin_email' ), '' ),
			'owner_phone'        => array( 'Company phone', 'text', '', 'Shown on customer quote pages.' ),
			'email_logo_id'      => array( 'Logo for emails', 'media', '', 'Optional. Choose or upload your logo (about 200 px wide). Without one, emails show your company name in a colored header.' ),
			'response_hours'     => array( 'Promised response time (hours)', 'number', 2, 'Shown to customers after they submit.' ),
			'reminder_hours'     => array( 'Owner reminder after (hours)', 'number', 2, 'Nudge email if a quote is still waiting. 0 turns it off.' ),
			'token_ttl_days'     => array( 'Owner link expiry (days)', 'number', 7, '' ),

			'h_pricing'          => array( 'Pricing rules', 'heading' ),
			'range_pct'          => array( 'Estimate range (+/- %)', 'number', 10, 'Customers first see a range, not a single price.' ),
			'min_job'            => array( 'Minimum job ($)', 'number', '', 'Required. No estimate or quote is lower than this.' ),
			'h_sizes'            => array( 'Prices by size (customers never enter measurements)', 'heading' ),
			'n_sizes'            => array( 'Customers never measure anything or guess a square footage. They give an address and choose services. You set one price for each size, and when a request comes in you open the satellite map and tap the size for each service. Price all four sizes of a service, or leave all four blank if you do not offer it. Premium can pick the size for you from the satellite image.', 'note' ),
			'ask_sizes'          => array( 'Let customers pick a size themselves', 'checkbox', 0, 'Optional and off by default. House, roof, driveway and patio requests are priced from the size cards the customer taps (for example, "1,500–2,300 sq ft" or "3–4 cars") and they see an estimate right away. "Not sure" answers, the largest sizes and requests with a photo still wait for you to size them. A customer is guessing, and you only see the satellite map when you review the quote.' ),
			'house_small' => array( 'House wash: small (under 1,500 sq ft)', 'number', '', 'Flat price. The customer picks an approximate size; you confirm it when you look at the property.' ),
			'house_medium' => array( 'House wash: medium (1,500 to 2,300 sq ft)', 'number', '', '' ),
			'house_large' => array( 'House wash: large (2,300 to 3,200 sq ft)', 'number', '', '' ),
			'house_xl' => array( 'House wash: extra large (over 3,200 sq ft)', 'number', '', '' ),
			'roof_small' => array( 'Roof wash: small (under 1,500 sq ft home)', 'number', '', 'Flat price. Uses the same home size answer as the house wash.' ),
			'roof_medium' => array( 'Roof wash: medium (1,500 to 2,300 sq ft home)', 'number', '', '' ),
			'roof_large' => array( 'Roof wash: large (2,300 to 3,200 sq ft home)', 'number', '', '' ),
			'roof_xl' => array( 'Roof wash: extra large (over 3,200 sq ft home)', 'number', '', '' ),
			'patio_small' => array( 'Patio: small (fits a table and chairs)', 'number', '', 'Flat price. Leave all four blank if decks and patios are included in your other prices. List them under What is included instead.' ),
			'patio_medium' => array( 'Patio: medium (fits a table, chairs and a grill)', 'number', '', '' ),
			'patio_large' => array( 'Patio: large (fits two or more seating areas)', 'number', '', '' ),
			'patio_xl' => array( 'Patio: extra large (a big backyard patio or a very large deck)', 'number', '', '' ),
			'stories_pct'        => array( 'House wash: extra for 2 or more stories (%)', 'number', '', 'Optional. The form always asks how many stories the home has (1, 2 or 3+). When set, this percentage is added to the house wash for 2 or more.' ),
			'driveway_small'     => array( 'Driveway: 1–2 cars', 'number', '', 'Flat price. Leave all four blank if you do not offer driveways.' ),
			'driveway_medium'    => array( 'Driveway: 3–4 cars', 'number', '', '' ),
			'driveway_large'     => array( 'Driveway: 5–6 cars', 'number', '', '' ),
			'driveway_xl'        => array( 'Driveway: 7+ cars or long', 'number', '', '' ),
			'addons'             => array( 'Add-ons and inclusions', 'textarea', '', 'One per line as: Name | price. A price above 0 is an optional extra the customer can tick. A price of 0 (or no price) is listed as included at no charge.' ),

			'h_suggest'          => array( 'Address suggestions', 'heading' ),
			'suggest_on'         => array( 'Suggest addresses as visitors type (off until you turn it on)', 'checkbox', 0, 'Off by default. When you turn it on, matching addresses appear under the address box while a visitor types, so the form is quicker and addresses are cleaner. To do that, the letters typed (and nothing else about the visitor) are sent from this site to an outside service: OpenStreetMap\'s Photon search service (photon.komoot.io, run by komoot GmbH). Turning it on means you agree to that. The form works the same with this off.' ),

			'h_ack'              => array( 'Instant reply to the customer', 'heading' ),
			'ack_on'             => array( 'Email the customer as soon as they ask', 'checkbox', 1, 'The moment a request comes in, the customer gets a short email saying you have it, what they asked for, and when to expect your answer. Their replies come to your email address. The time comes from "Promised response time" above.' ),

			'h_source'           => array( 'Where visitors came from', 'heading' ),
			'capture_on'         => array( 'Remember ad click details across pages', 'checkbox', 1, 'When someone arrives from an ad or a tagged link (the utm_ and gclid parts of the address), a few lines of script on each page keep those details for that one visit, in the visitor\'s browser tab only (no cookie), so they are saved with the quote request even if the visitor looks at other pages before using the form. Turn this off if you would rather not store anything on visitors\' devices outside the form page.' ),

			'call_on'            => array( 'Count clicks on phone number links', 'checkbox', 0, 'Off by default. When ticked, one click on a phone number link anywhere on your site counts one call click on your Dashboard. The count is kept on your own site; it records the page and the campaign source, never the number or anything about the person. Visitors whose browser sends Do Not Track or Global Privacy Control are not counted.' ),

			'h_reviews'          => array( 'Reviews badge', 'heading' ),
			'reviews_on'         => array( 'Show a reviews badge on the first step', 'checkbox', 0, 'Shows your current star rating and review count from Trustpilot under the Continue button. Nothing is typed by hand: the numbers come from Trustpilot and stay up to date. If they cannot load, the badge does not show.' ),
			'reviews_trustbox'   => array( 'Trustpilot TrustBox code', 'trustbox', '', 'In Trustpilot Business, open Integrations, then TrustBox library, choose a widget that shows your stars and review count (Micro Combo works well), copy its code and paste it here. Only the widget settings are kept; anything else in the pasted code is removed. When the badge shows, the visitor\'s browser loads the widget from Trustpilot (widget.trustpilot.com).' ),

			'h_routing'          => array( 'Who gets a price', 'heading' ),
			'customer_type_mode' => array(
				'Who you serve',
				'select',
				'off',
				'Residential and Commercial never share a form. Each has its own page, its own questions and its own funnel: [washprowizard] for Residential and [washprowizard flow="commercial"] for Commercial. Commercial properties often need a conversation before a price.',
				array(
					'off'        => 'Residential only',
					'callback'   => 'Residential and Commercial. Commercial requests get a call back, no price shown',
					'commercial' => 'Commercial only. Everyone gets the Commercial questions, no price shown',
				),
			),
			'commercial_services' => array( 'Commercial services list', 'textarea', PWiz_Commercial::default_services(), 'One per line. Commercial customers choose from these when they ask for a bid. Used when your shop takes Commercial requests (a call back, or Commercial only).' ),
			'avg_commercial_value' => array( 'Typical annual value of a commercial account ($)', 'number', '', 'Optional. The Dashboard uses it to size your open commercial pipeline.' ),
			'commercial_message' => array( 'Message for commercial requests', 'text', 'Thanks. We will review your request and call you to set up a walkthrough.', '' ),
			'ask_shape'          => array( 'Ask about unusual property shapes', 'checkbox', 0, 'Those requests skip the automatic price and are flagged for your review on the satellite map.' ),
			'unusual_message'    => array( 'Message for unusual-shape requests', 'text', 'Thanks. Because of the property layout, we will review it and send your price.', '' ),
			'ask_contact_pref'   => array( 'Ask how the customer prefers to be reached', 'checkbox', 0, 'Call, text or email. Shown in your alert.' ),

			'h_look'             => array( 'Look and wording', 'heading' ),
			'ui_accent'          => array( 'Accent color', 'color', '#1F5BD6', 'Buttons, progress bar and selected options on your form, quote pages and emails. Text on buttons turns light or dark automatically so it stays readable.' ),
			'ui_radius'          => array(
				'Corner style',
				'select',
				'soft',
				'',
				array(
					'square' => 'Square',
					'soft'   => 'Soft',
					'round'  => 'Rounded',
				),
			),
			'ui_title'           => array( 'Form headline', 'text', 'Where is the property?', 'The first question customers see.' ),
			'ui_subtitle'        => array( 'Line under the headline', 'text', 'Get your free estimate in a few steps.', '' ),
			'ui_submit_text'     => array( 'Final button text', 'text', 'Get my estimate', '' ),

			'h_ga4'              => array( 'Google Analytics 4', 'heading' ),
			'ga_events_on'       => array( 'Send form and call events to my Google Analytics', 'checkbox', 0, 'Off by default. When ticked, the quote form (and phone number clicks, if counted above) add events to the Google Analytics or Tag Manager tag that is already on your site. The plugin never loads Google scripts itself, never sends anything from your admin screens, and never sends events for visitors whose browser sends Do Not Track or Global Privacy Control. Mention Google Analytics in your privacy policy.' ),

			'h_data'             => array( 'Your data', 'heading' ),
			'delete_data'        => array( 'Delete all WashProWizard data when the plugin is deleted', 'checkbox', 0, 'Removes quotes, settings and the funnel counter. Leave off to keep your records if you reinstall.' ),
		);
		return apply_filters( 'pwiz_settings_fields', $fields );
	}

	public static function get( $key = null ) {
		$saved = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( self::fields() as $k => $f ) {
			if ( in_array( $f[1], array( 'heading', 'note' ), true ) ) {
				continue;
			}
			$out[ $k ] = isset( $saved[ $k ] ) && '' !== $saved[ $k ] ? $saved[ $k ] : $f[2];
		}
		if ( 'price' === ( $out['customer_type_mode'] ?? '' ) ) {
			$out['customer_type_mode'] = 'callback'; // The old "show prices to both" choice mixed the two funnels; it now means homes and businesses, each on its own page.
		}
		return null === $key ? $out : ( $out[ $key ] ?? null );
	}

	/** Which kinds of customers the shop takes: off = homes only, commercial = businesses only, callback = both (each on its own page). */
	public static function mode() {
		$mode = (string) self::get( 'customer_type_mode' );
		return in_array( $mode, array( 'off', 'callback', 'commercial' ), true ) ? $mode : 'off';
	}

	public static function residential_on() {
		return 'commercial' !== self::mode();
	}

	public static function commercial_on() {
		return 'off' !== self::mode();
	}

	/** Required information still missing. WashProWizard stays hidden from visitors until this is empty. */
	public static function missing() {
		$s = self::get();
		$m = array();
		if ( '' === trim( (string) $s['business_name'] ) ) {
			$m[] = 'Company name';
		}
		if ( ! is_email( $s['owner_email'] ) ) {
			$m[] = 'Owner email';
		}
		if ( self::residential_on() ) { // A commercial-only shop quotes by bid, so it needs no residential prices.
			if ( (float) $s['min_job'] <= 0 ) {
				$m[] = 'Minimum job price';
			}
			if ( ! PWiz_Pricing::offered() ) {
				$m[] = 'A price for every size of at least one service';
			}
		}
		if ( 'commercial' === self::mode() && ! PWiz_Commercial::services() ) {
			$m[] = 'At least one commercial service';
		}
		return $m;
	}

	public static function ready() {
		return ! self::missing();
	}

	/** Parsed add-ons: [ ['label', 'price', 'included'], ... ]. Index is stable for form values. */
	public static function addons() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) self::get( 'addons' ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$raw   = $parts[1] ?? '0';
			$price = is_numeric( $raw ) ? max( 0, (float) $raw ) : 0;
			$out[] = array(
				'label'    => $parts[0],
				'price'    => $price,
				'included' => $price <= 0,
			);
		}
		return $out;
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'media_scripts' ) );
		// 0.5.0: address suggestions became opt-in. Turn them off once on sites that had them on by default; the owner can turn them back on.
		if ( ! get_option( 'pwiz_suggest_optin_v050' ) ) {
			$pwiz_saved = get_option( self::OPTION, array() );
			if ( is_array( $pwiz_saved ) && ! empty( $pwiz_saved['suggest_on'] ) ) {
				$pwiz_saved['suggest_on'] = 0;
				update_option( self::OPTION, $pwiz_saved );
			}
			update_option( 'pwiz_suggest_optin_v050', 1, false );
		}
	}

	/** The logo picker on the Settings screen uses the WordPress media library. */
	public static function media_scripts( $hook ) {
		if ( false === strpos( (string) $hook, 'washprowizard-settings' ) && false === strpos( (string) $hook, 'washprowizard-setup' ) ) {
			return;
		}
		wp_enqueue_media();
		$js = "(function(){document.addEventListener('click',function(e){var b=e.target.closest('.pwiz-media-pick,.pwiz-media-clear');if(!b){return;}e.preventDefault();var id=b.getAttribute('data-for'),input=document.getElementById(id),img=document.querySelector('.pwiz-media-preview[data-for=\"'+id+'\"]'),clr=document.querySelector('.pwiz-media-clear[data-for=\"'+id+'\"]');if(b.classList.contains('pwiz-media-clear')){input.value='';img.style.display='none';img.removeAttribute('src');clr.hidden=true;return;}var f=wp.media({title:'Choose your logo',button:{text:'Use this logo'},library:{type:'image'},multiple:false});f.on('select',function(){var a=f.state().get('selection').first().toJSON();input.value=a.id;var u=(a.sizes&&a.sizes.medium)?a.sizes.medium.url:a.url;img.src=u;img.style.display='block';clr.hidden=false;});f.open();});})();";
		wp_add_inline_script( 'media-editor', $js );
		if ( false !== strpos( (string) $hook, 'washprowizard-settings' ) ) {
			wp_add_inline_script( 'media-editor', self::tabs_script() );
		}
	}

	/** Switches Settings tabs without reloading, keeps the tab after a save, and opens a tab holding a field the browser rejected. */
	private static function tabs_script() {
		return "(function(){function go(){var tabs=document.querySelectorAll('.pwiz-tabs .nav-tab'),ref=document.querySelector('.pwiz-referer');if(!tabs.length){return;}"
			. "function show(t){tabs.forEach(function(a){var on=a.getAttribute('data-tab')===t;a.classList.toggle('nav-tab-active',on);if(on){a.setAttribute('aria-current','page');}else{a.removeAttribute('aria-current');}});"
			. "document.querySelectorAll('.pwiz-pane').forEach(function(p){p.hidden=p.getAttribute('data-tab')!==t;});"
			. "if(ref){ref.value=ref.value.replace(/([?&]tab=)[^&]*/,'$1'+t);}"
			. "try{var u=new URL(window.location.href);u.searchParams.set('tab',t);u.searchParams.delete('settings-updated');history.replaceState(null,'',u.toString());}catch(e){}}"
			. "tabs.forEach(function(a){a.addEventListener('click',function(e){e.preventDefault();show(a.getAttribute('data-tab'));});});"
			// A field the browser rejects on a hidden tab: open that tab so the owner can see it.
			. "document.addEventListener('invalid',function(e){var p=e.target.closest&&e.target.closest('.pwiz-pane');if(p&&p.hidden){show(p.getAttribute('data-tab'));}},true);}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',go);}else{go();}})();";
	}

	/** The logo for emails and quote pages: the image chosen in Settings, else an https address from an add-on. Secure addresses only. */
	public static function logo_url() {
		$mid = (int) self::get( 'email_logo_id' );
		$url = $mid ? (string) wp_get_attachment_image_url( $mid, 'medium' ) : '';
		if ( 0 === strpos( $url, 'http://' ) && is_ssl() ) {
			$url = 'https://' . substr( $url, 7 );
		}
		if ( 0 !== strpos( $url, 'https://' ) ) {
			$url = (string) apply_filters( 'pwiz_email_logo_url', '' );
		}
		return 0 === strpos( $url, 'https://' ) ? esc_url_raw( $url, array( 'https' ) ) : '';
	}

	public static function register() {
		register_setting( 'washprowizard', self::OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		if ( isset( $in['customer_type_mode'] ) && 'price' === wp_unslash( $in['customer_type_mode'] ) ) {
			$in['customer_type_mode'] = 'callback'; // See get().
		}
		$out   = array();
		$saved = get_option( self::OPTION, array() );
		foreach ( self::fields() as $k => $f ) {
			if ( in_array( $f[1], array( 'heading', 'note' ), true ) ) {
				continue;
			}
			$v = isset( $in[ $k ] ) ? wp_unslash( $in[ $k ] ) : '';
			switch ( $f[1] ) {
				case 'password':
					$v         = trim( $v );
					$out[ $k ] = '-' === $v ? '' : ( '' === $v ? ( $saved[ $k ] ?? '' ) : sanitize_text_field( $v ) );
					break;
				case 'email':
					$clean = sanitize_email( $v );
					if ( '' !== trim( (string) $v ) && ! is_email( $clean ) ) {
						self::reject( $k, $f[0] . ': that is not a valid email address, so the old value was kept.' );
						$clean = $saved[ $k ] ?? $f[2];
					}
					$out[ $k ] = $clean;
					break;
				case 'number':
					if ( '' !== trim( (string) $v ) && ! is_numeric( $v ) ) {
						self::reject( $k, $f[0] . ': that is not a number, so the old value was kept.' );
						$out[ $k ] = $saved[ $k ] ?? '';
						break;
					}
					$out[ $k ] = '' === $v ? '' : max( 0, (float) $v );
					break;
				case 'textarea':
					$out[ $k ] = sanitize_textarea_field( $v );
					break;
				case 'color':
					$c         = sanitize_hex_color( $v );
					$out[ $k ] = $c ? $c : $f[2];
					break;
				case 'hex': // Optional color: empty means "use the default".
					$c         = sanitize_hex_color( $v );
					$out[ $k ] = $c ? $c : '';
					break;
				case 'url':
					$u = esc_url_raw( trim( $v ), array( 'https' ) );
					if ( '' !== trim( (string) $v ) && '' === $u ) {
						self::reject( $k, $f[0] . ': the address must start with https://, so the old value was kept.' );
						$u = $saved[ $k ] ?? '';
					}
					$out[ $k ] = $u;
					break;
				case 'checkbox':
					$out[ $k ] = $v ? 1 : 0;
					break;
				case 'media':
					$mid       = absint( $v );
					$out[ $k ] = ( $mid && wp_attachment_is_image( $mid ) ) ? $mid : '';
					break;
				case 'trustbox':
					if ( '' === trim( (string) $v ) ) {
						$out[ $k ] = '';
						break;
					}
					$tb = PWiz_Reviews::parse_trustbox( $v );
					if ( ! $tb ) {
						self::reject( $k, $f[0] . ': that is not Trustpilot TrustBox code (it needs the trustpilot-widget part with a template and business ID), so the old value was kept.' );
						$out[ $k ] = $saved[ $k ] ?? '';
						break;
					}
					$out[ $k ] = wp_json_encode( $tb );
					break;
				case 'select':
					$out[ $k ] = array_key_exists( $v, $f[4] ) ? $v : $f[2];
					break;
				default:
					$out[ $k ] = sanitize_text_field( $v );
			}
		}
		// 0.5.16: keep saved values this copy does not show (for example Premium keys when the free copy saves),
		// so saving in one copy never erases the other's settings.
		if ( is_array( $saved ) ) {
			$out += array_diff_key( $saved, self::fields() );
		}
		return $out;
	}

	/** An error banner at the top of the Settings screen (WordPress shows it after the save). */
	private static function reject( $key, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( 'washprowizard', 'pwiz_' . $key, $message, 'error' );
		}
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=pwiz_quote', 'WashProWizard settings', 'Settings', 'manage_options', 'washprowizard-settings', array( __CLASS__, 'page' ) );
	}

	/** The settings tables. Shared by the Settings screen and the setup steps ($only limits it to those field keys). */
	/**
	 * 0.5.16: the Settings screen is split into tabs. Each section heading belongs to one tab; a heading an add-on adds
	 * without a tab goes under Connections. Every field is still in the one form, so saving any tab keeps the others.
	 */
	public static function tabs() {
		$all  = array(
			'company'     => 'Company and emails',
			'prices'      => 'Prices',
			'form'        => 'Form',
			'bids'        => 'Commercial bids',
			'analytics'   => 'Analytics and tracking',
			'connections' => 'Connections',
		);
		$used = array();
		foreach ( self::fields() as $k => $f ) {
			if ( 'heading' === $f[1] ) {
				$used[ self::tab_for( $k ) ] = true;
			}
		}
		return array_intersect_key( $all, $used ); // A tab with nothing on it (Connections in the free plugin) is left out.
	}

	public static function tab_for( $heading_key ) {
		$map = (array) apply_filters(
			'pwiz_settings_tab_map',
			array(
				'h_business' => 'company',
				'h_ack'      => 'company',
				'h_data'     => 'company',
				'h_pricing'  => 'prices',
				'h_sizes'    => 'prices',
				'h_routing'  => 'form',
				'h_suggest'  => 'form',
				'h_look'     => 'form',
				'h_reviews'  => 'form',
				'h_bid'      => 'bids',
				'h_source'   => 'analytics',
				'h_ga4'      => 'analytics',
				// Premium sections.
				'h_followup'        => 'company',
				'h_premium_email'   => 'company',
				'h_premium_sat'     => 'prices',
				'h_premium_home'    => 'prices',
				'h_sqft'            => 'prices',
				'h_premium_booking' => 'form',
				'h_premium_look'    => 'form',
				'h_premium_words'   => 'form',
				'h_premium_css'     => 'form',
				'h_premium_data'    => 'analytics',
				'h_hcp'             => 'connections',
				'h_webhook'         => 'connections',
			)
		);
		return $map[ $heading_key ] ?? 'connections';
	}

	/** The tab to open: the one in the address (after a save, too), else the first. */
	public static function current_tab() {
		$t = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only picks which tab is shown.
		$tabs = self::tabs();
		return isset( $tabs[ $t ] ) ? $t : (string) array_key_first( $tabs );
	}

	public static function render_fields( $skip = array(), $inject = array(), $only = null, $tabbed = false ) {
		$vals  = self::get();
		$saved = get_option( self::OPTION, array() );
		$pane  = false;
		$cur   = $tabbed ? self::current_tab() : '';
		// One table (one card) per section: a heading closes the table before it and opens a new one after it.
		$open  = false;
		$begin = function () use ( &$open ) {
			if ( ! $open ) {
				echo '<table class="form-table" role="presentation">';
				$open = true;
			}
		};
		foreach ( self::fields() as $k => $f ) {
			if ( is_array( $only ) && ! in_array( $k, $only, true ) ) {
				continue; // The setup steps show only the fields that step needs.
			}
			if ( isset( $inject[ $k ] ) ) {
				$begin();
				echo '<tr><td colspan="2">';
				call_user_func( $inject[ $k ] );
				echo '</td></tr>';
			}
			if ( in_array( $k, $skip, true ) ) {
				continue;
			}
			if ( 'heading' === $f[1] ) {
				if ( $open ) {
					echo '</table>';
					$open = false;
				}
				if ( $tabbed ) {
					$tab = self::tab_for( $k );
					if ( $pane !== $tab ) {
						if ( false !== $pane ) {
							echo '</div>';
						}
						echo '<div class="pwiz-pane" data-tab="' . esc_attr( $tab ) . '"' . ( $tab === $cur ? '' : ' hidden' ) . '>';
						$pane = $tab;
					}
				}
				echo '<h2 class="pwiz-section">' . esc_html( $f[0] ) . '</h2>';
				continue;
			}
			if ( 'note' === $f[1] ) {
				$begin();
				echo '<tr><td colspan="2"><p class="description" style="max-width:700px">' . wp_kses( $f[0], array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'strong' => array() ) ) . '</p></td></tr>';
				continue;
			}
			$begin();
			$name = esc_attr( self::OPTION ) . '[' . esc_attr( $k ) . ']';
			$id   = 'pwiz_' . esc_attr( $k );
			echo '<tr><th scope="row"><label for="' . $id . '">' . esc_html( $f[0] ) . '</label></th><td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.

			if ( 'media' === $f[1] ) {
				$mid = (int) $vals[ $k ];
				$src = $mid ? wp_get_attachment_image_url( $mid, 'medium' ) : '';
				echo '<input type="hidden" id="' . $id . '" name="' . $name . '" value="' . esc_attr( $mid ? (string) $mid : '' ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<img class="pwiz-media-preview" data-for="' . $id . '" src="' . esc_url( (string) $src ) . '" alt="" style="max-width:200px;height:auto;display:' . ( $src ? 'block' : 'none' ) . ';margin:0 0 8px">'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<button type="button" class="button pwiz-media-pick" data-for="' . $id . '">Choose logo</button> '; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<button type="button" class="button-link pwiz-media-clear" data-for="' . $id . '"' . ( $src ? '' : ' hidden' ) . '>Remove</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'trustbox' === $f[1] ) {
				$tb  = json_decode( (string) $vals[ $k ], true );
				$txt = is_array( $tb ) ? PWiz_Reviews::markup_from( $tb ) : '';
				echo '<textarea id="' . $id . '" name="' . $name . '" rows="5" class="large-text code" spellcheck="false">' . esc_textarea( $txt ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'textarea' === $f[1] ) {
				echo '<textarea id="' . $id . '" name="' . $name . '" rows="5" class="large-text">' . esc_textarea( $vals[ $k ] ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'checkbox' === $f[1] ) {
				$warn = 'delete_data' === $k; // 0.5.11: say plainly that this reaches every copy on the site.
				echo '<input type="checkbox" class="pwiz-switch" id="' . $id . '" name="' . $name . '" value="1" ' . checked( (int) $vals[ $k ], 1, false ) . ( $warn ? ' onchange="var w=document.getElementById(\'pwiz_delete_data_warn\');if(w){w.hidden=!this.checked;}"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				if ( $warn ) {
					echo '<p id="pwiz_delete_data_warn" class="pwiz-delete-warn" role="alert" style="color:#b32d2e;font-weight:600;margin:6px 0 0"' . ( (int) $vals[ $k ] ? '' : ' hidden' ) . '>' . esc_html( 'This also erases data used by Premium or any other WashPro Wizard copy on this site.' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
			} elseif ( 'color' === $f[1] ) {
				echo '<input type="color" id="' . $id . '" name="' . $name . '" value="' . esc_attr( $vals[ $k ] ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'select' === $f[1] ) {
				echo '<select id="' . $id . '" name="' . $name . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $f[4] as $ov => $ol ) {
					echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $vals[ $k ], $ov, false ) . '>' . esc_html( $ol ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</select>';
			} else {
				$is_pw = 'password' === $f[1];
				$type  = in_array( $f[1], array( 'number', 'password', 'email' ), true ) ? $f[1] : ( 'url' === $f[1] ? 'url' : 'text' );
				$attrs = 'number' === $f[1] ? 'step="0.01" min="0"' : ( $is_pw ? 'autocomplete="new-password"' : '' );
				$ph    = $is_pw && ! empty( $saved[ $k ] ) ? 'Saved. Leave blank to keep it, or enter - to remove it.' : '';
				echo '<input id="' . $id . '" class="regular-text" name="' . $name . '" type="' . esc_attr( $type ) . '" ' . $attrs . ' value="' . esc_attr( $is_pw ? '' : $vals[ $k ] ) . '" placeholder="' . esc_attr( $ph ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<p class="description">' . esc_html( $f[3] ) . '</p></td></tr>';
		}
		if ( $open ) {
			echo '</table>';
		}
		if ( false !== $pane ) {
			echo '</div>';
		}
	}

	public static function page() {
		$cur  = self::current_tab();
		$base = admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings' );

		echo '<div class="wrap"><h1>WashProWizard settings</h1>';
		settings_errors(); // "Settings saved." after a save, and an error banner when a value was rejected.
		if ( self::missing() ) {
			echo '<div class="notice notice-warning"><p>Still needed before visitors see the form: ' . esc_html( implode( ', ', self::missing() ) ) . '.</p></div>';
		}

		foreach ( array( 'pwiz_hcp_test', 'pwiz_webhook_test', 'pwiz_mail_test', 'pwiz_ga4_test' ) as $test_key ) {
			$test = get_transient( $test_key );
			if ( $test ) {
				delete_transient( $test_key );
				printf( '<div class="notice notice-%s"><p>%s</p></div>', $test['ok'] ? 'success' : 'error', esc_html( $test['msg'] ) );
			}
		}

		// Tabs are ordinary links, so they work without scripts; the script below switches tabs without reloading.
		echo '<nav class="nav-tab-wrapper pwiz-tabs" aria-label="Settings sections">';
		foreach ( self::tabs() as $key => $label ) {
			echo '<a href="' . esc_url( add_query_arg( 'tab', $key, $base ) ) . '" class="nav-tab' . ( $key === $cur ? ' nav-tab-active' : '' ) . '" data-tab="' . esc_attr( $key ) . '"' . ( $key === $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		echo '<div class="pwiz-pane" data-tab="company"' . ( 'company' === $cur ? '' : ' hidden' ) . '>';
		PWiz_MailCheck::panel();
		echo '</div><div class="pwiz-pane" data-tab="analytics"' . ( 'analytics' === $cur ? '' : ' hidden' ) . '>';
		PWiz_GA4::panel();
		echo '</div>';

		echo '<form method="post" action="options.php" class="pwiz-settings-form">';
		settings_fields( 'washprowizard' );
		echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( add_query_arg( 'tab', $cur, remove_query_arg( 'settings-updated', $base ) ) ) . '" class="pwiz-referer">';
		self::render_fields( array(), array(), null, true );
		submit_button();
		echo '</form>';

		do_action( 'pwiz_settings_after_form' ); // Add-ons print their own tools here (for example, connection tests). Shown under every tab.

		$mode = self::mode();
		echo '<div class="pwiz-shortcodes"><h2>Put the form on a page</h2>';
		if ( 'off' === $mode ) {
			echo '<p>Residential form: <code>[washprowizard]</code></p>';
		} elseif ( 'commercial' === $mode ) {
			echo '<p>Commercial form: <code>[washprowizard]</code> (everyone gets the Commercial questions)</p>';
		} else {
			echo '<p>Residential form: <code>[washprowizard]</code> or <code>[washprowizard flow="residential"]</code><br>Commercial form: <code>[washprowizard flow="commercial"]</code></p>';
			echo '<p class="description">Each shortcode can go on as many pages as you like, for example the matching form on each service page.</p>';
		}
		echo '</div>';

		echo '</div>';
	}
}
