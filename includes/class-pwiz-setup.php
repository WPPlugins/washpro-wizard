<?php
defined( 'ABSPATH' ) || exit;

/**
 * First-time setup: a short guided wizard, one job per screen, with a step bar across the top.
 *
 * Steps: Business, Customers (homes, businesses or both), Services, Prices, Commercial, What is included, Your form, Connect, then an "all set" screen.
 * A shop only sees the steps it needs: a commercial-only shop never sees Services or Prices; a homes-only shop never sees Commercial.
 * Every step saves only its own fields, so nothing else is ever overwritten. Required steps (business, prices) check their
 * answers before moving on; optional ones can be skipped. A person can go back, jump to any step from the step bar, save and
 * finish later (the next visit resumes where they stopped), or quit. An admin notice (no forced redirect) leads here until
 * setup is finished or quit. Everything stays editable under Settings. Also: presets, a one-click "Get a Quote" page, and
 * settings export/import (on the last screen, under Advanced).
 */
class PWiz_Setup {

	const DONE = 'pwiz_setup_done';
	const PAGE = 'washprowizard-setup';
	const STEP = 'pwiz_setup_step'; // The step the person was last on.
	const SEEN = 'pwiz_setup_seen'; // Steps they have already worked through.
	const SERV = 'pwiz_setup_services'; // The home services they ticked.
	const GO   = 'pwiz_setup_redirect'; // A one-minute flag: take the person to the wizard right after they activate the plugin.
	const SERVICES = 'pwiz_setup_services'; // The residential services they said they offer.

	public static function activate() {
		add_option( self::DONE, 0 );
		if ( ! self::done() ) {
			set_transient( self::GO, 1, MINUTE_IN_SECONDS );
		}
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_pwiz_setup_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_pwiz_setup_skip', array( __CLASS__, 'skip' ) );
		add_action( 'admin_post_pwiz_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PWIZ_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Right after the plugin is activated, open the setup wizard once (the way most setup wizards do), instead of leaving a notice to find.
	 * Never during a background request, never for a bulk activation (a person activating several plugins at once), never in the network
	 * admin, never for someone who cannot manage the site, and never once setup is finished. Replacing the plugin with an uploaded copy
	 * (an upgrade or downgrade) does not activate it, so it does not redirect either.
	 */
	public static function maybe_redirect() {
		if ( ! get_transient( self::GO ) ) {
			return;
		}
		if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) || is_network_admin() ) {
			return; // Wait for the next normal admin page.
		}
		delete_transient( self::GO ); // Once only, so it can never loop.
		if ( isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) || self::done() ) { // phpcs:ignore WordPress.Security.NonceVerification -- only checks for WordPress's own bulk-activation flag; nothing is changed.
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** On the Plugins screen: a "Set up" link until setup is finished, then "Settings". */
	public static function action_links( $links ) {
		$mine = self::done()
			? '<a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings' ) ) . '">Settings</a>'
			: '<a href="' . esc_url( self::url() ) . '"><strong>Set up</strong></a>';
		array_unshift( $links, $mine );
		return $links;
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => 'pwiz_quote', 'page' => self::PAGE ), $args ), admin_url( 'edit.php' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=pwiz_quote', 'WashProWizard setup', 'Setup', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/** Presets only set behavior switches. Prices, names and inclusions stay the owner's own. */
	public static function presets() {
		return array(
			'residential'            => array(
				'label'    => 'Residential only',
				'help'     => 'Residential customers get an instant price range.',
				'settings' => array( 'customer_type_mode' => 'off', 'ask_shape' => 0, 'ask_contact_pref' => 0 ),
			),
			'residential_commercial' => array(
				'label'    => 'Residential and commercial',
				'help'     => 'Residential and Commercial customers each get their own page, so each sees only the questions that fit. Residential customers get a price range. Commercial customers answer a few questions, see no price, and you send them a bid.',
				'settings' => array( 'customer_type_mode' => 'callback', 'ask_shape' => 1, 'ask_contact_pref' => 1 ),
			),
			'commercial'             => array(
				'label'    => 'Commercial only',
				'help'     => 'Everyone is treated as a Commercial customer: a few questions, no price shown, and you send a bid.',
				'settings' => array( 'customer_type_mode' => 'commercial', 'ask_shape' => 0, 'ask_contact_pref' => 1 ),
			),
		);
	}

	/** Items that vary from shop to shop. Each is included in the price, an extra charge, or not listed. */
	public static function scope_items() {
		return array(
			'Decks and patios',
			'Front steps and porches',
			'Inside of enclosed patios and screen porches',
			'Fences',
			'Gutter brightening',
		);
	}

	private static function done() {
		return (bool) get_option( self::DONE );
	}

	public static function notice() {
		if ( self::done() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, self::PAGE ) ) {
			return;
		}
		// Shown only on the Dashboard, the Plugins screen and this plugin's own screens, never site-wide. "Quit setup" removes it for good.
		if ( ! $screen || ! ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || PWiz_AdminUI::is_ours() ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>WashProWizard is installed.</strong> Visitors will not see the quote form until you add your company details and prices. <a href="' . esc_url( self::url() ) . '">Finish setup</a> &middot; <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_setup_skip' ), 'pwiz_setup_skip' ) ) . '">Quit setup</a></p></div>';
	}

	/** Read the saved add-ons back into per-item choices, plus any custom lines. */
	private static function scope_state() {
		$items  = self::scope_items();
		$lower  = array_map( 'strtolower', $items );
		$state  = array();
		foreach ( $items as $i => $label ) {
			$state[ $i ] = array( 'mode' => 'none', 'price' => '' );
		}
		$custom = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) PWiz_Settings::get( 'addons' ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$idx   = array_search( strtolower( $parts[0] ), $lower, true );
			if ( false === $idx ) {
				$custom[] = $line;
				continue;
			}
			$price         = isset( $parts[1] ) && is_numeric( $parts[1] ) ? (float) $parts[1] : 0;
			$state[ $idx ] = $price > 0 ? array( 'mode' => 'extra', 'price' => $price ) : array( 'mode' => 'included', 'price' => '' );
		}
		return array( $state, $custom );
	}

	/** Turn the scope choices into the add-ons setting. Returns null when the scope table was not submitted. Raw input comes from save(), which has already checked the nonce. */
	private static function compile_scope( $scope, $custom_raw ) {
		if ( ! is_array( $scope ) ) {
			return null;
		}
		$lines = array();
		foreach ( self::scope_items() as $i => $label ) {
			$row   = isset( $scope[ $i ] ) && is_array( $scope[ $i ] ) ? $scope[ $i ] : array();
			$mode  = sanitize_key( $row['mode'] ?? 'none' );
			$price = max( 0, (float) ( $row['price'] ?? 0 ) );
			if ( 'included' === $mode ) {
				$lines[] = $label . ' | 0';
			} elseif ( 'extra' === $mode && $price > 0 ) {
				$lines[] = $label . ' | ' . $price;
			}
		}
		foreach ( preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( (string) $custom_raw ) ) as $l ) {
			$l = trim( $l );
			if ( '' !== $l ) {
				$lines[] = $l;
			}
		}
		return implode( "\n", $lines );
	}

	public static function skip() {
		check_admin_referer( 'pwiz_setup_skip' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		update_option( self::DONE, 1 );
		wp_safe_redirect( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings' ) );
		exit;
	}

	/** Secrets (API keys) are never exported or imported. */
	private static function secret_keys() {
		return array( 'hcp_api_key', 'ga4_secret' );
	}

	public static function export_json() {
		$out = PWiz_Settings::get();
		foreach ( self::secret_keys() as $k ) {
			unset( $out[ $k ] );
		}
		return wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	public static function import() {
		check_admin_referer( 'pwiz_import' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$raw  = isset( $_POST['config'] ) ? (string) wp_unslash( $_POST['config'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- JSON text; every decoded value is sanitized below, by its field type, before use.
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			wp_safe_redirect( self::url( array( 'import' => 'bad' ) ) );
			exit;
		}
		$known  = array_keys( PWiz_Settings::get() );
		$fields = PWiz_Settings::fields();
		$clean  = array();
		foreach ( $data as $k => $v ) {
			if ( ! is_string( $k ) || ! in_array( $k, $known, true ) || in_array( $k, self::secret_keys(), true ) || ! is_scalar( $v ) ) {
				continue;
			}
			$type = isset( $fields[ $k ][1] ) ? $fields[ $k ][1] : 'text';
			switch ( $type ) {
				case 'url':
					$clean[ $k ] = esc_url_raw( (string) $v, array( 'https' ) );
					break;
				case 'email':
					$clean[ $k ] = sanitize_email( (string) $v );
					break;
				case 'textarea':
					$clean[ $k ] = sanitize_textarea_field( (string) $v );
					break;
				case 'trustbox':
					$tb          = PWiz_Reviews::parse_trustbox( (string) $v ); // Keeps only the widget settings.
					$clean[ $k ] = $tb ? (string) $v : '';
					break;
				default:
					$clean[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		// PWiz_Settings::sanitize() then checks each value again for its field (numbers, colors, allowed choices).
		$merged = array_merge( (array) get_option( PWiz_Settings::OPTION, array() ), $clean );
		update_option( PWiz_Settings::OPTION, PWiz_Settings::sanitize( wp_slash( $merged ) ) );
		wp_safe_redirect( self::url( array( 'import' => 'ok' ) ) );
		exit;
	}

	public static function render_scope( $heading = true ) {
		list( $state, $custom ) = self::scope_state();
		if ( $heading ) {
			echo '<h2 class="pwiz-section">What is included and what costs extra</h2>';
		}
		echo '<p class="description">This differs from shop to shop. Included items are listed on your form at no charge. Extras appear as optional boxes the customer can tick.</p>';
		echo '<div style="overflow-x:auto;max-width:100%"><table class="widefat striped" style="max-width:760px"><thead><tr><th>Item</th><th>Included in your price</th><th>Extra charge</th><th>Do not list</th></tr></thead><tbody>';
		foreach ( self::scope_items() as $i => $label ) {
			$mode = $state[ $i ]['mode'];
			echo '<tr><td>' . esc_html( $label ) . '</td>';
			echo '<td><input type="radio" name="scope[' . (int) $i . '][mode]" value="included" ' . checked( $mode, 'included', false ) . ' aria-label="' . esc_attr( $label . ' included' ) . '"></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><input type="radio" name="scope[' . (int) $i . '][mode]" value="extra" ' . checked( $mode, 'extra', false ) . ' aria-label="' . esc_attr( $label . ' extra' ) . '"> $<input type="number" min="0" step="5" style="width:80px" name="scope[' . (int) $i . '][price]" value="' . esc_attr( $state[ $i ]['price'] ) . '" aria-label="' . esc_attr( $label . ' extra price' ) . '"></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td><input type="radio" name="scope[' . (int) $i . '][mode]" value="none" ' . checked( $mode, 'none', false ) . ' aria-label="' . esc_attr( $label . ' not listed' ) . '"></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></div>';
		echo '<p><label for="pwiz_scope_custom"><strong>Anything else</strong> (one per line as: Name | price. A price of 0 means included.)</label></p>';
		echo '<textarea id="pwiz_scope_custom" name="scope_custom" rows="3" class="large-text">' . esc_textarea( implode( "\n", $custom ) ) . '</textarea>';
	}

	/* ---------------- The steps ---------------- */

	/** Every step the wizard can show. Which ones a person sees depends on who they serve (see flow()). */
	public static function steps() {
		return array(
			'business'   => array(
				'label' => 'Your company',
				'title' => 'Tell us about your company',
				'intro' => 'Customers see your company name on their quote, and quote alerts go to the email address below.',
			),
			'offer'      => array(
				'label' => 'What you offer',
				'title' => 'What do you offer?',
				'intro' => 'Choose who you serve and which services you offer. You only set prices for what you tick.',
			),
			'prices'     => array(
				'label' => 'Prices',
				'title' => 'Set your prices',
				'intro' => 'These are for Residential customers. Customers never measure anything: they pick a size from plain choices, and you check the property on a satellite map before any quote is sent.',
			),
			'extras'     => array(
				'label'    => 'Included',
				'title'    => 'What is included, and what costs extra?',
				'intro'    => 'This differs from shop to shop. Included items are listed on your form at no charge, and extras appear as optional boxes the customer can tick. You can skip this and add it later in Settings.',
				'optional' => true,
			),
			'commercial' => array(
				'label' => 'Commercial',
				'title' => 'Set up Commercial requests',
				'intro' => 'Commercial customers never see a price. They tell you about their property, you get a lead score so you can call the best leads first, and you send a bid priced per visit.',
			),
			'form'       => array(
				'label'    => 'Your form',
				'title'    => 'Put the form on your website',
				'intro'    => 'The form shows wherever you place it. The quickest way is a page of its own.',
				'optional' => true,
			),
			'connect'    => array(
				'label'    => 'Connect tools',
				'title'    => 'Connect your other tools',
				'intro'    => 'Optional. Turn on Google Analytics events and send each new request to the tools you already use. You can do this later in Settings, and there are step-by-step guides on our website.',
				'optional' => true,
			),
		);
	}

	/** Who the shop serves: residential, commercial or both. Comes from the customer type setting. */
	public static function who() {
		$mode = PWiz_Settings::mode();
		return 'commercial' === $mode ? 'commercial' : ( 'off' === $mode ? 'residential' : 'both' );
	}

	/** The steps this shop sees, in order. Prices and what is included are for homes; the business step is for businesses. */
	public static function flow() {
		$who  = self::who();
		$keys = array( 'business', 'offer' );
		if ( 'commercial' !== $who ) {
			$keys[] = 'prices';
			$keys[] = 'extras';
		}
		if ( 'residential' !== $who ) {
			$keys[] = 'commercial';
		}
		$keys[] = 'form';
		$keys[] = 'connect';
		return $keys;
	}

	/** The home services the owner ticked. Before they have ticked any, it is the services that already have prices. */
	public static function selected_services() {
		$all   = array_keys( PWiz_Pricing::services() );
		$saved = get_option( self::SERV, null );
		if ( is_array( $saved ) ) {
			return array_values( array_intersect( $all, array_map( 'strval', $saved ) ) );
		}
		$out = array();
		foreach ( $all as $svc ) {
			if ( PWiz_Pricing::priced_sizes( $svc ) ) {
				$out[] = $svc;
			}
		}
		return $out;
	}

	/** The four price boxes of one service: house_small, house_medium, house_large, house_xl. */
	private static function service_price_keys( $svc ) {
		$keys = array();
		foreach ( array_keys( PWiz_Pricing::sizes( PWiz_Pricing::group_for( $svc ) ) ) as $size ) {
			$keys[] = $svc . '_' . $size;
		}
		return $keys;
	}

	/** The settings each step is allowed to change. */
	public static function step_fields( $step ) {
		switch ( $step ) {
			case 'business':
				return array( 'business_name', 'owner_email', 'owner_phone', 'response_hours' );
			case 'prices':
				$sel  = self::selected_services();
				$keys = array( 'min_job', 'range_pct' );
				foreach ( $sel as $svc ) {
					$keys = array_merge( $keys, self::service_price_keys( $svc ) );
				}
				if ( in_array( 'house', $sel, true ) ) {
					$keys[] = 'stories_pct';
				}
				if ( array_intersect( array( 'house', 'roof', 'patio' ), $sel ) ) {
					$keys[] = 'ask_sizes';
				}
				return $keys;
			case 'commercial':
				return array( 'avg_commercial_value', 'commercial_message' );
			case 'connect':
				return array( 'hcp_api_key', 'hcp_lead_source', 'hcp_lead_source_com', 'webhook_url', 'webhook_secret', 'ga_events_on', 'ga4_id', 'ga4_secret' );
		}
		return array();
	}

	private static function seen() {
		return array_values( array_filter( (array) get_option( self::SEEN, array() ), 'is_string' ) );
	}

	/** What still needs fixing before a required step can be left. */
	public static function problems( $step ) {
		$out = array();
		if ( 'business' === $step ) {
			if ( '' === trim( (string) PWiz_Settings::get( 'business_name' ) ) ) {
				$out[] = 'Enter your company name.';
			}
			if ( ! is_email( PWiz_Settings::get( 'owner_email' ) ) ) {
				$out[] = 'Enter a valid email address for quote alerts.';
			}
		} elseif ( 'offer' === $step ) {
			if ( 'commercial' !== self::who() && ! self::selected_services() ) {
				$out[] = 'Choose at least one service you offer.';
			}
		} elseif ( 'prices' === $step && 'commercial' !== self::who() ) {
			if ( (float) PWiz_Settings::get( 'min_job' ) <= 0 ) {
				$out[] = 'Enter your minimum job price.';
			}
			foreach ( self::selected_services() as $svc ) {
				$n     = count( PWiz_Pricing::priced_sizes( $svc ) );
				$label = PWiz_Pricing::services()[ $svc ];
				if ( 'driveway' === $svc && 0 === $n ) {
					$out[] = 'Price at least one driveway size, or go back and untick Driveway if you do not offer it.';
				} elseif ( 'driveway' !== $svc && $n < 4 ) {
					$out[] = 'Price all four sizes of ' . $label . ', or go back and untick it if you do not offer it.';
				}
			}
		}
		return $out;
	}

	/** Which step fixes a missing item. */
	private static function step_for_missing( $label ) {
		if ( in_array( $label, array( 'Company name', 'Owner email' ), true ) ) {
			return 'business';
		}
		return 'At least one commercial service' === $label ? 'commercial' : 'prices';
	}

	public static function current_step() {
		$all = self::flow();
		$req = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only chooses which screen to show.
		if ( 'done' === $req || in_array( $req, $all, true ) ) {
			return $req;
		}
		if ( self::done() ) {
			return 'done';
		}
		$saved = (string) get_option( self::STEP, '' );
		return in_array( $saved, $all, true ) ? $saved : $all[0];
	}

	/* ---------------- Saving ---------------- */

	private static function redirect( $args ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private static function page_exists( $option = 'pwiz_page_id' ) {
		$pid = (int) get_option( $option );
		return $pid && false !== get_post_status( $pid ) && 'trash' !== get_post_status( $pid );
	}

	private static function make_page( $option, $title, $shortcode ) {
		if ( self::page_exists( $option ) ) {
			return;
		}
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $shortcode,
			)
		);
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( $option, $page_id );
		}
	}

	/** The commercial services list from the ticked boxes and the "anything else" lines. Raw input comes from store(), after the nonce check. */
	private static function compile_commercial( $ticked, $custom_raw ) {
		$defaults = preg_split( '/\r\n|\r|\n/', PWiz_Commercial::default_services() );
		$lines    = array();
		foreach ( (array) $ticked as $i ) {
			$i = (int) $i;
			if ( isset( $defaults[ $i ] ) ) {
				$lines[ $i ] = $defaults[ $i ];
			}
		}
		ksort( $lines );
		$lines = array_values( $lines );
		foreach ( preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( (string) $custom_raw ) ) as $l ) {
			$l = trim( $l );
			if ( '' !== $l && ! in_array( $l, $lines, true ) ) {
				$lines[] = $l;
			}
		}
		return array_slice( $lines, 0, 30 );
	}

	/**
	 * Save only the fields this step owns. Raw input comes from save(), which has already checked the nonce. Making pages is a side
	 * effect, so it only happens on Continue or Finish, never on Back or Save for later.
	 *
	 * @return string A reason code when the step's answers are not usable ('' when fine).
	 */
	private static function store( $step, $go ) {
		$fields = PWiz_Settings::fields();
		$post   = isset( $_POST[ PWiz_Settings::OPTION ] ) && is_array( $_POST[ PWiz_Settings::OPTION ] ) ? wp_unslash( $_POST[ PWiz_Settings::OPTION ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- nonce checked in save(); each value is sanitized by PWiz_Settings::sanitize().
		$vals   = array();
		$why    = '';
		$forward = in_array( $go, array( 'next', 'finish' ), true );
		foreach ( self::step_fields( $step ) as $k ) {
			if ( ! isset( $fields[ $k ] ) ) {
				continue;
			}
			if ( 'checkbox' === $fields[ $k ][1] ) {
				$vals[ $k ] = empty( $post[ $k ] ) ? 0 : 1;
			} elseif ( isset( $post[ $k ] ) && is_scalar( $post[ $k ] ) ) {
				$vals[ $k ] = $post[ $k ];
			}
		}
		if ( 'offer' === $step ) {
			$key     = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$presets = self::presets();
			if ( isset( $presets[ $key ] ) ) {
				$vals = array_merge( $vals, $presets[ $key ]['settings'] );
			}
			$homes = 'commercial' !== ( isset( $presets[ $key ] ) ? $presets[ $key ]['settings']['customer_type_mode'] : PWiz_Settings::mode() );
			if ( $homes ) {
				$all    = array_keys( PWiz_Pricing::services() );
				$ticked = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['services'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- each value is sanitized and checked against the real services.
				$ticked = array_values( array_intersect( $all, $ticked ) );
				update_option( self::SERV, $ticked, false );
				foreach ( array_diff( $all, $ticked ) as $svc ) { // A service that is not ticked is not offered, so its prices are cleared.
					foreach ( self::service_price_keys( $svc ) as $pk ) {
						$vals[ $pk ] = '';
					}
				}
			}
		}
		if ( 'extras' === $step ) {
			$scope  = isset( $_POST['scope'] ) && is_array( $_POST['scope'] ) ? PWiz_Input::clean( wp_unslash( $_POST['scope'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- nonce checked in save(); sanitized by PWiz_Input::clean().
			$custom = isset( $_POST['scope_custom'] ) ? sanitize_textarea_field( wp_unslash( $_POST['scope_custom'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in save().
			$addons = self::compile_scope( $scope, $custom );
			if ( null !== $addons ) {
				$vals['addons'] = $addons;
			}
		}
		if ( 'commercial' === $step ) {
			$ticked = isset( $_POST['com'] ) && is_array( $_POST['com'] ) ? array_map( 'absint', wp_unslash( $_POST['com'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- each value becomes a whole number and is checked against the list.
			$custom = isset( $_POST['com_custom'] ) ? sanitize_textarea_field( wp_unslash( $_POST['com_custom'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked in save().
			$lines  = self::compile_commercial( $ticked, $custom );
			if ( $lines ) {
				$vals['commercial_services'] = implode( "\n", $lines );
			} elseif ( $forward ) {
				$why = 'com_none'; // A blank list would silently fall back to the defaults, so ask instead.
			}
		}
		if ( 'form' === $step && $forward ) {
			$choice = isset( $_POST['page_choice'] ) ? sanitize_key( wp_unslash( $_POST['page_choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( 'both' === self::who() && in_array( $choice, array( 'create', 'create_two' ), true ) ) {
				// Homes and businesses never share a form, so a shop that serves both always gets two pages.
				self::make_page( 'pwiz_page_id', 'Get a Quote', '[washprowizard flow="residential"]' );
				self::make_page( 'pwiz_page_id_biz', 'Request a Bid', '[washprowizard flow="commercial"]' );
			} elseif ( 'create' === $choice ) {
				self::make_page( 'pwiz_page_id', 'commercial' === self::who() ? 'Request a Bid' : 'Get a Quote', '[washprowizard]' );
			}
		}
		if ( $vals ) {
			update_option( PWiz_Settings::OPTION, PWiz_Settings::sanitize( wp_slash( array_merge( (array) get_option( PWiz_Settings::OPTION, array() ), $vals ) ) ) );
		}
		return $why;
	}

	private static function finish() {
		if ( PWiz_Settings::ready() ) {
			update_option( self::DONE, 1 );
			self::redirect( array( 'step' => 'done', 'finished' => 1 ) );
		}
		self::redirect( array( 'step' => 'done', 'incomplete' => 1 ) );
	}

	public static function save() {
		check_admin_referer( 'pwiz_setup_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$all  = array_keys( self::steps() );
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$go   = isset( $_POST['go'] ) ? sanitize_key( wp_unslash( $_POST['go'] ) ) : 'next'; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$step = in_array( $step, $all, true ) || 'done' === $step ? $step : 'business';
		$go   = in_array( $go, array( 'next', 'back', 'skip', 'later', 'finish' ), true ) ? $go : 'next';

		if ( 'done' === $step ) { // The last screen can only finish setup.
			self::finish();
		}
		$why = 'skip' !== $go ? self::store( $step, $go ) : '';
		if ( 'back' !== $go ) {
			$seen   = self::seen();
			$seen[] = $step;
			update_option( self::SEEN, array_values( array_unique( $seen ) ), false );
		}
		$keys = self::flow(); // The answers just saved can change which steps apply.
		$idx  = array_search( $step, $keys, true );
		if ( false === $idx ) {
			self::redirect( array( 'step' => $keys[0] ) );
		}
		$label = (string) ( self::steps()[ $step ]['label'] ?? 'This step' );
		if ( 'later' === $go ) {
			PWiz_Notices::flash( 'success', 'Saved. "' . $label . '" is stored, and you can finish setup later from the Dashboard.' );
			update_option( self::STEP, $step, false );
			wp_safe_redirect( admin_url( 'edit.php?post_type=pwiz_quote&page=' . PWiz_Dashboard::SLUG ) );
			exit;
		}
		if ( 'back' === $go ) {
			PWiz_Notices::flash( 'success', 'Saved. "' . $label . '" is stored.' );
			$prev = $idx > 0 ? $keys[ $idx - 1 ] : $step;
			update_option( self::STEP, $prev, false );
			self::redirect( array( 'step' => $prev ) );
		}
		if ( in_array( $go, array( 'next', 'finish' ), true ) && ( $why || self::problems( $step ) ) ) {
			PWiz_Notices::flash( 'error', 'Not finished. Your answers on "' . $label . '" were saved, but something is still needed before you can move on. See the notes below.' );
			update_option( self::STEP, $step, false );
			self::redirect( array_filter( array( 'step' => $step, 'needs' => 1, 'why' => $why ) ) );
		}
		if ( 'finish' === $go || $idx >= count( $keys ) - 1 ) {
			self::finish();
		}
		$next = $keys[ $idx + 1 ];
		PWiz_Notices::flash( 'success', 'Saved. "' . $label . '" is stored.' );
		update_option( self::STEP, $next, false );
		self::redirect( array( 'step' => $next ) );
	}

	/* ---------------- Screens ---------------- */

	private static function stepper( $current ) {
		$steps = self::steps();
		$keys  = self::flow();
		$seen  = self::seen();
		$n     = count( $keys );
		$at    = 'done' === $current ? $n : (int) array_search( $current, $keys, true ) + 1;
		$h     = '<p class="pwiz-stepof">' . ( 'done' === $current ? 'All steps done' : 'Step ' . (int) $at . ' of ' . (int) $n . ': ' . esc_html( $steps[ $current ]['label'] ) ) . '</p>';
		$h    .= '<ol class="pwiz-steps" aria-label="Setup progress">';
		foreach ( $keys as $i => $key ) {
			$cls  = '';
			$mark = (string) ( $i + 1 );
			if ( $key === $current ) {
				$cls = ' is-current';
			} elseif ( in_array( $key, $seen, true ) && ! self::problems( $key ) ) {
				$cls  = ' is-done';
				$mark = '&#10003;';
			}
			$h .= '<li class="pwiz-step' . $cls . '"' . ( $key === $current ? ' aria-current="step"' : '' ) . '><a href="' . esc_url( self::url( array( 'step' => $key ) ) ) . '"><span class="n">' . $mark . '</span><span class="l">' . esc_html( $steps[ $key ]['label'] ) . '</span></a></li>';
		}
		$h .= '</ol>';
		echo $h; // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped above; the marks are fixed.
	}

	private static function footer( $step ) {
		$keys  = self::flow();
		$idx   = (int) array_search( $step, $keys, true );
		$first = 0 === $idx;
		$last  = count( $keys ) - 1 === $idx;
		$opt   = ! empty( self::steps()[ $step ]['optional'] );
		// The main button comes first in the page so the Enter key uses it; the others are placed around it with CSS.
		echo '<div class="pwiz-wiz__foot">';
		echo '<button type="submit" name="go" value="' . ( $last ? 'finish' : 'next' ) . '" class="button button-primary button-hero pwiz-go">' . ( $last ? 'Finish setup' : 'Save and continue' ) . '</button>';
		if ( ! $first ) {
			echo '<button type="submit" name="go" value="back" class="button pwiz-back">Back</button>';
		}
		if ( $opt ) {
			echo '<button type="submit" name="go" value="skip" class="button-link pwiz-skip">' . ( $last ? 'Skip and finish' : 'Skip this step' ) . '</button>';
		}
		echo '<button type="submit" name="go" value="later" class="button-link pwiz-later">Save and finish later</button>';
		echo '</div>';
	}

	private static function open_card( $step ) {
		$st = self::steps()[ $step ];
		echo '<form class="pwiz-wiz__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="pwiz_setup_save"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
		wp_nonce_field( 'pwiz_setup_save' );
		echo '<h2 class="pwiz-wiz__title">' . esc_html( $st['title'] ) . '</h2><p class="pwiz-wiz__intro">' . esc_html( $st['intro'] ) . '</p>';
	}

	private static function price_grid( $selected ) {
		$vals = PWiz_Settings::get();
		echo '<h3>Prices by size</h3><p class="description">Price all four sizes of each service. A driveway needs at least one size. Missing a service? Go back one step and tick it.</p>';
		echo '<div class="pwiz-gridwrap"><table class="pwiz-grid"><thead><tr><th scope="col">Service</th><th scope="col">Small</th><th scope="col">Medium</th><th scope="col">Large</th><th scope="col">Extra large</th></tr></thead><tbody>';
		foreach ( PWiz_Pricing::services() as $svc => $label ) {
			if ( ! in_array( $svc, $selected, true ) ) {
				continue;
			}
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( PWiz_Pricing::sizes( PWiz_Pricing::group_for( $svc ) ) as $size => $z ) {
				$k  = $svc . '_' . $size;
				$id = 'pwiz_' . $k;
				echo '<td><label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( $label . ': ' . $z[0] . ', ' . lcfirst( $z[1] ) ) . '</label>';
				echo '<span class="pwiz-money">$<input type="number" min="0" step="1" id="' . esc_attr( $id ) . '" name="' . esc_attr( PWiz_Settings::OPTION . '[' . $k . ']' ) . '" value="' . esc_attr( (string) ( $vals[ $k ] ?? '' ) ) . '"></span>';
				echo '<span class="pwiz-hint">' . esc_html( $z[1] ) . '</span></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function render_offer() {
		$who  = self::who();
		$sel  = self::selected_services();
		$help = array(
			'house'    => 'Priced by the size of the house',
			'driveway' => 'Priced by how many cars wide',
			'patio'    => 'Priced by how much it holds',
			'roof'     => 'Priced by the size of the house',
		);
		echo '<h3>Who do you serve?</h3><div class="pwiz-choices" role="radiogroup" aria-label="Who do you serve?">';
		$map = array( 'residential' => 'residential', 'both' => 'residential_commercial', 'commercial' => 'commercial' );
		foreach ( self::presets() as $key => $p ) {
			echo '<label class="pwiz-choice"><input type="radio" name="preset" value="' . esc_attr( $key ) . '" ' . checked( $map[ $who ], $key, false ) . '><span class="t">' . esc_html( $p['label'] ) . '</span><span class="d">' . esc_html( $p['help'] ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		echo '</div>';
		echo '<div class="pwiz-services"><h3>Which Residential services do you offer?</h3><p class="description">Tick each one. On the next step you set prices for only the ones you tick. If you untick a service you priced earlier, its prices are cleared and it is removed from your form.</p><div class="pwiz-choices pwiz-choices--tick">';
		foreach ( PWiz_Pricing::services() as $svc => $label ) {
			echo '<label class="pwiz-choice"><input type="checkbox" name="services[]" value="' . esc_attr( $svc ) . '" ' . checked( in_array( $svc, $sel, true ), true, false ) . '><span class="t">' . esc_html( $label ) . '</span><span class="d">' . esc_html( $help[ $svc ] ?? '' ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		echo '</div></div>';
	}

	private static function render_commercial() {
		$defaults = preg_split( '/\r\n|\r|\n/', PWiz_Commercial::default_services() );
		$current  = PWiz_Commercial::services();
		$custom   = array();
		foreach ( $current as $line ) {
			if ( ! in_array( $line, $defaults, true ) ) {
				$custom[] = $line;
			}
		}
		echo '<div class="pwiz-check pwiz-check--ok"><p><strong>How it works.</strong> A Commercial customer fills in a few questions: company, property type, how many properties, which services, how often and when. They see your message below instead of a price. You get a lead score (Hot, Warm or Cool), you call, and you send a bid priced per visit from the request screen.</p></div>';
		echo '<h3>Which services do you bid on?</h3><p class="description">Commercial customers choose from this list when they ask for a bid.</p><div class="pwiz-choices pwiz-choices--tick">';
		foreach ( $defaults as $i => $label ) {
			echo '<label class="pwiz-choice"><input type="checkbox" name="com[]" value="' . (int) $i . '" ' . checked( in_array( $label, $current, true ), true, false ) . '><span class="t">' . esc_html( $label ) . '</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		echo '</div><p><label for="pwiz_com_custom"><strong>Anything else</strong> (one per line)</label></p><textarea id="pwiz_com_custom" name="com_custom" rows="3" class="large-text">' . esc_textarea( implode( "\n", $custom ) ) . '</textarea>';
		PWiz_Settings::render_fields( array(), array(), self::step_fields( 'commercial' ) );
	}

	private static function render_form_choice() {
		$who = self::who();
		if ( self::page_exists() ) {
			$h = '<div class="pwiz-check pwiz-check--ok"><p><strong>Your quote page is ready.</strong> <a href="' . esc_url( get_permalink( (int) get_option( 'pwiz_page_id' ) ) ) . '" target="_blank" rel="noopener">' . esc_html( get_permalink( (int) get_option( 'pwiz_page_id' ) ) ) . '</a></p>';
			if ( self::page_exists( 'pwiz_page_id_biz' ) ) {
				$h .= '<p><strong>Your bid page is ready.</strong> <a href="' . esc_url( get_permalink( (int) get_option( 'pwiz_page_id_biz' ) ) ) . '" target="_blank" rel="noopener">' . esc_html( get_permalink( (int) get_option( 'pwiz_page_id_biz' ) ) ) . '</a></p>';
			}
			echo $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped above.
			return;
		}
		echo '<div class="pwiz-choices" role="radiogroup" aria-label="Where should the form go?">';
		if ( 'both' === $who ) {
			echo '<label class="pwiz-choice"><input type="radio" name="page_choice" value="create_two" checked><span class="t">Create both pages for me</span><span class="d">A &ldquo;Get a Quote&rdquo; page for Residential customers and a &ldquo;Request a Bid&rdquo; page for Commercial customers. Residential and Commercial never share a form, so each has its own link, its own questions and its own funnel on the Dashboard. Link to each from your menu or your site.</span></label>';
		} else {
			$one = 'commercial' === $who ? 'Create a &ldquo;Request a Bid&rdquo; page for me' : 'Create a &ldquo;Get a Quote&rdquo; page for me';
			echo '<label class="pwiz-choice"><input type="radio" name="page_choice" value="create" checked><span class="t">' . $one . '</span><span class="d">A new page with the form on it. You can add it to your menu afterwards.</span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text.
		}
		echo '<label class="pwiz-choice"><input type="radio" name="page_choice" value="manual"><span class="t">I will add it myself</span><span class="d">Add a Shortcode block to any page or post and type the code below.</span></label></div>';
	}

	private static function step_body( $step ) {
		switch ( $step ) {
			case 'business':
				PWiz_Settings::render_fields( array(), array(), self::step_fields( 'business' ) );
				break;
			case 'offer':
				self::render_offer();
				break;
			case 'prices':
				$sel = self::selected_services();
				if ( ! $sel ) {
					echo '<div class="notice notice-warning inline"><p>You have not ticked any services yet. <a href="' . esc_url( self::url( array( 'step' => 'offer' ) ) ) . '">Go back and tick the ones you offer</a>.</p></div>';
					break;
				}
				PWiz_Settings::render_fields( array(), array(), array( 'min_job', 'range_pct' ) );
				self::price_grid( $sel );
				$more = array_intersect( array( 'stories_pct', 'ask_sizes' ), self::step_fields( 'prices' ) );
				if ( $more ) {
					PWiz_Settings::render_fields( array(), array(), array_values( $more ) );
				}
				break;
			case 'extras':
				self::render_scope( false );
				break;
			case 'commercial':
				self::render_commercial();
				break;
			case 'form':
				self::render_form_choice();
				$who = self::who();
				echo '<p>' . ( 'both' === $who ? 'Shortcodes: <code>[washprowizard]</code> for Residential and <code>[washprowizard flow="commercial"]</code> for Commercial' : ( 'commercial' === $who ? 'Shortcode: <code>[washprowizard]</code> (everyone gets the Commercial questions)' : 'Shortcode: <code>[washprowizard]</code>' ) ) . '</p><p class="description">Visitors will not see the form until your company details' . ( 'commercial' === $who ? '' : ' and prices' ) . ' are in. Quotes go to your email for approval, so nothing reaches a customer until you say so.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text.
				break;
			case 'connect':
				// 0.5.16: Analytics events are off until the owner ticks them, so say plainly what ticking them gives.
				echo '<div class="pwiz-note"><p><strong>Google Analytics.</strong> If your site already has Google Analytics (through Site Kit, Tag Manager or a Google tag), tick <strong>Send form and call events to my Google Analytics</strong> below. Analytics will then show each step of the form, every finished request (<code>lead_captured</code>) and phone clicks, and you can use <code>lead_captured</code> as a conversion in Google Ads. It stays off until you tick it, and nothing is sent for visitors who ask not to be tracked.</p></div>';
				PWiz_Settings::render_fields( array(), array(), self::step_fields( 'connect' ) );
				break;
		}
	}

	private static function render_step( $step ) {
		self::open_card( $step );
		if ( isset( $_GET['needs'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$p   = self::problems( $step );
			$why = isset( $_GET['why'] ) ? sanitize_key( wp_unslash( $_GET['why'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( 'com_none' === $why ) {
				$p[] = 'Choose at least one service that Commercial customers can ask you for.';
			}
			if ( $p ) {
				echo '<div class="notice notice-warning inline"><p><strong>Almost there.</strong></p><ul style="list-style:disc;margin-left:20px">';
				foreach ( $p as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
		echo '<div class="pwiz-wiz__body">';
		self::step_body( $step );
		echo '</div>';
		self::footer( $step );
		echo '</form>';
	}

	private static function render_done() {
		$ready   = PWiz_Settings::ready();
		$missing = PWiz_Settings::missing();
		$done    = self::done();
		echo '<div class="pwiz-wiz__card pwiz-wiz__card--done">';
		if ( isset( $_GET['import'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$ok = 'ok' === sanitize_key( wp_unslash( $_GET['import'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' inline"><p>' . ( $ok ? 'Configuration imported.' : 'That text is not valid configuration. Nothing was changed.' ) . '</p></div>';
		}
		if ( $ready ) {
			echo '<div class="pwiz-bigcheck" aria-hidden="true">&#10003;</div>';
			echo '<h2 class="pwiz-wiz__title">' . ( $done ? 'You are all set' : 'All the required information is in' ) . '</h2>';
			echo '<p class="pwiz-wiz__intro">Your quote form is ready. Everything you entered can be changed any time under <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings' ) ) . '">Settings</a>.</p>';
			if ( ! $done ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pwiz_setup_save"><input type="hidden" name="step" value="done"><input type="hidden" name="go" value="finish">';
				wp_nonce_field( 'pwiz_setup_save' );
				echo '<p><button type="submit" class="button button-primary button-hero">Finish setup</button></p></form>';
			}
		} else {
			echo '<h2 class="pwiz-wiz__title">Almost there</h2><p class="pwiz-wiz__intro">A few things are still needed before visitors can see your quote form:</p><ul class="pwiz-todo">';
			foreach ( $missing as $label ) {
				echo '<li><a href="' . esc_url( self::url( array( 'step' => self::step_for_missing( $label ) ) ) ) . '">' . esc_html( $label ) . '</a></li>';
			}
			echo '</ul>';
		}
		if ( $ready ) {
			$links = array();
			foreach ( array( 'pwiz_page_id' => 'Open your quote page', 'pwiz_page_id_biz' => 'Open your bid page' ) as $opt => $text ) {
				if ( self::page_exists( $opt ) ) {
					$links[] = '<a href="' . esc_url( get_permalink( (int) get_option( $opt ) ) ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
				}
			}
			echo '<div class="pwiz-next"><h3>What to do next</h3><ul>';
			echo '<li><strong>Try your form.</strong> ' . ( $links ? implode( ' or ', $links ) . ' and send yourself a test request.' : 'Add <code>[washprowizard]</code> to a page and send yourself a test request.' ) . ' The quote goes to your email, so nothing reaches a customer until you send it.</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- the links are escaped above.
			echo '<li><strong>Watch it work.</strong> The <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=' . PWiz_Dashboard::SLUG ) ) . '">Dashboard</a> shows every request, where it came from and what happened to it. You can make it your start screen from there.</li>';
			if ( ! PWiz_Form::ga_on() ) {
				echo '<li><strong>See it in Google Analytics.</strong> Tick <em>Send form and call events to my Google Analytics</em> in <a href="' . esc_url( admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings&tab=analytics' ) ) . '">Settings, Analytics and tracking</a>, so form steps and finished requests show up in Google Analytics and can count as Google Ads conversions.</li>';
			}
			echo '<li><strong>Learn the rest.</strong> The <a href="' . esc_url( PWiz_AdminUI::help_url() ) . '" target="_blank" rel="noopener">help pages</a> walk through quotes, bids and reports.</li>';
			echo '</ul></div>';
		}
		echo '<p><a href="' . esc_url( self::url( array( 'step' => 'business' ) ) ) . '">Go back through the steps</a></p>';
		echo '<details class="pwiz-adv"><summary>Advanced: copy this setup to another site</summary><p>Prices, rules and messages are included. API keys are never exported.</p>';
		echo '<textarea readonly rows="8" class="large-text code" onfocus="this.select()">' . esc_textarea( self::export_json() ) . '</textarea>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px"><input type="hidden" name="action" value="pwiz_import">';
		wp_nonce_field( 'pwiz_import' );
		echo '<p><label for="pwiz_config"><strong>Import</strong>: paste configuration from another site</label></p><textarea id="pwiz_config" name="config" rows="5" class="large-text code"></textarea>';
		submit_button( 'Import configuration', 'secondary', 'submit', false );
		echo '</form></details></div>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$step = self::current_step();
		echo '<div class="wrap pwiz-wiz"><h1>Set up WashProWizard</h1>';
		if ( isset( $_GET['incomplete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-warning"><p>Saved, but setup is not finished yet. See what is still needed below.</p></div>';
		}
		if ( isset( $_GET['finished'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>Setup finished. Your quote form is ready.</p></div>';
		}
		self::stepper( $step );
		if ( 'done' === $step ) {
			self::render_done();
		} else {
			self::render_step( $step );
		}
		if ( ! self::done() ) {
			echo '<p class="pwiz-quit"><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pwiz_setup_skip' ), 'pwiz_setup_skip' ) ) . '">Quit setup</a> <span class="description">You can finish it later under WashProWizard, Setup. Everything stays editable under Settings.</span></p>';
		}
		echo '</div>';
	}
}
