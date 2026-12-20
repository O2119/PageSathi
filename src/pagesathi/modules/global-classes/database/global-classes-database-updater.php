<?php

namespace PageSathi\Modules\GlobalClasses\Database;

use PageSathi\Core\Database\Base_Database_Updater;
use PageSathi\Modules\GlobalClasses\Database\Migrations\Add_Capabilities;
use PageSathi\Modules\GlobalClasses\Database\Migrations\Migrate_All_Kits_Post_IDs;
use PageSathi\Modules\GlobalClasses\Database\Migrations\Migrate_To_Posts;
use PageSathi\Modules\GlobalClasses\Database\Migrations\Reconcile_Downgraded_Posts;

class Global_Classes_Database_Updater extends Base_Database_Updater {
	const DB_VERSION = 4;
	const OPTION_NAME = 'pagesathi_global_classes_db_version';
	private const LEGACY_OPTION_NAME = 'elementor_global_classes_db_version';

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
			2 => new Migrate_To_Posts(),
			3 => new Reconcile_Downgraded_Posts(),
			4 => new Migrate_All_Kits_Post_IDs(),
		];
	}

	protected function get_db_version() {
		return static::DB_VERSION;
	}

	protected function get_db_version_option_name(): string {
		return static::OPTION_NAME;
	}
}
