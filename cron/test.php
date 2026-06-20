<?php
// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

$pdo = getDB();

echo "=== ДИАГНОСТИКА АРХИВАЦИИ ===\n\n";

// 1. Текущее время
$now = $pdo->query("
    SELECT
        datetime('now') as utc_now,
        datetime('now', 'localtime') as local_now
")->fetch(PDO::FETCH_ASSOC);

echo "1. Время UTC: " . $now['utc_now'] . "\n";
echo "   Локальное время: " . $now['local_now'] . "\n\n";

// 2. Проверяем функции времени
$timeCheck = $pdo->query("
    SELECT
        strftime('%H:%M', 'now', 'localtime') as current_time,
        strftime('%H:%M', 'now', 'localtime', '-10 minutes') as threshold_10min,
        strftime('%H:%M', 'now', 'localtime', '-1 hour') as threshold_1hour
")->fetch(PDO::FETCH_ASSOC);

echo "2. Время сейчас: " . $timeCheck['current_time'] . "\n";
echo "   Порог 10 минут: " . $timeCheck['threshold_10min'] . "\n";
echo "   Порог 1 час: " . $timeCheck['threshold_1hour'] . "\n\n";

// 3. Проверяем рейсы
$stmt = $pdo->query("
    SELECT
        f.id,
        f.name,
        f.date,
        f.time,
        date('now', 'localtime') as today,
        strftime('%H:%M', 'now', 'localtime', '-10 minutes') as threshold_time,
        f.time <= strftime('%H:%M', 'now', 'localtime', '-10 minutes') as time_check_10min,
        f.time <= strftime('%H:%M', 'now', 'localtime', '-1 hour') as time_check_1hour,
        f.date = date('now', 'localtime') as date_check,
        CASE
            WHEN f.date < date('now', 'localtime')
                THEN 'ДОЛЖЕН (дата)'
            WHEN f.date = date('now', 'localtime')
                 AND f.time <= strftime('%H:%M', 'now', 'localtime', '-10 minutes')
                THEN 'ДОЛЖЕН (время 10мин)'
            WHEN f.date = date('now', 'localtime')
                 AND f.time <= strftime('%H:%M', 'now', 'localtime', '-1 hour')
                THEN 'ДОЛЖЕН (время 1час)'
            ELSE 'НЕ ДОЛЖЕН'
        END as status
    FROM flights f
    WHERE f.date >= date('now', 'localtime', '-2 days')
    ORDER BY f.date DESC, f.time DESC
");

$flights = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "3. Рейсы за последние 2 дня:\n";
echo str_repeat("-", 100) . "\n";

printf(
    "%-5s | %-20s | %-12s | %-8s | %-20s | %-10s\n",
    "ID",
    "Название",
    "Дата",
    "Время",
    "Статус",
    "time_check"
);

echo str_repeat("-", 100) . "\n";

foreach ($flights as $flight) {
    printf(
        "%-5s | %-20s | %-12s | %-8s | %-20s | %-10s\n",
        $flight['id'],
        mb_substr($flight['name'], 0, 20),
        $flight['date'],
        $flight['time'],
        $flight['status'],
        $flight['time_check_10min'] ? 'ДА' : 'НЕТ'
    );
}

// 4. Архив
$archived = $pdo->query("
    SELECT COUNT(*) as count
    FROM archived_flights
")->fetch(PDO::FETCH_ASSOC);

echo "\n4. В архиве: " . $archived['count'] . " записей\n";

// 5. Активные рейсы
$active = $pdo->query("
    SELECT COUNT(*) as count
    FROM flights
")->fetch(PDO::FETCH_ASSOC);

echo "5. Активных рейсов: " . $active['count'] . "\n\n";

// 6. Проверка PHP времени
echo "6. PHP время: " . date('Y-m-d H:i:s') . "\n";
echo "   PHP Timezone: " . date_default_timezone_get() . "\n\n";

echo "=== КОНЕЦ ДИАГНОСТИКИ ===\n";