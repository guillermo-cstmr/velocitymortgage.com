<?php
/**
 * The endpoints, kept encrypted.
 *
 * Velocity's endpoint URLs carry a key ("?code=..."), so they are secrets.
 * Each one is stored encrypted in the option "vfa_endpoints". The
 * encryption key is made from this site's WordPress salts, which are in
 * wp-config.php and not in the database. So:
 *
 * - a database export or backup does not show the endpoint, and
 * - a database copied to another environment cannot be read there, and
 *   that copy sends nothing until the endpoint is pasted again.
 *
 * This does not protect against someone who can already run code on the
 * server: the salts are on the same server.
 *
 * The plain URL is never printed, logged or returned to the browser.
 *
 * @package Velocity_Forms_API
 */

defined( 'ABSPATH' ) || exit;

const VFA_OPTION = 'vfa_endpoints';

/**
 * Whether this server can encrypt.
 *
 * @return bool
 */
function vfa_vault_available() {
	return function_exists( 'sodium_crypto_secretbox' );
}

/**
 * Encryption key of this site.
 *
 * @return string
 */
function vfa_vault_key() {
	return sodium_crypto_generichash( 'velocity-forms-api|' . wp_salt( 'auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
}

/**
 * Host of this site, to notice a database that came from somewhere else.
 *
 * @return string
 */
function vfa_site_host() {
	return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/**
 * Everything stored, by connection.
 *
 * @return array
 */
function vfa_vault_all() {
	$stored = get_option( VFA_OPTION, array() );

	return is_array( $stored ) ? $stored : array();
}

/**
 * Saves the endpoint of a connection.
 *
 * @param string $key Connection key.
 * @param string $url Full endpoint URL.
 * @return true|WP_Error
 */
function vfa_vault_set( $key, $url ) {
	if ( ! vfa_vault_available() ) {
		return new WP_Error( 'vfa_no_sodium', 'This server cannot encrypt (the sodium extension of PHP is missing).' );
	}

	$url   = esc_url_raw( trim( $url ), array( 'https' ) );
	$parts = $url ? wp_parse_url( $url ) : false;

	if ( ! $parts || empty( $parts['host'] ) || 'https' !== ( $parts['scheme'] ?? '' ) ) {
		return new WP_Error( 'vfa_bad_url', 'The endpoint must be a full URL that starts with https://.' );
	}

	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$box   = sodium_crypto_secretbox( $url, $nonce, vfa_vault_key() );
	$tail  = substr( rtrim( $url, '=' ), -4 );

	$stored         = vfa_vault_all();
	$stored[ $key ] = array(
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary data stored as text.
		'box'   => base64_encode( $nonce . $box ),
		'host'  => strtolower( $parts['host'] ),
		'path'  => isset( $parts['path'] ) ? $parts['path'] : '',
		'tail'  => $tail,
		'site'  => vfa_site_host(),
		'saved' => time(),
		'by'    => get_current_user_id(),
	);

	sodium_memzero( $url );

	// Not autoloaded: it is read only when a form is sent or on its screen.
	update_option( VFA_OPTION, $stored, false );

	return true;
}

/**
 * Removes the endpoint of a connection.
 *
 * @param string $key Connection key.
 */
function vfa_vault_delete( $key ) {
	$stored = vfa_vault_all();
	unset( $stored[ $key ] );
	update_option( VFA_OPTION, $stored, false );
}

/**
 * The endpoint of a connection, ready to use.
 *
 * @param string $key Connection key.
 * @return string|WP_Error The URL, or why it cannot be used.
 */
function vfa_vault_get( $key ) {
	$stored = vfa_vault_all();

	if ( empty( $stored[ $key ]['box'] ) ) {
		return new WP_Error( 'vfa_not_set', 'No endpoint is set.' );
	}

	if ( ! vfa_vault_available() ) {
		return new WP_Error( 'vfa_no_sodium', 'This server cannot decrypt (the sodium extension of PHP is missing).' );
	}

	if ( ( $stored[ $key ]['site'] ?? '' ) !== vfa_site_host() ) {
		return new WP_Error( 'vfa_other_site', sprintf( 'The endpoint was saved on another site (%s). Paste it again on this one.', $stored[ $key ]['site'] ?? '?' ) );
	}

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary data stored as text.
	$raw = base64_decode( $stored[ $key ]['box'], true );

	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return new WP_Error( 'vfa_unreadable', 'The saved endpoint cannot be read. Paste it again.' );
	}

	$url = sodium_crypto_secretbox_open(
		substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		vfa_vault_key()
	);

	if ( false === $url ) {
		return new WP_Error( 'vfa_unreadable', 'The saved endpoint cannot be read on this site (its security keys changed or the database came from another site). Paste it again.' );
	}

	return $url;
}

/**
 * What can be shown about a saved endpoint, without the secret.
 *
 * @param string $key Connection key.
 * @return array { state: ready|empty|problem, text: string }
 */
function vfa_vault_status( $key ) {
	$stored = vfa_vault_all();
	$url    = vfa_vault_get( $key );

	if ( is_wp_error( $url ) ) {
		return array(
			'state' => 'vfa_not_set' === $url->get_error_code() ? 'empty' : 'problem',
			'text'  => $url->get_error_message(),
		);
	}

	unset( $url );

	$item = $stored[ $key ];
	$user = ! empty( $item['by'] ) ? get_userdata( $item['by'] ) : false;

	return array(
		'state' => 'ready',
		'text'  => sprintf(
			'Set: %1$s%2$s, ending in “%3$s”. Saved %4$s%5$s.',
			$item['host'],
			$item['path'],
			$item['tail'],
			wp_date( 'F j, Y, g:i a', $item['saved'] ),
			$user ? ' by ' . $user->display_name : ''
		),
	);
}
