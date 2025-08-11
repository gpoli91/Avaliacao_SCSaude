<?php
require_once '../config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];

// Buscar avaliações recebidas
$stmt = $db->prepare("
    SELECT a.*, av.nome as avaliador_nome, av.matricula as avaliador_matricula,
           DATE_FORMAT(a.created_at, '%d/%m/%Y') as data_formatada
    FROM avaliacoes a 
    JOIN colaboradores av ON a.avaliador_id = av.id
    WHERE a.colaborador_id = ?
    ORDER BY a.ano DESC, a.trimestre DESC
");
$stmt->execute([$user_id]);
$avaliacoes = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minhas Avaliações - Sistema de Avaliação</title>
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

        .btn {
            padding: 0.5rem 1rem;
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

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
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
            <h1>Minhas Avaliações</h1>
            <p>Visualize todas as avaliações que você recebeu</p>
        </div>

        <div class="nav-links">
            <a href="../index.php">← Voltar ao Dashboard</a>
        </div>

        <div class="section">
            <h2>Avaliações Recebidas</h2>
            
            <?php if (empty($avaliacoes)): ?>
                <div class="empty-state">
                    <div style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;">📋</div>
                    <h3>Nenhuma avaliação encontrada</h3>
                    <p>Você ainda não recebeu nenhuma avaliação.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Período</th>
                                <th>Avaliador</th>
                                <th>Status</th>
                                <th>Score</th>
                                <th>Data</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($avaliacoes as $avaliacao): ?>
                            <tr>
                                <td>
                                    <?php echo $avaliacao['trimestre']; ?>º Trimestre <?php echo $avaliacao['ano']; ?>
                                </td>
                                <td>
                                    <?php echo $avaliacao['avaliador_nome']; ?>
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
                                <td>
                                    <?php echo $avaliacao['score_total']; ?>/100
                                </td>
                                <td>
                                    <?php echo $avaliacao['data_formatada']; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <a href="visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                           class="btn btn-primary">
                                            Visualizar
                                        </a>
                                        <a href="gerar_pdf.php?id=<?php echo $avaliacao['id']; ?>" 
                                           class="btn btn-success" target="_blank">
                                            PDF
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
