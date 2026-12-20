<?php
namespace PageSathi\Modules\ElementCache;

use PageSathi\Controls_Manager;
use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Experiments\Manager as ExperimentsManager;
use PageSathi\Element_Base;
use PageSathi\Plugin;
use PageSathi\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	const OPTION_UNIQUE_ID = '_pagesathi_element_cache_unique_id';
	private const LEGACY_OPTION_UNIQUE_ID = '_elementor_element_cache_unique_id';

	public const TTL_OPTION = 'pagesathi_element_cache_ttl';

	public static function get_cache_duration() {
		$value = get_option( self::TTL_OPTION, null );
		return null === $value ? get_option( 'elementor_element_cache_ttl', '24' ) : $value;
	}

	public function get_name() {
		return 'element-cache';
	}

	public function __construct() {
		parent::__construct();

		$this->register_shortcode();

		add_filter( 'pagesathi/element_cache/unique_id', [ $this, 'get_unique_id' ] );

		$this->add_advanced_tab_actions();

		if ( is_admin() ) {
			add_action( 'pagesathi/admin/after_create_settings/' . Settings::PAGE_ID, [ $this, 'register_admin_fields' ], 100 );
		}
	}

	public function get_unique_id() {
		$unique_id = get_option( static::OPTION_UNIQUE_ID, null ) ?? get_option( self::LEGACY_OPTION_UNIQUE_ID );

		if ( ! $unique_id ) {
			$unique_id = md5( uniqid( wp_generate_password() ) );
			update_option( static::OPTION_UNIQUE_ID, $unique_id );
		}

		return $unique_id;
	}

	private function register_shortcode() {
		$render = function ( $atts ) {
			if ( empty( $atts['data'] ) ) {
				return '';
			}

			if ( empty( $atts['k'] ) || $atts['k'] !== $this->get_unique_id() ) {
				return '';
			}

			$widget_data = json_decode( base64_decode( $atts['data'] ), true );

			if ( empty( $widget_data ) || ! is_array( $widget_data ) ) {
				return '';
			}

			ob_start();

			$element = Plugin::$instance->elements_manager->create_element_instance( $widget_data );

			if ( $element ) {
				$element->print_element();
			}

			return ob_get_clean();
		};

		add_shortcode( 'pagesathi-element', $render );
		// Previously cached documents can contain the original shortcode.
		if ( ! pagesathi_isolate_builders() && ! shortcode_exists( 'elementor-element' ) ) {
			add_shortcode( 'elementor-element', $render );
		}
	}

	private function add_advanced_tab_actions() {
		$hooks = [
			'pagesathi/element/common/_section_style/after_section_end' => '_css_classes', // Widgets
		];

		foreach ( $hooks as $hook => $injection_position ) {
			add_action(
				$hook,
				function( $element, $args ) use ( $injection_position ) {
					$this->add_control_to_advanced_tab( $element, $args, $injection_position );
				},
				10,
				2
			);
		}
	}

	private function add_control_to_advanced_tab( Element_Base $element, $args, $injection_position ) {
		$element->start_injection(
			[
				'of' => $injection_position,
			]
		);

		$control_data = [
			'label' => esc_html__( 'Cache Settings', 'pagesathi' ),
			'type' => Controls_Manager::SELECT,
			'default' => '',
			'options' => [
				'' => esc_html__( 'Default', 'pagesathi' ),
				'yes' => esc_html__( 'Inactive', 'pagesathi' ),
				'no' => esc_html__( 'Active', 'pagesathi' ),
			],
		];

		$element->add_control( '_element_cache', $control_data );

		$element->end_injection();
	}

	public function register_admin_fields( Settings $settings ) {
		$settings->add_field(
			Settings::TAB_PERFORMANCE,
			Settings::TAB_PERFORMANCE,
			'element_cache_ttl',
			[
				'full_field_id' => self::TTL_OPTION,
				'label' => esc_html__( 'Element Cache', 'pagesathi' ),
				'field_args' => [
					'class' => 'pagesathi-element-cache-ttl',
					'type' => 'select',
					'std' => self::get_cache_duration(),
					'options' => [
						'disable' => esc_html__( 'Disable', 'pagesathi' ),
						'1' => esc_html__( '1 Hour', 'pagesathi' ),
						'6' => esc_html__( '6 Hours', 'pagesathi' ),
						'12' => esc_html__( '12 Hours', 'pagesathi' ),
						'24' => esc_html__( '1 Day', 'pagesathi' ),
						'72' => esc_html__( '3 Days', 'pagesathi' ),
						'168' => esc_html__( '1 Week', 'pagesathi' ),
						'336' => esc_html__( '2 Weeks', 'pagesathi' ),
						'720' => esc_html__( '1 Month', 'pagesathi' ),
						'8760' => esc_html__( '1 Year', 'pagesathi' ),
					],
					'desc' => esc_html__( 'Specify the duration for which data is stored in the cache. Elements caching speeds up loading by serving pre-rendered copies of elements, rather than rendering them fresh each time. This control ensures efficient performance and up-to-date content.', 'pagesathi' ),
				],
			]
		);
	}
}
