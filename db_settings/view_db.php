<?php
session_start();

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    die('Доступ запрещён. Только для администратора.');
}

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

$pdo = getDB();

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

$stats = [];
foreach ($tables as $table) {
    if (strpos($table, 'sqlite_') === 0)
        continue;
    $count = $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $stats[$table] = $count;
}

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
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('seats', 'flight_departments', 'flights')");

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
        
        <div class="stats-grid">
            <?php foreach ($stats as $table => $count): ?>
                <?php if (strpos($table, 'sqlite_') === 0)
                    continue; ?>
                <div class="stat-item">
                    <div class="name"><?= htmlspecialchars($table) ?></div>
                    <div class="count"><?= $count ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($cleanMessage): ?>
            <div class="message success"><?= htmlspecialchars($cleanMessage) ?></div>
        <?php endif; ?>
        <?php if ($cleanError): ?>
            <div class="message error"><?= htmlspecialchars($cleanError) ?></div>
        <?php endif; ?>
        
        <div class="clean-form">
            <p class="warning">⚠️ ВНИМАНИЕ! Это действие удалит ВСЕ рейсы, места и бронирования.</p>
            <p style="color:#888; font-size:0.9rem; margin:5px 0;">✅ Пользователи и отделы будут сохранены.</p>
            
            <form method="POST" onsubmit="return viewdbConfirmClean()">
                <label>
                    <input type="checkbox" name="confirm_clean" value="yes" required>
                    Я подтверждаю, что хочу полностью очистить базу данных (рейсы, места, бронирования)
                </label>
                <br>
                <button type="submit" name="clean_database" class="btn-danger" id="cleanBtn" disabled>
                    🗑️ Очистить базу данных
                </button>
            </form>
        </div>
    </div>

    <?php foreach ($tables as $table): ?>
        <?php
        if (strpos($table, 'sqlite_') === 0)
            continue;

        $stmt = $pdo->query("SELECT * FROM $table");
        $columns = array_keys($stmt->fetch(PDO::FETCH_ASSOC) ?: []);
        $rows = $pdo->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
        $count = count($rows);
        ?>
        
        <div class="viewdb-table-block">
            <h2 onclick="viewdbToggleTable(this)">
                <span>
                    📋 <?= htmlspecialchars($table) ?>
                    <span class="count">(<?= $count ?> записей)</span>
                </span>
                <span class="arrow">▼</span>
            </h2>
            
            <div class="viewdb-table-content">
                <?php if ($count > 0): ?>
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
                                                if ($value === 'admin') {
                                                    echo '<span class="badge badge-purple">Админ</span>';
                                                } else {
                                                    echo '<span class="badge badge-blue">Пользователь</span>';
                                                }
                                            } elseif ($col === 'password_hash') {
                                                echo '<span class="json-cell">' . substr($value, 0, 30) . '...</span>';
                                            } elseif ($col === 'created_at') {
                                                echo date('d.m.Y H:i:s', strtotime($value));
                                            } elseif ($col === 'date') {
                                                echo date('d.m.Y', strtotime($value));
                                            } elseif ($value === null) {
                                                echo '<span style="color:#ccc;">NULL</span>';
                                            } elseif (is_numeric($value) && strlen($value) > 10) {
                                                echo number_format($value);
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
                <?php else: ?>
                    <div class="empty">📭 Таблица пуста</div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>