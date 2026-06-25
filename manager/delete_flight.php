<?php
// ============================================
// УДАЛЕНИЕ РЕЙСА (С УВЕДОМЛЕНИЯМИ)
// ============================================

require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../config/config.php';

session_start();

if (!isLoggedIn() || !isManager()) {
    header('Location: /login.php');
    exit;
}

$flightId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$flightId) {
    header('Location: manage_flights.php');
    exit;
}

$pdo = getDB();

// Проверяем, существует ли рейс
$stmt = $pdo->prepare("SELECT * FROM flights WHERE id = ?");
$stmt->execute([$flightId]);
$flight = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$flight) {
    header('Location: manage_flights.php');
    exit;
}

$managerName = $_SESSION['user_full_name'] ?? $_SESSION['user_login'] ?? 'Руководитель';

try {
    $pdo->beginTransaction();

    // ===== 1. ПОЛУЧАЕМ СПИСОК ОТДЕЛОВ НА РЕЙСЕ =====
    $stmt = $pdo->prepare("
        SELECT DISTINCT fd.department_id 
        FROM flight_departments fd
        WHERE fd.flight_id = ?
    ");
    $stmt->execute([$flightId]);
    $departments = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // ===== 2. ПОЛУЧАЕМ ВСЕХ ПОЛЬЗОВАТЕЛЕЙ ИЗ ЭТИХ ОТДЕЛОВ =====
    $users = [];
    if (!empty($departments)) {
        $placeholders = implode(',', array_fill(0, count($departments), '?'));
        $stmt = $pdo->prepare("
            SELECT id FROM users 
            WHERE department_id IN ($placeholders) AND role = 'user'
        ");
        $stmt->execute($departments);
        $users = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ===== 3. ОБНОВЛЯЕМ СТАТУС В АРХИВЕ =====
    $stmt = $pdo->prepare("
        UPDATE archived_flights 
        SET status = 'cancelled', updated_at = NOW()
        WHERE original_id = ?
    ");
    $stmt->execute([$flightId]);

    // ===== 4. УДАЛЯЕМ МЕСТА =====
    $stmt = $pdo->prepare("DELETE FROM seats WHERE flight_id = ?");
    $stmt->execute([$flightId]);

    // ===== 5. УДАЛЯЕМ СВЯЗИ С ОТДЕЛАМИ =====
    $stmt = $pdo->prepare("DELETE FROM flight_departments WHERE flight_id = ?");
    $stmt->execute([$flightId]);

    // ===== 6. УДАЛЯЕМ САМ РЕЙС =====
    $stmt = $pdo->prepare("DELETE FROM flights WHERE id = ?");
    $stmt->execute([$flightId]);

    // ===== 7. ОТПРАВЛЯЕМ УВЕДОМЛЕНИЯ ВСЕМ ПОЛЬЗОВАТЕЛЯМ =====
    $flightName = $flight['name'] ?? 'Рейс';
    $flightDate = date('d.m.Y', strtotime($flight['date']));
    $flightTime = $flight['time'] ?? '12:00';
    
    $title = "❌ Рейс отменен";
    $message = "Рейс \"{$flightName}\" на {$flightDate} в {$flightTime} был отменен руководителем {$managerName}";

    foreach ($users as $userId) {
        createNotification(
            $userId,
            null, // request_id = null, так как это не запрос
            'flight_cancelled',
            $title,
            $message,
            [
                'flight_id' => $flightId,
                'flight_name' => $flightName,
                'flight_date' => $flight['date'],
                'flight_time' => $flight['time'],
                'cancelled_by' => $_SESSION['user_id']
            ]
        );
    }

    $pdo->commit();

    header('Location: manage_flights.php?deleted=1');
    exit;

} catch (PDOException $e) {
    $pdo->rollBack();
    header('Location: manage_flights.php?error=' . urlencode($e->getMessage()));
    exit;
}
?>