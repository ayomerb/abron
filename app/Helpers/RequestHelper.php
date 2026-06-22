<?php
// ============================================
// ПОМОЩНИК РАБОТЫ С ЗАПРОСАМИ НА МЕСТА
// ============================================

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/NotificationHelper.php';

/**
 * Создать запрос на место
 */
function createFlightRequest($flightId, $requesterId, $occupantName, $occupantEmployeeId, $reason)
{
    $pdo = getDB();

    // Получаем отдел пользователя
    $userDeptId = getUserDepartmentId($requesterId);
    if (!$userDeptId) {
        return ['success' => false, 'error' => 'У вас не назначен отдел'];
    }

    try {
        $pdo->beginTransaction();

        // Создаем запрос
        $stmt = $pdo->prepare("
            INSERT INTO flight_requests (
                flight_id, requester_id, requester_dept_id, 
                occupant_name, occupant_employee_id, reason,
                status, created_at, expires_at
            ) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR))
        ");
        $stmt->execute([
            $flightId,
            $requesterId,
            $userDeptId,
            $occupantName,
            $occupantEmployeeId,
            $reason
        ]);
        $requestId = $pdo->lastInsertId();

        // Получаем информацию о рейсе
        $flight = getFlight($flightId);
        $dept = getDepartmentById($userDeptId);

        // Создаем уведомления для всех пользователей из ДРУГИХ отделов
        $stmt = $pdo->prepare("
            SELECT id, department_id FROM users 
            WHERE role = 'user' AND id != ? AND department_id != ?
        ");
        $stmt->execute([$requesterId, $userDeptId]);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($users as $user) {
            createNotification(
                $user['id'],
                $requestId,
                'flight_request',
                '📩 Запрос на место',
                "Пользователь из отдела \"{$dept['name']}\" просит место на рейс \"{$flight['name']}\" ({$flight['date']} {$flight['time']})",
                [
                    'flight_id' => $flightId,
                    'flight_name' => $flight['name'],
                    'flight_date' => $flight['date'],
                    'flight_time' => $flight['time'],
                    'requester_dept_id' => $userDeptId,
                    'requester_dept_name' => $dept['name'],
                    'occupant_name' => $occupantName,
                    'reason' => $reason
                ]
            );
        }

        $pdo->commit();

        return [
            'success' => true,
            'request_id' => $requestId,
            'message' => 'Запрос успешно отправлен!'
        ];

    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => 'Ошибка БД: ' . $e->getMessage()];
    }
}

/**
 * Получить запросы пользователя
 */
function getUserRequests($userId, $status = null)
{
    $pdo = getDB();

    $sql = "
        SELECT fr.*, 
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               u.full_name as accepted_by_name,
               s.seat_number as seat_number
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN users u ON fr.accepted_by = u.id
        LEFT JOIN seats s ON fr.accepted_seat_id = s.id
        WHERE fr.requester_id = ?
    ";
    $params = [$userId];

    if ($status) {
        $sql .= " AND fr.status = ?";
        $params[] = $status;
    }

    $sql .= " ORDER BY fr.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Получить запрос по ID
 */
function getRequestById($requestId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT fr.*, 
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               d.name as requester_dept_name
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        WHERE fr.id = ?
    ");
    $stmt->execute([$requestId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Отменить запрос (только если он в статусе pending)
 */
function cancelRequest($requestId, $userId)
{
    $pdo = getDB();

    // Проверяем, что запрос принадлежит пользователю и имеет статус pending
    $stmt = $pdo->prepare("
        SELECT id, status FROM flight_requests 
        WHERE id = ? AND requester_id = ? AND status = 'pending'
    ");
    $stmt->execute([$requestId, $userId]);
    $request = $stmt->fetch();

    if (!$request) {
        return ['success' => false, 'error' => 'Запрос не найден или уже обработан'];
    }

    try {
        $pdo->beginTransaction();

        // Обновляем статус
        $stmt = $pdo->prepare("
            UPDATE flight_requests SET status = 'cancelled', updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$requestId]);

        // Удаляем все уведомления по этому запросу
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE request_id = ?");
        $stmt->execute([$requestId]);

        $pdo->commit();

        return ['success' => true, 'message' => 'Запрос отменен'];

    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => 'Ошибка БД: ' . $e->getMessage()];
    }
}

/**
 * Проверить и обновить истекшие запросы (вызывать через cron)
 */
function expireOldRequests()
{
    $pdo = getDB();
    $count = 0;

    try {
        // Находим истекшие запросы
        $stmt = $pdo->prepare("
            SELECT id, requester_id FROM flight_requests 
            WHERE status = 'pending' AND expires_at < NOW()
        ");
        $stmt->execute();
        $expired = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($expired as $request) {
            // Обновляем статус
            $stmt = $pdo->prepare("
                UPDATE flight_requests SET status = 'expired', updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$request['id']]);

            // Удаляем уведомления
            $stmt = $pdo->prepare("DELETE FROM notifications WHERE request_id = ?");
            $stmt->execute([$request['id']]);

            // Создаем уведомление создателю
            createNotification(
                $request['requester_id'],
                $request['id'],
                'request_expired',
                '⏰ Запрос истек',
                'Ваш запрос на место истек через 24 часа',
                ['request_id' => $request['id']]
            );

            $count++;
        }

        return $count;

    } catch (PDOException $e) {
        error_log("Ошибка обновления истекших запросов: " . $e->getMessage());
        return false;
    }
}

/**
 * Получить активные запросы для отображения уведомлений
 */
function getActiveRequestsForUser($userId)
{
    $pdo = getDB();

    $stmt = $pdo->prepare("
        SELECT fr.*, 
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               d.name as requester_dept_name
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        WHERE fr.status = 'pending'
          AND fr.requester_id != ?
          AND fr.requester_dept_id != (
              SELECT department_id FROM users WHERE id = ?
          )
        ORDER BY fr.created_at DESC
    ");
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Получить активные запросы для уведомлений (с данными)
 */
function getActiveRequestsForNotification($userId)
{
    $pdo = getDB();

    $stmt = $pdo->prepare("
        SELECT fr.*, 
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               d.name as requester_dept_name,
               u.full_name as requester_name
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        LEFT JOIN users u ON fr.requester_id = u.id
        WHERE fr.status = 'pending'
          AND fr.requester_id != ?
          AND fr.requester_dept_id != (
              SELECT department_id FROM users WHERE id = ?
          )
        ORDER BY fr.created_at DESC
    ");
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>