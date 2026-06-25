<?php
// ============================================
// ВСПОМОГАТЕЛЬНЫЕ ФУНКЦИИ
// ============================================

require_once __DIR__ . '/TimeHelper.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../Core/Database.php';

// ============================================
// РОЛИ ПОЛЬЗОВАТЕЛЕЙ
// ============================================


function getDB()
{
    static $pdo = null;

    if ($pdo === null) {
        try {
            $pdo = new \PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(\PDO::ATTR_TIMEOUT, 30);
            $pdo->setAttribute(\PDO::MYSQL_ATTR_INIT_COMMAND, "SET NAMES utf8mb4");

            // ===== MySQL ТОЖЕ UTC+5 =====
            $pdo->exec("SET time_zone = '+05:00'");

        } catch (\PDOException $e) {
            die("Ошибка БД: " . $e->getMessage());
        }
    }

    return $pdo;
}

function isManager()
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'manager';
}

function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

// ============================================
// АВТОМАТИЧЕСКАЯ ОЧИСТКА
// ============================================

// app/Helpers/functions.php - функция cleanupCompletedFlights()

function cleanupCompletedFlights()
{
    $pdo = getDB();
    $deletedCount = 0;

    try {
        // Проверяем существование таблицы archived_flights (MySQL)
        $stmtCheck = $pdo->query("
            SELECT TABLE_NAME 
            FROM information_schema.tables 
            WHERE table_schema = DATABASE() 
            AND table_name = 'archived_flights'
        ");
        $tableExists = $stmtCheck->fetch();

        $currentDate = getLocalDate();
        $timeThreshold = getLocalTimeThreshold(10);

        $stmt = $pdo->query("
            SELECT id FROM flights 
            WHERE date < '$currentDate'
               OR (date = '$currentDate' AND time <= '$timeThreshold')
        ");
        $completedFlights = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($completedFlights as $flightId) {
            if ($tableExists) {
                // ===== ИСПРАВЛЕНО: NOW() вместо datetime('now') =====
                $stmtUpdate = $pdo->prepare("
                    UPDATE archived_flights 
                    SET status = 'completed', updated_at = NOW()
                    WHERE original_id = ?
                ");
                $stmtUpdate->execute([$flightId]);
            }

            $stmtDeleteSeats = $pdo->prepare("DELETE FROM seats WHERE flight_id = ?");
            $stmtDeleteSeats->execute([$flightId]);

            $stmtDeleteFD = $pdo->prepare("DELETE FROM flight_departments WHERE flight_id = ?");
            $stmtDeleteFD->execute([$flightId]);

            $stmtDelete = $pdo->prepare("DELETE FROM flights WHERE id = ?");
            $stmtDelete->execute([$flightId]);

            $deletedCount++;
        }

        return $deletedCount;

    } catch (PDOException $e) {
        error_log("Ошибка очистки: " . $e->getMessage());
        return 0;
    }
}

function autoCleanup()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $lastCleanup = isset($_SESSION['last_cleanup']) ? $_SESSION['last_cleanup'] : 0;
    $currentTime = time();

    if ($currentTime - $lastCleanup > 300) {
        $_SESSION['last_cleanup'] = $currentTime;
        $count = cleanupCompletedFlights();
        if ($count > 0) {
            error_log("Очищено завершённых рейсов: $count");
        }
    }
}

// ============================================
// ПОЛЬЗОВАТЕЛИ
// ============================================

function getUserByLogin($login)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE login = ?");
    $stmt->execute([$login]);
    return $stmt->fetch(\PDO::FETCH_ASSOC);
}

function createUser($login, $password, $full_name = '', $role = 'user', $department_id = null)
{
    $pdo = getDB();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (login, password_hash, full_name, role, department_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$login, $hash, $full_name, $role, $department_id]);
    return $pdo->lastInsertId();
}

function getUserDepartment($userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT d.* FROM departments d
        JOIN users u ON u.department_id = d.id
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch(\PDO::FETCH_ASSOC);
}

function getUserDepartmentId($userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $result = $stmt->fetch(\PDO::FETCH_ASSOC);
    return $result ? $result['department_id'] : null;
}

function getAllDepartments()
{
    $pdo = getDB();
    return $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC);
}

function getDepartmentById($id)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(\PDO::FETCH_ASSOC);
}

function getDepartments()
{
    $pdo = getDB();
    return $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC);
}

// ============================================
// РЕЙСЫ
// ============================================

function createFlight($name, $date, $time, $managerId, $departmentId = null)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO flights (name, date, time, created_by, department_id, created_at) 
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$name, $date, $time, $managerId, $departmentId]);
    $flightId = $pdo->lastInsertId();

    saveFlightToArchive($flightId);

    return $flightId;
}

function getFlights()
{
    $pdo = getDB();
    $currentDate = getLocalDate();
    $timeThreshold = getLocalTimeThreshold(10);

    $stmt = $pdo->query("
        SELECT f.*, u.login as creator 
        FROM flights f 
        JOIN users u ON f.created_by = u.id 
        WHERE f.date > '$currentDate'
           OR (f.date = '$currentDate' AND f.time > '$timeThreshold')
        ORDER BY f.date ASC, f.time ASC
    ");
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getFlight($flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM flights WHERE id = ?");
    $stmt->execute([$flightId]);
    return $stmt->fetch(\PDO::FETCH_ASSOC);
}

function getFlightsCount()
{
    $pdo = getDB();
    $stmt = $pdo->query("SELECT COUNT(*) FROM flights");
    return $stmt->fetchColumn();
}

function getUpcomingFlights($limit = 5)
{
    $pdo = getDB();
    $currentDate = getLocalDate();
    $timeThreshold = getLocalTimeThreshold(10);

    $stmt = $pdo->query("
        SELECT
            f.*,
            u.login as creator,
            (SELECT COUNT(*) FROM seats WHERE flight_id = f.id) as total_seats,
            (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND status = 'booked') as booked_seats,
            (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND status = 'free') as free_seats,
            (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = 999 AND status = 'free') as common_free
        FROM flights f
        JOIN users u ON f.created_by = u.id
        WHERE f.date > '$currentDate'
           OR (f.date = '$currentDate' AND f.time > '$timeThreshold')
        ORDER BY f.date ASC, f.time ASC
        LIMIT $limit
    ");
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

// ============================================
// ОТДЕЛЫ (СВЯЗЬ С РЕЙСАМИ)
// ============================================

function addDepartmentToFlight($flightId, $departmentId, $totalSeats)
{
    $pdo = getDB();

    // Проверяем, есть ли уже запись
    $stmt = $pdo->prepare("SELECT id FROM flight_departments WHERE flight_id = ? AND department_id = ?");
    $stmt->execute([$flightId, $departmentId]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Обновляем
        $stmt = $pdo->prepare("UPDATE flight_departments SET total_seats = ? WHERE flight_id = ? AND department_id = ?");
        $stmt->execute([$totalSeats, $flightId, $departmentId]);
    } else {
        // Создаем
        $stmt = $pdo->prepare("INSERT INTO flight_departments (flight_id, department_id, total_seats) VALUES (?, ?, ?)");
        $stmt->execute([$flightId, $departmentId, $totalSeats]);
    }

    $fdId = $pdo->lastInsertId() ?: $existing['id'];

    // Создаем места
    $seatStmt = $pdo->prepare("INSERT INTO seats (flight_id, department_id, seat_number, status) VALUES (?, ?, ?, 'free')");
    $maxSeat = $pdo->query("SELECT MAX(seat_number) as max FROM seats WHERE flight_id = $flightId")->fetch()['max'] ?? 0;
    for ($i = 1; $i <= $totalSeats; $i++) {
        $seatStmt->execute([$flightId, $departmentId, $maxSeat + $i]);
    }

    saveFlightToArchive($flightId);
    return $fdId;
}

function getFlightDepartments($flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT fd.*, d.name as dept_name 
        FROM flight_departments fd
        JOIN departments d ON fd.department_id = d.id
        WHERE fd.flight_id = ?
        ORDER BY d.name
    ");
    $stmt->execute([$flightId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getTotalSeatsForDepartment($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT total_seats FROM flight_departments WHERE flight_id = ? AND department_id = ?");
    $stmt->execute([$flightId, $departmentId]);
    $result = $stmt->fetch(\PDO::FETCH_ASSOC);
    return $result ? (int) $result['total_seats'] : 0;
}

function getDepartmentBookedCount($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM seats WHERE flight_id = ? AND department_id = ? AND status = 'booked'");
    $stmt->execute([$flightId, $departmentId]);
    return (int) ($stmt->fetch()['count'] ?? 0);
}

function getFreeSeatsByDepartment($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM seats WHERE flight_id = ? AND department_id = ? AND status = 'free' ORDER BY seat_number");
    $stmt->execute([$flightId, $departmentId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getSeatsByDepartment($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM seats WHERE flight_id = ? AND department_id = ? ORDER BY seat_number");
    $stmt->execute([$flightId, $departmentId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getUserBookedSeats($userId, $flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM seats WHERE flight_id = ? AND booked_by = ? AND status = 'booked'");
    $stmt->execute([$flightId, $userId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

// ============================================
// БРОНИРОВАНИЕ
// ============================================

function bookSeat($seatId, $userId, $occupantName, $occupantEmployeeId, $maxRetries = 5)
{
    $pdo = getDB();
    $attempt = 0;

    while ($attempt < $maxRetries) {
        try {
            $stmt = $pdo->prepare("
                UPDATE seats 
                SET status = 'booked', 
                    booked_by = ?, 
                    occupant_name = ?, 
                    occupant_employee_id = ? 
                WHERE id = ? AND status = 'free'
            ");
            $stmt->execute([$userId, $occupantName, $occupantEmployeeId, $seatId]);

            if ($stmt->rowCount() > 0) {
                $stmtFlight = $pdo->prepare("SELECT flight_id FROM seats WHERE id = ?");
                $stmtFlight->execute([$seatId]);
                $flightId = $stmtFlight->fetchColumn();
                if ($flightId) {
                    saveFlightToArchive($flightId);
                }
                return true;
            }
            return false;

        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'database is locked') !== false) {
                $attempt++;
                usleep(200000 * $attempt);
                continue;
            }
            throw $e;
        }
    }
    return false;
}

function releaseUserSeats($userId, $flightId, $maxRetries = 5)
{
    $pdo = getDB();
    $attempt = 0;
    $count = 0;

    while ($attempt < $maxRetries) {
        try {
            $stmt = $pdo->prepare("
                UPDATE seats 
                SET status = 'free', 
                    booked_by = NULL, 
                    occupant_name = NULL, 
                    occupant_employee_id = NULL 
                WHERE flight_id = ? AND booked_by = ? AND status = 'booked'
            ");
            $stmt->execute([$flightId, $userId]);
            $count = $stmt->rowCount();

            if ($count > 0) {
                saveFlightToArchive($flightId);
            }
            return $count;

        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'database is locked') !== false) {
                $attempt++;
                usleep(200000 * $attempt);
                continue;
            }
            throw $e;
        }
    }
    return 0;
}

function getSeatOccupantInfo($seatId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT s.*, 
               d.name as dept_name,
               u.full_name as booked_by_name
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN users u ON s.booked_by = u.id
        WHERE s.id = ?
    ");
    $stmt->execute([$seatId]);
    return $stmt->fetch(\PDO::FETCH_ASSOC);
}

// ============================================
// ПРОВЕРКА БЛОКИРОВКИ РЕЙСА
// ============================================

/**
 * Проверяет, заблокирован ли рейс для редактирования
 * @param string $flightDate Дата рейса (Y-m-d)
 * @param string $flightTime Время рейса (H:i:s или H:i)
 * @param int $hours За сколько часов блокировать (по умолчанию 2)
 * @return bool true - заблокирован (нельзя редактировать), false - можно редактировать
 */
function isFlightLocked($flightDate, $flightTime, $hours = 2)
{
    $flightDateTime = strtotime($flightDate . ' ' . $flightTime);
    $currentTime = time();
    $lockTime = $flightDateTime - ($hours * 3600); // За 2 часа до вылета

    return $currentTime >= $lockTime;
}

/**
 * Получить статус рейса для отображения
 * @param string $flightDate Дата рейса (Y-m-d)
 * @param string $flightTime Время рейса (H:i:s или H:i)
 * @return array ['status' => 'active'|'locked'|'completed', 'label' => 'Активен'|'Скоро вылет'|'Завершён']
 */
function getFlightStatus($flightDate, $flightTime, $status = null)
{
    if ($status === 'cancelled') {
        return ['status' => 'cancelled', 'label' => 'Отменен', 'class' => 'status-cancelled'];
    }

    $flightDateTime = strtotime($flightDate . ' ' . $flightTime);
    $currentTime = time();
    $lockTime = $flightDateTime - (2 * 3600); // За 2 часа до вылета

    if ($currentTime >= $flightDateTime) {
        return ['status' => 'completed', 'label' => 'Завершён', 'class' => 'status-completed'];
    } elseif ($currentTime >= $lockTime) {
        return ['status' => 'locked', 'label' => 'Скоро вылет', 'class' => 'status-locked'];
    } else {
        return ['status' => 'active', 'label' => 'Активен', 'class' => 'status-active'];
    }
}

function getFlightSeats($flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT s.*, d.name as dept_name 
        FROM seats s
        JOIN departments d ON s.department_id = d.id
        WHERE s.flight_id = ?
        ORDER BY s.seat_number
    ");
    $stmt->execute([$flightId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getAvailableSeatsCount($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM seats 
        WHERE flight_id = ? AND department_id = ? AND status = 'free'
    ");
    $stmt->execute([$flightId, $departmentId]);
    $myFree = $stmt->fetch()['count'] ?? 0;

    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM seats 
        WHERE flight_id = ? AND department_id IS NULL AND status = 'free'
    ");
    $stmt->execute([$flightId]);
    $commonFree = $stmt->fetch()['count'] ?? 0;

    return $myFree + $commonFree;
}

function getDepartmentSeatsWithCommon($flightId, $departmentId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT s.*, 
               COALESCE(d.name, 'Общий') as dept_name, 
               d.id as dept_id,
               u.full_name as booked_by_name
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN users u ON s.booked_by = u.id
        WHERE s.flight_id = ? 
          AND (s.department_id = ? OR s.department_id IS NULL)
        ORDER BY s.seat_number
    ");
    $stmt->execute([$flightId, $departmentId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getFlightDeptStats($flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(d.id, 0) as id,
            COALESCE(d.name, 'Общий') as name,
            COUNT(s.id) as total,
            SUM(CASE WHEN s.status = 'free' THEN 1 ELSE 0 END) as free,
            SUM(CASE WHEN s.status = 'booked' THEN 1 ELSE 0 END) as booked
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        WHERE s.flight_id = ?
        GROUP BY d.id, d.name
        ORDER BY CASE WHEN d.id = 999 THEN 1 ELSE 0 END, d.name
    ");
    $stmt->execute([$flightId]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}
// ============================================
// АРХИВ
// ============================================

// app/Helpers/functions.php - функция saveFlightToArchive()

function saveFlightToArchive($flightId)
{
    $pdo = getDB();

    // Проверяем существование таблицы archived_flights (MySQL)
    $stmtCheck = $pdo->query("
        SELECT TABLE_NAME 
        FROM information_schema.tables 
        WHERE table_schema = DATABASE() 
        AND table_name = 'archived_flights'
    ");
    if (!$stmtCheck->fetch()) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT * FROM flights WHERE id = ?");
    $stmt->execute([$flightId]);
    $flight = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$flight)
        return false;

    $stmtSeats = $pdo->prepare("
        SELECT s.*, d.name as dept_name,
               u.full_name as booked_by_name
        FROM seats s
        JOIN departments d ON s.department_id = d.id
        LEFT JOIN users u ON s.booked_by = u.id
        WHERE s.flight_id = ?
        ORDER BY s.seat_number
    ");
    $stmtSeats->execute([$flightId]);
    $seats = $stmtSeats->fetchAll(PDO::FETCH_ASSOC);

    $stmtDepts = $pdo->prepare("
        SELECT fd.*, d.name as dept_name
        FROM flight_departments fd
        JOIN departments d ON fd.department_id = d.id
        WHERE fd.flight_id = ?
    ");
    $stmtDepts->execute([$flightId]);
    $departments = $stmtDepts->fetchAll(PDO::FETCH_ASSOC);

    $status = 'active';
    $currentDate = getLocalDate();
    $currentTime = getLocalTimeOnly();

    if ($flight['date'] < $currentDate || ($flight['date'] == $currentDate && $flight['time'] <= $currentTime)) {
        $status = 'completed';
    }

    $stmtCheck = $pdo->prepare("SELECT id FROM archived_flights WHERE original_id = ?");
    $stmtCheck->execute([$flightId]);
    $exists = $stmtCheck->fetch();

    if ($exists) {
        // ===== ИСПРАВЛЕНО: NOW() вместо datetime('now') =====
        $stmtUpdate = $pdo->prepare("
            UPDATE archived_flights 
            SET name = ?, date = ?, time = ?, 
                updated_at = NOW(),
                status = ?,
                seats_data = ?,
                departments_data = ?
            WHERE original_id = ?
        ");
        $stmtUpdate->execute([
            $flight['name'],
            $flight['date'],
            $flight['time'],
            $status,
            json_encode($seats, JSON_UNESCAPED_UNICODE),
            json_encode($departments, JSON_UNESCAPED_UNICODE),
            $flightId
        ]);
        return $exists['id'];
    } else {
        // ===== ИСПРАВЛЕНО: NOW() вместо datetime('now') =====
        $stmtInsert = $pdo->prepare("
            INSERT INTO archived_flights (
                original_id, name, date, time, created_by, created_at, updated_at,
                status, seats_data, departments_data
            ) VALUES (?, ?, ?, ?, ?, NOW(), NOW(), ?, ?, ?)
        ");
        $stmtInsert->execute([
            $flightId,
            $flight['name'],
            $flight['date'],
            $flight['time'],
            $flight['created_by'],
            $status,
            json_encode($seats, JSON_UNESCAPED_UNICODE),
            json_encode($departments, JSON_UNESCAPED_UNICODE)
        ]);
        return $pdo->lastInsertId();
    }
}

function getArchivedFlights($status = null)
{
    $pdo = getDB();

    // Проверяем существование таблицы archived_flights (MySQL)
    $stmtCheck = $pdo->query("
        SELECT TABLE_NAME 
        FROM information_schema.tables 
        WHERE table_schema = DATABASE() 
        AND table_name = 'archived_flights'
    ");
    if (!$stmtCheck->fetch()) {
        return [];
    }

    $sql = "
        SELECT af.*, u.full_name as creator_name 
        FROM archived_flights af
        JOIN users u ON af.created_by = u.id
    ";

    if ($status) {
        $sql .= " WHERE af.status = ? ORDER BY af.date DESC, af.time DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$status]);
    } else {
        $sql .= " ORDER BY af.date DESC, af.time DESC";
        $stmt = $pdo->query($sql);
    }

    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function getArchivedFlight($id)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT af.*, u.full_name as creator_name 
        FROM archived_flights af
        JOIN users u ON af.created_by = u.id
        WHERE af.id = ?
    ");
    $stmt->execute([$id]);
    $flight = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($flight) {
        $flight['seats_data'] = json_decode($flight['seats_data'], true);
        $flight['departments_data'] = json_decode($flight['departments_data'], true);
    }

    return $flight;
}

function getArchivedFlightsCount()
{
    $pdo = getDB();

    // Проверяем существование таблицы archived_flights (MySQL)
    $stmtCheck = $pdo->query("
        SELECT TABLE_NAME 
        FROM information_schema.tables 
        WHERE table_schema = DATABASE() 
        AND table_name = 'archived_flights'
    ");
    if (!$stmtCheck->fetch()) {
        return 0;
    }

    $stmt = $pdo->query("SELECT COUNT(*) FROM archived_flights");
    return $stmt->fetchColumn();
}

function deleteArchivedFlight($id)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM archived_flights WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}

function getArchivedFlightWithCreator($id)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT af.*, 
               u.full_name as creator_name,
               d.name as creator_dept
        FROM archived_flights af
        JOIN users u ON af.created_by = u.id
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE af.id = ?
    ");
    $stmt->execute([$id]);
    $flight = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($flight) {
        $flight['seats_data'] = json_decode($flight['seats_data'], true);
        $flight['departments_data'] = json_decode($flight['departments_data'], true);
    }

    return $flight;
}

// ============================================
// ЗАПРОСЫ НА МЕСТА (ДОПОЛНИТЕЛЬНЫЕ ФУНКЦИИ)
// ============================================

/**
 * Получить все активные рейсы для выбора в запросе
 */
function getActiveFlightsForRequest()
{
    $pdo = getDB();
    $currentDate = getLocalDate();
    $timeThreshold = getLocalTimeThreshold(10);

    $stmt = $pdo->query("
        SELECT f.*, 
               u.full_name as creator_name,
               d.name as creator_dept,
               (SELECT COUNT(*) FROM seats WHERE flight_id = f.id) as total_seats,
               (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND status = 'free') as free_seats
        FROM flights f
        JOIN users u ON f.created_by = u.id
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE f.date > '$currentDate'
           OR (f.date = '$currentDate' AND f.time > '$timeThreshold')
        ORDER BY f.date ASC, f.time ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Получить места для принятия запроса (только своего отдела, без общих)
 */
function getSeatsForAcceptRequest($flightId, $userDeptId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT s.*, 
               COALESCE(d.name, 'Общий') as dept_name, 
               d.id as dept_id,
               u.full_name as booked_by_name,
               s.occupant_name,
               s.occupant_employee_id
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN users u ON s.booked_by = u.id
        WHERE s.flight_id = ?
          AND s.department_id = ?
          AND s.department_id != 999
        ORDER BY s.seat_number
    ");
    $stmt->execute([$flightId, $userDeptId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Принять запрос и назначить место
 */
/**
 * Принять запрос и назначить место
 */
/**
 * Принять запрос и назначить место
 */
/**
 * Принять запрос и назначить место
 */
function acceptRequestAndAssignSeat($requestId, $seatId, $userId)
{
    $pdo = getDB();

    try {
        $pdo->beginTransaction();

        // Получаем запрос
        $stmt = $pdo->prepare("SELECT * FROM flight_requests WHERE id = ? AND status = 'pending'");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch();

        if (!$request) {
            return ['success' => false, 'error' => 'Запрос не найден или уже обработан'];
        }

        // Получаем отдел пользователя, который принимает
        $userDeptId = getUserDepartmentId($userId);
        if (!$userDeptId) {
            return ['success' => false, 'error' => 'У вас не назначен отдел'];
        }

        // Проверяем, что место существует и принадлежит отделу пользователя
        $stmt = $pdo->prepare("
            SELECT * FROM seats WHERE id = ? AND flight_id = ? AND department_id = ?
        ");
        $stmt->execute([$seatId, $request['flight_id'], $userDeptId]);
        $seat = $stmt->fetch();

        if (!$seat) {
            return ['success' => false, 'error' => 'Место не найдено или недоступно'];
        }

        // Обновляем место
        $stmt = $pdo->prepare("
            UPDATE seats 
            SET status = 'booked',
                booked_by = ?,
                department_id = ?,
                occupant_name = ?,
                occupant_employee_id = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $request['requester_id'],
            $request['requester_dept_id'],
            $request['occupant_name'],
            $request['occupant_employee_id'],
            $seatId
        ]);

        // Обновляем запрос
        $stmt = $pdo->prepare("
            UPDATE flight_requests 
            SET status = 'accepted', 
                accepted_by = ?,
                accepted_seat_id = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$userId, $seatId, $requestId]);

        // ===== УДАЛЯЕМ ВСЕ УВЕДОМЛЕНИЯ ПО ЭТОМУ ЗАПРОСУ У ВСЕХ =====
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE request_id = ?");
        $stmt->execute([$requestId]);

        // ===== СОЗДАЕМ УВЕДОМЛЕНИЕ ТОЛЬКО СОЗДАТЕЛЮ =====
        $flight = getFlight($request['flight_id']);

        createNotification(
            $request['requester_id'],
            $requestId,
            'request_accepted',
            '✅ Ваш запрос на место принят!',
            "Рейс: {$flight['name']} ({$flight['date']} {$flight['time']})\nМесто: {$seat['seat_number']}\nПассажир: {$request['occupant_name']}",
            [
                'flight_id' => $flight['id'],
                'flight_name' => $flight['name'],
                'flight_date' => $flight['date'],
                'flight_time' => $flight['time'],
                'seat_number' => $seat['seat_number'],
                'occupant_name' => $request['occupant_name'],
                'accepted_by' => $userId
            ]
        );

        // Сохраняем в архив
        saveFlightToArchive($request['flight_id']);

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Место успешно назначено!',
            'seat_number' => $seat['seat_number']
        ];

    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => 'Ошибка БД: ' . $e->getMessage()];
    }
}