<?php
// ============================================
// НАСТРОЙКИ ВРЕМЕНИ
// ============================================

// Часовой пояс (смещение от UTC в часах)
define('TIMEZONE_OFFSET', 5); // UTC+5 (Екатеринбург)

/**
 * Получить текущее время с учетом часового пояса
 */
function getLocalTime($format = 'Y-m-d H:i:s')
{
    return date($format, time() + (TIMEZONE_OFFSET * 3600));
}

/**
 * Получить текущую дату
 */
function getLocalDate()
{
    return getLocalTime('Y-m-d');
}

/**
 * Получить текущее время (H:i)
 */
function getLocalTimeOnly()
{
    return getLocalTime('H:i');
}

/**
 * Получить время с вычетом минут
 */
function getLocalTimeThreshold($minutes = 10)
{
    return date('H:i', time() + (TIMEZONE_OFFSET * 3600) - ($minutes * 60));
}