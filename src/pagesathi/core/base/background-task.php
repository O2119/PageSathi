<?php
/**
 * Based on https://github.com/woocommerce/woocommerce/blob/master/includes/abstracts/class-wc-background-process.php
 * & https://github.com/woocommerce/woocommerce/blob/master/includes/class-wc-background-updater.php
 *
 * @package PageSathi\Core\Base
 */

namespace PageSathi\Core\Base;

use PageSathi\Plugin;
use PageSathi\Core\Base\BackgroundProcess\WP_Background_Process;


defined( 'ABSPATH' ) || exit;

/**
 * WC_Background_Process class.
 */
abstract class Background_Task extends WP_Background_Process {
	protected $current_item;

	/** Owner token for the database-backed worker lease. */
	protected $process_lock_value;

	/** IDs already stored in options/cron retain their identity until their work drains. */
	protected $legacy_identifiers = [];

	protected function get_queue_identifiers() {
		$legacy = $this->manager::can_read_legacy_state() ? $this->legacy_identifiers : [];
		return array_values( array_unique( array_merge( [ $this->identifier ], $legacy ) ) );
	}

	public function is_request_action( $action ) {
		return is_string( $action ) && in_array( $action, $this->get_queue_identifiers(), true );
	}

	protected function is_process_running() {
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( get_site_transient( $identifier . '_process_lock' ) ) {
				return true;
			}
		}
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->get_process_lock_key() ) );
		$lease = is_string( $value ) ? json_decode( $value, true ) : null;
		return is_array( $lease ) && isset( $lease['expires'] ) && $lease['expires'] > microtime( true );
	}

	protected function get_process_lock_key() {
		return 'pagesathi_background_lock_' . md5( $this->identifier );
	}

	/** Acquire a single per-blog lease atomically; a transient alone has a check/set race. */
	protected function lock_process() {
		global $wpdb;
		if ( $this->is_process_running() ) {
			return false;
		}
		$duration = property_exists( $this, 'queue_lock_time' ) ? $this->queue_lock_time : 60;
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( $identifier !== $this->identifier ) {
				$duration = apply_filters( $identifier . '_queue_lock_time', $duration );
			}
		}
		$duration = max( 1, (int) apply_filters( $this->identifier . '_queue_lock_time', $duration ) );
		$key = $this->get_process_lock_key();
		$value = wp_json_encode( [ 'owner' => wp_generate_uuid4(), 'expires' => microtime( true ) + $duration ] );
		$insert = function () use ( $wpdb, $key, $value ) {
			return 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $value ) );
		};
		$acquired = $insert();
		if ( ! $acquired ) {
			$previous = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
			$lease = is_string( $previous ) ? json_decode( $previous, true ) : null;
			if ( is_array( $lease ) && isset( $lease['expires'] ) && $lease['expires'] <= microtime( true ) ) {
				// Compare-and-delete protects a successor that acquired an expired lease first.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, $previous ) );
				$acquired = $insert();
			}
		}
		if ( ! $acquired ) {
			return false;
		}
		$this->process_lock_value = $value;
		$this->start_time = time();
		wp_cache_delete( $key, 'options' );
		set_site_transient( $this->identifier . '_process_lock', microtime(), $duration );
		return true;
	}

	protected function unlock_process() {
		global $wpdb;
		if ( null !== $this->process_lock_value ) {
			$key = $this->get_process_lock_key();
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, $this->process_lock_value ) );
			if ( 1 === $deleted ) {
				delete_site_transient( $this->identifier . '_process_lock' );
			}
			wp_cache_delete( $key, 'options' );
			$this->process_lock_value = null;
		}
		return $this;
	}

	protected function verify_transport_nonce( $identifier ) {
		$nonce = '';
        foreach ( [ 'nonce', '_ajax_nonce', '_wpnonce' ] as $field ) {
            if ( isset( $_REQUEST[ $field ] ) ) {
                if ( is_string( $_REQUEST[ $field ] ) ) {
                    $nonce = sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) );
                }
                break;
            }
        }
		if ( ! is_string( $nonce ) || '' === $nonce ) {
			wp_die( -1, '', [ 'response' => 403 ] );
		}
		check_ajax_referer( $identifier, 'nonce' );
	}

	public function maybe_handle() {
		session_write_close();
		$this->verify_transport_nonce( $this->identifier );
		if ( ! $this->is_process_running() && ! $this->is_queue_empty() ) {
			$this->handle();
		}
		wp_die();
	}

	public function maybe_handle_legacy_request( $identifier ) {
		if ( $identifier === $this->identifier || ! $this->is_request_action( $identifier ) ) {
			wp_die( -1, '', [ 'response' => 403 ] );
		}
		session_write_close();
		$this->verify_transport_nonce( $identifier );
		// Work always runs with the canonical worker/lock, never with request-supplied callbacks.
		$this->handle_cron_healthcheck();
		wp_die();
	}

	protected function clear_scheduled_event() {
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			wp_clear_scheduled_hook( $identifier . '_cron' );
		}
	}

	/** Normalize only historical callback types owned by this plugin pair. Do not mutate stored items. */
	protected function get_compatible_callback( $callback ) {
		$original = $callback;
		$is_static_string = is_string( $callback ) && false !== strpos( $callback, '::' );
		if ( $is_static_string ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( ! is_array( $callback ) || 2 !== count( $callback ) || ! isset( $callback[0], $callback[1] ) || ! is_string( $callback[0] ) || ! is_string( $callback[1] ) ) {
			return $original;
		}
		$classes = [
			'elementor\\core\\upgrade\\upgrades' => 'PageSathi\\Core\\Upgrade\\Upgrades',
			'elementorpro\\core\\upgrade\\upgrades' => 'PageSathiPro\\Core\\Upgrade\\Upgrades',
			'elementor\\core\\upgrade\\custom_tasks' => 'PageSathi\\Core\\Upgrade\\Custom_Tasks',
		];
		$key = strtolower( ltrim( $callback[0], '\\' ) );
		if ( isset( $classes[ $key ] ) ) {
			$callback[0] = $classes[ $key ];
		}
		if ( 0 === strcasecmp( ltrim( $callback[0], '\\' ), \PageSathi\Core\Upgrade\Upgrades::class ) && 0 === strcasecmp( $callback[1], '_v_3_5_0_remove_old_elementor_scheme' ) ) {
			$callback[1] = '_v_3_5_0_remove_legacy_scheme_options';
		}
		return $is_static_string ? implode( '::', $callback ) : $callback;
	}

	/**
	 * Dispatch updater.
	 *
	 * Updater will still run via cron job if this fails for any reason.
	 */
	public function dispatch() {
		$dispatched = parent::dispatch();

		// A failed loopback must not interrupt the visitor who triggered an upgrade.
		// The parent already scheduled the cron retry and checks the queue lock.
		if ( is_wp_error( $dispatched ) && ! did_action( 'shutdown' ) && ! wp_doing_ajax() && ! wp_doing_cron() ) {
			add_action( 'shutdown', [ $this, 'maybe_handle_on_shutdown' ], 0 );
		}
	}

	/**
	 * Internal upgrade reads only. Callers bind dynamic values with wpdb::prepare.
	 * Reject non-SELECT or compound statements before adding the batch limit.
	 */
	public function query_col( $sql ) {
		global $wpdb;

		if ( ! is_string( $sql ) ) {
			throw new \InvalidArgumentException( 'Expected an upgrade SELECT.' );
		}
		$sql = rtrim( trim( $sql ), ';' );
		if ( ! preg_match( '/\ASELECT\s/i', $sql ) || false !== strpos( $sql, ';' ) || false !== strpos( $sql, "\0" ) ) {
			throw new \InvalidArgumentException( 'Expected one upgrade SELECT.' );
		}
		$offset = max( 0, (int) $this->get_current_offset() );
		$limit = (int) $this->get_limit();
		if ( $limit <= 0 ) {
			throw new \InvalidArgumentException( 'Expected a positive batch size.' );
		}

		// Add Calc.
		$item = $this->get_current_item();
		if ( empty( $item['total'] ) ) {
			$sql = preg_replace( '/^SELECT/i', 'SELECT SQL_CALC_FOUND_ROWS', $sql );
		}

		// Upgrade callers supply a finished SELECT with values bound at the call site.
		// Escape literal percent signs before adding the two pagination placeholders.
		$sql = str_replace( '%', '%%', rtrim( $sql, "; \t\n\r" ) );
		$sql .= ' LIMIT %d, %d;';

		$results = $wpdb->get_col( $wpdb->prepare( $sql, $offset, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! empty( $results ) ) {
			$this->set_total();
		}

		return $results;
	}

	public function should_run_again( $updated_rows ) {
		return count( $updated_rows ) === $this->get_limit();
	}

	public function get_current_offset() {
		$limit = $this->get_limit();
		return ( $this->current_item['iterate_num'] - 1 ) * $limit;
	}

	public function get_limit() {
		return $this->manager->get_query_limit();
	}

	public function set_total() {
		global $wpdb;

		if ( empty( $this->current_item['total'] ) ) {
			$total_rows = $wpdb->get_var( 'SELECT FOUND_ROWS();' );
			$total_iterates = ceil( $total_rows / $this->get_limit() );
			$this->current_item['total'] = $total_iterates;
		}
	}

	/**
	 * Complete
	 *
	 * Override if applicable, but ensure that the below actions are
	 * performed, or, call parent::complete().
	 */
	protected function complete() {
		$this->manager->on_runner_complete( true );

		parent::complete();
	}

	public function continue_run() {
		// Used to fire an action added in WP_Background_Process::_construct() that calls WP_Background_Process::handle_cron_healthcheck().
		// This method will make sure the database updates are executed even if cron is disabled. Nothing will happen if the updates are already running.
		do_action( $this->cron_hook_identifier );
	}

	/**
	 * @return mixed
	 */
	public function get_current_item() {
		return $this->current_item;
	}

	/**
	 * Get batch.
	 *
	 * @return \stdClass Return the first batch from the queue.
	 */
	protected function get_batch() {
		$batch = parent::get_batch();
		$batch->data = array_filter( (array) $batch->data );

		return $batch;
	}

	/**
	 * Handle cron healthcheck
	 *
	 * Restart the background process if not already running
	 * and data exists in the queue.
	 */
	public function handle_cron_healthcheck() {
		if ( $this->is_process_running() ) {
			// Background process already running.
			return;
		}

		if ( $this->is_queue_empty() ) {
			// No data to process.
			$this->clear_scheduled_event();
			return;
		}

		$this->handle();
	}

	/**
	 * Schedule fallback event.
	 */
	protected function schedule_event() {
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( wp_next_scheduled( $identifier . '_cron' ) ) {
				return;
			}
		}
		wp_schedule_event( time() + 10, $this->cron_interval_identifier, $this->cron_hook_identifier );
	}

	/**
	 * Is the updater running?
	 *
	 * @return boolean
	 */
	public function is_running() {
		return false === $this->is_queue_empty();
	}

	/**
	 * See if the batch limit has been exceeded.
	 *
	 * @return bool
	 */
	protected function batch_limit_exceeded() {
		return $this->time_exceeded() || $this->memory_exceeded();
	}

	/**
	 * Handle.
	 *
	 * Pass each queue item to the task handler, while remaining
	 * within server memory and time limit constraints.
	 */
	protected function handle() {
		if ( ! $this->lock_process() ) {
			return;
		}
		try {
			$this->manager->on_runner_start();
			do {
				$batch = $this->get_batch();

				foreach ( $batch->data as $key => $value ) {
					$task = $this->task( $value );

					if ( false !== $task ) {
						$batch->data[ $key ] = $task;
					} else {
						unset( $batch->data[ $key ] );
					}

					if ( $this->batch_limit_exceeded() ) {
						// Batch limits reached.
						break;
					}
				}

				// Update or delete current batch.
				if ( ! empty( $batch->data ) ) {
					$this->update( $batch->key, $batch->data );
				} else {
					$this->delete( $batch->key );
				}
			} while ( ! $this->batch_limit_exceeded() && ! $this->is_queue_empty() );
		} catch ( \Throwable $error ) {
			$this->schedule_event();
			throw $error;
		} finally {
			$this->unlock_process();
		}

		if ( ! $this->is_queue_empty() ) {
			$this->dispatch();
		} else {
			$this->complete();
		}
	}

	/**
	 * Use the protected `is_process_running` method as a public method.
	 *
	 * @return bool
	 */
	public function is_process_locked() {
		return $this->is_process_running();
	}

	public function handle_immediately( $callbacks ) {
		if ( ! $this->lock_process() ) {
			return false;
		}
		try {
			$this->manager->on_runner_start();
			foreach ( $callbacks as $callback ) {
				$item = [
					'callback' => $callback,
				];

				do {
					$item = $this->task( $item );
				} while ( $item );
			}
		} finally {
			$this->unlock_process();
		}
		return true;
	}

	/**
	 * Task
	 *
	 * Override this method to perform any actions required on each
	 * queue item. Return the modified item for further processing
	 * in the next pass through. Or, return false to remove the
	 * item from the queue.
	 *
	 * @param array $item
	 *
	 * @return array|bool
	 */
	protected function task( $item ) {
		$result = false;

		if ( ! isset( $item['iterate_num'] ) ) {
			$item['iterate_num'] = 1;
		}

		$logger = Plugin::$instance->logger->get_logger();
		$callback = $this->format_callback_log( $item );
		$compatible_callback = $this->get_compatible_callback( $item['callback'] );

		if ( is_callable( $compatible_callback ) ) {
			$progress = '';

			if ( 1 < $item['iterate_num'] ) {
				if ( empty( $item['total'] ) ) {
					$progress = sprintf( '(x%s)', $item['iterate_num'] );
				} else {
					$percent = ceil( $item['iterate_num'] / ( $item['total'] / 100 ) );
					$progress = sprintf( '(%s of %s, %s%%)', $item['iterate_num'], $item['total'], $percent );
				}
			}

			$logger->info( sprintf( '%s Start %s', $callback, $progress ) );

			$this->current_item = $item;

			$result = (bool) call_user_func( $compatible_callback, $this );

			// get back the updated item.
			$item = $this->current_item;
			$this->current_item = null;

			if ( $result ) {
				if ( empty( $item['total'] ) ) {
					$logger->info( sprintf( '%s callback needs to run again', $callback ) );
				} elseif ( 1 === $item['iterate_num'] ) {
					$logger->info( sprintf( '%s callback needs to run more %d times', $callback, $item['total'] - $item['iterate_num'] ) );
				}

				++$item['iterate_num'];
			} else {
				$logger->info( sprintf( '%s Finished', $callback ) );
			}
		} else {
			$logger->notice( sprintf( 'Could not find %s callback', $callback ) );
		}

		return $result ? $item : false;
	}

	/**
	 * Schedule cron healthcheck.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public function schedule_cron_healthcheck( $schedules ) {
		$interval = 5;
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( $identifier !== $this->identifier ) {
				$interval = apply_filters( $identifier . '_cron_interval', $interval );
			}
		}
		$interval = apply_filters( $this->identifier . '_cron_interval', $interval );
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			$schedules[ $identifier . '_cron_interval' ] = [
				'interval' => MINUTE_IN_SECONDS * $interval,
				/* translators: %d: Interval in minutes. */
				'display' => sprintf( esc_html__( 'Every %d minutes', 'pagesathi' ), $interval ),
			];
		}
		return $schedules;
	}

	/**
	 * See if the batch limit has been exceeded.
	 *
	 * @return bool
	 */
	public function is_memory_exceeded() {
		return $this->memory_exceeded();
	}

	/**
	 * Delete all batches.
	 *
	 * @return self
	 */
	public function delete_all_batches() {
		global $wpdb;
		// Snapshot the matching keys before invoking deletion hooks. Use the option API
		// so a persistent object cache cannot keep returning deleted queue entries.
		$keys = [];
		foreach ( $this->get_queue_patterns() as $pattern ) {
			$matches = is_multisite()
				? $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s", get_current_network_id(), $pattern ) )
				: $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) );
			foreach ( $matches as $key ) {
				$keys[ $key ] = true;
			}
		}
		foreach ( array_keys( $keys ) as $key ) {
			delete_site_option( $key );
		}
		return $this;
	}

	/**
	 * Kill process.
	 *
	 * Stop processing queue items, clear cronjob and delete all batches.
	 */
	public function kill_process() {
		$this->delete_all_batches();
		$this->clear_scheduled_event();
	}

	public function set_current_item( $item ) {
		$this->current_item = $item;
	}

	protected function format_callback_log( $item ) {
		return implode( '::', (array) $item['callback'] );
	}

	/**
	 * @var \PageSathi\Core\Base\Background_Task_Manager
	 */
	protected $manager;

	public function __construct( $manager ) {
		$this->manager = $manager;
		$this->prefix = 'pagesathi_' . get_current_blog_id();
		$this->action = $this->manager->get_action();
		foreach ( $this->manager->get_legacy_actions() as $action ) {
			$this->legacy_identifiers[] = 'elementor_' . get_current_blog_id() . '_' . $action;
		}
		parent::__construct();
		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( $identifier === $this->identifier ) {
				continue;
			}
			$handler = function () use ( $identifier ) {
				$this->maybe_handle_legacy_request( $identifier );
			};
			add_action( 'wp_ajax_' . $identifier, $handler );
			add_action( 'wp_ajax_nopriv_' . $identifier, $handler );
			add_action( $identifier . '_cron', function () use ( $identifier ) {
				if ( $this->is_request_action( $identifier ) ) {
					$this->handle_cron_healthcheck();
				}
			} );
		}
	}
}
