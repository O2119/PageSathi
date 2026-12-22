<?php
// Direct AppSathi distribution only. Scheduling and opt-in belong to WordPress.
defined( 'ABSPATH' ) || exit;
new class {
	private $slug;
	private $file;
	private $pro;
	private $release;
	private $rollback;
	private $base = 'https://appsathi.com/wp-content/uploads/pagesathi-release/';

	public function __construct() {
		$this->slug = basename( __DIR__ );
		if ( ! in_array( $this->slug, [ 'pagesathi','pagesathi-pro' ], true ) ) return;
		$this->pro = 'pagesathi-pro' === $this->slug;
		$this->file = $this->slug . '/' . $this->slug . '.php';
		add_filter( 'update_plugins_appsathi.com', [ $this, 'check' ], 10, 3 );
		add_filter( 'plugins_api', [ $this, 'details' ], 20, 3 );
		add_filter( 'upgrader_pre_download', [ $this, 'download' ], 99, 4 );
		add_filter( 'plugin_action_links_' . $this->file, [ $this, 'links' ] );
		add_filter( 'network_admin_plugin_action_links_' . $this->file, [ $this, 'links' ] );
		add_action( 'admin_post_' . $this->slug . '_rollback', [ $this, 'restore' ] );
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'network_admin_menu', [ $this, 'menu' ] );
	}

	private function licensed() {
		if ( ! $this->pro ) return true;
		$r = get_option( 'appsathi_ps_activation', [] );
		return 'active' === ( $r['status'] ?? '' ) && ! empty( $r['connected'] ) &&
			( $r['expires_at'] ?? 0 ) > time() && ! empty( $r['key'] ) && get_option( 'appsathi_ps_installation' );
	}

	private function valid( $m ) {
		if ( ! is_array( $m ) || ! preg_match( '/^[a-f0-9]{64}$/D', $m['sha256'] ?? '' ) ) return false;
		foreach ( [ 'version','php','wp' ] as $field ) {
			if ( ! is_string( $m[$field] ?? null ) || ! preg_match( '/^\d+\.\d+(\.\d+)?$/D', $m[$field] ) ) return false;
		}
		return true;
	}

	private function manifest() {
		if ( null !== $this->release ) return $this->release;
		$this->release = false;
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) return false;
		$r = wp_safe_remote_get( $this->base . $this->slug . '.json', [
			'timeout'=>8, 'redirection'=>0, 'limit_response_size'=>4096,
		] );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) return false;
		$envelope = json_decode( wp_remote_retrieve_body( $r ), true );
		$message = $envelope['payload'] ?? null;
		if ( ! is_string( $message ) || ! is_string( $envelope['signature'] ?? null ) ) return false;
		$sig = base64_decode( $envelope['signature'], true );
		if ( ! is_string( $sig ) || 64 !== strlen( $sig ) ) return false;
		try {
			if ( ! sodium_crypto_sign_verify_detached( $sig, $message, base64_decode( 'kdCmGFXCRitZI/+POB9brkAzzdk+xkutbTWT/jBRy4o=' ) ) ) return false;
		} catch ( Throwable $error ) { return false; }
		$m = json_decode( $message, true );
		if ( ! $this->valid( $m ) || ( $m['slug'] ?? '' ) !== $this->slug ) return false;
		return $this->release = $m;
	}

	private function compatible( $m ) {
		if ( ! is_php_version_compatible( $m['php'] ) || ! is_wp_version_compatible( $m['wp'] ) ) return false;
		if ( $this->pro && isset( $m['core'] ) ) {
			$path = WP_PLUGIN_DIR . '/pagesathi/pagesathi.php';
			if ( ! is_readable( $path ) || version_compare( get_file_data( $path, [ 'v'=>'Version' ] )['v'], $m['core'], '<' ) ) return false;
		}
		return true;
	}

	private function installed() {
		return get_file_data( WP_PLUGIN_DIR . '/' . $this->file, [ 'v'=>'Version' ] )['v'];
	}

	private function package( $m ) {
		return $this->pro ? 'https://appsathi.com/wp-json/appsathi-pagesathi/v1/package?version=' . $m['version']
			: $this->base . 'pagesathi-free-' . $m['version'] . '.zip';
	}

	private function row( $m ) {
		return [
			'slug'=>$this->slug, 'version'=>$m['version'], 'new_version'=>$m['version'],
			'plugin'=>$this->file, 'id'=>'https://appsathi.com/' . $this->slug . '/',
			'url'=>'https://appsathi.com/' . $this->slug . '/', 'requires'=>$m['wp'], 'requires_php'=>$m['php'],
			'package'=>$this->compatible( $m ) && $this->licensed() ? $this->package( $m ) : '',
		];
	}

	public function check( $old, $plugin, $path ) {
		if ( $this->file !== $path ) return $old;
		if ( ! $this->licensed() ) return false;
		$m = $this->manifest();
		if ( ! $m ) return false;
		// An up-to-date entry keeps the native auto-update toggle available.
		return $this->row( $m );
	}

	private function name() { return $this->pro ? 'PageSathi Pro' : 'PageSathi'; }

	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ( $args->slug ?? '' ) !== $this->slug ) return $result;
		$m = $this->manifest();
		if ( ! $m ) return new WP_Error( 'appsathi_manifest', 'Cannot verify AppSathi release information. Check HTTPS access and PHP Sodium.' );
		$notes = esc_html( $m['notes'] ?? 'Maintenance release.' );
		return (object) [
			'name'=>$this->name(), 'slug'=>$this->slug, 'version'=>$m['version'], 'author'=>'AppSathi',
			'homepage'=>'https://appsathi.com/', 'requires'=>$m['wp'], 'requires_php'=>$m['php'],
			'sections'=>[ 'description'=>'<p>' . $notes . '</p>', 'changelog'=>'<h3>' . esc_html( $m['version'] ) . '</h3><p>' . $notes . '</p>' ],
			'download_link'=>'',
		];
	}

	private function previous( $m ) {
		$p = $m['previous'] ?? null;
		return $this->valid( $p ) && $this->installed() === $m['version'] && version_compare( $p['version'], $m['version'], '<' ) ? $p : false;
	}

	public function download( $reply, $package, $upgrader, $extra ) {
		if ( ( $extra['plugin'] ?? '' ) !== $this->file || ( $extra['action'] ?? 'update' ) !== 'update' ) return $reply;
		if ( is_wp_error( $reply ) ) return $reply;
		$error = new WP_Error( 'appsathi_update', 'PageSathi could not verify this package. Refresh updates and check compatibility and license status.' );
		$m = $this->manifest();
		if ( ! $m || ! $this->licensed() ) return $error;
		if ( $this->rollback === $upgrader && $this->rollback ) {
			$m = $this->previous( $m );
		} elseif ( version_compare( $m['version'], $this->installed(), '<=' ) ) return $error;
		if ( ! $m || $this->package( $m ) !== $package || ! $this->compatible( $m ) ) return $error;
		$args = [ 'timeout'=>120, 'redirection'=>0, 'stream'=>true, 'limit_response_size'=>67108864 ];
		if ( $this->pro ) {
			$r = get_option( 'appsathi_ps_activation', [] );
			$args['method'] = 'POST';
			$args['headers'] = [ 'Content-Type'=>'application/json' ];
			$args['body'] = wp_json_encode( [ 'key'=>$r['key'], 'site_id'=>get_option( 'appsathi_ps_installation' ), 'site_url'=>home_url( '/' ) ] );
		}
		$tmp = wp_tempnam( $this->slug . '.zip' );
		if ( ! $tmp ) return $error;
		$args['filename'] = $tmp;
		$r = wp_safe_remote_request( $package, $args );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ||
			! is_readable( $tmp ) || ! hash_equals( $m['sha256'], (string) hash_file( 'sha256', $tmp ) ) ) {
			if ( is_file( $tmp ) ) wp_delete_file( $tmp );
			return $error;
		}
		return $tmp;
	}

	private function url() {
		return add_query_arg( 'page', $this->slug . '-releases', self_admin_url( 'plugins.php' ) );
	}

	public function menu() {
		add_submenu_page( 'plugins.php', $this->name() . ' updates', $this->name() . ' updates', 'update_plugins', $this->slug . '-releases', [ $this,'screen' ] );
	}

	public function links( $links ) {
		if ( current_user_can( 'update_plugins' ) ) $links[] = '<a href="' . esc_url( $this->url() ) . '">Updates &amp; rollback</a>';
		return $links;
	}

	public function screen() {
		if ( ! current_user_can( 'update_plugins' ) ) wp_die( 'Permission denied.' );
		$m = $this->manifest();
		echo '<div class="wrap"><h1>' . esc_html( $this->name() ) . ' updates</h1><div class="card">';
		echo '<p>Installed version <strong>' . esc_html( $this->installed() ) . '</strong></p>';
		if ( ! $m ) {
			echo '<p>Release verification failed. Check PHP Sodium and HTTPS access to appsathi.com.</p>';
		} else {
			echo '<h2>What’s new in ' . esc_html( $m['version'] ) . '</h2><p>' . esc_html( $m['notes'] ?? 'Maintenance release.' ) . '</p>';
			echo '<p>Requires WordPress ' . esc_html( $m['wp'] ) . '+ and PHP ' . esc_html( $m['php'] ) . '+.</p>';
			if ( ! $this->licensed() ) echo '<p>Connect an active PageSathi Pro license to receive updates.</p>';
			elseif ( ! $this->compatible( $m ) ) echo '<p>Update WordPress, PHP or PageSathi before installing this release.</p>';
			elseif ( version_compare( $m['version'], $this->installed(), '>' ) ) echo '<p>A newer version is available.</p>';
			else echo '<p>You’re up to date.</p>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self_admin_url( 'update-core.php?force-check=1' ) ) . '">Check for updates</a> ';
		echo '<a class="button" href="' . esc_url( self_admin_url( 'plugins.php' ) ) . '">Manage auto-updates</a></p></div>';
		$p = $m ? $this->previous( $m ) : false;
		if ( $p && $this->compatible( $p ) && $this->licensed() && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="card"><h2>Restore version ' . esc_html( $p['version'] ) . '</h2>';
			echo '<p>Back up your site first. This replaces plugin files only. It does not reverse database changes. Auto-updates for this plugin will be turned off until you enable them again.</p>';
			if ( ! $this->pro && version_compare( $p['version'], '4.5.29', '<' ) ) echo '<p>This older version needs a manual ZIP upload to receive updates again.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( $this->slug . '_rollback_' . $p['version'] );
			echo '<input type="hidden" name="action" value="' . esc_attr( $this->slug . '_rollback' ) . '">';
			echo '<label><input type="checkbox" required name="confirm" value="yes"> I want to restore this version.</label>';
			echo '<p><button class="button" type="submit">Roll back plugin</button></p></form></div>';
		}
		echo '</div>';
	}

	public function restore() {
		if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( 'activate_plugins' ) || ( $_POST['confirm'] ?? '' ) !== 'yes' ) wp_die( 'Permission denied.' );
		$m = $this->manifest();
		$p = $m ? $this->previous( $m ) : false;
		if ( ! $p || ! $this->compatible( $p ) || ! $this->licensed() ) wp_die( 'No verified rollback is available.' );
		check_admin_referer( $this->slug . '_rollback_' . $p['version'] );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! WP_Upgrader::create_lock( 'auto_updater', 15 * MINUTE_IN_SECONDS ) ) wp_die( 'Another update is running. Try again later.' );
		$ok = false;
		try {
			$network = is_plugin_active_for_network( $this->file );
			$active = is_plugin_active( $this->file );
			$this->rollback = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
			$offer = function ( $updates ) use ( $p ) {
				$updates = is_object( $updates ) ? clone $updates : new stdClass();
				$updates->response[$this->file] = (object) $this->row( $p );
				return $updates;
			};
			add_filter( 'site_transient_update_plugins', $offer, PHP_INT_MAX );
			try {
				$result = $this->rollback->upgrade( $this->file );
			} finally {
				remove_filter( 'site_transient_update_plugins', $offer, PHP_INT_MAX );
				$this->rollback = null;
				wp_clean_plugins_cache();
			}
			$ok = true === $result && $this->installed() === $p['version'];
			if ( $ok ) {
				$auto = (array) get_site_option( 'auto_update_plugins', [] );
				update_site_option( 'auto_update_plugins', array_values( array_diff( $auto, [ $this->file ] ) ) );
			}
			if ( $active && ! is_plugin_active( $this->file ) && is_readable( WP_PLUGIN_DIR . '/' . $this->file ) ) {
				$activation = activate_plugin( $this->file, '', $network, true );
				if ( is_wp_error( $activation ) ) $ok = false;
			}
		} finally {
			WP_Upgrader::release_lock( 'auto_updater' );
		}
		if ( ! $ok ) wp_die( 'Could not finish the rollback. Check the installed version and plugin activation before retrying.' );
		wp_safe_redirect( self_admin_url( 'plugins.php' ) );
		exit;
	}
};
