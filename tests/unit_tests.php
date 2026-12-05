<?php
/* Unit tests: pricing rules (A4 to A9) and services called directly, against the test database. */

// ------------------------------------------------------------- Annexe A16 worked examples
test('worked example 1 (Pakistan, Silver)', function () {
    $bd = price_cart([line('Block heels', 1, 850000, false, 'Shoes'), line('Leather tote', 1, 1200000, false, 'Handbags'),
                      line('Printed scarf', 1, 120000, true, 'Accessories')], 'PK', 5);
    assert_eq(120000, $bd['bundle'], 'bundle');
    assert_eq(96500, $bd['loyalty'], 'loyalty');
    assert_eq(1953500, $bd['goods'], 'goods');
    assert_eq(0, $bd['delivery'], 'delivery');
    assert_eq(1953500, $bd['total'], 'total');
    assert_eq(297992, $bd['tax'], 'sales tax');
    assert_eq([216500, 615000], [$bd['discounts'], $bd['cap']], 'discounts and cap');
});

test('worked example 2 (UK, Bronze)', function () {
    $boots = to_gbp(1500000, 37500);
    $clutch = to_gbp(900000, 37500);
    assert_eq([4080, 2448], [$boots, $clutch], 'converted prices');
    $bd = price_cart([line('Ankle boots', 1, $boots, false, 'Shoes'), line('Clutch bag', 1, $clutch, false, 'Handbags')], 'UK', 0, null, 'card', 37500);
    assert_eq(245, $bd['bundle']);
    assert_eq(6283, $bd['goods']);
    assert_eq(299, $bd['delivery']);
    assert_eq(6582, $bd['total']);
    assert_eq(1097, $bd['tax']);
});

test('money formatting', function () {
    assert_eq('Rs 12,000.00', fmt(1200000, 'PKR'));
    assert_eq('£24.48', fmt(2448, 'GBP'));
    assert_eq('-Rs 1,200.00', fmt(-120000, 'PKR'));
});

test('half-up rounding in whole numbers', function () {
    assert_eq(245, round_div(2448 * 10, 100), '24.48 x 10% = 2.448 -> 2.45');
    assert_eq(297992, round_div(1953500 * 18, 118), '19,535.00 x 18 / 118 = 2,979.915 -> 2,979.92');
    assert_eq(1, round_div(1, 2), 'exactly half rounds up');
});

foreach ([[499999, 'PK', 25000], [500000, 'PK', 15000], [1000000, 'PK', 0], [4999, 'UK', 499], [5000, 'UK', 299], [10000, 'UK', 0]] as [$g, $r, $ch]) {
    test("delivery charge at " . fmt($g, $r === 'PK' ? 'PKR' : 'GBP'), fn() => assert_eq($ch, delivery_charge($g, $r)));
}

foreach ([[4999900, 'Bronze'], [5000000, 'Silver'], [14999900, 'Silver'], [15000000, 'Gold']] as [$spend, $tier]) {
    test('loyalty tier at ' . fmt($spend, 'PKR'), fn() => assert_eq($tier, loyalty_tier($spend)[0]));
}

test('discount cap of 30%', function () {
    $bd = price_cart([line('Heels', 1, 1000000, false, 'Shoes'), line('Tote', 1, 1000000, false, 'Handbags')], 'PK', 10,
        ['kind' => 'percent', 'value' => 25]);
    assert_eq(600000, $bd['discounts']);
    assert_true($bd['capped']);
});

test('order minimum, and payment methods by region', function () {
    $bd = price_cart([line('Scarf', 1, 120000, true, 'Accessories')], 'PK');
    assert_true((bool)preg_grep('/minimum/', check_limits($bd, 'PK')));
    $uk = price_cart([line('Boots', 1, 4080, false, 'Shoes')], 'UK', 0, null, 'card', 37500);
    assert_true((bool)preg_grep('/only available in Pakistan/', check_limits($uk, 'UK', 'cod')));
});

test('order maximum and 5 of one variant', function () {
    $errs = check_limits(price_cart([line('Bridal', 6, 9000000, false, 'Shoes')], 'PK'), 'PK');
    assert_true((bool)preg_grep('/maximum order/', $errs));
    assert_true((bool)preg_grep('/at most 5/', $errs));
});

test('cash on delivery fee and limit', function () {
    $bd = price_cart([line('Boots', 4, 1500000, false, 'Shoes')], 'PK', 0, null, 'cod');
    assert_eq([10000, 6010000], [$bd['cod_fee'], $bd['total']]);
    assert_true((bool)preg_grep('/up to Rs 50,000.00/', check_limits($bd, 'PK', 'cod')));
});

// ------------------------------------------------------------- services
function place(array $skus, string $payment = 'cod'): array
{
    $lines = [];
    foreach ($skus as [$prefix, $qty, $price]) {
        $v = variant($prefix);
        $lines[] = line($v['sku'], $qty, $price, false, 'Shoes', (int)$v['id']);
    }
    $user = ['id' => (int)q_val("SELECT id FROM users WHERE role='handler'"), 'region' => 'PK', 'full_name' => 'Test'];
    return place_order($user, $lines, price_cart($lines, 'PK', 0, null, $payment), $payment, 'addr', 0, null,
        $payment === 'card' ? ['tok', '4242'] : null);
}

test('the last unit goes to the first order placed', function () {
    place([['AC-BELT-01-L', 1, 250000]]);  // only 1 in stock
    assert_throws(BusinessError::class, fn() => place([['AC-BELT-01-L', 1, 250000]]));
    assert_eq([1, 1], stock('AC-BELT-01-L'));
});

test('unconfirmed card order is cancelled after 24 hours', function () {
    $o = place([['SH-FLAT-01-UK4', 1, 420000]], 'card');
    q('UPDATE orders SET placed_at=? WHERE id=?', [ago(25), $o['id']]);
    assert_eq([$o['order_no']], auto_cancel_overdue());
    assert_eq([10, 0], stock('SH-FLAT-01-UK4'));
});

test('bank-transfer order waits 48 hours for confirmation', function () {
    $o = place([['SH-FLAT-01-UK4', 1, 420000]], 'bank');
    q('UPDATE orders SET placed_at=? WHERE id=?', [ago(30), $o['id']]);
    assert_eq([], auto_cancel_overdue(), 'a card order would be cancelled by now');
});

test('order numbers are unique and follow MS-YYYYMMDD-NNNN', function () {
    $nos = [];
    for ($i = 0; $i < 3; $i++) {
        $nos[] = place([['SH-FLAT-01-UK5', 1, 420000]])['order_no'];
    }
    $d = now_dt()->format('Ymd');
    assert_eq(["MS-$d-0001", "MS-$d-0002", "MS-$d-0003"], $nos);
});

test('two handlers cannot both confirm one order', function () {
    $o = place([['SH-BOOT-01-UK6', 1, 1500000]], 'card');
    record_contact($o, 'phone', 'Confirmed', '', 'handler1');
    assert_throws(BusinessError::class, fn() => record_contact($o, 'phone', 'Confirmed', '', 'handler2'));
    assert_eq([7, 0], stock('SH-BOOT-01-UK6'), 'deducted once only');
});

test('cash-on-delivery orders must be confirmed by phone', function () {
    $o = place([['SH-BOOT-01-UK6', 1, 1500000]], 'cod');
    assert_throws(BusinessError::class, fn() => record_contact($o, 'email', 'Confirmed', '', 'handler'));
});

test('no more than three contact attempts', function () {
    $o = place([['SH-BOOT-01-UK6', 1, 1500000]], 'card');
    for ($i = 0; $i < 3; $i++) {
        record_contact($o, 'phone', 'No response', '', 'handler');
    }
    assert_throws(BusinessError::class, fn() => record_contact($o, 'phone', 'No response', '', 'handler'));
});

test('exchange rate over 72 hours old disables UK checkout', function () {
    set_setting('fx_fetched_at', ago(80));
    refresh_rate(function () { throw new NetworkError('offline'); });
    assert_eq(false, current_rate()[1]);
});

test('low-stock alert when an order reserves stock', function () {
    place([['SH-BOOT-01-UK6', 4, 1500000]]);  // 8 -> 4 available
    assert_eq(['Low stock: SH-BOOT-01-UK6-TAN has 4 available'],
        array_column(q_all("SELECT message FROM notifications WHERE audience='staff' AND message LIKE 'Low stock%'"), 'message'));
});

test('only connection failures count as network failures', function () {
    $sql = new PDOException('no such table');
    $sql->errorInfo = ['42S02', 1146, "Table 'orderz' doesn't exist"];
    $down = new PDOException('SQLSTATE[HY000] [2002] Connection refused', 2002);
    assert_eq(false, is_network_failure($sql), 'a programming error goes to the database log');
    assert_eq(true, is_network_failure($down));
    assert_eq(true, is_network_failure(new NetworkError('down')));
});
