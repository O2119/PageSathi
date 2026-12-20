<?php
namespace PageSathi\Modules\KitElementsDefaults\ImportExportCustomization\Runners;

use PageSathi\Modules\KitElementsDefaults\ImportExportCustomization\Import_Export_Customization;
use PageSathi\Plugin;
use PageSathi\Core\Utils\Collection;
use PageSathi\Modules\KitElementsDefaults\Module;
use PageSathi\Modules\KitElementsDefaults\Utils\Settings_Sanitizer;
use PageSathi\App\Modules\ImportExportCustomization\Runners\Export\Export_Runner_Base;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Export extends Export_Runner_Base {
	public static function get_name(): string {
		return 'elements-default-values';
	}

	public function should_export( array $data ) {
		// Together with site-settings.
		return (
			isset( $data['include'] ) &&
			in_array( 'settings', $data['include'], true )
		);
	}

	public function export( array $data ) {
		$kit = Plugin::$instance->kits_manager->get_active_kit();

		if ( ! $kit ) {
			return [
				'manifest' => [],
				'files' => [],
			];
		}

		$default_values = Module::get_default_values( $kit );

		if ( ! $default_values ) {
			return [
				'manifest' => [],
				'files' => [],
			];
		}

		$sanitizer = new Settings_Sanitizer(
			Plugin::$instance->elements_manager,
			array_keys( Plugin::$instance->widgets_manager->get_widget_types() )
		);

		$default_values = ( new Collection( $default_values ) )
			->map( function ( $settings, $type ) use ( $sanitizer, $kit ) {
				return $sanitizer
					->for( $type )
					->using( $settings )
					->remove_invalid_settings()
					->kses_deep()
					->prepare_for_export( $kit )
					->get();
			} )
			->all();

		return [
			'files' => [
				'path' => Import_Export_Customization::FILE_NAME,
				'data' => $default_values,
			],
			'manifest' => [],
		];
	}
}
