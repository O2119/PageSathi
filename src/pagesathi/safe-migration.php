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
		if ( is_singular( 'page' ) && ( metadata_exists( 'post', $id, self::LINK ) || metadata_exists( 'post', $id, self::BACKUP ) ) ) {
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
		if ( ! is_singular( 'page' ) ) {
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

	private static function restore( $id, $backup, $partial = false ) {
		if ( ! is_array( $backup ) || empty( $backup['state'] ) || ! defined( 'ELEMENTOR_VERSION' ) ) {
			throw new RuntimeException( 'Restore stopped. Check for later edits and keep Elementor active.' );
		}
		$now = self::snapshot( $id );
		$now['_elementor_edit_mode'] = get_post_meta( $id )['_elementor_edit_mode'] ?? [];
		if ( $now !== $backup['state'] || ! isset( $backup['payload'] ) || ! is_array( $backup['payload'] ) || array_diff( self::KEYS, array_keys( $backup['payload'] ) ) ) {
			throw new RuntimeException( 'Restore stopped. Check for later edits and keep Elementor active.' );
		}
		foreach ( self::KEYS as $key ) {
			if ( ( ! $partial || metadata_exists( 'post', $id, $key ) ) && [ $backup['payload'][ $key ] ] !== get_post_meta( $id, $key, false ) ) {
				throw new RuntimeException( 'Restore stopped. Check for later edits and keep Elementor active.' );
			}
		}
		foreach ( array_reverse( self::KEYS ) as $key ) {
			delete_post_meta( $id, $key, wp_slash( $backup['payload'][ $key ] ) );
			if ( metadata_exists( 'post', $id, $key ) ) {
				throw new RuntimeException( 'Restore stopped. Check for later edits and keep Elementor active.' );
			}
		}
		delete_post_meta( $id, self::BACKUP );
		self::clear_styles( $id );
	}


	// Both dashboard paths share the same page-level checks and backup.
	private static function process( $id, $op, $draft = 0, $reviewed = false, $expected = '' ) {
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
			if ( 'rollback' === $op ) {
				self::restore( $id, self::read( $id, self::BACKUP ) );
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
		return self::fingerprint( [ self::snapshot( $id ), self::read( $id, self::BACKUP ), self::read( $id, '_pagesathi_migrated_at' ) ] );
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

	private static function run( $id, $op, $draft, $reviewed, $expected = '' ) {
		$messages = [ 'preview' => 'Preview ready', 'apply' => 'Migrated', 'rollback' => 'Restored to Elementor', 'check' => 'Compatible' ];
		try {
			$value = self::process( $id, $op, $draft, $reviewed, $expected );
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
		add_submenu_page( 'pagesathi-home', 'Migration Manager', 'Migration Manager', 'manage_options', self::SLUG, [ self::class, 'manager' ] );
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
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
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
		<h1>Migration Manager</h1>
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
		</style>
		<div class="mm-box mm-top"><div><h2>Elementor to PageSathi</h2>
		<p>Check your pages, create drafts and compare each preview before switching. Published URLs stay the same.</p></div>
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
		<div class="mm-tools">
			<select id="mm-filter" aria-label="Filter by status"><option value="">All pages</option><option value="ready">Ready</option><option value="preview">Preview ready</option><option value="migrated">Migrated</option><option value="failed">Failed</option></select>
			<input type="search" id="mm-search" placeholder="Find a page on this list" aria-label="Search this list">
			<strong id="mm-count" aria-live="polite"></strong>
		</div>
		<div class="mm-tools">
			<select name="operation" id="mm-op" aria-label="Bulk action">
				<option value="check">Check compatibility</option><option value="preview">Create preview drafts</option>
				<option value="apply">Import reviewed pages</option><option value="rollback">Restore Elementor</option>
			</select>
			<button class="button button-primary" id="mm-go" disabled>Run selected</button>
			<span id="mm-total">0 selected</span>
		</div>
		<p id="mm-hint"></p>
		<label id="mm-review" hidden><input type="checkbox" name="confirmed" value="yes"><strong></strong></label>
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
			<td class="mm-links"><a target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $id ) ); ?>">View page</a>
			<?php if ( $migrated ) : ?>
				<a href="<?php echo esc_url( admin_url( "post.php?post=$id&action=pagesathi" ) ); ?>">Edit with PageSathi</a>
				<button type="button" class="button-link mm-restore">Restore Elementor</button>
			<?php elseif ( $draft ) : ?>
				<a href="<?php echo esc_url( get_preview_post_link( $draft ) ); ?>" target="_blank" rel="noopener">Preview draft</a>
				<a href="<?php echo esc_url( admin_url( "admin.php?page=pagesathi-home&source=$id&draft=$draft#ps-import" ) ); ?>" target="_blank" rel="noopener">Compare sizes</a>
			<?php endif; ?>
			<?php if ( ! empty( $latest ) ) : ?>
			<details><summary>Migration history</summary>
			<?php foreach ( $log as $entry ) : ?><small><?php echo esc_html( wp_date( 'Y-m-d H:i', $entry['time'] ) . ' · ' . $entry['op'] . ' · ' . $entry['message'] ); ?></small><?php endforeach; ?>
			</details>
			<?php endif; ?></td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<p id="mm-empty" hidden>No matching published pages.</p>
		<p><?php echo wp_kses_post( paginate_links( [ 'total'=>$query->max_num_pages, 'current'=>$number, 'base'=>admin_url( 'admin.php?page=pagesathi-migrations&paged=%#%' ), 'format'=>'' ] ) ); ?></p>
		<p>Select up to 50 pages at a time. Keep this tab open if scheduled WordPress tasks are disabled. History shows the latest 20 operations per page. Theme Builder rules, form entries and site kits are not copied.</p>
		</form>

		<script>
		(()=>{
			const root=document.getElementById('ps-mm'), el=id=>root.querySelector('#mm-'+id);
			const rows=[...root.querySelectorAll('tbody tr')], op=el('op'), all=el('all'), review=el('review'), confirmBox=review.querySelector('input');
			const box=r=>r.querySelector('input[type=checkbox]');
			const busy=<?php echo wp_json_encode( (bool) $busy ); ?>;
			const hints={
				check:'Select pages to check widget support. No published content changes.',
				preview:'Create private drafts for compatible pages. Existing unchanged previews are reused.',
				apply:'Only pages with a current preview are eligible. Check fonts, layout, links and forms on each device.',
				rollback:'Only migrated pages can be restored. Keep Elementor active. Pages edited after migration are protected.'
			};
			function counts(){
				const eligible=rows.map(box).filter(b=>!b.disabled), n=eligible.filter(b=>b.checked).length;
				all.disabled=!eligible.length;
				all.checked=n>0&&n===eligible.length;
				all.indeterminate=n>0&&n<eligible.length;
				el('total').textContent=n+' selected';
				el('go').disabled=!n||busy||(!review.hidden&&!confirmBox.checked);
				el('go').textContent=({check:'Check selected',preview:'Create previews',apply:'Import selected',rollback:'Restore selected'})[op.value];
			}
			function refresh(){
				const filter=el('filter').value, term=el('search').value.toLowerCase().trim();
				let n=0;
				for(const r of rows){
					const s=r.dataset.state, b=box(r);
					r.hidden=!!((filter&&filter!==s&&!(filter==='failed'&&r.dataset.error==='1'))||!r.cells[1].textContent.toLowerCase().includes(term));
					if(!r.hidden)n++;
					b.checked=false;
					b.disabled=busy||r.hidden||(op.value==='rollback'?s!=='migrated':op.value==='apply'?s!=='preview':s==='migrated'||(op.value==='preview'&&s==='failed'));
				}
				el('count').textContent=n+' of '+rows.length+' on this list';
				el('empty').hidden=n>0;
				review.hidden=!['apply','rollback'].includes(op.value);
				confirmBox.required=!review.hidden;confirmBox.checked=false;
				review.querySelector('strong').textContent=op.value==='apply'?'I compared each selected preview and approve switching these published pages with backups.':'I want to restore the original Elementor designs for the selected pages.';
				el('hint').textContent=hints[op.value];
				counts();
			}
			op.onchange=el('filter').onchange=el('search').oninput=refresh;
			all.onchange=()=>{rows.map(box).forEach(b=>{if(!b.disabled)b.checked=all.checked});confirmBox.checked=false;counts()};
			confirmBox.onchange=counts;
			rows.forEach(r=>{
				box(r).onchange=()=>{confirmBox.checked=false;counts()};
				const restore=r.querySelector('.mm-restore');
				if(restore){restore.disabled=busy;restore.onclick=()=>{op.value='rollback';refresh();box(r).checked=true;counts();confirmBox.focus()} }
			});
			el('form').onsubmit=()=>{el('go').disabled=true};
			refresh();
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
					<p><?php esc_html_e( 'PageSathi backup saved. Restore before making further edits. Elementor must remain active. Later changes are protected from automatic overwrite.', 'pagesathi' ); ?></p>
					<?php self::button( 'rollback', $id, 0, __( 'Restore Elementor design', 'pagesathi' ) ); ?>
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
add_action( 'admin_post_pagesathi_switch', [ 'PageSathi_Migration', 'handle' ] );

add_action( 'admin_menu', [ 'PageSathi_Migration', 'menu' ], 999 );
add_action( 'admin_post_pagesathi_batch', [ 'PageSathi_Migration', 'start' ] );
add_action( 'wp_ajax_pagesathi_progress', [ 'PageSathi_Migration', 'poll' ] );
add_action( PageSathi_Migration::TICK, [ 'PageSathi_Migration', 'tick' ], 10, 2 );
