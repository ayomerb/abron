<?php
// ============================================
// ОТЛАДКА: ПРОВЕРКА ЗАПРОСОВ НА МЕСТА
// ============================================

require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../config/config.php';

echo "============================================\n";
echo "ОТЛАДКА СИСТЕМЫ ЗАПРОСОВ МЕСТ\n";
echo "============================================\n\n";

$pdo = getDB();

// ===== 1. ПРОВЕРКА СТРУКТУРЫ ТАБЛИЦ =====
echo "1. ПРОВЕРКА СТРУКТУРЫ ТАБЛИЦ\n";
echo "--------------------------------------------\n";

$tables = ['flight_requests', 'notifications'];
foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("DESCRIBE $table");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        echo "✅ Таблица '$table' существует. Колонки: " . implode(', ', $columns) . "\n";
    } catch (PDOException $e) {
        echo "❌ Таблица '$table' НЕ существует: " . $e->getMessage() . "\n";
    }
}

echo "\n";

// ===== 2. ПРОВЕРКА ЗАПИСЕЙ В flight_requests =====
echo "2. ПРОВЕРКА ЗАПИСЕЙ В flight_requests\n";
echo "--------------------------------------------\n";

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM flight_requests");
    $total = $stmt->fetch()['total'];
    echo "✅ Всего записей в flight_requests: $total\n";

    if ($total > 0) {
        $stmt = $pdo->query("
            SELECT fr.*, 
                   f.name as flight_name,
                   d.name as dept_name,
                   u.full_name as requester_name
            FROM flight_requests fr
            LEFT JOIN flights f ON fr.flight_id = f.id
            LEFT JOIN departments d ON fr.requester_dept_id = d.id
            LEFT JOIN users u ON fr.requester_id = u.id
            LIMIT 5
        ");
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($requests as $r) {
            echo "  - Запрос #{$r['id']}: рейс '{$r['flight_name']}', отдел '{$r['dept_name']}', статус '{$r['status']}'\n";
        }
    }
} catch (PDOException $e) {
    echo "❌ Ошибка при проверке flight_requests: " . $e->getMessage() . "\n";
}

echo "\n";

// ===== 3. ПРОВЕРКА ЗАПИСЕЙ В notifications =====
echo "3. ПРОВЕРКА ЗАПИСЕЙ В notifications\n";
echo "--------------------------------------------\n";

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM notifications");
    $total = $stmt->fetch()['total'];
    echo "✅ Всего записей в notifications: $total\n";

    if ($total > 0) {
        $stmt = $pdo->query("
            SELECT n.*, 
                   u.full_name as user_name,
                   fr.status as request_status
            FROM notifications n
            LEFT JOIN users u ON n.user_id = u.id
            LEFT JOIN flight_requests fr ON n.request_id = fr.id
            LIMIT 5
        ");
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($notifications as $n) {
            echo "  - Уведомление #{$n['id']}: пользователь '{$n['user_name']}', запрос #{$n['request_id']}, тип '{$n['type']}'\n";
        }
    }
} catch (PDOException $e) {
    echo "❌ Ошибка при проверке notifications: " . $e->getMessage() . "\n";
}

echo "\n";

// ===== 4. ПРОВЕРКА АКТИВНЫХ ЗАПРОСОВ =====
echo "4. ПРОВЕРКА АКТИВНЫХ ЗАПРОСОВ (pending)\n";
echo "--------------------------------------------\n";

try {
    $stmt = $pdo->query("
        SELECT fr.*, 
               f.name as flight_name,
               d.name as dept_name,
               u.full_name as requester_name
        FROM flight_requests fr
        LEFT JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        LEFT JOIN users u ON fr.requester_id = u.id
        WHERE fr.status = 'pending'
    ");
    $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $count = count($pending);
    echo "✅ Активных запросов (pending): $count\n";

    foreach ($pending as $p) {
        echo "  - Запрос #{$p['id']}: рейс '{$p['flight_name']}', отдел '{$p['dept_name']}', создатель '{$p['requester_name']}'\n";
        echo "    Пассажир: {$p['occupant_name']}, причина: {$p['reason']}\n";
        echo "    Истекает: {$p['expires_at']}\n";
    }
} catch (PDOException $e) {
    echo "❌ Ошибка при проверке pending: " . $e->getMessage() . "\n";
}

echo "\n";

// ===== 5. ПРОВЕРКА УВЕДОМЛЕНИЙ ДЛЯ ПОЛЬЗОВАТЕЛЯ =====
if (isset($_GET['user_id'])) {
    $userId = (int) $_GET['user_id'];
    echo "5. ПРОВЕРКА УВЕДОМЛЕНИЙ ДЛЯ ПОЛЬЗОВАТЕЛЯ ID: $userId\n";
    echo "--------------------------------------------\n";

    try {
        // Получаем отдел пользователя
        $stmt = $pdo->prepare("SELECT department_id, full_name FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            echo "Пользователь: {$user['full_name']}, отдел ID: {$user['department_id']}\n\n";

            // Уведомления пользователя
            $stmt = $pdo->prepare("
                SELECT n.*, 
                       fr.status as request_status,
                       fr.occupant_name,
                       fr.reason,
                       f.name as flight_name,
                       d.name as dept_name
                FROM notifications n
                LEFT JOIN flight_requests fr ON n.request_id = fr.id
                LEFT JOIN flights f ON fr.flight_id = f.id
                LEFT JOIN departments d ON fr.requester_dept_id = d.id
                WHERE n.user_id = ?
                ORDER BY n.created_at DESC
            ");
            $stmt->execute([$userId]);
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($notifications)) {
                echo "❌ У пользователя нет уведомлений\n";
            } else {
                echo "✅ Найдено уведомлений: " . count($notifications) . "\n";
                foreach ($notifications as $n) {
                    echo "  - #{$n['id']}: {$n['title']}\n";
                    echo "    Статус запроса: {$n['request_status']}, is_read: {$n['is_read']}\n";
                    if ($n['flight_name']) {
                        echo "    Рейс: {$n['flight_name']}, отдел: {$n['dept_name']}\n";
                    }
                    echo "    Создано: {$n['created_at']}\n";
                }
            }

            // Активные запросы для пользователя
            $stmt = $pdo->prepare("
                SELECT fr.*, 
                       f.name as flight_name,
                       d.name as dept_name
                FROM flight_requests fr
                LEFT JOIN flights f ON fr.flight_id = f.id
                LEFT JOIN departments d ON fr.requester_dept_id = d.id
                WHERE fr.status = 'pending'
                  AND fr.requester_id != ?
                  AND fr.requester_dept_id != (
                      SELECT department_id FROM users WHERE id = ?
                  )
                ORDER BY fr.created_at DESC
            ");
            $stmt->execute([$userId, $userId]);
            $activeRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo "\nАктивные запросы от других отделов: " . count($activeRequests) . "\n";
            foreach ($activeRequests as $ar) {
                echo "  - Запрос #{$ar['id']}: рейс '{$ar['flight_name']}', отдел '{$ar['dept_name']}'\n";
                echo "    Пассажир: {$ar['occupant_name']}, причина: {$ar['reason']}\n";
            }

        } else {
            echo "❌ Пользователь с ID $userId не найден\n";
        }
    } catch (PDOException $e) {
        echo "❌ Ошибка: " . $e->getMessage() . "\n";
    }
} else {
    echo "5. ПРОВЕРКА УВЕДОМЛЕНИЙ ДЛЯ ПОЛЬЗОВАТЕЛЯ\n";
    echo "--------------------------------------------\n";
    echo "ℹ️  Чтобы проверить конкретного пользователя, добавь ?user_id=ID\n";
    echo "   Например: debug_requests.php?user_id=2\n";
}

echo "\n";

// ===== 6. ПРОВЕРКА ИСТЕКШИХ ЗАПРОСОВ =====
echo "6. ПРОВЕРКА ИСТЕКШИХ ЗАПРОСОВ\n";
echo "--------------------------------------------\n";

try {
    $stmt = $pdo->query("
        SELECT COUNT(*) as count 
        FROM flight_requests 
        WHERE status = 'expired'
    ");
    $expired = $stmt->fetch()['count'];
    echo "✅ Истекших запросов: $expired\n";
} catch (PDOException $e) {
    echo "❌ Ошибка: " . $e->getMessage() . "\n";
}

echo "\n";

// ===== 7. ПРОВЕРКА ФУНКЦИЙ =====
echo "7. ПРОВЕРКА ФУНКЦИЙ\n";
echo "--------------------------------------------\n";

// Проверяем функцию getActiveRequestsForUser
if (isset($userId)) {
    try {
        $result = getActiveRequestsForUser($userId);
        echo "✅ getActiveRequestsForUser($userId) вернула " . count($result) . " записей\n";
    } catch (Exception $e) {
        echo "❌ Ошибка в getActiveRequestsForUser: " . $e->getMessage() . "\n";
    }

    try {
        $result = getUnreadNotificationsCount($userId);
        echo "✅ getUnreadNotificationsCount($userId) вернула $result\n";
    } catch (Exception $e) {
        echo "❌ Ошибка в getUnreadNotificationsCount: " . $e->getMessage() . "\n";
    }
}

echo "\n";
echo "============================================\n";
echo "ОТЛАДКА ЗАВЕРШЕНА\n";
echo "============================================\n";