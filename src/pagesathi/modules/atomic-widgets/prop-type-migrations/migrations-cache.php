<?php

namespace PageSathi\Modules\AtomicWidgets\PropTypeMigrations;

use PageSathi\Modules\AtomicWidgets\Logger\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migrations_Cache {
	private const MIGRATIONS_STATE_META_KEY = '_pagesathi_migrations_state';
	private const LEGACY_MIGRATIONS_STATE_META_KEY = '_elementor_migrations_state';

	/**
	 * Is data already migrated?
	 *
	 * @param int    $id Meta ID, can be post ID or any other unique ID
	 * @param string $data_identifier Unique identifier for Data. Different DB tables migrate separately, and therefore cached individually
	 * @param string $manifest_hash Manifest can change independently from code version (pulled from remote), we need to rerun migrations if it changes
	 * @return bool
	 */
	public static function is_migrated( int $id, string $data_identifier, string $manifest_hash ): bool {
		$cache_meta_key = self::get_cache_meta_key( $data_identifier );
		$current_state = self::get_migration_state( $manifest_hash );

		if ( empty( $current_state ) ) {
			return false;
		}

		$stored_state = get_post_meta( $id, $cache_meta_key, true );
		if ( '' === $stored_state ) {
			$stored_state = get_post_meta( $id, self::get_cache_meta_key( $data_identifier, self::LEGACY_MIGRATIONS_STATE_META_KEY ), true );
		}

		return $current_state === $stored_state;
	}

	/**
	 * Mark data as migrated
	 *
	 * @param int    $id Meta ID, can be post ID or any other unique ID
	 * @param string $data_identifier Unique identifier for Data. Different DB tables migrate separately, and therefore cached individually
	 * @param string $manifest_hash Manifest can change independently from code version (pulled from remote), we need to rerun migrations if it changes
	 * @return void
	 */
	public static function mark_as_migrated( int $id, string $data_identifier, string $manifest_hash ): void {
		$cache_meta_key = self::get_cache_meta_key( $data_identifier );
		update_post_meta( $id, $cache_meta_key, self::get_migration_state( $manifest_hash ) );
	}

	/**
	 * Clear migration cache for a specific entity
	 *
	 * @param int    $id Meta ID, can be post ID or any other unique ID
	 * @param string $data_identifier Unique identifier for Data. Different DB tables migrate separately, and therefore cached individually
	 * @return void
	 */
	public static function clear_migration_cache( int $id, string $data_identifier ): void {
		$cache_meta_key = self::get_cache_meta_key( $data_identifier );
		delete_post_meta( $id, $cache_meta_key );
		delete_post_meta( $id, self::get_cache_meta_key( $data_identifier, self::LEGACY_MIGRATIONS_STATE_META_KEY ) );
	}

	public static function clear_all(): void {
		global $wpdb;

		$keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
				$wpdb->esc_like( self::MIGRATIONS_STATE_META_KEY . '_' ) . '%',
				$wpdb->esc_like( self::LEGACY_MIGRATIONS_STATE_META_KEY . '_' ) . '%'
			)
		);

		if ( $wpdb->last_error ) {
			Logger::error( 'Failed to read migration cache keys', [
				'error' => $wpdb->last_error,
			] );
			return;
		}

		foreach ( $keys as $key ) {
			if ( ! delete_post_meta_by_key( $key ) ) {
				Logger::warning( 'No migration cache entries were cleared for this key', [
					'meta_key' => $key,
				] );
			}
		}
	}

	public static function get_version_fingerprint(): string {
		$fingerprint = PAGESATHI_VERSION;

		if ( defined( 'PAGESATHI_PRO_VERSION' ) ) {
			$fingerprint .= ':' . PAGESATHI_PRO_VERSION;
		}

		return $fingerprint;
	}

	private static function get_cache_meta_key( string $data_identifier, string $prefix = self::MIGRATIONS_STATE_META_KEY ): string {
		return $prefix . '_' . substr( md5( $data_identifier ), 0, 4 );
	}

	private static function get_migration_state( string $manifest_hash ): string {
		if ( empty( $manifest_hash ) ) {
			return '';
		}

		return self::get_version_fingerprint() . ':' . $manifest_hash;
	}
}
