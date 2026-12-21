<?php
namespace PageSathi\Modules\Mcp;

use PageSathi\Core\Admin\Menu\Interfaces\Admin_Menu_Item_With_Page;
use PageSathi\Core\Admin\EditorOneMenu\Interfaces\Menu_Item_Interface;
use PageSathi\Modules\EditorOne\Classes\Menu_Config;

defined( 'ABSPATH' ) || exit;

// Register after the builder has loaded its menu interfaces.
add_action( 'pagesathi/editor-one/menu/register', static function ( $provider ) {
	$provider->register_menu( new class implements Menu_Item_Interface, Admin_Menu_Item_With_Page {
		public function get_capability(): string { return 'manage_options'; }
		public function get_parent_slug(): string { return Menu_Config::PAGESATHI_MENU_SLUG; }
		public function is_visible(): bool { return current_user_can( $this->get_capability() ); }
		public function get_label(): string { return 'MCP'; }
		public function get_position(): int { return 25; }
		public function get_slug(): string { return 'pagesathi-mcp'; }
		public function get_group_id(): string { return Menu_Config::SYSTEM_GROUP_ID; }
		public function get_page_title() { return 'PageSathi MCP'; }
		public function render() { Server::settings(); }
	}, [ 'preserve_label_casing' => true ] );
} );

final class Server {
	private const OPTION = 'pagesathi_mcp_token_digest';
	private const VERSIONS = [ '2025-11-25', '2025-06-18', '2025-03-26' ];
	private const ROUTE = 'pagesathi/v1/mcp';

	public static function register(): void {
		add_action( 'wp_ajax_pagesathi_mcp_access', [ self::class, 'access' ] );
		add_action( 'rest_api_init', static function () {
			register_rest_route( 'pagesathi/v1', '/mcp', [
				'methods' => [ 'POST', 'GET' ],
				'permission_callback' => [ self::class, 'authorize' ],
				'callback' => [ self::class, 'handle' ],
			] );
		} );
	}

	private static function secure(): bool {
		return is_ssl() && 'https' === wp_parse_url( rest_url( self::ROUTE ), PHP_URL_SCHEME );
	}

	public static function access(): void {
		check_ajax_referer( 'pagesathi_mcp_access', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_send_json_error( null, 403 );
		}
		nocache_headers();
		$mode = $_POST['mode'] ?? '';
		if ( 'disable' === $mode ) {
			delete_option( self::OPTION );
			if ( get_option( self::OPTION ) ) {
				wp_send_json_error( null, 500 );
			}
			wp_send_json_success( [ 'enabled' => false ] );
		}
		if ( ! self::secure() || ! in_array( $mode, [ 'enable', 'rotate' ], true ) ) {
			wp_send_json_error( null, 400 );
		}
		$token = 'psmcp_' . bin2hex( random_bytes( 32 ) );
		$digest = hash( 'sha256', $token );
		$saved = 'enable' === $mode ? add_option( self::OPTION, $digest, '', false )
			: ( get_option( self::OPTION ) && update_option( self::OPTION, $digest, false ) );
		if ( ! $saved ) {
			wp_send_json_error( null, 409 );
		}
		wp_send_json_success( [ 'enabled' => true, 'token' => $token ] );
	}

	public static function authorize( $request ) {
		$digest = get_option( self::OPTION );
		if ( ! self::secure() || ! $digest || ! is_string( $digest ) ) {
			return new \WP_Error( 'mcp_disabled', 'MCP is off.', [ 'status' => 403 ] );
		}
		$origin = $request->get_header( 'origin' );
		$site = wp_parse_url( rest_url() );
		$expected = 'https://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
		if ( null !== $origin && $expected !== $origin ) {
			return new \WP_Error( 'mcp_origin', 'Origin denied.', [ 'status' => 403 ] );
		}
		if ( ! preg_match( '/^Bearer (psmcp_[a-f0-9]{64})$/iD', (string) $request->get_header( 'authorization' ), $match )
			|| ! hash_equals( $digest, hash( 'sha256', $match[1] ) ) ) {
			return new \WP_Error( 'mcp_auth', 'A valid MCP token is required.', [ 'status' => 401 ] );
		}
		return true;
	}

	private static function tools(): array {
		$tools = [];
		foreach ( [
			'site_info' => 'Read the public site name, URL and language.',
			'list_pages' => 'List published pages by ID, title, URL and modification date. No content or private pages.',
			'list_posts' => 'List published posts by ID, title, URL and modification date. No content or private posts.',
		] as $name => $description ) {
			$tools[] = [
				'name' => $name, 'description' => $description,
				'inputSchema' => [
					'type' => 'object', 'additionalProperties' => false,
					'properties' => 'site_info' === $name ? (object) [] : [
						'page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 1 ],
					],
				],
				'annotations' => [ 'readOnlyHint' => true, 'openWorldHint' => false ],
			];
		}
		return $tools;
	}

	private static function listing( string $type, int $page ): array {
		$query = new \WP_Query( [
			'post_type' => $type, 'post_status' => 'publish', 'has_password' => false,
			'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC',
			'ignore_sticky_posts' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
		] );
		$items = [];
		foreach ( $query->posts as $post ) {
			if ( $post->post_type !== $type || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
				continue;
			}
			$items[] = [
				'id' => $post->ID, 'title' => wp_strip_all_tags( $post->post_title ),
				'url' => get_permalink( $post ), 'modified' => get_post_modified_time( 'c', true, $post ),
			];
		}
		return [ 'page' => $page, 'pages' => $query->max_num_pages, 'items' => $items ];
	}

	public static function handle( $request ) {
		$headers = [ 'Cache-Control' => 'no-store' ];
		if ( 'POST' !== $request->get_method() ) {
			return new \WP_REST_Response( null, 405, $headers + [ 'Allow' => 'POST' ] );
		}
		if ( ! $request->is_json_content_type() || strlen( $request->get_body() ) > 65536 ) {
			return new \WP_REST_Response( null, 400, $headers );
		}
		$version = $request->get_header( 'mcp-protocol-version' );
		if ( $version && ! in_array( $version, self::VERSIONS, true ) ) {
			return new \WP_REST_Response( null, 400, $headers );
		}
		$msg = json_decode( $request->get_body() );
		$id = $msg->id ?? null;
		$error = static function ( $code, $message ) use ( $id, $headers ) {
			return new \WP_REST_Response( [
				'jsonrpc' => '2.0', 'id' => is_string( $id ) || is_int( $id ) ? $id : null,
				'error' => [ 'code' => $code, 'message' => $message ],
			], 200, $headers );
		};
		if ( ! is_object( $msg ) || '2.0' !== ( $msg->jsonrpc ?? '' ) || ! is_string( $msg->method ?? null ) ) {
			return $error( -32600, 'Invalid request' );
		}
		if ( ! property_exists( $msg, 'id' ) ) {
			return new \WP_REST_Response( null, 202, $headers );
		}
		if ( ! is_string( $id ) && ! is_int( $id ) ) {
			return $error( -32600, 'Invalid request ID' );
		}
		$params = $msg->params ?? (object) [];
		if ( ! is_object( $params ) ) {
			return $error( -32602, 'Invalid parameters' );
		}
		switch ( $msg->method ) {
			case 'initialize':
				$requested = $params->protocolVersion ?? '';
				$result = [
					'protocolVersion' => in_array( $requested, self::VERSIONS, true ) ? $requested : self::VERSIONS[0],
					'capabilities' => [ 'tools' => [ 'listChanged' => false ] ],
					'serverInfo' => [ 'name' => 'PageSathi', 'version' => PAGESATHI_VERSION ],
				];
				break;
			case 'ping':
				$result = (object) [];
				break;
			case 'tools/list':
				$result = [ 'tools' => self::tools() ];
				break;
			case 'tools/call':
				$name = $params->name ?? '';
				$args = $params->arguments ?? (object) [];
				if ( ! in_array( $name, array_column( self::tools(), 'name' ), true ) || ! is_object( $args ) ) {
					return $error( -32602, 'Unknown tool or invalid arguments' );
				}
				$page = property_exists( $args, 'page' ) ? $args->page : 1;
				if ( array_diff( array_keys( (array) $args ), 'site_info' === $name ? [] : [ 'page' ] )
					|| ! is_int( $page ) || $page < 1 || $page > 1000 ) {
					return $error( -32602, 'Invalid tool arguments' );
				}
				$data = 'site_info' === $name
					? [ 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ), 'language' => get_bloginfo( 'language' ) ]
					: self::listing( 'list_pages' === $name ? 'page' : 'post', $page );
				$result = [ 'content' => [ [ 'type' => 'text', 'text' => wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ] ] ];
				break;
			default:
				return $error( -32601, 'Method not found' );
		}
		return new \WP_REST_Response( [ 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result ], 200, $headers );
	}

	public static function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enabled = (bool) get_option( self::OPTION );
		$secure = self::secure();
		?>
		<div id="ps-mcp" class="wrap">
			<style>
			#ps-mcp{max-width:970px;margin:24px auto;padding:0 16px 40px;color:#15304b}
			#ps-mcp *{box-sizing:border-box}
			#ps-mcp .wp-header-end{margin:0;border:0}#ps-mcp .hero{background:linear-gradient(115deg,#112942,#21496c);display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:26px 30px;border-radius:18px;color:white}
			#ps-mcp h1{color:white;font-size:30px;font-weight:650;padding:0;line-height:1.25}
			#ps-mcp .hero small{color:#ffb88a;font-size:12px;letter-spacing:1.5px;font-weight:700}
			#ps-mcp .hero p{color:#dbe9f7;margin-bottom:0}
			#ps-mcp .status{background:white;color:#334c64;border-radius:24px;font-weight:600;padding:9px 15px}
			#ps-mcp .status:before{content:"";display:inline-block;width:9px;height:9px;border-radius:50%;background:#728399;margin-inline-end:8px}
			#ps-mcp .status.on:before{background:#06734c}
			#ps-mcp .panels{display:grid;grid-template-columns:1.65fr 1fr;gap:18px;margin-top:18px}
			#ps-mcp .panel{background:white;border:1px solid #d8e2ed;padding:24px;min-width:0;border-radius:16px}
			#ps-mcp h2{font-size:19px;color:#102943;margin:0 0 18px}
			#ps-mcp p,#ps-mcp li{font-size:14px;line-height:1.6}
			#ps-mcp .row{display:flex;gap:6px;margin:8px 0 14px}
			#ps-mcp input{flex:1;min-width:0;background:#f5f8fc;border-color:#ccd9e7;border-radius:8px;color:#1b405d}
			#ps-mcp button{cursor:pointer;padding:10px 14px;border-radius:8px;border:1px solid #c1d1e1;background:white;font-weight:600;color:#173857}
			#ps-mcp button.primary{background:#ff863c;color:#10253a;border-color:transparent}
			#ps-mcp button:disabled{opacity:.55;cursor:default}
			#ps-mcp button:hover:not(:disabled){box-shadow:0 0 0 2px #21496c}
			#ps-mcp .tools li{padding-block:12px;border-top:1px solid #e2eaf2}
			#ps-mcp code{color:#164473;background:#eaf3fb;border-radius:5px}
			#ps-mcp .secret{padding:12px;background:#fff3e5;border-radius:10px;margin-block:14px}
			#ps-mcp [hidden]{display:none}
			@media(max-width:1130px){#ps-mcp .panels{grid-template-columns:1fr}}
			@media(max-width:600px){#ps-mcp{padding:0 4px}#ps-mcp .hero,#ps-mcp .panel{padding:18px}}
			</style>
			<div class="hero"><div><small>PAGESATHI / SYSTEM</small><h1>Model Context Protocol</h1>
				<p>Connect an AI client to your public site with read-only access.</p></div>
				<span class="status <?php echo $enabled ? 'on' : ''; ?>"><?php echo $enabled ? 'Enabled' : 'Off'; ?></span>
			</div>
			<div class="panels"><div class="panel">
				<h2>Connection</h2>
				<label for="ps-mcp-url"><strong>Server URL</strong> · Streamable HTTP</label>
				<div class="row"><input id="ps-mcp-url" readonly dir="ltr" value="<?php echo esc_attr( rest_url( self::ROUTE ) ); ?>"><button type="button" data-copy="ps-mcp-url">Copy URL</button></div>
				<ol><li>Enable MCP and copy the token. It appears only once.</li>
				<li>In a trusted MCP client, add a remote server using the URL above.</li>
				<li>Choose Bearer authentication and paste the token. If using custom headers, set <code>Authorization</code> to <code>Bearer YOUR_TOKEN</code>.</li>
				<li>Connect and run <code>site_info</code> to verify access.</li></ol>
				<?php if ( ! $secure ) : ?><p>HTTPS is required to enable MCP. Check your WordPress and site URLs.</p><?php endif; ?>
				<div class="secret" hidden><label for="ps-mcp-token"><strong>Copy this token before leaving.</strong> Keep it private.</label>
					<div class="row"><input type="password" id="ps-mcp-token" autocomplete="off" readonly><button type="button" data-copy="ps-mcp-token">Copy token</button></div></div>
				<button type="button" class="primary" data-mode="enable" <?php disabled( ! $secure ); ?> <?php echo $enabled ? 'hidden' : ''; ?>>Enable MCP</button>
				<button type="button" class="primary" data-mode="rotate" <?php disabled( ! $secure ); ?> <?php echo $enabled ? '' : 'hidden'; ?>>Replace token</button>
				<button type="button" data-mode="disable" <?php echo $enabled ? '' : 'hidden'; ?>>Disable MCP</button>
				<p role="status" aria-live="polite"></p>
			</div><div class="panel"><h2>Available tools</h2>
				<ul class="tools"><?php foreach ( self::tools() as $tool ) : ?>
					<li><code><?php echo esc_html( $tool['name'] ); ?></code><br><?php echo esc_html( $tool['description'] ); ?></li>
				<?php endforeach; ?></ul>
				<p><strong>Access limits</strong></p><p>One token per site. Replacing it disconnects existing clients. Disabling MCP revokes access. Clients cannot edit content or read drafts, orders or form entries.</p>
			</div></div>
			<hr class="wp-header-end">
			<script>
			(() => {
				const root = document.getElementById('ps-mcp');
				const token = root.querySelector('#ps-mcp-token');
				const status = root.querySelector('[role=status]');
				const badge = root.querySelector('.status');
				let busy = false;
				root.addEventListener('click', async event => {
					const button = event.target.closest('button');
					if (!button || busy) return;
					if (button.dataset.copy) {
						const input = document.getElementById(button.dataset.copy);
						try {
							await navigator.clipboard.writeText(input.value);
							status.textContent = 'Copied to clipboard.';
						} catch {
							input.type = 'text';
							input.select();
							status.textContent = 'Press Ctrl+C or Command+C to copy the selection.';
						}
						return;
					}
					const mode = button.dataset.mode;
					if (!mode || (mode !== 'enable' && !confirm('The current token will stop working immediately. Continue?'))) return;
					busy = true;
					status.textContent = 'Saving…';
					try {
						const body = new URLSearchParams({action:'pagesathi_mcp_access', mode, nonce:<?php echo wp_json_encode( wp_create_nonce( 'pagesathi_mcp_access' ) ); ?>});
						const res = await fetch(window.ajaxurl, {method:'POST',body,cache:'no-store'});
						const json = await res.json();
						if (!res.ok || !json.success) throw Error();
						const on = json.data.enabled;
						token.type = 'password';
						token.value = json.data.token || '';
						root.querySelector('.secret').hidden = !on;
						root.querySelectorAll('[data-mode]').forEach(b => b.hidden = b.dataset.mode === 'enable' ? on : !on);
						badge.classList.toggle('on', on);
						badge.textContent = on ? 'Enabled' : 'Off';
						status.textContent = on ? 'Token created. Copy it now.' : 'MCP disabled. Token revoked.';
					} catch {
						status.textContent = 'Could not confirm the change. Reload this page to check access.';
					} finally { busy = false; }
				});
				window.addEventListener('pagehide', () => {token.value = '';});
			})();
			</script>
		</div>
		<?php
	}
}

Server::register();
