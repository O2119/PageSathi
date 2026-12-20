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
			'post_title' => get_the_title( $id ),
			'post_status' => 'draft',
			'post_parent' => wp_get_post_parent_id( $id ),
		] ), true );
		if ( is_wp_error( $draft ) ) {
			self::stop();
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
			self::stop();
		}
		return $draft;
	}

	private static function matches( $id, $draft, $state ) {
		if ( ! $draft || 'draft' !== get_post_status( $draft ) || 'page' !== get_post_type( $draft ) ||
			! current_user_can( 'edit_post', $draft ) || (int) get_post_field( 'post_author', $draft ) !== get_current_user_id() ||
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

	private static function restore( $id, $backup ) {
		if ( ! is_array( $backup ) || empty( $backup['state'] ) || ! defined( 'ELEMENTOR_VERSION' ) ) {
			self::stop();
		}
		$now = self::snapshot( $id );
		$now['_elementor_edit_mode'] = get_post_meta( $id )['_elementor_edit_mode'] ?? [];
		if ( $now !== $backup['state'] ) {
			self::stop();
		}
		foreach ( self::KEYS as $key ) {
			if ( metadata_exists( 'post', $id, $key ) && self::read( $id, $key ) !== $backup['payload'][ $key ] ) {
				self::stop();
			}
		}
		foreach ( array_reverse( self::KEYS ) as $key ) {
			delete_post_meta( $id, $key, wp_slash( $backup['payload'][ $key ] ) );
			if ( metadata_exists( 'post', $id, $key ) ) {
				self::stop();
			}
		}
		delete_post_meta( $id, self::BACKUP );
		self::clear_styles( $id );
	}

	public static function handle() {
		$id = absint( $_POST['source'] ?? 0 );
		$draft = absint( $_POST['draft'] ?? 0 );
		$op = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
		check_admin_referer( "pagesathi_switch_{$op}_{$id}_{$draft}" );
		if ( ! self::allowed( $id ) || wp_check_post_lock( $id ) ) {
			self::stop();
		}
		if ( 'rollback' === $op ) {
			self::restore( $id, self::read( $id, self::BACKUP ) );
		} else {
			$state = self::snapshot( $id );
			if ( self::report( $id )[1] || metadata_exists( 'post', $id, self::BACKUP ) ) {
				self::stop();
			}
			if ( 'preview' === $op ) {
				$draft = self::draft( $id, $state );
			} elseif ( 'apply' === $op && ! empty( $_POST['reviewed'] ) && self::matches( $id, $draft, $state ) ) {
				$backup = [ 'state' => $state, 'payload' => self::payload( $id ) ];
				if ( ! self::write( $id, [ self::BACKUP => $backup ] ) ) {
					self::stop();
				}
				if ( ! self::write( $id, $backup['payload'] ) ) {
					self::restore( $id, $backup );
					self::stop();
				}
				self::clear_styles( $id );
				$draft = 0;
			} else {
				self::stop();
			}
		}
		wp_safe_redirect( add_query_arg( [ 'page' => 'pagesathi-home', 'source' => $id, 'draft' => $draft ], admin_url( 'admin.php' ) ) );
		exit;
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
