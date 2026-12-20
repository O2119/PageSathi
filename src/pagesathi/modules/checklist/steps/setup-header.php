<?php

namespace PageSathi\Modules\Checklist\Steps;

use PageSathi\TemplateLibrary\Source_Local;
use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Setup_Header extends Step_Base {
	const STEP_ID = 'setup_header';

	public function __construct( $module, $wordpress_adapter = null, $pagesathi_adapter = null, $should_promote = true ) {
		$promotion_data = $should_promote
			? $this->render_promotion()
			: null;

		parent::__construct( $module, $wordpress_adapter, $pagesathi_adapter, $promotion_data );
	}

	public function get_id(): string {
		return self::STEP_ID;
	}

	public function is_visible(): bool {
		if ( Utils::has_pro() ) {
			return false;
		}

		return parent::is_visible();
	}

	public function is_absolute_completed(): bool {
		$args = [
			'post_type' => Source_Local::CPT,
			'meta_query' => [
				'relation' => 'AND',
				[
					'key' => \PageSathi\Core\Base\Document::TYPE_META_KEY,
					'value' => 'header',
					'compare' => '=',
				],
				[
					'key' => '_pagesathi_conditions',
				],
			],
			'posts_per_page' => 1,
			'fields' => 'ids',
			'no_found_rows' => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		];
		$query = $this->wordpress_adapter->get_query( $args );
		$header_templates = $query->posts ?? [];

		return count( $header_templates ) >= 1;
	}

	public function get_title(): string {
		return esc_html__( 'Set up a header', 'pagesathi' );
	}

	public function get_description(): string {
		return esc_html__( 'This element applies across different pages, so visitors can easily navigate around your site.', 'pagesathi' );
	}

	public function get_cta_text(): string {
		return esc_html__( 'Add a header', 'pagesathi' );
	}

	public function get_cta_url(): string {
		return '';
	}

	public function get_image_src(): string {
		return PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg';
	}

	public function get_is_completion_immutable(): bool {
		return false;
	}

	private function render_promotion() {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			$action = \PageSathi\Core\Utils\Promotions\Local_License_Action::get();
			return '' !== $action['url'] ? $action + [ 'icon' => 'default' ] : null;
		}

			return Filtered_Promotions_Manager::get_filtered_promotion_data(
				[
					'url' => 'https://go.elementor.com/go-pro-website-checklist-header',
					'text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
					'icon' => 'default',
				],
				'pagesathi/checklist/promotion',
				'url'
			);
	}
}
