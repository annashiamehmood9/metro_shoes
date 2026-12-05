<?php
/*
 * Database layer: connection, automatic installation and seed data, settings and clock.
 * On the first request the database, its tables and the sample catalogue are created.
 */

function cfg(string $key)
{
    static $c = null;
    if ($c === null) {
        $c = require dirname(__DIR__) . '/config.php';
    }
    return $c[$key];
}

/** Raised when the database or another service cannot be reached. */
class NetworkError extends RuntimeException {}

/** A business rule was broken. The message is safe to show to the user. */
class BusinessError extends RuntimeException {}

function db(): PDO
{
    if (!empty($GLOBALS['__pdo'])) {
        return $GLOBALS['__pdo'];
    }
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 3,
    ];
    $dsn = 'mysql:host=' . cfg('db_host') . ';port=' . cfg('db_port') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), $opts);
    $name = cfg('db_name');
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$name`");
    $pdo->exec("SET time_zone = '" . now_dt()->format('P') . "'");
    if (!$pdo->query("SHOW TABLES LIKE 'settings'")->fetch()) {
        install_database($pdo);
    } else {
        // databases installed before the product images were added still point at the old .svg drawings
        $pdo->exec("UPDATE products SET image = CONCAT(LEFT(image, CHAR_LENGTH(image) - 4), '.jpg') WHERE image LIKE '__-____-01.svg'");
    }
    $GLOBALS['__pdo'] = $pdo;
    return $pdo;
}

function db_reset(): void
{
    $GLOBALS['__pdo'] = null;
}

/** Run a query with parameters and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

// ---------------------------------------------------------------- clock (demo_data.php can replace it)
function now_dt(): DateTimeImmutable
{
    return $GLOBALS['SIM_NOW'] ?? new DateTimeImmutable('now', new DateTimeZone(cfg('timezone')));
}

function now_str(): string
{
    return now_dt()->format('Y-m-d H:i:s');
}

function hours_since(string $when): float
{
    $t = new DateTimeImmutable($when, new DateTimeZone(cfg('timezone')));
    return (now_dt()->getTimestamp() - $t->getTimestamp()) / 3600;
}

// ---------------------------------------------------------------- settings
function get_setting(string $key, ?string $default = null): ?string
{
    $v = q_val('SELECT setting_value FROM settings WHERE setting_key=?', [$key]);
    return $v === null ? $default : (string)$v;
}

function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings(setting_key, setting_value, updated_at) VALUES(?,?,?)
       ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=VALUES(updated_at)',
      [$key, $value, now_str()]);
}

// ---------------------------------------------------------------- installation and seed data
const CATALOGUE = [
    // code, name, category, sub-category, price (Rs), sale price (Rs), colour family, variants [size, colour, material, qty]
    ['SH-HEEL-01', 'Block Heels', 'Shoes', 'Heels', 8500, null, 'Black',
        [['UK 4', 'Black', null, 6], ['UK 5', 'Black', null, 3], ['UK 6', 'Black', null, 0]]],
    ['SH-BOOT-01', 'Ankle Boots', 'Shoes', 'Boots', 15000, null, 'Brown',
        [['UK 5', 'Tan', null, 4], ['UK 6', 'Tan', null, 8]]],
    ['SH-FLAT-01', 'Ballet Flats', 'Shoes', 'Flats', 4200, null, 'Neutral',
        [['UK 4', 'Nude', null, 10], ['UK 5', 'Nude', null, 12]]],
    ['SH-SNKR-01', 'Court Sneakers', 'Shoes', 'Sneakers', 6800, 5400, 'White',
        [['UK 5', 'White', null, 7], ['UK 6', 'White', null, 2]]],
    ['SH-BRID-01', 'Embellished Bridal Khussa', 'Shoes', 'Bridal/formal', 18500, null, 'Gold',
        [['UK 5', 'Ivory', null, 3]]],
    ['SH-SAND-01', 'Strappy Sandals', 'Shoes', 'Sandals', 3900, null, 'Brown', [['UK 5', 'Brown', null, 9]]],
    ['HB-TOTE-01', 'Leather Tote', 'Handbags', 'Tote', 12000, null, 'Brown',
        [[null, 'Brown', 'Leather', 5], [null, 'Black', 'Leather', 4]]],
    ['HB-CLUT-01', 'Clutch Bag', 'Handbags', 'Clutch', 9000, null, 'Black', [[null, 'Black', 'Satin', 6]]],
    ['HB-CROS-01', 'Crossbody Bag', 'Handbags', 'Crossbody', 7500, null, 'Brown', [[null, 'Tan', 'Faux leather', 8]]],
    ['AC-SCRF-01', 'Printed Scarf', 'Accessories', 'Scarves', 2000, 1200, 'Multi', [[null, 'Multi', null, 15]]],
    ['AC-BELT-01', 'Leather Belt', 'Accessories', 'Belts', 2500, null, 'Brown',
        [['M', 'Brown', null, 6], ['L', 'Brown', null, 1]]],
    ['AC-JEWL-01', 'Pearl Drop Earrings', 'Accessories', 'Jewellery', 1800, null, 'White', [[null, 'Pearl', null, 10]]],
    ['AC-WALL-01', 'Zip Wallet', 'Accessories', 'Wallets', 2900, null, 'Black', [[null, 'Black', null, 11]]],
];

const SUBCATEGORIES = [
    'Shoes' => ['Heels', 'Flats', 'Sandals', 'Sneakers', 'Boots', 'Bridal/formal'],
    'Handbags' => ['Tote', 'Clutch', 'Shoulder', 'Crossbody', 'Backpack'],
    'Accessories' => ['Wallets', 'Belts', 'Sunglasses', 'Scarves', 'Jewellery', 'Shoe care'],
];

function install_database(PDO $pdo): void
{
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/--[^\n]*/', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    $GLOBALS['__pdo'] = $pdo;
    seed_database();
}

function seed_database(): void
{
    $now = now_dt();
    foreach (SUBCATEGORIES as $cat => $subs) {
        q('INSERT INTO categories(name) VALUES(?)', [$cat]);
        $cid = (int)db()->lastInsertId();
        foreach ($subs as $s) {
            q('INSERT INTO subcategories(category_id, name) VALUES(?,?)', [$cid, $s]);
        }
    }
    $n = count(CATALOGUE);
    foreach (CATALOGUE as $i => [$code, $name, $cat, $sub, $price, $sale, $fam, $variants]) {
        $sid = q_val('SELECT s.id FROM subcategories s JOIN categories c ON c.id=s.category_id WHERE c.name=? AND s.name=?',
            [$cat, $sub]);
        $created = $now->modify('-' . ($n - $i) . ' days')->format('Y-m-d H:i:s');
        $pierced = stripos($name, 'earring') !== false ? 1 : 0;  // A13 hygiene rule
        q('INSERT INTO products(code,name,subcategory_id,description,image,price_paisa,sale_price_paisa,colour_family,pierced,created_at)
           VALUES(?,?,?,?,?,?,?,?,?,?)',
          [$code, $name, $sid, "$name from the Metro Shoes " . strtolower($sub) . ' range.', strtolower($code) . '.jpg',
           $price * 100, $sale === null ? null : $sale * 100, $fam, $pierced, $created]);
        $pid = (int)db()->lastInsertId();
        foreach ($variants as [$size, $colour, $material, $qty]) {
            $sku = implode('-', array_filter([$code, str_replace(' ', '', (string)$size), strtoupper(substr($colour, 0, 3))]));
            q('INSERT INTO variants(product_id,sku,size,colour,material,on_hand) VALUES(?,?,?,?,?,?)',
              [$pid, $sku, $size, $colour, $material, $qty]);
            q('INSERT INTO stock_history(variant_id,created_at,actor,event,on_hand_change,reserved_change,reason)
               VALUES(?,?,?,?,?,?,?)', [(int)db()->lastInsertId(), now_str(), 'system', 'Opening stock', $qty, 0, 'Initial stock count']);
        }
    }
    $staff = [['Ayesha Khan', 'handler@metroshoes.pk', 'handler'], ['Bilal Ahmed', 'warehouse@metroshoes.pk', 'warehouse'],
              ['Sara Malik', 'admin@metroshoes.pk', 'admin']];
    foreach ($staff as [$nm, $em, $role]) {
        q('INSERT INTO users(full_name,email,mobile,password_hash,region,role,email_verified,created_at) VALUES(?,?,?,?,?,?,1,?)',
          [$nm, $em, '+923001234567', password_hash('Staff1234', PASSWORD_DEFAULT), 'PK', $role, now_str()]);
    }
    $d = fn(int $days) => $now->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    q('INSERT INTO promo_codes(code,kind,value,starts,ends,min_spend_paisa,total_limit,per_customer) VALUES(?,?,?,?,?,?,?,?)',
      ['WELCOME10', 'percent', 10, $d(-10), $d(60), 300000, 500, 1]);
    q('INSERT INTO promo_codes(code,kind,value,starts,ends,min_spend_paisa,total_limit,per_customer) VALUES(?,?,?,?,?,?,?,?)',
      ['EID500', 'fixed', 50000, $d(-5), $d(20), 500000, 200, 2]);
    q('INSERT INTO promo_codes(code,kind,value,starts,ends,min_spend_paisa,total_limit,per_customer) VALUES(?,?,?,?,?,?,?,?)',
      ['SUMMER24', 'percent', 15, '2024-06-01', '2024-08-31', 0, 100, 1]);
    set_setting('fx_rate', '375.00');
    set_setting('fx_fetched_at', now_str());
    set_setting('fx_source', 'seed');
    foreach (['fx_margin' => '1.02', 'tax_pk' => '18', 'tax_uk' => '20', 'discount_cap_pct' => '30', 'bundle_pct' => '10',
              'cod_fee' => '100.00', 'cod_limit' => '50000.00', 'low_stock' => '5'] as $k => $v) {
        set_setting($k, $v);
    }
}
