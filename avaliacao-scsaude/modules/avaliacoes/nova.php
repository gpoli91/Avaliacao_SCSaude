<?php
$page_title = 'Nova Avaliação';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Verificar se pode realizar avaliações
$colaboradores_para_avaliar = getCollaboratorsToEvaluate($current_user['id']);
if (empty($colaboradores_para_avaliar) && !hasPermission(2)) {
    showMessage('info', 'Você não possui colaboradores para avaliar no momento.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$colaborador_selecionado = null;
$periodo_selecionado = null;
$avaliacao_existente = null;

// Parâmetros da URL
$colaborador_id = (int)($_GET['colaborador'] ?? 0);
$periodo_id = (int)($_GET['periodo'] ?? 0);

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'start_evaluation':
                $colaborador_id = (int)($_POST['colaborador_id'] ?? 0);
                $periodo_id = (int)($_POST['periodo_id'] ?? 0);
                
                if ($colaborador_id <= 0 || $periodo_id <= 0) {
                    showMessage('danger', 'Colaborador e período são obrigatórios.');
                } else {
                    // Verificar se o colaborador pode ser avaliado pelo usuário atual
                    $pode_avaliar = false;
                    if (hasPermission(2)) {
                        $pode_avaliar = true; // RH pode avaliar qualquer um
                    } else {
                        foreach ($colaboradores_para_avaliar as $colab) {
                            if ($colab['id'] == $colaborador_id) {
                                $pode_avaliar = true;
                                break;
                            }
                        }
                    }
                    
                    if (!$pode_avaliar) {
                        showMessage('danger', 'Você não tem permissão para avaliar este colaborador.');
                    } else {
                        // Verificar se já existe avaliação
                        if (evaluationExists($colaborador_id, $periodo_id)) {
                            showMessage('info', 'Já existe uma avaliação para este colaborador neste período. Redirecionando para edição...');
                            header("Location: /avaliacao-scsaude/modules/avaliacoes/editar.php?colaborador=$colaborador_id&periodo=$periodo_id");
                            exit;
                        } else {
                            // Criar nova avaliação
                            try {
                                $stmt = $db->prepare("
                                    INSERT INTO avaliacoes (avaliado_id, avaliador_id, periodo_id, finalizada) 
                                    VALUES (?, ?, ?, 0)
                                ");
                                $stmt->execute([$colaborador_id, $current_user['id'], $periodo_id]);
                                $avaliacao_id = $db->lastInsertId();
                                
                                logAction('Nova avaliação iniciada', 'avaliacoes', $avaliacao_id, null, 
                                    compact('colaborador_id', 'periodo_id'));
                                
                                showMessage('success', 'Avaliação iniciada com sucesso!');
                                header("Location: /avaliacao-scsaude/modules/avaliacoes/editar.php?id=$avaliacao_id");
                                exit;
                            } catch (Exception $e) {
                                error_log("Erro ao criar avaliação: " . $e->getMessage());
                                showMessage('danger', 'Erro ao iniciar avaliação.');
                            }
                        }
                    }
                }
                break;
        }
    }
}

// Buscar dados necessários
try {
    // Períodos ativos
    $periodos_ativos = getActivePeriods();
    
    // Se um colaborador foi especificado na URL, buscar seus dados
    if ($colaborador_id > 0) {
        $stmt = $db->prepare("
            SELECT u.*, s.nome as setor_nome, f.nome as funcao_nome 
            FROM usuarios u 
            LEFT JOIN setores s ON u.setor_id = s.id 
            LEFT JOIN funcoes f ON u.funcao_id = f.id 
            WHERE u.id = ? AND u.ativo = 1
        ");
        $stmt->execute([$colaborador_id]);
        $colaborador_selecionado = $stmt->fetch();
    }
    
    // Se um período foi especificado na URL
    if ($periodo_id > 0) {
        $stmt = $db->prepare("SELECT * FROM periodos_avaliacao WHERE id = ? AND ativo = 1");
        $stmt->execute([$periodo_id]);
        $periodo_selecionado = $stmt->fetch();
    }
    
} catch (Exception $e) {
    error_log("Erro ao buscar dados: " . $e->getMessage());
    showMessage('danger', 'Erro ao carregar dados.');
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-clipboard-check"></i> Nova Avaliação
                </h2>
                <p class="text-muted mb-0">Selecione o colaborador e período para iniciar uma nova avaliação</p>
            </div>
            <a href="/avaliacao-scsaude/modules/avaliacoes/minhas.php" class="btn btn-sc-outline">
                <i class="fas fa-list"></i> Minhas Avaliações
            </a>
        </div>
        
        <!-- Instruções -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-info-circle"></i> Instruções para Avaliação
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="text-sc-blue">Antes de começar:</h6>
                        <ul class="mb-0">
                            <li>A avaliação deve ser feita na presença do colaborador</li>
                            <li>Preferencialmente em reunião privada</li>
                            <li>Garanta que o colaborador tenha conhecimento do processo</li>
                            <li>Permita que o colaborador faça sua autoavaliação</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-sc-blue">Procedimentos:</h6>
                        <ul class="mb-0">
                            <li>Atribua nota de 1 a 10 para cada critério</li>
                            <li>Se não atingir nota mínima, deixe em branco e justifique</li>
                            <li>Avalie apenas o período em que esteve ativo</li>
                            <li>Em caso de afastamento, registre nas observações</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Formulário de Seleção -->
        <div class="card card-sc">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-search"></i> Selecionar Colaborador e Período
                </h5>
            </div>
            <div class="card-body">
                <form method="POST" class="needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="action" value="start_evaluation">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="colaborador_id" class="form-label-sc">
                                <i class="fas fa-user"></i> Colaborador a ser Avaliado *
                            </label>
                            <select class="form-select form-control-sc" id="colaborador_id" name="colaborador_id" required onchange="checkExistingEvaluation()">
                                <option value="">Selecione o colaborador</option>
                                
                                <?php if (hasPermission(2)): ?>
                                    <!-- RH pode avaliar qualquer colaborador ativo -->
                                    <?php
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
                                        $todos_colaboradores = $stmt->fetchAll();
                                        
                                        foreach ($todos_colaboradores as $colaborador):
                                    ?>
                                        <option value="<?php echo $colaborador['id']; ?>" 
                                                <?php echo $colaborador_id == $colaborador['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($colaborador['nome'] . ' - ' . ($colaborador['setor_nome'] ?? 'N/A')); ?>
                                        </option>
                                    <?php 
                                        endforeach;
                                    } catch (Exception $e) {
                                        error_log("Erro ao buscar todos colaboradores: " . $e->getMessage());
                                    }
                                    ?>
                                <?php else: ?>
                                    <!-- Usuários normais só podem avaliar seus subordinados -->
                                    <?php foreach ($colaboradores_para_avaliar as $colaborador): ?>
                                        <option value="<?php echo $colaborador['id']; ?>" 
                                                <?php echo $colaborador_id == $colaborador['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($colaborador['nome'] . ' - ' . $colaborador['funcao_nome']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione o colaborador.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="periodo_id" class="form-label-sc">
                                <i class="fas fa-calendar-alt"></i> Período de Avaliação *
                            </label>
                            <select class="form-select form-control-sc" id="periodo_id" name="periodo_id" required onchange="checkExistingEvaluation()">
                                <option value="">Selecione o período</option>
                                <?php foreach ($periodos_ativos as $periodo): ?>
                                    <option value="<?php echo $periodo['id']; ?>" 
                                            <?php echo $periodo_id == $periodo['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($periodo['nome']); ?>
                                        <small>(<?php echo formatDateBR($periodo['data_inicio']) . ' a ' . formatDateBR($periodo['data_fim']); ?>)</small>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione o período.
                            </div>
                        </div>
                    </div>
                    
                    <!-- Área de informações do colaborador selecionado -->
                    <div id="colaborador-info" class="mb-3" style="display: none;">
                        <div class="alert alert-sc-info">
                            <h6 class="mb-2">
                                <i class="fas fa-user-circle"></i> Informações do Colaborador
                            </h6>
                            <div id="colaborador-details"></div>
                        </div>
                    </div>
                    
                    <!-- Área de aviso se avaliação já existe -->
                    <div id="evaluation-exists" class="mb-3" style="display: none;">
                        <div class="alert alert-sc-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Avaliação já existe!</strong> 
                            Já existe uma avaliação para este colaborador neste período.
                            <a href="#" id="edit-existing-link" class="btn btn-sm btn-warning ms-2">
                                <i class="fas fa-edit"></i> Editar Avaliação Existente
                            </a>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <button type="button" class="btn btn-secondary" onclick="window.history.back()">
                            <i class="fas fa-arrow-left"></i> Voltar
                        </button>
                        <button type="submit" class="btn btn-sc-primary" id="start-btn">
                            <i class="fas fa-play"></i> Iniciar Avaliação
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Colaboradores Pendentes -->
        <?php if (!empty($colaboradores_para_avaliar)): ?>
        <div class="card card-sc mt-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-clock"></i> Colaboradores Pendentes de Avaliação
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($colaboradores_para_avaliar as $colaborador): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h6 class="card-title"><?php echo htmlspecialchars($colaborador['nome']); ?></h6>
                                    <p class="card-text text-muted mb-2">
                                        <small>
                                            <?php echo htmlspecialchars($colaborador['funcao_nome']); ?><br>
                                            <?php echo htmlspecialchars($colaborador['setor_nome']); ?>
                                        </small>
                                    </p>
                                    
                                    <!-- Verificar avaliações pendentes para este colaborador -->
                                    <?php
                                    $avaliacoes_pendentes = 0;
                                    foreach ($periodos_ativos as $periodo) {
                                        if (!evaluationExists($colaborador['id'], $periodo['id'])) {
                                            $avaliacoes_pendentes++;
                                        }
                                    }
                                    ?>
                                    
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <?php echo $avaliacoes_pendentes; ?> período(s) pendente(s)
                                        </small>
                                        <a href="?colaborador=<?php echo $colaborador['id']; ?>" 
                                           class="btn btn-sm btn-sc-primary">
                                            <i class="fas fa-clipboard-check"></i> Avaliar
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function checkExistingEvaluation() {
    const colaboradorId = document.getElementById('colaborador_id').value;
    const periodoId = document.getElementById('periodo_id').value;
    
    if (colaboradorId && periodoId) {
        // Verificar se avaliação já existe via AJAX
        SCAvaliacaoApp.ajax({
            url: '/avaliacao-scsaude/modules/avaliacoes/check_existing.php',
            data: {
                colaborador_id: colaboradorId,
                periodo_id: periodoId
            },
            showLoading: false,
            success: function(response) {
                if (response.exists) {
                    $('#evaluation-exists').show();
                    $('#edit-existing-link').attr('href', `/avaliacao-scsaude/modules/avaliacoes/editar.php?id=${response.avaliacao_id}`);
                    $('#start-btn').text('Editar Avaliação Existente').prepend('<i class="fas fa-edit"></i> ');
                } else {
                    $('#evaluation-exists').hide();
                    $('#start-btn').html('<i class="fas fa-play"></i> Iniciar Avaliação');
                }
                
                // Mostrar informações do colaborador
                if (response.colaborador) {
                    $('#colaborador-details').html(`
                        <div class="row">
                            <div class="col-md-6">
                                <strong>Nome:</strong> ${response.colaborador.nome}<br>
                                <strong>Email:</strong> ${response.colaborador.email}
                            </div>
                            <div class="col-md-6">
                                <strong>Setor:</strong> ${response.colaborador.setor_nome || 'N/A'}<br>
                                <strong>Função:</strong> ${response.colaborador.funcao_nome || 'N/A'}
                            </div>
                        </div>
                    `);
                    $('#colaborador-info').show();
                } else {
                    $('#colaborador-info').hide();
                }
            },
            error: function() {
                $('#evaluation-exists').hide();
                $('#colaborador-info').hide();
            }
        });
    } else {
        $('#evaluation-exists').hide();
        $('#colaborador-info').hide();
        $('#start-btn').html('<i class="fas fa-play"></i> Iniciar Avaliação');
    }
}

$(document).ready(function() {
    // Verificar ao carregar a página se há parâmetros pré-selecionados
    checkExistingEvaluation();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
