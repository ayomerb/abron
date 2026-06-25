// ============================================
// ГЛОБАЛЬНЫЕ СКРИПТЫ
// ============================================

document.addEventListener('DOMContentLoaded', function () {
    // Анимация появления элементов
    const cards = document.querySelectorAll('.dashboard-card, .manager-card, .flight-item, .dept-card');
    cards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
        setTimeout(() => {
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, 100 + index * 50);
    });

    // Авто-закрытие уведомлений
    const messages = document.querySelectorAll('.error, .success');
    messages.forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.5s ease';
            msg.style.opacity = '0';
            setTimeout(() => {
                if (msg.parentNode) msg.remove();
            }, 500);
        }, 5000);
    });

    console.log('✅ Система готова к работе!');
});

// ============================================
// УНИВЕРСАЛЬНАЯ ФУНКЦИЯ ПОКАЗА ИНФОРМАЦИИ О МЕСТЕ
// Используется во всех страницах (booking, view_flight, view_archived)
// ============================================

let tooltipElement = null;

function showSeatInfo(element, tooltipClass = 'seat-tooltip') {
    const occupant = element.dataset.occupant;
    const employeeId = element.dataset.employeeId;
    const bookedBy = element.dataset.bookedBy;
    const deptName = element.dataset.deptName;
    const seatNumber = element.dataset.seatNumber;

    if (!occupant && !bookedBy) return;

    if (!tooltipElement) {
        tooltipElement = document.createElement('div');
        tooltipElement.className = tooltipClass;
        document.body.appendChild(tooltipElement);
    } else {
        // Если тултип уже существует, обновляем только класс
        tooltipElement.className = tooltipClass;
    }

    let html = '<div class="tooltip-title">💺 Место ' + seatNumber + '</div>';
    html += '<div class="tooltip-row"><span class="label">Отдел:</span><span class="value">' + deptName + '</span></div>';
    html += '<div class="tooltip-row"><span class="label">ФИО:</span><span class="value occupant">' + (occupant || '—') + '</span></div>';
    html += '<div class="tooltip-row"><span class="label">Табельный:</span><span class="value employee">' + (employeeId || '—') + '</span></div>';
    html += '<div class="tooltip-row"><span class="label">Кто занял:</span><span class="value">' + (bookedBy || '—') + '</span></div>';

    tooltipElement.innerHTML = html;
    tooltipElement.classList.add('show');

    const rect = element.getBoundingClientRect();
    let top = rect.top - 15;
    let left = rect.left + rect.width / 2;

    const tooltipHeight = tooltipElement.offsetHeight || 120;
    const viewportHeight = window.innerHeight;

    if (top - tooltipHeight < 20) {
        top = rect.bottom + 15;
        tooltipElement.classList.remove('above');
        tooltipElement.classList.add('below');
    } else {
        top = top - tooltipHeight;
        tooltipElement.classList.remove('below');
        tooltipElement.classList.add('above');
    }

    if (left - 100 < 0) left = 100;
    if (left + 100 > window.innerWidth) left = window.innerWidth - 100;

    tooltipElement.style.top = top + 'px';
    tooltipElement.style.left = left + 'px';
    tooltipElement.style.transform = 'translateX(-50%)';
}

function hideSeatInfo() {
    if (tooltipElement) {
        tooltipElement.classList.remove('show');
    }
}


// ============================================
// СТРАНИЦА РЕГИСТРАЦИИ
// ============================================
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('roleSelect');
    const deptSection = document.getElementById('departmentSection');
    const deptSelect = document.getElementById('departmentSelect');

    if (roleSelect) {
        roleSelect.addEventListener('change', function () {
            if (this.value === 'manager') {
                deptSection.classList.add('hidden');
                deptSelect.removeAttribute('required');
                deptSelect.value = '';
            } else {
                deptSection.classList.remove('hidden');
                deptSelect.setAttribute('required', 'required');
            }
        });
    }
});

function toggleDepartmentFields() {
    const roleSelect = document.getElementById('roleSelect');
    const deptSection = document.getElementById('departmentSection');
    const deptSelect = document.getElementById('departmentSelect');
    const managerDeptSection = document.getElementById('managerDepartmentSection');
    const newDeptInput = document.getElementById('newDepartmentName');

    if (!roleSelect) return;

    if (roleSelect.value === 'manager') {
        // Руководитель: скрываем список, показываем поле ввода
        if (deptSection) deptSection.style.display = 'none';
        if (deptSelect) deptSelect.removeAttribute('required');
        if (deptSelect) deptSelect.value = '';

        if (managerDeptSection) managerDeptSection.style.display = 'block';
        if (newDeptInput) newDeptInput.setAttribute('required', 'required');
    } else {
        // Пользователь: показываем список, скрываем поле ввода
        if (deptSection) deptSection.style.display = 'block';
        if (deptSelect) deptSelect.setAttribute('required', 'required');

        if (managerDeptSection) managerDeptSection.style.display = 'none';
        if (newDeptInput) newDeptInput.removeAttribute('required');
        if (newDeptInput) newDeptInput.value = '';
    }
}

// Запускаем при загрузке страницы
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('roleSelect');
    if (roleSelect) {
        roleSelect.addEventListener('change', toggleDepartmentFields);
        toggleDepartmentFields(); // запускаем сразу
    }
});


// ============================================
// СТРАНИЦА ЛИЧНОГО КАБИНЕТА (dashboard)
// ============================================
function dashResetFilter() {
    const url = new URL(window.location.href);
    url.searchParams.delete('search');
    url.searchParams.delete('date_from');
    url.searchParams.delete('date_to');
    window.location.href = url.toString();
}


// ============================================
// СТРАНИЦА БРОНИРОВАНИЯ (booking)
// ============================================
let bookingSelectedSeats = [];
let bookingSelectedReleaseSeats = [];

const bookingCart = document.getElementById('cart');
const bookingCartCount = document.getElementById('cartCount');
const bookingCartSeatsList = document.getElementById('cartSeatsList');
const bookingBookSeatsInput = document.getElementById('bookSeatsInput');
const bookingReleaseSeatsInput = document.getElementById('releaseSeatsInput');
const bookingConfirmBtn = document.getElementById('confirmBtn');
const bookingReleaseBtn = document.getElementById('releaseBtn');
const bookingCartIcon = document.getElementById('cartIcon');
const bookingModeBadge = document.getElementById('modeBadge');
const bookingCartFields = document.getElementById('cartFields');
const bookingOccupantName = document.getElementById('occupantName');
const bookingOccupantEmployeeId = document.getElementById('occupantEmployeeId');

function bookingToggleSeat(seatId, seatNumber) {
    const seatElement = document.querySelector(`.booking-seat[data-seat-id="${seatId}"]`);
    if (!seatElement) return;

    const isFreeMy = seatElement.dataset.isFreeMy === '1';
    const isCommon = seatElement.dataset.isCommon === '1';
    if (!isFreeMy && !isCommon) return;

    const isSelected = seatElement.classList.contains('selected');
    const isRelease = seatElement.classList.contains('selected-release');

    if (!isSelected && !isRelease) {
        bookingSelectedSeats.push(seatId);
        seatElement.classList.add('selected');
        seatElement.classList.remove('selected-release');
    } else if (isSelected && !isRelease) {
        const index = bookingSelectedSeats.indexOf(seatId);
        if (index !== -1) bookingSelectedSeats.splice(index, 1);
        bookingSelectedReleaseSeats.push(seatId);
        seatElement.classList.remove('selected');
        seatElement.classList.add('selected-release');
    } else if (!isSelected && isRelease) {
        const index = bookingSelectedReleaseSeats.indexOf(seatId);
        if (index !== -1) bookingSelectedReleaseSeats.splice(index, 1);
        seatElement.classList.remove('selected-release');
    }

    seatElement.style.transform = 'scale(0.9)';
    setTimeout(() => { seatElement.style.transform = ''; }, 150);

    bookingUpdateCart();
}

function bookingUpdateCart() {
    const total = bookingSelectedSeats.length + bookingSelectedReleaseSeats.length;
    if (bookingCartCount) bookingCartCount.textContent = total;

    if (total > 0 && bookingCart) {
        bookingCart.classList.add('show');

        let seatNumbers = [];
        bookingSelectedSeats.forEach(seatId => {
            const el = document.querySelector(`.booking-seat[data-seat-id="${seatId}"]`);
            if (el) {
                const num = el.dataset.seatNumber;
                if (num) seatNumbers.push('🟠' + num);
            }
        });
        bookingSelectedReleaseSeats.forEach(seatId => {
            const el = document.querySelector(`.booking-seat[data-seat-id="${seatId}"]`);
            if (el) {
                const num = el.dataset.seatNumber;
                if (num) seatNumbers.push('🟣' + num);
            }
        });
        if (bookingCartSeatsList) bookingCartSeatsList.textContent = 'Места: ' + seatNumbers.join(', ');

        if (bookingSelectedSeats.length > 0) {
            if (bookingConfirmBtn) { bookingConfirmBtn.style.display = 'inline-block'; bookingConfirmBtn.disabled = false; }
            if (bookingCartFields) bookingCartFields.style.display = 'flex';
        } else {
            if (bookingConfirmBtn) { bookingConfirmBtn.style.display = 'inline-block'; bookingConfirmBtn.disabled = true; }
        }

        if (bookingSelectedReleaseSeats.length > 0) {
            if (bookingReleaseBtn) { bookingReleaseBtn.style.display = 'inline-block'; bookingReleaseBtn.disabled = false; }
        } else {
            if (bookingReleaseBtn) { bookingReleaseBtn.style.display = 'none'; bookingReleaseBtn.disabled = true; }
        }

        if (bookingSelectedSeats.length > 0 && bookingSelectedReleaseSeats.length === 0) {
            if (bookingCart) bookingCart.className = 'booking-cart show';
            if (bookingCartIcon) bookingCartIcon.textContent = '🛒';
            if (bookingModeBadge) { bookingModeBadge.textContent = '📌 Бронирование'; bookingModeBadge.className = 'mode-badge book'; }
            if (bookingConfirmBtn) { bookingConfirmBtn.textContent = '✅ Подтвердить бронирование'; bookingConfirmBtn.style.display = 'inline-block'; }
            if (bookingReleaseBtn) bookingReleaseBtn.style.display = 'none';
            if (bookingCartFields) bookingCartFields.style.display = 'flex';
        } else if (bookingSelectedReleaseSeats.length > 0 && bookingSelectedSeats.length === 0) {
            if (bookingCart) bookingCart.className = 'booking-cart show mode-release';
            if (bookingCartIcon) bookingCartIcon.textContent = '🔓';
            if (bookingModeBadge) { bookingModeBadge.textContent = '🔓 Передача в общий'; bookingModeBadge.className = 'mode-badge release'; }
            if (bookingConfirmBtn) bookingConfirmBtn.style.display = 'none';
            if (bookingReleaseBtn) { bookingReleaseBtn.style.display = 'inline-block'; bookingReleaseBtn.textContent = '🔓 Передать в общий'; }
            if (bookingCartFields) bookingCartFields.style.display = 'none';
        } else {
            if (bookingCart) bookingCart.className = 'booking-cart show';
            if (bookingCartIcon) bookingCartIcon.textContent = '📋';
            if (bookingModeBadge) { bookingModeBadge.textContent = '📋 Смешанный выбор'; bookingModeBadge.className = 'mode-badge mixed'; }
            if (bookingConfirmBtn) { bookingConfirmBtn.textContent = '✅ Подтвердить бронирование'; bookingConfirmBtn.style.display = 'inline-block'; }
            if (bookingReleaseBtn) { bookingReleaseBtn.style.display = 'inline-block'; bookingReleaseBtn.textContent = '🔓 Передать в общий'; }
            if (bookingSelectedSeats.length > 0 && bookingConfirmBtn) bookingConfirmBtn.disabled = false;
            else if (bookingConfirmBtn) bookingConfirmBtn.disabled = true;
            if (bookingSelectedReleaseSeats.length > 0 && bookingReleaseBtn) bookingReleaseBtn.disabled = false;
            else if (bookingReleaseBtn) bookingReleaseBtn.disabled = true;
            if (bookingCartFields) bookingCartFields.style.display = 'flex';
        }
    } else {
        if (bookingCart) bookingCart.classList.remove('show');
        if (bookingConfirmBtn) bookingConfirmBtn.disabled = true;
        if (bookingReleaseBtn) bookingReleaseBtn.disabled = true;
        if (bookingCartFields) bookingCartFields.style.display = 'flex';
    }

    if (bookingBookSeatsInput) bookingBookSeatsInput.value = JSON.stringify(bookingSelectedSeats);
    if (bookingReleaseSeatsInput) bookingReleaseSeatsInput.value = JSON.stringify(bookingSelectedReleaseSeats);
}

function bookingClearSelection() {
    bookingSelectedSeats.forEach(seatId => {
        const el = document.querySelector(`.booking-seat[data-seat-id="${seatId}"]`);
        if (el) {
            el.classList.remove('selected');
            el.classList.remove('selected-release');
        }
    });
    bookingSelectedReleaseSeats.forEach(seatId => {
        const el = document.querySelector(`.booking-seat[data-seat-id="${seatId}"]`);
        if (el) {
            el.classList.remove('selected');
            el.classList.remove('selected-release');
        }
    });
    bookingSelectedSeats = [];
    bookingSelectedReleaseSeats = [];
    bookingUpdateCart();
}

function bookingCloseCart() {
    if (bookingSelectedSeats.length > 0 || bookingSelectedReleaseSeats.length > 0) {
        bookingClearSelection();
    }
    if (bookingCart) bookingCart.classList.remove('show');
}


document.addEventListener('DOMContentLoaded', function () {
    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.addEventListener('submit', function (e) {
            const allSelected = [...bookingSelectedSeats, ...bookingSelectedReleaseSeats];

            if (allSelected.length === 0) {
                e.preventDefault();
                alert('Выберите места для действия');
                return;
            }

            const submitter = e.submitter;
            if (submitter) {
                if (submitter.classList.contains('btn-confirm')) {
                    if (bookingSelectedSeats.length === 0) {
                        e.preventDefault();
                        alert('Нет мест для бронирования (выберите оранжевые места)');
                        return;
                    }

                    const name = bookingOccupantName ? bookingOccupantName.value.trim() : '';
                    const empId = bookingOccupantEmployeeId ? bookingOccupantEmployeeId.value.trim() : '';

                    if (!name || !empId) {
                        e.preventDefault();
                        showBookingError('Введите ФИО и табельный номер сотрудника');
                        return;
                    }

                    this.querySelectorAll('input[name="occupant_name"], input[name="occupant_employee_id"]').forEach(el => el.remove());

                    const nameInput = document.createElement('input');
                    nameInput.type = 'hidden';
                    nameInput.name = 'occupant_name';
                    nameInput.value = name;
                    this.appendChild(nameInput);

                    const empInput = document.createElement('input');
                    empInput.type = 'hidden';
                    empInput.name = 'occupant_employee_id';
                    empInput.value = empId;
                    this.appendChild(empInput);

                    if (bookingReleaseSeatsInput) bookingReleaseSeatsInput.value = '';

                } else if (submitter.classList.contains('btn-release')) {
                    if (bookingSelectedReleaseSeats.length === 0) {
                        e.preventDefault();
                        alert('Нет мест для передачи (выберите фиолетовые места)');
                        return;
                    }

                    if (bookingBookSeatsInput) bookingBookSeatsInput.value = '';
                    this.querySelectorAll('input[name="occupant_name"], input[name="occupant_employee_id"]').forEach(el => el.remove());
                }
            }
        });
    }
});

// ===== ПАНЕЛЬ РЕДАКТИРОВАНИЯ (booking) =====
function bookingOpenEditPanel(seatId, seatNumber, occupantName, employeeId, deptName) {
    const editSeatId = document.getElementById('editSeatId');
    const editSeatNumber = document.getElementById('editSeatNumber');
    const editDeptName = document.getElementById('editDeptName');
    const editOccupantName = document.getElementById('editOccupantName');
    const editEmployeeId = document.getElementById('editEmployeeId');
    const seatEditPanel = document.getElementById('seatEditPanel');

    if (editSeatId) editSeatId.value = seatId;
    if (editSeatNumber) editSeatNumber.textContent = '(место ' + seatNumber + ')';
    if (editDeptName) editDeptName.textContent = deptName || '—';
    if (editOccupantName) editOccupantName.value = occupantName || '';
    if (editEmployeeId) editEmployeeId.value = employeeId || '';
    if (seatEditPanel) seatEditPanel.classList.add('show');
}

function bookingCloseEditPanel() {
    const seatEditPanel = document.getElementById('seatEditPanel');
    if (seatEditPanel) seatEditPanel.classList.remove('show');
}

// ===== ПОДСВЕТКА ОТДЕЛА (booking) =====
let bookingHighlightedDeptId = null;

function bookingHighlightDept(deptId, element) {
    document.querySelectorAll('.booking-stat-card').forEach(card => {
        card.classList.remove('active');
    });

    if (bookingHighlightedDeptId === deptId) {
        bookingHighlightedDeptId = null;
        document.querySelectorAll('.booking-seat.highlight-dept').forEach(seat => {
            seat.classList.remove('highlight-dept');
        });
        return;
    }

    if (element) element.classList.add('active');
    bookingHighlightedDeptId = deptId;

    document.querySelectorAll('.booking-seat.highlight-dept').forEach(seat => {
        seat.classList.remove('highlight-dept');
    });

    document.querySelectorAll('.booking-seat').forEach(seat => {
        const seatDeptId = parseInt(seat.dataset.deptId);
        if (seatDeptId === deptId &&
            !seat.classList.contains('free-my') &&
            !seat.classList.contains('free-common') &&
            !seat.classList.contains('booked-by-me')) {
            seat.classList.add('highlight-dept');
        }
    });
}

// ===== ВСПЛЫВАЮЩАЯ ПОДСКАЗКА (booking) =====
let bookingTooltipElement = null;



document.addEventListener('DOMContentLoaded', function () {
    if (bookingSelectedSeats.length === 0 && bookingSelectedReleaseSeats.length === 0) {
        if (bookingCart) bookingCart.classList.remove('show');
    }
});

// ============================================
// АРХИВ РЕЙСОВ (manager/archived_flights.php)
// ============================================
function archiveDeleteArchived(flightId) {
    if (confirm('Вы уверены, что хотите удалить этот рейс из архива?')) {
        window.location.href = 'delete_archived.php?id=' + flightId;
    }
}

function archiveResetFilter() {
    const url = new URL(window.location.href);
    url.searchParams.delete('search');
    url.searchParams.delete('date_from');
    url.searchParams.delete('date_to');
    url.searchParams.delete('page');
    window.location.href = url.toString();
}


// ============================================
// УПРАВЛЕНИЕ РЕЙСАМИ (manager/manage_flights.php)
// ============================================
function manageDeleteFlight(flightId) {
    if (confirm('Вы уверены, что хотите удалить этот рейс? Все связанные данные будут удалены!')) {
        window.location.href = 'delete_flight.php?id=' + flightId;
    }
}

function manageResetFilter() {
    const url = new URL(window.location.href);
    url.searchParams.delete('search');
    url.searchParams.delete('date_from');
    url.searchParams.delete('date_to');
    window.location.href = url.toString();
}


// ============================================
// ПРОСМОТР РЕЙСА (manager/view_flight.php)
// ============================================
let viewSelectedSeats = [];
let viewHighlightedDeptId = null;
let viewTooltipElement = null;

const viewSelectedCount = document.getElementById('selectedCount');
const viewSelectedSeatsInput = document.getElementById('selectedSeatsInput');
const viewAssignBtn = document.getElementById('assignBtn');

function viewToggleSeat(seatId, seatNumber) {
    const seatElement = document.querySelector(`.view-seat[data-seat-id="${seatId}"]`);
    if (!seatElement) return;

    if (seatElement.classList.contains('booked')) return;

    const index = viewSelectedSeats.indexOf(seatId);

    if (index === -1) {
        viewSelectedSeats.push(seatId);
        seatElement.classList.add('selected');
        seatElement.style.transform = 'scale(0.9)';
        setTimeout(() => {
            seatElement.style.transform = '';
        }, 150);
    } else {
        viewSelectedSeats.splice(index, 1);
        seatElement.classList.remove('selected');
    }

    viewUpdateSelected();
}

function viewUpdateSelected() {
    const count = viewSelectedSeats.length;
    if (viewSelectedCount) viewSelectedCount.textContent = count;
    if (viewSelectedSeatsInput) viewSelectedSeatsInput.value = JSON.stringify(viewSelectedSeats);
    if (viewAssignBtn) viewAssignBtn.disabled = (count === 0);
}

function viewHighlightDept(deptId, element) {
    document.querySelectorAll('.view-dept-stats .stat-card').forEach(item => {
        item.classList.remove('active');
    });

    if (viewHighlightedDeptId === deptId) {
        viewHighlightedDeptId = null;
        document.querySelectorAll('.view-seat.highlight-dept').forEach(seat => {
            seat.classList.remove('highlight-dept');
        });
        return;
    }

    if (element) element.classList.add('active');
    viewHighlightedDeptId = deptId;

    document.querySelectorAll('.view-seat.highlight-dept').forEach(seat => {
        seat.classList.remove('highlight-dept');
    });

    document.querySelectorAll('.view-seat').forEach(seat => {
        const seatDeptId = seat.dataset.deptId;
        if (seatDeptId && parseInt(seatDeptId) === deptId) {
            seat.classList.add('highlight-dept');
        }
    });
}

function viewClearHighlight() {
    document.querySelectorAll('.view-dept-stats .stat-card').forEach(item => {
        item.classList.remove('active');
    });
    viewHighlightedDeptId = null;
    document.querySelectorAll('.view-seat.highlight-dept').forEach(seat => {
        seat.classList.remove('highlight-dept');
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const assignForm = document.getElementById('assignForm');
    if (assignForm) {
        assignForm.addEventListener('submit', function () {
            setTimeout(() => {
                viewSelectedSeats = [];
                viewUpdateSelected();
                document.querySelectorAll('.view-seat.selected').forEach(el => {
                    el.classList.remove('selected');
                });
            }, 100);
        });
    }
});


// ============================================
// ПРОСМОТР АРХИВНОГО РЕЙСА (manager/view_archived.php)
// ============================================
let archivedViewHighlightedDeptId = null;
let archivedViewTooltipElement = null;

function archivedViewHighlightDept(deptId, element) {
    document.querySelectorAll('.archived-view-dept-list .dept-item').forEach(item => {
        item.classList.remove('active');
    });

    if (archivedViewHighlightedDeptId === deptId) {
        archivedViewHighlightedDeptId = null;
        document.querySelectorAll('.archived-view-seat.highlight-dept').forEach(seat => {
            seat.classList.remove('highlight-dept');
        });
        return;
    }

    if (element) element.classList.add('active');
    archivedViewHighlightedDeptId = deptId;

    document.querySelectorAll('.archived-view-seat.highlight-dept').forEach(seat => {
        seat.classList.remove('highlight-dept');
    });

    document.querySelectorAll('.archived-view-seat').forEach(seat => {
        const seatDeptId = seat.dataset.deptId;
        if (seatDeptId && parseInt(seatDeptId) === deptId) {
            seat.classList.add('highlight-dept');
        }
    });
}

function archivedViewClearHighlight() {
    document.querySelectorAll('.archived-view-dept-list .dept-item').forEach(item => {
        item.classList.remove('active');
    });
    archivedViewHighlightedDeptId = null;
    document.querySelectorAll('.archived-view-seat.highlight-dept').forEach(seat => {
        seat.classList.remove('highlight-dept');
    });
}


// ============================================
// SQL-РЕДАКТОР (db_settings/db_manager.php)
// ============================================
function sqlToggleStructure(header) {
    const content = header.nextElementSibling;
    const arrow = header.querySelector('.arrow');
    content.classList.toggle('hidden');
    arrow.classList.toggle('collapsed');
}

document.addEventListener('keydown', function (e) {
    if (e.ctrlKey && e.key === 'Enter') {
        const sqlForm = document.getElementById('sqlForm');
        if (sqlForm) sqlForm.submit();
    }
});


// ============================================
// УПРАВЛЕНИЕ БАЗОЙ ДАННЫХ (db_settings/view_db.php)
// ============================================
function viewdbToggleTable(header) {
    const content = header.nextElementSibling;
    const arrow = header.querySelector('.arrow');
    content.classList.toggle('hidden');
    arrow.classList.toggle('collapsed');
}

document.addEventListener('DOMContentLoaded', function () {
    const cleanCheckbox = document.querySelector('input[name="confirm_clean"]');
    const cleanBtn = document.getElementById('cleanBtn');

    if (cleanCheckbox && cleanBtn) {
        cleanCheckbox.addEventListener('change', function () {
            cleanBtn.disabled = !this.checked;
            cleanBtn.textContent = this.checked ? '🗑️ Очистить базу данных (подтверждено)' : '🗑️ Очистить базу данных';
        });
    }
});

function viewdbConfirmClean() {
    const checkbox = document.querySelector('input[name="confirm_clean"]');
    if (!checkbox || !checkbox.checked) {
        alert('Подтвердите очистку базы данных!');
        return false;
    }
    return confirm(
        '⚠️ ВНИМАНИЕ!\n\n' +
        'Вы собираетесь полностью очистить базу данных.\n' +
        'Будут удалены:\n' +
        '❌ Все рейсы\n' +
        '❌ Все места\n' +
        '❌ Все бронирования\n\n' +
        '✅ Пользователи и отделы сохранены.\n\n' +
        'Вы уверены, что хотите продолжить?'
    );
}


// ============================================
// ОБЩИЕ КЛАВИШИ
// ============================================
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        bookingCloseEditPanel();
        bookingCloseCart();
    }
});

document.addEventListener('click', function (e) {
    const panel = document.getElementById('seatEditPanel');
    if (panel && panel.classList.contains('show')) {
        if (!panel.contains(e.target) && !e.target.closest('.booking-seat.booked-by-me')) {
            bookingCloseEditPanel();
        }
    }
});

// ============================================
// УВЕДОМЛЕНИЯ (ДЛЯ ПОЛЬЗОВАТЕЛЕЙ)
// ============================================

let notificationInterval = null;
let isNotificationOpen = false;

function loadNotifications() {
    fetch('/public/ajax/get_notifications.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const dotEl = document.getElementById('notificationDot');
                const bellEl = document.getElementById('notificationBell');

                const notifications = data.notifications || [];

                // ===== ИСПРАВЛЕНО: преобразуем is_read в число =====
                const unread = notifications.filter(n => parseInt(n.is_read) === 0);
                const hasPending = unread.some(n => n.type === 'flight_request' && n.request_status === 'pending');
                const count = unread.length;

                // ===== ТОЛЬКО ТОЧКА, БЕЗ СЧЕТЧИКА =====
                if (count > 0 || hasPending) {
                    dotEl.style.display = 'block';
                    bellEl.classList.add('has-notifications');
                } else {
                    dotEl.style.display = 'none';
                    bellEl.classList.remove('has-notifications');
                }

                window.notificationsData = data.notifications || [];
                window.hasActiveRequests = data.has_active_requests || false;
            }
        })
        .catch(error => console.error('Error loading notifications:', error));
}

// ===== ПРИ ЗАГРУЗКЕ СТРАНИЦЫ =====
document.addEventListener('DOMContentLoaded', function () {
    loadNotifications();

    if (notificationInterval) {
        clearInterval(notificationInterval);
    }
    notificationInterval = setInterval(loadNotifications, 30000);
});

function toggleNotifications() {
    const dropdown = document.getElementById('notificationDropdown');

    if (isNotificationOpen) {
        dropdown.style.display = 'none';
        isNotificationOpen = false;
        return;
    }

    dropdown.style.display = 'block';
    isNotificationOpen = true;

    const list = document.getElementById('notificationList');
    const data = window.notificationsData || [];

    // Показываем только непрочитанные
    const unread = data.filter(n => parseInt(n.is_read) === 0);

    if (unread.length === 0) {
        list.innerHTML = '<div class="notification-empty">📭 Нет уведомлений</div>';
    } else {
        let html = unread.map(n => {
            let actions = '';

            // Активный запрос (pending) — показываем кнопки
            if (n.type === 'flight_request' && n.request_status === 'pending') {
                actions = `
                    <div class="notification-actions">
                        <button onclick="acceptRequest(${n.request_id})" class="btn-accept">✅ Принять</button>
                        <button onclick="rejectRequest(${n.request_id})" class="btn-reject">❌ Отклонить</button>
                    </div>
                `;
            }

            // Принятый запрос — кнопка перехода
            if (n.type === 'request_accepted') {
                actions = `
                    <div class="notification-actions">
                        <a href="/public/booking.php?flight_id=${n.flight_id}" class="btn-view">✈️ Перейти на рейс</a>
                    </div>
                `;
            }

            // Отмененный рейс
            if (n.type === 'flight_cancelled') {
                actions = `
                    <div class="notification-actions">
                        <span class="status-badge cancelled">❌ Рейс отменен</span>
                    </div>
                `;
            }

            // Отклоненный или истекший
            if (n.type === 'request_rejected' || n.type === 'request_expired') {
                actions = `
                    <div class="notification-actions">
                        <span class="status-badge ${n.type === 'request_rejected' ? 'rejected' : 'expired'}">
                            ${n.type === 'request_rejected' ? '❌ Отклонен' : '⏰ Истек'}
                        </span>
                    </div>
                `;
            }

            // ===== СОКРАЩЕННОЕ ОТОБРАЖЕНИЕ =====
            let deptInfo = '';
            if (n.requester_dept_name) {
                deptInfo = `<div class="notification-dept">🏢 Отдел: ${n.requester_dept_name}</div>`;
            }

            // Время с иконками
            let dateTimeInfo = '';
            if (n.flight_date && n.flight_time) {
                const dateObj = new Date(n.flight_date);
                const dateStr = dateObj.toLocaleDateString();
                const timeStr = n.flight_time.substring(0, 5);
                dateTimeInfo = `<div class="notification-datetime">✈️ ${n.flight_name} | 📅 ${dateStr} 🕐 ${timeStr}</div>`;
            }

            let reasonInfo = '';
            if (n.reason) {
                reasonInfo = `<div class="notification-reason">📝 ${n.reason}</div>`;
            }

            return `
                <div class="notification-item unread" data-id="${n.id}">
                    <div class="notification-title">${n.title}</div>
                    ${deptInfo}
                    ${dateTimeInfo}
                    ${reasonInfo}
                    ${actions}
                    <div class="notification-time">${new Date(n.created_at).toLocaleString()}</div>
                </div>
            `;
        }).join('');

        list.innerHTML = html;
    }
}

function closeNotifications() {
    const dropdown = document.getElementById('notificationDropdown');
    if (dropdown) {
        dropdown.style.display = 'none';
    }
    isNotificationOpen = false;
}

function markAllAsRead() {
    fetch('/public/ajax/mark_notification_read.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'all=true'
    }).then(() => {
        loadNotifications();
        if (isNotificationOpen) {
            closeNotifications();
            setTimeout(() => toggleNotifications(), 100);
        }
    });
}

function acceptRequest(requestId) {
    window.location.href = '/public/accept_request.php?id=' + requestId;
}

function rejectRequest(requestId) {
    if (!confirm('Отклонить запрос?')) return;

    fetch('/public/ajax/reject_request.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'request_id=' + requestId
    }).then(response => response.json())
        .then(data => {
            if (data.success) {
                loadNotifications();
                if (isNotificationOpen) {
                    closeNotifications();
                    setTimeout(() => toggleNotifications(), 100);
                }
            } else {
                alert('Ошибка: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Произошла ошибка при отклонении запроса');
        });
}

// Закрываем уведомления при клике вне
document.addEventListener('click', function (e) {
    const container = document.querySelector('.notification-container');
    if (container && !container.contains(e.target)) {
        closeNotifications();
    }
});