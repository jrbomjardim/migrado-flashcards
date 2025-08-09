<?php
/**
 * Migrado - Sistema de Flashcards Médicos
 * Configuração do Banco de Dados e Funções Globais
 */

// Configurações do banco de dados
define('DB_HOST', 'localhost');
define('DB_NAME', 'migrado');
define('DB_USER', 'root'); // Alterar para usuário da Hostinger
define('DB_PASS', ''); // Alterar para senha da Hostinger

// Configurações do sistema
define('SITE_NAME', 'Migrado');
define('SITE_URL', 'https://seudominio.com'); // Alterar para domínio real
define('UPLOAD_PATH', '../uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

// Configurações de sessão
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); // Alterar para 1 em HTTPS
session_start();

// Configurações de erro (desabilitar em produção)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Headers para API
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Tratar requisições OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

/**
 * Classe de conexão com banco de dados
 */
class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $this->connection = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
                ]
            );
        } catch (PDOException $e) {
            error_log("Erro de conexão: " . $e->getMessage());
            die(json_encode(['error' => 'Erro de conexão com banco de dados']));
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
}

/**
 * Função para obter conexão com banco
 */
function getDB() {
    return Database::getInstance()->getConnection();
}

/**
 * Função para validar JWT (implementação simples)
 */
function validateToken($token) {
    // Implementação simples - em produção usar biblioteca JWT
    if (empty($token)) return false;
    
    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;
    
    $payload = json_decode(base64_decode($parts[1]), true);
    if (!$payload || !isset($payload['user_id']) || !isset($payload['exp'])) return false;
    
    if ($payload['exp'] < time()) return false;
    
    return $payload;
}

/**
 * Função para criar JWT
 */
function createToken($userId, $userType = 'student') {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'user_id' => $userId,
        'user_type' => $userType,
        'iat' => time(),
        'exp' => time() + (24 * 60 * 60) // 24 horas
    ]);
    
    $headerEncoded = base64_encode($header);
    $payloadEncoded = base64_encode($payload);
    $signature = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, 'migrado_secret_key', true);
    $signatureEncoded = base64_encode($signature);
    
    return $headerEncoded . '.' . $payloadEncoded . '.' . $signatureEncoded;
}

/**
 * Função para verificar autenticação
 */
function requireAuth() {
    $headers = getallheaders();
    $token = null;
    
    if (isset($headers['Authorization'])) {
        $token = str_replace('Bearer ', '', $headers['Authorization']);
    } elseif (isset($_SESSION['user_token'])) {
        $token = $_SESSION['user_token'];
    }
    
    $payload = validateToken($token);
    if (!$payload) {
        http_response_code(401);
        echo json_encode(['error' => 'Token inválido ou expirado']);
        exit();
    }
    
    return $payload;
}

/**
 * Função para hash de senha
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_ARGON2ID);
}

/**
 * Função para verificar senha
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Função para validar email
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Função para sanitizar entrada
 */
function sanitizeInput($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Função para log de atividades
 */
function logActivity($userId, $action, $description, $relatedId = null, $relatedType = null, $pointsEarned = 0) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO user_activities 
            (user_id, activity_type, description, related_id, related_type, points_earned) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $action, $description, $relatedId, $relatedType, $pointsEarned]);
        
        // Atualizar pontos do usuário
        if ($pointsEarned > 0) {
            $stmt = $db->prepare("UPDATE users SET total_points = total_points + ? WHERE id = ?");
            $stmt->execute([$pointsEarned, $userId]);
        }
        
    } catch (Exception $e) {
        error_log("Erro ao registrar atividade: " . $e->getMessage());
    }
}

/**
 * Função para verificar conquistas
 */
function checkAchievements($userId) {
    try {
        $db = getDB();
        
        // Buscar estatísticas do usuário
        $stmt = $db->prepare("SELECT * FROM user_stats WHERE id = ?");
        $stmt->execute([$userId]);
        $userStats = $stmt->fetch();
        
        if (!$userStats) return;
        
        // Buscar conquistas não obtidas
        $stmt = $db->prepare("
            SELECT a.* FROM achievements a
            WHERE a.is_active = 1 
            AND a.id NOT IN (
                SELECT achievement_id FROM user_achievements WHERE user_id = ?
            )
        ");
        $stmt->execute([$userId]);
        $achievements = $stmt->fetchAll();
        
        foreach ($achievements as $achievement) {
            $earned = false;
            
            switch ($achievement['condition_type']) {
                case 'points':
                    $earned = $userStats['total_points'] >= $achievement['condition_value'];
                    break;
                case 'streak':
                    $earned = $userStats['current_streak'] >= $achievement['condition_value'];
                    break;
                case 'cards_created':
                    $earned = $userStats['cards_created'] >= $achievement['condition_value'];
                    break;
                case 'cards_studied':
                    $earned = $userStats['total_cards_studied'] >= $achievement['condition_value'];
                    break;
                case 'time_studied':
                    $earned = $userStats['total_study_time'] >= $achievement['condition_value'];
                    break;
            }
            
            if ($earned) {
                // Conceder conquista
                $stmt = $db->prepare("
                    INSERT INTO user_achievements (user_id, achievement_id) 
                    VALUES (?, ?)
                ");
                $stmt->execute([$userId, $achievement['id']]);
                
                // Log da atividade
                logActivity(
                    $userId, 
                    'achievement_earned', 
                    "Conquistou: " . $achievement['name'],
                    $achievement['id'],
                    'achievement',
                    $achievement['points_required']
                );
            }
        }
        
    } catch (Exception $e) {
        error_log("Erro ao verificar conquistas: " . $e->getMessage());
    }
}

/**
 * Função para calcular próxima revisão (algoritmo SM-2)
 */
function calculateNextReview($quality, $easeFactor, $interval, $repetitions) {
    // Algoritmo de repetição espaçada SM-2
    if ($quality >= 3) {
        if ($repetitions == 0) {
            $interval = 1;
        } elseif ($repetitions == 1) {
            $interval = 6;
        } else {
            $interval = round($interval * $easeFactor);
        }
        $repetitions++;
    } else {
        $repetitions = 0;
        $interval = 1;
    }
    
    $easeFactor = $easeFactor + (0.1 - (5 - $quality) * (0.08 + (5 - $quality) * 0.02));
    if ($easeFactor < 1.3) {
        $easeFactor = 1.3;
    }
    
    return [
        'ease_factor' => round($easeFactor, 2),
        'interval' => $interval,
        'repetitions' => $repetitions,
        'next_review' => date('Y-m-d H:i:s', strtotime("+{$interval} days"))
    ];
}

/**
 * Função para resposta JSON
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Função para resposta de erro
 */
function errorResponse($message, $statusCode = 400) {
    jsonResponse(['error' => $message], $statusCode);
}

/**
 * Função para resposta de sucesso
 */
function successResponse($data = [], $message = 'Sucesso') {
    jsonResponse(['success' => true, 'message' => $message, 'data' => $data]);
}

/**
 * Função para upload de arquivo
 */
function uploadFile($file, $allowedTypes = ['jpg', 'jpeg', 'png', 'gif']) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['error' => 'Nenhum arquivo enviado'];
    }
    
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['error' => 'Arquivo muito grande'];
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedTypes)) {
        return ['error' => 'Tipo de arquivo não permitido'];
    }
    
    $fileName = uniqid() . '.' . $extension;
    $uploadPath = UPLOAD_PATH . $fileName;
    
    if (!is_dir(UPLOAD_PATH)) {
        mkdir(UPLOAD_PATH, 0755, true);
    }
    
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return ['success' => true, 'filename' => $fileName, 'path' => $uploadPath];
    } else {
        return ['error' => 'Erro ao fazer upload'];
    }
}

/**
 * Função para obter configuração do sistema
 */
function getSystemSetting($key, $default = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch();
        
        return $result ? $result['setting_value'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Função para atualizar streak do usuário
 */
function updateUserStreak($userId) {
    try {
        $db = getDB();
        
        // Verificar se estudou hoje
        $stmt = $db->prepare("
            SELECT COUNT(*) as studied_today 
            FROM study_sessions 
            WHERE user_id = ? AND session_date = CURDATE()
        ");
        $stmt->execute([$userId]);
        $result = $stmt->fetch();
        
        if ($result['studied_today'] > 0) {
            // Verificar se estudou ontem
            $stmt = $db->prepare("
                SELECT COUNT(*) as studied_yesterday 
                FROM study_sessions 
                WHERE user_id = ? AND session_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
            ");
            $stmt->execute([$userId]);
            $yesterday = $stmt->fetch();
            
            if ($yesterday['studied_yesterday'] > 0) {
                // Continuar streak
                $stmt = $db->prepare("
                    UPDATE users 
                    SET current_streak = current_streak + 1,
                        max_streak = GREATEST(max_streak, current_streak + 1)
                    WHERE id = ?
                ");
                $stmt->execute([$userId]);
            } else {
                // Iniciar novo streak
                $stmt = $db->prepare("
                    UPDATE users 
                    SET current_streak = 1,
                        max_streak = GREATEST(max_streak, 1)
                    WHERE id = ?
                ");
                $stmt->execute([$userId]);
            }
        }
        
    } catch (Exception $e) {
        error_log("Erro ao atualizar streak: " . $e->getMessage());
    }
}

// Inicializar timezone
date_default_timezone_set('America/La_Paz');

?>

