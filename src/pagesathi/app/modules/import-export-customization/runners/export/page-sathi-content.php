<?php

namespace PageSathi\App\Modules\ImportExportCustomization\Runners\Export;

use PageSathi\App\Modules\ImportExportCustomization\Utils as ImportExportUtils;
use PageSathi\Modules\Components\Documents\Component as Component_Document;
use PageSathi\Modules\Components\Module as Components_Module;
use PageSathi\Modules\Components\Utils\Collect_Component_Dependencies;
use PageSathi\Plugin;

class PageSathi_Content extends Export_Runner_Base {
	const COMPONENTS_DEPENDENCIES_FILE_PATH = 'content/' . Component_Document::TYPE . '/dependencies';

	private $page_on_front_id;

	public function __construct() {
		$this->init_page_on_front_data();
	}

	public static function get_name(): string {
		return 'pagesathi-content';
	}

	public function should_export( array $data ) {
		return (
			isset( $data['include'] ) &&
			in_array( 'content', $data['include'], true )
		);
	}

	public function export( array $data ) {
		$customization = $data['customization']['content'] ?? null;
		$selected_custom_post_types = $data['selected_custom_post_types'] ?? null;
		$excluded_post_types = [];

		if ( $selected_custom_post_types && ! in_array( 'post', $selected_custom_post_types, true ) ) {
			$excluded_post_types[] = 'post';
		}

		$excluded_post_types = array_merge( $excluded_post_types, Components_Module::excluded_import_export_post_types() );

		$pagesathi_post_types = ImportExportUtils::get_pagesathi_post_types( $excluded_post_types );

		$pagesathi_post_types = apply_filters( 'pagesathi/import-export-customization/pagesathi-content/post-types/customization', $pagesathi_post_types, $customization );

		$files = [];
		$manifest = [];

		foreach ( $pagesathi_post_types as $post_type ) {
			$export = $this->export_pagesathi_post_type( $post_type, $customization );
			$files = array_merge( $files, $export['files'] );

			$manifest[ $post_type ] = $export['manifest_data'];
		}

		$manifest_data['content'] = $manifest;

		return [
			'files' => $files,
			'manifest' => [
				$manifest_data,
			],
		];
	}

	private function export_pagesathi_post_type( $post_type, $customization ) {
		$manifest_data = [];
		$files = [];
		$component_dependencies = [];

		$query_args = [
			'post_type' => $post_type,
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'meta_query' => [
				\PageSathi\Core\Base\Document::builder_mode_meta_clause( 'builder' ),
				\PageSathi\Core\Base\Document::document_data_meta_clause(),
			],
		];

		$query_args = apply_filters( 'pagesathi/import-export-customization/export/pagesathi-content/query-args/customization', $query_args, $post_type, $customization );

		$query = new \WP_Query( $query_args );

		if ( empty( $query ) ) {
			return [
				'files' => [],
				'manifest_data' => [],
			];
		}

		$post_type_taxonomies = $this->get_post_type_taxonomies( $post_type );

		foreach ( $query->posts as $post ) {
			$document = Plugin::$instance->documents->get( $post->ID );

			$terms = ! empty( $post_type_taxonomies ) ? $this->get_post_terms( $post->ID, $post_type_taxonomies ) : [];

			$post_manifest_data = [
				'title' => $post->post_title,
				'excerpt' => $post->post_excerpt,
				'doc_type' => $document->get_name(),
				'thumbnail' => get_the_post_thumbnail_url( $post ),
				'url' => get_permalink( $post ),
				'terms' => $terms,
			];

			if ( isset( $post->post_parent ) && $post->post_parent > 0 ) {
				$post_manifest_data['post_parent'] = $post->post_parent;
			}

			if ( $post->ID === $this->page_on_front_id ) {
				$post_manifest_data['show_on_front'] = true;
			}

			$manifest_data[ $post->ID ] = $post_manifest_data;

			$export_data = $document->get_export_data();

			$files[] = [
				'path' => 'content/' . $post_type . '/' . $post->ID,
				'data' => $export_data,
			];

			if ( Component_Document::is_supported_post_type( $post_type ) ) {
				$component_dependencies[ $post->ID ] = [
					'depends_on' => Collect_Component_Dependencies::from_elements( $export_data['content'] ?? [] ),
				];
			}
		}

		if ( ! empty( $component_dependencies ) ) {
			$files[] = [
				'path' => static::COMPONENTS_DEPENDENCIES_FILE_PATH,
				'data' => [
					'dependencies' => $component_dependencies,
				],
			];
		}

		return [
			'files' => $files,
			'manifest_data' => $manifest_data,
		];
	}

	private function get_post_type_taxonomies( $post_type ) {
		return get_object_taxonomies( $post_type );
	}

	private function get_post_terms( $post_id, array $taxonomies ) {
		$terms = wp_get_object_terms( $post_id, $taxonomies );

		$result = [];

		foreach ( $terms as $term ) {
			$result[] = [
				'term_id' => $term->term_id,
				'taxonomy' => $term->taxonomy,
				'slug' => $term->slug,
			];
		}

		return $result;
	}

	private function init_page_on_front_data() {
		$show_page_on_front = 'page' === get_option( 'show_on_front' );

		if ( $show_page_on_front ) {
			$this->page_on_front_id = (int) get_option( 'page_on_front' );
		}
	}
}
