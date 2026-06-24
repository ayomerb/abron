<?php
session_start();
$pageTitle = 'Просмотр архивного рейса';

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn() || !isManager()) {
    header('Location: /public/login.php');
    exit;
}

$archivedId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$archivedId) {
    header('Location: archived_flights.php');
    exit;
}

// ===== ПОЛУЧАЕМ АРХИВНЫЙ РЕЙС С ФИО СОЗДАТЕЛЯ =====
$flight = getArchivedFlightWithCreator($archivedId);

if (!$flight) {
    header('Location: archived_flights.php');
    exit;
}

function formatDateSafe($dateString, $format = 'd.m.Y H:i')
{
    if (empty($dateString)) {
        return '—';
    }
    $timestamp = strtotime($dateString);
    if ($timestamp === false || $timestamp === -1) {
        return '—';
    }
    return date($format, $timestamp);
}

$seats = $flight['seats_data'] ?? [];
$departments = $flight['departments_data'] ?? [];

$totalSeats = count($seats);
$bookedSeats = count(array_filter($seats, function ($s) {
    return $s['status'] === 'booked';
}));
$freeSeats = $totalSeats - $bookedSeats;

$uniqueDepts = [];
foreach ($seats as $seat) {
    if (isset($seat['department_id']) && $seat['department_id'] !== null) {
        $deptId = $seat['department_id'];
        if (!isset($uniqueDepts[$deptId])) {
            $uniqueDepts[$deptId] = [
                'id' => $deptId,
                'name' => $seat['dept_name'] ?? 'Без названия'
            ];
        }
    }
}

function renderSeatArchived($seatData)
{
    if (!$seatData) {
        return '<div class="archived-view-seat disabled">?</div>';
    }

    $seatId = (int) ($seatData['id'] ?? 0);
    $seatNumber = (int) ($seatData['seat_number'] ?? 0);
    $status = $seatData['status'] ?? 'free';
    $deptName = htmlspecialchars($seatData['dept_name'] ?? '');
    $bookedBy = htmlspecialchars($seatData['booked_by_name'] ?? $seatData['booked_by_login'] ?? '');
    $occupantName = htmlspecialchars($seatData['occupant_name'] ?? '');
    $occupantEmployeeId = htmlspecialchars($seatData['occupant_employee_id'] ?? '');
    $deptId = $seatData['department_id'] ?? null;
    $isCommon = ($deptId == 999);

    $classes = ['archived-view-seat'];
    $label = $seatNumber;
    $title = "Место $seatNumber";

    if ($status === 'booked') {
        $classes[] = 'booked';
        $title .= " (Занял: $bookedBy)";
    } else {
        $classes[] = 'free';
        $title .= " (Свободно)";
        if ($isCommon) {
            $classes[] = 'free-common';
            $title .= " - Общий отдел";
        }
    }

    $html = '<div class="' . implode(' ', $classes) . '"';
    //$html .= ' title="' . $title . '"';
    $html .= ' data-seat-id="' . $seatId . '"';
    $html .= ' data-seat-number="' . $seatNumber . '"';
    $html .= ' data-dept-id="' . ($deptId ?? 'null') . '"';
    $html .= ' data-occupant="' . $occupantName . '"';
    $html .= ' data-employee-id="' . $occupantEmployeeId . '"';
    $html .= ' data-booked-by="' . $bookedBy . '"';
    $html .= ' data-dept-name="' . $deptName . '"';
    $html .= ' data-status="' . $status . '"';

    if ($status === 'booked') {
        $html .= ' onmouseenter="showSeatInfo(this, \'archived-view-seat-tooltip\')" onmouseleave="hideSeatInfo()"';
    }

    $html .= '>';
    $html .= '<span class="seat-number">' . $label . '</span>';
    $html .= '</div>';

    return $html;
}
?>

<div class="container archived-view-container">
    <div class="archived-view-flight-header">
        <div>
            <div class="flight-title">
                ✈️ <?= htmlspecialchars($flight['name'] ?? 'Рейс') ?>
                <span class="flight-badge">📦 Архив</span>
            </div>
            <div class="flight-meta">
                <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                <span>🕐 <?= htmlspecialchars($flight['time'] ?? '12:00') ?></span>
                <span>👤 Создал: <?= htmlspecialchars($flight['creator_name'] ?? 'Неизвестно') ?>
                    <?php if (!empty($flight['creator_dept'])): ?>
                        (<?= htmlspecialchars($flight['creator_dept']) ?>)
                    <?php endif; ?>
                </span>
                <?php if (!empty($flight['archived_at'])): ?>
                    <span>🗓️ Архивирован: <?= formatDateSafe($flight['archived_at']) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <a href="archived_flights.php" class="btn-back">← Назад</a>
    </div>
    
    <div class="archived-view-note">
        📦 Этот рейс находится в архиве. Все данные сохранены на момент отбытия.
    </div>
    
    <div class="archived-view-stats-grid">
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
        <div class="stat-card">
            <div class="number blue"><?= count($departments) ?></div>
            <div class="label">Отделов</div>
        </div>
    </div>
    
    <div class="archived-view-dept-list" id="deptList">
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; width:100%;">
            <span style="font-weight:600; color:#888; font-size:1rem; white-space:nowrap;">Отделы:</span>
            <?php if (empty($uniqueDepts)): ?>
                <span style="color:#999; font-size:0.85rem;">Нет назначенных отделов</span>
            <?php else: ?>
                <?php foreach ($uniqueDepts as $dept): ?>
                    <span class="dept-item" 
                          data-dept-id="<?= $dept['id'] ?>" 
                          onclick="archivedViewHighlightDept(<?= $dept['id'] ?>, this)">
                        <?= htmlspecialchars($dept['name']) ?>
                    </span>
                <?php endforeach; ?>
            <?php endif; ?>
            <span class="dept-item" style="border-color:#888; color:#888; background:#f0f0f0;" onclick="archivedViewClearHighlight()">
                ✕ Очистить
            </span>
        </div>
    </div>
    
    <div class="archived-view-legend">
        <span class="archived-view-legend-item"><span class="dot free"></span> Свободно</span>
        <span class="archived-view-legend-item"><span class="dot free-common"></span> Общий отдел</span>
        <span class="archived-view-legend-item"><span class="dot booked"></span> Занято</span>
        <span class="archived-view-legend-item"><span class="dot highlight"></span> Подсвеченный отдел</span>
    </div>
    
    <div class="archived-view-plane-scheme">
        <div class="archived-view-plane-nose"></div>
        <?php
        $seatMap = [];
        foreach ($seats as $seat) {
            $seatMap[(int) $seat['seat_number']] = $seat;
        }

        $totalSeatsCount = 88;
        for ($row = 1; $row <= 15; $row++) {
            echo '<div class="archived-view-row">';
            echo '<span class="archived-view-row-label">' . $row . '</span>';
            echo '<div class="archived-view-seat-group">';
            for ($i = 0; $i < 3; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeatsCount) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeatArchived($seatData);
                }
            }
            echo '</div>';
            echo '<div class="archived-view-aisle">🚶</div>';
            echo '<div class="archived-view-seat-group">';
            for ($i = 3; $i < 6; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeatsCount) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeatArchived($seatData);
                }
            }
            echo '</div>';
            echo '</div>';
        }
        ?>
        <div class="archived-view-plane-tail"></div>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>