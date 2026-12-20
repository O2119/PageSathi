<?php

namespace PageSathi\Modules\Promotions\Widgets;

use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Atomic_Form_Widget_Promotion {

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
			'type' => 'atomic-form',
			'cardType' => 'atomic',
			'widgets' => $this->get_widgets(),
			'content' => $this->get_promotion_content(),
		];

		return $settings;
	}

	private function get_widgets(): array {
		return [
			[
				'name' => 'e-form',
				'title' => __( 'Atomic Form', 'pagesathi' ),
				'icon' => 'eicon-atomic-form',
				'categories' => '["atomic-form"]',
			],
			[
				'name' => 'e-form-input',
				'title' => __( 'Input', 'pagesathi' ),
				'icon' => 'eicon-atomic-input',
				'categories' => '["atomic-form"]',
			],
			[
				'name' => 'e-form-label',
				'title' => __( 'Label', 'pagesathi' ),
				'icon' => 'eicon-atomic-label',
				'categories' => '["atomic-form"]',
			],
			[
				'name' => 'e-form-textarea',
				'title' => __( 'Text area', 'pagesathi' ),
				'icon' => 'eicon-atomic-text-area',
				'categories' => '["atomic-form"]',
			],
			[
				'name' => 'e-form-submit-button',
				'title' => __( 'Submit button', 'pagesathi' ),
				'icon' => 'eicon-atomic-submit-button',
				'categories' => '["atomic-form"]',
			],
			[
				'name' => 'e-form-checkbox',
				'title' => __( 'Checkbox', 'pagesathi' ),
				'icon' => 'eicon-atomic-checkbox',
				'categories' => '["atomic-form"]',
			],
		];
	}

	private function get_promotion_content(): array {
		return [
			'title' => __( 'Atomic form', 'pagesathi' ),
			'content' => __( 'Design fully customized forms to capture leads without compromising on style.', 'pagesathi' ),
			'ctaText' => __( 'Upgrade now', 'pagesathi' ),
			'animation' => 'atomic-form-animation',
			'widgetCtaUrl' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
			'sectionCtaUrl' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];
	}
}
