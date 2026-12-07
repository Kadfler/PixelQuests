<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/captcha.php';

if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['auth_csrf'])) {
    $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
}

$captchaScope = 'register';
$errors = [];
$oldLogin = '';
$oldEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['refresh_captcha'])) {
        generateLetterCaptcha($captchaScope, 5, false);
        $oldLogin = trim((string)($_POST['login'] ?? ''));
        $oldEmail = trim((string)($_POST['email'] ?? ''));
    } else {
        $csrf = (string)($_POST['csrf_token'] ?? '');
        $login = trim((string)($_POST['login'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
        $captchaInput = (string)($_POST['captcha'] ?? '');

        $oldLogin = $login;
        $oldEmail = $email;

        if (!hash_equals($_SESSION['auth_csrf'], $csrf)) {
            $errors[] = 'Недействительный токен безопасности. Обновите страницу.';
        }

        if (!verifyLetterCaptcha($captchaScope, $captchaInput, true)) {
            $errors[] = 'Неверный код с картинки капчи.';
        }

        if ($login === '' || !preg_match('/^[a-zA-Z0-9_а-яА-ЯёЁ-]{3,32}$/u', $login)) {
            $errors[] = 'Ник должен содержать от 3 до 32 символов (буквы, цифры, дефис или подчеркивание).';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $errors[] = 'Введите корректный E-mail адрес.';
        }

        if (mb_strlen($password) < 6) {
            $errors[] = 'Пароль должен быть не короче 6 символов.';
        } elseif ($password !== $passwordConfirm) {
            $errors[] = 'Пароли не совпадают.';
        }

        if (empty($errors)) {
            try {
                $pdo = getPDO();

                $checkStmt = $pdo->prepare(
                    'SELECT id FROM users WHERE login = :login_check OR email = :email_check LIMIT 1'
                );
                $checkStmt->execute([
                    ':login_check' => $login,
                    ':email_check' => $email,
                ]);

                if ($checkStmt->fetch()) {
                    $errors[] = 'Пользователь с таким ником или E-mail уже зарегистрирован.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    $insertStmt = $pdo->prepare(
                        'INSERT INTO users (login, email, password_hash, role, is_banned)
                         VALUES (:login, :email, :password_hash, :role, 0)'
                    );
                    $insertStmt->execute([
                        ':login' => $login,
                        ':email' => $email,
                        ':password_hash' => $passwordHash,
                        ':role' => 'player',
                    ]);

                    unset($_SESSION['letter_captcha'][$captchaScope]);

                    $userId = (int)$pdo->lastInsertId();
                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id' => $userId,
                        'login' => $login,
                        'email' => $email,
                        'role' => 'player',
                    ];
                    $_SESSION['just_logged_in'] = true;

                    header('Location: index.php');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('Register DB error: ' . $e->getMessage());
                $errors[] = 'Ошибка базы данных при регистрации. Проверьте подключение к БД и таблицу users.';
            }
        }
    }
}

// Гарантируем, что код в сессии актуальный для отрисовки картинки
getLetterCaptchaCode($captchaScope, 5, false);
$captchaImgUrl = 'captcha_image.php?scope=' . urlencode($captchaScope) . '&_=' . time() . random_int(100, 999);

$pageTitle = 'Регистрация — PixelQuest';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section py-3">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="parchment-box auth-card">
                <span class="auth-kicker">НОВЫЙ ИСКАТЕЛЬ</span>
                <h1 class="auth-title mb-3">РЕГИСТРАЦИЯ В PIXELQUEST</h1>

                <?php if (!empty($errors)): ?>
                    <div class="auth-alert auth-alert--error mb-3" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['auth_csrf']) ?>">

                    <div class="mb-3">
                        <label for="regLogin" class="form-label auth-label">Никнейм</label>
                        <input type="text" id="regLogin" name="login" class="form-control rpg-input"
                               value="<?= e($oldLogin) ?>" placeholder="Например: ShadowCat" required maxlength="32">
                    </div>

                    <div class="mb-3">
                        <label for="regEmail" class="form-label auth-label">E-mail</label>
                        <input type="email" id="regEmail" name="email" class="form-control rpg-input"
                               value="<?= e($oldEmail) ?>" placeholder="adventurer@example.com" required maxlength="120">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="regPass" class="form-label auth-label">Пароль</label>
                            <input type="password" id="regPass" name="password" class="form-control rpg-input"
                                   placeholder="Минимум 6 символов" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="regPassConfirm" class="form-label auth-label">Повторите пароль</label>
                            <input type="password" id="regPassConfirm" name="password_confirm" class="form-control rpg-input"
                                   placeholder="Ещё раз пароль" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="regCaptcha" class="form-label auth-label">Введите буквы с картинки</label>
                        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                            <img src="<?= e($captchaImgUrl) ?>" alt="Капча с буквами" id="regCaptchaImg"
                                 width="190" height="56" style="border-radius: 6px; display: block;">
                            <button type="submit" name="refresh_captcha" value="1" formnovalidate
                                    class="nav-pill py-2 px-3" id="regRefreshCaptcha">
                                Обновить
                            </button>
                        </div>
                        <input type="text" id="regCaptcha" name="captcha" class="form-control rpg-input"
                               placeholder="Например: KRMPT" autocomplete="off" maxlength="10" required>
                    </div>

                    <button type="submit" class="btn-gold-cta w-100">
                        <span>СОЗДАТЬ АККАУНТ</span>
                        <span class="arrow">&gt;</span>
                    </button>
                </form>

                <div class="auth-switch mt-3 text-center">
                    <span>Уже есть аккаунт?</span>
                    <a href="login.php">Войти</a>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.getElementById('regRefreshCaptcha')?.addEventListener('click', function (e) {
    const img = document.getElementById('regCaptchaImg');
    if (img) {
        e.preventDefault();
        img.src = 'captcha_image.php?scope=register&refresh=1&_=' + Date.now() + Math.floor(Math.random() * 1000);
    }
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';