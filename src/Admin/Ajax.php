<?php
/**
 * AJAX endpoints: validate a request before the job starts, discard a preview, delete a backup.
 *
 * @package Cokama\SearchReplace
 */

namespace Cokama\SearchReplace\Admin;

use Cokama\SearchReplace\Database\Runs;
use Cokama\SearchReplace\Database\Tables;
use Cokama\SearchReplace\Jobs\SearchReplaceJob;
use Cokama\SearchReplace\Support\Exclusions;
use Cokama\SearchReplace\Support\Pending;
use Cokama\SearchReplace\Support\RunConfig;
use Cokama\SearchReplace\Support\Sanitize;
use Cokama\SearchReplace\Vendor\Cokama\Core\Core;

/**
 * Plugin AJAX handlers. Every handler checks a nonce and the capability.
 */
final class Ajax {

	const NONCE = 'cokama_sr_admin';

	/**
	 * @var Core
	 */
	private $core;

	/**
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_cokama_sr_prepare', array( $this, 'prepare' ) );
		add_action( 'wp_ajax_cokama_sr_discard', array( $this, 'discard' ) );
		add_action( 'wp_ajax_cokama_sr_delete_run', array( $this, 'delete_run' ) );
	}

	/**
	 * Register the search/replace term sanitiser with the Settings API.
	 *
	 * Nothing is stored under this option name; it only declares the callback
	 * so sanitize_option() can apply it.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'cokama_sr',
			'cokama_sr_search_term',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( Sanitize::class, 'term' ),
				'show_in_rest'      => false,
				'default'           => '',
			)
		);
	}

	/**
	 * Capability check (nonce is verified at the top of each handler).
	 *
	 * @return void
	 */
	private function guard() {
		if ( ! current_user_can( (string) $this->core->config( 'capability' ) ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'Sorry, you are not allowed to do that.', 'cokama-search-replace' ) ) ), 403 );
		}
	}

	/**
	 * Whether a job is in progress (and not abandoned).
	 *
	 * @return bool
	 */
	public function job_running() {
		$jobs  = $this->core->jobs();
		$state = $jobs->load_state( SearchReplaceJob::ID );
		return is_array( $state ) && empty( $state['done'] ) && empty( $state['cancelled'] ) && ! $jobs->is_stale( $state );
	}

	/**
	 * Validate a preview / apply / undo request and return a one-time token for the job.
	 *
	 * @return void
	 */
	public function prepare() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();

		if ( $this->job_running() ) {
			wp_send_json_error( array( 'messages' => array( __( 'Another run is still in progress. Resume or stop it first.', 'cokama-search-replace' ) ) ), 409 );
		}

		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';

		if ( SearchReplaceJob::MODE_PREVIEW === $what ) {
			$input          = array();
			$key_fields     = array( 'mode', 'case', 'www', 'guids', 'confirm_short' );
			$term_fields    = array( 'search', 'replace' );
			$address_fields = array( 'old_url', 'new_url' );

			foreach ( $key_fields as $field ) {
				if ( isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ) {
					$input[ $field ] = sanitize_key( wp_unslash( (string) $_POST[ $field ] ) );
				}
			}

			foreach ( $term_fields as $field ) {
				if ( isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ) {
					$input[ $field ] = sanitize_option( 'cokama_sr_search_term', wp_unslash( (string) $_POST[ $field ] ) );
					if ( Sanitize::$last_invalid_utf8 ) {
						$input['_invalid_utf8'] = true;
					}
				}
			}

			foreach ( $address_fields as $field ) {
				if ( isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ) {
					$input[ $field ] = sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) );
				}
			}

			$input['tables'] = isset( $_POST['tables'] ) && is_array( $_POST['tables'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['tables'] ) )
				: array();

			$built = RunConfig::from_input( $input, Tables::available_names() );
			if ( ! empty( $built['errors'] ) ) {
				wp_send_json_error( array( 'messages' => $built['errors'] ), 400 );
			}
			$token = Pending::put(
				array(
					'mode'   => SearchReplaceJob::MODE_PREVIEW,
					'config' => $built['config'],
				),
				get_current_user_id()
			);
			wp_send_json_success( array( 'token' => $token ) );
		}

		if ( SearchReplaceJob::MODE_APPLY === $what ) {
			$preview_id = isset( $_POST['preview_id'] ) ? sanitize_key( wp_unslash( $_POST['preview_id'] ) ) : '';
			$preview    = get_option( SearchReplaceJob::PREVIEW_OPTION, null );
			if ( ! is_array( $preview ) || '' === $preview_id || ! hash_equals( (string) $preview['id'], $preview_id ) ) {
				wp_send_json_error( array( 'messages' => array( __( 'This preview is out of date. Run the preview again, then apply.', 'cokama-search-replace' ) ) ), 409 );
			}
			if ( empty( $preview['totals']['cells'] ) ) {
				wp_send_json_error( array( 'messages' => array( __( 'The preview found nothing to change.', 'cokama-search-replace' ) ) ), 400 );
			}
			$raw_exclude = isset( $_POST['exclude'] ) && is_array( $_POST['exclude'] )
				? map_deep( wp_unslash( $_POST['exclude'] ), 'sanitize_text_field' )
				: array();
			$items       = array();
			foreach ( $raw_exclude as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$items[] = array(
					'table'  => isset( $row['table'] ) ? sanitize_text_field( (string) $row['table'] ) : '',
					'column' => isset( $row['column'] ) ? sanitize_text_field( (string) $row['column'] ) : '',
					'key'    => isset( $row['key'] ) ? sanitize_text_field( (string) $row['key'] ) : '',
				);
			}
			$checked = Exclusions::validate( $items, isset( $preview['samples'] ) ? (array) $preview['samples'] : array() );
			if ( ! empty( $checked['rejected'] ) ) {
				wp_send_json_error( array( 'messages' => array( __( 'That exclusion list does not match this preview. Refresh the preview and try again.', 'cokama-search-replace' ) ) ), 400 );
			}
			$shown  = isset( $preview['samples'] ) ? count( (array) $preview['samples'] ) : 0;
			$hidden = max( 0, (int) $preview['totals']['cells'] - $shown );
			if ( 0 === $hidden && count( $checked['items'] ) >= $shown ) {
				wp_send_json_error( array( 'messages' => array( __( 'Every shown change is unticked, so there is nothing to apply.', 'cokama-search-replace' ) ) ), 400 );
			}
			// Apply exactly what was previewed, re-checked against today's table list.
			$config           = (array) $preview['config'];
			$config['tables'] = Tables::filter_allowed( (array) $config['tables'] );
			if ( empty( $config['tables'] ) ) {
				wp_send_json_error( array( 'messages' => array( __( 'The tables in this preview no longer exist.', 'cokama-search-replace' ) ) ), 400 );
			}
			$token = Pending::put(
				array(
					'mode'       => SearchReplaceJob::MODE_APPLY,
					'config'     => $config,
					'preview_id' => $preview_id,
					'exclusions' => $checked['items'],
				),
				get_current_user_id()
			);
			wp_send_json_success( array( 'token' => $token ) );
		}

		if ( SearchReplaceJob::MODE_UNDO === $what ) {
			$run_id = isset( $_POST['run_id'] ) ? sanitize_key( wp_unslash( $_POST['run_id'] ) ) : '';
			$run    = Runs::get( $run_id );
			if ( null === $run || Runs::STATUS_UNDONE === $run['status'] ) {
				wp_send_json_error( array( 'messages' => array( __( 'There is nothing left to undo for this run.', 'cokama-search-replace' ) ) ), 400 );
			}
			$token = Pending::put(
				array(
					'mode'   => SearchReplaceJob::MODE_UNDO,
					'run_id' => $run_id,
				),
				get_current_user_id()
			);
			wp_send_json_success( array( 'token' => $token ) );
		}

		wp_send_json_error( array( 'messages' => array( 'unknown request' ) ), 400 );
	}

	/**
	 * Forget the current preview.
	 *
	 * @return void
	 */
	public function discard() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		delete_option( SearchReplaceJob::PREVIEW_OPTION );
		wp_send_json_success();
	}

	/**
	 * Delete a run's undo data.
	 *
	 * @return void
	 */
	public function delete_run() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		if ( $this->job_running() ) {
			wp_send_json_error( array( 'messages' => array( __( 'Wait for the current run to finish first.', 'cokama-search-replace' ) ) ), 409 );
		}
		$run_id = isset( $_POST['run_id'] ) ? sanitize_key( wp_unslash( $_POST['run_id'] ) ) : '';
		if ( null === Runs::get( $run_id ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'That run no longer exists.', 'cokama-search-replace' ) ) ), 404 );
		}
		Runs::delete( $run_id );
		wp_send_json_success();
	}
}
