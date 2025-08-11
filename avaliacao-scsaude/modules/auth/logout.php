<?php
require_once __DIR__ . '/../../includes/functions.php';

// Verificar se está logado
if (isLoggedIn()) {
    // Registrar log de logout
    logAction('Logout realizado');
    
    // Limpar todas as variáveis de sessão
    $_SESSION = array();
    
    // Destruir o cookie de sessão se existir
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destruir a sessão
    session_destroy();
}

// Iniciar nova sessão para mensagem
session_start();
showMessage('success', 'Logout realizado com sucesso!');

// Redirecionar para login
header('Location: /avaliacao-scsaude/modules/auth/login.php');
exit;
?>
