<?php

namespace PageSathi\Modules\AtomicOptIn;

use PageSathi\Core\Isolation\PageSathi_Adapter;
use PageSathi\Core\Isolation\PageSathi_Adapter_Interface;
use PageSathi\Core\Utils\Assets_Config_Provider;
use PageSathi\Modules\AtomicWidgets\OptIn\Opt_In as Atomic_Widgets_Opt_In;
use PageSathi\Modules\EditorCounter\Module as PageSathi_Counter;
use PageSathi\Core\Upgrade\Manager as Upgrade_Manager;
use PageSathi\Utils;

class WelcomeScreen {
	const PACKAGE_NAME = 'v4-activation-modal';

	private PageSathi_Adapter_Interface $pagesathi_adapter;

	public function __construct() {
		$this->pagesathi_adapter = new PageSathi_Adapter();
	}

	public function init() {
		add_action( 'pagesathi/editor/before_enqueue_scripts', [ $this, 'maybe_enqueue_welcome_popover' ] );
	}

	public function maybe_enqueue_welcome_popover(): void {
		if ( ! $this->was_opt_in_clicked() ) {
			return;
		}

		if ( $this->is_first_or_second_editor_visit() ) {
			return;
		}

		if ( $this->has_welcome_popover_been_displayed() ) {
			return;
		}

		if ( Upgrade_Manager::is_new_installation() ) {
			return;
		}

		$this->register_package();
		wp_enqueue_script( 'pagesathi-v2-' . self::PACKAGE_NAME );
		wp_set_script_translations( 'pagesathi-v2-' . self::PACKAGE_NAME, 'pagesathi' );
		$this->set_welcome_popover_as_displayed();
	}

	private function was_opt_in_clicked(): bool {
		return Atomic_Widgets_Opt_In::has_clicked_opt_in();
	}

	private function is_first_or_second_editor_visit(): bool {
		if ( ! $this->pagesathi_adapter ) {
			return false;
		}

		$editor_visit_count = $this->pagesathi_adapter->get_count( PageSathi_Counter::EDITOR_COUNTER_KEY );
		return $editor_visit_count < 3;
	}

	private function has_welcome_popover_been_displayed(): bool {
		return get_user_meta( $this->get_current_user_id(), Module::WELCOME_POPOVER_DISPLAYED_OPTION, true );
	}

	private function set_welcome_popover_as_displayed(): void {
		update_user_meta( $this->get_current_user_id(), Module::WELCOME_POPOVER_DISPLAYED_OPTION, true );
	}

	private function register_package(): void {
		$min_suffix = Utils::is_script_debug() ? '' : '.min';
		$package = self::PACKAGE_NAME;

		$assets_config_provider = ( new Assets_Config_Provider() )
			->set_path_resolver( function ( $name ) {
				return PAGESATHI_ASSETS_PATH . "js/packages/{$name}/{$name}.asset.php";
			} );

		$config = $assets_config_provider->load( $package )->get( $package );

		if ( ! $config ) {
			return;
		}

		wp_register_script(
			$config['handle'],
			PAGESATHI_ASSETS_URL . "js/packages/{$package}/{$package}{$min_suffix}.js",
			$config['deps'],
			PAGESATHI_VERSION,
			true
		);
	}

	private function get_current_user_id(): int {
		$current_user = wp_get_current_user();
		return $current_user->ID ?? 0;
	}
}
