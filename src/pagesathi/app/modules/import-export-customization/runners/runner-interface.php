<?php

namespace PageSathi\App\Modules\ImportExportCustomization\Runners;

use PageSathi\App\Modules\ImportExportCustomization\Module;

interface Runner_Interface {

	const META_KEY_PAGESATHI_IMPORT_SESSION_ID = Module::META_KEY_PAGESATHI_IMPORT_SESSION_ID;


	/**
	 * Get the name of the runners, used to identify the runner.
	 * The name should be unique, unless you want to run over existing runner.
	 *
	 * @return string
	 */
	public static function get_name(): string;
}
