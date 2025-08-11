<?php
require_once '../config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$avaliacao_id = $_GET['id'] ?? 0;

// Buscar dados da avaliação
$stmt = $db->prepare("
    SELECT a.*, 
           c.nome as colaborador_nome, c.matricula as colaborador_matricula,
           s.nome as colaborador_setor, f.nome as colaborador_funcao,
           av.nome as avaliador_nome, av.matricula as avaliador_matricula,
           DATE_FORMAT(a.created_at, '%d/%m/%Y') as data_formatada
    FROM avaliacoes a 
    JOIN colaboradores c ON a.colaborador_id = c.id 
    JOIN colaboradores av ON a.avaliador_id = av.id
    LEFT JOIN setores s ON c.setor_id = s.id 
    LEFT JOIN funcoes f ON c.funcao_id = f.id 
    WHERE a.id = ? AND (a.avaliador_id = ? OR a.colaborador_id = ?)
");
$stmt->execute([$avaliacao_id, $_SESSION['user_id'], $_SESSION['user_id']]);
$avaliacao = $stmt->fetch();

if (!$avaliacao) {
    header("Location: minhas.php");
    exit();
}

// Buscar perguntas e respostas
$stmt = $db->prepare("
    SELECT p.*, r.nota, r.justificativa
    FROM perguntas_avaliacao p
    LEFT JOIN respostas_avaliacao r ON p.id = r.pergunta_id AND r.avaliacao_id = ?
    WHERE p.ativa = 1
    ORDER BY p.categoria, p.numero
");
$stmt->execute([$avaliacao_id]);
$perguntas_respostas = $stmt->fetchAll();

// Agrupar por categoria
$categorias = [];
foreach ($perguntas_respostas as $pr) {
    $categorias[$pr['categoria']][] = $pr;
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visualizar Avaliação - Sistema de Avaliação</title>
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
            max-width: 1000px;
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

        .info-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .info-group {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            border: 1px solid #e0e0e0;
        }

        .info-group h3 {
            color: #333;
            margin-bottom: 1rem;
            border-bottom: 1px solid #ddd;
            padding-bottom: 0.5rem;
        }

        .info-item {
            display: flex;
            margin-bottom: 0.8rem;
        }

        .info-item label {
            font-weight: 600;
            min-width: 120px;
            color: #555;
        }

        .info-item span {
            color: #333;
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

        .categoria {
            margin-bottom: 2rem;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
        }

        .categoria-header {
            background: #f5f5f5;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #e0e0e0;
        }

        .categoria-header h4 {
            color: #333;
            font-size: 1.2rem;
        }

        .pergunta {
            padding: 1.5rem;
            border-bottom: 1px solid #f0f0f0;
        }

        .pergunta:last-child {
            border-bottom: none;
        }

        .pergunta-numero {
            font-weight: bold;
            color: #333;
            margin-bottom: 0.5rem;
        }

        .pergunta-texto {
            margin-bottom: 1rem;
            color: #555;
            line-height: 1.6;
        }

        .resposta {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .nota {
            background: #4caf50;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            font-weight: bold;
            min-width: 50px;
            text-align: center;
        }

        .nota.sem-nota {
            background: #9e9e9e;
        }

        .justificativa {
            flex: 1;
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 5px;
            border: 1px solid #e0e0e0;
            color: #555;
            line-height: 1.6;
        }

        .score-section {
            background: #333;
            color: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            margin: 2rem 0;
        }

        .score-section h3 {
            margin-bottom: 0.5rem;
            font-size: 1.2rem;
        }

        .score-total {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0.5rem 0;
        }

        .score-max {
            font-size: 1rem;
            opacity: 0.8;
        }

        .observacoes-section {
            margin-top: 2rem;
        }

        .observacoes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .observacao-item {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
        }

        .observacao-header {
            background: #f5f5f5;
            padding: 1rem;
            font-weight: 600;
            color: #333;
            border-bottom: 1px solid #e0e0e0;
        }

        .observacao-content {
            padding: 1.5rem;
            min-height: 100px;
            color: #555;
            line-height: 1.6;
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

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 2rem;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .info-section {
                grid-template-columns: 1fr;
            }
            
            .observacoes-grid {
                grid-template-columns: 1fr;
            }
            
            .resposta {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Visualizar Avaliação</h1>
            <p>Detalhes da avaliação trimestral</p>
        </div>

        <div class="nav-links">
            <a href="<?php echo $avaliacao['colaborador_id'] == $_SESSION['user_id'] ? 'minhas.php' : 'listar.php'; ?>">
                ← Voltar
            </a>
            <a href="gerar_pdf.php?id=<?php echo $avaliacao['id']; ?>" class="btn btn-success" target="_blank">
                Gerar PDF
            </a>
        </div>

        <div class="section">
            <h2>Detalhes da Avaliação</h2>
            
            <div class="info-section">
                <div class="info-group">
                    <h3>Dados do Colaborador</h3>
                    <div class="info-item">
                        <label>Nome:</label>
                        <span><?php echo $avaliacao['colaborador_nome']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Matrícula:</label>
                        <span><?php echo $avaliacao['colaborador_matricula']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Setor:</label>
                        <span><?php echo $avaliacao['colaborador_setor']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Função:</label>
                        <span><?php echo $avaliacao['colaborador_funcao']; ?></span>
                    </div>
                </div>
                
                <div class="info-group">
                    <h3>Dados da Avaliação</h3>
                    <div class="info-item">
                        <label>Período:</label>
                        <span><?php echo $avaliacao['trimestre']; ?>º Trimestre <?php echo $avaliacao['ano']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Avaliador:</label>
                        <span><?php echo $avaliacao['avaliador_nome']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Data:</label>
                        <span><?php echo $avaliacao['data_formatada']; ?></span>
                    </div>
                    <div class="info-item">
                        <label>Status:</label>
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
                </div>
            </div>
            
            <div class="score-section">
                <h3>SCORE DO TRIMESTRE</h3>
                <div class="score-total"><?php echo $avaliacao['score_total']; ?></div>
                <div class="score-max">Pontuação máxima: 100 pontos</div>
            </div>
            
            <?php foreach ($categorias as $categoria => $perguntas): ?>
            <div class="categoria">
                <div class="categoria-header">
                    <h4><?php echo strtoupper($categoria); ?></h4>
                </div>
                
                <?php foreach ($perguntas as $pergunta): ?>
                <div class="pergunta">
                    <div class="pergunta-numero">
                        <?php echo $categoria . ' ' . $pergunta['numero']; ?>
                    </div>
                    <div class="pergunta-texto">
                        <?php echo $pergunta['pergunta']; ?>
                    </div>
                    <div class="resposta">
                        <div class="nota <?php echo $pergunta['nota'] ? '' : 'sem-nota'; ?>">
                            <?php echo $pergunta['nota'] ? $pergunta['nota'] . '/10' : 'N/A'; ?>
                        </div>
                        <div class="justificativa">
                            <?php echo $pergunta['justificativa'] ? nl2br(htmlspecialchars($pergunta['justificativa'])) : '—'; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
            
            <div class="observacoes-section">
                <div class="observacoes-grid">
                    <div class="observacao-item">
                        <div class="observacao-header">
                            OBSERVAÇÕES DO AVALIADOR
                        </div>
                        <div class="observacao-content">
                            <?php echo $avaliacao['observacoes_avaliador'] ? nl2br(htmlspecialchars($avaliacao['observacoes_avaliador'])) : '—'; ?>
                        </div>
                    </div>
                    
                    <div class="observacao-item">
                        <div class="observacao-header">
                            OBSERVAÇÕES DO COLABORADOR
                        </div>
                        <div class="observacao-content">
                            <?php echo $avaliacao['observacoes_colaborador'] ? nl2br(htmlspecialchars($avaliacao['observacoes_colaborador'])) : '—'; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="actions">
                <a href="gerar_pdf.php?id=<?php echo $avaliacao['id']; ?>" class="btn btn-success" target="_blank">
                    Gerar PDF
                </a>
                <a href="<?php echo $avaliacao['colaborador_id'] == $_SESSION['user_id'] ? 'minhas.php' : 'listar.php'; ?>" class="btn btn-secondary">
                    Voltar
                </a>
            </div>
        </div>
    </div>
</body>
</html>
