<?php

namespace PageSathi\Modules\SiteNavigation\Rest_Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Page_User_Can {
	public function register_rest_field() {
		// Read the active REST request, including internal and batched requests.
		add_filter( 'rest_prepare_page', [ $this, 'prepare_page' ], 10, 3 );
	}

	public function prepare_page( $response, $post, $request ) {
		$fields = $request->get_param( '_fields' );
		if ( ! is_string( $fields ) && ! is_array( $fields ) ) {
			return $response;
		}
		if ( in_array( 'user_can', wp_parse_list( $fields ), true ) ) {
			$response->data['user_can'] = $this->get_callback( [ 'id' => $post->ID ] );
		}
		return $response;
	}

	public function get_callback( $post ) {
		$can_edit = current_user_can( 'edit_post', $post['id'] );
		$can_delete = current_user_can( 'delete_post', $post['id'] );

		return [
			'edit' => $can_edit,
			'delete' => $can_delete,
		];
	}
}
