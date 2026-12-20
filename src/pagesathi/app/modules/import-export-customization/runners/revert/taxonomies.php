<?php

namespace PageSathi\App\Modules\ImportExportCustomization\Runners\Revert;

class Taxonomies extends Revert_Runner_Base {

	public static function get_name(): string {
		return 'taxonomies';
	}

	public function should_revert( array $data ): bool {
		return (
			isset( $data['runners'] ) &&
			array_key_exists( static::get_name(), $data['runners'] )
		);
	}

	public function revert( array $data ) {
		$taxonomies = get_taxonomies();

		$terms = get_terms( [
			'taxonomy' => $taxonomies,
			'hide_empty' => false,
			'get' => 'all',
			'meta_query' => [
				\PageSathi\App\Modules\ImportExport\Module::import_session_meta_clause( $data['session_id'] ),
			],
		] );

		foreach ( $terms as $term ) {
			wp_delete_term( $term->term_id, $term->taxonomy );
		}
	}
}
