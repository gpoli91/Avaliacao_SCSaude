<?php
$page_title = 'Relatório por Setor';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

// Verificar permissão (RH ou superior)
if (!hasPermission(2)) {
    showMessage('danger', 'Você não tem permissão para acessar esta página.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$db = getDB();

// Obter filtros
$setor_id = (int)($_GET['setor'] ?? 0);
$periodo_id = (int)($_GET['periodo'] ?? 0);

$setor_selecionado = null;
$periodo_selecionado = null;
$estatisticas_setor = [];
$colaboradores_dados = [];
$comparacao_setores = [];

// Buscar setores para seleção
try {
    $stmt = $db->prepare("
        SELECT s.*, COUNT(u.id) as total_colaboradores
        FROM setores s
        LEFT JOIN usuarios u ON s.id = u.setor_id AND u.ativo = 1 AND u.perfil_id > 2
        WHERE s.ativo = 1
        GROUP BY s.id
        HAVING total_colaboradores > 0
        ORDER BY s.nome
    ");
    $stmt->execute();
    $setores_opcoes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar setores: " . $e->getMessage());
    $setores_opcoes = [];
}

// Buscar períodos para seleção
try {
    $stmt = $db->prepare("
        SELECT p.*, COUNT(a.id) as total_avaliacoes
        FROM periodos_avaliacao p
        LEFT JOIN avaliacoes a ON p.id = a.periodo_id AND a.finalizada = 1
        WHERE p.ativo = 1
        GROUP BY p.id
        HAVING total_avaliacoes > 0
        ORDER BY p.data_inicio DESC
    ");
    $stmt->execute();
    $periodos_opcoes = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar períodos: " . $e->getMessage());
    $periodos_opcoes = [];
}

// Se setor e período foram selecionados, gerar relatório
if ($setor_id > 0 && $periodo_id > 0) {
    try {
        // Buscar dados do setor
        $stmt = $db->prepare("SELECT * FROM setores WHERE id = ?");
        $stmt->execute([$setor_id]);
        $setor_selecionado = $stmt->fetch();
        
        // Buscar dados do período
        $stmt = $db->prepare("SELECT * FROM periodos_avaliacao WHERE id = ?");
        $stmt->execute([$periodo_id]);
        $periodo_selecionado = $stmt->fetch();
        
        if ($setor_selecionado && $periodo_selecionado) {
            // Buscar colaboradores do setor com suas avaliações
            $stmt = $db->prepare("
                SELECT u.id, u.nome, u.email, f.nome as funcao_nome,
                       a.id as avaliacao_id, a.finalizada,
                       COUNT(ar.id) as total_criterios,
                       COUNT(CASE WHEN ar.nota IS NOT NULL THEN 1 END) as criterios_com_nota,
                       ROUND(AVG(ar.nota), 1) as media_notas
                FROM usuarios u
                LEFT JOIN funcoes f ON u.funcao_id = f.id
                LEFT JOIN avaliacoes a ON u.id = a.avaliado_id AND a.periodo_id = ?
                LEFT JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
                WHERE u.setor_id = ? AND u.ativo = 1 AND u.perfil_id > 2
                GROUP BY u.id
                ORDER BY u.nome
            ");
            $stmt->execute([$periodo_id, $setor_id]);
            $colaboradores_dados = $stmt->fetchAll();
            
            // Calcular estatísticas do setor
            $total_colaboradores = count($colaboradores_dados);
            $avaliados = count(array_filter($colaboradores_dados, fn($c) => $c['avaliacao_id']));
            $finalizadas = count(array_filter($colaboradores_dados, fn($c) => $c['finalizada']));
            $pendentes = $total_colaboradores - $finalizadas;
            
            $medias_validas = array_filter(array_column($colaboradores_dados, 'media_notas'));
            $media_setor = !empty($medias_validas) ? round(array_sum($medias_validas) / count($medias_validas), 1) : 0;
            
            $estatisticas_setor = [
                'total_colaboradores' => $total_colaboradores,
                'avaliados' => $avaliados,
                'finalizadas' => $finalizadas,
                'pendentes' => $pendentes,
                'percentual_conclusao' => $total_colaboradores > 0 ? round(($finalizadas / $total_colaboradores) * 100, 1) : 0,
                'media_setor' => $media_setor,
                'melhor_nota' => !empty($medias_validas) ? max($medias_validas) : 0,
                'pior_nota' => !empty($medias_validas) ? min($medias_validas) : 0
            ];
            
            // Buscar médias por categoria no setor
            $stmt = $db->prepare("
                SELECT c.categoria, ROUND(AVG(ar.nota), 1) as media_categoria,
                       COUNT(ar.nota) as total_notas
                FROM usuarios u
                JOIN avaliacoes a ON u.id = a.avaliado_id
                JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
                JOIN criterios_avaliacao c ON ar.criterio_id = c.id
                WHERE u.setor_id = ? AND a.periodo_id = ? AND a.finalizada = 1 AND ar.nota IS NOT NULL
                GROUP BY c.categoria
                ORDER BY c.categoria
            ");
            $stmt->execute([$setor_id, $periodo_id]);
            $medias_categorias = $stmt->fetchAll();
            
            // Comparação com outros setores
            $stmt = $db->prepare("
                SELECT s.nome as setor_nome, 
                       COUNT(DISTINCT u.id) as total_colaboradores,
                       COUNT(DISTINCT CASE WHEN a.finalizada = 1 THEN a.id END) as avaliacoes_finalizadas,
                       ROUND(AVG(ar.nota), 1) as media_setor
                FROM setores s
                LEFT JOIN usuarios u ON s.id = u.setor_id AND u.ativo = 1 AND u.perfil_id > 2
                LEFT JOIN avaliacoes a ON u.id = a.avaliado_id AND a.periodo_id = ?
                LEFT JOIN avaliacoes_respostas ar ON a.id = ar.avaliacao_id
                WHERE s.ativo = 1
                GROUP BY s.id
                HAVING total_colaboradores > 0
                ORDER BY media_setor DESC
            ");
            $stmt->execute([$periodo_id]);
            $comparacao_setores = $stmt->fetchAll();
        }
    } catch (Exception $e) {
        error_log("Erro ao gerar relatório do setor: " . $e->getMessage());
        showMessage('danger', 'Erro ao gerar relatório.');
    }
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-building"></i> Relatório por Setor
                </h2>
                <p class="text-muted mb-0">Análise de desempenho e estatísticas por setor</p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/relatorios/individual.php" class="btn btn-outline-secondary">
                    <i class="fas fa-user"></i> Individual
                </a>
                <a href="/avaliacao-scsaude/modules/relatorios/funcao.php" class="btn btn-outline-secondary">
                    <i class="fas fa-users-cog"></i> Por Função
                </a>
                <?php if ($setor_selecionado && $periodo_selecionado): ?>
                    <a href="/avaliacao-scsaude/modules/relatorios/exportar_setor.php?setor=<?php echo $setor_id; ?>&periodo=<?php echo $periodo_id; ?>" 
                       class="btn btn-sc-outline">
                        <i class="fas fa-download"></i> Exportar PDF
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-filter"></i> Filtros do Relatório
                </h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="setor" class="form-label-sc">Setor</label>
                        <select class="form-select form-control-sc" id="setor" name="setor" required>
                            <option value="">Selecione o setor</option>
                            <?php foreach ($setores_opcoes as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" 
                                        <?php echo $setor_id == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor['nome']); ?> 
                                    (<?php echo $setor['total_colaboradores']; ?> colaboradores)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-5">
                        <label for="periodo" class="form-label-sc">Período</label>
                        <select class="form-select form-control-sc" id="periodo" name="periodo" required>
                            <option value="">Selecione o período</option>
                            <?php foreach ($periodos_opcoes as $periodo): ?>
                                <option value="<?php echo $periodo['id']; ?>" 
                                        <?php echo $periodo_id == $periodo['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($periodo['nome']); ?>
                                    (<?php echo $periodo['total_avaliacoes']; ?> avaliações)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sc-primary w-100">
                            <i class="fas fa-chart-bar"></i> Gerar
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <?php if (!$setor_selecionado || !$periodo_selecionado): ?>
            <!-- Estado vazio -->
            <div class="card card-sc">
                <div class="card-body text-center py-5">
                    <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">Selecione um setor e período para gerar o relatório</h5>
                    <p class="text-muted">O relatório mostra estatísticas de desempenho e comparações do setor</p>
                </div>
            </div>
        <?php else: ?>
            <!-- Cabeçalho do Relatório -->
            <div class="card card-sc mb-4">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h4 class="text-sc-blue mb-2">
                                <i class="fas fa-building"></i> 
                                <?php echo htmlspecialchars($setor_selecionado['nome']); ?>
                            </h4>
                            <p class="mb-2">
                                <strong>Período:</strong> <?php echo htmlspecialchars($periodo_selecionado['nome']); ?>
                                (<?php echo formatDateBR($periodo_selecionado['data_inicio']) . ' a ' . formatDateBR($periodo_selecionado['data_fim']); ?>)
                            </p>
                            <?php if ($setor_selecionado['responsavel']): ?>
                                <p class="mb-0">
                                    <strong>Responsável:</strong> <?php echo htmlspecialchars($setor_selecionado['responsavel']); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4 text-md-end">
                            <small class="text-muted">
                                <i class="fas fa-calendar"></i> Gerado em: <?php echo date('d/m/Y H:i'); ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Estatísticas do Setor -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card card-sc h-100">
                        <div class="card-body text-center">
                            <h3 class="text-sc-blue"><?php echo $estatisticas_setor['total_colaboradores']; ?></h3>
                            <p class="mb-0">Total de Colaboradores</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card card-sc h-100">
                        <div class="card-body text-center">
                            <h3 class="text-success"><?php echo $estatisticas_setor['finalizadas']; ?></h3>
                            <p class="mb-0">Avaliações Finalizadas</p>
                            <small class="text-muted"><?php echo $estatisticas_setor['percentual_conclusao']; ?>% de conclusão</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card card-sc h-100">
                        <div class="card-body text-center">
                            <h3 class="text-warning"><?php echo $estatisticas_setor['pendentes']; ?></h3>
                            <p class="mb-0">Avaliações Pendentes</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card card-sc h-100">
                        <div class="card-body text-center">
                            <h3 class="<?php 
                                echo $estatisticas_setor['media_setor'] >= 8 ? 'text-success' : 
                                    ($estatisticas_setor['media_setor'] >= 6 ? 'text-warning' : 'text-danger'); 
                            ?>"><?php echo $estatisticas_setor['media_setor']; ?></h3>
                            <p class="mb-0">Média do Setor</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Gráfico de Progresso -->
            <div class="card card-sc mb-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie"></i> Progresso das Avaliações
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <canvas id="progressChart" width="300" height="300"></canvas>
                        </div>
                        <div class="col-md-6">
                            <h6 class="mb-3">Distribuição de Notas</h6>
                            <?php
                            $medias_validas = array_filter(array_column($colaboradores_dados, 'media_notas'));
                            $distribuicao = [
                                'excelente' => count(array_filter($medias_validas, fn($m) => $m >= 9)),
                                'muito_bom' => count(array_filter($medias_validas, fn($m) => $m >= 8 && $m < 9)),
                                'bom' => count(array_filter($medias_validas, fn($m) => $m >= 7 && $m < 8)),
                                'regular' => count(array_filter($medias_validas, fn($m) => $m >= 6 && $m < 7)),
                                'insatisfatorio' => count(array_filter($medias_validas, fn($m) => $m < 6))
                            ];
                            ?>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span>Excelente (9-10)</span>
                                    <span class="badge bg-success"><?php echo $distribuicao['excelente']; ?></span>
                                </div>
                            </div>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span>Muito Bom (8-8.9)</span>
                                    <span class="badge bg-info"><?php echo $distribuicao['muito_bom']; ?></span>
                                </div>
                            </div>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span>Bom (7-7.9)</span>
                                    <span class="badge bg-primary"><?php echo $distribuicao['bom']; ?></span>
                                </div>
                            </div>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span>Regular (6-6.9)</span>
                                    <span class="badge bg-warning"><?php echo $distribuicao['regular']; ?></span>
                                </div>
                            </div>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span>Insatisfatório (&lt;6)</span>
                                    <span class="badge bg-danger"><?php echo $distribuicao['insatisfatorio']; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Desempenho por Categoria -->
            <?php if (!empty($medias_categorias)): ?>
            <div class="card card-sc mb-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-bar"></i> Desempenho por Categoria
                    </h5>
                </div>
                <div class="card-body">
                    <canvas id="categoryChart" width="400" height="200"></canvas>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Lista de Colaboradores -->
            <div class="card card-sc mb-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-users"></i> Colaboradores do Setor
                    </h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Colaborador</th>
                                    <th>Função</th>
                                    <th>Status da Avaliação</th>
                                    <th>Progresso</th>
                                    <th>Média</th>
                                    <th>Classificação</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($colaboradores_dados as $colaborador): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($colaborador['nome']); ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($colaborador['email']); ?></small>
                                        </td>
                                        
                                        <td>
                                            <?php echo htmlspecialchars($colaborador['funcao_nome'] ?? 'N/A'); ?>
                                        </td>
                                        
                                        <td>
                                            <?php if ($colaborador['avaliacao_id']): ?>
                                                <?php if ($colaborador['finalizada']): ?>
                                                    <span class="badge bg-success">Finalizada</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Em andamento</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Não iniciada</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php if ($colaborador['total_criterios'] > 0): ?>
                                                <small class="text-muted">
                                                    <?php echo $colaborador['criterios_com_nota']; ?>/<?php echo $colaborador['total_criterios']; ?>
                                                </small>
                                                <div class="progress" style="height: 6px;">
                                                    <div class="progress-bar" style="width: <?php 
                                                        echo ($colaborador['criterios_com_nota'] / $colaborador['total_criterios']) * 100; 
                                                    ?>%"></div>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php if ($colaborador['media_notas']): ?>
                                                <span class="h6 <?php 
                                                    echo $colaborador['media_notas'] >= 8 ? 'text-success' : 
                                                        ($colaborador['media_notas'] >= 6 ? 'text-warning' : 'text-danger'); 
                                                ?>">
                                                    <?php echo $colaborador['media_notas']; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php
                                            $media = $colaborador['media_notas'];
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
                                            <div class="btn-group" role="group">
                                                <?php if ($colaborador['avaliacao_id']): ?>
                                                    <a href="/avaliacao-scsaude/modules/avaliacoes/visualizar.php?id=<?php echo $colaborador['avaliacao_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Ver Avaliação">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php?colaborador=<?php echo $colaborador['id']; ?>&periodo=<?php echo $periodo_id; ?>" 
                                                       class="btn btn-sm btn-outline-success" data-bs-toggle="tooltip" title="Iniciar Avaliação">
                                                        <i class="fas fa-plus"></i>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <a href="/avaliacao-scsaude/modules/relatorios/individual.php?colaborador=<?php echo $colaborador['id']; ?>" 
                                                   class="btn btn-sm btn-outline-info" data-bs-toggle="tooltip" title="Relatório Individual">
                                                    <i class="fas fa-chart-line"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Comparação com Outros Setores -->
            <?php if (!empty($comparacao_setores)): ?>
            <div class="card card-sc">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-balance-scale"></i> Comparação com Outros Setores
                    </h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Posição</th>
                                    <th>Setor</th>
                                    <th>Colaboradores</th>
                                    <th>Avaliações Finalizadas</th>
                                    <th>Média</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($comparacao_setores as $index => $setor_comp): ?>
                                    <tr class="<?php echo $setor_comp['setor_nome'] === $setor_selecionado['nome'] ? 'table-primary' : ''; ?>">
                                        <td>
                                            <span class="badge <?php 
                                                echo $index === 0 ? 'bg-warning' : 
                                                    ($index === 1 ? 'bg-secondary' : 
                                                    ($index === 2 ? 'bg-warning' : 'bg-light')); 
                                            ?>">
                                                <?php echo $index + 1; ?>º
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <strong><?php echo htmlspecialchars($setor_comp['setor_nome']); ?></strong>
                                            <?php if ($setor_comp['setor_nome'] === $setor_selecionado['nome']): ?>
                                                <span class="badge bg-primary ms-2">Atual</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php echo $setor_comp['total_colaboradores']; ?>
                                        </td>
                                        
                                        <td>
                                            <?php echo $setor_comp['avaliacoes_finalizadas']; ?>
                                        </td>
                                        
                                        <td>
                                            <span class="h6 <?php 
                                                echo $setor_comp['media_setor'] >= 8 ? 'text-success' : 
                                                    ($setor_comp['media_setor'] >= 6 ? 'text-warning' : 'text-danger'); 
                                            ?>">
                                                <?php echo $setor_comp['media_setor'] ?? '-'; ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <?php
                                            $percentual = $setor_comp['total_colaboradores'] > 0 ? 
                                                round(($setor_comp['avaliacoes_finalizadas'] / $setor_comp['total_colaboradores']) * 100) : 0;
                                            
                                            if ($percentual >= 90) {
                                                echo '<span class="badge bg-success">Excelente</span>';
                                            } elseif ($percentual >= 75) {
                                                echo '<span class="badge bg-info">Bom</span>';
                                            } elseif ($percentual >= 50) {
                                                echo '<span class="badge bg-warning">Regular</span>';
                                            } else {
                                                echo '<span class="badge bg-danger">Crítico</span>';
                                            }
                                            ?>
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

<!-- Scripts para gráficos -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>

<?php if ($setor_selecionado && $periodo_selecionado): ?>
<script>
// Gráfico de progresso (pizza)
const progressData = {
    labels: ['Finalizadas', 'Pendentes'],
    datasets: [{
        data: [<?php echo $estatisticas_setor['finalizadas']; ?>, <?php echo $estatisticas_setor['pendentes']; ?>],
        backgroundColor: ['#28a745', '#ffc107'],
        borderColor: ['#1e7e34', '#e0a800'],
        borderWidth: 2
    }]
};

new Chart(document.getElementById('progressChart'), {
    type: 'doughnut',
    data: progressData,
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

<?php if (!empty($medias_categorias)): ?>
// Gráfico de categorias
const categoryData = {
    labels: [<?php echo implode(',', array_map(function($c) { return '"' . htmlspecialchars($c['categoria']) . '"'; }, $medias_categorias)); ?>],
    datasets: [{
        label: 'Média por Categoria',
        data: [<?php echo implode(',', array_column($medias_categorias, 'media_categoria')); ?>],
        backgroundColor: 'rgba(0, 91, 187, 0.8)',
        borderColor: '#005BBB',
        borderWidth: 2
    }]
};

new Chart(document.getElementById('categoryChart'), {
    type: 'bar',
    data: categoryData,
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
});
<?php endif; ?>
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
