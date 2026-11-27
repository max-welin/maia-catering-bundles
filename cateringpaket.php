<?php
/**
 * Plugin Name:       Maia - Cateringpaket
 * Description:       Gör en WooCommerce-produkt till en paketprodukt: antal personer, val per grupp med +/- och totalsumma. Grupper och val hämtas från produktens fält i Product input fields.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Maiamarketing
 * Text Domain:       cateringpaket
 * WC requires at least: 7.0
 */

defined( 'ABSPATH' ) || exit;

define( 'CATERINGPAKET_VERSION', '1.0.0' );
define( 'CATERINGPAKET_URL', plugin_dir_url( __FILE__ ) );

const CATERINGPAKET_META_ENABLED = '_cateringpaket_enabled';
const CATERINGPAKET_META_MIN     = '_cateringpaket_min';
const CATERINGPAKET_DEFAULT_MIN  = 10;

// The plugin never touches orders – declare WooCommerce HPOS compatibility.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Minimum number of people for a product, or 0 if it is not a package product.
 *
 * @param WC_Product|int $product
 */
function cateringpaket_min( $product ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( (int) $product );
	if ( ! $product || 'yes' !== $product->get_meta( CATERINGPAKET_META_ENABLED ) ) {
		return 0;
	}
	$min = (int) $product->get_meta( CATERINGPAKET_META_MIN );
	return $min > 0 ? $min : CATERINGPAKET_DEFAULT_MIN;
}

/* -------------------------------------------------------------------------
 * Admin: product settings (General tab)
 * ---------------------------------------------------------------------- */

add_action( 'woocommerce_product_options_general_product_data', function () {
	echo '<div class="options_group">';

	woocommerce_wp_checkbox( array(
		'id'          => CATERINGPAKET_META_ENABLED,
		'label'       => __( 'Paketprodukt', 'cateringpaket' ),
		'description' => __( 'Visa stegformuläret (antal personer + val per grupp) på produktsidan.', 'cateringpaket' ),
	) );

	woocommerce_wp_text_input( array(
		'id'                => CATERINGPAKET_META_MIN,
		'label'             => __( 'Minsta antal personer', 'cateringpaket' ),
		'type'              => 'number',
		'placeholder'       => (string) CATERINGPAKET_DEFAULT_MIN,
		'desc_tip'          => true,
		'description'       => __( 'Gäller bara paketprodukter. Lämnas tomt blir det 10.', 'cateringpaket' ),
		'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
	) );

	echo '</div>';
} );

add_action( 'woocommerce_admin_process_product_object', function ( $product ) {
	$enabled = isset( $_POST[ CATERINGPAKET_META_ENABLED ] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verifies the nonce.
	$product->update_meta_data( CATERINGPAKET_META_ENABLED, $enabled );

	$min = isset( $_POST[ CATERINGPAKET_META_MIN ] ) ? absint( wp_unslash( $_POST[ CATERINGPAKET_META_MIN ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $min > 0 ) {
		$product->update_meta_data( CATERINGPAKET_META_MIN, $min );
	} else {
		$product->delete_meta_data( CATERINGPAKET_META_MIN );
	}
} );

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

// Save the group structure from the step form into the cart item.
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id ) {
	if ( ! cateringpaket_min( $product_id ) || empty( $_POST['_cateringpaket_groups'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return $data;
	}
	$groups = json_decode( wp_unslash( $_POST['_cateringpaket_groups'] ), true ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( is_array( $groups ) ) {
		$data['_cateringpaket_groups'] = $groups;
	}
	return $data;
}, 10, 2 );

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
	foreach ( $groups as $group ) {
		if ( empty( $group['items'] ) ) {
			continue;
		}
		$parts = array_map( function ( $it ) {
			return $it['name'] . ' ' . $it['qty'] . 'st';
		}, $group['items'] );
		$result[] = array(
			'title' => $group['title'],
			'text'  => implode( ', ', $parts ),
		);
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
	// Without group data fall back to filtering zeros.
	return array_values( array_filter( $data, function ( $entry ) {
		$val = $entry['display'] ?? $entry['value'] ?? '';
		return '' !== $val && '0' !== (string) $val;
	} ) );
}, 100, 2 );

// Append grouped summary after the product name in cart, mini-cart and checkout.
add_filter( 'woocommerce_cart_item_name', function ( $name, $cart_item ) {
	if ( empty( $cart_item['_cateringpaket_groups'] ) ) {
		return $name;
	}
	$lines = cateringpaket_format_groups( $cart_item['_cateringpaket_groups'] );
	$parts = array();
	foreach ( $lines as $line ) {
		$parts[] = '<strong>' . esc_html( $line['title'] ) . ':</strong> ' . esc_html( $line['text'] );
	}
	$html = '<span style="display:block;margin-bottom:15px">' . implode( '<br>', $parts ) . '</span>';
	return $name . $html;
}, 10, 2 );

// Grouped display for order item meta (confirmation emails, admin order page).
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function ( $meta, $item ) {
	$product_id = $item->get_product_id();
	if ( ! $product_id || ! cateringpaket_min( $product_id ) ) {
		return $meta;
	}
	$groups = $item->get_meta( '_cateringpaket_groups' );
	if ( ! is_array( $groups ) || empty( $groups ) ) {
		// Fallback: just filter zeros.
		return array_filter( $meta, function ( $m ) {
			return '' !== $m->display_value && '0' !== strip_tags( $m->display_value );
		} );
	}
	// Collect every field name across all groups so we can remove individual add-on rows.
	$all_fields = array();
	foreach ( $groups as $group ) {
		foreach ( $group['fields'] ?? array() as $name ) {
			$all_fields[] = $name;
		}
	}
	// Keep non-group, non-zero entries.
	$result = array();
	foreach ( $meta as $id => $m ) {
		if ( in_array( trim( $m->display_key ), $all_fields, true ) ) {
			continue;
		}
		$val = strip_tags( $m->display_value );
		if ( '' !== $val && '0' !== $val ) {
			$result[ $id ] = $m;
		}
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

// Spacing between group info and quantity in cart/checkout.
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_cart' ) || ( ! is_cart() && ! is_checkout() ) ) {
		return;
	}
	echo '<style>.product-name .product-quantity{display:block;margin-top:15px}</style>';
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

// Body class on package products, so the page can be styled separately.
add_filter( 'body_class', function ( $classes ) {
	if ( function_exists( 'is_product' ) && is_product() && cateringpaket_min( get_queried_object_id() ) ) {
		$classes[] = 'cateringpaket-product';
	}
	return $classes;
} );

// CSS and JS are only loaded on product pages for package products.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_product() ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	$min     = $product ? cateringpaket_min( $product ) : 0;
	if ( ! $min ) {
		return;
	}

	// Use the file's modification time as version, so the cache is busted automatically when it changes.
	$ver = function ( $file ) {
		$mtime = @filemtime( plugin_dir_path( __FILE__ ) . $file );
		return $mtime ? (string) $mtime : CATERINGPAKET_VERSION;
	};

	wp_enqueue_style( 'cateringpaket', CATERINGPAKET_URL . 'assets/cateringpaket.css', array(), $ver( 'assets/cateringpaket.css' ) );
	wp_enqueue_script( 'cateringpaket', CATERINGPAKET_URL . 'assets/cateringpaket.js', array(), $ver( 'assets/cateringpaket.js' ), true );
	wp_add_inline_script(
		'cateringpaket',
		'window.CateringpaketConfig = ' . wp_json_encode( array(
			'price' => (float) wc_get_price_to_display( $product ),
			'min'   => $min,
		) ) . ';',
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
