<?php
/*
 * Demonstration data:   php demo_data.php [--reset]
 *
 * Loads a week of demonstration orders so the staff dashboard, order histories and stock history
 * have something to show. Orders are placed and processed through the real service functions (the
 * same code the pages call), with a simulated clock so the times between stages look like a working
 * week. It is demonstration data, not real trading, and was used for the screenshots in the report.
 * On Windows with XAMPP: C:\xampp\php\php.exe demo_data.php --reset
 */
require __DIR__ . '/includes/bootstrap.php';

$REAL_NOW = now_dt();

function at(int $days_ago, int $hh, int $mm): void
{
    global $REAL_NOW;
    $GLOBALS['SIM_NOW'] = $REAL_NOW->modify("-$days_ago days")->setTime($hh, $mm);
}

function make_customer(string $name, string $email, string $mobile, string $region, string $line1, string $city,
                       ?string $province = null, ?string $postcode = null): array
{
    q('INSERT INTO users(full_name,email,mobile,password_hash,region,email_verified,created_at) VALUES(?,?,?,?,?,1,?)',
      [$name, $email, $mobile, password_hash('Secret123', PASSWORD_DEFAULT), $region, now_str()]);
    $uid = (int)db()->lastInsertId();
    q('INSERT INTO addresses(user_id,line1,city,province,postcode,country) VALUES(?,?,?,?,?,?)',
      [$uid, $line1, $city, $province, $postcode, $region === 'PK' ? 'Pakistan' : 'United Kingdom']);
    return q_one('SELECT * FROM users WHERE id=?', [$uid]);
}

/** Price and place an order exactly as checkout does. */
function demo_order(array $user, array $skus, string $payment = 'card', ?string $promo = null): array
{
    $rate = to_minor(get_setting('fx_rate'));
    $lines = [];
    foreach ($skus as [$sku, $qty]) {
        $v = q_one('SELECT v.*, p.name, p.price_paisa, p.sale_price_paisa, c.name AS category FROM variants v JOIN products p ON p.id=v.product_id
                    JOIN subcategories s ON s.id=p.subcategory_id JOIN categories c ON c.id=s.category_id WHERE v.sku=?', [$sku]);
        $pkr = (int)($v['sale_price_paisa'] ?? $v['price_paisa']);
        $lines[] = ['variant_id' => (int)$v['id'], 'name' => $v['name'] . ' (' . implode(', ', array_filter([$v['size'], $v['colour']])) . ')',
                    'qty' => $qty, 'unit_price' => $user['region'] === 'PK' ? $pkr : to_gbp($pkr, $rate), 'is_sale' => $v['sale_price_paisa'] !== null,
                    'category' => $v['category']];
    }
    [, $pct] = loyalty_tier(loyalty_spend((int)$user['id']));
    $p = $promo ? q_one('SELECT * FROM promo_codes WHERE code=?', [$promo]) : null;
    $bd = price_cart($lines, $user['region'], $pct, $p ? ['kind' => $p['kind'], 'value' => (int)$p['value']] : null, $payment, $rate, settings_all());
    $a = q_one('SELECT * FROM addresses WHERE user_id=?', [$user['id']]);
    $addr = implode(', ', array_filter([$a['line1'], $a['city'], $a['province'], $a['postcode'], $a['country']]));
    return place_order($user, $lines, $bd, $payment, $addr, $user['region'] === 'PK' ? 0 : $rate, $promo,
        $payment === 'card' ? ['tok_sandbox_demo' . strtolower(substr($skus[0][0], -3)), '4242'] : null);
}

function fresh(array $o): array
{
    return get_order_by_id((int)$o['id']);
}

function confirm(array $o, string $method = 'phone'): void
{
    record_contact(fresh($o), $method, 'Confirmed', 'Customer confirmed size and address', 'handler@metroshoes.pk');
}

function move(array $o, string $to, ?string $courier = null, ?string $tracking = null, ?string $reason = null): void
{
    $role = $to === 'Cancelled' ? 'handler' : 'warehouse';
    advance(fresh($o), $to, "$role@metroshoes.pk", $role, $courier, $tracking, $reason);
}

function pick_all(array $o): void
{
    q('UPDATE order_items SET picked=1 WHERE order_id=?', [$o['id']]);
}

function sku_id(string $sku): int
{
    return (int)q_val('SELECT id FROM variants WHERE sku=?', [$sku]);
}

$name = cfg('db_name');
$pdo = new PDO('mysql:host=' . cfg('db_host') . ';port=' . cfg('db_port'), cfg('db_user'), cfg('db_pass'));
if ($pdo->query("SHOW DATABASES LIKE '$name'")->fetch()) {
    if (!in_array('--reset', $argv, true)) {
        exit("The database $name already exists. Run with --reset to replace it with demonstration data.\n");
    }
    $pdo->exec("DROP DATABASE `$name`");
}
db();

at(7, 9, 0);
$amna = make_customer('Amna Riaz', 'amna@example.com', '+923001112233', 'PK', '12 Mall Road', 'Lahore', 'Punjab');
$hira = make_customer('Hira Saeed', 'hira@example.com', '+923214567890', 'PK', '5 Clifton Block 2', 'Karachi', 'Sindh');
$zainab = make_customer('Zainab Ali', 'zainab@example.com', '+923335551234', 'PK', '21 F-7 Markaz', 'Islamabad', 'Islamabad Capital Territory');
$emily = make_customer('Emily Carter', 'emily@example.com', '+447700900123', 'UK', '14 Market Street', 'Manchester', null, 'M1 1PT');

// orders are placed in time order so order numbers run in sequence each day
at(6, 10, 15); $o1 = demo_order($amna, [['HB-TOTE-01-BLA', 1], ['SH-BOOT-01-UK5-TAN', 1]]);
at(5, 11, 0);  $o4 = demo_order($hira, [['SH-SAND-01-UK5-BRO', 1]], 'cod');
at(5, 13, 20); $o2 = demo_order($hira, [['SH-FLAT-01-UK4-NUD', 1], ['AC-WALL-01-BLA', 1]], 'cod');
at(4, 8, 0);   $o7 = demo_order($emily, [['HB-CROS-01-TAN', 1]]);
at(4, 19, 5);  $o3 = demo_order($emily, [['SH-BOOT-01-UK6-TAN', 1], ['HB-CLUT-01-BLA', 1]]);
at(3, 15, 30); $o5 = demo_order($zainab, [['SH-BRID-01-UK5-IVO', 1]], 'bank');
at(2, 20, 10); $o6 = demo_order($amna, [['AC-BELT-01-M-BRO', 1], ['SH-SNKR-01-UK5-WHI', 1]]);
at(1, 14, 0);  $o8 = demo_order($zainab, [['HB-CROS-01-TAN', 1], ['AC-SCRF-01-MUL', 1]]);

// 1. card order delivered, then one item returned in resellable condition
at(6, 11, 40); confirm($o1);
at(5, 9, 30); move($o1, 'Picking and packing');
at(5, 11, 5); pick_all($o1);
at(5, 14, 10); move($o1, 'Dispatched', 'TCS', 'TCS7712045');
at(4, 9, 0); move($o1, 'Out for delivery');
at(4, 15, 30); move($o1, 'Delivered');
at(3, 12, 0);
$boots = q_one("SELECT * FROM order_items WHERE order_id=? AND name LIKE 'Ankle%'", [$o1['id']]);
request_return(fresh($o1), $boots, 'Too small');
at(2, 11, 0); receive_return(q_one('SELECT * FROM return_requests WHERE item_id=?', [$boots['id']]), 'Resellable', 'warehouse@metroshoes.pk');

// 2. cash on delivery, delivered and cash collected
at(5, 16, 5); confirm($o2);
at(4, 10, 0); move($o2, 'Picking and packing');
at(4, 12, 20); pick_all($o2);
at(4, 15, 30); move($o2, 'Dispatched', 'Leopards', 'LP77881');
at(3, 9, 15); move($o2, 'Out for delivery');
at(3, 13, 40); move($o2, 'Delivered');

// 3. UK order in GBP (worked example 2 items), confirmed by email
at(3, 9, 20); confirm($o3, 'email');
at(3, 11, 0); move($o3, 'Picking and packing');
at(3, 14, 30); pick_all($o3);
at(2, 10, 30); move($o3, 'Dispatched', 'DHL Express', 'DHL4410972213');
at(1, 8, 40); move($o3, 'Out for delivery');
at(1, 12, 55); move($o3, 'Delivered');

// 4. three failed delivery attempts, then returned to sender
at(5, 12, 30); confirm($o4);
at(4, 10, 30); move($o4, 'Picking and packing');
at(4, 11, 10); pick_all($o4);
at(4, 16, 0); move($o4, 'Dispatched', 'TCS', 'TCS7712388');
foreach ([[3, 17], [2, 16], [1, 14]] as [$d, $fail]) {
    at($d, 9, 10); move($o4, 'Out for delivery');
    at($d, $fail, 30); move($o4, 'Not delivered', null, null, 'Customer not at home; phone switched off');
}
at(1, 15, 0); move($o4, 'Returned to sender', null, null, 'Three delivery attempts failed');

// 5. bank transfer: confirmed by phone, payment recorded, now out for delivery
at(3, 17, 0); confirm($o5);
at(2, 10, 20); record_bank_payment(fresh($o5), 'handler@metroshoes.pk');
at(2, 11, 0); move($o5, 'Picking and packing');
at(2, 12, 45); pick_all($o5);
at(1, 10, 0); move($o5, 'Dispatched', 'Leopards', 'LP78102');
(int)$REAL_NOW->format('H') >= 10 ? at(0, 9, 30) : at(1, 17, 0);
move($o5, 'Out for delivery');

// 6. cancelled by the customer before confirmation
at(2, 21, 0); in_transaction(fn() => cancel_order(fresh($o6), 'amna@example.com', 'Cancelled by customer online'));

// 7. two attempts with no response, cancelled automatically after 24 hours
at(4, 10, 0); record_contact(fresh($o7), 'email', 'No response', 'Email sent', 'handler@metroshoes.pk');
at(4, 16, 0); record_contact(fresh($o7), 'sms', 'No response', 'SMS sent', 'handler@metroshoes.pk');
at(3, 8, 5); auto_cancel_overdue();

// 8. confirmed yesterday, being picked now
at(1, 15, 10); confirm($o8, 'sms');
$GLOBALS['SIM_NOW'] = $REAL_NOW->modify('-2 hours'); move($o8, 'Picking and packing');

// store sales, a supplier delivery and a damage write-off
at(5, 17, 45); move_stock(sku_id('SH-HEEL-01-UK5-BLA'), 'Sale in store (POS)', -1, 0, 'warehouse@metroshoes.pk', 'Till sale, Liberty Market');
at(2, 9, 0); move_stock(sku_id('SH-FLAT-01-UK5-NUD'), 'Supplier delivery', 6, 0, 'warehouse@metroshoes.pk', 'PO 2231 from supplier');
at(1, 18, 20); move_stock(sku_id('SH-SNKR-01-UK6-WHI'), 'Manual adjustment', -1, 0, 'admin@metroshoes.pk', 'Damaged in store display');

// 9. placed a few minutes ago and waiting for an Order Handler (worked example 1 items)
$GLOBALS['SIM_NOW'] = $REAL_NOW->modify('-12 minutes');
demo_order($amna, [['SH-HEEL-01-UK4-BLA', 1], ['HB-TOTE-01-BRO', 1], ['AC-SCRF-01-MUL', 1]], 'card', 'WELCOME10');
unset($GLOBALS['SIM_NOW']);
set_setting('auto_cancel_last', now_str());
echo "Demonstration data loaded into the $name database.\n";
