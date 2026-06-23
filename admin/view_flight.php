<?php
session_start();
$pageTitle = 'Просмотр рейса';

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn() || !isAdmin()) {
    header('Location: /public/login.php');
    exit;
}

$flightId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$flightId) {
    header('Location: manage_flights.php');
    exit;
}

$pdo = getDB();

// ===== ПРАВИЛЬНЫЙ ЗАПРОС С ФИО И ОТДЕЛОМ СОЗДАТЕЛЯ =====
$stmt = $pdo->prepare("
    SELECT f.*, 
           u.full_name as creator_name,
           d.name as creator_dept
    FROM flights f
    JOIN users u ON f.created_by = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE f.id = ?
");
$stmt->execute([$flightId]);
$flight = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$flight) {
    header('Location: manage_flights.php');
    exit;
}

// ===== ПРОВЕРКА БЛОКИРОВКИ РЕЙСА =====
$flightStatus = getFlightStatus($flight['date'], $flight['time']);
$isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
$isViewMode = isset($_GET['mode']) && $_GET['mode'] === 'view';

// Если рейс заблокирован или режим просмотра - отключаем все действия
$isReadOnly = ($isLocked || $isViewMode);

// ===== МЕСТА С ФИО КТО ЗАНЯЛ =====
$stmt = $pdo->prepare("
    SELECT s.*, 
       d.name as dept_name, 
       d.id as dept_id,
       u.full_name as booked_by_name,
       s.occupant_name,
       s.occupant_employee_id
FROM seats s
LEFT JOIN departments d ON s.department_id = d.id
LEFT JOIN users u ON s.booked_by = u.id
WHERE s.flight_id = ?
ORDER BY s.seat_number
");
$stmt->execute([$flightId]);
$seats = $stmt->fetchAll(PDO::FETCH_ASSOC);

$departments = getAllDepartments();

$error = '';
$success = '';

// ===== ОБРАБОТКА POST ТОЛЬКО ЕСЛИ НЕ READONLY =====
if (!$isReadOnly && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_seats'])) {
    $selectedSeats = isset($_POST['selected_seats']) ? json_decode($_POST['selected_seats'], true) : [];
    $departmentId = isset($_POST['department_id']) ? (int) $_POST['department_id'] : 0;

    if (empty($selectedSeats)) {
        $error = 'Выберите хотя бы одно место';
    } elseif ($departmentId < 1) {
        $error = 'Выберите отдел';
    } else {
        try {
            $pdo->beginTransaction();
            $assigned = 0;

            // ===== 1. НАЗНАЧАЕМ МЕСТА =====
            foreach ($selectedSeats as $seatId) {
                $stmt = $pdo->prepare("UPDATE seats SET department_id = ? WHERE id = ? AND flight_id = ? AND status = 'free'");
                $stmt->execute([$departmentId, $seatId, $flightId]);
                if ($stmt->rowCount() > 0) {
                    $assigned++;
                }
            }

            if ($assigned > 0) {
                // ===== 2. ОБНОВЛЯЕМ flight_departments =====
                // Проверяем, есть ли уже запись для этого отдела на рейсе
                $stmt = $pdo->prepare("SELECT id, total_seats FROM flight_departments WHERE flight_id = ? AND department_id = ?");
                $stmt->execute([$flightId, $departmentId]);
                $existing = $stmt->fetch();

                // Подсчитываем общее количество мест для этого отдела на рейсе
                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM seats WHERE flight_id = ? AND department_id = ?");
                $stmt->execute([$flightId, $departmentId]);
                $totalSeats = (int) $stmt->fetch()['count'];

                if ($existing) {
                    // Обновляем существующую запись
                    $stmt = $pdo->prepare("UPDATE flight_departments SET total_seats = ? WHERE flight_id = ? AND department_id = ?");
                    $stmt->execute([$totalSeats, $flightId, $departmentId]);
                } else {
                    // Создаем новую запись
                    $stmt = $pdo->prepare("INSERT INTO flight_departments (flight_id, department_id, total_seats) VALUES (?, ?, ?)");
                    $stmt->execute([$flightId, $departmentId, $totalSeats]);
                }

                $pdo->commit();
                $success = "✅ Успешно назначено $assigned мест отделу!";

                // Обновляем список мест
                $stmt = $pdo->prepare("
                    SELECT s.*, d.name as dept_name, d.id as dept_id,
                           u.full_name as booked_by_name,
                           s.occupant_name,
                           s.occupant_employee_id
                    FROM seats s
                    LEFT JOIN departments d ON s.department_id = d.id
                    LEFT JOIN users u ON s.booked_by = u.id
                    WHERE s.flight_id = ?
                    ORDER BY s.seat_number
                ");
                $stmt->execute([$flightId]);
                $seats = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $pdo->rollBack();
                $error = 'Не удалось назначить места (возможно, они уже заняты)';
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }
}

$totalSeats = count($seats);
$bookedSeats = count(array_filter($seats, function ($s) {
    return $s['status'] === 'booked';
}));
$freeSeats = $totalSeats - $bookedSeats;

$deptStats = getFlightDeptStats($flightId);

// ===== ФУНКЦИЯ ОТРИСОВКИ МЕСТА =====
function renderSeatAdmin($seatData, $isReadOnly = false)
{
    if (!$seatData) {
        return '<div class="view-seat disabled">?</div>';
    }

    $seatId = (int) ($seatData['id'] ?? 0);
    $seatNumber = (int) ($seatData['seat_number'] ?? 0);
    $status = $seatData['status'] ?? 'free';
    $deptId = (int) ($seatData['dept_id'] ?? 0);
    $deptName = htmlspecialchars($seatData['dept_name'] ?? 'Общий');
    $bookedByName = htmlspecialchars($seatData['booked_by_name'] ?? $seatData['booked_by_login'] ?? '');
    $occupantName = htmlspecialchars($seatData['occupant_name'] ?? '');
    $occupantEmployeeId = htmlspecialchars($seatData['occupant_employee_id'] ?? '');
    $isNull = $seatData['dept_id'] === null;
    $isCommon = ($seatData['dept_id'] == 999);

    $classes = ['view-seat'];
    $label = $seatNumber;
    $title = "Место $seatNumber";
    $canSelect = false;

    if ($status === 'booked') {
        $classes[] = 'booked';
        $title = "Место $seatNumber\n";
        $title .= "Пассажир: $occupantName\n";
        $title .= "Табельный: $occupantEmployeeId\n";
        $title .= "Занял: $bookedByName\n";
        $title .= "Отдел: $deptName";
    } elseif ($isCommon) {
        $classes[] = 'free-common';
        $title .= " (Общий отдел)";
        if (!$isReadOnly)
            $canSelect = true;
    } elseif ($isNull) {
        $classes[] = 'free-null';
        $title .= " (Без отдела)";
        if (!$isReadOnly)
            $canSelect = true;
    } else {
        $classes[] = 'free';
        $title .= " ($deptName)";
        if (!$isReadOnly)
            $canSelect = true;
    }

    $html = '<div class="' . implode(' ', $classes) . '"';
    // $html .= ' title="' . $title . '"';  // убираем стандартный title
    $html .= ' data-seat-id="' . $seatId . '"';
    $html .= ' data-seat-number="' . $seatNumber . '"';
    $html .= ' data-dept-id="' . ($seatData['dept_id'] ?? 'null') . '"';
    $html .= ' data-occupant="' . $occupantName . '"';
    $html .= ' data-employee-id="' . $occupantEmployeeId . '"';
    $html .= ' data-booked-by="' . $bookedByName . '"';
    $html .= ' data-dept-name="' . $deptName . '"';
    $html .= ' data-status="' . $status . '"';

    if ($status === 'booked') {
        $html .= ' onmouseenter="showSeatInfo(this, \'view-seat-tooltip\')" onmouseleave="hideSeatInfo()"';
    }

    if ($canSelect) {
        $html .= ' onclick="viewToggleSeat(' . $seatId . ', ' . $seatNumber . ')"';
    } else {
        $html .= ' style="cursor:default;"';
    }
    $html .= '>';
    $html .= '<span class="seat-number">' . $label . '</span>';
    $html .= '</div>';

    return $html;
}
?>

<div class="container view-container">
    <div class="view-flight-header">
        <div>
            <div class="flight-title">
                ✈️ <?= htmlspecialchars($flight['name'] ?? 'Рейс') ?>
                <span class="flight-status <?= $flightStatus['class'] ?>">
                    <?= $flightStatus['label'] ?>
                </span>
                <?php if ($isReadOnly): ?>
                    <span class="flight-status status-locked">🔒 Только просмотр</span>
                <?php endif; ?>
            </div>
            <div class="flight-meta">
                <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                <span>🕐 <?= htmlspecialchars($flight['time'] ?? '12:00') ?></span>
                <span>👤 Создал: <?= htmlspecialchars($flight['creator_name'] ?? 'Неизвестно') ?>
                    <?php if (!empty($flight['creator_dept'])): ?>
                        (<?= htmlspecialchars($flight['creator_dept']) ?>)
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <a href="manage_flights.php" class="btn-back">← Назад</a>
    </div>
    
    <?php if ($error): ?>
        <div class="view-message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="view-message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <?php if ($isLocked): ?>
        <div class="view-message warning" style="background:#fff3cd; color:#856404; border:1px solid #ffc107; padding:12px 20px; border-radius:8px; margin-bottom:15px;">
            🔒 Рейс заблокирован для редактирования. До вылета осталось менее 2 часов.
        </div>
    <?php endif; ?>
    
    <div class="view-stats-grid">
        <div class="stat-card">
            <div class="number blue"><?= $totalSeats ?></div>
            <div class="label">Всего мест</div>
        </div>
        <div class="stat-card">
            <div class="number green"><?= $freeSeats ?></div>
            <div class="label">Свободно</div>
        </div>
        <div class="stat-card">
            <div class="number red"><?= $bookedSeats ?></div>
            <div class="label">Занято</div>
        </div>
    </div>
    
    <div class="view-dept-stats">
        <?php foreach ($deptStats as $dept):
            $isCommon = ($dept['id'] == 999);
            ?>
            <div class="stat-card <?= $isCommon ? 'common-dept' : '' ?>" 
                 data-dept-id="<?= $dept['id'] ?>"
                 onclick="viewHighlightDept(<?= $dept['id'] ?>, this)">
                <div class="dept-name"><?= htmlspecialchars($dept['name']) ?></div>
                <div class="dept-counts">
                    <span class="free">Свободно <?= $dept['free'] ?></span>
                    <span class="booked">Занято <?= $dept['booked'] ?></span>
                    <span class="total">Всего <?= $dept['total'] ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    
   <?php if (!$isReadOnly): ?>
<div class="view-assign-panel">
    <span class="info">🪑 Выбрано мест: <strong id="selectedCount">0</strong></span>
    <span style="color:#888; font-size:0.85rem;">(кликайте по зелёным местам)</span>
    <form method="POST" id="assignForm" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <input type="hidden" name="selected_seats" id="selectedSeatsInput" value="">
        <select name="department_id" id="departmentSelect" required>
            <option value="">— Выберите отдел —</option>
            <?php
            $stmt = $pdo->prepare("
                SELECT DISTINCT d.id, d.name 
                FROM departments d
                JOIN users u ON u.department_id = d.id
                WHERE u.role = 'admin'
            ");
            $stmt->execute();
            $adminDepts = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $adminDeptIds = array_column($adminDepts, 'id');

            foreach ($departments as $dept):
                if (in_array($dept['id'], $adminDeptIds))
                    continue;
                ?>
                <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" name="assign_seats" class="btn" id="assignBtn" disabled>📌 Назначить</button>
    </form>
</div>
<?php endif; ?>
    
    <div class="view-legend">
        <span class="view-legend-item"><span class="dot free"></span> Свободно</span>
        <span class="view-legend-item"><span class="dot free-common"></span> Общий отдел</span>
        <span class="view-legend-item"><span class="dot selected"></span> Выбрано</span>
        <span class="view-legend-item"><span class="dot booked"></span> Занято</span>
        <span class="view-legend-item"><span class="dot highlight"></span> Подсвеченный отдел</span>
    </div>
    
    <div class="view-plane-scheme">
        <div class="view-plane-nose"></div>
        <?php
        $seatMap = [];
        foreach ($seats as $seat) {
            $seatMap[(int) $seat['seat_number']] = $seat;
        }

        $totalSeatsCount = 88;
        for ($row = 1; $row <= 15; $row++) {
            echo '<div class="view-row">';
            echo '<span class="view-row-label">' . $row . '</span>';
            echo '<div class="view-seat-group">';
            for ($i = 0; $i < 3; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeatsCount) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeatAdmin($seatData, $isReadOnly);
                }
            }
            echo '</div>';
            echo '<div class="view-aisle">🚶</div>';
            echo '<div class="view-seat-group">';
            for ($i = 3; $i < 6; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeatsCount) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeatAdmin($seatData, $isReadOnly);
                }
            }
            echo '</div>';
            echo '</div>';
        }
        ?>
        <div class="view-plane-tail"></div>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>