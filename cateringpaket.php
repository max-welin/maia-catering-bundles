<?php
/**
 * Plugin Name:       Maia - Cateringpaket
 * Description:       Gör en WooCommerce-produkt till en paketprodukt: antal personer, val per grupp med +/- och totalsumma. Grupper och val definieras i ACF Pro.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Maiamarketing
 * Text Domain:       cateringpaket
 * WC requires at least: 7.0
 */

defined( 'ABSPATH' ) || exit;

define( 'CATERINGPAKET_VERSION', '2.0.0' );
define( 'CATERINGPAKET_URL', plugin_dir_url( __FILE__ ) );

const CATERINGPAKET_DEFAULT_MIN = 10;

// The plugin never touches orders – declare WooCommerce HPOS compatibility.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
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
								'type'         => 'textarea',
								'rows'         => 4,
								'new_lines'    => '',
								'instructions' => 'En ingrediens per rad.',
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
	return $data;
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
	$name = preg_replace( '/(\s|&nbsp;)+$/', '', $name );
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
	if ( ! is_product() ) {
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
