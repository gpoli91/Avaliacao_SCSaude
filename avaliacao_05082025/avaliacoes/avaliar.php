<?php
require_once '../config/database.php';
verificarLogin();

$database = new Database();
$db = $database->getConnection();

$colaborador_id = $_GET['id'] ?? 0;
$avaliacao_id = $_GET['avaliacao_id'] ?? 0;

// Verificar se é uma avaliação existente ou nova
if ($avaliacao_id) {
    $stmt = $db->prepare("
        SELECT a.*, c.nome as colaborador_nome, c.matricula 
        FROM avaliacoes a 
        JOIN colaboradores c ON a.colaborador_id = c.id 
        WHERE a.id = ? AND a.avaliador_id = ?
    ");
    $stmt->execute([$avaliacao_id, $_SESSION['user_id']]);
    $avaliacao = $stmt->fetch();
    
    if (!$avaliacao) {
        header("Location: listar.php");
        exit();
    }
    
    $colaborador_id = $avaliacao['colaborador_id'];
    $trimestre = $avaliacao['trimestre'];
    $ano = $avaliacao['ano'];
} else {
    $trimestre = $_GET['trimestre'] ?? date('n') <= 3 ? 1 : (date('n') <= 6 ? 2 : (date('n') <= 9 ? 3 : 4));
    $ano = $_GET['ano'] ?? date('Y');
}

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

// Buscar perguntas
$stmt = $db->prepare("SELECT * FROM perguntas_avaliacao WHERE ativa = 1 ORDER BY categoria, numero");
$stmt->execute();
$perguntas = $stmt->fetchAll();

// Buscar respostas existentes se for edição
$respostas = [];
if ($avaliacao_id) {
    $stmt = $db->prepare("SELECT * FROM respostas_avaliacao WHERE avaliacao_id = ?");
    $stmt->execute([$avaliacao_id]);
    $respostas_array = $stmt->fetchAll();
    
    foreach ($respostas_array as $resposta) {
        $respostas[$resposta['pergunta_id']] = $resposta;
    }
}

// Processar formulário
if ($_POST) {
    try {
        $db->beginTransaction();
        
        // Criar ou atualizar avaliação
        if ($avaliacao_id) {
            $stmt = $db->prepare("
                UPDATE avaliacoes SET 
                observacoes_avaliador = ?, 
                observacoes_colaborador = ?,
                status = ?,
                updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $_POST['observacoes_avaliador'],
                $_POST['observacoes_colaborador'],
                $_POST['status'] ?? 'em_andamento',
                $avaliacao_id
            ]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO avaliacoes (colaborador_id, avaliador_id, trimestre, ano, observacoes_avaliador, observacoes_colaborador, status, data_inicio)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $colaborador_id,
                $_SESSION['user_id'],
                $trimestre,
                $ano,
                $_POST['observacoes_avaliador'],
                $_POST['observacoes_colaborador'],
                $_POST['status'] ?? 'em_andamento'
            ]);
            $avaliacao_id = $db->lastInsertId();
        }
        
        // Processar respostas
        $score_total = 0;
        foreach ($perguntas as $pergunta) {
            $nota = $_POST['pergunta_' . $pergunta['id']] ?? null;
            $justificativa = $_POST['justificativa_' . $pergunta['id']] ?? '';
            
            if ($nota !== '' && $nota !== null) {
                $score_total += intval($nota);
            }
            
            // Inserir ou atualizar resposta
            $stmt = $db->prepare("
                INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota, justificativa)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE nota = VALUES(nota), justificativa = VALUES(justificativa)
            ");
            $stmt->execute([
                $avaliacao_id,
                $pergunta['id'],
                $nota === '' ? null : $nota,
                $justificativa
            ]);
        }
        
        // Atualizar score total
        $stmt = $db->prepare("UPDATE avaliacoes SET score_total = ? WHERE id = ?");
        $stmt->execute([$score_total, $avaliacao_id]);
        
        // Se status for concluída, marcar data de conclusão
        if ($_POST['status'] == 'concluida') {
            $stmt = $db->prepare("UPDATE avaliacoes SET data_conclusao = NOW() WHERE id = ?");
            $stmt->execute([$avaliacao_id]);
        }
        
        $db->commit();
        
        $sucesso = true;
        
    } catch (Exception $e) {
        $db->rollBack();
        $erro = "Erro ao salvar avaliação: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avaliar Colaborador - Sistema de Avaliação</title>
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
        }

        .header h1 {
            color: #333;
            margin-bottom: 1rem;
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

        .form-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .instrucoes {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border-radius: 0 10px 10px 0;
        }

        .instrucoes h3 {
            color: #1976d2;
            margin-bottom: 1rem;
        }

        .instrucoes p, .instrucoes ul {
            color: #424242;
            line-height: 1.6;
            margin-bottom: 0.5rem;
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

        .pergunta-texto {
            color: #333;
            margin-bottom: 1rem;
            line-height: 1.6;
            font-weight: 500;
        }

        .resposta-container {
            display: flex;
            gap: 2rem;
            align-items: flex-start;
            flex-wrap: wrap;
        }

        .notas-container {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .nota-option {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .nota-option input[type="radio"] {
            width: 18px;
            height: 18px;
        }

        .nota-option label {
            font-weight: 600;
            color: #555;
            cursor: pointer;
        }

        .justificativa {
            flex: 1;
            min-width: 300px;
        }

        .justificativa textarea {
            width: 100%;
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            resize: vertical;
            min-height: 60px;
            font-family: inherit;
        }

        .observacoes {
            margin: 2rem 0;
        }

        .observacoes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        .observacao-item textarea {
            width: 100%;
            min-height: 120px;
            padding: 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-family: inherit;
            resize: vertical;
        }

        .observacao-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #333;
        }

        .score-container {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin: 2rem 0;
            text-align: center;
        }

        .score-display {
            font-size: 2rem;
            font-weight: bold;
            color: #2196f3;
            margin: 0.5rem 0;
        }

        .actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 2rem;
        }

        .btn {
            padding: 1rem 2rem;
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

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .colaborador-info {
                grid-template-columns: 1fr;
            }
            
            .observacoes-grid {
                grid-template-columns: 1fr;
            }
            
            .resposta-container {
                flex-direction: column;
                gap: 1rem;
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
            <h1>Avaliação Trimestral - <?php echo $trimestre; ?>º Trimestre <?php echo $ano; ?></h1>
            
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

        <?php if (isset($sucesso)): ?>
            <div class="alert alert-success">
                Avaliação salva com sucesso!
            </div>
        <?php endif; ?>

        <?php if (isset($erro)): ?>
            <div class="alert alert-danger">
                <?php echo $erro; ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <div class="instrucoes">
                <h3>Instruções para Avaliação</h3>
                <p>Os itens a seguir devem ser discutidos e preenchidos na presença do(a) colaborador(a) avaliado(a), preferencialmente em reunião privada. É fundamental garantir que o(a) colaborador(a) tenha conhecimento do parecer e possa realizar sua auto avaliação.</p>
                
                <p><strong>Procedimentos:</strong></p>
                <ul>
                    <li>Atribua uma nota de 1 a 10 pontos a cada item da tabela abaixo.</li>
                    <li>Some todas as notas e insira o total no campo "SCORE DO TRIMESTRE".</li>
                    <li>Caso o(a) colaborador(a) não atinja a nota mínima em algum item, deixe o campo de pontuação em branco e justifique no campo de observações.</li>
                </ul>
                
                <p><strong>Notas Importantes:</strong> Avalie apenas o período em que o(a) colaborador(a) esteve em atividade. Em casos de afastamento prolongado (ex.: superior a três meses), registre essa informação como justificativa.</p>
            </div>

            <form method="POST" id="avaliacaoForm">
                <?php 
                $categorias = [];
                foreach ($perguntas as $pergunta) {
                    $categorias[$pergunta['categoria']][] = $pergunta;
                }
                
                foreach ($categorias as $categoria => $perguntas_categoria): 
                ?>
                <div class="categoria">
                    <div class="categoria-header">
                        <h4><?php echo $categoria; ?></h4>
                    </div>
                    
                    <?php foreach ($perguntas_categoria as $pergunta): ?>
                    <div class="pergunta">
                        <div class="pergunta-texto">
                            <strong><?php echo $categoria . ' ' . $pergunta['numero']; ?>:</strong>
                            <?php echo $pergunta['pergunta']; ?>
                        </div>
                        
                        <div class="resposta-container">
                            <div class="notas-container">
                                <span style="margin-right: 1rem; font-weight: 600;">Nota:</span>
                                <?php for ($i = 1; $i <= 10; $i++): ?>
                                <div class="nota-option">
                                    <input type="radio" 
                                           id="pergunta_<?php echo $pergunta['id']; ?>_<?php echo $i; ?>" 
                                           name="pergunta_<?php echo $pergunta['id']; ?>" 
                                           value="<?php echo $i; ?>"
                                           <?php echo (isset($respostas[$pergunta['id']]) && $respostas[$pergunta['id']]['nota'] == $i) ? 'checked' : ''; ?>
                                           onchange="calcularScore()">
                                    <label for="pergunta_<?php echo $pergunta['id']; ?>_<?php echo $i; ?>"><?php echo $i; ?></label>
                                </div>
                                <?php endfor; ?>
                            </div>
                            
                            <div class="justificativa">
                                <textarea name="justificativa_<?php echo $pergunta['id']; ?>" 
                                          placeholder="Justificativa (obrigatória se não atingir nota mínima)"><?php echo $respostas[$pergunta['id']]['justificativa'] ?? ''; ?></textarea>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>

                <div class="score-container">
                    <h3>Score do Trimestre</h3>
                    <div class="score-display" id="scoreTotal">0</div>
                    <small>Pontuação máxima: 100 pontos</small>
                </div>

                <div class="observacoes">
                    <div class="observacoes-grid">
                        <div class="observacao-item">
                            <label for="observacoes_avaliador">Observações do Avaliador(a):</label>
                            <textarea name="observacoes_avaliador" id="observacoes_avaliador"><?php echo $avaliacao_id ? $avaliacao['observacoes_avaliador'] : ''; ?></textarea>
                        </div>
                        
                        <div class="observacao-item">
                            <label for="observacoes_colaborador">Observações do Colaborador(a) Avaliado(a):</label>
                            <textarea name="observacoes_colaborador" id="observacoes_colaborador"><?php echo $avaliacao_id ? $avaliacao['observacoes_colaborador'] : ''; ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="actions">
                    <button type="submit" name="status" value="em_andamento" class="btn btn-primary">
                        Salvar Rascunho
                    </button>
                    <button type="submit" name="status" value="concluida" class="btn btn-success">
                        Finalizar Avaliação
                    </button>
                    <a href="listar.php" class="btn btn-secondary">Cancelar</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function calcularScore() {
            let total = 0;
            const radios = document.querySelectorAll('input[type="radio"]:checked');
            
            radios.forEach(radio => {
                total += parseInt(radio.value);
            });
            
            document.getElementById('scoreTotal').textContent = total;
        }
        
        // Calcular score inicial
        document.addEventListener('DOMContentLoaded', function() {
            calcularScore();
        });
        
        // Validação do formulário
        document.getElementById('avaliacaoForm').addEventListener('submit', function(e) {
            const radios = document.querySelectorAll('input[type="radio"]');
            const perguntas = {};
            
            // Agrupar por pergunta
            radios.forEach(radio => {
                const perguntaId = radio.name.replace('pergunta_', '');
                if (!perguntas[perguntaId]) {
                    perguntas[perguntaId] = false;
                }
                if (radio.checked) {
                    perguntas[perguntaId] = true;
                }
            });
            
            // Verificar se todas as perguntas foram respondidas
            let perguntasSemResposta = [];
            Object.keys(perguntas).forEach(perguntaId => {
                if (!perguntas[perguntaId]) {
                    perguntasSemResposta.push(perguntaId);
                }
            });
            
            if (perguntasSemResposta.length > 0 && e.submitter.value === 'concluida') {
                e.preventDefault();
                alert('Por favor, responda todas as perguntas antes de finalizar a avaliação.');
                return false;
            }
        });
    </script>
</body>
</html>
