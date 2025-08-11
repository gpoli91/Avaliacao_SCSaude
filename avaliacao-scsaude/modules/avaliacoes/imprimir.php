<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$current_user = getCurrentUser();

// Obter ID da avaliação
$avaliacao_id = (int)($_GET['id'] ?? 0);

if ($avaliacao_id <= 0) {
    die('Avaliação não encontrada.');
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
        die('Avaliação não encontrada.');
    }
    
    // Verificar permissão para visualizar esta avaliação
    $pode_visualizar = false;
    
    if (hasPermission(2)) {
        $pode_visualizar = true; // RH pode ver todas
    } elseif ($avaliacao['avaliador_id'] == $current_user['id']) {
        $pode_visualizar = true; // Avaliador pode ver suas avaliações
    } elseif ($avaliacao['avaliado_id'] == $current_user['id'] && $avaliacao['finalizada']) {
        $pode_visualizar = true; // Avaliado pode ver sua própria avaliação finalizada
    }
    
    if (!$pode_visualizar) {
        die('Você não tem permissão para visualizar esta avaliação.');
    }
    
} catch (Exception $e) {
    error_log("Erro ao buscar avaliação para impressão: " . $e->getMessage());
    die('Erro ao carregar avaliação.');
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
    error_log("Erro ao buscar critérios para impressão: " . $e->getMessage());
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

// Registrar log de impressão
logAction('Avaliação impressa', 'avaliacoes', $avaliacao_id);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avaliação - <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?> - <?php echo htmlspecialchars($avaliacao['periodo_nome']); ?></title>
    
    <!-- Bootstrap 5 CSS para impressão -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        /* Estilos específicos para impressão */
        @page {
            margin: 1cm;
            size: A4 portrait;
        }
        
        @media print {
            .no-print {
                display: none !important;
            }
            
            .page-break {
                page-break-before: always;
            }
            
            .avoid-break {
                page-break-inside: avoid;
            }
            
            body {
                font-size: 12px;
                color: #000;
            }
            
            .table th {
                background-color: #f8f9fa !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .badge {
                border: 1px solid #000;
                color: #000 !important;
                background-color: transparent !important;
            }
            
            .progress {
                background-color: #e9ecef !important;
                border: 1px solid #000;
            }
            
            .progress-bar {
                background-color: #000 !important;
            }
        }
        
        /* Estilos gerais */
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.4;
        }
        
        .header-print {
            border-bottom: 3px solid #005BBB;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
        }
        
        .logo-print {
            max-height: 60px;
        }
        
        .empresa-info {
            color: #005BBB;
            font-weight: 600;
        }
        
        .criterio-box {
            border: 1px solid #ddd;
            border-radius: 5px;
            margin-bottom: 1rem;
            padding: 1rem;
            background-color: #f8f9fa;
        }
        
        .nota-display {
            font-size: 1.5rem;
            font-weight: bold;
            text-align: center;
            padding: 0.5rem;
            border: 2px solid #000;
            border-radius: 5px;
            min-width: 60px;
        }
        
        .nota-excelente { color: #28a745; border-color: #28a745; }
        .nota-boa { color: #ffc107; border-color: #ffc107; }
        .nota-ruim { color: #dc3545; border-color: #dc3545; }
        
        .assinatura-box {
            border: 1px solid #000;
            height: 80px;
            margin-top: 2rem;
        }
        
        .footer-print {
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 1px solid #ddd;
            font-size: 10px;
            color: #666;
        }
        
        .criterio-header {
            background-color: #005BBB;
            color: white;
            padding: 0.5rem;
            margin: -1rem -1rem 1rem -1rem;
            border-radius: 5px 5px 0 0;
            font-weight: 600;
        }
        
        .observacao-box {
            background-color: #fff;
            border: 1px solid #ddd;
            border-radius: 3px;
            padding: 0.75rem;
            margin-top: 0.5rem;
            min-height: 60px;
        }
    </style>
</head>
<body>
    <!-- Botões de controle (não impressos) -->
    <div class="no-print fixed-top bg-white shadow-sm p-2">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <button onclick="window.print()" class="btn btn-primary btn-sm">
                        <i class="fas fa-print"></i> Imprimir
                    </button>
                    <button onclick="window.close()" class="btn btn-secondary btn-sm">
                        <i class="fas fa-times"></i> Fechar
                    </button>
                </div>
                <div>
                    <small class="text-muted">Visualização de Impressão</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Espaçamento para os botões fixos -->
    <div class="no-print" style="height: 60px;"></div>
    
    <!-- Cabeçalho da Empresa -->
    <div class="header-print">
        <div class="row align-items-center">
            <div class="col-3">
                <!-- Aqui ficaria o logo da empresa -->
                <div class="bg-light border rounded d-flex align-items-center justify-content-center" style="height: 60px;">
                    <strong class="text-muted">LOGO SC SAÚDE</strong>
                </div>
            </div>
            <div class="col-6 text-center">
                <h3 class="mb-1 empresa-info">SC SAÚDE - PLANO DE SAÚDE</h3>
                <h5 class="mb-0">AVALIAÇÃO TRIMESTRAL DE DESEMPENHO</h5>
            </div>
            <div class="col-3 text-end">
                <small>
                    <strong>Data de Impressão:</strong><br>
                    <?php echo date('d/m/Y H:i'); ?>
                </small>
            </div>
        </div>
    </div>
    
    <!-- Informações da Avaliação -->
    <div class="row mb-4 avoid-break">
        <div class="col-12">
            <table class="table table-bordered">
                <tbody>
                    <tr>
                        <td class="bg-light" style="width: 20%;"><strong>Colaborador:</strong></td>
                        <td style="width: 30%;"><?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?></td>
                        <td class="bg-light" style="width: 20%;"><strong>Período:</strong></td>
                        <td style="width: 30%;"><?php echo htmlspecialchars($avaliacao['periodo_nome']); ?></td>
                    </tr>
                    <tr>
                        <td class="bg-light"><strong>Setor:</strong></td>
                        <td><?php echo htmlspecialchars($avaliacao['setor_nome'] ?? 'N/A'); ?></td>
                        <td class="bg-light"><strong>Vigência:</strong></td>
                        <td><?php echo formatDateBR($avaliacao['data_inicio']) . ' a ' . formatDateBR($avaliacao['data_fim']); ?></td>
                    </tr>
                    <tr>
                        <td class="bg-light"><strong>Função:</strong></td>
                        <td><?php echo htmlspecialchars($avaliacao['funcao_nome'] ?? 'N/A'); ?></td>
                        <td class="bg-light"><strong>Avaliador:</strong></td>
                        <td><?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?></td>
                    </tr>
                    <tr>
                        <td class="bg-light"><strong>Email:</strong></td>
                        <td><?php echo htmlspecialchars($avaliacao['avaliado_email']); ?></td>
                        <td class="bg-light"><strong>Data Avaliação:</strong></td>
                        <td><?php echo formatDateTimeBR($avaliacao['data_avaliacao']); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Resumo da Avaliação -->
    <div class="row mb-4 avoid-break">
        <div class="col-6">
            <div class="card">
                <div class="card-body text-center">
                    <h2 class="<?php 
                        echo $media_geral >= 8 ? 'nota-excelente' : 
                            ($media_geral >= 6 ? 'nota-boa' : 'nota-ruim'); 
                    ?>"><?php echo $media_geral; ?></h2>
                    <p class="mb-0"><strong>Média Geral</strong></p>
                    <small class="text-muted">
                        <?php echo $criterios_com_nota; ?>/<?php echo $total_criterios; ?> critérios avaliados
                    </small>
                </div>
            </div>
        </div>
        <div class="col-6">
            <div class="card">
                <div class="card-body">
                    <h6 class="mb-3">Médias por Categoria:</h6>
                    <?php foreach ($medias_categoria as $categoria => $media): ?>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <small><?php echo htmlspecialchars($categoria); ?>:</small>
                            <span class="badge <?php 
                                echo $media >= 8 ? 'text-success' : 
                                    ($media >= 6 ? 'text-warning' : 'text-danger'); 
                            ?>"><?php echo $media; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Instruções de Preenchimento -->
    <div class="avoid-break mb-4">
        <h5 class="text-primary mb-3">Instruções para Preenchimento</h5>
        <div class="row">
            <div class="col-6">
                <ul class="small">
                    <li>Os itens devem ser discutidos na presença do colaborador</li>
                    <li>Preferencialmente em reunião privada</li>
                    <li>Garanta que o colaborador tenha conhecimento do parecer</li>
                    <li>Permita que o colaborador realize sua autoavaliação</li>
                </ul>
            </div>
            <div class="col-6">
                <ul class="small">
                    <li>Atribua nota de 1 a 10 pontos para cada item</li>
                    <li>Caso não atinja nota mínima, justifique nas observações</li>
                    <li>Avalie apenas o período em que esteve em atividade</li>
                    <li>Em casos de afastamento, registre nas observações</li>
                </ul>
            </div>
        </div>
    </div>
    
    <!-- Critérios de Avaliação -->
    <h5 class="text-primary mb-3">Critérios de Avaliação</h5>
    
    <?php 
    $categoria_atual = '';
    $criterio_count = 0;
    
    foreach ($criterios_respostas as $index => $item): 
        // Quebra de página a cada 3 critérios para evitar cortes
        if ($criterio_count > 0 && $criterio_count % 3 == 0) {
            echo '<div class="page-break"></div>';
        }
        
        if ($categoria_atual !== $item['categoria']):
            if ($categoria_atual !== ''): ?>
                <div style="margin-bottom: 2rem;"></div>
            <?php endif; ?>
            <h6 class="text-secondary mt-4 mb-3 avoid-break">
                <?php echo htmlspecialchars($item['categoria']); ?>
                <?php if (isset($medias_categoria[$item['categoria']])): ?>
                    - Média: <?php echo $medias_categoria[$item['categoria']]; ?>
                <?php endif; ?>
            </h6>
            <?php $categoria_atual = $item['categoria']; ?>
        <?php endif; ?>
        
        <div class="criterio-box avoid-break">
            <div class="criterio-header">
                <?php echo htmlspecialchars($item['categoria'] . ' ' . $item['numero']); ?>
            </div>
            
            <div class="row">
                <div class="col-9">
                    <p class="mb-3"><strong>Pergunta:</strong></p>
                    <p><?php echo htmlspecialchars($item['pergunta']); ?></p>
                </div>
                <div class="col-3 text-center">
                    <p class="mb-2"><strong>Nota:</strong></p>
                    <div class="nota-display <?php 
                        if ($item['nota']) {
                            echo $item['nota'] >= 8 ? 'nota-excelente' : 
                                ($item['nota'] >= 6 ? 'nota-boa' : 'nota-ruim');
                        }
                    ?>">
                        <?php echo $item['nota'] ?? '-'; ?>
                    </div>
                </div>
            </div>
            
            <div class="row mt-3">
                <div class="col-12">
                    <p class="mb-2"><strong>Observações:</strong></p>
                    <div class="observacao-box">
                        <?php if ($item['observacao']): ?>
                            <?php echo nl2br(htmlspecialchars($item['observacao'])); ?>
                        <?php else: ?>
                            <span class="text-muted">Nenhuma observação registrada</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <?php $criterio_count++; ?>
    <?php endforeach; ?>
    
    <!-- Observações Gerais -->
    <div class="page-break"></div>
    <div class="avoid-break">
        <h5 class="text-primary mb-3">Observações Gerais</h5>
        <div class="border p-3" style="min-height: 150px;">
            <?php if ($avaliacao['observacoes_gerais']): ?>
                <?php echo nl2br(htmlspecialchars($avaliacao['observacoes_gerais'])); ?>
            <?php else: ?>
                <span class="text-muted">Nenhuma observação geral registrada</span>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Área de Assinaturas -->
    <div class="avoid-break mt-5">
        <h5 class="text-primary mb-4">Assinaturas</h5>
        
        <div class="row">
            <div class="col-6">
                <div class="text-center">
                    <div class="assinatura-box"></div>
                    <p class="mt-2 mb-0"><strong>Avaliador</strong></p>
                    <p class="small text-muted">
                        <?php echo htmlspecialchars($avaliacao['avaliador_nome']); ?><br>
                        Data: ___/___/______
                    </p>
                </div>
            </div>
            
            <div class="col-6">
                <div class="text-center">
                    <div class="assinatura-box"></div>
                    <p class="mt-2 mb-0"><strong>Avaliado</strong></p>
                    <p class="small text-muted">
                        <?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?><br>
                        Data: ___/___/______
                    </p>
                </div>
            </div>
        </div>
        
        <div class="mt-4">
            <p class="small text-muted">
                <strong>Observação:</strong> Este documento comprova que a avaliação foi realizada na presença do colaborador 
                e que o mesmo teve a oportunidade de conhecer e discutir os resultados apresentados.
            </p>
        </div>
    </div>
    
    <!-- Rodapé -->
    <div class="footer-print">
        <div class="row">
            <div class="col-6">
                <p class="mb-0">
                    <strong>SC Saúde - Plano de Saúde</strong><br>
                    Sistema de Avaliação Trimestral v1.0
                </p>
            </div>
            <div class="col-6 text-end">
                <p class="mb-0">
                    Documento gerado em: <?php echo date('d/m/Y H:i:s'); ?><br>
                    ID da Avaliação: #<?php echo $avaliacao['id']; ?>
                </p>
            </div>
        </div>
    </div>
    
    <!-- Scripts -->
    <script>
        // Auto-imprimir ao carregar se solicitado
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('auto_print') === '1') {
            window.onload = function() {
                window.print();
            };
        }
        
        // Configurações de impressão
        window.addEventListener('beforeprint', function() {
            document.title = 'Avaliacao_<?php echo htmlspecialchars($avaliacao['avaliado_nome']); ?>_<?php echo htmlspecialchars($avaliacao['periodo_nome']); ?>'.replace(/\s+/g, '_');
        });
        
        // Atalho para impressão
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                window.print();
            }
        });
    </script>
</body>
</html>
