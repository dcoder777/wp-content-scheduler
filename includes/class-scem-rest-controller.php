<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SCEM_REST_Controller {
	/**
	 * @var SCEM_Rule_Engine
	 */
	private $engine;

	public function __construct( $engine ) {
		$this->engine = $engine;
	}

	public function register_routes() {
		register_rest_route(
			'scem/v1',
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_rule' ),
				'permission_callback' => array( $this, 'can_edit' ),
				'args'                => array(
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
					'rule'    => array(
						'type'     => 'object',
						'required' => true,
					),
					'time'    => array(
						'type' => 'integer',
					),
				),
			)
		);

		register_rest_route(
			'scem/v1',
			'/upcoming',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_upcoming' ),
				'permission_callback' => array( $this, 'can_edit' ),
			)
		);
	}

	public function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	public function preview_rule( WP_REST_Request $request ) {
		$content = wp_kses_post( $request->get_param( 'content' ) );
		$rule    = $request->get_param( 'rule' );
		$time    = (int) $request->get_param( 'time' );

		if ( ! is_array( $rule ) ) {
			return new WP_Error( 'invalid_rule', __( 'Rule must be an object.', 'smart-content-expiry-manager' ), array( 'status' => 400 ) );
		}

		$state   = $this->engine->get_rule_state( $rule, $time ?: null );
		$render  = $this->engine->apply_rule_to_content( $content, $rule );

		return rest_ensure_response(
			array(
				'state'   => $state,
				'content' => $render,
			)
		);
	}

	public function get_upcoming() {
		return rest_ensure_response( get_option( SCEM_Plugin::UPCOMING_OPTION, array() ) );
	}
}
