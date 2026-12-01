<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\SearchReplace
 */

namespace Cokama\SearchReplace;

use Cokama\SearchReplace\Admin\Ajax;
use Cokama\SearchReplace\Admin\Screens;
use Cokama\SearchReplace\Database\BackupStore;
use Cokama\SearchReplace\Jobs\SearchReplaceJob;
use Cokama\SearchReplace\Vendor\Cokama\Core\Core;

/**
 * Singleton plugin entry.
 */
final class Plugin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Capability required for every screen and action.
	 *
	 * On multisite only super admins may use it: users and usermeta are shared by
	 * every site, so a site admin must never be able to rewrite them.
	 *
	 * @return string
	 */
	public static function capability() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Boot core, job, menu, AJAX.
	 *
	 * @return void
	 */
	public function boot() {
		if ( null !== $this->core ) {
			return;
		}

		$this->core = Core::boot(
			array(
				'plugin_file'   => COKAMA_SR_FILE,
				'slug'          => 'cokama-search-replace',
				'prefix'        => 'cokama_sr',
				'name'          => __( 'Search & Replace', 'cokama-search-replace' ),
				'version'       => COKAMA_SR_VERSION,
				'text_domain'   => 'cokama-search-replace',
				'capability'    => self::capability(),
				'wporg_url'     => 'https://wordpress.org/plugins/cokama-search-replace/',
				'description'   => __( 'Search and replace across your database with a free row-by-row preview and one-click undo.', 'cokama-search-replace' ),
				'icon'          => 'dashicons-search',
				'tagline'       => __( 'See every change before it happens, and undo any run with one click.', 'cokama-search-replace' ),
				'site_page_url' => 'https://iworks.ie/wp-tools/search-replace/',
				'service_line'  => __( 'Changing your domain? iWorks Ireland can manage the whole move, redirects and all →', 'cokama-search-replace' ),
			)
		);

		$this->core->jobs()->add( new SearchReplaceJob() );

		$ajax = new Ajax( $this->core );
		$ajax->hooks();

		$screens = new Screens( $this->core, $ajax );
		$this->core->menu()->add_submenu(
			__( 'Search & Replace', 'cokama-search-replace' ),
			__( 'Search & Replace', 'cokama-search-replace' ),
			'cokama-search-replace',
			array( $screens, 'render' )
		);

		add_action( 'admin_init', array( BackupStore::class, 'maybe_install' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Plugin JS/CSS on our screen only.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( null === $this->core || false === strpos( (string) $hook, 'cokama-search-replace' ) ) {
			return;
		}
		wp_enqueue_script(
			'cokama-sr-admin',
			COKAMA_SR_URL . 'assets/js/admin.js',
			array( 'cokama-sr-iwt-core' ),
			COKAMA_SR_VERSION,
			true
		);
		wp_localize_script(
			'cokama-sr-admin',
			'cokama_srAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( Ajax::NONCE ),
				'jobsNonce' => wp_create_nonce( 'cokama_sr_jobs' ),
				'jobId'     => SearchReplaceJob::ID,
				'strings'   => array(
					'preparing'    => __( 'Checking your request…', 'cokama-search-replace' ),
					'failed'       => __( 'Something went wrong. Reload the page and try again.', 'cokama-search-replace' ),
					'stopped'      => __( 'Stopped.', 'cokama-search-replace' ),
					/* translators: %d: number of tables */
					'selected'     => __( '%d selected', 'cokama-search-replace' ),
					/* translators: 1: ticked shown rows, 2: shown rows */
					'ticked'       => __( '%1$s of %2$s shown changes ticked', 'cokama-search-replace' ),
					/* translators: %s: number of values */
					'applyOne'     => __( 'Apply changes to %s value', 'cokama-search-replace' ),
					/* translators: %s: number of values */
					'applyMany'    => __( 'Apply changes to %s values', 'cokama-search-replace' ),
					'confirmDel'   => __( 'Delete the undo data for this run? You will no longer be able to undo it.', 'cokama-search-replace' ),
					'leaveWarning' => __( 'A run is in progress. If you leave, you can resume it later.', 'cokama-search-replace' ),
				),
			)
		);
		wp_enqueue_style(
			'cokama-sr-admin',
			COKAMA_SR_URL . 'assets/css/admin.css',
			array( 'cokama-sr-iwt-core' ),
			COKAMA_SR_VERSION
		);
	}
}
