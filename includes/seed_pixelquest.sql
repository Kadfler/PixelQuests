-- Полное пересоздание базы данных PixelQuest
DROP DATABASE IF EXISTS `pixelquest_db`;
CREATE DATABASE `pixelquest_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE `pixelquest_db`;

-- 1. Пользователи (профиль, авторизация, роли, аватар)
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

-- 2. Сценарии / кампании
CREATE TABLE `scenarios` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(160) NOT NULL,
    `genre` VARCHAR(80) NOT NULL DEFAULT 'Фэнтези',
    `difficulty` VARCHAR(40) NOT NULL DEFAULT 'Средняя',
    `description` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Локации сценария
CREATE TABLE `locations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `description` TEXT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_locations_scenario` (`scenario_id`),
    CONSTRAINT `fk_locations_scenario`
        FOREIGN KEY (`scenario_id`) REFERENCES `scenarios` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Переходы между локациями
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

-- 5. Узлы / реплики диалогов
CREATE TABLE `dialogues` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scenario_id` INT UNSIGNED NOT NULL,
    `location_id` INT UNSIGNED NULL DEFAULT NULL,
    `node_key` VARCHAR(64) NOT NULL,
    `subtitle_top` VARCHAR(120) NOT NULL DEFAULT 'ДИАЛОГ',
    `speaker` VARCHAR(80) NOT NULL DEFAULT 'ПОВЕСТВОВАТЕЛЬ',
    `side` ENUM('left', 'right') NOT NULL DEFAULT 'left',
    `text` TEXT NOT NULL,
    `subtext` VARCHAR(255) NULL DEFAULT NULL,
    `is_start` TINYINT(1) NOT NULL DEFAULT 0,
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

-- 6. Варианты выбора игрока в диалогах
CREATE TABLE `dialogue_choices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `dialogue_id` INT UNSIGNED NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `next_node_key` VARCHAR(64) NOT NULL DEFAULT 'start',
    `hp_delta` INT NOT NULL DEFAULT 0,
    `gold_delta` INT NOT NULL DEFAULT 0,
    `exp_delta` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_choices_dialogue` (`dialogue_id`),
    CONSTRAINT `fk_choices_dialogue`
        FOREIGN KEY (`dialogue_id`) REFERENCES `dialogues` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Предметы
CREATE TABLE `items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `type` VARCHAR(40) NOT NULL DEFAULT 'misc',
    `description` TEXT NULL,
    `value` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Квесты сценария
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

-- 9. Сохранения игрока (связано с profile.php и play.php)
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

-- 10. Инвентарь в сохранении игрока (связано с profile.php и play.php)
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

-- 11. Прогресс квестов в сохранении игрока (связано с profile.php)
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

-- 12. Настройки баланса
CREATE TABLE `balance_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` VARCHAR(120) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_balance_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Визуальные ассеты
CREATE TABLE `assets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(120) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `asset_type` VARCHAR(40) NOT NULL DEFAULT 'portrait',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Сообщения обратной связи из подвала
CREATE TABLE `feedback_messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sender_name` VARCHAR(80) NOT NULL,
    `sender_email` VARCHAR(120) NOT NULL,
    `subject` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- НАЧАЛЬНЫЕ ДАННЫЕ (SEED)
-- =========================================================

-- Тестовый пользователь (пароль: 123456)
INSERT INTO `users` (`id`, `login`, `email`, `avatar_url`, `password_hash`, `role`, `is_banned`)
VALUES (
    1,
    'bat222',
    'jaxnjksa2n@gmail.com',
    NULL,
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'player',
    0
);

-- Сценарии
INSERT INTO `scenarios` (`id`, `title`, `genre`, `difficulty`, `description`)
VALUES
    (1, 'Перед Ритуалом', 'Драма / Интрига', 'Низкая', 'Ночной разговор у алтаря, где каждое слово меняет судьбу джинна и его стража.'),
    (2, 'Шёпот Забытой Башни', 'Мистика / Арканум', 'Средняя', 'Ночной подъём на башню мага, где каждая тень хранит секрет.');

-- Локации
INSERT INTO `locations` (`id`, `scenario_id`, `title`, `description`)
VALUES
    (1, 1, 'Алтарь Сумерек', 'Мерцающие свечи освещают янтарный сосуд и каменные плиты.'),
    (2, 1, 'Тайный Проход', 'Узкий коридор за потайной дверью с эхом далёких шагов.'),
    (3, 2, 'Порог Башни', 'Кованые ворота и тусклый фонарь на каменном столбе.');

INSERT INTO `location_transitions` (`scenario_id`, `from_location_id`, `to_location_id`, `label`)
VALUES
    (1, 1, 2, 'Пройти за потайной камень');

-- Диалоги для сценария 1
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `side`, `text`, `subtext`, `is_start`)
VALUES
    (1, 1, 1, 'start', 'ПЕРЕД РИТУАЛОМ', 'МИРАЖ', 'left', 'Она джинн.', 'Древний дух, заточённый в янтарном сосуде.', 1),
    (2, 1, 1, 'bargain', 'СДЕЛКА В ТЕНЯХ', 'МИРАЖ', 'left', 'Мне нужна лишь горсть монет и твоё любопытство. Взамен я покажу тайный ход.', 'Пламя свечей дрогнуло золотым отблеском.', 0),
    (3, 1, 1, 'spark', 'ИСКРА РИТУАЛА', 'МИРАЖ', 'left', 'Осторожнее! Мана кусается, но щедро одаривает смелых.', 'Из трещины высыпалось немного золота (-10 HP, +25 золота, +25 EXP).', 0);

-- Варианты выборов
INSERT INTO `dialogue_choices` (`dialogue_id`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`)
VALUES
    (1, 'Спросить, какую цену просит джинн за помощь', 'bargain', 0, -10, 15),
    (1, 'Коснуться золотой печати на сосуде', 'spark', -10, 25, 25),
    (2, 'Начать сцену сначала', 'start', 0, 0, 0),
    (3, 'Вернуться к началу диалога', 'start', 0, 0, 0);

-- Диалог для сценария 2
INSERT INTO `dialogues` (`id`, `scenario_id`, `location_id`, `node_key`, `subtitle_top`, `speaker`, `side`, `text`, `subtext`, `is_start`)
VALUES
    (4, 2, 3, 'start', 'У ПОРОГА БАШНИ', 'СТРАЖ БАШНИ', 'left', 'Стой, путник. Верхние ступени открыты только тем, кто знает пароль.', 'Фонарь на столбе мигнул тревожным светом.', 1);

INSERT INTO `dialogue_choices` (`dialogue_id`, `label`, `next_node_key`, `hp_delta`, `gold_delta`, `exp_delta`)
VALUES
    (4, 'Предъявить янтарный знак и подняться', 'start', 0, 10, 20);

-- Предметы
INSERT INTO `items` (`id`, `name`, `type`, `description`, `value`)
VALUES
    (1, 'Малое зелье лечения', 'potion', 'Восстанавливает немного здоровья в пути.', 25),
    (2, 'Янтарный ключ', 'key', 'Тёплый на ощупь ключ с узором полумесяца.', 10),
    (3, 'Свиток искры', 'scroll', 'Оставляет золотую пыль и прибавляет опыт.', 30),
    (4, 'Кошель с монетами', 'misc', 'Звонкая связка мелких монет для сделок.', 15);

-- Квесты
INSERT INTO `quests` (`id`, `scenario_id`, `title`, `description`, `reward_exp`, `reward_gold`)
VALUES
    (1, 1, 'Тайна янтарного сосуда', 'Узнать правду о джинне у Алтаря Сумерек.', 30, 20),
    (2, 2, 'Подъём в Забытую Башню', 'Пройти мимо стража у входа в башню.', 40, 25);

-- Сохранение и стартовый инвентарь для пользователя id=1
INSERT INTO `game_saves` (`id`, `user_id`, `scenario_id`, `current_location_id`, `current_node_key`, `hp`, `max_hp`, `gold`, `exp`)
VALUES (1, 1, 1, 1, 'start', 100, 100, 50, 0);

INSERT INTO `player_inventory` (`save_id`, `item_id`, `quantity`)
VALUES
    (1, 1, 2),
    (1, 2, 1),
    (1, 3, 1);

INSERT INTO `player_quests` (`save_id`, `quest_id`, `status`)
VALUES (1, 1, 'active');

INSERT INTO `balance_settings` (`setting_key`, `setting_value`)
VALUES
    ('starting_hp', '100'),
    ('starting_gold', '50');

USE `pixelquest_db`;

ALTER TABLE `dialogues`
ADD COLUMN `speaker_avatar` VARCHAR(255) NULL DEFAULT NULL AFTER `speaker`;

UPDATE `dialogues`
SET `speaker_avatar` = 'uploads/npcs/mirage.png'
WHERE `scenario_id` = 1;

UPDATE `dialogues`
SET `speaker_avatar` = 'uploads/npcs/guard.png'
WHERE `scenario_id` = 2;