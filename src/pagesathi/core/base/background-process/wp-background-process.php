<?php
namespace PageSathi\Core\Base\BackgroundProcess;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link https://github.com/A5hleyRich/wp-background-processing GPL v2.0.
 *
 * WP Background Process
 *
 * @package WP-Background-Processing
 */

/**
 * Abstract WP_Background_Process class.
 *
 * @abstract
 * @extends WP_Async_Request
 */
abstract class WP_Background_Process extends WP_Async_Request {
	/** Apply trusted queue settings in legacy-first order, once per identifier. */
	protected function filter_queue_setting( $suffix, $value, array $aliases = [] ) {
		$identifiers = array_diff( array_unique( $aliases ), [ $this->identifier ] );
		$identifiers[] = $this->identifier;
		foreach ( $identifiers as $identifier ) {
			$value = apply_filters( $identifier . $suffix, $value );
		}
		return $value;
	}


	/**
	 * Action
	 *
	 * (default value: 'background_process')
	 *
	 * @var string
	 * @access protected
	 */
	protected $action = 'background_process';

	/**
	 * Start time of current process.
	 *
	 * (default value: 0)
	 *
	 * @var int
	 * @access protected
	 */
	protected $start_time = 0;

	/**
	 * Cron_hook_identifier
	 *
	 * @var mixed
	 * @access protected
	 */
	protected $cron_hook_identifier;

	/**
	 * Cron_interval_identifier
	 *
	 * @var mixed
	 * @access protected
	 */
	protected $cron_interval_identifier;

	/**
	 * Initiate new background process
	 */
	public function __construct() {
		parent::__construct();

		$this->cron_hook_identifier     = $this->identifier . '_cron';
		$this->cron_interval_identifier = $this->identifier . '_cron_interval';

		add_action( $this->cron_hook_identifier, [ $this, 'handle_cron_healthcheck' ] );
		add_filter( 'cron_schedules', [ $this, 'schedule_cron_healthcheck' ] );
	}

	/**
	 * Dispatch
	 *
	 * @access public
	 * @return array|\WP_Error
	 */
	public function dispatch() {
		// Schedule the cron healthcheck.
		$this->schedule_event();

		// On admin page requests (not AJAX/cron), also process on shutdown as fallback.
		// This ensures background tasks run even if HTTP loopback requests are blocked.
		if ( is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() ) {
			add_action( 'shutdown', [ $this, 'maybe_handle_on_shutdown' ], 0 );
		}

		// Perform remote post.
		return parent::dispatch();
	}

	/**
	 * Maybe handle on shutdown
	 *
	 * Fallback handler for when HTTP loopback requests are blocked.
	 * Flushes output to browser first, then processes the queue directly.
	 *
	 * @access public
	 */
	public function maybe_handle_on_shutdown() {
		// Don't run if already processed via loopback or if queue is empty.
		if ( $this->is_process_running() ) {
			return;
		}

		if ( $this->is_queue_empty() ) {
			return;
		}

		// Flush output to browser so page loads immediately.
		if ( ob_get_level() ) {
			wp_ob_end_flush_all();
		}

		// Finish the request - browser gets response, PHP continues.
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		// Process the queue directly.
		$this->handle();
	}

	/**
	 * Push to queue
	 *
	 * @param mixed $data Data.
	 *
	 * @return $this
	 */
	public function push_to_queue( $data ) {
		if ( ! $this->is_queue_site() ) {
			$this->batch_storage_failed = true;
			return $this;
		}

		$this->data[] = $data;

		return $this;
	}

	/**
	 * Save queue
	 *
	 * @return $this
	 */
	public function save() {
		if ( ! $this->is_queue_site() ) {
			$this->batch_storage_failed = true;
			return $this;
		}

		$key = $this->generate_key();

		if ( ! empty( $this->data ) ) {
			update_site_option( $key, $this->data );
		}

		return $this;
	}

	/**
	 * Update queue
	 *
	 * @param string $key Key.
	 * @param array  $data Data.
	 *
	 * @return $this
	 */
	public function update( $key, $data ) {
		if ( ! $this->is_queue_site() ) {
			$this->batch_storage_failed = true;
			return $this;
		}

		if ( ! empty( $data ) ) {
			// An unchanged batch is also a no-op. Yield instead of spinning on it.
			$this->batch_storage_failed = ! update_site_option( $key, $data );
		}

		return $this;
	}

	/**
	 * Delete queue
	 *
	 * @param string $key Key.
	 *
	 * @return $this
	 */
	public function delete( $key ) {
		if ( ! $this->is_queue_site() ) {
			$this->batch_storage_failed = true;
			return $this;
		}

		$this->batch_storage_failed = ! delete_site_option( $key );

		return $this;
	}

	/**
	 * Generate key
	 *
	 * Generates a unique key based on microtime. Queue items are
	 * given a unique key so that they can be merged upon save.
	 *
	 * @param int $length Length.
	 *
	 * @return string
	 */
	protected function generate_key( $length = 64 ) {
		$unique  = md5( microtime() . wp_rand() );
		$prepend = $this->identifier . '_batch_';

		return substr( $prepend . $unique, 0, $length );
	}

	/**
	 * Maybe process queue
	 *
	 * Checks whether data exists within the queue and that
	 * the process is not already running.
	 */
	public function maybe_handle() {
		// Don't lock up other requests while processing
		session_write_close();

		if ( $this->is_process_running() ) {
			// Background process already running.
			wp_die();
		}

		if ( $this->is_queue_empty() ) {
			// No data to process.
			wp_die();
		}

		check_ajax_referer( $this->identifier, 'nonce' );

		$this->handle();

		wp_die();
	}

	/** Site-scoped tasks set this when binding their action. Generic workers remain network-wide. */
	protected $queue_blog_id = null;

	protected function is_queue_site() {
		return null === $this->queue_blog_id || $this->queue_blog_id === get_current_blog_id();
	}

	/** Current producers use one identifier; derived workers may also drain saved legacy queues. */
	protected function get_queue_identifiers() {
		return [ $this->identifier ];
	}

	/** Escape literal queue names before appending the only wildcard. */
	protected function get_queue_patterns() {
		global $wpdb;
		$patterns = [];
		foreach ( array_unique( $this->get_queue_identifiers() ) as $identifier ) {
			if ( is_string( $identifier ) && '' !== $identifier ) {
				$patterns[] = $wpdb->esc_like( $identifier . '_batch_' ) . '%';
			}
		}
		return $patterns;
	}

	/** A failed scan is neither an empty queue nor a complete snapshot. */
	protected $batch_storage_failed = false;

	protected function is_queue_empty() {
		// Inspect the oldest key without deserializing the task payload.
		return null === $this->oldest_batch( false ) && ! $this->batch_storage_failed;
	}

	/**
	 * Is process running
	 *
	 * Check whether the current process is already running
	 * in a background process.
	 */
	protected function is_process_running() {
		if ( get_site_transient( $this->identifier . '_process_lock' ) ) {
			// Process already running.
			return true;
		}

		return false;
	}

	/**
	 * Lock process
	 *
	 * Lock the process so that multiple instances can't run simultaneously.
	 * Override if applicable, but the duration should be greater than that
	 * defined in the time_exceeded() method.
	 */
	protected function lock_process() {
		$this->start_time = time(); // Set start time of current process.

		$lock_duration = ( property_exists( $this, 'queue_lock_time' ) ) ? $this->queue_lock_time : 60; // 1 minute
		$lock_duration = $this->filter_queue_setting( '_queue_lock_time', $lock_duration );

		set_site_transient( $this->identifier . '_process_lock', microtime(), $lock_duration );
	}

	/**
	 * Unlock process
	 *
	 * Unlock the process so that other instances can spawn.
	 *
	 * @return $this
	 */
	protected function unlock_process() {
		delete_site_transient( $this->identifier . '_process_lock' );

		return $this;
	}

	/**
	 * Get batch
	 *
	 * @return \stdClass Return the first batch from the queue
	 */
	protected function get_batch() {
		$row = $this->oldest_batch( true );
		$batch = new \stdClass();
		$batch->key = $row->batch_key ?? '';
		$batch->data = null === $row ? [] : maybe_unserialize( $row->batch_value );
		return $batch;
	}

	/** Read live queue rows in insertion order. Status and cleanup never fetch serialized tasks. */
	protected function read_batch_rows( string $pattern, bool $payload, int $limit ): array {
		global $wpdb;
		// Some database adapters treat escaped underscores as wildcards. Verify the literal prefix too.
		$prefix = stripslashes( substr( $pattern, 0, -1 ) );
		$rows = is_multisite()
			? $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS batch_id, meta_key AS batch_key, CASE WHEN %d = 1 THEN meta_value END AS batch_value FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND INSTR(meta_key, %s) = 1 ORDER BY meta_id ASC LIMIT %d", (int) $payload, get_current_network_id(), $pattern, $prefix, $limit ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT option_id AS batch_id, option_name AS batch_key, CASE WHEN %d = 1 THEN option_value END AS batch_value FROM {$wpdb->options} WHERE option_name LIKE %s AND INSTR(option_name, %s) = 1 ORDER BY option_id ASC LIMIT %d", (int) $payload, $pattern, $prefix, $limit ) );
		$this->batch_storage_failed = ! empty( $wpdb->last_error ) || ! is_array( $rows );
		if ( $this->batch_storage_failed ) {
			return [];
		}

		// A failed option deletion can leave a cached miss for a row that still exists.
		// Repair only verified batch keys. Never use cached task data to select work.
		if ( $payload && $rows ) {
			$group = is_multisite() ? 'site-options' : 'options';
			$key = is_multisite() ? get_current_network_id() . ':notoptions' : 'notoptions';
			$missing = wp_cache_get( $key, $group, true );
			if ( is_array( $missing ) && $missing ) {
				$changed = false;
				foreach ( $rows as $row ) {
					if ( isset( $missing[ $row->batch_key ] ) ) {
						unset( $missing[ $row->batch_key ] );
						$changed = true;
					}
				}
				if ( $changed ) {
					wp_cache_set( $key, $missing, $group );
				}
			}
		}
		return $rows;
	}

	private function oldest_batch( bool $payload ): ?object {
		$this->batch_storage_failed = false;
		$first = null;
		foreach ( $this->get_queue_patterns() as $pattern ) {
			$row = $this->read_batch_rows( $pattern, $payload, 1 )[0] ?? null;
			if ( $this->batch_storage_failed ) {
				return null;
			}
			if ( $row && ( ! $first || (int) $row->batch_id < (int) $first->batch_id ) ) {
				$first = $row;
			}
		}
		return $first;
	}

	/**
	 * Handle
	 *
	 * Pass each queue item to the task handler, while remaining
	 * within server memory and time limit constraints.
	 */
	protected function handle() {
		$this->lock_process();

		do {
			$batch = $this->get_batch();
			if ( $this->batch_storage_failed ) {
				$this->schedule_event();
				$this->unlock_process();
				return;
			}

			if ( '' === $batch->key ) {
				break;
			}
			foreach ( $batch->data as $key => $value ) {
				$task = $this->task( $value );

				if ( false !== $task ) {
					$batch->data[ $key ] = $task;
				} else {
					unset( $batch->data[ $key ] );
				}

				if ( $this->time_exceeded() || $this->memory_exceeded() ) {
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
			if ( $this->batch_storage_failed ) {
				$this->schedule_event();
				$this->unlock_process();
				return;
			}
		} while ( ! $this->time_exceeded() && ! $this->memory_exceeded() && ! $this->is_queue_empty() );

		$this->unlock_process();

		// Start next batch or complete process.
		if ( ! $this->is_queue_empty() ) {
			$this->dispatch();
		} else {
			$this->complete();
		}

		wp_die();
	}

	/**
	 * Memory exceeded
	 *
	 * Ensures the batch process never exceeds 90%
	 * of the maximum WordPress memory.
	 *
	 * @return bool
	 */
	protected function memory_exceeded() {
		$memory_limit   = $this->get_memory_limit() * 0.9; // 90% of max memory
		$current_memory = memory_get_usage( true );
		$return         = false;

		if ( $current_memory >= $memory_limit ) {
			$return = true;
		}

		return $this->filter_queue_setting( '_memory_exceeded', $return );
	}

	/**
	 * Get memory limit
	 *
	 * @return int
	 */
	protected function get_memory_limit() {
		if ( function_exists( 'ini_get' ) ) {
			$memory_limit = ini_get( 'memory_limit' );
		} else {
			// Sensible default.
			$memory_limit = '128M';
		}

		if ( ! $memory_limit || -1 === intval( $memory_limit ) ) {
			// Unlimited, set to 32GB.
			$memory_limit = '32000M';
		}

		return intval( $memory_limit ) * 1024 * 1024;
	}

	/**
	 * Time exceeded.
	 *
	 * Ensures the batch never exceeds a sensible time limit.
	 * A timeout limit of 30s is common on shared hosting.
	 *
	 * @return bool
	 */
	protected function time_exceeded() {
		$finish = $this->start_time + $this->filter_queue_setting( '_default_time_limit', 20 ); // 20 seconds
		$return = false;

		if ( time() >= $finish ) {
			$return = true;
		}

		return $this->filter_queue_setting( '_time_exceeded', $return );
	}

	/**
	 * Complete.
	 *
	 * Override if applicable, but ensure that the below actions are
	 * performed, or, call parent::complete().
	 */
	protected function complete() {
		// Unschedule the cron healthcheck.
		$this->clear_scheduled_event();
	}

	/**
	 * Schedule cron healthcheck
	 *
	 * @access public
	 * @param mixed $schedules Schedules.
	 * @return mixed
	 */
	public function schedule_cron_healthcheck( $schedules ) {
		$default = property_exists( $this, 'cron_interval' ) ? $this->cron_interval : 5;
		$interval = $this->filter_queue_setting( '_cron_interval', $default );

		// Adds every 5 minutes to the existing schedules.
		$schedules[ $this->identifier . '_cron_interval' ] = [
			'interval' => MINUTE_IN_SECONDS * $interval,
			'display' => sprintf(
				/* translators: %d: Interval in minutes. */
				esc_html__( 'Every %d minutes', 'pagesathi' ),
				$interval,
			),
		];

		return $schedules;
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
			exit;
		}

		if ( $this->is_queue_empty() ) {
			// No data to process.
			$this->clear_scheduled_event();
			exit;
		}

		$this->handle();

		exit;
	}

	/**
	 * Schedule event
	 */
	protected function schedule_event() {
		if ( ! wp_next_scheduled( $this->cron_hook_identifier ) ) {
			wp_schedule_event( time(), $this->cron_interval_identifier, $this->cron_hook_identifier );
		}
	}

	/**
	 * Clear scheduled event
	 */
	protected function clear_scheduled_event() {
		$timestamp = wp_next_scheduled( $this->cron_hook_identifier );

		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, $this->cron_hook_identifier );
		}
	}

	/**
	 * Cancel Process
	 *
	 * Stop processing queue items, clear cronjob and delete batch.
	 */
	public function cancel_process() {
		if ( ! $this->is_queue_empty() ) {
			$batch = $this->get_batch();

			if ( $this->batch_storage_failed || '' === $batch->key ) {
				return;
			}
			$this->delete( $batch->key );
			if ( $this->batch_storage_failed ) {
				return;
			}

			wp_clear_scheduled_hook( $this->cron_hook_identifier );
		}
	}

	/**
	 * Task
	 *
	 * Override this method to perform any actions required on each
	 * queue item. Return the modified item for further processing
	 * in the next pass through. Or, return false to remove the
	 * item from the queue.
	 *
	 * @param mixed $item Queue item to iterate over.
	 *
	 * @return mixed
	 */
	abstract protected function task( $item );
}
