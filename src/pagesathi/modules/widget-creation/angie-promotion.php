<?php

namespace PageSathi\Modules\WidgetCreation;

use PageSathi\Core\Upgrade\Manager as Upgrade_Manager;
use PageSathi\Core\Utils\Hints;
use PageSathi\Modules\EditorCounter\Module as PageSathi_Counter;
use PageSathi\Plugin;
use PageSathi\User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AngiePromotion {
	const ANGIE_GUIDE_AUTO_SHOWN_OPTION = 'pagesathi_angie_guide_auto_shown';
	private const LEGACY_ANGIE_GUIDE_AUTO_SHOWN_OPTION = 'elementor_angie_guide_auto_shown';

	public static function init() {
		add_filter( 'pagesathi/editor/localize_settings', function ( $settings ) {
			if ( ! self::should_display_promotion() ) {
				return $settings;
			}

			$settings = self::register_for_new_site( $settings );
			$settings = self::register_for_existing_site( $settings );

			return $settings;
		}, 10 );
	}

	private static function get_auto_shown_status() {
		$missing = new \stdClass();
		$value = get_option( self::ANGIE_GUIDE_AUTO_SHOWN_OPTION, $missing );
		if ( $value === $missing && \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
			return get_option( self::LEGACY_ANGIE_GUIDE_AUTO_SHOWN_OPTION, false );
		}
		return $value;
	}

	private static function should_display_promotion(): bool {
		return ! Hints::is_plugin_active( 'angie' );
	}

	private static function register_for_new_site( array $settings ): array {
		if ( ! Upgrade_Manager::is_new_installation() ) {
			return $settings;
		}

		if ( 'yes' === self::get_auto_shown_status() ) {
			return $settings;
		}

		$editor_visit_count = PageSathi_Counter::instance()->get_count( PageSathi_Counter::EDITOR_COUNTER_KEY );

		if ( $editor_visit_count <= 2 ) {
			return $settings;
		}

		update_option( self::ANGIE_GUIDE_AUTO_SHOWN_OPTION, 'yes' );

		$settings['angie']['autoShow'] = true;

		return $settings;
	}

	private static function register_for_existing_site( array $settings ): array {
		if ( Upgrade_Manager::is_new_installation() ) {
			return $settings;
		}

		if ( 'yes' === self::get_auto_shown_status() ) {
			return $settings;
		}

		$is_container_active = Plugin::$instance->experiments->is_feature_active( 'container' );

		if ( $is_container_active ) {
			$is_atomic_active   = Plugin::$instance->experiments->is_feature_active( 'e_atomic_elements' );
			$is_promo_dismissed = ! empty( User::get_introduction_meta( 'atomic_elements_promo' ) );

			if ( ! $is_atomic_active && ! $is_promo_dismissed ) {
				return $settings;
			}
		}

		update_option( self::ANGIE_GUIDE_AUTO_SHOWN_OPTION, 'yes' );
		$settings['angie']['autoShow'] = true;

		return $settings;
	}
}
