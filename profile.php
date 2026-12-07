<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/config.php';

if (empty($_SESSION['user']['id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

$userId = (int)$_SESSION['user']['id'];
$errors = [];
$successMessages = [];

$roleLabels = [
    'player' => 'Искатель приключений',
    'gm'     => 'Гейм-мастер',
    'admin'  => 'Архимаг (Админ)',
];

function pqProfileTableHasColumn(PDO $pdo, string $table, string $column): bool {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        return false;
    }
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        return (bool)$stmt->fetch();
    } catch (Throwable) {
        return false;
    }
}

try {
    $pdo = getPDO();

    $userStmt = $pdo->prepare(
        'SELECT id, login, email, password_hash, role, is_banned, avatar_url, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $userStmt->execute([':id' => $userId]);
    $dbUser = $userStmt->fetch();

    if (!$dbUser || (int)$dbUser['is_banned'] === 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = (string)($_POST['csrf_token'] ?? '');
        $action = (string)($_POST['action'] ?? '');

        if (!hash_equals($_SESSION['profile_csrf'], $csrf)) {
            $errors[] = 'Недействительный токен безопасности. Обновите страницу.';
        } elseif ($action === 'update_info') {
            $newLogin = trim((string)($_POST['login'] ?? ''));
            $newEmail = trim((string)($_POST['email'] ?? ''));

            if ($newLogin === '' || !preg_match('/^[a-zA-Z0-9_а-яА-ЯёЁ-]{3,32}$/u', $newLogin)) {
                $errors[] = 'Ник должен содержать от 3 до 32 символов (буквы, цифры, дефис или подчеркивание).';
            }

            if ($newEmail === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($newEmail) > 120) {
                $errors[] = 'Введите корректный E-mail адрес.';
            }

            if (empty($errors)) {
                $dupStmt = $pdo->prepare(
                    'SELECT id FROM users
                     WHERE (login = :login_check OR email = :email_check) AND id <> :current_id
                     LIMIT 1'
                );
                $dupStmt->execute([
                    ':login_check' => $newLogin,
                    ':email_check' => $newEmail,
                    ':current_id'  => $userId,
                ]);

                if ($dupStmt->fetch()) {
                    $errors[] = 'Этот ник или E-mail уже занят другим искателем.';
                } else {
                    $updStmt = $pdo->prepare(
                        'UPDATE users SET login = :login, email = :email WHERE id = :id'
                    );
                    $updStmt->execute([
                        ':login' => $newLogin,
                        ':email' => $newEmail,
                        ':id'    => $userId,
                    ]);

                    $dbUser['login'] = $newLogin;
                    $dbUser['email'] = $newEmail;
                    $_SESSION['user']['login'] = $newLogin;
                    $_SESSION['user']['email'] = $newEmail;

                    $successMessages[] = 'Данные свитка профиля обновлены.';
                }
            }
        } elseif ($action === 'update_avatar') {
            if (!empty($_POST['reset_avatar'])) {
                $oldAvatar = (string)($dbUser['avatar_url'] ?? '');
                $updAvatar = $pdo->prepare('UPDATE users SET avatar_url = NULL WHERE id = :id');
                $updAvatar->execute([':id' => $userId]);

                if ($oldAvatar !== '' && str_starts_with($oldAvatar, 'uploads/avatars/')) {
                    $fullOldPath = __DIR__ . '/' . $oldAvatar;
                    if (is_file($fullOldPath)) {
                        @unlink($fullOldPath);
                    }
                }

                $dbUser['avatar_url'] = null;
                $_SESSION['user']['avatar_url'] = null;
                $successMessages[] = 'Аватар сброшен на фамильяра.';
            } elseif (empty($_FILES['avatar']) || (int)$_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Выберите файл изображения для загрузки.';
            } else {
                $file = $_FILES['avatar'];
                $maxSize = 2 * 1024 * 1024;

                if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'Ошибка при загрузке файла на сервер.';
                } elseif ((int)$file['size'] <= 0 || (int)$file['size'] > $maxSize) {
                    $errors[] = 'Размер аватарки не должен превышать 2 МБ.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file((string)$file['tmp_name']);

                    $allowedMimes = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                        'image/gif'  => 'gif',
                    ];

                    if (!is_string($mime) || !isset($allowedMimes[$mime])) {
                        $errors[] = 'Разрешены только изображения JPG, PNG, WEBP или GIF.';
                    } else {
                        $uploadDir = __DIR__ . '/uploads/avatars';
                        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                            $errors[] = 'Не удалось создать директорию для аватарок.';
                        } else {
                            $ext = $allowedMimes[$mime];
                            $fileName = sprintf('avatar_%d_%s.%s', $userId, bin2hex(random_bytes(8)), $ext);
                            $destPath = $uploadDir . '/' . $fileName;
                            $relativeUrl = 'uploads/avatars/' . $fileName;

                            if (!move_uploaded_file((string)$file['tmp_name'], $destPath)) {
                                $errors[] = 'Не удалось сохранить файл аватарки.';
                            } else {
                                $oldAvatar = (string)($dbUser['avatar_url'] ?? '');

                                $updAvatar = $pdo->prepare(
                                    'UPDATE users SET avatar_url = :avatar_url WHERE id = :id'
                                );
                                $updAvatar->execute([
                                    ':avatar_url' => $relativeUrl,
                                    ':id'         => $userId,
                                ]);

                                if ($oldAvatar !== '' && str_starts_with($oldAvatar, 'uploads/avatars/')) {
                                    $fullOldPath = __DIR__ . '/' . $oldAvatar;
                                    if (is_file($fullOldPath)) {
                                        @unlink($fullOldPath);
                                    }
                                }

                                $dbUser['avatar_url'] = $relativeUrl;
                                $_SESSION['user']['avatar_url'] = $relativeUrl;
                                $successMessages[] = 'Аватарка успешно обновлена.';
                            }
                        }
                    }
                }
            }
        } elseif ($action === 'update_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');

            if (!password_verify($currentPassword, (string)$dbUser['password_hash'])) {
                $errors[] = 'Текущий пароль введён неверно.';
            } elseif (mb_strlen($newPassword) < 6) {
                $errors[] = 'Новый пароль должен быть не короче 6 символов.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors[] = 'Новые пароли не совпадают.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $passStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $passStmt->execute([
                    ':hash' => $newHash,
                    ':id'   => $userId,
                ]);

                $dbUser['password_hash'] = $newHash;
                $successMessages[] = 'Тайный шифр (пароль) успешно изменён.';
            }
        }
    }

    $savesStmt = $pdo->prepare(
        'SELECT
            gs.id AS save_id,
            gs.scenario_id,
            gs.hp,
            gs.max_hp,
            gs.gold,
            gs.exp,
            gs.updated_at,
            s.title AS scenario_title,
            s.description AS scenario_desc,
            l.title AS location_title,
            (SELECT COUNT(*) FROM player_quests pq WHERE pq.save_id = gs.id AND pq.status = "completed") AS completed_quests,
            (SELECT COALESCE(SUM(pi.quantity), 0) FROM player_inventory pi WHERE pi.save_id = gs.id) AS items_count
         FROM game_saves gs
         INNER JOIN scenarios s ON s.id = gs.scenario_id
         INNER JOIN locations l ON l.id = gs.current_location_id
         WHERE gs.user_id = :user_id
         ORDER BY gs.updated_at DESC'
    );
    $savesStmt->execute([':user_id' => $userId]);
    $saves = $savesStmt->fetchAll();

    $totalExp = 0;
    $totalGold = 0;
    $totalCompletedQuests = 0;
    foreach ($saves as $save) {
        $totalExp += (int)$save['exp'];
        $totalGold += (int)$save['gold'];
        $totalCompletedQuests += (int)$save['completed_quests'];
    }

    $userFeedbackReplies = [];
    try {
        $hasFbUserId = pqProfileTableHasColumn($pdo, 'feedback_messages', 'user_id');
        $hasFbReply = pqProfileTableHasColumn($pdo, 'feedback_messages', 'admin_reply');
        $hasFbRepliedAt = pqProfileTableHasColumn($pdo, 'feedback_messages', 'replied_at');
        $hasFbRepliedBy = pqProfileTableHasColumn($pdo, 'feedback_messages', 'replied_by');

        $replyExpr = $hasFbReply ? 'admin_reply' : 'NULL';
        $repAtExpr = $hasFbRepliedAt ? 'replied_at' : 'NULL';
        $repByExpr = $hasFbRepliedBy ? 'replied_by' : 'NULL';

        if ($hasFbUserId) {
            $fbStmt = $pdo->prepare(
                "SELECT id, subject, message, created_at,
                        {$replyExpr} AS admin_reply,
                        {$repAtExpr} AS replied_at,
                        {$repByExpr} AS replied_by
                 FROM feedback_messages
                 WHERE user_id = :uid
                    OR LOWER(TRIM(sender_email)) = LOWER(TRIM(:email))
                    OR LOWER(TRIM(sender_name)) = LOWER(TRIM(:login))
                 ORDER BY id DESC LIMIT 30"
            );
            $fbStmt->execute([
                ':uid'   => $userId,
                ':email' => (string)$dbUser['email'],
                ':login' => (string)$dbUser['login'],
            ]);
        } else {
            $fbStmt = $pdo->prepare(
                "SELECT id, subject, message, created_at,
                        {$replyExpr} AS admin_reply,
                        {$repAtExpr} AS replied_at,
                        {$repByExpr} AS replied_by
                 FROM feedback_messages
                 WHERE LOWER(TRIM(sender_email)) = LOWER(TRIM(:email))
                    OR LOWER(TRIM(sender_name)) = LOWER(TRIM(:login))
                 ORDER BY id DESC LIMIT 30"
            );
            $fbStmt->execute([
                ':email' => (string)$dbUser['email'],
                ':login' => (string)$dbUser['login'],
            ]);
        }
        $userFeedbackReplies = $fbStmt->fetchAll();
    } catch (Throwable $fbErr) {
        error_log('Profile feedback load error: ' . $fbErr->getMessage());
        $userFeedbackReplies = [];
    }
} catch (Throwable $e) {
    error_log('Profile DB error: ' . $e->getMessage());
    $errors[] = 'Не удалось загрузить данные хроник из базы данных.';
    $dbUser = [
        'id'         => $userId,
        'login'      => (string)($_SESSION['user']['login'] ?? 'Искатель'),
        'email'      => (string)($_SESSION['user']['email'] ?? ''),
        'role'       => (string)($_SESSION['user']['role'] ?? 'player'),
        'avatar_url' => (string)($_SESSION['user']['avatar_url'] ?? ''),
        'created_at' => date('Y-m-d H:i:s'),
    ];
    $saves = [];
    $totalExp = 0;
    $totalGold = 0;
    $totalCompletedQuests = 0;
    $userFeedbackReplies = $userFeedbackReplies ?? [];
}

$userRoleCode = (string)($dbUser['role'] ?? 'player');
$userRoleName = $roleLabels[$userRoleCode] ?? 'Искатель приключений';
$createdFormatted = date('d.m.Y', strtotime((string)$dbUser['created_at']));
$avatarUrl = trim((string)($dbUser['avatar_url'] ?? ''));

$pageTitle = 'Профиль искателя — PixelQuest';
require_once __DIR__ . '/includes/header.php';
?>

<section class="profile-hero py-2">
    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-3">
        <div>
            <span class="hero-subtitle">ЛИЧНЫЙ ГРИМУАР</span>
            <h1 class="hero-title mb-0">ПРОФИЛЬ ИСКАТЕЛЯ</h1>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if (in_array($userRoleCode, ['gm', 'admin'], true)): ?>
                <a href="panel.php" class="btn-gold-profile">
                    <?= $userRoleCode === 'admin' ? 'Админ-панель' : 'Конструктор GM' ?>
                </a>
            <?php endif; ?>
            <a href="index.php#scenarios" class="nav-pill py-1 px-3">К сценариям</a>
            <a href="logout.php" class="nav-pill py-1 px-3">Выйти</a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="auth-alert auth-alert--error mb-3" role="alert">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($successMessages)): ?>
        <div class="parchment-box mb-3 py-2 px-3" role="status">
            <ul class="mb-0 ps-3">
                <?php foreach ($successMessages as $msg): ?>
                    <li><strong><?= e($msg) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4 align-items-stretch">
        <div class="col-auto mx-auto mx-md-0">
            <div class="arch-portrait h-100">
                <div class="arch-portrait-inner">
                    <?php if ($avatarUrl !== ''): ?>
                        <img src="<?= e($avatarUrl) ?>" alt="Аватар искателя <?= e((string)$dbUser['login']) ?>" class="rpg-avatar-img">
                    <?php else: ?>
                        <svg class="pixel-cat-svg" viewBox="0 0 32 38" shape-rendering="crispEdges" xmlns="http://www.w3.org/2000/svg">
                            <rect x="3" y="21" width="2" height="5" fill="#120E16"/>
                            <rect x="5" y="25" width="2" height="3" fill="#120E16"/>
                            <rect x="7" y="26" width="3" height="2" fill="#120E16"/>

                            <rect x="13" y="8" width="2" height="4" fill="#120E16"/>
                            <rect x="15" y="10" width="2" height="3" fill="#120E16"/>
                            <rect x="13" y="12" width="1" height="2" fill="#DDD5CE"/>

                            <rect x="23" y="8" width="2" height="4" fill="#120E16"/>
                            <rect x="21" y="10" width="2" height="3" fill="#120E16"/>
                            <rect x="23" y="12" width="1" height="2" fill="#DDD5CE"/>

                            <rect x="10" y="15" width="17" height="12" fill="#120E16"/>
                            <rect x="8" y="17" width="2" height="9" fill="#120E16"/>
                            <rect x="27" y="17" width="2" height="9" fill="#120E16"/>
                            <rect x="11" y="13" width="15" height="2" fill="#120E16"/>
                            <rect x="11" y="27" width="15" height="2" fill="#120E16"/>

                            <rect x="16" y="20" width="2" height="4" fill="#DDD5CE"/>
                            <rect x="23" y="20" width="2" height="4" fill="#DDD5CE"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <span class="portrait-caption rpg-portrait-name"><?= e((string)$dbUser['login']) ?></span>
            </div>
        </div>

        <div class="col">
            <div class="parchment-box h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <span class="arch-badge"><?= e($userRoleName) ?></span>
                        <span class="arch-difficulty">В хрониках с <?= e($createdFormatted) ?></span>
                    </div>

                    <h2 class="h4 mb-1"><strong><?= e((string)$dbUser['login']) ?></strong></h2>
                    <p class="parchment-text mb-3"><?= e((string)$dbUser['email']) ?></p>
                </div>

                <div class="row row-cols-2 row-cols-sm-4 g-2 pt-2 border-top border-dark border-opacity-25">
                    <div class="col">
                        <div class="small text-uppercase opacity-75">Кампаний</div>
                        <div class="fs-5 fw-bold"><?= count($saves) ?></div>
                    </div>
                    <div class="col">
                        <div class="small text-uppercase opacity-75">Квестов</div>
                        <div class="fs-5 fw-bold"><?= $totalCompletedQuests ?></div>
                    </div>
                    <div class="col">
                        <div class="small text-uppercase opacity-75">Опыт (EXP)</div>
                        <div class="fs-5 fw-bold"><?= $totalExp ?></div>
                    </div>
                    <div class="col">
                        <div class="small text-uppercase opacity-75">Золото</div>
                        <div class="fs-5 fw-bold"><?= $totalGold ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="gold-divider" role="separator">
    <span class="divider-cross">+</span>
    <span class="divider-line"></span>
    <span class="divider-diamond"></span>
    <span class="divider-line"></span>
    <span class="divider-cross">+</span>
</div>

<section class="profile-saves py-2">
    <div class="section-heading text-center mb-4">
        <span class="section-kicker">ЗАКЛАДКИ В ХРОНИКАХ</span>
        <h2>ВАШИ СОХРАНЕНИЯ</h2>
    </div>

    <?php if (empty($saves)): ?>
        <div class="parchment-box text-center py-4">
            <p class="parchment-lead mb-2">
                <strong>Страницы твоего дневника пока пусты.</strong>
            </p>
            <p class="parchment-text mb-3">
                Выбери любую историю на главной странице, чтобы сделать первый шаг и сохранить прогресс.
            </p>
            <a href="index.php#scenarios" class="btn-gold-cta">
                <span>ВЫБРАТЬ ИСТОРИЮ</span>
                <span class="arrow">&gt;</span>
            </a>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
            <?php foreach ($saves as $save): ?>
                <?php
                $hp = max(0, (int)$save['hp']);
                $maxHp = max(1, (int)$save['max_hp']);
                $hpPercent = min(100, (int)round(($hp / $maxHp) * 100));
                $updatedAt = date('d.m.Y H:i', strtotime((string)$save['updated_at']));
                ?>
                <div class="col">
                    <article class="arch-card h-100">
                        <div class="arch-card-content">
                            <span class="arch-badge">Локация: <?= e((string)$save['location_title']) ?></span>
                            <h3 class="arch-card-title"><?= e((string)$save['scenario_title']) ?></h3>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>Здоровье (HP)</span>
                                    <span><strong><?= $hp ?> / <?= $maxHp ?></strong></span>
                                </div>
                                <div class="progress save-hp-track">
                                    <div class="progress-bar save-hp-bar"
                                         role="progressbar"
                                         data-hp-percent="<?= $hpPercent ?>"
                                         aria-valuenow="<?= $hp ?>"
                                         aria-valuemin="0"
                                         aria-valuemax="<?= $maxHp ?>"></div>
                                </div>
                            </div>

                            <p class="arch-card-desc mb-2">
                                Золото: <strong><?= (int)$save['gold'] ?></strong> ·
                                Опыт: <strong><?= (int)$save['exp'] ?></strong> ·
                                Предметов: <strong><?= (int)$save['items_count'] ?></strong>
                            </p>
                            <span class="arch-difficulty">Сохранено: <?= e($updatedAt) ?></span>
                        </div>

                        <a href="play.php?scenario_id=<?= (int)$save['scenario_id'] ?>" class="arch-card-action">
                            <span>Продолжить путь</span>
                            <svg class="arch-star-svg" viewBox="0 0 64 64" fill="none">
                                <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z"
                                      fill="url(#goldStarGrad)"/>
                            </svg>
                        </a>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="gold-divider" role="separator">
    <span class="divider-cross">+</span>
    <span class="divider-line"></span>
    <span class="divider-diamond"></span>
    <span class="divider-line"></span>
    <span class="divider-cross">+</span>
</div>

<section class="profile-feedback py-2" id="feedback-replies">
    <div class="section-heading text-center mb-4">
        <span class="section-kicker">ПОЧТА СОВЕТА</span>
        <h2>ОБРАЩЕНИЯ И ОТВЕТЫ</h2>
    </div>

    <?php if (empty($userFeedbackReplies)): ?>
        <div class="parchment-box text-center py-3">
            <p class="parchment-text mb-0">
                У вас пока нет отправленных обращений. Написать в поддержку можно через форму в подвале сайта.
            </p>
        </div>
    <?php else: ?>
        <div class="d-grid gap-3">
            <?php foreach ($userFeedbackReplies as $fbItem): ?>
                <?php $hasAdminReply = trim((string)($fbItem['admin_reply'] ?? '')) !== ''; ?>
                <div class="parchment-box py-3 px-4">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <div>
                            <strong class="fs-6"><?= e((string)$fbItem['subject']) ?></strong>
                            <span class="small opacity-75 ms-2">от <?= e((string)$fbItem['created_at']) ?></span>
                        </div>
                        <?php if ($hasAdminReply): ?>
                            <span class="badge bg-success">Есть ответ</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Ожидает ответа</span>
                        <?php endif; ?>
                    </div>

                    <div class="small mb-2 repl-preview-text">
                        <?= e((string)$fbItem['message']) ?>
                    </div>

                    <?php if ($hasAdminReply): ?>
                        <div class="p-3 rounded mt-2 profile-admin-reply">
                            <div class="small fw-bold mb-1">
                                Ответ администрации
                                <?php if (!empty($fbItem['replied_by'])): ?>
                                    (<?= e((string)$fbItem['replied_by']) ?>)
                                <?php endif; ?>
                                <?php if (!empty($fbItem['replied_at'])): ?>
                                    · <span class="opacity-75"><?= e((string)$fbItem['replied_at']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="repl-preview-text"><?= e((string)$fbItem['admin_reply']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="gold-divider" role="separator">
    <span class="divider-cross">+</span>
    <span class="divider-line"></span>
    <span class="divider-diamond"></span>
    <span class="divider-line"></span>
    <span class="divider-cross">+</span>
</div>

<section class="profile-settings py-2">
    <div class="section-heading text-center mb-4">
        <span class="section-kicker">ПЕЧАТЬ И ИМЯ</span>
        <h2>НАСТРОЙКИ УЧЁТНОЙ ЗАПИСИ</h2>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="parchment-box auth-card h-100">
                <span class="auth-kicker">ЛИЧНЫЕ ДАННЫЕ</span>
                <h3 class="auth-title h5 mb-3">ИЗМЕНИТЬ НИК И E-MAIL</h3>

                <form method="POST" action="profile.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_csrf']) ?>">
                    <input type="hidden" name="action" value="update_info">

                    <div class="mb-3">
                        <label for="profLogin" class="form-label auth-label">Никнейм</label>
                        <input type="text" id="profLogin" name="login" class="form-control rpg-input"
                               value="<?= e((string)$dbUser['login']) ?>" required maxlength="32">
                    </div>

                    <div class="mb-4">
                        <label for="profEmail" class="form-label auth-label">E-mail</label>
                        <input type="email" id="profEmail" name="email" class="form-control rpg-input"
                               value="<?= e((string)$dbUser['email']) ?>" required maxlength="120">
                    </div>

                    <button type="submit" class="btn-gold-cta w-100">
                        <span>СОХРАНИТЬ ДАННЫЕ</span>
                        <span class="arrow">&gt;</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="parchment-box auth-card h-100">
                <span class="auth-kicker">БЕЗОПАСНОСТЬ</span>
                <h3 class="auth-title h5 mb-3">СМЕНИТЬ ПАРОЛЬ</h3>

                <form method="POST" action="profile.php" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_csrf']) ?>">
                    <input type="hidden" name="action" value="update_password">

                    <div class="mb-3">
                        <label for="profCurPass" class="form-label auth-label">Текущий пароль</label>
                        <input type="password" id="profCurPass" name="current_password" class="form-control rpg-input"
                               placeholder="Введите действующий пароль" required>
                    </div>

                    <div class="row g-2 mb-4">
                        <div class="col-sm-6">
                            <label for="profNewPass" class="form-label auth-label">Новый пароль</label>
                            <input type="password" id="profNewPass" name="new_password" class="form-control rpg-input"
                                   placeholder="Минимум 6 символов" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="profConfirmPass" class="form-label auth-label">Повторите пароль</label>
                            <input type="password" id="profConfirmPass" name="confirm_password" class="form-control rpg-input"
                                   placeholder="Ещё раз новый пароль" required>
                        </div>
                    </div>

                    <button type="submit" class="btn-gold-cta w-100">
                        <span>ОБНОВИТЬ ПАРОЛЬ</span>
                        <span class="arrow">&gt;</span>
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-12">
            <div class="parchment-box auth-card">
                <span class="auth-kicker">ОБЛИК ИСКАТЕЛЯ</span>
                <h3 class="auth-title h5 mb-3">СМЕНИТЬ АВАТАРКУ</h3>

                <form method="POST" action="profile.php" enctype="multipart/form-data" class="auth-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_csrf']) ?>">
                    <input type="hidden" name="action" value="update_avatar">

                    <div class="mb-3">
                        <label for="profAvatar" class="form-label auth-label">
                            Файл изображения (JPG, PNG, WEBP, GIF — до 2 МБ)
                        </label>
                        <input type="file" id="profAvatar" name="avatar"
                               class="form-control rpg-file-input"
                               accept="image/jpeg,image/png,image/webp,image/gif">
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="submit" class="btn-gold-cta">
                            <span>ЗАГРУЗИТЬ АВАТАР</span>
                            <span class="arrow">&gt;</span>
                        </button>

                        <?php if ($avatarUrl !== ''): ?>
                            <button type="submit" name="reset_avatar" value="1" formnovalidate
                                    class="nav-pill py-2 px-3">
                                Вернуть фамильяра
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/includes/footer.php';