<?php
// ============================================
// МОИ ЗАПРОСЫ НА МЕСТА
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
$pendingRequests = getUserRequests($userId, 'pending');
$acceptedRequests = getUserRequests($userId, 'accepted');
$rejectedRequests = getUserRequests($userId, 'rejected');
$expiredRequests = getUserRequests($userId, 'expired');
$cancelledRequests = getUserRequests($userId, 'cancelled');

// ===== АКТИВНЫЕ ЗАПРОСЫ ДЛЯ УВЕДОМЛЕНИЙ =====
$activeRequestsForOthers = getActiveRequestsForUser($userId);
$unreadCount = getUnreadNotificationsCount($userId);
?>

<div class="container my-requests-container">
    <div class="my-requests-header">
        <h2>📩 Мои запросы</h2>
        <div class="header-actions">
            <button class="btn btn-primary" onclick="openCreateRequestModal()">➕ Создать запрос</button>
            <a href="/public/dashboard.php" class="btn btn-secondary">← Назад</a>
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
        <button class="tab-btn active" data-tab="pending">
            Активные <span class="badge"><?= count($pendingRequests) ?></span>
        </button>
        <button class="tab-btn" data-tab="accepted">
            ✅ Принятые <span class="badge"><?= count($acceptedRequests) ?></span>
        </button>
        <button class="tab-btn" data-tab="rejected">
            ❌ Отклоненные <span class="badge"><?= count($rejectedRequests) ?></span>
        </button>
        <button class="tab-btn" data-tab="expired">
            ⏰ Истекшие <span class="badge"><?= count($expiredRequests) ?></span>
        </button>
        <button class="tab-btn" data-tab="cancelled">
            🗑️ Отмененные <span class="badge"><?= count($cancelledRequests) ?></span>
        </button>
    </div>
    
    <!-- ===== АКТИВНЫЕ ЗАПРОСЫ ===== -->
    <div class="tab-content active" id="tab-pending">
        <?php if (empty($pendingRequests)): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет активных запросов</p>
            </div>
        <?php else: ?>
            <?php foreach ($pendingRequests as $request): ?>
                <div class="request-card pending">
                    <div class="request-header">
                        <span class="status-badge pending">🟡 Ожидает</span>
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
                        <div class="reason-info">
                            <span class="label">📝 Причина:</span>
                            <span class="value"><?= htmlspecialchars($request['reason']) ?></span>
                        </div>
                        <div class="expires-info">
                            <span class="label">⏰ Истекает:</span>
                            <span class="value"><?= date('d.m.Y H:i', strtotime($request['expires_at'])) ?></span>
                        </div>
                    </div>
                    <div class="request-actions">
                        <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                        <a href="?cancel=1&id=<?= $request['id'] ?>" class="btn-small btn-cancel" onclick="return confirm('Отменить запрос?')">❌ Отменить</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- ===== ПРИНЯТЫЕ ЗАПРОСЫ ===== -->
    <div class="tab-content" id="tab-accepted">
        <?php if (empty($acceptedRequests)): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет принятых запросов</p>
            </div>
        <?php else: ?>
            <?php foreach ($acceptedRequests as $request): ?>
                <div class="request-card accepted">
                    <div class="request-header">
                        <span class="status-badge accepted">✅ Принят</span>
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
                        <div class="seat-info">
                            <span class="label">💺 Место:</span>
                            <span class="value highlight"><?= htmlspecialchars($request['seat_number'] ?? '—') ?></span>
                        </div>
                        <div class="accepted-by-info">
                            <span class="label">👤 Принял:</span>
                            <span class="value"><?= htmlspecialchars($request['accepted_by_name'] ?? 'Неизвестно') ?></span>
                        </div>
                        <div class="reason-info">
                            <span class="label">📝 Причина:</span>
                            <span class="value"><?= htmlspecialchars($request['reason']) ?></span>
                        </div>
                    </div>
                    <div class="request-actions">
                        <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-success">✈️ Перейти на рейс</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- ===== ОТКЛОНЕННЫЕ ЗАПРОСЫ ===== -->
    <div class="tab-content" id="tab-rejected">
        <?php if (empty($rejectedRequests)): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет отклоненных запросов</p>
            </div>
        <?php else: ?>
            <?php foreach ($rejectedRequests as $request): ?>
                <div class="request-card rejected">
                    <div class="request-header">
                        <span class="status-badge rejected">❌ Отклонен</span>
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
                        </div>
                        <div class="reason-info">
                            <span class="label">📝 Причина:</span>
                            <span class="value"><?= htmlspecialchars($request['reason']) ?></span>
                        </div>
                    </div>
                    <div class="request-actions">
                        <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- ===== ИСТЕКШИЕ ЗАПРОСЫ ===== -->
    <div class="tab-content" id="tab-expired">
        <?php if (empty($expiredRequests)): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет истекших запросов</p>
            </div>
        <?php else: ?>
            <?php foreach ($expiredRequests as $request): ?>
                <div class="request-card expired">
                    <div class="request-header">
                        <span class="status-badge expired">⏰ Истек</span>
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
                        </div>
                    </div>
                    <div class="request-actions">
                        <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- ===== ОТМЕНЕННЫЕ ЗАПРОСЫ ===== -->
    <div class="tab-content" id="tab-cancelled">
        <?php if (empty($cancelledRequests)): ?>
            <div class="empty-state">
                <span class="icon">📭</span>
                <p>Нет отмененных запросов</p>
            </div>
        <?php else: ?>
            <?php foreach ($cancelledRequests as $request): ?>
                <div class="request-card cancelled">
                    <div class="request-header">
                        <span class="status-badge cancelled">🗑️ Отменен</span>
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
                        </div>
                    </div>
                    <div class="request-actions">
                        <a href="/public/booking.php?flight_id=<?= $request['flight_id'] ?>" class="btn-small btn-view">👁️ Просмотр рейса</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ===== МОДАЛЬНОЕ ОКНО СОЗДАНИЯ ЗАПРОСА ===== -->
<div class="modal-overlay" id="createRequestModal" style="display:none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>📩 Создать запрос на место</h3>
            <button class="modal-close" onclick="closeCreateRequestModal()">✕</button>
        </div>
        <form method="POST" id="createRequestForm">
            <div class="modal-body">
                <div class="form-group">
                    <label>Выберите рейс <span class="required">*</span></label>
                    <select name="flight_id" required>
                        <option value="">— Выберите рейс —</option>
                        <?php foreach ($activeFlights as $flight): ?>
                            <option value="<?= $flight['id'] ?>">
                                ✈️ <?= htmlspecialchars($flight['name']) ?> 
                                (<?= date('d.m.Y', strtotime($flight['date'])) ?> <?= $flight['time'] ?>)
                                — Свободно: <?= $flight['free_seats'] ?? 0 ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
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
                    📨 Отправить запрос
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>

<script>
// ===== ВКЛАДКИ =====
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        
        const tabId = this.dataset.tab;
        document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
        document.getElementById('tab-' + tabId).classList.add('active');
    });
});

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
</script>