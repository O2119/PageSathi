<?php

namespace PageSathi\App\Modules\OnboardingNew\Data;

use PageSathi\App\Modules\OnboardingNew\Data\Endpoints\Install_Theme;
use PageSathi\App\Modules\OnboardingNew\Data\Endpoints\User_Choices;
use PageSathi\App\Modules\OnboardingNew\Data\Endpoints\User_Progress;
use PageSathi\Data\V2\Base\Controller as Base_Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Controller extends Base_Controller {

	public function get_name(): string {
		return 'onboarding';
	}

	public function register_endpoints(): void {
		$this->register_endpoint( new User_Progress( $this ) );
		$this->register_endpoint( new User_Choices( $this ) );
		$this->register_endpoint( new Install_Theme( $this ) );
	}

	public function get_items_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	public function get_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	public function create_items_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	public function create_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	public function update_items_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	public function update_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}
}
