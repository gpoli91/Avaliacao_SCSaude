<?php
require_once '../config/database.php';
verificarLogin();
verificarPermissao('superintendente');

$database = new Database();
$db = $database->getConnection();

$acao = $_GET['acao'] ?? 'listar';
$tipo = $_GET['tipo'] ?? 'colaboradores';

// Processar formulários
if ($_POST) {
    try {
        $db->beginTransaction();
        
        if ($tipo == 'colaboradores') {
            if (isset($_POST['salvar_colaborador'])) {
                $id = $_POST['id'] ?? null;
                $nome = sanitize($_POST['nome']);
                $matricula = sanitize($_POST['matricula']);
                $setor_id = $_POST['setor_id'];
                $funcao_id = $_POST['funcao_id'];
                $nivel = $_POST['nivel'];
                $supervisor_id = $_POST['supervisor_id'] ?: null;
                
                if ($id) {
                    // Atualizar
                    $stmt = $db->prepare("
                        UPDATE colaboradores SET nome = ?, matricula = ?, setor_id = ?, 
                               funcao_id = ?, nivel = ?, supervisor_id = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $matricula, $setor_id, $funcao_id, $nivel, $supervisor_id, $id]);
                } else {
                    // Inserir
                    $stmt = $db->prepare("
                        INSERT INTO colaboradores (nome, matricula, setor_id, funcao_id, nivel, supervisor_id)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$nome, $matricula, $setor_id, $funcao_id, $nivel, $supervisor_id]);
                }
                
                $sucesso = "Colaborador salvo com sucesso!";
            }
        } elseif ($tipo == 'setores') {
            if (isset($_POST['salvar_setor'])) {
                $id = $_POST['id'] ?? null;
                $nome = sanitize($_POST['nome']);
                $descricao = sanitize($_POST['descricao']);
                
                if ($id) {
                    $stmt = $db->prepare("UPDATE setores SET nome = ?, descricao = ? WHERE id = ?");
                    $stmt->execute([$nome, $descricao, $id]);
                } else {
                    $stmt = $db->prepare("INSERT INTO setores (nome, descricao) VALUES (?, ?)");
                    $stmt->execute([$nome, $descricao]);
                }
                
                $sucesso = "Setor salvo com sucesso!";
            }
        } elseif ($tipo == 'funcoes') {
            if (isset($_POST['salvar_funcao'])) {
                $id = $_POST['id'] ?? null;
                $nome = sanitize($_POST['nome']);
                $nivel = $_POST['nivel'];
                
                if ($id) {
                    $stmt = $db->prepare("UPDATE funcoes SET nome = ?, nivel = ? WHERE id = ?");
                    $stmt->execute([$nome, $nivel, $id]);
                } else {
                    $stmt = $db->prepare("INSERT INTO funcoes (nome, nivel) VALUES (?, ?)");
                    $stmt->execute([$nome, $nivel]);
                }
                
                $sucesso = "Função salva com sucesso!";
            }
        }
        
        $db->commit();
        
    } catch (Exception $e) {
        $db->rollBack();
        $erro = "Erro ao salvar: " . $e->getMessage();
    }
}

// Buscar dados para edição
$item_edicao = null;
if ($acao == 'editar' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    if ($tipo == 'colaboradores') {
        $stmt = $db->prepare("SELECT * FROM colaboradores WHERE id = ?");
    } elseif ($tipo == 'setores') {
        $stmt = $db->prepare("SELECT * FROM setores WHERE id = ?");
    } elseif ($tipo == 'funcoes') {
        $stmt = $db->prepare("SELECT * FROM funcoes WHERE id = ?");
    }
    
    $stmt->execute([$id]);
    $item_edicao = $stmt->fetch();
}

// Buscar dados para listagem
if ($tipo == 'colaboradores') {
    $stmt = $db->prepare("
        SELECT c.*, s.nome as setor_nome, f.nome as funcao_nome, 
               sup.nome as supervisor_nome
        FROM colaboradores c 
        LEFT JOIN setores s ON c.setor_id = s.id 
        LEFT JOIN funcoes f ON c.funcao_id = f.id 
        LEFT JOIN colaboradores sup ON c.supervisor_id = sup.id
        ORDER BY c.nome
    ");
    $stmt->execute();
    $colaboradores = $stmt->fetchAll();
    
    // Buscar setores e funções para formulário
    $stmt = $db->prepare("SELECT * FROM setores ORDER BY nome");
    $stmt->execute();
    $setores = $stmt->fetchAll();
    
    $stmt = $db->prepare("SELECT * FROM funcoes ORDER BY nome");
    $stmt->execute();
    $funcoes = $stmt->fetchAll();
    
    // Buscar supervisores potenciais
    $stmt = $db->prepare("
        SELECT id, nome, nivel FROM colaboradores 
        WHERE nivel IN ('superintendente', 'gerente', 'supervisor') 
        ORDER BY nivel, nome
    ");
    $stmt->execute();
    $supervisores = $stmt->fetchAll();
    
} elseif ($tipo == 'setores') {
    $stmt = $db->prepare("SELECT * FROM setores ORDER BY nome");
    $stmt->execute();
    $setores = $stmt->fetchAll();
    
} elseif ($tipo == 'funcoes') {
    $stmt = $db->prepare("SELECT * FROM funcoes ORDER BY nivel, nome");
    $stmt->execute();
    $funcoes = $stmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastros - Sistema de Avaliação</title>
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

        .nav-links a:hover, .nav-links a.active {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }

        .tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .tab {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 1rem 2rem;
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 600;
        }

        .tab.active {
            background: rgba(255, 255, 255, 0.4);
            transform: translateY(-2px);
        }

        .tab:hover {
            background: rgba(255, 255, 255, 0.3);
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

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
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

        .form-group input, .form-group select, .form-group textarea {
            padding: 0.8rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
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

        .btn-warning {
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
            color: white;
        }

        .btn-secondary {
            background: #6c757d;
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

        .status-ativo { color: #4caf50; font-weight: 600; }
        .status-inativo { color: #f44336; font-weight: 600; }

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

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #eee;
        }

        .actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .tabs {
                flex-direction: column;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .table {
                font-size: 0.9rem;
            }
            
            .form-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Gerenciar Cadastros</h1>
            <p>Configure colaboradores, setores e funções do sistema</p>
        </div>

        <div class="nav-links">
            <a href="../index.php">← Voltar ao Dashboard</a>
        </div>

        <div class="tabs">
            <a href="?tipo=colaboradores" class="tab <?php echo $tipo == 'colaboradores' ? 'active' : ''; ?>">
                👥 Colaboradores
            </a>
            <a href="?tipo=setores" class="tab <?php echo $tipo == 'setores' ? 'active' : ''; ?>">
                🏢 Setores
            </a>
            <a href="?tipo=funcoes" class="tab <?php echo $tipo == 'funcoes' ? 'active' : ''; ?>">
                💼 Funções
            </a>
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

        <?php if ($tipo == 'colaboradores'): ?>
            <!-- Formulário de Colaboradores -->
            <?php if ($acao == 'novo' || $acao == 'editar'): ?>
            <div class="section">
                <h2><?php echo $acao == 'novo' ? 'Novo Colaborador' : 'Editar Colaborador'; ?></h2>
                
                <form method="POST">
                    <?php if ($item_edicao): ?>
                        <input type="hidden" name="id" value="<?php echo $item_edicao['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nome">Nome Completo *</label>
                            <input type="text" id="nome" name="nome" required 
                                   value="<?php echo $item_edicao['nome'] ?? ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="matricula">Matrícula *</label>
                            <input type="text" id="matricula" name="matricula" required 
                                   value="<?php echo $item_edicao['matricula'] ?? ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="setor_id">Setor *</label>
                            <select id="setor_id" name="setor_id" required>
                                <option value="">Selecione um setor</option>
                                <?php foreach ($setores as $setor): ?>
                                    <option value="<?php echo $setor['id']; ?>" 
                                            <?php echo ($item_edicao['setor_id'] ?? '') == $setor['id'] ? 'selected' : ''; ?>>
                                        <?php echo $setor['nome']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="funcao_id">Função *</label>
                            <select id="funcao_id" name="funcao_id" required>
                                <option value="">Selecione uma função</option>
                                <?php foreach ($funcoes as $funcao): ?>
                                    <option value="<?php echo $funcao['id']; ?>" 
                                            <?php echo ($item_edicao['funcao_id'] ?? '') == $funcao['id'] ? 'selected' : ''; ?>>
                                        <?php echo $funcao['nome'] . ' (' . ucfirst($funcao['nivel']) . ')'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="nivel">Nível Hierárquico *</label>
                            <select id="nivel" name="nivel" required>
                                <option value="">Selecione o nível</option>
                                <option value="superintendente" <?php echo ($item_edicao['nivel'] ?? '') == 'superintendente' ? 'selected' : ''; ?>>Superintendente</option>
                                <option value="gerente" <?php echo ($item_edicao['nivel'] ?? '') == 'gerente' ? 'selected' : ''; ?>>Gerente</option>
                                <option value="supervisor" <?php echo ($item_edicao['nivel'] ?? '') == 'supervisor' ? 'selected' : ''; ?>>Supervisor</option>
                                <option value="colaborador" <?php echo ($item_edicao['nivel'] ?? '') == 'colaborador' ? 'selected' : ''; ?>>Colaborador</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="supervisor_id">Supervisor (opcional)</label>
                            <select id="supervisor_id" name="supervisor_id">
                                <option value="">Selecione um supervisor</option>
                                <?php foreach ($supervisores as $supervisor): ?>
                                    <option value="<?php echo $supervisor['id']; ?>" 
                                            <?php echo ($item_edicao['supervisor_id'] ?? '') == $supervisor['id'] ? 'selected' : ''; ?>>
                                        <?php echo $supervisor['nome'] . ' (' . ucfirst($supervisor['nivel']) . ')'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="?tipo=colaboradores" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" name="salvar_colaborador" class="btn btn-success">
                            Salvar Colaborador
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Listagem de Colaboradores -->
            <?php if ($acao == 'listar'): ?>
            <div class="section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <h2>Lista de Colaboradores</h2>
                    <a href="?tipo=colaboradores&acao=novo" class="btn btn-primary">
                        + Novo Colaborador
                    </a>
                </div>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Matrícula</th>
                                <th>Setor</th>
                                <th>Função</th>
                                <th>Nível</th>
                                <th>Supervisor</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($colaboradores as $colaborador): ?>
                            <tr>
                                <td><strong><?php echo $colaborador['nome']; ?></strong></td>
                                <td><?php echo $colaborador['matricula']; ?></td>
                                <td><?php echo $colaborador['setor_nome'] ?? '—'; ?></td>
                                <td><?php echo $colaborador['funcao_nome'] ?? '—'; ?></td>
                                <td>
                                    <span class="nivel-badge nivel-<?php echo $colaborador['nivel']; ?>">
                                        <?php echo ucfirst($colaborador['nivel']); ?>
                                    </span>
                                </td>
                                <td><?php echo $colaborador['supervisor_nome'] ?? '—'; ?></td>
                                <td>
                                    <span class="status-<?php echo $colaborador['ativo'] ? 'ativo' : 'inativo'; ?>">
                                        <?php echo $colaborador['ativo'] ? 'Ativo' : 'Inativo'; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="?tipo=colaboradores&acao=editar&id=<?php echo $colaborador['id']; ?>" 
                                           class="btn btn-warning btn-sm">
                                            Editar
                                        </a>
                                        <?php if ($colaborador['ativo']): ?>
                                            <a href="?tipo=colaboradores&acao=desativar&id=<?php echo $colaborador['id']; ?>" 
                                               class="btn btn-danger btn-sm"
                                               onclick="return confirm('Desativar este colaborador?')">
                                                Desativar
                                            </a>
                                        <?php else: ?>
                                            <a href="?tipo=colaboradores&acao=ativar&id=<?php echo $colaborador['id']; ?>" 
                                               class="btn btn-success btn-sm">
                                                Ativar
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif ($tipo == 'setores'): ?>
            <!-- Formulário de Setores -->
            <?php if ($acao == 'novo' || $acao == 'editar'): ?>
            <div class="section">
                <h2><?php echo $acao == 'novo' ? 'Novo Setor' : 'Editar Setor'; ?></h2>
                
                <form method="POST">
                    <?php if ($item_edicao): ?>
                        <input type="hidden" name="id" value="<?php echo $item_edicao['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nome">Nome do Setor *</label>
                            <input type="text" id="nome" name="nome" required 
                                   value="<?php echo $item_edicao['nome'] ?? ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="descricao">Descrição</label>
                            <textarea id="descricao" name="descricao"><?php echo $item_edicao['descricao'] ?? ''; ?></textarea>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="?tipo=setores" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" name="salvar_setor" class="btn btn-success">
                            Salvar Setor
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Listagem de Setores -->
            <?php if ($acao == 'listar'): ?>
            <div class="section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <h2>Lista de Setores</h2>
                    <a href="?tipo=setores&acao=novo" class="btn btn-primary">
                        + Novo Setor
                    </a>
                </div>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Descrição</th>
                                <th>Criado em</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($setores as $setor): ?>
                            <tr>
                                <td><strong><?php echo $setor['nome']; ?></strong></td>
                                <td><?php echo $setor['descricao'] ?? '—'; ?></td>
                                <td><?php echo date('d/m/Y', strtotime($setor['created_at'])); ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="?tipo=setores&acao=editar&id=<?php echo $setor['id']; ?>" 
                                           class="btn btn-warning btn-sm">
                                            Editar
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif ($tipo == 'funcoes'): ?>
            <!-- Formulário de Funções -->
            <?php if ($acao == 'novo' || $acao == 'editar'): ?>
            <div class="section">
                <h2><?php echo $acao == 'novo' ? 'Nova Função' : 'Editar Função'; ?></h2>
                
                <form method="POST">
                    <?php if ($item_edicao): ?>
                        <input type="hidden" name="id" value="<?php echo $item_edicao['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nome">Nome da Função *</label>
                            <input type="text" id="nome" name="nome" required 
                                   value="<?php echo $item_edicao['nome'] ?? ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="nivel">Nível Hierárquico *</label>
                            <select id="nivel" name="nivel" required>
                                <option value="">Selecione o nível</option>
                                <option value="superintendente" <?php echo ($item_edicao['nivel'] ?? '') == 'superintendente' ? 'selected' : ''; ?>>Superintendente</option>
                                <option value="gerente" <?php echo ($item_edicao['nivel'] ?? '') == 'gerente' ? 'selected' : ''; ?>>Gerente</option>
                                <option value="supervisor" <?php echo ($item_edicao['nivel'] ?? '') == 'supervisor' ? 'selected' : ''; ?>>Supervisor</option>
                                <option value="colaborador" <?php echo ($item_edicao['nivel'] ?? '') == 'colaborador' ? 'selected' : ''; ?>>Colaborador</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="?tipo=funcoes" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" name="salvar_funcao" class="btn btn-success">
                            Salvar Função
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Listagem de Funções -->
            <?php if ($acao == 'listar'): ?>
            <div class="section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <h2>Lista de Funções</h2>
                    <a href="?tipo=funcoes&acao=novo" class="btn btn-primary">
                        + Nova Função
                    </a>
                </div>
                
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Nível Hierárquico</th>
                                <th>Criado em</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($funcoes as $funcao): ?>
                            <tr>
                                <td><strong><?php echo $funcao['nome']; ?></strong></td>
                                <td>
                                    <span class="nivel-badge nivel-<?php echo $funcao['nivel']; ?>">
                                        <?php echo ucfirst($funcao['nivel']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d/m/Y', strtotime($funcao['created_at'])); ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="?tipo=funcoes&acao=editar&id=<?php echo $funcao['id']; ?>" 
                                           class="btn btn-warning btn-sm">
                                            Editar
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>

<?php
// Processar ações de ativar/desativar colaborador
if (isset($_GET['acao']) && in_array($_GET['acao'], ['ativar', 'desativar']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    $ativo = $_GET['acao'] == 'ativar' ? 1 : 0;
    
    $stmt = $db->prepare("UPDATE colaboradores SET ativo = ? WHERE id = ?");
    if ($stmt->execute([$ativo, $id])) {
        header("Location: ?tipo=colaboradores");
        exit();
    }
}
?>
