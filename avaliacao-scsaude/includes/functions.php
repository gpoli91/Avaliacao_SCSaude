<?php
/**
 * Funções Auxiliares
 * Sistema de Avaliação SC Saúde
 */

session_start();
require_once __DIR__ . '/../config/database.php';

/**
 * Verifica se o usuário está logado
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Verifica se o usuário tem permissão baseada no perfil
 */
function hasPermission($required_level) {
    if (!isLoggedIn()) {
        return false;
    }
    return $_SESSION['user_level'] <= $required_level;
}

/**
 * Redireciona para login se não estiver autenticado
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: /avaliacao-scsaude/modules/auth/login.php');
        exit;
    }
}

/**
 * Registra log no sistema
 */
function logAction($acao, $tabela = null, $registro_id = null, $dados_anteriores = null, $dados_novos = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO logs_sistema (usuario_id, acao, tabela_afetada, registro_id, dados_anteriores, dados_novos, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $acao,
            $tabela,
            $registro_id,
            $dados_anteriores ? json_encode($dados_anteriores) : null,
            $dados_novos ? json_encode($dados_novos) : null,
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT']
        ]);
    } catch (Exception $e) {
        error_log("Erro ao registrar log: " . $e->getMessage());
    }
}

/**
 * Função para limpar input
 */
function cleanInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Função para validar email
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Função para gerar hash de senha
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Função para verificar senha
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Função para formatar data brasileira
 */
function formatDateBR($date) {
    if (empty($date)) return '';
    return date('d/m/Y', strtotime($date));
}

/**
 * Função para formatar data e hora brasileira
 */
function formatDateTimeBR($datetime) {
    if (empty($datetime)) return '';
    return date('d/m/Y H:i', strtotime($datetime));
}

/**
 * Função para converter data brasileira para formato banco
 */
function convertDateToDB($date_br) {
    if (empty($date_br)) return null;
    $parts = explode('/', $date_br);
    if (count($parts) === 3) {
        return $parts[2] . '-' . $parts[1] . '-' . $parts[0];
    }
    return null;
}

/**
 * Obter dados do usuário logado
 */
function getCurrentUser() {
    if (!isLoggedIn()) return null;
    
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT u.*, p.nome as perfil_nome, s.nome as setor_nome, f.nome as funcao_nome 
            FROM usuarios u 
            LEFT JOIN perfis p ON u.perfil_id = p.id 
            LEFT JOIN setores s ON u.setor_id = s.id 
            LEFT JOIN funcoes f ON u.funcao_id = f.id 
            WHERE u.id = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log("Erro ao obter dados do usuário: " . $e->getMessage());
        return null;
    }
}

/**
 * Obter lista de colaboradores que o usuário pode avaliar
 */
function getCollaboratorsToEvaluate($evaluator_id) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT u.*, s.nome as setor_nome, f.nome as funcao_nome, f.nivel_hierarquico
            FROM usuarios u 
            LEFT JOIN setores s ON u.setor_id = s.id 
            LEFT JOIN funcoes f ON u.funcao_id = f.id 
            WHERE u.supervisor_id = ? AND u.ativo = 1
            ORDER BY u.nome
        ");
        $stmt->execute([$evaluator_id]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Erro ao obter colaboradores para avaliar: " . $e->getMessage());
        return [];
    }
}

/**
 * Verificar se uma avaliação já foi realizada
 */
function evaluationExists($avaliado_id, $periodo_id) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM avaliacoes WHERE avaliado_id = ? AND periodo_id = ?");
        $stmt->execute([$avaliado_id, $periodo_id]);
        return $stmt->fetch() !== false;
    } catch (Exception $e) {
        error_log("Erro ao verificar existência de avaliação: " . $e->getMessage());
        return false;
    }
}

/**
 * Obter períodos de avaliação ativos
 */
function getActivePeriods() {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM periodos_avaliacao WHERE ativo = 1 ORDER BY data_inicio DESC");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Erro ao obter períodos ativos: " . $e->getMessage());
        return [];
    }
}

/**
 * Função para exibir mensagens de sucesso/erro
 */
function showMessage($type, $message) {
    $_SESSION['message'] = [
        'type' => $type,
        'text' => $message
    ];
}

/**
 * Função para obter e limpar mensagem da sessão
 */
function getMessage() {
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        unset($_SESSION['message']);
        return $message;
    }
    return null;
}

/**
 * Função para gerar token CSRF
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Função para verificar token CSRF
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>
