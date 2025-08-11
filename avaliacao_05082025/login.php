<?php
require_once 'config/database.php';
iniciarSessaoSegura();

$erro = '';

if ($_POST) {
    $matricula = sanitize($_POST['matricula']);
    $senha = $_POST['senha'] ?? '';
    
    if (!empty($matricula) && !empty($senha)) {
        $usuario = verificarSenha($matricula, $senha);
        
        if ($usuario) {
            $_SESSION['user_id'] = $usuario['id'];
            $_SESSION['nome'] = $usuario['nome'];
            $_SESSION['matricula'] = $usuario['matricula'];
            $_SESSION['nivel'] = $usuario['nivel'];
            $_SESSION['setor'] = $usuario['setor'];
            $_SESSION['funcao'] = $usuario['funcao'];
            $_SESSION['login_time'] = time();
            
            // Registrar log de login
            registrarLog($usuario['id'], 'LOGIN');
            
            // Verificar se é primeiro acesso
            if (isPrimeiroAcesso($usuario['id'])) {
                header("Location: alterar_senha.php");
            } else {
                header("Location: index.php");
            }
            exit();
        } else {
            $erro = "Matrícula ou senha inválidos!";
            
            // Log de tentativa de login inválida
            registrarLog(null, 'LOGIN_FALHOU', 'colaboradores', null, null, [
                'matricula' => $matricula,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
        }
    } else {
        $erro = "Por favor, preencha todos os campos!";
    }
}

// Se já estiver logado, redireciona
if (isset($_SESSION['user_id'])) {
    // Verificar se precisa alterar senha
    if (verificarNecessidadeAlterarSenha()) {
        header("Location: alterar_senha.php");
    } else {
        header("Location: index.php");
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo SISTEMA_NOME; ?></title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }

        .login-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 450px;
            backdrop-filter: blur(10px);
        }

        .logo {
            text-align: center;
            margin-bottom: 2rem;
        }

        .logo h1 {
            color: #333;
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .logo p {
            color: #666;
            font-size: 1rem;
        }

        .version-info {
            text-align: center;
            color: #999;
            font-size: 0.8rem;
            margin-bottom: 1.5rem;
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

        .form-group input {
            width: 100%;
            padding: 1rem;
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

        .password-toggle {
            position: relative;
        }

        .password-toggle button {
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
        }

        .password-toggle button:hover {
            color: #333;
        }

        .btn-login {
            width: 100%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
        }

        .btn-login:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .erro {
            background: #fff5f5;
            color: #c53030;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border: 1px solid #fed7d7;
            text-align: center;
            font-weight: 500;
        }

        .info {
            background: #f0f8ff;
            color: #2b6cb0;
            padding: 1rem;
            border-radius: 8px;
            margin-top: 1rem;
            border: 1px solid #bee3f8;
            font-size: 0.9rem;
            text-align: center;
        }

        .demo-users {
            margin-top: 1.5rem;
            padding: 1rem;
            background: #f7fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        .demo-users h4 {
            color: #2d3748;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }

        .demo-users .user-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem;
            margin: 0.3rem 0;
            background: white;
            border-radius: 5px;
            font-size: 0.8rem;
            border: 1px solid #e2e8f0;
        }

        .demo-users .user-item:hover {
            background: #f1f5f9;
            cursor: pointer;
        }

        .demo-users .user-level {
            font-weight: 600;
            color: #4a5568;
        }

        .demo-users .user-credentials {
            color: #667eea;
            font-family: monospace;
        }

        .security-notice {
            background: #fef5e7;
            border: 1px solid #f6e05e;
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1rem;
            font-size: 0.85rem;
            color: #744210;
        }

        .security-notice strong {
            color: #c05621;
        }

        .loading {
            display: none;
            text-align: center;
            margin-top: 1rem;
        }

        .loading .spinner {
            border: 2px solid #f3f3f3;
            border-top: 2px solid #667eea;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            animation: spin 1s linear infinite;
            display: inline-block;
            margin-right: 0.5rem;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .footer-info {
            text-align: center;
            margin-top: 2rem;
            color: #999;
            font-size: 0.8rem;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 2rem;
                margin: 1rem;
            }
            
            .demo-users .user-item {
                flex-direction: column;
                text-align: center;
                gap: 0.3rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <h1><?php echo SISTEMA_NOME; ?></h1>
            <p>Entre com suas credenciais</p>
        </div>

        <div class="version-info">
            Versão <?php echo SISTEMA_VERSAO; ?> • <?php echo SISTEMA_ANO; ?>
        </div>

        <?php if ($erro): ?>
            <div class="erro">⚠️ <?php echo $erro; ?></div>
        <?php endif; ?>

        <form method="POST" id="loginForm">
            <div class="form-group">
                <label for="matricula">Matrícula</label>
                <input type="text" id="matricula" name="matricula" required 
                       value="<?php echo $_POST['matricula'] ?? ''; ?>" 
                       placeholder="Digite sua matrícula"
                       autocomplete="username">
            </div>

            <div class="form-group">
                <label for="senha">Senha</label>
                <div class="password-toggle">
                    <input type="password" id="senha" name="senha" required 
                           placeholder="Digite sua senha"
                           autocomplete="current-password">
                    <button type="button" onclick="togglePassword()" title="Mostrar/Ocultar senha">
                        👁️
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login" id="submitBtn">
                Entrar
            </button>

            <div class="loading" id="loading">
                <div class="spinner"></div>
                Verificando credenciais...
            </div>
        </form>

        <div class="info">
            <strong>Primeira vez?</strong><br>
            Use sua matrícula como senha temporária. Você será solicitado a alterar após o primeiro acesso.
        </div>

        <!--div class="demo-users">
            <h4>👥 Usuários de Demonstração:</h4>
            
            <div class="user-item" onclick="preencherLogin('SUP001', 'SUP001')">
                <span class="user-level">Superintendente</span>
                <span class="user-credentials">SUP001 / SUP001</span>
            </div>
            
            <div class="user-item" onclick="preencherLogin('GER001', 'GER001')">
                <span class="user-level">Gerente</span>
                <span class="user-credentials">GER001 / GER001</span>
            </div>
            
            <div class="user-item" onclick="preencherLogin('SUV001', 'SUV001')">
                <span class="user-level">Supervisor</span>
                <span class="user-credentials">SUV001 / SUV001</span>
            </div>
            
            <div class="user-item" onclick="preencherLogin('COL001', 'COL001')">
                <span class="user-level">Colaborador</span>
                <span class="user-credentials">COL001 / COL001</span>
            </div>
        </div-->

        <div class="security-notice">
            <strong>🔒 Aviso de Segurança:</strong><br>
            Altere sua senha padrão imediatamente após o primeiro acesso. 
            Nunca compartilhe suas credenciais com outras pessoas.
        </div>

        <div class="footer-info">
            Sistema desenvolvido para gestão de avaliações corporativas
        </div>
    </div>

    <script>
        function togglePassword() {
            const senhaInput = document.getElementById('senha');
            const toggleBtn = senhaInput.nextElementSibling;
            
            if (senhaInput.type === 'password') {
                senhaInput.type = 'text';
                toggleBtn.textContent = '🙈';
                toggleBtn.title = 'Ocultar senha';
            } else {
                senhaInput.type = 'password';
                toggleBtn.textContent = '👁️';
                toggleBtn.title = 'Mostrar senha';
            }
        }

        function preencherLogin(matricula, senha) {
            document.getElementById('matricula').value = matricula;
            document.getElementById('senha').value = senha;
            
            // Destacar os campos preenchidos
            document.getElementById('matricula').style.borderColor = '#667eea';
            document.getElementById('senha').style.borderColor = '#667eea';
            
            setTimeout(() => {
                document.getElementById('matricula').style.borderColor = '';
                document.getElementById('senha').style.borderColor = '';
            }, 2000);
        }

        // Validação do formulário
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const matricula = document.getElementById('matricula').value.trim();
            const senha = document.getElementById('senha').value;
            
            if (!matricula || !senha) {
                e.preventDefault();
                alert('Por favor, preencha todos os campos!');
                return;
            }
            
            // Mostrar loading
            document.getElementById('submitBtn').disabled = true;
            document.getElementById('submitBtn').textContent = 'Entrando...';
            document.getElementById('loading').style.display = 'block';
        });

        // Limpar loading se houver erro
        window.addEventListener('load', function() {
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').textContent = 'Entrar';
            document.getElementById('loading').style.display = 'none';
        });

        // Focar no primeiro campo vazio
        window.addEventListener('load', function() {
            const matricula = document.getElementById('matricula');
            const senha = document.getElementById('senha');
            
            if (!matricula.value) {
                matricula.focus();
            } else if (!senha.value) {
                senha.focus();
            }
        });

        // Permitir Enter para submeter
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('loginForm').submit();
            }
        });

        // Salvar matrícula no localStorage para conveniência (opcional)
        document.getElementById('loginForm').addEventListener('submit', function() {
            const matricula = document.getElementById('matricula').value;
            if (matricula && matricula !== 'SUP001' && matricula !== 'GER001' && 
                matricula !== 'SUV001' && matricula !== 'COL001') {
                localStorage.setItem('ultima_matricula', matricula);
            }
        });

        // Recuperar última matrícula (se não for demo)
        window.addEventListener('load', function() {
            const ultimaMatricula = localStorage.getItem('ultima_matricula');
            const matriculaInput = document.getElementById('matricula');
            
            if (ultimaMatricula && !matriculaInput.value) {
                matriculaInput.value = ultimaMatricula;
            }
        });
    </script>
</body>
</html>
