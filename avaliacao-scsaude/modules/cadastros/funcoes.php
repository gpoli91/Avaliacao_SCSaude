<?php
$page_title = 'Cadastro de Funções';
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

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'create':
                $nome = cleanInput($_POST['nome'] ?? '');
                $setor_id = (int)($_POST['setor_id'] ?? 0);
                $nivel_hierarquico = (int)($_POST['nivel_hierarquico'] ?? 4);
                
                if (empty($nome) || $setor_id <= 0) {
                    showMessage('danger', 'Nome da função e setor são obrigatórios.');
                } else {
                    try {
                        $stmt = $db->prepare("INSERT INTO funcoes (nome, setor_id, nivel_hierarquico) VALUES (?, ?, ?)");
                        $stmt->execute([$nome, $setor_id, $nivel_hierarquico]);
                        
                        logAction('Função criada', 'funcoes', $db->lastInsertId(), null, compact('nome', 'setor_id', 'nivel_hierarquico'));
                        showMessage('success', 'Função cadastrada com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao criar função: " . $e->getMessage());
                        showMessage('danger', 'Erro ao cadastrar função.');
                    }
                }
                break;
                
            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $nome = cleanInput($_POST['nome'] ?? '');
                $setor_id = (int)($_POST['setor_id'] ?? 0);
                $nivel_hierarquico = (int)($_POST['nivel_hierarquico'] ?? 4);
                
                if ($id <= 0 || empty($nome) || $setor_id <= 0) {
                    showMessage('danger', 'Dados inválidos.');
                } else {
                    try {
                        // Buscar dados anteriores
                        $stmt = $db->prepare("SELECT * FROM funcoes WHERE id = ?");
                        $stmt->execute([$id]);
                        $dados_anteriores = $stmt->fetch();
                        
                        // Atualizar
                        $stmt = $db->prepare("UPDATE funcoes SET nome = ?, setor_id = ?, nivel_hierarquico = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$nome, $setor_id, $nivel_hierarquico, $id]);
                        
                        logAction('Função atualizada', 'funcoes', $id, $dados_anteriores, compact('nome', 'setor_id', 'nivel_hierarquico'));
                        showMessage('success', 'Função atualizada com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao atualizar função: " . $e->getMessage());
                        showMessage('danger', 'Erro ao atualizar função.');
                    }
                }
                break;
                
            case 'toggle_status':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        $stmt = $db->prepare("UPDATE funcoes SET ativo = NOT ativo WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction('Status da função alterado', 'funcoes', $id);
                        showMessage('success', 'Status da função alterado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao alterar status da função: " . $e->getMessage());
                        showMessage('danger', 'Erro ao alterar status da função.');
                    }
                }
                break;
        }
    }
}

// Buscar setores para o dropdown
try {
    $stmt = $db->prepare("SELECT * FROM setores WHERE ativo = 1 ORDER BY nome");
    $stmt->execute();
    $setores = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar setores: " . $e->getMessage());
    $setores = [];
}

// Buscar funções
try {
    $where_clause = '';
    $params = [];
    
    if ($setor_filtro > 0) {
        $where_clause = 'WHERE f.setor_id = ?';
        $params[] = $setor_filtro;
    }
    
    $stmt = $db->prepare("
        SELECT f.*, s.nome as setor_nome,
               COUNT(u.id) as total_colaboradores
        FROM funcoes f
        JOIN setores s ON f.setor_id = s.id
        LEFT JOIN usuarios u ON f.id = u.funcao_id AND u.ativo = 1
        $where_clause
        GROUP BY f.id
        ORDER BY s.nome, f.nivel_hierarquico, f.nome
    ");
    $stmt->execute($params);
    $funcoes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar funções: " . $e->getMessage());
    $funcoes = [];
    showMessage('danger', 'Erro ao carregar funções.');
}

// Níveis hierárquicos
$niveis_hierarquicos = [
    1 => 'Superintendente',
    2 => 'Gerente',
    3 => 'Supervisor',
    4 => 'Colaborador'
];
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-users-cog"></i> Cadastro de Funções
                </h2>
                <p class="text-muted mb-0">Gerencie as funções por setor</p>
            </div>
            <div class="d-flex gap-2">
                <?php if ($setor_filtro > 0): ?>
                    <a href="/avaliacao-scsaude/modules/cadastros/funcoes.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times"></i> Limpar Filtro
                    </a>
                <?php endif; ?>
                
                <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#funcaoModal" onclick="openFuncaoModal()">
                    <i class="fas fa-plus"></i> Nova Função
                </button>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="card card-sc mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label for="setor" class="form-label-sc">Filtrar por Setor</label>
                        <select class="form-select form-control-sc" id="setor" name="setor">
                            <option value="">Todos os setores</option>
                            <?php foreach ($setores as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" 
                                        <?php echo $setor_filtro == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-sc-outline w-100">
                            <i class="fas fa-filter"></i> Filtrar
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Lista de Funções -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($funcoes)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-users-cog fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhuma função cadastrada</h5>
                        <p class="text-muted">Clique em "Nova Função" para começar</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Função</th>
                                    <th>Setor</th>
                                    <th>Nível Hierárquico</th>
                                    <th>Colaboradores</th>
                                    <th>Status</th>
                                    <th>Criado em</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($funcoes as $funcao): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($funcao['nome']); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($funcao['setor_nome']); ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $funcao['nivel_hierarquico'] == 1 ? 'danger' : 
                                                    ($funcao['nivel_hierarquico'] == 2 ? 'warning' : 
                                                    ($funcao['nivel_hierarquico'] == 3 ? 'info' : 'secondary')); 
                                            ?>">
                                                <?php echo $niveis_hierarquicos[$funcao['nivel_hierarquico']]; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?php echo $funcao['total_colaboradores']; ?></span>
                                        </td>
                                        <td>
                                            <?php if ($funcao['ativo']): ?>
                                                <span class="badge bg-success">Ativa</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inativa</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($funcao['created_at']); ?>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editFuncao(<?php echo htmlspecialchars(json_encode($funcao), ENT_QUOTES); ?>)"
                                                        data-bs-toggle="tooltip" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="id" value="<?php echo $funcao['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning"
                                                            data-bs-toggle="tooltip" title="<?php echo $funcao['ativo'] ? 'Desativar' : 'Ativar'; ?>">
                                                        <i class="fas fa-<?php echo $funcao['ativo'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                    </button>
                                                </form>
                                                
                                                <a href="/avaliacao-scsaude/modules/cadastros/colaboradores.php?funcao=<?php echo $funcao['id']; ?>" 
                                                   class="btn btn-sm btn-outline-info"
                                                   data-bs-toggle="tooltip" title="Ver Colaboradores">
                                                    <i class="fas fa-users"></i>
                                                </a>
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

<!-- Modal da Função -->
<div class="modal fade" id="funcaoModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" id="modalAction" value="create">
                <input type="hidden" name="id" id="modalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Nova Função</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="nome" class="form-label-sc">
                            <i class="fas fa-user-cog"></i> Nome da Função *
                        </label>
                        <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                               placeholder="Ex: Analista de RH" required maxlength="100">
                        <div class="invalid-feedback">
                            Por favor, digite o nome da função.
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="setor_id" class="form-label-sc">
                            <i class="fas fa-building"></i> Setor *
                        </label>
                        <select class="form-select form-control-sc" id="setor_id" name="setor_id" required>
                            <option value="">Selecione o setor</option>
                            <?php foreach ($setores as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" 
                                        <?php echo $setor_filtro == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">
                            Por favor, selecione o setor.
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="nivel_hierarquico" class="form-label-sc">
                            <i class="fas fa-layer-group"></i> Nível Hierárquico *
                        </label>
                        <select class="form-select form-control-sc" id="nivel_hierarquico" name="nivel_hierarquico" required>
                            <?php foreach ($niveis_hierarquicos as $nivel => $nome): ?>
                                <option value="<?php echo $nivel; ?>" <?php echo $nivel == 4 ? 'selected' : ''; ?>>
                                    <?php echo $nome; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">
                            Por favor, selecione o nível hierárquico.
                        </div>
                        <small class="form-text text-muted">
                            Define quem pode avaliar esta função na hierarquia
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
function openFuncaoModal() {
    $('#modalTitle').text('Nova Função');
    $('#modalAction').val('create');
    $('#modalId').val('');
    $('#nome').val('');
    $('#setor_id').val('<?php echo $setor_filtro; ?>');
    $('#nivel_hierarquico').val('4');
    $('.modal-content form')[0].classList.remove('was-validated');
}

function editFuncao(funcao) {
    $('#modalTitle').text('Editar Função');
    $('#modalAction').val('update');
    $('#modalId').val(funcao.id);
    $('#nome').val(funcao.nome);
    $('#setor_id').val(funcao.setor_id);
    $('#nivel_hierarquico').val(funcao.nivel_hierarquico);
    $('.modal-content form')[0].classList.remove('was-validated');
    $('#funcaoModal').modal('show');
}

$(document).ready(function() {
    // Limpar formulário ao fechar modal
    $('#funcaoModal').on('hidden.bs.modal', function() {
        openFuncaoModal();
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
