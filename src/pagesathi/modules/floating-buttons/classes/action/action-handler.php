<?php

namespace PageSathi\Modules\FloatingButtons\Classes\Action;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PageSathi\Modules\FloatingButtons\Classes\Conditions\Conditions_Cache;
use PageSathi\Modules\FloatingButtons\Documents\Floating_Buttons;
use PageSathi\Modules\FloatingButtons\Module;

class Action_Handler {

	protected string $action;
	protected array $menu_args;
	protected Conditions_Cache $conditions_cache;

	public function __construct( string $action, array $menu_args ) {
		$this->action = $action;
		$this->menu_args = $menu_args;
		$this->conditions_cache = new Conditions_Cache();
	}

	public function process_action() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		switch ( $this->action ) {
			case 'remove_from_entire_site':
				$this->handle_remove_from_entire_site();
				break;
			case 'set_as_entire_site':
				$this->handle_set_as_entire_site();
				break;
			default:
				break;
		}
	}

	private function handle_remove_from_entire_site(): void {
		$post_id = filter_input( INPUT_GET, 'post', FILTER_VALIDATE_INT );
        if ( ! $post_id || $post_id < 1 || Module::CPT_FLOATING_BUTTONS !== get_post_type( $post_id )
            || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_die( esc_html__( 'You cannot edit this floating element.', 'pagesathi' ), '', [ 'response' => 403 ] );
        }
		check_admin_referer( 'remove_from_entire_site_' . $post_id );
		delete_post_meta( $post_id, '_pagesathi_conditions' );
		$this->conditions_cache->remove_from_cache( $post_id );

		wp_safe_redirect( $this->menu_args['menu_slug'] );
		exit;
	}

	private function handle_set_as_entire_site(): void {
		$post_id = filter_input( INPUT_GET, 'post', FILTER_VALIDATE_INT );
        if ( ! $post_id || $post_id < 1 || Module::CPT_FLOATING_BUTTONS !== get_post_type( $post_id )
            || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_die( esc_html__( 'You cannot edit this floating element.', 'pagesathi' ), '', [ 'response' => 403 ] );
        }
		check_admin_referer( 'set_as_entire_site_' . $post_id );

		$posts = $this->get_published_floating_elements( $post_id );

		// Check all affected posts before changing any conditions.
        foreach ( $posts as $affected_id ) {
            if ( ! current_user_can( 'edit_post', $affected_id ) ) {
                wp_die( esc_html__( 'You cannot replace this floating element.', 'pagesathi' ), '', [ 'response' => 403 ] );
            }
        }
        foreach ( $posts as $post_id_to_delete ) {
			delete_post_meta( $post_id_to_delete, '_pagesathi_conditions' );
			$this->conditions_cache->remove_from_cache( $post_id_to_delete );
		}

		update_post_meta( $post_id, '_pagesathi_conditions', [ 'include/general' ] );
		$this->conditions_cache->add_to_cache( $post_id );

		wp_safe_redirect( $this->menu_args['menu_slug'] );
		exit;
	}

	private function get_published_floating_elements( int $post_id ): array {
		return get_posts( [
			'post_type'              => Module::CPT_FLOATING_BUTTONS,
			'posts_per_page'         => -1,
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'meta_query'             => Floating_Buttons::get_meta_query_for_floating_buttons(
				Floating_Buttons::get_floating_element_type( $post_id )
			),
		] );
	}
}
