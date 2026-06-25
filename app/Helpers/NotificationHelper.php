<?php
// ============================================
// ПОМОЩНИК РАБОТЫ С УВЕДОМЛЕНИЯМИ
// ============================================

require_once __DIR__ . '/functions.php';

/**
 * Создать уведомление
 */
function createNotification($userId, $requestId, $type, $title, $message = '', $data = null)
{
    $pdo = getDB();

    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (
                user_id, request_id, type, title, message, data, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $userId,
            $requestId,
            $type,
            $title,
            $message,
            $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null
        ]);

        return $pdo->lastInsertId();

    } catch (PDOException $e) {
        error_log("Ошибка создания уведомления: " . $e->getMessage());
        return false;
    }
}

/**
 * Получить уведомления пользователя
 */
function getUserNotifications($userId, $limit = 50, $onlyUnread = false)
{
    $pdo = getDB();

    $sql = "
        SELECT n.*, 
               fr.status as request_status,
               fr.occupant_name,
               fr.reason,
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               d.name as requester_dept_name
        FROM notifications n
        LEFT JOIN flight_requests fr ON n.request_id = fr.id
        LEFT JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        WHERE n.user_id = ?
    ";
    $params = [$userId];

    if ($onlyUnread) {
        $sql .= " AND n.is_read = FALSE";
    }

    $sql .= " ORDER BY n.created_at DESC LIMIT ?";
    $params[] = (int) $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Получить количество непрочитанных уведомлений
 */
function getUnreadNotificationsCount($userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM notifications 
        WHERE user_id = ? AND is_read = FALSE
    ");
    $stmt->execute([$userId]);
    return (int) $stmt->fetch()['count'];
}

/**
 * Отметить уведомление как прочитанное
 */
function markNotificationAsRead($notificationId, $userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = TRUE, read_at = NOW()
        WHERE id = ? AND user_id = ?
    ");
    return $stmt->execute([$notificationId, $userId]);
}

/**
 * Отметить все уведомления как прочитанные
 */
function markAllNotificationsAsRead($userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        UPDATE notifications 
        SET is_read = TRUE, read_at = NOW()
        WHERE user_id = ? AND is_read = FALSE
    ");
    return $stmt->execute([$userId]);
}

/**
 * Удалить уведомления по запросу (при отмене/отклонении)
 */
function deleteNotificationsByRequest($requestId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM notifications WHERE request_id = ?");
    return $stmt->execute([$requestId]);
}

/**
 * Получить уведомления для AJAX (с данными запроса)
 */
function getNotificationsAjax($userId)
{
    $pdo = getDB();

    $stmt = $pdo->prepare("
        SELECT n.*, 
               fr.status as request_status,
               fr.occupant_name,
               fr.reason,
               fr.requester_dept_id,
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               f.id as flight_id,
               d.name as requester_dept_name,
               s.seat_number as accepted_seat
        FROM notifications n
        LEFT JOIN flight_requests fr ON n.request_id = fr.id
        LEFT JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN departments d ON fr.requester_dept_id = d.id
        LEFT JOIN seats s ON fr.accepted_seat_id = s.id
        WHERE n.user_id = ?
        ORDER BY n.created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Проверить, есть ли активные запросы для пользователя
 */
function hasActiveRequestsForUser($userId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM flight_requests 
        WHERE status = 'pending'
          AND requester_id != ?
          AND requester_dept_id != (
              SELECT department_id FROM users WHERE id = ?
          )
    ");
    $stmt->execute([$userId, $userId]);
    return (int) $stmt->fetch()['count'] > 0;
}

/**
 * Получить список отделов на рейсе (для уведомлений об отмене)
 */
function getDepartmentsOnFlight($flightId)
{
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT DISTINCT fd.department_id 
        FROM flight_departments fd
        WHERE fd.flight_id = ?
    ");
    $stmt->execute([$flightId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Получить всех пользователей из списка отделов
 */
function getUsersByDepartments($departmentIds)
{
    if (empty($departmentIds)) {
        return [];
    }
    
    $pdo = getDB();
    $placeholders = implode(',', array_fill(0, count($departmentIds), '?'));
    $stmt = $pdo->prepare("
        SELECT id FROM users 
        WHERE department_id IN ($placeholders) AND role = 'user'
    ");
    $stmt->execute($departmentIds);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
?>