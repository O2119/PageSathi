<?php

namespace PageSathi\Modules\AtomicWidgets\Database\Migrations;

use PageSathi\Core\Database\Base_Migration;

class Add_Capabilities extends Base_Migration {
	const ACCESS_STYLES_TAB = 'pagesathi_atomic_widgets_access_styles_tab';
	const EDIT_LOCAL_CSS_CLASS = 'pagesathi_atomic_widgets_edit_local_css_class';

	private bool $copy_legacy;

	public function __construct( bool $copy_legacy = false ) {
		$this->copy_legacy = $copy_legacy;
	}

	public function up() {
		if ( $this->copy_legacy ) {
			$this->copy_legacy_role_capabilities();
			return;
		}

		$capabilities = [
			self::ACCESS_STYLES_TAB    => [ 'administrator', 'editor', 'author', 'contributor', 'shop_manager' ],
			self::EDIT_LOCAL_CSS_CLASS => [ 'administrator', 'editor', 'author', 'contributor', 'shop_manager' ],
		];

		foreach ( $capabilities as $cap => $roles ) {
			foreach ( $roles as $role_name ) {
				$role = get_role( $role_name );

				if ( $role ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	private function copy_legacy_role_capabilities(): void {
		$capabilities = [
			'elementor_atomic_widgets_access_styles_tab' => self::ACCESS_STYLES_TAB,
			'elementor_atomic_widgets_edit_local_css_class' => self::EDIT_LOCAL_CSS_CLASS,
		];

		$roles = wp_roles();
		foreach ( array_keys( $roles->get_names() ) as $name ) {
			$role = $roles->get_role( $name );
			foreach ( $capabilities as $legacy => $current ) {
				if ( array_key_exists( $legacy, $role->capabilities ) &&
					! array_key_exists( $current, $role->capabilities ) ) {
					$role->add_cap( $current, (bool) $role->capabilities[ $legacy ] );
				}
			}
		}
	}
}
