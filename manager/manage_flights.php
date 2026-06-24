<?php
session_start();
$pageTitle = 'Управление рейсами';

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

// ===== ПОЛУЧАЕМ ОТДЕЛ РУКОВОДИТЕЛЯ =====
$userDeptId = $_SESSION['user_department_id'] ?? null;
$userDeptName = $_SESSION['user_department_name'] ?? null;

$pdo = getDB();

$currentDate = getLocalDate();
$timeThreshold = getLocalTimeThreshold(10);

// ===== ПАГИНАЦИЯ =====
$perPage = 5;
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $perPage;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$dateFrom = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : null;
$dateTo = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : null;

// ===== СЧЁТ ДЛЯ ПАГИНАЦИИ =====
$countSql = "
    SELECT COUNT(*) as total
    FROM flights f
    JOIN users u ON f.created_by = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE 1=1
";
$countParams = [];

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
if ($userDeptId) {
    $countSql .= " AND f.department_id = ?";
    $countParams[] = $userDeptId;
}
$countSql .= " AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))";

$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($countParams);
$totalRecords = $stmtCount->fetch()['total'];
$totalPages = ceil($totalRecords / $perPage);

// ===== ОСНОВНОЙ ЗАПРОС С ПАГИНАЦИЕЙ =====
$sql = "
    SELECT f.*, 
           u.full_name as creator_name,
           d.name as creator_dept
    FROM flights f
    JOIN users u ON f.created_by = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE 1=1
";
$params = [];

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
if ($userDeptId) {
    $sql .= " AND f.department_id = ?";
    $params[] = $userDeptId;
}

$sql .= " AND (f.date > '$currentDate' OR (f.date = '$currentDate' AND f.time > '$timeThreshold'))";
$sql .= " ORDER BY f.date ASC, f.time ASC LIMIT $perPage OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$flights = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container manage-container">
    <h2>📋 Управление рейсами</h2>
    <p class="subtitle">Активные рейсы</p>
    
    <div class="manage-filter-section">
        <form method="GET" id="filterForm" style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; width:100%; justify-content: space-between;">
            <input type="hidden" name="page" value="1">
            <div class="filter-group">
                <label>🔍 Поиск:</label>
                <input type="text" name="search" placeholder="Название рейса..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="filter-group">
                <label>С:</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>">
            </div>
            <div class="filter-group">
                <label>По:</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>">
            </div>
            <button type="submit" class="btn-filter">Применить</button>
            <button type="button" class="btn-reset" onclick="manageResetFilter()">✕ Сбросить</button>
            <?php if ($search || $dateFrom || $dateTo): ?>
                <span class="filter-result">📊 Найдено: <strong><?= $totalRecords ?></strong> рейсов</span>
            <?php endif; ?>
        </form>
    </div>
    
    <?php if ($flights): ?>
        <?php foreach ($flights as $flight):
            $flightStatus = getFlightStatus($flight['date'], $flight['time']);
            $isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
            ?>
            <div class="manage-flight-card">
                <div class="info">
                    <div class="flight-name">
                        ✈️ <?= htmlspecialchars($flight['name'] ?? 'Рейс') ?>
                        <span class="flight-status <?= $flightStatus['class'] ?>">
                            <?= $flightStatus['label'] ?>
                        </span>
                    </div>
                    <div class="flight-meta">
                        <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                        <span>🕐 <?= htmlspecialchars($flight['time'] ?? '12:00') ?></span>
                        <span>👤 <?= htmlspecialchars($flight['creator_name'] ?? 'Неизвестно') ?>
                            <?php if (!empty($flight['creator_dept'])): ?>
                                (<?= htmlspecialchars($flight['creator_dept']) ?>)
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                <div class="actions">
                    <?php if ($isLocked): ?>
                        <a href="view_flight.php?id=<?= $flight['id'] ?>&mode=view" class="btn-small btn-view">Просмотр</a>
                    <?php else: ?>
                        <a href="view_flight.php?id=<?= $flight['id'] ?>" class="btn-small btn-view">Управлять</a>
                        <button class="btn-small btn-delete" onclick="manageDeleteFlight(<?= $flight['id'] ?>)">Удалить</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        
        <!-- ===== ПАГИНАЦИЯ ===== -->
        <?php if ($totalPages > 1): ?>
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
        <div class="manage-empty">
            <span class="icon">📭</span>
            <p>Нет активных рейсов</p>
            <a href="create_flight.php" class="btn" style="display:inline-block; margin-top:15px;">➕ Создать рейс</a>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>