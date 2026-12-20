<?php
namespace PageSathi\TemplateLibrary\Classes;

use PageSathi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi media mapper.
 *
 * Maps media URLs to their corresponding filenames.
 */
class Media_Mapper {

	const TRANSIENT_KEY = 'pagesathi_media_mapping';
	private const LEGACY_TRANSIENT_KEY = 'elementor_media_mapping';

	public static function set_mapping( $mapping, $media_dir = '' ) {
		$mapping = is_array( $mapping ) ? $mapping : [];

		if ( ! empty( $mapping ) ) {
			set_transient( self::TRANSIENT_KEY, [
				'mapping' => $mapping,
				'media_dir' => $media_dir,
			], HOUR_IN_SECONDS );
		}
	}

	public static function get_local_file_path( $original_url ) {
		$stored_mapping = get_transient( self::TRANSIENT_KEY );
		if ( false === $stored_mapping && \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
			$stored_mapping = get_transient( self::LEGACY_TRANSIENT_KEY );
		}

		if ( ! $stored_mapping || ! is_array( $stored_mapping ) || empty( $original_url ) ) {
			return $original_url;
		}

		$mapping = $stored_mapping['mapping'] ?? [];
		$media_dir = $stored_mapping['media_dir'] ?? '';

		if ( empty( $mapping ) ) {
			return $original_url;
		}

		$filename = $mapping[ $original_url ] ?? null;
		if ( $filename && $media_dir ) {
			$file_path = $media_dir . '/' . $filename;
			if ( file_exists( $file_path ) ) {
				return $file_path;
			}
		}

		return $original_url;
	}

	public static function clear_mapping() {
		$keys = [ self::TRANSIENT_KEY ];
		if ( \PageSathi\Core\Base\Background_Task_Manager::can_read_legacy_state() ) {
			$keys[] = self::LEGACY_TRANSIENT_KEY;
		}
		$cleared_dirs = [];
		foreach ( $keys as $key ) {
			$stored_mapping = get_transient( $key );
			$media_dir = is_array( $stored_mapping ) ? ( $stored_mapping['media_dir'] ?? '' ) : '';
			if ( $media_dir && ! in_array( $media_dir, $cleared_dirs, true ) ) {
				Plugin::$instance->uploads_manager->remove_file_or_dir( $media_dir );
				$cleared_dirs[] = $media_dir;
			}
			delete_transient( $key );
		}
	}
}
