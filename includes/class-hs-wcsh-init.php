<?php
/**
 * Main init class.
 *
 * @package 1.2.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hide shipping rates when free shipping is available main classes.
 */
class HS_WCSH_Init {

	/**
	 * Constructor function.
	 */
	public function __construct() {
			// @codingStandardsIgnoreStart
		if ( in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
			// @codingStandardsIgnoreEnd
			add_filter( 'woocommerce_package_rates', array( $this, 'hide_shipping_when_free_is_available' ), 100 );
			add_filter( 'woocommerce_package_rates', array( $this, 'hide_shipping_by_cart_total' ), 101 );
			add_filter( 'woocommerce_package_rates', array( $this, 'hide_shipping_by_product_category' ), 102 );
			add_action( 'woocommerce_init', array( $this, 'shipping_instance_form_fields_filters' ) );
		}
		add_action( 'admin_notices', array( $this, 'custom_plugin_activation_notice' ) );
		add_filter( 'admin_footer', array( $this, 'custom_admin_footer' ) );
		add_filter( 'wp_footer', array( $this, 'custom_wp_footer' ) );

		add_filter( 'woocommerce_shipping_init', array( $this, 'shipping_methods' ) );
		add_filter( 'woocommerce_shipping_methods', array( $this, 'add_shipping_method' ) );
		add_action( 'woocommerce_settings_save_shipping', array( $this, 'handle_save_for_custom_shipping_tab' ) );

		add_filter( 'woocommerce_get_sections_shipping',  array( $this,'add_shipping_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( $this,'add_shipping_section_settings' ), 10, 2 );
	}

	function add_shipping_section( $sections ) {

		$sections['conditional_shipping'] = __( 'Conditional Shipping', 'shipping-option-conditions-wc' ); // slug => label
		return $sections;
	}
	function add_shipping_section_settings( $settings, $current_section ) {

		if ( 'conditional_shipping' === $current_section ) {
			// Fix: Include required files for WP_List_Table before using it.
            // These files are only guaranteed to be available in the admin context.
            if ( ! class_exists( 'WP_Screen' ) ) {
                require_once( ABSPATH . 'wp-admin/includes/screen.php' );
            }
            if ( ! class_exists( 'WP_List_Table' ) ) {
                require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
            }

            // Now, it's safe to require and instantiate your table class.
            require_once HS_WCSH_PLUGIN_DIR . 'includes/tables/class-hs-wcsh-state-table.php';

			$data_store    = WC_Data_Store::load( 'shipping-zone' );
			$all_zones     = $data_store->get_zones();

			$first_zone_id = 0;
			if ( isset( $all_zones[0]->zone_id ) ) {
				$first_zone_id = $all_zones[0]->zone_id;
			}
			$current_tab       = isset( $_GET['custom_tab'] ) ? sanitize_text_field( wp_unslash( $_GET['custom_tab'] ) ) : 'zone-' . $first_zone_id; //  phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$selected_currency = get_woocommerce_currency();

			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Conditional Shipping', 'shipping-option-conditions-wc' ); ?></h1>
				<p><?php esc_html_e( 'Here you can add prices by shipping states/city.', 'shipping-option-conditions-wc' ); ?></p>
				<p><strong><?php esc_html_e( 'Any Empty field will be considered free', 'shipping-option-conditions-wc' ); ?></strong></p>
				<!-- Add your custom content or forms here -->
				<h2 class="nav-tab-wrapper">
					<?php
					if ( $all_zones ) {
						foreach ( $all_zones as $zone ) {
							?>
							<a href="admin.php?page=wc-settings&tab=shipping&section=conditional_shipping&custom_tab=zone-<?php echo esc_html( $zone->zone_id ); ?>" class="nav-tab <?php echo 'zone-' . $zone->zone_id === $current_tab ? 'nav-tab-active' : ''; ?>">
								<?php echo esc_html( $zone->zone_name ); ?>
							</a>
							<?php
						}
					}
					?>
				</h2>

				<div class="tab-content">
					<?php
					if ( $all_zones ) {
						foreach ( $all_zones as $zone ) {
							if ( 'zone-' . $zone->zone_id === $current_tab ) {
								$table = new HS_WCSH_State_Table( $zone->zone_id );

								$table->prepare_items();
								$table->display();
							}
						}
					}
					?>
				</div>

			</div>
		<?php
			// Returning an empty array here prevents WooCommerce from rendering its default settings fields.
			return array();
		}
		return $settings;
	}


	/**
	 * Hide shipping rates when free shipping is available.
	 *
	 * @param array $rates Array of rates found for the package.
	 * @return array $rates
	 */
	public function hide_shipping_when_free_is_available( $rates ) {
		$new_rates = array();
		foreach ( $rates as $rate_id => $rate ) {
			$shipping_data          = get_option( 'woocommerce_' . $rate->method_id . '_' . $rate->instance_id . '_settings' );
			$woo_show_hide          = ( isset( $shipping_data['woo_show_hide'] ) ) ? $shipping_data['woo_show_hide'] : 'no';
			$woo_show_hide_override = ( isset( $shipping_data['woo_show_hide_override'] ) ) ? $shipping_data['woo_show_hide_override'] : 'no';
			if ( 'free_shipping' === $rate->method_id && 'yes' === $woo_show_hide ) {
				$new_rates[ $rate_id ] = $rate;
			} elseif ( 'yes' === $woo_show_hide_override ) {
				$new_rates[ $rate_id ] = $rate;
			}
		}

		return ! empty( $new_rates ) ? $new_rates : $rates;
	}

	/**
	 * Show / Hide settings
	 *
	 * @param array $settings woo field settings.
	 *
	 * @return $settings.
	 */
	public function shipping_instance_form_add_extra_fields_free( $settings ) {
		$settings['woo_show_hide'] = array(
			'title'       => 'Show / Hide',
			'default'     => 'Show / Hide',
			'type'        => 'checkbox',
			'class'       => 'woocommerce-free-shipping-woo-show-hide',
			'label'       => 'Used to Hide Shipping Method',
			'description' => 'If checked, other shipping would be un-available when this is available.',
			'desc_tip'    => true,
		);

		return $settings;
	}

	/**
	 * Show / Hide Override settings
	 *
	 * @param array $settings woo field settings.
	 *
	 * @return $settings.
	 */
	public function shipping_instance_form_add_extra_fields_others( $settings ) {
		$settings['woo_show_hide_override'] = array(
			'title'       => 'Show / Hide - Override',
			'default'     => 'Show / Hide - Override',
			'type'        => 'checkbox',
			'label'       => 'Used Override the Hidden Shipping Method',
			'description' => 'If checked, this shipping method will show even if Its hidden by free shipping.',
			'desc_tip'    => true,
		);

		return $settings;
	}
	/**
	 * Adds our "Cart Total" / "Product Category" choices to the method's
	 * "Condition" selector, revealing the matching fields via JS so the
	 * modal doesn't bunch up. If the method doesn't already define a
	 * "condition" field (e.g. Flat Rate, Local Pickup), one is created here.
	 * If it already does (e.g. the Conditional Shipping Class method's own
	 * "By State/County" selector), our choices are merged into it instead
	 * of adding a second, duplicate field. The Show/Hide - Override field
	 * is intentionally not gated by this and always stays visible.
	 *
	 * @param array $settings woo field settings.
	 * @return array
	 */
	public function shipping_instance_form_add_condition_type_field( $settings ) {
		$our_options = array(
			'cart_total'       => __( 'Cart Total', 'shipping-option-conditions-wc' ),
			'product_category' => __( 'Product Category', 'shipping-option-conditions-wc' ),
		);

		if ( isset( $settings['condition'] ) ) {
			$settings['condition']['options'] = array_merge(
				isset( $settings['condition']['options'] ) ? $settings['condition']['options'] : array(),
				$our_options
			);
			$settings['condition']['class'] = trim( ( isset( $settings['condition']['class'] ) ? $settings['condition']['class'] : '' ) . ' woo-condition-type-select' );
		} else {
			$settings['condition'] = array(
				'title'       => __( 'Condition', 'shipping-option-conditions-wc' ),
				'type'        => 'select',
				'class'       => 'woo-condition-type-select',
				'description' => __( 'Choose what this shipping method\'s visibility should be conditioned on.', 'shipping-option-conditions-wc' ),
				'desc_tip'    => true,
				'default'     => '',
				'options'     => array_merge(
					array( '' => __( 'No condition', 'shipping-option-conditions-wc' ) ),
					$our_options
				),
			);
		}

		return $settings;
	}

	/**
	 * Cart total min/max fields added to every shipping method instance.
	 *
	 * @param array $settings woo field settings.
	 * @return array
	 */
	public function shipping_instance_form_add_cart_total_fields( $settings ) {
		$settings['woo_cart_min_total'] = array(
			'title'       => __( 'Min Cart Total', 'shipping-option-conditions-wc' ),
			'type'        => 'price',
			'class'       => 'woo-conditional-field woo-condition-group-cart_total',
			'description' => __( 'Only show this method when the cart subtotal is at least this amount. Leave blank for no minimum.', 'shipping-option-conditions-wc' ),
			'desc_tip'    => true,
			'default'     => '',
			'placeholder' => __( 'No minimum', 'shipping-option-conditions-wc' ),
		);
		$settings['woo_cart_max_total'] = array(
			'title'       => __( 'Max Cart Total', 'shipping-option-conditions-wc' ),
			'type'        => 'price',
			'class'       => 'woo-conditional-field woo-condition-group-cart_total',
			'description' => __( 'Only show this method when the cart subtotal is at most this amount. Leave blank for no maximum.', 'shipping-option-conditions-wc' ),
			'desc_tip'    => true,
			'default'     => '',
			'placeholder' => __( 'No maximum', 'shipping-option-conditions-wc' ),
		);
		return $settings;
	}

	/**
	 * Hide shipping methods that don't meet their cart total condition.
	 *
	 * @param array $rates Array of rates found for the package.
	 * @return array
	 */
	public function hide_shipping_by_cart_total( $rates ) {
		if ( ! WC()->cart ) {
			return $rates;
		}

		$cart_total = WC()->cart->get_subtotal();

		foreach ( $rates as $rate_id => $rate ) {
			$settings = get_option( 'woocommerce_' . $rate->method_id . '_' . $rate->instance_id . '_settings' );

			if ( ! isset( $settings['condition'] ) || 'cart_total' !== $settings['condition'] ) {
				continue;
			}

			$min = isset( $settings['woo_cart_min_total'] ) ? $settings['woo_cart_min_total'] : '';
			$max = isset( $settings['woo_cart_max_total'] ) ? $settings['woo_cart_max_total'] : '';

			if ( '' !== $min && $cart_total < floatval( $min ) ) {
				unset( $rates[ $rate_id ] );
				continue;
			}
			if ( '' !== $max && $cart_total > floatval( $max ) ) {
				unset( $rates[ $rate_id ] );
			}
		}

		return $rates;
	}

	/**
	 * Product category condition fields added to every shipping method instance.
	 *
	 * @param array $settings woo field settings.
	 * @return array
	 */
	public function shipping_instance_form_add_category_fields( $settings ) {
		$category_options = array();
		$product_cats      = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $product_cats ) ) {
			foreach ( $product_cats as $product_cat ) {
				$category_options[ $product_cat->term_id ] = $product_cat->name;
			}
		}

		$settings['woo_category_condition'] = array(
			'title'       => __( 'Product Category Condition', 'shipping-option-conditions-wc' ),
			'type'        => 'select',
			'class'       => 'woo-conditional-field woo-condition-group-product_category',
			'description' => __( 'Show or hide this shipping method based on the product categories in the cart.', 'shipping-option-conditions-wc' ),
			'desc_tip'    => true,
			'default'     => '',
			'options'     => array(
				''               => __( 'No condition', 'shipping-option-conditions-wc' ),
				'show_if_in_cart' => __( 'Show only if cart contains these categories', 'shipping-option-conditions-wc' ),
				'hide_if_in_cart' => __( 'Hide if cart contains these categories', 'shipping-option-conditions-wc' ),
			),
		);
		$settings['woo_categories'] = array(
			'title'             => __( 'Product Categories', 'shipping-option-conditions-wc' ),
			'type'              => 'multiselect',
			'class'             => 'wc-enhanced-select woo-conditional-field woo-condition-group-product_category',
			'css'               => 'width: 400px;',
			'description'       => __( 'Select the product categories this condition applies to.', 'shipping-option-conditions-wc' ),
			'desc_tip'          => true,
			'default'           => array(),
			'options'           => $category_options,
			'custom_attributes' => array(
				'data-placeholder' => __( 'Select categories', 'shipping-option-conditions-wc' ),
			),
		);

		return $settings;
	}

	/**
	 * Hide shipping methods that don't meet their product category condition.
	 *
	 * @param array $rates Array of rates found for the package.
	 * @return array
	 */
	public function hide_shipping_by_product_category( $rates ) {
		if ( ! WC()->cart ) {
			return $rates;
		}

		$cart_category_ids = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['product_id'] ) ) {
				continue;
			}
			$terms = get_the_terms( $cart_item['product_id'], 'product_cat' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$cart_category_ids[] = $term->term_id;
				}
			}
		}
		$cart_category_ids = array_unique( $cart_category_ids );

		foreach ( $rates as $rate_id => $rate ) {
			$settings = get_option( 'woocommerce_' . $rate->method_id . '_' . $rate->instance_id . '_settings' );

			if ( ! isset( $settings['condition'] ) || 'product_category' !== $settings['condition'] ) {
				continue;
			}

			$condition = isset( $settings['woo_category_condition'] ) ? $settings['woo_category_condition'] : '';

			if ( '' === $condition ) {
				continue;
			}

			$configured_categories = isset( $settings['woo_categories'] ) && is_array( $settings['woo_categories'] ) ? array_map( 'absint', $settings['woo_categories'] ) : array();
			if ( empty( $configured_categories ) ) {
				continue;
			}

			$has_match = (bool) array_intersect( $configured_categories, $cart_category_ids );

			if ( 'show_if_in_cart' === $condition && ! $has_match ) {
				unset( $rates[ $rate_id ] );
			} elseif ( 'hide_if_in_cart' === $condition && $has_match ) {
				unset( $rates[ $rate_id ] );
			}
		}

		return $rates;
	}

	/**
	 * Add settings in shipping zone.
	 */
	public function shipping_instance_form_fields_filters() {
		// Retrieve shipping zones.
		$shipping_zones   = WC_Shipping_Zones::get_zones();
		$shipping_methods = WC()->shipping->get_shipping_methods();

		foreach ( $shipping_methods as $shipping_method ) {
			// Condition + its condition-specific fields are grouped together first...
			add_filter( 'woocommerce_shipping_instance_form_fields_' . $shipping_method->id, array( $this, 'shipping_instance_form_add_condition_type_field' ) );
			add_filter( 'woocommerce_shipping_instance_form_fields_' . $shipping_method->id, array( $this, 'shipping_instance_form_add_cart_total_fields' ) );
			add_filter( 'woocommerce_shipping_instance_form_fields_' . $shipping_method->id, array( $this, 'shipping_instance_form_add_category_fields' ) );

			// ...and Show/Hide (- Override) always renders last, after every condition field.
			if ( 'free_shipping' === $shipping_method->id ) {
				add_filter( 'woocommerce_shipping_instance_form_fields_' . $shipping_method->id, array( $this, 'shipping_instance_form_add_extra_fields_free' ) );
			} else {
				add_filter( 'woocommerce_shipping_instance_form_fields_' . $shipping_method->id, array( $this, 'shipping_instance_form_add_extra_fields_others' ) );
			}
		}
	}

	/**
	 * Admin notice.
	 */
	public function custom_plugin_activation_notice() {
		global $pagenow;
		// @codingStandardsIgnoreStart
		if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) && 'plugins.php' === $pagenow ) {
			?>
			<div class="notice notice-error is-dismissible">
				<p><?php esc_html_e( 'The Shipping Option Conditions for WooCommerce" requires WooCommerce to be installed and activated. Please install and activate WooCommerce to use this plugin.', 'shipping-option-conditions-wc' ); ?></p>
			</div>
			<?php
		}
		// @codingStandardsIgnoreEnd
	}

	/**
	 * Include Custom Shipping Methods files.
	 */
	public function shipping_methods() {
		require_once 'class-hs-wcsh-cs.php';

	}
	/**
	 * Add Custom Shipping Methods.
	 *
	 * @param array $methods All the shipping methods.
	 *
	 * @return array
	 */
	public function add_shipping_method( $methods ) {
		$methods['conditional_shipping_class'] = 'HS_WCSH_CS';
		return $methods;
	}
	/**
	 * Function to add small css and js to footer.
	 */
	public function custom_wp_footer() {
		?>
		<style></style>
		<?php
	}



	/**
	 * Saves the plugin tab data.
	 */
	public function save_plugin_woocommerce_tab_data() {

		// WooCommerce's own settings-save flow already verifies this nonce before
		// firing 'woocommerce_settings_save_shipping'; checked again here explicitly.
		check_admin_referer( 'woocommerce-settings' );

		if ( isset( $_POST['zone_data'] ) && is_array( $_POST['zone_data'] ) ) {
			$zone_data = wp_unslash( $_POST['zone_data'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( $zone_data as $zone_id => $zone_values ) {
				foreach ( $zone_values as $region_code => $value ) {
					// Update the value in the database, using a unique key for the zone and region.
					update_option( 'conditional_shipping_option_' . $zone_id . '_' . $region_code, sanitize_text_field( $value ) );
				}
			}
		}

		// Optionally, add an admin notice for confirmation.
		add_action(
			'admin_notices',
			function () {
				?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Shipping options saved successfully.', 'shipping-option-conditions-wc' ); ?></p>
				</div>
				<?php
			}
		);
	}
	/**
	 * Handle Saves the plugin tab data.
	 */
	public function handle_save_for_custom_shipping_tab() {
		if ( isset( $_GET['section'] ) && 'conditional_shipping' === $_GET['section'] ) { //  phpcs:ignore WordPress.Security.NonceVerification.Recommended

			 // This ensures the function is available during a POST request.
			if ( ! function_exists( 'convert_to_screen' ) ) {
				require_once( ABSPATH . 'wp-admin/includes/screen.php' );
			}

			// Also ensure the parent class file is loaded before your table class.
			if ( ! class_exists( 'WP_List_Table' ) ) {
				require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
			}

			// Now, you can safely load and call your class.
            require_once HS_WCSH_PLUGIN_DIR . '/includes/tables/class-hs-wcsh-state-table.php';

			$this->save_plugin_woocommerce_tab_data();
			$redirect_url = admin_url( 'admin.php?page=wc-settings&tab=shipping&section=conditional_shipping&saved=1' );
            wp_safe_redirect( $redirect_url );
            exit; // Must exit after redirect to prevent further code execution.

		}
	}
	/**
	 * Recursive sanitation for an array
	 *
	 * @param array $array array data.
	 *
	 * @return mixed
	 */
	public function recursive_sanitize_text_field( $array ) {
		foreach ( $array as $key => &$value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				$value = recursive_sanitize_text_field( $value );
			} else {
				$value = sanitize_text_field( $value );
			}
		}

		return $array;
	}



	/**
	 * Function to add small css and js to footer.
	 */
	public function custom_admin_footer() {
		?>
		<style>
			label[for="woocommerce_free_shipping_woo_show_hide"]{
				display:block !important;
			}
			.wc-modal-shipping-method-settings fieldset:has(.woocommerce-free-shipping-woo-show-hide){
				display:block !important;
			}
			/*
			 * WooCommerce strips the <table>/<tr> markup the Settings API renders and flattens
			 * each row's <label> and <fieldset> into plain siblings inside the shipping method
			 * modal, so these condition fields have to be targeted (and paired with their label)
			 * individually rather than by row.
			 */
			fieldset:has(.woo-conditional-field),
			label:has(+ fieldset .woo-conditional-field) {
				display: none;
			}
		</style>
		<script>
			jQuery(document).ready(function(){
					jQuery('#billing_city').change(function(){
						jQuery('body').trigger('update_checkout');
					});
					jQuery('#shipping_city').change(function(){
						jQuery('body').trigger('update_checkout');
					});

					function hswcshSyncConditionFields( $context ) {
						$context.find( '.woo-condition-type-select' ).each( function () {
							var $select = jQuery( this );
							var value   = $select.val();

							// Scope to fieldsets belonging to the same settings panel as this select.
							var $fieldsets = $select.closest( '.wc-shipping-zone-method-fields, .wc-modal-shipping-method-settings, form' )
								.find( 'fieldset' )
								.filter( function () {
									return jQuery( this ).find( '.woo-conditional-field' ).length > 0;
								} );

							$fieldsets.each( function () {
								var $fieldset = jQuery( this );
								var $label    = $fieldset.prev( 'label' );
								var matches   = $fieldset.find( '.woo-condition-group-' + value ).length > 0;

								$fieldset.toggle( matches );
								$label.toggle( matches );
							} );
						} );
					}

					hswcshSyncConditionFields( jQuery( document ) );

					// Shipping method settings load into a Backbone modal via AJAX, so re-sync every time one opens.
					jQuery( document.body ).on( 'wc_backbone_modal_loaded', function () {
						hswcshSyncConditionFields( jQuery( document ) );

						// WooCommerce only auto-inits select2 on page load; re-trigger it so
						// our Product Categories multiselect gets enhanced inside the modal too.
						jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
					} );

					jQuery( document ).on( 'change', '.woo-condition-type-select', function () {
						hswcshSyncConditionFields( jQuery( this ).closest( '.wc-shipping-zone-method-fields, .wc-modal-shipping-method-settings, form' ) );
					} );
				})
		</script>
		<?php
	}
}
