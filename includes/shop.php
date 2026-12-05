<?php
/* Storefront logic shared by several pages: prices in the customer's currency, products and the cart. */

const LOCK_MINUTES = 30;

/** A4: the rate locked when checkout started, while the 30-minute lock is still valid. */
function locked_rate(): ?int
{
    $lock = $_SESSION['locked_rate'] ?? null;
    if ($lock && region() === 'UK' && hours_since($lock['at']) * 60 <= LOCK_MINUTES) {
        return (int)$lock['rate_h'];
    }
    return null;
}

/** Rate used for every GBP price the customer sees: the locked rate during checkout, otherwise the current one. */
function active_rate(): ?int
{
    return locked_rate() ?? current_rate()[0];
}

function margin_h(): int
{
    return to_minor(get_setting('fx_margin', '1.02'));
}

function display_price(?int $paisa): ?int
{
    if ($paisa === null) {
        return null;
    }
    if (region() === 'UK') {
        $rate = active_rate();
        return $rate ? to_gbp($paisa, $rate, margin_h()) : null;
    }
    return $paisa;
}

const PRODUCT_SQL = "SELECT p.*, s.name AS sub, c.name AS category,
  (SELECT COALESCE(SUM(v.on_hand - v.reserved), 0) FROM variants v WHERE v.product_id = p.id) AS avail,
  (SELECT COALESCE(SUM(oi.qty), 0) FROM order_items oi JOIN variants v ON v.id = oi.variant_id
     JOIN orders o ON o.id = oi.order_id WHERE v.product_id = p.id AND o.status <> 'Cancelled') AS sold
  FROM products p JOIN subcategories s ON s.id = p.subcategory_id JOIN categories c ON c.id = s.category_id
  WHERE p.hidden = 0 AND p.discontinued = 0";

function decorate(array $rows): array
{
    foreach ($rows as &$r) {
        $r['price'] = display_price((int)$r['price_paisa']);
        $r['sale'] = $r['sale_price_paisa'] === null ? null : display_price((int)$r['sale_price_paisa']);
        $r['avail'] = (int)$r['avail'];
        $r['label'] = stock_label($r['avail']);
    }
    return $rows;
}

/** A15: up to 4 complementary, in-stock items within 30%, same colour family first, then by sales in the last 30 days. */
function recommendations(array $p): array
{
    $comp = ['Shoes' => ['Handbags', 'Accessories'], 'Handbags' => ['Shoes', 'Accessories'],
             'Accessories' => ['Shoes', 'Handbags']][$p['category']];
    $price = (int)($p['sale_price_paisa'] ?? $p['price_paisa']);
    $rows = q_all(PRODUCT_SQL . ' AND c.name IN (?,?) AND COALESCE(p.sale_price_paisa, p.price_paisa) BETWEEN ? AND ?',
        [$comp[0], $comp[1], round_div($price * 70, 100), round_div($price * 130, 100)]);
    $in_cart = array_column($_SESSION['cart'] ?? [], 'product_id');
    $since = now_dt()->modify('-30 days')->format('Y-m-d H:i:s');
    $sold30 = [];
    foreach (q_all("SELECT v.product_id AS pid, SUM(oi.qty) AS q FROM order_items oi JOIN variants v ON v.id = oi.variant_id
                    JOIN orders o ON o.id = oi.order_id WHERE o.status <> 'Cancelled' AND o.placed_at >= ? GROUP BY v.product_id",
                   [$since]) as $r) {
        $sold30[(int)$r['pid']] = (int)$r['q'];
    }
    $rows = array_values(array_filter($rows, fn($r) => (int)$r['avail'] > 0 && !in_array((int)$r['id'], $in_cart)));
    usort($rows, fn($a, $b) => [$a['colour_family'] !== $p['colour_family'], -($sold30[(int)$a['id']] ?? 0)]
                               <=> [$b['colour_family'] !== $p['colour_family'], -($sold30[(int)$b['id']] ?? 0)]);
    return decorate(array_slice($rows, 0, 4));
}

// ---------------------------------------------------------------- cart (A3)
function save_cart(): void
{
    $u = current_user();
    if ($u) {
        q('INSERT INTO carts(user_id, data, updated_at) VALUES(?,?,?)
           ON DUPLICATE KEY UPDATE data=VALUES(data), updated_at=VALUES(updated_at)',
          [$u['id'], json_encode(array_values($_SESSION['cart'])), now_str()]);
    }
}

/** Merge the guest cart into the saved account cart (kept for 30 days). */
function merge_cart(): void
{
    $u = current_user();
    $row = q_one('SELECT data, updated_at FROM carts WHERE user_id=?', [$u['id']]);
    $saved = $row && hours_since($row['updated_at']) < 30 * 24 ? (json_decode($row['data'], true) ?: []) : [];
    foreach ($_SESSION['cart'] ?? [] as $item) {
        $found = false;
        foreach ($saved as &$s) {
            if ((int)$s['variant_id'] === (int)$item['variant_id']) {
                $s['qty'] = min(5, (int)$s['qty'] + (int)$item['qty']);
                $found = true;
            }
        }
        unset($s);
        if (!$found) {
            $saved[] = $item;
        }
    }
    $_SESSION['cart'] = array_values($saved);
    save_cart();
}

/** Check stock and price live, then return the priced lines. Messages explain any change (A3). */
function build_cart(bool $messages = true): array
{
    $lines = [];
    $notes = [];
    $cart = $_SESSION['cart'] ?? [];
    foreach ($cart as $i => &$item) {
        $v = q_one('SELECT v.*, p.name, p.price_paisa, p.sale_price_paisa, p.code, p.hidden, p.discontinued, c.name AS category
                    FROM variants v JOIN products p ON p.id = v.product_id JOIN subcategories s ON s.id = p.subcategory_id
                    JOIN categories c ON c.id = s.category_id WHERE v.id=?', [$item['variant_id']]);
        if (!$v || $v['hidden'] || $v['discontinued']) {
            unset($cart[$i]);
            $notes[] = 'An item in your cart is no longer sold and was removed.';
            continue;
        }
        $avail = (int)$v['on_hand'] - (int)$v['reserved'];
        $label = $v['name'] . ' (' . implode(', ', array_filter([$v['size'], $v['colour']])) . ')';
        if ($avail <= 0) {
            unset($cart[$i]);
            $notes[] = "$label is now out of stock and was removed from your cart.";
            continue;
        }
        if ((int)$item['qty'] > $avail) {
            $item['qty'] = $avail;
            $notes[] = "Only $avail of $label left, so we reduced the quantity.";
        }
        $pkr = (int)($v['sale_price_paisa'] ?? $v['price_paisa']);
        if (isset($item['seen_price']) && (int)$item['seen_price'] !== $pkr) {
            $notes[] = "The price of $label has changed to " . fmt((int)display_price($pkr), currency()) . '.';
        }
        $item['seen_price'] = $pkr;
        $lines[] = ['variant_id' => (int)$v['id'], 'product_id' => (int)$v['product_id'], 'name' => $label,
                    'code' => $v['code'], 'qty' => (int)$item['qty'], 'unit_price' => (int)display_price($pkr),
                    'is_sale' => $v['sale_price_paisa'] !== null, 'category' => $v['category'], 'avail' => $avail,
                    'full_paisa' => $v['sale_price_paisa'] === null ? (int)$v['price_paisa'] : 0];
    }
    unset($item);
    $_SESSION['cart'] = array_values($cart);
    save_cart();
    if ($messages) {
        foreach (array_unique($notes) as $n) {
            flash($n, 'info');
        }
    }
    return $lines;
}

/** Price the current cart: loyalty tier, a still-valid promo code and the customer's currency. */
function price_current(array $lines, string $payment = 'card'): array
{
    $rate = active_rate();
    $tier = 'Bronze';
    $pct = 0;
    $u = current_user();
    if ($u && $u['role'] === 'customer') {
        [$tier, $pct] = loyalty_tier(loyalty_spend((int)$u['id']));
    }
    $promo = null;
    if (!empty($_SESSION['promo'])) {
        try {
            $full = array_sum(array_map(fn($l) => $l['full_paisa'] * $l['qty'], $lines));
            $has_full = (bool)array_filter($lines, fn($l) => !$l['is_sale']);
            $row = validate_promo($_SESSION['promo'], $u ? (int)$u['id'] : null, $full, $has_full);
            $promo = ['kind' => $row['kind'], 'value' => (int)$row['value']];
        } catch (BusinessError $e) {
            flash($e->getMessage(), 'error');
            unset($_SESSION['promo']);
        }
    }
    $bd = price_cart($lines, region(), $pct, $promo, $payment, $rate, settings_all());
    $bd['tier'] = $tier;
    $bd['rate'] = $rate;
    return $bd;
}

const PROVINCES = ['Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan', 'Islamabad Capital Territory',
                   'Gilgit-Baltistan', 'Azad Jammu and Kashmir'];
