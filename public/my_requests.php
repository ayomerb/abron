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
if (isManager()) {
    header('Location: /public/dashboard.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userDeptId = (int) ($_SESSION['user_department_id'] ?? 0);
$error = '';
$success = '';
$keepModalOpen = false;
$modalData = [];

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
        $keepModalOpen = true;
    } elseif (empty($occupantName)) {
        $error = 'Введите ФИО подопечного';
        $keepModalOpen = true;
    } elseif (empty($occupantEmployeeId)) {
        $error = 'Введите табельный номер';
        $keepModalOpen = true;
    } elseif (empty($reason)) {
        $error = 'Укажите причину запроса';
        $keepModalOpen = true;
    } else {
        $result = createFlightRequest($flightId, $userId, $occupantName, $occupantEmployeeId, $reason);
        if ($result['success']) {
            $success = $result['message'];
            $keepModalOpen = false;
        } else {
            $error = $result['error'];
            $keepModalOpen = true;
        }
    }

    // Если ошибка — сохраняем данные для модалки
    if ($keepModalOpen) {
        $modalData = [
            'flight_id' => $flightId,
            'occupant_name' => $occupantName,
            'occupant_employee_id' => $occupantEmployeeId,
            'reason' => $reason
        ];
    }
}

// ===== ПЕРЕМЕННЫЕ ДЛЯ СОХРАНЕНИЯ ДАННЫХ В МОДАЛКЕ =====
$modalFlightId = isset($modalData['flight_id']) ? $modalData['flight_id'] : '';
$modalOccupantName = isset($modalData['occupant_name']) ? $modalData['occupant_name'] : '';
$modalOccupantEmployeeId = isset($modalData['occupant_employee_id']) ? $modalData['occupant_employee_id'] : '';
$modalReason = isset($modalData['reason']) ? $modalData['reason'] : '';
$showModal = isset($keepModalOpen) && $keepModalOpen === true;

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
    
    <?php if ($error && !$keepModalOpen): ?>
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
<div class="modal-overlay" id="createRequestModal" style="display:<?= $showModal ? 'flex' : 'none' ?>;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Создать запрос на место</h3>
            <button class="modal-close" onclick="closeCreateRequestModal()">✕</button>
        </div>
        <form method="POST" id="createRequestForm">
            <div class="modal-body">
                <?php if ($error && $keepModalOpen): ?>
                    <div class="message error" style="margin-bottom:15px;"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                
                <div class="form-group">
    <label>Выберите рейс <span class="required">*</span></label>
    <div class="flight-select-wrapper">
        <input type="text" id="flightSearchInput" placeholder="🔍 Нажмите для выбора рейса..." readonly style="width:100%; padding:10px 14px; border:2px solid #e0e0e0; border-radius:8px; font-size:0.95rem; cursor:pointer; background:white; box-sizing:border-box;">
        <div class="flight-options-list" id="flightOptionsList" style="display:none;">
            <?php foreach ($activeFlights as $flight):
                $pdo = getDB();
                $stmt = $pdo->prepare("
                    SELECT id FROM flight_departments 
                    WHERE flight_id = ? AND department_id = ?
                ");
                $stmt->execute([$flight['id'], $userDeptId]);
                $isAvailable = $stmt->fetch() ? true : false;
                $statusClass = $isAvailable ? 'status-available' : 'status-unavailable';
                $selected = ($modalFlightId == $flight['id']) ? 'selected' : '';
                ?>
                <div class="flight-option <?= $statusClass ?> <?= $selected ?>" 
                     data-flight-id="<?= $flight['id'] ?>"
                     data-name="<?= htmlspecialchars($flight['name']) ?>"
                     data-date="<?= $flight['date'] ?>"
                     onclick="selectFlight(this)">
                    <div class="flight-option-info">
                        <span class="flight-option-name <?= $statusClass ?>"><?= htmlspecialchars($flight['name']) ?></span>
                        <span class="flight-option-date">📅 <?= date('d.m.Y', strtotime($flight['date'])) ?> 🕐 <?= $flight['time'] ?></span>
                        <span class="flight-option-seats">Свободно: <?= $flight['free_seats'] ?? 0 ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <input type="hidden" name="flight_id" id="selectedFlightId" value="<?= htmlspecialchars($modalFlightId) ?>">
    </div>
    <?php if (empty($activeFlights)): ?>
        <div class="hint error">⚠️ Нет активных рейсов</div>
    <?php endif; ?>
</div>
                
                <div class="form-group">
                    <label>ФИО подопечного <span class="required">*</span></label>
                    <input type="text" name="occupant_name" placeholder="Иванов Иван Иванович" value="<?= htmlspecialchars($modalOccupantName) ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Табельный номер <span class="required">*</span></label>
                    <input type="text" name="occupant_employee_id" placeholder="12345" value="<?= htmlspecialchars($modalOccupantEmployeeId) ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Причина запроса <span class="required">*</span></label>
                    <textarea name="reason" placeholder="Опишите причину..." rows="3" required><?= htmlspecialchars($modalReason) ?></textarea>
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

// ===== ОТКРЫТИЕ/ЗАКРЫТИЕ СПИСКА РЕЙСОВ =====
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('flightSearchInput');
    const list = document.getElementById('flightOptionsList');
    
    if (input && list) {
        function toggleList() {
            if (list.style.display === 'none') {
                list.style.display = 'block';
                // Очищаем поле поиска при открытии
                input.value = '';
                // Показываем все опции
                document.querySelectorAll('.flight-option').forEach(el => {
                    el.style.display = 'flex';
                });
                filterFlights();
            } else {
                list.style.display = 'none';
            }
        }
        
        input.addEventListener('click', toggleList);
        
        document.addEventListener('click', function(e) {
            const wrapper = document.querySelector('.flight-select-wrapper');
            if (wrapper && !wrapper.contains(e.target)) {
                list.style.display = 'none';
            }
        });
    }
});

// ===== ВЫБОР РЕЙСА =====
function selectFlight(element) {
    document.querySelectorAll('.flight-option').forEach(el => {
        el.classList.remove('selected');
    });
    
    element.classList.add('selected');
    
    const flightId = element.dataset.flightId;
    document.getElementById('selectedFlightId').value = flightId;
    
    // ===== ПОЛНАЯ ИНФОРМАЦИЯ В ПОЛЕ =====
    const flightName = element.dataset.name;
    const date = element.querySelector('.flight-option-date')?.textContent || '';
    const seats = element.querySelector('.flight-option-seats')?.textContent || '';
    const statusClass = element.classList.contains('status-available') ? 'status-available' : 'status-unavailable';
    
    const input = document.getElementById('flightSearchInput');
    
    // Формируем HTML с цветом только для названия
    const color = statusClass === 'status-available' ? '#4CAF50' : '#e53935';
    input.value = flightName + ' | ' + date + ' | ' + seats;
    input.style.color = '#333'; // основной цвет текста
    input.style.fontWeight = '400';
    
    // Сохраняем информацию о цвете в data-атрибуте для восстановления
    input.dataset.flightName = flightName;
    input.dataset.color = color;
    
    document.getElementById('flightOptionsList').style.display = 'none';
    
    // Сбрасываем фильтр
    document.querySelectorAll('.flight-option').forEach(el => {
        el.style.display = 'flex';
    });
}
// ===== ФИЛЬТРАЦИЯ РЕЙСОВ =====
function filterFlights() {
    const input = document.getElementById('flightSearchInput');
    const filter = input.value.toLowerCase();
    const options = document.querySelectorAll('.flight-option');
    let hasVisible = false;
    
    options.forEach(option => {
        const name = option.dataset.name || '';
        const date = option.dataset.date || '';
        const text = option.textContent.toLowerCase();
        
        if (text.includes(filter) || name.includes(filter) || date.includes(filter)) {
            option.style.display = 'flex';
            hasVisible = true;
        } else {
            option.style.display = 'none';
        }
    });
    
    const noResult = document.getElementById('noFlightResult');
    if (!hasVisible) {
        if (!noResult) {
            const msg = document.createElement('div');
            msg.id = 'noFlightResult';
            msg.style.cssText = 'padding:15px; text-align:center; color:#888; font-size:0.9rem;';
            msg.textContent = '📭 Рейсов не найдено';
            document.getElementById('flightOptionsList').appendChild(msg);
        }
    } else {
        if (noResult) noResult.remove();
    }
}

// ===== СБРОС ПРИ ЗАКРЫТИИ МОДАЛКИ =====
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('createRequestModal');
    if (modal) {
        const observer = new MutationObserver(function() {
            if (modal.style.display === 'none') {
                const input = document.getElementById('flightSearchInput');
                if (input) {
                    input.value = '';
                }
                document.querySelectorAll('.flight-option').forEach(el => {
                    el.classList.remove('selected');
                });
                document.getElementById('selectedFlightId').value = '';
                document.getElementById('flightOptionsList').style.display = 'none';
            }
        });
        observer.observe(modal, { attributes: true, attributeFilter: ['style'] });
    }
});

// ===== АВТО-ВОССТАНОВЛЕНИЕ ВЫБРАННОГО РЕЙСА =====
<?php if ($modalFlightId): ?>
document.addEventListener('DOMContentLoaded', function() {
    const selectedId = '<?= $modalFlightId ?>';
    document.querySelectorAll('.flight-option').forEach(el => {
        if (el.dataset.flightId === selectedId) {
            el.classList.add('selected');
            document.getElementById('flightSearchInput').value = el.dataset.name;
        }
    });
});
<?php endif; ?>

// ===== АВТО-ОТКРЫТИЕ МОДАЛКИ ПРИ ОШИБКЕ =====
<?php if ($keepModalOpen): ?>
document.addEventListener('DOMContentLoaded', function() {
    openCreateRequestModal();
});
<?php endif; ?>
</script>