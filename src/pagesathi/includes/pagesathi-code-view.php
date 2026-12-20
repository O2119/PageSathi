<?php
/** Read-only, in-memory HTML rendering for the editor Code View. */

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
