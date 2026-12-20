<?php

namespace PageSathi\Modules\AtomicWidgets\Elements\Atomic_Carousel;

use PageSathi\Modules\AtomicWidgets\Elements\Base\Html_Tag_Computer;
use PageSathi\Modules\AtomicWidgets\Elements\Promotions\Atomic_Pro_Promotion_Element_Base;
use PageSathi\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Carousel_Promotion extends Atomic_Pro_Promotion_Element_Base {

	const MODAL_UPGRADE_URL = 'admin.php?page=pagesathi-license';

	public static function get_type() {
		return 'e-carousel';
	}

	public static function get_element_type(): string {
		return self::get_type();
	}

	public function get_title() {
		return esc_html__( 'Carousel', 'pagesathi' );
	}

	public function get_icon() {
		return 'eicon-nested-carousel';
	}

	public static function get_computed_html_tag( array $settings ): string {
		return Html_Tag_Computer::compute( $settings, 'div' );
	}

	protected static function define_props_schema(): array {
		return [
			'classes' => Classes_Prop_Type::make()
				->default( [] ),
		];
	}

	protected function get_templates(): array {
		return [
			'pagesathi/elements/carousel-promotion' => __DIR__ . '/carousel-promotion.html.twig',
		];
	}
}
