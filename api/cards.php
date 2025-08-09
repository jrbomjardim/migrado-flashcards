<?php
/**
 * Migrado - API de Flashcards
 * Endpoints: create, list, update, delete, like, study
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'POST':
            switch ($action) {
                case 'create':
                    handleCreateCard();
                    break;
                case 'like':
                    handleLikeCard();
                    break;
                case 'study':
                    handleStudyCard();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        case 'GET':
            switch ($action) {
                case 'list':
                    handleListCards();
                    break;
                case 'my':
                    handleMyCards();
                    break;
                case 'public':
                    handlePublicCards();
                    break;
                case 'review':
                    handleCardsForReview();
                    break;
                case 'stats':
                    handleCardStats();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        case 'PUT':
            if (isset($_GET['id'])) {
                handleUpdateCard();
            } else {
                errorResponse('ID do card é obrigatório');
            }
            break;
            
        case 'DELETE':
            if (isset($_GET['id'])) {
                handleDeleteCard();
            } else {
                errorResponse('ID do card é obrigatório');
            }
            break;
            
        default:
            errorResponse('Método não permitido', 405);
    }
    
} catch (Exception $e) {
    error_log("Erro na API de cards: " . $e->getMessage());
    errorResponse('Erro interno do servidor', 500);
}

/**
 * Criar novo flashcard
 */
function handleCreateCard() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $required = ['question', 'answer', 'discipline_id'];
    foreach ($required as $field) {
        if (!isset($input[$field]) || empty(trim($input[$field]))) {
            errorResponse("Campo {$field} é obrigatório");
        }
    }
    
    $question = sanitizeInput($input['question']);
    $answer = sanitizeInput($input['answer']);
    $disciplineId = (int)$input['discipline_id'];
    $category = sanitizeInput($input['category'] ?? '');
    $tags = sanitizeInput($input['tags'] ?? '');
    $difficulty = in_array($input['difficulty'] ?? 'medium', ['easy', 'medium', 'hard']) 
        ? $input['difficulty'] : 'medium';
    $isPublic = isset($input['is_public']) ? (bool)$input['is_public'] : false;
    
    $db = getDB();
    
    // Verificar limite de cards para usuários estudantes
    if ($auth['user_type'] === 'student') {
        $limit = (int)getSystemSetting('student_card_limit', 20);
        
        $stmt = $db->prepare("
            SELECT COUNT(*) as count 
            FROM flashcards 
            WHERE user_id = ? AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())
        ");
        $stmt->execute([$userId]);
        $result = $stmt->fetch();
        
        if ($result['count'] >= $limit) {
            errorResponse("Limite mensal de {$limit} cards atingido. Faça upgrade para Premium!");
        }
    }
    
    // Verificar se disciplina existe
    $stmt = $db->prepare("SELECT id FROM disciplines WHERE id = ? AND is_active = 1");
    $stmt->execute([$disciplineId]);
    if (!$stmt->fetch()) {
        errorResponse('Disciplina não encontrada');
    }
    
    // Inserir card
    $stmt = $db->prepare("
        INSERT INTO flashcards (user_id, discipline_id, question, answer, category, tags, difficulty, is_public) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $disciplineId, $question, $answer, $category, $tags, $difficulty, $isPublic]);
    
    $cardId = $db->lastInsertId();
    
    // Buscar card criado com informações da disciplina
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color,
               u.name as author_name
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        JOIN users u ON f.user_id = u.id
        WHERE f.id = ?
    ");
    $stmt->execute([$cardId]);
    $card = $stmt->fetch();
    
    // Log da atividade
    $points = (int)getSystemSetting('points_per_card_created', 5);
    logActivity($userId, 'card_created', "Criou o card: " . substr($question, 0, 50) . "...", $cardId, 'card', $points);
    
    // Verificar conquistas
    checkAchievements($userId);
    
    successResponse($card, 'Card criado com sucesso');
}

/**
 * Listar cards com filtros
 */
function handleListCards() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $disciplineId = $_GET['discipline_id'] ?? null;
    $difficulty = $_GET['difficulty'] ?? null;
    $search = $_GET['search'] ?? '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;
    
    $db = getDB();
    
    // Construir query
    $where = ["(f.user_id = ? OR f.is_public = 1)"];
    $params = [$userId];
    
    if ($disciplineId) {
        $where[] = "f.discipline_id = ?";
        $params[] = $disciplineId;
    }
    
    if ($difficulty) {
        $where[] = "f.difficulty = ?";
        $params[] = $difficulty;
    }
    
    if ($search) {
        $where[] = "(f.question LIKE ? OR f.answer LIKE ? OR f.tags LIKE ?)";
        $searchTerm = "%{$search}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    $whereClause = implode(' AND ', $where);
    
    // Contar total
    $stmt = $db->prepare("
        SELECT COUNT(*) as total
        FROM flashcards f
        WHERE {$whereClause}
    ");
    $stmt->execute($params);
    $total = $stmt->fetch()['total'];
    
    // Buscar cards
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color,
               u.name as author_name,
               (SELECT COUNT(*) FROM card_likes WHERE flashcard_id = f.id) as likes_count,
               (SELECT COUNT(*) FROM card_likes WHERE flashcard_id = f.id AND user_id = ?) as user_liked
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        JOIN users u ON f.user_id = u.id
        WHERE {$whereClause}
        ORDER BY f.created_at DESC
        LIMIT ? OFFSET ?
    ");
    
    // Adicionar userId para verificar like
    array_unshift($params, $userId);
    $stmt->execute($params);
    $cards = $stmt->fetchAll();
    
    successResponse([
        'cards' => $cards,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

/**
 * Listar meus cards
 */
function handleMyCards() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;
    
    $db = getDB();
    
    // Contar total
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM flashcards WHERE user_id = ?");
    $stmt->execute([$userId]);
    $total = $stmt->fetch()['total'];
    
    // Buscar cards
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color,
               f.likes_count, f.views_count
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        WHERE f.user_id = ?
        ORDER BY f.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$userId, $limit, $offset]);
    $cards = $stmt->fetchAll();
    
    successResponse([
        'cards' => $cards,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

/**
 * Listar cards públicos
 */
function handlePublicCards() {
    $disciplineId = $_GET['discipline_id'] ?? null;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;
    
    $db = getDB();
    
    $where = "f.is_public = 1";
    $params = [];
    
    if ($disciplineId) {
        $where .= " AND f.discipline_id = ?";
        $params[] = $disciplineId;
    }
    
    // Contar total
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM flashcards f WHERE {$where}");
    $stmt->execute($params);
    $total = $stmt->fetch()['total'];
    
    // Buscar cards
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color,
               u.name as author_name, f.likes_count, f.views_count
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        JOIN users u ON f.user_id = u.id
        WHERE {$where}
        ORDER BY f.likes_count DESC, f.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute($params);
    $cards = $stmt->fetchAll();
    
    successResponse([
        'cards' => $cards,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

/**
 * Cards para revisão
 */
function handleCardsForReview() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $disciplineId = $_GET['discipline_id'] ?? null;
    $limit = min(50, max(5, (int)($_GET['limit'] ?? 20)));
    
    $db = getDB();
    
    $where = "cp.user_id = ? AND cp.next_review <= NOW()";
    $params = [$userId];
    
    if ($disciplineId) {
        $where .= " AND f.discipline_id = ?";
        $params[] = $disciplineId;
    }
    
    $params[] = $limit;
    
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color,
               cp.ease_factor, cp.interval_days, cp.repetitions, cp.next_review,
               cp.total_reviews, cp.correct_reviews
        FROM card_progress cp
        JOIN flashcards f ON cp.flashcard_id = f.id
        JOIN disciplines d ON f.discipline_id = d.id
        WHERE {$where}
        ORDER BY cp.next_review ASC
        LIMIT ?
    ");
    $stmt->execute($params);
    $cards = $stmt->fetchAll();
    
    successResponse(['cards' => $cards]);
}

/**
 * Estudar card (registrar resposta)
 */
function handleStudyCard() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['card_id']) || !isset($input['quality'])) {
        errorResponse('ID do card e qualidade da resposta são obrigatórios');
    }
    
    $cardId = (int)$input['card_id'];
    $quality = max(0, min(5, (int)$input['quality'])); // 0-5
    $studyTime = max(1, (int)($input['study_time'] ?? 30)); // segundos
    
    $db = getDB();
    
    // Verificar se card existe
    $stmt = $db->prepare("
        SELECT f.*, d.id as discipline_id 
        FROM flashcards f 
        JOIN disciplines d ON f.discipline_id = d.id
        WHERE f.id = ?
    ");
    $stmt->execute([$cardId]);
    $card = $stmt->fetch();
    
    if (!$card) {
        errorResponse('Card não encontrado');
    }
    
    // Buscar ou criar progresso do card
    $stmt = $db->prepare("
        SELECT * FROM card_progress 
        WHERE user_id = ? AND flashcard_id = ?
    ");
    $stmt->execute([$userId, $cardId]);
    $progress = $stmt->fetch();
    
    if (!$progress) {
        // Criar novo progresso
        $stmt = $db->prepare("
            INSERT INTO card_progress (user_id, flashcard_id, ease_factor, interval_days, repetitions) 
            VALUES (?, ?, 2.5, 1, 0)
        ");
        $stmt->execute([$userId, $cardId]);
        
        $progress = [
            'ease_factor' => 2.5,
            'interval_days' => 1,
            'repetitions' => 0,
            'total_reviews' => 0,
            'correct_reviews' => 0,
            'quality_responses' => '[]'
        ];
    }
    
    // Calcular próxima revisão usando algoritmo SM-2
    $nextReview = calculateNextReview(
        $quality, 
        $progress['ease_factor'], 
        $progress['interval_days'], 
        $progress['repetitions']
    );
    
    // Atualizar histórico de respostas
    $responses = json_decode($progress['quality_responses'] ?? '[]', true);
    $responses[] = [
        'quality' => $quality,
        'timestamp' => date('Y-m-d H:i:s'),
        'study_time' => $studyTime
    ];
    
    // Manter apenas últimas 50 respostas
    if (count($responses) > 50) {
        $responses = array_slice($responses, -50);
    }
    
    $correctReviews = $progress['correct_reviews'] + ($quality >= 3 ? 1 : 0);
    $totalReviews = $progress['total_reviews'] + 1;
    
    // Atualizar progresso
    $stmt = $db->prepare("
        UPDATE card_progress 
        SET ease_factor = ?, interval_days = ?, repetitions = ?, 
            last_reviewed = NOW(), next_review = ?, 
            quality_responses = ?, total_reviews = ?, correct_reviews = ?,
            updated_at = NOW()
        WHERE user_id = ? AND flashcard_id = ?
    ");
    $stmt->execute([
        $nextReview['ease_factor'],
        $nextReview['interval_days'],
        $nextReview['repetitions'],
        $nextReview['next_review'],
        json_encode($responses),
        $totalReviews,
        $correctReviews,
        $userId,
        $cardId
    ]);
    
    // Atualizar views do card
    $stmt = $db->prepare("UPDATE flashcards SET views_count = views_count + 1 WHERE id = ?");
    $stmt->execute([$cardId]);
    
    // Registrar sessão de estudo
    $today = date('Y-m-d');
    $stmt = $db->prepare("
        INSERT INTO study_sessions (user_id, discipline_id, cards_studied, correct_answers, total_time, points_earned, session_date)
        VALUES (?, ?, 1, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        cards_studied = cards_studied + 1,
        correct_answers = correct_answers + ?,
        total_time = total_time + ?,
        points_earned = points_earned + ?
    ");
    
    $points = (int)getSystemSetting('points_per_card_studied', 10);
    $correctAnswer = $quality >= 3 ? 1 : 0;
    
    $stmt->execute([
        $userId, $card['discipline_id'], $correctAnswer, $studyTime, $points, $today,
        $correctAnswer, $studyTime, $points
    ]);
    
    // Atualizar contador diário do usuário
    $stmt = $db->prepare("
        UPDATE users 
        SET cards_studied_today = cards_studied_today + 1
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    
    // Atualizar streak
    updateUserStreak($userId);
    
    // Log da atividade
    logActivity($userId, 'card_studied', "Estudou: " . substr($card['question'], 0, 50) . "...", $cardId, 'card', $points);
    
    // Verificar conquistas
    checkAchievements($userId);
    
    successResponse([
        'next_review' => $nextReview['next_review'],
        'interval_days' => $nextReview['interval_days'],
        'points_earned' => $points,
        'accuracy' => $totalReviews > 0 ? round(($correctReviews / $totalReviews) * 100, 1) : 0
    ], 'Resposta registrada com sucesso');
}

/**
 * Curtir/descurtir card
 */
function handleLikeCard() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['card_id'])) {
        errorResponse('ID do card é obrigatório');
    }
    
    $cardId = (int)$input['card_id'];
    
    $db = getDB();
    
    // Verificar se card existe
    $stmt = $db->prepare("SELECT id FROM flashcards WHERE id = ?");
    $stmt->execute([$cardId]);
    if (!$stmt->fetch()) {
        errorResponse('Card não encontrado');
    }
    
    // Verificar se já curtiu
    $stmt = $db->prepare("SELECT id FROM card_likes WHERE user_id = ? AND flashcard_id = ?");
    $stmt->execute([$userId, $cardId]);
    $liked = $stmt->fetch();
    
    if ($liked) {
        // Remover curtida
        $stmt = $db->prepare("DELETE FROM card_likes WHERE user_id = ? AND flashcard_id = ?");
        $stmt->execute([$userId, $cardId]);
        $action = 'unliked';
    } else {
        // Adicionar curtida
        $stmt = $db->prepare("INSERT INTO card_likes (user_id, flashcard_id) VALUES (?, ?)");
        $stmt->execute([$userId, $cardId]);
        $action = 'liked';
    }
    
    // Buscar novo total de likes
    $stmt = $db->prepare("SELECT likes_count FROM flashcards WHERE id = ?");
    $stmt->execute([$cardId]);
    $likesCount = $stmt->fetch()['likes_count'];
    
    successResponse([
        'action' => $action,
        'likes_count' => $likesCount
    ], 'Curtida atualizada');
}

/**
 * Atualizar card
 */
function handleUpdateCard() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    $cardId = (int)$_GET['id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $db = getDB();
    
    // Verificar se card existe e pertence ao usuário
    $stmt = $db->prepare("SELECT * FROM flashcards WHERE id = ? AND user_id = ?");
    $stmt->execute([$cardId, $userId]);
    $card = $stmt->fetch();
    
    if (!$card) {
        errorResponse('Card não encontrado ou sem permissão');
    }
    
    $allowedFields = ['question', 'answer', 'category', 'tags', 'difficulty', 'is_public'];
    $updates = [];
    $values = [];
    
    foreach ($allowedFields as $field) {
        if (isset($input[$field])) {
            if ($field === 'difficulty' && !in_array($input[$field], ['easy', 'medium', 'hard'])) {
                continue;
            }
            $updates[] = "{$field} = ?";
            $values[] = $field === 'is_public' ? (bool)$input[$field] : sanitizeInput($input[$field]);
        }
    }
    
    if (empty($updates)) {
        errorResponse('Nenhum campo para atualizar');
    }
    
    $values[] = $cardId;
    
    $stmt = $db->prepare("
        UPDATE flashcards 
        SET " . implode(', ', $updates) . ", updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute($values);
    
    // Buscar card atualizado
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name, d.color as discipline_color
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        WHERE f.id = ?
    ");
    $stmt->execute([$cardId]);
    $updatedCard = $stmt->fetch();
    
    successResponse($updatedCard, 'Card atualizado com sucesso');
}

/**
 * Deletar card
 */
function handleDeleteCard() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    $cardId = (int)$_GET['id'];
    
    $db = getDB();
    
    // Verificar se card existe e pertence ao usuário (ou é admin)
    $stmt = $db->prepare("SELECT * FROM flashcards WHERE id = ? AND (user_id = ? OR ? = 'admin')");
    $stmt->execute([$cardId, $userId, $auth['user_type']]);
    $card = $stmt->fetch();
    
    if (!$card) {
        errorResponse('Card não encontrado ou sem permissão');
    }
    
    // Deletar card (cascade irá deletar relacionamentos)
    $stmt = $db->prepare("DELETE FROM flashcards WHERE id = ?");
    $stmt->execute([$cardId]);
    
    successResponse([], 'Card deletado com sucesso');
}

/**
 * Estatísticas de cards
 */
function handleCardStats() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $db = getDB();
    
    // Estatísticas gerais
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_cards,
            COUNT(CASE WHEN is_public = 1 THEN 1 END) as public_cards,
            SUM(likes_count) as total_likes,
            SUM(views_count) as total_views,
            AVG(likes_count) as avg_likes
        FROM flashcards 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $stats = $stmt->fetch();
    
    // Cards por disciplina
    $stmt = $db->prepare("
        SELECT d.name, d.color, COUNT(f.id) as count
        FROM disciplines d
        LEFT JOIN flashcards f ON d.id = f.discipline_id AND f.user_id = ?
        WHERE d.is_active = 1
        GROUP BY d.id, d.name, d.color
        ORDER BY count DESC
    ");
    $stmt->execute([$userId]);
    $byDiscipline = $stmt->fetchAll();
    
    // Cards por dificuldade
    $stmt = $db->prepare("
        SELECT difficulty, COUNT(*) as count
        FROM flashcards 
        WHERE user_id = ?
        GROUP BY difficulty
    ");
    $stmt->execute([$userId]);
    $byDifficulty = $stmt->fetchAll();
    
    // Cards mais curtidos
    $stmt = $db->prepare("
        SELECT f.*, d.name as discipline_name
        FROM flashcards f
        JOIN disciplines d ON f.discipline_id = d.id
        WHERE f.user_id = ?
        ORDER BY f.likes_count DESC
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $topLiked = $stmt->fetchAll();
    
    successResponse([
        'stats' => $stats,
        'by_discipline' => $byDiscipline,
        'by_difficulty' => $byDifficulty,
        'top_liked' => $topLiked
    ]);
}

?>

