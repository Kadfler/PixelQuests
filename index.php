<?php
declare(strict_types=1);

$pageTitle = 'PixelQuest — Платформа текстовых RPG';
require_once __DIR__ . '/includes/header.php';

$justLoggedIn = !empty($_SESSION['just_logged_in']);
unset($_SESSION['just_logged_in']);

$fallbackScenarios = [
    [
        'id'         => 1,
        'title'      => 'Пепел Старого Гримуара',
        'genre'      => 'Мистика / Арканум',
        'difficulty' => 'Средняя',
        'desc'       => 'Тайны заброшенной обсерватории, где звезды шепчут имена забытых богов.',
    ],
    [
        'id'         => 2,
        'title'      => 'Тень над Сливянкой',
        'genre'      => 'Темное фэнтези',
        'difficulty' => 'Высокая',
        'desc'       => 'Расследование исчезновения алхимика в туманном квартале старого города.',
    ],
    [
        'id'         => 3,
        'title'      => 'Перед Ритуалом',
        'genre'      => 'Драма / Интрига',
        'difficulty' => 'Низкая',
        'desc'       => 'Ночной разговор у алтаря, где каждое слово меняет судьбу джинна и его стража.',
    ],
    [
        'id'         => 4,
        'title'      => 'Хроники Бессонного Кота',
        'genre'      => 'Приключение',
        'difficulty' => 'Средняя',
        'desc'       => 'Путешествие по крышам сумеречного мегаполиса в поисках украденного амулета.',
    ],
];

$allScenarios = [];
try {
    $pdo = getPDO();
    $stmt = $pdo->query(
        'SELECT id, title, genre, difficulty, description
         FROM scenarios
         ORDER BY id DESC'
    );
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        $allScenarios[] = [
            'id'         => (int)$row['id'],
            'title'      => (string)$row['title'],
            'genre'      => (string)($row['genre'] ?: 'Хроника'),
            'difficulty' => (string)($row['difficulty'] ?: 'Средняя'),
            'desc'       => (string)($row['description'] ?? ''),
        ];
    }
} catch (Throwable $e) {
    error_log('Index scenarios load error: ' . $e->getMessage());
}

if (empty($allScenarios)) {
    $allScenarios = $fallbackScenarios;
}

$initialBatchCount = 4;
$expandStepCount = 8;

$featuredScenarios = array_slice($allScenarios, 0, $initialBatchCount);
$extraScenarios = array_slice($allScenarios, $initialBatchCount);
$extraChunks = !empty($extraScenarios) ? array_chunk($extraScenarios, $expandStepCount) : [];
?>

<style>
.more-scenarios-dropdown {
    margin-top: 22px;
    padding: 20px;
    border-radius: 16px;
    background: rgba(24, 18, 30, 0.72);
    border: 1px solid rgba(216, 190, 122, 0.35);
}
.more-scenarios-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    padding-bottom: 10px;
    border-bottom: 1px solid rgba(216, 190, 122, 0.2);
}
.btn-more-stories {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 24px;
    border-radius: 999px;
    background: rgba(24, 18, 30, 0.85);
    border: 1px solid rgba(216, 190, 122, 0.65);
    color: #f3dc9f;
    font-weight: 700;
    letter-spacing: 0.04em;
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
}
.btn-more-stories:hover {
    background: rgba(216, 190, 122, 0.16);
    border-color: #f3dc9f;
    transform: translateY(-1px);
}
</style>

            <?php if ($currentUser): ?>
                <div class="session-banner mb-3 px-3 py-2 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                    <div class="session-banner__text">
                        <span class="session-banner__status">
                            <?= $justLoggedIn ? 'Вход выполнен.' : 'Вы вошли в аккаунт.' ?>
                        </span>
                        <span class="session-banner__nick">Ник: <strong><?= e((string)$userLogin) ?></strong></span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="profile.php" class="btn-gold-profile">Профиль</a>
                        <a href="logout.php" class="nav-pill py-1 px-3">Выйти</a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 2. HERO-БЛОК -->
            <section class="hero-section py-2">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-4">
                        <span class="hero-subtitle">ИНТЕРАКТИВНЫЕ ХРОНИКИ</span>
                        <h1 class="hero-title mb-4">ГОТОВ НАЧАТЬ?</h1>
                        <a href="#scenarios" class="btn-gold-cta">
                            <span>ПОЕХАЛИ!</span>
                        </a>
                    </div>

                    <div class="col-lg-8">
                        <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-stretch gap-3">
                            <div class="parchment-box">
                                <p class="parchment-lead mb-2">
                                    <strong>PixelQuest — история, ждущая твоего выбора.</strong>
                                </p>
                                <p class="parchment-text mb-0">
                                    Погрузись в камерные текстовые миры, где каждая реплика меняет отношение персонажей, открывает тайные тропы и переписывает финал. Создавай собственные квесты или испытай готовые хроники.
                                </p>
                            </div>

                            <div class="arch-portrait">
                                <div class="arch-portrait-inner">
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
                                </div>
                                <span class="portrait-caption">ФАМИЛЬЯР</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- РАЗДЕЛИТЕЛЬ -->
            <div class="gold-divider" role="separator">
                <span class="divider-cross">+</span>
                <span class="divider-line"></span>
                <span class="divider-diamond"></span>
                <span class="divider-line"></span>
                <span class="divider-cross">+</span>
            </div>

            <!-- 3. СРЕДНИЙ БЛОК С ДИАЛОГОМ И СИЛУЭТОМ КОТА -->
            <section class="lore-showcase-section py-2">
                <div class="showcase-tabs d-flex justify-content-center gap-2 gap-sm-3 mb-4 flex-wrap">
                    <button type="button" class="tab-pill active" data-tab="story">Ветвление сюжета</button>
                    <button type="button" class="tab-pill" data-tab="inventory">Инвентарь и статы</button>
                    <button type="button" class="tab-pill" data-tab="editor">Конструктор GM</button>
                </div>

                <div class="row g-4 align-items-center">
                    <div class="col-auto mx-auto mx-md-0">
                        <div class="arch-portrait arch-portrait--left">
                            <div class="arch-portrait-inner">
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
                            </div>
                            <span class="portrait-caption">ФАМИЛЬЯР</span>
                        </div>
                    </div>

                    <div class="col">
                        <div class="parchment-box parchment-box--wide" id="lorePreviewBox">
                            <p class="parchment-lead mb-2" id="loreLead">
                                <strong>Хроники PixelQuest — особые миры, они спят в строках, пока ты не сделаешь шаг.</strong>
                            </p>
                            <p class="parchment-text mb-0" id="loreText">
                                Каждый сценарий строится из локаций, условий, предметов и реплик NPC. Игрок исследует мир и сохраняет прогресс, а Гейм-мастер собирает новые истории в визуальном редакторе без единой строчки кода.
                            </p>
                        </div>
                    </div>

                    <div class="col-md-auto d-none d-md-flex decorative-stars" aria-hidden="true">
                        <svg class="star-big" viewBox="0 0 64 64" fill="none">
                            <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z" fill="url(#goldStarGrad)"/>
                        </svg>
                        <svg class="star-small" viewBox="0 0 64 64" fill="none">
                            <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z" fill="url(#goldStarGrad)"/>
                        </svg>
                    </div>
                </div>
            </section>

            <!-- РАЗДЕЛИТЕЛЬ -->
            <div class="gold-divider" role="separator">
                <span class="divider-cross">+</span>
                <span class="divider-line"></span>
                <span class="divider-diamond"></span>
                <span class="divider-line"></span>
                <span class="divider-cross">+</span>
            </div>

            <!-- 4. БЛОК ВЫБОРА СЦЕНАРИЕВ (ПОСЛЕДНИЕ 4 ИЗ БД + ВЫПАДАЮЩИЕ ПАЧКИ ПО 8) -->
            <section id="scenarios" class="scenarios-section py-2">
                <div class="section-heading text-center mb-4">
                    <span class="section-kicker">АРХИВ КАМПАНИЙ</span>
                    <h2>ВЫБЕРИТЕ СВОЮ ИСТОРИЮ</h2>
                </div>

                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
                    <?php foreach ($featuredScenarios as $scenario): ?>
                        <div class="col">
                            <article class="arch-card h-100">
                                <div class="arch-card-content">
                                    <span class="arch-badge"><?= e($scenario['genre']) ?></span>
                                    <h3 class="arch-card-title"><?= e($scenario['title']) ?></h3>
                                    <p class="arch-card-desc"><?= e($scenario['desc']) ?></p>
                                    <span class="arch-difficulty">Сложность: <?= e($scenario['difficulty']) ?></span>
                                </div>

                                <a href="play.php?scenario_id=<?= (int)$scenario['id'] ?>" class="arch-card-action">
                                    <span>Начать путь</span>
                                    <svg class="arch-star-svg" viewBox="0 0 64 64" fill="none">
                                        <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z"
                                              fill="url(#goldStarGrad)"/>
                                    </svg>
                                </a>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($extraChunks)): ?>
                    <div class="text-center mt-4">
                        <button type="button"
                                class="btn-more-stories"
                                id="loadMoreStoriesBtn"
                                data-remaining="<?= count($extraScenarios) ?>">
                            <span id="loadMoreStoriesLabel">Ещё (<?= min($expandStepCount, count($extraScenarios)) ?> из <?= count($extraScenarios) ?>)</span>
                            <span id="loadMoreStoriesArrow">▾</span>
                        </button>
                    </div>

                    <div class="more-scenarios-dropdown" id="moreScenariosDropdown" hidden>
                        <div class="more-scenarios-header">
                            <div>
                                <strong style="color: #f3dc9f;">Дополнительные хроники</strong>
                                <span class="small opacity-75 ms-2" id="moreStoriesCounter">
                                    Показано 0 из <?= count($extraScenarios) ?>
                                </span>
                            </div>
                            <button type="button" class="nav-pill py-1 px-3" id="collapseMoreStoriesBtn">
                                Свернуть список ▴
                            </button>
                        </div>

                        <div id="moreStoriesBatches" class="d-grid gap-4">
                            <?php foreach ($extraChunks as $chunkIndex => $chunk): ?>
                                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4 story-batch"
                                     data-batch-index="<?= $chunkIndex ?>"
                                     data-batch-size="<?= count($chunk) ?>"
                                     hidden>
                                    <?php foreach ($chunk as $scenario): ?>
                                        <div class="col">
                                            <article class="arch-card h-100">
                                                <div class="arch-card-content">
                                                    <span class="arch-badge"><?= e($scenario['genre']) ?></span>
                                                    <h3 class="arch-card-title"><?= e($scenario['title']) ?></h3>
                                                    <p class="arch-card-desc"><?= e($scenario['desc']) ?></p>
                                                    <span class="arch-difficulty">Сложность: <?= e($scenario['difficulty']) ?></span>
                                                </div>

                                                <a href="play.php?scenario_id=<?= (int)$scenario['id'] ?>" class="arch-card-action">
                                                    <span>Начать путь</span>
                                                    <svg class="arch-star-svg" viewBox="0 0 64 64" fill="none">
                                                        <path d="M32 4L39.8 22.8L60 24.6L44.6 38L49.3 58L32 47.4L14.7 58L19.4 38L4 24.6L24.2 22.8L32 4Z"
                                                              fill="url(#goldStarGrad)"/>
                                                    </svg>
                                                </a>
                                            </article>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('loadMoreStoriesBtn');
    const labelEl = document.getElementById('loadMoreStoriesLabel');
    const dropdown = document.getElementById('moreScenariosDropdown');
    const collapseBtn = document.getElementById('collapseMoreStoriesBtn');
    const counterEl = document.getElementById('moreStoriesCounter');

    if (!btn || !dropdown) return;

    const batches = Array.from(dropdown.querySelectorAll('.story-batch'));
    const totalExtra = batches.reduce((acc, el) => acc + Number(el.getAttribute('data-batch-size') || 0), 0);
    let revealedBatches = 0;

    function getRevealedCount() {
        return batches
            .slice(0, revealedBatches)
            .reduce((acc, el) => acc + Number(el.getAttribute('data-batch-size') || 0), 0);
    }

    function syncUi() {
        const shown = getRevealedCount();
        const remaining = Math.max(0, totalExtra - shown);

        if (counterEl) {
            counterEl.textContent = 'Показано ' + shown + ' из ' + totalExtra;
        }

        if (remaining > 0) {
            const nextBatchSize = Number(batches[revealedBatches]?.getAttribute('data-batch-size') || Math.min(8, remaining));
            btn.hidden = false;
            if (labelEl) {
                labelEl.textContent = shown === 0
                    ? ('Ещё (' + nextBatchSize + ' из ' + totalExtra + ')')
                    : ('Показать ещё ' + nextBatchSize + ' (осталось ' + remaining + ')');
            }
        } else {
            btn.hidden = true;
        }
    }

    btn.addEventListener('click', function () {
        if (revealedBatches >= batches.length) return;
        dropdown.hidden = false;
        const batch = batches[revealedBatches];
        batch.hidden = false;
        revealedBatches += 1;
        syncUi();
    });

    if (collapseBtn) {
        collapseBtn.addEventListener('click', function () {
            dropdown.hidden = true;
            revealedBatches = 0;
            batches.forEach((b) => { b.hidden = true; });
            syncUi();
        });
    }

    syncUi();
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';