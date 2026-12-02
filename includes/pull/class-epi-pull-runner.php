<?php
/**
 * Drives a pull: start, lock, batches under WP-Cron, the daily schedule.
 *
 * @package ExternalProductImages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A pull is a run record moved through three stages: categories, products
 * (one API page at a time), deleted entities. Each cron batch works for a
 * short time budget, then schedules the next batch a pause later, so the
 * server is never kept busy for long. One lock stops overlap.
 */
final class EPI_Pull_Runner {

	const DAILY_HOOK = 'epi_pull_daily';
	const BATCH_HOOK = 'epi_pull_batch';
	const LOCK       = 'epi_pull_lock';
	const MAP_OPTION = 'epi_pull_category_map';

	/**
	 * Seconds one batch may work before it hands over, and seconds the next
	 * batch waits. A batch is busy about a third of the time at most.
	 */
	const DEFAULT_BATCH_SECONDS = 5;
	const DEFAULT_PAUSE_SECONDS = 10;

	/**
	 * Days of records to keep.
	 */
	const KEEP_DAYS = 90;

	/**
	 * Seconds a lock may go without a batch finishing before the run is
	 * treated as dead.
	 */
	const STALE = 20 * MINUTE_IN_SECONDS;

	/**
	 * The time asked for when there is no last successful run.
	 */
	const BEGINNING = '2000-01-01T00:00:00Z';

	/**
	 * Register the cron hooks and make sure the automatic pull is scheduled.
	 * The hook keeps its "daily" name from when it always ran daily, so
	 * existing schedules are found and moved.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::DAILY_HOOK, array( __CLASS__, 'daily' ) );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'batch' ), 10, 2 );
		add_filter( 'cron_schedules', array( __CLASS__, 'add_monthly' ) );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'add_timer_test' ) );
		add_action( 'init', array( __CLASS__, 'note_cron_run' ) );
	}

	/**
	 * Option holding the time a cron run was last seen.
	 */
	const CRON_SEEN = 'epi_pull_cron_seen';

	/**
	 * Minutes without a cron run before the timer is called quiet.
	 */
	const CRON_QUIET = 15;

	/**
	 * Note that cron is being run by a timer, at most once a minute, so Site
	 * Health can tell a working server timer from one that was never set up.
	 * A run WordPress started itself (a visitor's page, or the button that
	 * starts a pull) carries a non-empty doing_wp_cron value and proves nothing
	 * about the timer, so it is not counted.
	 *
	 * @return void
	 */
	public static function note_cron_run() {
		if ( ! wp_doing_cron() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells who started cron; nothing is acted on.
		if ( isset( $_GET['doing_wp_cron'] ) && '' !== sanitize_text_field( wp_unslash( $_GET['doing_wp_cron'] ) ) ) {
			return;
		}

		if ( time() - (int) get_option( self::CRON_SEEN, 0 ) >= MINUTE_IN_SECONDS ) {
			update_option( self::CRON_SEEN, time(), false );
		}
	}

	/**
	 * Whether a cron run has been seen lately.
	 *
	 * @return bool
	 */
	public static function cron_seen_lately() {
		$seen = time() - (int) get_option( self::CRON_SEEN, 0 ) < self::CRON_QUIET * MINUTE_IN_SECONDS;

		/**
		 * Filter whether a cron run has been seen lately.
		 *
		 * @param bool $seen True when one ran in the last 15 minutes.
		 */
		return (bool) apply_filters( 'epi_pull_cron_seen', $seen );
	}

	/**
	 * Whether the server's own timer, not visitors, starts scheduled jobs. That
	 * is the case when wp-config.php switches off WordPress's visitor-started
	 * cron (DISABLE_WP_CRON) and a server timer calls wp-cron.php.
	 *
	 * @return bool
	 */
	public static function uses_server_timer() {
		/**
		 * Filter whether the server's own timer runs scheduled jobs.
		 *
		 * @param bool $on True when DISABLE_WP_CRON is set.
		 */
		return (bool) apply_filters( 'epi_pull_server_timer', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
	}

	/**
	 * Add the timer check to Site Health.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function add_timer_test( $tests ) {
		$tests['direct']['epi_pull_server_timer'] = array(
			'label' => __( 'Scheduled jobs run from the server’s own timer', 'blueworx_client_forum' ),
			'test'  => array( __CLASS__, 'timer_health' ),
		);

		return $tests;
	}

	/**
	 * The Site Health result for the server timer.
	 *
	 * @return array
	 */
	public static function timer_health() {
		$result = array(
			'label'       => __( 'Scheduled jobs run from the server’s own timer', 'blueworx_client_forum' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'blueworx_client_forum' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The ePim pull runs in short batches from the server’s timer, so visitors never start it.', 'blueworx_client_forum' ) . '</p>',
			'actions'     => '',
			'test'        => 'epi_pull_server_timer',
		);

		if ( self::uses_server_timer() && self::cron_seen_lately() ) {
			return $result;
		}

		if ( self::uses_server_timer() ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Scheduled jobs are switched off for visitors, but nothing has run them lately', 'blueworx_client_forum' );
			$result['description'] = '<p>' . esc_html__( 'WordPress no longer starts scheduled jobs when a visitor loads a page, and no scheduled job has run in the last 15 minutes. Check that the server’s timer calls wp-cron.php every minute. Until it does, the ePim pull will not run.', 'blueworx_client_forum' ) . '</p>';

			return $result;
		}

		$result['status']      = 'recommended';
		$result['label']       = __( 'Scheduled jobs are started by visitors', 'blueworx_client_forum' );
		$result['description'] = '<p>' . esc_html__( 'WordPress starts scheduled jobs, including the ePim pull, when a visitor loads a page. A pull is many short batches, so each one slows a visitor’s page and the pull can stall on a quiet site. Ask the host to call wp-cron.php from the server’s own timer every minute, then add the line define( "DISABLE_WP_CRON", true ); to wp-config.php.', 'blueworx_client_forum' ) . '</p>';

		return $result;
	}

	/**
	 * Seconds one batch may work.
	 *
	 * @return int
	 */
	public static function batch_seconds() {
		/**
		 * Filter how long one batch may run, in seconds.
		 *
		 * @param int $seconds Budget.
		 */
		return max( 0, (int) apply_filters( 'epi_pull_batch_seconds', self::DEFAULT_BATCH_SECONDS ) );
	}

	/**
	 * Seconds to wait between one batch and the next.
	 *
	 * @return int
	 */
	public static function batch_pause() {
		/**
		 * Filter the rest between batches, in seconds.
		 *
		 * @param int $seconds Pause.
		 */
		return max( 0, (int) apply_filters( 'epi_pull_batch_pause', self::DEFAULT_PAUSE_SECONDS ) );
	}

	/**
	 * WordPress has daily and weekly schedules, but no monthly one.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function add_monthly( $schedules ) {
		$schedules['epi_monthly'] = array(
			'interval' => MONTH_IN_SECONDS,
			'display'  => __( 'Once a month', 'blueworx_client_forum' ),
		);

		return $schedules;
	}

	/**
	 * The WordPress schedule for the chosen frequency.
	 *
	 * @return string
	 */
	private static function recurrence() {
		$frequency = EPI_Pull_Settings::frequency();

		return 'monthly' === $frequency ? 'epi_monthly' : $frequency;
	}

	/**
	 * Schedule the automatic pull at 02:00 site time, at the chosen frequency,
	 * if it is not scheduled or the frequency has changed.
	 *
	 * @return void
	 */
	public static function ensure_schedule() {
		$event = wp_get_scheduled_event( self::DAILY_HOOK );

		if ( $event && self::recurrence() === $event->schedule ) {
			return;
		}

		wp_clear_scheduled_hook( self::DAILY_HOOK );
		wp_schedule_event( self::next_run(), self::recurrence(), self::DAILY_HOOK );
	}

	/**
	 * The next automatic pull, as a Unix time: the first 02:00 in the site's
	 * timezone a day, a week or a month from now, counting tonight as a day.
	 *
	 * @return int
	 */
	public static function next_run() {
		$gaps = array(
			'daily'   => '+0 days',
			'weekly'  => '+6 days',
			'monthly' => '+1 month -1 day',
		);
		$from = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( $gaps[ EPI_Pull_Settings::frequency() ] );
		$two  = $from->setTime( 2, 0, 0 );

		if ( $two <= $from ) {
			$two = $two->modify( '+1 day' );
		}

		return $two->getTimestamp();
	}

	/**
	 * The automatic job: clear old records, then pull.
	 *
	 * @return void
	 */
	public static function daily() {
		// Re-arm at the next real 02:00, so a clock or timezone change is picked up.
		wp_clear_scheduled_hook( self::DAILY_HOOK );
		wp_schedule_event( self::next_run(), self::recurrence(), self::DAILY_HOOK );

		EPI_Pull_Store::prune( self::KEEP_DAYS );

		$started = self::start( 'auto' );

		if ( is_wp_error( $started ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A daily pull that could not start must leave a trace.
			error_log( '[Forum ePim pull] Daily pull did not start: ' . $started->get_error_message() );
		}
	}

	/**
	 * Start a pull and schedule its first batch.
	 *
	 * @param string $trigger 'auto' or 'manual'.
	 * @param bool   $full    Ask ePim for everything rather than changes since the last pull.
	 * @param array  $options Optional: category_id (int), pull only that ePim category.
	 * @return int|WP_Error Run ID.
	 */
	public static function start( $trigger, $full = false, array $options = array() ) {
		/**
		 * Filter whether a pull may run without WooCommerce, writing plain posts
		 * and meta instead. Only the test harness should ever set this: on a live
		 * shop with WooCommerce switched off, the fallback would wipe sale prices
		 * and leave WooCommerce's lookup tables stale.
		 *
		 * @param bool $allow Whether to pull without WooCommerce. Default false.
		 */
		if ( ! class_exists( 'WooCommerce' ) && ! apply_filters( 'epi_pull_allow_without_woocommerce', false ) ) {
			return new WP_Error( 'epi_pull_no_woocommerce', __( 'WooCommerce is not active, so products cannot be pulled.', 'blueworx_client_forum' ) );
		}

		if ( '' === EPI_Pull_Settings::key() ) {
			return new WP_Error( 'epi_pull_no_key', __( 'No ePim subscription key is saved.', 'blueworx_client_forum' ) );
		}

		// Clears a stale lock; the answer is not used.
		self::is_locked();

		global $wpdb;

		// A plain insert fails on the duplicate key, so two starts at the same
		// moment cannot both take the lock. add_option() would update instead.
		$suppress = $wpdb->suppress_errors();
		$taken    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The one write that must be atomic.
			$wpdb->options,
			array(
				'option_name'  => self::LOCK,
				'option_value' => maybe_serialize(
					array(
						'run_id' => 0,
						'time'   => time(),
					)
				),
				'autoload'     => 'no',
			),
			array( '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
		wp_cache_delete( self::LOCK, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( ! $taken ) {
			return new WP_Error( 'epi_pull_running', __( 'A pull is already running.', 'blueworx_client_forum' ) );
		}

		$category_id = isset( $options['category_id'] ) ? absint( $options['category_id'] ) : 0;
		$is_test     = EPI_Pull_Settings::test_mode();

		// A category pull always reads the whole list, then keeps only its category.
		if ( $category_id ) {
			$full = true;
		}

		$last  = $full ? null : EPI_Pull_Store::last_successful_run();
		$since = $last ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $last->started_at . ' UTC' ) - 5 * MINUTE_IN_SECONDS ) : '';

		$run_id = EPI_Pull_Store::create_run(
			$trigger,
			$since,
			! $last,
			array(
				'is_test'       => $is_test,
				'category_id'   => $category_id,
				'category_name' => $category_id ? self::category_name( $category_id ) : '',
			)
		);

		if ( ! $run_id ) {
			delete_option( self::LOCK );
			return new WP_Error( 'epi_pull_store', __( 'The pull could not be recorded.', 'blueworx_client_forum' ) );
		}

		self::lock( $run_id );
		self::schedule_batch( $run_id, 1, 0 );

		// The first batch starts at once for someone who pressed the button. A
		// timed pull is already inside cron and leaves it to the server's timer.
		if ( ! wp_doing_cron() ) {
			spawn_cron();
		}

		return $run_id;
	}

	/**
	 * The site's name for an ePim category, for the runs table.
	 *
	 * @param int $epim_id ePim category ID.
	 * @return string
	 */
	public static function category_name( $epim_id ) {
		$term = EPI_Pull_Categories::term_for( $epim_id );

		return $term instanceof WP_Term ? $term->name : '#' . absint( $epim_id );
	}

	/**
	 * Fetch ePim's categories now and bring the site's into line.
	 *
	 * @return int|WP_Error How many categories were matched or made.
	 */
	public static function refresh_categories() {
		$categories = EPI_Pull_Client::categories();

		if ( is_wp_error( $categories ) ) {
			return $categories;
		}

		$map = EPI_Pull_Categories::sync( $categories );
		update_option( self::MAP_OPTION, $map, false );

		return count( $map );
	}

	/**
	 * Work on a run for a while, then hand over to the next batch.
	 *
	 * @param int  $run_id     Run ID.
	 * @param int  $batch_no   Which batch this is; only there to make each cron event distinct.
	 * @param bool $reschedule Whether to schedule the next batch when time runs out.
	 * @return void
	 */
	public static function batch( $run_id, $batch_no = 0, $reschedule = true ) {
		$run = EPI_Pull_Store::get_run( $run_id );

		if ( ! $run || in_array( $run->status, array( 'done', 'failed' ), true ) ) {
			return;
		}

		$lock = get_option( self::LOCK );

		if ( ! is_array( $lock ) || (int) $lock['run_id'] !== (int) $run_id ) {
			return;
		}

		self::lock( $run_id );
		EPI_Pull_Store::update_run( $run_id, array( 'status' => 'running' ) );

		add_filter( 'epi_change_source', array( __CLASS__, 'as_epim' ) );

		$deadline = microtime( true ) + self::batch_seconds();
		$outcome  = true;

		try {
			do {
				$run     = EPI_Pull_Store::get_run( $run_id );
				$outcome = $run ? self::step( $run ) : 'done';
			} while ( true === $outcome && microtime( true ) < $deadline );
		} catch ( Throwable $e ) {
			$outcome = new WP_Error( 'epi_pull_fatal', $e->getMessage() );
		}

		remove_filter( 'epi_change_source', array( __CLASS__, 'as_epim' ) );

		if ( is_wp_error( $outcome ) ) {
			self::finish( $run_id, 'failed', $outcome->get_error_message() );
			return;
		}

		if ( 'done' === $outcome ) {
			self::finish( $run_id, 'done' );
			return;
		}

		if ( $reschedule ) {
			$run = EPI_Pull_Store::get_run( $run_id );
			self::schedule_batch( $run_id, (int) $run->batches + 1, self::batch_pause() );
		}
	}

	/**
	 * Run a pull to the end now, without cron. For tests and WP-CLI.
	 *
	 * @param int $run_id Run ID.
	 * @return object|null The finished run.
	 */
	public static function drain( $run_id ) {
		$guard = 0;

		do {
			self::batch( $run_id, 0, false );
			$run = EPI_Pull_Store::get_run( $run_id );
		} while ( $run && ! in_array( $run->status, array( 'done', 'failed' ), true ) && $guard++ < 1000 );

		return $run;
	}

	/**
	 * Claim writes made during a batch as ePim's.
	 *
	 * @return string
	 */
	public static function as_epim() {
		return EPI_Change_Source::EPIM;
	}

	/**
	 * Whether a pull is running. A lock left by a dead run is cleared here.
	 *
	 * @return bool
	 */
	public static function is_locked() {
		$lock = get_option( self::LOCK );

		if ( ! is_array( $lock ) ) {
			return false;
		}

		$age = time() - (int) ( isset( $lock['time'] ) ? $lock['time'] : 0 );

		// A start that died between taking the lock and recording its run
		// leaves a placeholder with no run id. A minute is far longer than
		// that gap ever takes.
		if ( empty( $lock['run_id'] ) ) {
			if ( $age > MINUTE_IN_SECONDS ) {
				delete_option( self::LOCK );
				return false;
			}

			return true;
		}

		// A batch waiting out its pause, or for the next cron run, is not a dead run.
		if ( $age > self::STALE && ! self::batch_waiting( (int) $lock['run_id'] ) ) {
			EPI_Pull_Store::finish_run( (int) $lock['run_id'], 'failed', __( 'Timed out: no batch finished for 20 minutes.', 'blueworx_client_forum' ) );
			delete_option( self::LOCK );
			return false;
		}

		return true;
	}

	/**
	 * Whether a run has its next batch queued, and not overdue by more than a day.
	 *
	 * @param int $run_id Run ID.
	 * @return bool
	 */
	private static function batch_waiting( $run_id ) {
		$run = EPI_Pull_Store::get_run( $run_id );

		if ( ! $run || in_array( $run->status, array( 'done', 'failed' ), true ) ) {
			return false;
		}

		$due = wp_next_scheduled( self::BATCH_HOOK, array( (int) $run_id, (int) $run->batches ) );

		// A batch overdue for a day on a site nobody visits is not coming, but
		// a quiet site can wait hours for the next visit to run it.
		return $due && time() - $due <= DAY_IN_SECONDS;
	}

	/**
	 * The run that holds the lock.
	 *
	 * @return int Run ID, or 0.
	 */
	public static function running_run_id() {
		if ( ! self::is_locked() ) {
			return 0;
		}

		$lock = get_option( self::LOCK );

		return (int) $lock['run_id'];
	}

	/**
	 * One unit of work on a run.
	 *
	 * @param object $run The run row.
	 * @return true|string|WP_Error true for more to do, 'done', or an error.
	 */
	private static function step( $run ) {
		// Some databases hand back an ISO time as a plain datetime, so say it as ISO again.
		$since_time = '' !== (string) $run->since_utc ? strtotime( $run->since_utc . ' UTC' ) : false;
		$since      = false !== $since_time ? gmdate( 'Y-m-d\TH:i:s\Z', $since_time ) : self::BEGINNING;

		switch ( $run->stage ) {
			case 'categories':
				$categories = EPI_Pull_Client::categories();

				if ( is_wp_error( $categories ) ) {
					return $categories;
				}

				update_option( self::MAP_OPTION, EPI_Pull_Categories::sync( $categories, (bool) $run->is_test ), false );
				EPI_Pull_Store::update_run(
					(int) $run->id,
					array(
						'stage'        => 'products',
						'cursor_start' => 0,
					)
				);
				return true;

			case 'products':
				$page = EPI_Pull_Client::variations( $since, (int) $run->cursor_start );

				if ( is_wp_error( $page ) ) {
					return $page;
				}

				if ( empty( $page['results'] ) && (int) $run->cursor_start < (int) $page['total'] ) {
					return self::short_page( $run, $page );
				}

				$scope = (int) $run->category_id ? EPI_Pull_Categories::scope( (int) $run->category_id ) : array();

				$records = array();

				foreach ( $page['results'] as $raw ) {
					$raw = is_array( $raw ) ? $raw : array();

					if ( $scope ) {
						$record_categories = isset( $raw['ProductCategoryIds'] ) && is_array( $raw['ProductCategoryIds'] ) ? array_map( 'absint', $raw['ProductCategoryIds'] ) : array();

						// A category pull leaves everything outside the category untouched and uncounted.
						if ( ! array_intersect( $record_categories, $scope ) ) {
							continue;
						}
					}

					$records[] = $raw;
				}

				// Find the page's products in one go, not one lookup each.
				$mapped = array_map( array( 'EPI_Pull_Mapper', 'map' ), $records );
				EPI_Pull_Writer::prefetch( $mapped );

				try {
					foreach ( $records as $i => $raw ) {
						self::apply( (int) $run->id, $raw, $mapped[ $i ], (bool) $run->is_test );
					}
				} finally {
					EPI_Pull_Writer::forget_prefetch();
				}

				$next = (int) $run->cursor_start + EPI_Pull_Settings::page_size();

				if ( empty( $page['results'] ) || $next >= $page['total'] ) {
					// A category pull does not act on deletions.
					if ( (int) $run->category_id ) {
						return 'done';
					}

					EPI_Pull_Store::update_run(
						(int) $run->id,
						array(
							'stage'        => 'deleted',
							'cursor_start' => 0,
							'total'        => (int) $page['total'],
						)
					);
				} else {
					EPI_Pull_Store::update_run(
						(int) $run->id,
						array(
							'cursor_start' => $next,
							'total'        => (int) $page['total'],
						)
					);
				}
				return true;

			case 'deleted':
				$page = EPI_Pull_Client::deleted( $since, (int) $run->cursor_start );

				if ( is_wp_error( $page ) ) {
					return $page;
				}

				if ( empty( $page['results'] ) && (int) $run->cursor_start < (int) $page['total'] ) {
					return self::short_page( $run, $page );
				}

				foreach ( $page['results'] as $entry ) {
					foreach ( EPI_Pull_Writer::hide_deleted( is_array( $entry ) ? $entry : array(), (bool) $run->is_test ) as $result ) {
						self::record( (int) $run->id, $result, $result['sku'], $result['name'], 0, $entry );
					}
				}

				$next = (int) $run->cursor_start + EPI_Pull_Settings::page_size();

				if ( empty( $page['results'] ) || $next >= $page['total'] ) {
					return 'done';
				}

				EPI_Pull_Store::update_run( (int) $run->id, array( 'cursor_start' => $next ) );
				return true;
		}

		return 'done';
	}

	/**
	 * The error for an empty page before the end of the list. Finishing on it
	 * would make a part-read list the baseline for the next pull.
	 *
	 * @param object $run  The run row.
	 * @param array  $page The page from the client.
	 * @return WP_Error
	 */
	private static function short_page( $run, array $page ) {
		return new WP_Error(
			'epi_pull_short_page',
			/* translators: 1: offset asked for, 2: total ePim reported. */
			sprintf( __( 'ePim sent an empty page at %1$d of %2$d.', 'blueworx_client_forum' ), (int) $run->cursor_start, (int) $page['total'] )
		);
	}

	/**
	 * Map and write one record, and record what happened.
	 *
	 * @param int   $run_id  Run ID.
	 * @param array $raw     The ePim record.
	 * @param array $product The record mapped, from EPI_Pull_Mapper::map().
	 * @param bool  $dry_run Report what would change; write nothing.
	 * @return void
	 */
	private static function apply( $run_id, array $raw, array $product, $dry_run = false ) {

		if ( '' === $product['sku'] ) {
			$result = array(
				'action'     => 'error',
				'product_id' => 0,
				'changes'    => array(),
				'message'    => __( 'No SKU, so it cannot be matched to a product.', 'blueworx_client_forum' ),
			);
		} else {
			$map    = get_option( self::MAP_OPTION, array() );
			$result = EPI_Pull_Writer::apply( $product, is_array( $map ) ? $map : array(), EPI_Pull_Settings::images_from_epim(), $dry_run );
		}

		self::record( $run_id, $result, $product['sku'], $product['name'], $product['epim_id'], $raw );
	}

	/**
	 * Count a result on the run, and keep the product when something happened.
	 *
	 * @param int    $run_id  Run ID.
	 * @param array  $result  Writer result.
	 * @param string $sku     SKU.
	 * @param string $name    Product name.
	 * @param int    $epim_id ePim variation ID.
	 * @param array  $raw     What ePim sent.
	 * @return void
	 */
	private static function record( $run_id, array $result, $sku, $name, $epim_id, array $raw ) {
		EPI_Pull_Store::bump( $run_id, $result['action'] );

		if ( ! in_array( $result['action'], array( 'added', 'updated', 'hidden', 'error' ), true ) ) {
			return;
		}

		EPI_Pull_Store::add_item(
			$run_id,
			array(
				'product_id' => $result['product_id'],
				'epim_id'    => $epim_id,
				'sku'        => $sku,
				'name'       => $name,
				'action'     => $result['action'],
				'changes'    => $result['changes'],
				'raw'        => $raw,
				'message'    => $result['message'],
			)
		);
	}

	/**
	 * Close the run and release the lock.
	 *
	 * @param int    $run_id  Run ID.
	 * @param string $status  'done' or 'failed'.
	 * @param string $message Why, when failed.
	 * @return void
	 */
	private static function finish( $run_id, $status, $message = '' ) {
		EPI_Pull_Store::finish_run( $run_id, $status, $message );
		delete_option( self::LOCK );
	}

	/**
	 * Hold the lock for a run, with the time of the last sign of life.
	 *
	 * @param int $run_id Run ID.
	 * @return void
	 */
	private static function lock( $run_id ) {
		update_option(
			self::LOCK,
			array(
				'run_id' => (int) $run_id,
				'time'   => time(),
			),
			false
		);
	}

	/**
	 * Queue the next batch to run after a pause. The batch number keeps each
	 * event distinct, or WordPress would drop it as a duplicate of the one just
	 * run. Nothing is started here: the next cron run picks the batch up once it
	 * is due, which on a live site is the server's own timer.
	 *
	 * @param int $run_id   Run ID.
	 * @param int $batch_no Batch number.
	 * @param int $delay    Seconds from now.
	 * @return void
	 */
	private static function schedule_batch( $run_id, $batch_no, $delay ) {
		EPI_Pull_Store::update_run( $run_id, array( 'batches' => (int) $batch_no ) );
		wp_schedule_single_event( time() + (int) $delay, self::BATCH_HOOK, array( (int) $run_id, (int) $batch_no ) );
	}
}
