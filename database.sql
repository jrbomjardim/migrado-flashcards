-- Migrado - Sistema de Flashcards Médicos
-- Banco de dados completo com todas as funcionalidades

-- Configurações iniciais
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";

-- Criação do banco de dados
CREATE DATABASE IF NOT EXISTS `migrado` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `migrado`;

-- Tabela de usuários
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `university` varchar(255) DEFAULT NULL,
  `user_type` enum('student','premium','admin') DEFAULT 'student',
  `avatar` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `total_points` int(11) DEFAULT 0,
  `level` int(11) DEFAULT 1,
  `current_streak` int(11) DEFAULT 0,
  `max_streak` int(11) DEFAULT 0,
  `cards_studied_today` int(11) DEFAULT 0,
  `daily_goal` int(11) DEFAULT 20,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `last_login` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_user_type` (`user_type`),
  KEY `idx_total_points` (`total_points`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de disciplinas médicas
CREATE TABLE `disciplines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inserindo disciplinas médicas pré-definidas
INSERT INTO `disciplines` (`name`, `description`, `color`, `icon`) VALUES
('Anatomia', 'Estudo da estrutura do corpo humano', '#64748b', 'body'),
('Fisiologia', 'Funcionamento dos sistemas corporais', '#3b82f6', 'heart'),
('Patologia', 'Estudo das doenças', '#6366f1', 'virus'),
('Farmacologia', 'Medicamentos e suas ações', '#8b5cf6', 'pill'),
('Cardiologia', 'Sistema cardiovascular', '#06b6d4', 'heart-pulse'),
('Neurologia', 'Sistema nervoso', '#14b8a6', 'brain'),
('Pneumologia', 'Sistema respiratório', '#10b981', 'lungs'),
('Gastroenterologia', 'Sistema digestivo', '#0ea5e9', 'stomach'),
('Endocrinologia', 'Sistema endócrino', '#8b5cf6', 'gland'),
('Nefrologia', 'Sistema renal', '#1e40af', 'kidney'),
('Hematologia', 'Sistema hematológico', '#4338ca', 'blood'),
('Oncologia', 'Estudo do câncer', '#475569', 'cancer'),
('Infectologia', 'Doenças infecciosas', '#0891b2', 'bacteria'),
('Cirurgia Geral', 'Procedimentos cirúrgicos', '#0f766e', 'scalpel'),
('Medicina Interna', 'Clínica médica geral', '#1e3a8a', 'stethoscope');

-- Tabela de flashcards
CREATE TABLE `flashcards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `discipline_id` int(11) NOT NULL,
  `question` text NOT NULL,
  `answer` text NOT NULL,
  `category` varchar(255) DEFAULT NULL,
  `tags` text DEFAULT NULL,
  `difficulty` enum('easy','medium','hard') DEFAULT 'medium',
  `is_public` tinyint(1) DEFAULT 0,
  `likes_count` int(11) DEFAULT 0,
  `views_count` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_discipline_id` (`discipline_id`),
  KEY `idx_difficulty` (`difficulty`),
  KEY `idx_is_public` (`is_public`),
  KEY `idx_created_at` (`created_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`discipline_id`) REFERENCES `disciplines` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de sessões de estudo
CREATE TABLE `study_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `discipline_id` int(11) DEFAULT NULL,
  `cards_studied` int(11) DEFAULT 0,
  `correct_answers` int(11) DEFAULT 0,
  `total_time` int(11) DEFAULT 0, -- em segundos
  `points_earned` int(11) DEFAULT 0,
  `session_date` date NOT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_discipline_id` (`discipline_id`),
  KEY `idx_session_date` (`session_date`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`discipline_id`) REFERENCES `disciplines` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de progresso dos cards (repetição espaçada)
CREATE TABLE `card_progress` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `flashcard_id` int(11) NOT NULL,
  `ease_factor` decimal(3,2) DEFAULT 2.50, -- Algoritmo SM-2
  `interval_days` int(11) DEFAULT 1,
  `repetitions` int(11) DEFAULT 0,
  `last_reviewed` timestamp NULL DEFAULT NULL,
  `next_review` timestamp NULL DEFAULT NULL,
  `quality_responses` text DEFAULT NULL, -- JSON com histórico de respostas
  `total_reviews` int(11) DEFAULT 0,
  `correct_reviews` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_card` (`user_id`, `flashcard_id`),
  KEY `idx_next_review` (`next_review`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_flashcard_id` (`flashcard_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`flashcard_id`) REFERENCES `flashcards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de grupos de estudo
CREATE TABLE `study_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `discipline_id` int(11) DEFAULT NULL,
  `creator_id` int(11) NOT NULL,
  `is_public` tinyint(1) DEFAULT 1,
  `max_members` int(11) DEFAULT 50,
  `current_members` int(11) DEFAULT 1,
  `avatar` varchar(255) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_discipline_id` (`discipline_id`),
  KEY `idx_creator_id` (`creator_id`),
  KEY `idx_is_public` (`is_public`),
  FOREIGN KEY (`discipline_id`) REFERENCES `disciplines` (`id`) ON DELETE SET NULL,
  FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de membros dos grupos
CREATE TABLE `group_members` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `role` enum('member','moderator','admin') DEFAULT 'member',
  `joined_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_group_user` (`group_id`, `user_id`),
  KEY `idx_group_id` (`group_id`),
  KEY `idx_user_id` (`user_id`),
  FOREIGN KEY (`group_id`) REFERENCES `study_groups` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de mensagens dos grupos
CREATE TABLE `group_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `message_type` enum('text','image','file','card_share') DEFAULT 'text',
  `attachment_url` varchar(500) DEFAULT NULL,
  `shared_card_id` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_group_id` (`group_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_shared_card_id` (`shared_card_id`),
  FOREIGN KEY (`group_id`) REFERENCES `study_groups` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`shared_card_id`) REFERENCES `flashcards` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de mensagens privadas
CREATE TABLE `private_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sender_id` (`sender_id`),
  KEY `idx_receiver_id` (`receiver_id`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_created_at` (`created_at`),
  FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de seguidores
CREATE TABLE `user_follows` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `follower_id` int(11) NOT NULL,
  `following_id` int(11) NOT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_follow` (`follower_id`, `following_id`),
  KEY `idx_follower_id` (`follower_id`),
  KEY `idx_following_id` (`following_id`),
  FOREIGN KEY (`follower_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`following_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de conquistas/badges
CREATE TABLE `achievements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `points_required` int(11) DEFAULT 0,
  `condition_type` enum('points','streak','cards_created','cards_studied','time_studied') NOT NULL,
  `condition_value` int(11) NOT NULL,
  `badge_color` varchar(50) DEFAULT '#3b82f6',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_condition_type` (`condition_type`),
  KEY `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inserindo conquistas pré-definidas
INSERT INTO `achievements` (`name`, `description`, `icon`, `condition_type`, `condition_value`, `badge_color`) VALUES
('Primeiro Passo', 'Estudou seu primeiro card', 'star', 'cards_studied', 1, '#10b981'),
('Dedicado', 'Manteve uma sequência de 7 dias', 'fire', 'streak', 7, '#f59e0b'),
('Persistente', 'Manteve uma sequência de 30 dias', 'trophy', 'streak', 30, '#ef4444'),
('Criador', 'Criou 10 cards', 'plus', 'cards_created', 10, '#8b5cf6'),
('Estudioso', 'Estudou 100 cards', 'book', 'cards_studied', 100, '#3b82f6'),
('Mestre', 'Estudou 1000 cards', 'crown', 'cards_studied', 1000, '#f59e0b'),
('Maratonista', 'Estudou por 10 horas', 'clock', 'time_studied', 36000, '#06b6d4'),
('Pontuador', 'Alcançou 1000 pontos', 'target', 'points', 1000, '#ec4899');

-- Tabela de conquistas dos usuários
CREATE TABLE `user_achievements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `achievement_id` int(11) NOT NULL,
  `earned_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_achievement` (`user_id`, `achievement_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_achievement_id` (`achievement_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`achievement_id`) REFERENCES `achievements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de curtidas em cards
CREATE TABLE `card_likes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `flashcard_id` int(11) NOT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_card_like` (`user_id`, `flashcard_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_flashcard_id` (`flashcard_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`flashcard_id`) REFERENCES `flashcards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de atividades do usuário
CREATE TABLE `user_activities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `activity_type` enum('login','card_created','card_studied','achievement_earned','group_joined','message_sent') NOT NULL,
  `description` text NOT NULL,
  `related_id` int(11) DEFAULT NULL, -- ID relacionado (card, achievement, etc.)
  `related_type` enum('card','achievement','group','message','discipline') DEFAULT NULL,
  `points_earned` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_activity_type` (`activity_type`),
  KEY `idx_created_at` (`created_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de configurações do sistema
CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(255) NOT NULL UNIQUE,
  `setting_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inserindo configurações padrão
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('student_card_limit', '20', 'Limite mensal de cards para usuários estudantes'),
('premium_card_limit', '-1', 'Limite mensal de cards para usuários premium (-1 = ilimitado)'),
('points_per_card_studied', '10', 'Pontos ganhos por card estudado'),
('points_per_card_created', '5', 'Pontos ganhos por card criado'),
('daily_goal_default', '20', 'Meta diária padrão de cards'),
('max_group_members', '50', 'Número máximo de membros por grupo'),
('site_name', 'Migrado', 'Nome do site'),
('site_description', 'Plataforma de estudos médicos com flashcards', 'Descrição do site');

-- Tabela de logs do sistema
CREATE TABLE `system_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Triggers para atualizar contadores automaticamente

-- Trigger para atualizar likes_count em flashcards
DELIMITER $$
CREATE TRIGGER update_card_likes_count_insert 
AFTER INSERT ON card_likes 
FOR EACH ROW 
BEGIN
    UPDATE flashcards 
    SET likes_count = likes_count + 1 
    WHERE id = NEW.flashcard_id;
END$$

CREATE TRIGGER update_card_likes_count_delete 
AFTER DELETE ON card_likes 
FOR EACH ROW 
BEGIN
    UPDATE flashcards 
    SET likes_count = likes_count - 1 
    WHERE id = OLD.flashcard_id;
END$$

-- Trigger para atualizar current_members em study_groups
CREATE TRIGGER update_group_members_count_insert 
AFTER INSERT ON group_members 
FOR EACH ROW 
BEGIN
    UPDATE study_groups 
    SET current_members = current_members + 1 
    WHERE id = NEW.group_id;
END$$

CREATE TRIGGER update_group_members_count_delete 
AFTER DELETE ON group_members 
FOR EACH ROW 
BEGIN
    UPDATE study_groups 
    SET current_members = current_members - 1 
    WHERE id = OLD.group_id;
END$$

DELIMITER ;

-- Índices adicionais para performance
CREATE INDEX idx_users_level ON users(level);
CREATE INDEX idx_users_current_streak ON users(current_streak);
CREATE INDEX idx_flashcards_created_at ON flashcards(created_at);
CREATE INDEX idx_study_sessions_session_date ON study_sessions(session_date);
CREATE INDEX idx_card_progress_next_review ON card_progress(next_review);
CREATE INDEX idx_group_messages_created_at ON group_messages(created_at);

-- Views para relatórios

-- View de estatísticas dos usuários
CREATE VIEW user_stats AS
SELECT 
    u.id,
    u.name,
    u.email,
    u.user_type,
    u.total_points,
    u.level,
    u.current_streak,
    u.max_streak,
    COUNT(DISTINCT f.id) as cards_created,
    COUNT(DISTINCT ss.id) as study_sessions,
    COALESCE(SUM(ss.cards_studied), 0) as total_cards_studied,
    COALESCE(SUM(ss.total_time), 0) as total_study_time,
    COUNT(DISTINCT ua.id) as achievements_earned,
    u.created_at as member_since
FROM users u
LEFT JOIN flashcards f ON u.id = f.user_id
LEFT JOIN study_sessions ss ON u.id = ss.user_id
LEFT JOIN user_achievements ua ON u.id = ua.user_id
GROUP BY u.id;

-- View de ranking de usuários
CREATE VIEW user_ranking AS
SELECT 
    u.id,
    u.name,
    u.total_points,
    u.level,
    u.current_streak,
    ROW_NUMBER() OVER (ORDER BY u.total_points DESC) as ranking_position
FROM users u
WHERE u.is_active = 1
ORDER BY u.total_points DESC;

-- View de cards para revisão
CREATE VIEW cards_for_review AS
SELECT 
    cp.user_id,
    cp.flashcard_id,
    f.question,
    f.answer,
    f.difficulty,
    d.name as discipline_name,
    cp.next_review,
    cp.interval_days,
    cp.repetitions,
    cp.ease_factor
FROM card_progress cp
JOIN flashcards f ON cp.flashcard_id = f.id
JOIN disciplines d ON f.discipline_id = d.id
WHERE cp.next_review <= NOW()
ORDER BY cp.next_review ASC;

COMMIT;

