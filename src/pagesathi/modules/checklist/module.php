<?php

namespace PageSathi\Modules\Checklist;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Experiments\Manager as Experiments_Manager;
use PageSathi\Modules\EditorCounter\Module as PageSathi_Counter;
use PageSathi\Core\Isolation\Wordpress_Adapter;
use PageSathi\Core\Isolation\Wordpress_Adapter_Interface;
use PageSathi\Core\Isolation\PageSathi_Adapter;
use PageSathi\Core\Isolation\PageSathi_Adapter_Interface;
use PageSathi\Core\Isolation\PageSathi_Counter_Adapter_Interface;
use PageSathi\Plugin;
use PageSathi\Utils;
use PageSathi\Modules\Checklist\Data\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends BaseModule implements Checklist_Module_Interface {
	const EXPERIMENT_NAME = 'launchpad-checklist';
	const DB_OPTION_KEY = 'pagesathi_checklist';
	private const LEGACY_DB_OPTION_KEY = 'elementor_checklist';
	const VISIBILITY_SWITCH_ID = 'show_launchpad_checklist';
	const FIRST_CLOSED_CHECKLIST_IN_EDITOR = 'first_closed_checklist_in_editor';
	const LAST_OPENED_TIMESTAMP = 'last_opened_timestamp';
	const SHOULD_OPEN_IN_EDITOR = 'should_open_in_editor';
	const IS_POPUP_MINIMIZED_KEY = 'is_popup_minimized';

	private Steps_Manager $steps_manager;
	private Wordpress_Adapter_Interface $wordpress_adapter;
	private PageSathi_Adapter_Interface $pagesathi_adapter;
	private PageSathi_Counter_Adapter_Interface $counter_adapter;
	private $user_progress = null;

	/**
	 * @param ?Wordpress_Adapter_Interface $wordpress_adapter
	 * @param ?PageSathi_Adapter_Interface $pagesathi_adapter
	 *
	 * @return void
	 */
	public function __construct(
		?Wordpress_Adapter_Interface $wordpress_adapter = null,
		?PageSathi_Adapter_Interface $pagesathi_adapter = null
	) {
		$this->wordpress_adapter = $wordpress_adapter ?? new Wordpress_Adapter();
		$this->pagesathi_adapter = $pagesathi_adapter ?? new PageSathi_Adapter();

		parent::__construct();

		if ( ! Plugin::$instance->experiments->is_feature_active( self::EXPERIMENT_NAME ) ) {
			return;
		}

		$this->init_user_progress();

		Plugin::$instance->data_manager_v2->register_controller( new Controller() );
		$this->user_progress = $this->user_progress ?? $this->get_user_progress_from_db();
		$this->handle_checklist_visibility_with_kit();
		$this->steps_manager = new Steps_Manager( $this );

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->enqueue_editor_scripts();
	}

	/**
	 * Get the module name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'e-checklist';
	}

	public static function get_experimental_data(): array {
		return [
			'name' => self::EXPERIMENT_NAME,
			'title' => esc_html__( 'Launchpad Checklist', 'pagesathi' ),
			'description' => esc_html__( 'Launchpad Checklist feature to boost productivity and deliver your site faster', 'pagesathi' ),
			'hidden' => true,
			'default' => Experiments_Manager::STATE_INACTIVE,
			'release_status' => Experiments_Manager::RELEASE_STATUS_STABLE,
		];
	}

	/**
	 * Gets user's progress from db
	 *
	 * @return array {
	 *      @type bool $is_hidden
	 *      @type int $last_opened_timestamp
	 *      @type array $steps {
	 *          @type string $step_id => {
	 *              @type bool $is_marked_completed
	 *              @type bool $is_absolute_competed
	 *              @type bool $is_immutable_completed
	 *          }
	 *      }
	 *  }
	 */
	public function get_user_progress_from_db(): array {
		$db_progress = json_decode( $this->wordpress_adapter->get_option( self::DB_OPTION_KEY ), true );
		$db_progress = is_array( $db_progress ) ? $db_progress : [];

		$progress = array_merge( $this->get_default_user_progress(), $db_progress );

		$editor_visit_count = $this->pagesathi_adapter->get_count( PageSathi_Counter::EDITOR_COUNTER_KEY );
		$progress[ self::SHOULD_OPEN_IN_EDITOR ] = 2 === $editor_visit_count && ! $progress[ self::LAST_OPENED_TIMESTAMP ];

		return $progress;
	}

	/**
	 * Using the step's ID, get the progress of the step should it exist
	 *
	 * @param $step_id
	 *
	 * @return null|array {
	 *      @type bool $is_marked_completed
	 *      @type bool $is_completed
	 *  }
	 */
	public function get_step_progress( $step_id ): ?array {
		return $this->user_progress['steps'][ $step_id ] ?? null;
	}

	/**
	 * Update the progress of a step
	 *
	 * @param $step_id
	 * @param $step_progress
	 *
	 * @return void
	 */
	public function set_step_progress( $step_id, $step_progress ): void {
		$this->user_progress['steps'][ $step_id ] = $step_progress;
		$this->update_user_progress_in_db();
	}

	public function update_user_progress( $new_data ): void {
		$allowed_properties = [
			self::FIRST_CLOSED_CHECKLIST_IN_EDITOR => $new_data[ self::FIRST_CLOSED_CHECKLIST_IN_EDITOR ] ?? null,
			self::LAST_OPENED_TIMESTAMP => $new_data[ self::LAST_OPENED_TIMESTAMP ] ?? null,
			self::IS_POPUP_MINIMIZED_KEY => $new_data[ self::IS_POPUP_MINIMIZED_KEY ] ?? null,
		];

		foreach ( $allowed_properties as $key => $value ) {
			if ( null !== $value ) {
				$this->user_progress[ $key ] = $this->get_formatted_value( $key, $value );
			}
		}

		$this->update_user_progress_in_db();

		if ( isset( $new_data[ PageSathi_Counter::EDITOR_COUNTER_KEY ] ) ) {
			$this->pagesathi_adapter->set_count( PageSathi_Counter::EDITOR_COUNTER_KEY, $new_data[ PageSathi_Counter::EDITOR_COUNTER_KEY ] );
		}
	}

	/**
	 * @return Steps_Manager
	 */
	public function get_steps_manager(): Steps_Manager {
		return $this->steps_manager;
	}

	/**
	 * @return Wordpress_Adapter
	 */
	public function get_wordpress_adapter(): Wordpress_Adapter {
		return $this->wordpress_adapter;
	}

	/**
	 * @return PageSathi_Adapter
	 */
	public function get_pagesathi_adapter(): PageSathi_Adapter {
		return $this->pagesathi_adapter;
	}

	public function enqueue_editor_scripts(): void {
		add_action( 'pagesathi/editor/before_enqueue_scripts', function () {
			$min_suffix = Utils::is_script_debug() ? '' : '.min';

			wp_enqueue_script(
				$this->get_name(),
				PAGESATHI_ASSETS_URL . 'js/checklist' . $min_suffix . '.js',
				[
					'react',
					'react-dom',
					'pagesathi-common',
					'pagesathi-v2-ui',
					'pagesathi-v2-icons',
					'pagesathi-v2-editor-app-bar',
					'pagesathi-v2-editor-ui',
					'pagesathi-web-cli',
				],
				PAGESATHI_VERSION,
				true
			);

			wp_set_script_translations( $this->get_name(), 'pagesathi' );
		} );
	}

	public function is_preference_switch_on(): bool {
		if ( $this->should_switch_preferences_off() ) {
			return false;
		}

		$user_preferences = $this->wordpress_adapter->get_user_preferences( self::VISIBILITY_SWITCH_ID );

		return 'yes' === $user_preferences || $this->wordpress_adapter->is_new_installation();
	}

	public function should_switch_preferences_off(): bool {
		return ! $this->pagesathi_adapter->is_active_kit_default() && ! $this->user_progress[ self::LAST_OPENED_TIMESTAMP ] && ! $this->pagesathi_adapter->get_count( PageSathi_Counter::EDITOR_COUNTER_KEY );
	}

	private function init_user_progress(): void {
		if ( false !== $this->wordpress_adapter->get_option( self::DB_OPTION_KEY ) ) {
			return;
		}

		$progress = \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state()
			? $this->wordpress_adapter->get_option( self::LEGACY_DB_OPTION_KEY )
			: false;
		if ( ! is_string( $progress ) || ! is_array( json_decode( $progress, true ) ) ) {
			$progress = wp_json_encode( $this->get_default_user_progress() );
		}

		$this->wordpress_adapter->add_option( self::DB_OPTION_KEY, $progress );
	}

	private function get_default_user_progress(): array {
		return [
			self::LAST_OPENED_TIMESTAMP => null,
			self::FIRST_CLOSED_CHECKLIST_IN_EDITOR => false,
			self::IS_POPUP_MINIMIZED_KEY => false,
			'steps' => [],
		];
	}

	private function update_user_progress_in_db(): void {
		$this->wordpress_adapter->update_option( self::DB_OPTION_KEY, wp_json_encode( $this->user_progress ) );
	}

	private function get_formatted_value( $key, $value ) {
		if ( self::LAST_OPENED_TIMESTAMP === $key ) {
			return $value ? time() : null;
		}

		return $value;
	}

	private function handle_checklist_visibility_with_kit() {
		if ( ! $this->should_switch_preferences_off() ) {
			return;
		}

		add_action( 'pagesathi/editor/init', function () {
			$this->wordpress_adapter->set_user_preferences( self::VISIBILITY_SWITCH_ID, '' );
		}, 11 );
	}

	public static function should_display_checklist_toggle_control(): bool {
		return Plugin::$instance->experiments->is_feature_active( self::EXPERIMENT_NAME )
			&& current_user_can( 'manage_options' );
	}
}
