<?php
require_once '../config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$nivel = $_SESSION['nivel'];

// Verificar se o usuário tem permissão para avaliar
if (!in_array($nivel, ['superintendente', 'gerente', 'supervisor'])) {
    header("Location: ../index.php");
    exit();
}

// Buscar colaboradores que o usuário pode avaliar
$colaboradores = [];
$params = [$user_id];

try {
    if ($nivel == 'supervisor') {
        // Supervisor pode avaliar apenas seus subordinados diretos
        $stmt = $db->prepare("
            SELECT DISTINCT c.id, c.nome, c.matricula, c.nivel, 
                   s.nome as setor, f.nome as funcao
            FROM colaboradores c 
            LEFT JOIN setores s ON c.setor_id = s.id 
            LEFT JOIN funcoes f ON c.funcao_id = f.id 
            WHERE c.ativo = 1 AND c.id != ? AND c.supervisor_id = ?
            ORDER BY c.nome
        ");
        $stmt->execute([$user_id, $user_id]);
        
    } elseif ($nivel == 'gerente') {
        // Gerente pode avaliar supervisores e colaboradores do mesmo setor
        $stmt = $db->prepare("
            SELECT DISTINCT c.id, c.nome, c.matricula, c.nivel, 
                   s.nome as setor, f.nome as funcao
            FROM colaboradores c 
            LEFT JOIN setores s ON c.setor_id = s.id 
            LEFT JOIN funcoes f ON c.funcao_id = f.id 
            WHERE c.ativo = 1 AND c.id != ? 
            AND c.nivel IN ('supervisor', 'colaborador') 
            AND c.setor_id = (SELECT setor_id FROM colaboradores WHERE id = ?)
            ORDER BY c.nome
        ");
        $stmt->execute([$user_id, $user_id]);
        
    } elseif ($nivel == 'superintendente') {
        // Superintendente pode avaliar todos, exceto outros superintendentes
        $stmt = $db->prepare("
            SELECT DISTINCT c.id, c.nome, c.matricula, c.nivel, 
                   s.nome as setor, f.nome as funcao
            FROM colaboradores c 
            LEFT JOIN setores s ON c.setor_id = s.id 
            LEFT JOIN funcoes f ON c.funcao_id = f.id 
            WHERE c.ativo = 1 AND c.id != ? AND c.nivel IN ('gerente', 'supervisor', 'colaborador')
            ORDER BY c.nome
        ");
        $stmt->execute([$user_id]);
    }
    
    $colaboradores = $stmt->fetchAll();
    
} catch (Exception $e) {
    $erro_query = "Erro ao buscar colaboradores: " . $e->getMessage();
}

// Buscar avaliações existentes
$trimestre_atual = date('n') <= 3 ? 1 : (date('n') <= 6 ? 2 : (date('n') <= 9 ? 3 : 4));
$ano_atual = date('Y');

$avaliacoes_existentes = [];
if (!empty($colaboradores)) {
    try {
        $ids = array_column($colaboradores, 'id');
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        
        $stmt = $db->prepare("
            SELECT a.*, c.nome as colaborador_nome 
            FROM avaliacoes a 
            JOIN colaboradores c ON a.colaborador_id = c.id 
            WHERE a.avaliador_id = ? AND a.colaborador_id IN ($placeholders)
            ORDER BY a.ano DESC, a.trimestre DESC, c.nome
        ");
        $stmt->execute(array_merge([$user_id], $ids));
        $avaliacoes_existentes = $stmt->fetchAll();
        
    } catch (Exception $e) {
        $erro_avaliacoes = "Erro ao buscar avaliações: " . $e->getMessage();
    }
}

// Criar nova avaliação
if ($_POST && isset($_POST['criar_avaliacao'])) {
    $colaborador_id = $_POST['colaborador_id'];
    $trimestre = $_POST['trimestre'];
    $ano = $_POST['ano'];
    
    try {
        // Verificar se já existe avaliação
        $stmt = $db->prepare("
            SELECT id FROM avaliacoes 
            WHERE colaborador_id = ? AND trimestre = ? AND ano = ? AND avaliador_id = ?
        ");
        $stmt->execute([$colaborador_id, $trimestre, $ano, $user_id]);
        
        if ($stmt->fetch()) {
            $erro = "Já existe uma avaliação para este colaborador neste período!";
        } else {
            // Verificar se o colaborador pode ser avaliado pelo usuário logado
            $pode_avaliar = false;
            foreach ($colaboradores as $colab) {
                if ($colab['id'] == $colaborador_id) {
                    $pode_avaliar = true;
                    break;
                }
            }
            
            if (!$pode_avaliar) {
                $erro = "Você não tem permissão para avaliar este colaborador!";
            } else {
                // Criar nova avaliação
                $stmt = $db->prepare("
                    INSERT INTO avaliacoes (colaborador_id, avaliador_id, trimestre, ano, status, created_at)
                    VALUES (?, ?, ?, ?, 'pendente', NOW())
                ");
                
                if ($stmt->execute([$colaborador_id, $user_id, $trimestre, $ano])) {
                    $nova_avaliacao_id = $db->lastInsertId();
                    header("Location: avaliar.php?avaliacao_id=$nova_avaliacao_id");
                    exit();
                } else {
                    $erro = "Erro ao criar avaliação!";
                }
            }
        }
    } catch (Exception $e) {
        $erro = "Erro ao processar avaliação: " . $e->getMessage();
    }
}

// Processar exclusão de avaliação
if (isset($_GET['excluir'])) {
    $avaliacao_id = $_GET['excluir'];
    
    try {
        // Verificar se a avaliação pertence ao usuário e está pendente
        $stmt = $db->prepare("
            SELECT status FROM avaliacoes 
            WHERE id = ? AND avaliador_id = ?
        ");
        $stmt->execute([$avaliacao_id, $user_id]);
        $avaliacao = $stmt->fetch();
        
        if ($avaliacao && $avaliacao['status'] == 'pendente') {
            // Excluir respostas primeiro (se existirem)
            $stmt = $db->prepare("DELETE FROM respostas_avaliacao WHERE avaliacao_id = ?");
            $stmt->execute([$avaliacao_id]);
            
            // Excluir avaliação
            $stmt = $db->prepare("DELETE FROM avaliacoes WHERE id = ?");
            if ($stmt->execute([$avaliacao_id])) {
                $sucesso = "Avaliação excluída com sucesso!";
            } else {
                $erro = "Erro ao excluir avaliação!";
            }
        } else {
            $erro = "Não é possível excluir esta avaliação!";
        }
    } catch (Exception $e) {
        $erro = "Erro ao excluir avaliação: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Avaliações - Sistema de Avaliação</title>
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

        .header p {
            color: #666;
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

        .nova-avaliacao-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
            margin-bottom: 1rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            font-weight: 600;
            color: #555;
            margin-bottom: 0.5rem;
        }

        .form-group select, .form-group input {
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
        }

        .btn {
            padding: 0.8rem 1.5rem;
            border: none;
            border-radius: 5px;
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

        .btn-warning {
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
            color: white;
        }

        .btn-info {
            background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
            color: white;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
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

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .colaborador-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid #e0e0e0;
        }

        .colaborador-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .colaborador-info span {
            font-size: 0.9rem;
        }

        .colaborador-info strong {
            color: #333;
            font-weight: 600;
        }

        .actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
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

        .nivel-badge {
            padding: 0.2rem 0.6rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .nivel-superintendente { background: #e3f2fd; color: #1976d2; }
        .nivel-gerente { background: #f3e5f5; color: #7b1fa2; }
        .nivel-supervisor { background: #e8f5e8; color: #388e3c; }
        .nivel-colaborador { background: #fff3e0; color: #f57c00; }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .nova-avaliacao-form {
                grid-template-columns: 1fr;
            }
            
            .table {
                font-size: 0.9rem;
            }
            
            .actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Gerenciar Avaliações</h1>
            <p>Visualize e gerencie as avaliações dos seus colaboradores</p>
        </div>

        <div class="nav-links">
            <a href="../index.php">← Voltar ao Dashboard</a>
        </div>

        <?php if (isset($sucesso)): ?>
            <div class="alert alert-success">
                <?php echo $sucesso; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($erro)): ?>
            <div class="alert alert-danger">
                <?php echo $erro; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($erro_query)): ?>
            <div class="alert alert-warning">
                <?php echo $erro_query; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($erro_avaliacoes)): ?>
            <div class="alert alert-warning">
                <?php echo $erro_avaliacoes; ?>
            </div>
        <?php endif; ?>

        <!-- Nova Avaliação -->
        <?php if (!empty($colaboradores)): ?>
        <div class="section">
            <h2>Criar Nova Avaliação</h2>
            
            <form method="POST">
                <div class="nova-avaliacao-form">
                    <div class="form-group">
                        <label for="colaborador_id">Colaborador:</label>
                        <select name="colaborador_id" id="colaborador_id" required>
                            <option value="">Selecione um colaborador</option>
                            <?php foreach ($colaboradores as $colaborador): ?>
                                <option value="<?php echo $colaborador['id']; ?>">
                                    <?php echo $colaborador['nome'] . ' - ' . $colaborador['matricula']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="trimestre">Trimestre:</label>
                        <select name="trimestre" id="trimestre" required>
                            <option value="1" <?php echo $trimestre_atual == 1 ? 'selected' : ''; ?>>1º Trimestre</option>
                            <option value="2" <?php echo $trimestre_atual == 2 ? 'selected' : ''; ?>>2º Trimestre</option>
                            <option value="3" <?php echo $trimestre_atual == 3 ? 'selected' : ''; ?>>3º Trimestre</option>
                            <option value="4" <?php echo $trimestre_atual == 4 ? 'selected' : ''; ?>>4º Trimestre</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="ano">Ano:</label>
                        <select name="ano" id="ano" required>
                            <option value="<?php echo $ano_atual; ?>"><?php echo $ano_atual; ?></option>
                            <option value="<?php echo $ano_atual - 1; ?>"><?php echo $ano_atual - 1; ?></option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <button type="submit" name="criar_avaliacao" class="btn btn-primary">
                            Criar Avaliação
                        </button>
                    </div>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- Avaliações Existentes -->
        <div class="section">
            <h2>Avaliações Existentes</h2>
            
            <?php if (empty($avaliacoes_existentes)): ?>
                <div class="empty-state">
                    <div style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;">📋</div>
                    <h3>Nenhuma avaliação encontrada</h3>
                    <p>
                        <?php if (empty($colaboradores)): ?>
                            Você não possui colaboradores para avaliar.
                        <?php else: ?>
                            Comece criando sua primeira avaliação usando o formulário acima.
                        <?php endif; ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Colaborador</th>
                                <th>Período</th>
                                <th>Status</th>
                                <th>Score</th>
                                <th>Criada em</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($avaliacoes_existentes as $avaliacao): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($avaliacao['colaborador_nome']); ?></strong>
                                </td>
                                <td>
                                    <?php echo $avaliacao['trimestre']; ?>º Trimestre <?php echo $avaliacao['ano']; ?>
                                </td>
                                <td>
                                    <span class="status status-<?php echo $avaliacao['status']; ?>">
                                        <?php 
                                        $status_labels = [
                                            'pendente' => 'Pendente',
                                            'em_andamento' => 'Em Andamento',
                                            'concluida' => 'Concluída'
                                        ];
                                        echo $status_labels[$avaliacao['status']] ?? 'Desconhecido';
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $avaliacao['score_total'] ?? 0; ?>/100
                                </td>
                                <td>
                                    <?php echo date('d/m/Y', strtotime($avaliacao['created_at'])); ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <?php if ($avaliacao['status'] != 'concluida'): ?>
                                            <a href="avaliar.php?avaliacao_id=<?php echo $avaliacao['id']; ?>" 
                                               class="btn btn-primary btn-sm">
                                                Continuar
                                            </a>
                                        <?php else: ?>
                                            <a href="visualizar.php?id=<?php echo $avaliacao['id']; ?>" 
                                               class="btn btn-info btn-sm">
                                                Visualizar
                                            </a>
                                            <a href="gerar_pdf.php?id=<?php echo $avaliacao['id']; ?>" 
                                               class="btn btn-success btn-sm" target="_blank">
                                                PDF
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if ($avaliacao['status'] == 'pendente'): ?>
                                            <a href="?excluir=<?php echo $avaliacao['id']; ?>" 
                                               class="btn btn-danger btn-sm"
                                               onclick="return confirm('Tem certeza que deseja excluir esta avaliação?')">
                                                Excluir
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Colaboradores Disponíveis -->
        <div class="section">
            <h2>Colaboradores Sob Sua <?php echo ucfirst($nivel == 'superintendente' ? 'Supervisão Geral' : ($nivel == 'gerente' ? 'Gerência' : 'Supervisão')); ?></h2>
            
            <?php if (empty($colaboradores)): ?>
                <div class="empty-state">
                    <div style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;">👥</div>
                    <h3>Nenhum colaborador encontrado</h3>
                    <p>
                        <?php if ($nivel == 'supervisor'): ?>
                            Você não possui colaboradores sob sua supervisão direta para avaliar.
                        <?php elseif ($nivel == 'gerente'): ?>
                            Você não possui supervisores ou colaboradores do seu setor para avaliar.
                        <?php else: ?>
                            Não há colaboradores disponíveis para avaliação.
                        <?php endif; ?>
                    </p>
                    <p><strong>Seu nível:</strong> <?php echo ucfirst($nivel); ?></p>
                </div>
            <?php else: ?>
                <p style="margin-bottom: 1rem; color: #666;">
                    <strong>Total de colaboradores:</strong> <?php echo count($colaboradores); ?>
                </p>
                
                <?php foreach ($colaboradores as $colaborador): ?>
                    <div class="colaborador-card">
                        <div class="colaborador-info">
                            <span><strong>Nome:</strong> <?php echo htmlspecialchars($colaborador['nome']); ?></span>
                            <span><strong>Matrícula:</strong> <?php echo htmlspecialchars($colaborador['matricula']); ?></span>
                            <span><strong>Nível:</strong> 
                                <span class="nivel-badge nivel-<?php echo $colaborador['nivel']; ?>">
                                    <?php echo ucfirst($colaborador['nivel']); ?>
                                </span>
                            </span>
                            <span><strong>Setor:</strong> <?php echo htmlspecialchars($colaborador['setor'] ?? 'N/A'); ?></span>
                            <span><strong>Função:</strong> <?php echo htmlspecialchars($colaborador['funcao'] ?? 'N/A'); ?></span>
                        </div>
                        
                        <div class="actions">
                            <?php
                            // Verificar se já tem avaliação no trimestre atual
                            $tem_avaliacao_atual = false;
                            foreach ($avaliacoes_existentes as $av) {
                                if ($av['colaborador_id'] == $colaborador['id'] && 
                                    $av['trimestre'] == $trimestre_atual && 
                                    $av['ano'] == $ano_atual) {
                                    $tem_avaliacao_atual = true;
                                    break;
                                }
                            }
                            ?>
                            
                            <?php if (!$tem_avaliacao_atual): ?>
                                <button type="button" class="btn btn-primary btn-sm" 
                                        onclick="criarAvaliacaoRapida(<?php echo $colaborador['id']; ?>, '<?php echo addslashes($colaborador['nome']); ?>')">
                                    Avaliar Trimestre Atual
                                </button>
                            <?php else: ?>
                                <span style="color: #28a745; font-weight: 600;">✓ Já avaliado neste trimestre</span>
                            <?php endif; ?>
                            
                            <a href="historico.php?colaborador_id=<?php echo $colaborador['id']; ?>" 
                               class="btn btn-info btn-sm">
                                Ver Histórico
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function criarAvaliacaoRapida(colaboradorId, colaboradorNome) {
            if (confirm(`Deseja criar uma avaliação para ${colaboradorNome} no ${<?php echo $trimestre_atual; ?>}º trimestre de <?php echo $ano_atual; ?>?`)) {
                // Criar form dinamicamente
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const inputColaborador = document.createElement('input');
                inputColaborador.name = 'colaborador_id';
                inputColaborador.value = colaboradorId;
                
                const inputTrimestre = document.createElement('input');
                inputTrimestre.name = 'trimestre';
                inputTrimestre.value = <?php echo $trimestre_atual; ?>;
                
                const inputAno = document.createElement('input');
                inputAno.name = 'ano';
                inputAno.value = <?php echo $ano_atual; ?>;
                
                const inputSubmit = document.createElement('input');
                inputSubmit.name = 'criar_avaliacao';
                inputSubmit.type = 'hidden';
                inputSubmit.value = '1';
                
                form.appendChild(inputColaborador);
                form.appendChild(inputTrimestre);
                form.appendChild(inputAno);
                form.appendChild(inputSubmit);
                
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Debug: mostrar informações do usuário logado
        console.log('Usuário logado:', {
            id: <?php echo $user_id; ?>,
            nivel: '<?php echo $nivel; ?>',
            total_colaboradores: <?php echo count($colaboradores); ?>
        });
    </script>
</body>
</html>
