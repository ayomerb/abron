<?php
// ============================================
// ПОЛУЧИТЬ УВЕДОМЛЕНИЯ (AJAX)
// ============================================

require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../../config/config.php';

session_start();

header('Content-Type: application/json');

if (!isLoggedIn() || isManager()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Получаем все уведомления пользователя (кроме удаленных)
$notifications = getNotificationsAjax($userId);

// Считаем непрочитанные
$unreadCount = 0;
foreach ($notifications as $n) {
    if (!$n['is_read']) {
        $unreadCount++;
    }
}

// Проверяем активные запросы
$hasActiveRequests = hasActiveRequestsForUser($userId);

echo json_encode([
    'success' => true,
    'notifications' => $notifications,
    'unread_count' => $unreadCount,
    'has_active_requests' => $hasActiveRequests
]);