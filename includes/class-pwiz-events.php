<?php
defined( 'ABSPATH' ) || exit;

/**
 * Anonymous funnel step counter, used only for the Dashboard.
 *
 * Stores a random per-visit ID and the furthest steps that visit reached. No IP address, name, email or
 * any other personal data, and nothing links a visit to a quote. Rows are deleted after 180 days.
 */
class PWiz_Events {

	const DB_VERSION = '1';
	const STEPS      = array( 'view', 'start', 'address', 'details', 'home', 'drive', 'patio', 'extra', 'c_who', 'c_prop', 'c_scope', 'c_need', 'contact', 'call' );

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pwiz_events';
	}

	public static function init() {
		self::maybe_install();
		add_action( 'pwiz_purge_events', array( __CLASS__, 'purge' ) );
		if ( ! wp_next_scheduled( 'pwiz_purge_events' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pwiz_purge_events' );
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sid char(20) NOT NULL,
			step varchar(12) NOT NULL,
			ctype varchar(12) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY sid_step (sid,step),
			KEY created (created)
		) {$charset};"
		);
		update_option( 'pwiz_db_version', self::DB_VERSION );
		if ( ! get_option( 'pwiz_events_since' ) ) {
			update_option( 'pwiz_events_since', time() );
		}
	}

	public static function maybe_install() {
		if ( get_option( 'pwiz_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/** Record that a visit reached a step. Safe to call repeatedly: each (visit, step) is stored once. */
	public static function record( $sid, $step, $ctype ) {
		global $wpdb;
		if ( ! is_string( $sid ) || ! preg_match( '/^[a-f0-9]{16,20}$/', $sid ) || ! in_array( $step, self::STEPS, true ) ) {
			return false;
		}
		$ctype = in_array( $ctype, array( 'residential', 'commercial' ), true ) ? $ctype : '';
		$t     = self::table();
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (sid, step, ctype, created) VALUES (%s, %s, %s, %s)", $sid, $step, $ctype, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $ctype ) {
			// Once the visitor says residential or commercial, earlier steps of the same visit take that label.
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET ctype = %s WHERE sid = %s AND ctype = ''", $ctype, $sid ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return true;
	}

	/** @return array step => number of visits that reached it, since $from_ts (optionally for one visitor type). */
	public static function counts( $from_ts, $ctype = '' ) {
		global $wpdb;
		$t    = self::table();
		$from = gmdate( 'Y-m-d H:i:s', (int) $from_ts );
		if ( $ctype ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT step, COUNT(*) AS c FROM {$t} WHERE created >= %s AND ctype = %s GROUP BY step", $from, $ctype ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT step, COUNT(*) AS c FROM {$t} WHERE created >= %s GROUP BY step", $from ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['step'] ] = (int) $r['c'];
		}
		return $out;
	}

	/** Visits that reached any one of the given steps. */
	public static function union_count( array $steps, $from_ts, $ctype = '' ) {
		global $wpdb;
		$t    = self::table();
		$from = gmdate( 'Y-m-d H:i:s', (int) $from_ts );
		$in   = implode( ',', array_fill( 0, count( $steps ), '%s' ) );
		$args = array_merge( array( $from ), $steps );
		$sql  = "SELECT COUNT(DISTINCT sid) FROM {$t} WHERE created >= %s AND step IN ({$in})";
		if ( $ctype ) {
			$sql   .= ' AND ctype = %s';
			$args[] = $ctype;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function purge() {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
