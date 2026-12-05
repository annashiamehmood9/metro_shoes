<?php
/* Small helpers used by every page. */

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL inside the application, working both at http://localhost/metro_shoes/ and at a site root. */
function url(string $path = ''): string
{
    return ($GLOBALS['BASE_URL'] ?? '') . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function back(string $fallback = 'index.php'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref && parse_url($ref, PHP_URL_HOST) . (parse_url($ref, PHP_URL_PORT) ? ':' . parse_url($ref, PHP_URL_PORT) : '') === $host) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

function flash(string $message, string $category = 'info'): void
{
    $_SESSION['flashes'][] = [$category, $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $f;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ?? '';
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, $default = '')
{
    return isset($_POST[$key]) && !is_array($_POST[$key]) ? trim((string)$_POST[$key]) : $default;
}

function get(string $key, $default = '')
{
    return isset($_GET[$key]) && !is_array($_GET[$key]) ? trim((string)$_GET[$key]) : $default;
}

/** Whole number from a request value, or null if it is not one. */
function as_int($v): ?int
{
    return (is_string($v) || is_int($v)) && preg_match('/^-?\d+$/', (string)$v) ? (int)$v : null;
}

function render_error(int $status, string $title, string $message): void
{
    while (ob_get_level() > 1) {
        ob_end_clean();
    }
    if (ob_get_level()) {
        ob_clean();
    }
    http_response_code($status);
    page_top($title);
    echo '<div class="card" style="max-width:560px;margin:auto"><h1>' . h($title) . '</h1><p>' . h($message)
        . '</p><a class="btn" href="' . h(url('index.php')) . '">Back to the shop</a></div>';
    page_bottom();
    exit;
}

function not_found(): void
{
    render_error(404, 'Page not found', 'We could not find that page.');
}

function forbidden(): void
{
    render_error(403, 'Not allowed', 'Your role does not have access to this page.');
}

function stock_class(int $avail): string
{
    return $avail <= 0 ? 'out' : ($avail <= 5 ? 'low' : '');
}
