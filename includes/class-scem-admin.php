<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SCEM_Admin {
	/**
	 * @var SCEM_Rule_Engine
	 */
	private $engine;

	public function __construct( $engine ) {
		$this->engine = $engine;

		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_init', array( $this, 'handle_global_rules_submit' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( false !== strpos( $hook, 'scem' ) ) {
			wp_enqueue_style( 'scem-admin' );
		}
	}

	public function register_menus() {
		add_menu_page(
			__( 'Content Expiry', 'smart-content-expiry-manager' ),
			__( 'Content Expiry', 'smart-content-expiry-manager' ),
			'manage_options',
			'scem',
			array( $this, 'render_global_rules_page' ),
			'dashicons-clock',
			58
		);

		add_submenu_page(
			'scem',
			__( 'Upcoming Expirations', 'smart-content-expiry-manager' ),
			__( 'Upcoming Expirations', 'smart-content-expiry-manager' ),
			'edit_posts',
			'scem-upcoming',
			array( $this, 'render_upcoming_page' )
		);
	}

	public function handle_global_rules_submit() {
		if ( ! is_admin() || ! isset( $_POST['scem_global_rules_nonce'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'scem_save_global_rules', 'scem_global_rules_nonce' );

		$rules_raw = isset( $_POST['scem_rules'] ) ? wp_unslash( $_POST['scem_rules'] ) : '[]';
		$decoded   = json_decode( $rules_raw, true );

		$rules = array();
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				$rules[] = array(
					'name'             => sanitize_text_field( isset( $rule['name'] ) ? $rule['name'] : '' ),
					'start'            => sanitize_text_field( isset( $rule['start'] ) ? $rule['start'] : '' ),
					'end'              => sanitize_text_field( isset( $rule['end'] ) ? $rule['end'] : '' ),
					'action'           => sanitize_key( isset( $rule['action'] ) ? $rule['action'] : 'hide' ),
					'showBetween'      => ! empty( $rule['showBetween'] ),
					'scope'            => sanitize_key( isset( $rule['scope'] ) ? $rule['scope'] : 'all' ),
					'postTypes'        => isset( $rule['postTypes'] ) && is_array( $rule['postTypes'] ) ? array_map( 'sanitize_key', $rule['postTypes'] ) : array(),
					'replacementType'  => sanitize_key( isset( $rule['replacementType'] ) ? $rule['replacementType'] : 'custom' ),
					'customReplacement'=> wp_kses_post( isset( $rule['customReplacement'] ) ? $rule['customReplacement'] : '' ),
					'templateId'       => absint( isset( $rule['templateId'] ) ? $rule['templateId'] : 0 ),
				);
			}
		}

		update_option( SCEM_Plugin::GLOBAL_RULES_OPTION, $rules, false );

		wp_safe_redirect( admin_url( 'admin.php?page=scem&updated=1' ) );
		exit;
	}

	public function render_global_rules_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$rules      = get_option( SCEM_Plugin::GLOBAL_RULES_OPTION, array() );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		?>
		<div class="wrap scem-admin-wrap">
			<h1><?php esc_html_e( 'Smart Content Expiry Manager', 'smart-content-expiry-manager' ); ?></h1>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Global rules updated.', 'smart-content-expiry-manager' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Define JSON rules that apply to all content or selected post types.', 'smart-content-expiry-manager' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'scem_save_global_rules', 'scem_global_rules_nonce' ); ?>
				<textarea name="scem_rules" rows="18" class="large-text code"><?php echo esc_textarea( wp_json_encode( $rules, JSON_PRETTY_PRINT ) ); ?></textarea>
				<p class="description">
					<?php esc_html_e( 'Each rule supports: name, start, end, action(hide|replace), showBetween, scope(all|types), postTypes[], replacementType(custom|template|block), customReplacement, templateId.', 'smart-content-expiry-manager' ); ?>
				</p>
				<h2><?php esc_html_e( 'Available Post Types', 'smart-content-expiry-manager' ); ?></h2>
				<ul>
					<?php foreach ( $post_types as $post_type ) : ?>
						<li><code><?php echo esc_html( $post_type->name ); ?></code> — <?php echo esc_html( $post_type->label ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php submit_button( __( 'Save Rules', 'smart-content-expiry-manager' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function render_upcoming_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$items = get_option( SCEM_Plugin::UPCOMING_OPTION, array() );
		?>
		<div class="wrap scem-admin-wrap">
			<h1><?php esc_html_e( 'Upcoming Expirations', 'smart-content-expiry-manager' ); ?></h1>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post', 'smart-content-expiry-manager' ); ?></th>
						<th><?php esc_html_e( 'Block', 'smart-content-expiry-manager' ); ?></th>
						<th><?php esc_html_e( 'Expires At', 'smart-content-expiry-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'No upcoming expirations found. Save content and wait for the scanner.', 'smart-content-expiry-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<tr>
								<td>
									<a href="<?php echo esc_url( get_edit_post_link( $item['post_id'] ) ); ?>"><?php echo esc_html( $item['post_title'] ); ?></a>
								</td>
								<td><code><?php echo esc_html( $item['block_name'] ); ?></code></td>
								<td><?php echo esc_html( $item['display'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
