<?php

namespace PageSathi\App\Modules\ImportExportCustomization\Runners\Revert;

use PageSathi\Plugin;
use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Core\Base\Document;

class Templates extends Revert_Runner_Base {
	public static function get_name(): string {
		return 'templates';
	}

	public function should_revert( array $data ): bool {
		return (
			isset( $data['runners'] ) &&
			array_key_exists( static::get_name(), $data['runners'] )
		);
	}

	public function revert( array $data ) {
		$template_types = array_values( Source_Local::get_template_types() );

		$query_args = [
			'post_type' => Source_Local::CPT,
			'post_status' => 'any',
			'posts_per_page' => -1,
			'meta_query' => [
				[
					'key' => Document::TYPE_META_KEY,
					'value' => $template_types,
				],
				\PageSathi\App\Modules\ImportExport\Module::import_session_meta_clause( $data['session_id'] ),
			],
		];

		$templates_query = new \WP_Query( $query_args );

		foreach ( $templates_query->posts as $template_post ) {
			$template_document = Plugin::$instance->documents->get( $template_post->ID );
			$template_document->delete();
		}

		do_action( 'pagesathi/import-export-customization/revert/templates', $data );
	}
}
