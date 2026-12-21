<?php
/**
 * Opt-in conversion of published Elementor pages. Keep originals in place.
 *
 * @package PageSathi
 */

defined( 'ABSPATH' ) || exit;

// Remember the previous behaviour only on existing PageSathi installations.
if ( false === get_option( 'pagesathi_builder_policy' ) ) {
	add_option( 'pagesathi_builder_policy', get_option( 'pagesathi_version' ) ? 'legacy' : 'separate' );
}

function pagesathi_isolate_builders() {
	return 'separate' === get_option( 'pagesathi_builder_policy' ) || defined( 'ELEMENTOR_VERSION' );
}

function pagesathi_widget_style_handle( $name ) {
	if ( defined( 'ELEMENTOR_VERSION' ) && 0 === strpos( $name, 'widget-' ) && wp_style_is( 'pagesathi-' . $name, 'registered' ) ) {
		return 'pagesathi-' . $name;
	}
	return $name;
}

final class PageSathi_Migration {
	const BACKUP = '_pagesathi_switch_backup';
	const LINK   = '_pagesathi_switch_source';
	const KEYS   = [ '_pagesathi_data', '_pagesathi_page_settings', '_pagesathi_version', '_pagesathi_edit_mode', '_pagesathi_document_type', '_pagesathi_import_colors' ];

	// Mask only the builder flag on a switched page. Deactivation reveals the original.
	public static function owner( $value, $id, $key ) {
		if ( self::$original && self::$original === (int) $id ) {
			return in_array( $key, self::KEYS, true ) ? '' : $value;
		}
		if ( '_elementor_edit_mode' === $key && metadata_exists( 'post', $id, self::BACKUP ) && 'builder' === self::read( $id, '_pagesathi_edit_mode' ) ) {
			return '';
		}
		return $value;
	}

	private static function clear_styles( $id ) {
		( new \PageSathi\Core\Files\CSS\Post( $id ) )->delete();
		delete_post_meta( $id, '_pagesathi_element_cache' );
		clean_post_cache( $id );
	}

	public static function allowed( $id ) {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' )
			&& current_user_can( 'edit_post', $id ) && current_user_can( 'publish_pages' )
			&& 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id );
	}

	private static function read( $id, $key ) {
		return get_post_meta( $id, $key, true );
	}

	private static function snapshot( $id ) {
		$post = get_post( $id );
		$state = [
			'content' => $post->post_content,
			'title' => $post->post_title,
			'modified' => $post->post_modified_gmt,
		];
		foreach ( [ '_elementor_data', '_elementor_page_settings', '_elementor_version', '_elementor_edit_mode', '_wp_page_template', '_thumbnail_id' ] as $key ) {
			$state[ $key ] = get_post_meta( $id, $key, false );
		}
		return $state;
	}

	private static function fingerprint( $state ) {
		return hash( 'sha256', serialize( $state ) );
	}

	private static function stop() {
		wp_die( esc_html__( 'No switch completed. Check permissions, page changes and the compatibility report. Refresh PageSathi before trying again.', 'pagesathi' ), '', [ 'response' => 409 ] );
	}

	// External actions and advanced fields require independent configuration.
	private static function supported_form( $settings ) {
		if ( ! defined( 'PAGESATHI_PRO_VERSION' ) || ! class_exists( '\PageSathiPro\Modules\Forms\Module' )
			|| 5 > (int) get_option( 'pagesathi_pro_inbox_schema', 0 )
			|| [ 'save-to-database' ] !== ( $settings['submit_actions'] ?? [] )
			|| empty( $settings['form_fields'] ) || ! is_array( $settings['form_fields'] )
			|| ! empty( $settings['__dynamic__'] ) || ! empty( $settings['custom_js'] ) ) {
			return false;
		}
		$seen = [];
		foreach ( $settings['form_fields'] as $field ) {
			$key = $field['custom_id'] ?? '';
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9_-]+$/iD', $key ) || isset( $seen[ $key ] )
				|| ! empty( $field['__dynamic__'] ) || ! in_array( $field['field_type'] ?? '', [ 'email', 'text', 'textarea' ], true ) ) {
				return false;
			}
			$seen[ $key ] = true;
		}
		$module = \PageSathiPro\Modules\Forms\Module::instance();
		return $module && isset( $module->actions_registrar ) && $module->actions_registrar->get( 'save-to-database' );
	}

	// A preview must never send a live submission or execute a saved action.
	public static function guard_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restrict public AJAX requests without changing data.
		$id = absint( $_POST['post_id'] ?? 0 );
		if ( $id && ( metadata_exists( 'post', $id, self::LINK ) ||
			( metadata_exists( 'post', $id, self::BACKUP ) && false !== strpos( current_action(), '_elementor_pro_forms_send_form' ) ) ) ) {
			wp_send_json_error( [ 'message' => __( 'This form is unavailable. Reload the published page.', 'pagesathi' ) ], 409 );
		}
	}

	public static function queue_base_style() {
		$id = get_queried_object_id();
		if ( ! self::$original && is_singular( 'page' ) && ( metadata_exists( 'post', $id, self::LINK ) || metadata_exists( 'post', $id, self::BACKUP ) ) ) {
			// Let the theme's later global link rules keep their original precedence.
			wp_enqueue_style( 'pagesathi-frontend' );
		}
	}

	private static function scan( $nodes, &$issues, &$count, $depth = 0 ) {
		if ( ! is_array( $nodes ) || $depth > 50 || array_values( $nodes ) !== $nodes ) {
			$issues[] = __( 'Invalid layout', 'pagesathi' );
			return;
		}
		foreach ( $nodes as $node ) {
			$type = $node['elType'] ?? '';
			if ( ! is_array( $node ) || ! is_string( $node['id'] ?? null ) || ! is_array( $node['settings'] ?? [] ) ||
				! in_array( $type, [ 'container', 'section', 'column', 'widget' ], true ) ) {
				$issues[] = __( 'Unsupported layout element', 'pagesathi' );
				continue;
			}
			if ( 'widget' === $type ) {
				++$count;
				$name = $node['widgetType'] ?? '';
				if ( 'form' === $name && ! self::supported_form( $node['settings'] ?? [] ) ) {
					$issues[] = __( 'Form actions and submission storage need manual setup. Keep this page in Elementor.', 'pagesathi' );
				}
				if ( ! is_string( $name ) || '' === $name || ! \PageSathi\Plugin::$instance->widgets_manager->get_widget_types( $name ) ) {
					$issues[] = is_string( $name ) && $name ? $name : __( 'Unknown widget', 'pagesathi' );
				}
			}
			self::scan( $node['elements'] ?? [], $issues, $count, $depth + 1 );
		}
	}

	public static function report( $id ) {
		$issues = [];
		$count = 0;
		$data = self::read( $id, '_elementor_data' );
		self::scan( is_string( $data ) ? json_decode( $data, true ) : null, $issues, $count );
		if ( ! $count || [ 'builder' ] !== get_post_meta( $id, '_elementor_edit_mode', false ) || 1 !== count( get_post_meta( $id, '_elementor_data', false ) ) ) {
			$issues[] = __( 'Missing or ambiguous builder data', 'pagesathi' );
		}
		foreach ( self::KEYS as $key ) {
			if ( metadata_exists( 'post', $id, $key ) ) {
				$issues[] = __( 'Existing PageSathi content', 'pagesathi' );
				break;
			}
		}
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			$issues[] = __( 'Activate Elementor to compare the original and enable rollback.', 'pagesathi' );
		}
		return [ $count, array_unique( $issues ) ];
	}

	private static function palette() {
		$colors = [];
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return $colors;
		}
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		if ( ! $kit ) {
			return $colors;
		}
		foreach ( [ 'system_colors', 'custom_colors' ] as $group ) {
			foreach ( (array) $kit->get_settings( $group ) as $item ) {
				$name = $item['_id'] ?? '';
				$hex = $item['color'] ?? '';
				if ( is_string( $name ) && preg_match( '/^[a-z0-9_-]+$/iD', $name ) && is_string( $hex ) && preg_match( '/^#(?:[a-f0-9]{3,4}|[a-f0-9]{6}|[a-f0-9]{8})$/iD', $hex ) ) {
					$colors[ $name ] = $hex;
				}
			}
		}
		return $colors;
	}

	public static function styles() {
		if ( self::$original || ! is_singular( 'page' ) ) {
			return;
		}
		$id = get_queried_object_id();
		$css = '';
		foreach ( (array) self::read( $id, '_pagesathi_import_colors' ) as $name => $hex ) {
			if ( preg_match( '/^[a-z0-9_-]+$/iD', (string) $name ) && is_string( $hex ) && preg_match( '/^#[a-f0-9]{3,8}$/iD', $hex ) ) {
				$css .= "--e-global-color-{$name}:{$hex};";
			}
		}
		if ( $css ) {
			wp_add_inline_style( 'pagesathi-frontend', '[data-pagesathi-id="' . absint( $id ) . '"]{' . $css . '}' );
		}
	}

	private static function payload( $id ) {
		$settings = self::read( $id, '_elementor_page_settings' );
		return [
			'_pagesathi_data' => self::read( $id, '_elementor_data' ),
			'_pagesathi_page_settings' => \PageSathi\Modules\PageTemplates\Module::normalize_layout_settings( is_array( $settings ) ? $settings : [] ),
			'_pagesathi_version' => PAGESATHI_VERSION,
			'_pagesathi_edit_mode' => 'builder',
			'_pagesathi_document_type' => 'wp-page',
			'_pagesathi_import_colors' => self::palette(),
		];
	}

	private static function write( $id, $data ) {
		foreach ( $data as $key => $value ) {
			if ( ! add_post_meta( $id, $key, wp_slash( $value ), true ) || self::read( $id, $key ) !== $value ) {
				return false;
			}
		}
		return true;
	}

	private static function draft( $id, $state ) {
		$draft = wp_insert_post( wp_slash( [
			'post_type' => 'page',
			'post_title' => $state['title'],
			'post_status' => 'draft',
			'post_parent' => wp_get_post_parent_id( $id ),
		] ), true );
		if ( is_wp_error( $draft ) ) {
			throw new RuntimeException( 'Could not save the preview draft.' );
		}
		$data = self::payload( $id );
		$data[ self::LINK ] = self::fingerprint( [ $id, $state ] );
		if ( ! empty( $state['_wp_page_template'][0] ) ) {
			$data['_wp_page_template'] = \PageSathi\Modules\PageTemplates\Module::normalize_layout( $state['_wp_page_template'][0] );
		}
		if ( ! empty( $state['_thumbnail_id'][0] ) ) {
			$data['_thumbnail_id'] = $state['_thumbnail_id'][0];
		}
		if ( ! self::write( $draft, $data ) ) {
			wp_delete_post( $draft, true );
			throw new RuntimeException( 'Could not save the preview draft.' );
		}
		return $draft;
	}

	private static function matches( $id, $draft, $state ) {
		if ( ! $draft || 'draft' !== get_post_status( $draft ) || 'page' !== get_post_type( $draft ) ||
			! current_user_can( 'edit_post', $draft ) || (int) get_post_field( 'post_author', $draft ) !== get_current_user_id() ||
			get_post_field( 'post_title', $draft, 'raw' ) !== $state['title'] ||
			get_post_field( 'post_content', $draft, 'raw' ) !== '' ||
			self::read( $draft, '_wp_page_template' ) !== ( empty( $state['_wp_page_template'][0] ) ? '' : \PageSathi\Modules\PageTemplates\Module::normalize_layout( $state['_wp_page_template'][0] ) ) ||
			self::read( $draft, '_thumbnail_id' ) !== ( $state['_thumbnail_id'][0] ?? '' ) ||
			self::read( $draft, self::LINK ) !== self::fingerprint( [ $id, $state ] ) ) {
			return false;
		}
		foreach ( self::payload( $id ) as $key => $value ) {
			if ( self::read( $draft, $key ) !== $value ) {
				return false;
			}
		}
		return true;
	}

	const HISTORY = '_pagesathi_design_history';
	private static $original = 0;

	// Reveal the retained Elementor layout for this signed admin request only.
	public static function original_preview() {
		$id = absint( $_GET['ps_original'] ?? 0 );
		if ( ! $id || is_admin() ) {
			return;
		}
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! self::allowed( $id ) || ! self::read( $id, self::BACKUP )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ps_token'] ?? '' ) ), 'ps_original_' . $id ) ) {
			wp_die( 'Preview expired or unavailable.', '', [ 'response' => 403 ] );
		}
		self::$original = $id;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_action( 'template_redirect', static function () use ( $id ) {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			header( 'X-Robots-Tag: noindex' );
			if ( ! is_page( $id ) ) {
				wp_die( 'Preview unavailable.' );
			}
		}, 0 );
	}

	private static function original_state( $id ) {
		$state = self::snapshot( $id );
		$state['_elementor_edit_mode'] = get_post_meta( $id )['_elementor_edit_mode'] ?? [];
		return $state;
	}

	private static function layout( $id ) {
		$data = [];
		foreach ( self::KEYS as $key ) {
			$values = get_post_meta( $id, $key, false );
			if ( count( $values ) > 1 ) {
				throw new RuntimeException( 'Duplicate design fields. Review the page manually.' );
			}
			if ( $values ) {
				$data[ $key ] = $values[0];
			}
		}
		return $data;
	}

	private static function save_design( $id, $state, $data, $edited ) {
		$item = [
			'id' => wp_generate_uuid4(), 'time' => time(), 'user' => get_current_user_id(),
			'edited' => $edited, 'state' => $state, 'payload' => $data,
		];
		$item['digest'] = self::fingerprint( [ $id, $item ] );
		$mid = add_post_meta( $id, self::HISTORY, wp_slash( $item ) );
		$stored = $mid ? get_metadata_by_mid( 'post', $mid ) : false;
		if ( ! $stored || $stored->meta_value !== $item ) {
			throw new RuntimeException( 'Backup verification failed. Restore cancelled.' );
		}
	}

	private static function saved( $id, $version ) {
		foreach ( get_post_meta( $id, self::HISTORY, false ) as $item ) {
			if ( $version === ( $item['id'] ?? '' ) ) {
				$digest = $item['digest'] ?? '';
				unset( $item['digest'] );
				if ( self::fingerprint( [ $id, $item ] ) === $digest && ! array_diff( array_keys( $item['payload'] ), self::KEYS ) ) {
					return $item;
				}
			}
		}
		throw new RuntimeException( 'Backup missing or damaged.' );
	}

	private static function return_design( $id, $version ) {
		$item = self::saved( $id, $version );
		if ( ! defined( 'ELEMENTOR_VERSION' ) || metadata_exists( 'post', $id, self::BACKUP )
			|| self::layout( $id ) || self::snapshot( $id ) !== $item['state'] ) {
			throw new RuntimeException( 'Page changed since restore. Keep Elementor active and review manually.' );
		}
		$backup = [ 'state' => $item['state'], 'payload' => $item['payload'] ];
		if ( ! self::write( $id, [ self::BACKUP => $backup ] ) ) {
			throw new RuntimeException( 'Could not protect the Elementor layout.' );
		}
		if ( ! self::write( $id, $backup['payload'] ) ) {
			self::restore( $id, $backup, true );
			throw new RuntimeException( 'Could not return to PageSathi. Saved design retained.' );
		}
		self::clear_styles( $id );
		update_post_meta( $id, '_pagesathi_migrated_at', time() );
	}

	private static function recovery_url( $id ) {
		return add_query_arg( [ 'page'=>self::SLUG, 'recovery'=>$id ], admin_url( 'admin.php' ) );
	}

	private static function recovery_form( $id, $version, $label ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pagesathi_recover">
			<input type="hidden" name="source" value="<?php echo absint( $id ); ?>">
			<input type="hidden" name="version" value="<?php echo esc_attr( $version ); ?>">
			<?php wp_nonce_field( 'ps_recover_' . $id . '_' . $version . '_' . self::revision( $id ) ); ?>
			<p><label><input type="checkbox" required name="confirmed" value="yes"> I want to change the live design of this page.</label></p>
			<button class="button button-primary"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function recover() {
		$id = absint( $_POST['source'] ?? 0 );
		$version = sanitize_key( wp_unslash( $_POST['version'] ?? '' ) );
		if ( ! self::allowed( $id ) || 'yes' !== ( $_POST['confirmed'] ?? '' ) || ! $version ) {
			self::stop();
		}
		$revision = self::revision( $id );
		check_admin_referer( 'ps_recover_' . $id . '_' . $version . '_' . $revision );
		$op = 'original' === $version ? 'recover' : 'return';
		$result = self::run( $id, $op, 0, true, $revision, $version );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 409, 'back_link'=>true ] );
		}
		wp_safe_redirect( self::recovery_url( $id ) );
		exit;
	}


	private static function recovery_screen( $id ) {
		if ( ! self::allowed( $id ) ) {
			self::stop();
		}
		$backup = self::read( $id, self::BACKUP );
		$history = array_reverse( get_post_meta( $id, self::HISTORY, false ) );
		$state = self::original_state( $id );
		$active = defined( 'ELEMENTOR_VERSION' );
		?>
		<div class="wrap" style="max-width:1100px">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">&larr; Import selected pages</a>
		<h1><?php echo esc_html( get_the_title( $id ) ); ?></h1>
		<p>Live design <strong><?php echo $backup ? 'PageSathi' : 'Elementor'; ?></strong> &middot; <a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">View live page ↗</a></p>
		<?php if ( ! $active ) : ?><p>Activate Elementor to preview or switch designs.</p><?php endif; ?>
		<?php if ( $backup && $active ) :
			$url = add_query_arg( [ 'ps_original'=>$id, 'ps_token'=>wp_create_nonce( 'ps_original_' . $id ) ], get_permalink( $id ) );
			?>
			<div style="padding:20px;background:white;border-radius:12px">
			<h2>Review the Elementor design</h2>
			<p>Your live page stays on PageSathi until you confirm. The URL stays the same.</p>
			<iframe title="Elementor preview" sandbox="allow-scripts allow-same-origin" style="width:100%;height:50vh;border:1px solid #ccd9eb" src="<?php echo esc_url( $url ); ?>"></iframe>
			<?php try {
				$data = self::layout( $id );
				self::check_original( $state, $backup, $data );
				if ( $state !== $backup['state'] || $data !== $backup['payload'] ) {
					echo '<p class="notice notice-warning inline" style="padding:12px">Edits detected. Your PageSathi design will be saved separately. These edits will not appear in Elementor. Shared page title and content stay as they are.</p>';
				}
				echo '<p>We save your PageSathi design first. You can return from Backup history until you edit this page in Elementor.</p>';
				self::recovery_form( $id, 'original', 'Save backup and restore Elementor' );
			} catch ( RuntimeException $e ) {
				echo '<p>' . esc_html( $e->getMessage() ) . '</p>';
			} ?>
			</div>
		<?php endif; ?>
		<h2>Backup history</h2>
		<?php if ( ! $history ) : ?><p>Your first PageSathi backup will appear here after restore.</p><?php endif; ?>
		<?php foreach ( $history as $item ) :
			if ( empty( $item['id'] ) || empty( $item['time'] ) ) {
				continue;
			}
			?>
			<div style="padding:16px;background:white;border-radius:10px;margin-bottom:12px">
			<strong><?php echo esc_html( wp_date( 'M j, Y H:i:s', $item['time'] ) . ' · PageSathi ' . ( empty( $item['edited'] ) ? 'design' : 'with edits' ) . ' · ' . substr( $item['id'], 0, 8 ) ); ?></strong>
			<?php if ( $backup ) : ?>
				<p>Restore Elementor first to save the current version before choosing another.</p>
			<?php elseif ( $active && $state === ( $item['state'] ?? null ) ) :
				self::recovery_form( $id, $item['id'], 'Return to this PageSathi design' );
			elseif ( $active ) : ?>
				<p>This page has changed. Automatic return is blocked to protect newer edits.</p>
			<?php endif; ?>
			</div>
		<?php endforeach; ?>
		</div>
		<?php
	}

	private static function check_original( $now, $backup, $data ) {
		$original = $backup['state'] ?? [];
		foreach ( [ 'modified', 'content', 'title' ] as $field ) {
			unset( $original[ $field ], $now[ $field ] );
		}
		if ( $now !== $original || 'builder' !== ( $data['_pagesathi_edit_mode'] ?? '' )
			|| ! is_string( $data['_pagesathi_data'] ?? null ) || ! is_array( json_decode( $data['_pagesathi_data'], true ) ) ) {
			throw new RuntimeException( 'Design data, template or original Elementor settings changed. Review manually before restoring.' );
		}
	}

	private static function restore( $id, $backup, $partial = false, $accept_edits = false ) {
		if ( empty( $backup['state'] ) || ! is_array( $backup['payload'] ?? null ) || ! defined( 'ELEMENTOR_VERSION' ) ) {
			throw new RuntimeException( 'Check the backup and keep Elementor active.' );
		}
		$now = self::original_state( $id );
		$data = self::layout( $id );
		$edited = $now !== $backup['state'] || $data !== $backup['payload'];
		if ( $partial ) {
			foreach ( $data as $key => $value ) {
				if ( ! array_key_exists( $key, $backup['payload'] ) || $value !== $backup['payload'][ $key ] ) {
					throw new RuntimeException( 'Unexpected changes. Check the saved backup.' );
				}
			}
		} else {
			self::check_original( $now, $backup, $data );
			if ( $edited && ! $accept_edits ) {
				throw new RuntimeException( 'Edits detected. Use Preview and restore to save a separate backup.' );
			}
			self::save_design( $id, $now, $data, $edited );
		}
		if ( self::original_state( $id ) !== $now || self::layout( $id ) !== $data || self::read( $id, self::BACKUP ) !== $backup ) {
			throw new RuntimeException( 'Page changed. Review again.' );
		}
		$removed = [];
		try {
			foreach ( array_reverse( $data, true ) as $key => $value ) {
				if ( ! delete_post_meta( $id, $key, wp_slash( $value ) ) ) {
					throw new RuntimeException( 'Could not clear the design. Check Backup history.' );
				}
				$removed[ $key ] = $value;
			}
			if ( self::layout( $id ) || ! delete_post_meta( $id, self::BACKUP, wp_slash( $backup ) ) ) {
				throw new RuntimeException( 'Restore interrupted. Check Backup history.' );
			}
		} catch ( Throwable $e ) {
			foreach ( $removed as $key => $value ) {
				add_post_meta( $id, $key, wp_slash( $value ), true );
			}
			throw $e;
		}
		self::clear_styles( $id );
	}


	// Both dashboard paths share the same page-level checks and backup.
	private static function process( $id, $op, $draft = 0, $reviewed = false, $expected = '', $version = '' ) {
		if ( ! self::allowed( $id ) || metadata_exists( 'post', $id, self::LINK ) ) {
			throw new RuntimeException( 'Permission denied or page no longer published.' );
		}
		$lock = 'pagesathi_migrating_' . $id;
		if ( ! self::acquire( $lock ) ) {
			throw new RuntimeException( 'A migration is already running for this page.' );
		}
		try {
			clean_post_cache( $id );
			if ( ! self::allowed( $id ) || wp_check_post_lock( $id ) || ( $draft && wp_check_post_lock( $draft ) ) ) {
				throw new RuntimeException( 'Page is locked or unavailable.' );
			}
			if ( $expected && $expected !== self::revision( $id ) ) {
				throw new RuntimeException( 'Page changed since selection. Review again.' );
			}
			if ( 'return' === $op && $reviewed && $expected ) {
				self::return_design( $id, $version );
				return 0;
			}
			if ( 'rollback' === $op || ( 'recover' === $op && $reviewed && $expected ) ) {
				self::restore( $id, self::read( $id, self::BACKUP ), false, 'recover' === $op );
				if ( metadata_exists( 'post', $id, self::BACKUP ) ) {
					throw new RuntimeException( 'Backup could not be cleared.' );
				}
				delete_post_meta( $id, '_pagesathi_migrated_at' );
				return 0;
			}
			if ( metadata_exists( 'post', $id, self::BACKUP ) ) {
				throw new RuntimeException( 'Already migrated. Original backup retained.' );
			}
			$state = self::snapshot( $id );
			[ $count, $issues ] = self::report( $id );
			if ( $issues ) {
				throw new RuntimeException( implode( ', ', $issues ) );
			}
			if ( 'check' === $op ) {
				return $count;
			}
			if ( 'preview' === $op ) {
				$existing = self::preview_id( $id );
				$draft = $existing ?: self::draft( $id, $state );
				update_user_meta( get_current_user_id(), self::preview_key( $id ), $draft );
				return $draft;
			}
			if ( 'apply' !== $op || ! $reviewed || ! self::matches( $id, $draft, $state ) ) {
				throw new RuntimeException( 'Preview missing, edited or stale. Create and review a fresh preview.' );
			}
			$backup = [ 'state' => $state, 'payload' => self::payload( $id ) ];
			if ( self::snapshot( $id ) !== $state || ! self::write( $id, [ self::BACKUP => $backup ] ) ) {
				throw new RuntimeException( 'Source changed or backup failed. No switch performed.' );
			}
			if ( ! self::write( $id, $backup['payload'] ) ) {
				self::restore( $id, $backup, true );
				throw new RuntimeException( 'Could not save the imported layout.' );
			}
			self::clear_styles( $id );
			update_post_meta( $id, '_pagesathi_migrated_at', time() );
			delete_user_meta( get_current_user_id(), self::preview_key( $id ) );
			return 0;
		} finally {
			delete_option( $lock );
		}
	}

	private static function preview_key( $id ) {
		return 'pagesathi_preview_' . get_current_blog_id() . '_' . $id;
	}

	private static function preview_id( $id ) {
		$draft = absint( get_user_meta( get_current_user_id(), self::preview_key( $id ), true ) );
		return $draft && self::matches( $id, $draft, self::snapshot( $id ) ) ? $draft : 0;
	}

	private static function revision( $id ) {
		return self::fingerprint( [ self::original_state( $id ), array_intersect_key( get_post_meta( $id ), array_flip( self::KEYS ) ), self::read( $id, self::BACKUP ), self::read( $id, '_pagesathi_migrated_at' ) ] );
	}

	private static function acquire( $key ) {
		$old = (int) get_option( $key );
		if ( $old && $old < time() - 900 ) {
			delete_option( $key );
		}
		return add_option( $key, time(), '', false );
	}

	private static function record( $id, $op, $message, $failed ) {
		$log = get_post_meta( $id, '_pagesathi_migration_log', true );
		$log = is_array( $log ) ? $log : [];
		array_unshift( $log, [ 'time' => time(), 'op' => $op, 'message' => wp_strip_all_tags( $message ), 'failed' => $failed ] );
		update_post_meta( $id, '_pagesathi_migration_log', wp_slash( array_slice( $log, 0, 20 ) ) );
	}

	private static function run( $id, $op, $draft, $reviewed, $expected = '', $version = '' ) {
		$messages = [ 'preview' => 'Preview ready', 'apply' => 'Migrated', 'return'=>'Returned to PageSathi', 'recover'=>'Saved design and restored Elementor', 'rollback' => 'Restored to Elementor', 'check' => 'Compatible' ];
		try {
			$value = self::process( $id, $op, $draft, $reviewed, $expected, $version );
			if ( 'check' === $op ) {
				$messages['check'] .= ' · ' . $value . ' widgets';
			}
			self::record( $id, $op, $messages[ $op ], false );
			return $value;
		} catch ( Throwable $error ) {
			$message = $error instanceof RuntimeException ? $error->getMessage() : 'Processing failed. Check the WordPress log.';
			if ( self::allowed( $id ) ) {
				self::record( $id, $op, $message, true );
			}
			return new WP_Error( 'migration_failed', $message );
		}
	}

	// The Pro site workflow uses the same locks, snapshots and backup checks as single pages.
	public static function site_step( $id, $step, $draft = 0, $expected = '' ) {
		if ( ! self::allowed( $id ) ) {
			throw new RuntimeException( 'Page unavailable.' );
		}
		if ( 'revision' === $step ) {
			return self::revision( $id );
		}
		if ( 'verify' === $step ) {
			return $draft && self::preview_id( $id ) === $draft && self::revision( $id ) === $expected;
		}
		if ( ! in_array( $step, [ 'preview','apply','rollback' ], true ) || ! $expected ) {
			throw new RuntimeException( 'Missing page review.' );
		}
		$result = self::run( $id, $step, $draft, true, $expected );
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( $result->get_error_message() );
		}
		return $result;
	}

	public static function handle() {
		$id = absint( $_POST['source'] ?? 0 );
		$draft = absint( $_POST['draft'] ?? 0 );
		$op = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
		check_admin_referer( "pagesathi_switch_{$op}_{$id}_{$draft}" );
		if ( ! in_array( $op, [ 'preview', 'apply', 'rollback' ], true ) ) {
			self::stop();
		}
		$result = self::run( $id, $op, $draft, ! empty( $_POST['reviewed'] ) );
		if ( is_wp_error( $result ) ) {
			self::stop();
		}
		$draft = $result;

		wp_safe_redirect( add_query_arg( [ 'page' => 'pagesathi-home', 'source' => $id, 'draft' => $draft ], admin_url( 'admin.php' ) ) );
		exit;
	}

	const JOB = 'pagesathi_bulk_job_';
	const TICK = 'pagesathi_bulk_tick';
	const SLUG = 'pagesathi-migrations';

	public static function menu() {
		add_submenu_page( 'pagesathi-home', 'Import selected pages', 'Import selected pages', 'manage_options', self::SLUG, [ self::class, 'manager' ] );
	}

	private static function permitted() {
		return current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' ) && current_user_can( 'unfiltered_html' );
	}

	private static function ticket( $id, $draft ) {
		return 'ps_batch_' . $id . '_' . $draft . '_' . self::revision( $id );
	}

	public static function start() {
		check_admin_referer( 'pagesathi_batch' );
		$op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		$ids = array_unique( array_map( 'absint', (array) ( $_POST['ids'] ?? [] ) ) );
		$confirmed = 'yes' === ( $_POST['confirmed'] ?? '' );
		if ( ! self::permitted() || ! $ids || count( $ids ) > 50 || ! in_array( $op, [ 'check','preview','apply','rollback' ], true )
			|| ( in_array( $op, [ 'apply','rollback' ], true ) && ! $confirmed ) ) {
			self::stop();
		}
		$items = [];
		foreach ( $ids as $id ) {
			$draft = absint( $_POST['preview'][ $id ] ?? 0 );
			if ( ! $id || ! self::allowed( $id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ticket'][ $id ] ?? '' ) ), self::ticket( $id, $draft ) )
				|| ( 'rollback' === $op ) !== metadata_exists( 'post', $id, self::BACKUP )
				|| ( 'apply' === $op && ( ! $draft || self::preview_id( $id ) !== $draft ) ) ) {
				self::stop();
			}
			$items[] = [ $id, $draft, self::revision( $id ) ];
		}
		$uid = get_current_user_id();
		$key = self::JOB . $uid;
		$token = wp_generate_uuid4();
		$job = [ 'token' => $token, 'items' => $items, 'op' => $op, 'confirmed' => $confirmed, 'done' => 0, 'errors' => [], 'created' => time() ];
		if ( ! self::acquire( $key . '_lock' ) ) {
			self::stop();
		}
		$previous = get_option( $key );
		$busy = $previous && $previous['done'] < count( $previous['items'] ) && $previous['created'] > time() - DAY_IN_SECONDS;
		$ok = ! $busy && update_option( $key, $job, false );
		delete_option( $key . '_lock' );
		if ( ! $ok ) {
			self::stop();
		}
		wp_schedule_single_event( time() + 10, self::TICK, [ $uid, $token ] );
		wp_safe_redirect( add_query_arg( [ 'page'=>self::SLUG, 'paged'=>max( 1, absint( $_POST['paged'] ?? 1 ) ), 'batch'=>1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	// One page per request. Cron continues if the administrator closes the tab.
	public static function tick( $uid, $token ) {
		$uid = absint( $uid );
		$key = self::JOB . $uid;
		$job = get_option( $key );
		if ( ! $job || $token !== $job['token'] || ! self::acquire( $key . '_lock' ) ) {
			return;
		}
		$previous = get_current_user_id();
		try {
			$job = get_option( $key );
			if ( ! $job || $token !== $job['token'] || ! isset( $job['items'][ $job['done'] ] ) ) {
				return;
			}
			wp_set_current_user( $uid );
			if ( get_current_user_id() !== $uid || ! self::permitted() || $job['created'] <= time() - DAY_IN_SECONDS ) {
				$job['errors'][] = 'Stopped. Permissions changed or batch expired.';
				$job['done'] = count( $job['items'] );
			} else {
				require_once ABSPATH . 'wp-admin/includes/post.php';
				[ $id, $draft, $revision ] = $job['items'][ $job['done'] ];
				$result = self::run( $id, $job['op'], $draft, $job['confirmed'], $revision );
				if ( is_wp_error( $result ) ) {
					$job['errors'][] = '#' . $id . ' — ' . $result->get_error_message();
				}
				++$job['done'];
			}
			update_option( $key, $job, false );
			$args = [ $uid, $token ];
			if ( $job['done'] === count( $job['items'] ) ) {
				wp_clear_scheduled_hook( self::TICK, $args );
			} elseif ( ! wp_next_scheduled( self::TICK, $args ) ) {
				wp_schedule_single_event( time() + 10, self::TICK, $args );
			}
		} finally {
			wp_set_current_user( $previous );
			delete_option( $key . '_lock' );
		}
	}

	public static function poll() {
		check_ajax_referer( 'pagesathi_progress' );
		if ( ! self::permitted() ) {
			wp_send_json_error( null, 403 );
		}
		$uid = get_current_user_id();
		$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
		self::tick( $uid, $token );
		$job = get_option( self::JOB . $uid );
		if ( ! $job || $token !== $job['token'] ) {
			wp_send_json_error( null, 409 );
		}
		wp_send_json_success( [ 'done' => $job['done'], 'total' => count( $job['items'] ), 'failed' => count( $job['errors'] ) ] );
	}


	public static function manager() {
		if ( ! self::permitted() ) {
			wp_die( esc_html__( 'Migration requires permission to publish pages and edit unfiltered HTML.', 'pagesathi' ) );
		}
		if ( ! empty( $_GET['recovery'] ) ) {
			self::recovery_screen( absint( $_GET['recovery'] ) );
			return;
		}
		$job = get_option( self::JOB . get_current_user_id() );
		$busy = $job && $job['done'] < count( $job['items'] );
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$query = new WP_Query( [
			'post_type'=>'page', 'post_status'=>'publish', 'posts_per_page'=>50, 'paged'=>$number,
			'orderby'=>[ 'title'=>'ASC', 'ID'=>'ASC' ],
			'meta_query'=>[ 'relation'=>'OR', [ 'key'=>'_elementor_data', 'compare'=>'EXISTS' ], [ 'key'=>self::BACKUP, 'compare'=>'EXISTS' ] ],
		] );
		?>
		<div class="wrap" id="ps-mm">
		<h1>Import selected pages</h1>
		<style>
		#ps-mm{max-width:1280px;color:#162944}#ps-mm .mm-box{background:white;border:1px solid #dbe1eb;border-radius:14px;padding:18px;margin:16px 0}
		#ps-mm .mm-top{background:#132747;color:white;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
		#ps-mm .mm-top h2{color:white;font-size:22px;margin:0 0 10px}#ps-mm .mm-top p{margin:0;color:#e0ebff}
		#ps-mm .mm-top a{color:#fff}#ps-mm .mm-tools{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin:12px 0}
		#ps-mm .button,#ps-mm select,#ps-mm input[type=search]{border-radius:7px;min-height:36px;line-height:34px}
		#ps-mm .button-primary{background:#184e90;border-color:#184e90;color:white}
		#ps-mm table{width:100%;border-collapse:collapse;text-align:left;font-size:14px;min-width:700px}
		#ps-mm td,#ps-mm th{padding:15px 8px;border-bottom:1px solid #e3e7ef;vertical-align:top;line-height:1.6}
		#ps-mm th{background:#f4f7fb}#ps-mm small{display:block;color:#475e73;max-width:380px;overflow-wrap:anywhere}
		#ps-mm .mm-badge{display:inline-block;padding:3px 9px;color:#194875;background:#e6f1ff;border-radius:15px;font-size:12px;font-weight:600}
		#ps-mm .migrated{background:#def7eb;color:#07573c}#ps-mm .failed{background:#ffeae6;color:#942711}
		#ps-mm a{color:#15589b}#ps-mm summary{cursor:pointer}#ps-mm progress{width:100%;accent-color:#127650}
		#ps-mm [hidden]{display:none!important}#ps-mm .mm-links a{display:inline-block;margin-right:10px}
		#ps-mm .mm-steps{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px}
		#ps-mm .mm-steps button{flex:1 1 165px;display:flex;align-items:center;gap:10px;font:600 15px system-ui;text-align:left;color:#364863;background:#f3f6fa;border:1px solid transparent;padding:14px;border-radius:12px;cursor:pointer}
		#ps-mm .mm-steps b{background:#dbe4ef;color:#162944;border-radius:50%;width:29px;text-align:center;line-height:29px}
		#ps-mm .mm-steps button[aria-current=step]{background:#142946;color:white}
		#ps-mm .mm-steps [aria-current=step] b{background:#ff994f}
		#ps-mm .mm-steps button:disabled{cursor:default;color:#5b6c80}
		#ps-mm #mm-tabs button[aria-pressed=true]{background:#e4efff;border-color:#1b518a;color:#163b66;font-weight:600}
		#ps-mm #mm-heading{margin:24px 0 6px;font-size:21px;line-height:1.3}
		#ps-mm #mm-hint{font-size:15px;margin:6px 0 18px;line-height:1.6}
		#ps-mm .mm-footer{padding:16px;background:#f1f6fc;border-radius:10px;margin:16px 0}
		#ps-mm .mm-footer .mm-tools{margin:6px 0}
		#ps-mm .mm-footer .button-primary{padding:3px 20px;font-weight:600}
		#ps-mm .mm-footer .button-primary:disabled{color:#52627a!important;background:#dce4ef!important}
		#ps-mm dialog{width:min(92vw,1450px);max-height:90vh;border:0;border-radius:15px;padding:20px;color:#132747}
		#ps-mm dialog::backdrop{background:#0d1a33ba}
		#ps-mm .mm-pair{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,370px),1fr));gap:15px}
		#ps-mm iframe{width:100%;height:54vh;display:block;margin-top:8px;border:1px solid #ccd9eb}
		#ps-mm #mm-close,#ps-mm #mm-undo{margin-left:auto}
		#ps-mm .mm-top a{color:white}
		#ps-mm .mm-links button{margin-right:12px}
		#ps-mm #mm-search{width:min(100%,300px)}
		@media(max-width:782px){#ps-mm table{min-width:0}#ps-mm tbody td{display:block;padding:5px;border:0}#ps-mm tbody tr{display:block;padding:12px;border:1px solid #dce3ea;border-radius:10px;margin:8px 0}#ps-mm thead th:not(:first-child){display:none}#ps-mm th:first-child:after{content:" Select all eligible pages"}}

		</style>
		<div class="mm-box mm-top"><div><h2>Elementor to PageSathi</h2>
		<p>Your live pages stay unchanged until you confirm in step 3. Keep Elementor active while you compare designs.</p></div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=pagesathi-home' ) ); ?>">Dashboard &rarr;</a></div>
		<?php if ( $job ) : ?>
		<div class="mm-box" role="status">
			<strong id="mm-progress"><?php echo esc_html( ucfirst( $job['op'] ) . ' · ' . $job['done'] . ' / ' . count( $job['items'] ) . ' processed · ' . count( $job['errors'] ) . ' errors' ); ?></strong>
			<progress max="<?php echo count( $job['items'] ); ?>" value="<?php echo absint( $job['done'] ); ?>"></progress>
			<?php foreach ( $job['errors'] as $error ) : ?><div><?php echo esc_html( $error ); ?></div><?php endforeach; ?>
		</div>
		<?php endif; ?>
		<form class="mm-box" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="mm-form">
		<input type="hidden" name="action" value="pagesathi_batch">
		<?php wp_nonce_field( 'pagesathi_batch' ); ?>
		<input type="hidden" name="paged" value="<?php echo absint( $number ); ?>">
		<input type="hidden" name="operation" id="mm-op" value="preview">
		<nav class="mm-steps" aria-label="Migration steps">
			<button type="button" id="mm-start"><b>1</b> Choose pages</button>
			<button type="button" id="mm-compare"><b>2</b> Review previews</button>
			<button type="button" id="mm-finish" disabled><b>3</b> Confirm switch</button>
		</nav>
		<div class="mm-tools" id="mm-tabs">
			<button type="button" class="button" data-mode="choose">Elementor pages</button>
			<button type="button" class="button" data-mode="review">Previews</button>
			<button type="button" class="button" data-mode="done">Migrated</button>
			<button type="button" class="button" data-mode="issues">Needs attention</button>
		</div>
		<h2 id="mm-heading" tabindex="-1"></h2>
		<p id="mm-hint"></p>
		<div class="mm-tools" id="mm-searchbox">
			<input type="search" id="mm-search" placeholder="Search by page name or ID" aria-label="Search pages">
			<strong id="mm-count" aria-live="polite"></strong>
			<button type="button" id="mm-undo" class="button-link" hidden>Restore multiple pages</button>
		</div>
		<noscript>Enable JavaScript to use guided migration.</noscript>

		<div style="overflow:auto;margin-top:16px">
		<table><thead><tr><th><input type="checkbox" id="mm-all" aria-label="Select all eligible pages on this list"></th><th>Published page</th><th>Migration status</th><th>Actions</th></tr></thead><tbody>
		<?php
		foreach ( $query->posts as $item ) :
			$id = $item->ID;
			if ( ! self::allowed( $id ) || metadata_exists( 'post', $id, self::LINK ) ) { continue; }
			$migrated = metadata_exists( 'post', $id, self::BACKUP );
			$log = get_post_meta( $id, '_pagesathi_migration_log', true );
			$log = is_array( $log ) ? $log : [];
			$latest = $log[0] ?? [];
			$issues = $migrated ? [] : self::report( $id )[1];
			$draft = $migrated || $issues ? 0 : self::preview_id( $id );
			$stamp = get_post_meta( $id, '_pagesathi_migrated_at', true );
			$state = $migrated ? 'migrated' : ( $issues ? 'failed' : ( $draft ? 'preview' : 'ready' ) );
			$title = get_the_title( $id ) ?: 'Untitled page';
			$labels = [ 'migrated'=>'Already migrated', 'preview'=>'Preview ready', 'failed'=>'Compatibility issue', 'ready'=>'Ready' ];
			?>
			<tr data-state="<?php echo esc_attr( $state ); ?>" data-error="<?php echo empty( $latest['failed'] ) ? '0' : '1'; ?>">
			<td><input type="checkbox" name="ids[]" value="<?php echo absint( $id ); ?>" aria-label="<?php echo esc_attr( $title ); ?>" disabled>
			<input type="hidden" name="preview[<?php echo absint( $id ); ?>]" value="<?php echo absint( $draft ); ?>">
			<input type="hidden" name="ticket[<?php echo absint( $id ); ?>]" value="<?php echo esc_attr( wp_create_nonce( self::ticket( $id, $draft ) ) ); ?>"></td>
			<td><strong><?php echo esc_html( $title ); ?></strong><small>#<?php echo absint( $id ); ?> · <?php echo $migrated ? 'PageSathi' : 'Elementor'; ?></small></td>
			<td><span class="mm-badge <?php echo esc_attr( $state ); ?>"><?php echo esc_html( $labels[ $state ] ); ?></span>
			<?php if ( $stamp ) : ?><small><?php echo esc_html( wp_date( 'M j, Y H:i', $stamp ) ); ?></small><?php endif; ?>
			<?php if ( $issues ) : ?><small><?php echo esc_html( implode( ', ', $issues ) ); ?></small><?php endif; ?>
			<?php if ( ! empty( $latest['failed'] ) ) : ?><small>Last attempt failed · <?php echo esc_html( $latest['message'] ); ?></small><?php endif; ?>
			</td>
			<td class="mm-links"><a class="mm-original" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $id ) ); ?>">View page</a>
			<?php if ( $migrated ) : ?>
				<a href="<?php echo esc_url( admin_url( "post.php?post=$id&action=pagesathi" ) ); ?>">Edit with PageSathi</a>
				<a class="button" href="<?php echo esc_url( self::recovery_url( $id ) ); ?>">Preview and restore</a>
				<button type="button" class="button-link mm-restore">Quick restore</button>
			<?php elseif ( $draft ) : ?>
				<a class="mm-preview" href="<?php echo esc_url( get_preview_post_link( $draft ) ); ?>" target="_blank" rel="noopener">Preview draft</a>
				<button type="button" class="button mm-open">Compare designs</button>
			<?php endif; ?>
			<?php if ( metadata_exists( 'post', $id, self::HISTORY ) ) : ?>
				<a href="<?php echo esc_url( self::recovery_url( $id ) ); ?>"><?php echo $migrated ? 'Backup history' : 'Backup history · Return to PageSathi'; ?></a>
			<?php endif; ?>
			<?php if ( ! empty( $latest ) ) : ?>
			<details><summary>Migration history</summary>
			<?php foreach ( $log as $entry ) : ?><small><?php echo esc_html( wp_date( 'Y-m-d H:i', $entry['time'] ) . ' · ' . $entry['op'] . ' · ' . $entry['message'] ); ?></small><?php endforeach; ?>
			</details>
			<?php endif; ?></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p id="mm-empty" hidden></p>
		<div class="mm-footer" id="mm-footer">
			<label id="mm-review" hidden><input type="checkbox" name="confirmed" value="yes"><strong></strong></label>
			<div class="mm-tools">
				<button type="button" class="button" id="mm-back">Back</button>
				<span id="mm-total" aria-live="polite"></span>
				<button type="button" class="button button-primary" id="mm-go" disabled> Create previews </button>
				<button type="button" class="button-link" id="mm-check">Check compatibility only</button>
			</div>
		</div>
		<dialog id="mm-dialog" aria-labelledby="mm-title">
			<div class="mm-tools"><strong id="mm-title"></strong><button type="button" id="mm-close" class="button">Close</button></div>
			<p>Compare both designs. Check spacing, fonts, images and buttons. Use the links to open each page at full size.</p>
			<div class="mm-pair">
			<div><a target="_blank" rel="noopener">Original · Elementor ↗</a><iframe title="Original Elementor page"></iframe></div>
			<div><a target="_blank" rel="noopener">Preview · PageSathi ↗</a><iframe title="PageSathi preview"></iframe></div>
			</div>
			<div class="mm-tools"><button type="button" id="mm-approve" class="button button-primary">Looks good — select this page</button><button type="button" id="mm-skip" class="button">Skip this page</button></div>
		</dialog>

		<p><?php echo wp_kses_post( paginate_links( [ 'total'=>$query->max_num_pages, 'current'=>$number, 'base'=>admin_url( 'admin.php?page=pagesathi-migrations&paged=%#%' ), 'format'=>'' ] ) ); ?></p>
		<p>Select up to 50 pages at a time. Keep this tab open if scheduled WordPress tasks are disabled. History shows the latest 20 operations per page. Theme Builder rules, form entries and site kits are not copied.</p>
		</form>

		<script>
		(()=>{
			const root=document.getElementById('ps-mm'), el=id=>root.querySelector('#mm-'+id);
			const rows=[...root.querySelectorAll('tbody tr')], op=el('op'), all=el('all'), review=el('review'), confirmBox=review.querySelector('input');
			const box=r=>r.querySelector('input[type=checkbox]');
			const busy=<?php echo wp_json_encode( (bool) $busy ); ?>;
			const form=el('form'), go=el('go'), dialog=el('dialog'), search=el('search');
			const chosen=new Set(), approved=new Set(), tabs=[...el('tabs').querySelectorAll('button')];
			const modes={
				choose:['Which pages do you want to move?','Select up to 50 published Elementor pages. We check compatibility automatically. Creating previews does not change your live site.','Create previews'],
				review:['Compare the two designs','Open Compare designs for each page. Select only the previews you like. Nothing changes on your site yet.','Continue to confirmation'],
				finish:['Ready to switch these pages?','Only the pages below will switch to PageSathi. Their URLs stay the same. Each page keeps its Elementor design. Use Preview and restore to switch back.','Switch to PageSathi'],
				done:['These pages already use PageSathi','You’re done. Choose Edit with PageSathi to make changes. No need to import these pages again.',''],
				issues:['These pages need attention','Check the reason shown for each page. Fix unsupported widgets in Elementor, then check again. A failed restore leaves your changes intact.','Check again'],
				undo:['Restore the original Elementor design','This switches the selected pages back to Elementor. Keep Elementor active. Each design is backed up first. Edited pages are skipped. Use Preview and restore for edited pages.','Restore selected pages']
			};
			let mode, current;
			const state=(r,m)=>m==='issues'?r.dataset.state==='failed'||r.dataset.error==='1':
				m==='choose'?r.dataset.state==='ready':
				m==='review'?r.dataset.state==='preview':
				m==='finish'?approved.has(r):r.dataset.state==='migrated';
			const visible=()=>rows.filter(r=>!r.hidden);
			const selected=()=>rows.filter(r=>!box(r).disabled&&box(r).checked);
			function counts(){
				const eligible=visible().filter(r=>!box(r).disabled), n=selected().length;
				all.disabled=!eligible.length;
				all.checked=n>0&&n===eligible.length;
				all.indeterminate=n>0&&n<eligible.length;
				el('total').textContent=n+' selected';
				go.disabled=busy||!n||(!review.hidden&&!confirmBox.checked);
				el('check').disabled=busy||!n;
				el('finish').disabled=busy||mode!=='review'||!n;
			}
			function render(){
				const term=search.value.trim().toLowerCase(), final=mode==='finish', undo=mode==='undo';
				const [title,tip,label]=modes[mode];
				el('heading').textContent=title;
				el('hint').textContent=tip;
				go.textContent=label;
				el('footer').hidden=busy||mode==='done';
				el('check').hidden=mode!=='choose';
				el('searchbox').hidden=final;
				el('undo').hidden=busy||mode!=='done'||!rows.some(r=>state(r,'done'));
				el('tabs').hidden=final||undo;
				el('back').hidden=['choose','issues'].includes(mode);
				el('back').textContent=undo?'Cancel restore':final?'Back to previews':'Choose more pages';
				review.hidden=!final&&!undo;
				confirmBox.required=!review.hidden;
				confirmBox.checked=false;
				review.querySelector('strong').textContent=undo?'I want to restore the selected pages to Elementor.':'I reviewed each selected preview and want to switch these live pages.';
				op.value=undo?'rollback':final?'apply':mode==='issues'?'check':'preview';
				for(const tab of tabs){
					const m=tab.dataset.mode;
					tab.dataset.title=tab.dataset.title||tab.textContent;
					tab.textContent=tab.dataset.title+' ('+rows.filter(r=>state(r,m)).length+')';
					tab.setAttribute('aria-pressed',m===mode);
				}
				['start','compare','finish'].forEach((name,i)=>el(name).setAttribute('aria-current',mode===['choose','review','finish'][i]?'step':'false'));
				all.hidden=['done','finish','review'].includes(mode);
				for(const r of rows){
					const b=box(r), migrated=state(r,'done');
					r.hidden=!state(r,mode)||(!final&&!r.cells[1].textContent.toLowerCase().includes(term));
					b.disabled=busy||r.hidden||mode==='done'||(migrated&&!undo)||(mode==='review'&&!approved.has(r));
					b.hidden=mode==='done'||final||mode==='review'||(migrated&&!undo);
					b.checked=!b.disabled&&chosen.has(r);
					const compare=r.querySelector('.mm-open'), restore=r.querySelector('.mm-restore');
					if(compare){
						compare.hidden=mode!=='review';
						compare.textContent=approved.has(r)?'✓ Reviewed · Compare again':'Compare designs';
						compare.disabled=busy;
					}
					if(restore)restore.hidden=busy||mode!=='done';
				}
				const n=visible().length;
				el('count').textContent=n+' '+(n===1?'page':'pages');
				el('empty').hidden=!!n;
				el('empty').textContent=term?'No matching pages. Clear the search to see all pages.':
					!rows.length?'No published Elementor pages found. Publish a page in Elementor first.':
					mode==='review'?'No previews yet. Choose pages first, then select Create previews.':
					mode==='choose'?'No new Elementor pages on this list. Check Previews, Migrated or Needs attention.':
					mode==='issues'?'No issues on this list.':'No migrated pages on this list.';
				counts();
			}
			function show(next){
				mode=next;search.value='';chosen.clear();
				if(next==='review'||next==='finish')approved.forEach(r=>chosen.add(r));
				render();
			}
			tabs.forEach(t=>t.onclick=()=>show(t.dataset.mode));
			el('start').onclick=()=>show('choose');
			el('compare').onclick=()=>show('review');
			el('finish').onclick=()=>{if(mode!=='review'||busy||!selected().length)return;
				approved.clear();selected().forEach(r=>approved.add(r));
				show('finish');el('heading').focus();};
			el('undo').onclick=()=>show('undo');
			el('back').onclick=()=>show(mode==='undo'?'done':mode==='finish'?'review':'choose');
			search.oninput=()=>{if(mode!=='review')chosen.clear();render()};
			all.onchange=()=>{
				visible().forEach(r=>{if(!box(r).disabled){if(all.checked)chosen.add(r);else chosen.delete(r)}});
				render();
			};
			confirmBox.onchange=counts;

			rows.forEach(r=>{
				const b=box(r), restore=r.querySelector('.mm-restore'), open=r.querySelector('.mm-open');
				b.onchange=()=>{
					if(b.checked)chosen.add(r);else chosen.delete(r);
					confirmBox.checked=false;counts();
				};
				if(restore)restore.onclick=()=>{show('undo');chosen.add(r);render();confirmBox.focus()};
				if(open)open.onclick=()=>{
					current=r;
					el('title').textContent=r.cells[1].querySelector('strong').textContent;
					const urls=[r.querySelector('.mm-original').href,r.querySelector('.mm-preview').href];
					dialog.querySelectorAll('a').forEach((a,i)=>a.href=urls[i]);
					dialog.querySelectorAll('iframe').forEach((frame,i)=>frame.src=urls[i]);
					dialog.showModal();
				};
			});
			el('close').onclick=()=>dialog.close();
			dialog.onclose=()=>dialog.querySelectorAll('iframe').forEach(frame=>frame.removeAttribute('src'));
			el('approve').onclick=()=>{approved.add(current);chosen.add(current);dialog.close();render()};
			el('skip').onclick=()=>{approved.delete(current);chosen.delete(current);dialog.close();render()};
			let sending=false;
			function send(action){
				if(busy||go.disabled)return;
				op.value=action;sending=true;form.requestSubmit();sending=false;
			}
			form.onsubmit=e=>{
				if(!sending||go.disabled){e.preventDefault();return}
				go.disabled=true;el('check').disabled=true;
			};
			go.onclick=()=>{if(mode==='review')el('finish').click();else send(op.value)};
			el('check').onclick=()=>{if(mode==='choose')send('check')};
			const last=<?php echo wp_json_encode( isset( $_GET['batch'] ) ? ( $job['op'] ?? '' ) : '' ); ?>;
			const has=m=>rows.some(r=>state(r,m));
			show(last==='preview'&&has('review')?'review':last==='apply'&&has('done')?'done':
				!rows.length||has('choose')?'choose':has('review')?'review':has('issues')?'issues':'done');
			<?php if ( $busy ) : ?>
			const poll=async()=>{
				try{
					const res=await fetch(ajaxurl,{method:'POST',body:new URLSearchParams({action:'pagesathi_progress',token:<?php echo wp_json_encode( $job['token'] ); ?>,_ajax_nonce:<?php echo wp_json_encode( wp_create_nonce( 'pagesathi_progress' ) ); ?>})});
					const reply=await res.json();
					if(!reply.success)throw new Error();
					const {done,total,failed}=reply.data;
					root.querySelector('progress').value=done;
					el('progress').textContent=done+' / '+total+' processed · '+failed+' errors';
					if(done>=total){location.reload();return}
					setTimeout(poll,800);
				}catch(e){el('progress').textContent='Progress unavailable. Reload to resume checking this batch.'}
			};
			poll();
			<?php endif; ?>
		})();
		</script>
		</div>
		<?php
	}

	private static function button( $op, $id, $draft, $label ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pagesathi_switch">
			<input type="hidden" name="source" value="<?php echo absint( $id ); ?>">
			<input type="hidden" name="draft" value="<?php echo absint( $draft ); ?>">
			<input type="hidden" name="step" value="<?php echo esc_attr( $op ); ?>">
			<?php wp_nonce_field( "pagesathi_switch_{$op}_{$id}_{$draft}" ); ?>
			<?php if ( 'apply' === $op ) : ?>
				<p><label><input type="checkbox" required name="reviewed" value="1"><?php esc_html_e( 'I compared the previews and want to switch this published page. Keep the original URL and save a backup.', 'pagesathi' ); ?></label></p>
			<?php endif; ?>
			<button class="button button-primary"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection.
		$id = absint( $_GET['source'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview.
		$draft = absint( $_GET['draft'] ?? 0 );
		$pages = get_posts( [
			'post_type' => 'page',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
			'meta_query' => [
				'relation' => 'OR',
				[ 'key' => '_elementor_data', 'compare' => 'EXISTS' ],
				[ 'key' => self::BACKUP, 'compare' => 'EXISTS' ],
			],
		] );
		?>
		<section style="padding:22px;background:white;border:1px solid #ddd;border-radius:14px;margin-top:20px">
			<h2><?php esc_html_e( 'Import from Elementor', 'pagesathi' ); ?></h2>
			<p><?php esc_html_e( 'Keep your existing design by leaving pages with their current builder. A check or draft preview does not change your published page.', 'pagesathi' ); ?></p>
			<?php if ( ! $pages ) : ?>
				<p><?php esc_html_e( 'No published Elementor pages detected.', 'pagesathi' ); ?></p>
			<?php else : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="pagesathi-home">
					<select name="source" aria-label="<?php esc_attr_e( 'Published page', 'pagesathi' ); ?>">
						<?php foreach ( $pages as $item ) : ?>
							<?php if ( self::allowed( $item->ID ) ) : ?>
								<option value="<?php echo absint( $item->ID ); ?>" <?php selected( $item->ID, $id ); ?>><?php echo esc_html( $item->post_title . ' (#' . $item->ID . ')' ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
					<button class="button"><?php esc_html_e( 'Check compatibility', 'pagesathi' ); ?></button>
					<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Keep existing design', 'pagesathi' ); ?></a>
				</form>
			<?php endif; ?>
			<?php if ( $id && self::allowed( $id ) ) : ?>
				<h3><?php echo esc_html( get_the_title( $id ) ); ?></h3>
				<?php if ( metadata_exists( 'post', $id, self::BACKUP ) ) : ?>
					<p><?php esc_html_e( 'PageSathi backup saved. Review your design before restoring. Elementor must remain active. Later changes are protected from automatic overwrite.', 'pagesathi' ); ?></p>
					<a class="button" href="<?php echo esc_url( self::recovery_url( $id ) ); ?>">Preview and restore Elementor</a>
				<?php else : ?>
					<?php list( $count, $issues ) = self::report( $id ); ?>
					<p><?php esc_html_e( 'Widgets checked', 'pagesathi' ); ?> &middot; <?php echo absint( $count ); ?></p>
					<?php if ( $issues ) : ?>
						<p role="alert"><?php esc_html_e( 'Switch blocked', 'pagesathi' ); ?> &mdash; <?php echo esc_html( implode( ', ', $issues ) ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Widget types are available. Check global colors, fonts, custom CSS, forms, headers and footers manually. Preview forms cannot submit. New entries go to PageSathi after switching. Existing entries, site kits and Theme Builder rules are not imported.', 'pagesathi' ); ?></p>
						<a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open original page', 'pagesathi' ); ?></a>
						<?php if ( self::matches( $id, $draft, self::snapshot( $id ) ) ) : ?>
							<p><?php esc_html_e( 'Compare this draft with the original. Do not publish the draft separately.', 'pagesathi' ); ?></p>
							<?php foreach ( [ 1440 => __( 'Desktop', 'pagesathi' ), 768 => __( 'Tablet', 'pagesathi' ), 390 => __( 'Mobile', 'pagesathi' ) ] as $width => $label ) : ?>
								<details style="margin:12px 0"><summary style="cursor:pointer;font-weight:600"><?php echo esc_html( $label . ' · ' . $width . 'px' ); ?></summary>
									<div style="overflow:auto"><iframe loading="lazy" title="<?php echo esc_attr( $label ); ?>" style="border:1px solid #ddd;max-width:none;width:<?php echo absint( $width ); ?>px;height:620px" src="<?php echo esc_url( get_preview_post_link( $draft ) ); ?>"></iframe></div>
								</details>
							<?php endforeach; ?>
							<?php self::button( 'apply', $id, $draft, __( 'Switch this page to PageSathi', 'pagesathi' ) ); ?>
						<?php else : ?>
							<?php self::button( 'preview', $id, 0, __( 'Create preview draft', 'pagesathi' ) ); ?>
						<?php endif; ?>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}
}
foreach ( [ 'wp_ajax_', 'wp_ajax_nopriv_' ] as $pagesathi_prefix ) {
	foreach ( [ 'pagesathi_pro_forms_send_form', 'elementor_pro_forms_send_form' ] as $pagesathi_form_action ) {
		add_action( $pagesathi_prefix . $pagesathi_form_action, [ 'PageSathi_Migration', 'guard_form' ], 0 );
	}
}
unset( $pagesathi_prefix, $pagesathi_form_action );
add_action( 'wp_enqueue_scripts', [ 'PageSathi_Migration', 'queue_base_style' ], 8 );
add_action( 'wp_enqueue_scripts', [ 'PageSathi_Migration', 'styles' ], 100 );
add_filter( 'get_post_metadata', [ 'PageSathi_Migration', 'owner' ], 10, 3 );
add_action( 'init', [ 'PageSathi_Migration', 'original_preview' ], 1 );
add_action( 'admin_post_pagesathi_recover', [ 'PageSathi_Migration', 'recover' ] );
add_action( 'admin_post_pagesathi_switch', [ 'PageSathi_Migration', 'handle' ] );

if ( is_admin() ) {
	require_once __DIR__ . '/migration-center.php';
}
add_action( 'admin_menu', [ 'PageSathi_Migration', 'menu' ], 999 );
add_action( 'admin_post_pagesathi_batch', [ 'PageSathi_Migration', 'start' ] );
add_action( 'wp_ajax_pagesathi_progress', [ 'PageSathi_Migration', 'poll' ] );
add_action( PageSathi_Migration::TICK, [ 'PageSathi_Migration', 'tick' ], 10, 2 );
