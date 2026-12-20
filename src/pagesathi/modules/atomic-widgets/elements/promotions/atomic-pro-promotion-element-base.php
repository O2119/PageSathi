<?php

namespace PageSathi\Modules\AtomicWidgets\Elements\Promotions;

use PageSathi\Modules\AtomicWidgets\Elements\Base\Atomic_Element_Base;
use PageSathi\Modules\AtomicWidgets\Elements\Base\Has_Element_Template;
use PageSathi\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use PageSathi\Modules\AtomicWidgets\Styles\Style_Definition;
use PageSathi\Modules\AtomicWidgets\Styles\Style_Variant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Atomic_Pro_Promotion_Element_Base extends Atomic_Element_Base {
	use Has_Element_Template {
		get_initial_config as private get_template_initial_config;
		build_template_context as private build_promotion_template_context;
	}
	use Preserves_Children_Subtree;

	const BASE_STYLE_KEY = 'base';

	public static function get_pagesathi_license_management_settings(): array {
		$settings = [ 'canManage' => false, 'url' => '', 'adminUrl' => admin_url() ];
		if ( ! current_user_can( 'manage_options' ) ) {
			return $settings;
		}

		$common = \PageSathi\Plugin::$instance->common ?? null;
		if ( ! $common instanceof \PageSathi\Core\Common\App ) {
			return $settings;
		}

		$management = $common->get_settings( 'licenseManagement' );
		if ( ! is_array( $management ) || true !== ( $management['canManage'] ?? false ) || admin_url( 'admin.php?page=pagesathi-license' ) !== ( $management['url'] ?? null ) ) {
			return $settings;
		}

		$settings['canManage'] = true;
		$settings['url'] = $management['url'];
		return $settings;
	}

	public function get_initial_config() {
		$config = $this->get_template_initial_config();
		$config['pagesathi_license_management'] = self::get_pagesathi_license_management_settings();
		return $config;
	}

	protected function build_template_context(): array {
		$context = $this->build_promotion_template_context();
		$context['pagesathi_license_management'] = self::get_pagesathi_license_management_settings();
		return $context;
	}

	public function __construct( $data = [], $args = null ) {
		parent::__construct( $data, $args );
		$this->register_pro_promotion_meta();
	}

	protected function register_pro_promotion_meta(): void {
		$this->meta( 'is_container', true );
		$this->meta( 'is_pro_promotion', true );
		$this->meta( 'llm_support', false );

		if ( $this->uses_compound_container_meta() ) {
			$this->meta( 'is_compound', true );
		}
	}

	protected function uses_compound_container_meta(): bool {
		return false;
	}

	protected function define_atomic_controls(): array {
		return [];
	}

	protected function define_base_styles(): array {
		return [
			static::BASE_STYLE_KEY => Style_Definition::make()
				->add_variant(
					Style_Variant::make()
						->add_prop( 'display', String_Prop_Type::generate( 'block' ) )
				),
		];
	}

	protected function should_show_in_panel() {
		return false;
	}

	protected function should_print_empty() {
		return false;
	}

	public function print_content() {
	}
}
