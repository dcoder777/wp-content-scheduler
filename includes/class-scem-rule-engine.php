<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SCEM_Rule_Engine {
	public function filter_block_content( $content, $block ) {
		$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();
		if ( empty( $attrs['scemRuleEnabled'] ) || empty( $attrs['scemRule'] ) || ! is_array( $attrs['scemRule'] ) ) {
			return $content;
		}

		$rule      = $attrs['scemRule'];
		$processed = $this->apply_rule_to_content( $content, $rule );
		$data_rule = wp_json_encode( $rule );

		return sprintf(
			'<div class="scem-scheduled" data-scem-rule="%s">%s</div>',
			esc_attr( $data_rule ),
			$processed
		);
	}

	public function render_shortcode( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'start'    => '',
				'end'      => '',
				'action'   => 'hide',
				'message'  => '',
				'template' => '',
			),
			$atts,
			'smart_expire'
		);

		$rule = array(
			'start'             => sanitize_text_field( $atts['start'] ),
			'end'               => sanitize_text_field( $atts['end'] ),
			'action'            => sanitize_key( $atts['action'] ),
			'replacementType'   => 'custom',
			'customReplacement' => wp_kses_post( $atts['message'] ),
			'templateId'        => absint( $atts['template'] ),
		);

		$processed = $this->apply_rule_to_content( do_shortcode( $content ), $rule );
		return sprintf( '<span class="scem-scheduled" data-scem-rule="%s">%s</span>', esc_attr( wp_json_encode( $rule ) ), $processed );
	}

	public function apply_global_rules_to_content( $content, $post ) {
		$rules = get_option( SCEM_Plugin::GLOBAL_RULES_OPTION, array() );
		if ( empty( $rules ) || ! is_array( $rules ) ) {
			return $content;
		}

		foreach ( $rules as $rule ) {
			if ( ! $this->rule_applies_to_post_type( $rule, $post->post_type ) ) {
				continue;
			}

			$content = $this->apply_rule_to_content( $content, $rule );
		}

		return $content;
	}

	public function apply_rule_to_content( $content, $rule ) {
		$state = $this->get_rule_state( $rule );
		if ( 'visible' === $state ) {
			return $content;
		}

		$action = isset( $rule['action'] ) ? sanitize_key( $rule['action'] ) : 'hide';
		if ( 'scheduled_hidden' === $state ) {
			$show_between = ! empty( $rule['showBetween'] );
			if ( $show_between || ! empty( $rule['hideBeforeStart'] ) ) {
				return '';
			}

			return $content;
		}

		switch ( $action ) {
			case 'replace':
				$replacement_type = isset( $rule['replacementType'] ) ? sanitize_key( $rule['replacementType'] ) : 'custom';
				if ( 'template' === $replacement_type && ! empty( $rule['templateId'] ) ) {
					$template = get_post( absint( $rule['templateId'] ) );
					if ( $template && 'publish' === $template->post_status ) {
						return apply_filters( 'the_content', $template->post_content );
					}
				}

				if ( 'block' === $replacement_type && ! empty( $rule['templateId'] ) ) {
					$block = get_post( absint( $rule['templateId'] ) );
					if ( $block && 'publish' === $block->post_status ) {
						return do_blocks( $block->post_content );
					}
				}

				if ( ! empty( $rule['customReplacement'] ) ) {
					return wp_kses_post( $rule['customReplacement'] );
				}

				return '';
			case 'hide':
			default:
				return '';
		}
	}

	public function get_rule_state( $rule, $timestamp = null ) {
		$timestamp    = null === $timestamp ? current_time( 'timestamp' ) : (int) $timestamp;
		$start        = $this->parse_datetime( isset( $rule['start'] ) ? $rule['start'] : '' );
		$end          = $this->parse_datetime( isset( $rule['end'] ) ? $rule['end'] : '' );
		$show_between = ! empty( $rule['showBetween'] );

		if ( $show_between ) {
			if ( $start && $timestamp < $start ) {
				return 'scheduled_hidden';
			}
			if ( $end && $timestamp > $end ) {
				return 'expired';
			}
			return 'visible';
		}

		if ( $start && $timestamp < $start ) {
			return 'scheduled_hidden';
		}
		if ( $end && $timestamp > $end ) {
			return 'expired';
		}

		return 'visible';
	}

	public function parse_datetime( $date_string ) {
		$date_string = is_string( $date_string ) ? trim( $date_string ) : '';
		if ( '' === $date_string ) {
			return null;
		}

		$date = date_create_immutable( $date_string, wp_timezone() );
		if ( ! $date ) {
			return null;
		}

		return $date->getTimestamp();
	}

	public function get_upcoming_expirations() {
		$now   = current_time( 'timestamp' );
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
			)
		);
		$items = array();

		foreach ( $posts as $post ) {
			$blocks = parse_blocks( $post->post_content );
			$this->collect_rules_from_blocks( $blocks, $post, $items, $now );
		}

		usort(
			$items,
			function( $a, $b ) {
				return $a['timestamp'] <=> $b['timestamp'];
			}
		);

		return array_slice( $items, 0, 100 );
	}

	private function collect_rules_from_blocks( $blocks, $post, &$items, $now ) {
		foreach ( $blocks as $block ) {
			$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();
			if ( ! empty( $attrs['scemRuleEnabled'] ) && ! empty( $attrs['scemRule'] ) && is_array( $attrs['scemRule'] ) ) {
				$end = $this->parse_datetime( isset( $attrs['scemRule']['end'] ) ? $attrs['scemRule']['end'] : '' );
				if ( $end && $end >= $now ) {
					$items[] = array(
						'post_id'    => $post->ID,
						'post_title' => $post->post_title,
						'block_name' => isset( $block['blockName'] ) ? $block['blockName'] : 'core/paragraph',
						'timestamp'  => $end,
						'display'    => wp_date( 'Y-m-d H:i', $end, wp_timezone() ),
					);
				}
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->collect_rules_from_blocks( $block['innerBlocks'], $post, $items, $now );
			}
		}
	}

	private function rule_applies_to_post_type( $rule, $post_type ) {
		$scope = isset( $rule['scope'] ) ? sanitize_key( $rule['scope'] ) : 'all';
		if ( 'all' === $scope ) {
			return true;
		}

		$types = isset( $rule['postTypes'] ) && is_array( $rule['postTypes'] ) ? array_map( 'sanitize_key', $rule['postTypes'] ) : array();
		return in_array( $post_type, $types, true );
	}
}
