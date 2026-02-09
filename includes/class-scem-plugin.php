<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SCEM_Plugin {
	const GLOBAL_RULES_OPTION = 'scem_global_rules';
	const UPCOMING_OPTION     = 'scem_upcoming_expirations';
	const CRON_HOOK           = 'scem_hourly_expiration_scan';

	/**
	 * @var SCEM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var SCEM_Rule_Engine
	 */
	private $engine;

	/**
	 * @var SCEM_Admin
	 */
	private $admin;

	/**
	 * @var SCEM_REST_Controller
	 */
	private $rest;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->engine = new SCEM_Rule_Engine();
		$this->admin  = new SCEM_Admin( $this->engine );
		$this->rest   = new SCEM_REST_Controller( $this->engine );

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'rest_api_init', array( $this->rest, 'register_routes' ) );
		add_filter( 'render_block', array( $this, 'filter_rendered_block' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'apply_global_rules' ), 20 );
		add_action( self::CRON_HOOK, array( $this, 'scan_upcoming_expirations' ) );
		add_action( 'init', array( $this, 'visitor_fallback_scan' ) );
	}

	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}

		if ( false === get_option( self::GLOBAL_RULES_OPTION, false ) ) {
			add_option( self::GLOBAL_RULES_OPTION, array() );
		}
	}

	public static function deactivate() {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'smart-content-expiry-manager', false, dirname( plugin_basename( SCEM_PLUGIN_FILE ) ) . '/languages' );
	}

	public function register_assets() {
		wp_register_script(
			'scem-editor',
			SCEM_PLUGIN_URL . 'assets/js/editor.js',
			array( 'wp-blocks', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-hooks', 'wp-compose', 'wp-api-fetch' ),
			SCEM_VERSION,
			true
		);

		wp_localize_script(
			'scem-editor',
			'SCEMEditor',
			array(
				'timezone' => wp_timezone_string(),
				'restUrl'  => esc_url_raw( rest_url( 'scem/v1/preview' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);

		wp_register_script( 'scem-frontend', SCEM_PLUGIN_URL . 'assets/js/frontend.js', array(), SCEM_VERSION, true );
		wp_register_style( 'scem-admin', SCEM_PLUGIN_URL . 'assets/css/admin.css', array(), SCEM_VERSION );
	}

	public function enqueue_editor_assets() {
		wp_enqueue_script( 'scem-editor' );
	}

	public function enqueue_frontend_assets() {
		wp_enqueue_script( 'scem-frontend' );
	}

	public function register_shortcode() {
		add_shortcode( 'smart_expire', array( $this->engine, 'render_shortcode' ) );
	}

	public function filter_rendered_block( $block_content, $block ) {
		return $this->engine->filter_block_content( $block_content, $block );
	}

	public function apply_global_rules( $content ) {
		if ( ! is_singular() || is_admin() ) {
			return $content;
		}

		$post = get_post();
		if ( ! $post ) {
			return $content;
		}

		return $this->engine->apply_global_rules_to_content( $content, $post );
	}

	public function scan_upcoming_expirations() {
		$items = $this->engine->get_upcoming_expirations();
		update_option( self::UPCOMING_OPTION, $items, false );
		update_option( 'scem_last_scan', time(), false );
	}

	public function visitor_fallback_scan() {
		$last_scan = (int) get_option( 'scem_last_scan', 0 );
		if ( time() - $last_scan > 30 * MINUTE_IN_SECONDS ) {
			$this->scan_upcoming_expirations();
		}
	}
}
