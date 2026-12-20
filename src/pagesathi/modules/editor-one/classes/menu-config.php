<?php

namespace PageSathi\Modules\EditorOne\Classes;

use PageSathi\TemplateLibrary\Source_Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Menu_Config {
	const PAGESATHI_MENU_SLUG = 'pagesathi-dashboard';
	const PAGESATHI_HOME_MENU_SLUG = 'pagesathi-home';
	const EDITOR_MENU_SLUG = 'pagesathi-editor';
	const TEMPLATES_GROUP_ID = 'pagesathi-editor-templates';
	const SETTINGS_GROUP_ID = 'pagesathi-editor-settings';
	const EDITOR_GROUP_ID = 'pagesathi-editor-items';
	const CUSTOM_ELEMENTS_GROUP_ID = 'pagesathi-editor-custom-elements';
	const SYSTEM_GROUP_ID = 'pagesathi-editor-system';
	const THIRD_PARTY_GROUP_ID = 'pagesathi-editor-third-party';
	const LEGACY_TEMPLATES_SLUG = Source_Local::ADMIN_MENU_SLUG;
	const CAPABILITY_EDIT_POSTS = 'edit_posts';
	const CAPABILITY_MANAGE_OPTIONS = 'manage_options';
	const MENU_POSITION = 58.5;
	public static function get_excluded_level4_slugs(): array {
		// add new which is automatically added to templates and categories
		$default_slugs = [
			Source_Local::ADMIN_CATEGORY_MENU_SLUG,
		];

		return apply_filters( 'pagesathi/editor-one/menu/excluded_level4_slugs', $default_slugs );
	}

	public static function get_excluded_level3_slugs(): array {
		// PageSathi Pro slugs
		$default_slugs = [
			'pagesathi-site-editor',
			'pagesathi-pro-notes-proxy',
			self::EDITOR_MENU_SLUG,
		];

		return apply_filters( 'pagesathi/editor-one/menu/excluded_level3_slugs', $default_slugs );
	}

	public static function get_excluded_flyout_menu_level3_slugs(): array {
		$default_slugs = [
			'e-form-submissions',
		];

		return apply_filters( 'pagesathi/editor-one/menu/excluded_flyout_menu_level3_slugs', $default_slugs );
	}


	public static function get_legacy_slug_mapping(): array {
		$default_mapping = [
			self::LEGACY_TEMPLATES_SLUG => self::TEMPLATES_GROUP_ID,
		];

		return apply_filters( 'pagesathi/editor-one/menu/legacy_slug_mapping', $default_mapping );
	}

	public static function get_legacy_pro_mapping(): array {
		$default_mapping = [
			'pagesathi-license' => [ 'group' => self::SYSTEM_GROUP_ID ],
			'e-form-submissions' => [ 'group' => self::EDITOR_GROUP_ID ],
			'edit.php?post_type=pagesathi_font' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Fonts', 'pagesathi' ),
			],
			'edit.php?post_type=pagesathi_icons' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Icons', 'pagesathi' ),
			],
			'edit.php?post_type=pagesathi_snippet' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Code', 'pagesathi' ),
			],
			'e-custom-fonts' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Fonts', 'pagesathi' ),
			],
			'e-custom-icons' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Icons', 'pagesathi' ),
			],
			'pagesathi-custom-code' => [
				'group' => self::CUSTOM_ELEMENTS_GROUP_ID,
				'label' => __( 'Code', 'pagesathi' ),
			],
		];

		return apply_filters( 'pagesathi/editor-one/menu/legacy_pro_mapping', $default_mapping );
	}

	public static function get_attribute_mapping(): array {
		$default_mapping = [
			'e-form-submissions' => [
				'position' => 70,
				'icon' => 'send',
			],
			'pagesathi-mcp' => [
				'position' => 25,
				'icon' => 'extension',
			],
		];

		return apply_filters( 'pagesathi/editor-one/menu/position_mapping', $default_mapping );
	}

	public static function get_custom_code_url(): string {
		$pro_custom_code_cpt = 'pagesathi_snippet';

		if ( post_type_exists( $pro_custom_code_cpt ) ) {
			$default_url = admin_url( 'edit.php?post_type=' . $pro_custom_code_cpt );
		} else {
			$default_url = admin_url( 'admin.php?page=pagesathi-custom-code' );
		}

		return apply_filters( 'pagesathi/editor-one/menu/custom_code_url', $default_url );
	}

	public static function get_pagesathi_home_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGESATHI_MENU_SLUG );
	}

	public static function get_pagesathi_post_types(): array {
		$default_values = [
			'pagesathi_icons' => [
				'menu_slug' => 'pagesathi-custom-elements',
				'child_slug' => 'edit.php?post_type=pagesathi_icons',
			],
			'pagesathi_font' => [
				'menu_slug' => 'pagesathi-custom-elements',
				'child_slug' => 'edit.php?post_type=pagesathi_font',
			],
			'pagesathi_snippet' => [
				'menu_slug' => 'pagesathi-custom-elements',
				'child_slug' => 'edit.php?post_type=pagesathi_snippet',
			],
		];

		return apply_filters( 'pagesathi/editor-one/menu/pagesathi_post_types', $default_values );
	}
}
