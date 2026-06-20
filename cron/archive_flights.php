<?php
// ============================================
// АРХИВАЦИЯ РЕЙСОВ
// 1. Сохраняет рейс в архив (archived_flights)
// 2. Удаляет рейс из активных (flights)
// 3. Удаляет места (seats)
// 4. Удаляет связи рейсов с отделами (flight_departments)
// ============================================

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

function archiveExpiredFlights()
{
    $pdo = getDB();
    $archivedCount = 0;

    try {
        $currentDate = getLocalDate();
        $timeThreshold = getLocalTimeThreshold(10);

        $stmt = $pdo->query("
            SELECT f.* 
            FROM flights f
            WHERE f.date < '$currentDate'
               OR (f.date = '$currentDate' AND f.time <= '$timeThreshold')
            ORDER BY f.date ASC, f.time ASC
        ");
        $expiredFlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($expiredFlights as $flight) {
            $stmtSeats = $pdo->prepare("
                SELECT s.*, d.name as dept_name,
                       u.login as booked_by_login
                FROM seats s
                JOIN departments d ON s.department_id = d.id
                LEFT JOIN users u ON s.booked_by = u.id
                WHERE s.flight_id = ?
                ORDER BY s.seat_number
            ");
            $stmtSeats->execute([$flight['id']]);
            $seats = $stmtSeats->fetchAll(PDO::FETCH_ASSOC);

            $stmtDepts = $pdo->prepare("
                SELECT fd.*, d.name as dept_name
                FROM flight_departments fd
                JOIN departments d ON fd.department_id = d.id
                WHERE fd.flight_id = ?
            ");
            $stmtDepts->execute([$flight['id']]);
            $departments = $stmtDepts->fetchAll(PDO::FETCH_ASSOC);

            $stmtArchive = $pdo->prepare("
                INSERT INTO archived_flights (
                    original_id, name, date, time, created_by, created_at, archived_at,
                    seats_data, departments_data
                ) VALUES (?, ?, ?, ?, ?, ?, datetime('now'), ?, ?)
            ");

            $stmtArchive->execute([
                $flight['id'],
                $flight['name'],
                $flight['date'],
                $flight['time'],
                $flight['created_by'],
                $flight['created_at'],
                json_encode($seats, JSON_UNESCAPED_UNICODE),
                json_encode($departments, JSON_UNESCAPED_UNICODE)
            ]);

            $stmtDeleteSeats = $pdo->prepare("DELETE FROM seats WHERE flight_id = ?");
            $stmtDeleteSeats->execute([$flight['id']]);

            $stmtDeleteFD = $pdo->prepare("DELETE FROM flight_departments WHERE flight_id = ?");
            $stmtDeleteFD->execute([$flight['id']]);

            $stmtDelete = $pdo->prepare("DELETE FROM flights WHERE id = ?");
            $stmtDelete->execute([$flight['id']]);

            $archivedCount++;
        }

        return $archivedCount;

    } catch (PDOException $e) {
        error_log("Ошибка архивации: " . $e->getMessage());
        return false;
    }
}

// ===== ЗАПУСК =====
if (php_sapi_name() === 'cli' || basename($_SERVER['PHP_SELF']) === 'archive_flights.php') {
    $count = archiveExpiredFlights();
    if ($count === false) {
        echo "❌ Ошибка при архивации\n";
    } else {
        echo "✅ Архивировано рейсов: $count\n";
        echo "Текущее локальное время: " . getLocalTime() . "\n";
    }
}
?>