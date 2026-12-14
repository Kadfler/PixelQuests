<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/captcha.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$formTimestamp = time();
$secretKey = defined('APP_SECRET_KEY') ? (string)APP_SECRET_KEY : 'pixelquest_fallback_secret';
$timeSignature = hash_hmac('sha256', (string)$formTimestamp, $secretKey);

$footerStatusMsg = '';
$footerStatusType = '';
$captchaFailed = false;
if (!empty($_SESSION['feedback_flash']) && is_array($_SESSION['feedback_flash'])) {
    $footerStatusMsg = (string)($_SESSION['feedback_flash']['message'] ?? '');
    $footerStatusType = (string)($_SESSION['feedback_flash']['type'] ?? '');
    $captchaFailed = !empty($_SESSION['feedback_flash']['captcha_failed']);
    unset($_SESSION['feedback_flash']);
}

$loggedUserId = !empty($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 0;
$loggedLogin = $loggedUserId > 0 ? (string)($_SESSION['user']['login'] ?? '') : '';
$loggedEmail = $loggedUserId > 0 ? (string)($_SESSION['user']['email'] ?? '') : '';
$isLoggedInFeedback = ($loggedUserId > 0 && $loggedLogin !== '');

$feedbackCaptchaScope = 'feedback';
if ($captchaFailed) {
    generateLetterCaptcha($feedbackCaptchaScope, 5, false);
} else {
    getLetterCaptchaCode($feedbackCaptchaScope, 5, false);
}
$feedbackCaptchaImgUrl = 'captcha_image.php?scope=' . urlencode($feedbackCaptchaScope)
    . ($captchaFailed ? '&refresh=1' : '')
    . '&_=' . time() . random_int(100, 999);
?>
            <!-- РАЗДЕЛИТЕЛЬ ПЕРЕД ПОДВАЛОМ -->
            <div class="gold-divider mt-4 mb-3" role="separator">
                <span class="divider-cross">+</span>
                <span class="divider-line"></span>
                <span class="divider-diamond"></span>
                <span class="divider-line"></span>
                <span class="divider-cross">+</span>
            </div>

            <!-- ПОДВАЛ С ФОРМОЙ ОБРАТНОЙ СВЯЗИ -->
            <footer class="site-footer mt-2 pt-3" style="border-top: 1px solid rgba(212, 175, 55, 0.25);">
                <div class="row g-4 align-items-start">
                    <div class="col-lg-5 footer-info">
                        <h3>PIXELQUEST</h3>
                        <p>
                            Веб-платформа для однопользовательских текстовых ролевых игр с визуальным сопровождением, конструктором сценариев и ролевой моделью доступа.
                        </p>
                        <ul class="footer-links">
                            <li><a href="index.php#scenarios">Каталог кампаний</a></li>
                            <li><a href="login.php">Кабинет игрока</a></li>
                            <li><a href="panel.php">Мастерская Гейм-мастера</a></li>
                        </ul>
                        <p class="footer-copy mb-0">&copy; <?= date('Y') ?> PixelQuest • Курсовой проект (Text RPG)</p>
                    </div>

                    <div class="col-lg-7 footer-feedback">
                        <h4>Связаться с Хранителями</h4>
                        <form action="includes/feedback_handler.php" method="POST" class="feedback-form" id="feedbackForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <input type="hidden" name="form_ts" value="<?= (int)$formTimestamp ?>">
                            <input type="hidden" name="form_sig" value="<?= htmlspecialchars($timeSignature, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <?php if ($loggedUserId > 0): ?>
                                <input type="hidden" name="sender_user_id" value="<?= $loggedUserId ?>">
                            <?php endif; ?>

                            <div class="hp-field" aria-hidden="true">
                                <label for="website_url">Ваш сайт</label>
                                <input type="text" id="website_url" name="website_url" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="row g-2">
                                <div class="col-sm-6">
                                    <input type="text"
                                           class="form-control rpg-input <?= $isLoggedInFeedback ? 'is-locked-field' : '' ?>"
                                           name="sender_name"
                                           value="<?= htmlspecialchars($loggedLogin, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                           placeholder="Ваше имя"
                                           <?= $isLoggedInFeedback ? 'readonly aria-readonly="true" title="Подставлено из вашего аккаунта"' : '' ?>
                                           required maxlength="80">
                                </div>
                                <div class="col-sm-6">
                                    <input type="email"
                                           class="form-control rpg-input <?= $isLoggedInFeedback ? 'is-locked-field' : '' ?>"
                                           name="sender_email"
                                           value="<?= htmlspecialchars($loggedEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                           placeholder="Ваш E-mail"
                                           <?= ($isLoggedInFeedback && $loggedEmail !== '') ? 'readonly aria-readonly="true" title="Подставлено из вашего аккаунта"' : '' ?>
                                           required maxlength="120">
                                </div>
                            </div>
                            <input type="text" class="form-control rpg-input" name="subject" placeholder="Тема обращения" required maxlength="150">
                            <textarea class="form-control rpg-input" name="message" rows="3" placeholder="Текст сообщения..." required maxlength="2000"></textarea>

                            <div class="mb-3">
                                <label for="feedbackCaptcha" class="form-label auth-label">Введите буквы с картинки</label>
                                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                    <img src="<?= htmlspecialchars($feedbackCaptchaImgUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                                         alt="Капча с буквами"
                                         id="feedbackCaptchaImg"
                                         width="190"
                                         height="56"
                                         style="border-radius: 6px; display: block;">
                                    <button type="button"
                                            class="nav-pill py-2 px-3"
                                            id="feedbackRefreshCaptcha">
                                        Обновить
                                    </button>
                                </div>
                                <input type="text"
                                       id="feedbackCaptcha"
                                       name="captcha"
                                       value=""
                                       class="form-control rpg-input"
                                       placeholder="Введите буквы с картинки"
                                       autocomplete="off"
                                       maxlength="10"
                                       required>
                            </div>

                            <button type="submit" class="btn-gold-submit">Отправить свиток</button>
                            <div id="feedbackStatus"
                                 class="feedback-status <?= $footerStatusType !== '' ? 'is-' . htmlspecialchars($footerStatusType, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '' ?>"
                                 role="status"><?= htmlspecialchars($footerStatusMsg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                        </form>
                    </div>
                </div>
            </footer>

        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="js/main.js"></script>
    <script>
    (function () {
        function refreshFeedbackCaptcha(customUrl, clearInput) {
            const img = document.getElementById('feedbackCaptchaImg');
            const input = document.getElementById('feedbackCaptcha');
            if (img) {
                img.src = customUrl || ('captcha_image.php?scope=feedback&refresh=1&_=' + Date.now() + Math.floor(Math.random() * 1000));
            }
            if (input && clearInput) {
                input.value = '';
            }
        }

        window.pqRefreshFeedbackCaptcha = refreshFeedbackCaptcha;

        document.getElementById('feedbackRefreshCaptcha')?.addEventListener('click', function (e) {
            e.preventDefault();
            refreshFeedbackCaptcha('', true);
        });
    })();
    </script>
</body>
</html>
