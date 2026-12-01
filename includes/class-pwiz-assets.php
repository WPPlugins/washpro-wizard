<?php
defined( 'ABSPATH' ) || exit;

/**
 * One place for every stylesheet and script the plugin adds outside the quote form.
 *
 * Everything goes through WordPress's enqueue functions:
 * - css() registers an inline-only style handle and attaches the CSS with wp_add_inline_style().
 * - js() enqueues a script file from assets/ with wp_enqueue_script().
 * On admin screens WordPress prints them itself. The private owner and customer pages (PWiz_Actions::page()) are
 * stand-alone pages, so they print exactly these handles with wp_print_styles() and wp_print_scripts().
 */
class PWiz_Assets {

	/** @var array<string,bool> Style handles added on this request. */
	private static $styles = array();

	/** @var array<string,bool> Script handles added on this request. */
	private static $scripts = array();

	/**
	 * Adds CSS under the handle "pwiz-{$key}". Calling it again with the same key adds nothing.
	 *
	 * @return string Always empty, so callers that build HTML strings can drop it in where a style tag used to be.
	 */
	public static function css( $key, $css ) {
		$handle = 'pwiz-' . sanitize_key( $key );
		if ( isset( self::$styles[ $handle ] ) ) {
			return '';
		}
		self::$styles[ $handle ] = true;
		wp_register_style( $handle, false, array(), PWIZ_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, (string) $css );
		return '';
	}

	/**
	 * Enqueues assets/{$file} under the handle "pwiz-{$key}", in the footer, with defer.
	 *
	 * @return string Always empty (see css()).
	 */
	public static function js( $key, $file ) {
		$handle = 'pwiz-' . sanitize_key( $key );
		if ( isset( self::$scripts[ $handle ] ) ) {
			return '';
		}
		self::$scripts[ $handle ] = true;
		wp_register_script( $handle, PWIZ_URL . 'assets/' . $file, array(), PWIZ_VERSION . '-' . PWIZ_BUILD, true );
		if ( function_exists( 'wp_script_add_data' ) ) {
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
		wp_enqueue_script( $handle );
		return '';
	}

	/** Prints the styles added so far (for the stand-alone pages, inside head). */
	public static function print_styles() {
		if ( self::$styles ) {
			// The page's own base styles first, so styles added by the page body keep the last word, as before.
			$handles = array_keys( self::$styles );
			usort(
				$handles,
				function ( $a, $b ) {
					return ( 'pwiz-page' === $b ) - ( 'pwiz-page' === $a );
				}
			);
			wp_print_styles( $handles );
		}
	}

	/** Prints the scripts added so far (for the stand-alone pages, before the closing body tag). */
	public static function print_scripts() {
		if ( self::$scripts ) {
			wp_print_scripts( array_keys( self::$scripts ) );
		}
	}
}
