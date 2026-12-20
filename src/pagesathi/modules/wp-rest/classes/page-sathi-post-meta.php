<?php

namespace PageSathi\Modules\WpRest\Classes;

use PageSathi\Modules\AtomicWidgets\PropTypes\Attributes_Prop_Type;
use PageSathi\Modules\AtomicWidgets\PropTypes\Link_Prop_Type;
use PageSathi\Modules\AtomicWidgets\PropTypes\Url_Prop_Type;
use PageSathi\Core\Settings\Page\Manager as PageSettingsManager;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class PageSathi_Post_Meta {

	public function register(): void {
		$post_types = get_post_types_by_support( 'pagesathi' );

		foreach ( $post_types as $post_type ) {
			$this->register_edit_mode_meta( $post_type );
			$this->register_template_type_meta( $post_type );
			$this->register_pagesathi_data_meta( $post_type );
			$this->register_page_settings_meta( $post_type );

			if ( Utils::has_pro() ) {
				$this->register_conditions_meta( $post_type );
			}
		}
	}

	private function register_edit_mode_meta( string $post_type ): void {
		register_meta( 'post', '_pagesathi_edit_mode', [
			'single' => true,
			'object_subtype' => $post_type,
			'show_in_rest' => [
				'schema' => [
					'title' => 'PageSathi edit mode',
					'description' => 'PageSathi edit mode, `builder` is required for PageSathi editing',
					'type' => 'string',
					'enum' => [ '', 'builder' ],
					'default' => '',
					'context' => [ 'edit' ],
				],
			],
			'auth_callback' => [ $this, 'check_edit_permission' ],
		]);
	}

	private function register_template_type_meta( string $post_type ): void {
		$document_types = Plugin::$instance->documents->get_document_types();

		register_meta( 'post', \PageSathi\Core\Base\Document::TYPE_META_KEY, [
			'single' => true,
			'object_subtype' => $post_type,
			'show_in_rest' => [
				'schema' => [
					'title' => 'PageSathi template type',
					'description' => 'PageSathi document type',
					'type' => 'string',
					'enum' => array_merge( array_keys( $document_types ), [ '' ] ),
					'default' => '',
					'context' => [ 'edit' ],
				],
			],
			'auth_callback' => [ $this, 'check_edit_permission' ],
		]);
	}

	private function register_pagesathi_data_meta( string $post_type ): void {
		register_meta( 'post', '_pagesathi_data', [
			'single' => true,
			'object_subtype' => $post_type,
			'show_in_rest' => [
				'schema' => [
					'title' => 'PageSathi data',
					'description' => 'PageSathi JSON as a string',
					'type' => 'string',
					'default' => '',
					'context' => [ 'edit' ],
				],
			],
			'auth_callback' => [ $this, 'check_edit_permission' ],
			'sanitize_callback' => [ $this, 'sanitize_pagesathi_data' ],
		]);
	}

	public function sanitize_pagesathi_data( $value ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}

		if ( ! is_string( $value ) ) {
			return $this->sanitize_stored_links( Utils::kses_post_deep( $value ) );
		}

		$pagesathi_data = json_decode( $value, true );

		if ( JSON_ERROR_NONE !== json_last_error() || empty( $pagesathi_data ) ) {
			// Not valid PageSathi JSON (or empty): treat the whole string as HTML to be safe.
			return wp_kses_post( $value );
		}

		$pagesathi_data = Utils::kses_post_deep( $pagesathi_data );
		$pagesathi_data = $this->sanitize_stored_links( $pagesathi_data );
		$pagesathi_data = $this->sanitize_custom_attributes( $pagesathi_data );

		return wp_json_encode( $pagesathi_data );
	}

	private function sanitize_stored_links( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		if ( Link_Prop_Type::get_key() === ( $data['$$type'] ?? null ) && isset( $data['value']['destination'] ) ) {
			$data['value']['destination'] = $this->sanitize_link_destination( $data['value']['destination'] );
		}

		foreach ( $data as $key => $item ) {
			if ( is_array( $item ) ) {
				$data[ $key ] = $this->sanitize_stored_links( $item );
			}
		}

		return $data;
	}

	private function sanitize_link_destination( $destination ) {
		if ( is_string( $destination ) && ! is_numeric( $destination ) ) {
			return esc_url_raw( $destination );
		}

		if ( Url_Prop_Type::get_key() === ( $destination['$$type'] ?? null ) && is_string( $destination['value'] ?? null ) ) {
			return Url_Prop_Type::make()->sanitize( $destination );
		}

		return $destination;
	}

	private function sanitize_custom_attributes( array $elements ): array {
		$attributes_key = Attributes_Prop_Type::get_key();
		$attributes_prop_type = Attributes_Prop_Type::make();

		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( isset( $element['settings'][ $attributes_key ] ) ) {
				$attributes = $element['settings'][ $attributes_key ];

				if ( $attributes_prop_type->validate( $attributes ) ) {
					$elements[ $index ]['settings'][ $attributes_key ] = $attributes_prop_type->sanitize( $attributes );
				} else {
					unset( $elements[ $index ]['settings'][ $attributes_key ] );
				}
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$elements[ $index ]['elements'] = $this->sanitize_custom_attributes( $element['elements'] );
			}
		}

		return $elements;
	}

	private function register_page_settings_meta( string $post_type ): void {
		register_meta( 'post', PageSettingsManager::META_KEY, [
			'single' => true,
			'object_subtype' => $post_type,
			'type' => 'object',
			'show_in_rest' => [
				'schema' => [
					'title' => 'PageSathi page settings',
					'description' => 'PageSathi page level settings',
					'type' => 'object',
					'properties' => [
						'hide_title' => [
							'type' => 'string',
							'enum' => [ 'yes', 'no' ],
							'default' => '',
						],
					],
					'default' => '{}',
					'additionalProperties' => true,
					'context' => [ 'edit' ],
				],
			],
			'auth_callback' => [ $this, 'check_edit_permission' ],
			'sanitize_callback' => [ $this, 'sanitize_page_settings' ],
		]);
	}

	public function sanitize_page_settings( $value ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $value;
		}

		return Utils::kses_post_deep( $value );
	}

	private function register_conditions_meta( string $post_type ): void {
		register_meta( 'post', '_pagesathi_conditions', [
			'object_subtype' => $post_type,
			'type' => 'object',
			'title' => 'PageSathi conditions',
			'description' => 'PageSathi conditions',
			'single' => true,
			'show_in_rest' => [
				'schema' => [
					'description' => 'PageSathi conditions',
					'type' => 'array',
					'additionalProperties' => true,
					'default' => [],
					'context' => [ 'edit' ],
				],
			],
			'auth_callback' => [ $this, 'check_edit_permission' ],
		]);
	}

	/**
	 * Check if current user has permission to edit the specific post with pagesathi
	 *
	 * @param bool   $allowed Whether the user can add the post meta. Default false.
	 * @param string $meta_key The meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 * @since 3.27.0
	 */
	public function check_edit_permission( bool $allowed, string $meta_key, int $post_id ): bool {
		$document = Plugin::$instance->documents->get( $post_id );

		return $document && $document->is_editable_by_current_user();
	}
}
