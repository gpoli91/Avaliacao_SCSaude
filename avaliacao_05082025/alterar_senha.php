<?php
require_once 'config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$erro = '';
$sucesso = '';
$avisos = [];

// Verificar se é primeiro acesso
$is_primeiro_acesso = isPrimeiroAcesso($_SESSION['user_id']);

if ($_POST) {
    $senha_atual = $_POST['senha_atual'] ?? '';
    $nova_senha = $_POST['nova_senha'] ?? '';
    $confirmar_senha = $_POST['confirmar_senha'] ?? '';
    
    // Validações
    if (empty($senha_atual) || empty($nova_senha) || empty($confirmar_senha)) {
        $erro = "Todos os campos são obrigatórios!";
    } elseif ($nova_senha !== $confirmar_senha) {
        $erro = "Nova senha e confirmação não coincidem!";
    } elseif (strlen($nova_senha) < 6) {
        $erro = "A nova senha deve ter pelo menos 6 caracteres!";
    } elseif ($nova_senha === $senha_atual) {
        $erro = "A nova senha deve ser diferente da atual!";
    } else {
        // Verificar força da senha
        $forca_senha = verificarForcaSenha($nova_senha);
        
        if ($forca_senha['score'] < 3) {
            $avisos[] = "Senha considerada fraca. Recomendamos melhorar seguindo as dicas.";
        }
        
        // Verificar senha atual
        $user_id = $_SESSION['user_id'];
        
        $stmt = $db->prepare("SELECT matricula, senha FROM colaboradores WHERE id = ?");
        $stmt->execute([$user_id]);
        $usuario = $stmt->fetch();
        
        // Verificar senha atual (considerando primeiro acesso)
        $senha_bd = $usuario['senha'] ?? $usuario['matricula'];
        if (empty($senha_bd)) {
            $senha_bd = $usuario['matricula'];
        }
        
        if ($senha_atual !== $senha_bd) {
            $erro = "Senha atual incorreta!";
        } else {
            try {
                // Atualizar senha
                $stmt = $db->prepare("
                    UPDATE colaboradores 
                    SET senha = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                
                if ($stmt->execute([$nova_senha, $user_id])) {
                    $sucesso = "Senha alterada com sucesso!";
                    
                    // Registrar log da alteração
                    registrarLog($user_id, 'ALTERAR_SENHA', 'colaboradores', $user_id);
                    
                    // Se for primeiro acesso, marcar como não sendo mais primeiro acesso
                    if ($is_primeiro_acesso) {
                        $avisos[] = "Primeiro acesso configurado com sucesso. Agora você pode usar o sistema normalmente.";
                    }
                    
                } else {
                    $erro = "Erro ao alterar senha. Tente novamente.";
                }
            } catch (Exception $e) {
                $erro = "Erro interno: " . $e->getMessage();
                error_log("Erro ao alterar senha do usuário $user_id: " . $e->getMessage());
            }
        }
    }
}

// Buscar dados do usuário
$stmt = $db->prepare("
    SELECT c.nome, c.matricula, c.nivel, s.nome as setor, f.nome as funcao, c.created_at
    FROM colaboradores c 
    LEFT JOIN setores s ON c.setor_id = s.id 
    LEFT JOIN funcoes f ON c.funcao_id = f.id 
    WHERE c.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$usuario = $stmt->fetch();

// Buscar último login
$stmt = $db->prepare("
    SELECT created_at 
    FROM logs_sistema 
    WHERE usuario_id = ? AND acao = 'LOGIN' 
    ORDER BY created_at DESC 
    LIMIT 2
");
$stmt->execute([$_SESSION['user_id']]);
$logs = $stmt->fetchAll();
$ultimo_login = count($logs) > 1 ? $logs[1]['created_at'] : null;
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alterar Senha - Sistema de Avaliação</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 1rem 0;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .header h1 {
            color: #333;
            margin-bottom: 0.5rem;
            font-size: 2rem;
        }

        .header p {
            color: #666;
            font-size: 1.1rem;
        }

        .status-banner {
            background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%);
            color: #721c24;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            text-align: center;
            font-weight: 600;
            border: 2px solid #f5c6cb;
        }

        .status-banner.primeiro-acesso {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            color: #856404;
            border-color: #ffeaa7;
        }

        .nav-links {
            margin-bottom: 2rem;
            text-align: center;
        }

        .nav-links a {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.8rem 1.5rem;
            text-decoration: none;
            border-radius: 8px;
            margin: 0 0.5rem;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }

        .form-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .user-info {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            border-left: 4px solid #667eea;
        }

        .user-info h3 {
            color: #333;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            padding: 0.5rem;
            background: white;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }

        .info-item label {
            font-weight: 600;
            color: #555;
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
        }

        .info-item span {
            color: #333;
            font-size: 1rem;
        }

        .security-status {
            background: #e8f5e8;
            border: 1px solid #c3e6c3;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .security-status.warning {
            background: #fff3cd;
            border-color: #ffeaa7;
            color: #856404;
        }

        .security-status.danger {
            background: #f8d7da;
            border-color: #f5c6cb;
            color: #721c24;
        }

        .form-section {
            margin-bottom: 2rem;
        }

        .form-section h4 {
            color: #333;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: #333;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .form-group .required {
            color: #dc3545;
        }

        .input-container {
            position: relative;
        }

        .form-group input {
            width: 100%;
            padding: 1rem;
            padding-right: 50px;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-group input.success {
            border-color: #28a745;
            background: #f8fff9;
        }

        .form-group input.error {
            border-color: #dc3545;
            background: #fff5f5;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #666;
            cursor: pointer;
            font-size: 1.2rem;
            padding: 0.5rem;
            border-radius: 4px;
            transition: all 0.2s ease;
        }

        .toggle-password:hover {
            color: #333;
            background: rgba(0,0,0,0.1);
        }

        .password-strength {
            margin-top: 0.5rem;
        }

        .strength-bar {
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 0.5rem;
        }

        .strength-progress {
            height: 100%;
            width: 0%;
            transition: all 0.3s ease;
            border-radius: 3px;
        }

        .strength-very-weak { background: #ff4757; width: 20%; }
        .strength-weak { background: #ff6b81; width: 40%; }
        .strength-fair { background: #ffa502; width: 60%; }
        .strength-good { background: #7bed9f; width: 80%; }
        .strength-strong { background: #2ed573; width: 100%; }

        .strength-text {
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .match-indicator {
            font-size: 0.85rem;
            margin-top: 0.3rem;
            font-weight: 600;
        }

        .match-indicator.success {
            color: #28a745;
        }

        .match-indicator.error {
            color: #dc3545;
        }

        .password-tips {
            background: #e3f2fd;
            border: 1px solid #bbdefb;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
        }

        .password-tips h4 {
            color: #1976d2;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .tips-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 0.5rem;
            font-size: 0.85rem;
            color: #424242;
        }

        .tip-item {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .security-recommendations {
            background: linear-gradient(135deg, #fff3e0 0%, #ffeccf 100%);
            border: 1px solid #ffcc02;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .security-recommendations h4 {
            color: #f57c00;
            margin-bottom: 1rem;
            font-size: 1rem;
        }

        .recommendations-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1rem;
        }

        .recommendation-item {
            background: rgba(255, 255, 255, 0.8);
            padding: 1rem;
            border-radius: 8px;
            border-left: 3px solid #ff9800;
        }

        .recommendation-item h5 {
            color: #e65100;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }

        .recommendation-item p {
            color: #424242;
            font-size: 0.85rem;
            line-height: 1.4;
        }

        .btn {
            padding: 1rem 2rem;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            border: 2px solid transparent;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
        }

        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-secondary {
            background: transparent;
            color: #6c757d;
            border-color: #6c757d;
        }

        .btn-secondary:hover {
            background: #6c757d;
            color: white;
            transform: translateY(-2px);
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-warning {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }

        .loading-content {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            text-align: center;
        }

        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 0.5rem;
            }
            
            .info-grid,
            .recommendations-grid {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .nav-links a {
                display: block;
                margin: 0.3rem 0;
            }
        }

        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="spinner"></div>
            <p>Processando alteração de senha...</p>
        </div>
    </div>

    <div class="container">
        <div class="header fade-in">
            <h1>🔐 Alteração de Senha</h1>
            <p>Mantenha sua conta segura com uma senha forte e única</p>
        </div>

        <?php if ($is_primeiro_acesso): ?>
        <div class="status-banner primeiro-acesso fade-in">
            🔔 <strong>Primeiro Acesso Detectado!</strong> 
            Por segurança, você deve alterar sua senha padrão antes de continuar.
        </div>
        <?php endif; ?>

        <div class="nav-links fade-in">
            <?php if (!$is_primeiro_acesso): ?>
            <a href="index.php">← Voltar ao Dashboard</a>
            <?php endif; ?>
            <a href="logout.php">🚪 Sair do Sistema</a>
        </div>

        <div class="form-container fade-in">
            <div class="user-info">
                <h3>👤 Informações da Conta</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <label>Nome Completo:</label>
                        <span><?php echo htmlspecialchars($usuario['nome']); ?></span>
                    </div>
                    <div class="info-item">
                        <label>Matrícula:</label>
                        <span><?php echo htmlspecialchars($usuario['matricula']); ?></span>
                    </div>
                    <div class="info-item">
                        <label>Nível de Acesso:</label>
                        <span><?php echo ucfirst($usuario['nivel']); ?></span>
                    </div>
                    <div class="info-item">
                        <label>Setor:</label>
                        <span><?php echo $usuario['setor'] ?? 'Não definido'; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Função:</label>
                        <span><?php echo $usuario['funcao'] ?? 'Não definida'; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Último Login:</label>
                        <span><?php echo $ultimo_login ? formatarDataBR($ultimo_login) : 'Primeiro acesso'; ?></span>
                    </div>
                </div>
            </div>

            <div class="security-status <?php echo $is_primeiro_acesso ? 'warning' : 'success'; ?>">
                <?php if ($is_primeiro_acesso): ?>
                    ⚠️ Status: Senha padrão ativa (requer alteração)
                <?php else: ?>
                    ✅ Status: Senha personalizada configurada
                <?php endif; ?>
            </div>

            <?php if ($sucesso): ?>
                <div class="alert alert-success fade-in">
                    ✅ <?php echo $sucesso; ?>
                    <?php if ($is_primeiro_acesso): ?>
                        <br><small>Você será redirecionado ao dashboard em 3 segundos...</small>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($erro): ?>
                <div class="alert alert-danger fade-in">
                    ❌ <?php echo $erro; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($avisos)): ?>
                <?php foreach ($avisos as $aviso): ?>
                <div class="alert alert-warning fade-in">
                    ⚠️ <?php echo $aviso; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <div class="password-tips">
                <h4>📋 Requisitos para Nova Senha</h4>
                <div class="tips-grid">
                    <div class="tip-item">
                        <span id="req-length">❌</span> Mínimo 6 caracteres
                    </div>
                    <div class="tip-item">
                        <span id="req-upper">❌</span> Letras maiúsculas
                    </div>
                    <div class="tip-item">
                        <span id="req-lower">❌</span> Letras minúsculas
                    </div>
                    <div class="tip-item">
                        <span id="req-number">❌</span> Números
                    </div>
                    <div class="tip-item">
                        <span id="req-special">❌</span> Caracteres especiais
                    </div>
                    <div class="tip-item">
                        <span id="req-different">❌</span> Diferente da atual
                    </div>
                </div>
            </div>

            <form method="POST" id="alterarSenhaForm">
                <div class="form-section">
                    <h4>🔑 Dados de Autenticação</h4>
                    
                    <div class="form-group">
                        <label for="senha_atual">
                            Senha Atual <span class="required">*</span>
                        </label>
                        <div class="input-container">
                            <input type="password" id="senha_atual" name="senha_atual" required 
                                   placeholder="Digite sua senha atual" autocomplete="current-password">
                            <button type="button" class="toggle-password" onclick="togglePassword('senha_atual')">
                                👁️
                            </button>
                        </div>
                        <small style="color: #666; font-size: 0.85rem; margin-top: 0.3rem; display: block;">
                            <?php if ($is_primeiro_acesso): ?>
                                💡 Para primeiro acesso, use sua matrícula como senha atual
                            <?php else: ?>
                                🔐 Digite a senha que você definiu anteriormente
                            <?php endif; ?>
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="nova_senha">
                            Nova Senha <span class="required">*</span>
                        </label>
                        <div class="input-container">
                            <input type="password" id="nova_senha" name="nova_senha" required 
                                   placeholder="Digite sua nova senha" 
                                   autocomplete="new-password"
                                   onkeyup="checkPasswordStrength(); checkAllRequirements();">
                            <button type="button" class="toggle-password" onclick="togglePassword('nova_senha')">
                                👁️
                            </button>
                        </div>
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-progress" id="strengthProgress"></div>
                            </div>
                            <div class="strength-text">
                                <span id="strengthText">Digite uma senha para ver a análise</span>
                                <span id="strengthScore">0/6</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirmar_senha">
                            Confirmar Nova Senha <span class="required">*</span>
                        </label>
                        <div class="input-container">
                            <input type="password" id="confirmar_senha" name="confirmar_senha" required 
                                   placeholder="Digite novamente sua nova senha" 
                                   autocomplete="new-password"
                                   onkeyup="checkPasswordMatch(); checkAllRequirements();">
                            <button type="button" class="toggle-password" onclick="togglePassword('confirmar_senha')">
                                👁️
                            </button>
                        </div>
                        <div class="match-indicator" id="matchIndicator"></div>
                    </div>
                </div>

                <div class="security-recommendations">
                    <h4>🛡️ Recomendações de Segurança</h4>
                    <div class="recommendations-grid">
                        <div class="recommendation-item">
                            <h5>🎯 Escolha Inteligente</h5>
                            <p>Use uma combinação de palavras, números e símbolos que seja fácil para você lembrar, mas difícil para outros descobrirem.</p>
                        </div>
                        <div class="recommendation-item">
                            <h5>🚫 Evite Informações Pessoais</h5>
                            <p>Não use seu nome, data de nascimento, telefone ou outras informações pessoais na senha.</p>
                        </div>
                        <div class="recommendation-item">
                            <h5>🔄 Altere Regularmente</h5>
                            <p>Recomendamos alterar sua senha a cada 3-6 meses para manter a segurança da conta.</p>
                        </div>
                        <div class="recommendation-item">
                            <h5>🤐 Mantenha Sigilo</h5>
                            <p>Nunca compartilhe sua senha com outras pessoas, nem a anote em locais visíveis.</p>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <?php if (!$is_primeiro_acesso): ?>
                    <a href="index.php" class="btn btn-secondary">Cancelar</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
                        🔄 Alterar Senha
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let requirements = {
            length: false,
            upper: false,
            lower: false,
            number: false,
            special: false,
            different: false,
            match: false
        };

        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const button = field.nextElementSibling;
            
            if (field.type === 'password') {
                field.type = 'text';
                button.textContent = '🙈';
                button.title = 'Ocultar senha';
            } else {
                field.type = 'password';
                button.textContent = '👁️';
                button.title = 'Mostrar senha';
            }
        }

        function checkPasswordStrength() {
            const password = document.getElementById('nova_senha').value;
            const strengthProgress = document.getElementById('strengthProgress');
            const strengthText = document.getElementById('strengthText');
            const strengthScore = document.getElementById('strengthScore');
            
            let score = 0;
            let feedback = '';
            
            // Limpar classes anteriores
            strengthProgress.className = 'strength-progress';
            
            if (password.length === 0) {
                strengthText.textContent = 'Digite uma senha para ver a análise';
                strengthScore.textContent = '0/6';
                return;
            }
            
            // Verificar critérios
            if (password.length >= 6) {
                score += 1;
                requirements.length = true;
                updateRequirement('req-length', true);
            } else {
                requirements.length = false;
                updateRequirement('req-length', false);
            }
            
            if (password.length >= 10) score += 1;
            
            if (/[a-z]/.test(password)) {
                score += 1;
                requirements.lower = true;
                updateRequirement('req-lower', true);
            } else {
                requirements.lower = false;
                updateRequirement('req-lower', false);
            }
            
            if (/[A-Z]/.test(password)) {
                score += 1;
                requirements.upper = true;
                updateRequirement('req-upper', true);
            } else {
                requirements.upper = false;
                updateRequirement('req-upper', false);
            }
            
            if (/[0-9]/.test(password)) {
                score += 1;
                requirements.number = true;
                updateRequirement('req-number', true);
            } else {
                requirements.number = false;
                updateRequirement('req-number', false);
            }
            
            if (/[^A-Za-z0-9]/.test(password)) {
                score += 1;
                requirements.special = true;
                updateRequirement('req-special', true);
            } else {
                requirements.special = false;
                updateRequirement('req-special', false);
            }
            
            // Verificar se é diferente da senha atual
            const senhaAtual = document.getElementById('senha_atual').value;
            if (password !== senhaAtual && senhaAtual.length > 0) {
                requirements.different = true;
                updateRequirement('req-different', true);
            } else {
                requirements.different = senhaAtual.length === 0; // Se senha atual vazia, considerar válido
                updateRequirement('req-different', requirements.different);
            }
            
            // Determinar nível de força
            if (score < 2) {
                strengthProgress.classList.add('strength-very-weak');
                feedback = 'Muito fraca';
                strengthText.style.color = '#ff4757';
            } else if (score < 3) {
                strengthProgress.classList.add('strength-weak');
                feedback = 'Fraca';
                strengthText.style.color = '#ff6b81';
            } else if (score < 4) {
                strengthProgress.classList.add('strength-fair');
                feedback = 'Razoável';
                strengthText.style.color = '#ffa502';
            } else if (score < 5) {
                strengthProgress.classList.add('strength-good');
                feedback = 'Boa';
                strengthText.style.color = '#7bed9f';
            } else {
                strengthProgress.classList.add('strength-strong');
                feedback = 'Muito forte';
                strengthText.style.color = '#2ed573';
            }
            
            strengthText.textContent = `Força da senha: ${feedback}`;
            strengthScore.textContent = `${score}/6`;
        }

        function checkPasswordMatch() {
            const novaSenha = document.getElementById('nova_senha').value;
            const confirmarSenha = document.getElementById('confirmar_senha').value;
            const matchIndicator = document.getElementById('matchIndicator');
            const confirmarField = document.getElementById('confirmar_senha');
            
            if (confirmarSenha.length === 0) {
                matchIndicator.textContent = '';
                confirmarField.className = confirmarField.className.replace(' success', '').replace(' error', '');
                requirements.match = false;
                return;
            }
            
            if (novaSenha === confirmarSenha) {
                matchIndicator.textContent = '✅ Senhas coincidem';
                matchIndicator.className = 'match-indicator success';
                confirmarField.classList.add('success');
                confirmarField.classList.remove('error');
                requirements.match = true;
            } else {
                matchIndicator.textContent = '❌ Senhas não coincidem';
                matchIndicator.className = 'match-indicator error';
                confirmarField.classList.add('error');
                confirmarField.classList.remove('success');
                requirements.match = false;
            }
        }

        function updateRequirement(elementId, met) {
            const element = document.getElementById(elementId);
            element.textContent = met ? '✅' : '❌';
            element.style.color = met ? '#28a745' : '#dc3545';
        }

        function checkAllRequirements() {
            const submitBtn = document.getElementById('submitBtn');
            const novaSenha = document.getElementById('nova_senha').value;
            const senhaAtual = document.getElementById('senha_atual').value;
            
            // Verificar se senha é diferente da atual
            if (senhaAtual.length > 0) {
                requirements.different = novaSenha !== senhaAtual;
                updateRequirement('req-different', requirements.different);
            }
            
            // Verificar se todos os requisitos mínimos estão atendidos
            const minRequirements = requirements.length && requirements.different && requirements.match;
            
            if (minRequirements && novaSenha.length >= 6) {
                submitBtn.disabled = false;
                submitBtn.style.opacity = '1';
            } else {
                submitBtn.disabled = true;
                submitBtn.style.opacity = '0.6';
            }
        }

        // Event listeners
        document.getElementById('senha_atual').addEventListener('input', function() {
            checkAllRequirements();
        });

        document.getElementById('alterarSenhaForm').addEventListener('submit', function(e) {
            const novaSenha = document.getElementById('nova_senha').value;
            const confirmarSenha = document.getElementById('confirmar_senha').value;
            const senhaAtual = document.getElementById('senha_atual').value;
            
            if (novaSenha.length < 6) {
                e.preventDefault();
                alert('A nova senha deve ter pelo menos 6 caracteres!');
                return;
            }
            
            if (novaSenha !== confirmarSenha) {
                e.preventDefault();
                alert('Nova senha e confirmação não coincidem!');
                return;
            }
            
            if (novaSenha === senhaAtual) {
                e.preventDefault();
                alert('A nova senha deve ser diferente da atual!');
                return;
            }
            
            // Mostrar loading
            document.getElementById('loadingOverlay').style.display = 'flex';
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('submitBtn').textContent = 'Processando...';
        });

        // Verificar se senha foi alterada com sucesso e redirecionar
        <?php if ($sucesso && $is_primeiro_acesso): ?>
        setTimeout(function() {
            window.location.href = 'index.php';
        }, 3000);
        <?php endif; ?>

        // Animações de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const elements = document.querySelectorAll('.fade-in');
            elements.forEach((el, index) => {
                setTimeout(() => {
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Atalhos de teclado
        document.addEventListener('keydown', function(e) {
            // Ctrl + Enter para submeter
            if (e.ctrlKey && e.key === 'Enter') {
                const submitBtn = document.getElementById('submitBtn');
                if (!submitBtn.disabled) {
                    document.getElementById('alterarSenhaForm').submit();
                }
            }
            
            // Escape para cancelar (se não for primeiro acesso)
            if (e.key === 'Escape' && !<?php echo $is_primeiro_acesso ? 'true' : 'false'; ?>) {
                window.location.href = 'index.php';
            }
        });

        // Dicas de força de senha em tempo real
        document.getElementById('nova_senha').addEventListener('focus', function() {
            const tips = document.querySelector('.password-tips');
            tips.style.borderColor = '#667eea';
            tips.style.backgroundColor = '#f0f8ff';
        });

        document.getElementById('nova_senha').addEventListener('blur', function() {
            const tips = document.querySelector('.password-tips');
            tips.style.borderColor = '#bbdefb';
            tips.style.backgroundColor = '#e3f2fd';
        });

        // Tooltip informativo
        function showTooltip(element, message) {
            const tooltip = document.createElement('div');
            tooltip.textContent = message;
            tooltip.style.cssText = `
                position: absolute;
                background: #333;
                color: white;
                padding: 0.5rem;
                border-radius: 4px;
                font-size: 0.8rem;
                z-index: 1000;
                top: -40px;
                left: 50%;
                transform: translateX(-50%);
                white-space: nowrap;
                opacity: 0;
                transition: opacity 0.3s;
            `;
            
            element.style.position = 'relative';
            element.appendChild(tooltip);
            
            setTimeout(() => tooltip.style.opacity = '1', 10);
            setTimeout(() => {
                tooltip.style.opacity = '0';
                setTimeout(() => element.removeChild(tooltip), 300);
            }, 2000);
        }

        // Feedback visual para campos
        document.querySelectorAll('input[type="password"]').forEach(input => {
            input.addEventListener('focus', function() {
                this.style.transform = 'scale(1.02)';
            });
            
            input.addEventListener('blur', function() {
                this.style.transform = 'scale(1)';
            });
        });
    </script>
</body>
</html>
