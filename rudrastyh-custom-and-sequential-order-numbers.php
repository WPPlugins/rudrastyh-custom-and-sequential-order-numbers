<?php
/*
 * Plugin Name: Rudrastyh Custom and Sequential Order Numbers
 * Description: Add custom and sequential order number settings to WooCommerce.
 * Version: 1.0
 * Author: Misha Rudrastyh
 * Author URI: https://rudrastyh.com
 * Requires Plugins: woocommerce
 * Domain Path: /languages
 * Text Domain: rudrastyh-custom-and-sequential-order-numbers
 * License: GPL v2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', plugin_basename( __FILE__ ), true );
		}
	}
);

final class CSON_Order_Numbers {
	private $rule_options = array();

	public function __construct() {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 21 );
		add_action( 'woocommerce_sections_cson_order_numbers', array( $this, 'render_sections' ) );
		add_action( 'woocommerce_settings_cson_order_numbers', array( $this, 'render_settings' ) );
		add_action( 'woocommerce_settings_save_cson_order_numbers', array( $this, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'woocommerce_new_order', array( $this, 'assign_sequential_order_number' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'assign_sequential_order_number' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'assign_sequential_order_number' ), 20, 2 );
		add_filter( 'woocommerce_order_number', array( $this, 'format_order_number' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_manual_order_number_field' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_manual_order_number' ), 60, 2 );
		add_action( 'admin_notices', array( $this, 'show_manual_order_number_notice' ) );
		add_action( 'init', array( $this, 'enable_custom_order_tracking' ), 20 );
	}

	public function add_settings_tab( $tabs ) {
		$tabs['cson_order_numbers'] = __( 'Order Numbers', 'rudrastyh-custom-and-sequential-order-numbers' );
		return $tabs;
	}

	public function render_sections() {
		global $current_section;

		$sections = array(
			'general'       => __( 'General', 'rudrastyh-custom-and-sequential-order-numbers' ),
			'prefix_suffix' => __( 'Prefix & suffix rules', 'rudrastyh-custom-and-sequential-order-numbers' ),
		);

		echo '<ul class="subsubsub">';
		$separator = '';
		foreach ( $sections as $section_id => $section_label ) {
			$current = ( empty( $current_section ) && 'general' === $section_id ) || $current_section === $section_id;
			$url = add_query_arg(
				array(
					'page'    => 'wc-settings',
					'tab'     => 'cson_order_numbers',
					'section' => $section_id,
				),
				admin_url( 'admin.php' )
			);

			echo wp_kses_post( $separator );
			printf(
				'<li><a href="%1$s" class="%2$s">%3$s</a></li>',
				esc_url( $url ),
				$current ? 'current' : '',
				esc_html( $section_label )
			);
			$separator = ' | ';
		}
		echo '</ul><div class="clear"></div>';
	}

	public function render_settings() {
		global $current_section;

		if ( 'prefix_suffix' === $current_section ) {
			$template = get_option( '_cson_order_number_template', '{order_number}' );
			$rules = get_option( '_cson_prefix_suffix_rules', array() );
			$rules = is_array( $rules ) ? array_values( array_filter( $rules, 'is_array' ) ) : array();
			?>
			<h2><?php esc_html_e( 'Prefix & suffix rules', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row" class="titledesc">
						<label for="cson-order-number-template"><?php esc_html_e( 'Default template', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></label>
					</th>
					<td class="forminp">
						<input id="cson-order-number-template" type="text" name="cson_order_number_template" value="<?php echo esc_attr( $template ); ?>" class="regular-text">
						<p class="description"><?php
						/* translators: 1: {prefix} placeholder, 2: {suffix} placeholder, 3: {F} placeholder, 4: {ds} placeholder, 5: {M} placeholder, 6: {m} placeholder, 7: {d} placeholder, 8: {D} placeholder, 9: {y} placeholder, 10: {Y} placeholder. */
						printf( wp_kses_post( __( 'Configure your order numbers with custom prefixes and suffixes. You can use conditional values %1$s and %2$s which can be configured below and dynamic date values like %3$s (December), %4$s (01st), %5$s (Dec), %6$s (12), %7$s (01), %8$s (Tue), %9$s (26), and %10$s (2026).', 'rudrastyh-custom-and-sequential-order-numbers' ) ), '<code>{prefix}</code>', '<code>{suffix}</code>', '<code>{F}</code>', '<code>{ds}</code>', '<code>{M}</code>', '<code>{m}</code>', '<code>{d}</code>', '<code>{D}</code>', '<code>{y}</code>', '<code>{Y}</code>' );
						?></p>
					</td>
				</tr>
				<tr>
					<th scope="row" class="titledesc"><?php esc_html_e( 'Conditions', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
					<td class="forminp">
						<div class="cson-rules-table-wrap">
							<table class="widefat striped cson-rules-table" id="cson-rules-table">
								<thead>
									<tr>
										<th scope="col"><?php esc_html_e( 'Condition', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Value', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Prefix', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Suffix', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
										<th scope="col"></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $rules as $index => $rule ) : ?>
										<?php $this->render_rule_row( $index, $rule ); ?>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<p class="cson-rules-empty" <?php echo empty( $rules ) ? '' : 'hidden'; ?>><?php esc_html_e( 'No conditions added yet.', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
						<p><button type="button" class="button button-compact" id="cson-add-rule"><?php esc_html_e( 'Add condition', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></button></p>
						<template id="cson-rule-template"><?php $this->render_rule_row( '__index__' ); ?></template>
					</td>
				</tr>
			</table>
			<?php
			return;
		}

		if ( ! empty( $current_section ) && 'general' !== $current_section ) {
			return;
		}

		?>
		<h2><?php esc_html_e( 'Order numbers', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></h2>
		<?php
		$order_number_type = get_option( '_cson_order_number_type', 'sequential' );
		$minimum_digits = absint( get_option( '_cson_minimum_digits', 0 ) );
		$start_number = absint( get_option( '_cson_start_number', 1 ) );
		$manual_order_numbers = get_option( '_cson_manual_order_numbers', 'no' );
		$order_tracking = get_option( '_cson_order_tracking', 'no' );
		if ( ! in_array( $order_number_type, array( 'sequential', 'order_id' ), true ) ) {
			$order_number_type = 'sequential';
		}
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row" class="titledesc"><?php esc_html_e( 'Order numbers', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
				<td class="forminp">
					<fieldset>
						<label for="cson-order-number-type-sequential">
							<input id="cson-order-number-type-sequential" type="radio" name="cson_order_number_type" value="sequential" <?php checked( $order_number_type, 'sequential' ); ?>>
							<?php esc_html_e( 'Sequential', 'rudrastyh-custom-and-sequential-order-numbers' ); ?>
						</label><br />
						<label for="cson-order-number-type-order-id">
							<input id="cson-order-number-type-order-id" type="radio" name="cson_order_number_type" value="order_id" <?php checked( $order_number_type, 'order_id' ); ?>>
							<?php esc_html_e( 'Order ID', 'rudrastyh-custom-and-sequential-order-numbers' ); ?>
						</label>
					</fieldset>
					<p class="description"><?php esc_html_e( 'By default, the plugin generates order numbers in sequential order, but you can use the Order ID option if you want to use the plugin’s other formatting features.', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row" class="titledesc">
					<label for="cson-minimum-digits"><?php esc_html_e( 'Minimum digits', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></label>
				</th>
				<td class="forminp">
					<input id="cson-minimum-digits" type="number" name="cson_minimum_digits" min="0" step="1" value="<?php echo esc_attr( $minimum_digits ); ?>" class="small-text">
					<p class="description"><?php esc_html_e( 'Pad order numbers with leading zeros to reach this length. For example, set to 5 to show "00001" instead of "1". Set to 0 to not use this option.', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row" class="titledesc">
					<label for="cson-start-number"><?php esc_html_e( 'Start number', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></label>
				</th>
				<td class="forminp">
					<input id="cson-start-number" type="number" name="cson_start_number" min="1" step="1" value="<?php echo esc_attr( $start_number ); ?>" class="small-text">
					<p class="description"><?php esc_html_e( 'The start number will be the first number for your order. For example, if you enter 100 as the starting number, the first order number will be 100.', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row" class="titledesc"><?php esc_html_e( 'Manual order numbers', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
				<td class="forminp">
					<fieldset>
						<label for="cson-manual-order-numbers">
							<input id="cson-manual-order-numbers" type="checkbox" name="cson_manual_order_numbers" value="yes" <?php checked( $manual_order_numbers, 'yes' ); ?>>
							<?php esc_html_e( 'Enabled', 'rudrastyh-custom-and-sequential-order-numbers' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Use this option if you want to manually set order numbers when editing orders', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row" class="titledesc"><?php esc_html_e( 'Order tracking', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></th>
				<td class="forminp">
					<fieldset>
						<label for="cson-order-tracking">
							<input id="cson-order-tracking" type="checkbox" name="cson_order_tracking" value="yes" <?php checked( $order_tracking, 'yes' ); ?>>
							<?php esc_html_e( 'Enabled', 'rudrastyh-custom-and-sequential-order-numbers' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Allow customers to track their orders using custom order numbers in the [woocommerce_order_tracking] shortcode.', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></p>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	public function enqueue_admin_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';

		if ( 'wc-settings' !== $page || 'cson_order_numbers' !== $tab || 'prefix_suffix' !== $section ) {
			return;
		}

		$style_path = plugin_dir_path( __FILE__ ) . 'assets/styles.css';
		$script_path = plugin_dir_path( __FILE__ ) . 'assets/scripts.js';

		wp_enqueue_style(
			'cson-settings',
			plugin_dir_url( __FILE__ ) . 'assets/styles.css',
			array( 'woocommerce_admin_styles' ),
			file_exists( $style_path ) ? filemtime( $style_path ) : '0.1.0'
		);
		wp_enqueue_script(
			'cson-settings',
			plugin_dir_url( __FILE__ ) . 'assets/scripts.js',
			array( 'jquery', 'wc-enhanced-select' ),
			file_exists( $script_path ) ? filemtime( $script_path ) : '0.1.0',
			true
		);
	}

	private function get_rule_conditions() {
		return array(
			'product_category' => __( 'Product category', 'rudrastyh-custom-and-sequential-order-numbers' ),
			'product_tag'      => __( 'Product tag', 'rudrastyh-custom-and-sequential-order-numbers' ),
			'product_brand'    => __( 'Product brand', 'rudrastyh-custom-and-sequential-order-numbers' ),
			'payment_method'   => __( 'Payment method', 'rudrastyh-custom-and-sequential-order-numbers' ),
			'country'          => __( 'Country', 'rudrastyh-custom-and-sequential-order-numbers' ),
		);
	}

	private function get_rule_select_options( $condition ) {
		if ( isset( $this->rule_options[ $condition ] ) ) {
			return $this->rule_options[ $condition ];
		}

		if ( in_array( $condition, array( 'product_category', 'product_tag', 'product_brand' ), true ) ) {
			$taxonomies = array(
				'product_category' => 'product_cat',
				'product_tag'      => 'product_tag',
				'product_brand'    => 'product_brand',
			);
			$taxonomy = $taxonomies[ $condition ];
			if ( ! taxonomy_exists( $taxonomy ) ) {
				$this->rule_options[ $condition ] = array();
				return $this->rule_options[ $condition ];
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			if ( is_wp_error( $terms ) ) {
				$this->rule_options[ $condition ] = array();
				return $this->rule_options[ $condition ];
			}

			$options = array();
			foreach ( $terms as $term ) {
				$options[ (string) $term->term_id ] = $term->name;
			}
			$this->rule_options[ $condition ] = $options;
			return $this->rule_options[ $condition ];
		}

		if ( 'payment_method' === $condition ) {
			$options = array();
			if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
				foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
					$options[ $gateway->id ] = $gateway->get_method_title();
				}
			}
			$this->rule_options[ $condition ] = $options;
			return $this->rule_options[ $condition ];
		}

		if ( 'country' === $condition && function_exists( 'WC' ) && WC()->countries ) {
			$this->rule_options[ $condition ] = WC()->countries->get_countries();
			return $this->rule_options[ $condition ];
		}

		$this->rule_options[ $condition ] = array();
		return $this->rule_options[ $condition ];
	}

	private function render_rule_row( $index, $rule = array() ) {
		$conditions = $this->get_rule_conditions();
		$condition = isset( $rule['condition'] ) && isset( $conditions[ $rule['condition'] ] ) ? $rule['condition'] : 'product_category';
		$value = isset( $rule['value'] ) ? $rule['value'] : '';
		$prefix = isset( $rule['prefix'] ) ? $rule['prefix'] : '';
		$suffix = isset( $rule['suffix'] ) ? $rule['suffix'] : '';
		?>
		<tr class="cson-rule-row" data-index="<?php echo esc_attr( $index ); ?>">
			<td>
				<select class="cson-rule-condition" name="cson_rules[<?php echo esc_attr( $index ); ?>][condition]">
					<?php foreach ( $conditions as $condition_id => $condition_label ) : ?>
						<option value="<?php echo esc_attr( $condition_id ); ?>" <?php selected( $condition, $condition_id ); ?>><?php echo esc_html( $condition_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td class="cson-rule-value-cell">
				<?php foreach ( $conditions as $condition_id => $condition_label ) : ?>
					<?php
					$options = $this->get_rule_select_options( $condition_id );
					$is_country = 'country' === $condition_id;
					$uses_select2 = in_array( $condition_id, array( 'product_category', 'product_tag', 'product_brand', 'country' ), true );
					$selected_values = $is_country ? (array) $value : array( (string) $value );
					$active = $condition === $condition_id;
					?>
					<div class="cson-rule-value-group" data-condition="<?php echo esc_attr( $condition_id ); ?>" <?php echo $active ? '' : 'hidden'; ?>>
						<select
							name="cson_rules[<?php echo esc_attr( $index ); ?>][values][<?php echo esc_attr( $condition_id ); ?>]<?php echo $is_country ? '[]' : ''; ?>"
							class="<?php echo $uses_select2 && $active ? 'wc-enhanced-select' : ''; ?>"
							data-cson-enhanced="<?php echo $uses_select2 ? 'yes' : 'no'; ?>"
							style="width: 100%;"
							data-placeholder="<?php echo esc_attr( __( 'Select a value', 'rudrastyh-custom-and-sequential-order-numbers' ) ); ?>"
							<?php echo $is_country ? 'multiple="multiple"' : ''; ?>
							<?php disabled( ! $active ); ?>
						>
							<?php if ( ! $is_country ) : ?>
								<option value=""><?php esc_html_e( 'Select a value', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></option>
							<?php endif; ?>
							<?php foreach ( $options as $option_value => $option_label ) : ?>
								<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( in_array( (string) $option_value, array_map( 'strval', $selected_values ), true ) ); ?>><?php echo esc_html( $option_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endforeach; ?>
			</td>
			<td><input type="text" class="regular-text cson-rule-prefix" name="cson_rules[<?php echo esc_attr( $index ); ?>][prefix]" value="<?php echo esc_attr( $prefix ); ?>"></td>
			<td><input type="text" class="regular-text cson-rule-suffix" name="cson_rules[<?php echo esc_attr( $index ); ?>][suffix]" value="<?php echo esc_attr( $suffix ); ?>"></td>
			<td><a href="#" class="button-link-delete cson-remove-rule"><?php esc_html_e( 'Remove', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></button></td>
		</tr>
		<?php
	}

	public function assign_sequential_order_number( $order_id, $order = null ) {
		if ( 'sequential' !== get_option( '_cson_order_number_type', 'sequential' ) ) {
			return;
		}

		$order = $order instanceof WC_Order ? $order : ( $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id ) );
		if ( ! $order || $order->meta_exists( '_cson_order_number' ) ) {
			return;
		}

		$order_number = $this->get_next_order_number( $order->get_id() );
		if ( $order_number < 1 ) {
			return;
		}

		$order->update_meta_data( '_cson_order_number', (string) $order_number );
		$order->save_meta_data();
	}

	private function get_next_order_number( $exclude_order_id = 0 ) {
		global $wpdb;

		$start_number = max( 1, absint( get_option( '_cson_start_number', 1 ) ) );
		if ( false === get_option( '_cson_sequence_counter', false ) ) {
			$existing_order_ids = wc_get_orders(
				array(
					'limit'   => 1,
					'orderby' => 'id',
					'order'   => 'DESC',
					'return'  => 'ids',
					'status'  => array_keys( wc_get_order_statuses() ),
				)
			);
			$highest_order_id = $existing_order_ids ? absint( reset( $existing_order_ids ) ) : 0;
			$initial_value = max( $start_number - 1, $highest_order_id );
			add_option( '_cson_sequence_counter', $initial_value, '', false );
		}

		$minimum_previous_value = $start_number - 1;
		if ( false === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(GREATEST(CAST(option_value AS UNSIGNED), %d) + 1) WHERE option_name = %s",
				$minimum_previous_value,
				'_cson_sequence_counter'
			)
		) ) {
			return 0;
		}

		wp_cache_delete( '_cson_sequence_counter', 'options' );
		$order_number = absint( $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) );
		while ( $order_number > 0 && $this->is_order_number_in_use( (string) $order_number, $exclude_order_id ) ) {
			if ( false === $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(GREATEST(CAST(option_value AS UNSIGNED), %d) + 1) WHERE option_name = %s",
					$minimum_previous_value,
					'_cson_sequence_counter'
				)
			) ) {
				return 0;
			}
			wp_cache_delete( '_cson_sequence_counter', 'options' );
			$order_number = absint( $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) );
		}

		return $order_number;
	}

	private function is_order_number_in_use( $order_number, $exclude_order_id = 0 ) {
		$matches = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'exclude'    => $exclude_order_id ? array( absint( $exclude_order_id ) ) : array(),
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => '_cson_order_number',
					'value'   => (string) $order_number,
					'compare' => '=',
					),
					array(
						'key'     => '_cson_manual_order_number',
					'value'   => (string) $order_number,
					'compare' => '=',
					),
				),
			)
		);
		if ( $matches ) {
			return true;
		}

		if ( is_numeric( $order_number ) ) {
			$existing_order = wc_get_order( absint( $order_number ) );
			if ( $existing_order && (int) $existing_order->get_id() !== (int) $exclude_order_id ) {
				return '' === $existing_order->get_meta( '_cson_order_number', true ) && '' === $existing_order->get_meta( '_cson_manual_order_number', true );
			}
		}

		return false;
	}

	public function format_order_number( $order_number, $order ) {
		if ( ! $order instanceof WC_Order || is_a( $order, 'WC_Order_Refund' ) ) {
			return (string) $order_number;
		}

		$manual_number = $order->get_meta( '_cson_manual_order_number', true );
		if ( is_scalar( $manual_number ) && '' !== (string) $manual_number ) {
			$number = (string) $manual_number;
		} elseif ( 'sequential' === get_option( '_cson_order_number_type', 'sequential' ) ) {
			$custom_number = $order->get_meta( '_cson_order_number', true );
			$number = is_scalar( $custom_number ) && '' !== (string) $custom_number ? (string) $custom_number : (string) $order->get_id();
		} else {
			$number = (string) $order->get_id();
		}

		$minimum_digits = absint( get_option( '_cson_minimum_digits', 0 ) );
		if ( $minimum_digits > strlen( $number ) && ctype_digit( $number ) ) {
			$number = str_pad( $number, $minimum_digits, '0', STR_PAD_LEFT );
		}

		$conditional_values = $this->get_conditional_prefix_suffix( $order );
		$template = get_option( '_cson_order_number_template', '{order_number}' );
		$template = is_string( $template ) && '' !== $template ? $template : '{order_number}';
		$formatted_number = strtr(
			$template,
			array(
				'{order_number}' => $number,
				'{prefix}'       => $conditional_values['prefix'],
				'{suffix}'       => $conditional_values['suffix'],
			)
		);

		return strtr( $formatted_number, $this->get_order_date_placeholders( $order ) );
	}

	private function get_conditional_prefix_suffix( $order ) {
		$values = array(
			'prefix' => '',
			'suffix' => '',
		);
		$rules = get_option( '_cson_prefix_suffix_rules', array() );
		if ( ! is_array( $rules ) ) {
			return $values;
		}

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! $this->order_matches_rule( $order, $rule ) ) {
				continue;
			}
			if ( '' === $values['prefix'] && ! empty( $rule['prefix'] ) ) {
				$values['prefix'] = (string) $rule['prefix'];
			}
			if ( '' === $values['suffix'] && ! empty( $rule['suffix'] ) ) {
				$values['suffix'] = (string) $rule['suffix'];
			}
			if ( '' !== $values['prefix'] && '' !== $values['suffix'] ) {
				break;
			}
		}

		return $values;
	}

	private function order_matches_rule( $order, $rule ) {
		if ( empty( $rule['condition'] ) || ! array_key_exists( 'value', $rule ) ) {
			return false;
		}

		switch ( $rule['condition'] ) {
			case 'product_category':
				$taxonomy = 'product_cat';
				break;
			case 'product_tag':
				$taxonomy = 'product_tag';
				break;
			case 'product_brand':
				$taxonomy = 'product_brand';
				break;
			case 'payment_method':
				return (string) $order->get_payment_method() === (string) $rule['value'];
			case 'country':
				$country = $order->get_billing_country();
				if ( '' === $country ) {
					$country = $order->get_shipping_country();
				}
				return in_array( $country, (array) $rule['value'], true );
			default:
				return false;
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		$term_id = absint( $rule['value'] );
		if ( ! $term_id ) {
			return false;
		}

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( has_term( $term_id, $taxonomy, $item->get_product_id() ) ) {
				return true;
			}
		}

		return false;
	}

	private function get_order_date_placeholders( $order ) {
		$created = $order->get_date_created();
		$timestamp = $created ? $created->getTimestamp() : time();
		$day = (int) wp_date( 'j', $timestamp );
		$ordinal_suffixes = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
		$ordinal_suffix = ( $day % 100 >= 11 && $day % 100 <= 13 ) ? 'th' : ( isset( $ordinal_suffixes[ $day % 10 ] ) ? $ordinal_suffixes[ $day % 10 ] : 'th' );

		return array(
			'{F}'  => wp_date( 'F', $timestamp ),
			'{ds}' => wp_date( 'd', $timestamp ) . $ordinal_suffix,
			'{M}'  => wp_date( 'M', $timestamp ),
			'{m}'  => wp_date( 'm', $timestamp ),
			'{d}'  => wp_date( 'd', $timestamp ),
			'{D}'  => wp_date( 'D', $timestamp ),
			'{y}'  => wp_date( 'y', $timestamp ),
			'{Y}'  => wp_date( 'Y', $timestamp ),
		);
	}

	public function render_manual_order_number_field( $order ) {
		if ( ! $order instanceof WC_Order || ! current_user_can( 'edit_shop_order', $order->get_id() ) || 'yes' !== get_option( '_cson_manual_order_numbers', 'no' ) ) {
			return;
		}

		$manual_number = $order->get_meta( '_cson_manual_order_number', true );
		?>
		<p class="form-field form-field-wide">
			<label for="cson-manual-order-number"><?php esc_html_e( 'Custom order number', 'rudrastyh-custom-and-sequential-order-numbers' ); ?></label>
			<input type="text" name="cson_manual_order_number" id="cson-manual-order-number" value="<?php echo esc_attr( $manual_number ); ?>" placeholder="<?php echo esc_attr( $order->get_order_number() ); ?>">
			<?php wp_nonce_field( 'cson_manual_order_number_' . $order->get_id(), 'cson_manual_order_nonce', false ); ?>
		</p>
		<?php
	}

	public function save_manual_order_number( $order_id, $post = null ) {
		if ( 'yes' !== get_option( '_cson_manual_order_numbers', 'no' ) || ! isset( $_POST['cson_manual_order_number'], $_POST['cson_manual_order_nonce'] ) || ! is_scalar( $_POST['cson_manual_order_number'] ) || ! is_scalar( $_POST['cson_manual_order_nonce'] ) ) {
			return;
		}

		$order_id = absint( $order_id );
		$nonce = sanitize_text_field( wp_unslash( $_POST['cson_manual_order_nonce'] ) );
		if ( ! $order_id || ! wp_verify_nonce( $nonce, 'cson_manual_order_number_' . $order_id ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! current_user_can( 'edit_shop_order', $order_id ) ) {
			return;
		}

		$manual_number = sanitize_text_field( wp_unslash( $_POST['cson_manual_order_number'] ) );
		if ( '' === $manual_number ) {
			$order->delete_meta_data( '_cson_manual_order_number' );
			$order->save_meta_data();
			return;
		}

		if ( $this->is_order_number_in_use( $manual_number, $order_id ) ) {
			set_transient( 'cson_duplicate_order_number_' . get_current_user_id(), true, MINUTE_IN_SECONDS );
			return;
		}

		$order->update_meta_data( '_cson_manual_order_number', $manual_number );
		$order->save_meta_data();
	}

	public function show_manual_order_number_notice() {
		$transient = 'cson_duplicate_order_number_' . get_current_user_id();
		if ( ! get_transient( $transient ) ) {
			return;
		}

		delete_transient( $transient );
		echo '<div class="notice notice-error"><p>' . esc_html__( 'That order number is already in use. Please choose a unique order number.', 'rudrastyh-custom-and-sequential-order-numbers' ) . '</p></div>';
	}

	public function enable_custom_order_tracking() {
		if ( 'yes' !== get_option( '_cson_order_tracking', 'no' ) ) {
			return;
		}

		remove_filter( 'woocommerce_shortcode_order_tracking_order_id', 'wc_sanitize_order_id', 10 );
		add_filter( 'woocommerce_shortcode_order_tracking_order_id', array( $this, 'find_order_by_order_number' ), 20 );
	}

	public function find_order_by_order_number( $order_number ) {
		$order_number = trim( (string) $order_number );
		$order_email = isset( $_REQUEST['order_email'] ) ? sanitize_email( wp_unslash( $_REQUEST['order_email'] ) ) : '';
		if ( '' !== $order_email ) {
			$orders = wc_get_orders(
				array(
					'billing_email' => $order_email,
					'limit'         => -1,
					'return'        => 'objects',
					'status'        => array_keys( wc_get_order_statuses() ),
				)
			);
			foreach ( $orders as $order ) {
				if ( (string) $order->get_order_number() === $order_number ) {
					return (int) $order->get_id();
				}
			}
		}

		if ( is_numeric( $order_number ) ) {
			return absint( $order_number );
		}

		return 0;
	}

	public function save_settings() {
		global $current_section;

		if ( 'prefix_suffix' === $current_section ) {
			if ( isset( $_POST['cson_order_number_template'] ) && is_scalar( $_POST['cson_order_number_template'] ) ) {
				$template = sanitize_text_field( wp_unslash( $_POST['cson_order_number_template'] ) );
				update_option( '_cson_order_number_template', $template, false );
			}

			$submitted_rules = isset( $_POST['cson_rules'] ) && is_array( $_POST['cson_rules'] ) ? wp_unslash( $_POST['cson_rules'] ) : array();
			update_option( '_cson_prefix_suffix_rules', $this->sanitize_rules( $submitted_rules ), false );
			return;
		}

		if ( ! empty( $current_section ) && 'general' !== $current_section ) {
			return;
		}

		if ( isset( $_POST['cson_order_number_type'] ) ) {
			$order_number_type = sanitize_text_field( wp_unslash( $_POST['cson_order_number_type'] ) );
			if ( in_array( $order_number_type, array( 'sequential', 'order_id' ), true ) ) {
				update_option( '_cson_order_number_type', $order_number_type, false );
			}
		}

		if ( isset( $_POST['cson_minimum_digits'] ) ) {
			$minimum_digits = absint( wp_unslash( $_POST['cson_minimum_digits'] ) );
			update_option( '_cson_minimum_digits', $minimum_digits, false );
		}

		if ( isset( $_POST['cson_start_number'] ) ) {
			$start_number = max( 1, absint( wp_unslash( $_POST['cson_start_number'] ) ) );
			update_option( '_cson_start_number', $start_number, false );
		}

		$manual_order_numbers = isset( $_POST['cson_manual_order_numbers'] ) ? 'yes' : 'no';
		update_option( '_cson_manual_order_numbers', $manual_order_numbers, false );

		$order_tracking = isset( $_POST['cson_order_tracking'] ) ? 'yes' : 'no';
		update_option( '_cson_order_tracking', $order_tracking, false );
	}

	private function sanitize_rules( $submitted_rules ) {
		$allowed_conditions = $this->get_rule_conditions();
		$rules = array();

		foreach ( $submitted_rules as $submitted_rule ) {
			if ( ! is_array( $submitted_rule ) || empty( $submitted_rule['condition'] ) || ! is_scalar( $submitted_rule['condition'] ) ) {
				continue;
			}

			$condition = sanitize_key( $submitted_rule['condition'] );
			if ( ! isset( $allowed_conditions[ $condition ] ) ) {
				continue;
			}

			$submitted_values = isset( $submitted_rule['values'] ) && is_array( $submitted_rule['values'] ) ? $submitted_rule['values'] : array();
			$raw_value = isset( $submitted_values[ $condition ] ) ? $submitted_values[ $condition ] : '';
			if ( 'country' === $condition ) {
				$allowed_countries = array_keys( $this->get_rule_select_options( 'country' ) );
				$raw_countries = array_filter( (array) $raw_value, 'is_scalar' );
				$value = array_values( array_intersect( array_map( 'sanitize_text_field', $raw_countries ), $allowed_countries ) );
			} elseif ( 'payment_method' === $condition ) {
				$value = is_scalar( $raw_value ) ? sanitize_key( $raw_value ) : '';
				if ( ! array_key_exists( $value, $this->get_rule_select_options( 'payment_method' ) ) ) {
					$value = '';
				}
			} else {
				$value = is_scalar( $raw_value ) ? absint( $raw_value ) : 0;
				$taxonomies = array(
					'product_category' => 'product_cat',
					'product_tag'      => 'product_tag',
					'product_brand'    => 'product_brand',
				);
				if ( ! $value || ! taxonomy_exists( $taxonomies[ $condition ] ) || ! term_exists( $value, $taxonomies[ $condition ] ) ) {
					$value = '';
				}
				$value = (string) $value;
			}

			$prefix = isset( $submitted_rule['prefix'] ) && is_scalar( $submitted_rule['prefix'] ) ? sanitize_text_field( $submitted_rule['prefix'] ) : '';
			$suffix = isset( $submitted_rule['suffix'] ) && is_scalar( $submitted_rule['suffix'] ) ? sanitize_text_field( $submitted_rule['suffix'] ) : '';
			if ( empty( $value ) && '' === $prefix && '' === $suffix ) {
				continue;
			}

			$rules[] = array(
				'condition' => $condition,
				'value'     => $value,
				'prefix'    => $prefix,
				'suffix'    => $suffix,
			);
		}

		return $rules;
	}
}

new CSON_Order_Numbers();
