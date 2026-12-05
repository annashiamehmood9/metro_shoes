<?php
/* HTTP tests: real pages through the built-in server, with CSRF protection on (the client sends the token like a browser). */

// ------------------------------------------------------------- storefront
test('storefront pages render', function () {
    $c = new Client();
    assert_contains('New in', $c->get('/')->body);
    $c->get('/category.php?name=Shoes');
    assert_eq(6, substr_count($c->body, '<div class="product_card">'), 'six shoes listed');
    $c->get('/product.php?code=SH-HEEL-01');
    assert_contains('Size guide', $c->body);
    assert_contains('Only 3 left', $c->body);
    assert_contains('Out of stock', $c->body);
    assert_true((bool)preg_match('/name="variant_id" value="\d+" disabled/', $c->body), 'sold-out size cannot be chosen');
});

test('registration validation messages', function () {
    $c = new Client();
    $c->post('/register.php', ['full_name' => 'A', 'email' => 'bad', 'mobile' => '+92123', 'password' => 'short', 'confirm' => 'x', 'region' => 'PK']);
    foreach (['valid email', 'starting with 3', 'upper case', 'do not match'] as $m) {
        assert_contains($m, $c->body);
    }
});

test('full customer and back-office journey with a return', function () {
    $c = new Client();
    register($c);
    $u = q_one("SELECT id, verify_token FROM users WHERE email='amna@example.com'");
    $c->get('/verify.php?token=' . $u['verify_token']);
    $c->post('/account.php', ['line1' => '12 Mall Road', 'city' => 'Lahore', 'province' => 'Punjab']);
    add_to_cart($c, 'SH-HEEL-01', 'SH-HEEL-01-UK4');
    add_to_cart($c, 'HB-TOTE-01', 'HB-TOTE-01-BRO');
    $c->post('/cart.php', ['action' => 'promo', 'code' => 'SUMMER24']);  // expired
    $addr = (int)q_val('SELECT id FROM addresses');
    $c->post('/checkout.php', ['address_id' => $addr, 'payment' => 'card', 'card_number' => '4242424242424242']);
    assert_contains('has been placed', $c->body);
    $o = q_one('SELECT * FROM orders');
    assert_true(str_starts_with($o['order_no'], 'MS-') && $o['card_last4'] === '4242');
    assert_eq(1930000, (int)$o['total'], '20,500 less the Rs 1,200 bundle, free delivery');
    assert_eq([6, 1], stock('SH-HEEL-01-UK4'));
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    assert_eq([5, 0], stock('SH-HEEL-01-UK4'));
    login($c, 'warehouse@metroshoes.pk');
    assert_contains('cannot move', staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Delivered'])->body);
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Picking and packing']);
    assert_contains('pick list', staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Dispatched', 'courier' => 'TCS', 'tracking' => 'T1'])->body);
    foreach (q_all('SELECT id FROM order_items') as $it) {
        staff_post($c, $o['order_no'], ['action' => 'pick', 'item_id' => $it['id']]);
    }
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Dispatched', 'courier' => 'TCS', 'tracking' => 'T1']);
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Out for delivery']);
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Delivered']);
    assert_eq('Delivered', q_val('SELECT status FROM orders'));
    assert_true((int)q_val('SELECT COUNT(*) FROM notifications WHERE user_id=?', [$u['id']]) >= 12, 'email and SMS at every stage');
    login($c, 'amna@example.com', 'Secret123');
    $item = q_val("SELECT id FROM order_items WHERE name LIKE 'Block%'");
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => $item, 'reason' => 'Too small']);
    login($c, 'warehouse@metroshoes.pk');
    $c->post('/staff/returns.php', ['return_id' => q_val('SELECT id FROM return_requests'), 'condition' => 'Resellable']);
    assert_eq([6, 0], stock('SH-HEEL-01-UK4'), 'resellable return back in stock');
});

test('customer cancels before confirmation and reserved stock is released', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK5', 2]], $addr, null, 'cod');
    assert_eq(3010000, (int)$o['total'], '30,000 goods, free delivery, Rs 100 COD fee');
    assert_eq([4, 2], stock('SH-BOOT-01-UK5'));
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'cancel']);
    assert_eq([4, 0], stock('SH-BOOT-01-UK5'));
});

test('account locks after five failed logins', function () {
    $c = new Client();
    register($c);
    $c->get('/logout.php');
    for ($i = 0; $i < 5; $i++) {
        $c->post('/login.php', ['email' => 'amna@example.com', 'password' => 'Wrong123']);
    }
    assert_contains('locked', $c->post('/login.php', ['email' => 'amna@example.com', 'password' => 'Secret123'])->body);
});

test('internal errors logged to the database, network failures to the local file', function () {
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    $c->get('/staff/simulate.php?kind=internal');
    assert_eq(500, $c->status);
    assert_contains('Reference', $c->body);
    assert_eq(1, (int)q_val('SELECT COUNT(*) FROM error_log'));
    $c->get('/staff/simulate.php?kind=network');
    assert_contains('Simulated network failure', (string)@file_get_contents(cfg('log_dir') . '/diagnostics.log'));
    assert_true(count(glob(cfg('cache_dir') . '/cart_*.json')) > 0, 'cart cached');
});

// ------------------------------------------------------------- security
test('every POST needs the CSRF token', function () {
    $c = new Client();
    $c->post('/login.php', ['email' => 'admin@metroshoes.pk', 'password' => 'Staff1234'], true, false);
    assert_eq(400, $c->status);
    $c->post('/login.php', ['email' => 'admin@metroshoes.pk', 'password' => 'Staff1234'], false);
    assert_eq(302, $c->status, 'accepted with the token');
});

test('staff can only use their own functions', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 2]], $addr);
    $item = q_val('SELECT id FROM order_items WHERE order_id=?', [$o['id']]);
    login($c, 'warehouse@metroshoes.pk');
    assert_eq(403, staff_post($c, $o['order_no'], ['action' => 'amend', 'item_id' => $item, 'qty' => 1])->status);
    assert_eq(403, staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed'])->status);
    assert_eq(403, $c->get('/staff/settings.php')->status);
    login($c, 'handler@metroshoes.pk');
    assert_eq(403, staff_post($c, $o['order_no'], ['action' => 'pick', 'item_id' => $item])->status);
    assert_eq(403, $c->get('/staff/stock.php')->status);
    assert_eq(403, $c->get('/staff/products.php')->status);
    $c->get('/logout.php');
    assert_eq(302, $c->get('/staff/index.php', false)->status, 'customers and guests are sent to log in');
});

test('card numbers are never stored', function () {
    $c = new Client();
    [, $addr] = customer($c);
    buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr);
    foreach (['orders', 'error_log', 'notifications'] as $t) {
        foreach (q_all("SELECT * FROM $t") as $row) {
            assert_not_contains('4242424242424242', json_encode($row), $t);
        }
    }
    assert_eq('4242', q_val('SELECT card_last4 FROM orders'));
});

test('session changes at login', function () {
    $c = new Client();
    $c->get('/login.php');
    $before = $c->session_id();
    login($c, 'admin@metroshoes.pk');
    assert_true($before !== $c->session_id(), 'new session ID after login (stops session fixation)');
});

// ------------------------------------------------------------- accounts and addresses (A2)
test('email must be verified before the first order', function () {
    $c = new Client();
    [, $addr] = customer($c, 'amna@example.com', 'PK', false);
    assert_eq(null, buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr));
    assert_contains('verify your email', $c->body);
});

test('password reset link expires after 30 minutes', function () {
    $c = new Client();
    customer($c);
    $c->get('/logout.php');
    $c->post('/reset.php', ['email' => 'amna@example.com']);
    $u = q_one("SELECT reset_token, reset_expires FROM users WHERE email='amna@example.com'");
    assert_true(hours_since($u['reset_expires']) * 60 >= -30.1, 'expires within 30 minutes');
    q("UPDATE users SET reset_expires=? WHERE email='amna@example.com'", [now_dt()->modify('-1 minute')->format('Y-m-d H:i:s')]);
    assert_contains('expired', $c->get('/reset.php?token=' . $u['reset_token'])->body);
});

test('address rules: UK postcode, Pakistan province, at most five', function () {
    $c = new Client();
    customer($c, 'uk@example.com', 'UK');
    assert_contains('valid UK postcode', $c->post('/account.php', ['line1' => '2 High Street', 'city' => 'Leeds', 'postcode' => 'NOT A CODE'])->body);
    $c->get('/logout.php');
    customer($c, 'pk@example.com');
    assert_contains('choose a province', $c->post('/account.php', ['line1' => '7 Canal Road', 'city' => 'Lahore', 'province' => ''])->body);
    for ($i = 0; $i < 4; $i++) {
        $c->post('/account.php', ['line1' => "$i Canal Road", 'city' => 'Lahore', 'province' => 'Punjab']);
    }
    assert_contains('up to 5', $c->post('/account.php', ['line1' => '9 Canal Road', 'city' => 'Lahore', 'province' => 'Punjab'])->body);
});

// ------------------------------------------------------------- cart (A3)
test('guest cart merges into the account cart at login', function () {
    $c = new Client();
    customer($c);
    add_to_cart($c, 'HB-CLUT-01', 'HB-CLUT-01');
    $c->get('/logout.php');
    add_to_cart($c, 'SH-SAND-01', 'SH-SAND-01', 2);
    $c->post('/login.php', ['email' => 'amna@example.com', 'password' => 'Secret123']);
    $c->get('/cart.php');
    assert_contains('Clutch Bag (Black)', $c->body);
    assert_contains('Strappy Sandals (UK 5, Brown)', $c->body);
    assert_true((bool)preg_match('/name="qty" type="number" min="0" max="5" value="2"/', $c->body), 'two sandals');
});

test('cart reduces a quantity and shows a price change', function () {
    $c = new Client();
    add_to_cart($c, 'SH-HEEL-01', 'SH-HEEL-01-UK5', 3);
    $c->get('/cart.php');
    q("UPDATE variants SET on_hand=2 WHERE sku LIKE 'SH-HEEL-01-UK5%'");
    q("UPDATE products SET price_paisa=900000 WHERE code='SH-HEEL-01'");
    $c->get('/cart.php');
    assert_contains('Only 2 of Block Heels', $c->body);
    assert_contains('price of Block Heels', $c->body);
    assert_contains('Rs 9,000.00', $c->body);
});

test('an out-of-stock variant cannot be added', function () {
    $c = new Client();
    assert_contains('out of stock', add_to_cart($c, 'SH-HEEL-01', 'SH-HEEL-01-UK6')->body);
});

// ------------------------------------------------------------- currency (A4)
test('UK checkout reproduces worked example 2', function () {
    $c = new Client();
    [, $addr] = customer($c, 'emily@example.com', 'UK');
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1], ['HB-CLUT-01', 'HB-CLUT-01', 1]], $addr);
    assert_eq(['GBP', 6283, 299, 6582, 1097], [$o['currency'], (int)$o['goods'], (int)$o['delivery'], (int)$o['total'], (int)$o['tax']]);
});

test('the exchange rate is locked for 30 minutes at checkout', function () {
    $c = new Client();
    customer($c, 'emily@example.com', 'UK');
    add_to_cart($c, 'SH-BOOT-01', 'SH-BOOT-01-UK6');
    $c->get('/checkout.php');  // starting checkout locks Rs 375.00
    set_setting('fx_rate', '300.00');
    assert_contains('£40.80', $c->get('/checkout.php')->body, 'still the locked price');
    // move the lock's start back 31 minutes in the stored session
    $file = session_save_path_for_tests() . '/sess_' . $c->session_id();
    $data = file_get_contents($file);
    $old = now_dt()->modify('-31 minutes')->format('Y-m-d H:i:s');
    file_put_contents($file, preg_replace('/s:2:"at";s:19:"[^"]+"/', 's:2:"at";s:19:"' . $old . '"', $data));
    assert_contains('£51.00', $c->get('/checkout.php')->body, 'lock expired, new rate used');
});

test('editing other settings does not refresh an old rate', function () {
    set_setting('fx_fetched_at', ago(80));
    set_setting('fx_last_attempt', now_str());  // the live source was tried just now and failed
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    $vals = [];
    foreach (['fx_rate', 'fx_margin', 'tax_pk', 'tax_uk', 'discount_cap_pct', 'bundle_pct', 'cod_fee', 'cod_limit', 'low_stock'] as $k) {
        $vals[$k] = get_setting($k);
    }
    $vals['tax_pk'] = '17';
    $c->post('/staff/settings.php', $vals);
    assert_eq('17', get_setting('tax_pk'));
    assert_eq(false, current_rate()[1], 'UK checkout stays disabled');
});

test('a down exchange-rate source is retried at most every 15 minutes', function () {
    set_setting('fx_fetched_at', ago(30));
    $c = new Client();
    $c->get('/region.php?code=UK');  // GBP prices need the exchange rate
    foreach (['/', '/category.php?name=Shoes', '/product.php?code=SH-HEEL-01', '/search.php?q=bag'] as $p) {
        $c->get($p);
    }
    $log = (string)@file_get_contents(cfg('log_dir') . '/diagnostics.log');
    assert_eq(1, substr_count($log, 'Exchange-rate refresh failed'));
});

// ------------------------------------------------------------- payment and promo codes (A6, A9)
test('switching payment to cash on delivery shows the fee', function () {
    $c = new Client();
    customer($c);
    add_to_cart($c, 'SH-BOOT-01', 'SH-BOOT-01-UK6');
    $c->get('/checkout.php?payment=cod');
    assert_contains('Cash on delivery fee', $c->body);
    assert_contains('Rs 15,100.00', $c->body);
    assert_contains("window.location.search='?payment='", $c->body, 'the card field is never sent in the URL');
});

test('promo codes are rejected with the specific reason', function () {
    q("INSERT INTO promo_codes(code,kind,value,starts,ends,min_spend_paisa,total_limit,per_customer,used) VALUES('GONE','percent',5,'2026-01-01','2099-01-01',0,1,1,1)");
    $c = new Client();
    add_to_cart($c, 'AC-BELT-01', 'AC-BELT-01-M');
    $r = [];
    foreach (['NOPE', 'SUMMER24', 'GONE', 'WELCOME10'] as $code) {
        $r[$code] = $c->post('/cart.php', ['action' => 'promo', 'code' => $code])->body;
    }
    assert_contains('not recognised', $r['NOPE']);
    assert_contains('expired on 2024-08-31', $r['SUMMER24']);
    assert_contains('fully used', $r['GONE']);
    assert_contains('minimum spend of Rs 3,000.00', $r['WELCOME10'], 'a Rs 2,500 belt is below it');
    $c->post('/cart.php', ['action' => 'update', 'variant_id' => variant('AC-BELT-01-M')['id'], 'qty' => 0]);
    add_to_cart($c, 'AC-SCRF-01', 'AC-SCRF-01', 3);
    assert_contains('cannot be used on sale items', $c->post('/cart.php', ['action' => 'promo', 'code' => 'EID500'])->body);
});

// ------------------------------------------------------------- confirmation and processing (A10, A11)
test('amending during confirmation keeps the promo and recalculates', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-HEEL-01', 'SH-HEEL-01-UK4', 1], ['HB-TOTE-01', 'HB-TOTE-01-BRO', 1], ['SH-FLAT-01', 'SH-FLAT-01-UK4', 1]], $addr, 'WELCOME10');
    assert_eq(2115000, (int)$o['total'], '24,700 less bundle 1,200 and promo 2,350');
    $flats = q_val("SELECT id FROM order_items WHERE name LIKE 'Ballet%'");
    $before = stock('SH-FLAT-01-UK4');
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'amend', 'item_id' => $flats, 'qty' => 0]);
    $o2 = q_one('SELECT discounts, total, tax FROM orders WHERE id=?', [$o['id']]);
    assert_eq([313000, 1737000, 264966], [(int)$o2['discounts'], (int)$o2['total'], (int)$o2['tax']]);
    assert_eq([$before[0], $before[1] - 1], stock('SH-FLAT-01-UK4'), 'reservation released');
});

test('customer cannot cancel once picking has started', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr);
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    login($c, 'warehouse@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Picking and packing']);
    login($c, 'amna@example.com', 'Secret123');
    assert_contains('contact Metro Shoes', $c->post('/order.php?no=' . $o['order_no'], ['action' => 'cancel'])->body);
});

test('cancelling after confirmation restores stock on hand', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 2]], $addr);
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    assert_eq([6, 0], stock('SH-BOOT-01-UK6'));
    login($c, 'amna@example.com', 'Secret123');
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'cancel']);
    assert_eq([8, 0], stock('SH-BOOT-01-UK6'));
});

test('three failed deliveries, then returned to sender', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr);
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    login($c, 'warehouse@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Picking and packing']);
    foreach (q_all('SELECT id FROM order_items WHERE order_id=?', [$o['id']]) as $it) {
        staff_post($c, $o['order_no'], ['action' => 'pick', 'item_id' => $it['id']]);
    }
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Dispatched', 'courier' => 'TCS', 'tracking' => 'T9']);
    for ($i = 0; $i < 3; $i++) {  // the first attempt and two further attempts
        staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Out for delivery']);
        staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Not delivered', 'reason' => 'Customer not home']);
    }
    assert_contains('returned to sender', staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Out for delivery'])->body);
    staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Returned to sender']);
    assert_eq('Returned to sender', q_val('SELECT status FROM orders'));
    assert_eq([8, 0], stock('SH-BOOT-01-UK6'));
});

test('bank transfer must be received before picking and within 48 hours', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr, null, 'bank');
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    login($c, 'warehouse@metroshoes.pk');
    assert_contains('bank transfer as received', staff_post($c, $o['order_no'], ['action' => 'advance', 'to' => 'Picking and packing'])->body);
    q('UPDATE orders SET placed_at=? WHERE id=?', [ago(49), $o['id']]);
    assert_eq([$o['order_no']], auto_cancel_overdue());
    assert_eq([8, 0], stock('SH-BOOT-01-UK6'));
});

// ------------------------------------------------------------- live stock (A12)
test('the product page label follows every stock event', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $label = function () use ($c) {
        preg_match('/UK 6 Tan\s*<span class="stock[^"]*">([^<]+)</', $c->get('/product.php?code=SH-BOOT-01')->body, $m);
        return $m[1] ?? '';
    };
    assert_eq('In stock', $label(), '8 available');
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 3]], $addr);
    assert_eq('Only 5 left', $label(), 'placed: reserved');
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'cancel']);
    assert_eq('In stock', $label(), 'cancelled: released');
    login($c, 'warehouse@metroshoes.pk');
    $c->post('/staff/stock.php', ['variant_id' => variant('SH-BOOT-01-UK6')['id'], 'kind' => 'pos', 'qty' => 8]);
    assert_eq('Out of stock', $label(), 'in-store sale took the rest');
    assert_contains('Only 4 left', $c->get('/category.php?name=Shoes')->body, 'only the UK 5 pairs remain');
});

test('sold-out products are listed last or hidden by the filter', function () {
    q("UPDATE variants SET on_hand=0 WHERE sku LIKE 'SH-FLAT-01%'");
    $c = new Client();
    $body = $c->get('/category.php?name=Shoes')->body;
    assert_true(strrpos($body, 'Ballet Flats') > max(strpos($body, 'Block Heels'), strpos($body, 'Strappy Sandals')));
    assert_not_contains('Ballet Flats', $c->get('/category.php?name=Shoes&instock=1')->body);
});

test('stock cannot go below zero and adjustments need a reason', function () {
    $c = new Client();
    $belt = variant('AC-BELT-01-L');
    login($c, 'warehouse@metroshoes.pk');
    assert_contains('Not enough available stock', $c->post('/staff/stock.php', ['variant_id' => $belt['id'], 'kind' => 'pos', 'qty' => 2])->body);
    login($c, 'admin@metroshoes.pk');
    assert_contains('reason is required', $c->post('/staff/stock.php', ['variant_id' => $belt['id'], 'kind' => 'adjust_down', 'qty' => 1, 'reason' => ''])->body);
    $c->post('/staff/stock.php', ['variant_id' => $belt['id'], 'kind' => 'adjust_down', 'qty' => 1, 'reason' => 'Damaged in store']);
    $h = q_one('SELECT * FROM stock_history ORDER BY id DESC LIMIT 1');
    assert_eq(['Manual adjustment', -1, 'Damaged in store', 'admin@metroshoes.pk'], [$h['event'], (int)$h['on_hand_change'], $h['reason'], $h['actor']]);
});

// ------------------------------------------------------------- returns (A13)
test('a return cannot be requested or received twice', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK6', 1]], $addr);
    to_delivered($c, $o['order_no']);
    login($c, 'amna@example.com', 'Secret123');
    $item = q_val('SELECT id FROM order_items');
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => $item, 'reason' => 'Too small']);
    assert_contains('already been requested', $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => $item, 'reason' => 'Again'])->body);
    login($c, 'warehouse@metroshoes.pk');
    $rid = q_val('SELECT id FROM return_requests');
    $c->post('/staff/returns.php', ['return_id' => $rid, 'condition' => 'Resellable']);
    assert_contains('already been received', $c->post('/staff/returns.php', ['return_id' => $rid, 'condition' => 'Resellable'])->body);
    assert_eq([8, 0], stock('SH-BOOT-01-UK6'), 'back in stock once');
});

test('faulty return refunds delivery and is not restocked', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-SAND-01', 'SH-SAND-01', 1]], $addr);  // Rs 3,900, so delivery was charged
    to_delivered($c, $o['order_no']);
    login($c, 'amna@example.com', 'Secret123');
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => q_val('SELECT id FROM order_items'), 'reason' => 'Strap broke']);
    login($c, 'warehouse@metroshoes.pk');
    $c->post('/staff/returns.php', ['return_id' => q_val('SELECT id FROM return_requests'), 'condition' => 'Faulty']);
    assert_eq(1, (int)q_val('SELECT refund_delivery FROM return_requests'));
    assert_eq([8, 0], stock('SH-SAND-01'));
});

test('pierced jewellery cannot be returned', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['AC-JEWL-01', 'AC-JEWL-01', 1]], $addr);
    to_delivered($c, $o['order_no']);
    login($c, 'amna@example.com', 'Secret123');
    assert_contains('hygiene', $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => q_val('SELECT id FROM order_items'), 'reason' => 'Changed mind'])->body);
});

test('sale items are refunded as store credit', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-SNKR-01', 'SH-SNKR-01-UK5', 1]], $addr);  // sale price Rs 5,400
    to_delivered($c, $o['order_no']);
    login($c, 'amna@example.com', 'Secret123');
    $c->post('/order.php?no=' . $o['order_no'], ['action' => 'return', 'item_id' => q_val('SELECT id FROM order_items'), 'reason' => 'Too big']);
    assert_eq('Store credit or exchange', q_val('SELECT refund_type FROM return_requests'));
});

// ------------------------------------------------------------- administration (A1, A6, A14)
test('admin creates a product and variant, then hides it', function () {
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    $sub = q_val("SELECT id FROM subcategories WHERE name='Backpack'");
    $c->post('/staff/products.php', ['code' => 'HB-BACK-01', 'name' => 'City Backpack', 'subcategory_id' => $sub, 'price' => '6500', 'sale_price' => '', 'colour_family' => 'Black']);
    $c->post('/staff/product_edit.php?code=HB-BACK-01', ['action' => 'variant', 'colour' => 'Black', 'material' => 'Nylon', 'qty' => 4]);
    $c->get('/logout.php');
    $body = $c->get('/category.php?name=Handbags')->body;
    assert_contains('City Backpack', $body);
    assert_contains('Only 4 left', $body);
    login($c, 'admin@metroshoes.pk');
    $c->post('/staff/product_edit.php?code=HB-BACK-01', ['name' => 'City Backpack', 'price' => '6500', 'hidden' => '1']);
    $c->get('/logout.php');
    assert_not_contains('City Backpack', $c->get('/category.php?name=Handbags')->body);
});

test('product code and sale price are validated', function () {
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    assert_contains('Product codes look like', $c->post('/staff/products.php', ['code' => 'bad', 'name' => 'X'])->body);
    $sub = q_val("SELECT id FROM subcategories WHERE name='Tote'");
    assert_contains('sale price must be lower', $c->post('/staff/products.php', ['code' => 'HB-TOTE-02', 'name' => 'Mini Tote', 'subcategory_id' => $sub, 'price' => '5000', 'sale_price' => '6000'])->body);
});

test('admin creates a promo code that customers can use', function () {
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    $today = now_dt();
    $c->post('/staff/promos.php', ['code' => 'RAMZAN15', 'kind' => 'percent', 'value' => '15', 'starts' => $today->format('Y-m-d'),
                                   'ends' => $today->modify('+7 days')->format('Y-m-d'), 'min_spend' => '', 'total_limit' => '', 'per_customer' => '1']);
    $c->get('/logout.php');
    add_to_cart($c, 'SH-SAND-01', 'SH-SAND-01');
    $body = $c->post('/cart.php', ['action' => 'promo', 'code' => 'RAMZAN15'])->body;
    assert_contains('RAMZAN15 applied', $body);
    assert_contains('-Rs 585.00', $body);
});

// ------------------------------------------------------------- recommendations (A15)
test('recommendations follow rule A15', function () {
    $c = new Client();
    $recs = function () use ($c) {
        $body = $c->get('/product.php?code=SH-HEEL-01')->body;
        $part = substr($body, (int)strpos($body, 'You may also like'));
        preg_match_all('/<h3[^>]*><a[^>]*>([^<]+)<\/a>/', $part, $m);
        return $m[1];
    };
    // Rs 8,500 black heels: range Rs 5,950 to Rs 11,050; black clutch before the brown crossbody
    assert_eq(['Clutch Bag', 'Crossbody Bag'], $recs());
    add_to_cart($c, 'HB-CLUT-01', 'HB-CLUT-01');
    assert_eq(['Crossbody Bag'], $recs(), 'not items already in the cart');
});

// ------------------------------------------------------------- reliability
test('database unreachable: friendly page, local log and cached cart', function () {
    $c = new Client();
    add_to_cart($c, 'HB-CLUT-01', 'HB-CLUT-01');
    $down = new TestServer(free_port(), ['METRO_DB_PORT' => '1']);  // same app, database server unreachable
    try {
        $c2 = new Client($down->base);
        $c2->jar = $c->jar;  // same browser
        $c2->get('/category.php?name=Handbags');
    } finally {
        $down->stop();
    }
    assert_eq(500, $c2->status);
    assert_contains('Your cart has been saved', $c2->body);
    $lines = file(cfg('log_dir') . '/diagnostics.log');
    $last = json_decode(end($lines), true);
    assert_contains('Connection refused', $last['message']);
    assert_eq('/category.php?name=Handbags', $last['context']['path']);
    $cart = json_decode((string)file_get_contents(cfg('cache_dir') . '/cart_' . $c->session_id() . '.json'), true);
    assert_eq((int)variant('HB-CLUT-01')['id'], (int)$cart[0]['variant_id']);
});

test('a customer registers, verifies, saves an address and checks out with a promo', function () {
    $c = new Client();
    $c->post('/register.php', ['full_name' => 'Hira Saeed', 'email' => 'hira@example.com', 'mobile' => '+923214567890',
                                'password' => 'Secret123', 'confirm' => 'Secret123', 'region' => 'PK']);
    assert_contains('My account', $c->body);
    preg_match('/href="([^"]*verify\.php\?token=\w+)"/', $c->get('/inbox.php')->body, $m);
    assert_contains('your email is verified', $c->get(html_entity_decode($m[1]))->body);
    $c->post('/account.php', ['line1' => '45 Gulberg III', 'city' => 'Lahore', 'province' => 'Punjab']);
    add_to_cart($c, 'SH-BOOT-01', 'SH-BOOT-01-UK6');
    assert_contains('Promo code WELCOME10 applied.', $c->post('/cart.php', ['action' => 'promo', 'code' => 'WELCOME10'])->body);
    $c->post('/checkout.php', ['address_id' => q_val('SELECT id FROM addresses'), 'payment' => 'card', 'card_number' => '4242 4242 4242 4242']);
    assert_contains('has been placed', $c->body);
    assert_contains('Rs 13,500.00', $c->body, 'Rs 15,000 less 10%, free delivery');
});

test('staff login reaches the dashboard', function () {
    $c = new Client();
    assert_contains('Staff dashboard', login($c, 'handler@metroshoes.pk')->body);
});

// ------------------------------------------------------------- added in the final review: profile, invoice, reorder report, users
test('customer edits their profile, changes password and removes an address', function () {
    $c = new Client();
    [$uid, $addr] = customer($c);
    $c->post('/account.php', ['action' => 'profile', 'full_name' => 'Amna Khan', 'mobile' => '+447700900123']);
    assert_contains('starting with 3', $c->body, 'Pakistan mobile rule still applies');
    $c->post('/account.php', ['action' => 'profile', 'full_name' => 'Amna Khan', 'mobile' => '+92 333 1234567']);
    assert_eq(['Amna Khan', '+923331234567'], array_values(q_one('SELECT full_name, mobile FROM users WHERE id=?', [$uid])));
    $c->post('/account.php', ['action' => 'password', 'current' => 'wrong', 'new_password' => 'NewPass123', 'confirm' => 'NewPass123']);
    assert_contains('current password is not correct', $c->body);
    $c->post('/account.php', ['action' => 'password', 'current' => 'Secret123', 'new_password' => 'weak', 'confirm' => 'weak']);
    assert_contains('upper case', $c->body);
    $c->post('/account.php', ['action' => 'password', 'current' => 'Secret123', 'new_password' => 'NewPass123', 'confirm' => 'NewPass123']);
    assert_contains('password has been changed', $c->body);
    assert_true(password_verify('NewPass123', (string)q_val('SELECT password_hash FROM users WHERE id=?', [$uid])), 'stored hashed');
    assert_contains('Log in', login($c, 'amna@example.com', 'Secret123')->body, 'old password no longer works');
    assert_contains('My account', login($c, 'amna@example.com', 'NewPass123')->get('/account.php')->body);
    $other = new Client();
    customer($other, 'emily@example.com', 'UK');
    $theirs = (int)q_val("SELECT a.id FROM addresses a JOIN users u ON u.id=a.user_id WHERE u.email='emily@example.com'");
    $c->post('/account.php', ['action' => 'delete_address', 'address_id' => $theirs]);
    assert_eq(1, (int)q_val('SELECT COUNT(*) FROM addresses WHERE id=?', [$theirs]), "another customer's address is untouched");
    $c->post('/account.php', ['action' => 'delete_address', 'address_id' => $addr]);
    assert_eq(0, (int)q_val('SELECT COUNT(*) FROM addresses WHERE user_id=?', [$uid]));
});

test('invoice and packing slip are printed after confirmation with the tax included', function () {
    $c = new Client();
    [, $addr] = customer($c);
    $o = buy($c, [['SH-BOOT-01', 'SH-BOOT-01-UK5', 1], ['HB-TOTE-01', 'HB-TOTE-01-BRO', 1]], $addr);  // bundle: Rs 1,200 off the tote
    login($c, 'warehouse@metroshoes.pk');
    $c->get('/staff/print.php?no=' . $o['order_no'] . '&doc=invoice');
    assert_contains('available once the order has been confirmed', $c->body);
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $o['order_no'], ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    assert_contains('Print invoice', $c->body);
    $c->get('/staff/print.php?no=' . $o['order_no'] . '&doc=invoice');
    assert_contains('Invoice', $c->body);
    foreach (['Rs 15,000.00', 'Rs 27,000.00', '-Rs 1,200.00', 'Goods after discounts', 'Rs 25,800.00', 'Sales tax included at 18%'] as $text) {
        assert_contains($text, $c->body);
    }
    assert_contains('Rs 3,935.59', $c->body, '25,800 x 18 / 118 rounded half up');
    login($c, 'warehouse@metroshoes.pk');
    $c->get('/staff/print.php?no=' . $o['order_no'] . '&doc=slip');
    assert_contains('Packing slip', $c->body);
    assert_contains('SH-BOOT-01-UK5-TAN', $c->body);
    assert_contains('HB-TOTE-01-BRO', $c->body);
    assert_not_contains('Rs 25,800.00', $c->body, 'no prices on a card-paid packing slip');
    login($c, 'amna@example.com', 'Secret123');
    $c->get('/staff/print.php?no=' . $o['order_no'] . '&doc=invoice');
    assert_not_contains('Sales tax included', $c->body, 'customers cannot open staff documents');
});

test('reorder report lists every variant at or below the low-stock level', function () {
    $c = new Client();
    login($c, 'warehouse@metroshoes.pk');
    $c->post('/staff/stock.php', ['variant_id' => variant('SH-BOOT-01-UK6')['id'], 'kind' => 'pos', 'qty' => 6, 'reason' => 'Till sale']);
    $c->get('/staff/reorder.php');
    foreach (['SH-HEEL-01-UK6-BLA', 'AC-BELT-01-L-BRO', 'HB-TOTE-01-BRO', 'SH-BOOT-01-UK6-TAN'] as $sku) {
        assert_contains($sku, $c->body);
    }
    assert_not_contains('SH-FLAT-01-UK4-NUD', $c->body, '10 available is above the threshold');
    assert_true(strpos($c->body, 'SH-HEEL-01-UK6-BLA') < strpos($c->body, 'AC-BELT-01-L-BRO'), 'out of stock listed first');
    $c->get('/staff/reorder.php?format=csv');
    assert_true(str_starts_with($c->body, 'SKU,'), 'CSV header');
    assert_true((bool)preg_match('/SH-BOOT-01-UK6-TAN,SH-BOOT-01,"Ankle Boots",Shoes,"UK 6",Tan,2,0,2,6/', $c->body), 'sold in store counted');
    login($c, 'handler@metroshoes.pk');
    $c->get('/staff/reorder.php');
    assert_eq(403, $c->status, 'Order Handlers cannot open the reorder report');
});

test('administrator creates staff, changes a role and unlocks an account', function () {
    $c = new Client();
    login($c, 'admin@metroshoes.pk');
    $c->post('/staff/users.php', ['action' => 'create', 'full_name' => 'Sana Malik', 'email' => 'sana@metroshoes.pk',
                                  'mobile' => '+923009998877', 'role' => 'handler', 'password' => 'weak']);
    assert_contains('upper case', $c->body);
    $c->post('/staff/users.php', ['action' => 'create', 'full_name' => 'Sana Malik', 'email' => 'sana@metroshoes.pk',
                                  'mobile' => '+923009998877', 'role' => 'handler', 'password' => 'Temp1234x']);
    assert_contains('Staff account created', $c->body);
    $sana = q_one("SELECT * FROM users WHERE email='sana@metroshoes.pk'");
    assert_eq('handler', $sana['role']);
    assert_true(password_verify('Temp1234x', $sana['password_hash']), 'stored hashed');
    $s = new Client();
    assert_contains('Staff dashboard', login($s, 'sana@metroshoes.pk', 'Temp1234x')->body);
    $s->get('/staff/users.php');
    assert_eq(403, $s->status, 'only administrators manage users');
    $c->post('/staff/users.php', ['action' => 'role', 'user_id' => $sana['id'], 'role' => 'warehouse']);
    assert_eq('warehouse', q_val('SELECT role FROM users WHERE id=?', [$sana['id']]));
    $admin = (int)q_val("SELECT id FROM users WHERE email='admin@metroshoes.pk'");
    $c->post('/staff/users.php', ['action' => 'role', 'user_id' => $admin, 'role' => 'handler']);
    assert_contains('cannot change your own role', $c->body);
    assert_eq('admin', q_val('SELECT role FROM users WHERE id=?', [$admin]));
    $cust = new Client();
    [$uid] = customer($cust);
    $c->post('/staff/users.php', ['action' => 'role', 'user_id' => $uid, 'role' => 'admin']);
    assert_eq('customer', q_val('SELECT role FROM users WHERE id=?', [$uid]), 'a customer cannot be made staff');
    foreach (range(1, 5) as $i) {
        login($cust, 'amna@example.com', 'Wrong1234');
    }
    assert_true(q_val('SELECT locked_until FROM users WHERE id=?', [$uid]) !== null, 'locked after five failures');
    assert_contains('Locked', $c->get('/staff/users.php')->body);
    $c->post('/staff/users.php', ['action' => 'unlock', 'user_id' => $uid]);
    assert_eq(null, q_val('SELECT locked_until FROM users WHERE id=?', [$uid]));
    assert_contains('My account', login($cust, 'amna@example.com', 'Secret123')->get('/account.php')->body);
});
