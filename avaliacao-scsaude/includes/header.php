<?php
require_once __DIR__ . '/functions.php';

// Verificar se há mensagem para exibir
$message = getMessage();
$current_user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?>Sistema de Avaliação - SC Saúde</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- CSS Personalizado -->
    <link href="/avaliacao-scsaude/assets/css/style.css" rel="stylesheet">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="/avaliacao-scsaude/assets/img/favicon.png">
</head>
<body>
    <!-- Header -->
    <header class="header-sc">
        <nav class="navbar navbar-expand-lg">
            <div class="container-fluid">
                <!-- Logo e Nome -->
                <div class="logo-container">
                    <img src="/avaliacao-scsaude/assets/img/logo-scsaude.png" alt="SC Saúde" class="d-none d-md-inline">
                    <a class="navbar-brand" href="/avaliacao-scsaude/">
                        Sistema de Avaliação - SC Saúde
                    </a>
                </div>
                
                <!-- Botão Mobile -->
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                
                <!-- Menu Principal -->
                <div class="collapse navbar-collapse" id="navbarNav">
                    <?php if (isLoggedIn()): ?>
                        <ul class="navbar-nav me-auto">
                            <li class="nav-item">
                                <a class="nav-link" href="/avaliacao-scsaude/dashboard.php">
                                    <i class="fas fa-home"></i> Dashboard
                                </a>
                            </li>
                            
                            <?php if (hasPermission(2)): // RH ou superior ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-users"></i> Cadastros
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/cadastros/setores.php">Setores</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/cadastros/funcoes.php">Funções</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/cadastros/colaboradores.php">Colaboradores</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/cadastros/periodos.php">Períodos de Avaliação</a></li>
                                </ul>
                            </li>
                            <?php endif; ?>
                            
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-clipboard-check"></i> Avaliações
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/avaliacoes/nova.php">Nova Avaliação</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/avaliacoes/minhas.php">Minhas Avaliações</a></li>
                                    <?php if (hasPermission(2)): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/avaliacoes/todas.php">Todas as Avaliações</a></li>
                                    <?php endif; ?>
                                </ul>
                            </li>
                            
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-chart-bar"></i> Relatórios
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/relatorios/individual.php">Relatório Individual</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/relatorios/setor.php">Por Setor</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/relatorios/funcao.php">Por Função</a></li>
                                    <?php if (hasPermission(2)): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/relatorios/geral.php">Relatório Geral</a></li>
                                    <?php endif; ?>
                                </ul>
                            </li>
                            
                            <?php if (hasPermission(1)): // Apenas TI ?>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-cog"></i> Sistema
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/usuarios/index.php">Usuários</a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/usuarios/logs.php">Logs do Sistema</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/sistema/backup.php">Backup</a></li>
                                </ul>
                            </li>
                            <?php endif; ?>
                        </ul>
                        
                        <!-- Menu Usuário -->
                        <ul class="navbar-nav">
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($current_user['nome']); ?>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <h6 class="dropdown-header">
                                            <?php echo htmlspecialchars($current_user['perfil_nome']); ?>
                                            <?php if ($current_user['setor_nome']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($current_user['setor_nome']); ?></small>
                                            <?php endif; ?>
                                        </h6>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/auth/perfil.php">
                                        <i class="fas fa-user-edit"></i> Meu Perfil
                                    </a></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/auth/alterar-senha.php">
                                        <i class="fas fa-key"></i> Alterar Senha
                                    </a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="/avaliacao-scsaude/modules/auth/logout.php">
                                        <i class="fas fa-sign-out-alt"></i> Sair
                                    </a></li>
                                </ul>
                            </li>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </nav>
    </header>
    
    <!-- Container Principal -->
    <div class="container-fluid">
        <div class="row">
            <!-- Mensagens do Sistema -->
            <?php if ($message): ?>
                <div class="col-12">
                    <div class="alert alert-sc-<?php echo $message['type']; ?> alert-dismissible fade show mt-3" role="alert">
                        <i class="fas fa-<?php echo $message['type'] === 'success' ? 'check-circle' : ($message['type'] === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i>
                        <?php echo htmlspecialchars($message['text']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Conteúdo Principal -->
