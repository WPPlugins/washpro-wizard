<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugs WashProWizard into WordPress's built-in privacy tools (Tools > Export Personal Data and Erase Personal Data)
 * and adds suggested wording for the shop owner's privacy policy (Settings > Privacy > Policy Guide).
 *
 * A customer is found by the email address on their quote requests.
 * Erasing deletes the requests, except accepted or won quotes, which are kept as business records and reported as
 * kept so the owner can decide what the law requires them to retain.
 */
class PWiz_Privacy {

	const PER_PAGE = 50;

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['washprowizard'] = array(
			'exporter_friendly_name' => 'WashProWizard quote requests',
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['washprowizard'] = array(
			'eraser_friendly_name' => 'WashProWizard quote requests',
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/** @return int[] Quote ids for this email address, one page at a time. */
	public static function find( $email, $page ) {
		$email = sanitize_email( $email );
		if ( '' === $email ) {
			return array();
		}
		return (array) get_posts(
			array(
				'post_type'      => 'pwiz_quote',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, (int) $page ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => '_pwiz_email', 'value' => $email, 'compare' => '=' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only privacy tool, one page at a time.
			)
		);
	}

	private static function when( $ts ) {
		return (int) $ts > 0 ? wp_date( 'Y-m-d H:i', (int) $ts ) : '';
	}

	public static function export( $email, $page = 1 ) {
		$ids  = self::find( $email, $page );
		$data = array();
		foreach ( $ids as $id ) {
			$q       = PWiz_CPT::data( $id );
			$consent = get_post_meta( $id, '_pwiz_consent', true );
			$consent = is_array( $consent ) ? $consent : array();
			$com     = get_post_meta( $id, '_pwiz_commercial', true );
			$services = array();
			foreach ( $q['items'] as $it ) {
				$services[] = (string) ( $it['label'] ?? '' );
			}
			$rows = array(
				array( 'name' => 'Name', 'value' => $q['name'] ),
				array( 'name' => 'Email', 'value' => $q['email'] ),
				array( 'name' => 'Phone', 'value' => $q['phone'] ),
				array( 'name' => 'Property address', 'value' => $q['address'] ),
				array( 'name' => 'Services', 'value' => implode( '; ', array_filter( $services ) ) ),
				array( 'name' => 'Status', 'value' => PWiz_CPT::statuses()[ $q['status'] ] ?? $q['status'] ),
				array( 'name' => 'Submitted', 'value' => (string) get_post_field( 'post_date', $id ) ),
				array( 'name' => 'Agreed to be contacted', 'value' => self::when( $consent['time'] ?? 0 ) ),
				array( 'name' => 'Agreement recorded from IP address', 'value' => (string) ( $consent['ip'] ?? '' ) ),
			);
			if ( is_array( $com ) && ! empty( $com['company'] ) ) {
				$rows[] = array( 'name' => 'Company', 'value' => (string) $com['company'] );
			}
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'landing_url', 'referrer' ) as $k ) {
				if ( ! empty( $q['attr'][ $k ] ) ) {
					$rows[] = array( 'name' => 'Came from (' . $k . ')', 'value' => (string) $q['attr'][ $k ] );
				}
			}
			foreach ( $q['audit'] as $n => $a ) {
				$rows[] = array(
					'name'  => 'Activity ' . ( $n + 1 ),
					'value' => self::when( $a['t'] ?? 0 ) . ': ' . ( $a['e'] ?? '' ) . ( ! empty( $a['ip'] ) ? ' (IP address ' . $a['ip'] . ')' : '' ),
				);
			}
			$data[] = array(
				'group_id'          => 'washprowizard_quotes',
				'group_label'       => 'Quote requests',
				'group_description' => 'Quote requests made through this website.',
				'item_id'           => 'washprowizard-quote-' . $id,
				'data'              => array_values( array_filter( $rows, function ( $r ) {
					return '' !== (string) $r['value'];
				} ) ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$ids      = self::find( $email, 1 ); // Always page 1: erased items leave the list, kept items are skipped below.
		$removed  = false;
		$retained = false;
		$messages = array();
		$kept     = (array) apply_filters( 'pwiz_privacy_keep_statuses', array( 'accepted', 'won' ) );
		foreach ( $ids as $id ) {
			$status = (string) get_post_meta( $id, '_pwiz_status', true );
			if ( in_array( $status, $kept, true ) ) {
				$retained   = true;
				$messages[] = 'Quote #' . $id . ' was kept because an accepted quote can be a company record. Delete it from the Quotes screen if you are not required to keep it.';
				continue;
			}
			if ( wp_delete_post( $id, true ) ) {
				$removed = true;
			}
		}
		// Done when nothing more can be erased on the next pass: nothing was removed this time.
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => ! $removed,
		);
	}

	/** Suggested wording, shown under Settings > Privacy > Policy Guide. */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h3>Quote requests</h3>';
		$text .= '<p>When you ask for a quote through our website, we collect your name, email address, phone number, the address of the property, the services you choose and any details you give. If you add a photo or a note, we keep it with your request (photos are stored in this website\'s media library). We also record when you agreed to be contacted, your IP address and browser details, and, if you arrived from an ad or link, the campaign details in that link. We use this to prepare and send your quote and to follow up with you about it.</p>';
		$text .= '<h3>Address suggestions</h3>';
		$text .= '<p>While someone types a property address into our quote form, the letters they have typed are sent through this website to an address search service, which sends back matching addresses. By default this is the Photon search service run by komoot, which uses OpenStreetMap data (photon.komoot.io). Only the letters typed are sent. The service does not receive the visitor\'s name, email, phone number or browser details, because the request is made by this website, not by the visitor\'s browser. [If you chose a different service in WashProWizard > Settings, name it here. If you turned address suggestions off, delete this section.]</p>';
		$text .= '<h3>Where visitors came from</h3>';
		$text .= '<p>If someone arrives from an advertisement or a tagged link, our website keeps the campaign details in the link (such as utm_source and gclid), and the page they first arrived on, in that visitor\'s browser tab until they close it. No cookie is used for this, and nothing is sent anywhere by it. If they ask us for a quote, those details are saved with the request so we know which advertisement or link brought them. [If you turned off Remember ad click details in WashProWizard > Settings, delete this section.]</p>';
		$text .= '<h3>Where it is stored and who can see it</h3>';
		$text .= '<p>Quote requests are stored on this website and are visible only to the people who run it. [If you use a webhook, Housecall Pro or Google Analytics with WashProWizard, name them here: details are also sent to them.]</p>';
		$text .= '<h3>How long we keep it</h3>';
		$text .= '<p>[State how long you keep quote requests, and when you delete them.] You can ask us to show you or delete what we hold about you.</p>';
		$text = (string) apply_filters( 'pwiz_privacy_policy_text', $text ); // Add-ons insert their own sections.
		wp_add_privacy_policy_content( 'WashProWizard', wp_kses_post( wpautop( $text, false ) ) );
	}
}
