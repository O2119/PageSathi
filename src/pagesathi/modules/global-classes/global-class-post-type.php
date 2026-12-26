<?php

namespace PageSathi\Modules\GlobalClasses;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Global_Class_Post_Type {
	const CPT = 'e_global_class';

	public function register() {
		add_action( 'init', [ $this, 'register_post_type' ], defined( 'ELEMENTOR_VERSION' ) ? 11 : 10 );
	}

	public function register_post_type() {
		if ( post_type_exists( self::CPT ) ) {
			return;
		}

		register_post_type( self::CPT, [
			'label' => esc_html__( 'Global Class', 'pagesathi' ),
			'labels' => [
				'name' => esc_html__( 'Global Classes', 'pagesathi' ),
				'singular_name' => esc_html__( 'Global Class', 'pagesathi' ),
			],
			'public' => false,
			'supports' => [ 'title' ],
		] );
	}

	public static function ensure_registered(): void {
		if ( ! post_type_exists( self::CPT ) ) {
			( new self() )->register_post_type();
		}
	}
}
