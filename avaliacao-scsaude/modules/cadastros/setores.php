<?php
$page_title = 'Cadastro de Setores';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

// Verificar permissão (RH ou superior)
if (!hasPermission(2)) {
    showMessage('danger', 'Você não tem permissão para acessar esta página.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$db = getDB();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'create':
                $nome = cleanInput($_POST['nome'] ?? '');
                $responsavel = cleanInput($_POST['responsavel'] ?? '');
                
                if (empty($nome)) {
                    showMessage('danger', 'Nome do setor é obrigatório.');
                } else {
                    try {
                        $stmt = $db->prepare("INSERT INTO setores (nome, responsavel) VALUES (?, ?)");
                        $stmt->execute([$nome, $responsavel]);
                        
                        logAction('Setor criado', 'setores', $db->lastInsertId(), null, compact('nome', 'responsavel'));
                        showMessage('success', 'Setor cadastrado com sucesso!');
                    } catch (Exception $e) {
                        if (strpos($e->getMessage(), 'Duplicate') !== false) {
                            showMessage('danger', 'Já existe um setor com este nome.');
                        } else {
                            error_log("Erro ao criar setor: " . $e->getMessage());
                            showMessage('danger', 'Erro ao cadastrar setor.');
                        }
                    }
                }
                break;
                
            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $nome = cleanInput($_POST['nome'] ?? '');
                $responsavel = cleanInput($_POST['responsavel'] ?? '');
                
                if ($id <= 0 || empty($nome)) {
                    showMessage('danger', 'Dados inválidos.');
                } else {
                    try {
                        // Buscar dados anteriores
                        $stmt = $db->prepare("SELECT * FROM setores WHERE id = ?");
                        $stmt->execute([$id]);
                        $dados_anteriores = $stmt->fetch();
                        
                        // Atualizar
                        $stmt = $db->prepare("UPDATE setores SET nome = ?, responsavel = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$nome, $responsavel, $id]);
                        
                        logAction('Setor atualizado', 'setores', $id, $dados_anteriores, compact('nome', 'responsavel'));
                        showMessage('success', 'Setor atualizado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao atualizar setor: " . $e->getMessage());
                        showMessage('danger', 'Erro ao atualizar setor.');
                    }
                }
                break;
                
            case 'toggle_status':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        $stmt = $db->prepare("UPDATE setores SET ativo = NOT ativo WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction('Status do setor alterado', 'setores', $id);
                        showMessage('success', 'Status do setor alterado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao alterar status do setor: " . $e->getMessage());
                        showMessage('danger', 'Erro ao alterar status do setor.');
                    }
                }
                break;
        }
    }
}

// Buscar setores
try {
    $stmt = $db->prepare("
        SELECT s.*, 
               COUNT(f.id) as total_funcoes,
               COUNT(u.id) as total_colaboradores
        FROM setores s
        LEFT JOIN funcoes f ON s.id = f.setor_id AND f.ativo = 1
        LEFT JOIN usuarios u ON s.id = u.setor_id AND u.ativo = 1
        GROUP BY s.id
        ORDER BY s.nome
    ");
    $stmt->execute();
    $setores = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar setores: " . $e->getMessage());
    $setores = [];
    showMessage('danger', 'Erro ao carregar setores.');
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-building"></i> Cadastro de Setores
                </h2>
                <p class="text-muted mb-0">Gerencie os setores da empresa</p>
            </div>
            <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#setorModal" onclick="openSetorModal()">
                <i class="fas fa-plus"></i> Novo Setor
            </button>
        </div>
        
        <!-- Lista de Setores -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($setores)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-building fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum setor cadastrado</h5>
                        <p class="text-muted">Clique em "Novo Setor" para começar</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Responsável</th>
                                    <th>Funções</th>
                                    <th>Colaboradores</th>
                                    <th>Status</th>
                                    <th>Criado em</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($setores as $setor): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($setor['nome']); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo htmlspecialchars($setor['responsavel'] ?: 'Não informado'); ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?php echo $setor['total_funcoes']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $setor['total_colaboradores']; ?></span>
                                        </td>
                                        <td>
                                            <?php if ($setor['ativo']): ?>
                                                <span class="badge bg-success">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($setor['created_at']); ?>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editSetor(<?php echo htmlspecialchars(json_encode($setor), ENT_QUOTES); ?>)"
                                                        data-bs-toggle="tooltip" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="id" value="<?php echo $setor['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning"
                                                            data-bs-toggle="tooltip" title="<?php echo $setor['ativo'] ? 'Desativar' : 'Ativar'; ?>">
                                                        <i class="fas fa-<?php echo $setor['ativo'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                    </button>
                                                </form>
                                                
                                                <a href="/avaliacao-scsaude/modules/cadastros/funcoes.php?setor=<?php echo $setor['id']; ?>" 
                                                   class="btn btn-sm btn-outline-info"
                                                   data-bs-toggle="tooltip" title="Ver Funções">
                                                    <i class="fas fa-users-cog"></i>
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

<!-- Modal do Setor -->
<div class="modal fade" id="setorModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" id="modalAction" value="create">
                <input type="hidden" name="id" id="modalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Setor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="nome" class="form-label-sc">
                            <i class="fas fa-building"></i> Nome do Setor *
                        </label>
                        <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                               placeholder="Ex: Recursos Humanos" required maxlength="100">
                        <div class="invalid-feedback">
                            Por favor, digite o nome do setor.
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="responsavel" class="form-label-sc">
                            <i class="fas fa-user-tie"></i> Responsável
                        </label>
                        <input type="text" class="form-control form-control-sc" id="responsavel" name="responsavel" 
                               placeholder="Nome do responsável pelo setor" maxlength="100">
                        <small class="form-text text-muted">Campo opcional</small>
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
function openSetorModal() {
    $('#modalTitle').text('Novo Setor');
    $('#modalAction').val('create');
    $('#modalId').val('');
    $('#nome').val('');
    $('#responsavel').val('');
    $('.modal-content form')[0].classList.remove('was-validated');
}

function editSetor(setor) {
    $('#modalTitle').text('Editar Setor');
    $('#modalAction').val('update');
    $('#modalId').val(setor.id);
    $('#nome').val(setor.nome);
    $('#responsavel').val(setor.responsavel || '');
    $('.modal-content form')[0].classList.remove('was-validated');
    $('#setorModal').modal('show');
}

$(document).ready(function() {
    // Limpar formulário ao fechar modal
    $('#setorModal').on('hidden.bs.modal', function() {
        openSetorModal();
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
