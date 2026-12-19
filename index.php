<?php

require_once __DIR__ . '/config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user']['id_user'])) {
    redirect('views/laporan/dashboard.php');
} else {
    redirect('views/auth/login.php');
}