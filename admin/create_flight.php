<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

session_start();
$pageTitle = 'Создание рейса';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn() || !isAdmin()) {
    header('Location: /public/login.php');
    exit;
}

// ===== ПОЛУЧАЕМ ОТДЕЛ РУКОВОДИТЕЛЯ =====
$userDeptId = $_SESSION['user_department_id'] ?? null;
$userDeptName = $_SESSION['user_department_name'] ?? null;

$error = '';
$success = '';
$flightId = null;

$allDepartments = getAllDepartments();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_flight'])) {
        $name = trim($_POST['flight_name']);
        $date = $_POST['date'];
        $time = $_POST['time'] ?? '12:00';

        if (empty($name)) {
            $error = 'Введите название рейса (маршрут)';
        } elseif (empty($date)) {
            $error = 'Выберите дату рейса';
        } elseif (empty($time)) {
            $error = 'Выберите время вылета';
        } else {
            try {
                // ===== СОЗДАЁМ РЕЙС С ОТДЕЛОМ РУКОВОДИТЕЛЯ =====
                $flightId = createFlight($name, $date, $time, $_SESSION['user_id'], $userDeptId);

                // ===== АВТОМАТИЧЕСКИ ДОБАВЛЯЕМ ОТДЕЛ РУКОВОДИТЕЛЯ В FLIGHT_DEPARTMENTS =====
                if ($userDeptId && $flightId) {
                    // Проверяем, есть ли уже такой отдел в flight_departments
                    $pdo = getDB();
                    $stmt = $pdo->prepare("SELECT id FROM flight_departments WHERE flight_id = ? AND department_id = ?");
                    $stmt->execute([$flightId, $userDeptId]);
                    if (!$stmt->fetch()) {
                        addDepartmentToFlight($flightId, $userDeptId, 0);
                    }
                }

                $success = 'Рейс "' . htmlspecialchars($name) . '" создан! Теперь добавьте отделы.';
            } catch (PDOException $e) {
                $error = 'Ошибка: ' . $e->getMessage();
            }
        }
    }

    if (isset($_POST['add_department'])) {
        $flightId = (int) $_POST['flight_id'];
        $departmentId = (int) $_POST['department_id'];
        $totalSeats = (int) $_POST['total_seats'];

        if ($departmentId < 1 || $totalSeats < 1) {
            $error = 'Выберите отдел и укажите количество мест';
        } else {
            try {
                $flightDepts = getFlightDepartments($flightId);
                $currentTotal = 0;
                foreach ($flightDepts as $fd) {
                    $currentTotal += $fd['total_seats'];
                }
                if ($currentTotal + $totalSeats > 88) {
                    $error = 'Общее количество мест не может превышать 88! Сейчас занято: ' . $currentTotal;
                } else {
                    $exists = false;
                    foreach ($flightDepts as $fd) {
                        if ($fd['department_id'] == $departmentId) {
                            $exists = true;
                            break;
                        }
                    }
                    if ($exists) {
                        $error = 'Этот отдел уже добавлен на рейс';
                    } else {
                        addDepartmentToFlight($flightId, $departmentId, $totalSeats);
                        $dept = getDepartmentById($departmentId);
                        $success = 'Отдел "' . htmlspecialchars($dept['name']) . '" добавлен!';
                    }
                }
            } catch (PDOException $e) {
                $error = 'Ошибка: ' . $e->getMessage();
            }
        }
    }
}

if ($flightId === null && isset($_GET['flight_id'])) {
    $flightId = (int) $_GET['flight_id'];
}

$flightDepartments = [];
$totalSeats = 0;
$flightName = '';
$flightDate = '';
$flightTime = '';

if ($flightId) {
    $flight = getFlight($flightId);
    if ($flight) {
        $flightName = $flight['name'] ?? '';
        $flightDate = $flight['date'] ?? '';
        $flightTime = $flight['time'] ?? '12:00';
    }
    $flightDepartments = getFlightDepartments($flightId);
    foreach ($flightDepartments as $fd) {
        $totalSeats += $fd['total_seats'];
    }
}
?>

<div class="container create-admin-container">
    <h2>✈️ Создание рейса</h2>
    
    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="success"><?= $success ?></div>
    <?php endif; ?>
    
    <?php if (!$flightId): ?>
        <div class="create-admin-card">
            <h3><span class="icon">📅</span> Шаг 1: Данные рейса</h3>
            <form method="POST">
                <div class="form-row">
                    <input type="text" name="flight_name" placeholder="Название рейса (например: Москва - Сочи)" required style="flex:2;">
                </div>
                <div class="form-row">
                    <input type="date" name="date" required>
                    <input type="time" name="time" value="12:00" required>
                </div>
                <div style="font-size:0.85rem; color:#888; margin-top:-5px; margin-bottom:10px;">
                    📌 Укажите маршрут, дату и время вылета
                </div>
                <button type="submit" name="create_flight" class="btn">✈️ Создать рейс</button>
            </form>
        </div>
    <?php endif; ?>
    
    <?php if ($flightId): ?>
        <div class="create-admin-card">
            <h3><span class="icon">🏢</span> Шаг 2: Добавьте отделы на рейс</h3>
            
            <div class="create-flight-info">
                <div class="row">
                    <div>
                        <div class="label">Название рейса</div>
                        <div class="value">✈️ <?= htmlspecialchars($flightName) ?></div>
                    </div>
                    <div>
                        <div class="label">Дата</div>
                        <div class="value">📅 <?= date('d.m.Y', strtotime($flightDate)) ?></div>
                    </div>
                    <div>
                        <div class="label">Время</div>
                        <div class="value">🕐 <?= htmlspecialchars($flightTime) ?></div>
                    </div>
                </div>
            </div>
            
            <div class="create-seat-counter">
                🪑 Мест использовано: <strong><?= $totalSeats ?></strong> из 88
                <?php if ($totalSeats > 0): ?>
                    (осталось: <strong><?= 88 - $totalSeats ?></strong>)
                <?php endif; ?>
            </div>
            
            <form method="POST">
                <input type="hidden" name="flight_id" value="<?= $flightId ?>">
                <div class="form-row">
                    <select name="department_id" required>
                        <option value="">— Выберите отдел —</option>
                        <?php foreach ($allDepartments as $dept): ?>
                            <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="total_seats" placeholder="Количество мест" min="1" max="<?= 88 - $totalSeats ?>" required>
                    <button type="submit" name="add_department" class="btn">➕ Добавить</button>
                </div>
            </form>
            
            <?php if ($flightDepartments): ?>
                <div class="create-dept-list">
                    <h4 style="margin-bottom:10px; color:#555;">📋 Добавленные отделы:</h4>
                    <?php foreach ($flightDepartments as $fd): ?>
                        <div class="create-dept-item">
                            <span class="name">🏢 <?= htmlspecialchars($fd['dept_name']) ?></span>
                            <span class="seats"><?= $fd['total_seats'] ?> мест</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <div class="create-actions">
                <a href="/public/dashboard.php" class="btn">✅ Завершить создание</a>
                <a href="/admin/create_flight.php" class="btn btn-secondary">🔄 Начать заново</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>