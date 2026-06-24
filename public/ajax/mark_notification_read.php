<?php
// ============================================
// УДАЛИТЬ УВЕДОМЛЕНИЯ (КРОМЕ АКТИВНЫХ ЗАПРОСОВ)
// ============================================

require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../../config/config.php';

session_start();

header('Content-Type: application/json');

if (!isLoggedIn() || isManager()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$notificationId = isset($_POST['notification_id']) ? (int) $_POST['notification_id'] : 0;
$all = isset($_POST['all']) && $_POST['all'] === 'true';

if ($all) {
    $pdo = getDB();

    // ===== УДАЛЯЕМ ВСЕ УВЕДОМЛЕНИЯ, КРОМЕ АКТИВНЫХ ЗАПРОСОВ =====
    // НЕ УДАЛЯЕМ уведомления типа 'flight_request' у которых status = 'pending'
    $sql = "
        DELETE n FROM notifications n
        LEFT JOIN flight_requests fr ON n.request_id = fr.id
        WHERE n.user_id = ? 
          AND NOT (n.type = 'flight_request' AND fr.status = 'pending')
    ";

    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([$userId]);

    // Получаем количество оставшихся уведомлений (только pending)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM notifications n
        LEFT JOIN flight_requests fr ON n.request_id = fr.id
        WHERE n.user_id = ? AND n.type = 'flight_request' AND fr.status = 'pending'
    ");
    $stmt->execute([$userId]);
    $pendingCount = (int) $stmt->fetch()['count'];

    if ($result) {
        echo json_encode([
            'success' => true,
            'unread_count' => $pendingCount, // Счетчик = только pending
            'pending_count' => $pendingCount
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete notifications']);
    }
} else {
    // Удаляем одно конкретное уведомление (если оно не pending)
    $pdo = getDB();
    $stmt = $pdo->prepare("
        DELETE n FROM notifications n
        LEFT JOIN flight_requests fr ON n.request_id = fr.id
        WHERE n.id = ? AND n.user_id = ? 
          AND NOT (n.type = 'flight_request' AND fr.status = 'pending')
    ");
    $result = $stmt->execute([$notificationId, $userId]);

    if ($result) {
        echo json_encode([
            'success' => true,
            'unread_count' => getUnreadNotificationsCount($userId)
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete notification']);
    }
}
?>