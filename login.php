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

$captchaScope = 'login';
$errors = [];
$oldIdentity = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['refresh_captcha'])) {
        generateLetterCaptcha($captchaScope, 5, false);
        $oldIdentity = trim((string)($_POST['identity'] ?? ''));
    } else {
        $csrf = (string)($_POST['csrf_token'] ?? '');
        $identity = trim((string)($_POST['identity'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $captchaInput = (string)($_POST['captcha'] ?? '');

        $oldIdentity = $identity;

        if (!hash_equals($_SESSION['auth_csrf'], $csrf)) {
            $errors[] = 'Недействительный токен безопасности. Обновите страницу.';
        }

        if (!verifyLetterCaptcha($captchaScope, $captchaInput, true)) {
            $errors[] = 'Неверный код с картинки капчи.';
        }

        if ($identity === '' || $password === '') {
            $errors[] = 'Введите ник (или E-mail) и пароль.';
        }

        if (empty($errors)) {
            try {
                $pdo = getPDO();

                $stmt = $pdo->prepare(
                    'SELECT id, login, email, password_hash, role, is_banned
                     FROM users
                     WHERE login = :login_check OR email = :email_check
                     LIMIT 1'
                );
                $stmt->execute([
                    ':login_check' => $identity,
                    ':email_check' => $identity,
                ]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, (string)$user['password_hash'])) {
                    $errors[] = 'Неверный ник/E-mail или пароль.';
                } elseif ((int)$user['is_banned'] === 1) {
                    $errors[] = 'Этот аккаунт заблокирован администратором.';
                } else {
                    unset($_SESSION['letter_captcha'][$captchaScope]);

                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id' => (int)$user['id'],
                        'login' => (string)$user['login'],
                        'email' => (string)$user['email'],
                        'role' => (string)$user['role'],
                    ];
                    $_SESSION['just_logged_in'] = true;

                    header('Location: index.php');
                    exit;
                }
            } catch (Throwable $e) {
                error_log('Login DB error: ' . $e->getMessage());
                $errors[] = 'Ошибка базы данных при входе. Проверьте подключение к БД и таблицу users.';
            }
        }
    }
}

getLetterCaptchaCode($captchaScope, 5, false);
$captchaImgUrl = 'captcha_image.php?scope=' . urlencode($captchaScope) . '&_=' . time() . random_int(100, 999);

$pageTitle = 'Вход — PixelQuest';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section py-3">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-5">
            <div class="parchment-box auth-card">
                <span class="auth-kicker">ВРАТА ГРИМУАРА</span>
                <h1 class="auth-title mb-3">ВХОД В PIXELQUEST</h1>

                <?php if (!empty($errors)): ?>
                    <div class="auth-alert auth-alert--error mb-3" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['auth_csrf']) ?>">

                    <div class="mb-3">
                        <label for="loginIdentity" class="form-label auth-label">Ник или E-mail</label>
                        <input type="text" id="loginIdentity" name="identity" class="form-control rpg-input"
                               value="<?= e($oldIdentity) ?>" placeholder="Введите ник или почту" required>
                    </div>

                    <div class="mb-3">
                        <label for="loginPassword" class="form-label auth-label">Пароль</label>
                        <input type="password" id="loginPassword" name="password" class="form-control rpg-input"
                               placeholder="Введите пароль" required>
                    </div>

                    <div class="mb-4">
                        <label for="loginCaptcha" class="form-label auth-label">Введите буквы с картинки</label>
                        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                            <img src="<?= e($captchaImgUrl) ?>" alt="Капча с буквами" id="loginCaptchaImg"
                                 width="190" height="56" style="border-radius: 6px; display: block;">
                            <button type="submit" name="refresh_captcha" value="1" formnovalidate
                                    class="nav-pill py-2 px-3" id="loginRefreshCaptcha">
                                Обновить
                            </button>
                        </div>
                        <input type="text" id="loginCaptcha" name="captcha" class="form-control rpg-input"
                               placeholder="Введите буквы с картинки" autocomplete="off" maxlength="10" required>
                    </div>

                    <button type="submit" class="btn-gold-cta w-100">
                        <span>ВОЙТИ</span>
                        <span class="arrow">&gt;</span>
                    </button>
                </form>

                <div class="auth-switch mt-3 text-center">
                    <span>Впервые в PixelQuest?</span>
                    <a href="register.php">Зарегистрироваться</a>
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