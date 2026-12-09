<?php
declare(strict_types=1);

http_response_code(404);
$pageTitle = '404 — Страница не найдена | PixelQuest';
require_once __DIR__ . '/../includes/header.php';
?>
<base href="../">

<section class="py-4">
    <div class="row justify-content-center">
        <div class="col-md-9 col-lg-7">
            <div class="parchment-box text-center py-4 px-3 px-sm-4">
                <span class="auth-kicker">ОШИБКА 404 • ЗАБЛУДИВШИЙСЯ СВИТОК</span>
                <h1 class="auth-title mb-2">СТРАНИЦА НЕ НАЙДЕНА</h1>
                <p class="parchment-text mb-4">
                    Похоже, такой страницы не существует или ссылка устарела. Вернитесь в каталог хроник или на главную.
                </p>

                <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                    <a href="index.php" class="btn-gold-cta">
                        <span>НА ГЛАВНУЮ</span>
                        <span class="arrow">&gt;</span>
                    </a>
                    <a href="index.php#scenarios" class="nav-pill py-2 px-4">
                        КАМПАНИИ
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
require_once __DIR__ . '/../includes/footer.php';