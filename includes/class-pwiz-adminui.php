<?php
defined( 'ABSPATH' ) || exit;

/**
 * The WashProWizard admin look: a branded band across the top of every WashProWizard screen, and one stylesheet (assets/admin.css)
 * that carries the washprowizard.com design (navy, cobalt and cyan, white cards, pill buttons) into the plugin's screens.
 * It loads only on WashProWizard screens, so nothing else in WordPress changes.
 */
class PWiz_AdminUI {

	/** The brand W as a menu icon (filled shape, so WordPress recolors it to match the admin color scheme). */
	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZD0iTTAuNzIsMi44OCBMNS43NSwxNy45NyBMMTAuMDAsOS40NyBMMTQuMjUsMTcuOTcgTDE5LjI4LDIuODggTDE2LjcyLDIuMDIgTDEzLjc1LDEwLjkzIEwxMC4wMCwzLjQzIEw2LjI1LDEwLjkzIEwzLjI4LDIuMDIgWiIvPjwvc3ZnPg==';

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'band' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'optin_first' ) );
		if ( function_exists( 'pwiz_fs' ) ) {
			pwiz_fs()->add_filter( 'connect_message', array( __CLASS__, 'connect_message' ), 10, 1 );
		}
	}

	/**
	 * Until the owner makes the one-time Freemius choice, Freemius keeps the plugin's screens closed, so a bookmark, an email
	 * link or a Return to Dashboard button would end on "Sorry, you are not allowed to access this page." Send the owner to
	 * the choice screen instead. Other access problems are left to WordPress.
	 */
	public static function optin_first() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only reads which screen was asked for.
		if ( 0 !== strpos( $page, 'washprowizard-' ) && 0 !== strpos( $page, 'washpro-wizard' ) ) {
			return;
		}
		if ( ! function_exists( 'pwiz_fs' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$fs = pwiz_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'is_activation_mode' ) && $fs->is_activation_mode() ) {
			wp_safe_redirect( $fs->get_activation_url() );
			exit;
		}
	}

	/** Plain wording on the one-time choice screen (the free plugin; Premium shows the license screen instead). */
	public static function connect_message( $message ) {
		return esc_html__( 'One quick choice before you start. Allow & Continue shares basic site details with us (through Freemius) so we can email you security and feature updates. Skip works just as well: every feature of the plugin works the same, and nothing is sent.', 'washpro-wizard' );
	}

	/** Is this one of our screens? (quotes list, a quote, dashboard, settings, export, setup, schedule) */
	public static function is_ours() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, 'pwiz_quote' );
	}

	public static function enqueue() {
		if ( self::is_ours() ) {
			wp_enqueue_style( 'pwiz-admin', PWIZ_URL . 'assets/admin.css', array(), PWIZ_VERSION . '-' . PWIZ_BUILD );
		}
	}

	public static function body_class( $classes ) {
		return self::is_ours() ? trim( (string) $classes . ' pwiz-ui' ) : $classes;
	}

	public static function is_premium() {
		return class_exists( 'PWiz_License' ) && PWiz_License::licensed();
	}

	public static function help_url() {
		return (string) apply_filters( 'pwiz_docs_url', defined( 'PWIZ_DOCS_URL' ) ? PWIZ_DOCS_URL : PWiz_Help::url() );
	}

	/** The mark: two strokes of the W, the second in the light accent (same as the website header). */
	private static function mark() {
		return '<svg viewBox="0 0 100 90" aria-hidden="true" focusable="false"><g fill="none" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"><path d="M10 14 L30 76 L50 48" stroke="#FFFFFF"/><path d="M50 48 L70 76 L90 14" stroke="#5FD4F0"/></g></svg>';
	}

	public static function band() {
		if ( ! self::is_ours() ) {
			return;
		}
		$premium = self::is_premium();
		$dash    = admin_url( 'edit.php?post_type=pwiz_quote&page=' . PWiz_Dashboard::SLUG );
		$h       = '<div class="pwiz-band" role="region" aria-label="WashProWizard"><div class="pwiz-band__in">';
		$h      .= '<a class="pwiz-brand" href="' . esc_url( $dash ) . '">' . self::mark() . '<span><b>WashPro</b>Wizard</span></a>';
		$h      .= '<span class="pwiz-plan' . ( $premium ? ' pwiz-plan--premium' : '' ) . '">' . ( $premium ? 'Premium' : 'Free' ) . '</span>';
		$h      .= '<span class="pwiz-ver" title="Version and build of this copy of the plugin">v' . esc_html( PWIZ_VERSION ) . ' &middot; build ' . esc_html( PWIZ_BUILD ) . '</span>';
		$h      .= '<span class="pwiz-band__sp"></span>';
		$h      .= '<a class="pwiz-band__link" href="' . esc_url( self::help_url() ) . '">Help</a>';
		if ( ! $premium && class_exists( 'PWiz_Upsell' ) && ! PWiz_Upsell::hidden() ) {
			$h .= '<a class="pwiz-band__cta" href="' . esc_url( PWiz_Upsell::upgrade_url( 'band' ) ) . '" target="_blank" rel="noopener">See Premium</a>';
		}
		$h .= '</div></div>';
		echo $h; // phpcs:ignore WordPress.Security.EscapeOutput -- every value is escaped above; the mark is a fixed string.
	}
}
