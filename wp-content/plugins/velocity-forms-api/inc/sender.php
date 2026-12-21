<?php
/**
 * The request to Velocity's API.
 *
 * It is made from the server after Gravity Forms has saved the entry, so
 * the endpoint and its key never reach the browser. The result is kept
 * with the entry:
 *
 * - "Velocity API" (entry meta vfa_status): sent, failed, retrying or
 *   not set.
 * - a note on the entry with the answer of the API when it fails.
 *
 * A connection marked "retry" is tried again by itself, later, when the
 * API was busy or out of reach. The alert goes out only when the tries
 * run out.
 *
 * When an entry cannot be sent, an email goes to the addresses set in
 * Settings > Velocity Forms API, "Alert email", with the reason and a link
 * to the entry. It carries none of the visitor's data.
 *
 * A failed entry can be sent again from its screen, box "Velocity API".
 *
 * @package Velocity_Forms_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Two-letter code of a state, from its name.
 *
 * @param string $value Name or code.
 * @return string The code, or the value as it came when it is not known.
 */
function vfa_state_code( $value ) {
	$value = trim( (string) $value );

	if ( preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
		return strtoupper( $value );
	}

	$states = array(
		'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA',
		'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE', 'district of columbia' => 'DC', 'florida' => 'FL',
		'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN',
		'iowa' => 'IA', 'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME',
		'maryland' => 'MD', 'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN', 'mississippi' => 'MS',
		'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE', 'nevada' => 'NV', 'new hampshire' => 'NH',
		'new jersey' => 'NJ', 'new mexico' => 'NM', 'new york' => 'NY', 'north carolina' => 'NC', 'north dakota' => 'ND',
		'ohio' => 'OH', 'oklahoma' => 'OK', 'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI',
		'south carolina' => 'SC', 'south dakota' => 'SD', 'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT',
		'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA', 'west virginia' => 'WV', 'wisconsin' => 'WI',
		'wyoming' => 'WY',
	);

	$name = strtolower( $value );

	return isset( $states[ $name ] ) ? $states[ $name ] : $value;
}

/**
 * A US phone as 555-555-5555.
 *
 * @param string $value Phone as typed.
 * @return string The phone with dashes, or as it came when it is not 10 digits.
 */
function vfa_phone( $value ) {
	$digits = preg_replace( '/\D+/', '', (string) $value );

	if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
		$digits = substr( $digits, 1 );
	}

	if ( 10 !== strlen( $digits ) ) {
		return trim( (string) $value );
	}

	return substr( $digits, 0, 3 ) . '-' . substr( $digits, 3, 3 ) . '-' . substr( $digits, 6 );
}

/**
 * The body of the request for an entry.
 *
 * @param array  $entry Entry.
 * @param string $key   Connection key.
 * @return array
 */
function vfa_payload( $entry, $key ) {
	$connections = vfa_connections();
	$connection  = $connections[ $key ];
	$optional    = isset( $connection['optional'] ) ? $connection['optional'] : array();
	$payload     = array();

	foreach ( $connection['fields'] as $name => $source ) {
		$field = is_array( $source ) ? $source['field'] : $source;
		$as    = is_array( $source ) && isset( $source['as'] ) ? $source['as'] : '';
		// Line breaks as one character, so a length counts the same as in the form.
		$value = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) rgar( $entry, (string) $field ) ) );

		if ( 'phone' === $as ) {
			$value = vfa_phone( $value );
		} elseif ( 'state' === $as ) {
			$value = vfa_state_code( $value );
		} elseif ( 'bool' === $as ) {
			// A ticked checkbox is saved with a value, an empty one with none.
			$payload[ $name ] = '' !== $value && '0' !== $value;
			continue;
		}

		if ( '' === $value && in_array( $name, $optional, true ) ) {
			continue;
		}

		$payload[ $name ] = $value;
	}

	if ( ! empty( $connection['attribution'] ) ) {
		$payload = array_merge( $payload, vfa_attribution_of_entry( $entry ) );
		$source  = (string) rgar( $entry, 'source_url' );

		// Only a full address: anything else is left out, not sent broken.
		if ( preg_match( '#^https?://[^/\s]+#i', $source ) && strlen( $source ) <= 2048 ) {
			$payload['source_url'] = $source;
		}
	}

	return apply_filters( 'vfa_payload', $payload, $entry, $key );
}

/**
 * Text that is safe to keep: without the endpoint or its key.
 *
 * @param string $text   Text from the API or from WordPress.
 * @param string $url    The endpoint.
 * @param string $secret The API key, when it is not part of the endpoint.
 * @return string
 */
function vfa_safe_text( $text, $url, $secret = '' ) {
	$text = str_replace( $url, '[endpoint]', (string) $text );

	if ( '' !== $secret ) {
		$text = str_replace( $secret, '[key]', $text );
	}

	$text = preg_replace( '/([?&](code|key|token|sig)=)[^&\s"\']+/i', '$1***', $text );
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );

	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
}

/**
 * How long to wait before each new try, in seconds.
 *
 * @return int[] One wait per try: a minute, 5 minutes, 30 minutes, 2 hours
 *               and 12 hours.
 */
function vfa_retry_delays() {
	return array_map( 'absint', (array) apply_filters( 'vfa_retry_delays', array( 60, 300, 1800, 7200, 43200 ) ) );
}

/**
 * Whether an answer means "try again later".
 *
 * Only for a connection marked "retry", and only when the API was busy
 * (429), down (502, 503, 504) or out of reach (no answer).
 *
 * @param string $key  Connection key.
 * @param int    $code Answer of the API, 0 when there was none.
 * @return bool
 */
function vfa_should_retry( $key, $code ) {
	$connections = vfa_connections();

	return ! empty( $connections[ $key ]['retry'] ) && in_array( $code, array( 0, 429, 502, 503, 504 ), true );
}

/**
 * Sends an entry and keeps the result with it.
 *
 * @param array  $entry Entry.
 * @param array  $form  Gravity Form.
 * @param string $key   Connection key.
 * @return string sent, failed, retrying or not_set.
 */
function vfa_send( $entry, $form, $key ) {
	$url    = vfa_vault_get( $key );
	$header = vfa_connection_header( $key );
	$secret = '';

	if ( $header && ! is_wp_error( $url ) ) {
		$secret = vfa_vault_get_key( $key );

		if ( is_wp_error( $secret ) ) {
			$url = 'vfa_not_set' === $secret->get_error_code()
				? new WP_Error( 'vfa_no_key', 'The endpoint is set, but its API key is not. Paste the key in Settings > Velocity Forms API.' )
				: $secret;
		}
	}

	if ( is_wp_error( $url ) ) {
		$not_set = 'vfa_not_set' === $url->get_error_code();

		gform_update_meta( $entry['id'], 'vfa_status', $not_set ? 'not set' : 'failed', $form['id'] );

		if ( ! $not_set ) {
			GFAPI::add_note( $entry['id'], 0, 'Velocity Forms API', 'Not sent to Velocity’s API. ' . $url->get_error_message(), 'vfa', 'error' );
			vfa_alert( $entry, $form, $key, $url->get_error_message() );
		}

		return $not_set ? 'not_set' : 'failed';
	}

	$headers = array(
		'Content-Type' => 'application/json; charset=utf-8',
		'Accept'       => 'application/json',
	);

	if ( $header ) {
		$headers[ $header ] = $secret;
	}

	$response = wp_remote_post(
		$url,
		array(
			'timeout'     => 10,
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => wp_json_encode( vfa_payload( $entry, $key ) ),
		)
	);

	$wait = 0;

	if ( is_wp_error( $response ) ) {
		$code   = 0;
		$reason = vfa_safe_text( $response->get_error_message(), $url, $secret );
	} else {
		$code   = (int) wp_remote_retrieve_response_code( $response );
		$reason = vfa_safe_text( wp_remote_retrieve_body( $response ), $url, $secret );
		// The API may say how long to wait. It is followed up to an hour.
		$wait = min( 3600, absint( wp_remote_retrieve_header( $response, 'retry-after' ) ) );
	}

	unset( $url, $secret, $headers );

	if ( $code >= 200 && $code < 300 ) {
		gform_update_meta( $entry['id'], 'vfa_status', 'sent', $form['id'] );
		gform_delete_meta( $entry['id'], 'vfa_tries' );
		wp_clear_scheduled_hook( 'vfa_retry', array( (int) $entry['id'] ) );
		GFAPI::add_note( $entry['id'], 0, 'Velocity Forms API', sprintf( 'Sent to Velocity’s API (answer %d).', $code ), 'vfa', 'success' );

		return 'sent';
	}

	$problem = $code
		? sprintf( 'Velocity’s API rejected this entry (answer %1$d)%2$s', $code, '' !== $reason ? ': ' . $reason : '.' )
		: 'Velocity’s API could not be reached' . ( '' !== $reason ? ': ' . $reason : '.' );

	if ( vfa_should_retry( $key, $code ) ) {
		$delays = vfa_retry_delays();
		$tries  = (int) gform_get_meta( $entry['id'], 'vfa_tries' );

		if ( $tries < count( $delays ) ) {
			$wait = max( $delays[ $tries ], $wait );

			gform_update_meta( $entry['id'], 'vfa_tries', $tries + 1, $form['id'] );
			gform_update_meta( $entry['id'], 'vfa_status', 'retrying', $form['id'] );
			wp_clear_scheduled_hook( 'vfa_retry', array( (int) $entry['id'] ) );
			wp_schedule_single_event( time() + $wait, 'vfa_retry', array( (int) $entry['id'] ) );
			GFAPI::add_note( $entry['id'], 0, 'Velocity Forms API', sprintf( '%1$s It is tried again in %2$s (new try %3$d of %4$d).', $problem, human_time_diff( 0, $wait ), $tries + 1, count( $delays ) ), 'vfa', 'error' );

			return 'retrying';
		}

		$problem .= sprintf( ' It was tried %d more times and they all failed.', count( $delays ) );
	}

	gform_update_meta( $entry['id'], 'vfa_status', 'failed', $form['id'] );
	gform_delete_meta( $entry['id'], 'vfa_tries' );
	GFAPI::add_note( $entry['id'], 0, 'Velocity Forms API', $problem, 'vfa', 'error' );
	vfa_alert( $entry, $form, $key, $problem );

	return 'failed';
}

/**
 * A new try for an entry that is waiting for one. Run by WordPress's
 * scheduler.
 *
 * @param int $entry_id Entry number.
 */
function vfa_retry( $entry_id ) {
	if ( ! class_exists( 'GFAPI' ) ) {
		return;
	}

	$entry = GFAPI::get_entry( $entry_id );

	// Not one that was deleted, marked as spam or sent by hand meanwhile.
	if ( is_wp_error( $entry ) || 'active' !== rgar( $entry, 'status' ) || 'retrying' !== gform_get_meta( $entry_id, 'vfa_status' ) ) {
		return;
	}

	$form = GFAPI::get_form( $entry['form_id'] );
	$key  = $form ? vfa_connection_for_form( $form ) : '';

	if ( $key ) {
		vfa_send( $entry, $form, $key );
	}
}
add_action( 'vfa_retry', 'vfa_retry' );

/**
 * The addresses that get the alert email.
 *
 * @return string[] Valid addresses. Empty when none is set.
 */
function vfa_alert_addresses() {
	$addresses = array();

	foreach ( explode( ',', (string) get_option( 'vfa_alert_email', '' ) ) as $address ) {
		$address = sanitize_email( trim( $address ) );

		if ( $address && is_email( $address ) ) {
			$addresses[] = $address;
		}
	}

	return array_values( array_unique( $addresses ) );
}

/**
 * Emails an alert about an entry that was not sent.
 *
 * The email has the reason and a link to the entry. It has none of the
 * visitor's data: that stays in WordPress.
 *
 * @param array  $entry   Entry.
 * @param array  $form    Gravity Form.
 * @param string $key     Connection key.
 * @param string $problem What went wrong, already safe to show.
 * @return bool Whether an email was handed to the mail server.
 */
function vfa_alert( $entry, $form, $key, $problem ) {
	$addresses = vfa_alert_addresses();

	if ( ! $addresses ) {
		return false;
	}

	$connections = vfa_connections();
	$label       = isset( $connections[ $key ]['label'] ) ? $connections[ $key ]['label'] : $form['title'];
	$site        = wp_parse_url( home_url(), PHP_URL_HOST );
	$link        = admin_url( 'admin.php?page=gf_entries&view=entry&id=' . (int) $form['id'] . '&lid=' . (int) $entry['id'] );

	$lines = array(
		sprintf( 'A “%1$s” entry on %2$s was not sent to Velocity’s API.', $label, $site ),
		'',
		'Reason: ' . $problem,
		'',
		sprintf( 'Entry: #%1$d, %2$s', $entry['id'], get_date_from_gmt( $entry['date_created'], 'F j, Y, g:i a' ) ),
		'The entry is saved in WordPress. Open it to see it and to send it again:',
		$link,
	);

	return (bool) wp_mail(
		$addresses,
		sprintf( '[%1$s] %2$s entry #%3$d was not sent to the API', $site, $label, $entry['id'] ),
		implode( "\n", $lines )
	);
}

/**
 * After a submission: keeps the attribution and sends the entry.
 *
 * @param array $entry Entry.
 * @param array $form  Gravity Form.
 */
function vfa_on_submission( $entry, $form ) {
	$key = vfa_connection_for_form( $form );

	if ( ! $key ) {
		return;
	}

	vfa_attribution_save( $entry, $form );

	// What the spam filter caught is kept in WordPress and not sent.
	if ( 'spam' === rgar( $entry, 'status' ) ) {
		return;
	}

	vfa_send( $entry, $form, $key );
}
add_action( 'gform_after_submission', 'vfa_on_submission', 10, 2 );

/**
 * The box "Velocity API" on the screen of an entry.
 *
 * @param array $meta_boxes Boxes of the screen.
 * @param array $entry      Entry.
 * @param array $form       Gravity Form.
 * @return array
 */
function vfa_entry_box( $meta_boxes, $entry, $form ) {
	if ( vfa_connection_for_form( $form ) ) {
		$meta_boxes['vfa'] = array(
			'title'    => 'Velocity API',
			'callback' => 'vfa_entry_box_content',
			'context'  => 'side',
		);
	}

	return $meta_boxes;
}
add_filter( 'gform_entry_detail_meta_boxes', 'vfa_entry_box', 10, 3 );

/**
 * Content of the box: the result and, when it was not sent, "Send again".
 *
 * @param array $args { form, entry }.
 */
function vfa_entry_box_content( $args ) {
	$entry  = $args['entry'];
	$status = (string) gform_get_meta( $entry['id'], 'vfa_status' );
	$labels = array(
		'sent'     => 'Sent to Velocity’s API.',
		'failed'   => 'Not sent: the API rejected it or could not be reached. The reason is in the notes of this entry.',
		'retrying' => 'Not sent yet: the API was busy or could not be reached. It is tried again by itself. The notes of this entry say when.',
		'not set'  => 'Not sent: there was no endpoint when this entry came in.',
		''         => 'Not sent.',
	);

	echo '<p>' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</p>';

	if ( 'sent' === $status || 'spam' === rgar( $entry, 'status' ) ) {
		return;
	}

	$url = wp_nonce_url(
		admin_url( 'admin-post.php?action=vfa_resend&entry=' . (int) $entry['id'] ),
		'vfa_resend_' . (int) $entry['id']
	);

	echo '<p><a class="button" href="' . esc_url( $url ) . '">Send again</a></p>';
}

/**
 * "Send again".
 */
function vfa_resend() {
	$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;

	check_admin_referer( 'vfa_resend_' . $entry_id );

	if ( ! class_exists( 'GFAPI' ) || ! GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) ) {
		wp_die( 'You are not allowed to send entries.' );
	}

	$entry = GFAPI::get_entry( $entry_id );

	if ( is_wp_error( $entry ) ) {
		wp_die( 'That entry does not exist.' );
	}

	$form = GFAPI::get_form( $entry['form_id'] );
	$key  = $form ? vfa_connection_for_form( $form ) : '';

	if ( $key && 'sent' !== gform_get_meta( $entry_id, 'vfa_status' ) ) {
		// Sent by hand: the tries start over, and the one that was waiting is dropped.
		wp_clear_scheduled_hook( 'vfa_retry', array( $entry_id ) );
		gform_delete_meta( $entry_id, 'vfa_tries' );
		vfa_send( $entry, $form, $key );
	}

	wp_safe_redirect( admin_url( 'admin.php?page=gf_entries&view=entry&id=' . (int) $entry['form_id'] . '&lid=' . $entry_id ) );
	exit;
}
add_action( 'admin_post_vfa_resend', 'vfa_resend' );
