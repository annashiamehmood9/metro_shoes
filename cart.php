<?php
/* Shopping cart (A3): add, update and remove items, promo codes, live stock and price checks. */
require __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    $action = post('action');
    if ($action === 'add') {
        $code = post('code');
        $vid = as_int(post('variant_id'));
        $qty = as_int(post('qty', '1'));
        if (!$vid) {
            flash('Please choose a size and colour first.', 'error');
            redirect('product.php?code=' . urlencode($code));
        }
        if ($qty === null || $qty < 1 || $qty > 5) {
            flash('Quantity must be between 1 and 5.', 'error');
            redirect('product.php?code=' . urlencode($code));
        }
        $v = q_one('SELECT v.* FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? AND p.hidden=0 AND p.discontinued=0', [$vid]);
        if (!$v) {
            not_found();
        }
        $avail = (int)$v['on_hand'] - (int)$v['reserved'];
        if ($avail <= 0) {
            flash('Sorry, that option is out of stock.', 'error');
            redirect('product.php?code=' . urlencode($code));
        }
        $cart = $_SESSION['cart'];
        $idx = null;
        foreach ($cart as $i => $it) {
            if ((int)$it['variant_id'] === $vid) {
                $idx = $i;
            }
        }
        $want = $qty + ($idx !== null ? (int)$cart[$idx]['qty'] : 0);
        if ($want > min($avail, 5)) {
            $want = min($avail, 5);
            flash("We added $want in total, the most available for one order.", 'info');
        }
        if ($idx !== null) {
            $cart[$idx]['qty'] = $want;
        } else {
            $cart[] = ['variant_id' => $vid, 'product_id' => (int)$v['product_id'], 'qty' => $want];
        }
        $_SESSION['cart'] = $cart;
        save_cart();
        flash('Added to your cart.', 'success');
        redirect('product.php?code=' . urlencode($code));
    }
    if ($action === 'update') {
        $vid = as_int(post('variant_id'));
        $qty = as_int(post('qty'));
        foreach ($_SESSION['cart'] as $i => $it) {
            if ((int)$it['variant_id'] === $vid) {
                if ($qty === null || $qty < 0 || $qty > 5) {
                    flash('Quantity must be a whole number from 0 to 5.', 'error');
                } elseif ($qty === 0) {
                    unset($_SESSION['cart'][$i]);
                } else {
                    $_SESSION['cart'][$i]['qty'] = $qty;
                }
            }
        }
        $_SESSION['cart'] = array_values($_SESSION['cart']);
        save_cart();
        redirect('cart.php');
    }
    if ($action === 'promo') {
        $code = strtoupper(post('code'));
        if ($code === '') {
            unset($_SESSION['promo']);
            redirect('cart.php');
        }
        $lines = build_cart(false);
        $full = array_sum(array_map(fn($l) => $l['full_paisa'] * $l['qty'], $lines));
        try {
            $u = current_user();
            validate_promo($code, $u ? (int)$u['id'] : null, $full, (bool)array_filter($lines, fn($l) => !$l['is_sale']));
            $_SESSION['promo'] = $code;
            flash("Promo code $code applied.", 'success');
        } catch (BusinessError $e) {
            flash($e->getMessage(), 'error');
        }
        redirect('cart.php');
    }
    redirect('cart.php');
}

$lines = build_cart();
$bd = $lines ? price_current($lines) : null;
[, $uk_ok] = current_rate();
$thumbs = [];
if ($lines) {
    $codes = array_values(array_unique(array_column($lines, 'code')));
    foreach (q_all('SELECT code, image FROM products WHERE code IN (' . implode(',', array_fill(0, count($codes), '?')) . ')', $codes) as $r) {
        $thumbs[$r['code']] = $r['image'];
    }
}
page_top('Your cart');
?>
<h1>Shopping Cart</h1>
<p class="muted" style="margin-top:-12px">Review your items before checkout</p>
<?php if (!$lines): ?><p>Your cart is empty. <a href="<?= h(url('index.php')) ?>">Continue shopping</a></p>
<?php else: $cur = $bd['currency']; ?>
<div class="two"><div>
<table><tr><th>Item</th><th>Price</th><th>Qty</th><th class="num">Line total</th></tr>
<?php foreach ($bd['lines'] as $i => $ln): ?>
<tr><td><div class="cart_item"><img src="<?= h(url('assets/img/' . ($thumbs[$lines[$i]['code']] ?? 'placeholder.svg'))) ?>" alt=""><div><b><?= h($ln['name']) ?></b><?= $ln['is_sale'] ? ' <span class="muted">(sale)</span>' : '' ?><br><span class="stock <?= $lines[$i]['avail'] <= 5 ? 'low' : '' ?>"><?= (int)$lines[$i]['avail'] ?> available</span></div></div></td>
<td class="num"><?= fmt($ln['unit_price'], $cur) ?></td>
<td><form method="post" style="display:flex;gap:4px"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="variant_id" value="<?= (int)$ln['variant_id'] ?>"><input name="qty" type="number" min="0" max="5" value="<?= (int)$ln['qty'] ?>" style="width:64px" aria-label="Quantity"><button class="btn ghost">Update</button></form></td>
<td class="num"><?= fmt($ln['line_total'], $cur) ?></td></tr>
<?php endforeach; ?></table>
<p class="muted">Set a quantity to 0 to remove an item. Adding to the cart does not reserve stock.</p>
</div><div class="card summary">
<h3>Order summary</h3>
<form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="promo"><input name="code" placeholder="Promo code" aria-label="Promo code" value="<?= h($_SESSION['promo'] ?? '') ?>"><button class="btn alt">Apply</button></form>
<table style="margin-top:12px">
<tr><td>Goods</td><td class="num"><?= fmt($bd['full_total'] + $bd['sale_total'], $cur) ?></td></tr>
<?php if ($bd['bundle']): ?><tr><td>Bundle offer</td><td class="num"><?= fmt(-$bd['bundle'], $cur) ?></td></tr><?php endif; ?>
<?php if ($bd['loyalty']): ?><tr><td>Loyalty (<?= h($bd['tier']) ?>)</td><td class="num"><?= fmt(-$bd['loyalty'], $cur) ?></td></tr><?php endif; ?>
<?php if ($bd['promo']): ?><tr><td>Promo <?= h($_SESSION['promo'] ?? '') ?></td><td class="num"><?= fmt(-$bd['promo'], $cur) ?></td></tr><?php endif; ?>
<tr><td>Goods after discounts</td><td class="num"><?= fmt($bd['goods'], $cur) ?></td></tr>
<tr><td>Estimated delivery</td><td class="num"><?= fmt($bd['delivery'], $cur) ?></td></tr>
<tr><th>Order total</th><th class="num"><?= fmt($bd['total'], $cur) ?></th></tr></table>
<?php if ($bd['capped']): ?><p class="muted">Discounts are capped at 30% of full-price goods.</p><?php endif; ?>
<?php if (region() === 'UK' && !$uk_ok): ?><p class="flash error">UK checkout is unavailable until a current exchange rate is available.</p><?php endif; ?>
<p><a class="btn block" href="<?= h(url('checkout.php')) ?>">Proceed to checkout</a></p>
<p><a class="btn ghost block" href="<?= h(url('index.php')) ?>">Continue shopping</a></p>
</div></div>
<?php endif; ?>
<?php page_bottom();
