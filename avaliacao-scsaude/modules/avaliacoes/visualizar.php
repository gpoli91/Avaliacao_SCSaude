<?php
$page_title = 'Visualizar Avaliação';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Obter ID da avaliação
$avaliacao_id = (int)($_GET['id'] ?? 0);

if ($avaliacao_id <= 0) {
    showMessage('danger', 'Avaliação não encontrada.');
    header('Location: /avaliacao-scsaude/modules/avaliacoes/minhas.php');
    exit;
}

// Buscar dados da avaliação
try {
    $stmt = $db->prepare("
        SELECT a.*, 
               u.nome as avaliado_nome, u.email as avaliado_email,
               s.nome as setor_nome, f.nome as funcao_nome,
               p.nome as periodo_nome, p.data_inicio, p.data_fim,
               avaliador.nome as avaliador_nome
        FROM avaliacoes a
        JOIN usuarios u ON a.avaliado_id = u.id
        LEFT JOIN setores s ON u.setor_id = s.id
        LEFT JOIN funcoes f ON u.funcao_id = f.id
        LEFT JOIN periodos_avaliacao p ON a.periodo_id = p.id
        LEFT JOIN usuarios avaliador ON a.avaliador_id = avaliador.id
        WHERE a.id = ?
    ");
    $stmt->execute([$avaliacao_id]);
    $avaliacao = $stmt->fetch();
    
    if (!$avaliacao) {
        showMessage('danger', 'Avaliação não encontrada.');
        header('Location: /avaliacao-scsaude/modules/avaliacoes/minhas.php');
        exit;
    }
    
    // Verificar permissão para visualizar esta avaliação
    $pode_visualizar = false;
    
    if (hasPermission(2)) {
        $pode_visualizar = true; // RH pode ver todas
    } elseif ($avaliacao['avaliador_id'] == $current_user['id']) {
        $pode_visualizar = true; // Avaliador pode ver suas avaliações
    } elseif ($avaliacao['avaliado_id'] == $current_user['id']) {
        $pode_visualizar = true; // Avaliado pode ver sua própria avaliação (se finalizada)
    }
    
    if (!$pode_visualizar) {
        showMessage('danger', 'Você não tem permissão para visualizar esta avaliação.');
        header('Location: /avaliacao-scsaude/dashboard.php');
        exit;
    }
    
    // Se o avaliado está tentando ver sua avaliação, verificar se está finalizada
    if ($avaliacao['avaliado_id'] == $current_user['id'] && !$avaliacao['finalizada']) {
        showMessage('info', 'Esta avaliação ainda não foi finalizada pelo seu avaliador.');
        header('Location: /avaliacao-scsaude/dashboard.php');
        exit;
    }
    
} catch (Exception $e) {
    error_log("Erro ao buscar avaliação: " . $e->getMessage());
    showMessage('danger', 'Erro ao carregar avaliação.');
    header('Location: /avaliacao-scsaude/modules/avaliacoes/minhas.php');
    exit;
}

// Buscar critérios e respostas
try {
    $stmt = $db->prepare("
        SELECT c.*, r.nota, r.observacao
        FROM criterios_avaliacao c
        LEFT JOIN avaliacoes_respostas r ON c.id = r.criterio_id AND r.avaliacao_id = ?
        WHERE c.ativo = 1
        ORDER BY c.ordem
    ");
    $stmt->execute([$avaliacao_id]);
    $criterios_respostas = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar critérios e respostas: " . $e->getMessage());
    $criterios_respostas = [];
}

// Calcular estatísticas
$total_criterios = count($criterios_respostas);
$criterios_com_nota = 0;
$soma_notas = 0;
$notas_por_categoria = [];

foreach ($criterios_respostas as $item) {
    if ($item['nota']) {
        $criterios_com_nota++;
        $soma_notas += $item['nota'];
        
        if (!isset($notas_por_categoria[$item['categoria']])) {
            $notas_por_categoria[$item['categoria']] = [];
        }
        $notas_por_categoria[$item['categoria']][] = $item['nota'];
    }
}

$media_geral = $criterios_com_nota > 0 ? round($soma_notas / $criterios_com_nota, 1) : 0;

// Calcular médias por categoria
$medias_categoria = [];
foreach ($notas_por_categoria as $categoria => $notas) {
    $medias_categoria[$categoria] = round(array_sum($notas) / count($notas), 1);
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-eye"></i> Visualizar Avaliação
                </h2>
                <p class="text-muted mb-0">
                    Avaliação de <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?> - 
                    <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?>
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
                
                <a href="/avaliacao-scsaude/modules/avaliacoes/imprimir.php?id=<?php echo $avaliacao_id; ?>" 
                   class="btn btn-sc-outline" target="_blank">
                    <i class="fas fa-print"></i> Imprimir
                </a>
                
                <?php if ($avaliacao['avaliador_id'] == $current_user['id'] && !$avaliacao['finalizada']): ?>
                    <a href="/avaliacao-scsaude/modules/avaliacoes/editar.php?id=<?php echo $avaliacao_id; ?>" 
                       class="btn btn-sc-primary">
                        <i class="fas fa-edit"></i> Continuar Edição
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Informações da Avaliação -->
        <div class="card card-sc mb-4">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-8">
                        <h5 class="mb-3">
                            <i class="fas fa-user-circle"></i> 
                            <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?>
                        </h5>
                        
                        <div class="row mb-3">
                            <div class="col-sm-6">
                                <p class="mb-1"><strong>Email:</strong> <?php echo htmlspecialchars($avaliacao['avaliado_email']); ?></p>
                                <p class="mb-1"><strong>Setor:</strong> <?php echo htmlspecialchars($avaliacao['setor_nome'] ?? 'N/A'); ?></p>
                                <p class="mb-0"><strong>Função:</strong> <?php echo htmlspecialchars($avaliacao['funcao_nome'] ?? 'N/A'); ?></p>
                            </div>
                            <div class="col-sm-6">
                                <p class="mb-1"><strong>Período:</strong> <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?></p>
                                <p class="mb-1"><strong>Vigência:</strong> <?php echo formatDateBR($avaliacao['data_inicio']) . ' a ' . formatDateBR($avaliacao['data_fim']); ?></p>
                                <p class="mb-0"><strong>Avaliador:</strong> <?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?></p>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-sm-6">
                                <p class="mb-1">
                                    <strong>Status:</strong> 
                                    <?php if ($avaliacao['finalizada']): ?>
                                        <span class="badge bg-success">Finalizada</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Em edição</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="col-sm-6">
                                <p class="mb-0">
                                    <strong>Data da Avaliação:</strong> <?php echo formatDateTimeBR($avaliacao['data_avaliacao']); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <!-- Estatísticas Rápidas -->
                        <div class="card h-100">
                            <div class="card-body text-center">
                                <h3 class="text-sc-blue mb-2"><?php echo $media_geral; ?></h3>
                                <p class="mb-2">Média Geral</p>
                                
                                <div class="mb-2">
                                    <small class="text-muted">
                                        <?php echo $criterios_com_nota; ?>/<?php echo $total_criterios; ?> critérios avaliados
                                    </small>
                                </div>
                                
                                <div class="progress mb-2" style="height: 8px;">
                                    <div class="progress-bar bg-sc-blue" role="progressbar" 
                                         style="width: <?php echo $total_criterios > 0 ? ($criterios_com_nota / $total_criterios) * 100 : 0; ?>%">
                                    </div>
                                </div>
                                
                                <small class="text-muted">
                                    <?php 
                                    if ($media_geral >= 8) echo 'Desempenho Excelente';
                                    elseif ($media_geral >= 7) echo 'Bom Desempenho';
                                    elseif ($media_geral >= 6) echo 'Desempenho Regular';
                                    elseif ($media_geral > 0) echo 'Necessita Melhoria';
                                    else echo 'Não Avaliado';
                                    ?>
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Médias por Categoria -->
        <?php if (!empty($medias_categoria)): ?>
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-chart-bar"></i> Desempenho por Categoria
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($medias_categoria as $categoria => $media): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="text-center">
                                <h4 class="<?php 
                                    echo $media >= 8 ? 'text-success' : 
                                        ($media >= 6 ? 'text-warning' : 'text-danger'); 
                                ?>"><?php echo $media; ?></h4>
                                <p class="mb-0"><?php echo htmlspecialchars($categoria); ?></p>
                                <div class="progress mt-2" style="height: 6px;">
                                    <div class="progress-bar <?php 
                                        echo $media >= 8 ? 'bg-success' : 
                                            ($media >= 6 ? 'bg-warning' : 'bg-danger'); 
                                    ?>" style="width: <?php echo $media * 10; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Detalhes da Avaliação -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-list-check"></i> Critérios de Avaliação
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($criterios_respostas)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-exclamation-triangle fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum critério encontrado</h5>
                    </div>
                <?php else: ?>
                    <?php 
                    $categoria_atual = '';
                    foreach ($criterios_respostas as $item): 
                        if ($categoria_atual !== $item['categoria']):
                            if ($categoria_atual !== ''): ?>
                                </div> <!-- Fim da categoria anterior -->
                            <?php endif; ?>
                            <h6 class="text-sc-blue mt-4 mb-3">
                                <i class="fas fa-tag"></i> <?php echo htmlspecialchars($item['categoria']); ?>
                                <?php if (isset($medias_categoria[$item['categoria']])): ?>
                                    <span class="badge bg-primary ms-2"><?php echo $medias_categoria[$item['categoria']]; ?></span>
                                <?php endif; ?>
                            </h6>
                            <div class="categoria-grupo">
                            <?php $categoria_atual = $item['categoria']; ?>
                        <?php endif; ?>
                        
                        <div class="card mb-3 <?php echo $item['nota'] ? 'border-success' : ($item['observacao'] ? 'border-warning' : 'border-light'); ?>">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h6 class="mb-2">
                                            <?php echo htmlspecialchars($item['categoria'] . ' ' . $item['numero']); ?>
                                        </h6>
                                        <p class="mb-0 text-muted"><?php echo htmlspecialchars($item['pergunta']); ?></p>
                                    </div>
                                    
                                    <div class="col-md-4 text-md-end">
                                        <?php if ($item['nota']): ?>
                                            <div class="mb-2">
                                                <span class="h4 <?php 
                                                    echo $item['nota'] >= 8 ? 'text-success' : 
                                                        ($item['nota'] >= 6 ? 'text-warning' : 'text-danger'); 
                                                ?>"><?php echo $item['nota']; ?></span>
                                                <small class="text-muted">/10</small>
                                            </div>
                                            
                                            <div class="progress" style="height: 8px;">
                                                <div class="progress-bar <?php 
                                                    echo $item['nota'] >= 8 ? 'bg-success' : 
                                                        ($item['nota'] >= 6 ? 'bg-warning' : 'bg-danger'); 
                                                ?>" style="width: <?php echo $item['nota'] * 10; ?>%"></div>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Sem nota</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($item['observacao']): ?>
                                    <hr class="my-3">
                                    <div class="alert alert-light mb-0">
                                        <h6 class="mb-2">
                                            <i class="fas fa-comment text-muted"></i> Observações:
                                        </h6>
                                        <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['observacao'])); ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                    <?php endforeach; ?>
                    </div> <!-- Fim da última categoria -->
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Observações Gerais -->
        <?php if ($avaliacao['observacoes_gerais']): ?>
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-comments"></i> Observações Gerais
                </h5>
            </div>
            <div class="card-body">
                <div class="alert alert-sc-info">
                    <?php echo nl2br(htmlspecialchars($avaliacao['observacoes_gerais'])); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Informações de Auditoria -->
        <div class="card card-sc">
            <div class="card-body">
                <div class="row text-muted small">
                    <div class="col-md-6">
                        <p class="mb-1">
                            <i class="fas fa-calendar-plus"></i> 
                            <strong>Criada em:</strong> <?php echo formatDateTimeBR($avaliacao['created_at']); ?>
                        </p>
                        <p class="mb-0">
                            <i class="fas fa-calendar-check"></i> 
                            <strong>Última atualização:</strong> <?php echo formatDateTimeBR($avaliacao['updated_at']); ?>
                        </p>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <p class="mb-1">
                            <i class="fas fa-user"></i> 
                            <strong>Avaliador:</strong> <?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?>
                        </p>
                        <p class="mb-0">
                            <i class="fas fa-hashtag"></i> 
                            <strong>ID da Avaliação:</strong> #<?php echo $avaliacao['id']; ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.categoria-grupo .card {
    transition: all 0.2s ease;
}

.categoria-grupo .card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.progress {
    border-radius: 10px;
}

.progress-bar {
    border-radius: 10px;
}
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
