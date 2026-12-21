<?php
/**
 * The endpoints, kept encrypted.
 *
 * Velocity's endpoint URLs carry a key ("?code=..."), so they are secrets.
 * An API that takes its key in a header has that key stored the same way,
 * next to its URL. Each one is stored encrypted in the option
 * "vfa_endpoints". The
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
 * The plain URL or key is never printed, logged or returned to the browser.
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
 * Encrypts a secret and stores it.
 *
 * @param string $slot  Where it is kept: the connection key, or that key
 *                      and ":key" for an API key.
 * @param string $plain The secret.
 * @param array  $shown What may be shown about it.
 */
function vfa_vault_store( $slot, $plain, $shown ) {
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$box   = sodium_crypto_secretbox( $plain, $nonce, vfa_vault_key() );

	$stored          = vfa_vault_all();
	$stored[ $slot ] = $shown + array(
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary data stored as text.
		'box'   => base64_encode( $nonce . $box ),
		'tail'  => substr( rtrim( $plain, '=' ), -4 ),
		'site'  => vfa_site_host(),
		'saved' => time(),
		'by'    => get_current_user_id(),
	);

	// Not autoloaded: it is read only when a form is sent or on its screen.
	update_option( VFA_OPTION, $stored, false );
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

	vfa_vault_store(
		$key,
		$url,
		array(
			'host' => strtolower( $parts['host'] ),
			'path' => isset( $parts['path'] ) ? $parts['path'] : '',
		)
	);

	sodium_memzero( $url );

	return true;
}

/**
 * Saves the API key of a connection that sends it in a header.
 *
 * @param string $key   Connection key.
 * @param string $value The API key.
 * @return true|WP_Error
 */
function vfa_vault_set_key( $key, $value ) {
	if ( ! vfa_vault_available() ) {
		return new WP_Error( 'vfa_no_sodium', 'This server cannot encrypt (the sodium extension of PHP is missing).' );
	}

	$value = trim( $value );

	// A header value: one line, no spaces.
	if ( '' === $value || strlen( $value ) > 512 || preg_match( '/[^\x21-\x7E]/', $value ) ) {
		return new WP_Error( 'vfa_bad_key', 'The API key must be one line with no spaces.' );
	}

	vfa_vault_store( $key . ':key', $value, array() );

	sodium_memzero( $value );

	return true;
}

/**
 * Removes the endpoint of a connection, and its API key if it has one.
 *
 * @param string $key Connection key.
 */
function vfa_vault_delete( $key ) {
	$stored = vfa_vault_all();
	unset( $stored[ $key ], $stored[ $key . ':key' ] );
	update_option( VFA_OPTION, $stored, false );
}

/**
 * A stored secret, ready to use.
 *
 * @param string $slot Where it is kept.
 * @param string $what What it is, for the messages: "endpoint" or "API key".
 * @return string|WP_Error The secret, or why it cannot be used.
 */
function vfa_vault_read( $slot, $what ) {
	$stored = vfa_vault_all();

	if ( empty( $stored[ $slot ]['box'] ) ) {
		return new WP_Error( 'vfa_not_set', sprintf( 'No %s is set.', $what ) );
	}

	if ( ! vfa_vault_available() ) {
		return new WP_Error( 'vfa_no_sodium', 'This server cannot decrypt (the sodium extension of PHP is missing).' );
	}

	if ( ( $stored[ $slot ]['site'] ?? '' ) !== vfa_site_host() ) {
		return new WP_Error( 'vfa_other_site', sprintf( 'The %1$s was saved on another site (%2$s). Paste it again on this one.', $what, $stored[ $slot ]['site'] ?? '?' ) );
	}

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary data stored as text.
	$raw = base64_decode( $stored[ $slot ]['box'], true );

	if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
		return new WP_Error( 'vfa_unreadable', sprintf( 'The saved %s cannot be read. Paste it again.', $what ) );
	}

	$plain = sodium_crypto_secretbox_open(
		substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
		vfa_vault_key()
	);

	if ( false === $plain ) {
		return new WP_Error( 'vfa_unreadable', sprintf( 'The saved %s cannot be read on this site (its security keys changed or the database came from another site). Paste it again.', $what ) );
	}

	return $plain;
}

/**
 * The endpoint of a connection, ready to use.
 *
 * @param string $key Connection key.
 * @return string|WP_Error The URL, or why it cannot be used.
 */
function vfa_vault_get( $key ) {
	return vfa_vault_read( $key, 'endpoint' );
}

/**
 * The API key of a connection, ready to use.
 *
 * @param string $key Connection key.
 * @return string|WP_Error The key, or why it cannot be used.
 */
function vfa_vault_get_key( $key ) {
	return vfa_vault_read( $key . ':key', 'API key' );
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
		$not_set = 'vfa_not_set' === $url->get_error_code();

		// A key with no endpoint: say so, or it looks like nothing was saved.
		if ( $not_set && ! empty( $stored[ $key . ':key' ]['box'] ) ) {
			return array(
				'state' => 'problem',
				'text'  => 'The API key is set, but the endpoint is not. Nothing is sent until the endpoint is pasted.',
			);
		}

		return array(
			'state' => $not_set ? 'empty' : 'problem',
			'text'  => $url->get_error_message(),
		);
	}

	unset( $url );

	$item = $stored[ $key ];
	$user = ! empty( $item['by'] ) ? get_userdata( $item['by'] ) : false;
	$text = sprintf(
		'Set: %1$s%2$s, ending in “%3$s”. Saved %4$s%5$s.',
		$item['host'],
		$item['path'],
		$item['tail'],
		wp_date( 'F j, Y, g:i a', $item['saved'] ),
		$user ? ' by ' . $user->display_name : ''
	);

	if ( ! vfa_connection_header( $key ) ) {
		return array(
			'state' => 'ready',
			'text'  => $text,
		);
	}

	$secret = vfa_vault_get_key( $key );

	if ( is_wp_error( $secret ) ) {
		return array(
			'state' => 'problem',
			'text'  => 'vfa_not_set' === $secret->get_error_code()
				? 'The endpoint is set, but its API key is not. Nothing is sent until the key is pasted.'
				: $secret->get_error_message(),
		);
	}

	unset( $secret );

	return array(
		'state' => 'ready',
		'text'  => $text . sprintf( ' API key ending in “%s”.', $stored[ $key . ':key' ]['tail'] ),
	);
}
