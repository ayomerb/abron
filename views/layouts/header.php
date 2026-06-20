<?php
// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Helpers/functions.php';
require_once __DIR__ . '/../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? '✈️ Система бронирования';

// ===== ПОКАЗЫВАЕМ ФИО ВМЕСТО ЛОГИНА =====
$userFullName = $_SESSION['user_full_name'] ?? $_SESSION['user_login'] ?? 'Гость';
$userDeptName = $_SESSION['user_department_name'] ?? null;
$isAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

// ===== БАЗОВЫЕ ПУТИ =====
$publicUrl = '/public';
$adminUrl = '/admin';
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
                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if ($isAdmin): ?>
                        <a href="<?= $publicUrl ?>/dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Главная</a>
                        <a href="<?= $adminUrl ?>/create_flight.php" class="<?= ($currentPage === 'create_flight.php' && $currentDir === 'admin') ? 'active' : '' ?>">Создать рейс</a>
                        <a href="<?= $adminUrl ?>/manage_flights.php" class="<?= ($currentPage === 'manage_flights.php' && $currentDir === 'admin') ? 'active' : '' ?>">Управление</a>
                        <a href="<?= $adminUrl ?>/archived_flights.php" class="<?= ($currentPage === 'archived_flights.php' && $currentDir === 'admin') ? 'active' : '' ?>">Архив</a>
                        <a href="<?= $publicUrl ?>/profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Личный кабинет</a>
                        <a href="<?= $publicUrl ?>/logout.php" class="logout-btn">Выйти</a>
                    <?php else: ?>
                        <a href="<?= $publicUrl ?>/dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Главная</a>
                        <a href="<?= $publicUrl ?>/profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Личный кабинет</a>
                        <a href="<?= $publicUrl ?>/logout.php" class="logout-btn">Выйти</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?= $publicUrl ?>/login.php" class="<?= $currentPage === 'login.php' ? 'active' : '' ?>">Вход</a>
                    <a href="<?= $publicUrl ?>/register.php" class="<?= $currentPage === 'register.php' ? 'active' : '' ?>">Регистрация</a>
                <?php endif; ?>
            </nav>
            
            <?php if (isset($_SESSION['user_id'])): ?>
                <div class="user-info">
                    <span class="user-name">👤 <?= htmlspecialchars($userFullName) ?></span>
                    
                    <?php if ($userDeptName): ?>
                        <!-- Если есть отдел — показываем отдел -->
                        <span class="badge badge-dept"><?= htmlspecialchars($userDeptName) ?></span>
                    <?php else: ?>
                        <!-- Если нет отдела — показываем предупреждение -->
                        <span class="badge badge-warning">⚠️ Выберите отдел</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </header>
    
    <main class="main-content">
        <div class="container">