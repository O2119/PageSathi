<?php

namespace PageSathi\Modules\AtomicWidgets\OptIn;

use PageSathi\Core\Common\Modules\Ajax\Module as Ajax;
use PageSathi\Core\Experiments\Exceptions\Dependency_Exception;
use PageSathi\Core\Experiments\Manager as Experiments_Manager;
use PageSathi\Modules\AtomicWidgets\Module as AtomicWidgetsModule;
use PageSathi\Plugin;

class Opt_In {
	const EXPERIMENT_NAME = 'e_opt_in_v4';

	const OPT_IN_CLICKED_OPTION = 'pagesathi_v4_opt_in_clicked';

	const OPT_IN_FEATURES = [
		self::EXPERIMENT_NAME,
		'container',
		AtomicWidgetsModule::EXPERIMENT_NAME,
	];

	const OPT_OUT_FEATURES = [
		self::EXPERIMENT_NAME,
		AtomicWidgetsModule::EXPERIMENT_NAME,
	];


	public static function has_clicked_opt_in(): bool {
		return (bool) get_option( self::OPT_IN_CLICKED_OPTION, get_option( 'elementor_v4_opt_in_clicked', false ) );
	}

	public function init() {
		$this->register_feature();

		add_action( 'pagesathi/ajax/register_actions', fn( Ajax $ajax ) => $this->add_ajax_actions( $ajax ) );
		add_action( 'rest_api_init', fn() => $this->register_routes() );
	}

	private function register_feature() {
		Plugin::$instance->experiments->add_feature([
			'name' => self::EXPERIMENT_NAME,
			'title' => esc_html__( 'Editor V4', 'pagesathi' ),
			'description' => esc_html__( 'Enable Editor V4.', 'pagesathi' ),
			'hidden' => true,
			'default' => Experiments_Manager::STATE_INACTIVE,
			'release_status' => Experiments_Manager::RELEASE_STATUS_ALPHA,
			'new_site' => [
				'default_active' => true,
				'minimum_installation_version' => '4.0.0',
			],
		]);
	}

	public function opt_out_v4() {
		foreach ( self::OPT_OUT_FEATURES as $feature ) {
			Plugin::$instance->experiments->set_feature_state( $feature, Experiments_Manager::STATE_INACTIVE );
		}
	}

	public function opt_in_v4() {
		foreach ( self::OPT_IN_FEATURES as $feature ) {
			Plugin::$instance->experiments->set_feature_state( $feature, Experiments_Manager::STATE_ACTIVE );
		}

		update_option( self::OPT_IN_CLICKED_OPTION, true );
	}

	public function ajax_opt_out_v4() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'Permission denied' );
		}

		$this->opt_out_v4();
	}

	public function ajax_opt_in_v4() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'Permission denied' );
		}

		$this->opt_in_v4();
	}

	private function add_ajax_actions( Ajax $ajax ) {
		$ajax->register_ajax_action( 'editor_v4_opt_in', fn() => $this->ajax_opt_in_v4() );
		$ajax->register_ajax_action( 'editor_v4_opt_out', fn() => $this->ajax_opt_out_v4() );
	}

	private function handle_rest_opt_in_v4() {
		try {
			$this->ajax_opt_in_v4();
		} catch ( \Exception $e ) {
			$status = $e instanceof Dependency_Exception ? \WP_Http::CONFLICT : \WP_Http::INTERNAL_SERVER_ERROR;

			return new \WP_Error( 'opt_in_v4_failed', $e->getMessage(), [ 'status' => $status ] );
		}

		return new \WP_REST_Response( [
			'success' => true,
		], 200 );
	}

	private function register_routes() {
		register_rest_route( 'pagesathi/v1', '/operations/opt-in-v4', [
			'methods' => 'POST',
			'callback' => fn() => $this->handle_rest_opt_in_v4(),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
		] );
	}
}
