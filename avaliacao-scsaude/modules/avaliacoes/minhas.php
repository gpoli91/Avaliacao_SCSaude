<?php
$page_title = 'Minhas Avaliações';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Filtros
$filtro_status = $_GET['status'] ?? '';
$filtro_periodo = (int)($_GET['periodo'] ?? 0);
$filtro_colaborador = $_GET['colaborador'] ?? '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'delete_draft':
                $avaliacao_id = (int)($_POST['avaliacao_id'] ?? 0);
                
                if ($avaliacao_id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        // Verificar se é rascunho e se o usuário pode deletar
                        $stmt = $db->prepare("
                            SELECT id, finalizada, avaliador_id 
                            FROM avaliacoes 
                            WHERE id = ? AND finalizada = 0
                        ");
                        $stmt->execute([$avaliacao_id]);
                        $avaliacao = $stmt->fetch();
                        
                        if (!$avaliacao) {
                            showMessage('danger', 'Avaliação não encontrada ou já finalizada.');
                        } elseif ($avaliacao['avaliador_id'] != $current_user['id'] && !hasPermission(2)) {
                            showMessage('danger', 'Você não tem permissão para deletar esta avaliação.');
                        } else {
                            $db->beginTransaction();
                            
                            // Deletar respostas
                            $stmt = $db->prepare("DELETE FROM avaliacoes_respostas WHERE avaliacao_id = ?");
                            $stmt->execute([$avaliacao_id]);
                            
                            // Deletar avaliação
                            $stmt = $db->prepare("DELETE FROM avaliacoes WHERE id = ?");
                            $stmt->execute([$avaliacao_id]);
                            
                            $db->commit();
                            
                            logAction('Rascunho de avaliação deletado', 'avaliacoes', $avaliacao_id);
                            showMessage('success', 'Rascunho deletado com sucesso!');
                        }
                    } catch (Exception $e) {
                        $db->rollBack();
                        error_log("Erro ao deletar rascunho: " . $e->getMessage());
                        showMessage('danger', 'Erro ao deletar rascunho.');
                    }
                }
                break;
        }
    }
}

// Buscar períodos para filtro
try {
    $stmt = $db->prepare("
        SELECT DISTINCT p.id, p.nome 
        FROM periodos_avaliacao p
        JOIN avaliacoes a ON p.id = a.periodo_id
        WHERE a.avaliador_id = ?
        ORDER BY p.data_inicio DESC
    ");
    $stmt->execute([$current_user['id']]);
    $periodos_filtro = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar períodos para filtro: " . $e->getMessage());
    $periodos_filtro = [];
}

// Construir query de avaliações
$where_conditions = ['a.avaliador_id = ?'];
$params = [$current_user['id']];

// Aplicar filtros
if ($filtro_status === 'finalizada') {
    $where_conditions[] = 'a.finalizada = 1';
} elseif ($filtro_status === 'rascunho') {
    $where_conditions[] = 'a.finalizada = 0';
}

if ($filtro_periodo > 0) {
    $where_conditions[] = 'a.periodo_id = ?';
    $params[] = $filtro_periodo;
}

if (!empty($filtro_colaborador)) {
    $where_conditions[] = 'u.nome LIKE ?';
    $params[] = '%' . $filtro_colaborador . '%';
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Buscar avaliações
try {
    $stmt = $db->prepare("
        SELECT a.*, 
               u.nome as avaliado_nome,
               s.nome as setor_nome, 
               f.nome as funcao_nome,
               p.nome as periodo_nome,
               p.data_inicio,
               p.data_fim,
               COUNT(ar.id) as total_criterios,
               COUNT(CASE WHEN ar.nota IS NOT NULL THEN 1 END) as criterios_com_nota,
               ROUND(AVG(ar.nota), 1) as media_notas
        FROM avaliacoes a
        JOIN usuarios u ON a.avaliado_id = u.id
        LEFT JOIN setores s ON u.setor_id = s.id
        LEFT JOIN funcoes f ON u.funcao_id = f.id
        LEFT JOIN periodos_avaliacao p ON a.periodo_id = p.id
        LEFT JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
        $where_clause
        GROUP BY a.id
        ORDER BY a.updated_at DESC
    ");
    $stmt->execute($params);
    $avaliacoes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar avaliações: " . $e->getMessage());
    $avaliacoes = [];
    showMessage('danger', 'Erro ao carregar avaliações.');
}

// Estatísticas
$total_avaliacoes = count($avaliacoes);
$avaliacoes_finalizadas = count(array_filter($avaliacoes, fn($a) => $a['finalizada']));
$rascunhos = $total_avaliacoes - $avaliacoes_finalizadas;
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-list"></i> Minhas Avaliações
                </h2>
                <p class="text-muted mb-0">Gerencie todas as suas avaliações realizadas</p>
            </div>
            <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php" class="btn btn-sc-primary">
                <i class="fas fa-plus"></i> Nova Avaliação
            </a>
        </div>
        
        <!-- Estatísticas Rápidas -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-sc-blue"><?php echo $total_avaliacoes; ?></h3>
                        <p class="mb-0">Total de Avaliações</p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-success"><?php echo $avaliacoes_finalizadas; ?></h3>
                        <p class="mb-0">Finalizadas</p>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-warning"><?php echo $rascunhos; ?></h3>
                        <p class="mb-0">Rascunhos</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-filter"></i> Filtros
                </h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="status" class="form-label-sc">Status</label>
                        <select class="form-select form-control-sc" id="status" name="status">
                            <option value="">Todos os status</option>
                            <option value="finalizada" <?php echo $filtro_status === 'finalizada' ? 'selected' : ''; ?>>
                                Finalizadas
                            </option>
                            <option value="rascunho" <?php echo $filtro_status === 'rascunho' ? 'selected' : ''; ?>>
                                Rascunhos
                            </option>
                        </select>
                    </div>
                    
                    <div class="col-md-3">
                        <label for="periodo" class="form-label-sc">Período</label>
                        <select class="form-select form-control-sc" id="periodo" name="periodo">
                            <option value="">Todos os períodos</option>
                            <?php foreach ($periodos_filtro as $periodo): ?>
                                <option value="<?php echo $periodo['id']; ?>" 
                                        <?php echo $filtro_periodo == $periodo['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($periodo['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label for="colaborador" class="form-label-sc">Colaborador</label>
                        <input type="text" class="form-control form-control-sc" id="colaborador" 
                               name="colaborador" placeholder="Nome do colaborador"
                               value="<?php echo htmlspecialchars($filtro_colaborador); ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sc-outline">
                                <i class="fas fa-search"></i> Filtrar
                            </button>
                            <?php if ($filtro_status || $filtro_periodo || $filtro_colaborador): ?>
                                <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="fas fa-times"></i> Limpar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Lista de Avaliações -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($avaliacoes)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhuma avaliação encontrada</h5>
                        <p class="text-muted">
                            <?php if ($filtro_status || $filtro_periodo || $filtro_colaborador): ?>
                                Tente ajustar os filtros ou 
                                <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php">remover filtros</a>
                            <?php else: ?>
                                <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php">Crie sua primeira avaliação</a>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Colaborador</th>
                                    <th>Período</th>
                                    <th>Status</th>
                                    <th>Progresso</th>
                                    <th>Média</th>
                                    <th>Última Atualização</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($avaliacoes as $avaliacao): ?>
                                    <tr>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo htmlspecialchars($avaliacao['funcao_nome'] ?? 'N/A'); ?> - 
                                                    <?php echo htmlspecialchars($avaliacao['setor_nome'] ?? 'N/A'); ?>
                                                </small>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <div>
                                                <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo formatDateBR($avaliacao['data_inicio']) . ' a ' . formatDateBR($avaliacao['data_fim']); ?>
                                                </small>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <?php if ($avaliacao['finalizada']): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check-circle"></i> Finalizada
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">
                                                    <i class="fas fa-edit"></i> Rascunho
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php
                                            $progresso_percent = $avaliacao['total_criterios'] > 0 ? 
                                                round(($avaliacao['criterios_com_nota'] / $avaliacao['total_criterios']) * 100) : 0;
                                            ?>
                                            <div class="d-flex align-items-center">
                                                <div class="progress flex-grow-1 me-2" style="height: 8px;">
                                                    <div class="progress-bar" style="width: <?php echo $progresso_percent; ?>%"></div>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo $avaliacao['criterios_com_nota']; ?>/<?php echo $avaliacao['total_criterios']; ?>
                                                </small>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <?php if ($avaliacao['media_notas']): ?>
                                                <span class="h6 <?php 
                                                    echo $avaliacao['media_notas'] >= 8 ? 'text-success' : 
                                                        ($avaliacao['media_notas'] >= 6 ? 'text-warning' : 'text-danger'); 
                                                ?>">
                                                    <?php echo $avaliacao['media_notas']; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php echo formatDateTimeBR($avaliacao['updated_at']); ?>
                                        </td>
                                        
                                        <td>
                                            <div class="btn-group" role="group">
                                                <?php if ($avaliacao['finalizada']): ?>
                                                    <a href="/avaliacao-scsaude/modules/avaliacoes/visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Visualizar">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <a href="/avaliacao-scsaude/modules/avaliacoes/editar.php?id=<?php echo $avaliacao['id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Continuar Edição">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <a href="/avaliacao-scsaude/modules/avaliacoes/imprimir.php?id=<?php echo $avaliacao['id']; ?>" 
                                                   class="btn btn-sm btn-outline-secondary" target="_blank" 
                                                   data-bs-toggle="tooltip" title="Imprimir">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                                
                                                <?php if (!$avaliacao['finalizada']): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                        <input type="hidden" name="action" value="delete_draft">
                                                        <input type="hidden" name="avaliacao_id" value="<?php echo $avaliacao['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-delete"
                                                                data-bs-toggle="tooltip" title="Deletar Rascunho">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Paginação seria implementada aqui se necessário -->
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <small class="text-muted">
                            Mostrando <?php echo count($avaliacoes); ?> avaliação(ões)
                        </small>
                        
                        <div class="d-flex gap-2">
                            <a href="/avaliacao-scsaude/modules/relatorios/individual.php" class="btn btn-sm btn-outline-info">
                                <i class="fas fa-chart-bar"></i> Relatórios
                            </a>
                            
                            <a href="/avaliacao-scsaude/modules/avaliacoes/exportar.php?<?php echo http_build_query($_GET); ?>" 
                               class="btn btn-sm btn-outline-success">
                                <i class="fas fa-download"></i> Exportar
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Confirmação para deletar rascunho
    $('.btn-delete').on('click', function(e) {
        if (!confirm('Tem certeza que deseja deletar este rascunho? Esta ação não pode ser desfeita.')) {
            e.preventDefault();
        }
    });
    
    // Auto-submit do formulário de filtros quando selecionar período
    $('#periodo').on('change', function() {
        if ($(this).val()) {
            $(this).closest('form').submit();
        }
    });
    
    // Busca em tempo real por colaborador
    let searchTimeout;
    $('#colaborador').on('input', function() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            if ($(this).val().length >= 3 || $(this).val().length === 0) {
                $(this).closest('form').submit();
            }
        }, 500);
    });
    
    // Destacar linha da avaliação em andamento
    $('tr').each(function() {
        const $statusBadge = $(this).find('.badge');
        if ($statusBadge.hasClass('bg-warning')) {
            $(this).addClass('table-warning');
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
