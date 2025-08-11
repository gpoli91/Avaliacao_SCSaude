<?php
$page_title = 'Relatório Individual';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Obter colaborador selecionado
$colaborador_id = (int)($_GET['colaborador'] ?? 0);
$colaborador_selecionado = null;
$avaliacoes_historico = [];
$estatisticas = [];

// Se for um colaborador comum, só pode ver seu próprio relatório
if (!hasPermission(2) && !hasPermission(3)) {
    $colaborador_id = $current_user['id'];
}

// Buscar lista de colaboradores para seleção (apenas para RH/Supervisores)
$colaboradores_opcoes = [];
if (hasPermission(2)) {
    // RH pode ver todos
    try {
        $stmt = $db->prepare("
            SELECT u.id, u.nome, s.nome as setor_nome, f.nome as funcao_nome
            FROM usuarios u
            LEFT JOIN setores s ON u.setor_id = s.id
            LEFT JOIN funcoes f ON u.funcao_id = f.id
            WHERE u.ativo = 1 AND u.perfil_id > 2
            ORDER BY u.nome
        ");
        $stmt->execute();
        $colaboradores_opcoes = $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Erro ao buscar colaboradores: " . $e->getMessage());
    }
} elseif (hasPermission(3)) {
    // Supervisores podem ver seus subordinados
    $colaboradores_opcoes = getCollaboratorsToEvaluate($current_user['id']);
}

// Buscar dados do colaborador selecionado
if ($colaborador_id > 0) {
    try {
        $stmt = $db->prepare("
            SELECT u.*, s.nome as setor_nome, f.nome as funcao_nome, 
                   p.nome as perfil_nome, supervisor.nome as supervisor_nome
            FROM usuarios u
            LEFT JOIN setores s ON u.setor_id = s.id
            LEFT JOIN funcoes f ON u.funcao_id = f.id
            LEFT JOIN perfis p ON u.perfil_id = p.id
            LEFT JOIN usuarios supervisor ON u.supervisor_id = supervisor.id
            WHERE u.id = ?
        ");
        $stmt->execute([$colaborador_id]);
        $colaborador_selecionado = $stmt->fetch();
        
        if ($colaborador_selecionado) {
            // Buscar histórico de avaliações
            $stmt = $db->prepare("
                SELECT a.*, 
                       p.nome as periodo_nome, p.data_inicio, p.data_fim,
                       avaliador.nome as avaliador_nome,
                       COUNT(ar.id) as total_criterios,
                       COUNT(CASE WHEN ar.nota IS NOT NULL THEN 1 END) as criterios_com_nota,
                       ROUND(AVG(ar.nota), 1) as media_notas
                FROM avaliacoes a
                LEFT JOIN periodos_avaliacao p ON a.periodo_id = p.id
                LEFT JOIN usuarios avaliador ON a.avaliador_id = avaliador.id
                LEFT JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
                WHERE a.avaliado_id = ? AND a.finalizada = 1
                GROUP BY a.id
                ORDER BY p.data_inicio DESC
            ");
            $stmt->execute([$colaborador_id]);
            $avaliacoes_historico = $stmt->fetchAll();
            
            // Calcular estatísticas
            if (!empty($avaliacoes_historico)) {
                $todas_medias = array_filter(array_column($avaliacoes_historico, 'media_notas'));
                $estatisticas = [
                    'total_avaliacoes' => count($avaliacoes_historico),
                    'media_geral' => !empty($todas_medias) ? round(array_sum($todas_medias) / count($todas_medias), 1) : 0,
                    'melhor_avaliacao' => !empty($todas_medias) ? max($todas_medias) : 0,
                    'pior_avaliacao' => !empty($todas_medias) ? min($todas_medias) : 0,
                    'ultima_avaliacao' => $avaliacoes_historico[0]['media_notas'] ?? 0,
                    'tendencia' => count($avaliacoes_historico) >= 2 ? 
                        ($avaliacoes_historico[0]['media_notas'] - $avaliacoes_historico[1]['media_notas']) : 0
                ];
                
                // Buscar evolução por categoria
                $stmt = $db->prepare("
                    SELECT c.categoria, 
                           p.nome as periodo_nome,
                           p.data_inicio,
                           ROUND(AVG(ar.nota), 1) as media_categoria
                    FROM avaliacoes a
                    JOIN periodos_avaliacao p ON a.periodo_id = p.id
                    JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
                    JOIN criterios_avaliacao c ON ar.criterio_id = c.id
                    WHERE a.avaliado_id = ? AND a.finalizada = 1 AND ar.nota IS NOT NULL
                    GROUP BY c.categoria, p.id
                    ORDER BY p.data_inicio DESC, c.categoria
                ");
                $stmt->execute([$colaborador_id]);
                $evolucao_categorias = $stmt->fetchAll();
                
                // Organizar dados para gráfico
                $categorias_dados = [];
                foreach ($evolucao_categorias as $item) {
                    $categorias_dados[$item['categoria']][] = [
                        'periodo' => $item['periodo_nome'],
                        'data' => $item['data_inicio'],
                        'media' => $item['media_categoria']
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("Erro ao buscar dados do colaborador: " . $e->getMessage());
        showMessage('danger', 'Erro ao carregar dados do colaborador.');
    }
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-chart-line"></i> Relatório Individual
                </h2>
                <p class="text-muted mb-0">Histórico de avaliações e evolução do desempenho</p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/relatorios/setor.php" class="btn btn-outline-secondary">
                    <i class="fas fa-building"></i> Por Setor
                </a>
                <?php if ($colaborador_selecionado): ?>
                    <a href="/avaliacao-scsaude/modules/relatorios/exportar_individual.php?colaborador=<?php echo $colaborador_id; ?>" 
                       class="btn btn-sc-outline">
                        <i class="fas fa-download"></i> Exportar PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Seleção de Colaborador -->
        <?php if (hasPermission(2) || hasPermission(3)): ?>
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-search"></i> Selecionar Colaborador
                </h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label for="colaborador" class="form-label-sc">Colaborador</label>
                        <select class="form-select form-control-sc" id="colaborador" name="colaborador" required>
                            <option value="">Selecione um colaborador</option>
                            <?php foreach ($colaboradores_opcoes as $colaborador): ?>
                                <option value="<?php echo $colaborador['id']; ?>" 
                                        <?php echo $colaborador_id == $colaborador['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($colaborador['nome']); ?>
                                    <?php if (isset($colaborador['setor_nome'])): ?>
                                        - <?php echo htmlspecialchars($colaborador['setor_nome']); ?>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-sc-primary w-100">
                            <i class="fas fa-search"></i> Gerar Relatório
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!$colaborador_selecionado): ?>
            <!-- Estado vazio -->
            <div class="card card-sc">
                <div class="card-body text-center py-5">
                    <i class="fas fa-user-chart fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">Selecione um colaborador para gerar o relatório</h5>
                    <p class="text-muted">O relatório individual mostra o histórico de avaliações e evolução do desempenho</p>
                </div>
            </div>
        <?php else: ?>
            <!-- Informações do Colaborador -->
            <div class="card card-sc mb-4">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-8">
                            <h4 class="text-sc-blue mb-3">
                                <i class="fas fa-user-circle"></i> 
                                <?php echo htmlspecialchars($colaborador_selecionado['nome']); ?>
                            </h4>
                            
                            <div class="row">
                                <div class="col-sm-6">
                                    <p class="mb-2">
                                        <strong>Email:</strong> <?php echo htmlspecialchars($colaborador_selecionado['email']); ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong>Setor:</strong> <?php echo htmlspecialchars($colaborador_selecionado['setor_nome'] ?? 'N/A'); ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong>Função:</strong> <?php echo htmlspecialchars($colaborador_selecionado['funcao_nome'] ?? 'N/A'); ?>
                                    </p>
                                </div>
                                <div class="col-sm-6">
                                    <p class="mb-2">
                                        <strong>Perfil:</strong> <?php echo htmlspecialchars($colaborador_selecionado['perfil_nome']); ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong>Admissão:</strong> <?php echo formatDateBR($colaborador_selecionado['data_admissao']); ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong>Supervisor:</strong> <?php echo htmlspecialchars($colaborador_selecionado['supervisor_nome'] ?? 'Não definido'); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="text-center">
                                <div class="mb-2">
                                    <span class="badge <?php 
                                        echo $colaborador_selecionado['ativo'] ? 'bg-success' : 'bg-secondary'; 
                                    ?> fs-6">
                                        <?php echo $colaborador_selecionado['ativo'] ? 'Ativo' : 'Inativo'; ?>
                                    </span>
                                </div>
                                <p class="text-muted mb-0">
                                    <small>
                                        <i class="fas fa-clock"></i> 
                                        Último acesso: <?php echo formatDateTimeBR($colaborador_selecionado['ultimo_login']); ?>
                                    </small>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if (empty($avaliacoes_historico)): ?>
                <!-- Sem avaliações -->
                <div class="card card-sc">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhuma avaliação finalizada encontrada</h5>
                        <p class="text-muted">Este colaborador ainda não possui avaliações finalizadas no sistema</p>
                        
                        <?php if (hasPermission(3)): ?>
                            <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php?colaborador=<?php echo $colaborador_id; ?>" 
                               class="btn btn-sc-primary">
                                <i class="fas fa-plus"></i> Criar Nova Avaliação
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <!-- Estatísticas Resumidas -->
                <div class="row mb-4">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="card card-sc h-100">
                            <div class="card-body text-center">
                                <h3 class="text-sc-blue"><?php echo $estatisticas['total_avaliacoes']; ?></h3>
                                <p class="mb-0">Avaliações Realizadas</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="card card-sc h-100">
                            <div class="card-body text-center">
                                <h3 class="<?php 
                                    echo $estatisticas['media_geral'] >= 8 ? 'text-success' : 
                                        ($estatisticas['media_geral'] >= 6 ? 'text-warning' : 'text-danger'); 
                                ?>"><?php echo $estatisticas['media_geral']; ?></h3>
                                <p class="mb-0">Média Geral</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="card card-sc h-100">
                            <div class="card-body text-center">
                                <h3 class="text-info"><?php echo $estatisticas['melhor_avaliacao']; ?></h3>
                                <p class="mb-0">Melhor Nota</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="card card-sc h-100">
                            <div class="card-body text-center">
                                <h3 class="<?php 
                                    echo $estatisticas['tendencia'] > 0 ? 'text-success' : 
                                        ($estatisticas['tendencia'] < 0 ? 'text-danger' : 'text-muted'); 
                                ?>">
                                    <?php 
                                    if ($estatisticas['tendencia'] > 0) echo '+' . $estatisticas['tendencia'];
                                    elseif ($estatisticas['tendencia'] < 0) echo $estatisticas['tendencia'];
                                    else echo '0';
                                    ?>
                                </h3>
                                <p class="mb-0">Tendência</p>
                                <small class="text-muted">Última vs Anterior</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Gráfico de Evolução -->
                <div class="card card-sc mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-chart-line"></i> Evolução do Desempenho
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="evolutionChart" width="400" height="100"></canvas>
                    </div>
                </div>
                
                <!-- Evolução por Categoria -->
                <?php if (!empty($categorias_dados)): ?>
                <div class="card card-sc mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-chart-bar"></i> Desempenho por Categoria
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($categorias_dados as $categoria => $dados): ?>
                                <div class="col-md-6 col-lg-4 mb-4">
                                    <h6 class="text-sc-blue"><?php echo htmlspecialchars($categoria); ?></h6>
                                    <canvas id="chart_<?php echo md5($categoria); ?>" width="200" height="100"></canvas>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Histórico Detalhado -->
                <div class="card card-sc">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-history"></i> Histórico de Avaliações
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Período</th>
                                        <th>Avaliador</th>
                                        <th>Data</th>
                                        <th>Progresso</th>
                                        <th>Média</th>
                                        <th>Classificação</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($avaliacoes_historico as $avaliacao): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($avaliacao['periodo_nome']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?php echo formatDateBR($avaliacao['data_inicio']) . ' a ' . formatDateBR($avaliacao['data_fim']); ?>
                                                </small>
                                            </td>
                                            
                                            <td>
                                                <?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?>
                                            </td>
                                            
                                            <td>
                                                <?php echo formatDateBR($avaliacao['data_avaliacao']); ?>
                                            </td>
                                            
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo $avaliacao['criterios_com_nota']; ?>/<?php echo $avaliacao['total_criterios']; ?>
                                                </small>
                                                <div class="progress" style="height: 6px;">
                                                    <div class="progress-bar" style="width: <?php 
                                                        echo $avaliacao['total_criterios'] > 0 ? 
                                                            ($avaliacao['criterios_com_nota'] / $avaliacao['total_criterios']) * 100 : 0; 
                                                    ?>%"></div>
                                                </div>
                                            </td>
                                            
                                            <td>
                                                <span class="h6 <?php 
                                                    echo $avaliacao['media_notas'] >= 8 ? 'text-success' : 
                                                        ($avaliacao['media_notas'] >= 6 ? 'text-warning' : 'text-danger'); 
                                                ?>">
                                                    <?php echo $avaliacao['media_notas'] ?? '-'; ?>
                                                </span>
                                            </td>
                                            
                                            <td>
                                                <?php
                                                $media = $avaliacao['media_notas'];
                                                if ($media >= 9) {
                                                    echo '<span class="badge bg-success">Excelente</span>';
                                                } elseif ($media >= 8) {
                                                    echo '<span class="badge bg-info">Muito Bom</span>';
                                                } elseif ($media >= 7) {
                                                    echo '<span class="badge bg-primary">Bom</span>';
                                                } elseif ($media >= 6) {
                                                    echo '<span class="badge bg-warning">Regular</span>';
                                                } elseif ($media > 0) {
                                                    echo '<span class="badge bg-danger">Insatisfatório</span>';
                                                } else {
                                                    echo '<span class="badge bg-secondary">-</span>';
                                                }
                                                ?>
                                            </td>
                                            
                                            <td>
                                                <a href="/avaliacao-scsaude/modules/avaliacoes/visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Ver Detalhes">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                
                                                <a href="/avaliacao-scsaude/modules/avaliacoes/imprimir.php?id=<?php echo $avaliacao['id']; ?>" 
                                                   class="btn btn-sm btn-outline-secondary" target="_blank" data-bs-toggle="tooltip" title="Imprimir">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Chart.js para gráficos -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>

<?php if (!empty($avaliacoes_historico)): ?>
<script>
// Dados para gráfico de evolução
const evolutionData = {
    labels: [<?php echo implode(',', array_map(function($a) { return '"' . htmlspecialchars($a['periodo_nome']) . '"'; }, array_reverse($avaliacoes_historico))); ?>],
    datasets: [{
        label: 'Média da Avaliação',
        data: [<?php echo implode(',', array_map(function($a) { return $a['media_notas'] ?? 0; }, array_reverse($avaliacoes_historico))); ?>],
        borderColor: '#005BBB',
        backgroundColor: 'rgba(0, 91, 187, 0.1)',
        borderWidth: 3,
        fill: true,
        tension: 0.4
    }]
};

// Configuração do gráfico de evolução
const evolutionConfig = {
    type: 'line',
    data: evolutionData,
    options: {
        responsive: true,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                max: 10,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
};

// Criar gráfico de evolução
new Chart(document.getElementById('evolutionChart'), evolutionConfig);

<?php if (!empty($categorias_dados)): ?>
// Gráficos por categoria
<?php foreach ($categorias_dados as $categoria => $dados): ?>
const data_<?php echo md5($categoria); ?> = {
    labels: [<?php echo implode(',', array_map(function($d) { return '"' . htmlspecialchars($d['periodo']) . '"'; }, array_reverse($dados))); ?>],
    datasets: [{
        label: '<?php echo htmlspecialchars($categoria); ?>',
        data: [<?php echo implode(',', array_map(function($d) { return $d['media']; }, array_reverse($dados))); ?>],
        borderColor: '#E42320',
        backgroundColor: 'rgba(228, 35, 32, 0.1)',
        borderWidth: 2,
        fill: true,
        tension: 0.4
    }]
};

new Chart(document.getElementById('chart_<?php echo md5($categoria); ?>'), {
    type: 'line',
    data: data_<?php echo md5($categoria); ?>,
    options: {
        responsive: true,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                max: 10,
                ticks: {
                    stepSize: 2
                }
            }
        }
    }
});
<?php endforeach; ?>
<?php endif; ?>
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
