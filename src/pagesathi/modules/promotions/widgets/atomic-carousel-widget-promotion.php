<?php

namespace PageSathi\Modules\Promotions\Widgets;

use PageSathi\Modules\AtomicWidgets\Elements\Atomic_Carousel\Carousel_Promotion;
use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Atomic_Carousel_Widget_Promotion {

	public function register(): void {
		add_filter( 'pagesathi/editor/localize_settings', [ $this, 'add_promotion_data' ] );
	}

	private function is_active(): bool {
		return Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' );
	}

	public function add_promotion_data( array $settings ): array {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_active() || ! Carousel_Promotion::get_pagesathi_license_management_settings()['canManage'] ) {
			return $settings;
		}

		if ( ! isset( $settings['atomicWidgetPromotions'] ) ) {
			$settings['atomicWidgetPromotions'] = [];
		}

		$settings['atomicWidgetPromotions'][] = [
			'type' => 'atomic-carousel',
			'cardType' => 'atomic',
			'widgets' => $this->get_widgets(),
			'content' => $this->get_promotion_content(),
		];

		return $settings;
	}

	private function get_widgets(): array {
		return [
			[
				'name' => 'e-carousel',
				'title' => __( 'Carousel', 'pagesathi' ),
				'icon' => 'eicon-nested-carousel',
				'categories' => '["v4-elements"]',
			],
		];
	}

	private function get_promotion_content(): array {
		return [
			'title' => __( 'Carousel', 'pagesathi' ),
			'content' => __( 'Upgrade to build engaging slideshows with customizable slides, arrow navigation, pagination dots and autoplay controls.', 'pagesathi' ),
			'ctaText' => __( 'Manage PageSathi License', 'pagesathi' ),
			'widgetCtaUrl' => Carousel_Promotion::get_pagesathi_license_management_settings()['url'],
		];
	}
}
