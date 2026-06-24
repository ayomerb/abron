<?php
// ============================================
// ПОЛУЧИТЬ КОЛИЧЕСТВО АКТИВНЫХ ЗАПРОСОВ (AJAX)
// ============================================

require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../../config/config.php';

session_start();

header('Content-Type: application/json');

if (!isLoggedIn() || isManager()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];

$count = getUnreadNotificationsCount($userId);
$hasActiveRequests = hasActiveRequestsForUser($userId);

echo json_encode([
    'success' => true,
    'unread_count' => $count,
    'has_active_requests' => $hasActiveRequests
]);