<?php
/**
 * Admin screens: Search & Replace, Change domain, History.
 *
 * @package Cokama\SearchReplace
 */

namespace Cokama\SearchReplace\Admin;

use Cokama\SearchReplace\Database\BackupStore;
use Cokama\SearchReplace\Database\Runs;
use Cokama\SearchReplace\Database\Tables;
use Cokama\SearchReplace\Engine\Matcher;
use Cokama\SearchReplace\Jobs\SearchReplaceJob;
use Cokama\SearchReplace\Support\RunConfig;
use Cokama\SearchReplace\Vendor\Cokama\Core\Core;
use Cokama\SearchReplace\Vendor\Cokama\Core\Strings;
use Cokama\SearchReplace\Vendor\Cokama\Core\UI;

/**
 * Server-rendered screens. All output is escaped.
 */
final class Screens {

	/**
	 * @var Core
	 */
	private $core;

	/**
	 * @var Ajax
	 */
	private $ajax;

	/**
	 * @param Core $core Core.
	 * @param Ajax $ajax Ajax (for job status).
	 */
	public function __construct( Core $core, Ajax $ajax ) {
		$this->core = $core;
		$this->ajax = $ajax;
	}

	/**
	 * Menu callback.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( (string) $this->core->config( 'capability' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cokama-search-replace' ) );
		}

		$tabs = array(
			'replace' => __( 'Search & replace', 'cokama-search-replace' ),
			'domain'  => __( 'Change domain', 'cokama-search-replace' ),
			'history' => __( 'History & undo', 'cokama-search-replace' ),
		);

		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => $tabs,
			),
			function ( $active ) {
				$running = $this->ajax->job_running();
				$this->render_flash();
				$this->render_running( $running );
				switch ( $active ) {
					case 'domain':
						$this->render_domain( $running );
						break;
					case 'history':
						$this->render_history( $running );
						break;
					default:
						$this->render_replace( $running );
						break;
				}
			}
		);
	}

	/**
	 * One-time result notice after Apply / Undo.
	 *
	 * @return void
	 */
	private function render_flash() {
		$flash = get_option( SearchReplaceJob::FLASH_OPTION, null );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_option( SearchReplaceJob::FLASH_OPTION );

		if ( SearchReplaceJob::MODE_APPLY === $flash['mode'] ) {
			$t   = (array) $flash['totals'];
			$msg = sprintf(
				/* translators: 1: values changed, 2: rows, 3: tables */
				_n(
					'Done. Changed %1$s value in %2$s rows across %3$s tables. The original values are saved, so you can undo this from History & undo.',
					'Done. Changed %1$s values in %2$s rows across %3$s tables. The original values are saved, so you can undo this from History & undo.',
					(int) $t['cells'],
					'cokama-search-replace'
				),
				number_format_i18n( (int) $t['cells'] ),
				number_format_i18n( (int) $t['rows'] ),
				number_format_i18n( (int) $t['tables'] )
			);
			echo '<div class="notice notice-success cokama-sr-flash"><p>' . esc_html( $msg ) . '</p>';
			if ( ! empty( $t['failed'] ) ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: number of rows */
						_n(
							'%s row could not be written (the database refused the new value) and was left unchanged.',
							'%s rows could not be written (the database refused the new value) and were left unchanged.',
							(int) $t['failed'],
							'cokama-search-replace'
						),
						number_format_i18n( (int) $t['failed'] )
					)
				) . '</p>';
			}
			echo '<p><button type="button" class="button" data-cokama-sr-undo="' . esc_attr( (string) $flash['run_id'] ) . '">' . esc_html__( 'Undo this run', 'cokama-search-replace' ) . '</button></p>';
			echo '</div>';
			return;
		}

		if ( SearchReplaceJob::MODE_UNDO === $flash['mode'] ) {
			$msg = sprintf(
				/* translators: %s: number of values */
				_n(
					'Undo finished. Restored %s original value.',
					'Undo finished. Restored %s original values.',
					(int) $flash['restored'],
					'cokama-search-replace'
				),
				number_format_i18n( (int) $flash['restored'] )
			);
			$type = ( (int) $flash['conflicts'] > 0 || (int) $flash['failed'] > 0 ) ? 'warning' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' cokama-sr-flash"><p>' . esc_html( $msg ) . '</p>';
			if ( (int) $flash['conflicts'] > 0 ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: number of values */
						_n(
							'%s value was edited again after this run (or its row was deleted), so it was left as it is now. Its original is still saved in History & undo.',
							'%s values were edited again after this run (or their row was deleted), so they were left as they are now. Their originals are still saved in History & undo.',
							(int) $flash['conflicts'],
							'cokama-search-replace'
						),
						number_format_i18n( (int) $flash['conflicts'] )
					)
				) . '</p>';
			}
			if ( (int) $flash['failed'] > 0 ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: %s: number of values */
						_n(
							'%s value could not be restored by the database.',
							'%s values could not be restored by the database.',
							(int) $flash['failed'],
							'cokama-search-replace'
						),
						number_format_i18n( (int) $flash['failed'] )
					)
				) . '</p>';
			}
			echo '</div>';
		}
	}

	/**
	 * Banner + progress while a run is in progress, and the shared progress bar.
	 *
	 * @param bool $running Whether a job is in progress.
	 * @return void
	 */
	private function render_running( $running ) {
		echo '<div class="cokama-sr-runner" data-cokama-sr-runner' . ( $running ? '' : ' hidden' ) . '>';
		if ( $running ) {
			$state = $this->core->jobs()->load_state( SearchReplaceJob::ID );
			$mode  = is_array( $state ) && isset( $state['mode'] ) ? (string) $state['mode'] : '';
			$label = __( 'A run was interrupted before it finished.', 'cokama-search-replace' );
			if ( SearchReplaceJob::MODE_APPLY === $mode ) {
				$label = __( 'Changes were being applied when this run was interrupted. Everything changed so far is backed up. Resume to finish, or stop and undo it from History & undo.', 'cokama-search-replace' );
			} elseif ( SearchReplaceJob::MODE_UNDO === $mode ) {
				$label = __( 'An undo was interrupted. Resume to finish restoring the original values.', 'cokama-search-replace' );
			} elseif ( SearchReplaceJob::MODE_PREVIEW === $mode ) {
				$label = __( 'A preview was interrupted. Resume it or stop it to start a new one.', 'cokama-search-replace' );
			}
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $label ) . '</p>';
			echo '<p><button type="button" class="button button-primary" data-cokama-sr-resume>' . esc_html( Strings::get( 'resume' ) ) . '</button> ';
			echo '<button type="button" class="button" data-cokama-sr-stop>' . esc_html__( 'Stop', 'cokama-search-replace' ) . '</button></p></div>';
		}
		$progress_html = UI::progress( 'cokama-sr-progress' );
		if ( $running ) {
			$state = $this->core->jobs()->load_state( SearchReplaceJob::ID );
			$pct   = is_array( $state ) && isset( $state['progress'] ) ? max( 0, min( 100, (int) $state['progress'] ) ) : 0;
			// Show where the interrupted run got to, not 0%.
			$progress_html = str_replace(
				array( 'aria-valuenow="0"', 'width:0%', '>0%</span>' ),
				array( 'aria-valuenow="' . $pct . '"', 'width:' . $pct . '%', '>' . $pct . '%</span>' ),
				$progress_html
			);
		}
		echo wp_kses( $progress_html, UI::allowed_html() );
		echo '<p class="cokama-sr-runner__cancel"><button type="button" class="button" data-cokama-sr-cancel hidden>' . esc_html( Strings::get( 'cancel' ) ) . '</button></p>';
		echo '</div>';
		echo '<div class="cokama-sr-errors" data-cokama-sr-errors role="alert" hidden></div>';
	}

	/**
	 * The last preview, if it belongs to this tab.
	 *
	 * @param bool $domain Domain tab.
	 * @return array<string,mixed>|null
	 */
	private function preview_for( $domain ) {
		$preview = get_option( SearchReplaceJob::PREVIEW_OPTION, null );
		if ( ! is_array( $preview ) || empty( $preview['config']['mode'] ) ) {
			return null;
		}
		$is_domain = ( Matcher::MODE_DOMAIN === $preview['config']['mode'] );
		return $is_domain === (bool) $domain ? $preview : null;
	}

	/**
	 * Search & replace tab.
	 *
	 * @param bool $running Job in progress.
	 * @return void
	 */
	private function render_replace( $running ) {
		$preview = $this->preview_for( false );
		$c       = null !== $preview ? (array) $preview['config'] : array();
		$search  = isset( $c['search'] ) ? (string) $c['search'] : '';
		$replace = isset( $c['replace'] ) ? (string) $c['replace'] : '';
		$ignore  = isset( $c['case'] ) && 'ignore' === $c['case'];
		$regex   = isset( $c['mode'] ) && Matcher::MODE_REGEX === $c['mode'];
		$short   = ! empty( $c['short'] );

		echo '<form class="cokama-sr-form" data-cokama-sr-form novalidate>';
		echo '<input type="hidden" name="mode" value="plain" data-cokama-sr-mode>';
		echo '<div class="cokama-sr-card">';
		echo '<h2 class="cokama-sr-card__title">' . esc_html__( 'What to change', 'cokama-search-replace' ) . '</h2>';

		echo '<p class="cokama-sr-field"><label for="cokama-sr-search">' . esc_html__( 'Search for', 'cokama-search-replace' ) . '</label>';
		echo '<input type="text" class="large-text code" id="cokama-sr-search" name="search" value="' . esc_attr( $search ) . '" autocomplete="off" spellcheck="false" required></p>';

		echo '<p class="cokama-sr-field"><label for="cokama-sr-replace">' . esc_html__( 'Replace with', 'cokama-search-replace' ) . '</label>';
		echo '<input type="text" class="large-text code" id="cokama-sr-replace" name="replace" value="' . esc_attr( $replace ) . '" autocomplete="off" spellcheck="false">';
		echo '<span class="description">' . esc_html__( 'Leave empty to delete the matched text.', 'cokama-search-replace' ) . '</span></p>';

		echo '<p class="cokama-sr-short" data-cokama-sr-short hidden><label><input type="checkbox" name="confirm_short" value="1"' . checked( $short, true, false ) . '> ';
		echo esc_html__( 'I understand: very short searches can match inside other words (for example "cat" inside "category").', 'cokama-search-replace' ) . '</label></p>';

		echo '<fieldset class="cokama-sr-field"><legend>' . esc_html__( 'Upper and lower case', 'cokama-search-replace' ) . '</legend>';
		echo '<label class="cokama-sr-radio"><input type="radio" name="case" value="exact"' . checked( ! $ignore, true, false ) . '> ';
		echo '<strong>' . esc_html__( 'Match exactly', 'cokama-search-replace' ) . '</strong> <span class="description">' . esc_html__( 'Searching "Apple" finds "Apple" only, not "apple" or "APPLE".', 'cokama-search-replace' ) . '</span></label>';
		echo '<label class="cokama-sr-radio"><input type="radio" name="case" value="ignore"' . checked( $ignore, true, false ) . '> ';
		echo '<strong>' . esc_html__( 'Ignore case', 'cokama-search-replace' ) . '</strong> <span class="description">' . esc_html__( 'Searching "Apple" also finds "apple" and "APPLE", and replaces them all with exactly what you typed above.', 'cokama-search-replace' ) . '</span></label>';
		echo '</fieldset>';

		echo '<details class="cokama-sr-advanced"' . ( $regex ? ' open' : '' ) . '><summary>' . esc_html__( 'Advanced', 'cokama-search-replace' ) . '</summary>';
		echo '<p><label><input type="checkbox" value="1" data-cokama-sr-regex' . checked( $regex, true, false ) . '> ' . esc_html__( 'Treat the search as a regular expression', 'cokama-search-replace' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'For developers. Type the pattern without delimiters, e.g. colou?r or (\d{4})-(\d{2}). Use $1, $2 in the replacement to reuse captured groups. Off by default: with it off, every character is matched literally.', 'cokama-search-replace' ) . '</p>';
		echo '</details>';
		echo '</div>';

		$this->render_table_picker( $c );
		$this->render_submit( $running );
		echo '</form>';

		if ( null !== $preview ) {
			$this->render_preview( $preview, $running );
		}
	}

	/**
	 * Change domain tab.
	 *
	 * @param bool $running Job in progress.
	 * @return void
	 */
	private function render_domain( $running ) {
		$preview = $this->preview_for( true );
		$c       = null !== $preview ? (array) $preview['config'] : array();
		$old     = isset( $c['old_url'] ) ? (string) $c['old_url'] : '';
		$new     = isset( $c['new_url'] ) ? (string) $c['new_url'] : untrailingslashit( home_url() );
		$www     = null === $preview || ! empty( $c['www'] );

		echo '<form class="cokama-sr-form" data-cokama-sr-form novalidate>';
		echo '<input type="hidden" name="mode" value="domain">';
		echo '<div class="cokama-sr-card">';
		echo '<h2 class="cokama-sr-card__title">' . esc_html__( 'Move this site to a new address', 'cokama-search-replace' ) . '</h2>';
		echo '<p>' . esc_html__( 'Use this after copying a site to a new domain, or moving from http to https. It finds every form the old address is stored in, including the ones a plain search misses.', 'cokama-search-replace' ) . '</p>';

		echo '<p class="cokama-sr-field"><label for="cokama-sr-old">' . esc_html__( 'Old address', 'cokama-search-replace' ) . '</label>';
		echo '<input type="url" class="large-text code" id="cokama-sr-old" name="old_url" value="' . esc_attr( $old ) . '" placeholder="https://old-site.com" autocomplete="off" spellcheck="false" required></p>';

		echo '<p class="cokama-sr-field"><label for="cokama-sr-new">' . esc_html__( 'New address', 'cokama-search-replace' ) . '</label>';
		echo '<input type="url" class="large-text code" id="cokama-sr-new" name="new_url" value="' . esc_attr( $new ) . '" placeholder="https://new-site.com" autocomplete="off" spellcheck="false" required>';
		echo '<span class="description">' . esc_html__( 'Filled in with this site\'s current address. Include https:// and any sub-folder, with no trailing slash.', 'cokama-search-replace' ) . '</span></p>';

		echo '<p><label><input type="checkbox" name="www" value="1"' . checked( $www, true, false ) . '> ' . esc_html__( 'Also change the www / non-www version of the old address', 'cokama-search-replace' ) . '</label></p>';

		echo '<div class="cokama-sr-covers"><p><strong>' . esc_html__( 'This covers:', 'cokama-search-replace' ) . '</strong></p><ul>';
		echo '<li>' . esc_html__( 'http://, https:// and protocol-relative //old-site.com links (all become the new address, so http links are upgraded too)', 'cokama-search-replace' ) . '</li>';
		echo '<li>' . esc_html__( 'JSON-escaped links such as https:\/\/old-site.com used by page builders and blocks', 'cokama-search-replace' ) . '</li>';
		/* translators: %s: example of a URL-encoded address */
		echo '<li>' . esc_html( sprintf( __( 'URL-encoded links such as %s in share buttons and redirects', 'cokama-search-replace' ), 'https%3A%2F%2Fold-site.com' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Links inside serialized settings (widgets, theme options), with lengths fixed so nothing breaks', 'cokama-search-replace' ) . '</li>';
		echo '</ul><p class="description">' . esc_html__( 'It will not touch look-alike domains: old-site.com.au or old-site.company stay as they are. Plain mentions without http or // (such as email addresses) are not changed; use the Search & replace tab for those.', 'cokama-search-replace' ) . '</p></div>';
		echo '</div>';

		$this->render_table_picker( $c );
		$this->render_submit( $running );
		echo '</form>';

		if ( null !== $preview ) {
			$this->render_preview( $preview, $running );
		}
	}

	/**
	 * Table checkboxes.
	 *
	 * @param array<string,mixed> $config Last config (for ticks), or empty for defaults.
	 * @return void
	 */
	private function render_table_picker( array $config ) {
		$tables   = Tables::available();
		$selected = ! empty( $config['tables'] ) ? (array) $config['tables'] : Tables::default_selection();
		$guids    = ! empty( $config['guids'] );

		echo '<div class="cokama-sr-card">';
		echo '<h2 class="cokama-sr-card__title">' . esc_html__( 'Where to look', 'cokama-search-replace' ) . '</h2>';
		echo '<p class="cokama-sr-picker__tools">';
		echo '<button type="button" class="button button-small" data-cokama-sr-pick="core">' . esc_html__( 'WordPress tables', 'cokama-search-replace' ) . '</button> ';
		echo '<button type="button" class="button button-small" data-cokama-sr-pick="all">' . esc_html__( 'All tables', 'cokama-search-replace' ) . '</button> ';
		echo '<button type="button" class="button button-small" data-cokama-sr-pick="none">' . esc_html__( 'None', 'cokama-search-replace' ) . '</button> ';
		echo '<span class="cokama-sr-picker__count" data-cokama-sr-pick-count aria-live="polite"></span>';
		echo '</p>';
		echo '<fieldset class="cokama-sr-picker"><legend class="screen-reader-text">' . esc_html__( 'Tables', 'cokama-search-replace' ) . '</legend>';
		foreach ( $tables as $t ) {
			$id = 'cokama-sr-t-' . md5( $t['name'] );
			echo '<label class="cokama-sr-picker__item" for="' . esc_attr( $id ) . '">';
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="tables[]" value="' . esc_attr( $t['name'] ) . '"' . ( $t['core'] ? ' data-core="1"' : '' ) . checked( in_array( $t['name'], $selected, true ), true, false ) . '> ';
			echo '<span class="cokama-sr-picker__name">' . esc_html( $t['name'] ) . '</span> ';
			echo '<span class="cokama-sr-picker__size">' . esc_html( size_format( (int) $t['bytes'], 1 ) ? (string) size_format( (int) $t['bytes'], 1 ) : '0 B' ) . '</span>';
			echo '</label>';
		}
		echo '</fieldset>';
		echo '<p class="cokama-sr-picker__note description">' . esc_html__( 'Passwords and this plugin\'s own data are never changed.', 'cokama-search-replace' ) . '</p>';
		echo '<p><label><input type="checkbox" name="guids" value="1"' . checked( $guids, true, false ) . '> ' . esc_html__( 'Also change post GUIDs', 'cokama-search-replace' ) . '</label><br>';
		echo '<span class="description">' . esc_html__( 'Usually leave this off. GUIDs are permanent IDs that feed readers use to spot new posts; WordPress recommends never changing them on a live site. Turn it on for a brand-new copy that has never been public.', 'cokama-search-replace' ) . '</span></p>';
		echo '</div>';
	}

	/**
	 * Preview button.
	 *
	 * @param bool $running Job in progress.
	 * @return void
	 */
	private function render_submit( $running ) {
		echo '<p class="cokama-sr-submit"><button type="submit" class="button button-primary button-hero" data-cokama-sr-preview' . disabled( $running, true, false ) . '>' . esc_html__( 'Preview changes', 'cokama-search-replace' ) . '</button> ';
		echo '<span class="description">' . esc_html__( 'Nothing is changed yet. You will see every change first.', 'cokama-search-replace' ) . '</span></p>';
	}

	/**
	 * Preview results.
	 *
	 * @param array<string,mixed> $preview Preview option.
	 * @param bool                $running Job in progress.
	 * @return void
	 */
	private function render_preview( array $preview, $running ) {
		$t       = (array) $preview['totals'];
		$config  = (array) $preview['config'];
		$samples = (array) $preview['samples'];

		echo '<section class="cokama-sr-card cokama-sr-preview" id="cokama-sr-preview" aria-labelledby="cokama-sr-preview-title">';
		echo '<h2 class="cokama-sr-card__title" id="cokama-sr-preview-title">' . esc_html__( 'Preview', 'cokama-search-replace' );
		echo ' <span class="cokama-sr-preview__when">' . esc_html(
			sprintf(
				/* translators: %s: time ago, e.g. "2 mins" */
				__( '%s ago', 'cokama-search-replace' ),
				human_time_diff( (int) $preview['time'], time() )
			)
		) . '</span></h2>';

		if ( empty( $t['cells'] ) ) {
			echo '<p class="cokama-sr-preview__none">' . esc_html__( 'No matches found. Nothing would change.', 'cokama-search-replace' ) . '</p>';
			$this->render_skips( $preview );
			echo '<p><button type="button" class="button" data-cokama-sr-discard>' . esc_html__( 'Clear preview', 'cokama-search-replace' ) . '</button></p>';
			echo '</section>';
			return;
		}

		echo '<p class="cokama-sr-preview__summary">' . esc_html(
			sprintf(
				/* translators: 1: matches, 2: values, 3: rows, 4: tables */
				__( '%1$s matches in %2$s values (%3$s rows) across %4$s tables would change.', 'cokama-search-replace' ),
				number_format_i18n( (int) $t['matches'] ),
				number_format_i18n( (int) $t['cells'] ),
				number_format_i18n( (int) $t['rows'] ),
				number_format_i18n( (int) $t['tables'] )
			)
		) . '</p>';

		if ( self::touches_site_address( $config ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This changes your site address. After applying, you will need to log in again at the new address.', 'cokama-search-replace' ) . '</p></div>';
		}

		$rows = array();
		foreach ( (array) $preview['stats'] as $table => $s ) {
			$note = self::reason_label( (string) $s['reason'] );
			if ( empty( $s['rows'] ) && '' === $note ) {
				continue;
			}
			if ( ! empty( $s['skipped'] ) ) {
				$note = trim(
					$note . ' ' . sprintf(
						/* translators: %s: number of values */
						_n( '%s value left alone (see below).', '%s values left alone (see below).', (int) $s['skipped'], 'cokama-search-replace' ),
						number_format_i18n( (int) $s['skipped'] )
					)
				);
			}
			$rows[] = array(
				'table'  => (string) $table,
				'rows'   => number_format_i18n( (int) $s['rows'] ),
				'values' => number_format_i18n( (int) $s['cells'] ),
				'note'   => $note,
			);
		}
		$table_html = UI::table(
			array(
				'table'  => __( 'Table', 'cokama-search-replace' ),
				'rows'   => __( 'Rows', 'cokama-search-replace' ),
				'values' => __( 'Values', 'cokama-search-replace' ),
				'note'   => __( 'Notes', 'cokama-search-replace' ),
			),
			$rows
		);
		echo wp_kses( $table_html, UI::allowed_html() );

		$this->render_skips( $preview );

		echo '<h3>' . esc_html__( 'Every change, row by row', 'cokama-search-replace' ) . '</h3>';
		if ( count( $samples ) < (int) $t['cells'] ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: 1: shown, 2: total */
					__( 'Showing the first %1$s of %2$s changed values. The counts above include all of them.', 'cokama-search-replace' ),
					number_format_i18n( count( $samples ) ),
					number_format_i18n( (int) $t['cells'] )
				)
			) . '</p>';
		}

		$shown = count( $samples );
		echo '<div class="cokama-sr-samples-toolbar">';
		echo '<button type="button" class="button button-small" data-cokama-sr-tick-all>' . esc_html__( 'Tick all', 'cokama-search-replace' ) . '</button> ';
		echo '<button type="button" class="button button-small" data-cokama-sr-untick-all>' . esc_html__( 'Untick all', 'cokama-search-replace' ) . '</button> ';
		echo '<span class="cokama-sr-samples-count" data-cokama-sr-tick-count aria-live="polite">' . esc_html(
			sprintf(
				/* translators: 1: ticked shown rows, 2: shown rows */
				__( '%1$s of %2$s shown changes ticked', 'cokama-search-replace' ),
				number_format_i18n( $shown ),
				number_format_i18n( $shown )
			)
		) . '</span>';
		if ( $shown < (int) $t['cells'] ) {
			echo ' <span class="cokama-sr-samples-hidden">' . esc_html__( 'Changes not shown in this list will still be made. To leave one alone, narrow your search or untick it here.', 'cokama-search-replace' ) . '</span>';
		}
		echo '</div>';

		echo '<ol class="cokama-sr-samples">';
		foreach ( $samples as $i => $s ) {
			$row_key      = isset( $s['row_key'] ) && is_array( $s['row_key'] ) ? $s['row_key'] : array();
			$row_key_json = wp_json_encode( $row_key );
			if ( ! is_string( $row_key_json ) ) {
				$row_key_json = '{}';
			}
			$tick_id = 'cokama-sr-tick-' . (int) $i;
			$label   = sprintf(
				/* translators: 1: table name, 2: column name, 3: row id */
				__( 'Change %1$s · %2$s · row %3$s', 'cokama-search-replace' ),
				(string) $s['table'],
				(string) $s['column'],
				(string) $s['key']
			);
			echo '<li class="cokama-sr-sample">';
			echo '<p class="cokama-sr-sample__meta">';
			echo '<label for="' . esc_attr( $tick_id ) . '">';
			echo '<input type="checkbox" class="cokama-sr-sample__tick" id="' . esc_attr( $tick_id ) . '" value="1" checked="checked" data-cokama-sr-sample-tick';
			echo ' data-cokama-sr-exclude-table="' . esc_attr( (string) $s['table'] ) . '"';
			echo ' data-cokama-sr-exclude-column="' . esc_attr( (string) $s['column'] ) . '"';
			echo ' data-cokama-sr-exclude-key="' . esc_attr( $row_key_json ) . '">';
			echo '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
			echo '<code>' . esc_html( (string) $s['table'] ) . '</code> · <code>' . esc_html( (string) $s['column'] ) . '</code> · ';
			echo esc_html(
				sprintf(
					/* translators: %s: row id */
					__( 'row %s', 'cokama-search-replace' ),
					(string) $s['key']
				)
			);
			if ( (int) $s['count'] > 1 ) {
				echo ' · ' . esc_html(
					sprintf(
						/* translators: %s: number of matches */
						__( '%s matches', 'cokama-search-replace' ),
						number_format_i18n( (int) $s['count'] )
					)
				);
			}
			echo '</label></p>';
			echo '<div class="cokama-sr-sample__diff">';
			echo wp_kses( '<div class="cokama-sr-sample__side cokama-sr-sample__side--before"><span class="cokama-sr-sample__label">' . esc_html__( 'Before', 'cokama-search-replace' ) . '</span><code>' . self::segments_html( (array) $s['snippet'], false ) . '</code></div>', UI::allowed_html() );
			echo wp_kses( '<div class="cokama-sr-sample__side cokama-sr-sample__side--after"><span class="cokama-sr-sample__label">' . esc_html__( 'After', 'cokama-search-replace' ) . '</span><code>' . self::segments_html( (array) $s['snippet'], true ) . '</code></div>', UI::allowed_html() );
			echo '</div></li>';
		}
		echo '</ol>';

		echo '<div class="cokama-sr-apply">';
		echo '<p><button type="button" class="button button-primary button-hero" data-cokama-sr-apply="' . esc_attr( (string) $preview['id'] ) . '" data-cokama-sr-cells="' . esc_attr( (string) (int) $t['cells'] ) . '" data-cokama-sr-shown="' . esc_attr( (string) $shown ) . '"' . disabled( $running, true, false ) . '>';
		echo esc_html(
			sprintf(
				/* translators: %s: number of values */
				_n( 'Apply changes to %s value', 'Apply changes to %s values', (int) $t['cells'], 'cokama-search-replace' ),
				number_format_i18n( (int) $t['cells'] )
			)
		) . '</button> ';
		echo '<button type="button" class="button" data-cokama-sr-discard>' . esc_html__( 'Discard preview', 'cokama-search-replace' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Before anything is written, the original of every changed value is saved, so you can undo this run from History & undo. A full database backup is still a good idea before large changes.', 'cokama-search-replace' ) . '</p>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Notes about values that were left alone.
	 *
	 * @param array<string,mixed> $preview Preview.
	 * @return void
	 */
	private function render_skips( array $preview ) {
		$skips = isset( $preview['skips'] ) ? (array) $preview['skips'] : array();
		if ( empty( $skips ) ) {
			return;
		}
		$labels = array(
			/* translators: %s: number of values */
			'serialized_unreadable' => __( '%s values hold serialized PHP data in a format this plugin could not read safely, so they were left unchanged.', 'cokama-search-replace' ),
			/* translators: %s: number of values */
			'serialized_invalid'    => __( '%s serialized values would not have been readable after the change, so they were left unchanged.', 'cokama-search-replace' ),
			/* translators: %s: number of values */
			'pattern_error'         => __( '%s values were too large or complex for the regular expression and were left unchanged.', 'cokama-search-replace' ),
		);
		echo '<ul class="cokama-sr-skips">';
		foreach ( $skips as $reason => $n ) {
			if ( ! isset( $labels[ $reason ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- strings above are literal and translated.
			echo '<li>' . esc_html( sprintf( $labels[ $reason ], number_format_i18n( (int) $n ) ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * History & undo tab.
	 *
	 * @param bool $running Job in progress.
	 * @return void
	 */
	private function render_history( $running ) {
		$runs = Runs::all();
		echo '<div class="cokama-sr-card">';
		echo '<h2 class="cokama-sr-card__title">' . esc_html__( 'Applied runs', 'cokama-search-replace' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of runs */
				_n( 'The last %d run keeps its undo data. Older runs are removed automatically.', 'The last %d runs keep their undo data. Older runs are removed automatically.', Runs::keep(), 'cokama-search-replace' ),
				Runs::keep()
			)
		) . '</p>';

		if ( empty( $runs ) ) {
			echo '<p class="cokama-sr-empty">' . esc_html__( 'No changes applied yet. Runs you apply will appear here with an Undo button.', 'cokama-search-replace' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped iwt-table cokama-sr-history"><thead><tr>';
		foreach ( array( __( 'When', 'cokama-search-replace' ), __( 'Change', 'cokama-search-replace' ), __( 'Values', 'cokama-search-replace' ), __( 'Status', 'cokama-search-replace' ), __( 'Undo data', 'cokama-search-replace' ), __( 'Actions', 'cokama-search-replace' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		$have_table = BackupStore::exists();
		foreach ( $runs as $id => $run ) {
			$stats  = $have_table ? BackupStore::stats( (string) $id ) : array(
				'rows'  => 0,
				'bytes' => 0,
			);
			$status = (string) $run['status'];
			echo '<tr>';
			echo '<td>' . esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $run['time'] ) ) . '</td>';
			echo '<td><code>' . esc_html( self::short( (string) $run['from'] ) ) . '</code> → <code>' . esc_html( self::short( (string) $run['to'] ) ) . '</code>';
			if ( Matcher::MODE_DOMAIN === $run['mode'] ) {
				echo ' <span class="iwt-pill">' . esc_html__( 'domain', 'cokama-search-replace' ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $run['cells'] ) ) . '</td>';
			echo '<td>' . esc_html( self::status_label( $status, $running, (int) $stats['rows'] ) ) . '</td>';
			echo '<td>' . esc_html( $stats['rows'] > 0 ? (string) size_format( max( 1, (int) $stats['bytes'] ), $stats['bytes'] >= 1024 ? 1 : 0 ) : '—' ) . '</td>';
			echo '<td class="cokama-sr-history__actions">';
			if ( $stats['rows'] > 0 && Runs::STATUS_UNDONE !== $status ) {
				echo '<button type="button" class="button" data-cokama-sr-undo="' . esc_attr( (string) $id ) . '"' . disabled( $running, true, false ) . '>' . esc_html__( 'Undo', 'cokama-search-replace' ) . '</button> ';
			}
			echo '<button type="button" class="button-link button-link-delete" data-cokama-sr-delete-run="' . esc_attr( (string) $id ) . '"' . disabled( $running, true, false ) . '>' . esc_html__( 'Delete undo data', 'cokama-search-replace' ) . '</button>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Undo puts back the original value of every cell this run changed. If a value was edited again since, it is left as it is now, so newer work is never overwritten. When undoing several runs, undo the newest first.', 'cokama-search-replace' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Status wording.
	 *
	 * @param string $status  Stored status.
	 * @param bool   $running Job in progress.
	 * @param int    $left    Backup rows left.
	 * @return string
	 */
	private static function status_label( $status, $running, $left ) {
		switch ( $status ) {
			case Runs::STATUS_DONE:
				return __( 'Applied', 'cokama-search-replace' );
			case Runs::STATUS_UNDONE:
				return __( 'Undone', 'cokama-search-replace' );
			case Runs::STATUS_PARTIAL_UNDO:
				return sprintf(
					/* translators: %s: number of values */
					__( 'Partly undone: %s values had changed again and were left as they are', 'cokama-search-replace' ),
					number_format_i18n( $left )
				);
			case Runs::STATUS_RUN:
				return $running ? __( 'In progress', 'cokama-search-replace' ) : __( 'Stopped part-way (changes so far can be undone)', 'cokama-search-replace' );
		}
		return $status;
	}

	/**
	 * Explain why a table was skipped.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	private static function reason_label( $reason ) {
		switch ( $reason ) {
			case 'no_key':
				return __( 'Skipped: this table has no primary key, so changes could not be undone safely.', 'cokama-search-replace' );
			case 'unreadable':
				return __( 'Skipped: the table could not be read.', 'cokama-search-replace' );
			case 'query_failed':
				return __( 'Stopped: the database returned an error while reading this table.', 'cokama-search-replace' );
		}
		return '';
	}

	/**
	 * Whether the config would change siteurl/home.
	 *
	 * @param array<string,mixed> $config Config.
	 * @return bool
	 */
	private static function touches_site_address( array $config ) {
		$home = untrailingslashit( (string) get_option( 'home' ) );
		$site = untrailingslashit( (string) get_option( 'siteurl' ) );
		$m    = RunConfig::matcher( $config );
		return null !== $m->first_match( $home ) || null !== $m->first_match( $site );
	}

	/**
	 * Render snippet segments.
	 *
	 * @param array<string,mixed> $snippet Snippet::build() output.
	 * @param bool                $after   After side.
	 * @return string Escaped HTML.
	 */
	public static function segments_html( array $snippet, $after ) {
		$html = ! empty( $snippet['cut_start'] ) ? '<span class="cokama-sr-ellipsis">…</span>' : '';
		foreach ( (array) $snippet['segments'] as $seg ) {
			if ( ! is_array( $seg ) || ! isset( $seg[0], $seg[1] ) ) {
				continue;
			}
			if ( 't' === $seg[0] ) {
				$html .= esc_html( (string) $seg[1] );
				continue;
			}
			$text = $after ? ( isset( $seg[2] ) ? (string) $seg[2] : '' ) : (string) $seg[1];
			if ( '' === $text ) {
				$html .= '<mark class="cokama-sr-removed" title="' . esc_attr__( 'removed', 'cokama-search-replace' ) . '">∅</mark>';
				continue;
			}
			$html .= '<mark>' . esc_html( $text ) . '</mark>';
		}
		if ( ! empty( $snippet['cut_end'] ) ) {
			$html .= '<span class="cokama-sr-ellipsis">…</span>';
		}
		return $html;
	}

	/**
	 * Shorten long text for tables.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function short( $text ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > 60 ) {
			return mb_substr( $text, 0, 57, 'UTF-8' ) . '…';
		}
		return $text;
	}
}
