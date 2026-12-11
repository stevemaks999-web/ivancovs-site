<?php
/**
 * Корзина в шапке: иконка со счётчиком и выезжающее окно с кнопками «Продолжить покупки» и «Оформить заказ».
 * После «Забронировать» клиент остаётся на странице прибора, а окно корзины открывается само.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Сколько позиций в корзине. */
function ivs_cart_count() {
	return ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
}

/** Кнопка корзины для шапки. */
function ivs_cart_button() {
	if ( ! function_exists( 'wc_get_cart_url' ) ) {
		return;
	}
	$n = ivs_cart_count();
	printf(
		'<a class="cartbtn" id="ivs-cart-btn" href="%1$s" aria-label="%2$s"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12.4a1 1 0 0 0 1 .8h9.3a1 1 0 0 0 1-.8L21 7H6"/></svg><span class="cnt"%3$s>%4$d</span></a>',
		esc_url( wc_get_cart_url() ),
		esc_attr( ivs_t( 'Grozs', 'Корзина', 'Cart' ) ),
		$n > 0 ? '' : ' hidden',
		$n // phpcs:ignore WordPress.Security.EscapeOutput
	);
}

/** После добавления в корзину возвращаем клиента на страницу прибора и открываем окно корзины. */
add_filter( 'woocommerce_add_to_cart_redirect', function ( $url ) {
	$pid  = isset( $_POST['add-to-cart'] ) ? absint( $_POST['add-to-cart'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$lang = isset( $_POST['ivs_lang'] ) ? sanitize_key( wp_unslash( $_POST['ivs_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $lang, array( 'lv', 'ru', 'en' ), true ) ) {
		$lang = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
	}
	$back = $pid ? ivs_lang_url( get_permalink( $pid ), $lang ) : '';
	$post_back = isset( $_POST['ivs_back'] ) ? esc_url_raw( wp_unslash( $_POST['ivs_back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$ref  = wp_get_referer();
	if ( $ref && 0 === strpos( $ref, home_url() ) ) {
		$back = $ref;
	} elseif ( $post_back && 0 === strpos( $post_back, home_url() ) ) {
		$back = $post_back;
	}
	if ( ! $back ) {
		return $url;
	}
	$p = (string) wp_parse_url( $back, PHP_URL_PATH );
	if ( preg_match( '~/(grozs|cart)(/|$)~', $p ) ) {
		return remove_query_arg( 'ivs_cart', $back );
	}
	return add_query_arg( 'ivs_cart', 'open', remove_query_arg( 'ivs_cart', $back ) );
}, 20 );

/** Окно корзины в подвале страницы (на самой корзине и оформлении не нужно). */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) ) {
		return;
	}
	$cart  = WC()->cart;
	$items = $cart->get_cart();
	$sum   = 0.0;
	?>
<div class="ivs-drawer" id="ivs-drawer" hidden>
	<div class="ivs-drawer-bg" data-close></div>
	<aside class="ivs-drawer-box" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( ivs_t( 'Grozs', 'Корзина', 'Cart' ) ); ?>">
		<div class="ivs-drawer-head"><b><?php ivs_e( 'Grozs', 'Корзина', 'Cart' ); ?></b><button type="button" data-close aria-label="<?php echo esc_attr( ivs_t( 'Aizvērt', 'Закрыть', 'Close' ) ); ?>">×</button></div>
		<div class="ivs-drawer-body">
		<?php if ( ! $items ) : ?>
			<p class="mut"><?php ivs_e( 'Jūsu grozs ir tukšs', 'Ваша корзина пуста', 'Your cart is empty' ); ?></p>
		<?php endif; ?>
		<?php
		foreach ( $items as $item ) {
			$p = $item['data'];
			if ( ! $p ) {
				continue;
			}
			$line = (float) $item['line_total'];
			$sum += $line;
			$when = '';
			if ( ! empty( $item['ivs_from'] ) ) {
				$when = $item['ivs_from'] . ' ' . ( $item['ivs_t_from'] ?? '' ) . ' → ' . $item['ivs_to'] . ' ' . ( $item['ivs_t_to'] ?? '' );
			}
			?>
			<div class="ivs-drawer-item">
				<div class="nm"><?php echo esc_html( $p->get_name() ); ?><?php echo (int) $item['quantity'] > 1 ? ' × ' . (int) $item['quantity'] : ''; ?></div>
				<?php if ( $when ) : ?><div class="mut"><?php echo esc_html( $when ); ?></div><?php endif; ?>
				<div class="pr"><?php echo ivs_price_pair_html( $line ); // phpcs:ignore ?></div>
			</div>
			<?php
		}
		?>
		</div>
		<?php if ( $items ) : ?>
		<div class="ivs-drawer-foot">
			<div class="tot"><span><?php ivs_e( 'Kopā', 'Итого', 'Total' ); ?></span><span><?php echo ivs_price_pair_html( $sum ); // phpcs:ignore ?></span></div>
			<a class="btn ghost block" href="<?php echo esc_url( ivs_lang_url( ivs_shop_url() ) ); ?>"><?php ivs_e( 'Turpināt iepirkties', 'Продолжить покупки', 'Continue shopping' ); ?></a>
			<a class="btn block" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php ivs_e( 'Noformēt pasūtījumu', 'Оформить заказ', 'Checkout' ); ?></a>
			<a class="cartlink" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php ivs_e( 'Atvērt grozu', 'Открыть корзину', 'View cart' ); ?></a>
		</div>
		<?php endif; ?>
	</aside>
</div>
	<?php
}, 5 );

/** На странице корзины сверху ссылка «Продолжить покупки» (из корзины можно вернуться к выбору приборов). */
add_filter( 'render_block_woocommerce/cart', function ( $html ) {
	$link = '<p class="ivs-back"><a href="' . esc_url( ivs_lang_url( ivs_shop_url() ) ) . '">← ' . esc_html( ivs_t( 'Turpināt iepirkties', 'Продолжить покупки', 'Continue shopping' ) ) . '</a></p>';
	return $link . $html;
} );

/** Название страниц корзины и оформления на языке страницы (страница одна на все языки, в базе она латышская). */
function ivs_cart_page_title( $id ) {
	if ( ! function_exists( 'wc_get_page_id' ) || 'lv' === ivs_lang() ) {
		return '';
	}
	if ( (int) $id === (int) wc_get_page_id( 'cart' ) ) {
		return ivs_t( 'Grozs', 'Корзина', 'Cart' );
	}
	if ( (int) $id === (int) wc_get_page_id( 'checkout' ) ) {
		return ivs_t( 'Veikt pasūtījumu', 'Оформление заказа', 'Checkout' );
	}
	return '';
}
add_filter( 'the_title', function ( $title, $id = 0 ) {
	$t = ivs_cart_page_title( $id );
	return '' !== $t ? $t : $title;
}, 10, 2 );
add_filter( 'document_title_parts', function ( $parts ) {
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
		$t = ivs_cart_page_title( get_queried_object_id() );
		if ( '' !== $t ) {
			$parts['title'] = $t;
		}
	}
	return $parts;
} );

/** Кнопка «Перейти к оформлению» в корзине ведёт на оформление на том же языке. */
add_filter( 'render_block', function ( $html, $block ) {
	$l = ivs_lang();
	if ( 'lv' === $l || false === strpos( (string) $html, 'pirkuma-veiksana' ) ) {
		return $html;
	}
	return preg_replace( '~href="(https?://[^"?#]*/pirkuma-veiksana/)"~', 'href="$1?ivl=' . $l . '"', $html );
}, 20, 2 );
