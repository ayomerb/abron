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

$flightId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$flightId) {
    header('Location: manage_flights.php');
    exit;
}

$pdo = getDB();

$stmt = $pdo->prepare("SELECT * FROM flights WHERE id = ?");
$stmt->execute([$flightId]);
$flight = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$flight) {
    header('Location: manage_flights.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("DELETE FROM archived_flights WHERE original_id = ?");
    $stmt->execute([$flightId]);

    $stmt = $pdo->prepare("DELETE FROM seats WHERE flight_id = ?");
    $stmt->execute([$flightId]);

    $stmt = $pdo->prepare("DELETE FROM flight_departments WHERE flight_id = ?");
    $stmt->execute([$flightId]);

    $stmt = $pdo->prepare("DELETE FROM flights WHERE id = ?");
    $stmt->execute([$flightId]);

    $pdo->commit();

    header('Location: manage_flights.php?deleted=1');
    exit;

} catch (PDOException $e) {
    $pdo->rollBack();
    header('Location: manage_flights.php?error=' . urlencode($e->getMessage()));
    exit;
}
?>