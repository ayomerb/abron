<?php
session_start();

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'manager') {
    die('Доступ запрещён. Только для администратора.');
}

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

$pdo = getDB();

// ===== СПИСОК ТАБЛИЦ (MySQL) =====
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

// ===== ПАРАМЕТРЫ ПАГИНАЦИИ =====
$perPage = 10;
$currentTable = isset($_GET['table']) ? $_GET['table'] : null;
$currentPage = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';

// ===== ФУНКЦИЯ ДЛЯ ПОСТРОЕНИЯ ССЫЛОК =====
function buildPaginationUrl($table, $page, $search = '')
{
    $url = '?table=' . urlencode($table) . '&page=' . $page;
    if (!empty($search)) {
        $url .= '&search=' . urlencode($search);
    }
    return $url . '#table-content';
}

// ===== ОБРАБОТКА ОЧИСТКИ БД =====
$cleanMessage = '';
$cleanError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clean_database'])) {
    $confirm = isset($_POST['confirm_clean']) && $_POST['confirm_clean'] === 'yes';

    if (!$confirm) {
        $cleanError = '⚠️ Подтвердите очистку базы данных!';
    } else {
        try {
            $pdo = getDB();
            $pdo->beginTransaction();

            $pdo->exec("UPDATE seats SET status = 'free', booked_by = NULL WHERE status = 'booked'");
            $pdo->exec("DELETE FROM seats");
            $pdo->exec("DELETE FROM flight_departments");
            $pdo->exec("DELETE FROM flights");
            // MySQL: сброс автоинкремента
            $pdo->exec("ALTER TABLE seats AUTO_INCREMENT = 1");
            $pdo->exec("ALTER TABLE flight_departments AUTO_INCREMENT = 1");
            $pdo->exec("ALTER TABLE flights AUTO_INCREMENT = 1");

            $pdo->commit();
            $cleanMessage = '✅ База данных успешно очищена! Все рейсы, места и бронирования удалены. Пользователи и отделы сохранены.';

        } catch (PDOException $e) {
            if (isset($pdo)) {
                $pdo->rollBack();
            }
            $cleanError = '❌ Ошибка при очистке БД: ' . $e->getMessage();
        }
    }
}
?>

<div class="container">
    <div class="viewdb-controls">
        <h3>🛠️ Управление базой данных</h3>
        
        <?php if ($cleanMessage): ?>
            <div class="message success"><?= htmlspecialchars($cleanMessage) ?></div>
        <?php endif; ?>
        <?php if ($cleanError): ?>
            <div class="message error"><?= htmlspecialchars($cleanError) ?></div>
        <?php endif; ?>
        
        <div class="clean-form">
            <p class="warning">ВНИМАНИЕ! Это действие удалит ВСЕ рейсы, места и бронирования.</p>
            <p style="color:#888; font-size:0.9rem; margin:5px 0;">Пользователи и отделы будут сохранены.</p>
            
            <form method="POST" onsubmit="return viewdbConfirmClean()">
                <label>
                    <input type="checkbox" name="confirm_clean" value="yes" required>
                    Я подтверждаю, что хочу полностью очистить базу данных (рейсы, места, бронирования)
                </label>
                <br>
                <button type="submit" name="clean_database" class="btn-danger" id="cleanBtn" disabled>
                    Очистить базу данных
                </button>
            </form>
        </div>
    </div>

    <!-- ===== ВЫБОР ТАБЛИЦЫ ===== -->
    <div class="viewdb-table-selector">
        <?php foreach ($tables as $table): ?>
            <?php if (strpos($table, 'sqlite_') === 0)
                continue; ?>
            <a href="?table=<?= urlencode($table) ?>&page=1#table-content" 
               class="table-btn <?= ($currentTable === $table) ? 'active' : 'inactive' ?>">
                <?= htmlspecialchars($table) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- ===== ПОИСК ===== -->
    <?php if ($currentTable && in_array($currentTable, $tables)): ?>
        <div class="viewdb-search" style="display:flex; gap:10px; margin:15px 0; padding:15px 20px; background:rgba(255,255,255,0.05); 
        border-radius:12px; align-items:center; flex-wrap:wrap;">
            <form method="GET" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                <input type="hidden" name="table" value="<?= htmlspecialchars($currentTable) ?>">
                <input type="hidden" name="page" value="1">
                <input type="text" name="search" placeholder="Поиск по всем полям" 
                       value="<?= htmlspecialchars($searchQuery) ?>"
                       style="flex:1; min-width:200px; padding:10px 16px; border:2px solid #2a3a5a; border-radius:8px;
                       background:#1a2a3a; color:#e0e6f0; font-size:1rem; transition:border-color 0.3s;">
                <button type="submit" class="btn-search" style="padding:12px 28px; background:linear-gradient(135deg, #667eea, #764ba2); color:#fff; border:none; border-radius:8px; font-weight:600; font-size:1rem; cursor:pointer; transition:all 0.3s ease;">
                    Найти
                </button>
                <?php if (!empty($searchQuery)): ?>
                    <a href="?table=<?= urlencode($currentTable) ?>&page=1#table-content" 
                       class="btn-reset" style="padding:10px 28px; background:#e53935; color:#fff; border-radius:8px; text-decoration:none; font-weight:600; font-size:1rem; transition:all 0.3s ease;">
                        Сбросить
                    </a>
                <?php endif; ?>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== ТЕКУЩАЯ ТАБЛИЦА С ПАГИНАЦИЕЙ ===== -->
    <div id="table-content">
        <?php if ($currentTable && in_array($currentTable, $tables)): ?>
            <?php
            $offset = ($currentPage - 1) * $perPage;

            // ===== СТРОИМ ЗАПРОС С ПОИСКОМ =====
            $whereClause = '';
            $params = [];

            // Получаем колонки таблицы (MySQL)
            $stmtCols = $pdo->query("DESCRIBE $currentTable");
            $colsInfo = $stmtCols->fetchAll(PDO::FETCH_ASSOC);
            $columns = array_column($colsInfo, 'Field');

            // ===== МАППИНГ ДЛЯ СТАТУСОВ =====
            $statusMap = [
                'свободно' => 'free',
                'свободен' => 'free',
                'свободна' => 'free',
                'свободное' => 'free',
                'занято' => 'booked',
                'занят' => 'booked',
                'занята' => 'booked',
                'занятое' => 'booked',
            ];

            if (!empty($searchQuery)) {
                $searchTerms = explode(' ', $searchQuery);
                $conditions = [];

                foreach ($searchTerms as $term) {
                    if (empty($term))
                        continue;
                    $termLower = mb_strtolower($term);
                    $termConditions = [];

                    foreach ($columns as $col) {
                        if ($col === 'status') {
                            if (isset($statusMap[$termLower])) {
                                $mappedValue = $statusMap[$termLower];
                                if ($mappedValue === null) {
                                    $termConditions[] = "$col IS NULL";
                                } else {
                                    $termConditions[] = "$col = ?";
                                    $params[] = $mappedValue;
                                }
                            } else {
                                $termConditions[] = "$col LIKE ?";
                                $params[] = '%' . $term . '%';
                            }
                        } else {
                            $termConditions[] = "$col LIKE ?";
                            $params[] = '%' . $term . '%';
                        }
                    }

                    if (!empty($termConditions)) {
                        $conditions[] = '(' . implode(' OR ', $termConditions) . ')';
                    }
                }

                if (!empty($conditions)) {
                    $whereClause = ' WHERE ' . implode(' AND ', $conditions);
                }
            }

            // ===== СЧЁТ С УЧЁТОМ ПОИСКА =====
            $countSql = "SELECT COUNT(*) FROM $currentTable" . $whereClause;
            $stmtCount = $pdo->prepare($countSql);
            $stmtCount->execute($params);
            $totalCount = $stmtCount->fetchColumn();
            $totalPages = ceil($totalCount / $perPage);

            // ===== ОСНОВНОЙ ЗАПРОС С УЧЁТОМ ПОИСКА =====
            $sql = "SELECT * FROM $currentTable" . $whereClause . " LIMIT $perPage OFFSET $offset";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <div class="viewdb-table-block">
                <h2>
                    <span>
                        📋 <?= htmlspecialchars($currentTable) ?>
                        <span class="count">
                            (<?= $totalCount ?> записей
                            <?php if (!empty($searchQuery)): ?>
                                , найдено по запросу "<?= htmlspecialchars($searchQuery) ?>"
                            <?php endif; ?>
                            , страница <?= $currentPage ?> из <?= $totalPages ?>)
                        </span>
                    </span>
                </h2>
                
                <div class="viewdb-table-content">
                    <?php if (!empty($rows)): ?>
                        <table>
                            <thead>
                                <tr>
                                    <?php foreach ($columns as $col): ?>
                                        <th><?= htmlspecialchars($col) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <?php foreach ($columns as $col): ?>
                                            <td>
                                                <?php
                                                $value = $row[$col];

                                                if ($col === 'status') {
                                                    if ($value === 'free') {
                                                        echo '<span class="status-free">Свободно</span>';
                                                    } elseif ($value === 'booked') {
                                                        echo '<span class="status-booked">Занято</span>';
                                                    } else {
                                                        echo htmlspecialchars($value);
                                                    }
                                                } elseif ($col === 'role') {
                                                    if ($value === 'manager') {
                                                        echo '<span class="badge badge-purple">Админ</span>';
                                                    } else {
                                                        echo '<span class="badge badge-blue">Пользователь</span>';
                                                    }
                                                } elseif ($col === 'password_hash') {
                                                    echo '<span class="json-cell">' . substr($value, 0, 30) . '...</span>';
                                                } elseif ($col === 'created_at' || $col === 'updated_at' || $col === 'archived_at') {
                                                    echo $value ? date('d.m.Y H:i:s', strtotime($value)) : '—';
                                                } elseif ($col === 'date') {
                                                    echo $value ? date('d.m.Y', strtotime($value)) : '—';
                                                } elseif ($value === null) {
                                                    echo '<span style="color:#ff9800;">NULL</span>';
                                                } elseif (is_numeric($value) && strlen($value) > 10) {
                                                    echo number_format($value);
                                                } elseif ($col === 'seats_data' || $col === 'departments_data') {
                                                    $decoded = json_decode($value, true);
                                                    if (is_array($decoded)) {
                                                        echo '<span class="json-cell">' . count($decoded) . ' записей</span>';
                                                    } else {
                                                        echo '<span class="json-cell">' . substr(htmlspecialchars($value), 0, 50) . '...</span>';
                                                    }
                                                } else {
                                                    echo htmlspecialchars($value);
                                                }
                                                ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- ===== ПАГИНАЦИЯ ===== -->
                        <?php if ($totalPages > 1): ?>
                            <div class="archive-pagination" style="margin-top:15px;">
                                <span class="pagination-info">
                                    Страница <strong><?= $currentPage ?></strong> из <strong><?= $totalPages ?></strong>
                                </span>
                                
                                <?php if ($currentPage > 1): ?>
                                    <a href="<?= buildPaginationUrl($currentTable, 1, $searchQuery) ?>">⏮</a>
                                <?php else: ?>
                                    <span class="disabled">⏮</span>
                                <?php endif; ?>
                                
                                <?php if ($currentPage > 1): ?>
                                    <a href="<?= buildPaginationUrl($currentTable, $currentPage - 1, $searchQuery) ?>">◀</a>
                                <?php else: ?>
                                    <span class="disabled">◀</span>
                                <?php endif; ?>
                                
                                <?php
                                $startPage = max(1, $currentPage - 2);
                                $endPage = min($totalPages, $currentPage + 2);

                                if ($startPage > 1) {
                                    echo '<a href="' . buildPaginationUrl($currentTable, 1, $searchQuery) . '">1</a>';
                                    if ($startPage > 2)
                                        echo '<span class="page-gap">…</span>';
                                }

                                for ($i = $startPage; $i <= $endPage; $i++):
                                    if ($i == $currentPage):
                                        echo '<span class="active">' . $i . '</span>';
                                    else:
                                        echo '<a href="' . buildPaginationUrl($currentTable, $i, $searchQuery) . '">' . $i . '</a>';
                                    endif;
                                endfor;

                                if ($endPage < $totalPages) {
                                    if ($endPage < $totalPages - 1)
                                        echo '<span class="page-gap">…</span>';
                                    echo '<a href="' . buildPaginationUrl($currentTable, $totalPages, $searchQuery) . '">' . $totalPages . '</a>';
                                }
                                ?>
                                
                                <?php if ($currentPage < $totalPages): ?>
                                    <a href="<?= buildPaginationUrl($currentTable, $currentPage + 1, $searchQuery) ?>">▶</a>
                                <?php else: ?>
                                    <span class="disabled">▶</span>
                                <?php endif; ?>
                                
                                <?php if ($currentPage < $totalPages): ?>
                                    <a href="<?= buildPaginationUrl($currentTable, $totalPages, $searchQuery) ?>">⏭</a>
                                <?php else: ?>
                                    <span class="disabled">⏭</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                    <?php else: ?>
                        <div class="empty">
                            <?php if (!empty($searchQuery)): ?>
                                📭 По запросу "<strong><?= htmlspecialchars($searchQuery) ?></strong>" ничего не найдено
                            <?php else: ?>
                                📭 Таблица пуста
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
        <?php else: ?>
            <div class="viewdb-select-table" style="text-align:center; padding:60px 20px; color:#888;">
                <span style="font-size:3rem; display:block; margin-bottom:15px;">📊</span>
                <p style="font-size:1.2rem;">Выберите таблицу для просмотра</p>
                <p style="font-size:0.9rem; margin-top:5px;">Нажмите на название таблицы выше</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>