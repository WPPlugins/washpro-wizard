<?php
defined( 'ABSPATH' ) || exit;

class PWiz_CPT {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'manage_pwiz_quote_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_pwiz_quote_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'admin_post_pwiz_admin_send', array( __CLASS__, 'admin_send' ) );
		add_action( 'admin_post_pwiz_set_status', array( __CLASS__, 'set_lead_status' ) );
	}

	public static function statuses() {
		return array(
			'pending_review' => 'Pending review',
			'sent'           => 'Sent to customer',
			'accepted'       => 'Accepted',
			'declined'       => 'Declined',
			'contacted'      => 'Contacted',
			'won'            => 'Won',
			'lost'           => 'Lost',
		);
	}

	public static function register() {
		register_post_type(
			'pwiz_quote',
			array(
				'labels'       => array(
					'name'          => 'Quotes',
					'singular_name' => 'Quote',
					'menu_name'     => 'WashProWizard',
					'all_items'     => 'All quotes',
					'edit_item'     => 'Quote',
					'view_item'     => 'View quote',
					'search_items'  => 'Search quotes',
					'not_found'     => 'No quotes yet. They appear here when a customer asks for one.',
					'not_found_in_trash' => 'No quotes in the trash.',
				),
				'public'       => false,
				'show_ui'      => true,
				'menu_icon'    => PWiz_AdminUI::ICON,
				'supports'     => array( 'title' ),
				'map_meta_cap' => true,
				'capabilities' => array(
					'create_posts'           => 'do_not_allow',
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'delete_others_posts'    => 'manage_options',
				),
				'show_in_rest' => false, // Never expose customer records through the REST API.
			)
		);
	}

	public static function data( $id ) {
		$g = function ( $k ) use ( $id ) {
			return get_post_meta( $id, '_pwiz_' . $k, true );
		};
		return array(
			'id'      => (int) $id,
			'name'    => (string) $g( 'name' ),
			'email'   => (string) $g( 'email' ),
			'phone'   => (string) $g( 'phone' ),
			'address' => (string) $g( 'address' ),
			'items'   => self::arr( $g( 'items' ) ),
			'low'     => (float) $g( 'low' ),
			'high'    => (float) $g( 'high' ),
			'final'   => (float) $g( 'final' ),
			'note'    => (string) $g( 'note' ),
			'status'  => (string) $g( 'status' ),
			'attr'    => self::arr( $g( 'attribution' ) ),
			'audit'   => self::clean_audit( $g( 'audit' ) ),
		);
	}

	/** A stored value as a list. A value that was never saved comes back as an empty string, and (array) '' is a list holding one blank entry, which is not what is wanted. */
	public static function arr( $v ) {
		return is_array( $v ) ? $v : array();
	}

	/** The activity log, keeping only real entries. */
	public static function clean_audit( $v ) {
		return array_values( array_filter( self::arr( $v ), function ( $a ) {
			return is_array( $a ) && isset( $a['t'], $a['e'] );
		} ) );
	}

	public static function log( $id, $event ) {
		$audit   = self::clean_audit( get_post_meta( $id, '_pwiz_audit', true ) );
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '';
		$audit[] = array( 't' => time(), 'e' => $event, 'ip' => $ip, 'ua' => $ua );
		update_post_meta( $id, '_pwiz_audit', $audit );
	}

	public static function set_status( $id, $status, $event ) {
		update_post_meta( $id, '_pwiz_status', $status );
		self::log( $id, $event );
	}

	/* ---- Admin list ---- */

	public static function columns( $cols ) {
		return array(
			'cb'        => $cols['cb'],
			'title'     => 'Customer / address',
			'pwiz_status' => 'Status',
			'pwiz_total'  => 'Estimate / final',
			'pwiz_source' => 'Source',
			'date'      => 'Date',
		);
	}

	public static function column( $col, $id ) {
		$q = self::data( $id );
		if ( 'pwiz_status' === $col ) {
			echo '<span class="pwiz-tag pwiz-tag--' . esc_attr( sanitize_key( $q['status'] ) ) . '">' . esc_html( self::statuses()[ $q['status'] ] ?? $q['status'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- both values are escaped.
			if ( 'pending_review' === $q['status'] && PWiz_Home::needs_review( $id ) ) {
				echo '<br><span class="pwiz-tag pwiz-tag--review">Needs a quick call</span>';
			}
		} elseif ( 'pwiz_total' === $col ) {
			if ( $q['low'] || $q['high'] ) {
				echo esc_html( PWiz_Pricing::money( $q['low'] ) . '-' . PWiz_Pricing::money( $q['high'] ) );
			} else {
				$com = get_post_meta( $id, '_pwiz_commercial', true );
				echo is_array( $com ) ? esc_html( 'Call back (' . PWiz_Commercial::band_label( $com['band'] ?? '' ) . ' lead)' ) : 'Call back';
			}
			if ( in_array( $q['status'], array( 'sent', 'accepted' ), true ) ) {
				echo ' / <strong>' . esc_html( PWiz_Pricing::money( $q['final'] ) ) . '</strong>';
			}
		} elseif ( 'pwiz_source' === $col ) {
			echo esc_html( PWiz_Mailer::source_label( $q['attr'] ) );
		}
	}

	/* ---- Quote screen ---- */

	public static function meta_box() {
		add_meta_box( 'pwiz_details', 'Quote details', PWiz_AdminForms::box( array( __CLASS__, 'render_box' ) ), 'pwiz_quote', 'normal', 'high' );
	}

	public static function render_box( $post ) {
		$q = self::data( $post->ID );
		echo '<p><strong>' . esc_html( $q['name'] ) . '</strong> &middot; <a href="' . esc_url( PWiz_Mailer::map_url( $q['address'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $q['address'] ) . '</a><br>';
		echo esc_html( '' !== trim( $q['phone'] ) ? $q['phone'] : 'No phone given' ) . ' &middot; <a href="mailto:' . esc_attr( $q['email'] ) . '">' . esc_html( $q['email'] ) . '</a> &middot; <a href="' . esc_url( PWiz_VCard::admin_url( $post->ID ) ) . '">Add to contacts</a><br>';
		echo 'Status: ' . esc_html( self::statuses()[ $q['status'] ] ?? $q['status'] ) . ' &middot; Source: ' . esc_html( PWiz_Mailer::source_label( $q['attr'] ) ) . '</p>';

		self::source_box( $q['attr'] );
		self::commercial_box( $post->ID );

		if ( $q['low'] || $q['high'] ) {
			echo '<p class="pwiz-seen"><strong>Range the customer saw:</strong> ' . esc_html( PWiz_Pricing::money( $q['low'] ) . ' to ' . PWiz_Pricing::money( $q['high'] ) ) . '</p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Service</th><th>Details</th><th>Range</th><th>Final</th></tr></thead><tbody>';
		foreach ( $q['items'] as $it ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $it['label'] ),
				esc_html( $it['detail'] ),
				esc_html( PWiz_Pricing::money( $it['low'] ) . '-' . PWiz_Pricing::money( $it['high'] ) ),
				esc_html( PWiz_Pricing::money( $it['final'] ) )
			);
		}
		if ( $q['low'] || $q['high'] ) {
			echo '<tr class="pwiz-total"><td><strong>Total</strong></td><td></td><td><strong>' . esc_html( PWiz_Pricing::money( $q['low'] ) . '-' . PWiz_Pricing::money( $q['high'] ) ) . '</strong></td><td><strong>' . esc_html( PWiz_Pricing::money( $q['final'] ) ) . '</strong></td></tr>';
		}
		echo '</tbody></table>';

		if ( 'pending_review' === $q['status'] ) {
			$url = admin_url( 'admin-post.php' );
			echo '<form method="post" action="' . esc_url( $url ) . '" style="margin-top:12px">';
			echo '<input type="hidden" name="action" value="pwiz_admin_send"><input type="hidden" name="quote_id" value="' . (int) $post->ID . '">';
			wp_nonce_field( 'pwiz_admin_send_' . $post->ID );
			if ( $q['final'] > 0 ) {
				submit_button( 'Approve and send ' . PWiz_Pricing::money( $q['final'] ), 'primary', 'submit', false );
			} else {
				echo '<strong>No price yet.</strong>';
			}
			echo '</form>';
			if ( get_post_meta( $post->ID, '_pwiz_sizing', true ) ) {
				echo '<form method="post" action="' . esc_url( $url ) . '" style="margin-top:8px"><input type="hidden" name="action" value="pwiz_admin_size"><input type="hidden" name="quote_id" value="' . (int) $post->ID . '">';
				wp_nonce_field( 'pwiz_admin_size_' . $post->ID );
				submit_button( 'Size and send this quote', 'primary', 'submit', false );
				echo '</form><p class="description">Opens the phone page: look at the satellite map, tap a size for each service, and send.</p>';
			} else {
				echo '<p class="description">To change line items first, use the Edit Quote link in the owner email.</p>';
			}
		}

		do_action( 'pwiz_quote_box_after', $post->ID ); // Add-on sections (for example, follow-up status).

		if ( $q['audit'] ) {
			echo '<h4>Activity</h4><ul>';
			foreach ( array_reverse( $q['audit'] ) as $a ) {
				echo '<li>' . esc_html( wp_date( 'F j, Y g:i a', $a['t'] ) . ' - ' . $a['e'] . ( $a['ip'] ? ' (' . $a['ip'] . ')' : '' ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	public static function admin_send() {
		$id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		check_admin_referer( 'pwiz_admin_send_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		PWiz_Actions::send_quote( $id, 'approved in wp-admin' );
		if ( 'sent' === get_post_meta( $id, '_pwiz_status', true ) ) {
			PWiz_Notices::flash( 'success', 'Quote sent to the customer. See the activity list below.' );
		} else {
			PWiz_Notices::flash( 'error', 'The quote was not sent. See the activity list below for the reason.' );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	/** Where the lead came from: every tracking value the form saved with the request. */
	public static function source_box( $a ) {
		$rows = array(
			'Source'       => $a['utm_source'] ?? '',
			'Medium'       => $a['utm_medium'] ?? '',
			'Campaign'     => $a['utm_campaign'] ?? '',
			'Search term'  => $a['utm_term'] ?? '',
			'Ad content'   => $a['utm_content'] ?? '',
			'Click ID'     => $a['gclid'] ?? '',
			'Landing page' => $a['landing_url'] ?? '',
			'Came from'    => $a['referrer'] ?? '',
		);
		echo '<h4>Where this lead came from</h4><table class="widefat striped pwiz-source" style="max-width:760px"><tbody>';
		foreach ( $rows as $label => $v ) {
			echo '<tr><th scope="row" style="width:140px">' . esc_html( $label ) . '</th><td>' . ( '' !== (string) $v ? esc_html( (string) $v ) : '<span class="description">Not recorded</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/** Commercial request details, lead score, and quick status buttons. */
	public static function commercial_box( $id ) {
		$com = get_post_meta( $id, '_pwiz_commercial', true );
		if ( ! is_array( $com ) ) {
			return;
		}
		echo '<h4>Commercial request</h4>' . PWiz_Commercial::email_block( $com ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside email_block().
		$status = (string) get_post_meta( $id, '_pwiz_status', true );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:8px 0 14px"><input type="hidden" name="action" value="pwiz_set_status"><input type="hidden" name="quote_id" value="' . (int) $id . '">';
		wp_nonce_field( 'pwiz_set_status_' . $id );
		echo '<div class="pwiz-statusrow">Status: <strong>' . esc_html( self::statuses()[ $status ] ?? $status ) . '</strong> &nbsp; ';
		echo '<button class="button" name="to" value="contacted">Mark contacted</button> ';
		echo '<span style="margin-left:10px">Yearly value if won ($) <input type="number" min="0" step="100" name="value" style="width:110px"></span> ';
		echo '<button class="button button-primary" name="to" value="won">Mark won</button> ';
		echo '<button class="button" name="to" value="lost">Mark lost</button></div>';
		echo '</form>';
	}

	public static function set_lead_status() {
		$id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		check_admin_referer( 'pwiz_set_status_' . $id );
		if ( ! current_user_can( 'manage_options' ) || 'pwiz_quote' !== get_post_type( $id ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$to = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : '';
		if ( in_array( $to, array( 'contacted', 'won', 'lost' ), true ) ) {
			if ( ! (int) get_post_meta( $id, '_pwiz_contacted_at', true ) ) {
				update_post_meta( $id, '_pwiz_contacted_at', time() );
			}
			if ( 'won' === $to ) {
				$val = isset( $_POST['value'] ) ? max( 0, (float) sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : 0;
				if ( $val > 0 ) {
					update_post_meta( $id, '_pwiz_won_value', $val );
				}
			}
			self::set_status( $id, $to, 'marked ' . $to . ' by owner' );
			PWiz_Notices::flash( 'success', 'Marked ' . $to . '.' );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}
}
