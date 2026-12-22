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

	private const LOG = 'pagesathi_mcp_activity_v1';
	private const PLATFORMS = [
		'claude' => 'Claude', 'desktop' => 'Claude Desktop', 'code' => 'Claude Code',
		'codex' => 'Codex', 'cursor' => 'Cursor', 'gemini' => 'Gemini CLI',
		'vscode' => 'VS Code', 'chatgpt' => 'ChatGPT', 'other' => 'Other',
	];

	private static function clients(): array {
		$stored = get_option( self::OPTION, [] );
		if ( is_string( $stored ) && preg_match( '/^[a-f0-9]{64}$/D', $stored ) ) {
			// Keep the pre-4.5.16 token usable with its original read-only permission.
			return [ 'legacy' => [ 'digest' => $stored, 'label' => 'Existing token', 'platform' => 'other', 'writer' => 0 ] ];
		}
		return is_array( $stored ) ? $stored : [];
	}

	private static function can_write( array $client ): bool {
		$id = $client['writer'];
		return $id && user_can( $id, 'manage_options' ) && user_can( $id, 'edit_pages' );
	}

	private static function record( string $id, array $client, string $event, bool $remote = false ): void {
		$log = get_option( self::LOG, [] );
		array_unshift( $log, [
			'time' => time(), 'id' => $id, 'label' => $client['label'], 'event' => $event,
		] );
		update_option( self::LOG, array_slice( $log, 0, 50 ), false );
		if ( $remote ) {
			update_option( 'pagesathi_mcp_seen_' . $id, time(), false );
		}
	}

	private static function state(): array {
		$rows = [];
		foreach ( self::clients() as $id => $client ) {
			$seen = get_option( 'pagesathi_mcp_seen_' . $id );
			$rows[] = [
				'id' => $id, 'label' => $client['label'], 'platform' => $client['platform'],
				'write' => self::can_write( $client ),
				'seen' => $seen ? wp_date( 'M j, Y H:i', $seen ) : '',
			];
		}
		$log = get_option( self::LOG, [] );
		foreach ( $log as &$entry ) {
			$entry['time'] = wp_date( 'M j, Y H:i', $entry['time'] );
		}
		return [ 'clients' => $rows, 'activity' => $log ];
	}

	public static function access(): void {
		check_ajax_referer( 'pagesathi_mcp_access', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_send_json_error( null, 403 );
		}
		nocache_headers();
		if ( ! isset( $_POST['mode'] ) || ! in_array( $_POST['mode'], [ 'refresh', 'disable', 'enable', 'rotate', 'permission', 'revoke' ], true ) ) {
			wp_send_json_error( null, 400 );
		}
		$mode = sanitize_key( wp_unslash( $_POST['mode'] ) );
		if ( 'refresh' === $mode ) {
			wp_send_json_success( self::state() );
		}
		$clients = self::clients();
		$id = is_string( $_POST['id'] ?? null ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$token = '';
		if ( 'disable' === $mode ) {
			delete_option( self::OPTION );
			if ( self::clients() ) {
				wp_send_json_error( null, 500 );
			}
			foreach ( $clients as $key => $client ) {
				delete_option( 'pagesathi_mcp_seen_' . $key );
				self::record( $key, $client, 'Revoked' );
			}
			wp_send_json_success( self::state() );
		}
		if ( 'revoke' !== $mode && ! self::secure() ) {
			wp_send_json_error( null, 403 );
		}
		if ( 'enable' === $mode ) {
			$platform = is_string( $_POST['platform'] ?? null ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
			$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
			if ( ! isset( self::PLATFORMS[ $platform ] ) || 'chatgpt' === $platform || count( $clients ) >= 20 || strlen( $label ) > 160 ) {
				wp_send_json_error( null, 400 );
			}
			$id = wp_generate_uuid4();
			$clients[ $id ] = [ 'label' => $label ?: self::PLATFORMS[ $platform ], 'platform' => $platform, 'writer' => 0 ];
		} elseif ( ! isset( $clients[ $id ] ) ) {
			wp_send_json_error( null, 404 );
		}
		$client = $clients[ $id ];
		switch ( $mode ) {
			case 'enable':
			case 'rotate':
				$token = 'psmcp_' . bin2hex( random_bytes( 32 ) );
				$clients[ $id ]['digest'] = hash( 'sha256', $token );
				$event = 'enable' === $mode ? 'Token created' : 'Token replaced';
				break;
			case 'permission':
				if ( ! isset( $_POST['scope'] ) || ! in_array( $_POST['scope'], [ 'draft', 'read' ], true ) ) {
					wp_send_json_error( null, 400 );
				}
				$enable = 'draft' === sanitize_key( wp_unslash( $_POST['scope'] ) );
				if ( $enable && ! current_user_can( 'edit_pages' ) ) {
					wp_send_json_error( null, 403 );
				}
				$clients[ $id ]['writer'] = $enable ? get_current_user_id() : 0;
				$event = $enable ? 'Draft creation enabled' : 'Read only';
				break;
			case 'revoke':
				unset( $clients[ $id ] );
				$event = 'Revoked';
				break;
			default:
				wp_send_json_error( null, 400 );
		}
		if ( ! update_option( self::OPTION, $clients, false ) ) {
			wp_send_json_error( null, 409 );
		}
		if ( 'permission' !== $mode ) {
			delete_option( 'pagesathi_mcp_seen_' . $id );
		}
		self::record( $id, $client, $event );
		wp_send_json_success( self::state() + [ 'token' => $token, 'id' => $id ] );
	}

	private static function match_client( $request ): array {
		if ( preg_match( '/^Bearer (psmcp_[a-f0-9]{64})$/iD', (string) $request->get_header( 'authorization' ), $match ) ) {
			$digest = hash( 'sha256', $match[1] );
			foreach ( self::clients() as $id => $client ) {
				if ( hash_equals( $client['digest'], $digest ) ) {
					return [ $id, $client ];
				}
			}
		}
		return [];
	}

	public static function authorize( $request ) {
		if ( ! self::secure() || ! self::clients() ) {
			return new \WP_Error( 'mcp_disabled', 'MCP is off.', [ 'status' => 403 ] );
		}
		$origin = $request->get_header( 'origin' );
		$site = wp_parse_url( rest_url() );
		$expected = 'https://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
		if ( null !== $origin && $expected !== $origin ) {
			return new \WP_Error( 'mcp_origin', 'Origin denied.', [ 'status' => 403 ] );
		}
		if ( ! self::match_client( $request ) ) {
			return new \WP_Error( 'mcp_auth', 'A valid MCP token is required.', [ 'status' => 401 ] );
		}
		return true;
	}

	private static function tools( bool $write = false ): array {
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
		if ( $write ) {
			$tools[] = [
				'name' => 'create_page_draft',
				'description' => 'Create a new unpublished WordPress page draft with a plain-text title and body. Never edits an existing page.',
				'inputSchema' => [
					'type' => 'object', 'additionalProperties' => false, 'required' => [ 'title', 'content' ],
					'properties' => [
						'title' => [ 'type' => 'string', 'minLength' => 1, 'maxLength' => 160 ],
						'content' => [ 'type' => 'string', 'minLength' => 1, 'maxLength' => 12000 ],
					],
				],
				'annotations' => [ 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false ],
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
		$match = self::match_client( $request );
		if ( ! $match ) {
			return new \WP_REST_Response( null, 401, $headers );
		}
		[ $key, $client ] = $match;
		$write = self::can_write( $client );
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
		$event = $msg->method;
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
				$result = [ 'tools' => self::tools( $write ) ];
				break;
			case 'tools/call':
				$name = $params->name ?? '';
				$args = $params->arguments ?? (object) [];
				if ( ! in_array( $name, array_column( self::tools( $write ), 'name' ), true ) || ! is_object( $args ) ) {
					self::record( $key, $client, 'Tool request denied' );
					return $error( -32602, 'Unknown tool or invalid arguments' );
				}
				$event = $name;
				if ( 'create_page_draft' === $name ) {
					if ( ! $write || array_diff( array_keys( (array) $args ), [ 'title', 'content' ] )
						|| ! is_string( $args->title ?? null ) || ! is_string( $args->content ?? null ) ) {
						return $error( -32602, 'A plain-text title and content are required' );
					}
					$title = sanitize_text_field( $args->title );
					$content = sanitize_textarea_field( $args->content );
					if ( '' === $title || '' === $content || count( preg_split( '//u', $title, -1, PREG_SPLIT_NO_EMPTY ) ) > 160 || count( preg_split( '//u', $content, -1, PREG_SPLIT_NO_EMPTY ) ) > 12000 ) {
						return $error( -32602, 'Invalid title or content length' );
					}
					// Keep shortcodes, blocks and markup inert. Never accept author, ID or status from a client.
					$text = static function ( $value ) {
						return str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], esc_html( $value ) );
					};
					$draft = wp_insert_post( wp_slash( [
						'post_type' => 'page', 'post_status' => 'draft', 'post_author' => $client['writer'],
						'post_title' => $text( $title ), 'post_content' => '<p>' . nl2br( $text( $content ) ) . '</p>',
					] ), true );
					if ( ! $draft || is_wp_error( $draft ) ) {
						self::record( $key, $client, 'Draft creation failed' );
						return $error( -32603, 'Could not save the draft' );
					}
					$event = 'Created draft #' . $draft;
					$result = [ 'content' => [ [ 'type' => 'text', 'text' => wp_json_encode( [ 'id' => $draft, 'status' => 'draft' ] ) ] ] ];
					break;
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
		$test = '1' === $request->get_header( 'x-pagesathi-test' ) && in_array( $event, [ 'initialize', 'tools/list', 'ping' ], true );
		if ( ! $test || 'tools/list' === $event ) {
			self::record( $key, $client, $test ? 'Connection tested' : $event, ! $test );
		}
		return new \WP_REST_Response( [ 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result ], 200, $headers );
	}
	public static function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$secure = self::secure();
		$icons = self::icons();
		$icons['desktop'] = $icons['claude'];
		?>
		<div id="ps-mcp" class="wrap">
		<style>
#ps-mcp{margin:22px auto 40px;padding:0 16px;max-width:1120px;color:#152f4c;--line:#dbe4ee;--muted:#475e77}
#ps-mcp *{box-sizing:border-box}
#ps-mcp .hero{background:radial-gradient(ellipse at 110% 120%,#346c91,transparent 55%),#112942;padding:26px 30px;border-radius:18px;color:white}
#ps-mcp h1{font-size:30px;line-height:1.2;color:white;font-weight:650;padding:5px 0}
#ps-mcp small{font-size:11px;font-weight:700;letter-spacing:1.4px;color:#a54009}
#ps-mcp .hero small{color:#ffb586}
#ps-mcp p,#ps-mcp li{font-size:14px;line-height:1.55;color:var(--muted);margin:6px 0}
#ps-mcp .hero p{color:#dbe9f7;margin:0}
#ps-mcp .flex{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
#ps-mcp .between{justify-content:space-between}
#ps-mcp .status{background:white;color:#354d66;padding:8px 14px;border-radius:30px;font-weight:650}
#ps-mcp .status:before{content:"";display:inline-block;width:9px;height:9px;background:#73849a;border-radius:50%;margin-inline-end:8px}
#ps-mcp .status.on:before{background:#07835c}
#ps-mcp .panel{background:white;border:1px solid var(--line);border-radius:16px;margin-top:16px;padding:22px;min-width:0}
#ps-mcp h2{color:#132f4c;font-size:19px;line-height:1.3;font-weight:650;margin:0}
#ps-mcp h3{font-size:16px;line-height:1.4;color:#183b5c;margin:0 0 12px}
#ps-mcp .choose{display:grid;grid-template-columns:repeat(auto-fit,minmax(94px,1fr));gap:8px;margin:16px 0}
#ps-mcp button,#ps-mcp select{padding:10px 13px;font-size:13px;font-weight:600;line-height:1.4;border:1px solid #c5d3e2;border-radius:9px;background:white;color:#173958;cursor:pointer}
#ps-mcp .choose button{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;padding:12px 3px;min-height:83px;font-size:12px}
#ps-mcp .choose img,#ps-mcp .symbol{width:28px;height:28px;display:grid;place-items:center;font-size:21px}
#ps-mcp .choose button[aria-pressed=true]{background:#fff4ec;border-color:#da621c;box-shadow:inset 0 0 0 1px #da621c;color:#8d3400}
#ps-mcp button.primary{background:#ff843c;color:#10243a;border-color:transparent}
#ps-mcp button.danger{color:#a62626}
#ps-mcp button:hover:not(:disabled){box-shadow:0 0 0 2px #224868}
#ps-mcp :focus-visible{outline:2px solid #1764aa;outline-offset:2px}
#ps-mcp button:disabled{opacity:.6;cursor:default}
#ps-mcp .grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:24px;border-top:1px solid var(--line);padding-top:18px}
#ps-mcp .grid>div{min-width:0}
#ps-mcp label{font-weight:600;display:block;margin:12px 0 6px}
#ps-mcp input{min-width:0;width:100%;flex:1;border:1px solid #bdcede;color:#132f4c;padding:5px 10px;border-radius:8px;min-height:39px}
#ps-mcp .input{flex-wrap:nowrap;gap:6px}
#ps-mcp input[readonly]{background:#f6f9fd}
#ps-mcp .secret{padding:10px 12px;background:#fff4e7;border-radius:10px;margin-top:10px}
#ps-mcp pre{border-radius:10px;font:12px/1.6 Consolas,monospace;background:#132f4c;color:#edf6ff;padding:14px;max-height:172px;white-space:pre-wrap;overflow:auto;overflow-wrap:anywhere;direction:ltr}
#ps-mcp .line{border-top:1px solid var(--line);padding:14px 0 4px;margin-top:12px;overflow-wrap:anywhere}
#ps-mcp .line p{font-size:13px}
#ps-mcp .line img{width:26px;height:26px}
#ps-mcp .hint{font-size:13px}
#ps-mcp .log{max-height:300px;overflow:auto}
#ps-mcp .log li{display:grid;grid-template-columns:155px minmax(110px,1fr) 1fr;gap:12px;border-top:1px solid var(--line);padding:10px 0;margin:0;overflow-wrap:anywhere}
#ps-mcp [hidden]{display:none}
#ps-mcp [role=status]:not(:empty){background:#e4f5ee;color:#0d5143;padding:10px 14px;border-radius:8px}
#ps-mcp [role=status].bad:not(:empty){color:#842027;background:#ffedec}
#ps-mcp .wp-header-end{margin:0;border:0}
@media(max-width:1080px){#ps-mcp .grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:600px){#ps-mcp{padding:0 4px}#ps-mcp .panel,#ps-mcp .hero{padding:16px}#ps-mcp h1{font-size:24px}#ps-mcp .choose{grid-template-columns:repeat(3,1fr)}#ps-mcp .log li{grid-template-columns:1fr;gap:2px}#ps-mcp .input{flex-wrap:wrap}#ps-mcp .input input{flex-basis:140px}}
		</style>
		<div class="hero flex between"><div><small>PAGESATHI / SYSTEM</small>
			<h1>Model Context Protocol</h1><p>Connect your AI tools to WordPress. Set access for each client.</p></div>
			<span class="status">Off</span>
		</div>
		<section class="panel">
			<h2>Connect an AI client</h2>
			<div class="choose" aria-label="Choose a client">
			<?php foreach ( self::PLATFORMS as $key => $label ) : ?>
				<button type="button" data-client="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'claude' === $key ? 'true' : 'false'; ?>">
					<?php if ( isset( $icons[ $key ] ) ) : ?>
						<img alt="" src="data:image/svg+xml;base64,<?php echo esc_attr( $icons[ $key ] ); ?>">
					<?php else : ?><span class="symbol" aria-hidden="true">⌘</span><?php endif; ?>
					<?php echo esc_html( $label ); ?>
				</button>
			<?php endforeach; ?>
			</div>
			<div class="grid">
				<div>
					<h3>Server access</h3>
					<label for="ps-url">Streamable HTTP endpoint</label>
					<div class="flex input"><input id="ps-url" readonly dir="ltr" value="<?php echo esc_attr( rest_url( self::ROUTE ) ); ?>"><button data-copy="ps-url">Copy URL</button></div>
					<div id="ps-create">
						<label for="ps-label">Client name</label>
						<div class="flex input"><input id="ps-label" maxlength="40" autocomplete="off"><button class="primary" data-mode="enable" <?php disabled( ! $secure ); ?>>Create token</button></div>
						<p class="hint">New tokens can read public site information and lists of published pages and posts. Each token is shown once.</p>
					</div>
					<?php if ( ! $secure ) : ?><p>HTTPS is required to create and test tokens.</p><?php endif; ?>
					<div class="secret" hidden><strong id="ps-owner"></strong><p>Copy this token before leaving. Keep it private.</p>
						<div class="flex input"><input id="ps-secret" type="password" aria-label="New token" readonly autocomplete="off"><button data-copy="ps-secret">Copy token</button></div>
						<button data-action="forget">Done</button>
					</div>
					<label for="ps-test">Test a token</label>
					<div class="flex input"><input type="password" id="ps-test" autocomplete="off" placeholder="Paste token"><button data-action="test" <?php disabled( ! $secure ); ?>>Test connection</button></div>
					<p class="hint">Tests the server and lists tools without creating a draft.</p>
					<p role="status" id="ps-feedback"></p>
				</div>
				<div>
					<h3 id="ps-title"></h3><ol id="ps-steps"></ol>
					<pre id="ps-config" tabindex="0"></pre>
					<div class="flex between"><button data-copy="ps-config">Copy configuration</button>
					<a id="ps-doc" target="_blank" rel="noopener noreferrer">Setup guide ↗</a></div>
					<p class="hint" id="ps-note">Configurations use placeholders. Never share your token in chat or commit it to Git.</p>
				</div>
			</div>
		</section>
		<section class="panel"><div class="flex between"><h2>Connected clients</h2>
			<div class="flex"><button data-mode="refresh">Refresh</button><button class="danger" data-mode="disable" hidden>Revoke all</button></div></div>
			<p class="hint">Last use shows requests with that token, excluding the built-in test. Draft access only creates new plain-text page drafts under your account. Clients cannot edit or publish existing content.</p>
			<p id="ps-manage" role="status"></p><div id="ps-clients"></div>
		</section>
		<section class="panel"><h2>Activity history</h2><p class="hint">Latest 50 events in site time. Tokens, prompts and page content are excluded.</p>
			<ul class="log"></ul></section>
		<hr class="wp-header-end">
		<script>
		(() => {
			const state = <?php echo wp_json_encode( self::state(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
			const nonce = <?php echo wp_json_encode( wp_create_nonce( 'pagesathi_mcp_access' ) ); ?>;
			const secure = <?php echo wp_json_encode( $secure ); ?>;
const root = document.getElementById('ps-mcp');
const $ = sel => root.querySelector(sel);
const all = sel => [...root.querySelectorAll(sel)];
const url = $('#ps-url').value;
const field = $('#ps-secret'), test = $('#ps-test');
let selected, busy = false;
const node = (type, text, cls) => {
	const n = document.createElement(type);
	if (text) n.textContent = text;
	if (cls) n.className = cls;
	return n;
};
function feedback(message, bad = false, manage = false) {
	const el = $(manage ? '#ps-manage' : '#ps-feedback');
	el.classList.toggle('bad',bad);
	el.textContent = message;
}
const env = 'PAGESATHI_MCP_TOKEN';
const bearer = 'Bearer YOUR_TOKEN';
const http = {type:'http',url};
const auth = token => ({Authorization:'Bearer '+token});
const json = obj => JSON.stringify(obj,null,2);
const claude = [
	'Open Settings → Connectors → Add → Custom → Web. Name the server PageSathi and paste its URL.',
	'Choose No sign in. Under Request headers add Authorization with the value Bearer YOUR_TOKEN. Replace YOUR_TOKEN with your token.',
	'Save the connector, enable it in your chat and ask to run site_info.'
];
const setup = {
	claude:[claude,'https://support.claude.com/en/articles/11176164-use-connectors-to-extend-claude-s-capabilities'],
	code:[['Set '+env+' in the environment that runs Claude Code.','Merge this entry into .mcp.json in your project. Approve the server, then check /mcp.'],'https://code.claude.com/docs/en/mcp',json({mcpServers:{pagesathi:{...http,headers:auth('${PAGESATHI_MCP_TOKEN}')}}})],
	codex:[['Set '+env+' in the environment that launches Codex.','Add this section to ~/.codex/config.toml. Restart Codex, then ask to run site_info.'],'https://developers.openai.com/codex/mcp/','[mcp_servers.pagesathi]\nurl = '+json(url)+'\nbearer_token_env_var = "'+env+'"'],
	cursor:[['Set '+env+' in the environment that launches Cursor.','Merge this block into ~/.cursor/mcp.json. Restart Cursor and enable PageSathi in MCP settings.'],'https://cursor.com/docs/context/mcp',json({mcpServers:{pagesathi:{url,headers:auth('${env:PAGESATHI_MCP_TOKEN}')}}})],
	gemini:[['Set '+env+' before launching Gemini CLI.','Merge the configuration into ~/.gemini/settings.json. Open Gemini CLI and check /mcp.'],'https://geminicli.com/docs/tools/mcp-server/',json({mcpServers:{pagesathi:{httpUrl:url,headers:auth('${PAGESATHI_MCP_TOKEN}')}}})],
	vscode:[['Open the Command Palette → MCP: Open User Configuration. Use the editor-managed mcp.json.','Merge these entries, start PageSathi with MCP: List Servers and paste the token at the password prompt.'],'https://code.visualstudio.com/docs/agents/reference/mcp-configuration',json({inputs:[{id:'pagesathi-token',type:'promptString',description:'PageSathi MCP token',password:true}],servers:{pagesathi:{...http,headers:auth('${input:pagesathi-token}')}}})],
	chatgpt:[['This server uses a fixed Bearer token. Direct setup in ChatGPT web is not verified.','Use Codex for a token-based connection, or use a trusted connector that supports custom Authorization headers.'],'https://developers.openai.com/apps-sdk/deploy/connect-chatgpt/'],
	other:[['Add a Streamable HTTP server in your client and paste the server URL.','Use Bearer authentication. Paste the token without the Bearer prefix if a dedicated token field is available.','Run site_info to check the connection.'],'https://modelcontextprotocol.io/specification/2025-11-25/basic/transports']
};
setup.desktop = setup.claude;
function choose(key) {
	selected = key;
	const label = $('[data-client="'+key+'"]').textContent.trim();
	all('[data-client]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.client===key)));
	$('#ps-title').textContent = label+' setup';
	$('#ps-label').value = label;
	const [steps,guide,config] = setup[key];
	$('#ps-steps').replaceChildren(...steps.map(t=>node('li',t)));
	$('#ps-doc').href = guide;
	$('#ps-config').textContent = config || 'URL: '+url+'\nAuthorization: '+bearer;
	for (const el of [$('#ps-create'),$('#ps-config'),$('[data-copy="ps-config"]'),$('#ps-note')]) el.hidden = key==='chatgpt';
}
function action(title,mode,id,cls) {
	const button = node('button',title,cls);
	button.dataset.mode=mode;
	button.dataset.id=id;
	return button;
}
function draw(data) {
	const rows = data.clients;
	const badge = $('.status');
	badge.textContent = rows.length ? rows.length+' active token'+(rows.length===1?'':'s') : 'Off';
	badge.classList.toggle('on',!!rows.length);
	$('[data-mode=disable]').hidden = !rows.length;
	const list = $('#ps-clients');
	list.replaceChildren();
	if(!rows.length) list.append(node('p','No tokens yet. Choose a client above to get started.'));
	for(const c of rows) {
		const line=node('div','','line flex between'), info=node('div','','flex');
		const icon=$('[data-client="'+c.platform+'"] img');
		if(icon) info.append(icon.cloneNode());
		const desc=node('div');
		desc.append(node('strong',c.label),node('p',(c.write?'Read + drafts':'Read only')+' · '+(c.seen?'Last used '+c.seen:'No client requests yet')));
		info.append(desc);
		const controls=node('div','','flex');
		const access=action(c.write?'Make read only':'Allow drafts','permission',c.id);
		access.dataset.scope=c.write?'read':'draft';
		const rotate=action('Replace token','rotate',c.id);
		access.disabled=rotate.disabled=!secure;
		controls.append(access,rotate,action('Revoke','revoke',c.id,'danger'));
		line.append(info,controls);list.append(line);
	}
	const log=$('.log');log.replaceChildren();
	if(!data.activity.length) log.append(node('li','No activity yet.'));
	for(const e of data.activity) {
		const row=node('li');
		row.append(node('time',e.time),node('strong',e.label),node('span',e.event));log.append(row);
	}
}
async function manage(mode,id,scope) {
	const res=await fetch(window.ajaxurl,{method:'POST',cache:'no-store',redirect:'error',body:new URLSearchParams({action:'pagesathi_mcp_access',nonce,mode,id:id||'',scope:scope||'',platform:selected,label:$('#ps-label').value.trim()})});
	const json=await res.json();
	if(!res.ok||!json.success) throw Error();
	draw(json.data);
	if(json.data.token) {
		const c=json.data.clients.find(x=>x.id===json.data.id);
		field.value=test.value=json.data.token;
		$('#ps-owner').textContent=c.label+' token';
		$('.secret').hidden=false;
		feedback('Token ready. Copy it now.');
		if(mode==='rotate') $('.secret').scrollIntoView({block:'center'});
	} else if(mode==='disable'||mode==='revoke') forget();
}
function forget(){
	field.value=test.value='';
	$('.secret').hidden=true;
	feedback('');
}
async function probe() {
	const token=test.value.trim();
	if(!/^psmcp_[0-9a-f]{64}$/.test(token)) return feedback('Paste the token without the Bearer prefix.',true);
	const target=new URL(url);
	if(target.protocol!=='https:'||target.origin!==location.origin) return feedback('Use the same HTTPS address for WordPress and the REST endpoint.',true);
	const headers={Authorization:'Bearer '+token,'Content-Type':'application/json',Accept:'application/json, text/event-stream','X-PageSathi-Test':'1'};
	const controller=new AbortController();
	const timer=setTimeout(()=>controller.abort(),18000);
	async function send(method,params,id){
		const r=await fetch(target,{method:'POST',headers,credentials:'omit',redirect:'error',cache:'no-store',signal:controller.signal,body:json({jsonrpc:'2.0',id,method,params})});
		if(!r.ok) throw Error(String(r.status));
		if(id===undefined) return;
		const obj=await r.json();if(obj.id!==id||!obj.result)throw Error();
		return obj.result;
	}
	try {
		const init=await send('initialize',{protocolVersion:'2025-11-25',capabilities:{},clientInfo:{name:'PageSathi admin test',version:'1'}},1);
		if(init.serverInfo.name!=='PageSathi')throw Error();
		headers['MCP-Protocol-Version']=init.protocolVersion;
		await send('notifications/initialized',{});
		const result=await send('tools/list',{},2);
		await manage('refresh').catch(()=>{});
		feedback('Connected. Available tools: '+result.tools.map(t=>t.name).join(', '));
	} catch(e) {
		feedback(e.message==='401'?'Token rejected. Check the token and Authorization header.':e.message==='403'?'Access denied. Check HTTPS and active tokens.':'Connection failed. Check the endpoint and REST API.',true);
	} finally { clearTimeout(timer);test.value=''; }
}
root.addEventListener('click',async event=>{
	const b=event.target.closest('button');
	if(!b||busy)return;
	const {client,copy,mode,id,scope,action:task}=b.dataset;
	if(client)return choose(client);
	if(task==='forget')return forget();
	if(copy){
		const input=$('#'+copy);
		try { await navigator.clipboard.writeText(input.value||input.textContent);feedback('Copied to clipboard.'); }
		catch {
			if(input.select){input.type='text';input.select();}
			else {const r=document.createRange();r.selectNodeContents(input);window.getSelection().removeAllRanges();window.getSelection().addRange(r);}
			feedback('Press Ctrl+C or Command+C to copy the selection.');
		}
		return;
	}
	const confirmText={rotate:'Replace this token? The old token will stop working.',revoke:'Revoke this client token?',disable:'Revoke all tokens and turn off MCP?',permission:scope==='draft'?'Allow this token to create plain-text page drafts under your account?':'Remove permission to create drafts?'};
	if(confirmText[mode]&&!confirm(confirmText[mode]))return;
	if((mode==='enable'||mode==='rotate')&&field.value&&!confirm('Have you saved the token currently shown? It will be hidden.'))return;
	const manageBox=mode&&mode!=='enable';
	busy=true;b.disabled=true;root.setAttribute('aria-busy','true');
	feedback(task==='test'?'Testing connection…':'Updating…',false,manageBox);
	try {
		if(task==='test') await probe();
		else if(mode) {
			await manage(mode,id,scope);
			if(manageBox)feedback(mode==='refresh'?'Updated.':'Access updated.',false,true);
		}
	} catch {feedback('Could not confirm the change. Refresh the client list and retry. Up to 20 tokens are supported.',true,manageBox);}
	finally {busy=false;b.disabled=false;root.removeAttribute('aria-busy');}
});
window.addEventListener('pagehide',forget);
choose('claude');
draw(state);

		})();
		</script>
		</div>
		<?php
	}

	/* Local client artwork from @lobehub/icons-static-svg 1.107.0 and Devicon (VS Code).
MIT License

Copyright (c) 2023 LobeHub

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

The MIT License (MIT)

Copyright (c) 2015 konpa

Permission is hereby granted, free of charge, to any person obtaining a copy of
this software and associated documentation files (the "Software"), to deal in
the Software without restriction, including without limitation the rights to
use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of
the Software, and to permit persons to whom the Software is furnished to do so,
subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS
FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR
COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER
IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN
CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.

	*/
	private static function icons(): array {
		return [
			'claude' => 'PHN2ZyBoZWlnaHQ9IjFlbSIgc3R5bGU9ImZsZXg6bm9uZTtsaW5lLWhlaWdodDoxIiB2aWV3Qm94PSIwIDAgMjQgMjQiIHdpZHRoPSIxZW0iIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHRpdGxlPkNsYXVkZTwvdGl0bGU+PHBhdGggZD0iTTQuNzA5IDE1Ljk1NWw0LjcyLTIuNjQ3LjA4LS4yMy0uMDgtLjEyOEg5LjJsLS43OS0uMDQ4LTIuNjk4LS4wNzMtMi4zMzktLjA5Ny0yLjI2Ni0uMTIyLS41NzEtLjEyMUwwIDExLjc4NGwuMDU1LS4zNTIuNDgtLjMyMS42ODYuMDYgMS41Mi4xMDMgMi4yNzguMTU4IDEuNjUyLjA5NyAyLjQ0OS4yNTVoLjM4OWwuMDU1LS4xNTctLjEzNC0uMDk4LS4xMDMtLjA5Ny0yLjM1OC0xLjU5Ni0yLjU1Mi0xLjY4OC0xLjMzNi0uOTcyLS43MjQtLjQ5MS0uMzY0LS40NjItLjE1OC0xLjAwOC42NTYtLjcyMi44ODEuMDYuMjI1LjA2MS44OTMuNjg2IDEuOTA4IDEuNDc2IDIuNDkxIDEuODMzLjM2NS4zMDQuMTQ1LS4xMDMuMDE5LS4wNzMtLjE2NC0uMjc0LTEuMzU1LTIuNDQ2LTEuNDQ2LTIuNDktLjY0NC0xLjAzMi0uMTctLjYxOWEyLjk3IDIuOTcgMCAwMS0uMTA0LS43MjlMNi4yODMuMTM0IDYuNjk2IDBsLjk5Ni4xMzQuNDIuMzY0LjYyIDEuNDE0IDEuMDAyIDIuMjI5IDEuNTU1IDMuMDMuNDU2Ljg5OC4yNDMuODMyLjA5MS4yNTVoLjE1OFY5LjAxbC4xMjgtMS43MDYuMjM3LTIuMDk1LjIzLTIuNjk1LjA4LS43Ni4zNzYtLjkxLjc0Ny0uNDkyLjU4NC4yOC40OC42ODUtLjA2Ny40NDQtLjI4NiAxLjg1MS0uNTU5IDIuOTAzLS4zNjQgMS45NDJoLjIxMmwuMjQzLS4yNDIuOTg1LTEuMzA2IDEuNjUyLTIuMDY0LjczLS44Mi44NS0uOTA0LjU0Ny0uNDMxaDEuMDMzbC43NiAxLjEyOS0uMzQgMS4xNjYtMS4wNjQgMS4zNDctLjg4MSAxLjE0Mi0xLjI2NCAxLjctLjc5IDEuMzYuMDczLjExLjE4OC0uMDIgMi44NTYtLjYwNiAxLjU0My0uMjggMS44NDEtLjMxNS44MzMuMzg4LjA5MS4zOTUtLjMyOC44MDctMS45NjkuNDg2LTIuMzA5LjQ2Mi0zLjQzOS44MTMtLjA0Mi4wMy4wNDkuMDYxIDEuNTQ5LjE0Ni42NjIuMDM2aDEuNjIybDMuMDIuMjI1Ljc5LjUyMi40NzQuNjM4LS4wNzkuNDg1LTEuMjE1LjYyLTEuNjQtLjM4OS0zLjgyOS0uOTEtMS4zMTItLjMyOWgtLjE4MnYuMTFsMS4wOTMgMS4wNjggMi4wMDYgMS44MSAyLjUwOSAyLjMzLjEyNy41NzgtLjMyMi40NTUtLjM0LS4wNDktMi4yMDUtMS42NTctLjg1MS0uNzQ3LTEuOTI2LTEuNjJoLS4xMjh2LjE3bC40NDQuNjQ5IDIuMzQ1IDMuNTIxLjEyMiAxLjA4LS4xNy4zNTMtLjYwOC4yMTMtLjY2OC0uMTIyLTEuMzc0LTEuOTI1LTEuNDE1LTIuMTY3LTEuMTQzLTEuOTQzLS4xNC4wOC0uNjc0IDcuMjU0LS4zMTYuMzctLjcyOS4yOC0uNjA3LS40NjEtLjMyMi0uNzQ3LjMyMi0xLjQ3Ni4zODktMS45MjQuMzE1LTEuNTMuMjg2LTEuOS4xNy0uNjMyLS4wMTItLjA0Mi0uMTQuMDE4LTEuNDM0IDEuOTY3LTIuMTggMi45NDUtMS43MjYgMS44NDUtLjQxNC4xNjQtLjcxNy0uMzcuMDY3LS42NjIuNDAxLS41ODkgMi4zODgtMy4wMzYgMS40NC0xLjg4Mi45My0xLjA4Ni0uMDA2LS4xNThoLS4wNTVMNC4xMzIgMTguNTZsLTEuMTMuMTQ2LS40ODctLjQ1Ni4wNjEtLjc0Ni4yMzEtLjI0MyAxLjkwOC0xLjMxMi0uMDA2LjAwNnoiIGZpbGw9IiNEOTc3NTciIGZpbGwtcnVsZT0ibm9uemVybyI+PC9wYXRoPjwvc3ZnPg==',
			'code' => 'PHN2ZyBoZWlnaHQ9IjFlbSIgc3R5bGU9ImZsZXg6bm9uZTtsaW5lLWhlaWdodDoxIiB2aWV3Qm94PSIwIDAgMjQgMjQiIHdpZHRoPSIxZW0iIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHRpdGxlPkNsYXVkZSBDb2RlPC90aXRsZT48cGF0aCBjbGlwLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik0yMC45OTggMTAuOTQ5SDI0djMuMTAyaC0zdjMuMDI4aC0xLjQ4N1YyMEgxOHYtMi45MjFoLTEuNDg3VjIwSDE1di0yLjkyMUg5VjIwSDcuNDg4di0yLjkyMUg2VjIwSDQuNDg3di0yLjkyMUgzVjE0LjA1SDBWMTAuOTVoM1Y1aDE3Ljk5OHY1Ljk0OXpNNiAxMC45NDloMS40ODhWOC4xMDJINnYyLjg0N3ptMTAuNTEgMEgxOFY4LjEwMmgtMS40OXYyLjg0N3oiIGZpbGw9IiNEOTc3NTciIGZpbGwtcnVsZT0iZXZlbm9kZCI+PC9wYXRoPjwvc3ZnPg==',
			'codex' => 'PHN2ZyBoZWlnaHQ9IjFlbSIgc3R5bGU9ImZsZXg6bm9uZTtsaW5lLWhlaWdodDoxIiB2aWV3Qm94PSIwIDAgMjQgMjQiIHdpZHRoPSIxZW0iIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHRpdGxlPkNvZGV4PC90aXRsZT48cGF0aCBkPSJNMTkuNTAzIDBINC40OTZBNC40OTYgNC40OTYgMCAwMDAgNC40OTZ2MTUuMDA3QTQuNDk2IDQuNDk2IDAgMDA0LjQ5NiAyNGgxNS4wMDdBNC40OTYgNC40OTYgMCAwMDI0IDE5LjUwM1Y0LjQ5NkE0LjQ5NiA0LjQ5NiAwIDAwMTkuNTAzIDB6IiBmaWxsPSIjZmZmIj48L3BhdGg+PHBhdGggZD0iTTkuMDY0IDMuMzQ0YTQuNTc4IDQuNTc4IDAgMDEyLjI4NS0uMzEyYzEgLjExNSAxLjg5MS41NCAyLjY3MyAxLjI3NS4wMS4wMS4wMjQuMDE3LjAzNy4wMjFhLjA5LjA5IDAgMDAuMDQzIDAgNC41NSA0LjU1IDAgMDEzLjA0Ni4yNzVsLjA0Ny4wMjIuMTE2LjA1N2E0LjU4MSA0LjU4MSAwIDAxMi4xODggMi4zOTljLjIwOS41MS4zMTMgMS4wNDEuMzE1IDEuNTk1YTQuMjQgNC4yNCAwIDAxLS4xMzQgMS4yMjMuMTIzLjEyMyAwIDAwLjAzLjExNWMuNTk0LjYwNy45ODggMS4zMyAxLjE4MyAyLjE3LjI4OSAxLjQyNS0uMDA3IDIuNzEtLjg4NyAzLjg1NGwtLjEzNi4xNjZhNC41NDggNC41NDggMCAwMS0yLjIwMSAxLjM4OC4xMjMuMTIzIDAgMDAtLjA4MS4wNzZjLS4xOTEuNTUxLS4zODMgMS4wMjMtLjc0IDEuNDk0LS45IDEuMTg3LTIuMjIyIDEuODQ2LTMuNzExIDEuODM4LTEuMTg3LS4wMDYtMi4yMzktLjQ0LTMuMTU3LTEuMzAyYS4xMDcuMTA3IDAgMDAtLjEwNS0uMDI0Yy0uMzg4LjEyNS0uNzguMTQzLTEuMjA0LjEzOGE0LjQ0MSA0LjQ0MSAwIDAxLTEuOTQ1LS40NjYgNC41NDQgNC41NDQgMCAwMS0xLjYxLTEuMzM1Yy0uMTUyLS4yMDItLjMwMy0uMzkyLS40MTQtLjYxN2E1LjgxIDUuODEgMCAwMS0uMzctLjk2MSA0LjU4MiA0LjU4MiAwIDAxLS4wMTQtMi4yOTguMTI0LjEyNCAwIDAwLjAwNi0uMDU2LjA4NS4wODUgMCAwMC0uMDI3LS4wNDggNC40NjcgNC40NjcgMCAwMS0xLjAzNC0xLjY1MSAzLjg5NiAzLjg5NiAwIDAxLS4yNTEtMS4xOTIgNS4xODkgNS4xODkgMCAwMS4xNDEtMS42Yy4zMzctMS4xMTIuOTgyLTEuOTg1IDEuOTMzLTIuNjE4LjIxMi0uMTQxLjQxMy0uMjUxLjYwMS0uMzMuMjE1LS4wODkuNDMtLjE2NC42NDYtLjIyN2EuMDk4LjA5OCAwIDAwLjA2NS0uMDY2IDQuNTEgNC41MSAwIDAxLjgyOS0xLjYxNSA0LjUzNSA0LjUzNSAwIDAxMS44MzctMS4zODh6bTMuNDgyIDEwLjU2NWEuNjM3LjYzNyAwIDAwMCAxLjI3MmgzLjYzNmEuNjM3LjYzNyAwIDEwMC0xLjI3MmgtMy42MzZ6TTguNDYyIDkuMjNhLjYzNy42MzcgMCAwMC0xLjEwNi42MzFsMS4yNzIgMi4yMjQtMS4yNjYgMi4xMzZhLjYzNi42MzYgMCAxMDEuMDk1LjY0OWwxLjQ1NC0yLjQ1NWEuNjM2LjYzNiAwIDAwLjAwNS0uNjRMOC40NjIgOS4yM3oiIGZpbGw9InVybCgjbG9iZS1pY29ucy1jb2RleC1fUl8wXykiPjwvcGF0aD48ZGVmcz48bGluZWFyR3JhZGllbnQgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIGlkPSJsb2JlLWljb25zLWNvZGV4LV9SXzBfIiB4MT0iMTIiIHgyPSIxMiIgeTE9IjMiIHkyPSIyMSI+PHN0b3Agc3RvcC1jb2xvcj0iI0IxQTdGRiI+PC9zdG9wPjxzdG9wIG9mZnNldD0iLjUiIHN0b3AtY29sb3I9IiM3QTlERkYiPjwvc3RvcD48c3RvcCBvZmZzZXQ9IjEiIHN0b3AtY29sb3I9IiMzOTQxRkYiPjwvc3RvcD48L2xpbmVhckdyYWRpZW50PjwvZGVmcz48L3N2Zz4=',
			'gemini' => 'PHN2ZyBoZWlnaHQ9IjFlbSIgc3R5bGU9ImZsZXg6bm9uZTtsaW5lLWhlaWdodDoxIiB2aWV3Qm94PSIwIDAgMjQgMjQiIHdpZHRoPSIxZW0iIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PHRpdGxlPkdlbWluaTwvdGl0bGU+PHBhdGggZD0iTTIwLjYxNiAxMC44MzVhMTQuMTQ3IDE0LjE0NyAwIDAxLTQuNDUtMy4wMDEgMTQuMTExIDE0LjExMSAwIDAxLTMuNjc4LTYuNDUyLjUwMy41MDMgMCAwMC0uOTc1IDAgMTQuMTM0IDE0LjEzNCAwIDAxLTMuNjc5IDYuNDUyIDE0LjE1NSAxNC4xNTUgMCAwMS00LjQ1IDMuMDAxYy0uNjUuMjgtMS4zMTguNTA1LTIuMDAyLjY3OGEuNTAyLjUwMiAwIDAwMCAuOTc1Yy42ODQuMTcyIDEuMzUuMzk3IDIuMDAyLjY3N2ExNC4xNDcgMTQuMTQ3IDAgMDE0LjQ1IDMuMDAxIDE0LjExMiAxNC4xMTIgMCAwMTMuNjc5IDYuNDUzLjUwMi41MDIgMCAwMC45NzUgMGMuMTcyLS42ODUuMzk3LTEuMzUxLjY3Ny0yLjAwM2ExNC4xNDUgMTQuMTQ1IDAgMDEzLjAwMS00LjQ1IDE0LjExMyAxNC4xMTMgMCAwMTYuNDUzLTMuNjc4LjUwMy41MDMgMCAwMDAtLjk3NSAxMy4yNDUgMTMuMjQ1IDAgMDEtMi4wMDMtLjY3OHoiIGZpbGw9IiMzMTg2RkYiPjwvcGF0aD48cGF0aCBkPSJNMjAuNjE2IDEwLjgzNWExNC4xNDcgMTQuMTQ3IDAgMDEtNC40NS0zLjAwMSAxNC4xMTEgMTQuMTExIDAgMDEtMy42NzgtNi40NTIuNTAzLjUwMyAwIDAwLS45NzUgMCAxNC4xMzQgMTQuMTM0IDAgMDEtMy42NzkgNi40NTIgMTQuMTU1IDE0LjE1NSAwIDAxLTQuNDUgMy4wMDFjLS42NS4yOC0xLjMxOC41MDUtMi4wMDIuNjc4YS41MDIuNTAyIDAgMDAwIC45NzVjLjY4NC4xNzIgMS4zNS4zOTcgMi4wMDIuNjc3YTE0LjE0NyAxNC4xNDcgMCAwMTQuNDUgMy4wMDEgMTQuMTEyIDE0LjExMiAwIDAxMy42NzkgNi40NTMuNTAyLjUwMiAwIDAwLjk3NSAwYy4xNzItLjY4NS4zOTctMS4zNTEuNjc3LTIuMDAzYTE0LjE0NSAxNC4xNDUgMCAwMTMuMDAxLTQuNDUgMTQuMTEzIDE0LjExMyAwIDAxNi40NTMtMy42NzguNTAzLjUwMyAwIDAwMC0uOTc1IDEzLjI0NSAxMy4yNDUgMCAwMS0yLjAwMy0uNjc4eiIgZmlsbD0idXJsKCNsb2JlLWljb25zLWdlbWluaS0wLV9SXzBfKSI+PC9wYXRoPjxwYXRoIGQ9Ik0yMC42MTYgMTAuODM1YTE0LjE0NyAxNC4xNDcgMCAwMS00LjQ1LTMuMDAxIDE0LjExMSAxNC4xMTEgMCAwMS0zLjY3OC02LjQ1Mi41MDMuNTAzIDAgMDAtLjk3NSAwIDE0LjEzNCAxNC4xMzQgMCAwMS0zLjY3OSA2LjQ1MiAxNC4xNTUgMTQuMTU1IDAgMDEtNC40NSAzLjAwMWMtLjY1LjI4LTEuMzE4LjUwNS0yLjAwMi42NzhhLjUwMi41MDIgMCAwMDAgLjk3NWMuNjg0LjE3MiAxLjM1LjM5NyAyLjAwMi42NzdhMTQuMTQ3IDE0LjE0NyAwIDAxNC40NSAzLjAwMSAxNC4xMTIgMTQuMTEyIDAgMDEzLjY3OSA2LjQ1My41MDIuNTAyIDAgMDAuOTc1IDBjLjE3Mi0uNjg1LjM5Ny0xLjM1MS42NzctMi4wMDNhMTQuMTQ1IDE0LjE0NSAwIDAxMy4wMDEtNC40NSAxNC4xMTMgMTQuMTEzIDAgMDE2LjQ1My0zLjY3OC41MDMuNTAzIDAgMDAwLS45NzUgMTMuMjQ1IDEzLjI0NSAwIDAxLTIuMDAzLS42Nzh6IiBmaWxsPSJ1cmwoI2xvYmUtaWNvbnMtZ2VtaW5pLTEtX1JfMF8pIj48L3BhdGg+PHBhdGggZD0iTTIwLjYxNiAxMC44MzVhMTQuMTQ3IDE0LjE0NyAwIDAxLTQuNDUtMy4wMDEgMTQuMTExIDE0LjExMSAwIDAxLTMuNjc4LTYuNDUyLjUwMy41MDMgMCAwMC0uOTc1IDAgMTQuMTM0IDE0LjEzNCAwIDAxLTMuNjc5IDYuNDUyIDE0LjE1NSAxNC4xNTUgMCAwMS00LjQ1IDMuMDAxYy0uNjUuMjgtMS4zMTguNTA1LTIuMDAyLjY3OGEuNTAyLjUwMiAwIDAwMCAuOTc1Yy42ODQuMTcyIDEuMzUuMzk3IDIuMDAyLjY3N2ExNC4xNDcgMTQuMTQ3IDAgMDE0LjQ1IDMuMDAxIDE0LjExMiAxNC4xMTIgMCAwMTMuNjc5IDYuNDUzLjUwMi41MDIgMCAwMC45NzUgMGMuMTcyLS42ODUuMzk3LTEuMzUxLjY3Ny0yLjAwM2ExNC4xNDUgMTQuMTQ1IDAgMDEzLjAwMS00LjQ1IDE0LjExMyAxNC4xMTMgMCAwMTYuNDUzLTMuNjc4LjUwMy41MDMgMCAwMDAtLjk3NSAxMy4yNDUgMTMuMjQ1IDAgMDEtMi4wMDMtLjY3OHoiIGZpbGw9InVybCgjbG9iZS1pY29ucy1nZW1pbmktMi1fUl8wXykiPjwvcGF0aD48ZGVmcz48bGluZWFyR3JhZGllbnQgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiIGlkPSJsb2JlLWljb25zLWdlbWluaS0wLV9SXzBfIiB4MT0iNyIgeDI9IjExIiB5MT0iMTUuNSIgeTI9IjEyIj48c3RvcCBzdG9wLWNvbG9yPSIjMDhCOTYyIj48L3N0b3A+PHN0b3Agb2Zmc2V0PSIxIiBzdG9wLWNvbG9yPSIjMDhCOTYyIiBzdG9wLW9wYWNpdHk9IjAiPjwvc3RvcD48L2xpbmVhckdyYWRpZW50PjxsaW5lYXJHcmFkaWVudCBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSIgaWQ9ImxvYmUtaWNvbnMtZ2VtaW5pLTEtX1JfMF8iIHgxPSI4IiB4Mj0iMTEuNSIgeTE9IjUuNSIgeTI9IjExIj48c3RvcCBzdG9wLWNvbG9yPSIjRjk0NTQzIj48L3N0b3A+PHN0b3Agb2Zmc2V0PSIxIiBzdG9wLWNvbG9yPSIjRjk0NTQzIiBzdG9wLW9wYWNpdHk9IjAiPjwvc3RvcD48L2xpbmVhckdyYWRpZW50PjxsaW5lYXJHcmFkaWVudCBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSIgaWQ9ImxvYmUtaWNvbnMtZ2VtaW5pLTItX1JfMF8iIHgxPSIzLjUiIHgyPSIxNy41IiB5MT0iMTMuNSIgeTI9IjEyIj48c3RvcCBzdG9wLWNvbG9yPSIjRkFCQzEyIj48L3N0b3A+PHN0b3Agb2Zmc2V0PSIuNDYiIHN0b3AtY29sb3I9IiNGQUJDMTIiIHN0b3Atb3BhY2l0eT0iMCI+PC9zdG9wPjwvbGluZWFyR3JhZGllbnQ+PC9kZWZzPjwvc3ZnPg==',
			'cursor' => 'PHN2ZyBmaWxsPSJjdXJyZW50Q29sb3IiIGZpbGwtcnVsZT0iZXZlbm9kZCIgaGVpZ2h0PSIxZW0iIHN0eWxlPSJmbGV4Om5vbmU7bGluZS1oZWlnaHQ6MSIgdmlld0JveD0iMCAwIDI0IDI0IiB3aWR0aD0iMWVtIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciPjx0aXRsZT5DdXJzb3I8L3RpdGxlPjxwYXRoIGQ9Ik0yMi4xMDYgNS42OEwxMi41LjEzNWEuOTk4Ljk5OCAwIDAwLS45OTggMEwxLjg5MyA1LjY4YS44NC44NCAwIDAwLS40MTkuNzI2djExLjE4NmMwIC4zLjE2LjU3Ny40Mi43MjdsOS42MDcgNS41NDdhLjk5OS45OTkgMCAwMC45OTggMGw5LjYwOC01LjU0N2EuODQuODQgMCAwMC40Mi0uNzI3VjYuNDA3YS44NC44NCAwIDAwLS40Mi0uNzI2em0tLjYwMyAxLjE3NkwxMi4yMjggMjIuOTJjLS4wNjMuMTA4LS4yMjguMDY0LS4yMjgtLjA2MVYxMi4zNGEuNTkuNTkgMCAwMC0uMjk1LS41MWwtOS4xMS01LjI2Yy0uMTA3LS4wNjItLjA2My0uMjI4LjA2Mi0uMjI4aDE4LjU1Yy4yNjQgMCAuNDI4LjI4Ni4yOTYuNTE0eiI+PC9wYXRoPjwvc3ZnPg==',
			'chatgpt' => 'PHN2ZyBmaWxsPSJjdXJyZW50Q29sb3IiIGZpbGwtcnVsZT0iZXZlbm9kZCIgaGVpZ2h0PSIxZW0iIHN0eWxlPSJmbGV4Om5vbmU7bGluZS1oZWlnaHQ6MSIgdmlld0JveD0iMCAwIDI0IDI0IiB3aWR0aD0iMWVtIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciPjx0aXRsZT5PcGVuQUk8L3RpdGxlPjxwYXRoIGQ9Ik05LjIwNSA4LjY1OHYtMi4yNmMwLS4xOS4wNzItLjMzMy4yMzgtLjQyOGw0LjU0My0yLjYxNmMuNjE5LS4zNTcgMS4zNTYtLjUyMyAyLjExNy0uNTIzIDIuODU0IDAgNC42NjIgMi4yMTIgNC42NjIgNC41NjYgMCAuMTY3IDAgLjM1Ny0uMDI0LjU0N2wtNC43MS0yLjc1OWEuNzk3Ljc5NyAwIDAwLS44NTYgMGwtNS45NyAzLjQ3M3ptMTAuNjA5IDguOFYxMi4wNmMwLS4zMzMtLjE0My0uNTctLjQyOS0uNzM3bC01Ljk3LTMuNDczIDEuOTUtMS4xMThhLjQzMy40MzMgMCAwMS40NzYgMGw0LjU0MyAyLjYxN2MxLjMwOS43NiAyLjE4OSAyLjM3OCAyLjE4OSAzLjk0OCAwIDEuODA4LTEuMDcgMy40NzMtMi43NiA0LjE2M3pNNy44MDIgMTIuNzAzbC0xLjk1LTEuMTQyYy0uMTY3LS4wOTUtLjIzOS0uMjM4LS4yMzktLjQyOFY1Ljg5OWMwLTIuNTQ1IDEuOTUtNC40NzIgNC41OTEtNC40NzIgMSAwIDEuOTI3LjMzMyAyLjcxMi45MjhMOC4yMyA1LjA2N2MtLjI4NS4xNjYtLjQyOC40MDQtLjQyOC43Mzd2Ni44OTh6TTEyIDE1LjEyOGwtMi43OTUtMS41N3YtMy4zM0wxMiA4LjY1OGwyLjc5NSAxLjU3djMuMzNMMTIgMTUuMTI4em0xLjc5NiA3LjIzYy0xIDAtMS45MjctLjMzMi0yLjcxMi0uOTI3bDQuNjg2LTIuNzEyYy4yODUtLjE2Ni40MjgtLjQwNC40MjgtLjczN3YtNi44OThsMS45NzQgMS4xNDJjLjE2Ny4wOTUuMjM4LjIzOC4yMzguNDI4djUuMjMzYzAgMi41NDUtMS45NzQgNC40NzItNC42MTQgNC40NzJ6bS01LjYzNy01LjMwM2wtNC41NDQtMi42MTdjLTEuMzA4LS43NjEtMi4xODgtMi4zNzgtMi4xODgtMy45NDhBNC40ODIgNC40ODIgMCAwMTQuMjEgNi4zMjd2NS40MjNjMCAuMzMzLjE0My41NzEuNDI4LjczOGw1Ljk0NyAzLjQ0OS0xLjk1IDEuMTE4YS40MzIuNDMyIDAgMDEtLjQ3NiAwem0tLjI2MiAzLjljLTIuNjg4IDAtNC42NjItMi4wMjEtNC42NjItNC41MTkgMC0uMTkuMDI0LS4zOC4wNDctLjU3bDQuNjg2IDIuNzFjLjI4Ni4xNjcuNTcxLjE2Ny44NTYgMGw1Ljk3LTMuNDQ4djIuMjZjMCAuMTktLjA3LjMzMy0uMjM3LjQyOGwtNC41NDMgMi42MTZjLS42MTkuMzU3LTEuMzU2LjUyMy0yLjExNy41MjN6bTUuODk5IDIuODNhNS45NDcgNS45NDcgMCAwMDUuODI3LTQuNzU2QzIyLjI4NyAxOC4zMzkgMjQgMTUuODQgMjQgMTMuMjk2YzAtMS42NjUtLjcxMy0zLjI4Mi0xLjk5OC00LjQ0OC4xMTktLjUuMTktLjk5OS4xOS0xLjQ5OCAwLTMuNDAxLTIuNzU5LTUuOTQ3LTUuOTQ2LTUuOTQ3LS42NDIgMC0xLjI2LjA5NS0xLjg4LjMxQTUuOTYyIDUuOTYyIDAgMDAxMC4yMDUgMGE1Ljk0NyA1Ljk0NyAwIDAwLTUuODI3IDQuNzU3QzEuNzEzIDUuNDQ3IDAgNy45NDUgMCAxMC40OWMwIDEuNjY2LjcxMyAzLjI4MyAxLjk5OCA0LjQ0OC0uMTE5LjUtLjE5IDEtLjE5IDEuNDk5IDAgMy40MDEgMi43NTkgNS45NDYgNS45NDYgNS45NDYuNjQyIDAgMS4yNi0uMDk1IDEuODgtLjMwOWE1Ljk2IDUuOTYgMCAwMDQuMTYyIDEuNzEzeiI+PC9wYXRoPjwvc3ZnPg==',
			'vscode' => 'PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4Ij48bWFzayBpZD0iYSIgd2lkdGg9IjEyOCIgaGVpZ2h0PSIxMjgiIHg9IjAiIHk9IjAiIG1hc2tVbml0cz0idXNlclNwYWNlT25Vc2UiIHN0eWxlPSJtYXNrLXR5cGU6YWxwaGEiPjxwYXRoIGZpbGw9IiNmZmYiIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTkwLjc2NyAxMjcuMTI2YTcuOTY4IDcuOTY4IDAgMCAwIDYuMzUtLjI0NGwyNi4zNTMtMTIuNjgxYTggOCAwIDAgMCA0LjUzLTcuMjA5VjIxLjAwOWE4IDggMCAwIDAtNC41My03LjIxTDk3LjExNyAxLjEyYTcuOTcgNy45NyAwIDAgMC05LjA5MyAxLjU0OGwtNTAuNDUgNDYuMDI2TDE1LjYgMzIuMDEzYTUuMzI4IDUuMzI4IDAgMCAwLTYuODA3LjMwMmwtNy4wNDggNi40MTFhNS4zMzUgNS4zMzUgMCAwIDAtLjAwNiA3Ljg4OEwyMC43OTYgNjQgMS43NCA4MS4zODdhNS4zMzYgNS4zMzYgMCAwIDAgLjAwNiA3Ljg4N2w3LjA0OCA2LjQxMWE1LjMyNyA1LjMyNyAwIDAgMCA2LjgwNy4zMDNsMjEuOTc0LTE2LjY4IDUwLjQ1IDQ2LjAyNWE3Ljk2IDcuOTYgMCAwIDAgMi43NDMgMS43OTNabTUuMjUyLTkyLjE4M0w1Ny43NCA2NGwzOC4yOCAyOS4wNThWMzQuOTQzWiIgY2xpcC1ydWxlPSJldmVub2RkIi8+PC9tYXNrPjxnIG1hc2s9InVybCgjYSkiPjxwYXRoIGZpbGw9IiMwMDY1QTkiIGQ9Ik0xMjMuNDcxIDEzLjgyIDk3LjA5NyAxLjEyQTcuOTczIDcuOTczIDAgMCAwIDg4IDIuNjY4TDEuNjYyIDgxLjM4N2E1LjMzMyA1LjMzMyAwIDAgMCAuMDA2IDcuODg3bDcuMDUyIDYuNDExYTUuMzMzIDUuMzMzIDAgMCAwIDYuODExLjMwM2wxMDMuOTcxLTc4Ljg3NWMzLjQ4OC0yLjY0NiA4LjQ5OC0uMTU4IDguNDk4IDQuMjJ2LS4zMDZhOC4wMDEgOC4wMDEgMCAwIDAtNC41MjktNy4yMDhaIi8+PGcgZmlsdGVyPSJ1cmwoI2IpIj48cGF0aCBmaWxsPSIjMDA3QUNDIiBkPSJtMTIzLjQ3MSAxMTQuMTgxLTI2LjM3NCAxMi42OThBNy45NzMgNy45NzMgMCAwIDEgODggMTI1LjMzM0wxLjY2MiA0Ni42MTNhNS4zMzMgNS4zMzMgMCAwIDEgLjAwNi03Ljg4N2w3LjA1Mi02LjQxMWE1LjMzMyA1LjMzMyAwIDAgMSA2LjgxMS0uMzAzbDEwMy45NzEgNzguODc0YzMuNDg4IDIuNjQ3IDguNDk4LjE1OSA4LjQ5OC00LjIxOXYuMzA2YTguMDAxIDguMDAxIDAgMCAxLTQuNTI5IDcuMjA4WiIvPjwvZz48ZyBmaWx0ZXI9InVybCgjYykiPjxwYXRoIGZpbGw9IiMxRjlDRjAiIGQ9Ik05Ny4wOTggMTI2Ljg4MkE3Ljk3NyA3Ljk3NyAwIDAgMSA4OCAxMjUuMzMzYzIuOTUyIDIuOTUyIDggLjg2MSA4LTMuMzE0VjUuOThjMC00LjE3NS01LjA0OC02LjI2Ni04LTMuMzEzYTcuOTc3IDcuOTc3IDAgMCAxIDkuMDk4LTEuNTQ5TDEyMy40NjcgMTMuOEE4IDggMCAwIDEgMTI4IDIxLjAxdjg1Ljk4MmE4IDggMCAwIDEtNC41MzMgNy4yMWwtMjYuMzY5IDEyLjY4MVoiLz48L2c+PHBhdGggZmlsbD0idXJsKCNkKSIgZmlsbC1ydWxlPSJldmVub2RkIiBkPSJNOTAuNjkgMTI3LjEyNmE3Ljk2OCA3Ljk2OCAwIDAgMCA2LjM0OS0uMjQ0bDI2LjM1My0xMi42ODFhOCA4IDAgMCAwIDQuNTMtNy4yMVYyMS4wMDlhOCA4IDAgMCAwLTQuNTMtNy4yMUw5Ny4wMzkgMS4xMmE3Ljk3IDcuOTcgMCAwIDAtOS4wOTMgMS41NDhsLTUwLjQ1IDQ2LjAyNi0yMS45NzQtMTYuNjhhNS4zMjggNS4zMjggMCAwIDAtNi44MDcuMzAybC03LjA0OCA2LjQxMWE1LjMzNiA1LjMzNiAwIDAgMC0uMDA2IDcuODg4TDIwLjcxOCA2NCAxLjY2MiA4MS4zODZhNS4zMzUgNS4zMzUgMCAwIDAgLjAwNiA3Ljg4OGw3LjA0OCA2LjQxMWE1LjMyOCA1LjMyOCAwIDAgMCA2LjgwNy4zMDNsMjEuOTc1LTE2LjY4MSA1MC40NSA0Ni4wMjZhNy45NTkgNy45NTkgMCAwIDAgMi43NDIgMS43OTNabTUuMjUyLTkyLjE4NEw1Ny42NjIgNjRsMzguMjggMjkuMDU3VjM0Ljk0M1oiIGNsaXAtcnVsZT0iZXZlbm9kZCIgb3BhY2l0eT0iMC4yNSIgc3R5bGU9Im1peC1ibGVuZC1tb2RlOm92ZXJsYXkiLz48L2c+PGRlZnM+PGZpbHRlciBpZD0iYiIgd2lkdGg9IjE0NC43NDQiIGhlaWdodD0iMTEzLjQwOCIgeD0iLTguNDExMTUiIHk9IjIyLjU5NDQiIGNvbG9yLWludGVycG9sYXRpb24tZmlsdGVycz0ic1JHQiIgZmlsdGVyVW5pdHM9InVzZXJTcGFjZU9uVXNlIj48ZmVGbG9vZCBmbG9vZC1vcGFjaXR5PSIwIiByZXN1bHQ9IkJhY2tncm91bmRJbWFnZUZpeCIvPjxmZUNvbG9yTWF0cml4IGluPSJTb3VyY2VBbHBoYSIgcmVzdWx0PSJoYXJkQWxwaGEiIHZhbHVlcz0iMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMTI3IDAiLz48ZmVPZmZzZXQvPjxmZUdhdXNzaWFuQmx1ciBzdGREZXZpYXRpb249IjQuMTY2NjciLz48ZmVDb2xvck1hdHJpeCB2YWx1ZXM9IjAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAuMjUgMCIvPjxmZUJsZW5kIGluMj0iQmFja2dyb3VuZEltYWdlRml4IiBtb2RlPSJvdmVybGF5IiByZXN1bHQ9ImVmZmVjdDFfZHJvcFNoYWRvd18xXzM2Ii8+PGZlQmxlbmQgaW49IlNvdXJjZUdyYXBoaWMiIGluMj0iZWZmZWN0MV9kcm9wU2hhZG93XzFfMzYiIHJlc3VsdD0ic2hhcGUiLz48L2ZpbHRlcj48ZmlsdGVyIGlkPSJjIiB3aWR0aD0iNTYuNjY2NyIgaGVpZ2h0PSIxNDQuMDA3IiB4PSI3OS42NjY3IiB5PSItOC4wMDM1IiBjb2xvci1pbnRlcnBvbGF0aW9uLWZpbHRlcnM9InNSR0IiIGZpbHRlclVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PGZlRmxvb2QgZmxvb2Qtb3BhY2l0eT0iMCIgcmVzdWx0PSJCYWNrZ3JvdW5kSW1hZ2VGaXgiLz48ZmVDb2xvck1hdHJpeCBpbj0iU291cmNlQWxwaGEiIHJlc3VsdD0iaGFyZEFscGhhIiB2YWx1ZXM9IjAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDEyNyAwIi8+PGZlT2Zmc2V0Lz48ZmVHYXVzc2lhbkJsdXIgc3RkRGV2aWF0aW9uPSI0LjE2NjY3Ii8+PGZlQ29sb3JNYXRyaXggdmFsdWVzPSIwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwIDAgMCAwLjI1IDAiLz48ZmVCbGVuZCBpbjI9IkJhY2tncm91bmRJbWFnZUZpeCIgbW9kZT0ib3ZlcmxheSIgcmVzdWx0PSJlZmZlY3QxX2Ryb3BTaGFkb3dfMV8zNiIvPjxmZUJsZW5kIGluPSJTb3VyY2VHcmFwaGljIiBpbjI9ImVmZmVjdDFfZHJvcFNoYWRvd18xXzM2IiByZXN1bHQ9InNoYXBlIi8+PC9maWx0ZXI+PGxpbmVhckdyYWRpZW50IGlkPSJkIiB4MT0iNjMuOTIyMiIgeDI9IjYzLjkyMjIiIHkxPSIwLjMyOTkwMiIgeTI9IjEyNy42NyIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiPjxzdG9wIHN0b3AtY29sb3I9IiNmZmYiLz48c3RvcCBvZmZzZXQ9IjEiIHN0b3AtY29sb3I9IiNmZmYiIHN0b3Atb3BhY2l0eT0iMCIvPjwvbGluZWFyR3JhZGllbnQ+PC9kZWZzPjwvc3ZnPgo=',
		];
	}
}

Server::register();
