<?php
// ===== ПОДКЛЮЧАЕМ ЯДРО =====
require_once __DIR__ . '/../app/autoload.php';
require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../config/config.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(30);

// ===== ЗАПУСКАЕМ СЕССИЮ =====
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'Выбор мест';

// ===== ПОДКЛЮЧАЕМ ШАПКУ =====
require_once __DIR__ . '/../views/layouts/header.php';

if (!isLoggedIn()) {
    header('Location: /public/login.php');
    exit;
}

// ===== ПРИВОДИМ ID К INT =====
$userDeptId = (int) ($_SESSION['user_department_id'] ?? 0);
$userId = (int) $_SESSION['user_id'];
$userDeptName = $_SESSION['user_department_name'] ?? null;
$userFullName = $_SESSION['user_full_name'] ?? $_SESSION['user_login'] ?? 'Пользователь';
$flightId = isset($_GET['flight_id']) ? (int) $_GET['flight_id'] : 0;
$error = '';
$success = '';

// ============================================
// ОБРАБОТКА POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $flightId) {
    $pdo = getDB();

    // ===== 1. ЗАНЯТЬ МЕСТО (БРОНИРОВАНИЕ) =====
    if (isset($_POST['book_seats']) && !empty($_POST['book_seats'])) {
        $selectedSeats = json_decode($_POST['book_seats'], true);
        $occupantName = trim($_POST['occupant_name'] ?? '');
        $occupantEmployeeId = trim($_POST['occupant_employee_id'] ?? '');

        if (empty($selectedSeats)) {
            $error = 'Вы не выбрали ни одного места';
        } elseif (empty($occupantName) || empty($occupantEmployeeId)) {
            $error = 'Введите ФИО и табельный номер сотрудника';
        } else {
            try {
                $booked = 0;

                foreach ($selectedSeats as $seatId) {
                    $seatId = (int) $seatId;

                    $stmt = $pdo->prepare("
                        SELECT id FROM seats 
                        WHERE id = ? AND flight_id = ? 
                          AND (department_id = ? OR department_id = 999) 
                          AND status = 'free'
                    ");
                    $stmt->execute([$seatId, $flightId, $userDeptId]);
                    $seat = $stmt->fetch();

                    if ($seat) {
                        $stmt = $pdo->prepare("
                            UPDATE seats 
                            SET status = 'booked', 
                                booked_by = ?, 
                                department_id = ?,
                                occupant_name = ?, 
                                occupant_employee_id = ? 
                            WHERE id = ? AND status = 'free'
                        ");
                        $stmt->execute([
                            $userId,
                            $userDeptId,
                            $occupantName,
                            $occupantEmployeeId,
                            $seatId
                        ]);
                        if ($stmt->rowCount() > 0) {
                            $booked++;
                        }
                    }
                }

                if ($booked > 0) {
                    saveFlightToArchive($flightId);
                    header('Location: /public/booking.php?flight_id=' . $flightId . '&success=booked');
                    exit;
                } else {
                    $error = 'Не удалось забронировать ни одного места';
                }
            } catch (PDOException $e) {
                $error = 'Ошибка базы данных: ' . $e->getMessage();
            }
        }
    }

    // ===== 2. ОТДАТЬ МЕСТО (СДЕЛАТЬ ОБЩИМ 999) =====
    if (isset($_POST['release_seats']) && !empty($_POST['release_seats'])) {
        $selectedSeats = json_decode($_POST['release_seats'], true);

        if (empty($selectedSeats)) {
            $error = 'Вы не выбрали ни одного места для передачи';
        } else {
            try {
                $released = 0;

                foreach ($selectedSeats as $seatId) {
                    $seatId = (int) $seatId;

                    $stmt = $pdo->prepare("
                        SELECT id FROM seats 
                        WHERE id = ? AND flight_id = ? AND department_id = ? AND status = 'free'
                    ");
                    $stmt->execute([$seatId, $flightId, $userDeptId]);
                    $seat = $stmt->fetch();

                    if ($seat) {
                        $stmt = $pdo->prepare("
                            UPDATE seats 
                            SET department_id = 999 
                            WHERE id = ? AND status = 'free'
                        ");
                        $stmt->execute([$seatId]);
                        if ($stmt->rowCount() > 0) {
                            $released++;
                        }
                    }
                }

                if ($released > 0) {
                    saveFlightToArchive($flightId);
                    header('Location: /public/booking.php?flight_id=' . $flightId . '&success=released');
                    exit;
                } else {
                    $error = 'Не удалось передать ни одного места';
                }
            } catch (PDOException $e) {
                $error = 'Ошибка базы данных: ' . $e->getMessage();
            }
        }
    }

    // ===== 3. ОБНОВИТЬ ДАННЫЕ НА МЕСТЕ =====
    if (isset($_POST['update_occupant']) && isset($_POST['edit_seat_id'])) {
        $seatId = (int) $_POST['edit_seat_id'];
        $occupantName = trim($_POST['edit_occupant_name']);
        $occupantEmployeeId = trim($_POST['edit_employee_id']);

        if (empty($occupantName) || empty($occupantEmployeeId)) {
            $error = 'Заполните все поля';
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE seats 
                    SET occupant_name = ?, occupant_employee_id = ? 
                    WHERE id = ? AND booked_by = ? AND status = 'booked'
                ");
                $stmt->execute([$occupantName, $occupantEmployeeId, $seatId, $userId]);

                if ($stmt->rowCount() > 0) {
                    saveFlightToArchive($flightId);
                    header('Location: /public/booking.php?flight_id=' . $flightId . '&success=updated');
                    exit;
                } else {
                    $error = 'Не удалось обновить данные или место не принадлежит вам';
                }
            } catch (PDOException $e) {
                $error = 'Ошибка базы данных: ' . $e->getMessage();
            }
        }
    }

    // ===== 4. ОСВОБОДИТЬ МЕСТО (ИЗ ПАНЕЛИ РЕДАКТИРОВАНИЯ) =====
    if (isset($_POST['release_seat']) && isset($_POST['edit_seat_id'])) {
        $seatId = (int) $_POST['edit_seat_id'];

        try {
            $stmt = $pdo->prepare("
                UPDATE seats 
                SET status = 'free', 
                    booked_by = NULL, 
                    occupant_name = NULL, 
                    occupant_employee_id = NULL 
                WHERE id = ? AND booked_by = ? AND status = 'booked'
            ");
            $stmt->execute([$seatId, $userId]);

            if ($stmt->rowCount() > 0) {
                saveFlightToArchive($flightId);
                header('Location: /public/booking.php?flight_id=' . $flightId . '&success=freed');
                exit;
            } else {
                $error = 'Не удалось освободить место или оно не принадлежит вам';
            }
        } catch (PDOException $e) {
            $error = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }

    // ===== 5. ОТМЕНИТЬ ВСЕ МОИ МЕСТА =====
    if (isset($_POST['release_all'])) {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("
                UPDATE seats 
                SET status = 'free', 
                    booked_by = NULL, 
                    occupant_name = NULL, 
                    occupant_employee_id = NULL 
                WHERE flight_id = ? AND booked_by = ? AND status = 'booked'
            ");
            $stmt->execute([$flightId, $userId]);

            if ($stmt->rowCount() > 0) {
                saveFlightToArchive($flightId);
                header('Location: /public/booking.php?flight_id=' . $flightId . '&success=cancelled');
                exit;
            } else {
                $error = 'Нет мест для отмены';
            }
        } catch (PDOException $e) {
            $error = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }
}

// ===== ВЫБОР РЕЙСА =====
if (!$flightId) {
    // Для пользователя показываем только рейсы его отдела
    $pdo = getDB();
    $currentDate = getLocalDate();
    $timeThreshold = getLocalTimeThreshold(10);

    $stmt = $pdo->prepare("
        SELECT DISTINCT f.*, u.full_name as creator_name
        FROM flights f
        JOIN flight_departments fd ON fd.flight_id = f.id
        JOIN users u ON f.created_by = u.id
        WHERE fd.department_id = ?
          AND (f.date > ? OR (f.date = ? AND f.time > ?))
        ORDER BY f.date ASC, f.time ASC
    ");
    $stmt->execute([$userDeptId, $currentDate, $currentDate, $timeThreshold]);
    $flights = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ===== ОПРЕДЕЛЯЕМ БЛИЖАЙШИЙ РЕЙС =====
    $nearestFlightId = !empty($flights) ? $flights[0]['id'] : null;
    ?>
    <div class="booking-flight-select">
        <h2>✈️ Выберите рейс</h2>
        <?php if (empty($flights)): ?>
            <p style="color:#888; text-align:center; padding:40px 0;">Нет доступных рейсов для вашего отдела</p>
        <?php else: ?>
            <div class="booking-flight-list">
                <?php foreach ($flights as $flight):
                    $flightStatus = getFlightStatus($flight['date'], $flight['time']);
                    $isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
                    $isNearest = ($flight['id'] === $nearestFlightId);
                    ?>
                    <div class="booking-flight-item">
                        <span>📅 <?= date('d.m.Y', strtotime($flight['date'])) ?></span>
                        <span>✈️ <?= htmlspecialchars($flight['name']) ?></span>
                        <span class="flight-status <?= $flightStatus['class'] ?>">
                            <?= $flightStatus['label'] ?>
                            <?php if ($isNearest): ?>
                                <span class="badge-upcoming">Ближайший</span>
                            <?php endif; ?>
                        </span>
                        <?php if ($isLocked): ?>
                            <a href="/public/booking.php?flight_id=<?= $flight['id'] ?>&mode=view" class="btn" style="background:#888;">👁️ Просмотр</a>
                        <?php else: ?>
                            <a href="/public/booking.php?flight_id=<?= $flight['id'] ?>" class="btn">Выбрать места</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    require_once __DIR__ . '/../views/layouts/footer.php';
    exit;
}

$flight = getFlight($flightId);
if (!$flight) {
    header('Location: /public/booking.php');
    exit;
}

// ===== ПРОВЕРКА БЛОКИРОВКИ РЕЙСА =====
$flightStatus = getFlightStatus($flight['date'], $flight['time']);
$isLocked = ($flightStatus['status'] === 'locked' || $flightStatus['status'] === 'completed');
$isViewMode = isset($_GET['mode']) && $_GET['mode'] === 'view';

// Если рейс заблокирован или режим просмотра - отключаем все действия
if ($isLocked || $isViewMode) {
    $canBook = false;
    $isReadOnly = true;
} else {
    $canBook = true;
    $isReadOnly = false;
}

// ===== ПОЛУЧАЕМ СПИСОК БЛИЖАЙШИХ РЕЙСОВ (как в dashboard) =====
$pdo = getDB();
$currentDate = getLocalDate();
$timeThreshold = getLocalTimeThreshold(10);

$stmt = $pdo->prepare("
    SELECT f.id 
    FROM flights f
    JOIN flight_departments fd ON fd.flight_id = f.id
    WHERE fd.department_id = ?
      AND (f.date > ? OR (f.date = ? AND f.time > ?))
    ORDER BY f.date ASC, f.time ASC
    LIMIT 3
");
$stmt->execute([$userDeptId, $currentDate, $currentDate, $timeThreshold]);
$upcomingFlights = $stmt->fetchAll(PDO::FETCH_COLUMN);

$isUpcoming = in_array($flightId, $upcomingFlights);

// Если рейс заблокирован, но это не режим просмотра - показываем баннер с кнопкой просмотра
if ($isLocked && !$isViewMode) {
    ?>
    <div class="container">
        <div class="booking-card" style="max-width:500px; margin:40px auto; background:white; padding:40px; border-radius:16px; text-align:center; box-shadow:0 4px 20px rgba(0,0,0,0.08);">
            <div class="icon" style="font-size:3rem; display:block; margin-bottom:15px;">🔒</div>
            <h2 style="color:#333; margin-bottom:10px;">Рейс заблокирован</h2>
            <p style="color:#888; margin-bottom:20px;">До вылета осталось менее 2 часов. Изменения невозможны.</p>
            <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                <a href="/public/dashboard.php" class="btn" style="background:#667eea; color:white; padding:10px 30px; border-radius:8px; text-decoration:none;">Вернуться в кабинет</a>
                <a href="/public/booking.php?flight_id=<?= $flightId ?>&mode=view" class="btn" style="background:#888; color:white; padding:10px 30px; border-radius:8px; text-decoration:none;">👁️ Просмотр мест</a>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../views/layouts/footer.php';
    exit;
}

if (!$userDeptId) {
    ?>
    <div class="container">
        <div class="booking-card">
            <div class="icon">⚠️</div>
            <h2>У вас не закреплён отдел</h2>
            <p>Обратитесь к руководителю, чтобы вас назначили на отдел.</p>
            <a href="/public/dashboard.php" class="btn">Вернуться в кабинет</a>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/../views/layouts/footer.php';
    exit;
}

// ============================================
// ПОЛУЧАЕМ ДАННЫЕ
// ============================================
try {
    $pdo = getDB();

    // ===== ВСЕ МЕСТА С ФИО ВЛАДЕЛЬЦА =====
    $stmt = $pdo->prepare("
        SELECT s.*, 
               COALESCE(d.name, 'Общий') as dept_name, 
               d.id as dept_id,
               u.full_name as booked_by_name
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN users u ON s.booked_by = u.id
        WHERE s.flight_id = ?
        ORDER BY s.seat_number
    ");
    $stmt->execute([$flightId]);
    $allSeats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ===== МЕСТА ПОЛЬЗОВАТЕЛЯ =====
    $userBooked = getUserBookedSeats($userId, $flightId);

    // ===== СТАТИСТИКА ПО ОТДЕЛАМ =====
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(d.id, 0) as id,
            COALESCE(d.name, 'Общий') as name,
            COUNT(s.id) as total,
            SUM(CASE WHEN s.status = 'free' THEN 1 ELSE 0 END) as free,
            SUM(CASE WHEN s.status = 'booked' THEN 1 ELSE 0 END) as booked
        FROM seats s
        LEFT JOIN departments d ON s.department_id = d.id
        WHERE s.flight_id = ?
        GROUP BY d.id
        ORDER BY CASE WHEN d.id = 999 THEN 999 ELSE d.id END, d.name
    ");
    $stmt->execute([$flightId]);
    $deptStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ===== СВОБОДНЫЕ МЕСТА В ОТДЕЛЕ ПОЛЬЗОВАТЕЛЯ =====
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM seats 
        WHERE flight_id = ? AND department_id = ? AND status = 'free'
    ");
    $stmt->execute([$flightId, $userDeptId]);
    $myFreeSeats = (int) ($stmt->fetch()['count'] ?? 0);

    // ===== СВОБОДНЫЕ МЕСТА В ОБЩЕМ ОТДЕЛЕ =====
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count FROM seats 
        WHERE flight_id = ? AND department_id = 999 AND status = 'free'
    ");
    $stmt->execute([$flightId]);
    $commonFreeSeats = (int) ($stmt->fetch()['count'] ?? 0);

} catch (PDOException $e) {
    die("Ошибка базы данных: " . $e->getMessage());
}

// ===== СООБЩЕНИЯ =====
if (isset($_GET['success'])) {
    $msg = $_GET['success'];
    if ($msg === 'booked')
        $success = 'Места успешно забронированы!';
    elseif ($msg === 'released')
        $success = 'Места переданы в общий отдел!';
    elseif ($msg === 'updated')
        $success = 'Данные обновлены!';
    elseif ($msg === 'freed')
        $success = 'Место освобождено!';
    elseif ($msg === 'cancelled')
        $success = 'Все ваши места отменены!';
}

// ============================================
// ФУНКЦИЯ ОТРИСОВКИ МЕСТА
// ============================================
function renderSeat($seatData, $userId, $userDeptId, $canBook = true, $isReadOnly = false)
{
    if (!$seatData) {
        return '<div class="booking-seat disabled">?</div>';
    }

    // ===== ПРИВОДИМ ВСЕ К INT =====
    $userDeptId = (int) $userDeptId;
    $userId = (int) $userId;

    $seatId = (int) ($seatData['id'] ?? 0);
    $seatNumber = (int) ($seatData['seat_number'] ?? 0);
    $status = $seatData['status'] ?? 'free';
    $deptId = (int) ($seatData['dept_id'] ?? 0);
    $bookedBy = (int) ($seatData['booked_by'] ?? 0);
    $deptName = htmlspecialchars($seatData['dept_name'] ?? 'Общий');
    $bookedByName = htmlspecialchars($seatData['booked_by_name'] ?? $seatData['booked_by_login'] ?? '');
    $occupantName = htmlspecialchars($seatData['occupant_name'] ?? '');
    $occupantEmployeeId = htmlspecialchars($seatData['occupant_employee_id'] ?? '');

    // ===== ОПРЕДЕЛЯЕМ СТАТУС МЕСТА =====
    $isUserDept = ($deptId === $userDeptId);
    $isCommonDept = ($deptId === 999);
    $isBookedByMe = ($status === 'booked' && $bookedBy === $userId);
    $isFreeInMyDept = ($status === 'free' && $isUserDept && $userDeptId > 0);
    $isFreeCommon = ($status === 'free' && $isCommonDept);

    $classes = ['booking-seat'];
    $label = $seatNumber;
    $title = "Место $seatNumber - $deptName";
    $canSelect = false;

    // ===== ВЫБИРАЕМ КЛАСС =====
    if ($isBookedByMe) {
        $classes[] = 'booked-by-me';
        $title .= ' - Ваше место';
    } elseif ($status === 'booked') {
        $classes[] = 'disabled-other';
        $title .= ' - Занято';
    } elseif ($isFreeInMyDept) {
        $classes[] = 'free-my';
        $title .= ' - Свободно (ваш отдел)';
        if ($canBook && !$isReadOnly)
            $canSelect = true;
    } elseif ($isFreeCommon) {
        $classes[] = 'free-common';
        $title .= ' - Свободно (общий отдел)';
        if ($canBook && !$isReadOnly)
            $canSelect = true;
    } elseif ($status === 'free' && !$isUserDept && !$isCommonDept) {
        $classes[] = 'free-other';
        $title .= ' - Свободно (другой отдел)';
    } else {
        $classes[] = 'disabled-other';
        $title .= ' - Недоступно';
    }

    // Если режим только чтения - добавляем класс и отключаем все действия
    if ($isReadOnly) {
        $classes[] = 'readonly';
        $canSelect = false;
    }

    // ===== ФОРМИРУЕМ HTML =====
    $html = '<div class="' . implode(' ', $classes) . '"';
    $html .= ' data-seat-id="' . $seatId . '"';
    $html .= ' data-seat-number="' . $seatNumber . '"';
    $html .= ' data-dept-id="' . $deptId . '"';
    $html .= ' data-occupant="' . $occupantName . '"';
    $html .= ' data-employee-id="' . $occupantEmployeeId . '"';
    $html .= ' data-booked-by="' . $bookedByName . '"';
    $html .= ' data-dept-name="' . $deptName . '"';
    $html .= ' data-status="' . $status . '"';
    $html .= ' data-is-free-my="' . ($isFreeInMyDept ? '1' : '0') . '"';
    $html .= ' data-is-common="' . ($isFreeCommon ? '1' : '0') . '"';

    if ($isBookedByMe && !$isReadOnly) {
        $html .= ' onclick="bookingOpenEditPanel(' . $seatId . ', ' . $seatNumber . ', \'' . addslashes($occupantName) . '\', \'' . addslashes($occupantEmployeeId) . '\', \'' . addslashes($deptName) . '\')"';
    }

    if ($status === 'booked') {
        $html .= ' onmouseenter="showSeatInfo(this, \'booking-seat-tooltip\')" onmouseleave="hideSeatInfo()"';
    }

    if ($canSelect) {
        $html .= ' onclick="bookingToggleSeat(' . $seatId . ', ' . $seatNumber . ')"';
    } else {
        $html .= ' style="cursor:default;"';
    }

    $html .= '>';
    $html .= '<span class="seat-number">' . $label . '</span>';
    $html .= '</div>';

    return $html;
}
?>

<div class="booking-container">
    <div class="booking-flight-header">
        <div>
            <div class="date">
                ✈️ Рейс на <?= date('d.m.Y', strtotime($flight['date'])) ?>
                <span class="flight-status <?= $flightStatus['class'] ?>">
                    <?= $flightStatus['label'] ?>
                </span>
                <?php if ($isUpcoming): ?>
                    <span class="badge-upcoming">Ближайший</span>
                <?php endif; ?>
            </div>
            <div class="dept-info">Ваш отдел: <strong><?= htmlspecialchars($userDeptName ?: 'Не назначен') ?></strong></div>
            <div>
                <span class="free-info">Свободно в вашем отделе: <?= $myFreeSeats ?></span>
                <span class="common-info">Общие свободные места: <?= $commonFreeSeats ?></span>
            </div>
        </div>
        <a href="/public/dashboard.php" class="btn" style="background:#888; color:white; padding:8px 16px; border-radius:8px; text-decoration:none; font-size: 1.1rem;">Назад</a>
    </div>
    
    <?php if ($error): ?>
        <div class="booking-message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="booking-message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    
    <?php if ($isReadOnly): ?>
        <div class="booking-message warning" style="background:#fff3cd; color:#856404; border:1px solid #ffc107; padding:12px 20px; border-radius:8px; margin-bottom:15px;">
            🔒 Режим просмотра. Изменения невозможны.
        </div>
    <?php endif; ?>
    
    <div class="booking-dept-stats">
        <?php foreach ($deptStats as $dept): ?>
            <?php $isUserDept = ((int) $dept['id'] === $userDeptId); ?>
            <?php $isCommon = ((int) $dept['id'] === 999); ?>
            <div class="booking-stat-card <?= $isUserDept ? 'user-dept' : '' ?> <?= $isCommon ? 'common-dept' : '' ?>" 
                 data-dept-id="<?= (int) $dept['id'] ?>"
                 onclick="bookingHighlightDept(<?= (int) $dept['id'] ?>, this)">
                <div class="dept-name"><?= htmlspecialchars($dept['name']) ?></div>
                <div class="dept-counts">
                    <span class="free">Свободно <?= (int) $dept['free'] ?></span>
                    <span class="booked">Занято <?= (int) $dept['booked'] ?></span>
                    <span class="total">Всего <?= (int) $dept['total'] ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    
    <div class="booking-legend">
        <span class="booking-legend-item"><span class="dot free-my"></span> Свободно (ваш отдел)</span>
        <span class="booking-legend-item"><span class="dot free-common"></span> Свободно (общий отдел)</span>
        <span class="booking-legend-item"><span class="dot selected"></span> Для бронирования</span>
        <span class="booking-legend-item"><span class="dot selected-release"></span> Для передачи</span>
        <span class="booking-legend-item"><span class="dot booked-by-me"></span> Моё место</span>
        <span class="booking-legend-item"><span class="dot free-other"></span> Свободно (другой отдел)</span>
        <span class="booking-legend-item"><span class="dot disabled-other"></span> Занято (другой отдел)</span>
    </div>
    
    <div class="booking-plane-scheme" id="planeScheme">
        <div class="booking-plane-nose"></div>
        <?php
        $seatMap = [];
        foreach ($allSeats as $seat) {
            $seatMap[(int) $seat['seat_number']] = $seat;
        }

        $totalSeats = 88;
        for ($row = 1; $row <= 15; $row++) {
            echo '<div class="booking-row">';
            echo '<span class="booking-row-label">' . $row . '</span>';
            echo '<div class="booking-seat-group">';
            for ($i = 0; $i < 3; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeats) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeat($seatData, $userId, $userDeptId, $canBook, $isReadOnly);
                }
            }
            echo '</div>';
            echo '<div class="booking-aisle">🚶</div>';
            echo '<div class="booking-seat-group">';
            for ($i = 3; $i < 6; $i++) {
                $seatNum = ($row - 1) * 6 + $i + 1;
                if ($seatNum <= $totalSeats) {
                    $seatData = $seatMap[$seatNum] ?? null;
                    echo renderSeat($seatData, $userId, $userDeptId, $canBook, $isReadOnly);
                }
            }
            echo '</div>';
            echo '</div>';
        }
        ?>
        <div class="booking-plane-tail"></div>
    </div>
    
    <div class="booking-action-buttons">
        <?php if (count($userBooked) > 0 && !$isReadOnly): ?>
            <form method="POST" style="display:inline;">
                <button type="submit" name="release_all" class="btn btn-danger" style="padding:10px 25px; border:none; border-radius:10px; font-weight:600; font-size:1rem; cursor:pointer; transition:all 0.2s ease; text-decoration:none; display:inline-block; background:#e53935; color:white;">Отменить все мои места (<?= count($userBooked) ?>)</button>
            </form>
        <?php endif; ?>
        <a href="/public/dashboard.php" class="btn btn-primary" style="padding:10px 25px; border:none; border-radius:10px; font-weight:600; font-size:1rem; cursor:pointer; transition:all 0.2s ease; text-decoration:none; display:inline-block; background:linear-gradient(135deg, #667eea, #764ba2); color:white;">Завершить</a>
    </div>
</div>

<!-- КОРЗИНА -->
<div class="booking-cart" id="cart" <?= $isReadOnly ? 'style="display:none !important;"' : '' ?>>
    <span class="cart-icon" id="cartIcon">🛒</span>
    <div class="cart-info">
        <span>Выбрано: <span class="count" id="cartCount">0</span></span>
        <span class="seats-list" id="cartSeatsList"></span>
        <span class="mode-badge book" id="modeBadge">📌 Бронирование</span>
    </div>
    
    <div class="cart-fields" id="cartFields">
        <input type="text" id="occupantName" placeholder="ФИО сотрудника *">
        <input type="text" id="occupantEmployeeId" placeholder="Табельный номер *">
    </div>
    
    <div class="cart-actions">
        <form method="POST" id="bookingForm" style="display:inline;">
            <input type="hidden" name="book_seats" id="bookSeatsInput" value="">
            <input type="hidden" name="release_seats" id="releaseSeatsInput" value="">
            <button type="submit" class="btn-confirm" id="confirmBtn" disabled>✅ Подтвердить бронирование</button>
            <button type="submit" class="btn-release" id="releaseBtn" style="display:none;" disabled>🔓 Передать в общий</button>
        </form>
        <button class="btn-clear" onclick="bookingClearSelection()">✕ Очистить</button>
        <button class="btn-close-cart" onclick="bookingCloseCart()">✕</button>
    </div>
</div>

<!-- ПАНЕЛЬ РЕДАКТИРОВАНИЯ МЕСТА -->
<div class="booking-seat-edit-panel" id="seatEditPanel">
    <div class="panel-title">
        <span>✏️ Редактирование места <span id="editSeatNumber"></span></span>
        <button class="close-btn" onclick="bookingCloseEditPanel()">✕</button>
    </div>
    <form id="editForm" method="POST">
        <input type="hidden" name="edit_seat_id" id="editSeatId" value="">
        
        <div style="margin-bottom: 12px; color: #555; font-size: 0.9rem;">
            <p><strong>Отдел:</strong> <span id="editDeptName"></span></p>
        </div>
        
        <input type="text" name="edit_occupant_name" id="editOccupantName" placeholder="ФИО сотрудника" required>
        <input type="text" name="edit_employee_id" id="editEmployeeId" placeholder="Табельный номер" required>
        
        <div class="btn-group">
            <button type="submit" name="update_occupant" class="btn btn-save">Сохранить изменения</button>
            <button type="submit" name="release_seat" class="btn btn-release">Освободить место</button>
            <button type="button" class="btn btn-cancel" onclick="bookingCloseEditPanel()">Отмена</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../views/layouts/footer.php'; ?>