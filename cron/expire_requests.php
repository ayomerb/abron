<?php
// ============================================
// АВТОМАТИЧЕСКОЕ ЗАКРЫТИЕ ИСТЕКШИХ ЗАПРОСОВ
// Запускать через CRON каждые 10 минут
// ============================================

require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../config/config.php';

$count = expireOldRequests();

if ($count === false) {
    echo "❌ Ошибка при обновлении истекших запросов\n";
} else {
    echo "✅ Обновлено истекших запросов: $count\n";
    echo "Текущее время: " . getLocalTime() . "\n";
}