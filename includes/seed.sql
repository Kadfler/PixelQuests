-- =========================================================
-- PixelQuest — Полная схема БД и начальные данные (SEED)
-- Сверено с кодом проекта: panel.php, play.php, profile.php
-- =========================================================

DROP DATABASE IF EXISTS `pixelquest_db`;
CREATE DATABASE `pixelquest_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE `pixelquest_db`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------
-- 1. ПОЛЬЗОВАТЕЛИ
-- ---------------------------------------------------------
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `login` VARCHAR(32) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `avatar_url` VARCHAR(255) NULL DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('player', 'gm', 'admin') NOT NULL DEFAULT 'player',
    `is_banned` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_login` (`login`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 2. СЦЕНАРИИ, ЛОКАЦИИ, ПЕРЕХОДЫ, NPC
-- ---------------------------------------------------------
CREATE TABLE `scenarios` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(160) NOT NULL,
    `genre` VARCHAR(80) NOT NULL DEFAULT 'Фэнтези',
    `difficulty` VARCHAR(40) NOT NULL DEFAULT 'Средняя',
    `description` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `locations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `description` TEXT NULL,
    `map_image` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_locations_scenario` (`scenario_id`),
    CONSTRAINT `fk_locations_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `location_transitions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `from_location_id` INT UNSIGNED NOT NULL,
    `to_location_id` INT UNSIGNED NOT NULL,
    `label` VARCHAR(160) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_trans_scenario` (`scenario_id`),
    CONSTRAINT `fk_trans_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_trans_from`
        FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_trans_to`
        FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `scenario_npcs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `avatar_url` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_scenario_npcs_scenario` (`scenario_id`),
    CONSTRAINT `fk_scenario_npcs_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 3. ДИАЛОГИ И ВАРИАНТЫ ВЫБОРА
--    (dialogue_choices: со всеми колонками, которые пишет панель ГМа)
-- ---------------------------------------------------------
CREATE TABLE `dialogues` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `location_id` INT UNSIGNED NULL DEFAULT NULL,
    `node_key` VARCHAR(64) NOT NULL,
    `subtitle_top` VARCHAR(120) NOT NULL DEFAULT 'ДИАЛОГ',
    `speaker` VARCHAR(80) NOT NULL DEFAULT 'ПОВЕСТВОВАТЕЛЬ',
    `speaker_avatar` VARCHAR(255) NULL DEFAULT NULL,
    `side` ENUM('left', 'right') NOT NULL DEFAULT 'left',
    `text` TEXT NOT NULL,
    `subtext` VARCHAR(255) NULL DEFAULT NULL,
    `is_start` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_dialogues_scenario_node` (`scenario_id`, `node_key`),
    KEY `idx_dialogues_location` (`location_id`),
    CONSTRAINT `fk_dialogues_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_dialogues_location`
        FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dialogue_choices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `dialogue_id` INT UNSIGNED NOT NULL,
    `node_key` VARCHAR(64) NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `next_node_key` VARCHAR(64) NOT NULL DEFAULT 'start',
    `hp_delta` INT NOT NULL DEFAULT 0,
    `gold_delta` INT NOT NULL DEFAULT 0,
    `exp_delta` INT NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_choices_dialogue` (`dialogue_id`),
    KEY `idx_choices_scenario` (`scenario_id`),
    CONSTRAINT `fk_choices_dialogue`
        FOREIGN KEY (`dialogue_id`) REFERENCES `dialogues` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 4. ПРЕДМЕТЫ, КВЕСТЫ, СОХРАНЕНИЯ, ИНВЕНТАРЬ
-- ---------------------------------------------------------
CREATE TABLE `items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `type` VARCHAR(40) NOT NULL DEFAULT 'misc',
    `description` TEXT NULL,
    `value` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `quests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(160) NOT NULL,
    `description` TEXT NULL,
    `reward_exp` INT NOT NULL DEFAULT 25,
    `reward_gold` INT NOT NULL DEFAULT 15,
    PRIMARY KEY (`id`),
    KEY `idx_quests_scenario` (`scenario_id`),
    CONSTRAINT `fk_quests_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `game_saves` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `scenario_id` INT UNSIGNED NOT NULL,
    `current_location_id` INT UNSIGNED NOT NULL,
    `current_node_key` VARCHAR(64) NOT NULL DEFAULT 'start',
    `hp` INT NOT NULL DEFAULT 100,
    `max_hp` INT NOT NULL DEFAULT 100,
    `gold` INT NOT NULL DEFAULT 50,
    `exp` INT NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_saves_user_scenario` (`user_id`, `scenario_id`),
    KEY `idx_saves_scenario` (`scenario_id`),
    KEY `idx_saves_location` (`current_location_id`),
    CONSTRAINT `fk_saves_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_saves_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_saves_location`
        FOREIGN KEY (`current_location_id`) REFERENCES `locations` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `player_inventory` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `save_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_inv_save_item` (`save_id`, `item_id`),
    KEY `idx_inv_item` (`item_id`),
    CONSTRAINT `fk_inv_save`
        FOREIGN KEY (`save_id`) REFERENCES `game_saves` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_inv_item`
        FOREIGN KEY (`item_id`) REFERENCES `items` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `player_quests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `save_id` INT UNSIGNED NOT NULL,
    `quest_id` INT UNSIGNED NOT NULL,
    `status` ENUM('active', 'completed', 'failed') NOT NULL DEFAULT 'active',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pq_save_quest` (`save_id`, `quest_id`),
    KEY `idx_pq_quest` (`quest_id`),
    CONSTRAINT `fk_pq_save`
        FOREIGN KEY (`save_id`) REFERENCES `game_saves` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_pq_quest`
        FOREIGN KEY (`quest_id`) REFERENCES `quests` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 5. ПИНЫ НА КАРТЕ
--    (колонки ровно те, что запрашивает код: x_percent, y_percent, label, note)
-- ---------------------------------------------------------
CREATE TABLE `location_pins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `location_id` INT UNSIGNED NOT NULL,
    `x_percent` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `y_percent` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    `label` VARCHAR(100) NOT NULL,
    `note` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pins_location` (`location_id`),
    CONSTRAINT `fk_pins_location`
        FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- 6. БАЛАНС, АССЕТЫ, ОБРАТНАЯ СВЯЗЬ
-- ---------------------------------------------------------
CREATE TABLE `balance_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` VARCHAR(120) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_balance_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(120) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `asset_type` VARCHAR(40) NOT NULL DEFAULT 'portrait',
    `npc_name` VARCHAR(80) NULL DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `feedback_messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `sender_name` VARCHAR(80) NOT NULL,
    `sender_email` VARCHAR(120) NOT NULL,
    `subject` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `admin_reply` TEXT NULL DEFAULT NULL,
    `replied_at` TIMESTAMP NULL DEFAULT NULL,
    `replied_by` VARCHAR(80) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =========================================================
-- SEED: 1. ПОЛЬЗОВАТЕЛИ (игрок + 5 ГМ-мастеров, пароль: 123456)
-- =========================================================
INSERT INTO `users` (`id`, `login`, `email`, `avatar_url`, `password_hash`, `role`, `is_banned`)
VALUES
    (1, 'bat222',    'jaxnjksa2n@gmail.com',       NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'player', 0),
    (2, 'gm_lyra',   'gm.lyra@pixelquest.local',   NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gm', 0),
    (3, 'gm_vortex', 'gm.vortex@pixelquest.local', NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gm', 0),
    (4, 'gm_mira',   'gm.mira@pixelquest.local',   NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gm', 0),
    (5, 'gm_sorrow', 'gm.sorrow@pixelquest.local', NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gm', 0),
    (6, 'gm_kron',   'gm.kron@pixelquest.local',   NULL, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gm', 0);


-- =========================================================
-- SEED: 2. СЦЕНАРИИ, ЛОКАЦИИ, NPC И ПИНЫ НА КАРТЕ
-- =========================================================
INSERT INTO `scenarios` (`id`, `title`, `genre`, `difficulty`, `description`)
VALUES
    (1, 'Перед Ритуалом',           'Драма / Интрига',   'Низкая',  'Ночной разговор у алтаря, где каждое слово меняет судьбу джинна и его стража.'),
    (2, 'Шёпот Забытой Башни',      'Мистика / Арканум', 'Средняя', 'Ночной подъём на башню мага, где каждая тень хранит секрет.'),
    (3, 'Пепел Старого Гримуара',   'Тёмное фэнтези',    'Высокая', 'Обсерватория за заброшенным садом, где страницы книги шепчут правду.'),
    (4, 'Фонари Сумеречного Порта', 'Приключение',       'Средняя', 'Туманный причал перед отплытием ночного парома к дальним островам.');

INSERT INTO `locations` (`id`, `scenario_id`, `title`, `description`, `map_image`)
VALUES
    (1, 1, 'Алтарь Сумерек',           'Мерцающие свечи освещают янтарный сосуд и каменные плиты.', NULL),
    (2, 2, 'Порог Забытой Башни',      'Кованые ворота, винтовая лестница и тусклый фонарь на столбе.', NULL),
    (3, 3, 'Зал Старого Гримуара',     'Высокие полки с пыльными фолиантами и бронзовая пюпитр-стойка.', NULL),
    (4, 4, 'Причал Туманных Фонарей',  'Мокрые доски пирса, швартовые канаты и огоньки далёкого маяка.', NULL);

INSERT INTO `scenario_npcs` (`id`, `scenario_id`, `name`, `avatar_url`)
VALUES
    (1, 1, 'МИРАЖ',           'uploads/npcs/mirage.png'),
    (2, 2, 'СТРАЖ БАШНИ',     'uploads/npcs/guard.png'),
    (3, 3, 'АРХИВАРИУС КЕЙЛ', 'uploads/npcs/keil.png'),
    (4, 4, 'ЛОЦМАН МАРТА',    'uploads/npcs/marta.png');

INSERT INTO `location_pins` (`location_id`, `x_percent`, `y_percent`, `label`, `note`)
VALUES
    (1, 30.00, 40.00, 'Алтарь Сумерек',          'Место ночного ритуала: янтарный сосуд на каменных плитах.'),
    (2, 50.00, 30.00, 'Порог Забытой Башни',     'Страж у ворот требует пароль или отгадку загадки.'),
    (3, 45.00, 55.00, 'Зал Старого Гримуара',    'Пюпитр с бронзовой стойкой: здесь пропали три страницы.'),
    (4, 60.00, 45.00, 'Причал Туманных Фонарей', 'Ночной паром отходит, когда рассеется туман.');


-- =========================================================
-- SEED: 3. РЕПЛИКИ И ВАРИАНТЫ ВЫБОРА
-- (в dialogue_choices добавлены scenario_id, node_key и sort_order)
-- =========================================================
-- Сценарий 1 (NPC: МИРАЖ, локация 1)
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `speaker_avatar`, `side`, `text`, `subtext`, `is_start`, `sort_order`)
VALUES
    (1, 1, 1, 'start',   'ПЕРЕД РИТУАЛОМ', 'МИРАЖ', 'uploads/npcs/mirage.png', 'left', 'Она джинн, заточённый в янтарном сосуде. Не бойся — я давно ждал собеседника.', 'Пламя свечей лениво качнулось.', 1, 10),
    (2, 1, 1, 'bargain', 'СДЕЛКА В ТЕНЯХ', 'МИРАЖ', 'uploads/npcs/mirage.png', 'left', 'Мне нужна лишь горсть монет и твоё любопытство. Взамен я подскажу верный ход.', 'Янтарь вспыхнул тёплым светом.', 0, 20),
    (3, 1, 1, 'spark',   'ИСКРА РИТУАЛА',  'МИРАЖ', 'uploads/npcs/mirage.png', 'left', 'Осторожнее! Мана кусается, но щедро одаривает смелых (-10 HP, +25 золота, +25 EXP).', 'Золотая пыль осела на камнях.', 0, 30);

INSERT INTO `dialogue_choices` (`scenario_id`, `dialogue_id`, `node_key`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`, `sort_order`)
VALUES
    (1, 1, 'start',   'Спросить о цене помощи',           'bargain', 0, -10, 15, 10),
    (1, 1, 'start',   'Коснуться золотой печати сосуда',  'spark',  -10,  25, 25, 20),
    (1, 2, 'bargain', 'Принять условия сделки',           'spark',    0, -10, 20, 10),
    (1, 2, 'bargain', 'Вернуться к началу разговора',     'start',    0,   0,  0, 20),
    (1, 3, 'spark',   'Перевести дух и начать сначала',   'start',    0,   0,  0, 10),
    (1, 3, 'spark',   'Обсудить сделку ещё раз',          'bargain',  0,   0, 10, 20);

-- Сценарий 2 (NPC: СТРАЖ БАШНИ, локация 2)
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `speaker_avatar`, `side`, `text`, `subtext`, `is_start`, `sort_order`)
VALUES
    (4, 2, 2, 'start',  'У ПОРОГА БАШНИ', 'СТРАЖ БАШНИ', 'uploads/npcs/guard.png', 'left', 'Стой, путник. Верхние ступени открыты только тем, кто знает пароль.', 'Алебарда тихо звякнула о камень.', 1, 10),
    (5, 2, 2, 'riddle', 'ЗАГАДКА СТРАЖА', 'СТРАЖ БАШНИ', 'uploads/npcs/guard.png', 'left', 'Что растёт без корней и молчит громче бури? Ответишь верно — пройдёшь.', 'Фонарь мигнул ровным жёлтым светом.', 0, 20),
    (6, 2, 2, 'pass',   'ПУТЬ НАВЕРХ',    'СТРАЖ БАШНИ', 'uploads/npcs/guard.png', 'left', 'Верно, это тень. Поднимайся осторожно — наверху неспокойно (+15 EXP).', 'Тяжёлые створки сдвинулись.', 0, 30);

INSERT INTO `dialogue_choices` (`scenario_id`, `dialogue_id`, `node_key`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`, `sort_order`)
VALUES
    (2, 4, 'start',  'Попросить загадку вместо пароля',  'riddle',  0,   0, 10, 10),
    (2, 4, 'start',  'Предложить стражу монет на масло', 'pass',    0, -10, 15, 20),
    (2, 5, 'riddle', 'Ответить: «Тень»',                 'pass',    0,   0, 20, 10),
    (2, 5, 'riddle', 'Ошибиться и поспешить к двери',    'start', -10,   0,  5, 20),
    (2, 6, 'pass',   'Осмотреться у ворот ещё раз',      'start',   0,   5, 10, 10),
    (2, 6, 'pass',   'Вспомнить загадку стража',         'riddle',  0,   0,  5, 20);

-- Сценарий 3 (NPC: АРХИВАРИУС КЕЙЛ, локация 3)
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `speaker_avatar`, `side`, `text`, `subtext`, `is_start`, `sort_order`)
VALUES
    (7, 3, 3, 'start',  'ЗАЛ ГРИМУАРА',     'АРХИВАРИУС КЕЙЛ', 'uploads/npcs/keil.png', 'left', 'Бумага не любит сырости и торопливых рук. Зачем ты открыл этот зал?', 'Перо замерло над чернильницей.', 1, 10),
    (8, 3, 3, 'pages',  'ВЫРВАННЫЕ ЛИСТЫ',  'АРХИВАРИУС КЕЙЛ', 'uploads/npcs/keil.png', 'left', 'Три страницы пропали прошлой ночью. Кто-то искал ключ к старому шифру.', 'В зале пахнет старой кожей и воском.', 0, 20),
    (9, 3, 3, 'cipher', 'ШИФР НАБЛЮДАТЕЛЯ', 'АРХИВАРИУС КЕЙЛ', 'uploads/npcs/keil.png', 'left', 'Если соберёшь знаки воедино, гримуар откроет правду (+20 EXP, +15 золота).', 'На пюпитре проступил серебристый след.', 0, 30);

INSERT INTO `dialogue_choices` (`scenario_id`, `dialogue_id`, `node_key`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`, `sort_order`)
VALUES
    (3, 7, 'start',  'Спросить о пропавших страницах', 'pages',   0,   0, 15, 10),
    (3, 7, 'start',  'Осмотреть пюпитр без спроса',    'cipher', -5,  15, 20, 20),
    (3, 8, 'pages',  'Помочь проверить полки',         'cipher',  0,  10, 20, 10),
    (3, 8, 'pages',  'Вернуться ко входу в зал',       'start',   0,   0,  0, 20),
    (3, 9, 'cipher', 'Записать шифр в дневник',        'start',   0,  15, 25, 10),
    (3, 9, 'cipher', 'Сверить знаки с архивариусом',   'pages',   0,   5, 15, 20);

-- Сценарий 4 (NPC: ЛОЦМАН МАРТА, локация 4)
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `speaker_avatar`, `side`, `text`, `subtext`, `is_start`, `sort_order`)
VALUES
    (10, 4, 4, 'start', 'ТУМАННЫЙ ПРИЧАЛ', 'ЛОЦМАН МАРТА', 'uploads/npcs/marta.png', 'left', 'Паром отойдёт, как только рассеется туман. У тебя есть билет или дело к воде?', 'Волна тихо ударилась о сваю.', 1, 10),
    (11, 4, 4, 'cargo', 'НОЧНОЙ ГРУЗ',     'ЛОЦМАН МАРТА', 'uploads/npcs/marta.png', 'left', 'На борту ящики с маяка — хрупкие и тяжёлые. Поможешь закрепить — заплачу.', 'Фонарь на мачте качнулся.', 0, 20),
    (12, 4, 4, 'sails', 'ВЫХОД В МОРЕ',    'ЛОЦМАН МАРТА', 'uploads/npcs/marta.png', 'left', 'Канаты отданы! Держись крепче, впереди нас ждёт открытая вода (+20 золота, +20 EXP).', 'Гудок парома разнёсся над гаванью.', 0, 30);

INSERT INTO `dialogue_choices` (`scenario_id`, `dialogue_id`, `node_key`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`, `sort_order`)
VALUES
    (4, 10, 'start', 'Предложить помощь с грузом', 'cargo',  0,   0, 15, 10),
    (4, 10, 'start', 'Сразу подняться на борт',    'sails',  0,  -5, 15, 20),
    (4, 11, 'cargo', 'Закрепить ящики на палубе',  'sails', -5,  20, 20, 10),
    (4, 11, 'cargo', 'Вернуться к краю причала',   'start',  0,   0,  0, 20),
    (4, 12, 'sails', 'Посмотреть на огни маяка',   'start',  0,  10, 15, 10),
    (4, 12, 'sails', 'Проверить груз в трюме',     'cargo',  0,  15, 10, 20);


-- =========================================================
-- SEED: 4. ПРЕДМЕТЫ, КВЕСТЫ, СОХРАНЕНИЯ, ИНВЕНТАРЬ И БАЛАНС
-- =========================================================
INSERT INTO `items` (`id`, `name`, `type`, `description`, `value`)
VALUES
    (1, 'Малое зелье лечения', 'potion', 'Восстанавливает 25 HP в пути.', 25),
    (2, 'Янтарный ключ',       'key',    'Тёплый на ощупь ключ с узором полумесяца.', 10),
    (3, 'Свиток искры',        'scroll', 'Оставляет золотую пыль и прибавляет опыт.', 30),
    (4, 'Кошель с монетами',   'misc',   'Звонкая связка мелких монет для сделок.', 15);

INSERT INTO `quests` (`id`, `scenario_id`, `title`, `description`, `reward_exp`, `reward_gold`)
VALUES
    (1, 1, 'Тайна янтарного сосуда',     'Узнать правду о джинне у Алтаря Сумерек.', 30, 20),
    (2, 2, 'Подъём в Забытую Башню',     'Ответить на загадку стража и пройти наверх.', 40, 25),
    (3, 3, 'Листы Старого Гримуара',     'Разобраться с пропажей страниц в архиве.', 45, 30),
    (4, 4, 'Ночной рейс лоцмана Марты',  'Подготовить паром к выходу в туман.', 35, 25);

-- Сохранения для игрока (id=1) и ГМ-мастеров (id=2..6)
INSERT INTO `game_saves` (`id`, `user_id`, `scenario_id`, `current_location_id`, `current_node_key`, `hp`, `max_hp`, `gold`, `exp`)
VALUES
    (1, 1, 1, 1, 'start', 100, 100, 50, 0),
    (2, 2, 1, 1, 'start', 100, 100, 60, 10),
    (3, 3, 2, 2, 'start', 100, 100, 55, 10);

INSERT INTO `player_inventory` (`save_id`, `item_id`, `quantity`)
VALUES
    (1, 1, 2),
    (1, 2, 1),
    (1, 3, 1),
    (2, 4, 1),
    (3, 1, 1);

INSERT INTO `player_quests` (`save_id`, `quest_id`, `status`)
VALUES
    (1, 1, 'active'),
    (2, 1, 'active'),
    (3, 2, 'active');

INSERT INTO `balance_settings` (`setting_key`, `setting_value`)
VALUES
    ('starting_hp', '100'),
    ('starting_gold', '50');
