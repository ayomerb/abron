<?php
// ============================================
// МОИ ЗАПРОСЫ НА МЕСТА (С ПАГИНАЦИЕЙ)
// ============================================

require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Helpers/RequestHelper.php';
require_once __DIR__ . '/../app/Helpers/NotificationHelper.php';
require_once __DIR__ . '/../config/config.php';

session_start();
$pageTitle = 'Мои запросы';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';


if (!isLoggedIn()) {
    header('Location: /public/login.php');
    exit;
}

// ===== ПРОВЕРКА РОЛИ =====
if (isAdmin()) {
    header('Location: /public/dashboard.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userDeptId = (int) ($_SESSION['user_department_id'] ?? 0);
$error = '';
$success = '';

// ===== ПАГИНАЦИЯ =====
$perPage = 5;
$currentTab = isset($_GET['tab']) ? $_GET['tab'] : 'pending';
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $perPage;

// ===== ОБРАБОТКА СОЗДАНИЯ ЗАПРОСА =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_request'])) {
    $flightId = (int) $_POST['flight_id'];
    $occupantName = trim($_POST['occupant_name']);
    $occupantEmployeeId = trim($_POST['occupant_employee_id']);
    $reason = trim($_POST['reason']);

    if (empty($flightId)) {
        $error = 'Выберите рейс';
    } elseif (empty($occupantName)) {
        $error = 'Введите ФИО подопечного';
    } elseif (empty($occupantEmployeeId)) {
        $error = 'Введите табельный номер';
    } elseif (empty($reason)) {
        $error = 'Укажите причину запроса';
    } else {
        $result = createFlightRequest($flightId, $userId, $occupantName, $occupantEmployeeId, $reason);
        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['error'];
        }
    }
}

// ===== ОБРАБОТКА ОТМЕНЫ ЗАПРОСА =====
if (isset($_GET['cancel']) && isset($_GET['id'])) {
    $requestId = (int) $_GET['id'];
    $result = cancelRequest($requestId, $userId);
    if ($result['success']) {
        $success = $result['message'];
    } else {
        $error = $result['error'];
    }
}

// ===== ПОЛУЧАЕМ ДАННЫЕ =====
$activeFlights = getActiveFlightsForRequest();

// ===== ФУНКЦИЯ ДЛЯ ПОЛУЧЕНИЯ ЗАПРОСОВ С ПАГИНАЦИЕЙ =====
function getRequestsWithPagination($userId, $status, $page, $perPage)
{
    $pdo = getDB();
    $offset = ($page - 1) * $perPage;

    // Приводим к int
    $perPage = (int) $perPage;
    $offset = (int) $offset;
    $userId = (int) $userId;

    // Получаем общее количество
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        WHERE fr.requester_id = ? AND fr.status = ?
    ");
    $stmt->execute([$userId, $status]);
    $total = (int) $stmt->fetch()['total'];
    $totalPages = ceil($total / $perPage);

    // Получаем записи
    $stmt = $pdo->prepare("
        SELECT fr.*, 
               f.name as flight_name,
               f.date as flight_date,
               f.time as flight_time,
               u.full_name as accepted_by_name,
               s.seat_number as seat_number
        FROM flight_requests fr
        JOIN flights f ON fr.flight_id = f.id
        LEFT JOIN users u ON fr.accepted_by = u.id
        LEFT JOIN seats s ON fr.accepted_seat_id = s.id
        WHERE fr.requester_id = ? AND fr.status = ?
        ORDER BY fr.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute([$userId, $status]);
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'requests' => $requests,
        'total' => $total,
        'totalPages' => $totalPages,
        'currentPage' => $page
    ];
}

// Получаем данные для всех статусов
$statuses = ['pending', 'accepted', 'rejected', 'expired', 'cancelled'];
$allData = [];
foreach ($statuses as $status) {
    $allData[$status] = getRequestsWithPagination($userId, $status, 1, $perPage);
}

// Для активной вкладки получаем данные с текущей страницей
$currentData = getRequestsWithPagination($userId, $currentTab, $page, $perPage);

// ===== АКТИВНЫЕ ЗАПРОСЫ ДЛЯ УВЕДОМЛЕНИЙ =====
$activeRequestsForOthers = getActiveRequestsForUser($userId);
$unreadCount = getUnreadNotificationsCount($userId);
?>

<div class="container my-requests-container">
    <div class="my-requests-header">
        <h2>📩 Мои запросы</h2>
        <div class="header-actions">
            <button class="btn btn-primary" onclick="openCreateRequestModal()"> Создать запрос</button>
            <a href="/public/dashboard.php" class="btn btn-secondary">Назад</a>
        </div>
    </div>
    
    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <!-- ===== ВКЛАДКИ ===== -->
    <div class="my-requests-tabs">
        <a href="?tab=pending&page=1" class="tab-btn <?= $currentTab === 'pending' ? 'active' : '' ?>" style="text-decoration:none;" >
            Активные <span class="badge"><?= $allData['pending']['total'] ?></span>
        </a>
        <a href="?tab=accepted&page=1" class="tab-btn <?= $currentTab === 'accepted' ? 'active' : '' ?>" style="text-decoration:none;" >
            Принятые <span class="badge"><?= $allData['accepted']['total'] ?></span>
        </a>
        <a href="?tab=rejected&page=1" class="tab-btn <?= $currentTab === 'rejected' ? 'active' : '' ?>" style="text-decoration:none;" >
            Отклоненные <span class="badge"><?= $allData['rejected']['total'] ?></span>
        </a>
        <a href="?tab=expired&page=1" class="tab-btn <?= $currentTab === 'expired' ? 'active' : '' ?>" style="text-decoration:none;" >
            Истекшие <span class="badge"><?= $allData['expired']['total'] ?></span>
        </a>
        <a href="?tab=cancelled&page=1" class="tab-btn <?= $currentTab === 'cancelled' ? 'active' : '' ?>" style="text-decoration:none;" >
            Отмененные <span class="badge"><?= $allData['cancelled']['total'] ?></span>
        </a>
    </div>
    
    <!-- ===== КОНТЕНТ ВКЛАДКИ ===== -->
    <div class="tab-content active">
        <?php if (empty($currentData['requests'])): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет запросов в этом разделе</p>
            </div>
        <?php else: ?>
            <?php foreach ($currentData['requests'] as $request): ?>
                <div class="request-card <?= $request['status'] ?>">
                    <div class="request-header">
                        <span class="status-badge <?= $request['status'] ?>">
                            <?php
                            $statusLabels = [
                                'pending' => 'Ожидает',
                                'accepted' => 'Принят',
                                'rejected' => 'Отклонен',
                                'expired' => 'Истек',
                                'cancelled' => 'Отменен'
                            ];
                            echo $statusLabels[$request['status']] ?? $request['status'];
                            ?>
                        </span>
                        <span class="request-date"><?= date('d.m.Y H:i', strtotime($request['created_at'])) ?></span>
                    </div>
                    <div class="request-body">
                        <div class="flight-info">
                            <span class="flight-name">✈️ <?= htmlspecialchars($request['flight_name']) ?></span>
                            <span class="flight-date">📅 <?= date('d.m.Y', strtotime($request['flight_date'])) ?></span>
                            <span class="flight-time">🕐 <?= htmlspecialchars($request['flight_time']) ?></span>
                        </div>
                        <div class="passenger-info">
                            <span class="label">👤 Пассажир:</span>
                            <span class="value"><?= htmlspecialchars($request['occupant_name']) ?></span>
                            <span class="label">📋 Табельный:</span>
                            <span class="value"><?= htmlspecialchars($request['occupant_employee_id']) ?></span>
                        </div>
                        <?php if ($request['status'] === 'accepted' && $request['seat_number']): ?>
                            <div class="seat-info">
                                <span class="label">💺 Место:</span>
                                <span class="value highlight"><?= htmlspecialchars($request['seat_number']) ?></span>
                            </div>
                            <div class="accepted-by-info">
                                <span class="label">👤 Принял:</span>
                                <span class="value"><?= htmlspecialchars($request['accepted_by_name'] ?? 'Неизвестно') ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="reason-info">
                            <span class="label">📝 Причина:</span>
                            <span class="value"><?= htmlspecialchars($request['reason']) ?></span>
                        </div>
                        <?php if ($request['status'] === 'pending'): ?>
                            <div class="expires-info">
                                <span class="label">⏰ Истекает:</span>
                                <span class="value"><?= date('d.m.Y H:i', strtotime($request['expires_at'])) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="request-actions">
                        <?php if ($request['status'] === 'pending'): ?>
                            <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                            <a href="?cancel=1&id=<?= $request['id'] ?>&tab=<?= $currentTab ?>&page=<?= $page ?>" class="btn-small btn-cancel" onclick="return confirm('Отменить запрос?')">❌ Отменить</a>
                        <?php elseif ($request['status'] === 'accepted'): ?>
                            <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-success">✈️ Перейти на рейс</a>
                        <?php else: ?>
                            <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <!-- ===== ПАГИНАЦИЯ ===== -->
            <?php if ($currentData['totalPages'] > 1): ?>
                <div class="archive-pagination" style="margin-top:15px;">
                    <span class="pagination-info">
                        Страница <strong><?= $currentData['currentPage'] ?></strong> из <strong><?= $currentData['totalPages'] ?></strong>
                        (всего <?= $currentData['total'] ?> записей)
                    </span>
                    
                    <?php if ($currentData['currentPage'] > 1): ?>
                        <a href="?tab=<?= $currentTab ?>&page=1">⏮</a>
                    <?php else: ?>
                        <span class="disabled">⏮</span>
                    <?php endif; ?>
                    
                    <?php if ($currentData['currentPage'] > 1): ?>
                        <a href="?tab=<?= $currentTab ?>&page=<?= $currentData['currentPage'] - 1 ?>">◀</a>
                    <?php else: ?>
                        <span class="disabled">◀</span>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $currentData['currentPage'] - 2);
                    $endPage = min($currentData['totalPages'], $currentData['currentPage'] + 2);

                    if ($startPage > 1) {
                        echo '<a href="?tab=' . $currentTab . '&page=1">1</a>';
                        if ($startPage > 2)
                            echo '<span class="page-gap">…</span>';
                    }

                    for ($i = $startPage; $i <= $endPage; $i++):
                        if ($i == $currentData['currentPage']):
                            echo '<span class="active">' . $i . '</span>';
                        else:
                            echo '<a href="?tab=' . $currentTab . '&page=' . $i . '">' . $i . '</a>';
                        endif;
                    endfor;

                    if ($endPage < $currentData['totalPages']) {
                        if ($endPage < $currentData['totalPages'] - 1)
                            echo '<span class="page-gap">…</span>';
                        echo '<a href="?tab=' . $currentTab . '&page=' . $currentData['totalPages'] . '">' . $currentData['totalPages'] . '</a>';
                    }
                    ?>
                    
                    <?php if ($currentData['currentPage'] < $currentData['totalPages']): ?>
                        <a href="?tab=<?= $currentTab ?>&page=<?= $currentData['currentPage'] + 1 ?>">▶</a>
                    <?php else: ?>
                        <span class="disabled">▶</span>
                    <?php endif; ?>
                    
                    <?php if ($currentData['currentPage'] < $currentData['totalPages']): ?>
                        <a href="?tab=<?= $currentTab ?>&page=<?= $currentData['totalPages'] ?>">⏭</a>
                    <?php else: ?>
                        <span class="disabled">⏭</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ===== МОДАЛЬНОЕ ОКНО СОЗДАНИЯ ЗАПРОСА ===== -->
<div class="modal-overlay" id="createRequestModal" style="display:none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Создать запрос на место</h3>
            <button class="modal-close" onclick="closeCreateRequestModal()">✕</button>
        </div>
        <form method="POST" id="createRequestForm">
            <div class="modal-body">
                <div class="form-group">
                    <label>Выберите рейс <span class="required">*</span></label>
                    <input type="text" id="flightSearchInput" placeholder="🔍 Поиск рейса..." onkeyup="filterFlights()">
                    <div class="flight-select-wrapper">
                        <select name="flight_id" id="flightSelect" size="5" required>
                            <?php foreach ($activeFlights as $flight): ?>
                                <option value="<?= $flight['id'] ?>" data-name="<?= strtolower(htmlspecialchars($flight['name'])) ?>" data-date="<?= $flight['date'] ?>">
                                    ✈️ <?= htmlspecialchars($flight['name']) ?> 
                                    (<?= date('d.m.Y', strtotime($flight['date'])) ?> <?= $flight['time'] ?>)
                                    — Свободно: <?= $flight['free_seats'] ?? 0 ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (empty($activeFlights)): ?>
                        <div class="hint error">⚠️ Нет активных рейсов</div>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>ФИО подопечного <span class="required">*</span></label>
                    <input type="text" name="occupant_name" placeholder="Иванов Иван Иванович" required>
                </div>
                
                <div class="form-group">
                    <label>Табельный номер <span class="required">*</span></label>
                    <input type="text" name="occupant_employee_id" placeholder="12345" required>
                </div>
                
                <div class="form-group">
                    <label>Причина запроса <span class="required">*</span></label>
                    <textarea name="reason" placeholder="Опишите причину..." rows="3" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCreateRequestModal()">Отмена</button>
                <button type="submit" name="create_request" class="btn btn-primary" <?= empty($activeFlights) ? 'disabled' : '' ?>>
                    Отправить запрос
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>

<script>
// ===== МОДАЛЬНОЕ ОКНО =====
function openCreateRequestModal() {
    document.getElementById('createRequestModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeCreateRequestModal() {
    document.getElementById('createRequestModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Закрытие по клику вне модалки
document.getElementById('createRequestModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeCreateRequestModal();
    }
});

// ===== МИНИ-ПОИСК РЕЙСОВ =====
function filterFlights() {
    const input = document.getElementById('flightSearchInput');
    const select = document.getElementById('flightSelect');
    const filter = input.value.toLowerCase();
    const options = select.options;
    let hasVisible = false;
    
    for (let i = 0; i < options.length; i++) {
        const option = options[i];
        const text = option.textContent.toLowerCase();
        const name = option.dataset.name || '';
        const date = option.dataset.date || '';
        
        if (text.includes(filter) || name.includes(filter) || date.includes(filter)) {
            option.style.display = '';
            hasVisible = true;
        } else {
            option.style.display = 'none';
        }
    }
    
    const noResult = document.getElementById('noFlightResult');
    if (!hasVisible) {
        if (!noResult) {
            const msg = document.createElement('div');
            msg.id = 'noFlightResult';
            msg.style.cssText = 'padding:15px; text-align:center; color:#888; font-size:0.9rem;';
            msg.textContent = '📭 Рейсов не найдено';
            select.parentNode.appendChild(msg);
        }
    } else {
        if (noResult) noResult.remove();
    }
}

// Сброс поиска при закрытии модалки
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('createRequestModal');
    if (modal) {
        const observer = new MutationObserver(function() {
            if (modal.style.display === 'none') {
                const input = document.getElementById('flightSearchInput');
                if (input) {
                    input.value = '';
                    filterFlights();
                }
            }
        });
        observer.observe(modal, { attributes: true, attributeFilter: ['style'] });
    }
});
</script>