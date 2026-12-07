<?php
declare(strict_types=1);

// Параметры подключения к БД (MySQL 8.0+ / MariaDB)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'pixelquest_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Ключ для подписи Time-trap и других токенов
define('APP_SECRET_KEY', 'change_this_to_a_long_random_secret_key_2026');

// Настройки безопасности формы обратной связи
define('FEEDBACK_MIN_SECONDS', 3);      // Time-trap: минимум секунд на заполнение
define('FEEDBACK_RATE_LIMIT', 3);       // Максимум сообщений...
define('FEEDBACK_RATE_WINDOW', 600);    // ...за 10 минут (600 сек)

// Подключение к БД через PDO (п. 2.1 и 6.4 ТЗ)
function getPDO(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    return $pdo;
}

function currentUserRole(): string
{
    return (string)($_SESSION['user']['role'] ?? 'guest');
}

function hasRole(string ...$roles): bool
{
    if (empty($_SESSION['user']['id'])) {
        return false;
    }
    return in_array(currentUserRole(), $roles, true);
}

function requireRole(string ...$roles): void
{
    if (empty($_SESSION['user']['id'])) {
        header('Location: login.php');
        exit;
    }

    if (!in_array(currentUserRole(), $roles, true)) {
        http_response_code(403);
        exit('Доступ запрещён.');
    }
}