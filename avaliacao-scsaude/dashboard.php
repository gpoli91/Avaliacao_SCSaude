<?php
$page_title = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
requireLogin();

$current_user = getCurrentUser();
$db = getDB();

// Estatísticas do usuário
$stats = [];

try {
    // Colaboradores que o usuário pode avaliar
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM usuarios 
        WHERE supervisor_id = ? AND ativo = 1
    ");
    $stmt->execute([$current_user['id']]);
    $stats['colaboradores_para_avaliar'] = $stmt->fetchColumn();
    
    // Avaliações pendentes do período atual
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM usuarios u 
        LEFT JOIN avaliacoes a ON u.id = a.avaliado_id 
        WHERE u.supervisor_id = ? AND u.ativo = 1 
        AND (a.id IS NULL OR a.finalizada = 0)
    ");
    $stmt->execute([$current_user['id']]);
    $stats['avaliacoes_pendentes'] = $stmt->fetchColumn();
    
    // Avaliações finalizadas este trimestre
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM avaliacoes a
        JOIN usuarios u ON a.avaliado_id = u.id
        WHERE a.avaliador_id = ? AND a.finalizada = 1
        AND a.data_avaliacao >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
    ");
    $stmt->execute([$current_user['id']]);
    $stats['avaliacoes_finalizadas'] = $stmt->fetchColumn();
    
    // Últimas avaliações realizadas
    $stmt = $db->prepare("
        SELECT a.*, u.nome as avaliado_nome, p.nome as periodo_nome
        FROM avaliacoes a
        JOIN usuarios u ON a.avaliado_id = u.id
        LEFT JOIN periodos_avaliacao p ON a.periodo_id = p.id
        WHERE a.avaliador_id = ?
        ORDER BY a.data_avaliacao DESC
        LIMIT 5
    ");
    $stmt->execute([$current_user['id']]);
    $ultimas_avaliacoes = $stmt->fetchAll();
    
    // Colaboradores para avaliar
    $colaboradores_avaliar = getCollaboratorsToEvaluate($current_user['id']);
    
    // Períodos ativos
    $periodos_ativos = getActivePeriods();
    
} catch (Exception $e) {
    error_log("Erro no dashboard: " . $e->getMessage());
    showMessage('danger', 'Erro ao carregar dados do dashboard.');
}

// Estatísticas gerais para RH e TI
$stats_gerais = [];
if (hasPermission(2)) {
    try {
        // Total de colaboradores ativos
        $stmt = $db->prepare("SELECT COUNT(*) FROM usuarios WHERE ativo = 1 AND perfil_id > 2");
        $stmt->execute();
        $stats_gerais['total_colaboradores'] = $stmt->fetchColumn();
        
        // Total de avaliações este trimestre
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM avaliacoes 
            WHERE data_avaliacao >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
        ");
        $stmt->execute();
        $stats_gerais['avaliacoes_trimestre'] = $stmt->fetchColumn();
        
        // Avaliações pendentes no sistema
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM usuarios u
            LEFT JOIN avaliacoes a ON u.id = a.avaliado_id
            WHERE u.ativo = 1 AND u.perfil_id > 2
            AND (a.id IS NULL OR a.finalizada = 0)
        ");
        $stmt->execute();
        $stats_gerais['pendentes_sistema'] = $stmt->fetchColumn();
        
    } catch (Exception $e) {
        error_log("Erro nas estatísticas gerais: " . $e->getMessage());
    }
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho do Dashboard -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="h3 text-sc-blue mb-2">
                            Bem-vindo, <?php echo htmlspecialchars($current_user['nome']); ?>! 👋
                        </h1>
                        <p class="text-muted mb-0">
                            <i class="fas fa-user-tag"></i> <?php echo htmlspecialchars($current_user['perfil_nome']); ?>
                            <?php if ($current_user['setor_nome']): ?>
                                • <i class="fas fa-building"></i> <?php echo htmlspecialchars($current_user['setor_nome']); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="text-end">
                        <small class="text-muted">
                            <i class="fas fa-calendar"></i> <?php echo formatDateBR(date('Y-m-d')); ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Cards de Estatísticas -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <div class="display-4 text-sc-blue mb-2">
                            <i class="fas fa-users"></i>
                        </div>
                        <h5 class="card-title">Colaboradores</h5>
                        <h3 class="text-sc-blue"><?php echo $stats['colaboradores_para_avaliar']; ?></h3>
                        <p class="card-text text-muted mb-0">Para avaliar</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <div class="display-4 text-warning mb-2">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h5 class="card-title">Pendentes</h5>
                        <h3 class="text-warning"><?php echo $stats['avaliacoes_pendentes']; ?></h3>
                        <p class="card-text text-muted mb-0">Avaliações</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <div class="display-4 text-success mb-2">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <h5 class="card-title">Finalizadas</h5>
                        <h3 class="text-success"><?php echo $stats['avaliacoes_finalizadas']; ?></h3>
                        <p class="card-text text-muted mb-0">Este trimestre</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <div class="display-4 text-sc-red mb-2">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h5 class="card-title">Progresso</h5>
                        <h3 class="text-sc-red">
                            <?php 
                            $total = $stats['colaboradores_para_avaliar'];
                            $finalizadas = $stats['avaliacoes_finalizadas'];
                            $progresso = $total > 0 ? round(($finalizadas / $total) * 100) : 0;
                            echo $progresso; 
                            ?>%
                        </h3>
                        <p class="card-text text-muted mb-0">Completude</p>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if (hasPermission(2) && !empty($stats_gerais)): ?>
        <!-- Estatísticas Gerais (RH/TI) -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-chart-bar"></i> Estatísticas Gerais do Sistema
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-4">
                                <h4 class="text-sc-blue"><?php echo $stats_gerais['total_colaboradores']; ?></h4>
                                <p class="mb-0">Colaboradores Ativos</p>
                            </div>
                            <div class="col-md-4">
                                <h4 class="text-success"><?php echo $stats_gerais['avaliacoes_trimestre']; ?></h4>
                                <p class="mb-0">Avaliações no Trimestre</p>
                            </div>
                            <div class="col-md-4">
                                <h4 class="text-warning"><?php echo $stats_gerais['pendentes_sistema']; ?></h4>
                                <p class="mb-0">Pendentes no Sistema</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Ações Rápidas -->
            <div class="col-lg-6 mb-4">
                <div class="card card-sc h-100">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-bolt"></i> Ações Rápidas
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php" class="btn btn-sc-primary">
                                <i class="fas fa-plus"></i> Nova Avaliação
                            </a>
                            
                            <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php" class="btn btn-sc-outline">
                                <i class="fas fa-list"></i> Minhas Avaliações
                            </a>
                            
                            <a href="/avaliacao-scsaude/modules/relatorios/individual.php" class="btn btn-sc-outline">
                                <i class="fas fa-chart-bar"></i> Relatórios
                            </a>
                            
                            <?php if (hasPermission(2)): ?>
                            <hr>
                            <a href="/avaliacao-scsaude/modules/cadastros/colaboradores.php" class="btn btn-sc-secondary">
                                <i class="fas fa-users"></i> Gerenciar Colaboradores
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Colaboradores para Avaliar -->
            <div class="col-lg-6 mb-4">
                <div class="card card-sc h-100">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-users"></i> Colaboradores para Avaliar
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($colaboradores_avaliar)): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach (array_slice($colaboradores_avaliar, 0, 5) as $colaborador): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($colaborador['nome']); ?></h6>
                                            <small class="text-muted">
                                                <?php echo htmlspecialchars($colaborador['funcao_nome']); ?>
                                            </small>
                                        </div>
                                        <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php?colaborador=<?php echo $colaborador['id']; ?>" 
                                           class="btn btn-sm btn-sc-primary">
                                            <i class="fas fa-clipboard-check"></i>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <?php if (count($colaboradores_avaliar) > 5): ?>
                                <div class="text-center mt-3">
                                    <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php" class="btn btn-sm btn-sc-outline">
                                        Ver todos (<?php echo count($colaboradores_avaliar); ?>)
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="text-center text-muted py-3">
                                <i class="fas fa-users fa-3x mb-3 opacity-50"></i>
                                <p class="mb-0">Nenhum colaborador para avaliar no momento</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Últimas Avaliações -->
        <?php if (!empty($ultimas_avaliacoes)): ?>
        <div class="row">
            <div class="col-12">
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-history"></i> Últimas Avaliações Realizadas
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Colaborador</th>
                                        <th>Período</th>
                                        <th>Data</th>
                                        <th>Status</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ultimas_avaliacoes as $avaliacao): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?></strong>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($avaliacao['periodo_nome'] ?? 'N/A'); ?>
                                            </td>
                                            <td>
                                                <?php echo formatDateTimeBR($avaliacao['data_avaliacao']); ?>
                                            </td>
                                            <td>
                                                <?php if ($avaliacao['finalizada']): ?>
                                                    <span class="badge bg-success">Finalizada</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Rascunho</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="/avaliacao-scsaude/modules/avaliacoes/visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                                   class="btn btn-sm btn-sc-outline">
                                                    <i class="fas fa-eye"></i> Ver
                                                </a>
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
        
        <!-- Períodos Ativos -->
        <?php if (!empty($periodos_ativos) && hasPermission(2)): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-alt"></i> Períodos de Avaliação Ativos
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($periodos_ativos as $periodo): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="border rounded p-3">
                                        <h6 class="text-sc-blue"><?php echo htmlspecialchars($periodo['nome']); ?></h6>
                                        <p class="mb-1">
                                            <small class="text-muted">
                                                <i class="fas fa-calendar"></i> 
                                                <?php echo formatDateBR($periodo['data_inicio']); ?> a 
                                                <?php echo formatDateBR($periodo['data_fim']); ?>
                                            </small>
                                        </p>
                                        <p class="mb-0">
                                            <small class="text-muted">
                                                <i class="fas fa-clock"></i> 
                                                Limite: <?php echo formatDateBR($periodo['data_limite_avaliacao']); ?>
                                            </small>
                                        </p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
