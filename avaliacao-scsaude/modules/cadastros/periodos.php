<?php
$page_title = 'Períodos de Avaliação';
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
                $data_inicio = convertDateToDB($_POST['data_inicio'] ?? '');
                $data_fim = convertDateToDB($_POST['data_fim'] ?? '');
                $data_limite_avaliacao = convertDateToDB($_POST['data_limite_avaliacao'] ?? '');
                
                if (empty($nome) || empty($data_inicio) || empty($data_fim) || empty($data_limite_avaliacao)) {
                    showMessage('danger', 'Todos os campos são obrigatórios.');
                } elseif ($data_inicio >= $data_fim) {
                    showMessage('danger', 'A data de início deve ser anterior à data de fim.');
                } elseif ($data_limite_avaliacao <= $data_fim) {
                    showMessage('danger', 'A data limite de avaliação deve ser posterior ao período.');
                } else {
                    try {
                        $stmt = $db->prepare("
                            INSERT INTO periodos_avaliacao (nome, data_inicio, data_fim, data_limite_avaliacao) 
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->execute([$nome, $data_inicio, $data_fim, $data_limite_avaliacao]);
                        
                        logAction('Período de avaliação criado', 'periodos_avaliacao', $db->lastInsertId(), null, 
                            compact('nome', 'data_inicio', 'data_fim', 'data_limite_avaliacao'));
                        showMessage('success', 'Período de avaliação cadastrado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao criar período: " . $e->getMessage());
                        showMessage('danger', 'Erro ao cadastrar período de avaliação.');
                    }
                }
                break;
                
            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $nome = cleanInput($_POST['nome'] ?? '');
                $data_inicio = convertDateToDB($_POST['data_inicio'] ?? '');
                $data_fim = convertDateToDB($_POST['data_fim'] ?? '');
                $data_limite_avaliacao = convertDateToDB($_POST['data_limite_avaliacao'] ?? '');
                
                if ($id <= 0 || empty($nome) || empty($data_inicio) || empty($data_fim) || empty($data_limite_avaliacao)) {
                    showMessage('danger', 'Dados inválidos.');
                } elseif ($data_inicio >= $data_fim) {
                    showMessage('danger', 'A data de início deve ser anterior à data de fim.');
                } elseif ($data_limite_avaliacao <= $data_fim) {
                    showMessage('danger', 'A data limite de avaliação deve ser posterior ao período.');
                } else {
                    try {
                        // Verificar se há avaliações vinculadas
                        $stmt = $db->prepare("SELECT COUNT(*) FROM avaliacoes WHERE periodo_id = ?");
                        $stmt->execute([$id]);
                        $avaliacoes_vinculadas = $stmt->fetchColumn();
                        
                        if ($avaliacoes_vinculadas > 0) {
                            showMessage('warning', 'Este período possui avaliações vinculadas. Alterações podem afetar relatórios existentes.');
                        }
                        
                        // Buscar dados anteriores
                        $stmt = $db->prepare("SELECT * FROM periodos_avaliacao WHERE id = ?");
                        $stmt->execute([$id]);
                        $dados_anteriores = $stmt->fetch();
                        
                        // Atualizar
                        $stmt = $db->prepare("
                            UPDATE periodos_avaliacao 
                            SET nome = ?, data_inicio = ?, data_fim = ?, data_limite_avaliacao = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([$nome, $data_inicio, $data_fim, $data_limite_avaliacao, $id]);
                        
                        logAction('Período de avaliação atualizado', 'periodos_avaliacao', $id, $dados_anteriores, 
                            compact('nome', 'data_inicio', 'data_fim', 'data_limite_avaliacao'));
                        showMessage('success', 'Período de avaliação atualizado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao atualizar período: " . $e->getMessage());
                        showMessage('danger', 'Erro ao atualizar período de avaliação.');
                    }
                }
                break;
                
            case 'toggle_status':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        // Verificar se há avaliações vinculadas antes de desativar
                        $stmt = $db->prepare("SELECT COUNT(*) FROM avaliacoes WHERE periodo_id = ?");
                        $stmt->execute([$id]);
                        $avaliacoes_vinculadas = $stmt->fetchColumn();
                        
                        $stmt = $db->prepare("SELECT ativo FROM periodos_avaliacao WHERE id = ?");
                        $stmt->execute([$id]);
                        $periodo_ativo = $stmt->fetchColumn();
                        
                        if ($periodo_ativo && $avaliacoes_vinculadas > 0) {
                            showMessage('warning', 'Este período possui avaliações vinculadas. Desativá-lo pode afetar relatórios.');
                        }
                        
                        $stmt = $db->prepare("UPDATE periodos_avaliacao SET ativo = NOT ativo WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction('Status do período de avaliação alterado', 'periodos_avaliacao', $id);
                        showMessage('success', 'Status do período alterado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao alterar status do período: " . $e->getMessage());
                        showMessage('danger', 'Erro ao alterar status do período.');
                    }
                }
                break;
                
            case 'generate_quarters':
                $ano = (int)($_POST['ano'] ?? date('Y'));
                
                if ($ano < 2020 || $ano > 2030) {
                    showMessage('danger', 'Ano inválido.');
                } else {
                    try {
                        $db->beginTransaction();
                        
                        $trimestres = [
                            ['nome' => "1º Trimestre $ano", 'inicio' => "$ano-01-01", 'fim' => "$ano-03-31", 'limite' => "$ano-04-15"],
                            ['nome' => "2º Trimestre $ano", 'inicio' => "$ano-04-01", 'fim' => "$ano-06-30", 'limite' => "$ano-07-15"],
                            ['nome' => "3º Trimestre $ano", 'inicio' => "$ano-07-01", 'fim' => "$ano-09-30", 'limite' => "$ano-10-15"],
                            ['nome' => "4º Trimestre $ano", 'inicio' => "$ano-10-01", 'fim' => "$ano-12-31", 'limite' => "$ano+1-01-15"]
                        ];
                        
                        $criados = 0;
                        foreach ($trimestres as $trimestre) {
                            // Verificar se já existe
                            $stmt = $db->prepare("SELECT id FROM periodos_avaliacao WHERE nome = ?");
                            $stmt->execute([$trimestre['nome']]);
                            
                            if (!$stmt->fetch()) {
                                $limite = $trimestre['limite'];
                                if (strpos($limite, "$ano+1") !== false) {
                                    $limite = str_replace("$ano+1", ($ano + 1), $limite);
                                }
                                
                                $stmt = $db->prepare("
                                    INSERT INTO periodos_avaliacao (nome, data_inicio, data_fim, data_limite_avaliacao) 
                                    VALUES (?, ?, ?, ?)
                                ");
                                $stmt->execute([$trimestre['nome'], $trimestre['inicio'], $trimestre['fim'], $limite]);
                                $criados++;
                            }
                        }
                        
                        $db->commit();
                        
                        if ($criados > 0) {
                            logAction("Trimestres gerados para $ano", 'periodos_avaliacao', null, null, ['ano' => $ano, 'criados' => $criados]);
                            showMessage('success', "$criados trimestre(s) criado(s) para o ano $ano!");
                        } else {
                            showMessage('info', "Todos os trimestres do ano $ano já estão cadastrados.");
                        }
                    } catch (Exception $e) {
                        $db->rollBack();
                        error_log("Erro ao gerar trimestres: " . $e->getMessage());
                        showMessage('danger', 'Erro ao gerar trimestres.');
                    }
                }
                break;
        }
    }
}

// Buscar períodos
try {
    $stmt = $db->prepare("
        SELECT p.*, 
               COUNT(a.id) as total_avaliacoes,
               COUNT(CASE WHEN a.finalizada = 1 THEN 1 END) as avaliacoes_finalizadas
        FROM periodos_avaliacao p
        LEFT JOIN avaliacoes a ON p.id = a.periodo_id
        GROUP BY p.id
        ORDER BY p.data_inicio DESC
    ");
    $stmt->execute();
    $periodos = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar períodos: " . $e->getMessage());
    $periodos = [];
    showMessage('danger', 'Erro ao carregar períodos.');
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-calendar-alt"></i> Períodos de Avaliação
                </h2>
                <p class="text-muted mb-0">Gerencie os períodos trimestrais de avaliação</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sc-outline" data-bs-toggle="modal" data-bs-target="#generateModal">
                    <i class="fas fa-magic"></i> Gerar Trimestres
                </button>
                
                <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#periodoModal" onclick="openPeriodoModal()">
                    <i class="fas fa-plus"></i> Novo Período
                </button>
            </div>
        </div>
        
        <!-- Estatísticas Rápidas -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h4 class="text-sc-blue"><?php echo count(array_filter($periodos, fn($p) => $p['ativo'])); ?></h4>
                        <p class="mb-0">Períodos Ativos</p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h4 class="text-success"><?php echo array_sum(array_column($periodos, 'total_avaliacoes')); ?></h4>
                        <p class="mb-0">Total de Avaliações</p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h4 class="text-warning"><?php echo array_sum(array_column($periodos, 'avaliacoes_finalizadas')); ?></h4>
                        <p class="mb-0">Avaliações Finalizadas</p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <?php 
                        $total_avaliacoes = array_sum(array_column($periodos, 'total_avaliacoes'));
                        $finalizadas = array_sum(array_column($periodos, 'avaliacoes_finalizadas'));
                        $percentual = $total_avaliacoes > 0 ? round(($finalizadas / $total_avaliacoes) * 100) : 0;
                        ?>
                        <h4 class="text-info"><?php echo $percentual; ?>%</h4>
                        <p class="mb-0">Taxa de Conclusão</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Lista de Períodos -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($periodos)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-calendar-alt fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum período cadastrado</h5>
                        <p class="text-muted">Clique em "Novo Período" ou "Gerar Trimestres" para começar</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Período</th>
                                    <th>Data Início</th>
                                    <th>Data Fim</th>
                                    <th>Limite para Avaliação</th>
                                    <th>Avaliações</th>
                                    <th>Status</th>
                                    <th>Situação</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($periodos as $periodo): ?>
                                    <?php
                                    $hoje = date('Y-m-d');
                                    $situacao = '';
                                    $situacao_class = '';
                                    
                                    if ($hoje < $periodo['data_inicio']) {
                                        $situacao = 'Futuro';
                                        $situacao_class = 'bg-secondary';
                                    } elseif ($hoje >= $periodo['data_inicio'] && $hoje <= $periodo['data_fim']) {
                                        $situacao = 'Em andamento';
                                        $situacao_class = 'bg-success';
                                    } elseif ($hoje > $periodo['data_fim'] && $hoje <= $periodo['data_limite_avaliacao']) {
                                        $situacao = 'Período de avaliação';
                                        $situacao_class = 'bg-warning';
                                    } else {
                                        $situacao = 'Encerrado';
                                        $situacao_class = 'bg-danger';
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($periodo['nome']); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($periodo['data_inicio']); ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($periodo['data_fim']); ?>
                                        </td>
                                        <td>
                                            <?php echo formatDateBR($periodo['data_limite_avaliacao']); ?>
                                        </td>
                                        <td>
                                            <div>
                                                <span class="badge bg-primary"><?php echo $periodo['total_avaliacoes']; ?></span> Total
                                                <br>
                                                <span class="badge bg-success"><?php echo $periodo['avaliacoes_finalizadas']; ?></span> Finalizadas
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($periodo['ativo']): ?>
                                                <span class="badge bg-success">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $situacao_class; ?>"><?php echo $situacao; ?></span>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editPeriodo(<?php echo htmlspecialchars(json_encode($periodo), ENT_QUOTES); ?>)"
                                                        data-bs-toggle="tooltip" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="id" value="<?php echo $periodo['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning"
                                                            data-bs-toggle="tooltip" title="<?php echo $periodo['ativo'] ? 'Desativar' : 'Ativar'; ?>">
                                                        <i class="fas fa-<?php echo $periodo['ativo'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                    </button>
                                                </form>
                                                
                                                <a href="/avaliacao-scsaude/modules/relatorios/periodo.php?id=<?php echo $periodo['id']; ?>" 
                                                   class="btn btn-sm btn-outline-info"
                                                   data-bs-toggle="tooltip" title="Relatório do Período">
                                                    <i class="fas fa-chart-bar"></i>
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

<!-- Modal do Período -->
<div class="modal fade" id="periodoModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" id="modalAction" value="create">
                <input type="hidden" name="id" id="modalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Período</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="nome" class="form-label-sc">
                            <i class="fas fa-tag"></i> Nome do Período *
                        </label>
                        <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                               placeholder="Ex: 1º Trimestre 2025" required maxlength="50">
                        <div class="invalid-feedback">
                            Por favor, digite o nome do período.
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="data_inicio" class="form-label-sc">
                                <i class="fas fa-calendar-plus"></i> Data de Início *
                            </label>
                            <input type="text" class="form-control form-control-sc date-input date-mask" 
                                   id="data_inicio" name="data_inicio" placeholder="dd/mm/aaaa" required>
                            <div class="invalid-feedback">
                                Por favor, digite a data de início.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="data_fim" class="form-label-sc">
                                <i class="fas fa-calendar-minus"></i> Data de Fim *
                            </label>
                            <input type="text" class="form-control form-control-sc date-input date-mask" 
                                   id="data_fim" name="data_fim" placeholder="dd/mm/aaaa" required>
                            <div class="invalid-feedback">
                                Por favor, digite a data de fim.
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="data_limite_avaliacao" class="form-label-sc">
                            <i class="fas fa-calendar-check"></i> Data Limite para Avaliação *
                        </label>
                        <input type="text" class="form-control form-control-sc date-input date-mask" 
                               id="data_limite_avaliacao" name="data_limite_avaliacao" placeholder="dd/mm/aaaa" required>
                        <div class="invalid-feedback">
                            Por favor, digite a data limite para avaliação.
                        </div>
                        <small class="form-text text-muted">
                            Data final para que os avaliadores completem as avaliações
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

<!-- Modal Gerar Trimestres -->
<div class="modal fade" id="generateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="generate_quarters">
                
                <div class="modal-header">
                    <h5 class="modal-title">Gerar Trimestres Automaticamente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="alert alert-sc-info">
                        <i class="fas fa-info-circle"></i>
                        Esta função criará automaticamente os 4 trimestres do ano selecionado com as datas padrão.
                    </div>
                    
                    <div class="mb-3">
                        <label for="ano" class="form-label-sc">
                            <i class="fas fa-calendar"></i> Ano *
                        </label>
                        <select class="form-select form-control-sc" id="ano" name="ano" required>
                            <?php for ($i = date('Y'); $i <= date('Y') + 2; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo $i == date('Y') ? 'selected' : ''; ?>>
                                    <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <div class="invalid-feedback">
                            Por favor, selecione o ano.
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Trimestre</th>
                                    <th>Período</th>
                                    <th>Limite Avaliação</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>1º Trimestre</td>
                                    <td>01/01 a 31/03</td>
                                    <td>15/04</td>
                                </tr>
                                <tr>
                                    <td>2º Trimestre</td>
                                    <td>01/04 a 30/06</td>
                                    <td>15/07</td>
                                </tr>
                                <tr>
                                    <td>3º Trimestre</td>
                                    <td>01/07 a 30/09</td>
                                    <td>15/10</td>
                                </tr>
                                <tr>
                                    <td>4º Trimestre</td>
                                    <td>01/10 a 31/12</td>
                                    <td>15/01 (ano seguinte)</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-sc-primary">
                        <i class="fas fa-magic"></i> Gerar Trimestres
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openPeriodoModal() {
    $('#modalTitle').text('Novo Período');
    $('#modalAction').val('create');
    $('#modalId').val('');
    $('#nome').val('');
    $('#data_inicio').val('');
    $('#data_fim').val('');
    $('#data_limite_avaliacao').val('');
    $('.modal-content form')[0].classList.remove('was-validated');
}

function editPeriodo(periodo) {
    $('#modalTitle').text('Editar Período');
    $('#modalAction').val('update');
    $('#modalId').val(periodo.id);
    $('#nome').val(periodo.nome);
    $('#data_inicio').val(new Date(periodo.data_inicio).toLocaleDateString('pt-BR'));
    $('#data_fim').val(new Date(periodo.data_fim).toLocaleDateString('pt-BR'));
    $('#data_limite_avaliacao').val(new Date(periodo.data_limite_avaliacao).toLocaleDateString('pt-BR'));
    $('.modal-content form')[0].classList.remove('was-validated');
    $('#periodoModal').modal('show');
}

$(document).ready(function() {
    // Limpar formulário ao fechar modal
    $('#periodoModal').on('hidden.bs.modal', function() {
        openPeriodoModal();
    });
    
    // Validação de datas
    $('#data_inicio, #data_fim, #data_limite_avaliacao').on('blur', function() {
        validateDates();
    });
    
    function validateDates() {
        const dataInicio = $('#data_inicio').val();
        const dataFim = $('#data_fim').val();
        const dataLimite = $('#data_limite_avaliacao').val();
        
        if (dataInicio && dataFim && dataLimite) {
            const inicio = new Date(dataInicio.split('/').reverse().join('-'));
            const fim = new Date(dataFim.split('/').reverse().join('-'));
            const limite = new Date(dataLimite.split('/').reverse().join('-'));
            
            if (inicio >= fim) {
                $('#data_fim').addClass('is-invalid');
                $('#data_fim').siblings('.invalid-feedback').text('Data de fim deve ser posterior à data de início');
            } else {
                $('#data_fim').removeClass('is-invalid');
            }
            
            if (limite <= fim) {
                $('#data_limite_avaliacao').addClass('is-invalid');
                $('#data_limite_avaliacao').siblings('.invalid-feedback').text('Data limite deve ser posterior ao fim do período');
            } else {
                $('#data_limite_avaliacao').removeClass('is-invalid');
            }
        }
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
