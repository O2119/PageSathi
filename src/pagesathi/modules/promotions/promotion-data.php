<?php
namespace PageSathi\Modules\Promotions;

use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Includes\EditorAssetsAPI;
use PageSathi\Utils;

class PromotionData {
	protected EditorAssetsAPI $editor_assets_api;

	public function __construct( EditorAssetsAPI $editor_assets_api ) {
		$this->editor_assets_api = $editor_assets_api;
	}

	public function get_promotion_data( $force_request = false ): array {
		$assets_data = $this->transform_assets_data( $force_request );

		return [
			Utils::ANIMATED_HEADLINE => $this->get_animated_headline_data( $assets_data ),
			Utils::VIDEO_PLAYLIST => $this->get_video_playlist_data( $assets_data ),
			Utils::CTA => $this->get_cta_button_data( $assets_data ),
			Utils::IMAGE_CAROUSEL => $this->get_image_carousel_data( $assets_data ),
			Utils::TESTIMONIAL_WIDGET => $this->get_testimonial_widget_data( $assets_data ),
		];
	}

	public function get_v4_promotions_data( $force_request = false ): array {
		$assets_data = $this->editor_assets_api->get_assets_data( $force_request );

		if ( empty( $assets_data ) ) {
			return [];
		}

		$promotions = [];

		foreach ( $assets_data as $item ) {
			foreach ( $item as $key => $promotion ) {
				$promotions[ $key ] = [
					'title' => esc_html( $promotion['title'] ?? '' ),
					'content' => esc_html( $promotion['content'] ?? '' ),
					'ctaUrl' => esc_url( $promotion['ctaUrl'] ?? '' ),
					'image' => esc_url( $promotion['image'] ?? '' ),
				];
			}
		}

		return $promotions;
	}

	private function transform_assets_data( $force_request = false ) {
		$assets_data = $this->editor_assets_api->get_assets_data( $force_request );
		$transformed_data = [];

		foreach ( $assets_data as $asset ) {
			$transformed_data[ $asset['id'] ] = $asset['imageSrc'];
		}

		return $transformed_data;
	}

	private function get_animated_headline_data( $assets_data ) {
		$data = [
			'image' => esc_url( $assets_data[ Utils::ANIMATED_HEADLINE ] ?? '' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Bring Headlines to Life', 'pagesathi' ),
			'description' => [
				esc_html__( 'Highlight key messages dynamically.', 'pagesathi' ),
				esc_html__( 'Apply rotating effects to text.', 'pagesathi' ),
				esc_html__( 'Fully customize your headlines.', 'pagesathi' ),
			],
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
			'upgrade_url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];

		return $this->filter_data( Utils::ANIMATED_HEADLINE, $data );
	}

	private function get_video_playlist_data( $assets_data ) {
		$data = [
			'image' => esc_url( $assets_data[ Utils::VIDEO_PLAYLIST ] ?? '' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Showcase Video Playlists', 'pagesathi' ),
			'description' => [
				esc_html__( 'Embed videos with full control.', 'pagesathi' ),
				esc_html__( 'Adjust layout and playback settings.', 'pagesathi' ),
				esc_html__( 'Seamlessly customize video appearance.', 'pagesathi' ),
			],
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
			'upgrade_url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];

		return $this->filter_data( Utils::VIDEO_PLAYLIST, $data );
	}

	private function get_cta_button_data( $assets_data ) {
		$data = [
			'image' => esc_url( $assets_data[ Utils::CTA ] ?? '' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Boost Conversions with CTAs', 'pagesathi' ),
			'description' => [
				esc_html__( 'Combine text, buttons, and images.', 'pagesathi' ),
				esc_html__( 'Add hover animations and CSS effects.', 'pagesathi' ),
				esc_html__( 'Create unique, interactive designs.', 'pagesathi' ),
			],
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
			'upgrade_url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];

		return $this->filter_data( Utils::CTA, $data );
	}

	private function get_image_carousel_data( $assets_data ) {
		$data = [
			'image' => esc_url( $assets_data[ Utils::IMAGE_CAROUSEL ] ?? '' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Design Custom Carousels', 'pagesathi' ),
			'description' => [
				esc_html__( 'Create flexible custom carousels.', 'pagesathi' ),
				esc_html__( 'Adjust transitions and animations.', 'pagesathi' ),
				esc_html__( 'Showcase multiple items with style.', 'pagesathi' ),
			],
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
			'upgrade_url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];

		return $this->filter_data( Utils::IMAGE_CAROUSEL, $data );
	}

	private function get_testimonial_widget_data( $assets_data ) {
		$data = [
			'image' => esc_url( $assets_data[ Utils::TESTIMONIAL_WIDGET ] ?? '' ),
			'image_alt' => esc_attr__( 'Upgrade', 'pagesathi' ),
			'title' => esc_html__( 'Upgrade Your Testimonials', 'pagesathi' ),
			'description' => [
				esc_html__( 'Display reviews in a rotating carousel.', 'pagesathi' ),
				esc_html__( 'Boost credibility with dynamic testimonials.', 'pagesathi' ),
				esc_html__( 'Customize layouts for visual appeal.', 'pagesathi' ),
			],
			'upgrade_text' => esc_html__( 'Upgrade Now', 'pagesathi' ),
			'upgrade_url' => ( pagesathi_help_center_url() ?: admin_url( 'site-health.php' ) ),
		];

		return $this->filter_data( Utils::TESTIMONIAL_WIDGET, $data );
	}

	private function filter_data( $widget_name, $asset_data ): array {
		return Filtered_Promotions_Manager::get_filtered_promotion_data( $asset_data, "pagesathi/widgets/{$widget_name}/custom_promotion", 'upgrade_url' );
	}
}
