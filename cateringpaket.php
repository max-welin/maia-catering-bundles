<?php
/**
 * Plugin Name:       Maia - Cateringpaket
 * Description:       Gör en WooCommerce-produkt till en paketprodukt: antal personer, val per grupp med +/- och totalsumma. Grupper och val definieras i ACF Pro.
 * Version:           2.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Maiamarketing
 * Text Domain:       cateringpaket
 * WC requires at least: 7.0
 */

defined( 'ABSPATH' ) || exit;

define( 'CATERINGPAKET_VERSION', '2.1.0' );
define( 'CATERINGPAKET_URL', plugin_dir_url( __FILE__ ) );

const CATERINGPAKET_DEFAULT_MIN = 10;

// The plugin never touches orders – declare WooCommerce HPOS compatibility.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

// Without ACF Pro the plugin is silently inert – tell the admin.
add_action( 'admin_notices', function () {
	if ( function_exists( 'get_field' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'Maia - Cateringpaket kräver Advanced Custom Fields Pro. Paketprodukterna fungerar inte förrän ACF Pro är aktiverat.', 'cateringpaket' )
		. '</p></div>';
} );

/* -------------------------------------------------------------------------
 * ACF field group registration
 * ---------------------------------------------------------------------- */

add_action( 'acf/init', function () {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group( array(
		'key'      => 'group_cateringpaket',
		'title'    => 'Cateringpaket',
		'location' => array(
			array(
				array(
					'param'    => 'post_type',
					'operator' => '==',
					'value'    => 'product',
				),
			),
		),
		'position' => 'normal',
		'fields'   => array(
			array(
				'key'   => 'field_cateringpaket_enabled',
				'label' => 'Aktivera cateringpaket',
				'name'  => '_cateringpaket_enabled',
				'type'  => 'true_false',
				'ui'    => 1,
			),
			array(
				'key'               => 'field_cateringpaket_min',
				'label'             => 'Minsta antal personer',
				'name'              => '_cateringpaket_min',
				'type'              => 'number',
				'default_value'     => CATERINGPAKET_DEFAULT_MIN,
				'min'               => 1,
				'conditional_logic' => array(
					array(
						array(
							'field'    => 'field_cateringpaket_enabled',
							'operator' => '==',
							'value'    => '1',
						),
					),
				),
			),
			array(
				'key'               => 'field_cateringpaket_groups',
				'label'             => 'Grupper',
				'name'              => '_cateringpaket_groups',
				'type'              => 'repeater',
				'layout'            => 'block',
				'min'               => 0,
				'conditional_logic' => array(
					array(
						array(
							'field'    => 'field_cateringpaket_enabled',
							'operator' => '==',
							'value'    => '1',
						),
					),
				),
				'sub_fields' => array(
					array(
						'key'      => 'field_cateringpaket_group_name',
						'label'    => 'Gruppnamn',
						'name'     => 'group_name',
						'type'     => 'text',
						'required' => 1,
					),
					array(
						'key'         => 'field_cateringpaket_group_cart_name',
						'label'       => 'Varukorgsnamn',
						'name'        => 'group_cart_name',
						'type'        => 'text',
						'instructions' => 'Visas i kundvagn/order. Lämnas tomt = gruppnamn.',
					),
					array(
						'key'        => 'field_cateringpaket_options',
						'label'      => 'Val',
						'name'       => 'options',
						'type'       => 'repeater',
						'layout'     => 'table',
						'min'        => 1,
						'sub_fields' => array(
							array(
								'key'      => 'field_cateringpaket_option_name',
								'label'    => 'Namn',
								'name'     => 'option_name',
								'type'     => 'text',
								'required' => 1,
							),
							array(
								'key'          => 'field_cateringpaket_option_ingredients',
								'label'        => 'Innehållsförteckning',
								'name'         => 'option_ingredients',
								'type'         => 'text',
								'instructions' => 'Kommaseparerat, t.ex. "Bröd, Smör, Ost".',
							),
							array(
								'key'   => 'field_cateringpaket_option_allergens',
								'label' => 'Allergener',
								'name'  => 'option_allergens',
								'type'  => 'text',
								'instructions' => 'Kommaseparerat, t.ex. "Laktos, Ägg".',
							),
						),
					),
				),
			),
		),
	) );
} );

// Ingredients used to be a textarea with one per line. A text input would drop the line
// breaks on the next save, so old values are converted to comma-separated when loaded.
add_filter( 'acf/load_value/key=field_cateringpaket_option_ingredients', function ( $value ) {
	if ( ! is_string( $value ) || false === strpbrk( $value, "\r\n" ) ) {
		return $value;
	}
	$parts = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $value ) ), 'strlen' );
	return implode( ', ', $parts );
} );

/* -------------------------------------------------------------------------
 * Helper: minimum number of people (0 = not a package product)
 * ---------------------------------------------------------------------- */

function cateringpaket_min( $product ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( (int) $product );
	if ( ! $product || ! function_exists( 'get_field' ) ) {
		return 0;
	}
	if ( ! get_field( '_cateringpaket_enabled', $product->get_id() ) ) {
		return 0;
	}
	$min = (int) get_field( '_cateringpaket_min', $product->get_id() );
	return $min > 0 ? $min : CATERINGPAKET_DEFAULT_MIN;
}

/* -------------------------------------------------------------------------
 * Helper: build groups array from ACF fields
 * ---------------------------------------------------------------------- */

function cateringpaket_get_groups( $product_id ) {
	$groups = array();
	$rows   = get_field( '_cateringpaket_groups', $product_id );
	if ( ! is_array( $rows ) ) {
		return $groups;
	}
	foreach ( $rows as $row ) {
		$name      = trim( $row['group_name'] ?? '' );
		$cart_name = trim( $row['group_cart_name'] ?? '' );
		if ( ! $name ) {
			continue;
		}
		$items = array();
		if ( is_array( $row['options'] ?? null ) ) {
			foreach ( $row['options'] as $opt ) {
				$opt_name = trim( $opt['option_name'] ?? '' );
				if ( ! $opt_name ) {
					continue;
				}
				$items[] = array(
					'name'        => $opt_name,
					'ingredients' => trim( $opt['option_ingredients'] ?? '' ),
					'allergens'   => trim( $opt['option_allergens'] ?? '' ),
				);
			}
		}
		if ( $items ) {
			$groups[] = array(
				'title'     => $name,
				'cartTitle' => $cart_name ?: $name,
				'items'     => $items,
			);
		}
	}
	return $groups;
}

/* -------------------------------------------------------------------------
 * Storefront: quantity, price and step form
 * ---------------------------------------------------------------------- */

// Quantity heading (only shown if JS does not run – otherwise replaced by step 1).
add_action( 'woocommerce_before_add_to_cart_quantity', function () {
	global $product;
	$min = $product ? cateringpaket_min( $product ) : 0;
	if ( $min ) {
		printf(
			'<p class="package-qty-heading"><strong>%s</strong> (%s)</p>',
			esc_html__( 'Hur många är ni?', 'cateringpaket' ),
			esc_html( sprintf( __( 'minst %d', 'cateringpaket' ), $min ) )
		);
	}
} );

// Minimum quantity.
add_filter( 'woocommerce_quantity_input_args', function ( $args, $product ) {
	$min = $product ? cateringpaket_min( $product ) : 0;
	if ( $min ) {
		$args['min_value'] = $min;
		if ( ! is_cart() ) {
			$args['input_value'] = max( $min, (int) ( $args['input_value'] ?? 0 ) );
		}
	}
	return $args;
}, 10, 2 );

// Server-side check too, so fewer than the minimum cannot be added to the cart.
add_filter( 'woocommerce_add_to_cart_validation', function ( $passed, $product_id, $quantity ) {
	$min = cateringpaket_min( $product_id );
	if ( $min && $quantity < $min ) {
		wc_add_notice( sprintf( __( 'Minsta antal för detta paket är %d personer.', 'cateringpaket' ), $min ), 'error' );
		return false;
	}
	return $passed;
}, 10, 3 );

/**
 * Validate a submitted selection against the product's configured groups.
 *
 * The selection comes from the browser, so it is never trusted: every group must be
 * present (by position), every option must exist in that group, and each group must
 * sum exactly to the number of people. Returns a cleaned selection rebuilt from the
 * server-side configuration, an empty array if the product has no groups, or WP_Error.
 */
function cateringpaket_validate_selection( $selection, $product_id, $quantity ) {
	$groups = cateringpaket_get_groups( $product_id );
	if ( ! $groups ) {
		return array();
	}
	$error = new WP_Error( 'cateringpaket', __( 'Välj innehåll för alla personer i paketet innan du lägger det i varukorgen.', 'cateringpaket' ) );
	if ( ! is_array( $selection ) || count( $selection ) !== count( $groups ) ) {
		return $error;
	}

	$clean = array();
	foreach ( $groups as $gi => $group ) {
		$posted = isset( $selection[ $gi ] ) && is_array( $selection[ $gi ] ) ? ( $selection[ $gi ]['items'] ?? null ) : null;
		if ( ! is_array( $posted ) ) {
			return $error;
		}
		$allowed = wp_list_pluck( $group['items'], 'name' );
		$qtys    = array();
		foreach ( $posted as $it ) {
			$name = is_array( $it ) && is_string( $it['name'] ?? null ) ? $it['name'] : '';
			$qty  = is_array( $it ) ? filter_var( $it['qty'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
			if ( false === $qty || ! in_array( $name, $allowed, true ) ) {
				return $error;
			}
			$qtys[ $name ] = ( $qtys[ $name ] ?? 0 ) + $qty;
		}
		if ( array_sum( $qtys ) !== (int) $quantity ) {
			return $error;
		}
		$items = array();
		foreach ( $allowed as $name ) {
			if ( isset( $qtys[ $name ] ) ) {
				$items[] = array( 'name' => $name, 'qty' => $qtys[ $name ] );
				unset( $qtys[ $name ] ); // Duplicate option names: list once.
			}
		}
		$clean[] = array( 'title' => $group['cartTitle'], 'items' => $items );
	}
	return $clean;
}

// Validate the step form's selection and save it into the cart item. Throwing here makes
// WC_Cart::add_to_cart() show the message as an error notice and abort the add.
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id, $variation_id = 0, $quantity = 1 ) {
	if ( ! cateringpaket_min( $product_id ) ) {
		return $data;
	}
	if ( isset( $data['_cateringpaket_groups'] ) ) {
		// "Order again": selection copied from the old order item.
		$selection = $data['_cateringpaket_groups'];
	} else {
		$raw       = isset( $_POST['_cateringpaket_groups'] ) && is_string( $_POST['_cateringpaket_groups'] ) ? wp_unslash( $_POST['_cateringpaket_groups'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$selection = json_decode( $raw, true );
	}

	$clean = cateringpaket_validate_selection( $selection, $product_id, $quantity );
	if ( is_wp_error( $clean ) ) {
		throw new Exception( $clean->get_error_message() );
	}
	unset( $data['_cateringpaket_groups'] );
	if ( $clean ) {
		$data['_cateringpaket_groups'] = $clean;
		// Never merge two adds into one line: the choices only cover one add's quantity.
		$data['_cateringpaket_unique'] = wp_generate_uuid4();
	}
	return $data;
}, 10, 4 );

// "Order again": carry the old choices over (they are re-validated above).
add_filter( 'woocommerce_order_again_cart_item_data', function ( $data, $item ) {
	$groups = $item->get_meta( '_cateringpaket_groups' );
	if ( is_array( $groups ) && $groups ) {
		$data['_cateringpaket_groups'] = $groups;
	}
	return $data;
}, 10, 2 );

// The choices are tied to the number of people, so the quantity is fixed once in the cart.
add_filter( 'woocommerce_cart_item_quantity', function ( $html, $cart_item_key, $cart_item ) {
	if ( empty( $cart_item['_cateringpaket_groups'] ) ) {
		return $html;
	}
	return sprintf(
		'%1$d <input type="hidden" name="cart[%2$s][qty]" value="%1$d" />',
		(int) $cart_item['quantity'],
		esc_attr( $cart_item_key )
	);
}, 10, 3 );

add_filter( 'woocommerce_update_cart_validation', function ( $passed, $cart_item_key, $values, $quantity ) {
	if ( ! empty( $values['_cateringpaket_groups'] ) && (int) $quantity > 0 && (int) $quantity !== (int) $values['quantity'] ) {
		wc_add_notice( __( 'Antal personer kan inte ändras i varukorgen. Ta bort paketet och lägg till det igen med nya val.', 'cateringpaket' ), 'error' );
		return false;
	}
	return $passed;
}, 10, 4 );

// Same for the block-based cart (Store API).
add_filter( 'woocommerce_store_api_product_quantity_editable', function ( $editable, $product, $cart_item ) {
	return empty( $cart_item['_cateringpaket_groups'] ) ? $editable : false;
}, 10, 3 );

// Safety net before checkout: the choices must still cover exactly the number of people.
// Catches quantity changes that bypass the locks above (e.g. direct Store API calls).
add_action( 'woocommerce_check_cart_items', function () {
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( empty( $item['_cateringpaket_groups'] ) || ! is_array( $item['_cateringpaket_groups'] ) ) {
			continue;
		}
		foreach ( $item['_cateringpaket_groups'] as $group ) {
			$sum = 0;
			foreach ( (array) ( $group['items'] ?? array() ) as $it ) {
				$sum += is_array( $it ) ? (int) ( $it['qty'] ?? 0 ) : 0;
			}
			if ( $sum !== (int) $item['quantity'] ) {
				wc_add_notice(
					sprintf(
						/* translators: %s: product name */
						__( 'Valen i &ldquo;%s&rdquo; stämmer inte med antal personer. Ta bort paketet ur varukorgen och lägg till det igen.', 'cateringpaket' ),
						esc_html( $item['data']->get_name() )
					),
					'error'
				);
				break;
			}
		}
	}
} );

// Persist group structure to order item meta so it is available in order views.
add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $cart_key, $values ) {
	if ( ! empty( $values['_cateringpaket_groups'] ) ) {
		$item->add_meta_data( '_cateringpaket_groups', $values['_cateringpaket_groups'], true );
	}
}, 10, 3 );

/**
 * Format group data as "Group title: Item1 4, Item2 3" lines.
 */
function cateringpaket_format_groups( $groups ) {
	$result = array();
	// Defensive: cart sessions and orders from before server-side validation may hold anything.
	foreach ( (array) $groups as $group ) {
		if ( ! is_array( $group ) || empty( $group['items'] ) || ! is_array( $group['items'] ) ) {
			continue;
		}
		$parts = array();
		foreach ( $group['items'] as $it ) {
			if ( is_array( $it ) && isset( $it['name'], $it['qty'] ) && is_scalar( $it['name'] ) ) {
				$parts[] = $it['name'] . ' ' . (int) $it['qty'] . 'st';
			}
		}
		if ( $parts ) {
			$result[] = array(
				'title' => is_scalar( $group['title'] ?? null ) ? (string) $group['title'] : '',
				'text'  => implode( ', ', $parts ),
			);
		}
	}
	return $result;
}

// Suppress the flat add-on <dl> for package products (display is handled via cart_item_name).
add_filter( 'woocommerce_get_item_data', function ( $data, $cart_item ) {
	$product_id = $cart_item['product_id'] ?? 0;
	if ( ! $product_id || ! cateringpaket_min( $product_id ) ) {
		return $data;
	}
	if ( ! empty( $cart_item['_cateringpaket_groups'] ) ) {
		return array();
	}
	return $data;
}, 100, 2 );

// Append grouped summary after the product name in cart, mini-cart and checkout.
add_filter( 'woocommerce_cart_item_name', function ( $name, $cart_item ) {
	if ( empty( $cart_item['_cateringpaket_groups'] ) ) {
		return $name;
	}
	$html = '';
	foreach ( cateringpaket_format_groups( $cart_item['_cateringpaket_groups'] ) as $line ) {
		$html .= '<span class="cateringpaket-cart-group"><strong>' . esc_html( $line['title'] ) . ':</strong> ' . esc_html( $line['text'] ) . '</span>';
	}
	$name = preg_replace( '/(\s|&nbsp;)+$/', '', $name );
	// In the checkout summary WooCommerce prints "× qty" after the name, which would land
	// below the choices. Put it right after the name instead (removed below).
	// True only inside the checkout order review loop (also on its AJAX refresh).
	if ( did_action( 'woocommerce_review_order_before_cart_contents' ) > did_action( 'woocommerce_review_order_after_cart_contents' ) ) {
		$name .= ' <strong class="product-quantity">&times;&nbsp;' . (int) $cart_item['quantity'] . '</strong>';
	}
	return $name . '<span class="cateringpaket-cart-groups">' . $html . '</span>';
}, 10, 2 );

add_filter( 'woocommerce_checkout_cart_item_quantity', function ( $html, $cart_item ) {
	return empty( $cart_item['_cateringpaket_groups'] ) ? $html : '';
}, 10, 2 );

// Grouped display for order item meta (confirmation emails, admin order page).
// Gated on the stored meta only (not on the product), so old orders keep showing their
// choices even if the product is later changed or deleted. The filter runs for every item
// type (shipping, fees, …), so only product items are handled.
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function ( $meta, $item ) {
	if ( ! $item instanceof WC_Order_Item_Product ) {
		return $meta;
	}
	$groups = $item->get_meta( '_cateringpaket_groups' );
	if ( ! is_array( $groups ) || empty( $groups ) ) {
		return $meta;
	}
	// Remove the raw _cateringpaket_groups entry from the meta display.
	$result = array();
	foreach ( $meta as $id => $m ) {
		if ( '_cateringpaket_groups' === $m->key ) {
			continue;
		}
		$result[ $id ] = $m;
	}
	// Add grouped summary entries.
	foreach ( cateringpaket_format_groups( $groups ) as $i => $line ) {
		$obj                = new stdClass();
		$obj->key           = '_cateringpaket_grp_' . $i;
		$obj->value         = $line['text'];
		$obj->display_key   = $line['title'];
		$obj->display_value = $line['text'];
		$result[ 'cpg_' . $i ] = $obj;
	}
	return $result;
}, 100, 2 );

// Choices under the product name in cart/checkout: one compact line per group.
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_cart' ) || ( ! is_cart() && ! is_checkout() ) ) {
		return;
	}
	echo '<style>'
		. '.cateringpaket-cart-groups{display:block;margin-top:6px;font-size:.875em;line-height:1.5}'
		. '.cateringpaket-cart-group{display:block}'
		. '</style>';
} );

// Price on the product page: "60 kr per person, inkl. moms".
add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	if ( is_admin() || ! is_product() || ! $product || ! cateringpaket_min( $product ) ) {
		return $html;
	}
	$price    = (float) wc_get_price_to_display( $product );
	$decimals = floor( $price ) == $price ? 0 : wc_get_price_decimals();
	return wc_price( $price, array( 'decimals' => $decimals ) )
		. ' <span class="package-per-person">' . esc_html__( 'per person, inkl. moms', 'cateringpaket' ) . '</span>';
}, 20, 2 );

// Product loops: the button links to the product page instead of adding to the cart,
// since the package needs choices (and a minimum quantity) that can only be made there.
add_filter( 'woocommerce_product_add_to_cart_text', function ( $text, $product ) {
	return $product && cateringpaket_min( $product ) ? __( 'Välj paket', 'cateringpaket' ) : $text;
}, 10, 2 );

add_filter( 'woocommerce_product_add_to_cart_url', function ( $url, $product ) {
	return $product && cateringpaket_min( $product ) ? $product->get_permalink() : $url;
}, 10, 2 );

add_filter( 'woocommerce_product_add_to_cart_description', function ( $text, $product ) {
	return $product && cateringpaket_min( $product )
		? sprintf( __( 'Välj innehåll i &ldquo;%s&rdquo;', 'cateringpaket' ), $product->get_name() )
		: $text;
}, 10, 2 );

// Own class on the loop button, so it can show its text instead of the theme's cart icon.
add_filter( 'woocommerce_loop_add_to_cart_args', function ( $args, $product ) {
	if ( $product && cateringpaket_min( $product ) ) {
		$args['class'] = trim( ( $args['class'] ?? '' ) . ' cateringpaket-loop-button' );
	}
	return $args;
}, 10, 2 );

// Loops can appear on any page, so this small style is printed site-wide.
add_action( 'wp_head', function () {
	// Extra classes/elements in the selector to outrank Elementor's per-widget rules.
	$sel = 'html body a.cateringpaket-loop-button.add_to_cart_button.button';
	echo '<style>'
		. $sel . '{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:auto!important;min-width:0!important;max-width:none!important;height:auto!important;min-height:0!important;padding:10px 16px!important;font-size:15px!important;line-height:1.2!important;letter-spacing:normal!important;text-indent:0!important;white-space:nowrap!important;overflow:visible!important;visibility:visible!important;opacity:1!important;color:#fff!important;-webkit-text-fill-color:#fff!important}'
		. $sel . '::before,' . $sel . '::after{content:none!important;display:none!important}'
		. '</style>';
} );

// No AJAX add-to-cart in loops, so the click follows the link above.
add_filter( 'woocommerce_product_supports', function ( $supports, $feature, $product ) {
	if ( 'ajax_add_to_cart' === $feature && $product && cateringpaket_min( $product ) ) {
		return false;
	}
	return $supports;
}, 10, 3 );

// Body class on package products, so the page can be styled separately.
add_filter( 'body_class', function ( $classes ) {
	if ( function_exists( 'is_product' ) && is_product() && cateringpaket_min( get_queried_object_id() ) ) {
		$classes[] = 'cateringpaket-product';
	}
	return $classes;
} );

// CSS and JS are only loaded on product pages for package products.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	$min     = $product ? cateringpaket_min( $product ) : 0;
	if ( ! $min ) {
		return;
	}

	$ver = function ( $file ) {
		$mtime = @filemtime( plugin_dir_path( __FILE__ ) . $file );
		return $mtime ? (string) $mtime : CATERINGPAKET_VERSION;
	};

	wp_enqueue_style( 'cateringpaket', CATERINGPAKET_URL . 'assets/cateringpaket.css', array(), $ver( 'assets/cateringpaket.css' ) );
	wp_enqueue_script( 'cateringpaket', CATERINGPAKET_URL . 'assets/cateringpaket.js', array(), $ver( 'assets/cateringpaket.js' ), true );

	$groups = cateringpaket_get_groups( $product->get_id() );

	wp_add_inline_script(
		'cateringpaket',
		'window.CateringpaketConfig = ' . wp_json_encode( array(
			'price'  => (float) wc_get_price_to_display( $product ),
			'min'    => $min,
			'groups' => $groups,
		), JSON_HEX_TAG ) . ';', // Escapes < and > so ACF text can never close the script tag.
		'before'
	);
} );

// Exclude the script from optimisation plugins that defer or combine JS.
add_filter( 'script_loader_tag', function ( $tag, $handle ) {
	if ( 'cateringpaket' === $handle ) {
		$tag = str_replace( ' src=', ' data-no-optimize="1" data-no-defer="1" data-cfasync="false" src=', $tag );
	}
	return $tag;
}, 10, 2 );
