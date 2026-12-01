<?php
defined( 'ABSPATH' ) || exit;

/**
 * Forms inside the quote screen.
 *
 * WordPress wraps the whole edit screen in its own form, and a browser does not allow a form inside a form: the inner
 * form tag is dropped, so a button meant for the plugin submits WordPress's own form instead (and a stray closing tag can
 * close WordPress's form early). To keep one <form> per action without nesting, the boxes on the quote screen are drawn
 * with their forms taken out: each control is attached to an empty form printed at the bottom of the page, outside
 * WordPress's form, using the standard HTML "form" attribute.
 */
class PWiz_AdminForms {

	private static $forms = array();

	public static function init() {
		add_action( 'admin_footer', array( __CLASS__, 'print_forms' ) );
	}

	/** A meta box callback that draws $callback with its forms taken out. */
	public static function box( $callback ) {
		return function () use ( $callback ) {
			ob_start();
			call_user_func_array( $callback, func_get_args() );
			echo self::detach( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- the box's own, already escaped markup; only form tags are moved.
		};
	}

	/**
	 * Replace each <form>...</form> with its contents, every control attached to a form printed later.
	 *
	 * @param string $html markup that may contain forms (none of them nested in each other)
	 * @return string markup with no form tags
	 */
	public static function detach( $html ) {
		$html = (string) $html;
		if ( false === stripos( $html, '<form' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'#<form\b([^>]*)>(.*?)</form>#is',
			function ( $m ) {
				$attr = function ( $name ) use ( $m ) {
					return preg_match( '#\s' . $name . '\s*=\s*(["\'])(.*?)\1#is', ' ' . $m[1], $x ) ? html_entity_decode( $x[2], ENT_QUOTES ) : '';
				};
				$id = 'pwiz-form-' . ( count( self::$forms ) + 1 );
				self::$forms[ $id ] = array(
					'method'  => 'get' === strtolower( $attr( 'method' ) ) ? 'get' : 'post',
					'action'  => $attr( 'action' ),
					'enctype' => $attr( 'enctype' ),
				);
				$inner = preg_replace( '#<(input|select|textarea|button)\b(?![^>]*\sform\s*=)#i', '<$1 form="' . $id . '"', $m[2] );
				$style = $attr( 'style' );
				return '<div class="pwiz-formblock"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>' . $inner . '</div>';
			},
			$html
		);
	}

	/** The empty forms that the controls above are attached to. Printed after WordPress's own form has closed. */
	public static function print_forms() {
		foreach ( self::$forms as $id => $f ) {
			echo '<form id="' . esc_attr( $id ) . '" method="' . esc_attr( $f['method'] ) . '" action="' . esc_url( $f['action'] ) . '"' . ( '' !== $f['enctype'] ? ' enctype="' . esc_attr( $f['enctype'] ) . '"' : '' ) . '></form>' . "\n";
		}
		self::$forms = array();
	}

	/** For tests. */
	public static function pending() {
		return self::$forms;
	}
}
