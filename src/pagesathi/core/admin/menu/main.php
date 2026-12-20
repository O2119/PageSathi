<?php

namespace PageSathi\Core\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Main extends Base {

	protected function get_init_args() {
		return [
			'page_title' => esc_html__( 'PageSathi', 'pagesathi' ),
			'menu_title' => esc_html__( 'PageSathi', 'pagesathi' ),
			'capability' => 'manage_options',
			'menu_slug' => 'pagesathi-dashboard',
			'function' => null,
			'position' => 58.5,
		];
	}
}
