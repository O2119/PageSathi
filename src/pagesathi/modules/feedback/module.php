<?php

namespace PageSathi\Modules\Feedback;

use PageSathi\Core\Base\Module as Module_Base;
use PageSathi\Modules\Feedback\Data\Controller;
use PageSathi\Plugin;
use PageSathi\Api;
use PageSathi\Core\Common\Modules\Connect\Rest\Rest_Api;
use PageSathi\Utils;
use http\Cookie as HttpCookie;
use WP_Http_Cookie;
use WpOrg\Requests\Cookie;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Module extends Module_Base {

	const DEFAULT_SUBJECT = 'Editor Feedback';

	public function __construct() {
		add_action( 'rest_api_init', fn() => self::register_routes() );
	}

	protected function register_routes() {
		register_rest_route( 'pagesathi/v1/feedback', '/submit', [
			'methods' => 'POST',
			'callback' => fn( $request ) => $this->handle_submit( $request ),
			'permission_callback' => '__return_true',
		] );
	}

	protected function handle_submit( $request, $additional_cookies = [] ) {
		$app = Plugin::$instance->common->get_component( 'connect' )->get_app( 'feedback' );
		$subject = sanitize_text_field( $request->get_param( 'subject' ) );
		$body = [
			'title' => 'Editor Feedback',
			'description' => $request->get_param( 'description' ),
			'product' => 'EDITOR',
			'subject' => $subject ? $subject : self::DEFAULT_SUBJECT,
		];

		$response = $app->submit( $body );
		$response_code = $response['response']['code'];
		if ( 'OK' === $response['response']['message'] ) {
			return [
				'success' => true,
				'code' => $response_code,
				'message' => esc_html__( 'Feedback submitted successfully.', 'pagesathi' ),
			];
		} else {
			$message = $response['data']['message'] ?? esc_html__( 'Failed to submit feedback.', 'pagesathi' );
			return [
				'success' => false,
				'code' => $response_code,
				'message' => $message,
			];
		}
	}
	/**
	 * Retrieve the module name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'feedback';
	}
}
