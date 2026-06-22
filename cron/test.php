<?php
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

echo "=== ВРЕМЯ ===\n";
echo "PHP time: " . getLocalTime() . "\n";
echo "PHP timezone: " . date_default_timezone_get() . "\n";

$pdo = getDB();
$stmt = $pdo->query("SELECT NOW() as mysql_time, @@session.time_zone as mysql_tz");
$result = $stmt->fetch();
echo "MySQL time: " . $result['mysql_time'] . "\n";
echo "MySQL timezone: " . $result['mysql_tz'] . "\n";

echo "\n=== РАЗНИЦА ===\n";
$phpTs = strtotime(getLocalTime());
$mysqlTs = strtotime($result['mysql_time']);
$diff = ($phpTs - $mysqlTs) / 60;
echo "Разница: " . round(abs($diff), 2) . " минут\n";

if (abs($diff) < 1) {
    echo "✅ ВРЕМЯ СИНХРОНИЗИРОВАНО!\n";
} else {
    echo "❌ Время различается на " . round($diff) . " минут\n";
}
?>