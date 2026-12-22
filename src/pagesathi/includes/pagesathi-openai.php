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
    if ( ! isset( $_POST['operation'] ) || ! in_array( $_POST['operation'], [ 'save', 'test', 'remove' ], true ) ) {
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
            isset( $_POST['model'] ) && is_string( $_POST['model'] ) ? filter_var( wp_unslash( $_POST['model'] ), FILTER_VALIDATE_REGEXP, [ 'options' => [ 'regexp' => '/\A[ a-zA-Z0-9._:-]{1,120}\z/' ] ] ) : null,
            isset( $_POST['api_key'] ) && is_string( $_POST['api_key'] ) ? filter_var( wp_unslash( $_POST['api_key'] ), FILTER_VALIDATE_REGEXP, [ 'options' => [ 'regexp' => '/\A[ a-zA-Z0-9_-]{0,512}\z/' ] ] ) : null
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

// Scope the layout to generated navigation rows, including previously saved templates.
add_action( 'pagesathi/frontend/container/before_render', static function ( $element ) {
	if ( 'Header columns' !== $element->get_settings( '_title' ) ) return;
	if ( false !== strpos( (string) $element->get_settings( 'css_classes' ), 'ps-ai-header-row' ) ) return;
	$children = $element->get_children();
	if ( ! isset( $children[0], $children[1] ) || 'Brand' !== $children[0]->get_settings( '_title' ) || 'Navigation' !== $children[1]->get_settings( '_title' ) ) return;
	$element->add_render_attribute( '_wrapper', 'class', 'ps-ai-header-row' );
} );

function pagesathi_ai_header_styles() {
	static $added = false;
	if ( $added || ! wp_style_is( 'pagesathi-frontend', 'registered' ) ) return;
	$added = wp_add_inline_style( 'pagesathi-frontend', <<<'CSS'
.pagesathi .e-con.ps-ai-header-row {
 display:flex;flex-flow:row wrap;align-items:center;justify-content:space-between;
 width:100%;max-width:100%;min-width:0;gap:12px 22px;padding:0;position:relative;overflow:visible
}
.pagesathi .ps-ai-header-row>.e-con {
 width:auto;max-width:100%;min-width:0;min-height:0;flex:0 1 auto;
 padding:0;gap:10px;flex-flow:row nowrap;align-items:center;justify-content:flex-end
}
.pagesathi .ps-ai-header-row>.e-con:first-child{justify-content:flex-start;max-width:min(44%,210px)}
.pagesathi .ps-ai-header-row>.e-con:first-child img{display:block;width:100%;height:auto;max-width:156px}
.pagesathi .ps-ai-header-row .pagesathi-heading-title{font-size:clamp(17px,2vw,22px);line-height:1.2;overflow-wrap:anywhere}
.pagesathi .ps-ai-header-row>.e-con:has(.pagesathi-widget-nav-menu){flex:1 1 280px;position:static}
.pagesathi .ps-ai-header-row .pagesathi-widget-nav-menu{min-width:0;position:static;width:100%}
.pagesathi .ps-ai-header-row .pagesathi-nav-menu--main>.pagesathi-nav-menu{display:flex;justify-content:flex-end;gap:2px clamp(12px,1.4vw,24px);flex-wrap:wrap}
.pagesathi .ps-ai-header-row>.e-con:not(:last-child) .pagesathi-nav-menu--main>.pagesathi-nav-menu{justify-content:center}
.pagesathi .ps-ai-header-row .pagesathi-nav-menu--main>.pagesathi-nav-menu>li>a.pagesathi-item{font-size:15px;line-height:1.45;padding:10px 0}
.pagesathi .ps-ai-header-row .pagesathi-nav-menu--main .as-mobile-link{display:none}
.pagesathi .ps-ai-header-row>.e-con>.pagesathi-element{min-width:0;max-width:100%;flex-grow:0}
.pagesathi .ps-ai-header-row .pagesathi-widget-button,.pagesathi .ps-ai-header-row .pagesathi-widget-woocommerce-menu-cart{width:auto;flex:none}
.pagesathi .ps-ai-header-row a.pagesathi-button{font-size:14px;line-height:1.25;padding:11px 13px;border-radius:9px;white-space:nowrap;min-height:42px;display:inline-flex;align-items:center;justify-content:center}
.pagesathi .ps-ai-header-row .pagesathi-menu-cart__toggle_button .pagesathi-button-text{display:none}
.pagesathi .ps-ai-header-row a.pagesathi-menu-cart__toggle_button{width:44px;padding:8px;background:#fff;color:#152539;border:1px solid #d5deea}
.pagesathi .ps-ai-header-row .pagesathi-widget-search{flex:1 1 210px;width:210px;min-width:0}
.pagesathi .ps-ai-header-row .e-search-form{display:flex;gap:0;align-items:center;height:42px;background:white;border:1px solid #c9d5df;border-radius:10px;overflow:visible}
.pagesathi .ps-ai-header-row .e-search-input-wrapper{flex:1 1 auto;min-width:0}
.pagesathi .ps-ai-header-row input.e-search-input{width:100%;min-width:0;min-height:0;height:38px;font-size:16px;padding:0 10px;color:#142238;background:white;border:none;border-radius:10px}
.pagesathi .ps-ai-header-row input.e-search-input::placeholder{color:#516173;opacity:1}
.pagesathi .ps-ai-header-row form.e-search-form button.e-search-submit{height:36px;min-height:0;margin-inline-end:2px;padding:0 10px;font-size:13px;font-weight:600;color:white;background:#192c49;border-radius:8px;min-width:36px;padding:0}
.pagesathi .ps-ai-header-row :is(a,button,input,.pagesathi-menu-toggle):focus-visible{outline:3px solid #317ad2;outline-offset:2px}
.pagesathi .ps-ai-header-row .e-search.hidden{visibility:visible;opacity:1}
.pagesathi .ps-ai-header-row button.e-search-submit{width:36px;flex:none;min-width:36px;position:relative;padding:0}
.pagesathi .ps-ai-header-row button.e-search-submit span{position:absolute;width:1px;height:1px;clip-path:inset(50%);overflow:hidden}
.pagesathi .ps-ai-header-row button.e-search-submit::before,.pagesathi .ps-ai-header-row button.e-search-submit::after{content:"";position:absolute;display:block}
.pagesathi .ps-ai-header-row button.e-search-submit::before{width:13px;height:13px;border:2px solid currentColor;border-radius:50%;top:9px;left:9px}
.pagesathi .ps-ai-header-row button.e-search-submit::after{width:8px;height:2px;background:currentColor;transform:rotate(45deg);left:20px;top:22px}
.pagesathi .ps-ai-header-row .e-search-submit svg{display:none}
.pagesathi .ps-ai-header-row .e-search-label:has(.pagesathi-screen-only){position:absolute;width:1px;height:1px;overflow:hidden}
.pagesathi .ps-ai-header-row.ps-ai-inverse>.e-con:first-child img{background:#fff;padding:5px 8px;border-radius:10px;box-sizing:border-box}
.pagesathi .ps-ai-header-row .pagesathi-widget-search .e-search form.e-search-form button.e-search-submit{background:#192c49!important;color:#fff!important;border-radius:8px!important;padding:0!important;min-height:36px!important;width:36px;height:36px}
.pagesathi .ps-ai-header-row .e-search-input:placeholder-shown+svg{visibility:hidden}
@media(min-width:1025px) and (max-width:1150px){
 .pagesathi .ps-ai-header-row>.e-con:has(.pagesathi-widget-search){flex:1 0 100%;flex-wrap:wrap}
}
@media(max-width:1024px){
 .pagesathi .e-con.ps-ai-header-row{gap:10px 14px}
 .pagesathi .ps-ai-header-row>.e-con:first-child{max-width:calc(100% - 72px)}
 .pagesathi .ps-ai-header-row>.e-con:first-child img{max-width:134px}
 .pagesathi .ps-ai-header-row>.e-con:has(.pagesathi-widget-nav-menu){flex:0 0 44px;order:3}
 .pagesathi .ps-ai-header-row .pagesathi-menu-toggle{width:44px;height:44px;margin:0;padding:0;border:1px solid #d1dae5;border-radius:10px;justify-content:center;background:#fff;color:#142238}
 .pagesathi .ps-ai-header-row .pagesathi-widget-nav-menu .pagesathi-menu-toggle svg{fill:#142238!important}
 .pagesathi .ps-ai-header-row nav.pagesathi-nav-menu--dropdown{position:absolute;inset-inline-end:0;top:calc(100% + 5px);z-index:99;width:min(100%,380px);background:white;border-radius:12px;box-shadow:0 14px 32px #14223824}
 .pagesathi .ps-ai-header-row .pagesathi-menu-toggle.pagesathi-active+nav.pagesathi-nav-menu--dropdown{max-height:60vh;overflow:auto}
 .pagesathi .ps-ai-header-row nav.pagesathi-nav-menu--dropdown a.pagesathi-item{min-height:44px;color:#142238;background:white;padding:12px 16px}
 .pagesathi .ps-ai-header-row nav.pagesathi-nav-menu--dropdown a.pagesathi-item:hover{background:#edf4ff}
 .pagesathi .ps-ai-header-row>.e-con:has(.pagesathi-widget-search){margin-inline-start:auto}
 .pagesathi .ps-ai-header-row>.e-con:nth-child(3):not(:has(.pagesathi-widget-search)){margin-inline-start:auto}
}
@media(max-width:620px){
 .pagesathi .ps-ai-header-row>.e-con:nth-child(3){order:4;flex:1 0 100%;justify-content:space-between;flex-wrap:wrap;gap:8px}
 .pagesathi .ps-ai-header-row .pagesathi-widget-search{flex:1 1 145px}
 .pagesathi .ps-ai-header-row a.pagesathi-button{padding:10px;font-size:14px}
}
CSS
	);
}
add_action( 'pagesathi/frontend/after_enqueue_styles', 'pagesathi_ai_header_styles' );
add_action( 'pagesathi/preview/enqueue_styles', 'pagesathi_ai_header_styles' );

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
	wp_enqueue_script( 'pagesathi-openai', plugins_url( $file, PAGESATHI__FILE__ ), [ 'pagesathi-editor', 'pagesathi-v2-editor-app-bar' ], (string) filemtime( PAGESATHI_PATH . $file ), true );
	wp_localize_script( 'pagesathi-openai', 'PageSathiOpenAI', [
		'endpoint' => rest_url( 'pagesathi-ai/v1/section' ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		'settingsUrl' => admin_url( 'options-general.php?page=pagesathi-openai' ),
		'configured' => (bool) pagesathi_openai_key(),
		'pageRoles' => pagesathi_studio_page_roles(),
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
			'prompt' => [ 'type' => 'string', 'required' => true, 'minLength' => 3, 'maxLength' => 16000 ],
			'mode' => [ 'type'=>'string', 'enum'=>[ 'template','product','section','page','site','redesign','save','css','seo','rewrite','image' ], 'default'=>'section' ],
			'style' => [ 'type'=>'string', 'enum'=>[ 'sky','warm','night','auto' ], 'default'=>'auto' ],
		],
	] );
} );

function pagesathi_studio_object( $props ) {
	return [ 'type'=>'object', 'properties'=>$props, 'required'=>array_keys( $props ), 'additionalProperties'=>false ];
}

function pagesathi_studio_text( $text, $limit = 500 ) {
	if ( ! is_string( $text ) ) return '';
	// Generated copy must stay plain text even in widgets that evaluate shortcodes.
	return wp_html_excerpt( str_replace( [ '[', ']', '{', '}' ], [ '(', ')', '(', ')' ], sanitize_textarea_field( $text ) ), $limit );
}

function pagesathi_studio_section( $raw ) {
	if ( ! is_array( $raw ) || ! is_array( $raw['cards'] ?? null ) ) return false;
	$title = pagesathi_studio_text( $raw['title'] ?? '', 150 );
	if ( ! $title ) return false;
	$cards = [];
	foreach ( array_slice( $raw['cards'], 0, 3 ) as $card ) {
		$name = pagesathi_studio_text( $card['title'] ?? '', 100 );
		if ( $name ) $cards[] = [ 'title'=>$name, 'text'=>pagesathi_studio_text( $card['text'] ?? '', 320 ) ];
	}
	$format = in_array( $raw['format'] ?? '', [ 'icon-list','divider' ], true ) ? $raw['format'] : 'cards';
	if ( 'cards' !== $format ) {
		$widget = \PageSathi\Plugin::$instance->widgets_manager->get_widget_types( $format );
		if ( ! $widget || ! $widget->show_in_panel() ) $format = 'cards';
	}
	return [ 'format'=>$format, 'title'=>$title, 'intro'=>pagesathi_studio_text( $raw['intro'] ?? '' ), 'cards'=>$cards, 'button'=>pagesathi_studio_text( $raw['button'] ?? '', 60 ) ];
}

function pagesathi_studio_layout( $sections, $design, $full ) {
	$style = $design['palette'];
	$space = [ 'compact'=>'20', 'regular'=>'32', 'airy'=>'48' ][ $design['density'] ];
	$font = 'editorial' === $design['type'] ? 'Georgia' : 'Arial';
	$widget = static function ( $type, $settings ) {
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'widget', 'widgetType'=>$type, 'settings'=>$settings, 'elements'=>[] ];
	};
	$box = static function ( $elements, $settings = [] ) {
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'container', 'settings'=>$settings + [ 'content_width'=>'full', 'flex_direction'=>'column' ], 'elements'=>$elements ];
	};
	$blocks = [];
	foreach ( $sections as $i=>$section ) {
		$dark = 'night' === $style;
		$ink = $dark ? '#f8fafc' : '#16243c';
		$paper = $dark ? '#142238' : ( 'warm' === $style ? '#fff4e8' : '#edf4ff' );
		$accent = 'warm' === $style ? '#a43912' : '#194fb5';
		$heading = static function ( $text, $tag ) use ( $widget, $ink, $font ) {
			return $widget( 'heading', [ 'title'=>esc_html( $text ), 'header_size'=>$tag, 'title_color'=>$ink, 'typography_typography'=>'custom', 'typography_font_family'=>$font ] );
		};
		$paragraph = static function ( $text ) use ( $widget, $ink ) {
			return $widget( 'text-editor', [ 'editor'=>'<p>' . esc_html( $text ) . '</p>', 'text_color'=>$ink ] );
		};
		$pad = static function ( $value ) {
			return [ 'unit'=>'px', 'top'=>$value, 'right'=>$value, 'bottom'=>$value, 'left'=>$value, 'isLinked'=>true ];
		};
		$children = [ $heading( $section['title'], $full && ! $i ? 'h1' : 'h2' ) ];
		$format = $section['format'] ?? 'cards';
		if ( 'divider' === $format ) $children[] = $widget( 'divider', [ 'color'=>$ink ] );
		if ( $section['intro'] ) $children[] = $paragraph( $section['intro'] );
		$cards = [];
		foreach ( $section['cards'] as $card ) {
			$cards[] = $box( [ $heading( $card['title'], 'h3' ), $paragraph( $card['text'] ) ], [
				'background_background'=>'classic', 'background_color'=>$dark ? '#243854' : '#ffffff', 'padding'=>$pad( '18' ),
			] );
		}
		if ( $cards && 'icon-list' === $format ) {
			$list = [];
			foreach ( $section['cards'] as $card ) {
				$list[] = [ '_id'=>wp_generate_password( 7, false ), 'text'=>esc_html( $card['title'] . ( $card['text'] ? ' — ' . $card['text'] : '' ) ), 'selected_icon'=>[ 'value'=>'fas fa-check', 'library'=>'fa-solid' ] ];
			}
			$children[] = $box( [ $widget( 'icon-list', [ 'icon_list'=>$list ] ) ], [ 'background_background'=>'classic', 'background_color'=>'#ffffff', 'padding'=>$pad( '18' ) ] );
		} elseif ( $cards ) $children[] = $box( $cards, [ 'flex_direction'=>'stack' === $design['layout'] ? 'column' : 'row', 'flex_direction_mobile'=>'column' ] );
		if ( $section['button'] ) $children[] = $widget( 'button', [
			'text'=>esc_html( $section['button'] ), 'link'=>[ 'url'=>'#' ], 'background_color'=>$accent, 'button_text_color'=>'#ffffff',
		] );
		$blocks[] = $box( $children, [ 'padding'=>$pad( $space ), 'padding_mobile'=>$pad( '16' ), 'background_background'=>'classic', 'background_color'=>$paper ] );
	}
	return $full ? $box( $blocks ) : $blocks[0];
}

function pagesathi_studio_save( $token, $id ) {
	if ( ! current_user_can( 'edit_pages' ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) return new WP_Error( 'forbidden', 'Draft access denied.', [ 'status'=>403 ] );
	$key = 'ps_ai_' . get_current_user_id() . '_' . $id . '_' . $token;
	$pages = get_transient( $key );
	if ( ! $pages || ! delete_transient( $key ) ) return new WP_Error( 'expired', 'Preview expired or already saved. Generate a new preview.', [ 'status'=>409 ] );
	$links = [];
	foreach ( $pages as $page ) {
		$post = wp_insert_post( wp_slash( [
			'post_type'=>'page', 'post_status'=>'draft', 'post_title'=>$page['name'],
			'meta_input'=>[ '_pagesathi_data'=>wp_json_encode( [ $page['model'] ] ), '_pagesathi_version'=>PAGESATHI_VERSION, '_pagesathi_edit_mode'=>'builder', '_pagesathi_document_type'=>'wp-page' ],
		] ), true );
		if ( is_wp_error( $post ) || ! $post || ! get_post_meta( $post, '_pagesathi_data', true ) ) break;
		$links[] = [ 'name'=>$page['name'], 'url'=>admin_url( 'post.php?post=' . $post . '&action=pagesathi' ) ];
	}
	return [ 'links'=>$links, 'total'=>count( $pages ) ];
}

// Use registered native widgets only. Product data stays in WooCommerce.
function pagesathi_studio_product_widgets( $id, $available = null ) {
	$ps = \PageSathi\Plugin::$instance;
	$doc = $ps->documents->get( $id );
	if ( ! $doc || 'product' !== $doc->get_name() || 'product' === get_post_type( $id ) ) {
		return new WP_Error( 'product_template', 'Open Theme Builder → Single Product to create this layout.', [ 'status'=>400 ] );
	}
	$widgets = [];
	foreach ( [ 'images','title','price','add-to-cart','rating','short-description','stock','meta','data-tabs','related','upsell','breadcrumb' ] as $role ) {
		$name = 'breadcrumb' === $role ? 'woocommerce-breadcrumb' : 'woocommerce-product-' . $role;
		$instance = $ps->widgets_manager->get_widget_types( $name );
		if ( ( null === $available || ( is_array( $available ) && in_array( $name, $available, true ) ) ) && $instance && $instance->show_in_panel() ) $widgets[$role] = $name;
	}
	if ( ! $doc->is_editable_by_current_user() || ! class_exists( 'WooCommerce' ) || array_diff( [ 'images','title','price','add-to-cart' ], array_keys( $widgets ) ) ) {
		return new WP_Error( 'product_widgets', 'Enable WooCommerce and PageSathi Pro product widgets first.', [ 'status'=>400 ] );
	}
	return $widgets;
}

function pagesathi_studio_product_layout( $raw, $design, $widgets ) {
	if ( ! is_array( $raw['widgets'] ?? null ) ) return false;
	$roles = [];
	foreach ( $raw['widgets'] as $role ) {
		if ( ! is_string( $role ) || ! isset( $widgets[$role] ) ) return false;
		$roles[$role] = true;
	}
	foreach ( [ 'images','title','price','add-to-cart' ] as $role ) $roles[$role] = true;
	$make = static function ( $role ) use ( $widgets ) {
		$settings = [];
		if ( 'title' === $role ) {
			$settings['__dynamic__']['title'] = \PageSathi\Plugin::$instance->dynamic_tags->tag_data_to_tag_text( null, 'woocommerce-product-title-tag' );
		}
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'widget', 'widgetType'=>$widgets[$role], 'settings'=>$settings ?: (object) [], 'elements'=>[] ];
	};
	$box = static function ( $title, $children, $settings = [] ) {
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'container', 'settings'=>$settings + [ '_title'=>$title, 'content_width'=>'full', 'flex_direction'=>'column' ], 'elements'=>$children ];
	};
	$pad = static function ( $size ) {
		return [ 'top'=>$size, 'bottom'=>$size, 'left'=>$size, 'right'=>$size, 'unit'=>'px', 'isLinked'=>true ];
	};
	$stack = 'stack' === $design['layout'];
	$width = [ 'width'=>[ 'unit'=>'%', 'size'=>$stack ? 100 : 50 ], 'width_mobile'=>[ 'unit'=>'%', 'size'=>100 ] ];
	$panel = [ 'background_background'=>'classic', 'background_color'=>'#ffffff', 'padding'=>$pad( '20' ), 'padding_mobile'=>$pad( '12' ) ];
	$details = [];
	foreach ( [ 'title','rating','price','short-description','stock','add-to-cart','meta' ] as $role ) {
		if ( isset( $roles[$role] ) ) $details[] = $make( $role );
	}
	$columns = [
		$box( 'Gallery', [ $make( 'images' ) ], $width + $panel ),
		$box( 'Product details', $details, $width + $panel ),
	];
	$blocks = [];
	if ( isset( $roles['breadcrumb'] ) ) $blocks[] = $box( 'Breadcrumb', [ $make( 'breadcrumb' ) ], $panel );
	$blocks[] = $box( 'Product overview', $columns, [ 'flex_direction'=>$stack ? 'column' : 'row', 'flex_direction_mobile'=>'column' ] );
	foreach ( [ 'data-tabs','upsell','related' ] as $role ) {
		if ( isset( $roles[$role] ) ) $blocks[] = $box( ucfirst( $role ), [ $make( $role ) ], $panel );
	}
	$color = [ 'sky'=>'#edf4ff', 'night'=>'#142238', 'warm'=>'#fff4e8' ][$design['palette']];
	$space = [ 'regular'=>'24','compact'=>'12','airy'=>'40' ][$design['density']];
	$model = $box( 'Product layout', $blocks, [ 'content_width'=>'boxed', 'background_background'=>'classic', 'background_color'=>$color, 'padding'=>$pad( $space ), 'padding_mobile'=>$pad( '10' ) ] );
	return [ 'model'=>$model, 'sections'=>[ [ 'title'=>$stack ? 'Stacked product' : 'Two columns · stacked on mobile', 'intro'=>implode( ' · ', array_keys( $roles ) ) ] ] ];
}


// A document selects its own allowed roles. The model never supplies widget IDs, links or settings.
function pagesathi_studio_page_roles() {
	$roles = [];
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( [ 'cart','checkout','myaccount','shop' ] as $name ) {
			$id = wc_get_page_id( $name );
			if ( $id > 0 ) $roles[$id] = $name;
		}
	}
	if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
		$roles[(int) get_option( 'page_on_front' )] = 'home';
	}
	return $roles;
}

function pagesathi_studio_template_spec( $id, $available, $requested ) {
	$ps = \PageSathi\Plugin::$instance;
	$doc = $ps->documents->get( $id );
	$bad = new WP_Error( 'template_context', 'Open the matching editable template in Theme Builder or the assigned WooCommerce page.', [ 'status'=>400 ] );
	if ( ! $doc || ! $doc->is_editable_by_current_user() || ! is_array( $available ) ) return $bad;
	$type = $doc->get_name();
	if ( 'wp-page' === $type ) {
		$type = pagesathi_studio_page_roles()[$id] ?? '';
		if ( in_array( $type, [ 'cart','checkout','myaccount' ], true ) ) {
			$content = (string) get_post_field( 'post_content', $id );
			$block = 'myaccount' === $type ? 'my_account' : $type;
			if ( has_shortcode( $content, 'woocommerce_' . $block ) || has_block( 'woocommerce/' . $type, $content ) ) {
				return new WP_Error( 'existing_checkout', 'This page already has WooCommerce content. Review its blocks or shortcode before adding another layout.', [ 'status'=>409 ] );
			}
		}
	}
	$specs = [
		'header'=>[ 'brand', 'navigation search account cart-icon start' ],
		'footer'=>[ 'brand copyright', 'navigation links social search account' ],
		'single'=>[ 'title content', 'image author meta' ],
		'single-page'=>[ 'content', 'title image' ],
		'single-post'=>[ 'title content', 'image author meta' ],
		'loop-item'=>[ 'title', 'image excerpt meta' ],
		'archive'=>[ 'archive-title posts', 'search' ],
		'search-results'=>[ 'archive-title posts', 'search' ],
		'product-archive'=>[ 'archive-title products', 'breadcrumb search' ],
		'error-404'=>[ 'heading home', 'search copy' ],
		'popup'=>[ 'heading', 'copy home form' ],
		'cart'=>[ 'cart', 'heading' ],
		'checkout'=>[ 'checkout', 'heading' ],
		'myaccount'=>[ 'account-area', 'heading' ],
	];
	if ( ! isset( $specs[$type] ) || $type !== $requested ) return $bad;
	$logo = has_custom_logo() || ! empty( $ps->kits_manager->get_active_kit()->get_settings( 'site_logo' )['id'] );
	$names = [
		'brand'=>$logo ? 'theme-site-logo' : 'theme-site-title', 'navigation'=>'nav-menu',
		'search'=>'search', 'cart-icon'=>'woocommerce-menu-cart', 'account'=>'button', 'home'=>'button', 'start'=>'button',
		'copyright'=>'text-editor', 'links'=>'icon-list', 'social'=>'social-icons',
		'title'=>'theme-post-title', 'content'=>'theme-post-content', 'excerpt'=>'theme-post-excerpt',
		'image'=>'theme-post-featured-image', 'author'=>'author-box', 'meta'=>'post-info',
		'archive-title'=>'theme-archive-title', 'posts'=>'archive-posts', 'products'=>'wc-archive-products',
		'breadcrumb'=>'woocommerce-breadcrumb', 'heading'=>'heading', 'copy'=>'text-editor', 'form'=>'form',
		'cart'=>'woocommerce-cart','checkout'=>'woocommerce-checkout-page','account-area'=>'woocommerce-my-account',
	];
	$required = explode( ' ', $specs[$type][0] );
	$widgets = [];
	foreach ( array_merge( $required, explode( ' ', $specs[$type][1] ) ) as $role ) {
		$name = $names[$role];
		if ( ! in_array( $name, $available, true ) ) continue;
		$widget = $ps->widgets_manager->get_widget_types( $name );
		// Post Content is exposed only in single-document widget settings.
		if ( $widget && ( 'content' === $role || $widget->show_in_panel() ) ) $widgets[$role] = $name;
	}
	if ( array_diff( $required, array_keys( $widgets ) ) ) {
		return new WP_Error( 'missing_template_widget', 'Enable the required widgets for this template and check PageSathi Pro before generating.', [ 'status'=>400 ] );
	}
	$home_button = in_array( 'button', $available, true ) && $ps->widgets_manager->get_widget_types( 'button' );
	$available = array_values( array_intersect( [ 'image','button','nav-menu' ], $available, array_keys( $ps->widgets_manager->get_widget_types() ) ) );
	return compact( 'type','required','widgets','home_button','available' );
}

function pagesathi_studio_nav_slug( $type, $prompt ) {
	$menus = array_filter( wp_get_nav_menus(), static function ( $m ) { return $m->count > 0; } );
	$locations = get_nav_menu_locations();
	if ( preg_match( '/\bmenu\s*[:=]\s*([a-z0-9_-]+)/i', $prompt, $match ) ) {
		foreach ( $menus as $m ) if ( $m->slug === strtolower( $match[1] ) ) return $m->slug;
		return '';
	}
	foreach ( 'footer' === $type ? [ 'footer','footer-menu' ] : [ 'primary','header','main','menu-1' ] as $loc ) {
		foreach ( $menus as $m ) if ( (int) ( $locations[$loc] ?? 0 ) === (int) $m->term_id ) return $m->slug;
	}
	return 1 === count( $menus ) ? reset( $menus )->slug : '';
}

function pagesathi_studio_header_style( $input ) {
	if ( preg_match( '/\b(?:not|without|no)\s+appsathi\b|appsathi\s+(?:nahi|nhi)/i', $input ) ) return '';
	if ( preg_match( '/\bapp\s*sathi\b/i', $input ) ) return 'appsathi';
	if ( preg_match( '/\bminimal(?:ist)?\b/i', $input ) ) return 'minimal';
	if ( preg_match( '/\bshop header\b/i', $input ) ) return 'shop';
	return '';
}

function pagesathi_studio_template_layout( $raw, $design, $spec, $prompt ) {
	if ( ! is_array( $raw['roles'] ?? null ) || count( $raw['roles'] ) > 24 ) return false;
	$type = $spec['type'];
	$names = $spec['widgets'];
	$use = array_fill_keys( $spec['required'], true );
	foreach ( $raw['roles'] as $role ) {
		if ( ! is_string( $role ) || ! isset( $names[$role] ) ) return false;
		$use[$role] = true;
	}
	$style = 'header' === $type ? pagesathi_studio_header_style( $prompt ) : '';
	$sticky = true === ( $raw['sticky'] ?? false ) && preg_match( '/\bsticky\b|स्टिकी/iu', $prompt );
	if ( $style ) {
		if ( 'appsathi' === $style ) {
			$ref = apply_filters( 'pagesathi_ai_header_reference', null, $spec['available'] ?? [], $sticky );
			if ( is_array( $ref ) && isset( $ref['model'], $ref['sections'] ) ) return $ref;
		}
		$roles = [
			'appsathi'=>[ 'brand','navigation','account','start' ],
			'minimal'=>[ 'brand','navigation' ],
			'shop'=>[ 'brand','navigation','search','account','cart-icon' ],
		];
		$use = array_fill_keys( array_intersect( $roles[$style], array_keys( $names ) ), true );
		if ( 'appsathi' === $style ) $design['palette'] = 'sky';
	}
	if ( 'header' === $type && isset( $names['navigation'] ) && ! preg_match( '/\b(?:no|without|hide|remove)\s+(?:the\s+)?(?:menu|nav|navigation)\b|(?:menu|navigation)\s+(?:nahi|nhi|hatao)/iu', $prompt ) ) {
		$use['navigation'] = true;
	}
	$ps = \PageSathi\Plugin::$instance;
	$dark = 'night' === $design['palette'];
	$bg = $dark ? '#101c30' : ( 'warm' === $design['palette'] ? '#fff6ef' : '#ffffff' );
	$ink = $dark ? '#f8fafc' : '#152539';
	$accent = '#194eb4';
	foreach ( (array) $ps->kits_manager->get_active_kit()->get_settings( 'system_colors' ) as $color ) {
		if ( 'primary' === ( $color['_id'] ?? '' ) && preg_match( '/^#[0-9a-f]{6}$/iD', $color['color'] ?? '' ) ) $accent = $color['color'];
	}
	if ( 'appsathi' === $style ) $accent = '#ff823e';
	$rgb = array_map( static function ( $n ) {
		$c = hexdec( $n ) / 255;
		return $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}, str_split( substr( $accent, 1 ), 2 ) );
	$contrast = ( 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] ) > 0.179 ? '#000000' : '#ffffff';
	$make = static function ( $name, $settings = [] ) {
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'widget','widgetType'=>$name, 'settings'=>$settings ?: (object) [], 'elements'=>[] ];
	};
	$box = static function ( $name, $elements, $settings = [] ) {
		return [ 'id'=>wp_generate_password( 7, false ), 'elType'=>'container', 'elements'=>array_values( $elements ),
			'settings'=>$settings + [ '_title'=>$name, 'content_width'=>'full','flex_direction'=>'column','flex_direction_mobile'=>'column' ] ];
	};
	$tag = static function ( $name ) use ( $ps ) { return $ps->dynamic_tags->tag_data_to_tag_text( null, $name ); };
	$heading = pagesathi_studio_text( $raw['heading'] ?? '', 110 );
	$copy = pagesathi_studio_text( $raw['copy'] ?? '', 320 );
	$notes = [];
	$items = [];
	foreach ( $use as $role=>$enabled ) {
		$name = $names[$role];
		$s = [];
		switch ( $role ) {
			case 'brand':
				if ( 'header' === $type && 'theme-site-title' === $name && in_array( 'image', $spec['available'] ?? [], true ) ) {
					$reference = apply_filters( 'pagesathi_ai_header_reference', null, $spec['available'], false );
					$logo = $reference['model']['elements'][0]['elements'][0] ?? [];
					if ( 'image' === ( $logo['widgetType'] ?? '' ) && ! empty( $logo['settings']['image']['id'] ) ) {
						$items['brand'] = $make( 'image', [ 'image'=>$logo['settings']['image'], 'image_size'=>'full', 'link_to'=>'custom', 'link'=>[ 'url'=>home_url( '/' ) ] ] );
						continue 2;
					}
				}
				if ( 'theme-site-logo' === $name ) {
					$s = [ '__dynamic__'=>[ 'image'=>$tag( 'site-logo' ) ], 'width'=>[ 'unit'=>'px','size'=>148 ], 'link_to'=>'custom','link'=>[ 'url'=>home_url( '/' ) ] ];
				} else {
					$s = [ '__dynamic__'=>[ 'title'=>$tag( 'site-title' ), 'link'=>$tag( 'site-url' ) ], 'header_size'=>'div','title_color'=>$ink ];
					$notes[] = 'No site logo found. Using the site title.';
				}
				break;
			case 'search':
				if ( 'header' === $type ) $s['search_input_placeholder_text'] = __( 'Search', 'pagesathi' );
				break;
			case 'navigation':
				$slug = pagesathi_studio_nav_slug( $type, $prompt );
				if ( 'header' === $type && ! preg_match( '/\bmenu\s*[:=]/i', $prompt ) ) $slug = apply_filters( 'pagesathi_ai_header_menu', $slug );
				if ( ! $slug ) {
					if ( empty( $spec['home_button'] ) ) {
						$notes[] = 'Navigation omitted. Assign a WordPress menu first.';
						continue 2;
					}
					$notes[] = 'Using a Home link. Assign a WordPress menu or specify menu:your-menu-slug in the prompt.';
					$items['home'] = $make( 'button', [ 'text'=>__( 'Home', 'pagesathi' ), 'link'=>[ 'url'=>home_url( '/' ) ],'background_color'=>$accent,'button_text_color'=>$contrast ] );
					continue 2;
				}
				$s = [ 'menu'=>$slug, 'layout'=>'header' === $type ? 'horizontal' : 'vertical', 'dropdown'=>'tablet', 'color_menu_item'=>$ink, 'toggle_color'=>'header' === $type ? '#142238' : $ink ];
				break;
			case 'start':
				$page = get_page_by_path( 'plans' );
				$url = $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
				if ( ! $url ) $notes[] = 'Set the Get started button link before publishing.';
				$s = [ 'text'=>__( 'Get started', 'pagesathi' ), 'link'=>[ 'url'=>$url ],'background_color'=>$accent,'button_text_color'=>$contrast, 'border_radius'=>[ 'unit'=>'px','top'=>'10','right'=>'10','bottom'=>'10','left'=>'10','isLinked'=>true ] ];
				break;
			case 'account':
			case 'home':
				$account = 'account' === $role;
				$url = $account ? ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'myaccount' ) > 0 ? wc_get_page_permalink( 'myaccount' ) : wp_login_url() ) : home_url( '/' );
				$s = [ 'text'=>$account ? __( 'Log in', 'pagesathi' ) : __( 'Home', 'pagesathi' ),'link'=>[ 'url'=>$url ],'background_color'=>$accent,'button_text_color'=>$contrast ];
				if ( 'header' === $type && $account ) {
					$s['background_color'] = '#00000000';
					$s['button_text_color'] = $ink;
				}
				break;
			case 'links':
				$links = [];
				foreach ( [ home_url( '/' )=>__( 'Home', 'pagesathi' ), get_privacy_policy_url()=>__( 'Privacy Policy', 'pagesathi' ), get_post_type_archive_link( 'product' )=>__( 'Shop', 'pagesathi' ) ] as $url=>$text ) {
					if ( $url ) $links[] = [ '_id'=>wp_generate_password( 7, false ),'text'=>$text,'link'=>[ 'url'=>$url ],'selected_icon'=>[ 'value'=>'','library'=>'' ] ];
				}
				$s = [ 'icon_list'=>$links, 'text_color'=>$ink ];
				break;
			case 'copyright':
				$s = [ 'editor'=>'<p>© ' . esc_html( wp_date( 'Y' ) . ' ' . pagesathi_studio_text( get_bloginfo( 'name' ) ) ) . '</p>', 'text_color'=>$ink ];
				break;
			case 'social':
				if ( ! preg_match( '/\bsocial|facebook|instagram|linkedin|सोशल/iu', $prompt ) ) continue 2;
				$s['social_icon_list'] = [];
				foreach ( [ 'facebook','instagram','linkedin' ] as $network ) {
					$s['social_icon_list'][] = [ '_id'=>wp_generate_password( 7, false ), 'social_icon'=>[ 'value'=>'fab fa-' . $network, 'library'=>'fa-brands' ],'link'=>[ 'url'=>'' ] ];
				}
				$notes[] = 'Set social profile links before publishing.';
				break;
			case 'title':
			case 'archive-title':
				$s = [ '__dynamic__'=>[ 'title'=>$tag( 'title' === $role ? 'post-title' : 'archive-title' ) ], 'header_size'=>'loop-item' === $type ? 'h2' : 'h1','title_color'=>$ink ];
				if ( 'loop-item' === $type ) $s['__dynamic__']['link'] = $tag( 'post-url' );
				break;
			case 'image': $s['__dynamic__']['image'] = $tag( 'post-featured-image' ); break;
			case 'excerpt': $s['__dynamic__']['excerpt'] = $tag( 'post-excerpt' ); break;
			case 'posts': $s = [ 'pagination_type'=>'numbers', 'classic_columns_mobile'=>'1' ]; break;
			case 'products': $s = [ 'columns_mobile'=>'1' ]; break;
			case 'heading':
				if ( ! $heading ) return false;
				$s = [ 'title'=>esc_html( $heading ), 'header_size'=>'popup' === $type ? 'h2' : 'h1','title_color'=>$ink ];
				break;
			case 'copy':
				if ( ! $copy ) continue 2;
				$s = [ 'editor'=>'<p>' . esc_html( $copy ) . '</p>', 'text_color'=>$ink ];
				break;
			case 'form':
				if ( ! preg_match( '/\b(form|signup|newsletter|subscribe)\b|फॉर्म|फ़ॉर्म/iu', $prompt ) ) continue 2;
				$notes[] = 'Review form fields, recipients and consent before publishing.';
				break;
		}
		$items[$role] = $make( $name, $s );
	}
	$space = [ 'regular'=>'24','compact'=>'12','airy'=>'40' ][$design['density']];
	$padding = static function ( $v ) { return [ 'unit'=>'px','top'=>$v,'bottom'=>$v,'left'=>$v,'right'=>$v,'isLinked'=>true ]; };
	$settings = [ 'content_width'=>'boxed','padding'=>$padding( $space ),'padding_mobile'=>$padding( '14' ), 'background_background'=>'classic','background_color'=>$bg ];
	$blocks = [];
	$row = [ 'flex_direction'=>'row','flex_align_items'=>'center','flex_justify_content'=>'space-between','flex_wrap'=>'wrap' ];
	if ( in_array( $type, [ 'header','footer' ], true ) ) {
		$header = 'header' === $type;
		if ( $header ) {
			$row['css_classes'] = $dark ? 'ps-ai-header-row ps-ai-inverse' : 'ps-ai-header-row';
			$row['hostinger_scroll_animation'] = 'none';
			$settings['hostinger_scroll_animation'] = 'none';
			$settings['z_index'] = 20;
			$settings['padding'] = $padding( '14' );
			$settings['padding_mobile'] = $padding( '10' );
			$settings['min_height'] = [ 'unit'=>'px','size'=>84 ];
			$settings['min_height_mobile'] = [ 'unit'=>'px','size'=>68 ];
			$settings['flex_justify_content'] = 'center';
		}
		$groups = $header ? [ ['brand'],['navigation','home'],['search','account','start','cart-icon'] ] : [ ['brand'],['navigation','home'],['links'],['search','social','account'] ];
		foreach ( $groups as $group ) {
			$part = array_replace( array_fill_keys( $group, null ), array_intersect_key( $items, array_flip( $group ) ) );
			$part = array_filter( $part );
			if ( $part ) {
				$inner = $header ? $row + [ 'flex_direction_mobile'=>'row' ] : [];
				unset( $inner['css_classes'] );
				$blocks[] = $box( ucfirst( $group[0] ), $part, $inner );
			}
		}
		$count = count( $blocks );
		foreach ( $blocks as $i=>&$block ) {
			$size = floor( 90 / $count );
			if ( $header ) {
				$block['settings']['padding'] = $padding( '0' );
				$block['settings']['flex_wrap'] = 'nowrap';
				continue;
			}
			$block['settings']['width'] = [ 'unit'=>'%','size'=>$size ];
			$block['settings']['width_mobile'] = [ 'unit'=>'%','size'=>100 ];
		}
		unset( $block );
		if ( $header && isset( $items['navigation'] ) && count( $blocks ) > 1 ) {
			$row['flex_direction_mobile'] = 'row';
			$blocks[0]['settings']['width_mobile'] = [ 'unit'=>'%', 'size'=>60 ];
			$blocks[1]['settings']['width_mobile'] = [ 'unit'=>'px', 'size'=>44 ];
			$blocks[1]['settings']['flex_justify_content_mobile'] = 'flex-end';
			$blocks[1]['settings']['flex_justify_content'] = 3 === $count ? 'center' : 'flex-end';
			$items['navigation']['settings']['toggle_align'] = 'right';
			$blocks[1]['elements'][0] = $items['navigation'];
		}
		$row['flex_align_items'] = $header ? 'center' : 'flex-start';
		$blocks = [ $box( ucfirst( $type ) . ' columns', $blocks, $row ) ];
		if ( ! $header ) $blocks[] = $items['copyright'];
		if ( $header && $sticky ) {
			$settings['sticky'] = 'top';
			$settings['sticky_on'] = [ 'desktop','tablet','mobile' ];
		}
	} else {
		$order = [ 'heading','copy','archive-title','title','meta','image','content','excerpt','author','breadcrumb','search','posts','products','cart','checkout','account-area','form','home' ];
		foreach ( $order as $role ) {
			if ( ! isset( $items[$role] ) ) continue;
			$item = $items[$role];
			if ( $dark && ! in_array( $role, [ 'heading','copy','archive-title','title','home','image' ], true ) ) {
				$item = $box( ucfirst( $role ), [ $item ], [ 'background_background'=>'classic','background_color'=>'#ffffff','padding'=>$padding( '16' ) ] );
			}
			$blocks[] = $item;
		}
	}
	$label = ucwords( str_replace( '-', ' ', $type ) );
	return [
		'model'=>$box( $label, $blocks, $settings ),
		'sections'=>[ [ 'title'=>$label . ( isset( $settings['sticky'] ) ? ' · Sticky' : '' ), 'intro'=>implode( ' · ', array_keys( $items ) ) . ( $heading && isset( $items['heading'] ) ? ' — ' . $heading : '' ) ] ],
		'note'=>implode( ' ', $notes ) . ' Check the mobile preview and display conditions before publishing.',
	];
}


function pagesathi_openai_generate_section( WP_REST_Request $request ) {
	$mode = $request->get_param( 'mode' ) ?: 'section';
	$id = absint( $request->get_param( 'document_id' ) );
	$prompt = trim( $request->get_param( 'prompt' ) );
	if ( 'save' === $mode ) return pagesathi_studio_save( $prompt, $id );
	if ( '' === $prompt ) return new WP_Error( 'empty_prompt', 'Enter a description.', [ 'status'=>400 ] );
	$key = pagesathi_openai_key();
	if ( ! $key ) return new WP_Error( 'missing_key', 'Save an API key in PageSathi OpenAI settings first.', [ 'status'=>503 ] );
	$str = [ 'type'=>'string' ];
	$list = static function ( $item ) { return [ 'type'=>'array', 'items'=>$item ]; };
	$card = pagesathi_studio_object( [ 'title'=>$str, 'text'=>$str ] );
	$section = pagesathi_studio_object( [ 'title'=>$str, 'intro'=>$str, 'cards'=>$list( $card ), 'button'=>$str ] );
	if ( in_array( $mode, [ 'section','page','site' ], true ) ) {
		$manager = \PageSathi\Plugin::$instance->widgets_manager;
		$formats = [ 'cards' ];
		foreach ( [ 'heading','text-editor','button','icon-list','divider' ] as $name ) {
			$instance = $manager->get_widget_types( $name );
			if ( $instance && $instance->show_in_panel() ) {
				if ( in_array( $name, [ 'icon-list','divider' ], true ) ) $formats[] = $name;
			} elseif ( in_array( $name, [ 'heading','text-editor','button' ], true ) ) {
				return new WP_Error( 'missing_widget', 'Enable the required PageSathi widget: ' . $name, [ 'status'=>400 ] );
			}
		}
		$section['properties']['format'] = [ 'type'=>'string','enum'=>$formats ];
		$section['required'][] = 'format';
	}
	$page = pagesathi_studio_object( [ 'name'=>$str, 'sections'=>$list( $section ) ] );
	$tasks = [
		'redesign'=>[ 'Choose a visual style for the existing page. Do not generate content.', pagesathi_studio_object( [] ) ],
		'section'=>[ 'Draft one section.', $section ],
		'page'=>[ 'Create a landing page with 3 to 5 sections including a hero, benefits and call to action.', $page ],
		'site'=>[ 'Create exactly three distinct related pages (Home, Services and Contact unless requested otherwise), with two or three concise sections each.', pagesathi_studio_object( [ 'pages'=>$list( $page ) ] ) ],
		'rewrite'=>[ 'Rewrite the supplied copy following the requested edits, preserving facts.', pagesathi_studio_object( [ 'copy'=>$str ] ) ],
		'seo'=>[ 'Suggest a search title under 60 characters, meta description under 155 characters and a short slug.', pagesathi_studio_object( [ 'title'=>$str, 'description'=>$str, 'slug'=>$str ] ) ],
		'css'=>[ 'Design a scoped CSS rule for the requested look. Return foreground, background and accent as six digit hex colors with strong contrast, plus numeric padding and radius in pixels.', pagesathi_studio_object( [ 'foreground'=>$str, 'background'=>$str, 'accent'=>$str, 'padding'=>[ 'type'=>'integer' ], 'radius'=>[ 'type'=>'integer' ] ] ) ],
	];
	if ( 'product' === $mode ) {
		$widgets = pagesathi_studio_product_widgets( $id, $request->get_param( 'widgets' ) );
		if ( is_wp_error( $widgets ) ) return $widgets;
		$tasks['product'] = [
			'Select native WooCommerce widget roles for a single product template. Include images, title, price and add-to-cart. Default to rating, short-description, data-tabs for reviews and related unless excluded. Use grid for gallery beside details, stack for one column. Never generate product data.',
			pagesathi_studio_object( [ 'widgets'=>$list( [ 'type'=>'string', 'enum'=>array_keys( $widgets ) ] ) ] ),
		];
	}
	if ( 'template' === $mode ) {
		$spec = pagesathi_studio_template_spec( $id, $request->get_param( 'widgets' ), $request->get_param( 'template' ) );
		if ( is_wp_error( $spec ) ) return $spec;
		$tasks['template'] = [
			'Design one ' . $spec['type'] . ' using the available roles. Required: ' . implode( ', ', $spec['required'] ) .
			'. Choose requested roles and sensible defaults. Include navigation for a header, navigation and links for footer, image and meta for a post, search for 404. Only include form or social if requested. Sticky only on explicit request. Write a brief heading and short copy when those roles are used, otherwise use empty strings. Never invent URLs or contact details.',
			pagesathi_studio_object( [ 'roles'=>$list( [ 'type'=>'string','enum'=>array_keys( $spec['widgets'] ) ] ), 'heading'=>$str, 'copy'=>$str, 'sticky'=>[ 'type'=>'boolean' ] ] ),
		];
	}
	if ( 'template' === $mode && 'header' === $spec['type'] ) {
		$tasks['template'][0] .= ' Always include navigation unless explicitly excluded. Use a compact desktop bar with a mobile menu and a separate tools row when needed. AppSathi style uses brand, navigation, account and start, white background and orange action. Minimal uses brand plus navigation. Shop uses navigation, search, account and cart-icon. Enable sticky only on explicit request. Keep every role unique.';
	}
	$choices = [
		'palette'=>[ 'sky','warm','night' ], 'layout'=>[ 'grid','stack' ],
		'density'=>[ 'regular','compact','airy' ], 'type'=>[ 'modern','editorial' ],
	];
	if ( in_array( $mode, [ 'template','product','section','page','site','redesign' ], true ) ) {
		$fields = [];
		foreach ( $choices as $field=>$values ) $fields[$field] = [ 'type'=>'string', 'enum'=>$values ];
		$tasks[$mode][1]['properties']['design'] = pagesathi_studio_object( $fields );
		$tasks[$mode][1]['required'][] = 'design';
		$tasks[$mode][0] .= ' Choose the design from the brief. Prioritize explicit preferences, otherwise match the audience. Sky is light blue, warm is cream with orange, night is dark navy. Layout controls the cards. Editorial uses serif headings, modern uses sans serif. Preserve the previous design during refinements unless asked to change it.';
	}
	$image = 'image' === $mode;
	$body = $image ? [ 'model'=>'gpt-image-2.5-flare', 'prompt'=>$prompt, 'n'=>1 ] : [
		'model'=>pagesathi_openai_model(), 'store'=>false, 'max_output_tokens'=>in_array( $mode, [ 'site','page' ], true ) ? 5000 : 1600,
		'instructions'=>$tasks[$mode][0] . ' Where format is available, choose cards for columns, icon-list for a checklist of benefits (use cards as list items), divider for a separator after the heading. Write in the requested language. Use plain text, no HTML, links or code. Do not invent facts or testimonials. For landing pages only, each website section has a short title, intro, zero to three optional cards and an optional button label (empty if not needed).',
		'input'=>$prompt, 'text'=>[ 'format'=>[ 'type'=>'json_schema', 'name'=>'pagesathi_' . $mode, 'strict'=>true, 'schema'=>$tasks[$mode][1] ] ],
	];
	$response = wp_safe_remote_post( $image ? 'https://api.openai.com/v1/images/generations' : 'https://api.openai.com/v1/responses', [
		'timeout'=>$image ? 120 : 75, 'redirection'=>0, 'limit_response_size'=>$image ? 12582912 : 131072,
		'headers'=>[ 'Authorization'=>'Bearer ' . $key, 'Content-Type'=>'application/json' ], 'body'=>wp_json_encode( $body ),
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
	$invalid = new WP_Error( 'invalid_draft', 'No usable preview returned. Shorten your request and try again.', [ 'status'=>502 ] );
	if ( $image ) {
		$encoded = $data['data'][0]['b64_json'] ?? '';
		$bytes = is_string( $encoded ) ? base64_decode( $encoded, true ) : false;
		$info = $bytes ? @getimagesizefromstring( $bytes ) : false;
		if ( ! $info || ! in_array( $info['mime'], [ 'image/png','image/jpeg','image/webp' ], true ) || max( $info[0], $info[1] ) > 4096 ) return $invalid;
		return [ 'image'=>'data:' . $info['mime'] . ';base64,' . base64_encode( $bytes ) ];
	}
	$output = '';
	foreach ( $data['output'] ?? [] as $item ) {
		foreach ( $item['content'] ?? [] as $part ) {
			if ( 'output_text' === ( $part['type'] ?? '' ) ) $output .= $part['text'] ?? '';
		}
	}
	$raw = json_decode( $output, true );
	if ( 'completed' !== ( $data['status'] ?? '' ) || ! is_array( $raw ) ) return $invalid;
	if ( 'rewrite' === $mode ) {
		$copy = pagesathi_studio_text( $raw['copy'] ?? '', 3500 );
		return $copy ? [ 'copy'=>$copy ] : $invalid;
	}
	if ( 'seo' === $mode ) {
		$title = pagesathi_studio_text( $raw['title'] ?? '', 60 );
		$desc = pagesathi_studio_text( $raw['description'] ?? '', 155 );
		$slug = sanitize_title( pagesathi_studio_text( $raw['slug'] ?? '', 90 ) );
		return $title && $desc && $slug ? [ 'copy'=>"Title\n$title\n\nMeta description\n$desc\n\nSlug\n$slug" ] : $invalid;
	}
	if ( 'css' === $mode ) {
		foreach ( [ 'foreground','background','accent' ] as $field ) {
			if ( ! is_string( $raw[$field] ?? null ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $raw[$field] ) ) return $invalid;
		}
		$padding = min( 96, absint( $raw['padding'] ?? 24 ) );
		$radius = min( 80, absint( $raw['radius'] ?? 12 ) );
		return [ 'copy'=>sprintf( ".ps-ai-block {\n  color: %s;\n  background-color: %s;\n  padding: %dpx;\n  border-radius: %dpx;\n  border: 1px solid %s;\n}", $raw['foreground'], $raw['background'], $padding, $radius, $raw['accent'] ) ];
	}
	$design = [];
	foreach ( $choices as $field=>$values ) {
		$value = $raw['design'][$field] ?? null;
		$design[$field] = in_array( $value, $values, true ) ? $value : $values[0];
	}
	if ( 'redesign' === $mode ) return [ 'design'=>$design ];
	if ( 'template' === $mode ) {
		$user_prompt = explode( 'Work only on the indicated target. User request: ', $prompt, 2 );
		return pagesathi_studio_template_layout( $raw, $design, $spec, end( $user_prompt ) ) ?: $invalid;
	}
	if ( 'product' === $mode ) return pagesathi_studio_product_layout( $raw, $design, $widgets ) ?: $invalid;
	// Honor explicit palette requests from earlier editor versions.
	$legacy = $request->get_param( 'style' );
	if ( in_array( $legacy, $choices['palette'], true ) ) $design['palette'] = $legacy;
	if ( 'section' === $mode ) {
		$section = pagesathi_studio_section( $raw );
		return $section ? $section + [ 'design'=>$design, 'model'=>pagesathi_studio_layout( [ $section ], $design, false ) ] : $invalid;
	}
	$set = 'site' === $mode ? ( $raw['pages'] ?? [] ) : [ $raw ];
	if ( ! is_array( $set ) || ( 'site' === $mode && count( $set ) !== 3 ) ) return $invalid;
	$pages = [];
	foreach ( $set as $entry ) {
		if ( ! is_array( $entry['sections'] ?? null ) ) return $invalid;
		$sections = array_map( 'pagesathi_studio_section', array_slice( $entry['sections'], 0, 5 ) );
		$name = pagesathi_studio_text( $entry['name'] ?? '', 90 );
		if ( ! $name || count( $sections ) < 2 || in_array( false, $sections, true ) ) return $invalid;
		$pages[] = [ 'name'=>$name, 'sections'=>$sections, 'model'=>pagesathi_studio_layout( $sections, $design, true ) ];
	}
	if ( 'page' === $mode ) return $pages[0] + [ 'design'=>$design ];
	$token = str_replace( '-', '', wp_generate_uuid4() );
	if ( ! set_transient( 'ps_ai_' . get_current_user_id() . '_' . $id . '_' . $token, $pages, 15 * MINUTE_IN_SECONDS ) ) return $invalid;
	return [ 'design'=>$design, 'pages'=>array_map( static function ( $p ) { unset( $p['model'] ); return $p; }, $pages ), 'token'=>$token ];
}
