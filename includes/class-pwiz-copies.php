<?php
defined( 'ABSPATH' ) || exit;

/**
 * More than one copy of WashPro Wizard on a site (0.5.11).
 * Free, Premium and the old "washprowizard" folder all keep their quotes and settings in the same place, so deleting any copy
 * with "Delete all WashProWizard data" ticked erases the data every copy uses. This class finds the installed copies and warns
 * on the Plugins screen; pwiz_fs_uninstall_cleanup() also skips the wipe while another copy is still installed.
 * Copy approved by Rob on 11/08/2026.
 */
class PWiz_Copies {

	/** Folders a WashPro Wizard copy has used, and the main file names. */
	const FOLDERS = array( 'washpro-wizard', 'washpro-wizard-premium', 'washprowizard' );
	const FILES   = array( 'washpro-wizard.php', 'washprowizard.php' );

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'after_plugin_row', array( __CLASS__, 'row' ), 10, 1 );
	}

	/** True when this plugin basename (folder/file.php) is a WashPro Wizard copy. */
	public static function is_copy( $basename ) {
		$basename = (string) $basename;
		$dir      = dirname( $basename );
		$file     = basename( $basename );
		if ( '.' === $dir ) {
			return false;
		}
		return in_array( $dir, self::FOLDERS, true ) || in_array( $file, self::FILES, true );
	}

	/** Basenames of every installed copy, active or not. */
	public static function installed() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return array_values( array_filter( array_keys( (array) get_plugins() ), array( __CLASS__, 'is_copy' ) ) );
	}

	private static function settings_link() {
		return admin_url( 'edit.php?post_type=pwiz_quote&page=washprowizard-settings&tab=company#pwiz_delete_data' );
	}

	private static function on_plugins_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true );
	}

	private static function delete_data_on() {
		$s = get_option( 'pwiz_settings', array() );
		return ! empty( $s['delete_data'] );
	}

	/** Plugins screen: a warning when a second copy is installed. */
	public static function notice() {
		if ( ! current_user_can( 'delete_plugins' ) || ! self::on_plugins_screen() || count( self::installed() ) < 2 ) {
			return;
		}
		printf(
			'<div class="notice notice-warning pwiz-copies-notice"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( "You have more than one copy of WashPro Wizard installed. They share your quotes and settings. Keep 'Delete all data' off before deleting the extra copy." ),
			esc_url( self::settings_link() ),
			esc_html( 'Open Settings → Your data' )
		);
	}

	/** Plugins screen: a red line under each copy while "Delete all data" is on. */
	public static function row( $plugin_file ) {
		if ( ! self::is_copy( $plugin_file ) || ! self::delete_data_on() || ! current_user_can( 'delete_plugins' ) ) {
			return;
		}
		global $wp_list_table;
		$cols = ( $wp_list_table && method_exists( $wp_list_table, 'get_column_count' ) ) ? (int) $wp_list_table->get_column_count() : 4;
		printf(
			'<tr class="plugin-update-tr pwiz-copies-row"><td colspan="%d" class="plugin-update colspanchange"><div class="notice inline notice-error notice-alt"><p>%s <a href="%s">%s</a> %s</p></div></td></tr>',
			(int) $cols,
			esc_html( 'Deleting this plugin will erase all your quotes and settings. Turn this off in' ),
			esc_url( self::settings_link() ),
			esc_html( 'Settings → Your data' ),
			esc_html( 'to keep them.' )
		);
	}
}
