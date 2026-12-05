<?php
/*
 * A10 automatic cancellation, for a scheduled task:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\metro_shoes\cron\auto_cancel.php
 * Windows Task Scheduler (or cron on Linux) can run it every minute. The website also runs the
 * same job at most once a minute while people are using it, and whenever staff open the dashboard.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
foreach (auto_cancel_overdue() as $no) {
    write_local_log('INFO', "Order $no cancelled automatically");
    echo "Cancelled $no\n";
}
set_setting('auto_cancel_last', now_str());
