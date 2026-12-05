<?php
/*
 * A small test framework that needs nothing beyond the PHP in XAMPP (PHPUnit would need Composer).
 * Unit tests call the pricing and service functions directly; HTTP tests drive the real pages
 * through PHP's built-in web server, with CSRF protection switched on, like a browser would.
 */

$GLOBALS['TESTS'] = [];

function test(string $name, callable $fn): void
{
    $GLOBALS['TESTS'][] = [$name, $fn];
}

class AssertionFailed extends Exception {}

function assert_true($cond, string $msg = 'expected true'): void
{
    if (!$cond) {
        throw new AssertionFailed($msg);
    }
}

function assert_eq($expected, $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assert_contains(string $needle, string $haystack, string $msg = ''): void
{
    if (strpos($haystack, $needle) === false) {
        throw new AssertionFailed(($msg ? "$msg: " : '') . "'$needle' not found in the page");
    }
}

function assert_not_contains(string $needle, string $haystack, string $msg = ''): void
{
    if (strpos($haystack, $needle) !== false) {
        throw new AssertionFailed(($msg ? "$msg: " : '') . "'$needle' should not be in the page");
    }
}

function assert_throws(string $class, callable $fn, string $msg = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return;
        }
        throw new AssertionFailed("expected $class, got " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new AssertionFailed($msg ?: "expected $class to be thrown");
}

/** A fresh test database for every test: dropped, then created and seeded again. */
function fresh_db(): void
{
    $name = cfg('db_name');
    $pdo = new PDO('mysql:host=' . cfg('db_host') . ';port=' . cfg('db_port'), cfg('db_user'), cfg('db_pass'));
    $pdo->exec("DROP DATABASE IF EXISTS `$name`");
    db_reset();
    db();
    foreach (glob(cfg('log_dir') . '/*') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob(cfg('cache_dir') . '/*') ?: [] as $f) {
        @unlink($f);
    }
}

// ---------------------------------------------------------------- test web server
class TestServer
{
    public $proc;
    public string $base;

    public function __construct(int $port, array $env = [])
    {
        $cmd = [PHP_BINARY, '-d', 'session.save_path=' . session_save_path_for_tests(), '-S', "127.0.0.1:$port", '-t', APP_DIR];
        $log = sys_get_temp_dir() . "/metro_test_server_$port.log";
        $this->proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, APP_DIR,
            $env ? array_merge(getenv(), $env) : null);
        $this->base = "http://127.0.0.1:$port";
        for ($i = 0; $i < 50; $i++) {
            $s = @fsockopen('127.0.0.1', $port);
            if ($s) {
                fclose($s);
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException("Test server on port $port did not start");
    }

    public function stop(): void
    {
        proc_terminate($this->proc);
    }
}

function session_save_path_for_tests(): string
{
    $dir = sys_get_temp_dir() . '/metro_test_sessions';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    return $dir;
}

function free_port(): int
{
    $s = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($s, false);
    fclose($s);
    return (int)substr($name, strrpos($name, ':') + 1);
}

// ---------------------------------------------------------------- a browser-like HTTP client
class Client
{
    public string $base;
    public string $jar;
    public ?string $token = null;
    public string $body = '';
    public int $status = 0;
    public string $url = '';

    public function __construct(?string $base = null)
    {
        $this->base = $base ?? $GLOBALS['SERVER']->base;
        $this->jar = tempnam(sys_get_temp_dir(), 'jar');
    }

    private function send(string $path, ?array $post, bool $follow): self
    {
        $ch = curl_init((str_starts_with($path, 'http') ? '' : $this->base) . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_COOKIEJAR => $this->jar,
                                CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 20]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $this->body = (string)curl_exec($ch);
        $this->status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $this->url = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if (preg_match('/<meta name="csrf-token" content="([0-9a-f]+)"/', $this->body, $m)) {
            $this->token = $m[1];
        }
        return $this;
    }

    public function get(string $path, bool $follow = true): self
    {
        return $this->send($path, null, $follow);
    }

    /** Post a form. The session's CSRF token is added unless $with_token is false. */
    public function post(string $path, array $data = [], bool $follow = true, bool $with_token = true): self
    {
        if ($with_token) {
            if ($this->token === null) {
                $this->get('/login.php');
            }
            $data['csrf_token'] = $this->token;
        }
        return $this->send($path, $data, $follow);
    }

    public function session_id(): ?string
    {
        foreach (file($this->jar) ?: [] as $line) {
            $f = explode("\t", trim($line));
            if (count($f) === 7 && $f[5] === 'METROSESS') {
                return $f[6];
            }
        }
        return null;
    }
}

// ---------------------------------------------------------------- helpers shared by the HTTP tests
function variant(string $prefix): array
{
    return q_one('SELECT * FROM variants WHERE sku LIKE ? ORDER BY id', [$prefix . '%']);
}

function stock(string $prefix): array
{
    $v = variant($prefix);
    return [(int)$v['on_hand'], (int)$v['reserved']];
}

function login(Client $c, string $email, string $pw = 'Staff1234'): Client
{
    $c->get('/logout.php');
    return $c->post('/login.php', ['email' => $email, 'password' => $pw]);
}

function register(Client $c, string $email = 'amna@example.com', string $region = 'PK', string $mobile = '+923001112233'): Client
{
    return $c->post('/register.php', ['full_name' => 'Amna Riaz', 'email' => $email, 'mobile' => $mobile, 'password' => 'Secret123',
                                      'confirm' => 'Secret123', 'region' => $region]);
}

/** Register a customer with one saved address. Returns [user id, address id]. */
function customer(Client $c, string $email = 'amna@example.com', string $region = 'PK', bool $verify = true): array
{
    register($c, $email, $region, $region === 'PK' ? '+923001112233' : '+447700900123');
    if ($verify) {
        q('UPDATE users SET email_verified=1 WHERE email=?', [$email]);
    }
    if ($region === 'PK') {
        $c->post('/account.php', ['line1' => '12 Mall Road', 'city' => 'Lahore', 'province' => 'Punjab']);
    } else {
        $c->post('/account.php', ['line1' => '1 High Street', 'city' => 'London', 'postcode' => 'SW1A 1AA']);
    }
    $uid = (int)q_val('SELECT id FROM users WHERE email=?', [$email]);
    return [$uid, (int)q_val('SELECT id FROM addresses WHERE user_id=? ORDER BY id', [$uid])];
}

function add_to_cart(Client $c, string $code, string $sku_prefix, int $qty = 1): Client
{
    return $c->post('/cart.php', ['action' => 'add', 'code' => $code, 'variant_id' => variant($sku_prefix)['id'], 'qty' => $qty]);
}

/** Add items, optionally a promo code, and check out. Returns the newest order (or null). */
function buy(Client $c, array $items, int $addr, ?string $promo = null, string $payment = 'card'): ?array
{
    foreach ($items as [$code, $prefix, $qty]) {
        add_to_cart($c, $code, $prefix, $qty);
    }
    if ($promo) {
        $c->post('/cart.php', ['action' => 'promo', 'code' => $promo]);
    }
    $c->post('/checkout.php', ['address_id' => $addr, 'payment' => $payment, 'card_number' => '4242424242424242']);
    return q_one('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
}

function staff_post(Client $c, string $order_no, array $data, bool $follow = true): Client
{
    return $c->post('/staff/order.php?no=' . urlencode($order_no), $data, $follow);
}

function to_delivered(Client $c, string $order_no): void
{
    login($c, 'handler@metroshoes.pk');
    staff_post($c, $order_no, ['action' => 'contact', 'method' => 'phone', 'outcome' => 'Confirmed']);
    login($c, 'warehouse@metroshoes.pk');
    staff_post($c, $order_no, ['action' => 'advance', 'to' => 'Picking and packing']);
    $oid = q_val('SELECT id FROM orders WHERE order_no=?', [$order_no]);
    foreach (q_all('SELECT id FROM order_items WHERE order_id=?', [$oid]) as $it) {
        staff_post($c, $order_no, ['action' => 'pick', 'item_id' => $it['id']]);
    }
    staff_post($c, $order_no, ['action' => 'advance', 'to' => 'Dispatched', 'courier' => 'TCS', 'tracking' => 'TCS1']);
    staff_post($c, $order_no, ['action' => 'advance', 'to' => 'Out for delivery']);
    staff_post($c, $order_no, ['action' => 'advance', 'to' => 'Delivered']);
}

function ago(int $hours): string
{
    return now_dt()->modify("-$hours hours")->format('Y-m-d H:i:s');
}

function line(string $name, int $qty, int $price, bool $sale, string $cat, int $vid = 0): array
{
    return ['name' => $name, 'qty' => $qty, 'unit_price' => $price, 'is_sale' => $sale, 'category' => $cat, 'variant_id' => $vid];
}
