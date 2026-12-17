<?php
/**
 * Email builder: block based recovery emails, ready-made designs and the
 * renderer that turns blocks into email-safe HTML (tables, inline styles).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Email builder.
 */
class SLCF_Email_Builder {

	/**
	 * Block types with labels and default props.
	 *
	 * @return array
	 */
	public static function block_types() {
		$types = array(
			'logo'     => array(
				'label' => __( 'Logo', 'sl-cart-funnel' ),
				'props' => array( 'src' => '', 'width' => 140, 'align' => 'center' ),
			),
			'heading'  => array(
				'label' => __( 'Heading', 'sl-cart-funnel' ),
				'props' => array( 'text' => __( 'You left something behind', 'sl-cart-funnel' ), 'size' => 26, 'align' => 'left', 'color' => '' ),
			),
			'text'     => array(
				'label' => __( 'Text', 'sl-cart-funnel' ),
				'props' => array( 'text' => __( 'Hi {{customer.firstname}}, your cart is saved. Complete your order in one click.', 'sl-cart-funnel' ), 'align' => 'left', 'size' => 16 ),
			),
			'button'   => array(
				'label' => __( 'Button', 'sl-cart-funnel' ),
				'props' => array( 'text' => __( 'Complete my order', 'sl-cart-funnel' ), 'url' => '{{cart.checkout_url}}', 'align' => 'left', 'bg' => '', 'color' => '#ffffff', 'full' => 0 ),
			),
			'products' => array(
				'label' => __( 'Cart items', 'sl-cart-funnel' ),
				'props' => array( 'image' => 1, 'qty' => 1, 'price' => 1, 'total' => 1 ),
			),
			'shop'     => array(
				'label' => __( 'Products', 'sl-cart-funnel' ),
				'props' => array( 'mode' => 'best', 'ids' => '', 'count' => 4, 'columns' => 2, 'price' => 1, 'button' => __( 'Shop now', 'sl-cart-funnel' ) ),
			),
			'coupon'   => array(
				'label' => __( 'Coupon box', 'sl-cart-funnel' ),
				'props' => array( 'text' => __( 'Use this code for {{coupon.amount}} off. Valid until {{coupon.expiry}}.', 'sl-cart-funnel' ) ),
			),
			'image'    => array(
				'label' => __( 'Image', 'sl-cart-funnel' ),
				'props' => array( 'src' => '', 'url' => '', 'width' => 100, 'alt' => '' ),
			),
			'divider'  => array(
				'label' => __( 'Divider', 'sl-cart-funnel' ),
				'props' => array( 'color' => '' ),
			),
			'spacer'   => array(
				'label' => __( 'Spacer', 'sl-cart-funnel' ),
				'props' => array( 'height' => 24 ),
			),
			'footer'   => array(
				'label' => __( 'Footer', 'sl-cart-funnel' ),
				'props' => array( 'text' => __( 'You get this email because you started a checkout at {{site.title}}. {{cart.unsubscribe}}', 'sl-cart-funnel' ) ),
			),
			'band'     => array(
				'label' => __( 'Footer band', 'sl-cart-funnel' ),
				'props' => array(
					'bg'        => self::default_style()['brand'],
					'color'     => '#ffffff',
					'icons'     => 'w',
					'align'     => 'left',
					'name'      => '{{site.title}}',
					'address'   => self::store_address(),
					'email'     => (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ),
					'instagram' => '',
					'facebook'  => '',
					'youtube'   => '',
					'x'         => '',
					'linkedin'  => '',
					'whatsapp'  => '',
					'tiktok'    => '',
					'unsub'     => 1,
					'copy'      => 1,
				),
			),
			'html'     => array(
				'label' => __( 'Custom code', 'sl-cart-funnel' ),
				'props' => array( 'code' => '', 'full' => 0 ),
			),
		);
		foreach ( $types as $k => $v ) {
			$types[ $k ]['props']['show'] = 'all';
		}
		return $types;
	}

	/**
	 * Default design settings.
	 *
	 * @return array
	 */
	public static function default_style() {
		$brand = sanitize_hex_color( get_option( 'woocommerce_email_base_color', '' ) );
		return array(
			'brand'  => $brand ? $brand : '#111827',
			'bg'     => '#f4f5f7',
			'card'   => '#ffffff',
			'text'   => '#374151',
			'head'   => '#111827',
			'font'   => 'system',
			'radius' => 8,
		);
	}

	/**
	 * Font stacks.
	 *
	 * @return array
	 */
	public static function fonts() {
		return array(
			'system'  => array( __( 'System (recommended)', 'sl-cart-funnel' ), '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif' ),
			'arial'   => array( 'Arial', 'Arial,Helvetica,sans-serif' ),
			'georgia' => array( 'Georgia', 'Georgia,"Times New Roman",serif' ),
			'verdana' => array( 'Verdana', 'Verdana,Geneva,sans-serif' ),
		);
	}

	/**
	 * Store logo URL (custom logo, then site icon).
	 *
	 * @return string
	 */
	public static function logo_url() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( $id ) {
			$url = wp_get_attachment_image_url( $id, 'medium' );
			if ( $url ) {
				return $url;
			}
		}
		$header = get_option( 'woocommerce_email_header_image', '' );
		if ( $header ) {
			return $header;
		}
		$icon = get_site_icon_url( 192 );
		return $icon ? $icon : '';
	}

	/**
	 * Ready-made designs.
	 *
	 * @return array
	 */
	public static function starters() {
		$b = function ( $type, $props = array() ) {
			$types = self::block_types();
			return array(
				'type'  => $type,
				'props' => array_merge( $types[ $type ]['props'], $props ),
			);
		};
		return array(
			'reminder' => array(
				'name'    => __( 'Friendly reminder', 'sl-cart-funnel' ),
				'desc'    => __( 'A short, helpful nudge with the cart and one button. Best as the first email.', 'sl-cart-funnel' ),
				'design'  => 'builder',
				'subject' => __( '{{customer.firstname}}, your cart is saved', 'sl-cart-funnel' ),
				'delay'   => 1,
				'unit'    => 'hour',
				'coupon'  => 0,
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'Still thinking it over?', 'sl-cart-funnel' ) ) ),
					$b( 'text', array( 'text' => __( "Hi {{customer.firstname}},\n\nWe saved the items in your cart, so you can pick up right where you left off.", 'sl-cart-funnel' ) ) ),
					$b( 'products' ),
					$b( 'button', array( 'text' => __( 'Return to checkout', 'sl-cart-funnel' ) ) ),
					$b( 'text', array( 'text' => __( 'Questions about sizing, delivery or payment? Just reply to this email and we will help.', 'sl-cart-funnel' ), 'size' => 14 ) ),
					$b( 'footer' ),
				),
			),
			'help'     => array(
				'name'    => __( 'Need a hand?', 'sl-cart-funnel' ),
				'desc'    => __( 'Answers doubts and offers help, with the cart below. Best as the second email.', 'sl-cart-funnel' ),
				'design'  => 'builder',
				'subject' => __( 'Any questions before you order, {{customer.firstname}}?', 'sl-cart-funnel' ),
				'delay'   => 1,
				'unit'    => 'day',
				'coupon'  => 0,
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'Can we help with anything?', 'sl-cart-funnel' ) ) ),
					$b( 'text', array( 'text' => __( "Hi {{customer.firstname}},

Sometimes a payment fails or a question comes up at checkout. If anything stopped you, just reply to this email and a real person will help.

Your cart is still saved:", 'sl-cart-funnel' ) ) ),
					$b( 'products' ),
					$b( 'button', array( 'text' => __( 'Finish my order', 'sl-cart-funnel' ) ) ),
					$b( 'footer' ),
				),
			),
			'coupon'   => array(
				'name'    => __( 'Coupon offer', 'sl-cart-funnel' ),
				'desc'    => __( 'Gives a unique single-use code that is applied when they click. Best as the third email.', 'sl-cart-funnel' ),
				'design'  => 'builder',
				'subject' => __( 'A little something to help you decide', 'sl-cart-funnel' ),
				'delay'   => 2,
				'unit'    => 'day',
				'coupon'  => 1,
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'Here is {{coupon.amount}} off your order', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'text', array( 'text' => __( 'Hi {{customer.firstname}}, your cart is still waiting. Finish your order today and save.', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'coupon' ),
					$b( 'button', array( 'text' => __( 'Apply my discount', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'divider' ),
					$b( 'products' ),
					$b( 'footer' ),
				),
			),
			'last'     => array(
				'name'    => __( 'Last chance', 'sl-cart-funnel' ),
				'desc'    => __( 'A clear final note before the cart expires. Use it as a fourth email if you like.', 'sl-cart-funnel' ),
				'design'  => 'builder',
				'subject' => __( 'Your cart expires soon', 'sl-cart-funnel' ),
				'delay'   => 4,
				'unit'    => 'day',
				'coupon'  => 0,
				'blocks'  => array(
					$b( 'logo', array( 'align' => 'left' ) ),
					$b( 'heading', array( 'text' => __( 'Last call for your cart', 'sl-cart-funnel' ) ) ),
					$b( 'text', array( 'text' => __( "Hi {{customer.firstname}},\n\nWe can only hold your items for a little longer. If you still want them, now is the time.", 'sl-cart-funnel' ) ) ),
					$b( 'products', array( 'image' => 1 ) ),
					$b( 'button', array( 'text' => __( 'Complete my order', 'sl-cart-funnel' ), 'full' => 1 ) ),
					$b( 'footer' ),
				),
			),
			'personal' => array(
				'name'    => __( 'Personal note (plain)', 'sl-cart-funnel' ),
				'desc'    => __( 'Looks like a normal email from a person. No design, high inbox rate.', 'sl-cart-funnel' ),
				'design'  => 'plain',
				'subject' => __( 'Quick question about your order', 'sl-cart-funnel' ),
				'delay'   => 2,
				'unit'    => 'hour',
				'coupon'  => 0,
				'body'    => __( "Hi {{customer.firstname}},\n\nI noticed you were checking out {{cart.product.names}} but did not finish. Was something unclear, or did you run into a problem?\n\nYou can finish here: {{cart.checkout_url}}\n\nIf you have a question, just reply. I read every email.\n\nThanks,\n{{site.title}}\n\n{{cart.unsubscribe}}", 'sl-cart-funnel' ),
			),
		);
	}

	/**
	 * The recommended 3-email sequence (1 hour, 1 day, 2 days with coupon).
	 *
	 * @return array Email templates ready for the slcf_cart_emails option.
	 */
	public static function default_sequence() {
		$st  = self::starters();
		$out = array();
		$n   = 0;
		foreach ( array( 'reminder', 'help', 'coupon' ) as $key ) {
			++$n;
			$x     = $st[ $key ];
			$out[] = array(
				'id'           => 'e' . $n,
				'enabled'      => 1,
				/* translators: 1: number 2: name */
				'name'         => sprintf( __( 'Email %1$d - %2$s', 'sl-cart-funnel' ), $n, $x['name'] ),
				'subject'      => $x['subject'],
				'heading'      => '',
				'body'         => '',
				'design'       => 'builder',
				'blocks'       => $x['blocks'],
				'style'        => self::default_style(),
				'preheader'    => '',
				'delay'        => $x['delay'],
				'delay_unit'   => $x['unit'],
				'min_total'    => '',
				'coupon'       => $x['coupon'],
				'coupon_type'  => 'percent',
				'coupon_value' => 10,
				'coupon_days'  => 2,
			);
		}
		return $out;
	}

	/**
	 * Clean blocks from the editor.
	 *
	 * @param mixed $raw JSON string or array.
	 * @return array
	 */
	public static function sanitize_blocks( $raw ) {
		$list  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$types = self::block_types();
		$out   = array();
		foreach ( (array) $list as $blk ) {
			if ( ! is_array( $blk ) || empty( $blk['type'] ) || ! isset( $types[ $blk['type'] ] ) ) {
				continue;
			}
			$props = array();
			foreach ( $types[ $blk['type'] ]['props'] as $k => $def ) {
				$v = isset( $blk['props'][ $k ] ) ? $blk['props'][ $k ] : $def;
				if ( is_int( $def ) ) {
					$v = (int) $v;
				} elseif ( in_array( $k, self::social_keys(), true ) ) {
					$v = 'whatsapp' === $k && preg_match( '/^\+?[0-9 ]{6,20}$/', (string) $v ) ? 'https://wa.me/' . preg_replace( '/[^0-9]/', '', $v ) : esc_url_raw( (string) $v );
				} elseif ( 'icons' === $k ) {
					$v = 'd' === $v ? 'd' : 'w';
				} elseif ( 'address' === $k ) {
					$v = sanitize_textarea_field( (string) $v );
				} elseif ( in_array( $k, array( 'src' ), true ) ) {
					$v = esc_url_raw( (string) $v );
				} elseif ( 'url' === $k ) {
					$v = 0 === strpos( (string) $v, '{{' ) ? sanitize_text_field( $v ) : esc_url_raw( (string) $v );
				} elseif ( in_array( $k, array( 'color', 'bg' ), true ) ) {
					$v = (string) sanitize_hex_color( $v );
				} elseif ( 'code' === $k ) {
					$v = wp_kses( (string) $v, self::code_html() );
				} elseif ( 'show' === $k ) {
					$v = in_array( $v, array( 'all', 'desktop', 'mobile' ), true ) ? $v : 'all';
				} elseif ( 'mode' === $k ) {
					$v = in_array( $v, array( 'best', 'new', 'sale', 'manual' ), true ) ? $v : 'best';
				} elseif ( 'ids' === $k ) {
					$v = implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $v ) ) ) );
				} elseif ( 'align' === $k ) {
					$v = in_array( $v, array( 'left', 'center', 'right' ), true ) ? $v : 'left';
				} elseif ( 'text' === $k ) {
					$v = wp_kses( (string) $v, self::allowed_html() );
				} else {
					$v = sanitize_text_field( (string) $v );
				}
				$props[ $k ] = $v;
			}
			$out[] = array(
				'type'  => $blk['type'],
				'props' => $props,
			);
			if ( count( $out ) >= 60 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Clean style settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function sanitize_style( $raw ) {
		$def = self::default_style();
		$out = array();
		foreach ( $def as $k => $v ) {
			$in = isset( $raw[ $k ] ) ? $raw[ $k ] : $v;
			if ( 'font' === $k ) {
				$out[ $k ] = isset( self::fonts()[ $in ] ) ? $in : 'system';
			} elseif ( 'radius' === $k ) {
				$out[ $k ] = max( 0, min( 30, (int) $in ) );
			} else {
				$c         = sanitize_hex_color( $in );
				$out[ $k ] = $c ? $c : $v;
			}
		}
		return $out;
	}

	/**
	 * HTML allowed in the Custom HTML block of an email (no scripts).
	 *
	 * @return array
	 */
	public static function code_html() {
		$allowed = wp_kses_allowed_html( 'post' );
		foreach ( array( 'table', 'tr', 'td', 'th', 'tbody', 'thead', 'div', 'span', 'img', 'a', 'p', 'h1', 'h2', 'h3', 'center' ) as $tag ) {
			$allowed[ $tag ] = array_merge(
				isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(),
				array( 'style' => true, 'class' => true, 'width' => true, 'height' => true, 'align' => true, 'valign' => true, 'bgcolor' => true, 'cellpadding' => true, 'cellspacing' => true, 'border' => true, 'role' => true )
			);
		}
		$allowed['style'] = array();
		return $allowed;
	}

	/**
	 * Inline HTML allowed in text blocks.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'a'      => array( 'href' => true, 'style' => true ),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'u'      => array(),
			'br'     => array(),
			'span'   => array( 'style' => true ),
		);
	}

	/**
	 * Turn new lines into paragraphs with inline styles.
	 *
	 * @param string $text  Text.
	 * @param string $style Paragraph style.
	 * @return string
	 */
	private static function paras( $text, $style ) {
		$out = '';
		foreach ( preg_split( "/\n\s*\n/", trim( (string) $text ) ) as $p ) {
			if ( '' === trim( $p ) ) {
				continue;
			}
			$out .= '<p style="' . esc_attr( $style ) . '">' . nl2br( $p ) . '</p>';
		}
		return $out;
	}

	/**
	 * Product table with chosen columns.
	 *
	 * @param object $row   Cart row.
	 * @param array  $p     Block props.
	 * @param array  $style Style.
	 * @return string
	 */
	public static function products_table( $row, $p, $style ) {
		$items = (array) json_decode( (string) $row->cart_contents, true );
		$html  = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">';
		foreach ( $items as $item ) {
			$product = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			$img   = wp_get_attachment_image_url( $product->get_image_id() ? $product->get_image_id() : get_post_thumbnail_id( $item['product_id'] ), 'thumbnail' );
			$total = isset( $item['line_total'] ) ? (float) $item['line_total'] : (float) $product->get_price() * (int) $item['quantity'];
			$html .= '<tr>';
			if ( ! empty( $p['image'] ) ) {
				$html .= '<td width="72" style="padding:12px 0;border-bottom:1px solid #eceef1;vertical-align:middle;">' . ( $img ? '<img src="' . esc_url( $img ) . '" width="60" height="60" alt="" style="display:block;width:60px;height:60px;object-fit:cover;border-radius:' . (int) $style['radius'] . 'px;border:1px solid #eceef1;" />' : '' ) . '</td>';
			}
			$html .= '<td style="padding:12px 8px;border-bottom:1px solid #eceef1;vertical-align:middle;color:' . esc_attr( $style['head'] ) . ';font-size:15px;font-weight:600;">' . esc_html( $product->get_name() );
			if ( ! empty( $p['qty'] ) ) {
				$html .= '<div style="font-weight:400;color:#6b7280;font-size:13px;margin-top:2px;">' . esc_html( sprintf( /* translators: %d: quantity */ __( 'Qty %d', 'sl-cart-funnel' ), absint( $item['quantity'] ) ) ) . '</div>';
			}
			$html .= '</td>';
			if ( ! empty( $p['price'] ) ) {
				$html .= '<td align="right" style="padding:12px 0;border-bottom:1px solid #eceef1;vertical-align:middle;color:' . esc_attr( $style['head'] ) . ';font-size:15px;white-space:nowrap;">' . wp_kses_post( wc_price( $total, array( 'currency' => $row->currency ) ) ) . '</td>';
			}
			$html .= '</tr>';
		}
		if ( ! empty( $p['total'] ) ) {
			$cols  = 1 + ( ! empty( $p['image'] ) ? 1 : 0 );
			$html .= '<tr><td colspan="' . $cols . '" style="padding:14px 8px 0 0;font-size:15px;color:#6b7280;">' . esc_html__( 'Total', 'sl-cart-funnel' ) . '</td><td align="right" style="padding:14px 0 0;font-size:16px;font-weight:700;color:' . esc_attr( $style['head'] ) . ';white-space:nowrap;">' . wp_kses_post( wc_price( $row->cart_total, array( 'currency' => $row->currency ) ) ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Products for a Products block.
	 *
	 * @param array $p Props.
	 * @return WC_Product[]
	 */
	public static function shop_products( $p ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$n    = max( 1, min( 12, (int) $p['count'] ) );
		$args = array(
			'status'     => 'publish',
			'limit'      => $n,
			'visibility' => 'catalog',
		);
		switch ( $p['mode'] ) {
			case 'manual':
				$ids = array_filter( array_map( 'absint', explode( ',', (string) $p['ids'] ) ) );
				if ( ! $ids ) {
					return array();
				}
				$args['include'] = $ids;
				$args['orderby'] = 'include';
				$args['limit']   = count( $ids );
				break;
			case 'new':
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
			case 'sale':
				$ids = wc_get_product_ids_on_sale();
				if ( ! $ids ) {
					$args['orderby']  = 'meta_value_num';
					$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
					$args['order']    = 'DESC';
					break;
				}
				$args['include'] = $ids;
				break;
			default:
				$args['orderby']  = 'meta_value_num';
				$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$args['order']    = 'DESC';
		}
		return wc_get_products( $args );
	}

	/**
	 * Product grid (email-safe table).
	 *
	 * @param array $p     Props.
	 * @param array $style Style.
	 * @return string
	 */
	public static function shop_grid( $p, $style ) {
		$products = self::shop_products( $p );
		if ( ! $products ) {
			return '<p style="margin:0;color:#9ca3af;font-size:13px;">' . esc_html__( 'Products appear here (none found for this choice yet).', 'sl-cart-funnel' ) . '</p>';
		}
		$cols  = max( 1, min( 3, (int) $p['columns'] ) );
		$w     = floor( 100 / $cols );
		$html  = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">';
		$chunk = array_chunk( $products, $cols );
		foreach ( $chunk as $line ) {
			$html .= '<tr>';
			foreach ( $line as $prod ) {
				$img   = wp_get_attachment_image_url( $prod->get_image_id(), 'woocommerce_thumbnail' );
				$url   = $prod->get_permalink();
				$html .= '<td width="' . $w . '%" valign="top" style="padding:8px;text-align:center;">';
				if ( $img ) {
					$html .= '<a href="' . esc_url( $url ) . '"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( $prod->get_name() ) . '" width="100%" style="display:block;width:100%;max-width:' . ( 1 === $cols ? 420 : 260 ) . 'px;height:auto;margin:0 auto;border-radius:' . (int) $style['radius'] . 'px;border:0;" /></a>';
				}
				$html .= '<div style="font-size:15px;font-weight:600;color:' . esc_attr( $style['head'] ) . ';margin:10px 0 4px;line-height:1.35;">' . esc_html( $prod->get_name() ) . '</div>';
				if ( ! empty( $p['price'] ) ) {
					$price = self::price_html( $prod );
					$html .= '<div style="font-size:14px;color:' . esc_attr( $style['text'] ) . ';margin:0 0 10px;">' . wp_kses_post( $price ) . '</div>';
				}
				if ( '' !== (string) $p['button'] ) {
					$html .= '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $style['brand'] ) . ';color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 18px;border-radius:' . (int) $style['radius'] . 'px;">' . esc_html( $p['button'] ) . '</a>';
				}
				$html .= '</td>';
			}
			for ( $i = count( $line ); $i < $cols; $i++ ) {
				$html .= '<td width="' . $w . '%"></td>';
			}
			$html .= '</tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Render a builder email.
	 *
	 * @param array  $tpl    Template.
	 * @param array  $tokens Tokens.
	 * @param object $row    Cart row.
	 * @param string $pixel  Open pixel URL.
	 * @return string Full HTML document.
	 */
	public static function render( $tpl, $tokens, $row, $pixel = '', $editor = false ) {
		$style  = self::sanitize_style( isset( $tpl['style'] ) ? (array) $tpl['style'] : array() );
		$font   = self::fonts()[ $style['font'] ][1];
		$blocks = isset( $tpl['blocks'] ) ? (array) $tpl['blocks'] : array();
		$has_c  = '' !== (string) $tokens['coupon.code'];
		$rows   = '';
		$types  = self::block_types();
		$t      = function ( $s ) use ( $tokens ) {
			return SLCF_Helper::replace_tokens( (string) $s, $tokens );
		};
		foreach ( array_values( $blocks ) as $i => $blk ) {
			$type = isset( $blk['type'] ) ? $blk['type'] : '';
			$p    = array_merge( isset( $types[ $type ] ) ? $types[ $type ]['props'] : array(), isset( $blk['props'] ) ? (array) $blk['props'] : array() );
			$cell = '';
			$out  = '';
			switch ( $type ) {
				case 'logo':
					$src = ! empty( $p['src'] ) ? $p['src'] : self::logo_url();
					if ( $src ) {
						$cell = '<a href="' . esc_url( home_url( '/' ) ) . '" style="text-decoration:none;"><img src="' . esc_url( $src ) . '" width="' . max( 40, (int) $p['width'] ) . '" alt="' . esc_attr( $tokens['site.title'] ) . '" style="display:inline-block;max-width:100%;height:auto;border:0;" /></a>';
					} else {
						$cell = '<span style="font-size:20px;font-weight:700;color:' . esc_attr( $style['head'] ) . ';">' . esc_html( $tokens['site.title'] ) . '</span>';
					}
					$out .= self::row( $cell, $p['align'], '28px 32px 8px' );
					break;
				case 'heading':
					$c     = ! empty( $p['color'] ) ? $p['color'] : $style['head'];
					$out .= self::row( '<h1 style="margin:0;font-size:' . max( 16, (int) $p['size'] ) . 'px;line-height:1.25;font-weight:700;color:' . esc_attr( $c ) . ';">' . esc_html( wp_strip_all_tags( $t( $p['text'] ) ) ) . '</h1>', $p['align'], '16px 32px 4px' );
					break;
				case 'text':
					$out .= self::row( self::paras( $t( $p['text'] ), 'margin:0 0 12px;font-size:' . max( 12, (int) $p['size'] ) . 'px;line-height:1.6;color:' . $style['text'] . ';' ), $p['align'], '8px 32px 4px' );
					break;
				case 'button':
					$bg    = ! empty( $p['bg'] ) ? $p['bg'] : $style['brand'];
					$fg    = ! empty( $p['color'] ) ? $p['color'] : '#ffffff';
					$url   = $t( $p['url'] ? $p['url'] : '{{cart.checkout_url}}' );
					$w     = ! empty( $p['full'] ) ? 'display:block;text-align:center;' : 'display:inline-block;';
					$cell  = '<a href="' . esc_url( $url ) . '" style="' . $w . 'background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';font-size:16px;font-weight:600;line-height:1;text-decoration:none;padding:16px 28px;border-radius:' . (int) $style['radius'] . 'px;">' . esc_html( wp_strip_all_tags( $t( $p['text'] ) ) ) . '</a>';
					$out .= self::row( $cell, $p['align'], '16px 32px' );
					break;
				case 'products':
					$out .= self::row( self::products_table( $row, $p, $style ), 'left', '8px 32px 12px' );
					break;
				case 'shop':
					$out .= self::row( self::shop_grid( $p, $style ), 'center', '12px 24px' );
					break;
				case 'coupon':
					if ( ! $has_c ) {
						break;
					}
					$cell  = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center" style="padding:20px;border:2px dashed ' . esc_attr( $style['brand'] ) . ';border-radius:' . (int) $style['radius'] . 'px;background:#fafafa;">';
					$cell .= '<div style="font-size:24px;font-weight:800;letter-spacing:3px;color:' . esc_attr( $style['head'] ) . ';font-family:Menlo,Consolas,monospace;">' . esc_html( $tokens['coupon.code'] ) . '</div>';
					$cell .= '<div style="font-size:14px;color:' . esc_attr( $style['text'] ) . ';margin-top:6px;">' . wp_kses( $t( $p['text'] ), self::allowed_html() ) . '</div></td></tr></table>';
					$out .= self::row( $cell, 'center', '12px 32px' );
					break;
				case 'image':
					if ( empty( $p['src'] ) ) {
						break;
					}
					$img = '<img src="' . esc_url( $p['src'] ) . '" alt="' . esc_attr( $p['alt'] ) . '" style="display:block;width:' . max( 10, min( 100, (int) $p['width'] ) ) . '%;max-width:100%;height:auto;margin:0 auto;border:0;border-radius:' . (int) $style['radius'] . 'px;" />';
					if ( ! empty( $p['url'] ) ) {
						$img = '<a href="' . esc_url( $t( $p['url'] ) ) . '">' . $img . '</a>';
					}
					$out .= self::row( $img, 'center', '12px 32px' );
					break;
				case 'divider':
					$out .= self::row( '<div style="border-top:' . ( ! empty( $p['color'] ) ? '2px solid ' . esc_attr( $p['color'] ) : '1px solid #e5e7eb' ) . ';font-size:0;line-height:0;">&nbsp;</div>', 'left', '16px 32px' );
					break;
				case 'band':
					$out .= self::band( $p, $t );
					break;
				case 'spacer':
					$out .= '<tr><td style="height:' . max( 4, min( 120, (int) $p['height'] ) ) . 'px;font-size:0;line-height:0;">&nbsp;</td></tr>';
					break;
				case 'footer':
					$out .= self::row( '<div style="font-size:12px;line-height:1.6;color:#9ca3af;">' . wp_kses( $t( $p['text'] ), self::allowed_html() ) . '</div>', 'center', '20px 32px 28px' );
					break;
			}
			if ( 'html' === $type && '' !== trim( (string) $p['code'] ) ) {
				$out .= self::row( $t( wp_kses( (string) $p['code'], self::code_html() ) ), 'center', ! empty( $p['full'] ) ? '0' : '12px 32px' );
			}
			if ( '' === $out && $editor ) {
				$hints = array(
					'image'  => __( 'Image: choose a picture in the block settings', 'sl-cart-funnel' ),
					'coupon' => __( 'Coupon box: shows the code when the coupon is on', 'sl-cart-funnel' ),
					'html'   => __( 'Custom code: paste your HTML in the block settings', 'sl-cart-funnel' ),
				);
				$out   = self::row( '<div style="border:1px dashed #c3c4c7;border-radius:6px;padding:18px;color:#8c8f94;font-size:13px;">' . esc_html( isset( $hints[ $type ] ) ? $hints[ $type ] : $type ) . '</div>', 'center', '12px 32px' );
			}
			$show = isset( $p['show'] ) ? $p['show'] : 'all';
			$cls  = 'desktop' === $show ? 'slf-only-d' : ( 'mobile' === $show ? 'slf-only-m' : '' );
			if ( '' !== $out && ( $cls || $editor ) ) {
				$attr = ( $cls ? ' class="' . $cls . '"' : '' ) . ( $editor ? ' data-slf-i="' . (int) $i . '"' : '' );
				$out  = preg_replace( '/<tr/', '<tr' . $attr, $out, 1 );
			}
			$rows .= $out;
		}
		$pre  = isset( $tpl['preheader'] ) ? (string) $tpl['preheader'] : '';
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>' . esc_html( $tokens['site.title'] ) . '</title>'
			. '<style>a{color:' . esc_attr( $style['brand'] ) . ';}@media (max-width:620px){.slf-card{width:100%!important;border-radius:0!important}.slf-pad td{padding-left:20px!important;padding-right:20px!important}.slf-pad td.slf-flush{padding-left:0!important;padding-right:0!important}.slf-pad td.slf-band-in{padding-left:24px!important;padding-right:24px!important}.slf-only-d{display:none!important}.slf-only-m{display:table-row!important}}.slf-only-m{display:none;}' . ( $editor ? 'tr[data-slf-i]{cursor:pointer;}tr[data-slf-i]:hover>td{box-shadow:inset 0 0 0 2px rgba(26,140,255,.45);}tr.slf-sel>td{box-shadow:inset 0 0 0 2px #1a8cff!important;}tr.slf-drop-before>td{box-shadow:inset 0 3px 0 #1a8cff!important;}tr.slf-drop-after>td{box-shadow:inset 0 -3px 0 #1a8cff!important;}a{pointer-events:none;}tr.slf-only-m{display:table-row;opacity:.45;}@media (max-width:620px){tr.slf-only-d{display:table-row!important;opacity:.45;}tr.slf-only-m{opacity:1;}}html,body{overflow:hidden;}' : '' ) . '</style></head>'
			. '<body style="margin:0;padding:0;background:' . esc_attr( $style['bg'] ) . ';font-family:' . esc_attr( $font ) . ';-webkit-text-size-adjust:100%;">';
		if ( '' !== $pre ) {
			$html .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . esc_html( $t( $pre ) ) . '</div>';
		}
		$html .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:' . esc_attr( $style['bg'] ) . ';"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" class="slf-card slf-pad" width="600" cellspacing="0" cellpadding="0" border="0" style="width:600px;max-width:600px;background:' . esc_attr( $style['card'] ) . ';border-radius:' . ( (int) $style['radius'] + 4 ) . 'px;">'
			. $rows
			. '</table></td></tr></table>';
		if ( $pixel ) {
			$html .= '<img src="' . esc_url( $pixel ) . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;" />';
		}
		return $html . '</body></html>';
	}

	/**
	 * Plain email: just the message, like an email written by hand.
	 *
	 * @param string $body  Body with tokens replaced.
	 * @param string $pixel Open pixel URL.
	 * @return string
	 */
	public static function render_plain( $body, $pixel = '' ) {
		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#222222;">'
			. '<div style="max-width:620px;">' . make_clickable( wpautop( $body ) ) . '</div>';
		if ( $pixel ) {
			$html .= '<img src="' . esc_url( $pixel ) . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;" />';
		}
		return $html . '</body></html>';
	}

	/**
	 * Visual editor: side panel (add / edit / design) and a live email canvas.
	 *
	 * @param array $style Style.
	 * @param array $types Block types.
	 */
	public static function editor_ui( $style, $types ) {
		$labels = array(
			'brand' => __( 'Button and accent', 'sl-cart-funnel' ),
			'head'  => __( 'Headings', 'sl-cart-funnel' ),
			'text'  => __( 'Text', 'sl-cart-funnel' ),
			'card'  => __( 'Email background', 'sl-cart-funnel' ),
			'bg'    => __( 'Page background', 'sl-cart-funnel' ),
		);
		?>
		<div class="slf-card slf-design-pane slf-ve" data-pane="builder">
			<div class="slf-ve-side">
				<div class="slf-ve-tabs" role="tablist">
					<button type="button" class="is-active" data-tab="add" role="tab"><?php esc_html_e( 'Add', 'sl-cart-funnel' ); ?></button>
					<button type="button" data-tab="edit" role="tab"><?php esc_html_e( 'Block', 'sl-cart-funnel' ); ?></button>
					<button type="button" data-tab="design" role="tab"><?php esc_html_e( 'Design', 'sl-cart-funnel' ); ?></button>
				</div>
				<div class="slf-ve-pane is-active" data-pane-tab="add">
					<p class="description"><?php esc_html_e( 'Drag a block onto the email, or click to add it below the selected block.', 'sl-cart-funnel' ); ?></p>
					<div class="slf-ve-palette">
						<?php foreach ( $types as $k => $bt ) : ?>
							<button type="button" class="slf-eb-add" draggable="true" data-type="<?php echo esc_attr( $k ); ?>"><span class="slf-eb-ico slf-eb-ico-<?php echo esc_attr( $k ); ?>"></span><?php echo esc_html( $bt['label'] ); ?></button>
						<?php endforeach; ?>
					</div>
					<h4><?php esc_html_e( 'Layers', 'sl-cart-funnel' ); ?></h4>
					<ol class="slf-ve-layers" id="slf-ve-layers"></ol>
				</div>
				<div class="slf-ve-pane" data-pane-tab="edit">
					<div id="slf-ve-fields"><p class="slf-ve-none"><?php esc_html_e( 'Click a block in the email to edit it.', 'sl-cart-funnel' ); ?></p></div>
				</div>
				<div class="slf-ve-pane" data-pane-tab="design">
					<div class="slf-eb-style-grid">
						<?php foreach ( $labels as $k => $label ) : ?>
							<label><span><?php echo esc_html( $label ); ?></span><input type="text" class="slf-color" name="style[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $style[ $k ] ); ?>" /></label>
						<?php endforeach; ?>
						<label><span><?php esc_html_e( 'Font', 'sl-cart-funnel' ); ?></span><select name="style[font]">
							<?php foreach ( self::fonts() as $k => $f ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $style['font'], $k ); ?>><?php echo esc_html( $f[0] ); ?></option>
							<?php endforeach; ?>
						</select></label>
						<label><span><?php esc_html_e( 'Corner radius (px)', 'sl-cart-funnel' ); ?></span><input type="number" min="0" max="30" name="style[radius]" value="<?php echo esc_attr( $style['radius'] ); ?>" class="small-text" /></label>
					</div>
				</div>
			</div>
			<div class="slf-ve-stage">
				<div class="slf-ve-bar">
					<div class="slf-seg slf-seg-sm" role="radiogroup" aria-label="<?php esc_attr_e( 'Preview size', 'sl-cart-funnel' ); ?>">
						<label><input type="radio" name="_ve" value="desktop" checked /> <span><?php esc_html_e( 'Desktop', 'sl-cart-funnel' ); ?></span></label>
						<label><input type="radio" name="_ve" value="mobile" /> <span><?php esc_html_e( 'Mobile', 'sl-cart-funnel' ); ?></span></label>
					</div>
					<span class="slf-ve-hint"><?php esc_html_e( 'Click to edit, drag to move', 'sl-cart-funnel' ); ?></span>
					<span class="slf-ve-undo"><button type="button" class="button button-small" id="slf-ve-undo" disabled><?php esc_html_e( 'Undo', 'sl-cart-funnel' ); ?></button></span>
				</div>
				<div class="slf-ve-frame" id="slf-ve-frame">
					<iframe id="slf-ve-canvas" title="<?php esc_attr_e( 'Email editor', 'sl-cart-funnel' ); ?>"></iframe>
					<div class="slf-ve-tools" id="slf-ve-tools" hidden>
						<span class="slf-ve-tname"></span>
						<span draggable="true" class="slf-ve-grip" title="<?php esc_attr_e( 'Drag to move', 'sl-cart-funnel' ); ?>" aria-hidden="true">&#8942;&#8942;</span>
						<button type="button" data-act="up" title="<?php esc_attr_e( 'Move up', 'sl-cart-funnel' ); ?>" aria-label="<?php esc_attr_e( 'Move up', 'sl-cart-funnel' ); ?>">&#8593;</button>
						<button type="button" data-act="down" title="<?php esc_attr_e( 'Move down', 'sl-cart-funnel' ); ?>" aria-label="<?php esc_attr_e( 'Move down', 'sl-cart-funnel' ); ?>">&#8595;</button>
						<button type="button" data-act="copy" title="<?php esc_attr_e( 'Duplicate', 'sl-cart-funnel' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate', 'sl-cart-funnel' ); ?>">&#10697;</button>
						<button type="button" data-act="del" title="<?php esc_attr_e( 'Remove', 'sl-cart-funnel' ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'sl-cart-funnel' ); ?>">&#10005;</button>
					</div>
					<div class="slf-ve-line" id="slf-ve-line" hidden></div>
					<div class="slf-ve-drop" id="slf-ve-drop" hidden></div>
				</div>
			</div>
		</div>
		<script type="application/json" id="slf-eb-types"><?php echo wp_json_encode( $types ); ?></script>
		<?php
	}

	/**
	 * Plain-text version of an HTML email (sent as the text part; helps inbox placement).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_to_text( $html ) {
		$h = preg_replace( '#<(head|style|script)[^>]*>.*?</\1>#is', '', (string) $html );
		$h = preg_replace( '#<div style="display:none[^>]*>.*?</div>#is', '', $h );
		$h = preg_replace_callback(
			'#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is',
			function ( $m ) {
				$label = trim( wp_strip_all_tags( $m[2] ) );
				$url   = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
				if ( 0 === strpos( $url, 'mailto:' ) || '' === $label ) {
					return $label;
				}
				return $label . ' ( ' . $url . ' )';
			},
			$h
		);
		$h = preg_replace( '#<img[^>]*>#i', '', $h );
		$h = preg_replace( '#<br\s*/?>#i', "\n", $h );
		$h = preg_replace( '#</(p|div|tr|td|h[1-6]|li|table)>#i', "\n", $h );
		$h = html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' );
		$h = preg_replace( "/[ \t]+/", ' ', $h );
		$h = preg_replace( "/ *\n */", "\n", $h );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $h ) );
	}

	/**
	 * Attach a plain-text part to the next wp_mail() call. Remove the returned callback after sending.
	 *
	 * @param string $html HTML body.
	 * @return callable
	 */
	public static function add_text_part( $html ) {
		$text = self::html_to_text( $html );
		$cb   = function ( $mailer ) use ( $text ) {
			if ( 'text/html' === $mailer->ContentType && '' !== $text ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			}
		};
		add_action( 'phpmailer_init', $cb, 20 );
		return $cb;
	}

	/**
	 * Simple price for emails: old price struck through in red, new price in green.
	 * WooCommerce's own price HTML has screen-reader text that shows up in email apps.
	 *
	 * @param WC_Product $prod Product.
	 * @return string
	 */
	public static function price_html( $prod ) {
		$plain = function ( $amount ) {
			return esc_html( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		};
		if ( $prod->is_type( 'variable' ) ) {
			$min = $prod->get_variation_price( 'min', true );
			$max = $prod->get_variation_price( 'max', true );
			$reg = $prod->get_variation_regular_price( 'min', true );
			$out = $min !== $max ? $plain( $min ) . ' - ' . $plain( $max ) : $plain( $min );
			if ( $prod->is_on_sale() && $min === $max && (float) $reg > (float) $min ) {
				return '<span style="color:#dc2626;text-decoration:line-through;font-weight:400;">' . $plain( $reg ) . '</span>&nbsp; <span style="color:#16a34a;font-weight:700;">' . $out . '</span>';
			}
			return '<span style="font-weight:700;">' . $out . '</span>';
		}
		$reg  = (float) $prod->get_regular_price();
		$now  = (float) $prod->get_price();
		if ( $prod->is_on_sale() && $reg > $now ) {
			return '<span style="color:#dc2626;text-decoration:line-through;font-weight:400;">' . $plain( $reg ) . '</span>&nbsp; <span style="color:#16a34a;font-weight:700;">' . $plain( $now ) . '</span>';
		}
		return '<span style="font-weight:700;">' . $plain( $now ) . '</span>';
	}

	/**
	 * Social networks the footer band can link to.
	 *
	 * @return array
	 */
	public static function social_keys() {
		return array( 'instagram', 'facebook', 'youtube', 'x', 'linkedin', 'whatsapp', 'tiktok' );
	}

	/**
	 * Store address from WooCommerce settings, one line per part.
	 *
	 * @return string
	 */
	public static function store_address() {
		$parts = array(
			get_option( 'woocommerce_store_address', '' ),
			trim( get_option( 'woocommerce_store_city', '' ) . ' ' . get_option( 'woocommerce_store_postcode', '' ) ),
		);
		return implode( "\n", array_filter( array_map( 'trim', $parts ) ) );
	}

	/**
	 * Full-width footer band: social icons, store details, unsubscribe, copyright.
	 *
	 * @param array    $p Props.
	 * @param callable $t Token replacer.
	 * @return string
	 */
	private static function band( $p, $t ) {
		$bg    = ! empty( $p['bg'] ) ? $p['bg'] : '#1a8cff';
		$col   = ! empty( $p['color'] ) ? $p['color'] : '#ffffff';
		$align = isset( $p['align'] ) ? $p['align'] : 'left';
		$link  = 'color:' . esc_attr( $col ) . ';text-decoration:underline;';
		$html  = '';
		$icons = '';
		foreach ( self::social_keys() as $k ) {
			if ( empty( $p[ $k ] ) ) {
				continue;
			}
			$src    = SLCF_URL . 'assets/img/social/' . $k . '-' . ( 'd' === $p['icons'] ? 'd' : 'w' ) . '.png';
			$icons .= '<a href="' . esc_url( $p[ $k ] ) . '" style="display:inline-block;margin:0 14px 0 0;text-decoration:none;"><img src="' . esc_url( $src ) . '" width="24" height="24" alt="' . esc_attr( ucfirst( $k ) ) . '" style="display:block;border:0;width:24px;height:24px;" /></a>';
		}
		if ( $icons ) {
			$html .= '<div style="margin:0 0 18px;">' . $icons . '</div>';
		}
		$lines = array();
		if ( '' !== trim( (string) $p['name'] ) ) {
			$lines[] = '<strong>' . esc_html( $t( $p['name'] ) ) . '</strong>';
		}
		foreach ( preg_split( '/\r?\n/', (string) $p['address'] ) as $l ) {
			if ( '' !== trim( $l ) ) {
				$lines[] = esc_html( $t( $l ) );
			}
		}
		if ( is_email( $p['email'] ) ) {
			$lines[] = '<a href="mailto:' . esc_attr( $p['email'] ) . '" style="' . $link . '">' . esc_html( $p['email'] ) . '</a>';
		}
		if ( $lines ) {
			$html .= '<div>' . implode( '<br>', $lines ) . '</div>';
		}
		$small = array();
		if ( ! empty( $p['unsub'] ) ) {
			$small[] = str_replace( '<a ', '<a style="' . $link . '" ', $t( '{{cart.unsubscribe}}' ) );
		}
		if ( ! empty( $p['copy'] ) ) {
			$small[] = '&copy; ' . esc_html( wp_date( 'Y' ) . ' ' . $t( '{{site.title}}' ) );
		}
		if ( $small ) {
			$html .= '<div style="margin-top:16px;font-size:12px;">' . implode( '<br>', $small ) . '</div>';
		}
		return '<tr><td class="slf-flush" style="padding:0;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:' . esc_attr( $bg ) . ';"><tr><td class="slf-band-in" align="' . esc_attr( $align ) . '" style="padding:28px 40px;color:' . esc_attr( $col ) . ';font-size:14px;line-height:1.7;text-align:' . esc_attr( $align ) . ';">' . $html . '</td></tr></table></td></tr>';
	}

	/**
	 * One table row.
	 *
	 * @param string $cell    Cell HTML.
	 * @param string $align   Alignment.
	 * @param string $padding Padding.
	 * @return string
	 */
	private static function row( $cell, $align, $padding ) {
		return '<tr><td align="' . esc_attr( $align ) . '" style="padding:' . esc_attr( $padding ) . ';text-align:' . esc_attr( $align ) . ';">' . $cell . '</td></tr>';
	}
}
