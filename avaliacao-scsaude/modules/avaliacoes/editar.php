<?php
$page_title = 'Editar Avaliação';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Obter ID da avaliação
$avaliacao_id = (int)($_GET['id'] ?? 0);
$colaborador_id = (int)($_GET['colaborador'] ?? 0);
$periodo_id = (int)($_GET['periodo'] ?? 0);

// Se não tem ID da avaliação, tentar criar com colaborador e período
if ($avaliacao_id <= 0 && $colaborador_id > 0 && $periodo_id > 0) {
    try {
        // Verificar se já existe
        $stmt = $db->prepare("SELECT id FROM avaliacoes WHERE avaliado_id = ? AND periodo_id = ?");
        $stmt->execute([$colaborador_id, $periodo_id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            $avaliacao_id = $existing['id'];
        } else {
            // Criar nova avaliação
            $stmt = $db->prepare("
                INSERT INTO avaliacoes (avaliado_id, avaliador_id, periodo_id, finalizada) 
                VALUES (?, ?, ?, 0)
            ");
            $stmt->execute([$colaborador_id, $current_user['id'], $periodo_id]);
            $avaliacao_id = $db->lastInsertId();
            
            logAction('Avaliação criada', 'avaliacoes', $avaliacao_id);
        }
    } catch (Exception $e) {
        error_log("Erro ao criar/buscar avaliação: " . $e->getMessage());
        showMessage('danger', 'Erro ao acessar avaliação.');
        header('Location: /avaliacao-scsaude/modules/avaliacoes/nova.php');
        exit;
    }
}

if ($avaliacao_id <= 0) {
    showMessage('danger', 'Avaliação não encontrada.');
    header('Location: /avaliacao-scsaude/modules/avaliacoes/nova.php');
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
        header('Location: /avaliacao-scsaude/modules/avaliacoes/nova.php');
        exit;
    }
    
    // Verificar permissão para editar esta avaliação
    if ($avaliacao['avaliador_id'] != $current_user['id'] && !hasPermission(2)) {
        showMessage('danger', 'Você não tem permissão para editar esta avaliação.');
        header('Location: /avaliacao-scsaude/dashboard.php');
        exit;
    }
    
} catch (Exception $e) {
    error_log("Erro ao buscar avaliação: " . $e->getMessage());
    showMessage('danger', 'Erro ao carregar avaliação.');
    header('Location: /avaliacao-scsaude/modules/avaliacoes/nova.php');
    exit;
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'save_draft':
            case 'finalize':
                $observacoes_gerais = cleanInput($_POST['observacoes_gerais'] ?? '');
                $finalizar = ($action === 'finalize');
                
                try {
                    $db->beginTransaction();
                    
                    // Atualizar observações gerais da avaliação
                    $stmt = $db->prepare("
                        UPDATE avaliacoes 
                        SET observacoes_gerais = ?, finalizada = ?, updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$observacoes_gerais, $finalizar ? 1 : 0, $avaliacao_id]);
                    
                    // Processar respostas dos critérios
                    $criterios_salvos = 0;
                    foreach ($_POST as $key => $value) {
                        if (strpos($key, 'criterio_') === 0) {
                            $criterio_id = (int)str_replace('criterio_', '', $key);
                            $nota = !empty($value) ? (int)$value : null;
                            $observacao_key = "observacao_$criterio_id";
                            $observacao = cleanInput($_POST[$observacao_key] ?? '');
                            
                            // Validar se tem nota OU observação (se finalizando)
                            if ($finalizar && !$nota && empty($observacao)) {
                                throw new Exception("Todos os critérios devem ter nota ou observação para finalizar a avaliação.");
                            }
                            
                            // Salvar/atualizar resposta
                            $stmt = $db->prepare("
                                INSERT INTO avaliacoes_respostas (avaliacao_id, criterio_id, nota, observacao) 
                                VALUES (?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE nota = VALUES(nota), observacao = VALUES(observacao)
                            ");
                            $stmt->execute([$avaliacao_id, $criterio_id, $nota, $observacao]);
                            $criterios_salvos++;
                        }
                    }
                    
                    $db->commit();
                    
                    $status = $finalizar ? 'finalizada' : 'salva como rascunho';
                    logAction("Avaliação $status", 'avaliacoes', $avaliacao_id, null, 
                        ['criterios_salvos' => $criterios_salvos, 'finalizada' => $finalizar]);
                    
                    showMessage('success', "Avaliação $status com sucesso!");
                    
                    if ($finalizar) {
                        header("Location: /avaliacao-scsaude/modules/avaliacoes/visualizar.php?id=$avaliacao_id");
                        exit;
                    }
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    error_log("Erro ao salvar avaliação: " . $e->getMessage());
                    showMessage('danger', $e->getMessage());
                }
                break;
        }
    }
}

// Buscar critérios de avaliação
try {
    $stmt = $db->prepare("SELECT * FROM criterios_avaliacao WHERE ativo = 1 ORDER BY ordem");
    $stmt->execute();
    $criterios = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar critérios: " . $e->getMessage());
    $criterios = [];
}

// Buscar respostas existentes
$respostas = [];
try {
    $stmt = $db->prepare("SELECT * FROM avaliacoes_respostas WHERE avaliacao_id = ?");
    $stmt->execute([$avaliacao_id]);
    $respostas_array = $stmt->fetchAll();
    
    foreach ($respostas_array as $resposta) {
        $respostas[$resposta['criterio_id']] = $resposta;
    }
} catch (Exception $e) {
    error_log("Erro ao buscar respostas: " . $e->getMessage());
}

$page_scripts = ['/avaliacao-scsaude/assets/js/avaliacao.js'];
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-clipboard-check"></i> 
                    <?php echo $avaliacao['finalizada'] ? 'Visualizar Avaliação' : 'Preencher Avaliação'; ?>
                </h2>
                <p class="text-muted mb-0">
                    <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?> - 
                    <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?>
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/avaliacoes/nova.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
                
                <?php if ($avaliacao['finalizada']): ?>
                    <a href="/avaliacao-scsaude/modules/avaliacoes/imprimir.php?id=<?php echo $avaliacao_id; ?>" 
                       class="btn btn-sc-outline" target="_blank">
                        <i class="fas fa-print"></i> Imprimir
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Status da Avaliação -->
        <div class="card card-sc mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h5 class="mb-2">
                            <i class="fas fa-user-circle"></i> 
                            <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?>
                        </h5>
                        <p class="mb-1">
                            <strong>Setor:</strong> <?php echo htmlspecialchars($avaliacao['setor_nome'] ?? 'N/A'); ?> |
                            <strong>Função:</strong> <?php echo htmlspecialchars($avaliacao['funcao_nome'] ?? 'N/A'); ?>
                        </p>
                        <p class="mb-1">
                            <strong>Período:</strong> <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?>
                            (<?php echo formatDateBR($avaliacao['data_inicio']) . ' a ' . formatDateBR($avaliacao['data_fim']); ?>)
                        </p>
                        <p class="mb-0">
                            <strong>Avaliador:</strong> <?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="mb-2">
                            <?php if ($avaliacao['finalizada']): ?>
                                <span class="badge bg-success fs-6">
                                    <i class="fas fa-check-circle"></i> Finalizada
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning fs-6">
                                    <i class="fas fa-edit"></i> Em edição
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-2">
                            <small class="text-muted">
                                <i class="fas fa-clock"></i> Última atualização:<br>
                                <?php echo formatDateTimeBR($avaliacao['updated_at']); ?>
                            </small>
                        </div>
                        
                        <div>
                            <span class="text-muted">Média atual:</span>
                            <span class="h4" id="media-notas">0.0</span>
                        </div>
                        
                        <div id="last-saved" class="text-success small" style="display: none;"></div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Formulário de Avaliação -->
        <form method="POST" id="avaliacaoForm" data-evaluation-id="<?php echo $avaliacao_id; ?>" class="avaliacao-form">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            <input type="hidden" name="action" id="form_action" value="save_draft">
            
            <!-- Critérios de Avaliação -->
            <div class="card card-sc mb-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-list-check"></i> Critérios de Avaliação
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($criterios)): ?>
                        <div class="alert alert-sc-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Nenhum critério de avaliação configurado. Entre em contato com a TI.
                        </div>
                    <?php else: ?>
                        <?php 
                        $categoria_atual = '';
                        foreach ($criterios as $index => $criterio): 
                            if ($categoria_atual !== $criterio['categoria']):
                                if ($categoria_atual !== ''): ?>
                                    </div> <!-- Fim da categoria anterior -->
                                <?php endif; ?>
                                <h6 class="text-sc-blue mt-3 mb-3">
                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($criterio['categoria']); ?>
                                </h6>
                                <div class="categoria-grupo">
                                <?php $categoria_atual = $criterio['categoria']; ?>
                            <?php endif; ?>
                            
                            <?php $resposta = $respostas[$criterio['id']] ?? null; ?>
                            
                            <div class="criterio-item">
                                <div class="criterio-header">
                                    <?php echo htmlspecialchars($criterio['categoria'] . ' ' . $criterio['numero']); ?>
                                </div>
                                
                                <div class="criterio-pergunta">
                                    <?php echo htmlspecialchars($criterio['pergunta']); ?>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label for="criterio_<?php echo $criterio['id']; ?>" class="form-label-sc">
                                            <i class="fas fa-star"></i> Nota (1-10)
                                        </label>
                                        <input type="number" 
                                               class="form-control form-control-sc nota-input" 
                                               id="criterio_<?php echo $criterio['id']; ?>" 
                                               name="criterio_<?php echo $criterio['id']; ?>"
                                               min="1" max="10" 
                                               value="<?php echo $resposta['nota'] ?? ''; ?>"
                                               placeholder="1-10"
                                               <?php echo $avaliacao['finalizada'] ? 'readonly' : ''; ?>>
                                        <small class="form-text text-muted">
                                            Deixe em branco se não atingir nota mínima
                                        </small>
                                    </div>
                                    
                                    <div class="col-md-9 mb-3">
                                        <label for="observacao_<?php echo $criterio['id']; ?>" class="form-label-sc">
                                            <i class="fas fa-comment"></i> Observações
                                        </label>
                                        <textarea class="form-control form-control-sc observacao-input" 
                                                  id="observacao_<?php echo $criterio['id']; ?>" 
                                                  name="observacao_<?php echo $criterio['id']; ?>"
                                                  rows="3" 
                                                  placeholder="Justificativa quando não há nota ou observações adicionais..."
                                                  <?php echo $avaliacao['finalizada'] ? 'readonly' : ''; ?>><?php echo htmlspecialchars($resposta['observacao'] ?? ''); ?></textarea>
                                        <small class="form-text text-muted">
                                            Obrigatório quando não há nota atribuída
                                        </small>
                                    </div>
                                </div>
                            </div>
                            
                        <?php endforeach; ?>
                        </div> <!-- Fim da última categoria -->
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Observações Gerais -->
            <div class="card card-sc mb-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-comments"></i> Observações Gerais
                    </h5>
                </div>
                <div class="card-body">
                    <textarea class="form-control form-control-sc" 
                              id="observacoes_gerais" 
                              name="observacoes_gerais"
                              rows="5" 
                              placeholder="Observações gerais sobre o desempenho do colaborador no período avaliado..."
                              <?php echo $avaliacao['finalizada'] ? 'readonly' : ''; ?>><?php echo htmlspecialchars($avaliacao['observacoes_gerais'] ?? ''); ?></textarea>
                    <small class="form-text text-muted">
                        Campo opcional para comentários adicionais sobre a avaliação
                    </small>
                </div>
            </div>
            
            <!-- Botões de Ação -->
            <?php if (!$avaliacao['finalizada']): ?>
            <div class="card card-sc">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1">Ações da Avaliação</h6>
                            <small class="text-muted">
                                Salve como rascunho para continuar depois ou finalize para concluir a avaliação
                            </small>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-outline-primary" onclick="$('#form_action').val('save_draft')">
                                <i class="fas fa-save"></i> Salvar Rascunho
                            </button>
                            
                            <button type="submit" class="btn btn-sc-primary" onclick="$('#form_action').val('finalize')" id="finalize-btn">
                                <i class="fas fa-check-circle"></i> Finalizar Avaliação
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if (!$avaliacao['finalizada']): ?>
<script>
$(document).ready(function() {
    // Calcular média inicial
    AvaliacaoModule.calculateAverage();
    
    // Confirmação antes de finalizar
    $('#finalize-btn').on('click', function(e) {
        e.preventDefault();
        
        if (!AvaliacaoModule.validateEvaluationForm()) {
            return false;
        }
        
        if (confirm('Tem certeza que deseja finalizar esta avaliação? Após finalizada, não será possível editá-la.')) {
            $('#form_action').val('finalize');
            $('#avaliacaoForm').submit();
        }
    });
    
    // Salvar automaticamente a cada 2 minutos
    setInterval(function() {
        if (!$('#avaliacaoForm').data('submitting')) {
            // Salvar via AJAX sem recarregar a página
            $.post(window.location.href, $('#avaliacaoForm').serialize() + '&action=save_draft', function(response) {
                $('#last-saved').text('Salvo automaticamente em ' + new Date().toLocaleTimeString()).show().fadeOut(3000);
            });
        }
    }, 120000); // 2 minutos
    
    // Avisar se tentar sair com alterações não salvas
    let formChanged = false;
    $('#avaliacaoForm input, #avaliacaoForm textarea').on('change', function() {
        formChanged = true;
    });
    
    $('#avaliacaoForm').on('submit', function() {
        formChanged = false;
        $(this).data('submitting', true);
    });
    
    $(window).on('beforeunload', function(e) {
        if (formChanged) {
            return 'Você tem alterações não salvas. Tem certeza que deseja sair?';
        }
    });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
