<?php

namespace PageSathi\Modules\Variables\Storage;

use PageSathi\Core\Kits\Documents\Kit;
use PageSathi\Modules\Variables\Adapters\Prop_Type_Adapter;

class Variables_Repository {
	private Kit $kit;

	public function __construct( Kit $kit ) {
		$this->kit = $kit;
	}

	public static function read_kit_record( Kit $kit ) {
		$key = metadata_exists( 'post', $kit->get_post()->ID, Constants::VARIABLES_META_KEY )
			? Constants::VARIABLES_META_KEY
			: Constants::LEGACY_VARIABLES_META_KEY;

		return $kit->get_json_meta( $key );
	}

	public function load(): Variables_Collection {
		$db_record = self::read_kit_record( $this->kit );

		if ( is_array( $db_record ) && ! empty( $db_record ) ) {
			$collection = Variables_Collection::hydrate( $db_record );

			Prop_Type_Adapter::from_storage( $collection );

			return $collection;
		}

		return Variables_Collection::default();
	}

	public function save( Variables_Collection $collection ) {
		$collection->increment_watermark();

		$record = Prop_Type_Adapter::to_storage( $collection );

		if ( $this->kit->update_json_meta( Constants::VARIABLES_META_KEY, $record ) ) {
			return $collection->watermark();
		}

		return false;
	}
}
