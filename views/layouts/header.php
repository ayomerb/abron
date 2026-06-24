<?php
// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? '✈️ Система бронирования';

// ===== ПОКАЗЫВАЕМ ФИО ВМЕСТО ЛОГИНА =====
$userFullName = $_SESSION['user_full_name'] ?? $_SESSION['user_login'] ?? 'Гость';
$userDeptName = $_SESSION['user_department_name'] ?? null;
$isManager = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'manager';
$isLoggedIn = isset($_SESSION['user_id']);

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

// ===== БАЗОВЫЕ ПУТИ =====
$publicUrl = '/public';
$managerUrl = '/manager';

// ===== КОЛИЧЕСТВО УВЕДОМЛЕНИЙ (ДЛЯ ПОЛЬЗОВАТЕЛЕЙ) =====
$unreadCount = 0;
$hasActiveRequests = false;
if ($isLoggedIn && !$isManager) {
    $userId = (int) $_SESSION['user_id'];
    $unreadCount = getUnreadNotificationsCount($userId);
    $hasActiveRequests = hasActiveRequestsForUser($userId);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= $publicUrl ?>/assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="header-container">
            <div class="logo">
                <a href="<?= $publicUrl ?>/dashboard.php">✈️ Система бронирования</a>
            </div>
            
            <nav class="main-nav">
                <?php if ($isLoggedIn): ?>
                    <?php if ($isManager): ?>
                        <a href="<?= $publicUrl ?>/dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Главная</a>
                        <a href="<?= $managerUrl ?>/create_flight.php" class="<?= ($currentPage === 'create_flight.php' && $currentDir === 'manager') ? 'active' : '' ?>">Создать рейс</a>
                        <a href="<?= $managerUrl ?>/manage_flights.php" class="<?= ($currentPage === 'manage_flights.php' && $currentDir === 'manager') ? 'active' : '' ?>">Управление</a>
                        <a href="<?= $managerUrl ?>/archived_flights.php" class="<?= ($currentPage === 'archived_flights.php' && $currentDir === 'manager') ? 'active' : '' ?>">Архив</a>
                        <a href="<?= $publicUrl ?>/profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Личный кабинет</a>
                        <a href="<?= $publicUrl ?>/logout.php" class="logout-btn">Выйти</a>
                    <?php else: ?>
                        <a href="<?= $publicUrl ?>/dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Главная</a>
                        <a href="<?= $publicUrl ?>/my_requests.php" class="<?= $currentPage === 'my_requests.php' ? 'active' : '' ?>">Мои запросы</a>
                        <a href="<?= $publicUrl ?>/profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Личный кабинет</a>
                        <a href="<?= $publicUrl ?>/logout.php" class="logout-btn">Выйти</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?= $publicUrl ?>/login.php" class="<?= $currentPage === 'login.php' ? 'active' : '' ?>">Вход</a>
                    <a href="<?= $publicUrl ?>/register.php" class="<?= $currentPage === 'register.php' ? 'active' : '' ?>">Регистрация</a>
                <?php endif; ?>
            </nav>
            
            <?php if ($isLoggedIn): ?>
                <div class="user-info">
                    <?php if (!$isManager): ?>
    <!-- ===== УВЕДОМЛЕНИЯ ДЛЯ ПОЛЬЗОВАТЕЛЯ ===== -->
    <div class="notification-container">
        <div class="notification-bell <?= ($unreadCount > 0 || $hasActiveRequests) ? 'has-notifications' : '' ?>" 
             id="notificationBell" 
             onclick="toggleNotifications()">
            <span class="bell-icon">🔔</span>
            <span class="bell-dot" id="notificationDot" <?= (!$unreadCount && !$hasActiveRequests) ? 'style="display:none;"' : '' ?>></span>
        </div>
        
        <div class="notification-dropdown" id="notificationDropdown" style="display:none;">
            <div class="notification-header">
                <span>Уведомления</span>
                `<button onclick="markAllAsRead()" class="mark-all-read">Все прочитаны</button>`
            </div>
            <div class="notification-list" id="notificationList">
                <div class="notification-loading">Загрузка...</div>
            </div>
        </div>
    </div>
<?php endif; ?>
                    
                    <span class="user-name">👤 <?= htmlspecialchars($userFullName) ?></span>
                    
                    <?php if ($userDeptName): ?>
                        <span class="badge badge-dept"><?= htmlspecialchars($userDeptName) ?></span>
                    <?php else: ?>
                        <span class="badge badge-warning">⚠️ Выберите отдел</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </header>
    
    <main class="main-content">
        <div class="container">