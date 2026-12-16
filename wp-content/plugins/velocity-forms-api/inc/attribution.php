<?php
/**
 * Attribution: the UTM values of the visit, kept with the entry.
 *
 * The values are read in the browser, not on the server, because the page
 * cache serves the same HTML to every visitor. A small script keeps the
 * UTM values of the visit (they usually arrive on the first page, not on
 * the page of the form) and writes them in hidden inputs of each connected
 * form. On submission they are saved with the entry.
 *
 * The forms need no extra fields for this.
 *
 * @package Velocity_Forms_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * The values kept.
 *
 * @return string[]
 */
function vfa_utm_keys() {
	return array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' );
}

/**
 * Whether a form sends attribution.
 *
 * @param array $form Gravity Form.
 * @return bool
 */
function vfa_form_has_attribution( $form ) {
	$key         = vfa_connection_for_form( $form );
	$connections = vfa_connections();

	return $key && ! empty( $connections[ $key ]['attribution'] );
}

/**
 * Adds the hidden inputs to a connected form.
 *
 * @param string $form_tag The opening form tag.
 * @param array  $form     Gravity Form.
 * @return string
 */
function vfa_attribution_inputs( $form_tag, $form ) {
	if ( ! vfa_form_has_attribution( $form ) ) {
		return $form_tag;
	}

	foreach ( vfa_utm_keys() as $key ) {
		$form_tag .= '<input type="hidden" name="vfa_' . esc_attr( $key ) . '" value="">';
	}

	return $form_tag;
}
add_filter( 'gform_form_tag', 'vfa_attribution_inputs', 10, 2 );

/**
 * The script that keeps the values of the visit and fills the inputs.
 *
 * It runs on every page, because the UTM values arrive on the first page
 * of the visit. It keeps them for the browser session only.
 */
function vfa_attribution_script() {
	if ( is_admin() ) {
		return;
	}

	$script = <<<'JS'
(function () {
	var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
	var store = 'vfa_utm';
	var kept = {};
	try { kept = JSON.parse(sessionStorage.getItem(store) || '{}') || {}; } catch (e) {}
	try {
		var params = new URLSearchParams(location.search);
		var found = {};
		var any = false;
		keys.forEach(function (key) {
			var value = params.get(key);
			if (value) { found[key] = value.slice(0, 200); any = true; }
		});
		if (any) {
			kept = found;
			try { sessionStorage.setItem(store, JSON.stringify(kept)); } catch (e) {}
		}
	} catch (e) {}
	function fill() {
		keys.forEach(function (key) {
			var inputs = document.querySelectorAll('input[name="vfa_' + key + '"]');
			for (var i = 0; i < inputs.length; i++) { inputs[i].value = kept[key] || ''; }
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', fill);
	} else {
		fill();
	}
	document.addEventListener('gform/postRender', fill);
})();
JS;

	wp_register_script( 'vfa-attribution', false, array(), VFA_VERSION, true );
	wp_enqueue_script( 'vfa-attribution' );
	wp_add_inline_script( 'vfa-attribution', $script );
}
add_action( 'wp_enqueue_scripts', 'vfa_attribution_script' );

/**
 * Saves the values sent with a submission.
 *
 * @param array $entry Entry.
 * @param array $form  Gravity Form.
 */
function vfa_attribution_save( $entry, $form ) {
	if ( ! vfa_form_has_attribution( $form ) ) {
		return;
	}

	foreach ( vfa_utm_keys() as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Gravity Forms has validated the submission.
		$value = isset( $_POST[ 'vfa_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'vfa_' . $key ] ) ) : '';
		$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 200 ) : substr( $value, 0, 200 );

		if ( '' !== $value ) {
			gform_update_meta( $entry['id'], $key, $value, $form['id'] );
		}
	}
}

/**
 * The values of an entry.
 *
 * @param array $entry Entry.
 * @return array Only the ones that have a value.
 */
function vfa_attribution_of_entry( $entry ) {
	$values = array();

	foreach ( vfa_utm_keys() as $key ) {
		$value = gform_get_meta( $entry['id'], $key );

		if ( is_string( $value ) && '' !== $value ) {
			$values[ $key ] = $value;
		}
	}

	return $values;
}

/**
 * Shows the values, and the result of the request, with the entry: as
 * columns that can be added to the list of entries and in the export.
 *
 * @param array $entry_meta Entry meta of the form.
 * @param int   $form_id    Form number.
 * @return array
 */
function vfa_entry_meta( $entry_meta, $form_id ) {
	$form = class_exists( 'GFAPI' ) ? GFAPI::get_form( $form_id ) : false;

	if ( ! $form || ! vfa_connection_for_form( $form ) ) {
		return $entry_meta;
	}

	$entry_meta['vfa_status'] = array(
		'label'             => 'Velocity API',
		'is_numeric'        => false,
		'is_default_column' => true,
	);

	if ( vfa_form_has_attribution( $form ) ) {
		foreach ( vfa_utm_keys() as $key ) {
			$entry_meta[ $key ] = array(
				'label'             => $key,
				'is_numeric'        => false,
				'is_default_column' => false,
			);
		}
	}

	return $entry_meta;
}
add_filter( 'gform_entry_meta', 'vfa_entry_meta', 10, 2 );
