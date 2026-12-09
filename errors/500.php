<?php
declare(strict_types=1);

http_response_code(500);
$pageTitle = '500 — Внутренняя ошибка сервера | PixelQuest';
require_once __DIR__ . '/../includes/header.php';
?>
<base href="../">

<section class="py-4">
    <div class="row justify-content-center">
        <div class="col-md-9 col-lg-7">
            <div class="parchment-box text-center py-4 px-3 px-sm-4">
                <span class="auth-kicker">ОШИБКА 500 • СБОЙ В АРХИВЕ</span>
                <h1 class="auth-title mb-2">ВНУТРЕННЯЯ ОШИБКА СЕРВЕРА</h1>
                <p class="parchment-text mb-4">
                    На сервере произошёл сбой при обработке запроса. Попробуйте обновить страницу или вернуться на главную.
                </p>

                <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                    <a href="index.php" class="btn-gold-cta">
                        <span>НА ГЛАВНУЮ</span>
                        <span class="arrow">&gt;</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/../includes/footer.php';