<?php

namespace PageSathi\Modules\Promotions\Widgets;

use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Collection_Loop_Widget_Promotion {

	private const LOOP_PROMOTION_IMAGE_URL = PAGESATHI_ASSETS_URL . 'images/pagesathi-monogram.svg';

	public function register(): void {
		add_filter( 'pagesathi/editor/localize_settings', [ $this, 'add_promotion_data' ] );
	}

	private function is_active(): bool {
		return Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' );
	}

	public function add_promotion_data( array $settings ): array {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_active() ) {
			return $settings;
		}

		if ( ! isset( $settings['atomicWidgetPromotions'] ) ) {
			$settings['atomicWidgetPromotions'] = [];
		}

		$settings['atomicWidgetPromotions'][] = [
			'type' => 'collection-loop',
			'cardType' => 'atomic',
			'widgets' => $this->get_widgets(),
			'content' => $this->get_promotion_content(),
		];

		return $settings;
	}

	private function get_widgets(): array {
		return [
			[
				'name' => 'e-collection-loop',
				'title' => __( 'Loop', 'pagesathi' ),
				'icon' => 'eicon-loop-widget',
				'categories' => '["v4-elements"]',
			],
		];
	}

	private function get_promotion_content(): array {
		return [
			'title' => __( 'Loop', 'pagesathi' ),
			'content' => __( 'Upgrade to connect custom layouts directly to your site database, seamlessly rendering dynamic content queries that engage your site visitors.', 'pagesathi' ),
			'ctaText' => __( 'Upgrade now', 'pagesathi' ),
			'image' => self::LOOP_PROMOTION_IMAGE_URL,
			'widgetCtaUrl' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
			'sectionCtaUrl' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];
	}
}
