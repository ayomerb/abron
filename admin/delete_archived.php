<?php
// ===== ондйкчвюел ъдпн =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

session_start();

if (!isLoggedIn() || !isAdmin()) {
    header('Location: /login.php');
    exit;
}

$archivedId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($archivedId) {
    deleteArchivedFlight($archivedId);
}

header('Location: archived_flights.php');
exit;
?>