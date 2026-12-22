<?php
namespace PageSathi\Core\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Temporary widget translations. Use the WordPress locale stack so that nested
 * switches preserve registered text domains and restore the previous locale.
 */
class Force_Locale {
	private $new_locale;
	private $switched = false;

	public function __construct( $new_locale, $original_locale = null ) {
		// The second argument is retained for callers of the legacy constructor.
		$this->new_locale = is_string( $new_locale ) ? $new_locale : '';
	}

	public function force() {
		if ( ! $this->switched && '' !== $this->new_locale && $this->new_locale !== determine_locale() ) {
			$this->switched = switch_to_locale( $this->new_locale );
		}
	}

	public function restore() {
		if ( $this->switched ) {
			$this->switched = false;
			restore_previous_locale();
		}
	}
}
