<?php
declare(strict_types=1);

$isFetchRequest = (
    (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && in_array(strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']), ['fetch', 'xmlhttprequest'], true))
    || (isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json'))
);

if ($isFetchRequest) {
    ini_set('display_errors', '0');
    ob_start();

    set_exception_handler(static function (Throwable $e): never {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'                  => false,
            'message'             => 'Ошибка сервера: ' . $e->getMessage(),
            'captcha_failed'      => true,
            'captcha_refresh_url' => 'captcha_image.php?scope=feedback&refresh=1&_=' . time() . random_int(100, 999),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    });

    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok'                  => false,
                'message'             => 'Критическая ошибка PHP: ' . $err['message'],
                'captcha_failed'      => true,
                'captcha_refresh_url' => 'captcha_image.php?scope=feedback&refresh=1&_=' . time() . random_int(100, 999),
            ], JSON_UNESCAPED_UNICODE);
        }
    });
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/captcha.php';

function pqFeedbackRespond(int $code, bool $ok, string $message, string $redirectUrl = '../index.php', bool $captchaFailed = false): never
{
    global $isFetchRequest;

    $captchaRefreshUrl = 'captcha_image.php?scope=feedback&refresh=1&_=' . time() . random_int(100, 999);

    if ($isFetchRequest) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'                  => $ok,
            'message'             => $message,
            'captcha_failed'      => $captchaFailed,
            'captcha_refresh_url' => $captchaRefreshUrl,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $_SESSION['feedback_flash'] = [
        'type'           => $ok ? 'success' : 'error',
        'message'        => $message,
        'captcha_failed' => $captchaFailed,
    ];
    header('Location: ' . $redirectUrl . '#feedbackForm');
    exit;
}

$redirectTarget = '../index.php';
if (!empty($_SERVER['HTTP_REFERER'])) {
    $parsed = parse_url((string)$_SERVER['HTTP_REFERER']);
    if (!empty($parsed['path'])) {
        $baseName = basename((string)$parsed['path']);
        if (preg_match('/^[a-zA-Z0-9_-]+\.php$/', $baseName)) {
            $redirectTarget = '../' . $baseName . (!empty($parsed['query']) ? '?' . $parsed['query'] : '');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pqFeedbackRespond(405, false, 'Метод не поддерживается.', $redirectTarget, true);
}

$csrfToken = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $csrfToken)) {
    pqFeedbackRespond(403, false, 'Недействительный токен безопасности. Обновите страницу.', $redirectTarget, true);
}

if (trim((string)($_POST['website_url'] ?? '')) !== '') {
    pqFeedbackRespond(200, true, 'Свиток отправлен Хранителям.', $redirectTarget, false);
}

$captchaInput = (string)($_POST['captcha'] ?? '');
if (!verifyLetterCaptcha('feedback', $captchaInput, true)) {
    pqFeedbackRespond(422, false, 'Неверный код с картинки капчи. Капча обновлена.', $redirectTarget, true);
}

$senderName  = trim((string)($_POST['sender_name'] ?? ''));
$senderEmail = trim((string)($_POST['sender_email'] ?? ''));
$subject     = trim((string)($_POST['subject'] ?? ''));
$message     = trim((string)($_POST['message'] ?? ''));

if ($senderName === '' || mb_strlen($senderName) > 80) {
    pqFeedbackRespond(422, false, 'Укажите ваше имя (до 80 символов).', $redirectTarget, true);
}
if ($senderEmail === '' || mb_strlen($senderEmail) > 120 || !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
    pqFeedbackRespond(422, false, 'Укажите корректный E-mail.', $redirectTarget, true);
}
if ($subject === '' || mb_strlen($subject) > 150) {
    pqFeedbackRespond(422, false, 'Укажите тему обращения (до 150 символов).', $redirectTarget, true);
}
if ($message === '' || mb_strlen($message) > 2000) {
    pqFeedbackRespond(422, false, 'Введите текст сообщения (до 2000 символов).', $redirectTarget, true);
}

try {
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO feedback_messages (sender_name, sender_email, subject, message)
         VALUES (:sender_name, :sender_email, :subject, :message)'
    );
    $stmt->execute([
        ':sender_name'  => $senderName,
        ':sender_email' => $senderEmail,
        ':subject'      => $subject,
        ':message'      => $message,
    ]);

    pqFeedbackRespond(200, true, 'Свиток отправлен! Сообщение сохранено в базе.', $redirectTarget, false);
} catch (Throwable $e) {
    error_log('Feedback DB error: ' . $e->getMessage());
    pqFeedbackRespond(500, false, 'Ошибка сохранения в БД: ' . $e->getMessage(), $redirectTarget, true);
}