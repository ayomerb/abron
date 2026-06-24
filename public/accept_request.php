<?php
// ============================================
// ПРИНЯТИЕ ЗАПРОСА (ВЫБОР МЕСТА)
// ============================================

require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../config/config.php';

session_start();
$pageTitle = 'Выбор места для запроса';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn()) {
    header('Location: /public/login.php');
    exit;
}

// ===== ПРОВЕРКА РОЛИ =====
if (isManager()) {
    header('Location: /public/dashboard.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userDeptId = (int) ($_SESSION['user_department_id'] ?? 0);
$requestId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$error = '';
$success = '';
$selectedSeat = null;

// ===== ПОЛУЧАЕМ ЗАПРОС =====
$request = getRequestById($requestId);

if (!$request) {
    header('Location: /public/dashboard.php');
    exit;
}

// Проверяем, что запрос еще активен
if ($request['status'] !== 'pending') {
    $error = 'Этот запрос уже обработан';
}

// Проверяем, что пользователь не создатель запроса и не из его отдела
if ($request['requester_id'] == $userId) {
    $error = 'Вы не можете принять свой собственный запрос';
}

if ($request['requester_dept_id'] == $userDeptId) {
    $error = 'Вы не можете принять запрос из своего отдела';
}

// ===== ОБРАБОТКА ВЫБОРА МЕСТА =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_seat'])) {
    $seatId = (int) $_POST['seat_id'];

    if (empty($error)) {
        $result = acceptRequestAndAssignSeat($requestId, $seatId, $userId);
        if ($result['success']) {
            $success = $result['message'];
            // Перенаправляем через 5 секунды
            header("Refresh: 5; url=/public/my_requests.php");
        } else {
            $error = $result['error'];
        }
    }
}

// ===== ПОЛУЧАЕМ МЕСТА =====
$seats = [];
if (empty($error)) {
    $seats = getSeatsForAcceptRequest($request['flight_id'], $userDeptId);

    // Если нет мест в отделе пользователя
    if (empty($seats)) {
        $error = 'В вашем отделе нет мест на этом рейсе';
    }
}

// ===== ФУНКЦИЯ ОТРИСОВКИ МЕСТ =====
function renderSeatForAccept($seatData, $request)
{
    if (!$seatData) {
        return '<div class="accept-seat disabled">?</div>';
    }

    $seatId = (int) ($seatData['id'] ?? 0);
    $seatNumber = (int) ($seatData['seat_number'] ?? 0);
    $status = $seatData['status'] ?? 'free';
    $deptName = htmlspecialchars($seatData['dept_name'] ?? 'Общий');
    $occupantName = htmlspecialchars($seatData['occupant_name'] ?? '');
    $occupantEmployeeId = htmlspecialchars($seatData['occupant_employee_id'] ?? '');

    $classes = ['accept-seat'];
    $label = $seatNumber;
    $title = "Место $seatNumber - $deptName";

    if ($status === 'booked') {
        $classes[] = 'booked';
        $title .= "\nЗанято: $occupantName";
    } else {
        $classes[] = 'free';
        $title .= "\nСвободно";
    }

    $html = '<div class="' . implode(' ', $classes) . '"';
    $html .= ' data-seat-id="' . $seatId . '"';
    $html .= ' data-seat-number="' . $seatNumber . '"';
    $html .= ' data-status="' . $status . '"';
    $html .= ' data-occupant="' . $occupantName . '"';
    $html .= ' onclick="selectSeatForAccept(' . $seatId . ', ' . $seatNumber . ', \'' . $status . '\', \'' . addslashes($occupantName) . '\')"';
    $html .= '>';
    $html .= '<span class="seat-number">' . $label . '</span>';
    $html .= '</div>';

    return $html;
}
?>

<div class="container accept-request-container">
    <div class="accept-request-header">
        <div>
            <h2 style="color: black;">✈️ Выбор места для запроса</h2>
            <div class="request-info">
                <div class="info-row">
                    <span class="label">Рейс:</span>
                    <span class="value"><?= htmlspecialchars($request['flight_name']) ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Дата/время:</span>
                    <span class="value"><?= date('d.m.Y', strtotime($request['flight_date'])) ?> <?= htmlspecialchars($request['flight_time']) ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Отдел запросившего:</span>
                    <span class="value highlight"><?= htmlspecialchars($request['requester_dept_name'] ?? 'Неизвестно') ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Пассажир:</span>
                    <span class="value">👤 <?= htmlspecialchars($request['occupant_name']) ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Причина:</span>
                    <span class="value"><?= htmlspecialchars($request['reason']) ?></span>
                </div>
            </div>
        </div>
        <div>
            <a href="/public/my_requests.php" class="btn btn-secondary">← Назад</a>
        </div>
    </div>
    
    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
        <div class="accept-request-actions">
            <a href="/public/my_requests.php" class="btn btn-primary" style="display:inline-block; padding:12px 30px;
            background:linear-gradient(135deg, #667eea, #764ba2);
            color:white; border:none; border-radius:8px; font-weight:600;
            font-size:1rem; cursor:pointer; text-decoration:none; transition:all 0.3s;">Вернуться к запросам</a>
        </div>
   <?php elseif ($success): ?>
    <div class="message success"><?= htmlspecialchars($success) ?></div>
    <div class="accept-request-actions">
        <a href="/public/my_requests.php" class="btn btn-primary" style="display:inline-block; padding:12px 30px;
            background:linear-gradient(135deg, #667eea, #764ba2);
            color:white; border:none; border-radius:8px; font-weight:600;
            font-size:1rem; cursor:pointer; text-decoration:none; transition:all 0.3s;">Перейти к запросам</a>
    </div>
    <?php else: ?>
        <div class="accept-request-info">
            <p class="hint">Выберите место в <strong>вашем отделе</strong>, чтобы отдать его запросившему.</p>
            <p class="hint">Свободные места — кликните для назначения.</p>
            <p class="hint">Занятые места — кликните для переназначения пассажира.</p>
        </div>
        
        <div class="accept-legend">
            <span class="legend-item"><span class="dot free"></span> Свободно</span>
            <span class="legend-item"><span class="dot booked"></span> Занято</span>
            <span class="legend-item"><span class="dot selected"></span> Выбрано</span>
        </div>
        
        <div class="accept-plane-scheme">
            <div class="accept-plane-nose"></div>
            <?php
            $seatMap = [];
            foreach ($seats as $seat) {
                $seatMap[(int) $seat['seat_number']] = $seat;
            }

            $totalSeats = 88;
            for ($row = 1; $row <= 15; $row++) {
                echo '<div class="accept-row">';
                echo '<span class="accept-row-label">' . $row . '</span>';
                echo '<div class="accept-seat-group">';
                for ($i = 0; $i < 3; $i++) {
                    $seatNum = ($row - 1) * 6 + $i + 1;
                    if ($seatNum <= $totalSeats) {
                        $seatData = $seatMap[$seatNum] ?? null;
                        echo renderSeatForAccept($seatData, $request);
                    }
                }
                echo '</div>';
                echo '<div class="accept-aisle">🚶</div>';
                echo '<div class="accept-seat-group">';
                for ($i = 3; $i < 6; $i++) {
                    $seatNum = ($row - 1) * 6 + $i + 1;
                    if ($seatNum <= $totalSeats) {
                        $seatData = $seatMap[$seatNum] ?? null;
                        echo renderSeatForAccept($seatData, $request);
                    }
                }
                echo '</div>';
                echo '</div>';
            }
            ?>
            <div class="accept-plane-tail"></div>
        </div>
        
        <!-- ===== ФОРМА ПОДТВЕРЖДЕНИЯ ===== -->
        <form method="POST" id="acceptSeatForm" style="display:none;">
            <input type="hidden" name="seat_id" id="selectedSeatId" value="">
            <div class="accept-confirm-panel" id="confirmPanel">
                <div class="confirm-info">
                    <span>Выбрано место: <strong id="selectedSeatNumber">—</strong></span>
                    <span id="selectedSeatStatus" class="status-label"></span>
                </div>
                <div class="confirm-actions">
                    <button type="button" class="btn btn-secondary" onclick="clearSelection()">Отмена</button>
                    <button type="submit" name="assign_seat" class="btn btn-success" id="confirmBtn">
                        Подтвердить назначение
                    </button>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>

<script>
let selectedSeatId = null;
let selectedSeatNumber = null;
let selectedSeatStatus = null;
let selectedOccupant = null;

function selectSeatForAccept(seatId, seatNumber, status, occupant) {
    if (selectedSeatId === seatId) {
        clearSelection();
        return;
    }
    
    document.querySelectorAll('.accept-seat.selected').forEach(el => {
        el.classList.remove('selected');
    });
    
    const seatEl = document.querySelector(`.accept-seat[data-seat-id="${seatId}"]`);
    if (seatEl) {
        seatEl.classList.add('selected');
    }
    
    selectedSeatId = seatId;
    selectedSeatNumber = seatNumber;
    selectedSeatStatus = status;
    selectedOccupant = occupant;
    
    document.getElementById('selectedSeatId').value = seatId;
    document.getElementById('selectedSeatNumber').textContent = seatNumber;
    
    const statusLabel = document.getElementById('selectedSeatStatus');
    const confirmBtn = document.getElementById('confirmBtn');
    
    if (status === 'booked') {
        statusLabel.textContent = 'Занято (будет заменен)';
        statusLabel.style.color = '#e53935';
        confirmBtn.style.background = 'linear-gradient(135deg, #e53935, #b71c1c)';
        confirmBtn.textContent = 'Подтвердить замену';
    } else {
        statusLabel.textContent = 'Свободно';
        statusLabel.style.color = '#4CAF50';
        confirmBtn.style.background = 'linear-gradient(135deg, #4CAF50, #2E7D32)';
        confirmBtn.textContent = 'Подтвердить назначение';
    }
    
    document.getElementById('acceptSeatForm').style.display = 'block';
    document.getElementById('confirmPanel').scrollIntoView({ behavior: 'smooth' });
}

function clearSelection() {
    document.querySelectorAll('.accept-seat.selected').forEach(el => {
        el.classList.remove('selected');
    });
    
    selectedSeatId = null;
    selectedSeatNumber = null;
    selectedSeatStatus = null;
    selectedOccupant = null;
    
    document.getElementById('acceptSeatForm').style.display = 'none';
    document.getElementById('selectedSeatId').value = '';
    
    const confirmBtn = document.getElementById('confirmBtn');
    confirmBtn.style.background = 'linear-gradient(135deg, #4CAF50, #2E7D32)';
    confirmBtn.textContent = 'Подтвердить назначение';
}
</script>