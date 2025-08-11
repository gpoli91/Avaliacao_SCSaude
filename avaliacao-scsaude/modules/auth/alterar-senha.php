<?php
$page_title = 'Alterar Senha';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();
$first_access = isset($_GET['first_access']) && $_GET['first_access'] == '1';

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        $senha_atual = $_POST['senha_atual'] ?? '';
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirmar_senha = $_POST['confirmar_senha'] ?? '';
        
        // Validações
        if (empty($senha_atual) || empty($nova_senha) || empty($confirmar_senha)) {
            showMessage('danger', 'Todos os campos são obrigatórios.');
        } elseif ($nova_senha !== $confirmar_senha) {
            showMessage('danger', 'A confirmação da nova senha não confere.');
        } elseif (strlen($nova_senha) < 6) {
            showMessage('danger', 'A nova senha deve ter pelo menos 6 caracteres.');
        } elseif ($nova_senha === $senha_atual) {
            showMessage('danger', 'A nova senha deve ser diferente da senha atual.');
        } else {
            try {
                // Verificar senha atual
                $stmt = $db->prepare("SELECT senha FROM usuarios WHERE id = ?");
                $stmt->execute([$current_user['id']]);
                $user_data = $stmt->fetch();
                
                if (!$user_data || !verifyPassword($senha_atual, $user_data['senha'])) {
                    showMessage('danger', 'Senha atual incorreta.');
                } else {
                    // Atualizar senha
                    $nova_senha_hash = hashPassword($nova_senha);
                    $stmt = $db->prepare("
                        UPDATE usuarios 
                        SET senha = ?, primeiro_acesso = 0, updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$nova_senha_hash, $current_user['id']]);
                    
                    // Log da ação
                    logAction('Senha alterada', 'usuarios', $current_user['id']);
                    
                    showMessage('success', 'Senha alterada com sucesso!');
                    
                    // Redirecionar após alguns segundos
                    if ($first_access) {
                        echo '<script>setTimeout(function(){ window.location.href = "/avaliacao-scsaude/dashboard.php"; }, 2000);</script>';
                    }
                }
            } catch (Exception $e) {
                error_log("Erro ao alterar senha: " . $e->getMessage());
                showMessage('danger', 'Erro interno. Tente novamente.');
            }
        }
    }
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-key"></i> Alterar Senha
                </h2>
                <p class="text-muted mb-0">
                    <?php if ($first_access): ?>
                        Primeiro acesso detectado. Por favor, altere sua senha para continuar.
                    <?php else: ?>
                        Mantenha sua conta segura alterando sua senha regularmente
                    <?php endif; ?>
                </p>
            </div>
            <?php if (!$first_access): ?>
                <a href="/avaliacao-scsaude/dashboard.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
            <?php endif; ?>
        </div>
        
        <?php if ($first_access): ?>
        <!-- Alerta para primeiro acesso -->
        <div class="alert alert-warning mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Primeiro Acesso Detectado!</strong><br>
            Por questões de segurança, você deve alterar sua senha antes de continuar usando o sistema.
        </div>
        <?php endif; ?>
        
        <!-- Formulário de Alteração de Senha -->
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-shield-alt"></i> Segurança da Conta
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="needs-validation" novalidate id="alterarSenhaForm">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            
                            <div class="mb-3">
                                <label for="senha_atual" class="form-label-sc">
                                    <i class="fas fa-lock"></i> Senha Atual *
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control form-control-sc" id="senha_atual" 
                                           name="senha_atual" placeholder="Digite sua senha atual" required>
                                    <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#senha_atual">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback">
                                    Por favor, digite sua senha atual.
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="nova_senha" class="form-label-sc">
                                    <i class="fas fa-key"></i> Nova Senha *
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control form-control-sc" id="nova_senha" 
                                           name="nova_senha" placeholder="Digite sua nova senha" required minlength="6">
                                    <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#nova_senha">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback">
                                    A nova senha deve ter pelo menos 6 caracteres.
                                </div>
                                <div class="form-text">
                                    <small>
                                        <strong>Dicas para uma senha segura:</strong><br>
                                        • Pelo menos 6 caracteres<br>
                                        • Combine letras, números e símbolos<br>
                                        • Evite informações pessoais
                                    </small>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="confirmar_senha" class="form-label-sc">
                                    <i class="fas fa-check"></i> Confirmar Nova Senha *
                                </label>
                                <div class="input-group">
                                    <input type="password" class="form-control form-control-sc" id="confirmar_senha" 
                                           name="confirmar_senha" placeholder="Confirme sua nova senha" required>
                                    <button class="btn btn-outline-secondary toggle-password" type="button" data-target="#confirmar_senha">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="invalid-feedback">
                                    Por favor, confirme sua nova senha.
                                </div>
                            </div>
                            
                            <!-- Indicador de força da senha -->
                            <div class="mb-3">
                                <small class="text-muted">Força da senha:</small>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar" id="password-strength" style="width: 0%"></div>
                                </div>
                                <small id="password-strength-text" class="text-muted"></small>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-sc-primary">
                                    <i class="fas fa-save"></i> Alterar Senha
                                </button>
                                
                                <?php if (!$first_access): ?>
                                    <a href="/avaliacao-scsaude/dashboard.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-times"></i> Cancelar
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Informações de Segurança -->
                <div class="card card-sc mt-4">
                    <div class="card-header">
                        <h6 class="mb-0">
                            <i class="fas fa-info-circle"></i> Informações de Segurança
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <small class="text-muted">
                                    <strong>Último acesso:</strong><br>
                                    <?php echo formatDateTimeBR($current_user['ultimo_login']); ?>
                                </small>
                            </div>
                            <div class="col-md-6">
                                <small class="text-muted">
                                    <strong>Perfil:</strong><br>
                                    <?php echo htmlspecialchars($current_user['perfil_nome']); ?>
                                </small>
                            </div>
                        </div>
                        
                        <hr class="my-3">
                        
                        <div class="alert alert-info mb-0">
                            <small>
                                <i class="fas fa-shield-alt"></i>
                                <strong>Dicas de Segurança:</strong><br>
                                • Altere sua senha regularmente<br>
                                • Nunca compartilhe suas credenciais<br>
                                • Sempre faça logout ao terminar<br>
                                • Reporte atividades suspeitas à TI
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Validação de confirmação de senha em tempo real
    $('#confirmar_senha').on('input', function() {
        const novaSenha = $('#nova_senha').val();
        const confirmarSenha = $(this).val();
        
        if (confirmarSenha && novaSenha !== confirmarSenha) {
            $(this).addClass('is-invalid');
            $(this).siblings('.invalid-feedback').text('As senhas não conferem');
        } else if (confirmarSenha) {
            $(this).removeClass('is-invalid').addClass('is-valid');
        } else {
            $(this).removeClass('is-invalid is-valid');
        }
    });
    
    // Avaliador de força da senha
    $('#nova_senha').on('input', function() {
        const password = $(this).val();
        const strength = calculatePasswordStrength(password);
        
        updatePasswordStrengthIndicator(strength);
    });
    
    // Validação do formulário
    $('#alterarSenhaForm').on('submit', function(e) {
        const novaSenha = $('#nova_senha').val();
        const confirmarSenha = $('#confirmar_senha').val();
        
        if (novaSenha !== confirmarSenha) {
            e.preventDefault();
            $('#confirmar_senha').addClass('is-invalid');
            SCAvaliacaoApp.showToast('danger', 'As senhas não conferem!');
            return false;
        }
        
        if (novaSenha.length < 6) {
            e.preventDefault();
            $('#nova_senha').addClass('is-invalid');
            SCAvaliacaoApp.showToast('danger', 'A senha deve ter pelo menos 6 caracteres!');
            return false;
        }
    });
    
    // Foco no primeiro campo
    $('#senha_atual').focus();
    
    <?php if ($first_access): ?>
    // Mostrar modal explicativo para primeiro acesso
    setTimeout(function() {
        SCAvaliacaoApp.showToast('info', 'Bem-vindo! Por favor, defina uma nova senha para sua conta.', 8000);
    }, 1000);
    <?php endif; ?>
});

function calculatePasswordStrength(password) {
    let strength = 0;
    let checks = {
        length: password.length >= 6,
        lowercase: /[a-z]/.test(password),
        uppercase: /[A-Z]/.test(password),
        numbers: /\d/.test(password),
        special: /[^A-Za-z0-9]/.test(password)
    };
    
    // Pontuação baseada nos critérios
    if (checks.length) strength += 20;
    if (checks.lowercase) strength += 20;
    if (checks.uppercase) strength += 20;
    if (checks.numbers) strength += 20;
    if (checks.special) strength += 20;
    
    // Bônus por comprimento
    if (password.length >= 8) strength += 10;
    if (password.length >= 12) strength += 10;
    
    return Math.min(100, strength);
}

function updatePasswordStrengthIndicator(strength) {
    const $progressBar = $('#password-strength');
    const $strengthText = $('#password-strength-text');
    
    let colorClass = 'bg-danger';
    let text = 'Muito fraca';
    
    if (strength >= 80) {
        colorClass = 'bg-success';
        text = 'Muito forte';
    } else if (strength >= 60) {
        colorClass = 'bg-info';
        text = 'Forte';
    } else if (strength >= 40) {
        colorClass = 'bg-warning';
        text = 'Média';
    } else if (strength >= 20) {
        colorClass = 'bg-danger';
        text = 'Fraca';
    }
    
    $progressBar.removeClass('bg-danger bg-warning bg-info bg-success')
                .addClass(colorClass)
                .css('width', strength + '%');
    
    $strengthText.text(text);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
