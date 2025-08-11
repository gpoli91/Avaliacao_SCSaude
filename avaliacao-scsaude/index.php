<?php
require_once __DIR__ . '/includes/functions.php';

// Se já está logado, redireciona para dashboard
if (isLoggedIn()) {
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

// Caso contrário, redireciona para login
header('Location: /avaliacao-scsaude/modules/auth/login.php');
exit;
?>
