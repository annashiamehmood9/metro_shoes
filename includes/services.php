<?php
/*
 * Business services: stock, orders, promo codes, exchange rate, notifications and logging.
 * Every stock change goes through record_movement(), so no movement can skip the history or
 * the low-stock alert.
 */

const STAGES = ['Awaiting confirmation', 'Confirmed', 'Picking and packing', 'Dispatched', 'Out for delivery', 'Delivered'];

const NEXT_STAGES = [  // A11: the only moves allowed from each stage
    'Awaiting confirmation' => ['Confirmed', 'Cancelled'],
    'Confirmed' => ['Picking and packing', 'Cancelled'],
    'Picking and packing' => ['Dispatched', 'Cancelled'],
    'Dispatched' => ['Out for delivery'],
    'Out for delivery' => ['Delivered', 'Not delivered'],
    'Not delivered' => ['Out for delivery', 'Returned to sender'],
    'Delivered' => [], 'Cancelled' => [], 'Returned to sender' => [],
];

const CUSTOMER_TEXT = [
    'Awaiting confirmation' => 'Order received - we will contact you to confirm',
    'Confirmed' => 'Order confirmed', 'Picking and packing' => 'Being prepared', 'Dispatched' => 'Dispatched',
    'Out for delivery' => 'Out for delivery', 'Delivered' => 'Delivered', 'Not delivered' => 'Delivery attempt failed',
    'Returned to sender' => 'Returned to sender', 'Cancelled' => 'Cancelled',
];

const ROLE_STAGES = [  // A14: which roles may move an order into each stage
    'Confirmed' => ['handler', 'admin'], 'Cancelled' => ['handler', 'admin'],
    'Picking and packing' => ['warehouse', 'admin'], 'Dispatched' => ['warehouse', 'admin'],
    'Out for delivery' => ['warehouse', 'admin'], 'Delivered' => ['warehouse', 'admin'],
    'Not delivered' => ['warehouse', 'admin'], 'Returned to sender' => ['warehouse', 'admin'],
];

const RETURN_CONDITIONS = ['Resellable', 'Worn or damaged', 'Faulty', 'Incorrect item sent'];

function settings_all(): array
{
    $s = [];
    foreach (DEFAULT_SETTINGS as $k => $v) {
        $s[$k] = get_setting($k, $v);
    }
    return $s;
}

// ---------------------------------------------------------------- exchange rate (A4)
const RETRY_MINUTES = 15;  // after a failed refresh, wait before trying the live source again

/** Try the live source. Returns true on success; failures are logged to the local file. */
function refresh_rate(?callable $fetcher = null): bool
{
    try {
        if ($fetcher) {
            $rate = $fetcher();
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 3], 'https' => ['timeout' => 3]]);
            $raw = @file_get_contents(cfg('fx_url'), false, $ctx);
            if ($raw === false) {
                throw new NetworkError('exchange-rate source unreachable');
            }
            $rate = json_decode($raw, true)['rates']['PKR'] ?? null;
            if (!is_numeric($rate)) {
                throw new NetworkError('exchange-rate source returned no PKR rate');
            }
        }
        set_setting('fx_rate', sprintf('%.2f', $rate));
        set_setting('fx_fetched_at', now_str());
        set_setting('fx_source', 'live');
        return true;
    } catch (Throwable $e) {
        write_local_log('WARNING', 'Exchange-rate refresh failed: ' . $e->getMessage());
        return false;
    }
}

/** @return array{0:?int,1:bool,2:?float} [rate in hundredths, usable for UK checkout, age in hours] */
function current_rate(): array
{
    $fetched = get_setting('fx_fetched_at');
    $rate = get_setting('fx_rate');
    if (!$fetched || !$rate) {
        return [null, false, null];
    }
    $age = hours_since($fetched);
    if ($age >= 24) {
        $last = get_setting('fx_last_attempt');
        if (!$last || hours_since($last) * 60 >= RETRY_MINUTES) {
            set_setting('fx_last_attempt', now_str());
            refresh_rate();
            $fetched = get_setting('fx_fetched_at');
            $rate = get_setting('fx_rate');
            $age = hours_since($fetched);
        }
    }
    return [to_minor($rate), $age < 72, round($age, 1)];
}

// ---------------------------------------------------------------- notifications and logging
function notify(?int $user_id, string $message, string $audience = 'customer'): void
{
    foreach ($audience === 'customer' ? ['email', 'sms'] : ['dashboard'] as $ch) {
        q('INSERT INTO notifications(user_id,channel,message,created_at,audience) VALUES(?,?,?,?,?)',
          [$user_id, $ch, $message, now_str(), $audience]);
    }
}

function write_local_log(string $level, string $message, array $context = []): void
{
    $dir = cfg('log_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode(['at' => now_str(), 'level' => $level, 'message' => $message, 'context' => $context],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    @file_put_contents("$dir/diagnostics.log", $line . "\n", FILE_APPEND | LOCK_EX);
}

function cache_user_data(string $key, $data): void
{
    $dir = cfg('cache_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents("$dir/" . preg_replace('/[^A-Za-z0-9_-]/', '', $key) . '.json', json_encode($data));
}

function load_cached(string $key)
{
    $path = cfg('cache_dir') . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $key) . '.json';
    return is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
}

// ---------------------------------------------------------------- stock (A12)
function available(int $variant_id): int
{
    $v = q_one('SELECT on_hand, reserved FROM variants WHERE id=?', [$variant_id]);
    return $v ? (int)$v['on_hand'] - (int)$v['reserved'] : 0;
}

function record_movement(int $variant_id, string $event, int $on_hand, int $reserved, string $actor = 'system',
                         string $reason = '', ?string $order_no = null): void
{
    q('INSERT INTO stock_history(variant_id,created_at,actor,event,on_hand_change,reserved_change,reason,order_no)
       VALUES(?,?,?,?,?,?,?,?)', [$variant_id, now_str(), $actor, $event, $on_hand, $reserved, $reason, $order_no]);
    $low = (int)get_setting('low_stock', '5');
    $avail = available($variant_id);
    if ($on_hand - $reserved < 0 && $avail <= $low) {  // only when availability falls
        $sku = q_val('SELECT sku FROM variants WHERE id=?', [$variant_id]);
        notify(null, "Low stock: $sku has $avail available", 'staff');
    }
}

/** Apply a movement to the single stock record and log it. */
function move_stock(int $variant_id, string $event, int $on_hand = 0, int $reserved = 0, string $actor = 'system',
                    string $reason = '', ?string $order_no = null): void
{
    try {
        q('UPDATE variants SET on_hand = on_hand + ?, reserved = reserved + ? WHERE id=?', [$on_hand, $reserved, $variant_id]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) == 4025 || ($e->errorInfo[1] ?? 0) == 3819) {  // CHECK constraint
            throw new BusinessError('Stock cannot go below zero.');
        }
        throw $e;
    }
    record_movement($variant_id, $event, $on_hand, $reserved, $actor, $reason, $order_no);
}

function stock_label(int $avail): string
{
    if ($avail <= 0) {
        return 'Out of stock';
    }
    return $avail <= 5 ? "Only $avail left" : 'In stock';
}

// ---------------------------------------------------------------- promo codes (A6)
function validate_promo(string $code, ?int $user_id, int $full_price_paisa, bool $has_full_price_items = true): array
{
    $row = q_one('SELECT * FROM promo_codes WHERE code=?', [strtoupper(trim($code))]);
    if (!$row) {
        throw new BusinessError('This promo code is not recognised.');
    }
    $today = now_dt()->format('Y-m-d');
    if ($today < $row['starts']) {
        throw new BusinessError('This promo code is not active yet.');
    }
    if ($today > $row['ends']) {
        throw new BusinessError("This promo code expired on {$row['ends']}.");
    }
    if ($row['total_limit'] !== null && (int)$row['used'] >= (int)$row['total_limit']) {
        throw new BusinessError('This promo code has been fully used.');
    }
    if ($user_id && $row['per_customer']) {
        $n = (int)q_val("SELECT COUNT(*) FROM orders WHERE user_id=? AND promo_code=? AND status<>'Cancelled'",
            [$user_id, $row['code']]);
        if ($n >= (int)$row['per_customer']) {
            throw new BusinessError('You have already used this promo code the maximum number of times.');
        }
    }
    if (!$has_full_price_items) {
        throw new BusinessError('Promo codes cannot be used on sale items.');
    }
    if ($full_price_paisa < (int)$row['min_spend_paisa']) {
        throw new BusinessError('This code needs a minimum spend of ' . fmt((int)$row['min_spend_paisa'], 'PKR')
            . ' on full-price items.');
    }
    return $row;
}

// ---------------------------------------------------------------- loyalty
function loyalty_spend(int $user_id): int
{
    $since = now_dt()->modify('-365 days')->format('Y-m-d H:i:s');
    $rows = q_all("SELECT goods, currency, fx_rate_h FROM orders WHERE user_id=? AND status='Delivered' AND placed_at>=?
                   AND id NOT IN (SELECT order_id FROM return_requests WHERE status='Received')", [$user_id, $since]);
    $total = 0;
    foreach ($rows as $r) {  // GBP spend counts at the rate on the order date
        $total += $r['currency'] === 'PKR' ? (int)$r['goods'] : intdiv((int)$r['goods'] * (int)$r['fx_rate_h'], 100);
    }
    return $total;
}

// ---------------------------------------------------------------- orders (A10, A11, A13)
/** MS-YYYYMMDD-NNNN from a per-day counter, inside the order transaction so numbers never clash. */
function next_order_no(): string
{
    $day = now_dt()->format('Ymd');
    q('INSERT INTO order_counters(day, last_no) VALUES(?, LAST_INSERT_ID(1))
       ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)', [$day]);
    $n = (int)db()->lastInsertId();
    return sprintf('MS-%s-%04d', $day, $n);
}

function get_order_by_id(int $id): array
{
    return q_one('SELECT * FROM orders WHERE id=?', [$id]);
}

function log_status(array $order, string $status, string $staff, string $note = ''): void
{
    q('UPDATE orders SET status=? WHERE id=?', [$status, $order['id']]);
    q('INSERT INTO order_status_log(order_id,status,staff,created_at,note) VALUES(?,?,?,?,?)',
      [$order['id'], $status, $staff, now_str(), $note]);
    $msg = "Order {$order['order_no']}: " . (CUSTOMER_TEXT[$status] ?? $status);
    if ($status === 'Dispatched' && $order['tracking_no']) {
        $msg .= " (tracking {$order['tracking_no']})";
    }
    notify((int)$order['user_id'], $msg);
}

/**
 * Create an order and reserve its stock in one transaction. The conditional UPDATE only
 * succeeds while enough stock is free, so when two customers want the last unit the first
 * order placed gets it and the second is refused.
 */
function place_order(array $user, array $lines, array $bd, string $payment, string $address, int $rate_h,
                     ?string $promo_code = null, ?array $card = null): array
{
    [$token, $last4] = $payment === 'card' ? $card : [null, null];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $order_no = next_order_no();
        foreach ($lines as $ln) {
            $st = q('UPDATE variants SET reserved = reserved + ? WHERE id=? AND on_hand - reserved >= ?',
                [$ln['qty'], $ln['variant_id'], $ln['qty']]);
            if ($st->rowCount() === 0) {
                throw new BusinessError("Sorry, {$ln['name']} is no longer available in that quantity.");
            }
            record_movement((int)$ln['variant_id'], 'Order placed', 0, (int)$ln['qty'], 'system', 'Reserved', $order_no);
        }
        q('INSERT INTO orders(order_no,user_id,region,currency,fx_rate_h,status,payment_method,payment_token,card_last4,promo_code,
           address,goods,discounts,delivery,cod_fee,total,tax,placed_at,paid_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$order_no, $user['id'], $user['region'], $bd['currency'], $rate_h, 'Awaiting confirmation', $payment, $token, $last4,
           $promo_code, $address, $bd['goods'], $bd['discounts'], $bd['delivery'], $bd['cod_fee'], $bd['total'], $bd['tax'],
           now_str(), $payment === 'card' ? now_str() : null]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($lines as $ln) {
            q('INSERT INTO order_items(order_id,variant_id,name,qty,unit_price,is_sale,category) VALUES(?,?,?,?,?,?,?)',
              [$oid, $ln['variant_id'], $ln['name'], $ln['qty'], $ln['unit_price'], $ln['is_sale'] ? 1 : 0, $ln['category']]);
        }
        if ($promo_code) {
            q('UPDATE promo_codes SET used = used + 1 WHERE code=?', [$promo_code]);
        }
        q('INSERT INTO order_status_log(order_id,status,staff,created_at,note) VALUES(?,?,?,?,?)',
          [$oid, 'Awaiting confirmation', 'system', now_str(), 'Order placed']);
        notify((int)$user['id'], "Order $order_no: " . CUSTOMER_TEXT['Awaiting confirmation']);
        notify(null, "New order $order_no from {$user['full_name']} (" . fmt($bd['total'], $bd['currency']) . ')', 'staff');
        $pdo->commit();
        return get_order_by_id($oid);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function in_transaction(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function record_contact(array $order, string $method, string $outcome, string $notes, string $staff): void
{
    in_transaction(function () use ($order, $method, $outcome, $notes, $staff) {
        $order = q_one('SELECT * FROM orders WHERE id=? FOR UPDATE', [$order['id']]);  // fresh status, locked
        if ($order['status'] !== 'Awaiting confirmation') {
            throw new BusinessError('Only orders awaiting confirmation can be confirmed.');
        }
        if (in_array($order['payment_method'], ['cod', 'bank'], true) && $method !== 'phone' && $outcome === 'Confirmed') {
            throw new BusinessError('Cash-on-delivery and bank-transfer orders must be confirmed by phone.');
        }
        $attempts = (int)q_val('SELECT COUNT(*) FROM contact_attempts WHERE order_id=?', [$order['id']]);
        if ($attempts >= 3) {
            throw new BusinessError('Three contact attempts have already been recorded for this order.');
        }
        q('INSERT INTO contact_attempts(order_id,created_at,method,outcome,notes,staff) VALUES(?,?,?,?,?,?)',
          [$order['id'], now_str(), $method, $outcome, $notes, $staff]);
        if ($outcome === 'Confirmed') {
            confirm_order($order, $staff);
        } elseif ($outcome === 'Cancelled by customer') {
            cancel_order($order, $staff, 'Cancelled by customer during confirmation');
        }
    });
}

function confirm_order(array $order, string $staff): void
{
    // guard against two handlers confirming the same order at once
    $st = q("UPDATE orders SET confirmed_at=? WHERE id=? AND status='Awaiting confirmation' AND confirmed_at IS NULL",
        [now_str(), $order['id']]);
    if ($st->rowCount() === 0) {
        throw new BusinessError('This order has already been confirmed by another member of staff.');
    }
    foreach (q_all('SELECT * FROM order_items WHERE order_id=?', [$order['id']]) as $it) {
        move_stock((int)$it['variant_id'], 'Order confirmed', -(int)$it['qty'], -(int)$it['qty'], $staff, 'Deducted', $order['order_no']);
    }
    log_status($order, 'Confirmed', $staff, 'Pick list created');
}

function cancel_order(array $order, string $staff, string $reason): void
{
    $status = $order['status'];
    if (!in_array($status, ['Awaiting confirmation', 'Confirmed', 'Picking and packing'], true)) {
        throw new BusinessError('This order can no longer be cancelled.');
    }
    foreach (q_all('SELECT * FROM order_items WHERE order_id=?', [$order['id']]) as $it) {
        if ($status === 'Awaiting confirmation') {
            move_stock((int)$it['variant_id'], 'Cancelled before confirmation', 0, -(int)$it['qty'], $staff, $reason, $order['order_no']);
        } else {
            move_stock((int)$it['variant_id'], 'Cancelled after confirmation', (int)$it['qty'], 0, $staff, $reason, $order['order_no']);
        }
    }
    log_status($order, 'Cancelled', $staff, $reason . ($order['payment_method'] === 'card' ? '; card refunded in sandbox' : ''));
}

function advance(array $order, string $new_status, string $staff, string $role, ?string $courier = null,
                 ?string $tracking = null, ?string $reason = null): void
{
    in_transaction(function () use ($order, $new_status, $staff, $role, $courier, $tracking, $reason) {
        $order = q_one('SELECT * FROM orders WHERE id=? FOR UPDATE', [$order['id']]);
        if (!in_array($new_status, NEXT_STAGES[$order['status']] ?? [], true)) {
            throw new BusinessError("An order cannot move from {$order['status']} to $new_status.");
        }
        if (!in_array($role, ROLE_STAGES[$new_status] ?? [], true)) {
            throw new BusinessError('Your role is not allowed to make this change.');
        }
        if ($new_status === 'Picking and packing' && $order['payment_method'] === 'bank' && !$order['paid_at']) {
            throw new BusinessError('Record the bank transfer as received before picking this order.');
        }
        switch ($new_status) {
            case 'Cancelled':
                cancel_order($order, $staff, $reason ?: 'Cancelled by staff');
                break;
            case 'Dispatched':
                if ((int)q_val('SELECT COUNT(*) FROM order_items WHERE order_id=? AND picked=0', [$order['id']])) {
                    throw new BusinessError('Every item must be ticked on the pick list before dispatch.');
                }
                if (!$courier || !$tracking) {
                    throw new BusinessError('Courier name and tracking number are required to dispatch.');
                }
                q('UPDATE orders SET courier=?, tracking_no=? WHERE id=?', [$courier, $tracking, $order['id']]);
                log_status(get_order_by_id((int)$order['id']), $new_status, $staff);
                break;
            case 'Not delivered':
                q('UPDATE orders SET failed_attempts = failed_attempts + 1 WHERE id=?', [$order['id']]);
                log_status($order, $new_status, $staff, $reason ?: 'Delivery failed');
                break;
            case 'Out for delivery':
                if ($order['status'] === 'Not delivered' && (int)$order['failed_attempts'] >= 3) {
                    throw new BusinessError('Two further attempts have been made. Mark the order as returned to sender.');
                }
                log_status($order, $new_status, $staff);
                break;
            case 'Returned to sender':
                foreach (q_all('SELECT * FROM order_items WHERE order_id=?', [$order['id']]) as $it) {
                    move_stock((int)$it['variant_id'], 'Returned to sender', (int)$it['qty'], 0, $staff, 'Undeliverable', $order['order_no']);
                }
                log_status($order, $new_status, $staff, $reason ?: 'Undeliverable');
                break;
            case 'Delivered':
                q('UPDATE orders SET delivered_at=? WHERE id=?', [now_str(), $order['id']]);
                $note = '';
                if ($order['payment_method'] === 'cod') {
                    q('UPDATE orders SET paid_at=? WHERE id=?', [now_str(), $order['id']]);
                    $note = 'Cash collected: ' . fmt((int)$order['total'], $order['currency']);
                }
                log_status($order, $new_status, $staff, $note);
                break;
            default:
                log_status($order, $new_status, $staff);
        }
    });
}

function record_bank_payment(array $order, string $staff): void
{
    if ($order['payment_method'] !== 'bank') {
        throw new BusinessError('Only bank-transfer orders need a payment to be recorded.');
    }
    if ($order['paid_at']) {
        throw new BusinessError('Payment has already been recorded for this order.');
    }
    if (!in_array($order['status'], ['Awaiting confirmation', 'Confirmed'], true)) {
        throw new BusinessError('Payment can only be recorded before the order is picked.');
    }
    q('UPDATE orders SET paid_at=? WHERE id=?', [now_str(), $order['id']]);
    q('INSERT INTO order_status_log(order_id,status,staff,created_at,note) VALUES(?,?,?,?,?)',
      [$order['id'], $order['status'], $staff, now_str(), 'Bank transfer received']);
}

function request_return(array $order, ?array $item, string $reason): void
{
    if (!$item) {
        throw new BusinessError('That item is not part of this order.');
    }
    if ($order['status'] !== 'Delivered') {
        throw new BusinessError('Only delivered orders can be returned.');
    }
    if (hours_since($order['delivered_at']) > 14 * 24) {
        throw new BusinessError('The 14-day return window for this order has closed.');
    }
    if (q_one('SELECT 1 FROM return_requests WHERE item_id=?', [$item['id']])) {
        throw new BusinessError('A return has already been requested for this item.');
    }
    $pierced = (int)q_val('SELECT p.pierced FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=?', [$item['variant_id']]);
    if ($pierced) {
        throw new BusinessError('Earrings and other pierced jewellery cannot be returned for hygiene reasons.');
    }
    $refund = $item['is_sale'] ? 'Store credit or exchange' : 'Original payment method';
    q('INSERT INTO return_requests(order_id,item_id,reason,status,refund_type,requested_at) VALUES(?,?,?,?,?,?)',
      [$order['id'], $item['id'], $reason, 'Requested', $refund, now_str()]);
    notify((int)$order['user_id'], "Order {$order['order_no']}: return requested for {$item['name']}");
}

/** A13: record the condition; only resellable items go back into stock; delivery refunded if faulty or incorrect. */
function receive_return(?array $ret, ?string $condition, string $staff): void
{
    if (!$ret) {
        throw new BusinessError('Return not found.');
    }
    if (!in_array($condition, RETURN_CONDITIONS, true)) {
        throw new BusinessError('Please choose the condition of the returned item.');
    }
    in_transaction(function () use ($ret, $condition, $staff) {
        $refund_delivery = in_array($condition, ['Faulty', 'Incorrect item sent'], true) ? 1 : 0;
        $st = q("UPDATE return_requests SET status='Received', item_condition=?, received_at=?, refund_delivery=?
                 WHERE id=? AND status='Requested'", [$condition, now_str(), $refund_delivery, $ret['id']]);
        if ($st->rowCount() === 0) {
            throw new BusinessError('This return has already been received.');
        }
        $item = q_one('SELECT * FROM order_items WHERE id=?', [$ret['item_id']]);
        $order = get_order_by_id((int)$ret['order_id']);
        if ($condition === 'Resellable') {
            move_stock((int)$item['variant_id'], 'Return received', (int)$item['qty'], 0, $staff, 'Resellable', $order['order_no']);
        }
        notify((int)$order['user_id'], "Order {$order['order_no']}: return received, refund by " . strtolower($ret['refund_type'])
            . ($refund_delivery ? ' including the delivery charge' : ''));
    });
}

/** A10 and A9: cancel unconfirmed orders after 24 hours (48 for bank transfer), and unpaid bank transfers after 48 hours. */
function auto_cancel_overdue(): array
{
    $cancelled = [];
    foreach (q_all("SELECT * FROM orders WHERE status='Awaiting confirmation'") as $o) {
        $hours = $o['payment_method'] === 'bank' ? 48 : 24;
        if (hours_since($o['placed_at']) > $hours) {
            in_transaction(fn() => cancel_order($o, 'system', "Not confirmed within $hours hours"));
            $cancelled[] = $o['order_no'];
        }
    }
    foreach (q_all("SELECT * FROM orders WHERE status='Confirmed' AND payment_method='bank' AND paid_at IS NULL") as $o) {
        if (hours_since($o['placed_at']) > 48) {
            in_transaction(fn() => cancel_order($o, 'system', 'Bank transfer not received within 48 hours'));
            $cancelled[] = $o['order_no'];
        }
    }
    return $cancelled;
}

/** Runs auto-cancel at most once a minute on ordinary page requests (and from cron/auto_cancel.php). */
function run_scheduled_jobs(): void
{
    $last = get_setting('auto_cancel_last');
    if ($last && hours_since($last) * 3600 < 60) {
        return;
    }
    set_setting('auto_cancel_last', now_str());
    foreach (auto_cancel_overdue() as $no) {
        write_local_log('INFO', "Order $no cancelled automatically");
    }
}

function time_left(array $order): string
{
    $hours = $order['payment_method'] === 'bank' ? 48 : 24;
    $secs = max(0, (int)round(($hours - hours_since($order['placed_at'])) * 3600));
    return sprintf('%dh %02dm', intdiv($secs, 3600), intdiv($secs % 3600, 60));
}

/** Sandbox gateway: Luhn check, then return [token, last four digits]. Nothing else is kept. */
function fake_gateway_tokenise(string $card_number): array
{
    $digits = array_map('intval', str_split(preg_replace('/\D/', '', $card_number)));
    if (count($digits) < 13) {
        throw new BusinessError('Please enter a valid card number.');
    }
    $sum = 0;
    foreach (array_reverse($digits) as $i => $d) {
        if ($i % 2) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
    }
    if ($sum % 10) {
        throw new BusinessError('The card number failed validation. Use a sandbox test card such as 4242 4242 4242 4242.');
    }
    return ['tok_sandbox_' . bin2hex(random_bytes(8)), implode('', array_slice($digits, -4))];
}

function new_token(): string
{
    return bin2hex(random_bytes(24));
}

/** True when the database or another service could not be reached (logged to the local file, not the database). */
function is_network_failure(Throwable $e): bool
{
    if ($e instanceof NetworkError) {
        return true;
    }
    if ($e instanceof PDOException) {
        $code = (int)($e->errorInfo[1] ?? $e->getCode());
        return in_array($code, [2002, 2003, 2005, 2006, 2013, 1040], true);
    }
    return false;
}
