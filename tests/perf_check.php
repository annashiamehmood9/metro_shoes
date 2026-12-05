<?php
/*
 * NFR8 performance check: server response times for the main storefront pages.
 *   php tests/perf_check.php [base URL]     default: http://localhost/metro_shoes
 * Real network latency is not included; see the evaluation report.
 */
$base = rtrim($argv[1] ?? 'http://localhost/metro_shoes', '/');
$pages = ['/index.php', '/category.php?name=Shoes', '/product.php?code=SH-HEEL-01', '/search.php?q=bag'];
printf("Server response at %s (30 requests each, after one warm-up)\n", $base);
foreach ($pages as $p) {
    $times = [];
    for ($i = 0; $i <= 30; $i++) {
        $ch = curl_init($base . $p);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $t = microtime(true);
        curl_exec($ch);
        $ms = (microtime(true) - $t) * 1000;
        if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) {
            exit("$p did not return 200. Is the site running?\n");
        }
        curl_close($ch);
        if ($i > 0) {
            $times[] = $ms;
        }
    }
    sort($times);
    $median = ($times[14] + $times[15]) / 2;
    printf("  %-32s median %6.1f ms   worst %6.1f ms\n", $p, $median, max($times));
}
