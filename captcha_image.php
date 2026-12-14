<?php
declare(strict_types=1);

while (ob_get_level() > 0) {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$captchaHelper = __DIR__ . '/includes/captcha.php';
if (!is_file($captchaHelper)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Missing includes/captcha.php');
}

require_once $captchaHelper;

if (!extension_loaded('gd')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('PHP GD extension is disabled. Enable extension=gd in php.ini and restart Apache/Nginx/PHP.');
}

$allowedScopes = ['register', 'login', 'feedback'];
$scope = (string)($_GET['scope'] ?? 'default');
if (!in_array($scope, $allowedScopes, true)) {
    $scope = 'default';
}

$forceRefresh = isset($_GET['refresh']) && (string)$_GET['refresh'] === '1';
$code = $forceRefresh
    ? generateLetterCaptcha($scope, 5, false)
    : getLetterCaptchaCode($scope, 5, false);

outputLetterCaptchaImage($code, 190, 56);