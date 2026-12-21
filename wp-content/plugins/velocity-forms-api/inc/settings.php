<?php
/**
 * The screen Settings → Velocity Forms API.
 *
 * One box per connection, to paste the endpoint that Velocity gives, and a
 * second box for the API key when the key is not part of the URL. What is
 * saved is never shown again: the screen says where the endpoint points and
 * how it ends, so it can be told apart, and a new one can be pasted over it.
 *
 * It also has the addresses that get an email when an entry cannot be sent.
 *
 * Only administrators see this screen.
 *
 * @package Velocity_Forms_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the screen to the Settings menu.
 */
function vfa_settings_menu() {
	add_options_page( 'Velocity Forms API', 'Velocity Forms API', 'manage_options', 'velocity-forms-api', 'vfa_settings_page' );
}
add_action( 'admin_menu', 'vfa_settings_menu' );

/**
 * The screen.
 */
function vfa_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice = get_transient( 'vfa_notice_' . get_current_user_id() );
	delete_transient( 'vfa_notice_' . get_current_user_id() );
	?>
	<div class="wrap">
		<h1>Velocity Forms API</h1>
		<p>These forms send their entries to Velocity’s API from the server. Paste here the endpoint that Velocity gives for each form: the full URL, with its key. A form with an “API key” box gets its key there, not in the URL.</p>
		<p>Endpoints and keys are stored encrypted and are never shown again. To change one, paste the new one. Every entry is saved in WordPress first, whether the API accepts it or not.</p>

		<?php if ( is_array( $notice ) ) : ?>
			<?php foreach ( $notice as $line ) : ?>
				<div class="notice notice-<?php echo esc_attr( $line['type'] ); ?> inline"><p><?php echo esc_html( $line['text'] ); ?></p></div>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ( ! class_exists( 'GFAPI' ) ) : ?>
			<div class="notice notice-error inline"><p>Gravity Forms is not active, so nothing is sent.</p></div>
		<?php endif; ?>

		<?php if ( ! vfa_vault_available() ) : ?>
			<div class="notice notice-error inline"><p>This server cannot encrypt (the sodium extension of PHP is missing), so an endpoint cannot be saved.</p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
			<input type="hidden" name="action" value="vfa_save">
			<?php wp_nonce_field( 'vfa_save' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( vfa_connections() as $key => $connection ) : ?>
					<?php
					$status  = vfa_vault_status( $key );
					$form_id = class_exists( 'GFFormsModel' ) ? (int) GFFormsModel::get_form_id( $connection['form_title'] ) : 0;
					?>
					<tr>
						<th scope="row"><label for="vfa-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $connection['label'] ); ?></label></th>
						<td>
							<p>
								<strong><?php echo esc_html( 'ready' === $status['state'] ? 'Connected.' : ( 'empty' === $status['state'] ? 'Not connected: entries stay in WordPress only.' : 'Needs attention.' ) ); ?></strong>
								<?php echo esc_html( 'empty' === $status['state'] ? '' : $status['text'] ); ?>
							</p>
							<?php if ( ! $form_id ) : ?>
								<p><em><?php echo esc_html( sprintf( 'The form “%s” does not exist on this site.', $connection['form_title'] ) ); ?></em></p>
							<?php endif; ?>
							<p>
								<input type="password" class="large-text code" id="vfa-<?php echo esc_attr( $key ); ?>" name="vfa_url[<?php echo esc_attr( $key ); ?>]" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( 'ready' === $status['state'] ? 'Paste a new endpoint to replace the saved one' : 'https://…' ); ?>">
							</p>
							<?php if ( ! empty( $connection['api_key'] ) ) : ?>
								<p>
									<label for="vfa-key-<?php echo esc_attr( $key ); ?>">API key</label><br>
									<input type="password" class="large-text code" id="vfa-key-<?php echo esc_attr( $key ); ?>" name="vfa_key[<?php echo esc_attr( $key ); ?>]" value="" autocomplete="new-password" spellcheck="false" placeholder="Paste the API key">
								</p>
							<?php endif; ?>
							<?php if ( 'empty' !== $status['state'] ) : ?>
								<p><label><input type="checkbox" name="vfa_remove[<?php echo esc_attr( $key ); ?>]" value="1"> <?php echo esc_html( empty( $connection['api_key'] ) ? 'Remove the saved endpoint (the form stops sending to the API)' : 'Remove the saved endpoint and its API key (the form stops sending to the API)' ); ?></label></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="vfa-alert-email">Alert email</label></th>
					<td>
						<input type="text" class="regular-text" id="vfa-alert-email" name="vfa_alert_email" value="<?php echo esc_attr( implode( ', ', vfa_alert_addresses() ) ); ?>" autocomplete="off" spellcheck="false">
						<p class="description">Gets an email when an entry cannot be sent to the API, with the reason and a link to the entry. Several addresses are separated with commas. Leave it empty to send no alert.</p>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Save' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Saves the screen.
 */
function vfa_settings_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You are not allowed to change these settings.' );
	}

	check_admin_referer( 'vfa_save' );

	$notice      = array();
	$connections = vfa_connections();
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The URL and the key are checked in vfa_vault_set() and vfa_vault_set_key(); they must not be altered.
	$urls   = isset( $_POST['vfa_url'] ) && is_array( $_POST['vfa_url'] ) ? wp_unslash( $_POST['vfa_url'] ) : array();
	$keys   = isset( $_POST['vfa_key'] ) && is_array( $_POST['vfa_key'] ) ? wp_unslash( $_POST['vfa_key'] ) : array();
	$remove = isset( $_POST['vfa_remove'] ) && is_array( $_POST['vfa_remove'] ) ? wp_unslash( $_POST['vfa_remove'] ) : array();
	// phpcs:enable

	foreach ( $connections as $key => $connection ) {
		$url    = isset( $urls[ $key ] ) && is_string( $urls[ $key ] ) ? trim( $urls[ $key ] ) : '';
		$secret = ! empty( $connection['api_key'] ) && isset( $keys[ $key ] ) && is_string( $keys[ $key ] ) ? trim( $keys[ $key ] ) : '';

		if ( '' !== $secret ) {
			$result   = vfa_vault_set_key( $key, $secret );
			$notice[] = is_wp_error( $result )
				? array(
					'type' => 'error',
					'text' => $connection['label'] . ': ' . $result->get_error_message(),
				)
				: array(
					'type' => 'success',
					'text' => $connection['label'] . ': API key saved.',
				);
		}

		if ( '' !== $url ) {
			$result   = vfa_vault_set( $key, $url );
			$notice[] = is_wp_error( $result )
				? array(
					'type' => 'error',
					'text' => $connection['label'] . ': ' . $result->get_error_message(),
				)
				: array(
					'type' => 'success',
					'text' => $connection['label'] . ': endpoint saved.',
				);
		} elseif ( '' === $secret && ! empty( $remove[ $key ] ) ) {
			vfa_vault_delete( $key );
			$notice[] = array(
				'type' => 'success',
				'text' => $connection['label'] . ': endpoint removed.',
			);
		}
	}

	unset( $urls, $url, $keys, $secret );

	if ( isset( $_POST['vfa_alert_email'] ) ) {
		$typed = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['vfa_alert_email'] ) ) ) ) );
		$good  = array_values( array_unique( array_filter( array_map( 'sanitize_email', $typed ), 'is_email' ) ) );
		$was   = vfa_alert_addresses();

		if ( count( $good ) !== count( $typed ) ) {
			$notice[] = array(
				'type' => 'error',
				'text' => 'Alert email: one of the addresses is not valid, so the addresses were not changed.',
			);
		} elseif ( $good !== $was ) {
			update_option( 'vfa_alert_email', implode( ', ', $good ), false );
			$notice[] = array(
				'type' => 'success',
				'text' => $good ? 'Alert email saved.' : 'Alert email removed: no alert is sent.',
			);
		}
	}

	if ( $notice ) {
		set_transient( 'vfa_notice_' . get_current_user_id(), $notice, 60 );
	}

	wp_safe_redirect( admin_url( 'options-general.php?page=velocity-forms-api' ) );
	exit;
}
add_action( 'admin_post_vfa_save', 'vfa_settings_save' );

/**
 * "Settings" link in the list of plugins.
 *
 * @param array $links Links of the plugin.
 * @return array
 */
function vfa_settings_link( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=velocity-forms-api' ) ) . '">Settings</a>' );

	return $links;
}
add_filter( 'plugin_action_links_velocity-forms-api/velocity-forms-api.php', 'vfa_settings_link' );
