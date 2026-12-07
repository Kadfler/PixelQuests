<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (!function_exists('e')) {
    function e(string|int|float|null $val): string {
        return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('safeUrl')) {
    function safeUrl(?string $url): string {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }
        $lower = strtolower($url);
        if (
            str_starts_with($lower, 'javascript:') ||
            str_starts_with($lower, 'data:') ||
            str_starts_with($lower, 'vbscript:')
        ) {
            return '';
        }
        return $url;
    }
}

$pageTitle = $pageTitle ?? 'PixelQuest — Платформа текстовых RPG';
$currentUser = $_SESSION['user'] ?? null;
$userRole = function_exists('currentUserRole') ? currentUserRole() : (string)($currentUser['role'] ?? 'guest');
$userLogin = $currentUser['login'] ?? null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <!-- Кастомные стили макета -->
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

    <!-- Анимированная дымка на фоне -->
    <div class="mist-layer" aria-hidden="true">
        <div class="mist-cloud mist-cloud--one"></div>
        <div class="mist-cloud mist-cloud--two"></div>
        <div class="mist-cloud mist-cloud--three"></div>
    </div>

    <div class="page-frame my-2 my-md-3">
        <span class="corner-diamond top-left"></span>
        <span class="corner-diamond top-right"></span>
        <span class="corner-diamond bottom-left"></span>
        <span class="corner-diamond bottom-right"></span>

        <div class="container-fluid px-0">

            <!-- ШАПКА НА БАЗЕ BOOTSTRAP NAVBAR -->
            <header class="navbar navbar-expand-lg site-header mb-4 px-3 py-2">
                <a href="index.php" class="navbar-brand brand-logo d-flex align-items-center gap-2 m-0" aria-label="На главную">
                    <svg class="star-logo-svg" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="goldStarGrad" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
                                <stop offset="0%" stop-color="#E5C57B"/>
                                <stop offset="50%" stop-color="#C59B5F"/>
                                <stop offset="100%" stop-color="#8A6633"/>
                            </linearGradient>
                        </defs>
                        <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z"
                              fill="url(#goldStarGrad)" stroke="#F3DC9F" stroke-width="1.5" stroke-linejoin="round"/>
                    </svg>
                    <span class="brand-title">PIXELQUEST</span>
                </a>

                <button class="navbar-toggler custom-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar"
                        aria-controls="mainNavbar" aria-expanded="false" aria-label="Переключить навигацию">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse justify-content-end" id="mainNavbar">
                    <nav class="navbar-nav header-nav gap-2 mt-3 mt-lg-0 align-items-lg-center">
                        <a href="index.php#scenarios" class="nav-pill">Кампании</a>
                        <?php if (!$currentUser): ?>
                            <a href="login.php" class="nav-pill">Войти</a>
                            <a href="register.php" class="nav-pill nav-pill--accent">Регистрация</a>
                        <?php else: ?>
                            <?php if (function_exists('hasRole') && hasRole('gm', 'admin')): ?>
                                <a href="panel.php" class="nav-pill">
                                    <?= $userRole === 'admin' ? 'Админ-панель' : 'Панель GM' ?>
                                </a>
                            <?php endif; ?>
                            <a href="profile.php" class="nav-pill nav-pill--accent">Профиль: <?= e($userLogin) ?></a>
                            <a href="logout.php" class="nav-pill">Выйти</a>
                        <?php endif; ?>
                    </nav>
                </div>
            </header>