<?php
// ============================================
// ОТКЛОНИТЬ ЗАПРОС (AJAX)
// ============================================

require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../../config/config.php';

session_start();

header('Content-Type: application/json');

if (!isLoggedIn() || isManager()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$requestId = isset($_POST['request_id']) ? (int) $_POST['request_id'] : 0;

if (!$requestId) {
    echo json_encode(['success' => false, 'error' => 'Request ID required']);
    exit;
}

$pdo = getDB();

try {
    $pdo->beginTransaction();

    // Проверяем, что запрос существует и активен
    $stmt = $pdo->prepare("SELECT * FROM flight_requests WHERE id = ? AND status = 'pending'");
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();

    if (!$request) {
        echo json_encode(['success' => false, 'error' => 'Запрос не найден или уже обработан']);
        exit;
    }

    // ===== УДАЛЯЕМ УВЕДОМЛЕНИЕ ТОЛЬКО У ЭТОГО ПОЛЬЗОВАТЕЛЯ =====
    $stmt = $pdo->prepare("DELETE FROM notifications WHERE request_id = ? AND user_id = ?");
    $stmt->execute([$requestId, $userId]);

    // Проверяем, остались ли еще уведомления у других пользователей
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM notifications WHERE request_id = ?");
    $stmt->execute([$requestId]);
    $remaining = (int) $stmt->fetch()['count'];

    // Если никого не осталось — запрос отклонен всеми
    if ($remaining === 0) {
        $stmt = $pdo->prepare("
            UPDATE flight_requests 
            SET status = 'rejected', updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$requestId]);

        // Создаем уведомление создателю
        createNotification(
            $request['requester_id'],
            $requestId,
            'request_rejected',
            '❌ Ваш запрос на место отклонен',
            'Все пользователи отклонили ваш запрос на место',
            ['request_id' => $requestId]
        );
    }

    $pdo->commit();

    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>