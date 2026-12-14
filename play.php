<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/config.php';

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('pqSafeUrl')) {
    function pqSafeUrl(?string $url): string
    {
        $clean = trim((string)$url);
        if ($clean === '' || str_contains($clean, '..')) {
            return '';
        }
        $lower = strtolower($clean);
        if (
            str_starts_with($lower, 'javascript:') ||
            str_starts_with($lower, 'data:') ||
            str_starts_with($lower, 'vbscript:')
        ) {
            return '';
        }
        return $clean;
    }
}

$isAjaxRequest = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'fetch'
) || (
    isset($_SERVER['HTTP_ACCEPT'])
    && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json')
);

if (empty($_SESSION['user']['id'])) {
    if ($isAjaxRequest) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Требуется авторизация.']);
        exit;
    }
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['play_csrf'])) {
    $_SESSION['play_csrf'] = bin2hex(random_bytes(32));
}

$userId = (int)$_SESSION['user']['id'];
$playerLogin = (string)($_SESSION['user']['login'] ?? 'Искатель');
$playerAvatar = trim((string)($_SESSION['user']['avatar_url'] ?? ''));
$scenarioId = max(1, (int)($_GET['scenario_id'] ?? $_POST['scenario_id'] ?? 1));

$errors = [];
$dbConnected = false;

function pqGetColumns(PDO $pdo, string $table): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return [];
    }
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
        $cols = [];
        foreach ($stmt->fetchAll() as $row) {
            if (!empty($row['Field'])) {
                $cols[] = strtolower((string)$row['Field']);
            }
        }
        return $cols;
    } catch (Throwable) {
        return [];
    }
}

function pqPickCol(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        if (in_array(strtolower($cand), $cols, true)) {
            return $cand;
        }
    }
    return null;
}

function pqResolveImagePath(?string $path): string
{
    $safe = pqSafeUrl($path);
    if ($safe === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $safe)) {
        return $safe;
    }
    $clean = ltrim(str_replace('\\', '/', $safe), '/');
    return is_file(__DIR__ . '/' . $clean) ? $clean : '';
}

function pqRespondJson(int $statusCode, array $payload): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function pqBuildGameOverChoices(): array
{
    return [[
        'id'         => 'game_over_restart',
        'label'      => 'Начать сначала (восстановить HP и прогресс)',
        'next'       => 'start',
        'hp_delta'   => 0,
        'gold_delta' => 0,
        'exp_delta'  => 0,
    ]];
}

function pqBuildScenarioPresets(string $playerLogin, string $playerAvatar): array
{
    $upperPlayer = mb_strtoupper($playerLogin);
    $mirageImg = pqResolveImagePath('uploads/npcs/mirage.png');

    return [
        1 => [
            'title'            => 'Пепел Старого Гримуара',
            'default_location' => 'Заброшенная Обсерватория',
            'nodes'            => [
                'start' => [
                    'speaker_left'        => 'АРХИВАРИУС',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ПЕПЕЛ СТАРОГО ГРИМУАРА',
                    'location'            => 'Заброшенная Обсерватория',
                    'unlock_quest_key'    => 'grimoire_ash',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'АРХИВАРИУС',
                            'avatar'  => $mirageImg,
                            'text'    => 'Купол треснул ещё до рассвета, но страницы гримуара всё ещё помнят имена звёзд.',
                            'subtext' => 'На каменном пюпитре тлеет серебристый пепел.',
                        ],
                        [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'avatar'  => $playerAvatar,
                            'text'    => 'Кто пытался прочесть этот том последним?',
                            'subtext' => 'Ты смахиваешь пыль с медного астролябия.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'read_astrolabe',
                            'label'      => 'Настроить медный астролябий на созвездие Ворона',
                            'next'       => 'astrolabe_path',
                            'hp_delta'   => 0,
                            'gold_delta' => 10,
                            'exp_delta'  => 20,
                        ],
                        [
                            'id'         => 'touch_ash',
                            'label'      => 'Собрать щепоть тёплого пепла со страниц',
                            'next'       => 'ash_spark',
                            'hp_delta'   => -20,
                            'gold_delta' => 25,
                            'exp_delta'  => 25,
                        ],
                    ],
                ],
                'astrolabe_path' => [
                    'speaker_left'        => 'АРХИВАРИУС',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ЗВЁЗДНЫЙ ШИФР',
                    'location'            => 'Заброшенная Обсерватория',
                    'unlock_quest_key'    => 'star_chart',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'АРХИВАРИУС',
                            'avatar'  => $mirageImg,
                            'text'    => 'Линзы выстроились в линию — свет указал на тайный шкаф за книжной стеной.',
                            'subtext' => 'Вы нашли карту звёздного зала (+10 Золото, +20 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'open_secret_vault',
                            'label'      => 'Открыть тайный шкаф в стене',
                            'next'       => 'vault_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 20,
                            'exp_delta'  => 30,
                        ],
                    ],
                ],
                'ash_spark' => [
                    'speaker_left'        => 'АРХИВАРИУС',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ИСКРА ЗАБЫТЫХ БОГОВ',
                    'location'            => 'Заброшенная Обсерватория',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'АРХИВАРИУС',
                            'avatar'  => $mirageImg,
                            'text'    => 'Пепел вспыхнул синим пламенем, обжигая пальцы, но открыл скрытую строчку.',
                            'subtext' => 'Мана обожгла руки (-20 HP, +25 Золото, +25 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'step_to_vault',
                            'label'      => 'Пройти к тайному шкафу',
                            'next'       => 'vault_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 10,
                            'exp_delta'  => 20,
                        ],
                    ],
                ],
                'vault_end' => [
                    'speaker_left'        => 'АРХИВАРИУС',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'АРХИВ ОТКРЫТ',
                    'location'            => 'Тайный Зал Обсерватории',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'АРХИВАРИУС',
                            'avatar'  => $mirageImg,
                            'text'    => 'Теперь вы знаете, кто оставил пепел на страницах гримуара.',
                            'subtext' => 'Глава «Пепел Старого Гримуара» пройдена.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'replay_1',
                            'label'      => 'Пройти историю сначала',
                            'next'       => 'start',
                            'hp_delta'   => 0,
                            'gold_delta' => 0,
                            'exp_delta'  => 0,
                        ],
                    ],
                ],
            ],
            'quests' => [
                'grimoire_ash' => [
                    'key'         => 'grimoire_ash',
                    'title'       => 'Следы в обсерватории',
                    'description' => 'Исследовать гримуар и приборы в заброшенной обсерватории.',
                    'status'      => 'Активен',
                ],
                'star_chart' => [
                    'key'         => 'star_chart',
                    'title'       => 'Линия Ворона',
                    'description' => 'Настроить астролябий и найти тайный ход.',
                    'status'      => 'Активен',
                ],
            ],
        ],
        2 => [
            'title'            => 'Тень над Сливянкой',
            'default_location' => 'Туманный Квартал Сливянки',
            'nodes'            => [
                'start' => [
                    'speaker_left'        => 'СТРАЖ КВАРТАЛА',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ТЕНЬ НАД СЛИВЯНКОЙ',
                    'location'            => 'Туманный Квартал Сливянки',
                    'unlock_quest_key'    => 'alchemist_case',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'СТРАЖ КВАРТАЛА',
                            'avatar'  => $mirageImg,
                            'text'    => 'Алхимик пропал ровно в полночь, оставив на мостовой колбу с фиолетовым дымом.',
                            'subtext' => 'Туман у канала стелется низко над водой.',
                        ],
                        [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'avatar'  => $playerAvatar,
                            'text'    => 'Дверь мастерской заперта изнутри или снаружи?',
                            'subtext' => 'Ты прислушиваешься к скрипу фонарей.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'inspect_workshop',
                            'label'      => 'Осмотреть замочную скважину и следы у порога',
                            'next'       => 'clues_found',
                            'hp_delta'   => 0,
                            'gold_delta' => 15,
                            'exp_delta'  => 25,
                        ],
                        [
                            'id'         => 'drink_mist_vial',
                            'label'      => 'Рискнуть и вдохнуть пары из колбы',
                            'next'       => 'mist_risk',
                            'hp_delta'   => -30,
                            'gold_delta' => 20,
                            'exp_delta'  => 30,
                        ],
                    ],
                ],
                'clues_found' => [
                    'speaker_left'        => 'СТРАЖ КВАРТАЛА',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'СЛЕД У ПРИЧАЛА',
                    'location'            => 'Старый Причал Сливянки',
                    'unlock_quest_key'    => 'pier_trail',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'СТРАЖ КВАРТАЛА',
                            'avatar'  => $mirageImg,
                            'text'    => 'На камнях остались капли янтарного масла — след ведёт к ночному причалу.',
                            'subtext' => 'Найдена улика (+15 Золото, +25 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'follow_pier',
                            'label'      => 'Отправиться к ночному причалу',
                            'next'       => 'pier_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 15,
                            'exp_delta'  => 25,
                        ],
                    ],
                ],
                'mist_risk' => [
                    'speaker_left'        => 'СТРАЖ КВАРТАЛА',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ДЫМ АЛХИМИКА',
                    'location'            => 'Туманный Квартал Сливянки',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'СТРАЖ КВАРТАЛА',
                            'avatar'  => $mirageImg,
                            'text'    => 'В глазах потемнело от едкого дыма, но ты успел заметить ключ в щели.',
                            'subtext' => 'Отравление дымом (-30 HP, +20 Золото, +30 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'go_pier_after_mist',
                            'label'      => 'Добраться до причала',
                            'next'       => 'pier_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 10,
                            'exp_delta'  => 20,
                        ],
                    ],
                ],
                'pier_end' => [
                    'speaker_left'        => 'СТРАЖ КВАРТАЛА',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ЗАТЯНУТЫЙ ТУМАН',
                    'location'            => 'Старый Причал Сливянки',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'СТРАЖ КВАРТАЛА',
                            'avatar'  => $mirageImg,
                            'text'    => 'У причала покачивается пустая лодка — дело алхимика только начинает проясняться.',
                            'subtext' => 'Глава «Тень над Сливянкой» пройдена.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'replay_2',
                            'label'      => 'Пройти историю сначала',
                            'next'       => 'start',
                            'hp_delta'   => 0,
                            'gold_delta' => 0,
                            'exp_delta'  => 0,
                        ],
                    ],
                ],
            ],
            'quests' => [
                'alchemist_case' => [
                    'key'         => 'alchemist_case',
                    'title'       => 'Пропавший алхимик',
                    'description' => 'Найти первые зацепки у мастерской в Сливянке.',
                    'status'      => 'Активен',
                ],
                'pier_trail' => [
                    'key'         => 'pier_trail',
                    'title'       => 'Ночной причал',
                    'description' => 'Проследить путь по следам янтарного масла.',
                    'status'      => 'Активен',
                ],
            ],
        ],
        3 => [
            'title'            => 'Перед Ритуалом',
            'default_location' => 'Алтарь Сумерек',
            'nodes'            => [
                'start' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ПЕРЕД РИТУАЛОМ',
                    'location'            => 'Алтарь Сумерек',
                    'unlock_quest_key'    => 'ritual_vessel',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Она джинн.',
                            'subtext' => 'Древний дух, заточённый в янтарном сосуде.',
                        ],
                        [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'avatar'  => $playerAvatar,
                            'text'    => 'Это взрослое слово для «преступницы»?',
                            'subtext' => 'Ты оглядываешь мерцающий сосуд на алтаре.',
                        ],
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'О, боже, нет. Джинны — особые люди, они спят в бутылках, как ты спишь в кровати.',
                            'subtext' => 'Только не разбей стекло до заката.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'ask_price',
                            'label'      => 'Спросить, какую цену просит джинн за помощь',
                            'next'       => 'bargain',
                            'hp_delta'   => 0,
                            'gold_delta' => -10,
                            'exp_delta'  => 15,
                        ],
                        [
                            'id'         => 'touch_seal',
                            'label'      => 'Коснуться золотой печати на сосуде',
                            'next'       => 'spark',
                            'hp_delta'   => -25,
                            'gold_delta' => 25,
                            'exp_delta'  => 25,
                        ],
                        [
                            'id'         => 'inspect_altar',
                            'label'      => 'Осмотреть руны вокруг алтаря',
                            'next'       => 'runes',
                            'hp_delta'   => 0,
                            'gold_delta' => 5,
                            'exp_delta'  => 20,
                        ],
                    ],
                ],
                'bargain' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'СДЕЛКА В ТЕНЯХ',
                    'location'            => 'Алтарь Сумерек',
                    'unlock_quest_key'    => 'shadow_passage',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Мне нужна лишь горсть монет и твоё любопытство. Взамен я покажу тайный ход.',
                            'subtext' => 'Пламя свечей дрогнуло золотым отблеском (-10 Золото, +15 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'accept_passage',
                            'label'      => 'Принять сделку и войти в Тайный Проход',
                            'next'       => 'passage',
                            'hp_delta'   => 0,
                            'gold_delta' => -15,
                            'exp_delta'  => 30,
                        ],
                        [
                            'id'         => 'demand_truth',
                            'label'      => 'Потребовать назвать её настоящее имя',
                            'next'       => 'true_name',
                            'hp_delta'   => -20,
                            'gold_delta' => 0,
                            'exp_delta'  => 35,
                        ],
                    ],
                ],
                'spark' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ИСКРА РИТУАЛА',
                    'location'            => 'Алтарь Сумерек',
                    'unlock_quest_key'    => 'amber_spark',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Осторожнее! Мана кусается, но щедро одаривает смелых.',
                            'subtext' => 'Из трещины высыпалось немного золота (-25 HP, +25 Золото, +25 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'pull_shard',
                            'label'      => 'Вытащить янтарный осколок из печати',
                            'next'       => 'passage',
                            'hp_delta'   => -15,
                            'gold_delta' => 20,
                            'exp_delta'  => 25,
                        ],
                        [
                            'id'         => 'step_back_spark',
                            'label'      => 'Отступить и перевести дух',
                            'next'       => 'bargain',
                            'hp_delta'   => 0,
                            'gold_delta' => 0,
                            'exp_delta'  => 10,
                        ],
                    ],
                ],
                'runes' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ШЁПОТ РУН',
                    'location'            => 'Алтарь Сумерек',
                    'unlock_quest_key'    => 'rune_cipher',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Внимательный взгляд. Эти знаки вырезали те, кто прятал сосуд три века назад.',
                            'subtext' => 'Вы расшифровали часть узора (+5 Золото, +20 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'align_runes',
                            'label'      => 'Повернуть каменный диск по рунам',
                            'next'       => 'passage',
                            'hp_delta'   => 0,
                            'gold_delta' => 15,
                            'exp_delta'  => 30,
                        ],
                        [
                            'id'         => 'ask_price_from_runes',
                            'label'      => 'Спросить о цене прохода у джинна',
                            'next'       => 'bargain',
                            'hp_delta'   => 0,
                            'gold_delta' => -10,
                            'exp_delta'  => 15,
                        ],
                    ],
                ],
                'true_name' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ЭХО ИМЕНИ',
                    'location'            => 'Алтарь Сумерек',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Дерзость стоит дорого. Воздух вокруг сосуда сгустился до звона.',
                            'subtext' => 'Волна древней маны ударила по силам (-20 HP, +35 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'enter_after_name',
                            'label'      => 'Шагнуть за открывшийся проход',
                            'next'       => 'passage',
                            'hp_delta'   => 0,
                            'gold_delta' => 10,
                            'exp_delta'  => 20,
                        ],
                    ],
                ],
                'passage' => [
                    'speaker_left'        => 'МИРАЖ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ТАЙНЫЙ ПРОХОД',
                    'location'            => 'Тайный Проход',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'МИРАЖ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Каменная плита сдвинулась. Впереди — ступени к верхним залам, но путь только начался.',
                            'subtext' => 'Глава «Перед Ритуалом» пройдена.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'replay_scene',
                            'label'      => 'Пройти сцену сначала',
                            'next'       => 'start',
                            'hp_delta'   => 0,
                            'gold_delta' => 0,
                            'exp_delta'  => 0,
                        ],
                    ],
                ],
            ],
            'quests' => [
                'ritual_vessel' => [
                    'key'         => 'ritual_vessel',
                    'title'       => 'Тайна янтарного сосуда',
                    'description' => 'Узнать, кто скрывается в сосуде у Алтаря Сумерек.',
                    'status'      => 'Активен',
                ],
                'shadow_passage' => [
                    'key'         => 'shadow_passage',
                    'title'       => 'Сделка в сумерках',
                    'description' => 'Договориться с Миражем об открытии потайного хода.',
                    'status'      => 'Активен',
                ],
                'amber_spark' => [
                    'key'         => 'amber_spark',
                    'title'       => 'Искра древней маны',
                    'description' => 'Пережить резонанс янтарной печати и забрать награду.',
                    'status'      => 'Активен',
                ],
                'rune_cipher' => [
                    'key'         => 'rune_cipher',
                    'title'       => 'Ключ трёх веков',
                    'description' => 'Изучить руны вокруг алтаря и сдвинуть каменный диск.',
                    'status'      => 'Активен',
                ],
            ],
        ],
        4 => [
            'title'            => 'Хроники Бессонного Кота',
            'default_location' => 'Крыши Сумеречного Мегаполиса',
            'nodes'            => [
                'start' => [
                    'speaker_left'        => 'НОЧНОЙ КОТ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ХРОНИКИ БЕССОННОГО КОТА',
                    'location'            => 'Крыши Сумеречного Мегаполиса',
                    'unlock_quest_key'    => 'cat_amulet',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'НОЧНОЙ КОТ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Амулет унесли на шпиль часовой башни. По водостокам туда быстрее всего.',
                            'subtext' => 'Хвост невозмутимо покачивается над пропастью.',
                        ],
                        [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'avatar'  => $playerAvatar,
                            'text'    => 'А если пойти по карнизу с фонарями?',
                            'subtext' => 'Внизу мерцают огни вечернего города.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'leap_rooftops',
                            'label'      => 'Перепрыгнуть на соседний карниз вслед за котом',
                            'next'       => 'spire_climb',
                            'hp_delta'   => 0,
                            'gold_delta' => 15,
                            'exp_delta'  => 20,
                        ],
                        [
                            'id'         => 'slip_roof',
                            'label'      => 'Пробежать по мокрому скату крыши',
                            'next'       => 'roof_slip',
                            'hp_delta'   => -15,
                            'gold_delta' => 10,
                            'exp_delta'  => 15,
                        ],
                    ],
                ],
                'spire_climb' => [
                    'speaker_left'        => 'НОЧНОЙ КОТ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'ШПИЛЬ ЧАСОВОЙ БАШНИ',
                    'location'            => 'Шпиль Часовой Башни',
                    'unlock_quest_key'    => 'clock_tower',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'НОЧНОЙ КОТ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Неплохо для двуногого. Смотри, амулет блестит у самого маятника.',
                            'subtext' => 'Успешный прыжок над крышами (+15 Золото, +20 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'claim_amulet',
                            'label'      => 'Забрать амулет и спуститься на чердак',
                            'next'       => 'cat_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 25,
                            'exp_delta'  => 30,
                        ],
                    ],
                ],
                'roof_slip' => [
                    'speaker_left'        => 'НОЧНОЙ КОТ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'МОКРАЯ ЧЕРЕПИЦА',
                    'location'            => 'Крыши Сумеречного Мегаполиса',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'НОЧНОЙ КОТ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Когти цепляются лучше, чем сапоги! Но ты всё равно удержался.',
                            'subtext' => 'Небольшой ушиб при падении (-15 HP, +10 Золото, +15 EXP).',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'climb_after_slip',
                            'label'      => 'Добраться до шпиля башни',
                            'next'       => 'cat_end',
                            'hp_delta'   => 0,
                            'gold_delta' => 15,
                            'exp_delta'  => 20,
                        ],
                    ],
                ],
                'cat_end' => [
                    'speaker_left'        => 'НОЧНОЙ КОТ',
                    'speaker_left_avatar' => $mirageImg,
                    'speaker_right'       => $upperPlayer,
                    'subtitle_top'        => 'АМУЛЕТ НАЙДЕН',
                    'location'            => 'Чердак Часовой Башни',
                    'messages'            => [
                        [
                            'side'    => 'left',
                            'speaker' => 'НОЧНОЙ КОТ',
                            'avatar'  => $mirageImg,
                            'text'    => 'Амулет снова в надёжных лапах. До рассвета у нас ещё полно крыш.',
                            'subtext' => 'Глава «Хроники Бессонного Кота» пройдена.',
                        ],
                    ],
                    'choices' => [
                        [
                            'id'         => 'replay_4',
                            'label'      => 'Пройти историю сначала',
                            'next'       => 'start',
                            'hp_delta'   => 0,
                            'gold_delta' => 0,
                            'exp_delta'  => 0,
                        ],
                    ],
                ],
            ],
            'quests' => [
                'cat_amulet' => [
                    'key'         => 'cat_amulet',
                    'title'       => 'Погоня по крышам',
                    'description' => 'Нагнать кота и выследить похищенный амулет.',
                    'status'      => 'Активен',
                ],
                'clock_tower' => [
                    'key'         => 'clock_tower',
                    'title'       => 'Тайна часовой башни',
                    'description' => 'Добраться до шпиля и вернуть реликвию.',
                    'status'      => 'Активен',
                ],
            ],
        ],
    ];
}

function pqLoadDbNodesForScenario(PDO $pdo, int $scenarioId, string $scenarioTitle, string $playerLogin, string $playerAvatar): array
{
    $dCols = pqGetColumns($pdo, 'dialogues');
    if (empty($dCols)) {
        return [];
    }

    $orderParts = [];
    if (in_array('is_start', $dCols, true)) {
        $orderParts[] = 'is_start DESC';
    }
    if (in_array('sort_order', $dCols, true)) {
        $orderParts[] = 'sort_order ASC';
    }
    $orderParts[] = 'id ASC';

    $stmt = $pdo->prepare('SELECT * FROM `dialogues` WHERE scenario_id = :sid ORDER BY ' . implode(', ', $orderParts));
    $stmt->execute([':sid' => $scenarioId]);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        return [];
    }

    $choicesByDialogueId = [];
    $choicesByNodeKey = [];
    foreach (['dialogue_choices', 'choices'] as $chTable) {
        $cCols = pqGetColumns($pdo, $chTable);
        if (empty($cCols)) {
            continue;
        }
        $cDlgCol   = pqPickCol($cCols, ['dialogue_id', 'node_id']);
        $cFromCol  = pqPickCol($cCols, ['node_key', 'from_node_key']);
        $cScenCol  = pqPickCol($cCols, ['scenario_id']);
        $cLabelCol = pqPickCol($cCols, ['label', 'choice_text', 'text', 'title']);
        $cNextCol  = pqPickCol($cCols, ['next_node_key', 'next_key', 'next']);
        $cHpCol    = pqPickCol($cCols, ['hp_delta', 'hp_change', 'hp']);
        $cGoldCol  = pqPickCol($cCols, ['gold_delta', 'gold_change', 'gold']);
        $cExpCol   = pqPickCol($cCols, ['exp_delta', 'exp_change', 'exp']);
        $cSortCol  = pqPickCol($cCols, ['sort_order']);

        if (!$cLabelCol) {
            continue;
        }

        $choiceOrder = $cSortCol ? "`{$cSortCol}` ASC, id ASC" : 'id ASC';

        if ($cScenCol) {
            $cStmt = $pdo->prepare("SELECT * FROM `{$chTable}` WHERE `{$cScenCol}` = :sid ORDER BY {$choiceOrder}");
            $cStmt->execute([':sid' => $scenarioId]);
        } else {
            $cStmt = $pdo->query("SELECT * FROM `{$chTable}` ORDER BY {$choiceOrder}");
        }

        foreach ($cStmt->fetchAll() as $cRow) {
            $item = [
                'id'         => 'db_ch_' . (int)$cRow['id'],
                'label'      => (string)($cRow[$cLabelCol] ?? 'Продолжить'),
                'next'       => $cNextCol ? trim((string)($cRow[$cNextCol] ?? 'start')) : 'start',
                'hp_delta'   => $cHpCol ? (int)($cRow[$cHpCol] ?? 0) : 0,
                'gold_delta' => $cGoldCol ? (int)($cRow[$cGoldCol] ?? 0) : 0,
                'exp_delta'  => $cExpCol ? (int)($cRow[$cExpCol] ?? 0) : 0,
            ];
            if ($item['next'] === '') {
                $item['next'] = 'start';
            }

            if ($cDlgCol && !empty($cRow[$cDlgCol])) {
                $choicesByDialogueId[(int)$cRow[$cDlgCol]][] = $item;
            }
            if ($cFromCol && !empty($cRow[$cFromCol])) {
                $choicesByNodeKey[trim((string)$cRow[$cFromCol])][] = $item;
            }
        }
        break;
    }

    $upperPlayer = mb_strtoupper($playerLogin);
    $builtNodes = [];
    $orderedKeys = [];

    foreach ($rows as $idx => $r) {
        $rawKey = trim((string)($r['node_key'] ?? ''));
        if ($rawKey === '') {
            $rawKey = ($idx === 0 || !empty($r['is_start'])) ? 'start' : ('step_' . (int)$r['id']);
        }
        $side = ((string)($r['side'] ?? 'left') === 'right') ? 'right' : 'left';
        $speaker = trim((string)($r['speaker'] ?? ($side === 'right' ? $playerLogin : 'ПОВЕСТВОВАТЕЛЬ')));
        $avatarRaw = trim((string)($r['speaker_avatar'] ?? ''));
        $resolvedAvatar = ($side === 'right' && $avatarRaw === '')
            ? $playerAvatar
            : pqResolveImagePath($avatarRaw);

        if (!isset($builtNodes[$rawKey])) {
            $orderedKeys[] = $rawKey;
            $builtNodes[$rawKey] = [
                'db_ids'              => [],
                'speaker_left'        => ($side === 'left' && $speaker !== '') ? mb_strtoupper($speaker) : 'ПОВЕСТВОВАТЕЛЬ',
                'speaker_left_avatar' => ($side === 'left') ? $resolvedAvatar : '',
                'speaker_right'       => $upperPlayer,
                'subtitle_top'        => trim((string)($r['subtitle_top'] ?? '')) !== '' ? (string)$r['subtitle_top'] : mb_strtoupper($scenarioTitle),
                'location'            => $scenarioTitle,
                'messages'            => [],
                'choices'             => [],
            ];
        } elseif ($side === 'left') {
            if ($speaker !== '') {
                $builtNodes[$rawKey]['speaker_left'] = mb_strtoupper($speaker);
            }
            if ($resolvedAvatar !== '') {
                $builtNodes[$rawKey]['speaker_left_avatar'] = $resolvedAvatar;
            }
        }

        $dId = (int)$r['id'];
        $builtNodes[$rawKey]['db_ids'][] = $dId;
        $builtNodes[$rawKey]['messages'][] = [
            'side'    => $side,
            'speaker' => $speaker !== '' ? $speaker : 'ПОВЕСТВОВАТЕЛЬ',
            'avatar'  => $resolvedAvatar,
            'text'    => (string)($r['text'] ?? ''),
            'subtext' => (string)($r['subtext'] ?? ''),
        ];
    }

    foreach ($orderedKeys as $kIdx => $nKey) {
        $nodeChoices = [];
        foreach ($builtNodes[$nKey]['db_ids'] as $dId) {
            if (!empty($choicesByDialogueId[$dId])) {
                $nodeChoices = array_merge($nodeChoices, $choicesByDialogueId[$dId]);
            }
        }

        if (empty($nodeChoices) && !empty($choicesByNodeKey[$nKey])) {
            $nodeChoices = array_merge($nodeChoices, $choicesByNodeKey[$nKey]);
        }

        if (!empty($nodeChoices)) {
            $uniqueChoices = [];
            foreach ($nodeChoices as $ch) {
                $uniqueChoices[$ch['id']] = $ch;
            }
            $nodeChoices = array_values($uniqueChoices);
        }

        if (empty($nodeChoices)) {
            $nextKey = $orderedKeys[$kIdx + 1] ?? null;
            if ($nextKey !== null) {
                $nodeChoices[] = [
                    'id'         => 'next_' . $nKey,
                    'label'      => 'Продолжить историю',
                    'next'       => $nextKey,
                    'hp_delta'   => 0,
                    'gold_delta' => 0,
                    'exp_delta'  => 10,
                ];
            } else {
                $firstKey = $orderedKeys[0] ?? 'start';
                $nodeChoices[] = [
                    'id'         => 'restart_story',
                    'label'      => 'Пройти историю сначала',
                    'next'       => $firstKey,
                    'hp_delta'   => 0,
                    'gold_delta' => 0,
                    'exp_delta'  => 0,
                ];
            }
        }

        unset($builtNodes[$nKey]['db_ids']);
        $builtNodes[$nKey]['choices'] = $nodeChoices;
    }

    if (!isset($builtNodes['start']) && !empty($orderedKeys)) {
        $firstKey = $orderedKeys[0];
        $builtNodes = ['start' => $builtNodes[$firstKey]] + $builtNodes;
    }

    return $builtNodes;
}

$scenarioPresets = pqBuildScenarioPresets($playerLogin, $playerAvatar);
$hasBuiltInPreset = isset($scenarioPresets[$scenarioId]);
$activePreset = $hasBuiltInPreset
    ? $scenarioPresets[$scenarioId]
    : [
        'title'            => 'Новый сценарий #' . $scenarioId,
        'default_location' => 'Неизвестные земли',
        'nodes'            => [
            'start' => [
                'speaker_left'        => 'ХРАНИТЕЛЬ ХРОНИК',
                'speaker_left_avatar' => '',
                'speaker_right'       => mb_strtoupper($playerLogin),
                'subtitle_top'        => 'СЦЕНАРИЙ #' . $scenarioId,
                'location'            => 'Неизвестные земли',
                'messages'            => [
                    [
                        'side'    => 'left',
                        'speaker' => 'ХРАНИТЕЛЬ ХРОНИК',
                        'avatar'  => '',
                        'text'    => 'Для этого сценария пока не добавлены реплики. Откройте панель управления и добавьте первую сцену.',
                        'subtext' => 'Сценарий пуст.',
                    ],
                ],
                'choices' => [
                    [
                        'id'         => 'empty_reload',
                        'label'      => 'Обновить сцену',
                        'next'       => 'start',
                        'hp_delta'   => 0,
                        'gold_delta' => 0,
                        'exp_delta'  => 0,
                    ],
                ],
            ],
        ],
        'quests' => [],
    ];

$defaultNodes = $activePreset['nodes'];
$defaultQuestsCatalog = $activePreset['quests'];
$defaultLocationName = (string)$activePreset['default_location'];

$scenariosList = [
    ['id' => 1, 'title' => 'Пепел Старого Гримуара'],
    ['id' => 2, 'title' => 'Тень над Сливянкой'],
    ['id' => 3, 'title' => 'Перед Ритуалом'],
    ['id' => 4, 'title' => 'Хроники Бессонного Кота'],
];
$scenarioTitle = (string)$activePreset['title'];
$nodes = $defaultNodes;
$inventoryItems = [];
$dbQuests = [];
$defaultLocationId = 0;
$locationMapImage = '';
$locationPins = [];

$dbState = [
    'hp'          => 100,
    'max_hp'      => 100,
    'gold'        => 50,
    'exp'         => 0,
    'location'    => $defaultLocationName,
    'location_id' => 0,
    'save_id'     => null,
];

try {
    $pdo = getPDO();
    $dbConnected = true;

    $uCols = pqGetColumns($pdo, 'users');
    $uAvatarCol = pqPickCol($uCols, ['avatar_url', 'avatar']);
    $uSelect = 'id, login' . ($uAvatarCol ? ", `{$uAvatarCol}` AS avatar_url" : '');
    $uStmt = $pdo->prepare("SELECT {$uSelect} FROM `users` WHERE id = :id LIMIT 1");
    $uStmt->execute([':id' => $userId]);
    if ($uRow = $uStmt->fetch()) {
        $playerLogin = (string)($uRow['login'] ?? $playerLogin);
        $playerAvatar = pqResolveImagePath((string)($uRow['avatar_url'] ?? ''));
    }

    $sCols = pqGetColumns($pdo, 'scenarios');
    $sTitleCol = pqPickCol($sCols, ['title', 'name']) ?? 'id';
    $sListStmt = $pdo->query("SELECT id, `{$sTitleCol}` AS title FROM `scenarios` ORDER BY id ASC");
    $dbScenarios = $sListStmt->fetchAll();
    if (!empty($dbScenarios)) {
        $scenariosList = $dbScenarios;
        foreach ($scenariosList as $sc) {
            if ((int)$sc['id'] === $scenarioId) {
                $scenarioTitle = (string)$sc['title'];
                break;
            }
        }
    }

    $dbNodes = pqLoadDbNodesForScenario($pdo, $scenarioId, $scenarioTitle, $playerLogin, $playerAvatar);
    if (!empty($dbNodes)) {
        $nodes = $dbNodes;
    }

    $lCols = pqGetColumns($pdo, 'locations');
    if (!empty($lCols)) {
        $lTitleCol = pqPickCol($lCols, ['title', 'name']);
        $lScenCol = pqPickCol($lCols, ['scenario_id']);
        $lMapCol = pqPickCol($lCols, ['map_image', 'image_url', 'image']);
        if ($lTitleCol) {
            $mapSel = $lMapCol ? ", COALESCE(`{$lMapCol}`, '') AS map_image" : ", '' AS map_image";
            if ($lScenCol) {
                $lFirstStmt = $pdo->prepare("SELECT id, `{$lTitleCol}` AS title{$mapSel} FROM `locations` WHERE `{$lScenCol}` = :sid ORDER BY id ASC LIMIT 1");
                $lFirstStmt->execute([':sid' => $scenarioId]);
            } else {
                $lFirstStmt = $pdo->query("SELECT id, `{$lTitleCol}` AS title{$mapSel} FROM `locations` ORDER BY id ASC LIMIT 1");
            }
            if ($lFirst = $lFirstStmt->fetch()) {
                $defaultLocationId = (int)$lFirst['id'];
                $dbState['location_id'] = (int)$lFirst['id'];
                $dbState['location'] = (string)$lFirst['title'];
                $locationMapImage = pqResolveImagePath((string)($lFirst['map_image'] ?? ''));
            }
        }
    }

    $gsCols = pqGetColumns($pdo, 'game_saves');
    if (!empty($gsCols)) {
        $gsStmt = $pdo->prepare('SELECT * FROM `game_saves` WHERE user_id = :uid AND scenario_id = :sid LIMIT 1');
        $gsStmt->execute([':uid' => $userId, ':sid' => $scenarioId]);
        if ($gsRow = $gsStmt->fetch()) {
            $dbState['save_id'] = isset($gsRow['id']) ? (int)$gsRow['id'] : null;
            $dbState['hp']      = isset($gsRow['hp']) ? (int)$gsRow['hp'] : 100;
            $dbState['max_hp']  = isset($gsRow['max_hp']) ? max(1, (int)$gsRow['max_hp']) : 100;
            $dbState['gold']    = isset($gsRow['gold']) ? (int)$gsRow['gold'] : 50;
            $dbState['exp']     = isset($gsRow['exp']) ? (int)$gsRow['exp'] : 0;

            $locIdCol = pqPickCol($gsCols, ['current_location_id', 'location_id']);
            if ($locIdCol && !empty($gsRow[$locIdCol]) && !empty($lCols)) {
                $lTitleCol = pqPickCol($lCols, ['title', 'name']);
                $lMapCol = pqPickCol($lCols, ['map_image', 'image_url', 'image']);
                if ($lTitleCol) {
                    $mapSel = $lMapCol ? ", COALESCE(`{$lMapCol}`, '') AS map_image" : ", '' AS map_image";
                    $lStmt = $pdo->prepare("SELECT id, `{$lTitleCol}` AS title{$mapSel} FROM `locations` WHERE id = :lid LIMIT 1");
                    $lStmt->execute([':lid' => (int)$gsRow[$locIdCol]]);
                    if ($lRow = $lStmt->fetch()) {
                        $savedLocMap = pqResolveImagePath((string)($lRow['map_image'] ?? ''));
                        if ($savedLocMap !== '' || $defaultLocationId === 0) {
                            $dbState['location_id'] = (int)$lRow['id'];
                            $dbState['location'] = (string)$lRow['title'];
                            $locationMapImage = $savedLocMap;
                        }
                    }
                }
            }
        }
    }

    if (!empty($gsCols) && empty($dbState['save_id'])) {
        $locCol = pqPickCol($gsCols, ['current_location_id', 'location_id']);
        $nodeCol = pqPickCol($gsCols, ['current_node_key']);
        $colsIns = ['user_id', 'scenario_id', 'hp', 'max_hp', 'gold', 'exp'];
        $valsIns = [':uid', ':sid', ':hp', ':max_hp', ':gold', ':exp'];
        $prmIns = [
            ':uid'    => $userId,
            ':sid'    => $scenarioId,
            ':hp'     => 100,
            ':max_hp' => 100,
            ':gold'   => 50,
            ':exp'    => 0,
        ];
        if ($locCol && $defaultLocationId > 0) {
            $colsIns[] = $locCol;
            $valsIns[] = ':loc_id';
            $prmIns[':loc_id'] = $defaultLocationId;
        }
        if ($nodeCol) {
            $colsIns[] = $nodeCol;
            $valsIns[] = ':node_key';
            $prmIns[':node_key'] = 'start';
        }
        $insSave = $pdo->prepare('INSERT INTO `game_saves` (`' . implode('`, `', $colsIns) . '`) VALUES (' . implode(', ', $valsIns) . ')');
        $insSave->execute($prmIns);
        $dbState['save_id'] = (int)$pdo->lastInsertId();

        $piColsInit = pqGetColumns($pdo, 'player_inventory');
        $itColsInit = pqGetColumns($pdo, 'items');
        if (!empty($piColsInit) && !empty($itColsInit)) {
            $piSaveInit = pqPickCol($piColsInit, ['save_id']);
            $piItemInit = pqPickCol($piColsInit, ['item_id']);
            $piQtyInit  = pqPickCol($piColsInit, ['quantity', 'qty', 'count']);
            if ($piSaveInit && $piItemInit && $piQtyInit) {
                $firstItemId = (int)$pdo->query('SELECT id FROM `items` ORDER BY id ASC LIMIT 1')->fetchColumn();
                if ($firstItemId > 0) {
                    $seedInv = $pdo->prepare("INSERT IGNORE INTO `player_inventory` (`{$piSaveInit}`, `{$piItemInit}`, `{$piQtyInit}`) VALUES (:sid, :iid, 2)");
                    $seedInv->execute([':sid' => $dbState['save_id'], ':iid' => $firstItemId]);
                }
            }
        }
    }

    $qCols = pqGetColumns($pdo, 'quests');
    if (!empty($qCols)) {
        $qTitleCol = pqPickCol($qCols, ['title', 'name']) ?? 'id';
        $qDescCol  = pqPickCol($qCols, ['description', 'desc']);
        $qScenCol  = pqPickCol($qCols, ['scenario_id']);
        $descSel   = $qDescCol ? "COALESCE(`{$qDescCol}`, '')" : "''";

        if ($qScenCol) {
            $qStmt = $pdo->prepare("SELECT id, `{$qTitleCol}` AS title, {$descSel} AS description FROM `quests` WHERE scenario_id = :sid ORDER BY id ASC");
            $qStmt->execute([':sid' => $scenarioId]);
        } else {
            $qStmt = $pdo->query("SELECT id, `{$qTitleCol}` AS title, {$descSel} AS description FROM `quests` ORDER BY id ASC");
        }
        foreach ($qStmt->fetchAll() as $qRow) {
            $qKey = 'db_quest_' . (int)$qRow['id'];
            $dbQuests[$qKey] = [
                'key'         => $qKey,
                'title'       => (string)$qRow['title'],
                'description' => (string)$qRow['description'],
                'status'      => 'Активен',
            ];
        }
    }
} catch (Throwable $e) {
    error_log('Play DB error: ' . $e->getMessage());
}

function pqLoadInventory(PDO $pdo, array $state, int $userId): array
{
    $piCols = pqGetColumns($pdo, 'player_inventory');
    $itCols = pqGetColumns($pdo, 'items');
    if (empty($piCols) || empty($itCols)) {
        return [];
    }
    $piItemCol = pqPickCol($piCols, ['item_id']);
    $piQtyCol  = pqPickCol($piCols, ['quantity', 'qty', 'count', 'amount']);
    $piUserCol = pqPickCol($piCols, ['user_id']);
    $piSaveCol = pqPickCol($piCols, ['save_id']);
    $itNameCol = pqPickCol($itCols, ['name', 'title']) ?? 'id';
    $itDescCol = pqPickCol($itCols, ['description', 'desc']);
    $itTypeCol = pqPickCol($itCols, ['type', 'category']);
    $itIconCol = pqPickCol($itCols, ['icon_url', 'image_url', 'icon', 'avatar_url']);

    if (!$piItemCol) {
        return [];
    }

    $qtyExpr  = $piQtyCol ? "COALESCE(pi.`{$piQtyCol}`, 1)" : '1';
    $descExpr = $itDescCol ? "COALESCE(i.`{$itDescCol}`, '')" : "''";
    $typeExpr = $itTypeCol ? "COALESCE(i.`{$itTypeCol}`, 'предмет')" : "'предмет'";
    $iconExpr = $itIconCol ? "COALESCE(i.`{$itIconCol}`, '')" : "''";

    $whereParts = [];
    $params = [];
    if ($piSaveCol && !empty($state['save_id'])) {
        $whereParts[] = 'pi.`' . $piSaveCol . '` = :save_id';
        $params[':save_id'] = (int)$state['save_id'];
    } elseif ($piUserCol) {
        $whereParts[] = 'pi.`' . $piUserCol . '` = :uid';
        $params[':uid'] = $userId;
    }
    if ($piQtyCol) {
        $whereParts[] = 'pi.`' . $piQtyCol . '` > 0';
    }

    $whereSql = !empty($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';
    $invSql = "SELECT pi.id AS inv_id, i.id AS item_id, i.`{$itNameCol}` AS name, {$descExpr} AS description, {$typeExpr} AS item_type, {$iconExpr} AS icon_raw, {$qtyExpr} AS qty
               FROM `player_inventory` pi
               INNER JOIN `items` i ON i.id = pi.`{$piItemCol}`
               {$whereSql}
               ORDER BY i.id ASC";
    $invStmt = $pdo->prepare($invSql);
    $invStmt->execute($params);
    $rows = $invStmt->fetchAll();

    foreach ($rows as &$r) {
        $r['icon_url'] = pqResolveImagePath((string)($r['icon_raw'] ?? ''));
        unset($r['icon_raw']);
    }
    unset($r);

    return $rows;
}

$sessionLogKey = 'pq_chat_log_' . $userId . '_' . $scenarioId;
$sessionStatsKey = 'pq_stats_' . $userId . '_' . $scenarioId;
$sessionQuestsKey = 'pq_quests_' . $userId . '_' . $scenarioId;
$initialNode = $nodes['start'] ?? reset($nodes);

$lastActiveScenario = (int)($_SESSION['pq_active_scenario'] ?? 0);
if ($lastActiveScenario !== $scenarioId) {
    $_SESSION['pq_active_scenario'] = $scenarioId;
    unset($_SESSION[$sessionLogKey], $_SESSION[$sessionStatsKey], $_SESSION[$sessionQuestsKey]);
}

if (!isset($_SESSION[$sessionStatsKey]) || !is_array($_SESSION[$sessionStatsKey])) {
    $_SESSION[$sessionStatsKey] = $dbState;
} else {
    if (!empty($dbState['save_id'])) {
        $_SESSION[$sessionStatsKey]['save_id'] = $dbState['save_id'];
    }
    if (!empty($dbState['location_id'])) {
        $_SESSION[$sessionStatsKey]['location_id'] = $dbState['location_id'];
        $_SESSION[$sessionStatsKey]['location'] = $dbState['location'];
    }
}
$state = &$_SESSION[$sessionStatsKey];

if (!isset($_SESSION[$sessionQuestsKey]) || !is_array($_SESSION[$sessionQuestsKey])) {
    $startQuests = !empty($dbQuests) ? $dbQuests : $defaultQuestsCatalog;
    $firstQuestKey = array_key_first($startQuests);
    $activeMap = [];
    if ($firstQuestKey !== null) {
        $activeMap[$firstQuestKey] = $startQuests[$firstQuestKey];
    }
    $_SESSION[$sessionQuestsKey] = [
        'catalog' => $startQuests,
        'active'  => $activeMap,
    ];
}
$questStore = &$_SESSION[$sessionQuestsKey];

if ($dbConnected) {
    try {
        $inventoryItems = pqLoadInventory($pdo, $state, $userId);
    } catch (Throwable $e) {
        error_log('Inventory load error: ' . $e->getMessage());
    }
}

if (!isset($_SESSION[$sessionLogKey]) || !is_array($_SESSION[$sessionLogKey])) {
    $initMsgs = [];
    foreach (($initialNode['messages'] ?? []) as $m) {
        $m['is_new'] = false;
        $initMsgs[] = $m;
    }
    $_SESSION[$sessionLogKey] = [
        'node_key' => 'start',
        'messages' => $initMsgs,
    ];
}

function pqSyncStatsToDb(?PDO $pdo, bool $dbConnected, array &$state, int $userId, int $scenarioId, string $nodeKey): void
{
    if (!$dbConnected || $pdo === null) {
        return;
    }
    try {
        $gsCols = pqGetColumns($pdo, 'game_saves');
        if (empty($gsCols)) {
            return;
        }
        $nodeCol = pqPickCol($gsCols, ['current_node_key']);
        if (!empty($state['save_id'])) {
            $setParts = ['hp = :hp', 'max_hp = :max_hp', 'gold = :gold', 'exp = :exp'];
            $params = [
                ':hp'     => (int)$state['hp'],
                ':max_hp' => (int)$state['max_hp'],
                ':gold'   => (int)$state['gold'],
                ':exp'    => (int)$state['exp'],
                ':id'     => (int)$state['save_id'],
                ':uid'    => $userId,
            ];
            if ($nodeCol) {
                $setParts[] = "`{$nodeCol}` = :node_key";
                $params[':node_key'] = $nodeKey;
            }
            $upd = $pdo->prepare('UPDATE `game_saves` SET ' . implode(', ', $setParts) . ' WHERE id = :id AND user_id = :uid');
            $upd->execute($params);
        }
    } catch (Throwable $e) {
        error_log('Sync stats error: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['play_csrf'], $csrf)) {
        if ($isAjaxRequest) {
            pqRespondJson(403, ['ok' => false, 'error' => 'Недействительный токен безопасности. Обновите страницу.']);
        }
        $errors[] = 'Недействительный токен безопасности. Обновите страницу.';
    } else {
        $postAction = (string)($_POST['action'] ?? 'choose');

        if ($postAction === 'reset_chat') {
            $state['hp'] = 100;
            $state['max_hp'] = 100;
            $state['gold'] = 50;
            $state['exp'] = 0;

            pqSyncStatsToDb($pdo ?? null, $dbConnected, $state, $userId, $scenarioId, 'start');

            $firstQuestKey = array_key_first($questStore['catalog']);
            $questStore['active'] = ($firstQuestKey !== null)
                ? [$firstQuestKey => $questStore['catalog'][$firstQuestKey]]
                : [];

            $resetMsgs = [];
            foreach (($initialNode['messages'] ?? []) as $m) {
                $m['is_new'] = false;
                $resetMsgs[] = $m;
            }
            $_SESSION[$sessionLogKey] = [
                'node_key' => 'start',
                'messages' => $resetMsgs,
            ];

            if ($isAjaxRequest) {
                pqRespondJson(200, ['ok' => true, 'reloaded' => true]);
            }
            header('Location: play.php?scenario_id=' . $scenarioId);
            exit;
        }

        if ($postAction === 'use_item') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            $matchedItem = null;
            foreach ($inventoryItems as $invRow) {
                if ((int)$invRow['item_id'] === $itemId && (int)$invRow['qty'] > 0) {
                    $matchedItem = $invRow;
                    break;
                }
            }

            if ($matchedItem === null) {
                $msgErr = 'Выбранный предмет недоступен в сумке.';
                if ($isAjaxRequest) {
                    pqRespondJson(400, ['ok' => false, 'error' => $msgErr]);
                }
                $errors[] = $msgErr;
            } else {
                $itemType = strtolower((string)$matchedItem['item_type']);
                $itemName = (string)$matchedItem['name'];
                $oldHp   = (int)$state['hp'];
                $oldGold = (int)$state['gold'];
                $oldExp  = (int)$state['exp'];

                if ($itemType === 'potion' || str_contains(mb_strtolower($itemName), 'зель')) {
                    $state['hp'] = max(0, min((int)$state['max_hp'], $oldHp + 25));
                    $actionSub = 'Использован предмет: ' . $itemName . ' (+25 HP)';
                    $actionText = 'Выпиваю «' . $itemName . '», чувствуя прилив сил.';
                } elseif ($itemType === 'scroll' || str_contains(mb_strtolower($itemName), 'свиток')) {
                    $state['exp'] = $oldExp + 25;
                    $actionSub = 'Использован предмет: ' . $itemName . ' (+25 EXP)';
                    $actionText = 'Разворачиваю «' . $itemName . '» — золотые искры оседают на руках.';
                } else {
                    $state['hp'] = max(0, min((int)$state['max_hp'], $oldHp + 10));
                    $state['exp'] = $oldExp + 10;
                    $actionSub = 'Использован предмет: ' . $itemName . ' (+10 HP, +10 EXP)';
                    $actionText = 'Применяю «' . $itemName . '».';
                }

                $actualHpDelta   = (int)$state['hp'] - $oldHp;
                $actualGoldDelta = (int)$state['gold'] - $oldGold;
                $actualExpDelta  = (int)$state['exp'] - $oldExp;

                if ($dbConnected && $pdo !== null) {
                    try {
                        $piCols = pqGetColumns($pdo, 'player_inventory');
                        $piQtyCol = pqPickCol($piCols, ['quantity', 'qty', 'count', 'amount']);
                        $piSaveCol = pqPickCol($piCols, ['save_id']);
                        $piItemCol = pqPickCol($piCols, ['item_id']);

                        if ($piQtyCol && $piItemCol) {
                            $newQty = max(0, (int)$matchedItem['qty'] - 1);
                            if ($newQty === 0) {
                                if ($piSaveCol && !empty($state['save_id'])) {
                                    $del = $pdo->prepare("DELETE FROM `player_inventory` WHERE `{$piSaveCol}` = :sid AND `{$piItemCol}` = :iid");
                                    $del->execute([':sid' => (int)$state['save_id'], ':iid' => $itemId]);
                                }
                            } else {
                                if ($piSaveCol && !empty($state['save_id'])) {
                                    $updQty = $pdo->prepare("UPDATE `player_inventory` SET `{$piQtyCol}` = :qty WHERE `{$piSaveCol}` = :sid AND `{$piItemCol}` = :iid");
                                    $updQty->execute([':qty' => $newQty, ':sid' => (int)$state['save_id'], ':iid' => $itemId]);
                                }
                            }
                        }
                        pqSyncStatsToDb($pdo, $dbConnected, $state, $userId, $scenarioId, (string)($_SESSION[$sessionLogKey]['node_key'] ?? 'start'));
                        $inventoryItems = pqLoadInventory($pdo, $state, $userId);
                    } catch (Throwable $e) {
                        error_log('Use item DB error: ' . $e->getMessage());
                    }
                }

                foreach ($_SESSION[$sessionLogKey]['messages'] as &$oldMsg) {
                    $oldMsg['is_new'] = false;
                }
                unset($oldMsg);

                $useMsg = [
                    'side'    => 'right',
                    'speaker' => $playerLogin,
                    'avatar'  => $playerAvatar,
                    'text'    => $actionText,
                    'subtext' => $actionSub,
                    'is_new'  => true,
                ];
                $_SESSION[$sessionLogKey]['messages'][] = $useMsg;

                if ($isAjaxRequest) {
                    $newHpPct = (int)round(((int)$state['hp'] / max(1, (int)$state['max_hp'])) * 100);
                    pqRespondJson(200, [
                        'ok' => true,
                        'player_msg' => [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'initial' => mb_substr($playerLogin, 0, 1),
                            'avatar'  => $playerAvatar,
                            'text'    => $actionText,
                            'subtext' => $actionSub,
                            'animate' => true,
                        ],
                        'npc_msgs' => [],
                        'stats' => [
                            'hp'         => (int)$state['hp'],
                            'max_hp'     => (int)$state['max_hp'],
                            'hp_percent' => $newHpPct,
                            'gold'       => (int)$state['gold'],
                            'exp'        => (int)$state['exp'],
                        ],
                        'deltas' => [
                            'hp'   => $actualHpDelta,
                            'gold' => $actualGoldDelta,
                            'exp'  => $actualExpDelta,
                        ],
                        'inventory_count' => count($inventoryItems),
                        'inventory_items' => $inventoryItems,
                        'is_game_over'    => ((int)$state['hp'] <= 0),
                    ]);
                }

                header('Location: play.php?scenario_id=' . $scenarioId);
                exit;
            }
        }

        if ($postAction === 'choose') {
            $choiceId = (string)($_POST['choice_id'] ?? '');
            $currentNodeKey = (string)($_SESSION[$sessionLogKey]['node_key'] ?? 'start');
            $isCurrentlyDead = ((int)$state['hp'] <= 0);

            if ($isCurrentlyDead) {
                $state['hp'] = 100;
                $state['max_hp'] = 100;
                $state['gold'] = 50;
                $state['exp'] = 0;

                $firstQuestKey = array_key_first($questStore['catalog']);
                $questStore['active'] = ($firstQuestKey !== null)
                    ? [$firstQuestKey => $questStore['catalog'][$firstQuestKey]]
                    : [];

                $freshMsgs = [];
                foreach (($initialNode['messages'] ?? []) as $idx => $m) {
                    $m['is_new'] = ($idx === count($initialNode['messages']) - 1);
                    $freshMsgs[] = $m;
                }
                $_SESSION[$sessionLogKey] = [
                    'node_key' => 'start',
                    'messages' => $freshMsgs,
                ];
                pqSyncStatsToDb($pdo ?? null, $dbConnected, $state, $userId, $scenarioId, 'start');

                if ($isAjaxRequest) {
                    pqRespondJson(200, ['ok' => true, 'reloaded' => true]);
                }
                header('Location: play.php?scenario_id=' . $scenarioId);
                exit;
            }

            $currentNode = $nodes[$currentNodeKey] ?? $initialNode;
            $selectedChoice = null;
            foreach (($currentNode['choices'] ?? []) as $ch) {
                if ((string)$ch['id'] === $choiceId) {
                    $selectedChoice = $ch;
                    break;
                }
            }

            if ($selectedChoice !== null) {
                foreach ($_SESSION[$sessionLogKey]['messages'] as &$oldMsg) {
                    $oldMsg['is_new'] = false;
                }
                unset($oldMsg);

                $_SESSION[$sessionLogKey]['messages'][] = [
                    'side'    => 'right',
                    'speaker' => $playerLogin,
                    'avatar'  => $playerAvatar,
                    'text'    => (string)$selectedChoice['label'],
                    'subtext' => 'Ваш выбор',
                    'is_new'  => true,
                ];

                $hpDelta   = (int)$selectedChoice['hp_delta'];
                $goldDelta = (int)$selectedChoice['gold_delta'];
                $expDelta  = (int)$selectedChoice['exp_delta'];

                $oldHp   = (int)$state['hp'];
                $oldGold = (int)$state['gold'];
                $oldExp  = (int)$state['exp'];

                $state['hp']   = max(0, min((int)$state['max_hp'], $oldHp + $hpDelta));
                $state['gold'] = max(0, $oldGold + $goldDelta);
                $state['exp']  = max(0, $oldExp + $expDelta);

                $actualHpDelta   = (int)$state['hp'] - $oldHp;
                $actualGoldDelta = (int)$state['gold'] - $oldGold;
                $actualExpDelta  = (int)$state['exp'] - $oldExp;

                $nextKey = (string)$selectedChoice['next'];
                $addedNpcMsgs = [];
                $newQuestToast = null;

                if ((int)$state['hp'] <= 0) {
                    $deadMsg = [
                        'side'    => 'left',
                        'speaker' => 'СУДЬБА',
                        'avatar'  => '',
                        'text'    => 'Игра окончена. Запас здоровья иссяк — тень поглотила пути.',
                        'subtext' => 'Нажмите «Начать сначала», чтобы попытать удачу снова.',
                        'is_new'  => true,
                    ];
                    $_SESSION[$sessionLogKey]['messages'][] = $deadMsg;
                    $addedNpcMsgs[] = $deadMsg;
                    $activeNodeAfter = [
                        'speaker_left'        => (string)($currentNode['speaker_left'] ?? 'NPC'),
                        'speaker_left_avatar' => (string)($currentNode['speaker_left_avatar'] ?? ''),
                        'subtitle_top'        => 'ИГРА ОКОНЧЕНА',
                        'choices'             => pqBuildGameOverChoices(),
                    ];
                } elseif ($nextKey === 'start') {
                    $freshMsgs = [];
                    foreach (($initialNode['messages'] ?? []) as $idx => $m) {
                        $m['is_new'] = ($idx === count($initialNode['messages']) - 1);
                        $freshMsgs[] = $m;
                        $addedNpcMsgs[] = $m;
                    }
                    $_SESSION[$sessionLogKey] = [
                        'node_key' => 'start',
                        'messages' => $freshMsgs,
                    ];
                    $activeNodeAfter = $initialNode;
                } else {
                    $nextNode = $nodes[$nextKey] ?? $initialNode;
                    $_SESSION[$sessionLogKey]['node_key'] = $nextKey;
                    $nextMsgs = $nextNode['messages'] ?? [];
                    $lastIdx = count($nextMsgs) - 1;
                    foreach ($nextMsgs as $idx => $msg) {
                        $msg['is_new'] = ($idx === $lastIdx);
                        $_SESSION[$sessionLogKey]['messages'][] = $msg;
                        $addedNpcMsgs[] = $msg;
                    }
                    $activeNodeAfter = $nextNode;

                    $qKey = (string)($nextNode['unlock_quest_key'] ?? '');
                    if ($qKey !== '' && isset($questStore['catalog'][$qKey]) && !isset($questStore['active'][$qKey])) {
                        $questStore['active'][$qKey] = $questStore['catalog'][$qKey];
                        $newQuestToast = [
                            'title'       => $questStore['catalog'][$qKey]['title'],
                            'description' => $questStore['catalog'][$qKey]['description'],
                        ];
                    }
                }

                pqSyncStatsToDb(
                    $pdo ?? null,
                    $dbConnected,
                    $state,
                    $userId,
                    $scenarioId,
                    (string)$_SESSION[$sessionLogKey]['node_key']
                );

                if ($isAjaxRequest) {
                    $newHpPct = (int)round(((int)$state['hp'] / max(1, (int)$state['max_hp'])) * 100);
                    $leftNameAfter = (string)($activeNodeAfter['speaker_left'] ?? 'NPC');
                    $leftAvtAfter = pqResolveImagePath((string)($activeNodeAfter['speaker_left_avatar'] ?? ''));

                    $formattedNpcMsgs = [];
                    foreach ($addedNpcMsgs as $nm) {
                        $spk = (string)($nm['speaker'] ?? '?');
                        $formattedNpcMsgs[] = [
                            'side'    => (string)($nm['side'] ?? 'left'),
                            'speaker' => $spk,
                            'initial' => mb_substr($spk, 0, 1),
                            'avatar'  => pqResolveImagePath((string)($nm['avatar'] ?? '')),
                            'text'    => (string)($nm['text'] ?? ''),
                            'subtext' => (string)($nm['subtext'] ?? ''),
                            'animate' => !empty($nm['is_new']),
                        ];
                    }

                    pqRespondJson(200, [
                        'ok' => true,
                        'player_msg' => [
                            'side'    => 'right',
                            'speaker' => $playerLogin,
                            'initial' => mb_substr($playerLogin, 0, 1),
                            'avatar'  => $playerAvatar,
                            'text'    => (string)$selectedChoice['label'],
                            'subtext' => 'Ваш выбор',
                            'animate' => true,
                        ],
                        'npc_msgs' => $formattedNpcMsgs,
                        'stage' => [
                            'subtitle_top' => (string)($activeNodeAfter['subtitle_top'] ?? 'ДИАЛОГ'),
                            'left_name'    => $leftNameAfter,
                            'left_initial' => mb_substr($leftNameAfter, 0, 1),
                            'left_avatar'  => $leftAvtAfter,
                        ],
                        'stats' => [
                            'hp'         => (int)$state['hp'],
                            'max_hp'     => (int)$state['max_hp'],
                            'hp_percent' => $newHpPct,
                            'gold'       => (int)$state['gold'],
                            'exp'        => (int)$state['exp'],
                        ],
                        'deltas' => [
                            'hp'   => $actualHpDelta,
                            'gold' => $actualGoldDelta,
                            'exp'  => $actualExpDelta,
                        ],
                        'quest_toast'   => $newQuestToast,
                        'active_quests' => array_values($questStore['active']),
                        'is_game_over'  => ((int)$state['hp'] <= 0),
                        'choices'       => array_map(static fn(array $c): array => [
                            'id'    => (string)$c['id'],
                            'label' => (string)$c['label'],
                        ], $activeNodeAfter['choices'] ?? []),
                    ]);
                }

                header('Location: play.php?scenario_id=' . $scenarioId);
                exit;
            }
        }
    }
}

$activeNodeKey = (string)($_SESSION[$sessionLogKey]['node_key'] ?? 'start');
$activeNode = $nodes[$activeNodeKey] ?? $initialNode;
$isGameOver = ((int)$state['hp'] <= 0);
$displayChoices = $isGameOver ? pqBuildGameOverChoices() : ($activeNode['choices'] ?? []);
$displaySubtitle = $isGameOver ? 'ИГРА ОКОНЧЕНА' : (string)($activeNode['subtitle_top'] ?? 'ДИАЛОГ');

$messages = $_SESSION[$sessionLogKey]['messages'] ?? [];
$hpPercent = (int)round(((int)$state['hp'] / max(1, (int)$state['max_hp'])) * 100);
$activeQuestsList = array_values($questStore['active'] ?? []);

$leftName = (string)($activeNode['speaker_left'] ?? 'NPC');
$leftAvatar = pqResolveImagePath((string)($activeNode['speaker_left_avatar'] ?? ''));

// Надёжно определяем локацию и карту для отображения
$currentLocIdForMap = (int)($state['location_id'] ?? $defaultLocationId);
if ($dbConnected && isset($pdo)) {
    try {
        $lColsMap = pqGetColumns($pdo, 'locations');
        if (!empty($lColsMap)) {
            $lTitleColMap = pqPickCol($lColsMap, ['title', 'name']) ?? 'id';
            $lMapColNow = pqPickCol($lColsMap, ['map_image', 'image_url', 'image']);
            $lScenColMap = pqPickCol($lColsMap, ['scenario_id']);

            if ($lMapColNow) {
                $chosenLoc = null;

                if ($currentLocIdForMap > 0) {
                    $mNowStmt = $pdo->prepare(
                        "SELECT id, `{$lTitleColMap}` AS title, COALESCE(`{$lMapColNow}`, '') AS map_image
                         FROM `locations`
                         WHERE id = :lid
                         LIMIT 1"
                    );
                    $mNowStmt->execute([':lid' => $currentLocIdForMap]);
                    $rowById = $mNowStmt->fetch();
                    if ($rowById) {
                        $chosenLoc = $rowById;
                    }
                }

                // Если у выбранной по ID локации нет картинки, ищем локацию текущего сценария с заданной картой
                $chosenResolvedImg = $chosenLoc ? pqResolveImagePath((string)($chosenLoc['map_image'] ?? '')) : '';
                if ($chosenResolvedImg === '' && $lScenColMap) {
                    $mScenStmt = $pdo->prepare(
                        "SELECT id, `{$lTitleColMap}` AS title, COALESCE(`{$lMapColNow}`, '') AS map_image
                         FROM `locations`
                         WHERE `{$lScenColMap}` = :sid AND TRIM(COALESCE(`{$lMapColNow}`, '')) <> ''
                         ORDER BY id ASC
                         LIMIT 1"
                    );
                    $mScenStmt->execute([':sid' => $scenarioId]);
                    if ($rowByScen = $mScenStmt->fetch()) {
                        $resolvedByScen = pqResolveImagePath((string)($rowByScen['map_image'] ?? ''));
                        if ($resolvedByScen !== '') {
                            $chosenLoc = $rowByScen;
                            $chosenResolvedImg = $resolvedByScen;
                        }
                    }
                }

                if ($chosenLoc) {
                    $currentLocIdForMap = (int)$chosenLoc['id'];
                    $state['location_id'] = $currentLocIdForMap;
                    if (!empty($chosenLoc['title'])) {
                        $state['location'] = (string)$chosenLoc['title'];
                    }
                    $locationMapImage = $chosenResolvedImg;
                }
            }
        }

        $pinsCols = pqGetColumns($pdo, 'location_pins');
        if (!empty($pinsCols) && $currentLocIdForMap > 0) {
            $pStmt = $pdo->prepare(
                'SELECT id, x_percent, y_percent, label, note
                 FROM `location_pins`
                 WHERE location_id = :lid
                 ORDER BY id ASC'
            );
            $pStmt->execute([':lid' => $currentLocIdForMap]);
            foreach ($pStmt->fetchAll() as $pRow) {
                $locationPins[] = [
                    'id'        => (int)$pRow['id'],
                    'x_percent' => max(0.0, min(100.0, (float)$pRow['x_percent'])),
                    'y_percent' => max(0.0, min(100.0, (float)$pRow['y_percent'])),
                    'label'     => (string)$pRow['label'],
                    'note'      => (string)$pRow['note'],
                ];
            }
        }
    } catch (Throwable $e) {
        error_log('Location map/pins load error: ' . $e->getMessage());
    }
}

$pageTitle = $scenarioTitle . ' — PixelQuest';
require_once __DIR__ . '/includes/header.php';
?>

<style>
.location-map-panel {
    background: rgba(24, 18, 30, 0.72);
    border: 1px solid rgba(212, 175, 55, 0.35);
    border-radius: 10px;
    padding: 14px;
}

.location-map-stage {
    position: relative;
    width: 100%;
    overflow: hidden;
    border-radius: 8px;
    border: 1px solid rgba(212, 175, 55, 0.25);
}

.location-map-img {
    display: block;
    width: 100%;
    max-height: 360px;
    object-fit: cover;
}

.map-pin-dot {
    position: absolute;
    width: 16px;
    height: 16px;
    margin-left: -8px;
    margin-top: -8px;
    padding: 0;
    border-radius: 50%;
    border: 2px solid #fff3c4;
    background: #d4af37;
    box-shadow: 0 0 0 3px rgba(18, 14, 22, 0.75), 0 0 12px rgba(242, 206, 122, 0.7);
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
}

.map-pin-dot:hover,
.map-pin-dot:focus-visible,
.map-pin-dot.is-active {
    transform: scale(1.38);
    background: #ffd859;
    box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.4), 0 0 18px rgba(255, 216, 89, 0.95);
    outline: none;
}

.map-pin-inspector {
    min-height: 34px;
    padding: 8px 12px;
    border-radius: 6px;
    background: rgba(18, 14, 22, 0.65);
    border: 1px solid rgba(212, 175, 55, 0.2);
    color: #f3dc9f;
}
</style>

<div class="rpg-quest-toast" id="rpgQuestToast" aria-live="polite">
    <div class="rpg-quest-toast-badge">НОВЫЙ КВЕСТ</div>
    <div class="rpg-quest-toast-title" id="rpgQuestToastTitle"></div>
    <div class="rpg-quest-toast-desc" id="rpgQuestToastDesc"></div>
</div>

<div class="rpg-stage-wrap mx-auto my-3">
    <form method="GET" action="play.php" class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <label for="scenarioSelect" class="small text-uppercase" style="color: #d8be7a; letter-spacing: 0.12em;">
            Сценарий:
        </label>
        <select id="scenarioSelect" name="scenario_id" class="form-select form-select-sm rpg-scenario-select" onchange="this.form.submit()">
            <?php foreach ($scenariosList as $sc): ?>
                <option value="<?= (int)$sc['id'] ?>" <?= ((int)$sc['id'] === $scenarioId) ? 'selected' : '' ?>>
                    <?= e((string)$sc['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <div class="rpg-stage-frame <?= $isGameOver ? 'is-game-over' : '' ?>">
        <header class="rpg-stage-header">
            <div class="rpg-stage-kicker" id="rpgStageKicker"><?= e($displaySubtitle) ?></div>

            <div class="rpg-duel-bar">
                <div class="rpg-duel-side">
                    <div class="rpg-arch-sm">
                        <div class="rpg-arch-sm-inner" id="rpgLeftPortrait">
                            <?php if ($leftAvatar !== ''): ?>
                                <img src="<?= e($leftAvatar) ?>" alt="<?= e($leftName) ?>" class="rpg-stage-avatar-img">
                            <?php else: ?>
                                <span class="rpg-monogram"><?= e(mb_substr($leftName, 0, 1)) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="rpg-duel-name" id="rpgLeftName"><?= e($leftName) ?></div>
                </div>

                <div class="rpg-duel-cross" aria-hidden="true">×</div>

                <div class="rpg-duel-side">
                    <div class="rpg-arch-sm rpg-arch-sm--player">
                        <div class="rpg-arch-sm-inner">
                            <?php if ($playerAvatar !== ''): ?>
                                <img src="<?= e($playerAvatar) ?>" alt="<?= e($playerLogin) ?>" class="rpg-stage-avatar-img">
                            <?php else: ?>
                                <span class="rpg-monogram"><?= e(mb_substr($playerLogin, 0, 1)) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="rpg-duel-name"><?= e(mb_strtoupper($playerLogin)) ?></div>
                </div>
            </div>

            <div class="rpg-hud-strip" id="rpgHudStrip">
                <div class="rpg-hud-item rpg-stat-anchor">
                    <span>HP</span>
                    <div class="rpg-mini-bar">
                        <div class="rpg-mini-bar-fill" id="rpgHpBar" style="width: <?= $hpPercent ?>%;"></div>
                    </div>
                    <strong id="rpgHpText"><?= (int)$state['hp'] ?>/<?= (int)$state['max_hp'] ?></strong>
                    <span class="rpg-float-pop" id="rpgHpPop" aria-hidden="true"></span>
                </div>
                <div class="rpg-hud-item rpg-stat-anchor">
                    Золото: <strong id="rpgGoldText"><?= (int)$state['gold'] ?></strong>
                    <span class="rpg-float-pop" id="rpgGoldPop" aria-hidden="true"></span>
                </div>
                <div class="rpg-hud-item rpg-stat-anchor">
                    EXP: <strong id="rpgExpText"><?= (int)$state['exp'] ?></strong>
                    <span class="rpg-float-pop" id="rpgExpPop" aria-hidden="true"></span>
                </div>
                <div class="rpg-hud-links">
                    <button type="button" class="rpg-tiny-btn rpg-tiny-btn--gold" id="openUseItemBtn">
                        Использовать предмет
                    </button>
                    <button type="button" class="rpg-tiny-btn" id="openInventoryBtn">
                        Инвентарь (<span id="rpgInvCount"><?= count($inventoryItems) ?></span>)
                    </button>
                    <a href="profile.php" class="rpg-tiny-btn">Профиль</a>
                    <form method="POST" class="d-inline" id="rpgResetForm">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['play_csrf']) ?>">
                        <input type="hidden" name="scenario_id" value="<?= $scenarioId ?>">
                        <input type="hidden" name="action" value="reset_chat">
                        <button type="submit" class="rpg-tiny-btn">Сброс</button>
                    </form>
                </div>
            </div>
        </header>

        <?php if (!empty($errors)): ?>
            <div class="auth-alert auth-alert--error m-3" role="alert">
                <?php foreach ($errors as $err): ?>
                    <div><?= e($err) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <main class="rpg-chat-feed" id="rpgChatFeed" aria-live="polite">
            <?php
            $totalMsgs = count($messages);
            foreach ($messages as $idx => $msg):
                $isRight = (($msg['side'] ?? 'left') === 'right');
                $isLatest = ($idx === $totalMsgs - 1);
                $shouldType = !empty($msg['is_new']) && $isLatest;
                $msgSpeaker = (string)($msg['speaker'] ?? '?');
                $msgAvatar = pqResolveImagePath((string)($msg['avatar'] ?? ''));
                $dimClass = !$isLatest ? ' is-dimmed' : '';
            ?>
                <div class="rpg-msg-row <?= $isRight ? 'rpg-msg-row--right' : 'rpg-msg-row--left' ?><?= $dimClass ?>">
                    <?php if (!$isRight): ?>
                        <div class="rpg-msg-badge" title="<?= e($msgSpeaker) ?>">
                            <?php if ($msgAvatar !== ''): ?>
                                <img src="<?= e($msgAvatar) ?>" alt="<?= e($msgSpeaker) ?>">
                            <?php else: ?>
                                <?= e(mb_substr($msgSpeaker, 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <article class="rpg-bubble <?= $isRight ? 'rpg-bubble--right' : 'rpg-bubble--left' ?>">
                        <div class="rpg-bubble-main"
                             data-typewriter="<?= $shouldType ? '1' : '0' ?>"
                             data-full-text="<?= e((string)($msg['text'] ?? '')) ?>"><?= $shouldType ? '' : e((string)($msg['text'] ?? '')) ?></div>
                        <?php if (!empty($msg['subtext'])): ?>
                            <div class="rpg-bubble-sub"><?= e((string)$msg['subtext']) ?></div>
                        <?php endif; ?>
                    </article>

                    <?php if ($isRight): ?>
                        <div class="rpg-msg-badge rpg-msg-badge--player" title="<?= e($playerLogin) ?>">
                            <?php if ($playerAvatar !== ''): ?>
                                <img src="<?= e($playerAvatar) ?>" alt="<?= e($playerLogin) ?>">
                            <?php else: ?>
                                <?= e(mb_substr($playerLogin, 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </main>

        <footer class="rpg-choices-panel">
            <div class="rpg-choices-label" id="rpgChoicesLabel"><?= $isGameOver ? 'ИГРА ОКОНЧЕНА' : 'ВАШ ХОД' ?></div>
            <div class="d-grid gap-2" id="rpgChoicesList">
                <?php foreach ($displayChoices as $choice): ?>
                    <form method="POST" action="play.php?scenario_id=<?= $scenarioId ?>" class="rpg-choice-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['play_csrf']) ?>">
                        <input type="hidden" name="scenario_id" value="<?= $scenarioId ?>">
                        <input type="hidden" name="action" value="choose">
                        <input type="hidden" name="choice_id" value="<?= e((string)$choice['id']) ?>">
                        <button type="submit" class="rpg-choice-btn w-100 text-start">
                            <span><?= e((string)$choice['label']) ?></span>
                            <span class="rpg-choice-arrow">&gt;</span>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>

            <section class="location-map-panel mt-3" aria-label="Карта локации">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                    <span class="rpg-choices-label mb-0">КАРТА: <?= e((string)($state['location'] ?? 'Локация')) ?></span>
                    <?php if ($locationMapImage !== ''): ?>
                        <span class="small" style="color: #d8be7a;">Наведите на точку, чтобы прочитать текст</span>
                    <?php endif; ?>
                </div>

                <?php if ($locationMapImage !== ''): ?>
                    <div class="location-map-stage" id="locationMapStage">
                        <img src="<?= e($locationMapImage) ?>"
                             alt="Карта локации <?= e((string)($state['location'] ?? '')) ?>"
                             class="location-map-img">

                        <?php foreach ($locationPins as $pin): ?>
                            <button type="button"
                                    class="map-pin-dot"
                                    style="left: <?= e((string)$pin['x_percent']) ?>%; top: <?= e((string)$pin['y_percent']) ?>%;"
                                    data-pin-label="<?= e($pin['label']) ?>"
                                    data-pin-note="<?= e($pin['note']) ?>"
                                    aria-label="<?= e($pin['label'] . ': ' . $pin['note']) ?>"></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="map-pin-inspector mt-2" id="mapPinInspector" aria-live="polite">
                        <strong id="mapPinTitle">Осмотр карты</strong>
                        <span id="mapPinNote" class="ms-2 opacity-75">Наведите курсор на любую точку на карте.</span>
                    </div>
                <?php else: ?>
                    <div class="map-pin-inspector d-flex align-items-center justify-content-between flex-wrap gap-2 py-3">
                        <strong>Карта</strong>
                        <span class="small opacity-75">Изображение карты для этой локации пока не загружено.</span>
                    </div>
                <?php endif; ?>
            </section>
        </footer>
    </div>

    <section class="rpg-quests-panel mt-3" id="rpgQuestsPanel">
        <div class="rpg-quests-head d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="rpg-quests-kicker">ЗАДАНИЯ СЦЕНАРИЯ</div>
                <h2 class="rpg-quests-title mb-0">КВЕСТЫ (<span id="rpgQuestsCount"><?= count($activeQuestsList) ?></span>)</h2>
            </div>
            <button type="button" class="rpg-tiny-btn" id="toggleQuestsExpandBtn" style="<?= count($activeQuestsList) <= 3 ? 'display:none;' : '' ?>">
                Показать все
            </button>
        </div>
        <div class="rpg-quests-list mt-2" id="rpgQuestsList">
            <?php foreach ($activeQuestsList as $qIdx => $qItem): ?>
                <div class="rpg-quest-card <?= ($qIdx >= 3) ? 'is-hidden-quest' : '' ?>">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <strong class="rpg-quest-name"><?= e((string)$qItem['title']) ?></strong>
                        <span class="rpg-quest-status"><?= e((string)($qItem['status'] ?? 'Активен')) ?></span>
                    </div>
                    <?php if (!empty($qItem['description'])): ?>
                        <div class="rpg-quest-desc"><?= e((string)$qItem['description']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="rpg-modal-backdrop" id="rpgInventoryModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="rpgInvTitle">
    <div class="rpg-modal-card">
        <div class="rpg-modal-head">
            <div>
                <div class="rpg-modal-kicker">СУМКА ИСКАТЕЛЯ</div>
                <h2 class="rpg-modal-title" id="rpgInvTitle">ИНВЕНТАРЬ</h2>
            </div>
            <button type="button" class="rpg-modal-close" id="closeInventoryBtn" aria-label="Закрыть">&times;</button>
        </div>

        <div class="rpg-modal-body" id="rpgInventoryModalBody">
            <?php if (empty($inventoryItems)): ?>
                <p class="mb-0" style="color: #483f4f;">
                    В сумке пока пусто. Находите предметы в приключениях.
                </p>
            <?php else: ?>
                <ul class="rpg-inv-list">
                    <?php foreach ($inventoryItems as $item): ?>
                        <?php $itemIcon = pqResolveImagePath((string)($item['icon_url'] ?? '')); ?>
                        <li class="rpg-inv-item d-flex align-items-start gap-3">
                            <div class="rpg-item-thumb">
                                <?php if ($itemIcon !== ''): ?>
                                    <img src="<?= e($itemIcon) ?>" alt="<?= e((string)$item['name']) ?>">
                                <?php else: ?>
                                    <span><?= e(mb_substr((string)$item['name'], 0, 1)) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <strong><?= e((string)$item['name']) ?></strong>
                                    <span class="rpg-inv-qty">×<?= (int)$item['qty'] ?></span>
                                </div>
                                <div class="rpg-inv-meta"><?= e((string)$item['item_type']) ?></div>
                                <?php if (!empty($item['description'])): ?>
                                    <div class="rpg-inv-desc"><?= e((string)$item['description']) ?></div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="rpg-modal-backdrop" id="rpgUseItemModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="rpgUseTitle">
    <div class="rpg-modal-card">
        <div class="rpg-modal-head">
            <div>
                <div class="rpg-modal-kicker">ДЕЙСТВИЕ ИЗ СУМКИ</div>
                <h2 class="rpg-modal-title" id="rpgUseTitle">ВЫБОР ПРЕДМЕТА</h2>
            </div>
            <button type="button" class="rpg-modal-close" id="closeUseItemBtn" aria-label="Закрыть">&times;</button>
        </div>

        <div class="rpg-modal-body" id="rpgUseItemModalBody">
            <?php if (empty($inventoryItems)): ?>
                <p class="mb-0" style="color: #483f4f;">Нет доступных предметов для использования.</p>
            <?php else: ?>
                <div class="d-grid gap-2">
                    <?php foreach ($inventoryItems as $item): ?>
                        <?php $itemIcon = pqResolveImagePath((string)($item['icon_url'] ?? '')); ?>
                        <form method="POST" action="play.php?scenario_id=<?= $scenarioId ?>" class="rpg-use-item-form">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['play_csrf']) ?>">
                            <input type="hidden" name="scenario_id" value="<?= $scenarioId ?>">
                            <input type="hidden" name="action" value="use_item">
                            <input type="hidden" name="item_id" value="<?= (int)$item['item_id'] ?>">
                            <button type="submit" class="rpg-use-pick-btn w-100 text-start">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rpg-item-thumb rpg-item-thumb--sm">
                                        <?php if ($itemIcon !== ''): ?>
                                            <img src="<?= e($itemIcon) ?>" alt="<?= e((string)$item['name']) ?>">
                                        <?php else: ?>
                                            <span><?= e(mb_substr((string)$item['name'], 0, 1)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <strong><?= e((string)$item['name']) ?></strong>
                                        <div class="small" style="color: #5a5160;"><?= e((string)$item['description']) ?></div>
                                    </div>
                                </div>
                                <span class="rpg-inv-qty">×<?= (int)$item['qty'] ?></span>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const feed = document.getElementById('rpgChatFeed');
    const choicesList = document.getElementById('rpgChoicesList');
    const choicesLabel = document.getElementById('rpgChoicesLabel');
    const stageFrame = document.querySelector('.rpg-stage-frame');
    const csrfInput = document.querySelector('#rpgResetForm input[name="csrf_token"]');
    const csrfToken = csrfInput ? csrfInput.value : '';
    const scenarioId = <?= $scenarioId ?>;

    let inventoryData = <?= json_encode($inventoryItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let isBusy = false;
    let questsExpanded = false;

    function scrollFeedBottom() {
        if (feed) {
            feed.scrollTop = feed.scrollHeight;
        }
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    function dimAllMessages() {
        if (!feed) return;
        feed.querySelectorAll('.rpg-msg-row').forEach((row) => {
            row.classList.add('is-dimmed');
        });
    }

    function typeElementText(el, fullText, speedMs = 20) {
        return new Promise((resolve) => {
            if (!el) return resolve();
            el.textContent = '';
            el.classList.add('is-typing');
            let idx = 0;

            function tick() {
                if (idx < fullText.length) {
                    el.textContent += fullText.charAt(idx);
                    idx++;
                    scrollFeedBottom();
                    setTimeout(tick, speedMs);
                } else {
                    el.classList.remove('is-typing');
                    scrollFeedBottom();
                    resolve();
                }
            }

            tick();
        });
    }

    function appendMessageBubble(msg) {
        if (!feed) return null;
        const isRight = msg.side === 'right';
        const row = document.createElement('div');
        row.className = 'rpg-msg-row ' + (isRight ? 'rpg-msg-row--right' : 'rpg-msg-row--left');

        const badgeHtml = msg.avatar
            ? '<img src="' + escapeHtml(msg.avatar) + '" alt="' + escapeHtml(msg.speaker) + '">'
            : escapeHtml(msg.initial || '?');

        const subHtml = msg.subtext
            ? '<div class="rpg-bubble-sub">' + escapeHtml(msg.subtext) + '</div>'
            : '';

        if (!isRight) {
            row.innerHTML =
                '<div class="rpg-msg-badge" title="' + escapeHtml(msg.speaker) + '">' + badgeHtml + '</div>' +
                '<article class="rpg-bubble rpg-bubble--left">' +
                    '<div class="rpg-bubble-main"></div>' +
                    subHtml +
                '</article>';
        } else {
            row.innerHTML =
                '<article class="rpg-bubble rpg-bubble--right">' +
                    '<div class="rpg-bubble-main"></div>' +
                    subHtml +
                '</article>' +
                '<div class="rpg-msg-badge rpg-msg-badge--player" title="' + escapeHtml(msg.speaker) + '">' + badgeHtml + '</div>';
        }

        feed.appendChild(row);
        scrollFeedBottom();
        return row.querySelector('.rpg-bubble-main');
    }

    function showDeltaPop(elId, delta, suffix = '') {
        const pop = document.getElementById(elId);
        if (!pop || !delta) return;
        const sign = delta > 0 ? '+' : '';
        pop.textContent = sign + delta + suffix;
        pop.classList.remove('is-pop-neg', 'is-pop-pos', 'is-pop-active');
        void pop.offsetWidth;
        pop.classList.add(delta < 0 ? 'is-pop-neg' : 'is-pop-pos', 'is-pop-active');
        setTimeout(() => {
            pop.classList.remove('is-pop-active');
        }, 1100);
    }

    function applyStatsAndDeltas(stats, deltas) {
        if (!stats) return;
        const hpBar = document.getElementById('rpgHpBar');
        const hpText = document.getElementById('rpgHpText');
        const goldText = document.getElementById('rpgGoldText');
        const expText = document.getElementById('rpgExpText');

        if (hpBar) hpBar.style.width = (stats.hp_percent ?? 100) + '%';
        if (hpText) hpText.textContent = stats.hp + '/' + stats.max_hp;
        if (goldText) goldText.textContent = stats.gold;
        if (expText) expText.textContent = stats.exp;

        if (deltas) {
            showDeltaPop('rpgHpPop', deltas.hp, ' HP');
            showDeltaPop('rpgGoldPop', deltas.gold);
            showDeltaPop('rpgExpPop', deltas.exp, ' EXP');
        }
    }

    function updateStageHeader(stage) {
        if (!stage) return;
        const kicker = document.getElementById('rpgStageKicker');
        const leftName = document.getElementById('rpgLeftName');
        const leftPort = document.getElementById('rpgLeftPortrait');

        if (kicker && stage.subtitle_top) kicker.textContent = stage.subtitle_top;
        if (leftName && stage.left_name) leftName.textContent = stage.left_name;
        if (leftPort) {
            leftPort.innerHTML = stage.left_avatar
                ? '<img src="' + escapeHtml(stage.left_avatar) + '" alt="' + escapeHtml(stage.left_name) + '" class="rpg-stage-avatar-img">'
                : '<span class="rpg-monogram">' + escapeHtml(stage.left_initial || '?') + '</span>';
        }
    }

    function renderChoices(choices, isOver = false) {
        if (!choicesList) return;
        if (stageFrame) {
            stageFrame.classList.toggle('is-game-over', Boolean(isOver));
        }
        if (choicesLabel) {
            choicesLabel.textContent = isOver ? 'ИГРА ОКОНЧЕНА' : 'ВАШ ХОД';
        }
        choicesList.innerHTML = '';
        (choices || []).forEach((ch) => {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'play.php?scenario_id=' + scenarioId;
            form.className = 'rpg-choice-form';
            form.innerHTML =
                '<input type="hidden" name="csrf_token" value="' + escapeHtml(csrfToken) + '">' +
                '<input type="hidden" name="scenario_id" value="' + scenarioId + '">' +
                '<input type="hidden" name="action" value="choose">' +
                '<input type="hidden" name="choice_id" value="' + escapeHtml(ch.id) + '">' +
                '<button type="submit" class="rpg-choice-btn w-100 text-start">' +
                    '<span>' + escapeHtml(ch.label) + '</span>' +
                    '<span class="rpg-choice-arrow">&gt;</span>' +
                '</button>';
            choicesList.appendChild(form);
        });
    }

    function showQuestToast(toastData) {
        const toast = document.getElementById('rpgQuestToast');
        const tTitle = document.getElementById('rpgQuestToastTitle');
        const tDesc = document.getElementById('rpgQuestToastDesc');
        if (!toast || !toastData || !toastData.title) return;

        if (tTitle) tTitle.textContent = toastData.title;
        if (tDesc) tDesc.textContent = toastData.description || '';

        toast.classList.remove('is-visible');
        void toast.offsetWidth;
        toast.classList.add('is-visible');
        setTimeout(() => {
            toast.classList.remove('is-visible');
        }, 3400);
    }

    function renderQuestsList(quests) {
        const listEl = document.getElementById('rpgQuestsList');
        const countEl = document.getElementById('rpgQuestsCount');
        const expandBtn = document.getElementById('toggleQuestsExpandBtn');
        if (!listEl) return;

        const items = Array.isArray(quests) ? quests : [];
        if (countEl) countEl.textContent = String(items.length);

        listEl.innerHTML = '';
        items.forEach((q, idx) => {
            const card = document.createElement('div');
            const hiddenByDefault = (!questsExpanded && idx >= 3);
            card.className = 'rpg-quest-card' + (hiddenByDefault ? ' is-hidden-quest' : '');
            card.innerHTML =
                '<div class="d-flex align-items-center justify-content-between gap-2">' +
                    '<strong class="rpg-quest-name">' + escapeHtml(q.title) + '</strong>' +
                    '<span class="rpg-quest-status">' + escapeHtml(q.status || 'Активен') + '</span>' +
                '</div>' +
                (q.description ? '<div class="rpg-quest-desc">' + escapeHtml(q.description) + '</div>' : '');
            listEl.appendChild(card);
        });

        if (expandBtn) {
            expandBtn.style.display = items.length > 3 ? 'inline-block' : 'none';
            expandBtn.textContent = questsExpanded ? 'Свернуть' : 'Показать все';
        }
    }

    function renderItemThumbHtml(it, small = false) {
        const cls = small ? 'rpg-item-thumb rpg-item-thumb--sm' : 'rpg-item-thumb';
        const fallback = escapeHtml((it.name || '?').charAt(0));
        if (it.icon_url) {
            return '<div class="' + cls + '"><img src="' + escapeHtml(it.icon_url) + '" alt="' + escapeHtml(it.name) + '"></div>';
        }
        return '<div class="' + cls + '"><span>' + fallback + '</span></div>';
    }

    function rebuildInventoryModals(items) {
        inventoryData = Array.isArray(items) ? items : [];
        const cntEl = document.getElementById('rpgInvCount');
        if (cntEl) cntEl.textContent = String(inventoryData.length);

        const invBody = document.getElementById('rpgInventoryModalBody');
        if (invBody) {
            if (!inventoryData.length) {
                invBody.innerHTML = '<p class="mb-0" style="color: #483f4f;">В сумке пока пусто.</p>';
            } else {
                invBody.innerHTML = '<ul class="rpg-inv-list">' + inventoryData.map((it) =>
                    '<li class="rpg-inv-item d-flex align-items-start gap-3">' +
                        renderItemThumbHtml(it, false) +
                        '<div class="flex-grow-1">' +
                            '<div class="d-flex align-items-center justify-content-between gap-2">' +
                                '<strong>' + escapeHtml(it.name) + '</strong>' +
                                '<span class="rpg-inv-qty">×' + Number(it.qty || 1) + '</span>' +
                            '</div>' +
                            '<div class="rpg-inv-meta">' + escapeHtml(it.item_type || 'предмет') + '</div>' +
                            (it.description ? '<div class="rpg-inv-desc">' + escapeHtml(it.description) + '</div>' : '') +
                        '</div>' +
                    '</li>'
                ).join('') + '</ul>';
            }
        }

        const useBody = document.getElementById('rpgUseItemModalBody');
        if (useBody) {
            if (!inventoryData.length) {
                useBody.innerHTML = '<p class="mb-0" style="color: #483f4f;">Нет доступных предметов для использования.</p>';
            } else {
                useBody.innerHTML = '<div class="d-grid gap-2">' + inventoryData.map((it) =>
                    '<form method="POST" action="play.php?scenario_id=' + scenarioId + '" class="rpg-use-item-form">' +
                        '<input type="hidden" name="csrf_token" value="' + escapeHtml(csrfToken) + '">' +
                        '<input type="hidden" name="scenario_id" value="' + scenarioId + '">' +
                        '<input type="hidden" name="action" value="use_item">' +
                        '<input type="hidden" name="item_id" value="' + Number(it.item_id) + '">' +
                        '<button type="submit" class="rpg-use-pick-btn w-100 text-start">' +
                            '<div class="d-flex align-items-center gap-3">' +
                                renderItemThumbHtml(it, true) +
                                '<div>' +
                                    '<strong>' + escapeHtml(it.name) + '</strong>' +
                                    (it.description ? '<div class="small" style="color: #5a5160;">' + escapeHtml(it.description) + '</div>' : '') +
                                '</div>' +
                            '</div>' +
                            '<span class="rpg-inv-qty">×' + Number(it.qty || 1) + '</span>' +
                        '</button>' +
                    '</form>'
                ).join('') + '</div>';
            }
        }
    }

    function setChoicesDisabled(disabled) {
        if (!choicesList) return;
        choicesList.querySelectorAll('button').forEach((btn) => {
            btn.disabled = disabled;
        });
    }

    const initialTypeTarget = feed ? feed.querySelector('[data-typewriter="1"]') : null;
    if (initialTypeTarget) {
        isBusy = true;
        setChoicesDisabled(true);
        typeElementText(initialTypeTarget, initialTypeTarget.getAttribute('data-full-text') || '').then(() => {
            isBusy = false;
            setChoicesDisabled(false);
        });
    } else {
        scrollFeedBottom();
    }

    async function handleChoiceOrUseSubmit(form) {
        if (isBusy) return;
        isBusy = true;
        setChoicesDisabled(true);

        try {
            const formData = new FormData(form);
            const resp = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'fetch',
                    'Accept': 'application/json'
                }
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                form.submit();
                return;
            }
            if (data.reloaded) {
                window.location.reload();
                return;
            }

            if (data.player_msg) {
                dimAllMessages();
                const pEl = appendMessageBubble(data.player_msg);
                await typeElementText(pEl, data.player_msg.text, 18);
            }

            applyStatsAndDeltas(data.stats, data.deltas);
            updateStageHeader(data.stage);

            if (Array.isArray(data.inventory_items)) {
                rebuildInventoryModals(data.inventory_items);
            }
            if (Array.isArray(data.active_quests)) {
                renderQuestsList(data.active_quests);
            }
            if (data.quest_toast) {
                showQuestToast(data.quest_toast);
            }

            const npcList = data.npc_msgs || [];
            for (let i = 0; i < npcList.length; i++) {
                dimAllMessages();
                const nMsg = npcList[i];
                const nEl = appendMessageBubble(nMsg);
                if (nMsg.animate) {
                    await typeElementText(nEl, nMsg.text, 22);
                } else if (nEl) {
                    nEl.textContent = nMsg.text || '';
                }
            }

            if (Array.isArray(data.choices)) {
                renderChoices(data.choices, Boolean(data.is_game_over));
            } else if (data.is_game_over) {
                renderChoices([{
                    id: 'game_over_restart',
                    label: 'Начать сначала (восстановить HP и прогресс)'
                }], true);
            }
        } catch (err) {
            console.error(err);
            form.submit();
        } finally {
            isBusy = false;
            setChoicesDisabled(false);
        }
    }

    if (choicesList) {
        choicesList.addEventListener('submit', function (e) {
            const form = e.target.closest('.rpg-choice-form');
            if (!form) return;
            e.preventDefault();
            handleChoiceOrUseSubmit(form);
        });
    }

    const useItemModal = document.getElementById('rpgUseItemModal');
    const openUseBtn = document.getElementById('openUseItemBtn');
    const closeUseBtn = document.getElementById('closeUseItemBtn');

    function openUseModal() {
        if (!useItemModal) return;
        useItemModal.classList.add('is-open');
        useItemModal.setAttribute('aria-hidden', 'false');
    }

    function closeUseModal() {
        if (!useItemModal) return;
        useItemModal.classList.remove('is-open');
        useItemModal.setAttribute('aria-hidden', 'true');
    }

    if (openUseBtn) openUseBtn.addEventListener('click', openUseModal);
    if (closeUseBtn) closeUseBtn.addEventListener('click', closeUseModal);
    if (useItemModal) {
        useItemModal.addEventListener('click', function (e) {
            if (e.target === useItemModal) closeUseModal();
        });
        useItemModal.addEventListener('submit', function (e) {
            const form = e.target.closest('.rpg-use-item-form');
            if (!form) return;
            e.preventDefault();
            closeUseModal();
            handleChoiceOrUseSubmit(form);
        });
    }

    const invModal = document.getElementById('rpgInventoryModal');
    const openInvBtn = document.getElementById('openInventoryBtn');
    const closeInvBtn = document.getElementById('closeInventoryBtn');

    function openInvModal() {
        if (!invModal) return;
        invModal.classList.add('is-open');
        invModal.setAttribute('aria-hidden', 'false');
    }

    function closeInvModal() {
        if (!invModal) return;
        invModal.classList.remove('is-open');
        invModal.setAttribute('aria-hidden', 'true');
    }

    if (openInvBtn) openInvBtn.addEventListener('click', openInvModal);
    if (closeInvBtn) closeInvBtn.addEventListener('click', closeInvModal);
    if (invModal) {
        invModal.addEventListener('click', function (e) {
            if (e.target === invModal) closeInvModal();
        });
    }

    const toggleQuestsBtn = document.getElementById('toggleQuestsExpandBtn');
    if (toggleQuestsBtn) {
        toggleQuestsBtn.addEventListener('click', function () {
            questsExpanded = !questsExpanded;
            const cards = document.querySelectorAll('#rpgQuestsList .rpg-quest-card');
            cards.forEach((card, idx) => {
                card.classList.toggle('is-hidden-quest', !questsExpanded && idx >= 3);
            });
            toggleQuestsBtn.textContent = questsExpanded ? 'Свернуть' : 'Показать все';
        });
    }

    const mapStage = document.getElementById('locationMapStage');
    const mapPinTitle = document.getElementById('mapPinTitle');
    const mapPinNote = document.getElementById('mapPinNote');
    if (mapStage && mapPinTitle && mapPinNote) {
        const defaultPinTitle = 'Осмотр карты';
        const defaultPinNote = 'Наведите курсор на любую точку на карте.';
        const pinDots = Array.from(mapStage.querySelectorAll('.map-pin-dot'));

        function highlightPin(dot) {
            pinDots.forEach((d) => d.classList.toggle('is-active', d === dot));
            mapPinTitle.textContent = dot.getAttribute('data-pin-label') || defaultPinTitle;
            mapPinNote.textContent = dot.getAttribute('data-pin-note') || '';
        }

        function clearPinHighlight() {
            pinDots.forEach((d) => d.classList.remove('is-active'));
            mapPinTitle.textContent = defaultPinTitle;
            mapPinNote.textContent = defaultPinNote;
        }

        pinDots.forEach((dot) => {
            dot.addEventListener('mouseenter', () => highlightPin(dot));
            dot.addEventListener('focus', () => highlightPin(dot));
            dot.addEventListener('mouseleave', clearPinHighlight);
            dot.addEventListener('blur', clearPinHighlight);
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeInvModal();
            closeUseModal();
        }
    });
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';