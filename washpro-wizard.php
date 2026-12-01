<?php
/**
 * Plugin Name:       WashPro Wizard
 * Description:       Turn website visitors into priced quote requests for pressure washing. Customers give an address and choose services, you size the property from one email, your own prices fill in, and you approve every quote.
 * Version:           0.5.15
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Why People Click
 * Author URI:        https://washprowizard.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       washpro-wizard
 *
 * Publisher: Why People Click, LLC.
 */

defined( 'ABSPATH' ) || exit;

/*
 * Moving from the old folder "washprowizard" to "washpro-wizard" (0.5.0). Settings and quotes live in the database,
 * so they carry over. If the old copy is still active, it has already loaded: stop here, switch the old copy off,
 * and let this copy run from the next page load. Nothing is deleted.
 */
if ( defined( 'PWIZ_VERSION' ) && ! function_exists( 'pwiz_fs' ) ) {
	if ( is_admin() && function_exists( 'deactivate_plugins' ) ) {
		deactivate_plugins( 'washprowizard/washprowizard.php', true );
	}
	return;
}

if ( function_exists( 'pwiz_fs' ) ) {
	// The other edition (Free or Premium) is already loaded. Freemius switches to the right one.
	pwiz_fs()->set_basename( false, __FILE__ );
	return;
}

if ( ! function_exists( 'pwiz_fs' ) ) {
	/**
	 * Freemius (licensing, updates for Premium, and the optional usage opt-in). Public values only: the secret key is
	 * never in this plugin. In the free build nothing is sent to Freemius unless the site owner opts in.
	 */
	function pwiz_fs() {
		global $pwiz_fs;
		if ( ! isset( $pwiz_fs ) ) {
			require_once __DIR__ . '/vendor/freemius/start.php';
			$pwiz_fs = fs_dynamic_init(
				array(
					'id'                  => '42996',
					'slug'                => 'washpro-wizard',
					'premium_slug'        => 'washpro-wizard-premium',
					'type'                => 'plugin',
					'public_key'          => 'pk_806e04727eee27ddc969f2cae133b',
					'is_premium'          => false,
					'premium_suffix'      => 'Premium',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'menu'                => array(
						'slug'       => 'edit.php?post_type=pwiz_quote',
						'first-path' => 'edit.php?post_type=pwiz_quote&page=washprowizard-setup',
						'contact'    => false,
						'support'    => false,
					),
				)
			);
		}
		return $pwiz_fs;
	}
	pwiz_fs();

	/**
	 * Runs when the plugin is deleted from the Plugins screen (Freemius "after_uninstall"; replaces uninstall.php in 0.5.1).
	 * Customer records, settings and the funnel counter are removed only if the owner ticked
	 * "Delete all WashProWizard data" in Settings. Otherwise only scheduled tasks are cleared, so a reinstall keeps everything.
	 * Nothing at all is touched while another WashPro Wizard copy is still installed (0.5.11).
	 */
	function pwiz_fs_uninstall_cleanup() {
		// 0.5.11: Free, Premium and older copies share the same quotes, settings and scheduled tasks. While another copy is
		// still installed (the copy being deleted is still on disk at this point, so more than one means another remains),
		// touch nothing, even with "Delete all data" ticked.
		if ( class_exists( 'PWiz_Copies' ) && count( PWiz_Copies::installed() ) > 1 ) {
			return;
		}
		wp_clear_scheduled_hook( 'pwiz_purge_events' );
		wp_unschedule_hook( 'pwiz_webhook_send' );
		wp_clear_scheduled_hook( 'pwiz_scheduled_export' );
		wp_clear_scheduled_hook( 'pwiz_photo_purge' );
		delete_option( 'pwiz_last_export_ts' );

		$pwiz_settings = get_option( 'pwiz_settings', array() );
		if ( empty( $pwiz_settings['delete_data'] ) ) {
			return;
		}

		$pwiz_ids = get_posts(
			array(
				'post_type'     => 'pwiz_quote',
				'post_status'   => 'any',
				'fields'        => 'ids',
				'nopaging'      => true,
				'no_found_rows' => true,
			)
		);
		foreach ( $pwiz_ids as $pwiz_id ) {
			wp_delete_post( $pwiz_id, true );
		}

		// Customer photos (0.5.3) live in the media library: remove the ones sent with quotes and any never sent.
		$pwiz_photos_ids = get_posts(
			array(
				'post_type'     => 'attachment',
				'post_status'   => 'any',
				'fields'        => 'ids',
				'nopaging'      => true,
				'no_found_rows' => true,
				'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- runs once, on delete.
					'relation' => 'OR',
					array( 'key' => '_pwiz_photo_for', 'compare' => 'EXISTS' ),
					array( 'key' => '_pwiz_photo_pending', 'compare' => 'EXISTS' ),
				),
			)
		);
		foreach ( $pwiz_photos_ids as $pwiz_aid ) {
			wp_delete_attachment( $pwiz_aid, true );
		}

		// Photo reports are files, not database rows, so they are removed here too.
		$pwiz_upload = wp_upload_dir();
		$pwiz_photos = trailingslashit( $pwiz_upload['basedir'] ) . 'washprowizard-photos';
		if ( is_dir( $pwiz_photos ) ) {
			$pwiz_items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pwiz_photos, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $pwiz_items as $pwiz_item ) {
				if ( $pwiz_item->isDir() ) {
					rmdir( $pwiz_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing our own folder.
				} else {
					wp_delete_file( $pwiz_item->getPathname() );
				}
			}
			rmdir( $pwiz_photos ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pwiz_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( array( 'pwiz_settings', 'pwiz_setup_done', 'pwiz_page_id', 'pwiz_db_version', 'pwiz_events_since', 'pwiz_review', 'pwiz_installed_at', 'pwiz_sg_usage', 'pwiz_page_id_biz', 'pwiz_setup_step', 'pwiz_setup_seen', 'pwiz_setup_services', 'pwiz_suggest_optin_v050', 'pwiz_rentcast_usage' ) as $pwiz_option ) {
			delete_option( $pwiz_option );
		}

		delete_metadata( 'user', 0, 'pwiz_upsell_hidden', '', true );
	}
	pwiz_fs()->add_action( 'after_uninstall', 'pwiz_fs_uninstall_cleanup' );
	do_action( 'pwiz_fs_loaded' );
}


define( 'PWIZ_VERSION', '0.5.15' );
define( 'PWIZ_BUILD', '20261117.1' ); // Changes with every build, so the build can be told apart even when the version number is the same.
define( 'PWIZ_EDITION', file_exists( plugin_dir_path( __FILE__ ) . 'includes/class-pwiz-license__premium_only.php' ) ? 'Premium' : 'Free' );
define( 'PWIZ_FILE', __FILE__ );
define( 'PWIZ_DIR', plugin_dir_path( __FILE__ ) );
define( 'PWIZ_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'assets', 'input', 'settings', 'pricing', 'tokens', 'ga4', 'mailer', 'cpt', 'form', 'style', 'actions', 'privacy', 'setup', 'events', 'commercial', 'bid', 'bidproperties', 'sizing', 'export', 'dashboard', 'homescreen', 'adminui', 'suggest', 'reviews', 'mailcheck', 'notices', 'help', 'upsell', 'review', 'adminforms', 'vcard', 'home', 'copies' ) as $pwiz_file ) {
	require_once PWIZ_DIR . 'includes/class-pwiz-' . $pwiz_file . '.php';
}

// Premium-only code. The free build is packaged without any file ending in __premium_only,
// so the free plugin never finds these files. In Premium each feature still starts only when
// Freemius reports an active license (see PWiz_License::licensed()).
foreach ( array( 'license', 'followup', 'style-premium', 'imagery', 'datatools', 'pdf', 'multiproperty', 'photos', 'booking', 'suggest-premium', 'reviews-premium', 'sqft-premium', 'stories-premium', 'rentcast', 'bonuses', 'webhook', 'hcp', 'ga4-server' ) as $pwiz_premium ) {
	$pwiz_premium_file = PWIZ_DIR . 'includes/class-pwiz-' . $pwiz_premium . '__premium_only.php';
	if ( file_exists( $pwiz_premium_file ) ) {
		require_once $pwiz_premium_file;
	}
}

register_activation_hook( __FILE__, array( 'PWiz_Setup', 'activate' ) );
register_activation_hook( __FILE__, array( 'PWiz_Events', 'install' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'pwiz_purge_events' );
		wp_unschedule_hook( 'pwiz_webhook_send' );
		wp_clear_scheduled_hook( 'pwiz_scheduled_export' );
		wp_clear_scheduled_hook( 'pwiz_photo_purge' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		PWiz_Settings::init();
		PWiz_CPT::init();
		PWiz_Form::init();
		PWiz_Actions::init();
		PWiz_Privacy::init();
		PWiz_Setup::init();
		PWiz_Events::init();
		PWiz_Bid::init();
		PWiz_BidProperties::init();
		PWiz_Sizing::init();
		PWiz_Export::init();
		PWiz_Dashboard::init();
		PWiz_HomeScreen::init();
		PWiz_AdminUI::init();
		PWiz_Suggest::init();
		PWiz_MailCheck::init();
		PWiz_GA4::init();
		PWiz_Notices::init();
		PWiz_Help::init();
		PWiz_Copies::init();
		add_action( 'wp_enqueue_scripts', array( 'PWiz_Form', 'capture_script' ) );
		PWiz_AdminForms::init();
		PWiz_VCard::init();
		PWiz_Home::init();
		PWiz_Upsell::init();
		PWiz_Review::init();
		if ( class_exists( 'PWiz_License' ) ) {
			PWiz_License::init();
		}
		// One gate for every Premium feature: only start them when the Premium build is licensed.
		$pwiz_pro = class_exists( 'PWiz_License' ) && PWiz_License::licensed();
		if ( $pwiz_pro && class_exists( 'PWiz_SuggestPro' ) ) {
			PWiz_SuggestPro::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_ReviewsPro' ) ) {
			PWiz_ReviewsPro::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Sqft' ) ) {
			PWiz_Sqft::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_StoriesFlat' ) ) {
			PWiz_StoriesFlat::init();
		}
		if ( class_exists( 'PWiz_RentCast' ) ) {
			PWiz_RentCast::init(); // Adds its settings either way; looks nothing up without an active license.
		}
		// Premium only (0.5.12): Housecall Pro and the webhook (Zapier, Make, Jobber). Settings show either way; nothing is sent without an active license.
		if ( class_exists( 'PWiz_Webhook' ) ) {
			PWiz_Webhook::init();
		}
		if ( class_exists( 'PWiz_HCP' ) ) {
			PWiz_HCP::init();
		}
		if ( class_exists( 'PWiz_GA4_Server' ) ) {
			PWiz_GA4_Server::init(); // Premium (0.5.15): server-side Analytics events. Settings show either way; nothing is sent without an active license.
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Followup' ) ) {
			PWiz_Followup::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_StylePremium' ) ) {
			PWiz_StylePremium::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Imagery' ) ) {
			PWiz_Imagery::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_DataTools' ) ) {
			PWiz_DataTools::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_ProposalPdf' ) ) {
			PWiz_ProposalPdf::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_MultiProperty' ) ) {
			PWiz_MultiProperty::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Photos' ) ) {
			PWiz_Photos::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Booking' ) ) {
			PWiz_Booking::init();
		}
		if ( $pwiz_pro && class_exists( 'PWiz_Bonuses' ) ) {
			PWiz_Bonuses::init();
		}
		PWiz_Mailer::init();
	}
);

/** The Plugins list shows the build next to the version, so an installed copy can be matched to a release note. */
add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( plugin_basename( PWIZ_FILE ) === $file ) {
			$links[] = esc_html( 'Build ' . PWIZ_BUILD . ' (' . PWIZ_EDITION . ')' );
		}
		return $links;
	},
	10,
	2
);
