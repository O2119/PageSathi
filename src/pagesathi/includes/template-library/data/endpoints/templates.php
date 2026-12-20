<?php
namespace PageSathi\Includes\TemplateLibrary\Data\Endpoints;

use PageSathi\Data\V2\Base\Endpoint;
use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Templates extends Endpoint {

	protected function register() {
		parent::register();

		$document_types = Plugin::$instance->documents->get_document_types( [
			'show_in_library' => true,
		] );

		$this->register_route( '', \WP_REST_Server::CREATABLE, [
			'is_multi' => true,
			'title' => [
				'required' => false,
				'type' => 'string',
				'description' => 'The title of the document',
			],
			'type' => [
				'required' => true,
				'description' => 'The document type.',
				'type' => 'string',
				'enum' => array_keys( $document_types ),
			],
			'content' => [
				'required' => false,
				'description' => 'PageSathi data object',
				'type' => 'object',
			],
		] );
	}

	public function get_name() {
		return 'templates';
	}

	public function get_format() {
		return 'template-library/templates';
	}

	public function get_items( $request ) {
		return $this->reorder_categories( Plugin::$instance->templates_manager->get_library_data( [ 'filter_sources' => [ $request->get_param( 'source' ) ] ] ) );
	}

	/**
	 * Move the '404 page' category to the end of the list
	 *
	 * @param array $library_data
	 * @return array
	 */
	private function reorder_categories( array $library_data ): array {
		$not_found_category = '404 page';

		$categories = $library_data['config']['block']['categories'] ?? null;
		if ( ! is_array( $categories ) ) {
			return $library_data;
		}

		$key = array_search( $not_found_category, $categories, true );
		if ( false === $key ) {
			return $library_data;
		}

		array_splice( $library_data['config']['block']['categories'], $key, 1 );
		$library_data['config']['block']['categories'][] = $not_found_category;

		return $library_data;
	}

	public function create_items( $request ) {
		/** @var Source_Local $source */
		$source = Plugin::$instance->templates_manager->get_source( 'local' );

		$result = $source->save_item( [
			'title' => $request->get_param( 'title' ),
			'type' => $request->get_param( 'type' ),
			'content' => $request->get_param( 'content' ),
			'page_settings' => $request->get_param( 'page_settings' ),
		] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $source->get_item( $result );
	}
}
