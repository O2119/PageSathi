<?php
namespace PageSathi\Core\Common\Modules\Ajax;

use PageSathi\Core\Base\Module as BaseModule;
use PageSathi\Core\Utils\Exceptions;
use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi ajax manager.
 *
 * PageSathi ajax manager handler class is responsible for handling PageSathi
 * ajax requests, ajax responses and registering actions applied on them.
 *
 * @since 2.0.0
 */
class Module extends BaseModule {

	const NONCE_KEY = 'pagesathi_ajax';

	/**
	 * Ajax actions.
	 *
	 * Holds all the register ajax action.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @var array
	 */
	private $ajax_actions = [];

	/**
	 * Ajax requests.
	 *
	 * Holds all the register ajax requests.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @var array
	 */
	private $requests = [];

	/**
	 * Ajax response data.
	 *
	 * Holds all the response data for all the ajax requests.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @var array
	 */
	private $response_data = [];

	/**
	 * Current ajax action ID.
	 *
	 * Holds all the ID for the current ajax action.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @var string|null
	 */
	private $current_action_id = null;

	/**
	 * Ajax manager constructor.
	 *
	 * Initializing PageSathi ajax manager.
	 *
	 * @since 2.0.0
	 * @access public
	 */
	public function __construct() {
		add_action( 'wp_ajax_pagesathi_ajax', [ $this, 'handle_ajax_request' ] );
	}

	/**
	 * Get module name.
	 *
	 * Retrieve the module name.
	 *
	 * @since  1.7.0
	 * @access public
	 *
	 * @return string Module name.
	 */
	public function get_name() {
		return 'ajax';
	}

	/**
	 * Register ajax action.
	 *
	 * Add new actions for a specific ajax request and the callback function to
	 * be handle the response.
	 *
	 * @since 2.0.0
	 * @access public
	 *
	 * @param string   $tag      Ajax request name/tag.
	 * @param callable $callback The callback function.
	 */
	public function register_ajax_action( $tag, $callback ) {
		if ( ! did_action( 'pagesathi/ajax/register_actions' ) ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Use `%s` hook to register ajax action.', 'pagesathi/ajax/register_actions' ) ), '2.0.0' );
		}

		$this->ajax_actions[ $tag ] = compact( 'tag', 'callback' );
	}

	/**
	 * Handle ajax request.
	 *
	 * Verify ajax nonce, and run all the registered actions for this request.
	 *
	 * Fired by `wp_ajax_pagesathi_ajax` action.
	 *
	 * @since 2.0.0
	 * @access public
	 */
	public function handle_ajax_request() {
		$nonce = isset( $_REQUEST['_nonce'] ) && is_string( $_REQUEST['_nonce'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_KEY ) ) {
			$this->add_response_data( false, esc_html__( 'Token Expired.', 'pagesathi' ) )
				->send_error( Exceptions::UNAUTHORIZED );
			return;
		}

		$editor_post_id = 0;
		if ( isset( $_REQUEST['editor_post_id'] ) ) {
			$editor_post_id = is_string( $_REQUEST['editor_post_id'] )
				? $this->validated_editor_id( filter_var( wp_unslash( $_REQUEST['editor_post_id'] ), FILTER_VALIDATE_REGEXP, [ 'options' => [ 'regexp' => '/\A[0-9]*\z/' ] ] ) )
				: false;
			if ( false === $editor_post_id ) {
				$this->add_response_data( false, esc_html__( 'Invalid editor document.', 'pagesathi' ) )
					->send_error( Exceptions::BAD_REQUEST );
				return;
			}
			if ( $editor_post_id ) {
				if ( ! current_user_can( 'edit_post', $editor_post_id ) ) {
					$this->add_response_data( false, esc_html__( 'You cannot edit this document.', 'pagesathi' ) )
						->send_error( Exceptions::FORBIDDEN );
					return;
				}
				Plugin::$instance->db->switch_to_post( $editor_post_id );
			}
		}

		/**
		 * Register ajax actions.
		 *
		 * Fires when an ajax request is received and verified.
		 *
		 * Used to register new ajax action handles.
		 *
		 * @since 2.0.0
		 *
		 * @param self $this An instance of ajax manager.
		 */
		do_action( 'pagesathi/ajax/register_actions', $this );

		if ( isset( $_REQUEST['actions'] ) ) {
			// Preserve structured editor data. Registered handlers validate their own fields.
			$payload = is_string( $_REQUEST['actions'] )
				? filter_var( wp_unslash( $_REQUEST['actions'] ), FILTER_VALIDATE_REGEXP, [ 'options' => [ 'regexp' => '/\A[ \t\n\r]*[\[{]/' ] ] )
				: false;
			$actions = false !== $payload ? json_decode( $payload, true ) : null;
			if ( ! is_array( $actions ) ) {
				$this->add_response_data( false, esc_html__( 'Invalid request.', 'pagesathi' ) )
					->send_error( Exceptions::BAD_REQUEST );
				return;
			}
			$this->requests = $actions;
		}

		foreach ( $this->requests as $id => $action_data ) {
			$this->current_action_id = $id;

			if ( ! is_array( $action_data ) || ! isset( $action_data['action'] ) || ! is_string( $action_data['action'] )
				|| ( array_key_exists( 'data', $action_data ) && ! is_array( $action_data['data'] ) ) ) {
				$this->add_response_data( false, esc_html__( 'Invalid request.', 'pagesathi' ), Exceptions::BAD_REQUEST );
				continue;
			}

			if ( ! isset( $this->ajax_actions[ $action_data['action'] ] ) ) {
				$this->add_response_data( false, esc_html__( 'Action not found.', 'pagesathi' ), Exceptions::BAD_REQUEST );

				continue;
			}

			if ( $editor_post_id ) {
				$action_data['data']['editor_post_id'] = $editor_post_id;
			} elseif ( isset( $action_data['data'] ) && array_key_exists( 'editor_post_id', $action_data['data'] ) ) {
				$document_id = $this->validated_editor_id( $action_data['data']['editor_post_id'] );
				if ( false === $document_id || ( $document_id && ! current_user_can( 'edit_post', $document_id ) ) ) {
					$this->add_response_data( false, esc_html__( 'Invalid editor document.', 'pagesathi' ), Exceptions::FORBIDDEN );
					continue;
				}
				$action_data['data']['editor_post_id'] = $document_id;
			}

			try {
				$data = $action_data['data'] ?? [];
				$results = call_user_func( $this->ajax_actions[ $action_data['action'] ]['callback'], $data, $this );

				if ( false === $results ) {
					$this->add_response_data( false );
				} else {
					$this->add_response_data( true, $results );
				}
			} catch ( \Exception $e ) {
				$this->add_response_data( false, $e->getMessage(), $e->getCode() );
			}
		}

		$this->current_action_id = null;

		$this->send_success();
	}

	/**
	 * Get current action data.
	 *
	 * Retrieve the data for the current ajax request.
	 *
	 * @since 2.0.1
	 * @access public
	 *
	 * @return bool|mixed Ajax request data if action exist, False otherwise.
	 */
	public function get_current_action_data() {
		if ( ! $this->current_action_id ) {
			return false;
		}

		return $this->requests[ $this->current_action_id ];
	}

	/**
	 * Create nonce.
	 *
	 * Creates a cryptographic token to
	 * give the user an access to PageSathi ajax actions.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @return string The nonce token.
	 */
	public function create_nonce() {
		return wp_create_nonce( self::NONCE_KEY );
	}

	/**
	 * Verify request nonce.
	 *
	 * Whether the request nonce verified or not.
	 *
	 * @since 2.3.0
	 * @access public
	 *
	 * @return bool True if request nonce verified, False otherwise.
	 */
	public function verify_request_nonce() {
		$nonce = isset( $_REQUEST['_nonce'] ) && is_string( $_REQUEST['_nonce'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['_nonce'] ) )
			: '';
		return wp_verify_nonce( $nonce, self::NONCE_KEY );
	}

	/** Allow no document for dashboard actions. Reject malformed or overflowing IDs. */
	private function validated_editor_id( $value ) {
		if ( '' === $value || '0' === $value || 0 === $value ) {
			return 0;
		}
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return false;
		}
		$id = absint( $value );
		return (string) $value === (string) $id ? $id : false;
	}

	protected function get_init_settings() {
		return [
			'url' => admin_url( 'admin-ajax.php' ),
			'nonce' => $this->create_nonce(),
		];
	}

	/**
	 * Ajax success response.
	 *
	 * Send a JSON response data back to the ajax request, indicating success.
	 *
	 * @since 2.0.0
	 * @access protected
	 */
	private function send_success() {
		$response = [
			'success' => true,
			'data' => [
				'responses' => $this->response_data,
			],
		];

		$json = wp_json_encode( $response );

		while ( ob_get_status() ) {
			ob_end_clean();
		}

		header( 'Content-Type: application/json; charset=UTF-8' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		wp_die( '', '', [ 'response' => null ] );
	}

	/**
	 * Ajax failure response.
	 *
	 * Send a JSON response data back to the ajax request, indicating failure.
	 *
	 * @since 2.0.0
	 * @access protected
	 *
	 * @param null $code
	 */
	private function send_error( $code = null ) {
		wp_send_json_error( [
			'responses' => $this->response_data,
		], $code );
	}

	/**
	 * Add response data.
	 *
	 * Add new response data to the array of all the ajax requests.
	 *
	 * @since 2.0.0
	 * @access protected
	 *
	 * @param bool  $success True if the requests returned successfully, False
	 *                       otherwise.
	 * @param mixed $data    Optional. Response data. Default is null.
	 *
	 * @param int   $code    Optional. Response code. Default is 200.
	 *
	 * @return Module An instance of ajax manager.
	 */
	private function add_response_data( $success, $data = null, $code = 200 ) {
		$this->response_data[ $this->current_action_id ] = [
			'success' => $success,
			'code' => $code,
			'data' => $data,
		];

		return $this;
	}
}
