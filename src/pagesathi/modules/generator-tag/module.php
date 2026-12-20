<?php
namespace PageSathi\Modules\GeneratorTag;

use PageSathi\Plugin;
use PageSathi\Settings;
use PageSathi\Core\Base\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	public const OPTION = 'pagesathi_meta_generator_tag';

	private static function is_hidden(): bool {
		$value = get_option( self::OPTION, null );
		if ( null === $value ) {
			$value = get_option( 'elementor_meta_generator_tag', '' );
		}
		return '1' === $value;
	}

	public function get_name() {
		return 'generator-tag';
	}

	public function __construct() {
		parent::__construct();

		add_action( 'wp_head', [ $this, 'render_generator_tag' ] );
		add_action( 'pagesathi/admin/after_create_settings/' . Settings::PAGE_ID, [ $this, 'register_admin_settings' ], 100 );
	}

	public function render_generator_tag() {
		if ( self::is_hidden() ) {
			return;
		}

		$generator_content = $this->get_generator_content();

		echo '<meta name="generator" content="' . esc_attr( $generator_content ) . '">' . PHP_EOL;
	}

	private function get_generator_content(): string {
		$active_features = $this->get_active_features();
		$settings = $this->get_generator_tag_settings();
		$capabilities = $this->get_generator_tag_capabilities();

		$tags = [
			'PageSathi ' . PAGESATHI_VERSION . ' by appsathi.com',
		];

		if ( ! empty( $active_features ) ) {
			$tags[] = 'features: ' . implode( ', ', $active_features );
		}

		if ( ! empty( $settings ) ) {
			$tags[] = 'settings: ' . implode( ', ', $settings );
		}

		if ( '' !== $capabilities ) {
			$tags[] = 'capabilities: ' . $capabilities;
		}

		return implode( '; ', $tags );
	}

	private function get_active_features(): array {
		$active_features = [];

		foreach ( Plugin::$instance->experiments->get_active_features() as $feature_slug => $feature ) {
			if ( isset( $feature['generator_tag'] ) && $feature['generator_tag'] ) {
				$active_features[] = $feature_slug;
			}
		}

		return $active_features;
	}

	private function get_generator_tag_settings(): array {
		return apply_filters( 'pagesathi/generator_tag/settings', [] );
	}

	private function get_generator_tag_capabilities(): string {
		$value = apply_filters( 'pagesathi/generator_tag/capabilities', '' );

		return is_string( $value ) ? $value : '';
	}

	public function register_admin_settings( Settings $settings ) {
		$settings->add_field(
			Settings::TAB_ADVANCED,
			Settings::TAB_ADVANCED,
			'meta_generator_tag',
			[
				'full_field_id' => self::OPTION,
				'label' => esc_html__( 'Generator Tag', 'pagesathi' ),
				'field_args' => [
					'type' => 'select',
					'std' => self::is_hidden() ? '1' : '',
					'options' => [
						'' => esc_html__( 'Enable', 'pagesathi' ),
						'1' => esc_html__( 'Disable', 'pagesathi' ),
					],
					'desc' => esc_html__( 'A generator tag is a meta element that indicates the attributes used to create a webpage. It is used for analytical purposes.', 'pagesathi' ),
				],
			]
		);
	}
}
