<?php
$page_title = 'Meu Perfil';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Processar formulário de atualização
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        $nome = cleanInput($_POST['nome'] ?? '');
        $email = cleanInput($_POST['email'] ?? '');
        
        if (empty($nome) || empty($email)) {
            showMessage('danger', 'Nome e email são obrigatórios.');
        } elseif (!isValidEmail($email)) {
            showMessage('danger', 'Email inválido.');
        } else {
            try {
                // Verificar se o email já existe em outro usuário
                $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ? AND id != ?");
                $stmt->execute([$email, $current_user['id']]);
                
                if ($stmt->fetch()) {
                    showMessage('danger', 'Este email já está sendo usado por outro usuário.');
                } else {
                    // Buscar dados anteriores para log
                    $dados_anteriores = [
                        'nome' => $current_user['nome'],
                        'email' => $current_user['email']
                    ];
                    
                    // Atualizar dados
                    $stmt = $db->prepare("
                        UPDATE usuarios 
                        SET nome = ?, email = ?, updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $email, $current_user['id']]);
                    
                    // Atualizar sessão
                    $_SESSION['user_name'] = $nome;
                    $_SESSION['user_email'] = $email;
                    
                    // Log da ação
                    logAction('Perfil atualizado', 'usuarios', $current_user['id'], $dados_anteriores, compact('nome', 'email'));
                    
                    showMessage('success', 'Perfil atualizado com sucesso!');
                    
                    // Recarregar dados do usuário
                    $current_user = getCurrentUser();
                }
            } catch (Exception $e) {
                error_log("Erro ao atualizar perfil: " . $e->getMessage());
                showMessage('danger', 'Erro interno. Tente novamente.');
            }
        }
    }
}

// Buscar estatísticas do usuário
$estatisticas = [];
try {
    // Avaliações realizadas
    $stmt = $db->prepare("
        SELECT COUNT(*) as total,
               COUNT(CASE WHEN finalizada = 1 THEN 1 END) as finalizadas
        FROM avaliacoes 
        WHERE avaliador_id = ?
    ");
    $stmt->execute([$current_user['id']]);
    $estatisticas['avaliacoes'] = $stmt->fetch();
    
    // Colaboradores sob supervisão
    $stmt = $db->prepare("
        SELECT COUNT(*) as total
        FROM usuarios 
        WHERE supervisor_id = ? AND ativo = 1
    ");
    $stmt->execute([$current_user['id']]);
    $estatisticas['subordinados'] = $stmt->fetchColumn();
    
    // Última atividade
    $stmt = $db->prepare("
        SELECT created_at 
        FROM logs_sistema 
        WHERE usuario_id = ? 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$current_user['id']]);
    $estatisticas['ultima_atividade'] = $stmt->fetchColumn();
    
} catch (Exception $e) {
    error_log("Erro ao buscar estatísticas do perfil: " . $e->getMessage());
}

// Buscar histórico de atividades recentes
$atividades_recentes = [];
try {
    $stmt = $db->prepare("
        SELECT acao, created_at, ip_address
        FROM logs_sistema 
        WHERE usuario_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$current_user['id']]);
    $atividades_recentes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar atividades recentes: " . $e->getMessage());
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-user-circle"></i> Meu Perfil
                </h2>
                <p class="text-muted mb-0">Gerencie suas informações pessoais e configurações de conta</p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/auth/alterar-senha.php" class="btn btn-outline-secondary">
                    <i class="fas fa-key"></i> Alterar Senha
                </a>
                <a href="/avaliacao-scsaude/dashboard.php" class="btn btn-sc-outline">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
            </div>
        </div>
        
        <div class="row">
            <!-- Informações do Perfil -->
            <div class="col-lg-8 mb-4">
                <div class="card card-sc h-100">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-edit"></i> Informações Pessoais
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="needs-validation" novalidate>
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="nome" class="form-label-sc">
                                        <i class="fas fa-user"></i> Nome Completo *
                                    </label>
                                    <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                                           value="<?php echo htmlspecialchars($current_user['nome']); ?>" 
                                           required maxlength="100">
                                    <div class="invalid-feedback">
                                        Por favor, digite seu nome completo.
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label-sc">
                                        <i class="fas fa-envelope"></i> Email *
                                    </label>
                                    <input type="email" class="form-control form-control-sc" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($current_user['email']); ?>" 
                                           required maxlength="100">
                                    <div class="invalid-feedback">
                                        Por favor, digite um email válido.
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Informações apenas para visualização -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-sc">
                                        <i class="fas fa-shield-alt"></i> Perfil
                                    </label>
                                    <input type="text" class="form-control form-control-sc" 
                                           value="<?php echo htmlspecialchars($current_user['perfil_nome']); ?>" 
                                           readonly>
                                    <small class="form-text text-muted">Este campo não pode ser alterado</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-sc">
                                        <i class="fas fa-building"></i> Setor
                                    </label>
                                    <input type="text" class="form-control form-control-sc" 
                                           value="<?php echo htmlspecialchars($current_user['setor_nome'] ?? 'Não definido'); ?>" 
                                           readonly>
                                    <small class="form-text text-muted">Entre em contato com RH para alterações</small>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-sc">
                                        <i class="fas fa-user-cog"></i> Função
                                    </label>
                                    <input type="text" class="form-control form-control-sc" 
                                           value="<?php echo htmlspecialchars($current_user['funcao_nome'] ?? 'Não definida'); ?>" 
                                           readonly>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-sc">
                                        <i class="fas fa-calendar"></i> Data de Admissão
                                    </label>
                                    <input type="text" class="form-control form-control-sc" 
                                           value="<?php echo formatDateBR($current_user['data_admissao']); ?>" 
                                           readonly>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <button type="submit" class="btn btn-sc-primary">
                                    <i class="fas fa-save"></i> Salvar Alterações
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Estatísticas e Informações -->
            <div class="col-lg-4">
                <!-- Estatísticas Rápidas -->
                <div class="card card-sc mb-4">
                    <div class="card-header">
                        <h6 class="mb-0">
                            <i class="fas fa-chart-line"></i> Suas Estatísticas
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <h4 class="text-sc-blue"><?php echo $estatisticas['avaliacoes']['total'] ?? 0; ?></h4>
                                <small class="text-muted">Avaliações Criadas</small>
                            </div>
                            <div class="col-6 mb-3">
                                <h4 class="text-success"><?php echo $estatisticas['avaliacoes']['finalizadas'] ?? 0; ?></h4>
                                <small class="text-muted">Finalizadas</small>
                            </div>
                            <div class="col-12">
                                <h4 class="text-info"><?php echo $estatisticas['subordinados'] ?? 0; ?></h4>
                                <small class="text-muted">Colaboradores Supervisionados</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Informações da Conta -->
                <div class="card card-sc mb-4">
                    <div class="card-header">
                        <h6 class="mb-0">
                            <i class="fas fa-info-circle"></i> Informações da Conta
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <small class="text-muted">
                                <strong>Último Login:</strong><br>
                                <?php echo formatDateTimeBR($current_user['ultimo_login']); ?>
                            </small>
                        </div>
                        
                        <div class="mb-3">
                            <small class="text-muted">
                                <strong>Conta Criada:</strong><br>
                                <?php echo formatDateTimeBR($current_user['created_at']); ?>
                            </small>
                        </div>
                        
                        <div class="mb-3">
                            <small class="text-muted">
                                <strong>Última Atividade:</strong><br>
                                <?php echo $estatisticas['ultima_atividade'] ? formatDateTimeBR($estatisticas['ultima_atividade']) : 'Nenhuma atividade registrada'; ?>
                            </small>
                        </div>
                        
                        <div class="mb-0">
                            <small class="text-muted">
                                <strong>Status da Conta:</strong><br>
                                <span class="badge bg-success">Ativa</span>
                            </small>
                        </div>
                    </div>
                </div>
                
                <!-- Ações Rápidas -->
                <div class="card card-sc">
                    <div class="card-header">
                        <h6 class="mb-0">
                            <i class="fas fa-bolt"></i> Ações Rápidas
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php" class="btn btn-sm btn-sc-primary">
                                <i class="fas fa-plus"></i> Nova Avaliação
                            </a>
                            
                            <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php" class="btn btn-sm btn-sc-outline">
                                <i class="fas fa-list"></i> Minhas Avaliações
                            </a>
                            
                            <a href="/avaliacao-scsaude/modules/relatorios/individual.php?colaborador=<?php echo $current_user['id']; ?>" 
                               class="btn btn-sm btn-outline-info">
                                <i class="fas fa-chart-bar"></i> Meu Histórico
                            </a>
                            
                            <hr class="my-2">
                            
                            <a href="/avaliacao-scsaude/modules/auth/alterar-senha.php" class="btn btn-sm btn-outline-warning">
                                <i class="fas fa-key"></i> Alterar Senha
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Atividades Recentes -->
        <?php if (!empty($atividades_recentes)): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-history"></i> Atividades Recentes
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Ação</th>
                                        <th>Data/Hora</th>
                                        <th>IP</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($atividades_recentes as $atividade): ?>
                                        <tr>
                                            <td>
                                                <span class="badge <?php 
                                                    if (strpos($atividade['acao'], 'Login') !== false) echo 'bg-success';
                                                    elseif (strpos($atividade['acao'], 'Logout') !== false) echo 'bg-secondary';
                                                    elseif (strpos($atividade['acao'], 'criado') !== false) echo 'bg-primary';
                                                    elseif (strpos($atividade['acao'], 'atualizado') !== false) echo 'bg-info';
                                                    else echo 'bg-warning';
                                                ?>">
                                                    <?php echo htmlspecialchars($atividade['acao']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small><?php echo formatDateTimeBR($atividade['created_at']); ?></small>
                                            </td>
                                            <td>
                                                <small class="text-muted"><?php echo htmlspecialchars($atividade['ip_address']); ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
$(document).ready(function() {
    // Validação de email em tempo real
    $('#email').on('blur', function() {
        const email = $(this).val();
        if (email && !SCAvaliacaoApp.validateEmail(email)) {
            $(this).addClass('is-invalid');
            $(this).siblings('.invalid-feedback').text('Email inválido');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    // Destacar campos alterados
    $('input[type="text"], input[type="email"]').on('input', function() {
        const $this = $(this);
        const originalValue = $this.attr('data-original') || $this.val();
        
        if (!$this.attr('data-original')) {
            $this.attr('data-original', $this.val());
        }
        
        if ($this.val() !== originalValue) {
            $this.addClass('border-warning');
        } else {
            $this.removeClass('border-warning');
        }
    });
    
    // Confirmação antes de salvar se houver alterações
    $('form').on('submit', function(e) {
        const changedFields = $('input.border-warning').length;
        
        if (changedFields > 0) {
            if (!confirm('Tem certeza que deseja salvar as alterações em seu perfil?')) {
                e.preventDefault();
                return false;
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
