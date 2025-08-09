<?php
/**
 * Migrado - API de Estudo
 * Endpoints: start_session, get_session, end_session, stats, disciplines
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'POST':
            switch ($action) {
                case 'start':
                    handleStartSession();
                    break;
                case 'end':
                    handleEndSession();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        case 'GET':
            switch ($action) {
                case 'session':
                    handleGetSession();
                    break;
                case 'stats':
                    handleStudyStats();
                    break;
                case 'disciplines':
                    handleGetDisciplines();
                    break;
                case 'progress':
                    handleStudyProgress();
                    break;
                case 'ranking':
                    handleStudyRanking();
                    break;
                case 'dashboard':
                    handleDashboardData();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        default:
            errorResponse('Método não permitido', 405);
    }
    
} catch (Exception $e) {
    error_log("Erro na API de estudo: " . $e->getMessage());
    errorResponse('Erro interno do servidor', 500);
}

/**
 * Iniciar sessão de estudo
 */
function handleStartSession() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    $disciplineId = isset($input['discipline_id']) ? (int)$input['discipline_id'] : null;
    $studyMode = $input['study_mode'] ?? 'review'; // review, new, mixed
    $cardLimit = min(50, max(5, (int)($input['card_limit'] ?? 20)));
    
    $db = getDB();
    
    // Buscar cards para estudo baseado no modo
    $cards = [];
    
    switch ($studyMode) {
        case 'review':
            // Cards para revisão
            $where = "cp.user_id = ? AND cp.next_review <= NOW()";
            $params = [$userId];
            
            if ($disciplineId) {
                $where .= " AND f.discipline_id = ?";
                $params[] = $disciplineId;
            }
            
            $params[] = $cardLimit;
            
            $stmt = $db->prepare("
                SELECT f.*, d.name as discipline_name, d.color as discipline_color,
                       cp.ease_factor, cp.interval_days, cp.repetitions, cp.total_reviews
                FROM card_progress cp
                JOIN flashcards f ON cp.flashcard_id = f.id
                JOIN disciplines d ON f.discipline_id = d.id
                WHERE {$where}
                ORDER BY cp.next_review ASC
                LIMIT ?
            ");
            $stmt->execute($params);
            $cards = $stmt->fetchAll();
            break;
            
        case 'new':
            // Cards novos (nunca estudados)
            $where = "(f.user_id = ? OR f.is_public = 1) AND f.id NOT IN (
                SELECT flashcard_id FROM card_progress WHERE user_id = ?
            )";
            $params = [$userId, $userId];
            
            if ($disciplineId) {
                $where .= " AND f.discipline_id = ?";
                $params[] = $disciplineId;
            }
            
            $params[] = $cardLimit;
            
            $stmt = $db->prepare("
                SELECT f.*, d.name as discipline_name, d.color as discipline_color,
                       u.name as author_name
                FROM flashcards f
                JOIN disciplines d ON f.discipline_id = d.id
                JOIN users u ON f.user_id = u.id
                WHERE {$where}
                ORDER BY f.created_at DESC
                LIMIT ?
            ");
            $stmt->execute($params);
            $cards = $stmt->fetchAll();
            break;
            
        case 'mixed':
            // Misturar cards para revisão e novos
            $reviewLimit = ceil($cardLimit * 0.7); // 70% revisão
            $newLimit = $cardLimit - $reviewLimit; // 30% novos
            
            // Cards para revisão
            $where = "cp.user_id = ? AND cp.next_review <= NOW()";
            $params = [$userId];
            
            if ($disciplineId) {
                $where .= " AND f.discipline_id = ?";
                $params[] = $disciplineId;
            }
            
            $params[] = $reviewLimit;
            
            $stmt = $db->prepare("
                SELECT f.*, d.name as discipline_name, d.color as discipline_color,
                       cp.ease_factor, cp.interval_days, cp.repetitions, cp.total_reviews,
                       'review' as card_type
                FROM card_progress cp
                JOIN flashcards f ON cp.flashcard_id = f.id
                JOIN disciplines d ON f.discipline_id = d.id
                WHERE {$where}
                ORDER BY cp.next_review ASC
                LIMIT ?
            ");
            $stmt->execute($params);
            $reviewCards = $stmt->fetchAll();
            
            // Cards novos
            $where = "(f.user_id = ? OR f.is_public = 1) AND f.id NOT IN (
                SELECT flashcard_id FROM card_progress WHERE user_id = ?
            )";
            $params = [$userId, $userId];
            
            if ($disciplineId) {
                $where .= " AND f.discipline_id = ?";
                $params[] = $disciplineId;
            }
            
            $params[] = $newLimit;
            
            $stmt = $db->prepare("
                SELECT f.*, d.name as discipline_name, d.color as discipline_color,
                       u.name as author_name, 'new' as card_type
                FROM flashcards f
                JOIN disciplines d ON f.discipline_id = d.id
                JOIN users u ON f.user_id = u.id
                WHERE {$where}
                ORDER BY RAND()
                LIMIT ?
            ");
            $stmt->execute($params);
            $newCards = $stmt->fetchAll();
            
            // Misturar arrays
            $cards = array_merge($reviewCards, $newCards);
            shuffle($cards);
            break;
    }
    
    if (empty($cards)) {
        errorResponse('Nenhum card disponível para estudo');
    }
    
    // Salvar sessão na sessão PHP
    $_SESSION['study_session'] = [
        'user_id' => $userId,
        'discipline_id' => $disciplineId,
        'study_mode' => $studyMode,
        'cards' => $cards,
        'current_index' => 0,
        'start_time' => time(),
        'answers' => [],
        'total_time' => 0
    ];
    
    successResponse([
        'session_id' => session_id(),
        'total_cards' => count($cards),
        'study_mode' => $studyMode,
        'discipline_id' => $disciplineId,
        'current_card' => $cards[0] ?? null
    ], 'Sessão de estudo iniciada');
}

/**
 * Obter dados da sessão atual
 */
function handleGetSession() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    if (!isset($_SESSION['study_session']) || $_SESSION['study_session']['user_id'] !== $userId) {
        errorResponse('Nenhuma sessão de estudo ativa');
    }
    
    $session = $_SESSION['study_session'];
    $currentIndex = $session['current_index'];
    $cards = $session['cards'];
    
    if ($currentIndex >= count($cards)) {
        errorResponse('Sessão de estudo finalizada');
    }
    
    $currentCard = $cards[$currentIndex];
    $progress = [
        'current' => $currentIndex + 1,
        'total' => count($cards),
        'percentage' => round((($currentIndex + 1) / count($cards)) * 100, 1)
    ];
    
    successResponse([
        'card' => $currentCard,
        'progress' => $progress,
        'session_info' => [
            'study_mode' => $session['study_mode'],
            'discipline_id' => $session['discipline_id'],
            'start_time' => $session['start_time'],
            'elapsed_time' => time() - $session['start_time']
        ]
    ]);
}

/**
 * Finalizar sessão de estudo
 */
function handleEndSession() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    if (!isset($_SESSION['study_session']) || $_SESSION['study_session']['user_id'] !== $userId) {
        errorResponse('Nenhuma sessão de estudo ativa');
    }
    
    $session = $_SESSION['study_session'];
    $totalTime = time() - $session['start_time'];
    $cardsStudied = count($session['answers']);
    $correctAnswers = 0;
    
    // Contar respostas corretas
    foreach ($session['answers'] as $answer) {
        if ($answer['quality'] >= 3) {
            $correctAnswers++;
        }
    }
    
    $db = getDB();
    
    // Registrar sessão no banco
    $points = $cardsStudied * (int)getSystemSetting('points_per_card_studied', 10);
    
    $stmt = $db->prepare("
        INSERT INTO study_sessions 
        (user_id, discipline_id, cards_studied, correct_answers, total_time, points_earned, session_date)
        VALUES (?, ?, ?, ?, ?, ?, CURDATE())
        ON DUPLICATE KEY UPDATE
        cards_studied = cards_studied + VALUES(cards_studied),
        correct_answers = correct_answers + VALUES(correct_answers),
        total_time = total_time + VALUES(total_time),
        points_earned = points_earned + VALUES(points_earned)
    ");
    $stmt->execute([
        $userId, 
        $session['discipline_id'], 
        $cardsStudied, 
        $correctAnswers, 
        $totalTime, 
        $points
    ]);
    
    // Atualizar streak e contadores do usuário
    updateUserStreak($userId);
    
    // Log da atividade
    logActivity(
        $userId, 
        'card_studied', 
        "Completou sessão de estudo: {$cardsStudied} cards em " . gmdate("H:i:s", $totalTime),
        null,
        'session',
        $points
    );
    
    // Verificar conquistas
    checkAchievements($userId);
    
    // Limpar sessão
    unset($_SESSION['study_session']);
    
    $accuracy = $cardsStudied > 0 ? round(($correctAnswers / $cardsStudied) * 100, 1) : 0;
    
    successResponse([
        'summary' => [
            'cards_studied' => $cardsStudied,
            'correct_answers' => $correctAnswers,
            'accuracy' => $accuracy,
            'total_time' => $totalTime,
            'points_earned' => $points,
            'time_per_card' => $cardsStudied > 0 ? round($totalTime / $cardsStudied, 1) : 0
        ]
    ], 'Sessão finalizada com sucesso');
}

/**
 * Estatísticas de estudo
 */
function handleStudyStats() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $period = $_GET['period'] ?? '30'; // dias
    $disciplineId = $_GET['discipline_id'] ?? null;
    
    $db = getDB();
    
    // Estatísticas gerais
    $where = "user_id = ? AND session_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)";
    $params = [$userId, $period];
    
    if ($disciplineId) {
        $where .= " AND discipline_id = ?";
        $params[] = $disciplineId;
    }
    
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_sessions,
            SUM(cards_studied) as total_cards,
            SUM(correct_answers) as total_correct,
            SUM(total_time) as total_time,
            AVG(correct_answers / NULLIF(cards_studied, 0)) * 100 as avg_accuracy,
            MAX(cards_studied) as best_session
        FROM study_sessions 
        WHERE {$where}
    ");
    $stmt->execute($params);
    $stats = $stmt->fetch();
    
    // Progresso diário
    $stmt = $db->prepare("
        SELECT 
            session_date,
            SUM(cards_studied) as cards,
            SUM(correct_answers) as correct,
            SUM(total_time) as time,
            SUM(points_earned) as points
        FROM study_sessions 
        WHERE {$where}
        GROUP BY session_date
        ORDER BY session_date DESC
    ");
    $stmt->execute($params);
    $dailyProgress = $stmt->fetchAll();
    
    // Progresso por disciplina
    $stmt = $db->prepare("
        SELECT 
            d.name,
            d.color,
            SUM(ss.cards_studied) as cards,
            SUM(ss.correct_answers) as correct,
            SUM(ss.total_time) as time,
            AVG(ss.correct_answers / NULLIF(ss.cards_studied, 0)) * 100 as accuracy
        FROM study_sessions ss
        JOIN disciplines d ON ss.discipline_id = d.id
        WHERE ss.user_id = ? AND ss.session_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        GROUP BY d.id, d.name, d.color
        ORDER BY cards DESC
    ");
    $stmt->execute([$userId, $period]);
    $byDiscipline = $stmt->fetchAll();
    
    // Cards para revisão hoje
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM card_progress cp
        WHERE cp.user_id = ? AND DATE(cp.next_review) <= CURDATE()
    ");
    $stmt->execute([$userId]);
    $reviewToday = $stmt->fetch()['count'];
    
    successResponse([
        'stats' => $stats,
        'daily_progress' => $dailyProgress,
        'by_discipline' => $byDiscipline,
        'review_today' => $reviewToday
    ]);
}

/**
 * Obter disciplinas
 */
function handleGetDisciplines() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $db = getDB();
    
    $stmt = $db->prepare("
        SELECT 
            d.*,
            COUNT(DISTINCT f.id) as total_cards,
            COUNT(DISTINCT CASE WHEN f.user_id = ? THEN f.id END) as my_cards,
            COUNT(DISTINCT cp.id) as studied_cards,
            COUNT(DISTINCT CASE WHEN cp.next_review <= NOW() THEN cp.id END) as review_cards
        FROM disciplines d
        LEFT JOIN flashcards f ON d.id = f.discipline_id AND (f.user_id = ? OR f.is_public = 1)
        LEFT JOIN card_progress cp ON f.id = cp.flashcard_id AND cp.user_id = ?
        WHERE d.is_active = 1
        GROUP BY d.id
        ORDER BY d.name
    ");
    $stmt->execute([$userId, $userId, $userId]);
    $disciplines = $stmt->fetchAll();
    
    successResponse(['disciplines' => $disciplines]);
}

/**
 * Progresso de estudo detalhado
 */
function handleStudyProgress() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $db = getDB();
    
    // Progresso geral
    $stmt = $db->prepare("
        SELECT 
            u.total_points,
            u.level,
            u.current_streak,
            u.max_streak,
            u.daily_goal,
            u.cards_studied_today,
            us.total_cards_studied,
            us.total_study_time,
            us.achievements_earned
        FROM users u
        LEFT JOIN user_stats us ON u.id = us.id
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    $progress = $stmt->fetch();
    
    // Progresso semanal
    $stmt = $db->prepare("
        SELECT 
            YEARWEEK(session_date) as week,
            SUM(cards_studied) as cards,
            SUM(total_time) as time,
            AVG(correct_answers / NULLIF(cards_studied, 0)) * 100 as accuracy
        FROM study_sessions 
        WHERE user_id = ? AND session_date >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
        GROUP BY YEARWEEK(session_date)
        ORDER BY week DESC
    ");
    $stmt->execute([$userId]);
    $weeklyProgress = $stmt->fetchAll();
    
    // Metas e objetivos
    $dailyGoalProgress = $progress['cards_studied_today'] / max(1, $progress['daily_goal']) * 100;
    
    // Próximo nível (baseado em pontos)
    $nextLevelPoints = ($progress['level'] * 1000) + 500; // Fórmula simples
    $pointsToNextLevel = max(0, $nextLevelPoints - $progress['total_points']);
    
    successResponse([
        'progress' => $progress,
        'weekly_progress' => $weeklyProgress,
        'goals' => [
            'daily_goal_progress' => min(100, round($dailyGoalProgress, 1)),
            'points_to_next_level' => $pointsToNextLevel,
            'next_level' => $progress['level'] + 1
        ]
    ]);
}

/**
 * Ranking de estudo
 */
function handleStudyRanking() {
    $period = $_GET['period'] ?? 'week'; // week, month, all
    $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));
    
    $db = getDB();
    
    $dateFilter = '';
    switch ($period) {
        case 'week':
            $dateFilter = "AND ss.session_date >= DATE_SUB(CURDATE(), INTERVAL 1 WEEK)";
            break;
        case 'month':
            $dateFilter = "AND ss.session_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
            break;
        case 'all':
        default:
            $dateFilter = "";
            break;
    }
    
    if ($period === 'all') {
        // Ranking por pontos totais
        $stmt = $db->prepare("
            SELECT 
                u.id,
                u.name,
                u.avatar,
                u.total_points as points,
                u.level,
                u.current_streak,
                ROW_NUMBER() OVER (ORDER BY u.total_points DESC) as position
            FROM users u
            WHERE u.is_active = 1
            ORDER BY u.total_points DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
    } else {
        // Ranking por período
        $stmt = $db->prepare("
            SELECT 
                u.id,
                u.name,
                u.avatar,
                u.level,
                u.current_streak,
                SUM(ss.cards_studied) as cards_studied,
                SUM(ss.points_earned) as points,
                SUM(ss.total_time) as study_time,
                AVG(ss.correct_answers / NULLIF(ss.cards_studied, 0)) * 100 as accuracy,
                ROW_NUMBER() OVER (ORDER BY SUM(ss.points_earned) DESC) as position
            FROM users u
            JOIN study_sessions ss ON u.id = ss.user_id
            WHERE u.is_active = 1 {$dateFilter}
            GROUP BY u.id
            ORDER BY points DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
    }
    
    $ranking = $stmt->fetchAll();
    
    successResponse([
        'ranking' => $ranking,
        'period' => $period
    ]);
}

/**
 * Dados para dashboard
 */
function handleDashboardData() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $db = getDB();
    
    // Estatísticas principais
    $stmt = $db->prepare("
        SELECT 
            u.name,
            u.total_points,
            u.level,
            u.current_streak,
            u.max_streak,
            u.daily_goal,
            u.cards_studied_today,
            us.total_cards_studied,
            us.cards_created,
            us.total_study_time,
            us.achievements_earned
        FROM users u
        LEFT JOIN user_stats us ON u.id = us.id
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    $userStats = $stmt->fetch();
    
    // Cards para revisão hoje
    $stmt = $db->prepare("
        SELECT COUNT(*) as count
        FROM card_progress cp
        WHERE cp.user_id = ? AND DATE(cp.next_review) <= CURDATE()
    ");
    $stmt->execute([$userId]);
    $reviewToday = $stmt->fetch()['count'];
    
    // Atividades recentes
    $stmt = $db->prepare("
        SELECT activity_type, description, points_earned, created_at
        FROM user_activities
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recentActivities = $stmt->fetchAll();
    
    // Progresso semanal
    $stmt = $db->prepare("
        SELECT 
            DATE(session_date) as date,
            SUM(cards_studied) as cards,
            SUM(points_earned) as points
        FROM study_sessions 
        WHERE user_id = ? AND session_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(session_date)
        ORDER BY date ASC
    ");
    $stmt->execute([$userId]);
    $weeklyProgress = $stmt->fetchAll();
    
    // Ranking atual
    $stmt = $db->prepare("
        SELECT ranking_position
        FROM user_ranking
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    $ranking = $stmt->fetch();
    
    // Conquistas recentes
    $stmt = $db->prepare("
        SELECT a.name, a.description, a.icon, a.badge_color, ua.earned_at
        FROM user_achievements ua
        JOIN achievements a ON ua.achievement_id = a.id
        WHERE ua.user_id = ?
        ORDER BY ua.earned_at DESC
        LIMIT 3
    ");
    $stmt->execute([$userId]);
    $recentAchievements = $stmt->fetchAll();
    
    // Calcular precisão geral
    $accuracy = 0;
    if ($userStats['total_cards_studied'] > 0) {
        $stmt = $db->prepare("
            SELECT AVG(correct_reviews / NULLIF(total_reviews, 0)) * 100 as accuracy
            FROM card_progress
            WHERE user_id = ? AND total_reviews > 0
        ");
        $stmt->execute([$userId]);
        $result = $stmt->fetch();
        $accuracy = round($result['accuracy'] ?? 0, 1);
    }
    
    // Meta diária
    $dailyGoalProgress = min(100, round(($userStats['cards_studied_today'] / max(1, $userStats['daily_goal'])) * 100, 1));
    
    successResponse([
        'user_stats' => $userStats,
        'review_today' => $reviewToday,
        'recent_activities' => $recentActivities,
        'weekly_progress' => $weeklyProgress,
        'ranking_position' => $ranking['ranking_position'] ?? null,
        'recent_achievements' => $recentAchievements,
        'accuracy' => $accuracy,
        'daily_goal_progress' => $dailyGoalProgress
    ]);
}

?>

