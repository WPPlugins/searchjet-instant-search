<?php
/**
 * A full reindex that runs in small steps in the background and carries on where it stopped.
 *
 * @package SearchJet
 * @since 2.10.0
 */

namespace SearchJet\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One job per site, kept in an option: id, state, next offset, counts. A step sends batches of 100 pages until a time
 * budget is used, then schedules the next step (WP-Cron), so a PHP time limit, a closed browser tab or a restart loses
 * nothing: the next step continues from the saved offset with the same reindex id. The service is told the run is
 * complete only after the last page. A busy service (429, 5xx, network) makes the job wait and try again, with growing
 * delays; after five failures in a row it stops and says why. States: running, paused, done, failed, canceled.
 */
class ReindexJob {

	const OPTION       = 'searchjet_reindex_job';
	const HOOK         = 'searchjet_reindex_step';
	const LOCK         = 'searchjet_reindex_lock';
	const BATCH        = 100;
	const MAX_FAILURES = 5;
	const MAX_WAIT     = 900;

	/** @var Reindexer|object|null Replaces the real reindexer in tests. */
	private static $reindexer = null;

	public static function init() {
		add_action( self::HOOK, array( self::class, 'cron_step' ) );
		add_action( 'init', array( self::class, 'self_heal' ) );
		add_action( 'searchjet_reindex_finished', array( self::class, 'record_finished' ) );
		add_action( 'searchjet_reindex_failed', array( self::class, 'record_failed' ) );
	}

	/** What a finished reindex has always done: the task list, today's count, fresh plan numbers. */
	public static function record_finished( $job ): void {
		try {
			\SearchJet\Services\PlanManager::clear_cache();
			TaskStatusTracker::recordCompletedTask(
				'reindex-' . time() . '-' . wp_generate_uuid4(),
				'reindex',
				array( 'mode' => 'full', 'post_count' => (int) ( $job['sent'] ?? 0 ) )
			);
			\SearchJet\Services\PlanManager::record_reindex_today();
			if ( class_exists( '\\SearchJet\\Admin\\EnhancedSettingsPage' ) ) {
				\SearchJet\Admin\EnhancedSettingsPage::refreshFromApi();
			}
		} catch ( \Throwable $e ) {
			error_log( '[SearchJet] reindex bookkeeping failed: ' . $e->getMessage() );
		}
	}

	public static function record_failed( $job ): void {
		try {
			TaskStatusTracker::recordFailedTask(
				'reindex-' . time() . '-' . wp_generate_uuid4(),
				'reindex',
				array( 'error' => (string) ( $job['error'] ?? '' ) )
			);
		} catch ( \Throwable $e ) {
			error_log( '[SearchJet] reindex bookkeeping failed: ' . $e->getMessage() );
		}
	}

	/** For tests: an object with reindex_batch(), count_indexable() and complete_run(). */
	public static function use_reindexer( $reindexer ) {
		self::$reindexer = $reindexer;
	}

	private static function reindexer() {
		return self::$reindexer ? self::$reindexer : new Reindexer();
	}

	/** @return array The job, or an empty array. */
	public static function get(): array {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) ? $job : array();
	}

	private static function save( array $job ): void {
		$job['updated'] = time();
		update_option( self::OPTION, $job, false );
	}

	public static function is_active( ?array $job = null ): bool {
		$job = null === $job ? self::get() : $job;
		return isset( $job['state'] ) && in_array( $job['state'], array( 'running', 'paused' ), true );
	}

	/**
	 * What the screens show.
	 *
	 * @return array{state:string,sent:int,total:int,percent:int,message:string,error:string,next_in:int,id:string}
	 */
	public static function status(): array {
		$job   = self::get();
		$total = (int) ( $job['total'] ?? 0 );
		$sent  = (int) ( $job['sent'] ?? 0 );
		$state = (string) ( $job['state'] ?? 'idle' );
		return array(
			'state'   => $state,
			'sent'    => $sent,
			'total'   => $total,
			'percent' => 'done' === $state ? 100 : ( $total > 0 ? (int) min( 99, floor( $sent * 100 / $total ) ) : 0 ),
			'message' => (string) ( $job['message'] ?? '' ),
			'error'   => (string) ( $job['error'] ?? '' ),
			'next_in' => max( 0, (int) ( $job['next_at'] ?? 0 ) - time() ),
			'id'      => (string) ( $job['id'] ?? '' ),
		);
	}

	/**
	 * Begin a full reindex. If one is already running or paused, that one carries on instead of a second starting.
	 *
	 * @return array{ok:bool,reason?:string}
	 */
	public static function start(): array {
		if ( self::is_active() ) {
			return array( 'ok' => false, 'reason' => 'already_running' );
		}
		$total = (int) self::reindexer()->count_indexable();
		$job   = array(
			'id'       => wp_generate_uuid4(),
			'state'    => 'running',
			'offset'   => 0,
			'sent'     => 0,
			'total'    => $total,
			'started'  => time(),
			'failures' => 0,
			'next_at'  => 0,
			'error'    => '',
			'message'  => '',
		);
		self::save( $job );
		self::schedule( 1 );
		return array( 'ok' => true );
	}

	public static function pause(): void {
		$job = self::get();
		if ( 'running' === ( $job['state'] ?? '' ) ) {
			$job['state'] = 'paused';
			self::save( $job );
			self::unschedule();
		}
	}

	public static function resume(): void {
		$job = self::get();
		if ( 'paused' === ( $job['state'] ?? '' ) ) {
			$job['state']    = 'running';
			$job['next_at']  = 0;
			$job['failures'] = 0;
			self::save( $job );
			self::schedule( 1 );
		}
	}

	/** Cancel: nothing is completed, so the service removes nothing and the run expires by itself. */
	public static function cancel(): void {
		$job = self::get();
		if ( self::is_active( $job ) ) {
			$job['state']   = 'canceled';
			$job['message'] = 'Canceled. Search was left as it was.';
			self::save( $job );
			self::unschedule();
		}
	}

	private static function schedule( int $seconds ): void {
		self::unschedule();
		wp_schedule_single_event( time() + max( 1, $seconds ), self::HOOK );
	}

	private static function unschedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( $next ) {
			wp_unschedule_event( $next, self::HOOK );
		}
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** If a job is running but nothing is scheduled (cron was lost), schedule the next step. */
	public static function self_heal(): void {
		$job = self::get();
		if ( 'running' === ( $job['state'] ?? '' ) && ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule( 5 );
		}
	}

	public static function cron_step(): void {
		self::step();
	}

	/** Seconds to wait after the $n-th failure in a row, or the service's own request if it gave one. */
	public static function backoff( int $failures, int $retry_after = 0 ): int {
		if ( $retry_after > 0 ) {
			return min( self::MAX_WAIT, $retry_after ) + self::jitter( 5 );
		}
		return min( self::MAX_WAIT, 30 * ( 2 ** max( 0, $failures - 1 ) ) ) + self::jitter( 10 );
	}

	private static function jitter( int $max ): int {
		return function_exists( 'wp_rand' ) ? (int) wp_rand( 0, $max ) : mt_rand( 0, $max );
	}

	/** Whether an error answer is worth trying again later. */
	public static function is_retryable( array $result ): bool {
		$error = (string) ( $result['error'] ?? '' );
		if ( in_array( $error, array( 'rate_limited', 'request_error' ), true ) ) {
			return true;
		}
		if ( 'http_error' === $error ) {
			$code = (int) ( $result['http_code'] ?? 0 );
			return 408 === $code || $code >= 500;
		}
		return false;
	}

	/**
	 * Run one step: send batches until the time budget is used, then schedule the next step. Safe to call from cron or
	 * from the admin screen; only one step runs at a time.
	 *
	 * @param float $budget Seconds to spend (also kept under half the PHP time limit).
	 * @return array status()
	 */
	public static function step( float $budget = 20.0 ): array {
		$job = self::get();
		if ( 'running' !== ( $job['state'] ?? '' ) ) {
			return self::status();
		}
		if ( (int) ( $job['next_at'] ?? 0 ) > time() ) {
			return self::status(); // waiting out a busy service
		}
		if ( get_transient( self::LOCK ) ) {
			return self::status(); // another step is running
		}
		set_transient( self::LOCK, 1, 90 );

		$limit = (int) @ini_get( 'max_execution_time' );
		if ( $limit > 0 ) {
			$budget = min( $budget, $limit * 0.5 );
		}
		$started  = microtime( true );
		$reindexer = self::reindexer();
		$delay    = (int) apply_filters( 'searchjet_reindex_pause', 2 );

		try {
			do {
				$offset = (int) $job['offset'];
				$result = $reindexer->reindex_batch( $offset, self::BATCH, 0 === $offset, (string) $job['id'] );
				$result = is_array( $result ) ? $result : array();

				if ( isset( $result['error'] ) ) {
					$job['failures'] = (int) $job['failures'] + 1;
					if ( self::is_retryable( $result ) && $job['failures'] < self::MAX_FAILURES ) {
						$wait            = self::backoff( $job['failures'], (int) ( $result['retry_after'] ?? 0 ) );
						$job['next_at']  = time() + $wait;
						$job['message']  = 'SearchJet is busy. Carrying on in a few minutes.';
						self::save( $job );
						self::schedule( $wait );
						return self::status();
					}
					$job['state']   = 'failed';
					$job['error']   = (string) ( $result['message'] ?? $result['error'] );
					$job['message'] = 'Reindex stopped. Search was left as it was.';
					self::save( $job );
					self::unschedule();
					do_action( 'searchjet_reindex_failed', $job );
					return self::status();
				}

				$scanned = (int) ( $result['scanned'] ?? 0 );
				if ( 0 === $scanned ) {
					return self::finish( $job );
				}
				$job['offset']   = $offset + self::BATCH;
				$job['sent']     = (int) $job['sent'] + (int) ( $result['count'] ?? 0 );
				$job['failures'] = 0;
				$job['next_at']  = 0;
				$job['message']  = '';
				self::save( $job ); // saved after every batch: a crash loses at most one batch
				if ( $delay > 0 ) {
					usleep( 250000 );
				}
			} while ( ( microtime( true ) - $started ) < $budget );

			self::schedule( max( 1, $delay ) );
			return self::status();
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/** The last page is in: tell the service, and do what a finished reindex always did. */
	private static function finish( array $job ): array {
		if ( (int) $job['sent'] < 1 ) {
			$job['state']   = 'failed';
			$job['error']   = 'No indexable content was found. Check the Exclusions tab post type and status settings.';
			$job['message'] = 'Nothing to reindex.';
			self::save( $job );
			self::unschedule();
			do_action( 'searchjet_reindex_failed', $job );
			return self::status();
		}
		self::reindexer()->complete_run( (string) $job['id'] );
		$job['state']   = 'done';
		$job['message'] = sprintf( 'Reindexing completed. %d documents were sent to SearchJet.', (int) $job['sent'] );
		self::save( $job );
		self::unschedule();
		update_option( 'searchjet_last_reindex_time', time() );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'searchjet_document_count' );
		}
		do_action( 'searchjet_reindex_finished', $job );
		return self::status();
	}
}
