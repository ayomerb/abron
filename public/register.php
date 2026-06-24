<?php
session_start();
$pageTitle = 'Регистрация';

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

$error = '';
$success = '';

if (isLoggedIn()) {
    header('Location: /public/dashboard.php');
    exit;
}

$departments = getAllDepartments();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login']);
    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirm'];
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? 'user';

    // ===== ЛОГИКА В ЗАВИСИМОСТИ ОТ РОЛИ =====
    if ($role === 'manager') {
        $new_dept_name = trim($_POST['new_department_name'] ?? '');
        if (empty($new_dept_name)) {
            $error = 'Введите название отдела';
        } else {
            $pdo = getDB();
            $stmt = $pdo->prepare("SELECT id FROM departments WHERE name = ?");
            $stmt->execute([$new_dept_name]);
            $existing = $stmt->fetch();

            if ($existing) {
                $department_id = $existing['id'];
            } else {
                $stmt = $pdo->prepare("INSERT INTO departments (name) VALUES (?)");
                $stmt->execute([$new_dept_name]);
                $department_id = $pdo->lastInsertId();
            }
        }
    } else {
        $department_id = !empty($_POST['department_id']) ? (int) $_POST['department_id'] : null;
        if (!$department_id) {
            $error = 'Выберите отдел';
        }
    }

    if (empty($error)) {
        if (empty($login) || empty($password) || empty($full_name)) {
            $error = 'Заполните все поля';
        } elseif ($password !== $password_confirm) {
            $error = 'Пароли не совпадают';
        } elseif (strlen($password) < 6) {
            $error = 'Пароль должен быть не менее 6 символов';
        } else {
            $existing = getUserByLogin($login);
            if ($existing) {
                $error = 'Пользователь с таким логином уже существует';
            } else {
                $userId = createUser($login, $password, $full_name, $role, $department_id);

                if ($userId) {
                    $pdo = getDB();
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_login'] = $user['login'];
                    $_SESSION['user_full_name'] = $user['full_name'] ?? $user['login'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_department_id'] = $user['department_id'];

                    if ($user['department_id']) {
                        $dept = getDepartmentById($user['department_id']);
                        $_SESSION['user_department_name'] = $dept['name'] ?? null;
                    }

                    header('Location: /public/dashboard.php');
                    exit;
                } else {
                    $error = 'Ошибка при создании пользователя';
                }
            }
        }
    }
}
?>

<div class="auth-container">
    <div class="auth-card">
        <h1>✈️ Регистрация</h1>
        <div class="subtitle">Создайте аккаунт</div>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success"><?= $success ?></div>
        <?php endif; ?>
        
        <?php if (!$success): ?>
        <form method="POST" id="registerForm">
            <input type="text" name="full_name" placeholder="Ваше ФИО (например: Иванов Иван)" required>
            <input type="text" name="login" placeholder="Логин (для входа)" required>
            <input type="password" name="password" placeholder="Пароль (мин. 6 символов)" required>
            <input type="password" name="password_confirm" placeholder="Подтвердите пароль" required>
            
            <select name="role" id="roleSelect" required>
                <option value="user">Пользователь</option>
                <option value="manager">Руководитель</option>
            </select>
            
            <div class="department-section" id="departmentSection">
                <select name="department_id" id="departmentSelect">
                    <option value="">— Выберите ваш отдел —</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="hint">Выберите отдел, к которому вы относитесь</div>
            </div>
            
            <div class="manager-department-section" id="managerDepartmentSection" style="display:none;">
                <input type="text" name="new_department_name" id="newDepartmentName" placeholder="Введите название вашего отдела">
                <div class="hint">Введите название отдела, к которому вы принадлежите</div>
            </div>
            
            <button type="submit">Зарегистрироваться</button>
        </form>
        <?php endif; ?>
        
        <div class="login-link">
            Уже есть аккаунт? <a href="/public/login.php">Войти</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>