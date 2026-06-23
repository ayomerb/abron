<?php
// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ЗАПУСКАЕМ СЕССИЮ =====
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== АВТОМАТИЧЕСКАЯ ОЧИСТКА =====
autoCleanup();

$pageTitle = 'Личный кабинет';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn()) {
    header('Location: /public/login.php');
    exit;
}

$userLogin = $_SESSION['user_login'];
$isAdmin = isAdmin();
$userId = $_SESSION['user_id'];
$pdo = getDB();

$currentDate = getLocalDate();
$timeThreshold = getLocalTimeThreshold(10);

// ===== ДЛЯ АДМИНИСТРАТОРА (С ФИЛЬТРОМ ПО ОТДЕЛУ) =====
if ($isAdmin) {
    $userDeptId = $_SESSION['user_department_id'] ?? null;

    if ($userDeptId) {
        $stmt = $pdo->prepare("
            SELECT
                f.*,
                u.full_name as creator_name,
                d.name as creator_dept,
                (SELECT COUNT(*) FROM seats WHERE flight_id = f.id) as total_seats,
                (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND status = 'booked') as booked_seats,
                (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND status = 'free') as free_seats,
                (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = 999 AND status = 'free') as common_free
            FROM flights f
            JOIN users u ON f.created_by = u.id
            LEFT JOIN departments d ON u.department_id = d.id
            WHERE f.department_id = ?
              AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))
            ORDER BY f.date ASC, f.time ASC
            LIMIT 3
        ");
        $stmt->execute([$userDeptId]);
        $upcomingFlights = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $upcomingFlights = getUpcomingFlights(3);
    }
}

// ===== ДЛЯ ПОЛЬЗОВАТЕЛЯ =====
else {
    $userDeptId = $_SESSION['user_department_id'] ?? null;

    // ===== ПАГИНАЦИЯ ДЛЯ ПОЛЬЗОВАТЕЛЯ =====
    $perPage = 5;
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $offset = ($page - 1) * $perPage;

    if ($userDeptId) {
        // Ближайшие рейсы (первые 3) - без пагинации
        $stmt = $pdo->prepare("
            SELECT DISTINCT f.*, u.full_name as creator_name, d.name as creator_dept,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = ? AND status = 'free') as dept_free,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = 999 AND status = 'free') as common_free,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND (department_id = ? OR department_id = 999)) as dept_seats
            FROM flights f
            JOIN flight_departments fd ON fd.flight_id = f.id
            JOIN users u ON f.created_by = u.id
            LEFT JOIN departments d ON u.department_id = d.id
            WHERE fd.department_id = ? 
              AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))
            ORDER BY f.date ASC, f.time ASC
            LIMIT 3
        ");
        $stmt->execute([$userDeptId, $userDeptId, $userDeptId]);
        $upcomingFlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // ===== ВСЕ РЕЙСЫ С ПАГИНАЦИЕЙ (по 5) =====
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        $dateFrom = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : null;
        $dateTo = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : null;

        // Считаем общее количество для пагинации
        $countSql = "
            SELECT COUNT(DISTINCT f.id) as total
            FROM flights f
            JOIN flight_departments fd ON fd.flight_id = f.id
            WHERE fd.department_id = ?
              AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))
        ";
        $countParams = [$userDeptId];

        if ($search) {
            $countSql .= " AND f.name LIKE ?";
            $countParams[] = '%' . $search . '%';
        }
        if ($dateFrom && $dateTo) {
            $countSql .= " AND f.date BETWEEN ? AND ?";
            $countParams[] = $dateFrom;
            $countParams[] = $dateTo;
        } elseif ($dateFrom) {
            $countSql .= " AND f.date >= ?";
            $countParams[] = $dateFrom;
        } elseif ($dateTo) {
            $countSql .= " AND f.date <= ?";
            $countParams[] = $dateTo;
        }

        $stmt = $pdo->prepare($countSql);
        $stmt->execute($countParams);
        $totalRecords = $stmt->fetch()['total'];
        $totalPages = ceil($totalRecords / $perPage);

        // Основной запрос с пагинацией
        $sql = "
            SELECT DISTINCT f.*, u.full_name as creator_name, d.name as creator_dept,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = ? AND status = 'free') as dept_free,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND department_id = 999 AND status = 'free') as common_free,
                   (SELECT COUNT(*) FROM seats WHERE flight_id = f.id AND (department_id = ? OR department_id = 999)) as dept_seats
            FROM flights f
            JOIN flight_departments fd ON fd.flight_id = f.id
            JOIN users u ON f.created_by = u.id
            LEFT JOIN departments d ON u.department_id = d.id
            WHERE fd.department_id = ?
              AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))
        ";
        $params = [$userDeptId, $userDeptId, $userDeptId];

        if ($search) {
            $sql .= " AND f.name LIKE ?";
            $params[] = '%' . $search . '%';
        }
        if ($dateFrom && $dateTo) {
            $sql .= " AND f.date BETWEEN ? AND ?";
            $params[] = $dateFrom;
            $params[] = $dateTo;
        } elseif ($dateFrom) {
            $sql .= " AND f.date >= ?";
            $params[] = $dateFrom;
        } elseif ($dateTo) {
            $sql .= " AND f.date <= ?";
            $params[] = $dateTo;
        }

        $sql .= " ORDER BY f.date ASC, f.time ASC LIMIT $perPage OFFSET $offset";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $allFlights = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $upcomingFlights = [];
        $allFlights = [];
        $totalPages = 0;
        $page = 1;
    }
}
?>

<div class="container dash-container">
    <?php if ($isAdmin): ?>
        <!-- ========== РУКОВОДИТЕЛЬ ========== -->
        <div class="dash-admin-panel">
            <div class="dash-card">
                <div class="icon">✈️</div>
                <h3>Создать рейс</h3>
                <p>Зарегистрируйте новый рейс с отделами и местами</p>
                <a href="/admin/create_flight.php" class="btn">Создать рейс</a>
            </div>
            <div class="dash-card">
                <div class="icon">📋</div>
                <h3>Управление рейсами</h3>
                <p>Просмотр и управление всеми созданными рейсами</p>
                <a href="/admin/manage_flights.php" class="btn btn-secondary">Перейти</a>
            </div>
            <div class="dash-card" style="grid-column: 1 / -1;">
                <div class="icon">📦</div>
                <h3>Архив рейсов</h3>
                <p>Просмотр всех рейсов с полной историей</p>
                <a href="/admin/archived_flights.php" class="btn btn-secondary">Перейти</a>
            </div>
        </div>
        
        <div class="dash-flights-section">
            <div class="dash-section-header">
                <h3>✈️ Ближайшие рейсы <span class="badge">3</span></h3>
            </div>
            
            <?php if ($upcomingFlights): ?>
                <div class="dash-flights-grid">
                    <?php foreach ($upcomingFlights as $flight):
                        $flightStatus = getFlightStatus($flight['date'], $flight['time']);
                        $isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
                        ?>
                        <div class="dash-flight-card">
                            <div>
                                <div class="dash-flight-name">
                                    ✈️ <?= htmlspecialchars($flight['name'] ?? 'Рейс') ?>
                                    <span class="flight-status <?= $flightStatus['class'] ?>">
                                        <?= $flightStatus['label'] ?>
                                    </span>
                                </div>
                                <div class="dash-flight-meta">
                                    <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                                    <span>🕐 <?= htmlspecialchars($flight['time'] ?? '12:00') ?></span>
                                </div>
                                <div class="dash-flight-creator">👤 <?= htmlspecialchars($flight['creator_name'] ?? 'Неизвестно') ?>
                                    <?php if (!empty($flight['creator_dept'])): ?>
                                        (<?= htmlspecialchars($flight['creator_dept']) ?>)
                                    <?php endif; ?>
                                </div>
                                <div class="dash-flight-stats">
                                    <span class="stat">Всего: <span class="num"><?= $flight['total_seats'] ?? 0 ?></span></span>
                                    <span class="stat">Свободно: <span class="num free"><?= $flight['free_seats'] ?? 0 ?></span></span>
                                    <span class="stat">Занято: <span class="num booked"><?= $flight['booked_seats'] ?? 0 ?></span></span>
                                    <span class="stat">Общие: <span class="num common"><?= $flight['common_free'] ?? 0 ?></span></span>
                                </div>
                            </div>
                            <?php if ($isLocked): ?>
                                <a href="/admin/view_flight.php?id=<?= $flight['id'] ?>&mode=view" class="btn-select">Просмотр</a>
                            <?php else: ?>
                                <a href="/admin/view_flight.php?id=<?= $flight['id'] ?>" class="btn-select">Управлять</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="dash-empty">
                    <span class="icon">📭</span>
                    <p>Нет ближайших рейсов</p>
                    <a href="/admin/create_flight.php" class="btn" style="display:inline-block; margin-top:10px;">➕ Создать рейс</a>
                </div>
            <?php endif; ?>
        </div>
        
    <?php else: ?>
        <!-- ========== ПОЛЬЗОВАТЕЛЬ ========== -->
        <div class="dash-flights-section">
            <div class="dash-section-header">
                <h3>✈️ Доступные рейсы <span class="badge"><?= $totalRecords ?? 0 ?></span></h3>
            </div>
            
            <div class="dash-flights-list-container">
                <form method="GET" class="dash-filter-section" id="filterForm">
                    <div class="filter-group">
                        <label>🔍 Поиск:</label>
                        <input type="text" name="search" placeholder="Название рейса..." value="<?= htmlspecialchars($search ?? '') ?>">
                    </div>
                    <div class="filter-group">
                        <label>📅 С:</label>
                        <input type="date" name="date_from" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                    </div>
                    <div class="filter-group">
                        <label>По:</label>
                        <input type="date" name="date_to" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn-filter">🔍 Применить</button>
                    <button type="button" class="btn-reset" onclick="dashResetFilter()">✕ Сбросить</button>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['date_from']) || isset($_GET['date_to'])): ?>
                        <span class="filter-result">Найдено: <strong><?= $totalRecords ?? 0 ?></strong> рейсов</span>
                    <?php endif; ?>
                </form>
                
                <?php if ($allFlights && count($allFlights) > 0): ?>
                    <div class="dash-flights-list">
                        <?php
                        $upcomingIds = [];
                        foreach ($upcomingFlights as $uf) {
                            $upcomingIds[] = $uf['id'];
                        }

                        foreach ($allFlights as $flight):
                            $isUpcoming = in_array($flight['id'], $upcomingIds);
                            $totalFree = ($flight['dept_free'] ?? 0) + ($flight['common_free'] ?? 0);
                            $totalSeats = $flight['dept_seats'] ?? 0;
                            $flightStatus = getFlightStatus($flight['date'], $flight['time']);
                            $isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
                            ?>
                            <div class="dash-flight-row <?= $isUpcoming ? 'upcoming' : '' ?>">
                                <div class="dash-flight-info">
                                    <div class="dash-flight-name">
                                        ✈️ <?= htmlspecialchars($flight['name'] ?? 'Рейс') ?>
                                        <span class="flight-status <?= $flightStatus['class'] ?>">
                                            <?= $flightStatus['label'] ?>
                                        </span>
                                        <?php if ($isUpcoming): ?>
                                            <span class="badge-upcoming">Ближайший</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="dash-flight-meta">
                                        <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                                        <span>🕐 <?= htmlspecialchars($flight['time'] ?? '12:00') ?></span>
                                        <span>👤 <?= htmlspecialchars($flight['creator_name'] ?? 'Неизвестно') ?>
                                            <?php if (!empty($flight['creator_dept'])): ?>
                                                (<?= htmlspecialchars($flight['creator_dept']) ?>)
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="dash-flight-stats-row">
                                        <span class="stat">Ваш отдел: <span class="num"><?= $totalSeats ?></span></span>
                                        <span class="stat">Свободно: <span class="num free"><?= $flight['dept_free'] ?? 0 ?></span></span>
                                        <span class="stat">Общий: <span class="num common"><?= $flight['common_free'] ?? 0 ?></span></span>
                                        <span class="stat">Занято: <span class="num booked"><?= $totalSeats - $totalFree ?></span></span>
                                    </div>
                                </div>
                                <?php if ($isLocked): ?>
                                    <a href="/public/booking.php?flight_id=<?= $flight['id'] ?>&mode=view" class="btn-select">Просмотр</a>
                                <?php else: ?>
                                    <a href="/public/booking.php?flight_id=<?= $flight['id'] ?>" class="btn-select">Выбрать места</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- ===== ПАГИНАЦИЯ ДЛЯ ПОЛЬЗОВАТЕЛЯ ===== -->
                    <?php if (isset($totalPages) && $totalPages > 1): ?>
                        <div class="archive-pagination" style="margin-top:15px;">
                            <span class="pagination-info">
                                Страница <strong><?= $page ?></strong> из <strong><?= $totalPages ?></strong>
                                (всего <?= $totalRecords ?> рейсов)
                            </span>
                            
                            <?php if ($page > 1): ?>
                                <a href="?page=1<?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>">⏮</a>
                            <?php else: ?>
                                <span class="disabled">⏮</span>
                            <?php endif; ?>
                            
                            <?php if ($page > 1): ?>
                                <a href="?page=<?= $page - 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>">◀</a>
                            <?php else: ?>
                                <span class="disabled">◀</span>
                            <?php endif; ?>
                            
                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);

                            if ($startPage > 1) {
                                echo '<a href="?page=1' . (isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '') . (isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '') . (isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '') . '">1</a>';
                                if ($startPage > 2)
                                    echo '<span class="page-gap">…</span>';
                            }

                            for ($i = $startPage; $i <= $endPage; $i++):
                                ?>
                                <?php if ($i == $page): ?>
                                    <span class="active"><?= $i ?></span>
                                <?php else: ?>
                                    <a href="?page=<?= $i ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php
                            if ($endPage < $totalPages) {
                                if ($endPage < $totalPages - 1)
                                    echo '<span class="page-gap">…</span>';
                                echo '<a href="?page=' . $totalPages . (isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '') . (isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '') . (isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '') . '">' . $totalPages . '</a>';
                            }
                            ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?= $page + 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>">▶</a>
                            <?php else: ?>
                                <span class="disabled">▶</span>
                            <?php endif; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?= $totalPages ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>">⏭</a>
                            <?php else: ?>
                                <span class="disabled">⏭</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <div class="dash-empty">
                        <span class="icon">📭</span>
                        <p>Нет доступных рейсов для вашего отдела</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>