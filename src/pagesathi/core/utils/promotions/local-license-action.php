<?php
namespace PageSathi\Core\Utils\Promotions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Closed own promotion action; no receipt or entitlement lookup. */
class Local_License_Action {
	public static function get(): array {
		$empty = [ 'url' => '', 'text' => '' ];
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( '\AppSathi_PageSathi_Activation', false )
			|| ! class_exists( '\PageSathiPro\License\Admin', false ) ) {
			return $empty;
		}
		$url = \PageSathiPro\License\Admin::get_url();
		$expected = admin_url( 'admin.php?page=pagesathi-license' );
		$site = wp_parse_url( admin_url() );
		$target = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_array( $target ) || $url !== $expected || isset( $target['user'] ) || isset( $target['pass'] )
			|| strtolower( $target['scheme'] ?? '' ) !== strtolower( $site['scheme'] ?? '' )
			|| strtolower( $target['host'] ?? '' ) !== strtolower( $site['host'] ?? '' )
			|| ( $target['port'] ?? null ) !== ( $site['port'] ?? null ) ) {
			return $empty;
		}
		foreach ( ( $GLOBALS['_registered_pages'] ?? [] ) as $hook => $registered ) {
			if ( $registered && is_string( $hook ) && substr( $hook, -strlen( '_page_pagesathi-license' ) ) === '_page_pagesathi-license'
				&& false !== has_action( $hook ) ) {
				return [ 'url' => $url, 'text' => esc_html__( 'Manage license', 'pagesathi' ) ];
			}
		}
		return $empty;
	}

	public static function category(): ?array {
		$action = self::get();
		return '' !== $action['url'] ? $action : null;
	}

	public static function render_panel(): string {
		$action = self::get();
		$html = '<div class="pagesathi-info-box"><div class="pagesathi-info-box-title">' . esc_html__( 'PageSathi Pro license', 'pagesathi' ) . '</div><div class="pagesathi-info-box-message">' . esc_html__( 'Review your local license to manage access to this feature.', 'pagesathi' ) . '</div>';
		if ( '' !== $action['url'] ) {
			$html .= '<a class="pagesathi-button" href="' . esc_url( $action['url'] ) . '">' . $action['text'] . '</a>';
		}
		return $html . '</div>';
	}
}
