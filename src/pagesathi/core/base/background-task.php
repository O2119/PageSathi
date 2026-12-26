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
		if ( ! $this->is_queue_site() ) {
			return [];
		}

		$legacy = $this->manager::can_read_legacy_state() ? $this->legacy_identifiers : [];
		return array_values( array_unique( array_merge( [ $this->identifier ], $legacy ) ) );
	}

	public function is_request_action( $action ) {
		return is_string( $action ) && in_array( $action, $this->get_queue_identifiers(), true );
	}

	protected function is_process_running() {
		if ( ! $this->is_queue_site() ) {
			return true;
		}

		foreach ( $this->get_queue_identifiers() as $identifier ) {
			if ( get_site_transient( $identifier . '_process_lock' ) ) {
				return true;
			}
		}
		$value = $this->read_lease();
		if ( false === $value ) {
			// A failed ownership check cannot establish that the queue is available.
			return true;
		}
		$lease = is_string( $value ) ? json_decode( $value, true ) : null;
		return is_array( $lease ) && isset( $lease['expires'] ) && $lease['expires'] > microtime( true );
	}

	// Never use cached options for a worker lease shared by concurrent processes.
	private function read_lease() {
		global $wpdb;
		$key = $this->get_process_lock_key();
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		if ( $wpdb->last_error ) {
			return false;
		}

		// A long-running request may still remember a previous owner or an earlier miss.
		// Invalidate inconsistent entries without publishing a potentially superseded lease.
		$cached = wp_cache_get( $key, 'options' );
		if ( false !== $cached && $cached !== $value ) {
			wp_cache_delete( $key, 'options' );
		}
		if ( null !== $value ) {
			$missing = wp_cache_get( 'notoptions', 'options', true );
			if ( is_array( $missing ) && isset( $missing[ $key ] ) ) {
				unset( $missing[ $key ] );
				wp_cache_set( 'notoptions', $missing, 'options' );
			}
		}
		return $value;
	}

	private function release_lease( string $owner ): bool {
		global $wpdb;
		$key = $this->get_process_lock_key();
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, $owner ) );
		wp_cache_delete( $key, 'options' );
		return 1 === $deleted;
	}

	protected function get_process_lock_key() {
		return 'pagesathi_background_lock_' . md5( $this->identifier );
	}

	/**
	 * The SQLite drop-in may start a second deferred write while the owner
	 * is publishing its transient. Serialize these short operations locally.
	 * Keep the empty lock file in place so concurrent processes use one inode.
	 * The option row remains authoritative, including on hosts without flock.
	 */
	private function sqlite_lease_writer() {
		if ( ! defined( 'DB_ENGINE' ) || 'sqlite' !== DB_ENGINE || ! defined( 'FQDB' ) || ! is_file( FQDB ) ) {
			return null;
		}

		$path = FQDB . '.pagesathi-queue.lock';
		if ( is_link( $path ) || ( file_exists( $path ) && ! is_file( $path ) ) ) {
			return null;
		}
		try {
			$file = new \SplFileObject( $path, 'c' );
		} catch ( \RuntimeException $error ) {
			// A read-only directory may still allow the underlying database to work.
			return null;
		}

		// Keep the wait bounded if a transient callback starts another worker.
		for ( $attempt = 0; $attempt < 20; ++$attempt ) {
			$busy = 0;
			if ( $file->flock( LOCK_EX | LOCK_NB, $busy ) ) {
				return $file;
			}
			if ( ! $busy ) {
				return null;
			}
			usleep( 5000 );
		}
		return false;
	}

	/** Acquire a single per-blog lease atomically; a transient alone has a check/set race. */
	protected function lock_process() {
		if ( $this->is_process_running() ) {
			return false;
		}
		$duration = property_exists( $this, 'queue_lock_time' ) ? $this->queue_lock_time : 60;
		$duration = max( 1, (int) $this->filter_queue_setting( '_queue_lock_time', $duration, $this->get_queue_identifiers() ) );
		if ( ! $this->is_queue_site() ) {
			return false;
		}
		$writer = $this->sqlite_lease_writer();
		if ( false === $writer ) {
			return false;
		}
		try {
			// Recheck after waiting. A competing owner may have finished acquiring its lease.
			if ( $writer && $this->is_process_running() ) {
				return false;
			}
			return $this->acquire_lease( $duration );
		} finally {
			if ( $writer ) {
				$writer->flock( LOCK_UN );
			}
		}
	}

	private function acquire_lease( int $duration ): bool {
		global $wpdb;
		$key = $this->get_process_lock_key();
		$value = wp_json_encode( [ 'owner' => wp_generate_uuid4(), 'expires' => microtime( true ) + $duration ] );
		$insert = function () use ( $wpdb, $key, $value ) {
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $value ) );
			if ( 1 !== $inserted ) {
				return false;
			}

			// Like add_option(), invalidate a cached miss as well as the previous value.
			wp_cache_delete( $key, 'options' );
			$notoptions = wp_cache_get( 'notoptions', 'options', true );
			if ( is_array( $notoptions ) && isset( $notoptions[ $key ] ) ) {
				unset( $notoptions[ $key ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
			return true;
		};
		$acquired = $insert();
		if ( ! $acquired ) {
			$previous = $this->read_lease();
			$lease = is_string( $previous ) ? json_decode( $previous, true ) : null;
			if ( is_array( $lease ) && isset( $lease['expires'] ) && $lease['expires'] <= microtime( true ) ) {
				// Compare-and-delete protects a successor that acquired an expired lease first.
				$this->release_lease( $previous );
				$acquired = $insert();
			}
		}
		if ( ! $acquired ) {
			return false;
		}
		$this->process_lock_value = $value;
		$this->start_time = time();
		set_site_transient( $this->identifier . '_process_lock', microtime(), $duration );
		return true;
	}

	protected function unlock_process() {
		if ( ! $this->is_queue_site() ) {
			return $this;
		}

		if ( null !== $this->process_lock_value ) {
			$writer = $this->sqlite_lease_writer();
			try {
				// Always attempt the owner-checked release, even if the local writer is busy.
				if ( $this->release_lease( $this->process_lock_value ) ) {
					delete_site_transient( $this->identifier . '_process_lock' );
				}
				$this->process_lock_value = null;
			} finally {
				if ( $writer ) {
					$writer->flock( LOCK_UN );
				}
			}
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
		if ( ! $this->is_queue_site() ) {
			wp_die( -1, '', [ 'response' => 403 ] );
		}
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
		if ( ! $this->is_queue_site() ) {
			return;
		}

		$dispatched = parent::dispatch();

		// A failed loopback must not interrupt the visitor who triggered an upgrade.
		// The parent already scheduled the cron retry and checks the queue lock.
		if ( is_wp_error( $dispatched ) && ! did_action( 'shutdown' ) && ! wp_doing_ajax() && ! wp_doing_cron() ) {
			add_action( 'shutdown', [ $this, 'maybe_handle_on_shutdown' ], 0 );
		}
	}

	/**
	 * Recognize the two historic PageSathi Pro upgrade requests. Never execute
	 * their SQL text. Translate only the known shapes into fixed operations.
	 */
	private function legacy_upgrade_request( string $request ): array {
		global $wpdb;
		$request = preg_replace( '/\s+/', ' ', trim( $request, " \t\r\n;" ) );
		$widget = 'SELECT `post_id` FROM `' . $wpdb->postmeta . '` WHERE `meta_key` = "_pagesathi_data" AND `meta_value` LIKE \'%"widgetType":"';
		$end = '"%\'';
		if ( 0 === strpos( $request, $widget ) && substr( $request, -strlen( $end ) ) === $end ) {
			$id = substr( $request, strlen( $widget ), -strlen( $end ) );
			if ( preg_match( '/\A[a-zA-Z0-9_-]+\z/', $id ) ) {
				return [ 'widgetType', $id ];
			}
		}
		$popup = "SELECT pm1.post_id FROM {$wpdb->postmeta} AS pm1 LEFT JOIN {$wpdb->postmeta} AS pm2 ON (pm1.post_id = pm2.post_id)"
			. " WHERE pm1.meta_key = '" . Document::LEGACY_TYPE_META_KEY . "' AND pm1.meta_value = 'popup'"
			. " AND pm2.`meta_key` = '" . Document::PAGE_META_KEY . "' AND pm2.`meta_value` LIKE '%border_radius%'";
		if ( $request === $popup ) {
			return [ 'popup', '' ];
		}
		throw new \InvalidArgumentException( 'Unsupported legacy upgrade request.' );
	}

	/**
	 * @internal Accept only named PageSathi upgrade operations and bound values.
	 */
	public function query_col( $request ) {
		if ( is_string( $request ) ) {
			$request = $this->legacy_upgrade_request( $request );
		}
		if ( ! is_array( $request ) || ! is_string( $request[0] ?? null ) || ! is_string( $request[1] ?? null ) ) {
			throw new \InvalidArgumentException( 'Invalid upgrade request.' );
		}
		[ $operation, $value ] = $request;
		$offset = max( 0, (int) $this->get_current_offset() );
		$limit = (int) $this->get_limit();
		if ( $limit <= 0 ) {
			throw new \InvalidArgumentException( 'Expected a positive batch size.' );
		}
		$results = $this->upgrade_column( $operation, $value, $offset, $limit, false );
		if ( ! empty( $results ) ) {
			if ( empty( $this->current_item['total'] ) ) {
				// A partial page already establishes the total without a second query.
				$this->batch_total = count( $results ) < $limit
					? ( 'untyped' === $operation ? 0 : $offset ) + count( $results )
					: (int) ( $this->upgrade_column( $operation, $value, 0, $limit, true )[0] ?? 0 );
				$this->set_total();
			}
			// Saving a template type removes a row from the next result set.
			if ( 'untyped' === $operation ) {
				$this->current_item['untyped_cursor'] = (int) end( $results );
			}
		}
		return $results;
	}

	private $batch_total = 0;

	/** Each operation has a fixed count and a matching, ordered page query. */
	private function upgrade_column( string $operation, string $value, int $offset, int $limit, bool $count ): array {
		global $wpdb;
		// Each branch binds the operation's data and pagination separately.
		switch ( $operation ) {
			case 'widgetType':
			case 'elType':
				if ( '' === $value ) {
					throw new \InvalidArgumentException( 'Missing element name.' );
				}
				$pattern = '%' . $wpdb->esc_like( '"' . $operation . '":"' . $value . '"' ) . '%';
				if ( $count ) {
					$sql = $wpdb->prepare(
						"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
						 WHERE meta_key = '_pagesathi_data' AND meta_value LIKE %s",
						$pattern
					);
				} else {
					$sql = $wpdb->prepare(
						"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
						 WHERE meta_key = '_pagesathi_data' AND meta_value LIKE %s ORDER BY post_id LIMIT %d, %d",
						$pattern, $offset, $limit
					);
				}
				break;
			case 'images':
				if ( $count ) {
					$sql = $wpdb->prepare(
						"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}
						 WHERE meta_key = '_pagesathi_data' AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)",
						'%"widgetType":"image"%', '%"widgetType":"theme-post-featured-image"%',
						'%"widgetType":"theme-site-logo"%', '%"widgetType":"woocommerce-category-image"%'
					);
				} else {
					$sql = $wpdb->prepare(
						"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
						 WHERE meta_key = '_pagesathi_data' AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)
						 ORDER BY post_id LIMIT %d, %d",
						'%"widgetType":"image"%', '%"widgetType":"theme-post-featured-image"%',
						'%"widgetType":"theme-site-logo"%', '%"widgetType":"woocommerce-category-image"%', $offset, $limit
					);
				}
				break;
			case 'untyped':
				if ( $count ) {
					$sql = $wpdb->prepare(
						"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id
						 LEFT JOIN {$wpdb->postmeta} t ON p.ID = t.post_id AND t.meta_key = %s
						 WHERE p.post_status <> 'inherit' AND m.meta_key = '_pagesathi_data' AND t.post_id IS NULL AND p.ID > %d",
						Document::LEGACY_TYPE_META_KEY, (int) ( $this->current_item['untyped_cursor'] ?? 0 )
					);
				} else {
					$sql = $wpdb->prepare(
						"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id
						 LEFT JOIN {$wpdb->postmeta} t ON p.ID = t.post_id AND t.meta_key = %s
						 WHERE p.post_status <> 'inherit' AND m.meta_key = '_pagesathi_data' AND t.post_id IS NULL AND p.ID > %d
						 ORDER BY p.ID LIMIT %d, %d",
						Document::LEGACY_TYPE_META_KEY, (int) ( $this->current_item['untyped_cursor'] ?? 0 ), 0, $limit
					);
				}
				break;
			case 'family':
				if ( $count ) {
					$sql = $wpdb->prepare(
						"SELECT COUNT(DISTINCT c.ID) FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->posts} c ON (p.ID = c.post_parent OR p.ID = c.ID)
						 WHERE p.post_type = %s",
						$value
					);
				} else {
					$sql = $wpdb->prepare(
						"SELECT DISTINCT c.ID FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->posts} c ON (p.ID = c.post_parent OR p.ID = c.ID)
						 WHERE p.post_type = %s ORDER BY c.ID LIMIT %d, %d",
						$value, $offset, $limit
					);
				}
				break;
			case 'popup':
				if ( $count ) {
					$sql = $wpdb->prepare(
						"SELECT COUNT(DISTINCT pm1.post_id) FROM {$wpdb->postmeta} pm1
						 INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
						 WHERE pm1.meta_key = %s AND pm1.meta_value = 'popup' AND pm2.meta_key = %s AND pm2.meta_value LIKE %s",
						Document::LEGACY_TYPE_META_KEY, Document::PAGE_META_KEY, '%border_radius%'
					);
				} else {
					$sql = $wpdb->prepare(
						"SELECT DISTINCT pm1.post_id FROM {$wpdb->postmeta} pm1
						 INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
						 WHERE pm1.meta_key = %s AND pm1.meta_value = 'popup' AND pm2.meta_key = %s AND pm2.meta_value LIKE %s
						 ORDER BY pm1.post_id LIMIT %d, %d",
						Document::LEGACY_TYPE_META_KEY, Document::PAGE_META_KEY, '%border_radius%', $offset, $limit
					);
				}
				break;
			default:
				throw new \InvalidArgumentException( 'Unknown upgrade operation.' );
		}
		// Cache only IDs or counts, never document bodies. The prepared query includes the cursor.
		$key = 'batch:' . wp_cache_get_last_changed( 'posts' ) . ':' . md5( $sql );
		$cached = wp_cache_get( $key, 'pagesathi_upgrades' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$results = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each fixed statement is prepared above.
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read the PageSathi upgrade batch.' );
		}
		if ( count( $results ) <= 1000 ) {
			wp_cache_set( $key, $results, 'pagesathi_upgrades', 60 );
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
		if ( empty( $this->current_item['total'] ) && $this->batch_total > 0 ) {
			$this->current_item['total'] = ceil( $this->batch_total / $this->get_limit() );
		}
		$this->batch_total = 0;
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
		if ( ! $this->is_queue_site() ) {
			return;
		}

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

		if ( ! $this->batch_storage_failed ) {
			$this->handle();
		}
	}

	/**
	 * Schedule fallback event.
	 */
	protected function schedule_event() {
		if ( ! $this->is_queue_site() ) {
			return;
		}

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
				if ( $this->batch_storage_failed ) {
					$this->schedule_event();
					return;
				}

				if ( '' === $batch->key ) {
					break;
				}
				foreach ( $batch->data as $key => $value ) {
					// A previous callback may have switched sites without restoring the original one.
					if ( ! $this->is_queue_site() ) {
						return;
					}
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
				if ( $this->batch_storage_failed ) {
					$this->schedule_event();
					return;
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

			try {
				$result = (bool) call_user_func( $compatible_callback, $this );
				$item = $this->current_item;
			} finally {
				// Never let a failed callback leak its cursor or pending count into a retry.
				$this->current_item = null;
				$this->batch_total = 0;
			}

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
		if ( ! $this->is_queue_site() ) {
			return $schedules;
		}

		$interval = $this->filter_queue_setting( '_cron_interval', 5, $this->get_queue_identifiers() );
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
		// Snapshot before deletion hooks run. Jobs submitted by hooks belong to the next run.
		$keys = [];
		foreach ( $this->get_queue_patterns() as $pattern ) {
			foreach ( $this->read_batch_rows( $pattern, false, PHP_INT_MAX ) as $row ) {
				$keys[ $row->batch_key ] = true;
			}
			if ( $this->batch_storage_failed ) {
				return $this;
			}
		}
		foreach ( array_keys( $keys ) as $key ) {
			if ( ! $this->is_queue_site() || ! delete_site_option( $key ) ) {
				$this->batch_storage_failed = true;
				break;
			}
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
		if ( ! $this->batch_storage_failed ) {
			$this->clear_scheduled_event();
		}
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
		$this->queue_blog_id = get_current_blog_id();
		$this->prefix = 'pagesathi_' . $this->queue_blog_id;
		$this->action = $this->manager->get_action();
		foreach ( $this->manager->get_legacy_actions() as $action ) {
			$this->legacy_identifiers[] = 'elementor_' . $this->queue_blog_id . '_' . $action;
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
