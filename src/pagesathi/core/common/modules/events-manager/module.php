<?php

namespace PageSathi\Core\Common\Modules\EventsManager;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Experiments\Manager as Experiments_Manager;
use PageSathi\Modules\EditorOne\Classes\Menu_Data_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule {

	const EXPERIMENT_NAME = 'editor_events';
	const DEFAULT_SESSION_RECORDING_PERCENT = 0;

	public function get_name() {
		return 'events-manager';
	}

	/** Keep the shape expected by editor components without collecting identifiers. */
	public static function get_editor_events_config() {
		return [
			'can_send_events' => false,
			'debug' => false,
			'token' => '',
			'proxy_api_host' => '',
			'proxy_lib_base_path' => '',
			'flags_enabled' => false,
			'session_recording_percent' => self::DEFAULT_SESSION_RECORDING_PERCENT,
			'menuEventIds' => Menu_Data_Provider::instance()->get_event_ids_by_slug(),
		];
	}

	public static function dispatch_event( string $event_name, array $properties = [] ): void {
		// Editor integrations may still call this entry point.
	}

	public static function get_experimental_data(): array {
		return [
			'name' => static::EXPERIMENT_NAME,
			'title' => esc_html__( 'PageSathi Editor Events', 'pagesathi' ),
			'description' => esc_html__( 'Editor events processing', 'pagesathi' ),
			'hidden' => true,
			'release_status' => Experiments_Manager::RELEASE_STATUS_ALPHA,
			'default' => Experiments_Manager::STATE_INACTIVE,
			'new_site' => [
				'default_active' => false,
				'minimum_installation_version' => '3.32.0',
			],
		];
	}

	public static function get_mixpanel_api_host() {
		return false;
	}

	public static function get_mixpanel_lib_host() {
		return false;
	}
}
