<?php
namespace PageSathi\Modules\KitElementsDefaults;

use PageSathi\Core\Experiments\Manager as Experiments_Manager;
use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Modules\KitElementsDefaults\Data\Controller;
use PageSathi\Plugin;
use PageSathi\Modules\KitElementsDefaults\ImportExport\Import_Export;
use PageSathi\Modules\KitElementsDefaults\ImportExportCustomization\Import_Export_Customization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	const META_KEY = '_pagesathi_elements_default_values';
	private const LEGACY_META_KEY = '_elementor_elements_default_values';

	public static function get_default_values( $kit ) {
		$post_id = $kit->get_post()->ID;
		$key = metadata_exists( 'post', $post_id, self::META_KEY ) ? self::META_KEY : self::LEGACY_META_KEY;
		return $kit->get_json_meta( $key );
	}

	public function get_name() {
		return 'kit-elements-defaults';
	}

	private function enqueue_scripts() {
		wp_enqueue_script(
			'pagesathi-kit-elements-defaults-editor',
			$this->get_js_assets_url( 'kit-elements-defaults-editor' ),
			[
				'pagesathi-common',
				'pagesathi-editor-modules',
				'pagesathi-editor-document',
				'wp-i18n',
			],
			PAGESATHI_VERSION,
			true
		);

		wp_set_script_translations( 'pagesathi-kit-elements-defaults-editor', 'pagesathi' );
	}

	public function __construct() {
		parent::__construct();

		add_action( 'pagesathi/editor/before_enqueue_scripts', function () {
			$this->enqueue_scripts();
		} );

		Plugin::$instance->data_manager_v2->register_controller( new Controller() );

		( new Usage() )->register();

		if ( is_admin() ) {
			( new Import_Export() )->register();
			( new Import_Export_Customization() )->register();
		}
	}
}
