<?php
/**
 * Migrado - API de Autenticação
 * Endpoints: login, register, logout, profile
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'POST':
            switch ($action) {
                case 'login':
                    handleLogin();
                    break;
                case 'register':
                    handleRegister();
                    break;
                case 'logout':
                    handleLogout();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        case 'GET':
            switch ($action) {
                case 'profile':
                    handleGetProfile();
                    break;
                case 'check':
                    handleCheckAuth();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        case 'PUT':
            switch ($action) {
                case 'profile':
                    handleUpdateProfile();
                    break;
                default:
                    errorResponse('Ação não encontrada', 404);
            }
            break;
            
        default:
            errorResponse('Método não permitido', 405);
    }
    
} catch (Exception $e) {
    error_log("Erro na API de auth: " . $e->getMessage());
    errorResponse('Erro interno do servidor', 500);
}

/**
 * Login do usuário
 */
function handleLogin() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['email']) || !isset($input['password'])) {
        errorResponse('Email e senha são obrigatórios');
    }
    
    $email = sanitizeInput($input['email']);
    $password = $input['password'];
    
    if (!validateEmail($email)) {
        errorResponse('Email inválido');
    }
    
    $db = getDB();
    
    // Buscar usuário
    $stmt = $db->prepare("
        SELECT id, name, email, password, user_type, university, avatar, bio, 
               total_points, level, current_streak, max_streak, daily_goal,
               is_active, created_at
        FROM users 
        WHERE email = ? AND is_active = 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if (!$user || !verifyPassword($password, $user['password'])) {
        errorResponse('Email ou senha incorretos', 401);
    }
    
    // Atualizar último login
    $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
    $stmt->execute([$user['id']]);
    
    // Criar token
    $token = createToken($user['id'], $user['user_type']);
    
    // Salvar token na sessão
    $_SESSION['user_token'] = $token;
    $_SESSION['user_id'] = $user['id'];
    
    // Log da atividade
    logActivity($user['id'], 'login', 'Usuário fez login', null, null, 1);
    
    // Remover senha da resposta
    unset($user['password']);
    
    successResponse([
        'user' => $user,
        'token' => $token
    ], 'Login realizado com sucesso');
}

/**
 * Registro de novo usuário
 */
function handleRegister() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $required = ['name', 'email', 'password', 'university'];
    foreach ($required as $field) {
        if (!isset($input[$field]) || empty(trim($input[$field]))) {
            errorResponse("Campo {$field} é obrigatório");
        }
    }
    
    $name = sanitizeInput($input['name']);
    $email = sanitizeInput($input['email']);
    $password = $input['password'];
    $university = sanitizeInput($input['university']);
    
    // Validações
    if (!validateEmail($email)) {
        errorResponse('Email inválido');
    }
    
    if (strlen($password) < 6) {
        errorResponse('Senha deve ter pelo menos 6 caracteres');
    }
    
    if (strlen($name) < 2) {
        errorResponse('Nome deve ter pelo menos 2 caracteres');
    }
    
    $db = getDB();
    
    // Verificar se email já existe
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        errorResponse('Email já está em uso');
    }
    
    // Hash da senha
    $hashedPassword = hashPassword($password);
    
    // Inserir usuário
    $stmt = $db->prepare("
        INSERT INTO users (name, email, password, university, user_type, daily_goal) 
        VALUES (?, ?, ?, ?, 'student', 20)
    ");
    $stmt->execute([$name, $email, $hashedPassword, $university]);
    
    $userId = $db->lastInsertId();
    
    // Buscar usuário criado
    $stmt = $db->prepare("
        SELECT id, name, email, user_type, university, avatar, bio, 
               total_points, level, current_streak, max_streak, daily_goal,
               created_at
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    // Criar token
    $token = createToken($userId, 'student');
    
    // Salvar token na sessão
    $_SESSION['user_token'] = $token;
    $_SESSION['user_id'] = $userId;
    
    // Log da atividade
    logActivity($userId, 'login', 'Usuário se registrou', null, null, 10);
    
    // Verificar conquistas
    checkAchievements($userId);
    
    successResponse([
        'user' => $user,
        'token' => $token
    ], 'Conta criada com sucesso');
}

/**
 * Logout do usuário
 */
function handleLogout() {
    $auth = requireAuth();
    
    // Limpar sessão
    session_destroy();
    
    successResponse([], 'Logout realizado com sucesso');
}

/**
 * Obter perfil do usuário
 */
function handleGetProfile() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $db = getDB();
    
    // Buscar dados do usuário com estatísticas
    $stmt = $db->prepare("
        SELECT u.*, us.cards_created, us.study_sessions, us.total_cards_studied,
               us.total_study_time, us.achievements_earned
        FROM users u
        LEFT JOIN user_stats us ON u.id = us.id
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if (!$user) {
        errorResponse('Usuário não encontrado', 404);
    }
    
    // Buscar conquistas recentes
    $stmt = $db->prepare("
        SELECT a.name, a.description, a.icon, a.badge_color, ua.earned_at
        FROM user_achievements ua
        JOIN achievements a ON ua.achievement_id = a.id
        WHERE ua.user_id = ?
        ORDER BY ua.earned_at DESC
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $achievements = $stmt->fetchAll();
    
    // Buscar atividades recentes
    $stmt = $db->prepare("
        SELECT activity_type, description, points_earned, created_at
        FROM user_activities
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    $activities = $stmt->fetchAll();
    
    // Buscar ranking
    $stmt = $db->prepare("
        SELECT ranking_position
        FROM user_ranking
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    $ranking = $stmt->fetch();
    
    // Remover senha
    unset($user['password']);
    
    successResponse([
        'user' => $user,
        'achievements' => $achievements,
        'activities' => $activities,
        'ranking' => $ranking['ranking_position'] ?? null
    ]);
}

/**
 * Verificar autenticação
 */
function handleCheckAuth() {
    $auth = requireAuth();
    
    $db = getDB();
    $stmt = $db->prepare("
        SELECT id, name, email, user_type, university, avatar, 
               total_points, level, current_streak, is_active
        FROM users 
        WHERE id = ? AND is_active = 1
    ");
    $stmt->execute([$auth['user_id']]);
    $user = $stmt->fetch();
    
    if (!$user) {
        errorResponse('Usuário não encontrado', 404);
    }
    
    successResponse(['user' => $user]);
}

/**
 * Atualizar perfil do usuário
 */
function handleUpdateProfile() {
    $auth = requireAuth();
    $userId = $auth['user_id'];
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $allowedFields = ['name', 'bio', 'daily_goal', 'university'];
    $updates = [];
    $values = [];
    
    foreach ($allowedFields as $field) {
        if (isset($input[$field])) {
            $updates[] = "{$field} = ?";
            $values[] = sanitizeInput($input[$field]);
        }
    }
    
    if (empty($updates)) {
        errorResponse('Nenhum campo para atualizar');
    }
    
    $values[] = $userId;
    
    $db = getDB();
    $stmt = $db->prepare("
        UPDATE users 
        SET " . implode(', ', $updates) . ", updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute($values);
    
    // Buscar usuário atualizado
    $stmt = $db->prepare("
        SELECT id, name, email, user_type, university, avatar, bio, 
               total_points, level, current_streak, max_streak, daily_goal,
               created_at, updated_at
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    successResponse(['user' => $user], 'Perfil atualizado com sucesso');
}

?>

