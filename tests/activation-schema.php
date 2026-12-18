<?php
// CLI companion to activation-schema.sh; bypass site configs and plugin loading.
if (PHP_SAPI !== 'cli') { exit; }
[$script, $core, $scratch, $mode, $phase] = $argv;
function check(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
check(in_array($mode, ['wp', 'strict'], true) && in_array($phase, ['legacy', 'upgrade', 'fresh'], true), 'unknown case');
$socket = "$scratch/db.sock";
$name = 'fixture_' . $mode . ($phase === 'fresh' ? '_new' : '_old');
if ($phase !== 'upgrade') {
    $connection = new mysqli('localhost', 'root', '', '', 0, $socket);
    $connection->query("CREATE DATABASE $name");
    $connection->close();
}
define('ABSPATH', $core . '/');
$_SERVER['HTTP_HOST'] = 'fixture.example.invalid';
$_SERVER['REQUEST_URI'] = '/';
define('WP_INSTALLING', true);
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_CONTENT_DIR', $scratch);
define('DB_HOST', 'localhost:' . $socket);
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', $name);
define('DB_CHARSET', 'utf8mb4');
$table_prefix = 'wp_';
require ABSPATH . 'wp-settings.php';
require $phase === 'legacy' ? "$scratch/baseline.php" : dirname(__DIR__) . '/includes/class-substack-sync-activator.php';
// Recreate historical rows in WordPress's mode, even for the strict upgrade case.
if ($mode === 'strict' && $phase !== 'legacy') {
    check($wpdb->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'") !== false, 'set mode');
}
$table = $wpdb->prefix . 'substack_sync_log';
$activate = function () use ($wpdb, $table): void {
    global $EZSQL_ERROR;
    $EZSQL_ERROR = [];
    Substack_Sync_Activator::activate();
    foreach ($EZSQL_ERROR as $error) {
        // dbDelta probes a not-yet-created table with DESCRIBE on fresh installs.
        check($error['query'] === "DESCRIBE {$table};" && str_contains($error['error_str'], "doesn't exist"), json_encode($error));
    }
};
$rows = fn() => $wpdb->get_results("SELECT * FROM $table ORDER BY id", ARRAY_A);
$columnInfo = fn() => $wpdb->get_row("SHOW COLUMNS FROM $table LIKE 'error_message'", ARRAY_A);
if ($phase === 'upgrade') {
    $legacyColumn = $columnInfo();
    $before = $rows();
    check(count($before) === 2, 'missing legacy rows');
}
$activate();
if ($phase !== 'upgrade') {
    foreach (['', 'retained error detail'] as $index => $message) {
        $row = ['post_id'=>4+$index, 'substack_guid'=>'fixture-'.$index, 'substack_title'=>'Fixture',
            'sync_date'=>'2026-01-01 00:00:00', 'last_modified'=>'2026-01-01 00:00:00',
            'status'=>$index ? 'error' : 'success', 'retry_count'=>$index, 'error_message'=>$message];
        check($wpdb->replace($table, $row) === 1, 'write explicit error_message');
    }
    $before = $rows();
}
check(array_column($before, 'error_message') === ['', 'retained error detail'], 'log values');
if ($phase !== 'legacy') {
    $activate(); // Idempotency on a populated table, not just successful CREATE.
    check($rows() === $before, 'activation changed existing rows');
    $column = $columnInfo();
    if ($phase === 'upgrade') { check($column === $legacyColumn, 'rewrote legacy column'); }
    check($column['Type'] === 'text' && $column['Null'] === 'NO', 'column contract');
    if ($phase === 'fresh') { check($column['Default'] === null, 'unexpected TEXT default'); }
    echo json_encode(['phase'=>$phase, 'server'=>$wpdb->get_var('SELECT VERSION()'),
        'session_mode'=>$wpdb->get_var('SELECT @@SESSION.sql_mode'), 'rows_verified'=>count($before)]), "\n";
}
