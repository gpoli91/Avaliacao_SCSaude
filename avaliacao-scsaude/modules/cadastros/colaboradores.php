<?php
$page_title = 'Cadastro de Colaboradores';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

// Verificar permissão (RH ou superior)
if (!hasPermission(2)) {
    showMessage('danger', 'Você não tem permissão para acessar esta página.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$db = getDB();
$setor_filtro = (int)($_GET['setor'] ?? 0);
$funcao_filtro = (int)($_GET['funcao'] ?? 0);

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'create':
                $nome = cleanInput($_POST['nome'] ?? '');
                $email = cleanInput($_POST['email'] ?? '');
                $perfil_id = (int)($_POST['perfil_id'] ?? 5);
                $setor_id = (int)($_POST['setor_id'] ?? 0);
                $funcao_id = (int)($_POST['funcao_id'] ?? 0);
                $data_admissao = convertDateToDB($_POST['data_admissao'] ?? '');
                $supervisor_id = (int)($_POST['supervisor_id'] ?? 0) ?: null;
                
                if (empty($nome) || empty($email) || $setor_id <= 0 || $funcao_id <= 0) {
                    showMessage('danger', 'Nome, email, setor e função são obrigatórios.');
                } elseif (!isValidEmail($email)) {
                    showMessage('danger', 'Email inválido.');
                } else {
                    try {
                        // Verificar se o email já existe
                        $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
                        $stmt->execute([$email]);
                        if ($stmt->fetch()) {
                            showMessage('danger', 'Este email já está cadastrado.');
                        } else {
                            // Senha temporária
                            $senha_temporaria = 'scsaude123';
                            $senha_hash = hashPassword($senha_temporaria);
                            
                            $stmt = $db->prepare("
                                INSERT INTO usuarios (nome, email, senha, perfil_id, setor_id, funcao_id, data_admissao, supervisor_id, primeiro_acesso) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                            ");
                            $stmt->execute([$nome, $email, $senha_hash, $perfil_id, $setor_id, $funcao_id, $data_admissao, $supervisor_id]);
                            
                            logAction('Colaborador criado', 'usuarios', $db->lastInsertId(), null, 
                                compact('nome', 'email', 'perfil_id', 'setor_id', 'funcao_id', 'data_admissao', 'supervisor_id'));
                            showMessage('success', "Colaborador cadastrado com sucesso! Senha temporária: $senha_temporaria");
                        }
                    } catch (Exception $e) {
                        error_log("Erro ao criar colaborador: " . $e->getMessage());
                        showMessage('danger', 'Erro ao cadastrar colaborador.');
                    }
                }
                break;
                
            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $nome = cleanInput($_POST['nome'] ?? '');
                $email = cleanInput($_POST['email'] ?? '');
                $perfil_id = (int)($_POST['perfil_id'] ?? 5);
                $setor_id = (int)($_POST['setor_id'] ?? 0);
                $funcao_id = (int)($_POST['funcao_id'] ?? 0);
                $data_admissao = convertDateToDB($_POST['data_admissao'] ?? '');
                $supervisor_id = (int)($_POST['supervisor_id'] ?? 0) ?: null;
                
                if ($id <= 0 || empty($nome) || empty($email) || $setor_id <= 0 || $funcao_id <= 0) {
                    showMessage('danger', 'Dados inválidos.');
                } elseif (!isValidEmail($email)) {
                    showMessage('danger', 'Email inválido.');
                } else {
                    try {
                        // Verificar se o email já existe em outro usuário
                        $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ? AND id != ?");
                        $stmt->execute([$email, $id]);
                        if ($stmt->fetch()) {
                            showMessage('danger', 'Este email já está sendo usado por outro usuário.');
                        } else {
                            // Buscar dados anteriores
                            $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
                            $stmt->execute([$id]);
                            $dados_anteriores = $stmt->fetch();
                            
                            // Atualizar
                            $stmt = $db->prepare("
                                UPDATE usuarios 
                                SET nome = ?, email = ?, perfil_id = ?, setor_id = ?, funcao_id = ?, 
                                    data_admissao = ?, supervisor_id = ?, updated_at = NOW() 
                                WHERE id = ?
                            ");
                            $stmt->execute([$nome, $email, $perfil_id, $setor_id, $funcao_id, $data_admissao, $supervisor_id, $id]);
                            
                            logAction('Colaborador atualizado', 'usuarios', $id, $dados_anteriores, 
                                compact('nome', 'email', 'perfil_id', 'setor_id', 'funcao_id', 'data_admissao', 'supervisor_id'));
                            showMessage('success', 'Colaborador atualizado com sucesso!');
                        }
                    } catch (Exception $e) {
                        error_log("Erro ao atualizar colaborador: " . $e->getMessage());
                        showMessage('danger', 'Erro ao atualizar colaborador.');
                    }
                }
                break;
                
            case 'toggle_status':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        $stmt = $db->prepare("UPDATE usuarios SET ativo = NOT ativo WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction('Status do colaborador alterado', 'usuarios', $id);
                        showMessage('success', 'Status do colaborador alterado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao alterar status do colaborador: " . $e->getMessage());
                        showMessage('danger', 'Erro ao alterar status do colaborador.');
                    }
                }
                break;
                
            case 'reset_password':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        $nova_senha = 'scsaude123';
                        $senha_hash = hashPassword($nova_senha);
                        
                        $stmt = $db->prepare("UPDATE usuarios SET senha = ?, primeiro_acesso = 1 WHERE id = ?");
                        $stmt->execute([$senha_hash, $id]);
                        
                        logAction('Senha resetada', 'usuarios', $id);
                        showMessage('success', "Senha resetada com sucesso! Nova senha: $nova_senha");
                    } catch (Exception $e) {
                        error_log("Erro ao resetar senha: " . $e->getMessage());
                        showMessage('danger', 'Erro ao resetar senha.');
                    }
                }
                break;
        }
    }
}

// Buscar dados para dropdowns
try {
    // Setores
    $stmt = $db->prepare("SELECT * FROM setores WHERE ativo = 1 ORDER BY nome");
    $stmt->execute();
    $setores = $stmt->fetchAll();
    
    // Funções (filtradas por setor se houver)
    $funcoes_where = '';
    $funcoes_params = [];
    if ($setor_filtro > 0) {
        $funcoes_where = 'WHERE f.setor_id = ?';
        $funcoes_params[] = $setor_filtro;
    }
    
    $stmt = $db->prepare("
        SELECT f.*, s.nome as setor_nome 
        FROM funcoes f 
        JOIN setores s ON f.setor_id = s.id 
        $funcoes_where AND f.ativo = 1 
        ORDER BY s.nome, f.nome
    ");
    $stmt->execute($funcoes_params);
    $funcoes = $stmt->fetchAll();
    
    // Perfis
    $stmt = $db->prepare("SELECT * FROM perfis ORDER BY nivel");
    $stmt->execute();
    $perfis = $stmt->fetchAll();
    
    // Supervisores potenciais (usuários com perfil de supervisor ou superior)
    $stmt = $db->prepare("
        SELECT u.id, u.nome, s.nome as setor_nome, f.nome as funcao_nome
        FROM usuarios u
        LEFT JOIN setores s ON u.setor_id = s.id
        LEFT JOIN funcoes f ON u.funcao_id = f.id
        WHERE u.ativo = 1 AND u.perfil_id <= 4
        ORDER BY u.nome
    ");
    $stmt->execute();
    $supervisores = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Erro ao buscar dados para dropdowns: " . $e->getMessage());
    $setores = $funcoes = $perfis = $supervisores = [];
}

// Buscar colaboradores
try {
    $where_conditions = ['u.perfil_id > 2']; // Excluir TI e RH dos resultados
    $params = [];
    
    if ($setor_filtro > 0) {
        $where_conditions[] = 'u.setor_id = ?';
        $params[] = $setor_filtro;
    }
    
    if ($funcao_filtro > 0) {
        $where_conditions[] = 'u.funcao_id = ?';
        $params[] = $funcao_filtro;
    }
    
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    
    $stmt = $db->prepare("
        SELECT u.*, 
               p.nome as perfil_nome,
               s.nome as setor_nome,
               f.nome as funcao_nome,
               f.nivel_hierarquico,
               supervisor.nome as supervisor_nome
        FROM usuarios u
        LEFT JOIN perfis p ON u.perfil_id = p.id
        LEFT JOIN setores s ON u.setor_id = s.id
        LEFT JOIN funcoes f ON u.funcao_id = f.id
        LEFT JOIN usuarios supervisor ON u.supervisor_id = supervisor.id
        $where_clause
        ORDER BY u.nome
    ");
    $stmt->execute($params);
    $colaboradores = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar colaboradores: " . $e->getMessage());
    $colaboradores = [];
    showMessage('danger', 'Erro ao carregar colaboradores.');
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-users"></i> Cadastro de Colaboradores
                </h2>
                <p class="text-muted mb-0">Gerencie os colaboradores e suas funções</p>
            </div>
            <div class="d-flex gap-2">
                <?php if ($setor_filtro > 0 || $funcao_filtro > 0): ?>
                    <a href="/avaliacao-scsaude/modules/cadastros/colaboradores.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times"></i> Limpar Filtros
                    </a>
                <?php endif; ?>
                
                <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#colaboradorModal" onclick="openColaboradorModal()">
                    <i class="fas fa-plus"></i> Novo Colaborador
                </button>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="card card-sc mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="setor" class="form-label-sc">Filtrar por Setor</label>
                        <select class="form-select form-control-sc" id="setor" name="setor" onchange="updateFuncoes()">
                            <option value="">Todos os setores</option>
                            <?php foreach ($setores as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" 
                                        <?php echo $setor_filtro == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-5">
                        <label for="funcao" class="form-label-sc">Filtrar por Função</label>
                        <select class="form-select form-control-sc" id="funcao" name="funcao">
                            <option value="">Todas as funções</option>
                            <?php foreach ($funcoes as $funcao): ?>
                                <option value="<?php echo $funcao['id']; ?>" 
                                        data-setor="<?php echo $funcao['setor_id']; ?>"
                                        <?php echo $funcao_filtro == $funcao['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($funcao['nome'] . ' - ' . $funcao['setor_nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sc-outline w-100">
                            <i class="fas fa-filter"></i> Filtrar
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Lista de Colaboradores -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($colaboradores)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum colaborador cadastrado</h5>
                        <p class="text-muted">Clique em "Novo Colaborador" para começar</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Setor/Função</th>
                                    <th>Supervisor</th>
                                    <th>Admissão</th>
                                    <th>Status</th>
                                    <th>Último Acesso</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($colaboradores as $colaborador): ?>
                                    <tr>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($colaborador['nome']); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($colaborador['perfil_nome']); ?></small>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="mailto:<?php echo htmlspecialchars($colaborador['email']); ?>" class="text-decoration-none">
                                                <?php echo htmlspecialchars($colaborador['email']); ?>
                                            </a>
                                        </td>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($colaborador['setor_nome'] ?? 'N/A'); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($colaborador['funcao_nome'] ?? 'N/A'); ?></small>
                                            </div>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($colaborador['supervisor_nome'] ?? 'Não definido'); ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($colaborador['data_admissao']); ?>
                                        </td>
                                        <td>
                                            <?php if ($colaborador['ativo']): ?>
                                                <span class="badge bg-success">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inativo</span>
                                            <?php endif; ?>
                                            
                                            <?php if ($colaborador['primeiro_acesso']): ?>
                                                <br><span class="badge bg-warning">Primeiro acesso</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateTimeBR($colaborador['ultimo_login']); ?>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editColaborador(<?php echo htmlspecialchars(json_encode($colaborador), ENT_QUOTES); ?>)"
                                                        data-bs-toggle="tooltip" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="id" value="<?php echo $colaborador['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-info btn-reset-password"
                                                            data-bs-toggle="tooltip" title="Resetar Senha">
                                                        <i class="fas fa-key"></i>
                                                    </button>
                                                </form>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="id" value="<?php echo $colaborador['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning"
                                                            data-bs-toggle="tooltip" title="<?php echo $colaborador['ativo'] ? 'Desativar' : 'Ativar'; ?>">
                                                        <i class="fas fa-<?php echo $colaborador['ativo'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal do Colaborador -->
<div class="modal fade" id="colaboradorModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" id="modalAction" value="create">
                <input type="hidden" name="id" id="modalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Colaborador</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nome" class="form-label-sc">
                                <i class="fas fa-user"></i> Nome Completo *
                            </label>
                            <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                                   placeholder="Nome completo do colaborador" required maxlength="100">
                            <div class="invalid-feedback">
                                Por favor, digite o nome completo.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label-sc">
                                <i class="fas fa-envelope"></i> Email *
                            </label>
                            <input type="email" class="form-control form-control-sc email-input" id="email" name="email" 
                                   placeholder="email@scsaude.com.br" required maxlength="100">
                            <div class="invalid-feedback">
                                Por favor, digite um email válido.
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="setor_id" class="form-label-sc">
                                <i class="fas fa-building"></i> Setor *
                            </label>
                            <select class="form-select form-control-sc" id="setor_id" name="setor_id" required onchange="updateModalFuncoes()">
                                <option value="">Selecione o setor</option>
                                <?php foreach ($setores as $setor): ?>
                                    <option value="<?php echo $setor['id']; ?>">
                                        <?php echo htmlspecialchars($setor['nome']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione o setor.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="funcao_id" class="form-label-sc">
                                <i class="fas fa-user-cog"></i> Função *
                            </label>
                            <select class="form-select form-control-sc" id="funcao_id" name="funcao_id" required>
                                <option value="">Selecione primeiro o setor</option>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione a função.
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="perfil_id" class="form-label-sc">
                                <i class="fas fa-shield-alt"></i> Perfil *
                            </label>
                            <select class="form-select form-control-sc" id="perfil_id" name="perfil_id" required>
                                <?php foreach ($perfis as $perfil): ?>
                                    <?php if ($perfil['nivel'] > 2): // Excluir TI e RH ?>
                                        <option value="<?php echo $perfil['id']; ?>" <?php echo $perfil['nivel'] == 5 ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($perfil['nome']); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione o perfil.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="data_admissao" class="form-label-sc">
                                <i class="fas fa-calendar"></i> Data de Admissão
                            </label>
                            <input type="text" class="form-control form-control-sc date-input date-mask" 
                                   id="data_admissao" name="data_admissao" placeholder="dd/mm/aaaa">
                            <div class="invalid-feedback">
                                Por favor, digite uma data válida.
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="supervisor_id" class="form-label-sc">
                            <i class="fas fa-user-tie"></i> Supervisor
                        </label>
                        <select class="form-select form-control-sc" id="supervisor_id" name="supervisor_id">
                            <option value="">Selecione o supervisor (opcional)</option>
                            <?php foreach ($supervisores as $supervisor): ?>
                                <option value="<?php echo $supervisor['id']; ?>">
                                    <?php echo htmlspecialchars($supervisor['nome'] . ' - ' . ($supervisor['setor_nome'] ?? 'N/A')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text text-muted">
                            Quem irá avaliar este colaborador
                        </small>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-sc-primary">
                        <i class="fas fa-save"></i> Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const funcoesData = <?php echo json_encode($funcoes); ?>;

function updateFuncoes() {
    const setorId = document.getElementById('setor').value;
    const funcaoSelect = document.getElementById('funcao');
    
    // Limpar opções
    funcaoSelect.innerHTML = '<option value="">Todas as funções</option>';
    
    // Adicionar funções do setor selecionado
    funcoesData.forEach(funcao => {
        if (!setorId || funcao.setor_id == setorId) {
            const option = document.createElement('option');
            option.value = funcao.id;
            option.textContent = funcao.nome + ' - ' + funcao.setor_nome;
            option.setAttribute('data-setor', funcao.setor_id);
            funcaoSelect.appendChild(option);
        }
    });
}

function updateModalFuncoes() {
    const setorId = document.getElementById('setor_id').value;
    const funcaoSelect = document.getElementById('funcao_id');
    
    // Limpar opções
    funcaoSelect.innerHTML = '<option value="">Selecione a função</option>';
    
    // Adicionar funções do setor selecionado
    funcoesData.forEach(funcao => {
        if (funcao.setor_id == setorId) {
            const option = document.createElement('option');
            option.value = funcao.id;
            option.textContent = funcao.nome;
            funcaoSelect.appendChild(option);
        }
    });
}

function openColaboradorModal() {
    $('#modalTitle').text('Novo Colaborador');
    $('#modalAction').val('create');
    $('#modalId').val('');
    $('#nome').val('');
    $('#email').val('');
    $('#setor_id').val('');
    $('#funcao_id').html('<option value="">Selecione primeiro o setor</option>');
    $('#perfil_id').val('5');
    $('#data_admissao').val('');
    $('#supervisor_id').val('');
    $('.modal-content form')[0].classList.remove('was-validated');
}

function editColaborador(colaborador) {
    $('#modalTitle').text('Editar Colaborador');
    $('#modalAction').val('update');
    $('#modalId').val(colaborador.id);
    $('#nome').val(colaborador.nome);
    $('#email').val(colaborador.email);
    $('#setor_id').val(colaborador.setor_id);
    $('#perfil_id').val(colaborador.perfil_id);
    $('#data_admissao').val(colaborador.data_admissao ? new Date(colaborador.data_admissao).toLocaleDateString('pt-BR') : '');
    $('#supervisor_id').val(colaborador.supervisor_id || '');
    
    // Atualizar funções e selecionar a atual
    updateModalFuncoes();
    setTimeout(() => {
        $('#funcao_id').val(colaborador.funcao_id);
    }, 100);
    
    $('.modal-content form')[0].classList.remove('was-validated');
    $('#colaboradorModal').modal('show');
}

$(document).ready(function() {
    // Limpar formulário ao fechar modal
    $('#colaboradorModal').on('hidden.bs.modal', function() {
        openColaboradorModal();
    });
    
    // Confirmação para reset de senha
    $('.btn-reset-password').on('click', function(e) {
        if (!confirm('Tem certeza que deseja resetar a senha deste colaborador? Ele precisará usar a senha padrão no próximo login.')) {
            e.preventDefault();
        }
    });
    
    // Atualizar funções no filtro inicial
    updateFuncoes();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
