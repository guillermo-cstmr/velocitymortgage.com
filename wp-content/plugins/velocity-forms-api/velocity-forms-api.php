<?php
/**
 * Plugin Name: Velocity Forms API
 * Description: Sends the entries of the site's Gravity Forms to Velocity's API from the server. The endpoints and keys are set in Settings → Velocity Forms API and are stored encrypted.
 * Version:     1.3.0
 * Author:      Velocity Mortgage
 * Requires at least: 6.2
 * Requires PHP: 7.4
 *
 * How it is organized:
 *
 * - This file: the list of connections (which form goes to the API and
 *   which field goes to which name).
 * - inc/vault.php: keeps each endpoint encrypted in the database.
 * - inc/settings.php: the screen Settings → Velocity Forms API.
 * - inc/attribution.php: the UTM values of the visit, kept with the entry.
 * - inc/sender.php: the request to the API, its result, the tries that
 *   follow when the API is busy, the alert email when it fails, and
 *   "Send again".
 *
 * An entry is always saved in WordPress first. If the API rejects it or
 * does not answer, the visitor still sees the thank-you page, the entry
 * gets a note with the reason, and an alert email goes to the addresses set
 * on the settings screen.
 *
 * See docs/forms-api.md.
 *
 * @package Velocity_Forms_API
 */

defined( 'ABSPATH' ) || exit;

define( 'VFA_VERSION', '1.3.0' );
define( 'VFA_PATH', plugin_dir_path( __FILE__ ) );

/**
 * The connections: one per form that goes to Velocity's API.
 *
 * To connect another form, add an entry here. Nothing else changes: the
 * settings screen shows a new endpoint box and the entries are sent.
 *
 * - label:       name shown on the settings screen.
 * - form_title:  title of the Gravity Form. Forms are found by title
 *                because their numbers differ between environments.
 * - fields:      name in the API => number of the form field. To convert
 *                a value, use array( 'field' => 6, 'as' => 'phone' ).
 *                Conversions: "phone" (555-555-5555), "state" (CA) and
 *                "bool" (true or false, for a checkbox: use the number of
 *                its input, like '8.1').
 * - optional:    names left out of the request when they are empty.
 * - attribution: true to send utm_source, utm_medium, utm_campaign,
 *                utm_content, utm_term and source_url.
 * - api_key:     name of the header that carries the key, when the key is
 *                not part of the URL. The settings screen then has a second
 *                box, for the key.
 * - retry:       true when the API takes the same entry twice without
 *                harm. An entry it could not take because it was busy or
 *                out of reach is then tried again later, by itself.
 *
 * @return array
 */
function vfa_connections() {
	$connections = array(
		// Field names given by Velocity's developers, December 2026.
		'partner' => array(
			'label'       => 'Become a Partner',
			'form_title'  => 'Become a Partner',
			'fields'      => array(
				'first_name' => 1,
				'last_name'  => 2,
				'email'      => 3,
				'state'      => array(
					'field' => 4,
					'as'    => 'state',
				),
				'company'    => 5,
				'phone'      => array(
					'field' => 6,
					'as'    => 'phone',
				),
				'ae_name'    => 7,
				// The consent checkbox. It is required, so it is true.
				'consent'    => array(
					'field' => '8.1',
					'as'    => 'bool',
				),
			),
			'optional'    => array( 'ae_name' ),
			'attribution' => true,
		),
		// Velocity's API only emails this one to Velocity: it creates no lead.
		// A message longer than 5,000 characters is rejected, so the form
		// field has that limit.
		'contact' => array(
			'label'       => 'Contact',
			'form_title'  => 'Contact Us Page',
			'fields'      => array(
				'first_name'   => 1,
				'last_name'    => 7,
				'email'        => 3,
				'phone'        => array(
					'field' => 4,
					'as'    => 'phone',
				),
				'company'      => 2,
				'inquiry_type' => 8,
				'message'      => 9,
				'consent'      => array(
					'field' => '10.1',
					'as'    => 'bool',
				),
			),
			'optional'    => array( 'company', 'inquiry_type', 'message' ),
			'attribution' => true,
		),
		// A different API from the two above: its key goes in a header, and
		// an address it already has is answered like a new one.
		'newsletter' => array(
			'label'       => 'Newsletter',
			'form_title'  => 'Newsletter Signup',
			'fields'      => array(
				'email' => 1,
			),
			'attribution' => true,
			'api_key'     => 'X-Api-Key',
			'retry'       => true,
		),
	);

	return apply_filters( 'vfa_connections', $connections );
}

/**
 * Connection of a form, if it has one.
 *
 * @param array $form Gravity Form.
 * @return string Connection key, or '' when the form is not connected.
 */
function vfa_connection_for_form( $form ) {
	$title = isset( $form['title'] ) ? $form['title'] : '';

	foreach ( vfa_connections() as $key => $connection ) {
		if ( $connection['form_title'] === $title ) {
			return $key;
		}
	}

	return '';
}

/**
 * Name of the header that carries the key of a connection.
 *
 * @param string $key Connection key.
 * @return string The header, or '' when the key is part of the URL.
 */
function vfa_connection_header( $key ) {
	$connections = vfa_connections();

	return isset( $connections[ $key ]['api_key'] ) ? (string) $connections[ $key ]['api_key'] : '';
}

require_once VFA_PATH . 'inc/vault.php';
require_once VFA_PATH . 'inc/attribution.php';
require_once VFA_PATH . 'inc/sender.php';

if ( is_admin() ) {
	require_once VFA_PATH . 'inc/settings.php';
}
