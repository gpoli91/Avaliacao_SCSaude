<?php
require_once '../config/database.php';
verificarLogin();
verificarPermissao('gerente');

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$nivel = $_SESSION['nivel'];

// Filtros
$ano_filtro = $_GET['ano'] ?? date('Y');
$trimestre_filtro = $_GET['trimestre'] ?? '';
$setor_filtro = $_GET['setor'] ?? '';
$status_filtro = $_GET['status'] ?? '';

// Buscar anos disponíveis
$stmt = $db->prepare("SELECT DISTINCT ano FROM avaliacoes ORDER BY ano DESC");
$stmt->execute();
$anos_disponiveis = $stmt->fetchAll();

// Buscar setores
$stmt = $db->prepare("SELECT * FROM setores ORDER BY nome");
$stmt->execute();
$setores = $stmt->fetchAll();

// Construir WHERE clause baseada nos filtros
$where_conditions = ["1=1"];
$params = [];

if ($ano_filtro) {
    $where_conditions[] = "a.ano = ?";
    $params[] = $ano_filtro;
}

if ($trimestre_filtro) {
    $where_conditions[] = "a.trimestre = ?";
    $params[] = $trimestre_filtro;
}

if ($setor_filtro) {
    $where_conditions[] = "c.setor_id = ?";
    $params[] = $setor_filtro;
}

if ($status_filtro) {
    $where_conditions[] = "a.status = ?";
    $params[] = $status_filtro;
}

// Adicionar filtro de permissão
if ($nivel == 'gerente') {
    $where_conditions[] = "c.setor_id IN (SELECT setor_id FROM colaboradores WHERE id = ?)";
    $params[] = $user_id;
}

$where_clause = implode(' AND ', $where_conditions);

// Relatório Geral de Avaliações
$stmt = $db->prepare("
    SELECT 
        a.id,
        a.trimestre,
        a.ano,
        a.status,
        a.score_total,
        a.created_at,
        c.nome as colaborador_nome,
        c.matricula as colaborador_matricula,
        c.nivel as colaborador_nivel,
        s.nome as setor_nome,
        f.nome as funcao_nome,
        av.nome as avaliador_nome
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    JOIN colaboradores av ON a.avaliador_id = av.id
    LEFT JOIN setores s ON c.setor_id = s.id
    LEFT JOIN funcoes f ON c.funcao_id = f.id
    WHERE $where_clause
    ORDER BY a.ano DESC, a.trimestre DESC, c.nome
");
$stmt->execute($params);
$avaliacoes = $stmt->fetchAll();

// Estatísticas Gerais
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_avaliacoes,
        AVG(score_total) as media_geral,
        MIN(score_total) as menor_score,
        MAX(score_total) as maior_score,
        COUNT(CASE WHEN status = 'concluida' THEN 1 END) as concluidas,
        COUNT(CASE WHEN status = 'em_andamento' THEN 1 END) as em_andamento,
        COUNT(CASE WHEN status = 'pendente' THEN 1 END) as pendentes
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    WHERE $where_clause
");
$stmt->execute($params);
$estatisticas = $stmt->fetch();

// Score por Setor
$stmt = $db->prepare("
    SELECT 
        s.nome as setor,
        COUNT(*) as total_avaliacoes,
        AVG(a.score_total) as media_score,
        MIN(a.score_total) as menor_score,
        MAX(a.score_total) as maior_score
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    LEFT JOIN setores s ON c.setor_id = s.id
    WHERE $where_clause AND a.status = 'concluida'
    GROUP BY s.id, s.nome
    ORDER BY media_score DESC
");
$stmt->execute($params);
$score_por_setor = $stmt->fetchAll();

// Score por Nível Hierárquico
$stmt = $db->prepare("
    SELECT 
        c.nivel,
        COUNT(*) as total_avaliacoes,
        AVG(a.score_total) as media_score,
        MIN(a.score_total) as menor_score,
        MAX(a.score_total) as maior_score
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    WHERE $where_clause AND a.status = 'concluida'
    GROUP BY c.nivel
    ORDER BY media_score DESC
");
$stmt->execute($params);
$score_por_nivel = $stmt->fetchAll();

// Evolução Trimestral (últimos 4 trimestres)
$stmt = $db->prepare("
    SELECT 
        a.ano,
        a.trimestre,
        COUNT(*) as total_avaliacoes,
        AVG(a.score_total) as media_score
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    WHERE a.status = 'concluida' " . ($nivel == 'gerente' ? "AND c.setor_id IN (SELECT setor_id FROM colaboradores WHERE id = ?)" : "") . "
    GROUP BY a.ano, a.trimestre
    ORDER BY a.ano DESC, a.trimestre DESC
    LIMIT 4
");
$params_evolucao = $nivel == 'gerente' ? [$user_id] : [];
$stmt->execute($params_evolucao);
$evolucao_trimestral = $stmt->fetchAll();

// Top 10 Melhores Avaliações
$stmt = $db->prepare("
    SELECT 
        c.nome as colaborador_nome,
        c.matricula,
        s.nome as setor,
        a.score_total,
        a.trimestre,
        a.ano
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    LEFT JOIN setores s ON c.setor_id = s.id
    WHERE $where_clause AND a.status = 'concluida'
    ORDER BY a.score_total DESC
    LIMIT 10
");
$stmt->execute($params);
$top_avaliacoes = $stmt->fetchAll();

// Colaboradores com Baixo Desempenho (score < 70)
$stmt = $db->prepare("
    SELECT 
        c.nome as colaborador_nome,
        c.matricula,
        s.nome as setor,
        a.score_total,
        a.trimestre,
        a.ano,
        av.nome as avaliador_nome
    FROM avaliacoes a
    JOIN colaboradores c ON a.colaborador_id = c.id
    JOIN colaboradores av ON a.avaliador_id = av.id
    LEFT JOIN setores s ON c.setor_id = s.id
    WHERE $where_clause AND a.status = 'concluida' AND a.score_total < 70
    ORDER BY a.score_total ASC
");
$stmt->execute($params);
$baixo_desempenho = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatórios - Sistema de Avaliação</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .header h1 {
            color: #333;
            margin-bottom: 0.5rem;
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

        .filters {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .filters h3 {
            color: #333;
            margin-bottom: 1rem;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-weight: 600;
            color: #555;
            margin-bottom: 0.5rem;
        }

        .filter-group select {
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
        }

        .btn {
            padding: 0.8rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            text-align: center;
            justify-content: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #4caf50 0%, #45a049 100%);
            color: white;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .stat-card.blue {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-card.green {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }

        .stat-card.orange {
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
        }

        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .chart-container {
            position: relative;
            height: 400px;
            margin: 2rem 0;
        }

        .table-container {
            overflow-x: auto;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .table th, .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .table th {
            background: #f5f5f5;
            font-weight: 600;
            color: #333;
        }

        .table tr:hover {
            background: #f9f9f9;
        }

        .status {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pendente {
            background: #fff3cd;
            color: #856404;
        }

        .status-em_andamento {
            background: #cce5ff;
            color: #004085;
        }

        .status-concluida {
            background: #d4edda;
            color: #155724;
        }

        .score-bar {
            width: 100%;
            height: 20px;
            background: #f0f0f0;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }

        .score-fill {
            height: 100%;
            background: linear-gradient(90deg, #ff4444 0%, #ffaa00 50%, #00aa00 100%);
            transition: width 0.3s ease;
        }

        .score-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 0.8rem;
            font-weight: bold;
            color: #333;
        }

        .nivel-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .nivel-superintendente { background: #e3f2fd; color: #1976d2; }
        .nivel-gerente { background: #f3e5f5; color: #7b1fa2; }
        .nivel-supervisor { background: #e8f5e8; color: #388e3c; }
        .nivel-colaborador { background: #fff3e0; color: #f57c00; }

        .export-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            border-bottom: 2px solid #f0f0f0;
        }

        .tab {
            padding: 1rem 2rem;
            background: transparent;
            border: none;
            cursor: pointer;
            font-weight: 600;
            color: #666;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }

        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .chart-container {
                height: 300px;
            }
            
            .table {
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Relatórios e Estatísticas</h1>
            <p>Análise detalhada das avaliações trimestrais</p>
        </div>

        <div class="nav-links">
            <a href="../index.php">← Voltar ao Dashboard</a>
        </div>

        <!-- Filtros -->
        <div class="filters">
            <h3>Filtros de Relatório</h3>
            <form method="GET">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label for="ano">Ano:</label>
                        <select name="ano" id="ano">
                            <option value="">Todos os anos</option>
                            <?php foreach ($anos_disponiveis as $ano): ?>
                                <option value="<?php echo $ano['ano']; ?>" <?php echo $ano_filtro == $ano['ano'] ? 'selected' : ''; ?>>
                                    <?php echo $ano['ano']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="trimestre">Trimestre:</label>
                        <select name="trimestre" id="trimestre">
                            <option value="">Todos os trimestres</option>
                            <option value="1" <?php echo $trimestre_filtro == '1' ? 'selected' : ''; ?>>1º Trimestre</option>
                            <option value="2" <?php echo $trimestre_filtro == '2' ? 'selected' : ''; ?>>2º Trimestre</option>
                            <option value="3" <?php echo $trimestre_filtro == '3' ? 'selected' : ''; ?>>3º Trimestre</option>
                            <option value="4" <?php echo $trimestre_filtro == '4' ? 'selected' : ''; ?>>4º Trimestre</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="setor">Setor:</label>
                        <select name="setor" id="setor">
                            <option value="">Todos os setores</option>
                            <?php foreach ($setores as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" <?php echo $setor_filtro == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo $setor['nome']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="status">Status:</label>
                        <select name="status" id="status">
                            <option value="">Todos os status</option>
                            <option value="pendente" <?php echo $status_filtro == 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                            <option value="em_andamento" <?php echo $status_filtro == 'em_andamento' ? 'selected' : ''; ?>>Em Andamento</option>
                            <option value="concluida" <?php echo $status_filtro == 'concluida' ? 'selected' : ''; ?>>Concluída</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-primary">Filtrar</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Estatísticas Gerais -->
        <div class="section">
            <h2>Estatísticas Gerais</h2>
            
            <div class="stats-grid">
                <div class="stat-card blue">
                    <div class="stat-value"><?php echo $estatisticas['total_avaliacoes']; ?></div>
                    <div class="stat-label">Total de Avaliações</div>
                </div>
                
                <div class="stat-card green">
                    <div class="stat-value"><?php echo number_format($estatisticas['media_geral'], 1); ?></div>
                    <div class="stat-label">Média Geral</div>
                </div>
                
                <div class="stat-card orange">
                    <div class="stat-value"><?php echo $estatisticas['concluidas']; ?></div>
                    <div class="stat-label">Concluídas</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo $estatisticas['em_andamento']; ?></div>
                    <div class="stat-label">Em Andamento</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-value"><?php echo $estatisticas['pendentes']; ?></div>
                    <div class="stat-label">Pendentes</div>
                </div>
                
                <div class="stat-card green">
                    <div class="stat-value"><?php echo $estatisticas['maior_score']; ?></div>
                    <div class="stat-label">Maior Score</div>
                </div>
            </div>
        </div>

        <!-- Tabs para diferentes visualizações -->
        <div class="section">
            <div class="tabs">
                <button class="tab active" onclick="showTab('charts')">Gráficos</button>
                <button class="tab" onclick="showTab('setores')">Por Setor</button>
                <button class="tab" onclick="showTab('niveis')">Por Nível</button>
                <button class="tab" onclick="showTab('evolucao')">Evolução</button>
                <button class="tab" onclick="showTab('top')">Top 10</button>
                <button class="tab" onclick="showTab('baixo')">Baixo Desempenho</button>
            </div>

            <!-- Tab: Gráficos -->
            <div id="charts" class="tab-content active">
                <h2>Gráficos de Desempenho</h2>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
                    <div>
                        <h3>Score por Setor</h3>
                        <div class="chart-container">
                            <canvas id="chartSetor"></canvas>
                        </div>
                    </div>
                    
                    <div>
                        <h3>Score por Nível Hierárquico</h3>
                        <div class="chart-container">
                            <canvas id="chartNivel"></canvas>
                        </div>
                    </div>
                </div>
                
                <div>
                    <h3>Evolução Trimestral</h3>
                    <div class="chart-container">
                        <canvas id="chartEvolucao"></canvas>
                    </div>
                </div>
            </div>

            <!-- Tab: Por Setor -->
            <div id="setores" class="tab-content">
                <h2>Desempenho por Setor</h2>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Setor</th>
                                <th>Total Avaliações</th>
                                <th>Média</th>
                                <th>Menor Score</th>
                                <th>Maior Score</th>
                                <th>Desempenho</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($score_por_setor as $setor): ?>
                            <tr>
                                <td><strong><?php echo $setor['setor'] ?: 'Não informado'; ?></strong></td>
                                <td><?php echo $setor['total_avaliacoes']; ?></td>
                                <td><?php echo number_format($setor['media_score'], 1); ?></td>
                                <td><?php echo $setor['menor_score']; ?></td>
                                <td><?php echo $setor['maior_score']; ?></td>
                                <td>
                                    <div class="score-bar">
                                        <div class="score-fill" style="width: <?php echo $setor['media_score']; ?>%"></div>
                                        <div class="score-text"><?php echo number_format($setor['media_score'], 1); ?>%</div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab: Por Nível -->
            <div id="niveis" class="tab-content">
                <h2>Desempenho por Nível Hierárquico</h2>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nível</th>
                                <th>Total Avaliações</th>
                                <th>Média</th>
                                <th>Menor Score</th>
                                <th>Maior Score</th>
                                <th>Desempenho</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($score_por_nivel as $nivel): ?>
                            <tr>
                                <td>
                                    <span class="nivel-badge nivel-<?php echo $nivel['nivel']; ?>">
                                        <?php echo ucfirst($nivel['nivel']); ?>
                                    </span>
                                </td>
                                <td><?php echo $nivel['total_avaliacoes']; ?></td>
                                <td><?php echo number_format($nivel['media_score'], 1); ?></td>
                                <td><?php echo $nivel['menor_score']; ?></td>
                                <td><?php echo $nivel['maior_score']; ?></td>
                                <td>
                                    <div class="score-bar">
                                        <div class="score-fill" style="width: <?php echo $nivel['media_score']; ?>%"></div>
                                        <div class="score-text"><?php echo number_format($nivel['media_score'], 1); ?>%</div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab: Evolução -->
            <div id="evolucao" class="tab-content">
                <h2>Evolução Trimestral</h2>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Período</th>
                                <th>Total Avaliações</th>
                                <th>Média do Período</th>
                                <th>Tendência</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $evolucao_reversed = array_reverse($evolucao_trimestral);
                            foreach ($evolucao_reversed as $index => $periodo): 
                                $tendencia = '';
                                if ($index > 0) {
                                    $anterior = $evolucao_reversed[$index - 1]['media_score'];
                                    $atual = $periodo['media_score'];
                                    if ($atual > $anterior) {
                                        $tendencia = '<span style="color: #4caf50;">↗ Subiu</span>';
                                    } elseif ($atual < $anterior) {
                                        $tendencia = '<span style="color: #f44336;">↘ Desceu</span>';
                                    } else {
                                        $tendencia = '<span style="color: #ff9800;">→ Estável</span>';
                                    }
                                }
                            ?>
                            <tr>
                                <td><strong><?php echo $periodo['trimestre']; ?>º Trimestre <?php echo $periodo['ano']; ?></strong></td>
                                <td><?php echo $periodo['total_avaliacoes']; ?></td>
                                <td><?php echo number_format($periodo['media_score'], 1); ?></td>
                                <td><?php echo $tendencia; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab: Top 10 -->
            <div id="top" class="tab-content">
                <h2>Top 10 Melhores Avaliações</h2>
                
                <?php if (empty($top_avaliacoes)): ?>
                    <div class="alert alert-info">
                        Nenhuma avaliação concluída encontrada com os filtros aplicados.
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Posição</th>
                                    <th>Colaborador</th>
                                    <th>Matrícula</th>
                                    <th>Setor</th>
                                    <th>Score</th>
                                    <th>Período</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_avaliacoes as $index => $avaliacao): ?>
                                <tr>
                                    <td>
                                        <strong style="color: <?php echo $index < 3 ? '#ff9800' : '#666'; ?>">
                                            <?php echo ($index + 1); ?>º
                                        </strong>
                                    </td>
                                    <td><?php echo $avaliacao['colaborador_nome']; ?></td>
                                    <td><?php echo $avaliacao['matricula']; ?></td>
                                    <td><?php echo $avaliacao['setor'] ?: '—'; ?></td>
                                    <td>
                                        <strong style="color: #4caf50; font-size: 1.1rem;">
                                            <?php echo $avaliacao['score_total']; ?>/100
                                        </strong>
                                    </td>
                                    <td><?php echo $avaliacao['trimestre']; ?>º Trim <?php echo $avaliacao['ano']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Tab: Baixo Desempenho -->
            <div id="baixo" class="tab-content">
                <h2>Colaboradores com Baixo Desempenho (Score < 70)</h2>
                
                <?php if (empty($baixo_desempenho)): ?>
                    <div class="alert alert-info">
                        Nenhum colaborador com baixo desempenho encontrado. Parabéns! 🎉
                    </div>
                <?php else: ?>
                    <div style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 1rem; border-radius: 8px; margin-bottom: 2rem;">
                        <strong>⚠️ Atenção:</strong> Os colaboradores listados abaixo necessitam de acompanhamento especial para melhoria do desempenho.
                    </div>
                    
                    <div class="table-container">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Colaborador</th>
                                    <th>Matrícula</th>
                                    <th>Setor</th>
                                    <th>Score</th>
                                    <th>Período</th>
                                    <th>Avaliador</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($baixo_desempenho as $colaborador): ?>
                                <tr style="background: #ffebee;">
                                    <td><strong><?php echo $colaborador['colaborador_nome']; ?></strong></td>
                                    <td><?php echo $colaborador['matricula']; ?></td>
                                    <td><?php echo $colaborador['setor'] ?: '—'; ?></td>
                                    <td>
                                        <strong style="color: #f44336; font-size: 1.1rem;">
                                            <?php echo $colaborador['score_total']; ?>/100
                                        </strong>
                                    </td>
                                    <td><?php echo $colaborador['trimestre']; ?>º Trim <?php echo $colaborador['ano']; ?></td>
                                    <td><?php echo $colaborador['avaliador_nome']; ?></td>
                                    <td>
                                        <span style="background: #ffcdd2; color: #c62828; padding: 0.3rem 0.8rem; border-radius: 20px; font-size: 0.8rem; font-weight: 600;">
                                            NECESSITA ATENÇÃO
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Relatório Detalhado de Todas as Avaliações -->
        <div class="section">
            <h2>Relatório Detalhado</h2>
            
            <div class="export-buttons">
                <button onclick="exportToCSV()" class="btn btn-success">📊 Exportar CSV</button>
                <button onclick="window.print()" class="btn btn-primary">🖨️ Imprimir</button>
            </div>
            
            <?php if (empty($avaliacoes)): ?>
                <div class="alert alert-info">
                    Nenhuma avaliação encontrada com os filtros aplicados.
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="table" id="tabelaAvaliacoes">
                        <thead>
                            <tr>
                                <th>Colaborador</th>
                                <th>Matrícula</th>
                                <th>Nível</th>
                                <th>Setor</th>
                                <th>Função</th>
                                <th>Período</th>
                                <th>Avaliador</th>
                                <th>Score</th>
                                <th>Status</th>
                                <th>Data</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($avaliacoes as $avaliacao): ?>
                            <tr>
                                <td><strong><?php echo $avaliacao['colaborador_nome']; ?></strong></td>
                                <td><?php echo $avaliacao['colaborador_matricula']; ?></td>
                                <td>
                                    <span class="nivel-badge nivel-<?php echo $avaliacao['colaborador_nivel']; ?>">
                                        <?php echo ucfirst($avaliacao['colaborador_nivel']); ?>
                                    </span>
                                </td>
                                <td><?php echo $avaliacao['setor_nome'] ?: '—'; ?></td>
                                <td><?php echo $avaliacao['funcao_nome'] ?: '—'; ?></td>
                                <td><?php echo $avaliacao['trimestre']; ?>º/<?php echo $avaliacao['ano']; ?></td>
                                <td><?php echo $avaliacao['avaliador_nome']; ?></td>
                                <td>
                                    <strong style="color: <?php echo $avaliacao['score_total'] >= 80 ? '#4caf50' : ($avaliacao['score_total'] >= 70 ? '#ff9800' : '#f44336'); ?>">
                                        <?php echo $avaliacao['score_total']; ?>/100
                                    </strong>
                                </td>
                                <td>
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
                                </td>
                                <td><?php echo date('d/m/Y', strtotime($avaliacao['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Função para alternar entre tabs
        function showTab(tabName) {
            // Esconder todas as tabs
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(tab => tab.classList.remove('active'));
            
            // Remover classe active de todos os botões
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Mostrar tab selecionada
            document.getElementById(tabName).classList.add('active');
            
            // Adicionar classe active ao botão clicado
            event.target.classList.add('active');
        }

        // Dados para os gráficos
        const setorData = {
            labels: [<?php echo implode(',', array_map(function($s) { return "'" . ($s['setor'] ?: 'Não informado') . "'"; }, $score_por_setor)); ?>],
            datasets: [{
                label: 'Média por Setor',
                data: [<?php echo implode(',', array_column($score_por_setor, 'media_score')); ?>],
                backgroundColor: 'rgba(102, 126, 234, 0.7)',
                borderColor: 'rgba(102, 126, 234, 1)',
                borderWidth: 2
            }]
        };

        const nivelData = {
            labels: [<?php echo implode(',', array_map(function($n) { return "'" . ucfirst($n['nivel']) . "'"; }, $score_por_nivel)); ?>],
            datasets: [{
                label: 'Média por Nível',
                data: [<?php echo implode(',', array_column($score_por_nivel, 'media_score')); ?>],
                backgroundColor: [
                    'rgba(255, 99, 132, 0.7)',
                    'rgba(54, 162, 235, 0.7)',
                    'rgba(255, 205, 86, 0.7)',
                    'rgba(75, 192, 192, 0.7)'
                ],
                borderWidth: 2
            }]
        };

        const evolucaoData = {
            labels: [<?php 
                $labels = array_map(function($e) { 
                    return "'" . $e['trimestre'] . "º/" . $e['ano'] . "'"; 
                }, array_reverse($evolucao_trimestral)); 
                echo implode(',', $labels); 
            ?>],
            datasets: [{
                label: 'Média por Período',
                data: [<?php echo implode(',', array_column(array_reverse($evolucao_trimestral), 'media_score')); ?>],
                borderColor: 'rgba(102, 126, 234, 1)',
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4
            }]
        };

        // Configurações dos gráficos
        const chartOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100
                }
            }
        };

        // Criar gráficos
        window.addEventListener('load', function() {
            // Gráfico por Setor
            const ctxSetor = document.getElementById('chartSetor').getContext('2d');
            new Chart(ctxSetor, {
                type: 'bar',
                data: setorData,
                options: chartOptions
            });

            // Gráfico por Nível
            const ctxNivel = document.getElementById('chartNivel').getContext('2d');
            new Chart(ctxNivel, {
                type: 'doughnut',
                data: nivelData,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });

            // Gráfico de Evolução
            const ctxEvolucao = document.getElementById('chartEvolucao').getContext('2d');
            new Chart(ctxEvolucao, {
                type: 'line',
                data: evolucaoData,
                options: chartOptions
            });
        });

        // Função para exportar para CSV
        function exportToCSV() {
            const table = document.getElementById('tabelaAvaliacoes');
            const rows = table.querySelectorAll('tr');
            let csv = '';
            
            rows.forEach(row => {
                const cols = row.querySelectorAll('td, th');
                const rowData = [];
                
                cols.forEach(col => {
                    // Limpar texto de elementos HTML
                    let text = col.textContent.trim();
                    text = text.replace(/"/g, '""'); // Escapar aspas
                    rowData.push('"' + text + '"');
                });
                
                csv += rowData.join(',') + '\n';
            });
            
            // Criar e baixar arquivo
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'relatorio_avaliacoes_' + new Date().getTime() + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>
</html>
