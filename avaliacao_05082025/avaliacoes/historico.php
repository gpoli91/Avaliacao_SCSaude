<?php
require_once '../config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$colaborador_id = $_GET['colaborador_id'] ?? 0;

// Verificar se o usuário pode visualizar este histórico
$user_id = $_SESSION['user_id'];
$nivel = $_SESSION['nivel'];

// Buscar dados do colaborador
$stmt = $db->prepare("
    SELECT c.*, s.nome as setor, f.nome as funcao 
    FROM colaboradores c 
    LEFT JOIN setores s ON c.setor_id = s.id 
    LEFT JOIN funcoes f ON c.funcao_id = f.id 
    WHERE c.id = ?
");
$stmt->execute([$colaborador_id]);
$colaborador = $stmt->fetch();

if (!$colaborador) {
    header("Location: listar.php");
    exit();
}

// Verificar permissão
$pode_visualizar = false;

if ($colaborador_id == $user_id) {
    // Pode visualizar próprio histórico
    $pode_visualizar = true;
} elseif ($nivel == 'superintendente') {
    // Superintendente pode ver todos
    $pode_visualizar = true;
} elseif ($nivel == 'gerente') {
    // Gerente pode ver colaboradores do mesmo setor
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM colaboradores 
        WHERE id = ? AND setor_id IN (
            SELECT setor_id FROM colaboradores WHERE id = ?
        )
    ");
    $stmt->execute([$colaborador_id, $user_id]);
    $pode_visualizar = $stmt->fetchColumn() > 0;
} elseif ($nivel == 'supervisor') {
    // Supervisor pode ver seus subordinados
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM colaboradores 
        WHERE id = ? AND supervisor_id = ?
    ");
    $stmt->execute([$colaborador_id, $user_id]);
    $pode_visualizar = $stmt->fetchColumn() > 0;
}

if (!$pode_visualizar) {
    header("Location: ../acesso_negado.php");
    exit();
}

// Buscar histórico de avaliações
$stmt = $db->prepare("
    SELECT a.*, 
           av.nome as avaliador_nome,
           DATE_FORMAT(a.created_at, '%d/%m/%Y') as data_criacao,
           DATE_FORMAT(a.data_conclusao, '%d/%m/%Y') as data_conclusao_formatada
    FROM avaliacoes a 
    JOIN colaboradores av ON a.avaliador_id = av.id
    WHERE a.colaborador_id = ?
    ORDER BY a.ano DESC, a.trimestre DESC, a.created_at DESC
");
$stmt->execute([$colaborador_id]);
$avaliacoes = $stmt->fetchAll();

// Calcular estatísticas
$total_avaliacoes = count($avaliacoes);
$avaliacoes_concluidas = count(array_filter($avaliacoes, function($a) { return $a['status'] == 'concluida'; }));

$scores = array_filter(array_map(function($a) { 
    return $a['status'] == 'concluida' ? $a['score_total'] : null; 
}, $avaliacoes));

$media_geral = !empty($scores) ? round(array_sum($scores) / count($scores), 1) : 0;
$melhor_score = !empty($scores) ? max($scores) : 0;
$pior_score = !empty($scores) ? min($scores) : 0;

// Evolução temporal
$evolucao = [];
foreach ($avaliacoes as $avaliacao) {
    if ($avaliacao['status'] == 'concluida') {
        $periodo = $avaliacao['trimestre'] . 'T' . $avaliacao['ano'];
        $evolucao[$periodo] = $avaliacao['score_total'];
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Avaliações - <?php echo $colaborador['nome']; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            color: #333;
            margin-bottom: 1rem;
            text-align: center;
        }

        .colaborador-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-item label {
            font-weight: 600;
            color: #555;
            font-size: 0.9rem;
        }

        .info-item span {
            color: #333;
            font-size: 1.1rem;
        }

        .nav-links {
            margin-bottom: 2rem;
        }

        .nav-links a {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.8rem 1.5rem;
            text-decoration: none;
            border-radius: 8px;
            margin-right: 1rem;
            transition: all 0.3s ease;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-value {
            font-size: 2.5rem;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #666;
            font-size: 1rem;
        }

        .section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .section h2 {
            color: #333;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #f0f0f0;
        }

        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #667eea;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 2rem;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-left: 15px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -23px;
            top: 20px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #667eea;
            border: 3px solid white;
        }

        .timeline-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .timeline-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #333;
        }

        .status {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pendente { background: #fff3cd; color: #856404; }
        .status-em_andamento { background: #cce5ff; color: #004085; }
        .status-concluida { background: #d4edda; color: #155724; }

        .timeline-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .timeline-info-item {
            display: flex;
            flex-direction: column;
        }

        .timeline-info-item label {
            font-weight: 600;
            color: #555;
            font-size: 0.9rem;
            margin-bottom: 0.2rem;
        }

        .timeline-info-item span {
            color: #333;
        }

        .score-display {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.2rem;
            font-weight: 600;
        }

        .score-circle {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #667eea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .timeline-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn {
            padding: 0.6rem 1.2rem;
            border: none;
            border-radius: 5px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #4caf50 0%, #45a049 100%);
            color: white;
        }

        .btn-info {
            background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
            color: white;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .chart-container {
            height: 300px;
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin: 1rem 0;
            position: relative;
        }

        .chart-line {
            position: absolute;
            bottom: 20px;
            left: 40px;
            right: 20px;
            height: 200px;
            background: white;
            border-radius: 5px;
            padding: 10px;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .colaborador-info {
                grid-template-columns: 1fr;
            }
            
            .timeline-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .timeline-info {
                grid-template-columns: 1fr;
            }
            
            .timeline-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Histórico de Avaliações</h1>
            
            <div class="colaborador-info">
                <div class="info-item">
                    <label>Nome:</label>
                    <span><?php echo $colaborador['nome']; ?></span>
                </div>
                <div class="info-item">
                    <label>Matrícula:</label>
                    <span><?php echo $colaborador['matricula']; ?></span>
                </div>
                <div class="info-item">
                    <label>Setor:</label>
                    <span><?php echo $colaborador['setor']; ?></span>
                </div>
                <div class="info-item">
                    <label>Função:</label>
                    <span><?php echo $colaborador['funcao']; ?></span>
                </div>
            </div>
        </div>

        <div class="nav-links">
            <a href="listar.php">← Voltar às Avaliações</a>
            <a href="../index.php">Dashboard</a>
        </div>

        <!-- Estatísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_avaliacoes; ?></div>
                <div class="stat-label">Total de Avaliações</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value"><?php echo $avaliacoes_concluidas; ?></div>
                <div class="stat-label">Avaliações Concluídas</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value"><?php echo $media_geral; ?></div>
                <div class="stat-label">Média Geral</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-value"><?php echo $melhor_score; ?></div>
                <div class="stat-label">Melhor Score</div>
            </div>
        </div>

        <!-- Evolução Temporal -->
        <?php if (!empty($evolucao)): ?>
        <div class="section">
            <h2>Evolução de Desempenho</h2>
            <div class="chart-container">
                <div class="chart-line">
                    <p style="text-align: center; color: #666; margin-top: 80px;">
                        Gráfico de evolução dos scores ao longo do tempo<br>
                        <small>Períodos: <?php echo implode(', ', array_keys($evolucao)); ?></small>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Timeline de Avaliações -->
        <div class="section">
            <h2>Histórico Detalhado</h2>
            
            <?php if (empty($avaliacoes)): ?>
                <div class="empty-state">
                    <div style="font-size: 4rem; margin-bottom: 1rem; opacity: 0.5;">📋</div>
                    <h3>Nenhuma avaliação encontrada</h3>
                    <p>Este colaborador ainda não possui avaliações registradas no sistema.</p>
                </div>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($avaliacoes as $avaliacao): ?>
                    <div class="timeline-item">
                        <div class="timeline-header">
                            <div class="timeline-title">
                                <?php echo $avaliacao['trimestre']; ?>º Trimestre de <?php echo $avaliacao['ano']; ?>
                            </div>
                            <span class="status status-<?php echo $avaliacao['status']; ?>">
                                <?php 
                                $status_labels = [
                                    'pendente' => 'Pendente',
                                    'em_andamento' => 'Em Andamento',
                                    'concluida' => 'Concluída'
                                ];
                                echo $status_labels[$avaliacao['status']];
                                ?>
                            </span>
                        </div>
                        
                        <div class="timeline-info">
                            <div class="timeline-info-item">
                                <label>Avaliador:</label>
                                <span><?php echo $avaliacao['avaliador_nome']; ?></span>
                            </div>
                            
                            <div class="timeline-info-item">
                                <label>Data de Criação:</label>
                                <span><?php echo $avaliacao['data_criacao']; ?></span>
                            </div>
                            
                            <?php if ($avaliacao['data_conclusao']): ?>
                            <div class="timeline-info-item">
                                <label>Data de Conclusão:</label>
                                <span><?php echo $avaliacao['data_conclusao_formatada']; ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($avaliacao['status'] == 'concluida'): ?>
                            <div class="timeline-info-item">
                                <label>Score Obtido:</label>
                                <div class="score-display">
                                    <div class="score-circle">
                                        <?php echo $avaliacao['score_total']; ?>
                                    </div>
                                    <span>de 100 pontos</span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($avaliacao['observacoes_avaliador'] || $avaliacao['observacoes_colaborador']): ?>
                        <div style="margin-top: 1rem;">
                            <?php if ($avaliacao['observacoes_avaliador']): ?>
                            <div style="margin-bottom: 1rem;">
                                <strong>Observações do Avaliador:</strong>
                                <p style="color: #666; margin-top: 0.5rem; font-style: italic;">
                                    <?php echo nl2br(htmlspecialchars($avaliacao['observacoes_avaliador'])); ?>
                                </p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($avaliacao['observacoes_colaborador']): ?>
                            <div>
                                <strong>Observações do Colaborador:</strong>
                                <p style="color: #666; margin-top: 0.5rem; font-style: italic;">
                                    <?php echo nl2br(htmlspecialchars($avaliacao['observacoes_colaborador'])); ?>
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="timeline-actions">
                            <?php if ($avaliacao['status'] == 'concluida'): ?>
                                <a href="visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                   class="btn btn-info">
                                    👁️ Visualizar
                                </a>
                                <a href="gerar_pdf.php?id=<?php echo $avaliacao['id']; ?>" 
                                   class="btn btn-success" target="_blank">
                                    📄 PDF
                                </a>
                            <?php else: ?>
                                <span style="color: #666; font-style: italic;">
                                    Avaliação em andamento...
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Resumo de Performance -->
        <?php if ($avaliacoes_concluidas > 0): ?>
        <div class="section">
            <h2>Resumo de Performance</h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem;">
                <div style="background: #f8f9fa; padding: 1.5rem; border-radius: 8px;">
                    <h4 style="color: #333; margin-bottom: 1rem;">Scores por Período</h4>
                    <?php foreach ($evolucao as $periodo => $score): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span><?php echo $periodo; ?>:</span>
                        <strong style="color: #667eea;"><?php echo $score; ?>/100</strong>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div style="background: #f8f9fa; padding: 1.5rem; border-radius: 8px;">
                    <h4 style="color: #333; margin-bottom: 1rem;">Estatísticas</h4>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span>Média Geral:</span>
                        <strong style="color: #4caf50;"><?php echo $media_geral; ?>/100</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span>Melhor Score:</span>
                        <strong style="color: #2196f3;"><?php echo $melhor_score; ?>/100</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span>Menor Score:</span>
                        <strong style="color: #ff9800;"><?php echo $pior_score; ?>/100</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Taxa de Conclusão:</span>
                        <strong style="color: #667eea;">
                            <?php echo $total_avaliacoes > 0 ? round(($avaliacoes_concluidas / $total_avaliacoes) * 100, 1) : 0; ?>%
                        </strong>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
