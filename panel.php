<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/config.php';

if (!function_exists('e')) {
    function e(string|int|float|null $val): string {
        return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('safeUrl')) {
    function safeUrl(?string $url): string {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }
        $lower = strtolower($url);
        if (
            str_starts_with($lower, 'javascript:') ||
            str_starts_with($lower, 'data:') ||
            str_starts_with($lower, 'vbscript:')
        ) {
            return '';
        }
        return $url;
    }
}

function pqTableHasColumn(PDO $pdo, string $table, string $column): bool {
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

function pqEnsureScenarioSchema(PDO $pdo): void {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `scenario_npcs` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `scenario_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(80) NOT NULL,
            `avatar_url` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_scenario_npcs_scenario` (`scenario_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `dialogue_choices` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `scenario_id` INT UNSIGNED NOT NULL,
            `dialogue_id` INT UNSIGNED NOT NULL,
            `node_key` VARCHAR(64) NOT NULL,
            `label` VARCHAR(255) NOT NULL,
            `next_node_key` VARCHAR(64) NOT NULL DEFAULT \'__NEXT__\',
            `hp_delta` INT NOT NULL DEFAULT 0,
            `gold_delta` INT NOT NULL DEFAULT 0,
            `exp_delta` INT NOT NULL DEFAULT 0,
            `sort_order` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `idx_choices_dialogue` (`dialogue_id`),
            KEY `idx_choices_scenario` (`scenario_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    if (!pqTableHasColumn($pdo, 'dialogues', 'sort_order')) {
        $pdo->exec('ALTER TABLE `dialogues` ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0');
        $pdo->exec('UPDATE `dialogues` SET `sort_order` = `id` WHERE `sort_order` = 0');
    }

    if (!pqTableHasColumn($pdo, 'feedback_messages', 'user_id')) {
        $pdo->exec('ALTER TABLE `feedback_messages` ADD COLUMN `user_id` INT UNSIGNED DEFAULT NULL');
    }
    if (!pqTableHasColumn($pdo, 'feedback_messages', 'admin_reply')) {
        $pdo->exec('ALTER TABLE `feedback_messages` ADD COLUMN `admin_reply` TEXT DEFAULT NULL');
    }
    if (!pqTableHasColumn($pdo, 'feedback_messages', 'replied_at')) {
        $pdo->exec('ALTER TABLE `feedback_messages` ADD COLUMN `replied_at` TIMESTAMP NULL DEFAULT NULL');
    }
    if (!pqTableHasColumn($pdo, 'feedback_messages', 'replied_by')) {
        $pdo->exec('ALTER TABLE `feedback_messages` ADD COLUMN `replied_by` VARCHAR(80) DEFAULT NULL');
    }
}

if (empty($_SESSION['user']['id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['panel_csrf'])) {
    $_SESSION['panel_csrf'] = bin2hex(random_bytes(32));
}

$currentUserId = (int)$_SESSION['user']['id'];
$errors = [];
$successMessages = [];

$allowedTabsByRole = [
    'gm'    => ['scenarios', 'world'],
    'admin' => ['scenarios', 'world', 'users', 'assets', 'items', 'db'],
];

$requestedTab = (string)($_GET['tab'] ?? '');
$editScenarioId = isset($_GET['edit_scenario']) ? (int)$_GET['edit_scenario'] : 0;
$editDialogueId = isset($_GET['edit_dialogue']) ? (int)$_GET['edit_dialogue'] : 0;
$editItemId = isset($_GET['edit_item']) ? (int)$_GET['edit_item'] : 0;
$dbTable = (string)($_GET['db_table'] ?? 'balance_settings');
$inspectUserId = isset($_GET['inspect_user']) ? (int)$_GET['inspect_user'] : 0;

$isAjaxRequest = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'fetch'
) || (
    isset($_SERVER['HTTP_ACCEPT'])
    && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json')
);

try {
    $pdo = getPDO();

    $meStmt = $pdo->prepare('SELECT id, login, email, role, is_banned FROM users WHERE id = :id LIMIT 1');
    $meStmt->execute([':id' => $currentUserId]);
    $me = $meStmt->fetch();

    if (!$me || (int)$me['is_banned'] === 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $role = (string)$me['role'];
    $_SESSION['user']['role'] = $role;

    if (!isset($allowedTabsByRole[$role])) {
        http_response_code(403);
        $pageTitle = 'Доступ запрещён — PixelQuest';
        require_once __DIR__ . '/includes/header.php';
        ?>
        <section class="py-4">
            <div class="parchment-box text-center py-4">
                <span class="auth-kicker">ЗАКРЫТЫЙ АРХИВ</span>
                <h1 class="auth-title mb-2">ДОСТУП ЗАПРЕЩЁН</h1>
                <p class="parchment-text mb-3">
                    Эта страница доступна только пользователям с ролями <strong>Гейм-мастер</strong> или <strong>Администратор</strong>.
                </p>
                <a href="index.php" class="btn-gold-cta">
                    <span>НА ГЛАВНУЮ</span>
                    <span class="arrow">&gt;</span>
                </a>
            </div>
        </section>
        <?php
        require_once __DIR__ . '/includes/footer.php';
        exit;
    }

    $isAdmin = ($role === 'admin');
    $allowedTabs = $allowedTabsByRole[$role];
    $activeTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : $allowedTabs[0];

    try {
        pqEnsureScenarioSchema($pdo);
    } catch (Throwable $schemaErr) {
        error_log('Panel schema ensure error: ' . $schemaErr->getMessage());
        if ($isAdmin) {
            $errors[] = 'Автообновление схемы: ' . $schemaErr->getMessage();
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = (string)($_POST['csrf_token'] ?? '');
        $action = (string)($_POST['action'] ?? '');

        if (!hash_equals($_SESSION['panel_csrf'], $csrf)) {
            if ($isAjaxRequest) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Недействительный токен CSRF.']);
                exit;
            }
            $errors[] = 'Недействительный токен безопасности. Обновите страницу.';
        } else {
            // AJAX-сохранение нового порядка реплик после перетаскивания мышкой
            if ($action === 'reorder_dialogues') {
                $scenarioId = (int)($_POST['scenario_id'] ?? 0);
                $rawOrder = (string)($_POST['ordered_ids'] ?? '');
                $ids = array_values(array_filter(array_map('intval', explode(',', $rawOrder)), static fn(int $v): bool => $v > 0));

                if ($scenarioId > 0 && !empty($ids)) {
                    $pdo->beginTransaction();
                    try {
                        $updOrder = $pdo->prepare(
                            'UPDATE dialogues SET sort_order = :ord WHERE id = :id AND scenario_id = :sid'
                        );
                        foreach ($ids as $pos => $dId) {
                            $updOrder->execute([
                                ':ord' => ($pos + 1) * 10,
                                ':id'  => $dId,
                                ':sid' => $scenarioId,
                            ]);
                        }
                        $pdo->commit();
                    } catch (Throwable $txErr) {
                        $pdo->rollBack();
                        throw $txErr;
                    }
                }

                if ($isAjaxRequest) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true]);
                    exit;
                }
            }

            // 1. Создание / обновление сценария + начальный список NPC при создании
            if ($action === 'save_scenario') {
                $activeTab = 'scenarios';
                $scenarioId = isset($_POST['scenario_id']) ? (int)$_POST['scenario_id'] : 0;
                $title = trim((string)($_POST['title'] ?? ''));
                $genre = trim((string)($_POST['genre'] ?? 'Фэнтези'));
                $difficulty = trim((string)($_POST['difficulty'] ?? 'Средняя'));
                $description = trim((string)($_POST['description'] ?? ''));

                $draftNpcNames = $_POST['draft_npc_name'] ?? [];
                $draftNpcAvatars = $_POST['draft_npc_avatar'] ?? [];

                if ($title === '' || mb_strlen($title) > 160) {
                    $errors[] = 'Название сценария обязательно (до 160 символов).';
                }
                if ($genre === '') {
                    $genre = 'Фэнтези';
                }
                if ($difficulty === '') {
                    $difficulty = 'Средняя';
                }
                if ($description === '') {
                    $errors[] = 'Добавьте описание сценария.';
                }

                if (empty($errors)) {
                    if ($scenarioId > 0) {
                        $upd = $pdo->prepare(
                            'UPDATE scenarios
                             SET title = :title, genre = :genre, difficulty = :difficulty, description = :description
                             WHERE id = :id'
                        );
                        $upd->execute([
                            ':title'       => $title,
                            ':genre'       => mb_substr($genre, 0, 80),
                            ':difficulty'  => mb_substr($difficulty, 0, 40),
                            ':description' => $description,
                            ':id'          => $scenarioId,
                        ]);
                        $editScenarioId = $scenarioId;
                        $successMessages[] = 'Сценарий «' . $title . '» обновлён.';
                    } else {
                        $ins = $pdo->prepare(
                            'INSERT INTO scenarios (title, genre, difficulty, description)
                             VALUES (:title, :genre, :difficulty, :description)'
                        );
                        $ins->execute([
                            ':title'       => $title,
                            ':genre'       => mb_substr($genre, 0, 80),
                            ':difficulty'  => mb_substr($difficulty, 0, 40),
                            ':description' => $description,
                        ]);
                        $newScenarioId = (int)$pdo->lastInsertId();

                        if (is_array($draftNpcNames)) {
                            $insNpc = $pdo->prepare(
                                'INSERT INTO scenario_npcs (scenario_id, name, avatar_url)
                                 VALUES (:sid, :name, :avatar)'
                            );
                            foreach ($draftNpcNames as $idx => $rawNpcName) {
                                $cleanNpcName = trim((string)$rawNpcName);
                                if ($cleanNpcName === '') {
                                    continue;
                                }
                                $rawAvt = is_array($draftNpcAvatars) ? trim((string)($draftNpcAvatars[$idx] ?? '')) : '';
                                $safeAvt = $rawAvt !== '' ? safeUrl(mb_substr($rawAvt, 0, 255)) : '';
                                $insNpc->execute([
                                    ':sid'    => $newScenarioId,
                                    ':name'   => mb_substr($cleanNpcName, 0, 80),
                                    ':avatar' => $safeAvt !== '' ? $safeAvt : null,
                                ]);
                            }
                        }

                        $editScenarioId = $newScenarioId;
                        $successMessages[] = 'Новый сценарий «' . $title . '» создан.';
                    }
                }
            }

            // 1.1. Добавить NPC в открытый сценарий
            if ($action === 'add_scenario_npc') {
                $activeTab = 'scenarios';
                $scenarioId = (int)($_POST['scenario_id'] ?? 0);
                $editScenarioId = $scenarioId;
                $npcName = trim((string)($_POST['npc_name'] ?? ''));
                $npcAvatar = trim((string)($_POST['npc_avatar'] ?? ''));

                if ($scenarioId <= 0 || $npcName === '') {
                    $errors[] = 'Укажите имя NPC для добавления в сценарий.';
                } else {
                    $safeAvt = $npcAvatar !== '' ? safeUrl(mb_substr($npcAvatar, 0, 255)) : '';
                    $insNpc = $pdo->prepare(
                        'INSERT INTO scenario_npcs (scenario_id, name, avatar_url)
                         VALUES (:sid, :name, :avatar)'
                    );
                    $insNpc->execute([
                        ':sid'    => $scenarioId,
                        ':name'   => mb_substr($npcName, 0, 80),
                        ':avatar' => $safeAvt !== '' ? $safeAvt : null,
                    ]);
                    $successMessages[] = 'Персонаж «' . $npcName . '» добавлен в список сценария.';
                }
            }

            // 1.2. Удалить NPC из сценария
            if ($action === 'delete_scenario_npc') {
                $activeTab = 'scenarios';
                $scenarioId = (int)($_POST['scenario_id'] ?? 0);
                $npcId = (int)($_POST['npc_id'] ?? 0);
                $editScenarioId = $scenarioId;
                if ($npcId > 0 && $scenarioId > 0) {
                    $pdo->prepare('DELETE FROM scenario_npcs WHERE id = :id AND scenario_id = :sid')
                        ->execute([':id' => $npcId, ':sid' => $scenarioId]);
                    $successMessages[] = 'Персонаж удалён из списка сценария.';
                }
            }

            // 2. Удаление сценария
            if ($action === 'delete_scenario') {
                $activeTab = 'scenarios';
                $scenarioId = isset($_POST['scenario_id']) ? (int)$_POST['scenario_id'] : 0;
                if ($scenarioId > 0) {
                    $pdo->prepare('DELETE FROM dialogue_choices WHERE scenario_id = :id')->execute([':id' => $scenarioId]);
                    $pdo->prepare('DELETE FROM dialogues WHERE scenario_id = :id')->execute([':id' => $scenarioId]);
                    $pdo->prepare('DELETE FROM scenario_npcs WHERE scenario_id = :id')->execute([':id' => $scenarioId]);
                    $pdo->prepare('DELETE FROM scenarios WHERE id = :id')->execute([':id' => $scenarioId]);
                    if ($editScenarioId === $scenarioId) {
                        $editScenarioId = 0;
                    }
                    $successMessages[] = 'Сценарий #' . $scenarioId . ' удалён.';
                }
            }

            // 3. Добавление / редактирование реплики + её списков ответов и переходов
            if ($action === 'save_dialogue') {
                $activeTab = 'scenarios';
                $dialogueId = isset($_POST['dialogue_id']) ? (int)$_POST['dialogue_id'] : 0;
                $scenarioId = (int)($_POST['scenario_id'] ?? 0);
                $editScenarioId = $scenarioId;
                $locationId = isset($_POST['location_id']) && $_POST['location_id'] !== '' ? (int)$_POST['location_id'] : null;
                $nodeKey = trim((string)($_POST['node_key'] ?? ''));
                $subtitleTop = trim((string)($_POST['subtitle_top'] ?? 'ДИАЛОГ'));
                $speaker = trim((string)($_POST['speaker'] ?? 'ПОВЕСТВОВАТЕЛЬ'));
                $speakerAvatar = trim((string)($_POST['speaker_avatar'] ?? ''));
                $side = ((string)($_POST['side'] ?? 'left') === 'right') ? 'right' : 'left';
                $text = trim((string)($_POST['text'] ?? ''));
                $subtext = trim((string)($_POST['subtext'] ?? ''));
                $isStart = !empty($_POST['is_start']) ? 1 : 0;

                $choiceLabels = $_POST['choice_label'] ?? [];
                $choiceNextKeys = $_POST['choice_next_key'] ?? [];

                if ($scenarioId <= 0 || $text === '') {
                    $errors[] = 'Выберите сценарий и введите текст реплики.';
                } else {
                    if ($nodeKey === '') {
                        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM dialogues WHERE scenario_id = :sid');
                        $cntStmt->execute([':sid' => $scenarioId]);
                        $existingCnt = (int)$cntStmt->fetchColumn();
                        $nodeKey = ($existingCnt === 0 || $isStart === 1) ? 'start' : ('step_' . ($existingCnt + 1));
                    }

                    $cleanAvatar = $speakerAvatar !== '' ? safeUrl(mb_substr($speakerAvatar, 0, 255)) : '';

                    if ($isStart === 1) {
                        $pdo->prepare('UPDATE dialogues SET is_start = 0 WHERE scenario_id = :sid')->execute([':sid' => $scenarioId]);
                    }

                    $savedDialogueId = 0;

                    if ($dialogueId > 0) {
                        $updDlg = $pdo->prepare(
                            'UPDATE dialogues
                             SET location_id = :location_id,
                                 node_key = :node_key,
                                 subtitle_top = :subtitle_top,
                                 speaker = :speaker,
                                 speaker_avatar = :speaker_avatar,
                                 side = :side,
                                 text = :text,
                                 subtext = :subtext,
                                 is_start = :is_start
                             WHERE id = :id AND scenario_id = :scenario_id'
                        );
                        $updDlg->execute([
                            ':location_id'    => $locationId,
                            ':node_key'       => mb_substr($nodeKey, 0, 64),
                            ':subtitle_top'   => mb_substr($subtitleTop !== '' ? $subtitleTop : 'ДИАЛОГ', 0, 120),
                            ':speaker'        => mb_substr($speaker !== '' ? $speaker : 'ПОВЕСТВОВАТЕЛЬ', 0, 80),
                            ':speaker_avatar' => $cleanAvatar !== '' ? $cleanAvatar : null,
                            ':side'           => $side,
                            ':text'           => $text,
                            ':subtext'        => $subtext !== '' ? mb_substr($subtext, 0, 255) : null,
                            ':is_start'       => $isStart,
                            ':id'             => $dialogueId,
                            ':scenario_id'    => $scenarioId,
                        ]);
                        $savedDialogueId = $dialogueId;
                        $editDialogueId = 0;
                        $successMessages[] = 'Реплика #' . $dialogueId . ' и её ответы обновлены.';
                    } else {
                        $maxOrdStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM dialogues WHERE scenario_id = :sid');
                        $maxOrdStmt->execute([':sid' => $scenarioId]);
                        $nextSortOrder = (int)$maxOrdStmt->fetchColumn() + 10;

                        $sqlDlg =
                            'INSERT INTO dialogues
                                (scenario_id, location_id, node_key, subtitle_top, speaker, speaker_avatar, side, text, subtext, is_start, sort_order)
                             VALUES
                                (:scenario_id, :location_id, :node_key, :subtitle_top, :speaker, :speaker_avatar, :side, :text, :subtext, :is_start, :sort_order)
                             ON DUPLICATE KEY UPDATE
                                id = LAST_INSERT_ID(id),
                                location_id = VALUES(location_id),
                                subtitle_top = VALUES(subtitle_top),
                                speaker = VALUES(speaker),
                                speaker_avatar = VALUES(speaker_avatar),
                                side = VALUES(side),
                                text = VALUES(text),
                                subtext = VALUES(subtext),
                                is_start = VALUES(is_start)';
                        $stmtDlg = $pdo->prepare($sqlDlg);
                        $stmtDlg->execute([
                            ':scenario_id'    => $scenarioId,
                            ':location_id'    => $locationId,
                            ':node_key'       => mb_substr($nodeKey, 0, 64),
                            ':subtitle_top'   => mb_substr($subtitleTop !== '' ? $subtitleTop : 'ДИАЛОГ', 0, 120),
                            ':speaker'        => mb_substr($speaker !== '' ? $speaker : 'ПОВЕСТВОВАТЕЛЬ', 0, 80),
                            ':speaker_avatar' => $cleanAvatar !== '' ? $cleanAvatar : null,
                            ':side'           => $side,
                            ':text'           => $text,
                            ':subtext'        => $subtext !== '' ? mb_substr($subtext, 0, 255) : null,
                            ':is_start'       => $isStart,
                            ':sort_order'     => $nextSortOrder,
                        ]);
                        $savedDialogueId = (int)$pdo->lastInsertId();
                        $successMessages[] = 'Реплика «' . $nodeKey . '» добавлена в сценарий.';
                    }

                    if ($savedDialogueId > 0) {
                        $pdo->prepare('DELETE FROM dialogue_choices WHERE dialogue_id = :did AND scenario_id = :sid')
                            ->execute([':did' => $savedDialogueId, ':sid' => $scenarioId]);

                        if (is_array($choiceLabels)) {
                            $insChoice = $pdo->prepare(
                                'INSERT INTO dialogue_choices
                                    (scenario_id, dialogue_id, node_key, label, next_node_key, sort_order)
                                 VALUES
                                    (:sid, :did, :nkey, :label, :next_key, :ord)'
                            );
                            $cPos = 0;
                            foreach ($choiceLabels as $cIdx => $rawLabel) {
                                $cleanLabel = trim((string)$rawLabel);
                                if ($cleanLabel === '') {
                                    continue;
                                }
                                $rawNext = is_array($choiceNextKeys) ? trim((string)($choiceNextKeys[$cIdx] ?? '__NEXT__')) : '__NEXT__';
                                if ($rawNext === '') {
                                    $rawNext = '__NEXT__';
                                }
                                $insChoice->execute([
                                    ':sid'      => $scenarioId,
                                    ':did'      => $savedDialogueId,
                                    ':nkey'     => mb_substr($nodeKey, 0, 64),
                                    ':label'    => mb_substr($cleanLabel, 0, 255),
                                    ':next_key' => mb_substr($rawNext, 0, 64),
                                    ':ord'      => (++$cPos) * 10,
                                ]);
                            }
                        }
                    }
                }
            }

            // 4. Удаление реплики из сценария
            if ($action === 'delete_dialogue') {
                $activeTab = 'scenarios';
                $dialogueId = isset($_POST['dialogue_id']) ? (int)$_POST['dialogue_id'] : 0;
                $scenarioId = isset($_POST['scenario_id']) ? (int)$_POST['scenario_id'] : 0;
                $editScenarioId = $scenarioId;
                if ($dialogueId > 0) {
                    $pdo->prepare('DELETE FROM dialogue_choices WHERE dialogue_id = :id')->execute([':id' => $dialogueId]);
                    $pdo->prepare('DELETE FROM dialogues WHERE id = :id')->execute([':id' => $dialogueId]);
                    $successMessages[] = 'Реплика #' . $dialogueId . ' удалена.';
                }
            }

            // 5. Добавление локации
            if ($action === 'add_location') {
                $activeTab = 'world';
                $scenarioId = (int)($_POST['scenario_id'] ?? 0);
                $locTitle = trim((string)($_POST['title'] ?? ''));
                $locDesc = trim((string)($_POST['description'] ?? ''));

                if ($scenarioId <= 0 || $locTitle === '') {
                    $errors[] = 'Выберите сценарий и укажите название локации.';
                } else {
                    $insLoc = $pdo->prepare(
                        'INSERT INTO locations (scenario_id, title, description)
                         VALUES (:scenario_id, :title, :description)'
                    );
                    $insLoc->execute([
                        ':scenario_id' => $scenarioId,
                        ':title'       => mb_substr($locTitle, 0, 140),
                        ':description' => $locDesc !== '' ? $locDesc : null,
                    ]);
                    $successMessages[] = 'Локация «' . $locTitle . '» добавлена.';
                }
            }

            // 6. Загрузка / привязка карты локации
            if ($action === 'save_location_map') {
                $activeTab = 'world';
                $locationId = (int)($_POST['location_id'] ?? 0);
                $mapImage = trim((string)($_POST['map_image'] ?? ''));

                if (!empty($_FILES['map_file']) && (int)$_FILES['map_file']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['map_file'];
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file((string)$file['tmp_name']);
                    $extMap = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                    ];
                    if (!is_string($mime) || !isset($extMap[$mime])) {
                        $errors[] = 'Карта локации должна быть в формате JPG, PNG или WEBP.';
                    } elseif ((int)$file['size'] > 5 * 1024 * 1024) {
                        $errors[] = 'Размер карты не должен превышать 5 МБ.';
                    } else {
                        $mapDir = __DIR__ . '/uploads/maps';
                        if (!is_dir($mapDir) && !mkdir($mapDir, 0755, true) && !is_dir($mapDir)) {
                            $errors[] = 'Не удалось создать папку uploads/maps.';
                        } else {
                            $fname = 'map_' . $locationId . '_' . bin2hex(random_bytes(6)) . '.' . $extMap[$mime];
                            if (move_uploaded_file((string)$file['tmp_name'], $mapDir . '/' . $fname)) {
                                $mapImage = 'uploads/maps/' . $fname;
                            } else {
                                $errors[] = 'Не удалось сохранить файл карты.';
                            }
                        }
                    }
                }

                if (empty($errors)) {
                    if ($locationId <= 0) {
                        $errors[] = 'Выберите локацию.';
                    } else {
                        $cleanPath = $mapImage !== '' ? safeUrl(mb_substr($mapImage, 0, 255)) : '';
                        $stmtMap = $pdo->prepare('UPDATE locations SET map_image = :map_image WHERE id = :id');
                        $stmtMap->execute([
                            ':map_image' => $cleanPath !== '' ? $cleanPath : null,
                            ':id'        => $locationId,
                        ]);
                        $successMessages[] = 'Карта локации #' . $locationId . ' обновлена.';
                    }
                }
            }

            // 7. Добавление точки-метки на карту локации
            if ($action === 'add_location_pin') {
                $activeTab = 'world';
                $locationId = (int)($_POST['location_id'] ?? 0);
                $xPercent = (float)str_replace(',', '.', (string)($_POST['x_percent'] ?? '50'));
                $yPercent = (float)str_replace(',', '.', (string)($_POST['y_percent'] ?? '50'));
                $label = trim((string)($_POST['label'] ?? ''));
                $note = trim((string)($_POST['note'] ?? ''));

                $xPercent = max(0.0, min(100.0, round($xPercent, 2)));
                $yPercent = max(0.0, min(100.0, round($yPercent, 2)));

                if ($locationId <= 0 || $label === '' || $note === '') {
                    $errors[] = 'Выберите локацию, укажите название точки и текст при наведении.';
                } else {
                    $stmtPin = $pdo->prepare(
                        'INSERT INTO location_pins (location_id, x_percent, y_percent, label, note)
                         VALUES (:location_id, :x_percent, :y_percent, :label, :note)'
                    );
                    $stmtPin->execute([
                        ':location_id' => $locationId,
                        ':x_percent'   => $xPercent,
                        ':y_percent'   => $yPercent,
                        ':label'       => mb_substr($label, 0, 100),
                        ':note'        => mb_substr($note, 0, 255),
                    ]);
                    $successMessages[] = 'Точка «' . $label . '» добавлена на карту.';
                }
            }

            // 8. Удаление точки-метки
            if ($action === 'delete_location_pin') {
                $activeTab = 'world';
                $pinId = (int)($_POST['pin_id'] ?? 0);
                if ($pinId > 0) {
                    $pdo->prepare('DELETE FROM location_pins WHERE id = :id')->execute([':id' => $pinId]);
                    $successMessages[] = 'Точка #' . $pinId . ' удалена.';
                }
            }

            // Действия только для АДМИНИСТРАТОРА
            $adminOnlyActions = [
                'update_user',
                'save_asset',
                'delete_asset',
                'save_item',
                'delete_item',
                'save_balance',
                'edit_quest',
                'reply_feedback',
                'delete_feedback',
            ];
            if (!$isAdmin && in_array($action, $adminOnlyActions, true)) {
                $errors[] = 'Это действие доступно только пользователю с ролью admin.';
            } elseif ($isAdmin) {
                if ($action === 'update_user') {
                    $activeTab = 'users';
                    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
                    $newRole = (string)($_POST['role'] ?? 'player');
                    $newBanned = !empty($_POST['is_banned']) ? 1 : 0;

                    if (!in_array($newRole, ['player', 'gm', 'admin'], true)) {
                        $errors[] = 'Некорректная роль.';
                    } elseif ($targetUserId === $currentUserId && ($newRole !== 'admin' || $newBanned === 1)) {
                        $errors[] = 'Нельзя снять права admin или заблокировать самого себя.';
                    } else {
                        $uStmt = $pdo->prepare('UPDATE users SET role = :role, is_banned = :is_banned WHERE id = :id');
                        $uStmt->execute([
                            ':role'      => $newRole,
                            ':is_banned' => $newBanned,
                            ':id'        => $targetUserId,
                        ]);
                        $successMessages[] = 'Пользователь #' . $targetUserId . ' обновлён.';
                    }
                }

                if ($action === 'save_asset') {
                    $activeTab = 'assets';
                    $assetTitle = trim((string)($_POST['title'] ?? ''));
                    $assetType = trim((string)($_POST['asset_type'] ?? 'portrait'));
                    $filePath = trim((string)($_POST['file_path'] ?? ''));
                    $npcSelect = trim((string)($_POST['npc_select'] ?? ''));
                    $npcCustom = trim((string)($_POST['npc_custom'] ?? ''));
                    $targetNpc = $npcCustom !== '' ? $npcCustom : $npcSelect;
                    $targetScenarioId = isset($_POST['npc_scenario_id']) && $_POST['npc_scenario_id'] !== ''
                        ? (int)$_POST['npc_scenario_id']
                        : 0;

                    if (!empty($_FILES['asset_file']) && (int)$_FILES['asset_file']['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES['asset_file'];
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file((string)$file['tmp_name']);
                        $extMap = [
                            'image/jpeg' => 'jpg',
                            'image/png'  => 'png',
                            'image/webp' => 'webp',
                            'image/gif'  => 'gif',
                        ];
                        if (!is_string($mime) || !isset($extMap[$mime])) {
                            $errors[] = 'Разрешены только JPG, PNG, WEBP или GIF.';
                        } elseif ((int)$file['size'] > 4 * 1024 * 1024) {
                            $errors[] = 'Файл не должен превышать 4 МБ.';
                        } else {
                            $subFolder = preg_replace('/[^a-z0-9_-]/i', '', $assetType) ?: 'misc';
                            $dir = __DIR__ . '/uploads/assets/' . $subFolder;
                            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                                $errors[] = 'Не удалось создать папку для ассетов.';
                            } else {
                                $fname = 'asset_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
                                if (move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $fname)) {
                                    $filePath = 'uploads/assets/' . $subFolder . '/' . $fname;
                                } else {
                                    $errors[] = 'Не удалось сохранить загруженный файл.';
                                }
                            }
                        }
                    }

                    if (empty($errors)) {
                        $cleanAssetPath = safeUrl(mb_substr($filePath, 0, 255));
                        if ($assetTitle === '' || $cleanAssetPath === '') {
                            $errors[] = 'Укажите название ассета и корректный путь/файл изображения.';
                        } else {
                            $hasNpcCol = pqTableHasColumn($pdo, 'assets', 'npc_name');
                            if ($hasNpcCol) {
                                $insA = $pdo->prepare(
                                    'INSERT INTO assets (title, file_path, asset_type, npc_name)
                                     VALUES (:title, :file_path, :asset_type, :npc_name)'
                                );
                                $insA->execute([
                                    ':title'      => mb_substr($assetTitle, 0, 120),
                                    ':file_path'  => $cleanAssetPath,
                                    ':asset_type' => mb_substr($assetType !== '' ? $assetType : 'portrait', 0, 40),
                                    ':npc_name'   => $targetNpc !== '' ? mb_substr($targetNpc, 0, 80) : null,
                                ]);
                            } else {
                                $insA = $pdo->prepare(
                                    'INSERT INTO assets (title, file_path, asset_type)
                                     VALUES (:title, :file_path, :asset_type)'
                                );
                                $insA->execute([
                                    ':title'      => mb_substr($assetTitle, 0, 120),
                                    ':file_path'  => $cleanAssetPath,
                                    ':asset_type' => mb_substr($assetType !== '' ? $assetType : 'portrait', 0, 40),
                                ]);
                            }

                            $updatedDialogues = 0;
                            if ($targetNpc !== '' && pqTableHasColumn($pdo, 'dialogues', 'speaker_avatar')) {
                                if ($targetScenarioId > 0) {
                                    $updDlg = $pdo->prepare(
                                        'UPDATE dialogues
                                         SET speaker_avatar = :avatar
                                         WHERE LOWER(TRIM(speaker)) = LOWER(TRIM(:speaker)) AND scenario_id = :sid'
                                    );
                                    $updDlg->execute([
                                        ':avatar'  => $cleanAssetPath,
                                        ':speaker' => $targetNpc,
                                        ':sid'     => $targetScenarioId,
                                    ]);
                                } else {
                                    $updDlg = $pdo->prepare(
                                        'UPDATE dialogues
                                         SET speaker_avatar = :avatar
                                         WHERE LOWER(TRIM(speaker)) = LOWER(TRIM(:speaker))'
                                    );
                                    $updDlg->execute([
                                        ':avatar'  => $cleanAssetPath,
                                        ':speaker' => $targetNpc,
                                    ]);
                                }
                                $updatedDialogues = $updDlg->rowCount();
                            }

                            $msgDone = 'Ассет «' . $assetTitle . '» добавлен';
                            if ($targetNpc !== '') {
                                $msgDone .= ' для NPC «' . $targetNpc . '»';
                                if ($updatedDialogues > 0) {
                                    $msgDone .= ' (обновлено реплик: ' . $updatedDialogues . ')';
                                }
                            }
                            $successMessages[] = $msgDone . '.';
                        }
                    }
                }

                if ($action === 'delete_asset') {
                    $activeTab = 'assets';
                    $assetId = (int)($_POST['asset_id'] ?? 0);
                    if ($assetId > 0) {
                        $pdo->prepare('DELETE FROM assets WHERE id = :id')->execute([':id' => $assetId]);
                        $successMessages[] = 'Ассет #' . $assetId . ' удалён.';
                    }
                }

                if ($action === 'save_item') {
                    $activeTab = 'items';
                    $itemId = (int)($_POST['item_id'] ?? 0);
                    $name = trim((string)($_POST['name'] ?? ''));
                    $typeSelect = trim((string)($_POST['type_select'] ?? 'misc'));
                    $typeCustom = trim((string)($_POST['type_custom'] ?? ''));
                    $type = ($typeSelect === '__CUSTOM__') ? $typeCustom : ($typeSelect !== '' ? $typeSelect : $typeCustom);
                    $description = trim((string)($_POST['description'] ?? ''));

                    $isPotionType = in_array(mb_strtolower(trim($type)), ['potion', 'зелье'], true);
                    $rawValue = (isset($_POST['value']) && (string)$_POST['value'] !== '')
                        ? (int)$_POST['value']
                        : (int)($_POST['potion_hp'] ?? 0);
                    $value = $rawValue;

                    if ($name === '' || mb_strlen($name) > 120) {
                        $errors[] = 'Название предмета обязательно (до 120 символов).';
                    } elseif ($type === '' || mb_strlen($type) > 40) {
                        $errors[] = 'Выберите или укажите тип предмета (до 40 символов).';
                    } elseif ($isPotionType && $value <= 0) {
                        $errors[] = 'Для зелья укажите положительное количество HP (больше 0).';
                    } else {
                        if ($itemId > 0) {
                            $updI = $pdo->prepare(
                                'UPDATE items SET name = :name, type = :type, description = :description, value = :value WHERE id = :id'
                            );
                            $updI->execute([
                                ':name'        => $name,
                                ':type'        => mb_substr($type, 0, 40),
                                ':description' => $description !== '' ? $description : null,
                                ':value'       => $value,
                                ':id'          => $itemId,
                            ]);
                            $successMessages[] = 'Предмет «' . $name . '» обновлён.';
                        } else {
                            $insI = $pdo->prepare(
                                'INSERT INTO items (name, type, description, value)
                                 VALUES (:name, :type, :description, :value)'
                            );
                            $insI->execute([
                                ':name'        => $name,
                                ':type'        => mb_substr($type, 0, 40),
                                ':description' => $description !== '' ? $description : null,
                                ':value'       => $value,
                            ]);
                            $successMessages[] = 'Предмет «' . $name . '» добавлен.';
                        }
                    }
                }

                if ($action === 'delete_item') {
                    $activeTab = 'items';
                    $itemId = (int)($_POST['item_id'] ?? 0);
                    if ($itemId > 0) {
                        $pdo->prepare('DELETE FROM items WHERE id = :id')->execute([':id' => $itemId]);
                        $successMessages[] = 'Предмет #' . $itemId . ' удалён.';
                    }
                }

                if ($action === 'save_balance') {
                    $activeTab = 'db';
                    $dbTable = 'balance_settings';
                    $key = trim((string)($_POST['setting_key'] ?? ''));
                    $val = trim((string)($_POST['setting_value'] ?? ''));

                    if ($key === '' || !preg_match('/^[a-z0-9_]{2,80}$/', $key)) {
                        $errors[] = 'Ключ баланса: латиница в нижнем регистре, цифры и _ (2–80 символов).';
                    } else {
                        $bStmt = $pdo->prepare(
                            'INSERT INTO balance_settings (setting_key, setting_value)
                             VALUES (:k, :v)
                             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                        );
                        $bStmt->execute([':k' => $key, ':v' => mb_substr($val, 0, 120)]);
                        $successMessages[] = 'Настройка «' . $key . '» сохранена.';
                    }
                }

                if ($action === 'edit_quest') {
                    $activeTab = 'db';
                    $dbTable = 'quests';
                    $qId = (int)($_POST['quest_id'] ?? 0);
                    $qTitle = trim((string)($_POST['title'] ?? ''));
                    $qExp = (int)($_POST['reward_exp'] ?? 0);
                    $qGold = (int)($_POST['reward_gold'] ?? 0);

                    if ($qId > 0 && $qTitle !== '') {
                        $qStmt = $pdo->prepare(
                            'UPDATE quests SET title = :t, reward_exp = :e, reward_gold = :g WHERE id = :id'
                        );
                        $qStmt->execute([':t' => mb_substr($qTitle, 0, 160), ':e' => $qExp, ':g' => $qGold, ':id' => $qId]);
                        $successMessages[] = 'Квест #' . $qId . ' обновлён.';
                    }
                }

                if ($action === 'reply_feedback') {
                    $activeTab = 'db';
                    $dbTable = 'feedback_messages';
                    $fbId = (int)($_POST['feedback_id'] ?? 0);
                    $replyText = trim((string)($_POST['admin_reply'] ?? ''));

                    if ($fbId <= 0 || $replyText === '') {
                        $errors[] = 'Выберите обращение и введите текст ответа.';
                    } else {
                        $repStmt = $pdo->prepare(
                            'UPDATE feedback_messages
                             SET admin_reply = :reply,
                                 replied_at = NOW(),
                                 replied_by = :by
                             WHERE id = :id'
                        );
                        $repStmt->execute([
                            ':reply' => $replyText,
                            ':by'    => (string)($me['login'] ?? 'admin'),
                            ':id'    => $fbId,
                        ]);
                        $successMessages[] = 'Ответ на обращение #' . $fbId . ' сохранён и появится в профиле пользователя.';
                    }
                }

                if ($action === 'delete_feedback') {
                    $activeTab = 'db';
                    $dbTable = 'feedback_messages';
                    $fbId = (int)($_POST['feedback_id'] ?? 0);
                    if ($fbId > 0) {
                        $pdo->prepare('DELETE FROM feedback_messages WHERE id = :id')->execute([':id' => $fbId]);
                        $successMessages[] = 'Обращение #' . $fbId . ' удалено.';
                    }
                }
            }
        }
    }

    $scenariosList = [];
    try {
        $hasScenarioNpcsTbl = (bool)$pdo->query("SHOW TABLES LIKE 'scenario_npcs'")->fetch();
        $npcsCountExpr = $hasScenarioNpcsTbl
            ? '(SELECT COUNT(*) FROM scenario_npcs n WHERE n.scenario_id = s.id)'
            : '0';
        $scenariosList = $pdo->query(
            "SELECT s.id, s.title, s.genre, s.difficulty, s.description, s.created_at,
                    (SELECT COUNT(*) FROM dialogues d WHERE d.scenario_id = s.id) AS dialogues_count,
                    {$npcsCountExpr} AS npcs_count
             FROM scenarios s
             ORDER BY s.id DESC"
        )->fetchAll();
    } catch (Throwable $qErr) {
        error_log('Panel scenarios query error: ' . $qErr->getMessage());
        $errors[] = 'Ошибка загрузки сценариев: ' . ($isAdmin ? $qErr->getMessage() : 'проверьте таблицу scenarios.');
    }

    $editingScenario = null;
    if ($editScenarioId > 0) {
        foreach ($scenariosList as $scRow) {
            if ((int)$scRow['id'] === $editScenarioId) {
                $editingScenario = $scRow;
                $activeTab = 'scenarios';
                break;
            }
        }
    }

    $locationsList = [];
    try {
        $locationsList = $pdo->query(
            'SELECT l.id, l.scenario_id, l.title, l.description, l.map_image, s.title AS scenario_title
             FROM locations l
             LEFT JOIN scenarios s ON s.id = l.scenario_id
             ORDER BY l.id DESC LIMIT 50'
        )->fetchAll();
    } catch (Throwable $qErr) {
        error_log('Panel locations query error: ' . $qErr->getMessage());
    }

    $pinsList = [];
    try {
        $pinsList = $pdo->query(
            'SELECT p.id, p.location_id, p.x_percent, p.y_percent, p.label, p.note, l.title AS location_title
             FROM location_pins p
             INNER JOIN locations l ON l.id = p.location_id
             ORDER BY p.id DESC LIMIT 100'
        )->fetchAll();
    } catch (Throwable $qErr) {
        error_log('Panel pins query error: ' . $qErr->getMessage());
    }

    $scenarioNpcsList = [];
    $scenarioDialoguesList = [];
    $choicesByDialogueId = [];
    $editingDialogue = null;
    $editingDialogueChoices = [];

    if ($editingScenario) {
        $sidInt = (int)$editingScenario['id'];

        try {
            $nStmt = $pdo->prepare(
                'SELECT id, scenario_id, name, avatar_url
                 FROM scenario_npcs
                 WHERE scenario_id = :sid
                 ORDER BY id ASC'
            );
            $nStmt->execute([':sid' => $sidInt]);
            $scenarioNpcsList = $nStmt->fetchAll();
        } catch (Throwable $qErr) {
            error_log('Panel scenario_npcs query error: ' . $qErr->getMessage());
        }

        try {
            $orderClause = pqTableHasColumn($pdo, 'dialogues', 'sort_order')
                ? 'd.is_start DESC, d.sort_order ASC, d.id ASC'
                : 'd.is_start DESC, d.id ASC';
            $dStmt = $pdo->prepare(
                "SELECT d.id, d.scenario_id, d.location_id, d.node_key, d.subtitle_top, d.speaker, d.speaker_avatar, d.side, d.text, d.subtext, d.is_start,
                        l.title AS location_title
                 FROM dialogues d
                 LEFT JOIN locations l ON l.id = d.location_id
                 WHERE d.scenario_id = :sid
                 ORDER BY {$orderClause}"
            );
            $dStmt->execute([':sid' => $sidInt]);
            $scenarioDialoguesList = $dStmt->fetchAll();
        } catch (Throwable $qErr) {
            error_log('Panel dialogues query error: ' . $qErr->getMessage());
            $errors[] = 'Ошибка загрузки реплик: ' . ($isAdmin ? $qErr->getMessage() : 'проверьте таблицу dialogues.');
        }

        try {
            $cStmt = $pdo->prepare(
                'SELECT id, dialogue_id, node_key, label, next_node_key, sort_order
                 FROM dialogue_choices
                 WHERE scenario_id = :sid
                 ORDER BY sort_order ASC, id ASC'
            );
            $cStmt->execute([':sid' => $sidInt]);
            foreach ($cStmt->fetchAll() as $cRow) {
                $choicesByDialogueId[(int)$cRow['dialogue_id']][] = $cRow;
            }
        } catch (Throwable $qErr) {
            error_log('Panel dialogue_choices query error: ' . $qErr->getMessage());
        }

        if ($editDialogueId > 0) {
            foreach ($scenarioDialoguesList as $dRow) {
                if ((int)$dRow['id'] === $editDialogueId) {
                    $editingDialogue = $dRow;
                    $editingDialogueChoices = $choicesByDialogueId[(int)$dRow['id']] ?? [];
                    break;
                }
            }
        }
    }

    $npcsByScenario = [];
    try {
        $hasScenarioNpcsTbl = (bool)$pdo->query("SHOW TABLES LIKE 'scenario_npcs'")->fetch();
        if ($hasScenarioNpcsTbl) {
            $npcRows = $pdo->query(
                "SELECT scenario_id, TRIM(name) AS npc_name
                 FROM scenario_npcs
                 WHERE name IS NOT NULL AND TRIM(name) <> ''
                 ORDER BY name ASC"
            )->fetchAll();
            foreach ($npcRows as $nRow) {
                $sid = (int)($nRow['scenario_id'] ?? 0);
                $nName = (string)($nRow['npc_name'] ?? '');
                if ($sid > 0 && $nName !== '') {
                    $npcsByScenario[$sid][mb_strtolower($nName)] = $nName;
                }
            }
        }

        $dlgNpcRows = $pdo->query(
            "SELECT scenario_id, TRIM(speaker) AS speaker
             FROM dialogues
             WHERE speaker IS NOT NULL AND TRIM(speaker) <> '' AND UPPER(TRIM(speaker)) <> 'ПОВЕСТВОВАТЕЛЬ'
             ORDER BY speaker ASC"
        )->fetchAll();
        foreach ($dlgNpcRows as $dRow) {
            $sid = (int)($dRow['scenario_id'] ?? 0);
            $spkName = (string)($dRow['speaker'] ?? '');
            if ($sid > 0 && $spkName !== '') {
                $npcsByScenario[$sid][mb_strtolower($spkName)] = $spkName;
            }
        }

        foreach ($npcsByScenario as $sid => $map) {
            $vals = array_values($map);
            natcasesort($vals);
            $npcsByScenario[$sid] = array_values($vals);
        }
    } catch (Throwable $qErr) {
        error_log('Panel npcsByScenario query error: ' . $qErr->getMessage());
    }

    $usersList = [];
    $assetsList = [];
    $itemsList = [];
    $itemTypesList = [];
    $editingItem = null;
    $balanceList = [];
    $questsList = [];
    $feedbackList = [];
    $inspectedUser = null;
    $inspectedUserSaves = [];

    if ($isAdmin) {
        try {
            $usersList = $pdo->query(
                'SELECT id, login, email, avatar_url, role, is_banned, created_at FROM users ORDER BY id ASC'
            )->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы users: ' . $qErr->getMessage();
        }

        if ($inspectUserId > 0) {
            $activeTab = 'users';
            foreach ($usersList as $uItem) {
                if ((int)$uItem['id'] === $inspectUserId) {
                    $inspectedUser = $uItem;
                    break;
                }
            }
            if ($inspectedUser) {
                try {
                    $uSavStmt = $pdo->prepare(
                        'SELECT gs.id AS save_id, gs.scenario_id, gs.hp, gs.max_hp, gs.gold, gs.exp, gs.updated_at,
                                s.title AS scenario_title
                         FROM game_saves gs
                         LEFT JOIN scenarios s ON s.id = gs.scenario_id
                         WHERE gs.user_id = :uid
                         ORDER BY gs.updated_at DESC'
                    );
                    $uSavStmt->execute([':uid' => $inspectUserId]);
                    $inspectedUserSaves = $uSavStmt->fetchAll();
                } catch (Throwable) {
                    $inspectedUserSaves = [];
                }
            }
        }

        try {
            $hasAssetNpcCol = pqTableHasColumn($pdo, 'assets', 'npc_name');
            $assetsSelect = $hasAssetNpcCol
                ? 'SELECT id, title, file_path, asset_type, npc_name FROM assets ORDER BY id DESC'
                : "SELECT id, title, file_path, asset_type, '' AS npc_name FROM assets ORDER BY id DESC";
            $assetsList = $pdo->query($assetsSelect)->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы assets: ' . $qErr->getMessage();
        }

        try {
            $itemsList = $pdo->query(
                'SELECT id, name, type, description, value FROM items ORDER BY id DESC'
            )->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы items: ' . $qErr->getMessage();
        }

        $typeMap = [];
        foreach (['potion', 'key', 'weapon', 'armor', 'misc'] as $baseType) {
            $typeMap[mb_strtolower($baseType)] = $baseType;
        }
        try {
            $dbTypesRows = $pdo->query(
                "SELECT DISTINCT TRIM(type) AS item_type
                 FROM items
                 WHERE type IS NOT NULL AND TRIM(type) <> ''
                 ORDER BY item_type ASC"
            )->fetchAll();
            foreach ($dbTypesRows as $tRow) {
                $tVal = trim((string)($tRow['item_type'] ?? ''));
                if ($tVal !== '') {
                    $typeMap[mb_strtolower($tVal)] = $tVal;
                }
            }
        } catch (Throwable $qErr) {
            error_log('Panel item types query error: ' . $qErr->getMessage());
        }
        $itemTypesList = array_values($typeMap);

        if ($editItemId > 0) {
            foreach ($itemsList as $itRow) {
                if ((int)$itRow['id'] === $editItemId) {
                    $editingItem = $itRow;
                    $activeTab = 'items';
                    break;
                }
            }
        }

        try {
            $balanceList = $pdo->query(
                'SELECT id, setting_key, setting_value FROM balance_settings ORDER BY id ASC'
            )->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы balance_settings: ' . $qErr->getMessage();
        }

        try {
            $questsList = $pdo->query(
                'SELECT q.id, q.scenario_id, q.title, q.description, q.reward_exp, q.reward_gold, s.title AS scenario_title
                 FROM quests q
                 LEFT JOIN scenarios s ON s.id = q.scenario_id
                 ORDER BY q.id DESC LIMIT 50'
            )->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы quests: ' . $qErr->getMessage();
        }

        try {
            $hasFbUserId = pqTableHasColumn($pdo, 'feedback_messages', 'user_id');
            $hasFbReply = pqTableHasColumn($pdo, 'feedback_messages', 'admin_reply');
            $hasFbRepliedAt = pqTableHasColumn($pdo, 'feedback_messages', 'replied_at');
            $hasFbRepliedBy = pqTableHasColumn($pdo, 'feedback_messages', 'replied_by');

            $fbUserExpr = $hasFbUserId ? 'fb.user_id' : 'NULL';
            $fbReplyExpr = $hasFbReply ? 'fb.admin_reply' : 'NULL';
            $fbRepAtExpr = $hasFbRepliedAt ? 'fb.replied_at' : 'NULL';
            $fbRepByExpr = $hasFbRepliedBy ? 'fb.replied_by' : 'NULL';

            $joinCondition = $hasFbUserId
                ? '(u.id = fb.user_id OR LOWER(TRIM(u.email)) = LOWER(TRIM(fb.sender_email)) OR LOWER(TRIM(u.login)) = LOWER(TRIM(fb.sender_name)))'
                : '(LOWER(TRIM(u.email)) = LOWER(TRIM(fb.sender_email)) OR LOWER(TRIM(u.login)) = LOWER(TRIM(fb.sender_name)))';

            $feedbackList = $pdo->query(
                "SELECT fb.id, fb.sender_name, fb.sender_email, fb.subject, fb.message, fb.created_at,
                        {$fbUserExpr} AS fb_user_id,
                        {$fbReplyExpr} AS admin_reply,
                        {$fbRepAtExpr} AS replied_at,
                        {$fbRepByExpr} AS replied_by,
                        u.id AS matched_user_id,
                        u.login AS matched_login,
                        u.role AS matched_role
                 FROM feedback_messages fb
                 LEFT JOIN users u ON {$joinCondition}
                 ORDER BY fb.id DESC LIMIT 50"
            )->fetchAll();
        } catch (Throwable $qErr) {
            $errors[] = 'Ошибка таблицы feedback_messages: ' . $qErr->getMessage();
        }
    }
} catch (Throwable $e) {
    error_log('Panel fatal DB error: ' . $e->getMessage());
    $errors[] = 'Ошибка подключения к БД: ' . $e->getMessage();
    $role = (string)($_SESSION['user']['role'] ?? 'gm');
    $isAdmin = ($role === 'admin');
    $activeTab = 'scenarios';
    $scenariosList = $scenariosList ?? [];
    $locationsList = $locationsList ?? [];
    $pinsList = $pinsList ?? [];
    $scenarioNpcsList = $scenarioNpcsList ?? [];
    $scenarioDialoguesList = $scenarioDialoguesList ?? [];
    $choicesByDialogueId = $choicesByDialogueId ?? [];
    $npcsByScenario = $npcsByScenario ?? [];
    $itemTypesList = $itemTypesList ?? ['potion', 'key', 'weapon', 'armor', 'misc'];
    $editingScenario = null;
    $editingDialogue = null;
    $editingDialogueChoices = [];
    $inspectedUser = null;
    $inspectedUserSaves = [];
}

$locationsMapPayload = [];
foreach ($locationsList as $locItem) {
    $locIdInt = (int)$locItem['id'];
    $locationsMapPayload[$locIdInt] = [
        'map_image' => safeUrl((string)($locItem['map_image'] ?? '')),
        'pins'      => [],
    ];
}
foreach ($pinsList as $pinItem) {
    $pLocId = (int)$pinItem['location_id'];
    if (isset($locationsMapPayload[$pLocId])) {
        $locationsMapPayload[$pLocId]['pins'][] = [
            'x'     => (float)$pinItem['x_percent'],
            'y'     => (float)$pinItem['y_percent'],
            'label' => (string)$pinItem['label'],
        ];
    }
}

$pageTitle = ($isAdmin ? 'Админ-панель' : 'Панель Гейм-мастера') . ' — PixelQuest';
require_once __DIR__ . '/includes/header.php';
?>

<section class="py-2">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
        <div>
            <span class="hero-subtitle">
                <?= $isAdmin ? 'ВЕРХОВНЫЙ СОВЕТ • АДМИНИСТРАТОР' : 'МАСТЕРСКАЯ ХРОНИК • ГЕЙМ-МАСТЕР' ?>
            </span>
            <h1 class="hero-title mb-0">
                <?= $isAdmin ? 'АДМИН-ПАНЕЛЬ PIXELQUEST' : 'ПАНЕЛЬ ГЕЙМ-МАСТЕРА' ?>
            </h1>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="arch-badge">Вы: <?= e($me['login'] ?? '') ?> (<?= e(strtoupper($role)) ?>)</span>
            <a href="profile.php" class="nav-pill py-1 px-3">Профиль</a>
            <a href="index.php" class="nav-pill py-1 px-3">Главная</a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="auth-alert auth-alert--error mb-3" role="alert">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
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

    <div class="showcase-tabs d-flex gap-2 mb-4 flex-wrap">
        <a href="panel.php?tab=scenarios"
           class="tab-pill text-decoration-none <?= $activeTab === 'scenarios' ? 'active' : '' ?>">
            Сценарии и диалоги
        </a>
        <a href="panel.php?tab=world"
           class="tab-pill text-decoration-none <?= $activeTab === 'world' ? 'active' : '' ?>">
            Локации и карты
        </a>
        <?php if ($isAdmin): ?>
            <a href="panel.php?tab=users"
               class="tab-pill text-decoration-none <?= $activeTab === 'users' ? 'active' : '' ?>">
                Пользователи и роли
            </a>
            <a href="panel.php?tab=assets"
               class="tab-pill text-decoration-none <?= $activeTab === 'assets' ? 'active' : '' ?>">
                Ассеты (assets)
            </a>
            <a href="panel.php?tab=items"
               class="tab-pill text-decoration-none <?= $activeTab === 'items' ? 'active' : '' ?>">
                Предметы (items)
            </a>
            <a href="panel.php?tab=db"
               class="tab-pill text-decoration-none <?= $activeTab === 'db' ? 'active' : '' ?>">
                Баланс и таблицы БД
            </a>
        <?php endif; ?>
    </div>

    <?php if ($activeTab === 'scenarios'): ?>
        <?php if (!$editingScenario): ?>
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="parchment-box auth-card">
                        <span class="auth-kicker">НОВАЯ ИСТОРИЯ</span>
                        <h2 class="auth-title h5 mb-3">СОЗДАТЬ СЦЕНАРИЙ</h2>

                        <form method="POST" action="panel.php?tab=scenarios" class="auth-form" id="createScenarioForm">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                            <input type="hidden" name="action" value="save_scenario">
                            <input type="hidden" name="scenario_id" value="0">

                            <div class="mb-3">
                                <label for="scTitle" class="form-label auth-label">Название истории</label>
                                <input type="text" id="scTitle" name="title" class="form-control rpg-input"
                                       placeholder="Например: Тайна заброшенного маяка" required maxlength="160">
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="scGenre" class="form-label auth-label">Жанр</label>
                                    <input type="text" id="scGenre" name="genre" class="form-control rpg-input"
                                           value="Фэнтези" maxlength="80">
                                </div>
                                <div class="col-sm-6">
                                    <label for="scDiff" class="form-label auth-label">Сложность</label>
                                    <input type="text" id="scDiff" name="difficulty" class="form-control rpg-input"
                                           value="Средняя" maxlength="40">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="scDesc" class="form-label auth-label">Завязка / описание</label>
                                <textarea id="scDesc" name="description" rows="3" class="form-control rpg-input"
                                          placeholder="Опишите суть истории..." required></textarea>
                            </div>

                            <div class="mb-4 p-3 rounded draft-npcs-box">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <label class="form-label auth-label mb-0">Персонажи (NPC) истории</label>
                                    <button type="button" class="nav-pill py-1 px-2" id="addDraftNpcBtn">+ Добавить NPC</button>
                                </div>

                                <div id="draftNpcsContainer" class="d-grid gap-2">
                                    <div class="row g-2 align-items-center draft-npc-row">
                                        <div class="col-sm-6">
                                            <input type="text" name="draft_npc_name[]" class="form-control rpg-input py-1"
                                                   placeholder="Имя NPC (например: МИРАЖ)" maxlength="80">
                                        </div>
                                        <div class="col-sm-5">
                                            <input type="text" name="draft_npc_avatar[]" class="form-control rpg-input py-1"
                                                   placeholder="Аватар (uploads/npcs/...)" maxlength="255">
                                        </div>
                                        <div class="col-sm-1 text-end">
                                            <button type="button" class="nav-pill py-1 px-2 remove-draft-npc-btn" title="Удалить">&times;</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="btn-gold-cta w-100">
                                <span>СОЗДАТЬ И ПЕРЕЙТИ К РЕПЛИКАМ</span>
                                <span class="arrow">&gt;</span>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="parchment-box">
                        <span class="auth-kicker">ВСЕ ИСТОРИИ</span>
                        <h2 class="auth-title h5 mb-3">ВЫБЕРИТЕ СЦЕНАРИЙ ДЛЯ РЕДАКТИРОВАНИЯ (<?= count($scenariosList) ?>)</h2>

                        <?php if (empty($scenariosList)): ?>
                            <p class="parchment-text mb-0">Сценариев пока нет. Создайте первый слева.</p>
                        <?php else: ?>
                            <div class="d-grid gap-3">
                                <?php foreach ($scenariosList as $sc): ?>
                                    <div class="story-repl-card d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                                        <div>
                                            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                                <span class="story-step-num">#<?= (int)$sc['id'] ?></span>
                                                <strong class="fs-6"><?= e($sc['title']) ?></strong>
                                                <span class="badge bg-dark"><?= e($sc['genre']) ?></span>
                                                <span class="badge bg-secondary"><?= e($sc['difficulty']) ?></span>
                                                <span class="small opacity-75">
                                                    NPC: <?= (int)($sc['npcs_count'] ?? 0) ?> · Реплик: <?= (int)($sc['dialogues_count'] ?? 0) ?>
                                                </span>
                                            </div>
                                            <div class="small opacity-75"><?= e(mb_strimwidth((string)$sc['description'], 0, 140, '...')) ?></div>
                                        </div>

                                        <div class="d-flex gap-2 flex-shrink-0">
                                            <a href="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$sc['id'] ?>"
                                               class="btn-gold-profile py-1 px-3 text-decoration-none">
                                                Открыть и править
                                            </a>
                                            <a href="play.php?scenario_id=<?= (int)$sc['id'] ?>"
                                               class="nav-pill py-1 px-2 text-decoration-none" target="_blank">
                                                Играть
                                            </a>
                                            <form method="POST" action="panel.php?tab=scenarios" class="d-inline"
                                                  onsubmit="return confirm('Удалить сценарий «<?= e($sc['title']) ?>» и все его реплики?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                                <input type="hidden" name="action" value="delete_scenario">
                                                <input type="hidden" name="scenario_id" value="<?= (int)$sc['id'] ?>">
                                                <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <a href="panel.php?tab=scenarios" class="nav-pill py-1 px-3 text-decoration-none">
                    &larr; К списку всех сценариев
                </a>
                <a href="play.php?scenario_id=<?= (int)$editingScenario['id'] ?>"
                   class="btn-gold-profile py-1 px-3 text-decoration-none" target="_blank">
                    Запустить этот сценарий в игре &gt;
                </a>
            </div>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="parchment-box auth-card mb-4">
                        <span class="auth-kicker">СЦЕНАРИЙ #<?= (int)$editingScenario['id'] ?></span>
                        <h2 class="auth-title h5 mb-3">ОПИСАНИЕ ИСТОРИИ</h2>

                        <form method="POST" action="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>" class="auth-form">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                            <input type="hidden" name="action" value="save_scenario">
                            <input type="hidden" name="scenario_id" value="<?= (int)$editingScenario['id'] ?>">

                            <div class="mb-3">
                                <label for="scTitleEdit" class="form-label auth-label">Название</label>
                                <input type="text" id="scTitleEdit" name="title" class="form-control rpg-input"
                                       value="<?= e($editingScenario['title']) ?>" required maxlength="160">
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="scGenreEdit" class="form-label auth-label">Жанр</label>
                                    <input type="text" id="scGenreEdit" name="genre" class="form-control rpg-input"
                                           value="<?= e($editingScenario['genre']) ?>" maxlength="80">
                                </div>
                                <div class="col-sm-6">
                                    <label for="scDiffEdit" class="form-label auth-label">Сложность</label>
                                    <input type="text" id="scDiffEdit" name="difficulty" class="form-control rpg-input"
                                           value="<?= e($editingScenario['difficulty']) ?>" maxlength="40">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="scDescEdit" class="form-label auth-label">Описание</label>
                                <textarea id="scDescEdit" name="description" rows="2" class="form-control rpg-input"
                                          required><?= e($editingScenario['description']) ?></textarea>
                            </div>

                            <button type="submit" class="btn-gold-cta w-100">
                                <span>СОХРАНИТЬ ОПИСАНИЕ</span>
                                <span class="arrow">&gt;</span>
                            </button>
                        </form>
                    </div>

                    <div class="parchment-box auth-card mb-4">
                        <span class="auth-kicker">УЧАСТНИКИ СЦЕНАРИЯ</span>
                        <h2 class="auth-title h5 mb-3">СПИСОК NPC (<?= count($scenarioNpcsList) ?>)</h2>

                        <form method="POST" action="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>" class="row g-2 mb-3">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                            <input type="hidden" name="action" value="add_scenario_npc">
                            <input type="hidden" name="scenario_id" value="<?= (int)$editingScenario['id'] ?>">

                            <div class="col-sm-6">
                                <input type="text" name="npc_name" class="form-control rpg-input py-1"
                                       placeholder="Имя персонажа" required maxlength="80">
                            </div>
                            <div class="col-sm-6">
                                <input type="text" name="npc_avatar" class="form-control rpg-input py-1"
                                       placeholder="Аватар (uploads/...)" maxlength="255">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn-gold-profile w-100 py-1">+ Добавить персонажа в сценарий</button>
                            </div>
                        </form>

                        <?php if (empty($scenarioNpcsList)): ?>
                            <p class="small opacity-75 mb-0">Персонажи ещё не добавлены. Добавьте их выше, чтобы выбирать в выпадающем списке реплик.</p>
                        <?php else: ?>
                            <div class="d-grid gap-2">
                                <?php foreach ($scenarioNpcsList as $npcItem): ?>
                                    <?php $safeNpcAvt = safeUrl((string)($npcItem['avatar_url'] ?? '')); ?>
                                    <div class="npc-chip-card">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <?php if ($safeNpcAvt !== ''): ?>
                                                <img src="<?= e($safeNpcAvt) ?>" alt="<?= e($npcItem['name']) ?>" class="npc-mini-avt">
                                            <?php else: ?>
                                                <span class="npc-mini-avt"><?= e(mb_substr((string)$npcItem['name'], 0, 1)) ?></span>
                                            <?php endif; ?>
                                            <div class="text-truncate">
                                                <strong><?= e($npcItem['name']) ?></strong>
                                                <?php if ($safeNpcAvt !== ''): ?>
                                                    <div class="small opacity-75 text-truncate"><?= e($safeNpcAvt) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <form method="POST" action="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>" class="d-inline"
                                              onsubmit="return confirm('Удалить персонажа «<?= e($npcItem['name']) ?>» из списка?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                            <input type="hidden" name="action" value="delete_scenario_npc">
                                            <input type="hidden" name="scenario_id" value="<?= (int)$editingScenario['id'] ?>">
                                            <input type="hidden" name="npc_id" value="<?= (int)$npcItem['id'] ?>">
                                            <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="parchment-box auth-card" id="dialogueEditorFormBox">
                        <span class="auth-kicker">
                            <?= $editingDialogue ? 'РЕДАКТИРОВАНИЕ РЕПЛИКИ #' . (int)$editingDialogue['id'] : 'НОВАЯ РЕПЛИКА В ИСТОРИЮ' ?>
                        </span>
                        <h2 class="auth-title h5 mb-3">
                            <?= $editingDialogue ? 'ИЗМЕНИТЬ РЕПЛИКУ' : 'ДОБАВИТЬ РЕПЛИКУ' ?>
                        </h2>

                        <?php
                        $nextStepNum = count($scenarioDialoguesList) + 1;
                        $defaultNodeKey = $editingDialogue
                            ? (string)$editingDialogue['node_key']
                            : ($nextStepNum === 1 ? 'start' : ('step_' . $nextStepNum));
                        $currentSpeaker = (string)($editingDialogue['speaker'] ?? '');
                        $currentAvatar = (string)($editingDialogue['speaker_avatar'] ?? '');

                        $targetOptions = [];
                        foreach ($scenarioDialoguesList as $tIdx => $tDlg) {
                            $tKey = (string)$tDlg['node_key'];
                            $tPreview = mb_strimwidth((string)$tDlg['text'], 0, 42, '...');
                            $targetOptions[] = [
                                'value' => $tKey,
                                'label' => '№' . ($tIdx + 1) . ' [' . $tKey . ']: ' . $tPreview,
                            ];
                        }

                        $initialChoicesRows = !empty($editingDialogueChoices)
                            ? $editingDialogueChoices
                            : [['label' => '', 'next_node_key' => '__NEXT__']];
                        ?>

                        <form method="POST" action="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>" class="auth-form">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                            <input type="hidden" name="action" value="save_dialogue">
                            <input type="hidden" name="scenario_id" value="<?= (int)$editingScenario['id'] ?>">
                            <input type="hidden" name="dialogue_id" value="<?= $editingDialogue ? (int)$editingDialogue['id'] : 0 ?>">

                            <div class="mb-3">
                                <label for="heroSelect" class="form-label auth-label">Выберите героя из списка сценария</label>
                                <select id="heroSelect" class="form-control rpg-input">
                                    <option value="" data-speaker="" data-avatar="" data-side="left">
                                        — Выберите персонажа NPC —
                                    </option>
                                    <?php foreach ($scenarioNpcsList as $npcOpt): ?>
                                        <?php
                                        $optName = (string)$npcOpt['name'];
                                        $optAvt = safeUrl((string)($npcOpt['avatar_url'] ?? ''));
                                        $isSel = ($currentSpeaker !== '' && mb_strtolower($currentSpeaker) === mb_strtolower($optName));
                                        ?>
                                        <option value="<?= e($optName) ?>"
                                                data-speaker="<?= e($optName) ?>"
                                                data-avatar="<?= e($optAvt) ?>"
                                                data-side="left"
                                                <?= $isSel ? 'selected' : '' ?>>
                                            <?= e($optName) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="__PLAYER__"
                                            data-speaker="<?= e((string)($me['login'] ?? 'Игрок')) ?>"
                                            data-avatar=""
                                            data-side="right">
                                        Игрок (<?= e((string)($me['login'] ?? 'Игрок')) ?> — справа)
                                    </option>
                                </select>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="speakerInput" class="form-label auth-label">Кто говорит (speaker)</label>
                                    <input type="text" id="speakerInput" name="speaker" class="form-control rpg-input"
                                           value="<?= e($currentSpeaker !== '' ? $currentSpeaker : ($scenarioNpcsList[0]['name'] ?? 'ПОВЕСТВОВАТЕЛЬ')) ?>"
                                           required maxlength="80">
                                </div>
                                <div class="col-sm-6">
                                    <label for="sideSelect" class="form-label auth-label">Сторона в чате (side)</label>
                                    <select id="sideSelect" name="side" class="form-control rpg-input">
                                        <option value="left" <?= (($editingDialogue['side'] ?? 'left') === 'left') ? 'selected' : '' ?>>Слева (NPC / рассказчик)</option>
                                        <option value="right" <?= (($editingDialogue['side'] ?? '') === 'right') ? 'selected' : '' ?>>Справа (Игрок)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="textInput" class="form-label auth-label">Текст реплики (text)</label>
                                <textarea id="textInput" name="text" rows="3" class="form-control rpg-input"
                                          placeholder="Что говорит персонаж..." required><?= e($editingDialogue['text'] ?? '') ?></textarea>
                            </div>

                            <div class="choices-builder-box mb-3">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <div>
                                        <label class="form-label auth-label mb-0">Ответы игрока и куда ведут</label>
                                        <div class="small opacity-75">Каждый ответ переводит игрока на выбранную реплику</div>
                                    </div>
                                    <button type="button" class="nav-pill py-1 px-2" id="addChoiceRowBtn">+ Добавить ответ</button>
                                </div>

                                <div id="choiceRowsContainer" class="d-grid gap-2">
                                    <?php foreach ($initialChoicesRows as $chRow): ?>
                                        <?php $curNext = (string)($chRow['next_node_key'] ?? '__NEXT__'); ?>
                                        <div class="row g-2 align-items-center choice-branch-row">
                                            <div class="col-sm-6">
                                                <input type="text" name="choice_label[]" class="form-control rpg-input py-1"
                                                       value="<?= e($chRow['label'] ?? '') ?>"
                                                       placeholder="Вариант ответа игрока..." maxlength="255">
                                            </div>
                                            <div class="col-sm-5">
                                                <select name="choice_next_key[]" class="form-control rpg-input py-1 choice-next-select"
                                                        data-selected-next="<?= e($curNext) ?>">
                                                    <option value="__NEXT__" <?= $curNext === '__NEXT__' ? 'selected' : '' ?>>
                                                        → Следующая реплика по порядку
                                                    </option>
                                                    <option value="start" <?= $curNext === 'start' ? 'selected' : '' ?>>
                                                        ↺ В начало истории (start)
                                                    </option>
                                                    <?php foreach ($targetOptions as $tOpt): ?>
                                                        <option value="<?= e($tOpt['value']) ?>" <?= $curNext === $tOpt['value'] ? 'selected' : '' ?>>
                                                            → <?= e($tOpt['label']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-sm-1 text-end">
                                                <button type="button" class="nav-pill py-1 px-2 remove-choice-row-btn" title="Удалить ответ">&times;</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label auth-label">Авторская ремарка / действие (subtext)</label>
                                <input type="text" name="subtext" class="form-control rpg-input"
                                       value="<?= e($editingDialogue['subtext'] ?? '') ?>"
                                       placeholder="Например: Он достаёт из плаща старый ключ." maxlength="255">
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label for="avatarInput" class="form-label auth-label">Аватар NPC (speaker_avatar)</label>
                                    <input type="text" id="avatarInput" name="speaker_avatar" class="form-control rpg-input"
                                           value="<?= e($currentAvatar !== '' ? $currentAvatar : ($scenarioNpcsList[0]['avatar_url'] ?? '')) ?>"
                                           placeholder="uploads/npcs/mirage.png" maxlength="255">
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label auth-label">Заголовок сцены (subtitle_top)</label>
                                    <input type="text" name="subtitle_top" class="form-control rpg-input"
                                           value="<?= e($editingDialogue['subtitle_top'] ?? mb_strtoupper((string)$editingScenario['title'])) ?>"
                                           maxlength="120">
                                </div>
                            </div>

                            <div class="row g-2 align-items-center mb-4">
                                <div class="col-sm-5">
                                    <label class="form-label auth-label">Ключ узла (node_key)</label>
                                    <input type="text" name="node_key" class="form-control rpg-input"
                                           value="<?= e($defaultNodeKey) ?>" required maxlength="64">
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label auth-label">Локация</label>
                                    <select name="location_id" class="form-control rpg-input">
                                        <option value="">— Авто —</option>
                                        <?php foreach ($locationsList as $locRow): ?>
                                            <option value="<?= (int)$locRow['id'] ?>"
                                                <?= ((int)($editingDialogue['location_id'] ?? 0) === (int)$locRow['id']) ? 'selected' : '' ?>>
                                                <?= e($locRow['title']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-sm-3 pt-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_start" value="1" id="dlgStart"
                                               <?= (!empty($editingDialogue['is_start']) || (!$editingDialogue && count($scenarioDialoguesList) === 0)) ? 'checked' : '' ?>>
                                        <label class="form-check-label auth-label" for="dlgStart">Старт</label>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex gap-2 flex-wrap">
                                <button type="submit" class="btn-gold-cta flex-grow-1">
                                    <span><?= $editingDialogue ? 'СОХРАНИТЬ ИЗМЕНЕНИЯ' : 'ДОБАВИТЬ РЕПЛИКУ' ?></span>
                                    <span class="arrow">&gt;</span>
                                </button>
                                <?php if ($editingDialogue): ?>
                                    <a href="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>"
                                       class="nav-pill py-2 px-3 text-decoration-none">Отмена</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="parchment-box">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <div>
                                <span class="auth-kicker">ХОД ИСТОРИИ • <?= e($editingScenario['title']) ?></span>
                                <h2 class="auth-title h5 mb-0">РЕПЛИКИ СЦЕНАРИЯ (<?= count($scenarioDialoguesList) ?>)</h2>
                            </div>
                            <span class="small opacity-75" id="reorderStatusBadge">Перетащите карточку за ⋮⋮ чтобы поменять порядок</span>
                        </div>

                        <?php if (empty($scenarioDialoguesList)): ?>
                            <p class="parchment-text mb-0">
                                В этом сценарии пока нет ни одной реплики. Добавьте первую реплику в форме слева.
                            </p>
                        <?php else: ?>
                            <div class="d-grid gap-3" id="sortableDialoguesList" data-scenario-id="<?= (int)$editingScenario['id'] ?>">
                                <?php foreach ($scenarioDialoguesList as $stepIdx => $d): ?>
                                    <?php
                                    $isCurrentlyEdited = ($editingDialogue && (int)$editingDialogue['id'] === (int)$d['id']);
                                    $dIdInt = (int)$d['id'];
                                    $dKeyStr = (string)$d['node_key'];
                                    $dPreviewStr = mb_strimwidth((string)$d['text'], 0, 42, '...');
                                    $dChoices = $choicesByDialogueId[$dIdInt] ?? [];
                                    ?>
                                    <div class="story-repl-card <?= $isCurrentlyEdited ? 'is-editing' : '' ?>"
                                         draggable="true"
                                         data-dialogue-id="<?= $dIdInt ?>"
                                         data-node-key="<?= e($dKeyStr) ?>"
                                         data-step-num="<?= $stepIdx + 1 ?>"
                                         data-preview-text="<?= e($dPreviewStr) ?>">
                                        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <span class="drag-handle-btn" title="Перетащить реплику мышкой">⋮⋮</span>
                                                <span class="story-step-num">№<?= $stepIdx + 1 ?></span>
                                                <strong><?= e($d['speaker']) ?></strong>
                                                <span class="badge bg-dark"><?= $d['side'] === 'right' ? 'Игрок (справа)' : 'NPC (слева)' ?></span>
                                                <code><?= e($dKeyStr) ?></code>
                                                <?php if (!empty($d['is_start'])): ?>
                                                    <span class="badge bg-warning text-dark">Старт</span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="d-flex gap-1 flex-shrink-0">
                                                <a href="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>&amp;edit_dialogue=<?= $dIdInt ?>#dialogueEditorFormBox"
                                                   class="nav-pill py-1 px-2 text-decoration-none">
                                                    Изменить
                                                </a>
                                                <form method="POST"
                                                      action="panel.php?tab=scenarios&amp;edit_scenario=<?= (int)$editingScenario['id'] ?>"
                                                      class="d-inline"
                                                      onsubmit="return confirm('Удалить реплику?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete_dialogue">
                                                    <input type="hidden" name="scenario_id" value="<?= (int)$editingScenario['id'] ?>">
                                                    <input type="hidden" name="dialogue_id" value="<?= $dIdInt ?>">
                                                    <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                                </form>
                                            </div>
                                        </div>

                                        <div class="mb-1 repl-text-body">
                                            <?= nl2br(e($d['text'])) ?>
                                        </div>

                                        <?php if (!empty($d['subtext'])): ?>
                                            <div class="small fst-italic opacity-75 mb-2">
                                                Ремарка: <?= e($d['subtext']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($dChoices)): ?>
                                            <div class="d-flex flex-wrap gap-2 mt-2 pt-2 repl-choices-row">
                                                <?php foreach ($dChoices as $chItem): ?>
                                                    <?php
                                                    $nxt = (string)($chItem['next_node_key'] ?? '__NEXT__');
                                                    $nxtLabel = match ($nxt) {
                                                        '__NEXT__' => 'следующая реплика',
                                                        'start'    => 'начало (start)',
                                                        default    => $nxt,
                                                    };
                                                    ?>
                                                    <span class="choice-branch-chip">
                                                        <strong>«<?= e($chItem['label']) ?>»</strong>
                                                        <span class="opacity-75">→ <?= e($nxtLabel) ?></span>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($activeTab === 'world'): ?>
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="parchment-box auth-card mb-4">
                    <span class="auth-kicker">ТАБЛИЦА LOCATIONS</span>
                    <h2 class="auth-title h5 mb-3">ДОБАВИТЬ ЛОКАЦИЮ</h2>

                    <form method="POST" action="panel.php?tab=world" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                        <input type="hidden" name="action" value="add_location">

                        <div class="mb-3">
                            <label for="locSc" class="form-label auth-label">Сценарий</label>
                            <select id="locSc" name="scenario_id" class="form-control rpg-input" <?= empty($scenariosList) ? 'disabled' : 'required' ?>>
                                <?php if (empty($scenariosList)): ?>
                                    <option value="" selected disabled>Нет сценариев</option>
                                <?php else: ?>
                                    <?php foreach ($scenariosList as $scRow): ?>
                                        <option value="<?= (int)$scRow['id'] ?>">#<?= (int)$scRow['id'] ?> — <?= e($scRow['title']) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="locTitle" class="form-label auth-label">Название локации</label>
                            <input type="text" id="locTitle" name="title" class="form-control rpg-input" required maxlength="140">
                        </div>

                        <div class="mb-3">
                            <label for="locDesc" class="form-label auth-label">Описание</label>
                            <textarea id="locDesc" name="description" rows="2" class="form-control rpg-input"></textarea>
                        </div>

                        <button type="submit" class="btn-gold-cta w-100" <?= empty($scenariosList) ? 'disabled' : '' ?>>
                            <span>ДОБАВИТЬ ЛОКАЦИЮ</span>
                            <span class="arrow">&gt;</span>
                        </button>
                    </form>
                </div>

                <div class="parchment-box auth-card">
                    <span class="auth-kicker">КАРТА ЛОКАЦИИ</span>
                    <h2 class="auth-title h5 mb-3">НАЗНАЧИТЬ КАРТИНКУ ЛОКАЦИИ</h2>

                    <form method="POST" action="panel.php?tab=world" enctype="multipart/form-data" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                        <input type="hidden" name="action" value="save_location_map">

                        <div class="mb-3">
                            <label for="mapLocId" class="form-label auth-label">Локация</label>
                            <select id="mapLocId" name="location_id" class="form-control rpg-input" <?= empty($locationsList) ? 'disabled' : 'required' ?>>
                                <?php if (empty($locationsList)): ?>
                                    <option value="" selected disabled>Нет локаций</option>
                                <?php else: ?>
                                    <?php foreach ($locationsList as $locRow): ?>
                                        <option value="<?= (int)$locRow['id'] ?>">
                                            #<?= (int)$locRow['id'] ?> — <?= e($locRow['title']) ?>
                                            <?= !empty($locRow['map_image']) ? ' [карта задана]' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="mapFile" class="form-label auth-label">Загрузить файл карты (JPG, PNG, WEBP — до 5 МБ)</label>
                            <input type="file" id="mapFile" name="map_file" class="form-control rpg-file-input"
                                   accept="image/jpeg,image/png,image/webp">
                        </div>

                        <div class="mb-3">
                            <label for="mapPath" class="form-label auth-label">Или путь к картинке</label>
                            <input type="text" id="mapPath" name="map_image" class="form-control rpg-input"
                                   placeholder="uploads/maps/altar.png" maxlength="255">
                        </div>

                        <button type="submit" class="btn-gold-cta w-100" <?= empty($locationsList) ? 'disabled' : '' ?>>
                            <span>СОХРАНИТЬ КАРТУ ЛОКАЦИИ</span>
                            <span class="arrow">&gt;</span>
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="parchment-box auth-card mb-4">
                    <span class="auth-kicker">ПОДРАЗДЕЛЫ НА КАРТЕ</span>
                    <h2 class="auth-title h5 mb-3">ДОБАВИТЬ ТОЧКУ-МЕТКУ</h2>

                    <form method="POST" action="panel.php?tab=world" class="auth-form" id="addPinForm">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                        <input type="hidden" name="action" value="add_location_pin">
                        <input type="hidden" id="pinX" name="x_percent" value="50.00">
                        <input type="hidden" id="pinY" name="y_percent" value="50.00">

                        <div class="mb-3">
                            <label for="pinLocId" class="form-label auth-label">Локация</label>
                            <select id="pinLocId" name="location_id" class="form-control rpg-input" <?= empty($locationsList) ? 'disabled' : 'required' ?>>
                                <?php if (empty($locationsList)): ?>
                                    <option value="" selected disabled>Нет локаций</option>
                                <?php else: ?>
                                    <?php foreach ($locationsList as $locRow): ?>
                                        <option value="<?= (int)$locRow['id'] ?>">#<?= (int)$locRow['id'] ?> — <?= e($locRow['title']) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                                <span class="form-label auth-label mb-0">Позиция на карте (нажмите на карту)</span>
                                <span class="small pin-coords-badge" id="pinCoordsBadge">X: 50.00% · Y: 50.00%</span>
                            </div>
                            <div class="pin-picker-box"
                                 id="pinPickerBox"
                                 data-locations-map="<?= e(json_encode($locationsMapPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
                                <div class="pin-picker-stage" id="pinPickerStage">
                                    <img src="" alt="Карта выбранной локации" class="pin-picker-img" id="pinPickerImg">
                                    <div id="pinExistingLayer"></div>
                                    <div class="pin-picker-draft" id="pinDraftDot"></div>
                                </div>
                                <div class="pin-picker-empty d-none" id="pinPickerEmpty">
                                    <?= empty($locationsList) ? 'Нет локаций.' : 'У выбранной локации пока не задана картинка карты.' ?>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="pinLabel" class="form-label auth-label">Название точки / подраздела</label>
                            <input type="text" id="pinLabel" name="label" class="form-control rpg-input"
                                   placeholder="Например: Алтарь теней" required maxlength="100">
                        </div>

                        <div class="mb-3">
                            <label for="pinNote" class="form-label auth-label">Текст при наведении</label>
                            <input type="text" id="pinNote" name="note" class="form-control rpg-input"
                                   placeholder="Подсказка или описание для игрока при наведении" required maxlength="255">
                        </div>

                        <button type="submit" class="btn-gold-cta w-100" <?= empty($locationsList) ? 'disabled' : '' ?>>
                            <span>ДОБАВИТЬ ТОЧКУ</span>
                            <span class="arrow">&gt;</span>
                        </button>
                    </form>
                </div>

                <div class="parchment-box">
                    <h3 class="h6 mb-3">Точки на картах (<?= count($pinsList) ?>)</h3>
                    <?php if (empty($pinsList)): ?>
                        <p class="parchment-text mb-0">Точек пока нет.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Локация</th>
                                        <th>X / Y</th>
                                        <th>Метка</th>
                                        <th>Текст</th>
                                        <th class="text-end">Удалить</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pinsList as $p): ?>
                                        <tr>
                                            <td><?= e($p['location_title']) ?></td>
                                            <td><span class="small"><?= e($p['x_percent']) ?>%, <?= e($p['y_percent']) ?>%</span></td>
                                            <td><strong><?= e($p['label']) ?></strong></td>
                                            <td><span class="small"><?= e($p['note']) ?></span></td>
                                            <td class="text-end">
                                                <form method="POST" action="panel.php?tab=world" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete_location_pin">
                                                    <input type="hidden" name="pin_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'users' && $isAdmin): ?>
        <?php if ($inspectedUser): ?>
            <?php $inspAvt = safeUrl((string)($inspectedUser['avatar_url'] ?? '')); ?>
            <div class="parchment-box mb-4">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <span class="auth-kicker">КАРТОЧКА ИСКАТЕЛЯ #<?= (int)$inspectedUser['id'] ?></span>
                        <h2 class="auth-title h5 mb-0">ПРОФИЛЬ: <?= e($inspectedUser['login']) ?></h2>
                    </div>
                    <a href="panel.php?tab=users" class="nav-pill py-1 px-3 text-decoration-none">
                        &larr; К списку пользователей
                    </a>
                </div>

                <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
                    <?php if ($inspAvt !== ''): ?>
                        <img src="<?= e($inspAvt) ?>" alt="<?= e($inspectedUser['login']) ?>" class="inspect-user-avatar">
                    <?php else: ?>
                        <span class="npc-mini-avt inspect-user-avatar-fallback">
                            <?= e(mb_substr((string)$inspectedUser['login'], 0, 1)) ?>
                        </span>
                    <?php endif; ?>
                    <div>
                        <div><strong>Логин:</strong> <?= e($inspectedUser['login']) ?> · <strong>Роль:</strong> <code><?= e($inspectedUser['role']) ?></code></div>
                        <div><strong>E-mail:</strong> <?= e($inspectedUser['email']) ?> · <strong>Статус:</strong> <?= (int)$inspectedUser['is_banned'] === 1 ? 'Заблокирован' : 'Активен' ?></div>
                        <div class="small opacity-75">Регистрация: <?= e($inspectedUser['created_at']) ?></div>
                    </div>
                </div>

                <h3 class="h6 mb-2">Сохранения игрока (<?= count($inspectedUserSaves) ?>)</h3>
                <?php if (empty($inspectedUserSaves)): ?>
                    <p class="small opacity-75 mb-0">У пользователя пока нет сохранений кампаний.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Сценарий</th>
                                    <th>HP</th>
                                    <th>Золото</th>
                                    <th>EXP</th>
                                    <th>Обновлено</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($inspectedUserSaves as $us): ?>
                                    <tr>
                                        <td><strong><?= e($us['scenario_title'] ?? ('#' . (int)$us['scenario_id'])) ?></strong></td>
                                        <td><?= (int)$us['hp'] ?> / <?= (int)$us['max_hp'] ?></td>
                                        <td><?= (int)$us['gold'] ?></td>
                                        <td><?= (int)$us['exp'] ?></td>
                                        <td><span class="small"><?= e($us['updated_at']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="parchment-box">
            <span class="auth-kicker">ТАБЛИЦА USERS</span>
            <h2 class="auth-title h5 mb-3">ПОЛЬЗОВАТЕЛИ И РОЛИ</h2>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Логин</th>
                            <th>E-mail</th>
                            <th>Роль</th>
                            <th>Бан</th>
                            <th class="text-end">Сохранить</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usersList as $u): ?>
                            <tr>
                                <form method="POST" action="panel.php?tab=users">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                    <input type="hidden" name="action" value="update_user">
                                    <input type="hidden" name="target_user_id" value="<?= (int)$u['id'] ?>">

                                    <td>#<?= (int)$u['id'] ?></td>
                                    <td><strong><?= e($u['login']) ?></strong></td>
                                    <td><?= e($u['email']) ?></td>
                                    <td>
                                        <select name="role" class="form-control rpg-input py-1">
                                            <?php foreach (['player' => 'player', 'gm' => 'gm', 'admin' => 'admin'] as $rVal => $rLabel): ?>
                                                <option value="<?= $rVal ?>" <?= (string)$u['role'] === $rVal ? 'selected' : '' ?>>
                                                    <?= $rLabel ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="checkbox" name="is_banned" value="1" <?= (int)$u['is_banned'] === 1 ? 'checked' : '' ?>>
                                    </td>
                                    <td class="text-end">
                                        <button type="submit" class="btn-gold-profile py-1 px-3">Обновить</button>
                                    </td>
                                </form>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($activeTab === 'assets' && $isAdmin): ?>
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="parchment-box auth-card">
                    <span class="auth-kicker">ТАБЛИЦА ASSETS</span>
                    <h2 class="auth-title h5 mb-3">ДОБАВИТЬ АССЕТ</h2>

                    <form method="POST" action="panel.php?tab=assets" enctype="multipart/form-data" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                        <input type="hidden" name="action" value="save_asset">

                        <div class="mb-3">
                            <label for="aTitle" class="form-label auth-label">Название (title)</label>
                            <input type="text" id="aTitle" name="title" class="form-control rpg-input" required maxlength="120">
                        </div>

                        <div class="mb-3">
                            <label for="aNpcScenario" class="form-label auth-label">1. Выберите сюжет</label>
                            <select id="aNpcScenario" name="npc_scenario_id" class="form-control rpg-input">
                                <option value="">— Выберите сюжет —</option>
                                <?php foreach ($scenariosList as $scRow): ?>
                                    <option value="<?= (int)$scRow['id'] ?>">#<?= (int)$scRow['id'] ?> — <?= e($scRow['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label for="aNpcSelect" class="form-label auth-label">2. Кому добавить (NPC сюжета)</label>
                                <select id="aNpcSelect" name="npc_select" class="form-control rpg-input" disabled>
                                    <option value="">— Сначала выберите сюжет —</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="aNpcCustom" class="form-label auth-label">Или своё имя NPC</label>
                                <input type="text" id="aNpcCustom" name="npc_custom" class="form-control rpg-input"
                                       placeholder="Например: МИРАЖ" maxlength="80">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="aType" class="form-label auth-label">Тип (asset_type)</label>
                            <input type="text" id="aType" name="asset_type" class="form-control rpg-input" value="portrait" maxlength="40">
                        </div>

                        <div class="mb-3">
                            <label for="aPath" class="form-label auth-label">Путь / ссылка (file_path)</label>
                            <input type="text" id="aPath" name="file_path" class="form-control rpg-input"
                                   placeholder="uploads/npcs/mirage.png" maxlength="255">
                        </div>

                        <div class="mb-4">
                            <label for="aFile" class="form-label auth-label">Или загрузить файл (JPG, PNG, WEBP, GIF — до 4 МБ)</label>
                            <input type="file" id="aFile" name="asset_file" class="form-control rpg-file-input"
                                   accept="image/jpeg,image/png,image/webp,image/gif">
                        </div>

                        <button type="submit" class="btn-gold-cta w-100">
                            <span>СОХРАНИТЬ АССЕТ</span>
                            <span class="arrow">&gt;</span>
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="parchment-box">
                    <h2 class="auth-title h5 mb-3">РЕЕСТР АССЕТОВ (<?= count($assetsList) ?>)</h2>
                    <?php if (empty($assetsList)): ?>
                        <p class="parchment-text mb-0">Ассетов пока нет.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Превью</th>
                                        <th>Название</th>
                                        <th>NPC</th>
                                        <th>Тип</th>
                                        <th>Путь</th>
                                        <th class="text-end">Удалить</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assetsList as $a): ?>
                                        <?php $safeAssetUrl = safeUrl((string)$a['file_path']); ?>
                                        <tr>
                                            <td>#<?= (int)$a['id'] ?></td>
                                            <td>
                                                <?php if ($safeAssetUrl !== ''): ?>
                                                    <img src="<?= e($safeAssetUrl) ?>" alt="<?= e($a['title']) ?>" class="asset-thumb-img">
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= e($a['title']) ?></strong></td>
                                            <td><?= e(!empty($a['npc_name']) ? $a['npc_name'] : '—') ?></td>
                                            <td><?= e($a['asset_type']) ?></td>
                                            <td><span class="small"><?= e($safeAssetUrl) ?></span></td>
                                            <td class="text-end">
                                                <form method="POST" action="panel.php?tab=assets" class="d-inline"
                                                      onsubmit="return confirm('Удалить ассет?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete_asset">
                                                    <input type="hidden" name="asset_id" value="<?= (int)$a['id'] ?>">
                                                    <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'items' && $isAdmin): ?>
        <?php
        $curItemType = trim((string)($editingItem['type'] ?? 'misc'));
        if ($curItemType === '') {
            $curItemType = 'misc';
        }
        $isKnownItemType = in_array(mb_strtolower($curItemType), array_map('mb_strtolower', $itemTypesList), true);
        $curItemValue = (int)($editingItem['value'] ?? 0);
        ?>
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="parchment-box auth-card">
                    <span class="auth-kicker">ТАБЛИЦА ITEMS</span>
                    <h2 class="auth-title h5 mb-3">
                        <?= $editingItem ? 'РЕДАКТИРОВАТЬ ПРЕДМЕТ #' . (int)$editingItem['id'] : 'НОВЫЙ ПРЕДМЕТ' ?>
                    </h2>

                    <form method="POST" action="panel.php?tab=items" class="auth-form" id="itemForm">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                        <input type="hidden" name="action" value="save_item">
                        <input type="hidden" name="item_id" value="<?= $editingItem ? (int)$editingItem['id'] : 0 ?>">

                        <div class="mb-3">
                            <label for="iName" class="form-label auth-label">Название (name)</label>
                            <input type="text" id="iName" name="name" class="form-control rpg-input"
                                   value="<?= e($editingItem['name'] ?? '') ?>" required maxlength="120">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label for="iTypeSelect" class="form-label auth-label">Тип предмета (type)</label>
                                <select id="iTypeSelect" name="type_select" class="form-control rpg-input">
                                    <?php foreach ($itemTypesList as $tOption): ?>
                                        <?php $isTypeSel = ($isKnownItemType && mb_strtolower($curItemType) === mb_strtolower($tOption)); ?>
                                        <option value="<?= e($tOption) ?>" <?= $isTypeSel ? 'selected' : '' ?>>
                                            <?= e($tOption) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="__CUSTOM__" <?= !$isKnownItemType ? 'selected' : '' ?>>
                                        + Свой тип...
                                    </option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="iVal" class="form-label auth-label" id="iValueLabel">Значение (value)</label>
                                <input type="number" id="iVal" name="value" class="form-control rpg-input"
                                       value="<?= $curItemValue ?>">
                            </div>
                        </div>

                        <div class="mb-3 <?= $isKnownItemType ? 'd-none' : '' ?>" id="iCustomTypeBox">
                            <label for="iTypeCustom" class="form-label auth-label">Свой тип предмета</label>
                            <input type="text" id="iTypeCustom" name="type_custom" class="form-control rpg-input"
                                   value="<?= e(!$isKnownItemType ? $curItemType : '') ?>"
                                   placeholder="Например: scroll или artifact" maxlength="40">
                        </div>

                        <div class="mb-3 p-3 rounded draft-npcs-box d-none" id="potionHealBox">
                            <label for="potionHealPreset" class="form-label auth-label mb-2">
                                Настройка зелья: сколько HP восстановит
                            </label>
                            <div class="row g-2 align-items-center">
                                <div class="col-sm-6">
                                    <select id="potionHealPreset" class="form-control rpg-input py-1">
                                        <option value="15">+15 HP (Слабое зелье)</option>
                                        <option value="25">+25 HP (Обычное зелье)</option>
                                        <option value="50">+50 HP (Сильное зелье)</option>
                                        <option value="100">+100 HP (Эликсир)</option>
                                        <option value="custom">Своё значение HP...</option>
                                    </select>
                                </div>
                                <div class="col-sm-6">
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="potionHpInput" name="potion_hp"
                                               class="form-control rpg-input py-1"
                                               min="1" max="9999"
                                               value="<?= $curItemValue > 0 ? $curItemValue : 25 ?>">
                                        <span class="input-group-text">HP</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="iDesc" class="form-label auth-label">Описание (description)</label>
                            <textarea id="iDesc" name="description" rows="3" class="form-control rpg-input"><?= e($editingItem['description'] ?? '') ?></textarea>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">
                            <button type="submit" class="btn-gold-cta flex-grow-1">
                                <span><?= $editingItem ? 'СОХРАНИТЬ ПРЕДМЕТ' : 'ДОБАВИТЬ ПРЕДМЕТ' ?></span>
                                <span class="arrow">&gt;</span>
                            </button>
                            <?php if ($editingItem): ?>
                                <a href="panel.php?tab=items" class="nav-pill py-2 px-3">Отмена</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="parchment-box">
                    <h2 class="auth-title h5 mb-3">ПРЕДМЕТЫ (<?= count($itemsList) ?>)</h2>
                    <?php if (empty($itemsList)): ?>
                        <p class="parchment-text mb-0">Предметов пока нет.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Название</th>
                                        <th>Тип</th>
                                        <th>Value</th>
                                        <th class="text-end">Действия</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($itemsList as $it): ?>
                                        <?php $isPotRow = in_array(mb_strtolower(trim((string)$it['type'])), ['potion', 'зелье'], true); ?>
                                        <tr>
                                            <td>#<?= (int)$it['id'] ?></td>
                                            <td>
                                                <strong><?= e($it['name']) ?></strong>
                                                <div class="small opacity-75"><?= e($it['description'] ?? '') ?></div>
                                            </td>
                                            <td><?= e($it['type']) ?></td>
                                            <td>
                                                <?= (int)$it['value'] ?>
                                                <?php if ($isPotRow): ?>
                                                    <span class="small opacity-75">(+<?= (int)$it['value'] ?> HP)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <a href="panel.php?tab=items&amp;edit_item=<?= (int)$it['id'] ?>"
                                                   class="nav-pill py-1 px-2 me-1">Править</a>
                                                <form method="POST" action="panel.php?tab=items" class="d-inline"
                                                      onsubmit="return confirm('Удалить предмет?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete_item">
                                                    <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
                                                    <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'db' && $isAdmin): ?>
        <div class="d-flex gap-2 mb-3 flex-wrap">
            <?php foreach ([
                'balance_settings'  => 'Баланс (balance_settings)',
                'quests'            => 'Квесты (quests)',
                'feedback_messages' => 'Обращения (' . count($feedbackList) . ')',
            ] as $tblKey => $tblTitle): ?>
                <a href="panel.php?tab=db&amp;db_table=<?= $tblKey ?>"
                   class="nav-pill py-1 px-3 text-decoration-none <?= $dbTable === $tblKey ? 'active' : '' ?>">
                    <?= e($tblTitle) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($dbTable === 'balance_settings'): ?>
            <div class="parchment-box">
                <h2 class="auth-title h5 mb-3">НАСТРОЙКИ БАЛАНСА</h2>

                <form method="POST" action="panel.php?tab=db&amp;db_table=balance_settings" class="row g-2 mb-4">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                    <input type="hidden" name="action" value="save_balance">
                    <div class="col-sm-4">
                        <input type="text" name="setting_key" class="form-control rpg-input" placeholder="starting_hp" required>
                    </div>
                    <div class="col-sm-5">
                        <input type="text" name="setting_value" class="form-control rpg-input" placeholder="100" required>
                    </div>
                    <div class="col-sm-3">
                        <button type="submit" class="btn-gold-submit w-100">Сохранить</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Ключ</th>
                                <th>Значение</th>
                                <th class="text-end">Действие</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($balanceList as $bRow): ?>
                                <tr>
                                    <form method="POST" action="panel.php?tab=db&amp;db_table=balance_settings">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                        <input type="hidden" name="action" value="save_balance">
                                        <input type="hidden" name="setting_key" value="<?= e($bRow['setting_key']) ?>">
                                        <td><code><?= e($bRow['setting_key']) ?></code></td>
                                        <td>
                                            <input type="text" name="setting_value" class="form-control rpg-input py-1"
                                                   value="<?= e($bRow['setting_value']) ?>">
                                        </td>
                                        <td class="text-end">
                                            <button type="submit" class="btn-gold-profile py-1 px-3">Обновить</button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($dbTable === 'quests'): ?>
            <div class="parchment-box">
                <h2 class="auth-title h5 mb-3">КВЕСТЫ</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Сценарий</th>
                                <th>Название</th>
                                <th>EXP</th>
                                <th>Золото</th>
                                <th class="text-end">Сохранить</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($questsList as $q): ?>
                                <tr>
                                    <form method="POST" action="panel.php?tab=db&amp;db_table=quests">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                        <input type="hidden" name="action" value="edit_quest">
                                        <input type="hidden" name="quest_id" value="<?= (int)$q['id'] ?>">
                                        <td>#<?= (int)$q['id'] ?></td>
                                        <td><?= e($q['scenario_title'] ?? ('#' . (int)$q['scenario_id'])) ?></td>
                                        <td><input type="text" name="title" class="form-control rpg-input py-1" value="<?= e($q['title']) ?>"></td>
                                        <td><input type="number" name="reward_exp" class="form-control rpg-input py-1" value="<?= (int)$q['reward_exp'] ?>"></td>
                                        <td><input type="number" name="reward_gold" class="form-control rpg-input py-1" value="<?= (int)$q['reward_gold'] ?>"></td>
                                        <td class="text-end"><button type="submit" class="btn-gold-profile py-1 px-2">Ок</button></td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($dbTable === 'feedback_messages'): ?>
            <div class="parchment-box">
                <h2 class="auth-title h5 mb-3">ОБРАЩЕНИЯ ИЗ ПОДВАЛА (<?= count($feedbackList) ?>)</h2>
                <?php if (empty($feedbackList)): ?>
                    <p class="parchment-text mb-0">Сообщений пока нет.</p>
                <?php else: ?>
                    <div class="d-grid gap-3" id="feedbackAccordionList">
                        <?php foreach ($feedbackList as $fb): ?>
                            <?php
                            $fbIdInt = (int)$fb['id'];
                            $resolvedUserId = (int)($fb['fb_user_id'] ?? 0) ?: (int)($fb['matched_user_id'] ?? 0);
                            $hasReply = trim((string)($fb['admin_reply'] ?? '')) !== '';
                            $fullMessage = (string)$fb['message'];
                            $singleLinePreview = trim((string)preg_replace('/\s+/u', ' ', $fullMessage));
                            $senderDisplay = trim((string)($fb['sender_name'] ?? ''));
                            if ($senderDisplay === '') {
                                $senderDisplay = (string)($fb['matched_login'] ?? 'Без имени');
                            }
                            ?>
                            <div class="story-repl-card fb-ticket-card" data-fb-id="<?= $fbIdInt ?>">
                                <div class="fb-ticket-header">
                                    <div class="fb-ticket-meta">
                                        <span class="story-step-num">#<?= $fbIdInt ?></span>
                                        <strong class="fb-sender-name"><?= e($senderDisplay) ?></strong>
                                        <span class="small opacity-75">&lt;<?= e($fb['sender_email']) ?>&gt;</span>
                                        <?php if ($resolvedUserId > 0): ?>
                                            <span class="badge bg-dark">Аккаунт: <?= e($fb['matched_login'] ?? ('#' . $resolvedUserId)) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Гость / без аккаунта</span>
                                        <?php endif; ?>
                                        <?php if ($hasReply): ?>
                                            <span class="badge bg-success">Ответ сохранён в профиле</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Ждёт ответа</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="fb-ticket-actions">
                                        <span class="small opacity-75 text-nowrap"><?= e($fb['created_at']) ?></span>

                                        <button type="button"
                                                class="btn-gold-profile py-1 px-2 fb-toggle-btn"
                                                data-target-panel="fbPanel-<?= $fbIdInt ?>">
                                            Показать полностью
                                        </button>

                                        <?php if ($resolvedUserId > 0): ?>
                                            <a href="panel.php?tab=users&amp;inspect_user=<?= $resolvedUserId ?>"
                                               class="nav-pill py-1 px-2 text-decoration-none">
                                                В профиль
                                            </a>
                                        <?php else: ?>
                                            <span class="nav-pill py-1 px-2 is-disabled-pill" title="У отправителя нет зарегистрированного аккаунта">
                                                Нет профиля
                                            </span>
                                        <?php endif; ?>

                                        <form method="POST"
                                              action="panel.php?tab=db&amp;db_table=feedback_messages"
                                              class="d-inline"
                                              onsubmit="return confirm('Удалить обращение #<?= $fbIdInt ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                            <input type="hidden" name="action" value="delete_feedback">
                                            <input type="hidden" name="feedback_id" value="<?= $fbIdInt ?>">
                                            <button type="submit" class="nav-pill py-1 px-2">Удалить</button>
                                        </form>
                                    </div>
                                </div>

                                <div class="fw-bold mt-2 mb-1"><?= e($fb['subject']) ?></div>

                                <div class="small mb-2 fb-one-line-preview">
                                    <?= e($singleLinePreview) ?>
                                </div>

                                <?php if ($hasReply): ?>
                                    <div class="p-2 rounded small fb-reply-preview">
                                        <strong>Ответ (<?= e($fb['replied_by'] ?? 'admin') ?>):</strong>
                                        <?= e(mb_strimwidth((string)$fb['admin_reply'], 0, 220, '...')) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="fb-collapse-panel" id="fbPanel-<?= $fbIdInt ?>">
                                    <div class="fb-full-message-box p-3 rounded mb-3">
                                        <div class="small fw-bold text-uppercase opacity-75 mb-1">Полный текст сообщения</div>
                                        <div class="repl-preview-text"><?= e($fullMessage) ?></div>
                                    </div>

                                    <form method="POST" action="panel.php?tab=db&amp;db_table=feedback_messages" class="fb-reply-form">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
                                        <input type="hidden" name="action" value="reply_feedback">
                                        <input type="hidden" name="feedback_id" value="<?= $fbIdInt ?>">

                                        <label for="fbReplyInput-<?= $fbIdInt ?>" class="form-label auth-label">
                                            Ответ пользователю (сохранится в его профиле)
                                        </label>
                                        <textarea id="fbReplyInput-<?= $fbIdInt ?>"
                                                  name="admin_reply"
                                                  rows="3"
                                                  class="form-control rpg-input mb-2"
                                                  placeholder="Напишите ответ пользователю..."
                                                  required><?= e((string)($fb['admin_reply'] ?? '')) ?></textarea>

                                        <?php if (!empty($fb['replied_at'])): ?>
                                            <div class="small opacity-75 mb-2">
                                                Последний ответ: <?= e((string)$fb['replied_at']) ?>
                                                <?php if (!empty($fb['replied_by'])): ?>
                                                    (<?= e((string)$fb['replied_by']) ?>)
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="d-flex align-items-center justify-content-end gap-2 flex-wrap">
                                            <button type="button"
                                                    class="nav-pill py-1 px-3 fb-close-btn"
                                                    data-target-panel="fbPanel-<?= $fbIdInt ?>">
                                                Свернуть
                                            </button>
                                            <button type="submit" class="btn-gold-cta py-1 px-3">
                                                <span>СОХРАНИТЬ ОТВЕТ</span>
                                                <span class="arrow">&gt;</span>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="pq-modal-backdrop" id="feedbackModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="fbModalTitle">
    <div class="pq-modal-dialog">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
            <div>
                <div class="small text-uppercase fw-bold opacity-75" id="fbModalMeta">Обращение</div>
                <h2 class="h5 mb-0 fw-bold" id="fbModalTitle">Просмотр обращения</h2>
            </div>
            <button type="button" class="nav-pill py-1 px-2" id="closeFeedbackModalBtn" aria-label="Закрыть">&times;</button>
        </div>

        <div class="p-3 rounded mb-3 pq-modal-message-box">
            <div class="small mb-2">
                <strong>Отправитель:</strong> <span id="fbModalSender"></span> (<span id="fbModalEmail"></span>)
            </div>
            <div id="fbModalMessage" class="pq-modal-message-body"></div>
        </div>

        <form method="POST" action="panel.php?tab=db&amp;db_table=feedback_messages" id="feedbackReplyForm">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['panel_csrf']) ?>">
            <input type="hidden" name="action" value="reply_feedback">
            <input type="hidden" name="feedback_id" id="fbModalIdInput" value="0">

            <div class="mb-3">
                <label for="fbModalReplyTextarea" class="form-label fw-bold small text-uppercase">
                    Ответ пользователю (сохранится в его профиле)
                </label>
                <textarea id="fbModalReplyTextarea" name="admin_reply" rows="4"
                          class="form-control rpg-input"
                          placeholder="Напишите ответ пользователю..." required></textarea>
                <div class="small opacity-75 mt-1" id="fbModalRepliedInfo"></div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="nav-pill py-2 px-3" id="cancelFeedbackModalBtn">Закрыть</button>
                <button type="submit" class="btn-gold-cta py-2 px-4">
                    <span>СОХРАНИТЬ ОТВЕТ</span>
                    <span class="arrow">&gt;</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Ассеты: сначала выбор сюжета -> затем NPC этого сюжета
    const scenarioSelect = document.getElementById('aNpcScenario');
    const npcSelect = document.getElementById('aNpcSelect');
    if (scenarioSelect && npcSelect) {
        const npcsByScenario = <?= json_encode($npcsByScenario, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function rebuildNpcOptions() {
            const sid = String(scenarioSelect.value || '');
            npcSelect.innerHTML = '';

            if (!sid) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = '— Сначала выберите сюжет —';
                npcSelect.appendChild(opt);
                npcSelect.disabled = true;
                return;
            }

            const list = Array.isArray(npcsByScenario[sid]) ? npcsByScenario[sid] : [];
            if (!list.length) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = 'В этом сюжете нет NPC';
                npcSelect.appendChild(opt);
                npcSelect.disabled = true;
                return;
            }

            const defOpt = document.createElement('option');
            defOpt.value = '';
            defOpt.textContent = '— Выберите NPC —';
            npcSelect.appendChild(defOpt);

            list.forEach((name) => {
                const opt = document.createElement('option');
                opt.value = name;
                opt.textContent = name;
                npcSelect.appendChild(opt);
            });

            npcSelect.disabled = false;
        }

        scenarioSelect.addEventListener('change', rebuildNpcOptions);
        rebuildNpcOptions();
    }

    // 2. Предметы: свой тип + настройка HP для зелий
    const typeSelect = document.getElementById('iTypeSelect');
    const customTypeBox = document.getElementById('iCustomTypeBox');
    const customTypeInput = document.getElementById('iTypeCustom');
    const potionBox = document.getElementById('potionHealBox');
    const potionPreset = document.getElementById('potionHealPreset');
    const potionHpInput = document.getElementById('potionHpInput');
    const valueInput = document.getElementById('iVal');
    const valueLabel = document.getElementById('iValueLabel');

    if (typeSelect && valueInput && valueLabel) {
        function getActiveItemType() {
            if (typeSelect.value === '__CUSTOM__') {
                return String(customTypeInput ? customTypeInput.value : '').trim().toLowerCase();
            }
            return String(typeSelect.value || '').trim().toLowerCase();
        }

        function syncPresetToHp() {
            if (!potionPreset || !potionHpInput) return;
            const hpVal = String(Number(potionHpInput.value || 0));
            const hasPreset = Array.from(potionPreset.options).some((o) => o.value === hpVal);
            potionPreset.value = hasPreset ? hpVal : 'custom';
        }

        function syncItemFields() {
            const isCustom = (typeSelect.value === '__CUSTOM__');
            if (customTypeBox) {
                customTypeBox.classList.toggle('d-none', !isCustom);
            }
            if (customTypeInput) {
                customTypeInput.required = isCustom;
            }

            const activeType = getActiveItemType();
            const isPotion = (activeType === 'potion' || activeType === 'зелье');

            if (potionBox) {
                potionBox.classList.toggle('d-none', !isPotion);
            }

            if (isPotion) {
                valueLabel.textContent = 'Восстанавливает HP (value)';
                if (potionHpInput) {
                    const currentHp = Number(valueInput.value || potionHpInput.value || 25);
                    const safeHp = currentHp > 0 ? currentHp : 25;
                    potionHpInput.value = String(safeHp);
                    valueInput.value = String(safeHp);
                    syncPresetToHp();
                }
            } else {
                valueLabel.textContent = 'Значение (value)';
            }
        }

        typeSelect.addEventListener('change', syncItemFields);
        if (customTypeInput) {
            customTypeInput.addEventListener('input', syncItemFields);
        }
        if (potionPreset && potionHpInput) {
            potionPreset.addEventListener('change', function () {
                if (potionPreset.value !== 'custom') {
                    potionHpInput.value = potionPreset.value;
                    valueInput.value = potionPreset.value;
                } else {
                    potionHpInput.focus();
                }
            });
            potionHpInput.addEventListener('input', function () {
                valueInput.value = potionHpInput.value;
                syncPresetToHp();
            });
            valueInput.addEventListener('input', function () {
                if (potionHpInput) {
                    potionHpInput.value = valueInput.value;
                    syncPresetToHp();
                }
            });
        }

        syncItemFields();
    }
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';