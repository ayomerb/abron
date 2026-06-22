<?php
// ============================================
// НАСТРОЙКИ ВРЕМЕНИ
// ============================================

// Принудительно устанавливаем UTC+5 (Екатеринбург)
date_default_timezone_set('Asia/Yekaterinburg');

function getLocalTime($format = 'Y-m-d H:i:s')
{
    return date($format);
}

function getLocalDate()
{
    return date('Y-m-d');
}

function getLocalTimeOnly()
{
    return date('H:i');
}

function getLocalTimeThreshold($minutes = 10)
{
    return date('H:i', time() - ($minutes * 60));
}
?>