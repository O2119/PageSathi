<?php

namespace PageSathi\Modules\AtomicWidgets\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simple logger for Atomic Widgets that writes to wp-content/debug.log (if WP_DEBUG_LOG enabled
 * and WP_DEBUG_DISPLAY disabled) or optionally to PageSathi's DB logger.
 * Never displays errors on screen.
 */
class Logger {

	public static function info( string $message, array $context = [], bool $use_pagesathi_logger = false ): void {
		self::log_message( $message, $context, $use_pagesathi_logger, 'info' );
	}

	public static function warning( string $message, array $context = [], bool $use_pagesathi_logger = false ): void {
		self::log_message( $message, $context, $use_pagesathi_logger, 'warning' );
	}

	public static function error( string $message, array $context = [], bool $use_pagesathi_logger = false ): void {
		self::log_message( $message, $context, $use_pagesathi_logger, 'error' );
	}

	private static function log_message( string $message, array $context, bool $use_pagesathi_logger, string $level ): void {
		// Never persist arbitrary widget content, exception details or caller context.
		$events = [
			'Migration failed',
			'Migration operation failed',
			'Migration operation file not found',
			'Invalid migration operation JSON',
			'Migrations manifest not found',
			'Invalid migrations manifest JSON',
			'Failed to read migration cache keys',
			'No migration cache entries were cleared for this key',
		];
		$event = in_array( $message, $events, true ) ? $message : 'Atomic widget diagnostic';

		if ( $use_pagesathi_logger ) {
			self::log_to_pagesathi_db( $event, [], $level );
			return;
		}

		if ( self::should_log_to_file() ) {
			error_log( '[PageSathi Atomic Widgets] [' . strtoupper( $level ) . '] ' . $event );
		}
	}

	private static function log_to_pagesathi_db( string $message, array $context, string $level ): void {
		if ( ! isset( \PageSathi\Plugin::$instance->logger ) ) {
			return;
		}

		try {
			$logger = \PageSathi\Plugin::$instance->logger;

			switch ( $level ) {
				case 'error':
					$logger->error( $message, $context );
					break;
				case 'warning':
					$logger->warning( $message, $context );
					break;
				default:
					$logger->info( $message, $context );
					break;
			}
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Logger must not throw exceptions
		}
	}

	private static function should_log_to_file(): bool {
		$debug_log_enabled = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$debug_display_disabled = ! defined( 'WP_DEBUG_DISPLAY' ) || ! WP_DEBUG_DISPLAY;

		return defined( 'WP_DEBUG' ) && WP_DEBUG && $debug_log_enabled && $debug_display_disabled;
	}
}
