<?php
session_start();
$pageTitle = 'Мой профиль';

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$userLogin = $_SESSION['user_login'];
$userFullName = $_SESSION['user_full_name'] ?? '';
$isAdmin = isAdmin();
$userDeptId = $_SESSION['user_department_id'] ?? null;
$userDeptName = $_SESSION['user_department_name'] ?? null;

$pdo = getDB();

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$error = '';
$success = '';

// ===== ОБРАБОТКА ИЗМЕНЕНИЯ ПРОФИЛЯ =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ===== ИЗМЕНЕНИЕ ФИО =====
    if (isset($_POST['update_full_name'])) {
        $newFullName = trim($_POST['new_full_name']);

        if (empty($newFullName)) {
            $error = 'ФИО не может быть пустым';
        } else {
            $stmtUpdate = $pdo->prepare("UPDATE users SET full_name = ? WHERE id = ?");
            $stmtUpdate->execute([$newFullName, $userId]);
            $_SESSION['user_full_name'] = $newFullName;
            $success = 'ФИО успешно изменено!';
            $userFullName = $newFullName;
            $user['full_name'] = $newFullName;
        }
    }

    // ===== ИЗМЕНЕНИЕ ЛОГИНА =====
    if (isset($_POST['update_login'])) {
        $newLogin = trim($_POST['new_login']);

        if (empty($newLogin)) {
            $error = 'Логин не может быть пустым';
        } elseif ($newLogin !== $userLogin) {
            $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE login = ? AND id != ?");
            $stmtCheck->execute([$newLogin, $userId]);
            if ($stmtCheck->fetch()) {
                $error = 'Этот логин уже занят';
            } else {
                $stmtUpdate = $pdo->prepare("UPDATE users SET login = ? WHERE id = ?");
                $stmtUpdate->execute([$newLogin, $userId]);
                $_SESSION['user_login'] = $newLogin;
                $success = 'Логин успешно изменён!';
                $user['login'] = $newLogin;
                $userLogin = $newLogin;
            }
        } else {
            $success = 'Логин не изменён';
        }
    }

    // ===== ИЗМЕНЕНИЕ ПАРОЛЯ =====
    if (isset($_POST['update_password'])) {
        $currentPassword = $_POST['current_password'];
        $newPassword = $_POST['new_password'];
        $confirmPassword = $_POST['confirm_password'];

        if (!password_verify($currentPassword, $user['password_hash'])) {
            $error = 'Текущий пароль неверен';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Новый пароль должен быть не менее 6 символов';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Пароли не совпадают';
        } else {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmtUpdate = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmtUpdate->execute([$hash, $userId]);
            $success = 'Пароль успешно изменён!';
        }
    }

    // ===== ИЗМЕНЕНИЕ ОТДЕЛА (ТОЛЬКО ДЛЯ ПОЛЬЗОВАТЕЛЕЙ) =====
    if (isset($_POST['update_department']) && !$isAdmin) {
        $newDepartmentId = !empty($_POST['new_department']) ? (int) $_POST['new_department'] : null;

        $stmtUpdate = $pdo->prepare("UPDATE users SET department_id = ? WHERE id = ?");
        $stmtUpdate->execute([$newDepartmentId, $userId]);

        $_SESSION['user_department_id'] = $newDepartmentId;
        if ($newDepartmentId) {
            $dept = getDepartmentById($newDepartmentId);
            $_SESSION['user_department_name'] = $dept['name'] ?? null;
            $userDeptName = $dept['name'] ?? null;
        } else {
            $_SESSION['user_department_name'] = null;
            $userDeptName = null;
        }

        $success = 'Отдел успешно изменён!';
        $user['department_id'] = $newDepartmentId;
        $userDeptId = $newDepartmentId;
    }
}

$departments = getAllDepartments();
?>

<div class="container profile-container">
    <h2>👤 Мой профиль</h2>
    
    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <!-- ===== ИЗМЕНЕНИЕ ФИО ===== -->
    <div class="profile-card">
        <h3><span class="icon">📝</span> Изменить ФИО</h3>
        <div class="current-value">
            Текущее ФИО: <strong><?= htmlspecialchars($userFullName ?: 'Не указано') ?></strong>
        </div>
        <form method="POST">
            <label>Новое ФИО</label>
            <input type="text" name="new_full_name" placeholder="Введите новое ФИО" required>
            <button type="submit" name="update_full_name" class="btn">Изменить ФИО</button>
        </form>
    </div>
    
    <!-- ===== ИЗМЕНЕНИЕ ЛОГИНА ===== -->
    <div class="profile-card">
        <h3><span class="icon">🔑</span> Изменить логин</h3>
        <div class="current-value">
            Текущий логин: <strong><?= htmlspecialchars($userLogin) ?></strong>
        </div>
        <form method="POST">
            <label>Новый логин</label>
            <input type="text" name="new_login" placeholder="Введите новый логин" required>
            <button type="submit" name="update_login" class="btn">Изменить логин</button>
        </form>
    </div>
    
    <!-- ===== ИЗМЕНЕНИЕ ПАРОЛЯ ===== -->
    <div class="profile-card">
        <h3><span class="icon">🔒</span> Изменить пароль</h3>
        <form method="POST">
            <label>Текущий пароль</label>
            <input type="password" name="current_password" placeholder="Введите текущий пароль" required>
            
            <label>Новый пароль</label>
            <input type="password" name="new_password" placeholder="Введите новый пароль (мин. 6 символов)" required>
            
            <label>Подтвердите новый пароль</label>
            <input type="password" name="confirm_password" placeholder="Повторите новый пароль" required>
            
            <button type="submit" name="update_password" class="btn">Изменить пароль</button>
        </form>
    </div>
    
    <!-- ===== ИЗМЕНЕНИЕ ОТДЕЛА (ТОЛЬКО ДЛЯ ПОЛЬЗОВАТЕЛЕЙ) ===== -->
    <?php if (!$isAdmin): ?>
    <div class="profile-card">
        <h3><span class="icon">🏢</span> Изменить отдел</h3>
        <div class="current-value">
            Текущий отдел: <strong><?= $userDeptName ? htmlspecialchars($userDeptName) : 'Не выбран' ?></strong>
        </div>
        <form method="POST">
            <label>Выберите новый отдел</label>
            <select name="new_department">
                <option value="">— Без отдела —</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= $dept['id'] ?>" <?= ($dept['id'] == $userDeptId) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($dept['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="update_department" class="btn">Изменить отдел</button>
        </form>
    </div>
    <?php endif; ?>
    
    <!-- ===== ИНФОРМАЦИЯ О ПРОФИЛЕ ===== -->
    <div class="profile-card" style="background: #f8f9ff; border: 1px solid #e8ecf1;">
        <h3><span class="icon">ℹ️</span> Информация</h3>
        <p style="color:#555; font-size:0.9rem; margin-bottom:5px;">
            <strong>ID пользователя:</strong> #<?= $userId ?>
        </p>
        <p style="color:#555; font-size:0.9rem; margin-bottom:5px;">
            <strong>Роль:</strong> <?= $isAdmin ? 'Руководитель ' : 'Руководитель отдела ', htmlspecialchars($userDeptName) ?>
        </p>
        <p style="color:#555; font-size:0.9rem; margin-bottom:0;">
            <strong>Дата регистрации:</strong> <?= date('d.m.Y H:i', strtotime($user['created_at'] ?? 'now')) ?>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>