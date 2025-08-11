<?php
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');

// Verificar se está logado
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

$colaborador_id = (int)($_POST['colaborador_id'] ?? 0);
$periodo_id = (int)($_POST['periodo_id'] ?? 0);

if ($colaborador_id <= 0 || $periodo_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Parâmetros inválidos']);
    exit;
}

try {
    $db = getDB();
    
    // Verificar se a avaliação já existe
    $stmt = $db->prepare("SELECT id FROM avaliacoes WHERE avaliado_id = ? AND periodo_id = ?");
    $stmt->execute([$colaborador_id, $periodo_id]);
    $avaliacao = $stmt->fetch();
    
    // Buscar dados do colaborador
    $stmt = $db->prepare("
        SELECT u.*, s.nome as setor_nome, f.nome as funcao_nome 
        FROM usuarios u 
        LEFT JOIN setores s ON u.setor_id = s.id 
        LEFT JOIN funcoes f ON u.funcao_id = f.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$colaborador_id]);
    $colaborador = $stmt->fetch();
    
    echo json_encode([
        'success' => true,
        'exists' => $avaliacao !== false,
        'avaliacao_id' => $avaliacao ? $avaliacao['id'] : null,
        'colaborador' => $colaborador
    ]);
    
} catch (Exception $e) {
    error_log("Erro ao verificar avaliação existente: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno']);
}
?>
