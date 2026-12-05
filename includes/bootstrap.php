<?php
/*
 * Loaded at the top of every page: settings, error handling, session, CSRF check, current user.
 */
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__));
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/pricing.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/shop.php';

date_default_timezone_set(cfg('timezone'));

// ---------------------------------------------------------------- graceful failure (general requirements)
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

set_exception_handler('handle_exception');

/**
 * Cache the user's cart, log diagnostics to the database (or to a local file when the database
 * cannot be reached) and show a friendly page with a reference number.
 */
function handle_exception(Throwable $e): void
{
    $ref = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
        exit(1);
    }
    $form = [];
    foreach ($_POST as $k => $v) {
        if (stripos($k, 'password') === false && stripos($k, 'card') === false && $k !== 'csrf_token' && !is_array($v)) {
            $form[$k] = $v;
        }
    }
    $context = ['ref' => $ref, 'path' => $_SERVER['REQUEST_URI'] ?? '', 'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'form' => $form, 'cart' => $_SESSION['cart'] ?? [], 'user' => $_SESSION['uid'] ?? null];
    cache_user_data('cart_' . session_id(), $_SESSION['cart'] ?? []);
    $logged = false;
    if (!is_network_failure($e)) {
        try {
            q('INSERT INTO error_log(created_at,level,route,user_id,message,trace,context) VALUES(?,?,?,?,?,?,?)',
              [now_str(), 'ERROR', substr($context['path'], 0, 255), $context['user'], get_class($e) . ': ' . $e->getMessage(),
               $e->getTraceAsString(), json_encode($context)]);
            $logged = true;
        } catch (Throwable $ignored) {
            // the database refused the log entry, so fall back to the file
        }
    }
    if (!$logged) {
        write_local_log('ERROR', get_class($e) . ': ' . $e->getMessage(),
            $context + ['trace' => $e->getFile() . ':' . $e->getLine()]);
    }
    $GLOBALS['ERROR_PAGE'] = true;
    render_error(500, 'Something went wrong', "Sorry, we hit a problem. Your cart has been saved. Reference $ref.");
}

if (PHP_SAPI === 'cli') {
    return;  // command-line scripts (tests, demo data, cron) stop here
}

// ---------------------------------------------------------------- request set-up
ob_start();
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$file = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
$rel = substr($file, strlen(str_replace('\\', '/', APP_DIR)));
$GLOBALS['BASE_URL'] = rtrim(substr($script, 0, strlen($script) - strlen($rel)), '/');

session_name('METROSESS');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => cfg('https'),
                           'path' => ($GLOBALS['BASE_URL'] ?: '') . '/']);
session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// restore a cart cached after a failure
if (!isset($_SESSION['cart'])) {
    $cached = load_cached('cart_' . session_id());
    $_SESSION['cart'] = is_array($cached) ? $cached : [];
    if ($cached) {
        flash('We restored your shopping cart after a problem on our side.', 'info');
    }
}

// OWASP: every state-changing request must carry the session's CSRF token
if (is_post() && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf_token'] ?? ''))) {
    render_error(400, 'Please try again',
        'Your session has expired or the form was out of date. Please go back, refresh the page and try again.');
}

run_scheduled_jobs();

// ---------------------------------------------------------------- current user and region
function current_user(): ?array
{
    static $loaded = false, $user = null;
    if (!$loaded) {
        $loaded = true;
        if (!empty($_SESSION['uid'])) {
            $user = q_one('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]);
        }
    }
    return $user;
}

function is_customer(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === 'customer';
}

function region(): string
{
    return is_customer() ? current_user()['region'] : ($_SESSION['region'] ?? 'PK');
}

function currency(): string
{
    return region() === 'PK' ? 'PKR' : 'GBP';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('Please log in or register to continue.', 'info');
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    return $u;
}

/** Staff pages: any staff role, or only the roles given (administrators can do everything). */
function require_staff(string ...$roles): array
{
    $u = current_user();
    if (!$u || $u['role'] === 'customer') {
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    if ($roles && !in_array($u['role'], $roles, true) && $u['role'] !== 'admin') {
        forbidden();
    }
    return $u;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u && (in_array($u['role'], $roles, true) || $u['role'] === 'admin');
}
