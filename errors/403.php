<?php
declare(strict_types=1);

http_response_code(403);
$pageTitle = '403 — Доступ запрещён | PixelQuest';
require_once __DIR__ . '/../includes/header.php';
?>
<base href="../">

<section class="py-4">
    <div class="row justify-content-center">
        <div class="col-md-9 col-lg-7">
            <div class="parchment-box text-center py-4 px-3 px-sm-4">
                <span class="auth-kicker">ОШИБКА 403 • ЗАПЕЧАТАННЫЕ ВРАТА</span>
                <h1 class="auth-title mb-2">ДОСТУП ЗАПРЕЩЁН</h1>
                <p class="parchment-text mb-4">
                    У вас недостаточно прав для просмотра этого раздела или доступ к ресурсу ограничен.
                </p>

                <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                    <a href="index.php" class="btn-gold-cta">
                        <span>НА ГЛАВНУЮ</span>
                        <span class="arrow">&gt;</span>
                    </a>
                    <a href="login.php" class="nav-pill py-2 px-4">
                        ВОЙТИ
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/../includes/footer.php';