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
           av.nome as avaliador_nome, av.matricula as avaliador_matricula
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
    die("Avaliação não encontrada ou você não tem permissão para visualizá-la.");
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

// Configurar headers para PDF
header('Content-Type: text/html; charset=utf-8');

// Se for solicitado download, configurar headers apropriados
if (isset($_GET['download'])) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="avaliacao_' . $avaliacao['colaborador_matricula'] . '_' . $avaliacao['trimestre'] . 'T' . $avaliacao['ano'] . '.pdf"');
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avaliação Trimestral - <?php echo $avaliacao['colaborador_nome']; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            line-height: 1.4;
            color: #333;
            background: white;
            padding: 20px;
        }

        .no-print {
            display: block;
        }

        @media print {
            .no-print {
                display: none;
            }
            body {
                padding: 0;
            }
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #333;
            padding-bottom: 20px;
        }

        .header h1 {
            font-size: 24px;
            margin-bottom: 10px;
            color: #2c3e50;
        }

        .header h2 {
            font-size: 18px;
            color: #7f8c8d;
            font-weight: normal;
        }

        .info-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        .info-group {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #dee2e6;
        }

        .info-group h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 16px;
            border-bottom: 1px solid #bdc3c7;
            padding-bottom: 5px;
        }

        .info-item {
            display: flex;
            margin-bottom: 8px;
        }

        .info-item label {
            font-weight: bold;
            min-width: 80px;
            color: #34495e;
        }

        .info-item span {
            color: #2c3e50;
        }

        .instrucoes {
            background: #e8f4f8;
            border: 1px solid #b8dce8;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .instrucoes h3 {
            color: #2980b9;
            margin-bottom: 15px;
        }

        .instrucoes p, .instrucoes ul {
            margin-bottom: 10px;
            color: #2c3e50;
        }

        .instrucoes ul {
            padding-left: 20px;
        }

        .categoria {
            margin-bottom: 25px;
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
        }

        .categoria-header {
            background: #34495e;
            color: white;
            padding: 12px 20px;
            font-weight: bold;
            font-size: 16px;
        }

        .pergunta {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
        }

        .pergunta:last-child {
            border-bottom: none;
        }

        .pergunta-numero {
            font-weight: bold;
            color: #2980b9;
            margin-bottom: 8px;
        }

        .pergunta-texto {
            margin-bottom: 12px;
            color: #2c3e50;
            line-height: 1.5;
        }

        .resposta {
            display: flex;
            gap: 20px;
            align-items: flex-start;
        }

        .nota {
            background: #3498db;
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
            min-width: 60px;
            text-align: center;
        }

        .nota.sem-nota {
            background: #95a5a6;
        }

        .justificativa {
            flex: 1;
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #dee2e6;
            min-height: 40px;
        }

        .score-section {
            background: #2c3e50;
            color: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            margin: 30px 0;
        }

        .score-section h3 {
            margin-bottom: 10px;
            font-size: 18px;
        }

        .score-total {
            font-size: 36px;
            font-weight: bold;
            margin: 10px 0;
        }

        .score-max {
            font-size: 14px;
            opacity: 0.8;
        }

        .observacoes-section {
            margin-top: 30px;
        }

        .observacoes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .observacao-item {
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
        }

        .observacao-header {
            background: #f8f9fa;
            padding: 12px 15px;
            font-weight: bold;
            color: #2c3e50;
            border-bottom: 1px solid #ddd;
        }

        .observacao-content {
            padding: 15px;
            min-height: 100px;
            color: #2c3e50;
            line-height: 1.5;
        }

        .assinaturas {
            margin-top: 40px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
        }

        .assinatura {
            text-align: center;
            padding-top: 40px;
            border-top: 1px solid #333;
        }

        .assinatura-nome {
            font-weight: bold;
            margin-bottom: 5px;
        }

        .assinatura-cargo {
            color: #666;
            font-size: 14px;
        }

        .rodape {
            margin-top: 40px;
            text-align: center;
            color: #666;
            font-size: 12px;
            border-top: 1px solid #ddd;
            padding-top: 20px;
        }

        .actions {
            text-align: center;
            margin-bottom: 20px;
        }

        .btn {
            display: inline-block;
            padding: 10px 20px;
            margin: 0 10px;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            font-weight: bold;
        }

        .btn:hover {
            background: #2980b9;
        }

        .btn-secondary {
            background: #95a5a6;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        @media (max-width: 768px) {
            .info-section,
            .observacoes-grid,
            .assinaturas {
                grid-template-columns: 1fr;
            }
            
            .resposta {
                flex-direction: column;
                gap: 10px;
            }
        }
    </style>
    <script>
        function imprimirPagina() {
            window.print();
        }
        
        function voltarPagina() {
            window.history.back();
        }
    </script>
</head>
<body>
    <div class="actions no-print">
        <a href="javascript:imprimirPagina()" class="btn">🖨️ Imprimir</a>
        <a href="javascript:voltarPagina()" class="btn btn-secondary">← Voltar</a>
    </div>

    <div class="header">
        <h1>AVALIAÇÃO TRIMESTRAL DE DESEMPENHO</h1>
        <h2><?php echo $avaliacao['trimestre']; ?>º Trimestre de <?php echo $avaliacao['ano']; ?></h2>
    </div>

    <div class="info-section">
        <div class="info-group">
            <h3>Dados do Colaborador Avaliado</h3>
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
            <h3>Dados do Avaliador</h3>
            <div class="info-item">
                <label>Nome:</label>
                <span><?php echo $avaliacao['avaliador_nome']; ?></span>
            </div>
            <div class="info-item">
                <label>Matrícula:</label>
                <span><?php echo $avaliacao['avaliador_matricula']; ?></span>
            </div>
            <div class="info-item">
                <label>Data:</label>
                <span><?php echo date('d/m/Y', strtotime($avaliacao['data_conclusao'] ?? $avaliacao['created_at'])); ?></span>
            </div>
            <div class="info-item">
                <label>Status:</label>
                <span><?php echo ucfirst($avaliacao['status']); ?></span>
            </div>
        </div>
    </div>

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

    <?php foreach ($categorias as $categoria => $perguntas): ?>
    <div class="categoria">
        <div class="categoria-header">
            <?php echo strtoupper($categoria); ?>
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

    <div class="score-section">
        <h3>SCORE DO TRIMESTRE</h3>
        <div class="score-total"><?php echo $avaliacao['score_total']; ?></div>
        <div class="score-max">Pontuação máxima: 100 pontos</div>
    </div>

    <div class="observacoes-section">
        <div class="observacoes-grid">
            <div class="observacao-item">
                <div class="observacao-header">
                    OBSERVAÇÕES DO AVALIADOR(A)
                </div>
                <div class="observacao-content">
                    <?php echo $avaliacao['observacoes_avaliador'] ? nl2br(htmlspecialchars($avaliacao['observacoes_avaliador'])) : '—'; ?>
                </div>
            </div>
            
            <div class="observacao-item">
                <div class="observacao-header">
                    OBSERVAÇÕES DO COLABORADOR(A) AVALIADO(A)
                </div>
                <div class="observacao-content">
                    <?php echo $avaliacao['observacoes_colaborador'] ? nl2br(htmlspecialchars($avaliacao['observacoes_colaborador'])) : '—'; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="assinaturas">
        <div class="assinatura">
            <div class="assinatura-nome"><?php echo $avaliacao['avaliador_nome']; ?></div>
            <div class="assinatura-cargo">Avaliador(a)</div>
        </div>
        
        <div class="assinatura">
            <div class="assinatura-nome"><?php echo $avaliacao['colaborador_nome']; ?></div>
            <div class="assinatura-cargo">Colaborador(a) Avaliado(a)</div>
        </div>
    </div>

    <div class="rodape">
        <p>Documento gerado pelo Sistema de Avaliação Trimestral em <?php echo date('d/m/Y H:i'); ?></p>
        <p>Esta avaliação é confidencial e deve ser arquivada no prontuário do colaborador</p>
    </div>
</body>
</html>
