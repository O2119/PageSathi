<?php

namespace PageSathi\Modules\AtomicWidgets\Database;

use PageSathi\Core\Database\Base_Database_Updater;
use PageSathi\Modules\AtomicWidgets\Database\Migrations\Add_Capabilities;

class Atomic_Widgets_Database_Updater extends Base_Database_Updater {
	const DB_VERSION = 2;
	const OPTION_NAME = 'pagesathi_atomic_widgets_db_version';
	private const LEGACY_OPTION_NAME = 'elementor_atomic_widgets_db_version';

	public function up( $force = false ) {
		if ( false === get_option( self::OPTION_NAME ) ) {
			$legacy_version = get_option( self::LEGACY_OPTION_NAME );
			if ( false !== $legacy_version ) {
				add_option( self::OPTION_NAME, (int) $legacy_version, '', false );
			}
		}

		parent::up( $force );
	}

	protected function get_migrations(): array {
		return [
			1 => new Add_Capabilities(),
			2 => new Add_Capabilities( true ),
		];
	}

	protected function get_db_version() {
		return static::DB_VERSION;
	}

	protected function get_db_version_option_name(): string {
		return static::OPTION_NAME;
	}
}
