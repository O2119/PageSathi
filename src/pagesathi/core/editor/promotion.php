<?php
namespace PageSathi\Core\Editor;

use PageSathi\Core\Utils\Promotions\Filtered_Promotions_Manager;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Promotion {

	/**
	 * @return array
	 */
	public function get_elements_promotion() {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			return $this->get_promotion_data();
		}

		return Filtered_Promotions_Manager::get_filtered_promotion_data(
			$this->get_promotion_data(),
			'pagesathi/editor/promotion/get_elements_promotion',
			'action_button',
			'url'
		);
	}

	/**
	 * @return array
	 */
	private function get_action_button_content(): array {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			return \PageSathi\Core\Utils\Promotions\Local_License_Action::get();
		}

		$has_pro = Utils::has_pro();
		return $has_pro ? [
			'text' => __( 'Connect & Activate', 'pagesathi' ),
			'url' => admin_url( 'admin.php?page=pagesathi-license' ),
		] : [
			'text' => __( 'Upgrade Now', 'pagesathi' ),
			'url' => 'https://go.elementor.com/go-pro-%s',
		];
	}

	/**
	 * @return string
	 */
	private function get_promotion_url(): string {
		if ( class_exists( '\AppSathi_PageSathi_Activation', false ) ) {
			return \PageSathi\Core\Utils\Promotions\Local_License_Action::get()['url'];
		}

		return Utils::has_pro()
			? admin_url( 'admin.php?page=pagesathi-license' )
			: 'https://go.elementor.com/go-pro-%s';
	}

	/**
	 * @return array
	 */
	private function get_promotion_data(): array {
		return [
			/* translators: %s: Widget title. */
			'title' => __( '%s Widget', 'pagesathi' ),
			/* translators: %s: Widget title. */
			'content' => __(
				'Use %s widget and dozens more pro features to extend your toolbox and build sites faster and better.',
				'pagesathi'
			),
			'action_button' => $this->get_action_button_content(),
		];
	}
}
