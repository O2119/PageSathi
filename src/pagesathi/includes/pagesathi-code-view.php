<?php
/** Visual rendering and administrator-managed full source templates. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PageSathi_Code_View {

	private const MAX_JSON_BYTES = 2097152;
	private const MAX_NODES = 2000;
	private const MAX_TREE_DEPTH = 32;
	private const MAX_HTML_BYTES = 8388608;

	public static function register_ajax_actions( $ajax ) {
		$ajax->register_ajax_action( 'pagesathi_code_view_render', [ self::class, 'render' ] );
	}

	/** Called only through the existing authenticated, nonce-checked AjaxManager. */
	public static function render( $request ) {
		if ( ! is_array( $request ) ) {
			throw new \InvalidArgumentException( 'Invalid Code View request.', 400 );
		}

		$id = $request['document_id'] ?? null;
		if ( ( ! is_int( $id ) && ! is_string( $id ) ) ||
			false === filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] ) ) {
			throw new \InvalidArgumentException( 'Invalid Code View document ID.', 400 );
		}
		$id = (int) $id;
		$scope = $request['scope'] ?? 'full';
		if ( ! in_array( $scope, [ 'full', 'selected' ], true ) ) {
			throw new \InvalidArgumentException( 'Invalid Code View scope.', 400 );
		}

		$element_id = null;
		if ( 'selected' === $scope ) {
			$element_id = $request['element_id'] ?? null;
			if ( ! self::valid_id( $element_id ) ) {
				throw new \InvalidArgumentException( 'Invalid selected element ID.', 400 );
			}
		}

		$plugin = \PageSathi\Plugin::$instance;
		// This is the existing document editability/permission boundary.
		$document = $plugin->documents->get_with_permissions( $id );
		$raw = $request['elements'] ?? null;
		if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_JSON_BYTES || '[' !== substr( ltrim( $raw ), 0, 1 ) ) {
			throw new \InvalidArgumentException( 'Code View requires a bounded JSON element array.', 400 );
		}

		// AjaxManager already unslashes its enclosing actions JSON. Do not unslash again.
		try {
			$tree = json_decode( $raw, true, 128, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $error ) {
			throw new \InvalidArgumentException( 'Invalid Code View element JSON.', 400 );
		}
		if ( ! is_array( $tree ) || ! self::is_list( $tree ) ) {
			throw new \InvalidArgumentException( 'Code View elements must be a list.', 400 );
		}

		$count = 0;
		$seen = [];
		$selected_root = null;
		$tree = self::validate_nodes( $tree, $plugin->elements_manager, 1, $count, $seen, $element_id, $selected_root );
		if ( 'selected' === $scope && null === $selected_root ) {
			throw new \InvalidArgumentException( 'Selected element is not in the supplied document data.', 400 );
		}

		$html = '';
		if ( $tree ) {
			$html = self::render_tree( $plugin, $document, $tree, $element_id, $selected_root );
		}
		return [
			'document_id' => $id,
			'scope' => $scope,
			'element_id' => $element_id,
			'html' => $html,
			'code_active' => current_user_can( 'manage_options' ) && PageSathi_Source::has_active( $id ),
		];
	}

	private static function is_list( array $value ): bool {
		$next = 0;
		foreach ( $value as $key => $_ ) {
			if ( $key !== $next++ ) {
				return false;
			}
		}
		return true;
	}

	private static function valid_id( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $id );
	}

	private static function validate_nodes( array $nodes, $manager, int $depth, int &$count, array &$seen, $selected_id, &$selected_root, $root_index = null ): array {
		if ( ( $nodes && $depth > self::MAX_TREE_DEPTH ) || ! self::is_list( $nodes ) ) {
			throw new \InvalidArgumentException( 'Code View element nesting is invalid or too deep.', 400 );
		}
		foreach ( $nodes as $index => &$node ) {
			if ( ++$count > self::MAX_NODES || ! is_array( $node ) || self::is_list( $node ) || ! self::valid_id( $node['id'] ?? null ) ) {
				throw new \InvalidArgumentException( 'Invalid or oversized Code View element tree.', 400 );
			}
			if ( isset( $seen[ $node['id'] ] ) ) {
				throw new \InvalidArgumentException( 'Duplicate Code View element ID.', 400 );
			}
			$seen[ $node['id'] ] = true;
			$type = $node['elType'] ?? null;
			if ( ! is_string( $type ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,96}$/D', $type ) ||
				! isset( $node['settings'] ) || ! is_array( $node['settings'] ) ||
				( $node['settings'] && self::is_list( $node['settings'] ) ) ||
				( isset( $node['isInner'] ) && ! is_bool( $node['isInner'] ) ) ) {
				throw new \InvalidArgumentException( 'Invalid Code View element shape.', 400 );
			}
			$widget = $node['widgetType'] ?? null;
			if ( 'widget' === $type && ( ! is_string( $widget ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,96}$/D', $widget ) ) ) {
				throw new \InvalidArgumentException( 'Invalid Code View widget type.', 400 );
			}
			if ( ! $manager->get_element( $type, 'widget' === $type ? $widget : null ) ) {
				throw new \InvalidArgumentException( 'An element type is unavailable in this installation.', 400 );
			}
			if ( array_key_exists( 'elements', $node ) && ! is_array( $node['elements'] ) ) {
				throw new \InvalidArgumentException( 'Invalid Code View child elements.', 400 );
			}
			$top_index = null === $root_index ? $index : $root_index;
			$node['elements'] = self::validate_nodes( $node['elements'] ?? [], $manager, $depth + 1, $count, $seen, $selected_id, $selected_root, $top_index );
			// Never trust the editor's cached HTML; always run the frontend renderer.
			unset( $node['htmlCache'] );
			if ( null !== $selected_id && $node['id'] === $selected_id ) {
				$selected_root = $top_index;
			}
		}
		unset( $node );
		return $nodes;
	}

	private static function find_element( $element, string $id ) {
		if ( $element->get_id() === $id ) {
			return $element;
		}
		foreach ( $element->get_children() as $child ) {
			$found = self::find_element( $child, $id );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	private static function render_tree( $plugin, $document, array $tree, $selected_id, $selected_root ): string {
		$editor = $plugin->editor;
		$manager = $plugin->documents;
		$was_edit_mode = $editor->is_edit_mode();
		$previous_document = $manager->get_current();
		$switched_document = false;
		$switched_post = false;
		$buffer_level = ob_get_level();
		$disable_cache = static function () { return false; };
		$filters = [ 'pagesathi/document/cache_enabled', 'pagesathi/element/should_render_shortcode' ];

		try {
			foreach ( $filters as $filter ) {
				add_filter( $filter, $disable_cache, PHP_INT_MAX );
			}
			$editor->set_edit_mode( false );
			$plugin->db->switch_to_post( $document->get_post()->ID );
			$switched_post = true;
			if ( $previous_document !== $document ) {
				$manager->switch_to_document( $document );
				$switched_document = true;
			}
			ob_start();

			// Native document wrapper APIs, once only. Do not call print_elements():
			// its runtime asset iteration can persist metadata for unsaved data.
			$tag = 'div';
			if ( is_callable( [ $document, 'get_wrapper_tags' ] ) && $document->get_wrapper_tags() ) {
				$tag = \PageSathi\Utils::validate_html_tag( $document->get_settings_for_display( 'content_wrapper_html_tag' ) ?: 'div' );
			}
			echo '<' . esc_attr( $tag ) . ' ';
			\PageSathi\Utils::print_html_attributes( $document->get_container_attributes() );
			echo '>';
			$roots = null === $selected_id ? $tree : [ $tree[ $selected_root ] ];
			foreach ( $roots as $data ) {
				$element = $plugin->elements_manager->create_element_instance( $data );
				if ( ! $element ) {
					throw new \RuntimeException( 'Unable to instantiate Code View element.', 500 );
				}
				if ( null !== $selected_id ) {
					// Keep native parent instances for nested-element rendering context.
					$element = self::find_element( $element, $selected_id );
					if ( ! $element ) {
						throw new \RuntimeException( 'Unable to instantiate selected Code View element.', 500 );
					}
				}
				$element->print_element();
			}
			echo '</' . esc_attr( $tag ) . '>';
			$html = ob_get_clean();
			if ( strlen( $html ) > self::MAX_HTML_BYTES ) {
				throw new \RuntimeException( 'Code View HTML exceeds its size limit.', 413 );
			}
			return $html;
		} catch ( \Throwable $error ) {
			// AjaxManager catches Exception, not all Throwable implementations.
			throw new \RuntimeException( esc_html__( 'Unable to render Code View HTML.', 'pagesathi' ), 500 );
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			foreach ( $filters as $filter ) {
				remove_filter( $filter, $disable_cache, PHP_INT_MAX );
			}
			try {
				if ( $switched_document ) {
					$manager->restore_document();
				}
				// A nested widget can throw before balancing its own context switch.
				for ( $attempt = 0; $manager->get_current() !== $previous_document && $attempt < 64; ++$attempt ) {
					$manager->restore_document();
				}
				if ( $manager->get_current() !== $previous_document ) {
					throw new \RuntimeException( 'Unable to restore Code View document context.', 500 );
				}
			} finally {
				try {
					if ( $switched_post ) {
						$plugin->db->restore_current_post();
					}
				} finally {
					$editor->set_edit_mode( $was_edit_mode );
				}
			}
		}
	}
}

add_action( 'pagesathi/ajax/register_actions', [ PageSathi_Code_View::class, 'register_ajax_actions' ] );

/** Signed, site-local source overrides. Never accept code via imported widget settings. */
final class PageSathi_Source {
	private const KEY = '_pagesathi_source_v1';

	public static function editor() {
		if ( current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' ) ) {
			wp_enqueue_script( 'wp-codemirror' );
			wp_enqueue_style( 'wp-codemirror' );
			wp_localize_script( 'pagesathi-code-view', 'psSourceConfig', [
				'url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ps_source' ),
			] );
		}
	}

	private static function sign( $id, $value ) {
		return hash_hmac( 'sha256', get_current_blog_id() . ':' . $id . ':' . wp_json_encode( $value ), wp_salt( 'auth' ) );
	}

	private static function read( $id ) {
		$row = get_post_meta( $id, self::KEY, true );
		if ( '' === $row ) {
			return [ 'revision' => '', 'draft' => null, 'active' => null, 'previous' => null ];
		}
		if ( ! is_array( $row ) || ! is_string( $row['sig'] ?? null ) ) {
			return false;
		}
		$sig = $row['sig'];
		unset( $row['sig'] );
		return hash_equals( self::sign( $id, $row ), $sig ) ? $row : false;
	}

	/** Accept a bounded description, never arbitrary editor settings or executable HTML. */
	private static function widget_copy( $doc, $post ) {
		$type = get_post_type_object( $post->post_type );
		if ( ! in_array( $post->post_type, [ 'pagesathi_library', 'page', 'post' ], true ) || ! current_user_can( $type->cap->create_posts ) ) {
			wp_send_json_error( 'Widget drafts are available for pages, posts and saved templates.', 403 );
		}
		$json = wp_unslash( $_POST['source'] ?? '' );
		$tree = is_string( $json ) && strlen( $json ) < 524288 ? json_decode( $json, true, 48 ) : null;
		$count = 0;
		$selected = '';
		$build = static function ( $node, $depth ) use ( &$build, &$selected, &$count ) {
			$kind = $node['kind'] ?? '';
			if ( ++$count > 300 || $depth > 14 || ! in_array( $kind, [ 'container','heading','text-editor','button','image','icon' ], true ) ) {
				wp_send_json_error( 'Unsupported or oversized layout.', 400 );
			}
			$id = substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 7 );
			if ( ! empty( $node['selected'] ) ) {
				$selected = $id;
			}
			$settings = [];
			$children = [];
			$text = str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], esc_html( (string) ( $node['text'] ?? '' ) ) );
			$url = esc_url_raw( (string) ( $node['url'] ?? '' ), [ 'https','http','mailto','tel' ] );
			$size = static function ( $v ) {
				return [ 'unit'=>'px', 'size'=>max( -3000, min( 3000, (float) $v ) ), 'sizes'=>[] ];
			};
			$link = [ 'url'=>$url, 'is_external'=>empty( $node['external'] ) ? '' : 'on' ];
			if ( 'container' === $kind ) {
				$settings = [ 'content_width'=>'full', 'flex_direction'=>'row' === ( $node['direction'] ?? '' ) ? 'row' : 'column' ];
				if ( ! empty( $node['fixed'] ) ) {
					$settings += [ 'position'=>'fixed', '_offset_orientation_h'=>'end', '_offset_orientation_v'=>'end',
						'_offset_x_end'=>$size( $node['right'] ?? 30 ), '_offset_y_end'=>$size( $node['bottom'] ?? 30 ),
						'width'=>$size( $node['width'] ?? 100 ), 'z_index'=>1000, 'flex_align_items'=>'center' ];
				}
				foreach ( $node['children'] ?? [] as $child ) {
					$children[] = $build( $child, $depth + 1 );
				}
			} elseif ( 'heading' === $kind ) {
				$settings = [ 'title'=>$text, 'header_size'=>in_array( $node['tag'] ?? '', [ 'h1','h2','h3','h4','h5','h6' ], true ) ? $node['tag'] : 'h2', 'link'=>$link ];
			} elseif ( 'button' === $kind ) {
				$settings = [ 'text'=>$text, 'link'=>$link ];
			} elseif ( 'text-editor' === $kind ) {
				$settings = [ 'editor'=>'<p>' . $text . '</p>' ];
			} elseif ( 'image' === $kind ) {
				$src = esc_url_raw( (string) ( $node['src'] ?? '' ), [ 'https','http' ] );
				$settings = [ 'image'=>[ 'url'=>$src, 'id'=>attachment_url_to_postid( $src ), 'alt'=>$text ], 'image_size'=>'full' ];
				if ( $url ) {
					$settings += [ 'link_to'=>'custom', 'link'=>$link ];
				}
			} else {
				$icon = in_array( $node['icon'] ?? '', [ 'phone','comment','comments','envelope','whatsapp' ], true ) ? $node['icon'] : 'comment';
				$lib = 'whatsapp' === $icon ? 'fab' : 'fas';
				$settings = [ 'selected_icon'=>[ 'value'=>$lib . ' fa-' . $icon, 'library'=>'fab' === $lib ? 'fa-brands' : 'fa-solid' ],
					'link'=>$link, 'size'=>$size( $node['size'] ?? 30 ), 'view'=>'stacked', 'shape'=>'circle' ];
			}
			foreach ( [ 'color','background' ] as $attr ) {
				$value = sanitize_hex_color( (string) ( $node[$attr] ?? '' ) );
				if ( ! $value ) continue;
				if ( 'icon' === $kind ) {
					$settings[ 'color' === $attr ? 'secondary_color' : 'primary_color' ] = $value;
				} elseif ( 'color' === $attr ) {
					$settings[ [ 'heading'=>'title_color','button'=>'button_text_color' ][$kind] ?? 'text_color' ] = $value;
				} elseif ( 'button' === $kind || 'container' === $kind ) {
					$settings['background_background'] = 'classic';
					$settings['background_color'] = $value;
				}
			}
			if ( ! empty( $node['size'] ) && in_array( $kind, [ 'heading','button','text-editor' ], true ) ) {
				$settings['typography_typography'] = 'custom';
				$settings['typography_font_size'] = $size( $node['size'] );
			}
			if ( in_array( $node['align'] ?? '', [ 'left','center','right','justify' ], true ) ) {
				$settings['align'] = $node['align'];
			}

			if ( 'image' === $kind ) {
				foreach ( [ 'width','height' ] as $dimension ) {
					if ( ! empty( $node[$dimension] ) ) $settings[$dimension] = $size( $node[$dimension] );
				}
			}
			foreach ( [ 'padding','margin' ] as $key ) {
				$edges = $node[$key] ?? null;
				if ( ! is_array( $edges ) || count( $edges ) !== 4 || ! array_filter( $edges, 'is_numeric' ) ) continue;
				$name = 'container' === $kind ? $key : '_' . $key;
				if ( 'button' === $kind && 'padding' === $key ) $name = 'text_padding';
				$settings[$name] = [ 'unit'=>'px','isLinked'=>false ];
				foreach ( [ 'top','right','bottom','left' ] as $i=>$side ) {
					$settings[$name][$side] = isset( $edges[$i] ) ? (string) $size( $edges[$i] )['size'] : '';
				}
			}
			if ( ! empty( $node['identifier'] ) ) $settings['_element_id'] = sanitize_html_class( (string) $node['identifier'] );
			if ( ! empty( $node['classes'] ) ) {
				$names = preg_split( '/\s+/', (string) $node['classes'] );
				$settings['_css_classes'] = implode( ' ', array_map( 'sanitize_html_class', $names ) );
			}
			$item = [ 'id'=>$id,'elType'=>'container','settings'=>$settings,'elements'=>$children ];
			if ( 'container' !== $kind ) {
				$item['elType'] = 'widget';
				$item['widgetType'] = $kind;
			}
			return $item;
		};
		if ( 'container' !== ( $tree['kind'] ?? '' ) || empty( $tree['children'] ) ) {
			wp_send_json_error( 'No convertible layout found.', 400 );
		}
		$root = $build( $tree, 0 );
		$copy = \PageSathi\Plugin::$instance->documents->create( $doc->get_name(), [
			'post_title'=>sanitize_text_field( $post->post_title ) . ' - Widgets',
			'post_status'=>'draft', 'post_type'=>$post->post_type, 'post_author'=>get_current_user_id(),
		] );
		if ( is_wp_error( $copy ) || ! $copy ) {
			wp_send_json_error( 'Could not create the widget draft.', 400 );
		}
		$copy_id = $copy->get_main_id();
		$result = $copy->save( [ 'elements'=>[ $root ] ] );
		if ( is_wp_error( $result ) || false === $result || ! $copy->get_elements_data() ) {
			if ( EMPTY_TRASH_DAYS > 0 && 'draft' === get_post_status( $copy_id ) ) wp_trash_post( $copy_id );
			wp_send_json_error( 'Widget draft could not be saved.', 400 );
		}
		update_post_meta( $copy_id, '_ps_widget_origin', $post->ID );
		wp_send_json_success( [ 'url'=>$copy->get_edit_url() . '#ps-widget-' . ( $selected ?: $root['id'] ) ] );
	}

	public static function ajax() {
		check_ajax_referer( 'ps_source', 'nonce' );
		$id = absint( $_POST['id'] ?? 0 );
		$post = get_post( $id );
		if ( ! $id || ! $post || ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ||
			! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ||
			! current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) ) {
			wp_send_json_error( 'Administrator access and unfiltered HTML are required.', 403 );
		}
		$doc = \PageSathi\Plugin::$instance->documents->get( $id );
		if ( ! $doc || ! $doc->is_built_with_pagesathi() ) {
			wp_send_json_error( 'Save the visual document first.', 400 );
		}
		$row = self::read( $id );
		if ( false === $row ) {
			wp_send_json_error( 'Source signature mismatch. Visual mode is in use.', 409 );
		}
		$op = sanitize_key( $_POST['op'] ?? '' );
		if ( 'read' !== $op ) {
			if ( ( $_POST['revision'] ?? null ) !== $row['revision'] ) {
				wp_send_json_error( 'Code changed elsewhere. Copy your edits and reopen Code.', 409 );
			}
			if ( 'widgets' === $op ) {
				self::widget_copy( $doc, $post );
			}
			$old = $row;
			$old['sig'] = self::sign( $id, $row );
			if ( 'visual' === $op ) {
				$row['previous'] = $row['active'] ?? $row['previous'];
				$row['active'] = null;
			} elseif ( in_array( $op, [ 'draft', 'apply' ], true ) ) {
				$json = wp_unslash( $_POST['source'] ?? '' );
				if ( ! is_string( $json ) || strlen( $json ) > 1048576 ) {
					wp_send_json_error( 'Maximum source size is 1 MB.', 400 );
				}
				$code = json_decode( $json, true );
				foreach ( [ 'html', 'css', 'js' ] as $key ) {
					if ( ! is_string( $code[ $key ] ?? null ) ) {
						wp_send_json_error( 'Invalid source.', 400 );
					}
				}
				if ( 'apply' === $op ) {
					if ( '' === trim( $code['html'] ) || stripos( $code['css'], '</style' ) !== false || stripos( $code['js'], '</script' ) !== false ) {
						wp_send_json_error( 'Provide HTML and remove closing style/script tags from CSS and JS.', 400 );
					}
					if ( false !== strpos( $code['html'], 'data-ps-native-slot=' ) ) {
						preg_match_all( self::SLOT, $code['html'], $matches );
						$ids = $matches[1];
						if ( count( $ids ) !== substr_count( $code['html'], 'data-ps-native-slot=' ) ||
							count( $ids ) !== count( array_unique( $ids ) ) || array_diff( $ids, array_keys( self::slots( $doc ) ) ) ) {
							wp_send_json_error( 'Check for missing or duplicate native widgets, then save with the top toolbar.', 409 );
						}
					}
					$row['previous'] = $row['active'] ?? $row['previous'];
					$row['active'] = $code;
				}
				$row['draft'] = $code;
			} else {
				wp_send_json_error( 'Unknown operation.', 400 );
			}
			$row['revision'] = wp_generate_uuid4();
			$new = $row;
			$new['sig'] = self::sign( $id, $row );
			$ok = $old['revision'] ? update_post_meta( $id, self::KEY, wp_slash( $new ), $old ) :
				add_post_meta( $id, self::KEY, wp_slash( $new ), true );
			if ( ! $ok ) {
				wp_send_json_error( 'Save failed. Reopen to check the latest version.', 409 );
			}
			if ( 'draft' !== $op ) {
				clean_post_cache( $id );
				do_action( 'litespeed_purge_post', $id );
			}
		}
		$row['published'] = 'publish' === $post->post_status;
		// Only suggest a new default on a blank, unpublished WordPress page.
		if ( 'page' === $post->post_type ) {
			$row['pageLayout'] = [
				'blank' => in_array( $post->post_status, [ 'auto-draft', 'draft' ], true )
					&& ! $row['revision'] && ! trim( $post->post_content )
					&& ! get_page_template_slug( $id ) && ! $doc->get_elements_data(),
			];
		}
		wp_send_json_success( $row );
	}

	private const SLOT = '~<div data-ps-native-slot="([a-f0-9]{7,12})"></div>~';

	/** Resolve references only against the current document, never another post. */
	private static function slots( $document ) {
		$roots = [];
		foreach ( $document->get_elements_data() as $node ) {
			if ( 'container' === ( $node['elType'] ?? '' ) && 'ps-code-slot' === ( $node['settings']['css_classes'] ?? '' ) && ! empty( $node['elements'] ) ) {
				$roots[ $node['id'] ] = $node;
			}
		}
		return $roots;
	}

	private static function render_slots( $id, $html ) {
		static $rendering = [];
		if ( false === strpos( $html, 'data-ps-native-slot=' ) ) {
			return $html;
		}
		if ( isset( $rendering[ $id ] ) ) {
			return '';
		}
		$manager = \PageSathi\Plugin::$instance->documents;
		$document = $manager->get( $id );
		if ( ! $document ) {
			return $html;
		}
		$rendering[ $id ] = true;
		$switched = $manager->get_current() !== $document;
		if ( $switched ) {
			$manager->switch_to_document( $document );
		}
		try {
			$roots = self::slots( $document );
			\PageSathi\Core\Files\CSS\Post::create( $id )->enqueue();
			$result = preg_replace_callback( self::SLOT, static function ( $match ) use ( $document, &$roots ) {
				$key = $match[1];
				if ( ! isset( $roots[ $key ] ) ) {
					return '';
				}
				$node = $roots[ $key ];
				unset( $roots[ $key ] );
				$depth = ob_get_level();
				$disable_cache = static function () { return false; };
				add_filter( 'pagesathi/document/cache_enabled', $disable_cache, PHP_INT_MAX );
				try {
					ob_start();
					$document->print_elements_with_wrapper( [ $node ] );
					return ob_get_clean();
				} finally {
					while ( ob_get_level() > $depth ) {
						ob_end_clean();
					}
					remove_filter( 'pagesathi/document/cache_enabled', $disable_cache, PHP_INT_MAX );
				}
			}, $html );
			return $result ?? $html;
		} finally {
			if ( $switched ) {
				$manager->restore_document();
			}
			unset( $rendering[ $id ] );
		}
	}

	public static function has_active( $id ) {
		return ! empty( self::read( $id )['active'] );
	}

	public static function output( $id ) {
		$row = self::read( $id );
		$code = $row['active'] ?? null;
		if ( ! $code ) {
			return null;
		}
		return ( $code['css'] ? '<style>' . $code['css'] . '</style>' : '' ) . self::render_slots( $id, $code['html'] ) .
			( $code['js'] ? "<script>\n" . $code['js'] . "\n</script>" : '' );
	}
}
add_action( 'wp_ajax_ps_source', [ PageSathi_Source::class, 'ajax' ] );
add_action( 'pagesathi/editor/after_enqueue_scripts', [ PageSathi_Source::class, 'editor' ], 20 );
