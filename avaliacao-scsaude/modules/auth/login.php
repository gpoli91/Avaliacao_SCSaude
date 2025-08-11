<?php
require_once __DIR__ . '/../../includes/functions.php';

// Se já está logado, redireciona para dashboard
if (isLoggedIn()) {
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$page_title = 'Login';

// Processar formulário de login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = cleanInput($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $remember = isset($_POST['remember']);
    
    if (empty($email) || empty($senha)) {
        showMessage('danger', 'Por favor, preencha todos os campos.');
    } else {
        try {
            $db = getDB();
            $stmt = $db->prepare("
                SELECT u.*, p.nome as perfil_nome, p.nivel as perfil_nivel 
                FROM usuarios u 
                JOIN perfis p ON u.perfil_id = p.id 
                WHERE u.email = ? AND u.ativo = 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && verifyPassword($senha, $user['senha'])) {
                // Login bem-sucedido
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['nome'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_level'] = $user['perfil_nivel'];
                $_SESSION['user_profile'] = $user['perfil_nome'];
                $_SESSION['last_activity'] = date('Y-m-d H:i:s');
                
                // Atualizar último login
                $updateStmt = $db->prepare("UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?");
                $updateStmt->execute([$user['id']]);
                
                // Log da ação
                logAction('Login realizado');
                
                // Se é primeiro acesso, redirecionar para alterar senha
                if ($user['primeiro_acesso']) {
                    showMessage('info', 'Bem-vindo! Por favor, altere sua senha para continuar.');
                    header('Location: /avaliacao-scsaude/modules/auth/alterar-senha.php?first_access=1');
                } else {
                    showMessage('success', 'Login realizado com sucesso!');
                    header('Location: /avaliacao-scsaude/dashboard.php');
                }
                exit;
                
            } else {
                showMessage('danger', 'Email ou senha incorretos.');
                logAction('Tentativa de login falhada', 'usuarios', null, null, ['email' => $email]);
            }
        } catch (Exception $e) {
            error_log("Erro no login: " . $e->getMessage());
            showMessage('danger', 'Erro interno do sistema. Tente novamente.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - Sistema de Avaliação - SC Saúde</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- CSS Personalizado -->
    <link href="/avaliacao-scsaude/assets/css/style.css" rel="stylesheet">
    
    <style>
        body {
            background: linear-gradient(135deg, #005BBB 0%, #E42320 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .login-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
        }
        
        .login-left {
            background: linear-gradient(135deg, #005BBB 0%, #E42320 100%);
            color: white;
            padding: 3rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }
        
        .login-right {
            padding: 3rem;
        }
        
        .logo-login {
            max-width: 200px;
            margin-bottom: 2rem;
        }
        
        .system-info {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 2rem;
        }
        
        @media (max-width: 768px) {
            .login-left {
                padding: 2rem;
            }
            
            .login-right {
                padding: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="login-container">
            <div class="row g-0">
                <!-- Lado Esquerdo - Informações -->
                <div class="col-lg-6 login-left">
                    <div>
                        <img src="/avaliacao-scsaude/assets/img/logo-scsaude-white.png" alt="SC Saúde" class="logo-login">
                        <h2 class="mb-3">Sistema de Avaliação</h2>
                        <p class="lead mb-0">Plataforma interna para avaliação trimestral de colaboradores</p>
                        
                        <div class="system-info">
                            <h6><i class="fas fa-shield-alt"></i> Acesso Seguro</h6>
                            <p class="mb-2">Sistema restrito à rede interna da SC Saúde</p>
                            
                            <h6><i class="fas fa-chart-line"></i> Gestão de Performance</h6>
                            <p class="mb-2">Avaliações trimestrais estruturadas e relatórios detalhados</p>
                            
                            <h6><i class="fas fa-users"></i> Colaboração</h6>
                            <p class="mb-0">Processo transparente e participativo de avaliação</p>
                        </div>
                    </div>
                </div>
                
                <!-- Lado Direito - Formulário -->
                <div class="col-lg-6 login-right">
                    <div class="text-center mb-4">
                        <h3 class="text-sc-blue">Acesso ao Sistema</h3>
                        <p class="text-muted">Digite suas credenciais para continuar</p>
                    </div>
                    
                    <!-- Mensagens -->
                    <?php
                    $message = getMessage();
                    if ($message):
                    ?>
                        <div class="alert alert-sc-<?php echo $message['type']; ?> alert-dismissible fade show" role="alert">
                            <i class="fas fa-<?php echo $message['type'] === 'success' ? 'check-circle' : ($message['type'] === 'danger' ? 'exclamation-triangle' : 'info-circle'); ?>"></i>
                            <?php echo htmlspecialchars($message['text']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Formulário de Login -->
                    <form method="POST" class="needs-validation" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        
                        <div class="mb-3">
                            <label for="email" class="form-label-sc">
                                <i class="fas fa-envelope"></i> Email
                            </label>
                            <input type="email" class="form-control form-control-sc" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" 
                                   placeholder="seu.email@scsaude.com.br" required>
                            <div class="invalid-feedback">
                                Por favor, digite um email válido.
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="senha" class="form-label-sc">
                                <i class="fas fa-lock"></i> Senha
                            </label>
                            <div class="input-group">
                                <input type="password" class="form-control form-control-sc" id="senha" name="senha" 
                                       placeholder="Digite sua senha" required>
                                <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#senha">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="invalid-feedback">
                                Por favor, digite sua senha.
                            </div>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="remember" name="remember">
                            <label class="form-check-label" for="remember">
                                Lembrar-me neste dispositivo
                            </label>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sc-primary btn-lg">
                                <i class="fas fa-sign-in-alt"></i> Entrar
                            </button>
                        </div>
                    </form>
                    
                    <hr class="my-4">
                    
                    <div class="text-center">
                        <p class="mb-2">
                            <a href="/avaliacao-scsaude/modules/auth/recuperar-senha.php" class="text-sc-blue text-decoration-none">
                                <i class="fas fa-question-circle"></i> Esqueceu sua senha?
                            </a>
                        </p>
                        
                        <small class="text-muted">
                            <i class="fas fa-info-circle"></i> 
                            Problemas de acesso? Entre em contato com a TI
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.0/jquery.min.js"></script>
    <script src="/avaliacao-scsaude/assets/js/script.js"></script>
    
    <script>
        $(document).ready(function() {
            // Auto-dismiss para alertas após 5 segundos
            setTimeout(function() {
                $('.alert').fadeOut('slow');
            }, 5000);
            
            // Foco no primeiro campo
            $('#email').focus();
            
            // Animação do formulário
            $('.login-right').addClass('fade-in');
        });
    </script>
</body>
</html>
