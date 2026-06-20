<?php
session_start();
$pageTitle = 'Вход';

// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

$error = '';

if (isLoggedIn()) {
    header('Location: /public/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login']);
    $password = $_POST['password'];

    $user = getUserByLogin($login);

    if ($user && password_verify($password, $user['password_hash'])) {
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
        $error = 'Неверный логин или пароль';
    }
}
?>

<div class="auth-container">
    <div class="auth-card">
        <h1>✈️ Вход</h1>
        <div class="subtitle">Войдите для доступа к системе</div>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <input type="text" name="login" placeholder="Логин" required>
            <input type="password" name="password" placeholder="Пароль" required>
            <button type="submit">Войти</button>
        </form>
        
        <div class="register-link">
            Нет аккаунта? <a href="/public/register.php">Зарегистрироваться</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>