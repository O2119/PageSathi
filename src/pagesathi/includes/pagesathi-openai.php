<?php

defined( 'ABSPATH' ) || exit;

function pagesathi_openai_server_key() {
	$key = defined( 'PAGESATHI_OPENAI_API_KEY' ) ? trim( (string) PAGESATHI_OPENAI_API_KEY ) : '';
	return '' !== $key ? $key : trim( (string) getenv( 'OPENAI_API_KEY' ) );
}

function pagesathi_openai_settings() {
	return (array) get_option( 'pagesathi_openai_settings', [] );
}

function pagesathi_openai_key() {
	$key = pagesathi_openai_server_key();
	if ( '' !== $key ) {
		return $key;
	}
	$stored = base64_decode( pagesathi_openai_settings()['encrypted_key'] ?? '', true );
	if ( ! is_string( $stored ) || strlen( $stored ) <= 28 || ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	return (string) openssl_decrypt( substr( $stored, 28 ), 'aes-256-gcm', pagesathi_openai_storage_key(), OPENSSL_RAW_DATA, substr( $stored, 0, 12 ), substr( $stored, 12, 16 ) );
}

function pagesathi_openai_storage_key() {
	return hash_hmac( 'sha256', 'pagesathi-openai-api-key', wp_salt( 'auth' ), true );
}

function pagesathi_openai_model() {
	return defined( 'PAGESATHI_OPENAI_MODEL' ) ? (string) PAGESATHI_OPENAI_MODEL : ( pagesathi_openai_settings()['model'] ?? 'gpt-4.1-mini' );
}

add_action( 'admin_menu', static function () {
	add_options_page( 'PageSathi OpenAI', 'PageSathi OpenAI', 'manage_options', 'pagesathi-openai', 'pagesathi_openai_render_settings' );
} );

function pagesathi_openai_render_settings() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
	$server_key = '' !== pagesathi_openai_server_key();
	$has_saved_key = ! empty( pagesathi_openai_settings()['encrypted_key'] );
	$notices = [
		'saved' => [ 'success', 'OpenAI settings saved.' ],
		'removed' => [ 'success', 'Saved API key removed.' ],
		'connected' => [ 'success', 'OpenAI verified access to the selected model.' ],
		'invalid_key' => [ 'error', 'Enter a valid OpenAI API key.' ],
		'invalid_model' => [ 'error', 'Enter a valid OpenAI model ID.' ],
		'encryption_failed' => [ 'error', 'WordPress could not encrypt the API key.' ],
		'save_failed' => [ 'error', 'WordPress could not save the OpenAI settings.' ],
		'missing_key' => [ 'error', 'Save an OpenAI API key before testing.' ],
		'auth_failed' => [ 'error', 'OpenAI rejected access. Check the API key and project permissions.' ],
		'model_unavailable' => [ 'error', 'The selected model is unavailable to this OpenAI project.' ],
		'rate_limited' => [ 'error', 'OpenAI rate limit reached. Try again later.' ],
		'connection_failed' => [ 'error', 'WordPress could not verify the OpenAI connection.' ],
	];
    $notice_key = 'pagesathi_openai_notice_' . get_current_user_id();
    $status = get_transient( $notice_key );
    if ( ! is_string( $status ) || ! isset( $notices[ $status ] ) ) {
        $status = '';
    } else {
        delete_transient( $notice_key );
    }
	?>
	<div class="wrap">
		<h1>PageSathi OpenAI</h1>
		<?php if ( isset( $notices[ $status ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $status ][0] ); ?>"><p><?php echo esc_html( $notices[ $status ][1] ); ?></p></div>
		<?php endif; ?>
		<p><strong>API key</strong> <?php echo esc_html( $server_key ? 'Managed by server configuration' : ( pagesathi_openai_key() ? 'Saved' : ( $has_saved_key ? 'Re-enter the saved key' : 'Required' ) ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pagesathi_openai_settings">
			<?php wp_nonce_field( 'pagesathi_openai_settings', '_pagesathi_openai_nonce' ); ?>
			<table class="form-table" role="presentation">
				<?php if ( ! $server_key ) : ?>
					<tr>
						<th scope="row"><label for="pagesathi-openai-key">OpenAI API key</label></th>
						<td><input id="pagesathi-openai-key" name="api_key" type="password" class="regular-text" autocomplete="new-password" maxlength="512" spellcheck="false" aria-describedby="pagesathi-openai-key-help">
						<p class="description" id="pagesathi-openai-key-help">Leave blank to keep the saved key. WordPress stores it encrypted.</p></td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="pagesathi-openai-model">Model ID</label></th>
					<td><input id="pagesathi-openai-model" name="model" class="regular-text" value="<?php echo esc_attr( pagesathi_openai_model() ); ?>" required maxlength="120" <?php disabled( defined( 'PAGESATHI_OPENAI_MODEL' ) ); ?> aria-describedby="pagesathi-openai-model-help">
					<p class="description" id="pagesathi-openai-model-help"><?php echo esc_html( defined( 'PAGESATHI_OPENAI_MODEL' ) ? 'Managed by server configuration.' : 'Use a model that supports Structured Outputs.' ); ?></p></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" name="operation" value="save" class="button button-primary">Save settings</button>
				<button type="submit" form="pagesathi-openai-actions" name="operation" value="test" class="button">Test saved connection</button>
				<?php if ( $has_saved_key ) : ?>
					<button type="submit" form="pagesathi-openai-actions" name="operation" value="remove" class="button">Remove saved key</button>
				<?php endif; ?>
			</p>
		</form>
		<form id="pagesathi-openai-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pagesathi_openai_settings">
			<input type="hidden" name="_pagesathi_openai_nonce" value="<?php echo esc_attr( wp_create_nonce( 'pagesathi_openai_settings' ) ); ?>">
		</form>
	</div>
	<?php
}

add_action( 'admin_post_pagesathi_openai_settings', static function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'You are not allowed to manage PageSathi OpenAI settings.', '', [ 'response' => 403 ] );
	}
    if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
        wp_die( 'POST required.', '', [ 'response' => 405 ] );
    }
    if ( ! isset( $_POST['_pagesathi_openai_nonce'] ) || ! is_string( $_POST['_pagesathi_openai_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_pagesathi_openai_nonce'] ) ), 'pagesathi_openai_settings' ) ) {
        wp_die( 'Invalid settings request.', '', [ 'response' => 403 ] );
    }
    $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_text_field( wp_unslash( $_POST['operation'] ) ) : '';
    if ( $operation !== wp_unslash( $_POST['operation'] ?? '' ) || ! in_array( $operation, [ 'save', 'test', 'remove' ], true ) ) {
        wp_die( 'Unknown operation.', '', [ 'response' => 400 ] );
    }
	$settings = pagesathi_openai_settings();
	if ( 'test' === $operation ) {
		$status = pagesathi_openai_test_connection();
	} elseif ( 'remove' === $operation ) {
		unset( $settings['encrypted_key'] );
		$status = pagesathi_openai_update_settings( $settings ) ? 'removed' : 'save_failed';
	} else {
		$status = pagesathi_openai_save_settings(
            $settings,
            isset( $_POST['model'] ) && is_string( $_POST['model'] ) ? wp_unslash( $_POST['model'] ) : null,
            isset( $_POST['api_key'] ) && is_string( $_POST['api_key'] ) ? wp_unslash( $_POST['api_key'] ) : null
        );
	}
	set_transient( 'pagesathi_openai_notice_' . get_current_user_id(), $status, 60 );
	wp_safe_redirect( admin_url( 'options-general.php?page=pagesathi-openai' ) );
	exit;
} );

function pagesathi_openai_update_settings( array $settings ) {
	return $settings === pagesathi_openai_settings() || update_option( 'pagesathi_openai_settings', $settings, false );
}

function pagesathi_openai_save_settings( array $settings, $model, $key ) {
    if ( ! is_string( $key ) && '' === pagesathi_openai_server_key() ) {
        return 'invalid_key';
    }
    $model = trim( (string) $model );
    $key = trim( (string) $key );
	if ( ! defined( 'PAGESATHI_OPENAI_MODEL' ) ) {
		if ( ! preg_match( '/\A[a-zA-Z0-9][a-zA-Z0-9._:-]{0,119}\z/', $model ) ) {
			return 'invalid_model';
		}
		$settings['model'] = $model;
	}
	if ( '' !== $key && '' === pagesathi_openai_server_key() ) {
		if ( ! preg_match( '/\Ask-[a-zA-Z0-9_-]{12,509}\z/', $key ) ) {
			return 'invalid_key';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'encryption_failed';
		}
		$iv = random_bytes( 12 );
		$encrypted = openssl_encrypt( $key, 'aes-256-gcm', pagesathi_openai_storage_key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $encrypted ) {
			return 'encryption_failed';
		}
		$settings['encrypted_key'] = base64_encode( $iv . $tag . $encrypted );
	}
	return pagesathi_openai_update_settings( $settings ) ? 'saved' : 'save_failed';
}

function pagesathi_openai_model_url() {
	return 'https://api.openai.com/v1/models/' . rawurlencode( pagesathi_openai_model() );
}

function pagesathi_openai_test_connection() {
	$key = pagesathi_openai_key();
	if ( '' === $key ) {
		return 'missing_key';
	}
	$response = wp_safe_remote_get( pagesathi_openai_model_url(), [
		'timeout' => 10,
		'redirection' => 0,
		'limit_response_size' => 8192,
		'headers' => [ 'Authorization' => 'Bearer ' . $key ],
	] );
	$status = wp_remote_retrieve_response_code( $response );
	if ( 200 === $status ) {
		$model = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( pagesathi_openai_model() === ( $model['id'] ?? null ) ) {
			return 'connected';
		}
	}
	return [ 401 => 'auth_failed', 403 => 'auth_failed', 404 => 'model_unavailable', 429 => 'rate_limited' ][ $status ] ?? 'connection_failed';
}

function pagesathi_openai_styles() {
	$file = 'assets/css/pagesathi-openai.css';
	wp_enqueue_style( 'pagesathi-openai', plugins_url( $file, PAGESATHI__FILE__ ), [], (string) filemtime( PAGESATHI_PATH . $file ) );
}
add_action( 'pagesathi/editor/after_enqueue_styles', 'pagesathi_openai_styles' );
add_action( 'pagesathi/preview/enqueue_styles', 'pagesathi_openai_styles' );

add_action( 'pagesathi/preview/enqueue_scripts', static function () {
	if ( current_user_can( 'manage_options' ) ) {
		$file = 'assets/js/pagesathi-openai.js';
		wp_enqueue_script( 'pagesathi-openai', plugins_url( $file, PAGESATHI__FILE__ ), [], (string) filemtime( PAGESATHI_PATH . $file ), true );
	}
} );

add_action( 'pagesathi/editor/after_enqueue_scripts', static function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$file = 'assets/js/pagesathi-openai.js';
	wp_enqueue_script( 'pagesathi-openai', plugins_url( $file, PAGESATHI__FILE__ ), [ 'pagesathi-editor' ], (string) filemtime( PAGESATHI_PATH . $file ), true );
	wp_localize_script( 'pagesathi-openai', 'PageSathiOpenAI', [
		'endpoint' => rest_url( 'pagesathi-ai/v1/section' ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		'settingsUrl' => admin_url( 'options-general.php?page=pagesathi-openai' ),
		'configured' => (bool) pagesathi_openai_key(),
	] );
} );

add_action( 'rest_api_init', static function () {
	register_rest_route( 'pagesathi-ai/v1', '/section', [
		'methods' => WP_REST_Server::CREATABLE,
		'permission_callback' => static function ( WP_REST_Request $request ) {
			$id = absint( $request->get_param( 'document_id' ) );
			return $id && current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $id );
		},
		'callback' => 'pagesathi_openai_generate_section',
		'args' => [
			'document_id' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1 ],
			'prompt' => [ 'type' => 'string', 'required' => true, 'minLength' => 3, 'maxLength' => 1000 ],
		],
	] );
} );

function pagesathi_openai_generate_section( WP_REST_Request $request ) {
	$key = pagesathi_openai_key();
	if ( ! $key ) {
		return new WP_Error( 'missing_key', 'Save an API key in PageSathi OpenAI settings first.', [ 'status' => 503 ] );
	}
	$prompt = trim( $request->get_param( 'prompt' ) );
	if ( '' === $prompt ) {
		return new WP_Error( 'empty_prompt', 'Describe the section you want to build.', [ 'status' => 400 ] );
	}

	$card = [
		'type' => 'object',
		'properties' => [ 'title' => [ 'type' => 'string' ], 'text' => [ 'type' => 'string' ] ],
		'required' => [ 'title', 'text' ],
		'additionalProperties' => false,
	];
	$response = wp_safe_remote_post( 'https://api.openai.com/v1/responses', [
		'timeout' => 40,
		'redirection' => 0,
		'limit_response_size' => 65536,
		'headers' => [ 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ],
		'body' => wp_json_encode( [
			'model' => pagesathi_openai_model(),
			'store' => false,
			'max_output_tokens' => 1000,
			'instructions' => 'Draft one website section in the language of the request. Use plain text, no HTML, URLs or code. Provide a short title, introduction and up to three short cards. Use an empty button label when no button is useful.',
			'input' => $prompt,
			'text' => [ 'format' => [
				'type' => 'json_schema',
				'name' => 'pagesathi_section',
				'strict' => true,
				'schema' => [
					'type' => 'object',
					'properties' => [
						'title' => [ 'type' => 'string' ],
						'intro' => [ 'type' => 'string' ],
						'cards' => [ 'type' => 'array', 'items' => $card ],
						'button' => [ 'type' => 'string' ],
					],
					'required' => [ 'title', 'intro', 'cards', 'button' ],
					'additionalProperties' => false,
				],
			] ],
		] ),
	] );
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'openai_unavailable', 'WordPress could not reach OpenAI.', [ 'status' => 502 ] );
	}
	$status = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $status ) {
		$message = 429 === $status ? 'OpenAI quota or rate limit reached.' : 'OpenAI rejected the request. Check the API key, model and project access.';
		return new WP_Error( 'openai_rejected', $message, [ 'status' => 429 === $status ? 429 : 502 ] );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	$output = '';
	foreach ( $data['output'] ?? [] as $item ) {
		foreach ( $item['content'] ?? [] as $part ) {
			if ( 'output_text' === ( $part['type'] ?? '' ) ) {
				$output .= $part['text'] ?? '';
			}
		}
	}
	$section = json_decode( $output, true );
	if ( 'completed' !== ( $data['status'] ?? '' ) || ! is_string( $section['title'] ?? null ) || ! is_string( $section['intro'] ?? null ) || ! is_array( $section['cards'] ?? null ) || ! is_string( $section['button'] ?? null ) ) {
		return new WP_Error( 'invalid_section', 'OpenAI did not return a usable section. Try a shorter prompt.', [ 'status' => 502 ] );
	}
	$cards = [];
	foreach ( array_slice( $section['cards'], 0, 3 ) as $entry ) {
		if ( is_string( $entry['title'] ?? null ) && is_string( $entry['text'] ?? null ) ) {
			$cards[] = [ 'title' => sanitize_text_field( $entry['title'] ), 'text' => sanitize_textarea_field( $entry['text'] ) ];
		}
	}
	return [
		'title' => sanitize_text_field( $section['title'] ),
		'intro' => sanitize_textarea_field( $section['intro'] ),
		'cards' => $cards,
		'button' => sanitize_text_field( $section['button'] ),
	];
}
