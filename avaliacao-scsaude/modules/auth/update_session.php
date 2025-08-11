<?php
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');

// Verificar se está logado
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Sessão expirada']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'update_timestamp':
        $_SESSION['last_activity'] = date('Y-m-d H:i:s');
        echo json_encode(['success' => true, 'timestamp' => $_SESSION['last_activity']]);
        break;
        
    case 'check_session':
        $user = getCurrentUser();
        if ($user) {
            echo json_encode([
                'success' => true,
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['nome'],
                    'profile' => $user['perfil_nome']
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Usuário não encontrado']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Ação inválida']);
        break;
}
?>
