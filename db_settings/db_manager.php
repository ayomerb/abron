<?php
session_start();

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'manager') {
    die('Доступ запрещён.');
}

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

$pdo = getDB();
$sqlError = '';
$sqlOutput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['execute_sql'])) {
    $sqlQuery = trim($_POST['sql_query']);

    if (empty($sqlQuery)) {
        $sqlError = 'Введите SQL-запрос';
    } else {
        try {
            $startTime = microtime(true);
            $stmt = $pdo->prepare($sqlQuery);
            $stmt->execute();

            $queryType = strtoupper(substr(trim($sqlQuery), 0, 6));

            if ($queryType === 'SELECT') {
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $rowCount = count($rows);
                $time = round((microtime(true) - $startTime) * 1000, 2);

                if ($rowCount > 0) {
                    $sqlOutput = '<div class="sql-result-success">✅ ' . $rowCount . ' записей (' . $time . ' мс)</div>';
                    $sqlOutput .= '<div class="sql-result-table-wrap"><table class="sql-result-table">';

                    $sqlOutput .= '<thead><tr>';
                    foreach (array_keys($rows[0]) as $col) {
                        $sqlOutput .= '<th>' . htmlspecialchars($col) . '</th>';
                    }
                    $sqlOutput .= '</tr></thead><tbody>';

                    foreach ($rows as $row) {
                        $sqlOutput .= '<tr>';
                        foreach ($row as $value) {
                            $sqlOutput .= '<td>' . ($value === null ? '<span style="color:#999;">NULL</span>' : htmlspecialchars($value)) . '</td>';
                        }
                        $sqlOutput .= '</tr>';
                    }

                    $sqlOutput .= '</tbody></table></div>';
                } else {
                    $sqlOutput = '<div class="sql-result-empty">Пусто</div>';
                }
            } else {
                $rowCount = $stmt->rowCount();
                $time = round((microtime(true) - $startTime) * 1000, 2);
                $sqlOutput = '<div class="sql-result-success">✅ Выполнено за ' . $time . ' мс' . ($rowCount !== false ? ' (строк: ' . $rowCount . ')' : '') . '</div>';
            }

        } catch (PDOException $e) {
            $sqlError = '❌ ' . $e->getMessage();
        }
    }
}

// ===== ПОЛУЧАЕМ СПИСОК ТАБЛИЦ (MySQL) =====
$tables = [];
$tablesData = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

foreach ($tablesData as $tableName) {
    // Получаем структуру таблицы (MySQL)
    $stmt = $pdo->query("DESCRIBE $tableName");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $count = $pdo->query("SELECT COUNT(*) FROM $tableName")->fetchColumn();
    $tables[$tableName] = [
        'columns' => $columns,
        'count' => $count
    ];
}
?>

<div class="container sql-db-manager">
    <h2>SQL-редактор</h2>
    
    <div class="sql-editor">
        <form method="POST" id="sqlForm">
            <textarea name="sql_query" id="sqlQuery" placeholder="Введите SQL-запрос..."><?= htmlspecialchars($_POST['sql_query'] ?? '') ?></textarea>
            <div class="sql-actions">
                <button type="submit" name="execute_sql" class="sql-run">Выполнить</button>
                <button type="button" class="sql-clear" onclick="document.getElementById('sqlQuery').value='';">Очистить</button>
            </div>
        </form>
        
        <?php if ($sqlError): ?>
            <div class="sql-result error"><?= htmlspecialchars($sqlError) ?></div>
        <?php endif; ?>
        
        <?php if ($sqlOutput): ?>
            <div class="sql-result"><?= $sqlOutput ?></div>
        <?php endif; ?>
    </div>
    
    <div class="sql-structure-section">
        <h3>Структура таблиц</h3>
        
        <?php foreach ($tables as $tableName => $data): ?>
            <div class="sql-table-structure">
                <h4 onclick="sqlToggleStructure(this)">
                    <span><?= htmlspecialchars($tableName) ?> <span class="count">(<?= $data['count'] ?>)</span></span>
                    <span class="arrow">▶</span>
                </h4>
                <div class="sql-content hidden">
                    <table>
                        <thead>
                            <tr>
                                <th>Колонка</th>
                                <th>Тип</th>
                                <th>NULL</th>
                                <th>По умолчанию</th>
                                <th>PK</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['columns'] as $col): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($col['Field']) ?></strong></td>
                                    <td><span class="sql-badge sql-badge-type"><?= htmlspecialchars($col['Type']) ?></span></td>
                                    <td><?= $col['Null'] === 'NO' ? 'Нет' : 'Да' ?></td>
                                    <td><?= $col['Default'] !== null ? htmlspecialchars($col['Default']) : 'NULL' ?></td>
                                    <td><?= $col['Key'] === 'PRI' ? '<span class="sql-badge sql-badge-pk">PK</span>' : '' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>