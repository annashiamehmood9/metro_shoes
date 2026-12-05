<?php
/*
 * Metro Shoes automated tests.
 *
 *   php tests/run_tests.php        (add -v to list every test)
 *
 * Needs MySQL running (in XAMPP: Control Panel, Start MySQL). The tests use a separate database,
 * metro_shoes_test, which is created and emptied automatically, so your real data is never touched.
 * On Windows with XAMPP: C:\xampp\php\php.exe tests\run_tests.php
 */
$tmp = sys_get_temp_dir();
putenv('METRO_DB_NAME=metro_shoes_test');
putenv("METRO_LOG_DIR=$tmp/metro_test_logs");
putenv("METRO_CACHE_DIR=$tmp/metro_test_cache");
putenv('METRO_FX_URL=http://127.0.0.1:9/');  // the live rate source is never called by the tests

require dirname(__DIR__) . '/includes/bootstrap.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/unit_tests.php';
require __DIR__ . '/http_tests.php';

if (!function_exists('curl_init')) {
    fwrite(STDERR, "The curl extension is needed for the HTTP tests (it is enabled in XAMPP by default).\n");
    exit(1);
}
$verbose = in_array('-v', $argv, true);
$start = microtime(true);
fresh_db();
$GLOBALS['SERVER'] = new TestServer(free_port());
$passed = 0;
$failed = [];
$n = count($GLOBALS['TESTS']);
echo "collected $n tests\n\n";
foreach ($GLOBALS['TESTS'] as $i => [$name, $fn]) {
    fresh_db();
    try {
        $fn();
        $passed++;
        echo $verbose ? sprintf("%-80s PASSED\n", $name) : '.';
    } catch (Throwable $e) {
        $failed[] = [$name, $e];
        echo $verbose ? sprintf("%-80s FAILED\n", $name) : 'F';
    }
    if (!$verbose && ($i + 1) % 60 === 0) {
        echo "\n";
    }
}
$GLOBALS['SERVER']->stop();
echo "\n\n";
foreach ($failed as [$name, $e]) {
    echo "FAILED: $name\n    " . get_class($e) . ': ' . $e->getMessage() . "\n    at " . $e->getFile() . ':' . $e->getLine() . "\n\n";
}
printf("%s %d passed%s in %.2fs %s\n", str_repeat('=', 28), $passed, $failed ? ', ' . count($failed) . ' failed' : '',
    microtime(true) - $start, str_repeat('=', 28));
exit($failed ? 1 : 0);
