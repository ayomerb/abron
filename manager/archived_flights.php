<?php
session_start();
$pageTitle = 'Архив рейсов';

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

$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$perPage = 5;
$offset = ($page - 1) * $perPage;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$dateFrom = isset($_GET['date_from']) && !empty($_GET['date_from']) ? $_GET['date_from'] : null;
$dateTo = isset($_GET['date_to']) && !empty($_GET['date_to']) ? $_GET['date_to'] : null;

// ===== СЧЁТ ДЛЯ ПАГИНАЦИИ =====
$countSql = "
    SELECT COUNT(*) as total
    FROM archived_flights af
    JOIN users u ON af.created_by = u.id
    WHERE 1=1
";
$countParams = [];

if ($search) {
    $countSql .= " AND af.name LIKE ?";
    $countParams[] = '%' . $search . '%';
}
if ($dateFrom && $dateTo) {
    $countSql .= " AND af.date BETWEEN ? AND ?";
    $countParams[] = $dateFrom;
    $countParams[] = $dateTo;
} elseif ($dateFrom) {
    $countSql .= " AND af.date >= ?";
    $countParams[] = $dateFrom;
} elseif ($dateTo) {
    $countSql .= " AND af.date <= ?";
    $countParams[] = $dateTo;
}

// ===== ФИЛЬТР ПО СОЗДАТЕЛЮ (руководитель видит свои рейсы) =====
if ($userDeptId) {
    $countSql .= " AND u.department_id = ?";
    $countParams[] = $userDeptId;
}

$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($countParams);
$totalRecords = $stmtCount->fetch()['total'] ?? 0;
$totalPages = ceil($totalRecords / $perPage);

// ===== ОСНОВНОЙ ЗАПРОС (MySQL) =====
$sql = "
    SELECT af.*, 
           u.full_name as creator_name,
           d.name as creator_dept
    FROM archived_flights af
    JOIN users u ON af.created_by = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE 1=1
";
$params = [];

if ($search) {
    $sql .= " AND af.name LIKE ?";
    $params[] = '%' . $search . '%';
}
if ($dateFrom && $dateTo) {
    $sql .= " AND af.date BETWEEN ? AND ?";
    $params[] = $dateFrom;
    $params[] = $dateTo;
} elseif ($dateFrom) {
    $sql .= " AND af.date >= ?";
    $params[] = $dateFrom;
} elseif ($dateTo) {
    $sql .= " AND af.date <= ?";
    $params[] = $dateTo;
}

// ===== ФИЛЬТР ПО СОЗДАТЕЛЮ =====
if ($userDeptId) {
    $sql .= " AND u.department_id = ?";
    $params[] = $userDeptId;
}

// ===== MySQL: LIMIT и OFFSET =====
$sql .= " ORDER BY 
    CASE af.status 
        WHEN 'active' THEN 1 
        WHEN 'cancelled' THEN 2 
        WHEN 'completed' THEN 2 
        ELSE 3 
    END, 
    af.date DESC, 
    af.time DESC 
    LIMIT " . (int) $perPage . " OFFSET " . (int) $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$archivedFlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== КОЛИЧЕСТВО АКТИВНЫХ РЕЙСОВ =====
$activeCountSql = "SELECT COUNT(*) FROM flights f WHERE 1=1";
$activeParams = [];

if ($userDeptId) {
    $activeCountSql .= " AND f.department_id = ?";
    $activeParams[] = $userDeptId;
}

$stmtActive = $pdo->prepare($activeCountSql);
$stmtActive->execute($activeParams);
$activeCount = $stmtActive->fetchColumn();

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

function buildPaginationUrl($page)
{
    $params = $_GET;
    $params['page'] = $page;
    return '?' . http_build_query($params);
}
?>

<div class="container archive-container">
    <h2>📦 Архив рейсов</h2>
    <p class="subtitle">Все рейсы с полной историей изменений</p>
    
    <div class="archive-filter-section">
        <form method="GET" id="filterForm" style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; width:100%;">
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
            <button type="button" class="btn-reset" onclick="archiveResetFilter()">✕ Сбросить</button>
            
            <?php if ($search || $dateFrom || $dateTo): ?>
                <span class="filter-result">Найдено: <strong><?= $totalRecords ?></strong> рейсов</span>
            <?php endif; ?>
        </form>
    </div>
    
    <div class="archive-stats">
        <div class="stat-card">
            <div class="number"><?= $totalRecords ?></div>
            <div class="label">Всего в архиве</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= $activeCount ?></div>
            <div class="label">Активных рейсов</div>
        </div>
        <div class="stat-card">
            <div class="number"><?= $totalPages ?></div>
            <div class="label">Страниц</div>
        </div>
    </div>
    
    <?php if (!empty($archivedFlights) && is_array($archivedFlights)): ?>
        <?php foreach ($archivedFlights as $flight):
            $flightStatus = getFlightStatus($flight['date'], $flight['time'], $flight['status'] ?? null);
            ?>
            <div class="archive-flight-card">
                <div class="info">
                    <div class="flight-name">
                        ✈️ <?php
                        if ($search) {
                            echo preg_replace('/(' . preg_quote($search, '/') . ')/i', '<span class="archive-highlight">$1</span>', htmlspecialchars($flight['name'] ?? 'Рейс'));
                        } else {
                            echo htmlspecialchars($flight['name'] ?? 'Рейс');
                        }
                        ?>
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
                    <a href="view_archived.php?id=<?= $flight['id'] ?>" class="btn-small btn-view">Просмотр</a>
                </div>
            </div>
        <?php endforeach; ?>
        
        <?php if ($totalPages > 1): ?>
        <div class="archive-pagination">
            <span class="pagination-info">
                Страница <strong><?= $page ?></strong> из <strong><?= $totalPages ?></strong>
            </span>
            
            <?php if ($page > 1): ?>
                <a href="<?= buildPaginationUrl(1) ?>">⏮</a>
            <?php else: ?>
                <span class="disabled">⏮</span>
            <?php endif; ?>
            
            <?php if ($page > 1): ?>
                <a href="<?= buildPaginationUrl($page - 1) ?>">◀</a>
            <?php else: ?>
                <span class="disabled">◀</span>
            <?php endif; ?>
            
            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);

            if ($startPage > 1) {
                echo '<a href="' . buildPaginationUrl(1) . '">1</a>';
                if ($startPage > 2)
                    echo '<span class="page-gap">…</span>';
            }

            for ($i = $startPage; $i <= $endPage; $i++):
                ?>
                <?php if ($i == $page): ?>
                    <span class="active"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= buildPaginationUrl($i) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            
            <?php
            if ($endPage < $totalPages) {
                if ($endPage < $totalPages - 1)
                    echo '<span class="page-gap">…</span>';
                echo '<a href="' . buildPaginationUrl($totalPages) . '">' . $totalPages . '</a>';
            }
            ?>
            
            <?php if ($page < $totalPages): ?>
                <a href="<?= buildPaginationUrl($page + 1) ?>">▶</a>
            <?php else: ?>
                <span class="disabled">▶</span>
            <?php endif; ?>
            
            <?php if ($page < $totalPages): ?>
                <a href="<?= buildPaginationUrl($totalPages) ?>">⏭</a>
            <?php else: ?>
                <span class="disabled">⏭</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
    <?php else: ?>
        <div class="archive-empty">
            <span class="icon">📭</span>
            <p><?= ($search || $dateFrom || $dateTo) ? 'Рейсов по вашему запросу не найдено' : 'Архив пуст' ?></p>
            <?php if ($search || $dateFrom || $dateTo): ?>
                <button class="btn" onclick="archiveResetFilter()" style="margin-top:15px;">✕ Сбросить фильтр</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>