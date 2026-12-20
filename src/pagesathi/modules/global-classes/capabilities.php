<?php
namespace PageSathi\Modules\GlobalClasses;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read-only compatibility for precisely the three existing class capabilities. */
class Capabilities {
	private const LEGACY = [
		'pagesathi_global_classes_update_class' => 'elementor_global_classes_update_class',
		'pagesathi_global_classes_remove_class' => 'elementor_global_classes_remove_class',
		'pagesathi_global_classes_apply_class' => 'elementor_global_classes_apply_class',
	];

	public static function current_user_can( string $capability ): bool {
		return self::user_can( wp_get_current_user(), $capability );
	}

	public static function user_can( \WP_User $user, string $capability ): bool {
		if ( ! isset( self::LEGACY[ $capability ] ) ) {
			return \user_can( $user, $capability );
		}

		// An explicit canonical user decision is authoritative, including falsey values.
		if ( array_key_exists( $capability, (array) $user->caps ) ) {
			return \user_can( $user, $capability );
		}

		$legacy = self::LEGACY[ $capability ];
		// Preserve an individual legacy denial over a canonical role grant.
		// Use native evaluation so existing filters and superadmin rules still apply.
		if ( array_key_exists( $legacy, (array) $user->caps ) && empty( $user->caps[ $legacy ] ) && ! \user_can( $user, $legacy ) ) {
			return false;
		}

		// A canonical role decision cannot fall back to a legacy grant.
		if ( array_key_exists( $capability, (array) $user->allcaps ) ) {
			return \user_can( $user, $capability );
		}
		// Evaluate real legacy filters/meta-cap rules before considering a read alias.
		if ( ! \user_can( $user, $legacy ) ) {
			return false;
		}
		$user_id = (int) $user->ID;
		$bridge = static function ( array $allcaps, array $required, array $args, \WP_User $checked_user ) use ( $capability, $legacy, $user_id ): array {
			if ( (int) $checked_user->ID !== $user_id || ( $args[0] ?? null ) !== $capability || ! in_array( $capability, $required, true ) ) {
				return $allcaps;
			}

			// Only an already-authorized effective legacy decision reaches this alias.
			// Do not override a canonical denial introduced by another native filter.
			if ( ! array_key_exists( $capability, $allcaps ) ) {
				$allcaps[ $capability ] = true;
			}

			return $allcaps;
		};

		// Scope the read bridge to this exact principal/capability check, never storage.
		add_filter( 'user_has_cap', $bridge, PHP_INT_MIN, 4 );
		try {
			return \user_can( $user, $capability );
		} finally {
			remove_filter( 'user_has_cap', $bridge, PHP_INT_MIN );
		}
	}

	public static function get_editor_capabilities( \WP_User $user ): array {
		$capabilities = array_keys( (array) $user->allcaps );
		$capabilities = array_values( array_diff( $capabilities, array_merge( array_keys( self::LEGACY ), array_values( self::LEGACY ) ) ) );

		foreach ( array_keys( self::LEGACY ) as $capability ) {
			if ( self::user_can( $user, $capability ) ) {
				$capabilities[] = $capability;
			} else {
				$capabilities = array_values( array_diff( $capabilities, [ $capability ] ) );
			}
		}

		return array_values( array_unique( $capabilities ) );
	}
}
