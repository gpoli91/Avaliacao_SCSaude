<?php
$page_title = 'Gerenciamento de Usuários';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

// Verificar permissão (apenas TI)
if (!hasPermission(1)) {
    showMessage('danger', 'Você não tem permissão para acessar esta página.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$db = getDB();

// Filtros
$filtro_perfil = (int)($_GET['perfil'] ?? 0);
$filtro_setor = (int)($_GET['setor'] ?? 0);
$filtro_status = $_GET['status'] ?? '';
$filtro_busca = cleanInput($_GET['busca'] ?? '');

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'create':
                $nome = cleanInput($_POST['nome'] ?? '');
                $email = cleanInput($_POST['email'] ?? '');
                $perfil_id = (int)($_POST['perfil_id'] ?? 5);
                $setor_id = (int)($_POST['setor_id'] ?? 0) ?: null;
                $funcao_id = (int)($_POST['funcao_id'] ?? 0) ?: null;
                $data_admissao = convertDateToDB($_POST['data_admissao'] ?? '');
                $supervisor_id = (int)($_POST['supervisor_id'] ?? 0) ?: null;
                
                if (empty($nome) || empty($email)) {
                    showMessage('danger', 'Nome e email são obrigatórios.');
                } elseif (!isValidEmail($email)) {
                    showMessage('danger', 'Email inválido.');
                } else {
                    try {
                        // Verificar se o email já existe
                        $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
                        $stmt->execute([$email]);
                        if ($stmt->fetch()) {
                            showMessage('danger', 'Este email já está cadastrado.');
                        } else {
                            // Senha temporária
                            $senha_temporaria = 'scsaude123';
                            $senha_hash = hashPassword($senha_temporaria);
                            
                            $stmt = $db->prepare("
                                INSERT INTO usuarios (nome, email, senha, perfil_id, setor_id, funcao_id, data_admissao, supervisor_id, primeiro_acesso) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                            ");
                            $stmt->execute([$nome, $email, $senha_hash, $perfil_id, $setor_id, $funcao_id, $data_admissao, $supervisor_id]);
                            
                            logAction('Usuário criado', 'usuarios', $db->lastInsertId(), null, 
                                compact('nome', 'email', 'perfil_id', 'setor_id', 'funcao_id'));
                            showMessage('success', "Usuário criado com sucesso! Senha temporária: $senha_temporaria");
                        }
                    } catch (Exception $e) {
                        error_log("Erro ao criar usuário: " . $e->getMessage());
                        showMessage('danger', 'Erro ao criar usuário.');
                    }
                }
                break;
                
            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $nome = cleanInput($_POST['nome'] ?? '');
                $email = cleanInput($_POST['email'] ?? '');
                $perfil_id = (int)($_POST['perfil_id'] ?? 5);
                $setor_id = (int)($_POST['setor_id'] ?? 0) ?: null;
                $funcao_id = (int)($_POST['funcao_id'] ?? 0) ?: null;
                $data_admissao = convertDateToDB($_POST['data_admissao'] ?? '');
                $supervisor_id = (int)($_POST['supervisor_id'] ?? 0) ?: null;
                
                if ($id <= 0 || empty($nome) || empty($email)) {
                    showMessage('danger', 'Dados inválidos.');
                } elseif (!isValidEmail($email)) {
                    showMessage('danger', 'Email inválido.');
                } else {
                    try {
                        // Verificar se o email já existe em outro usuário
                        $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ? AND id != ?");
                        $stmt->execute([$email, $id]);
                        if ($stmt->fetch()) {
                            showMessage('danger', 'Este email já está sendo usado por outro usuário.');
                        } else {
                            // Buscar dados anteriores
                            $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
                            $stmt->execute([$id]);
                            $dados_anteriores = $stmt->fetch();
                            
                            // Atualizar
                            $stmt = $db->prepare("
                                UPDATE usuarios 
                                SET nome = ?, email = ?, perfil_id = ?, setor_id = ?, funcao_id = ?, 
                                    data_admissao = ?, supervisor_id = ?, updated_at = NOW() 
                                WHERE id = ?
                            ");
                            $stmt->execute([$nome, $email, $perfil_id, $setor_id, $funcao_id, $data_admissao, $supervisor_id, $id]);
                            
                            logAction('Usuário atualizado', 'usuarios', $id, $dados_anteriores, 
                                compact('nome', 'email', 'perfil_id', 'setor_id', 'funcao_id'));
                            showMessage('success', 'Usuário atualizado com sucesso!');
                        }
                    } catch (Exception $e) {
                        error_log("Erro ao atualizar usuário: " . $e->getMessage());
                        showMessage('danger', 'Erro ao atualizar usuário.');
                    }
                }
                break;
                
            case 'toggle_status':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } elseif ($id == $_SESSION['user_id']) {
                    showMessage('danger', 'Você não pode desativar sua própria conta.');
                } else {
                    try {
                        $stmt = $db->prepare("UPDATE usuarios SET ativo = NOT ativo WHERE id = ?");
                        $stmt->execute([$id]);
                        
                        logAction('Status do usuário alterado', 'usuarios', $id);
                        showMessage('success', 'Status do usuário alterado com sucesso!');
                    } catch (Exception $e) {
                        error_log("Erro ao alterar status: " . $e->getMessage());
                        showMessage('danger', 'Erro ao alterar status do usuário.');
                    }
                }
                break;
                
            case 'reset_password':
                $id = (int)($_POST['id'] ?? 0);
                
                if ($id <= 0) {
                    showMessage('danger', 'ID inválido.');
                } else {
                    try {
                        $nova_senha = 'scsaude123';
                        $senha_hash = hashPassword($nova_senha);
                        
                        $stmt = $db->prepare("UPDATE usuarios SET senha = ?, primeiro_acesso = 1 WHERE id = ?");
                        $stmt->execute([$senha_hash, $id]);
                        
                        logAction('Senha resetada', 'usuarios', $id);
                        showMessage('success', "Senha resetada com sucesso! Nova senha: $nova_senha");
                    } catch (Exception $e) {
                        error_log("Erro ao resetar senha: " . $e->getMessage());
                        showMessage('danger', 'Erro ao resetar senha.');
                    }
                }
                break;
        }
    }
}

// Buscar dados para dropdowns
try {
    // Perfis
    $stmt = $db->prepare("SELECT * FROM perfis ORDER BY nivel");
    $stmt->execute();
    $perfis = $stmt->fetchAll();
    
    // Setores
    $stmt = $db->prepare("SELECT * FROM setores WHERE ativo = 1 ORDER BY nome");
    $stmt->execute();
    $setores = $stmt->fetchAll();
    
    // Funções
    $stmt = $db->prepare("
        SELECT f.*, s.nome as setor_nome 
        FROM funcoes f 
        JOIN setores s ON f.setor_id = s.id 
        WHERE f.ativo = 1 
        ORDER BY s.nome, f.nome
    ");
    $stmt->execute();
    $funcoes = $stmt->fetchAll();
    
    // Supervisores potenciais
    $stmt = $db->prepare("
        SELECT u.id, u.nome, s.nome as setor_nome 
        FROM usuarios u 
        LEFT JOIN setores s ON u.setor_id = s.id 
        WHERE u.ativo = 1 AND u.perfil_id <= 4 
        ORDER BY u.nome
    ");
    $stmt->execute();
    $supervisores = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Erro ao buscar dados para dropdowns: " . $e->getMessage());
    $perfis = $setores = $funcoes = $supervisores = [];
}

// Construir query de usuários
$where_conditions = ['1=1'];
$params = [];

if ($filtro_perfil > 0) {
    $where_conditions[] = 'u.perfil_id = ?';
    $params[] = $filtro_perfil;
}

if ($filtro_setor > 0) {
    $where_conditions[] = 'u.setor_id = ?';
    $params[] = $filtro_setor;
}

if ($filtro_status === 'ativo') {
    $where_conditions[] = 'u.ativo = 1';
} elseif ($filtro_status === 'inativo') {
    $where_conditions[] = 'u.ativo = 0';
}

if (!empty($filtro_busca)) {
    $where_conditions[] = '(u.nome LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $filtro_busca . '%';
    $params[] = '%' . $filtro_busca . '%';
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Buscar usuários
try {
    $stmt = $db->prepare("
        SELECT u.*, 
               p.nome as perfil_nome, p.nivel as perfil_nivel,
               s.nome as setor_nome,
               f.nome as funcao_nome,
               supervisor.nome as supervisor_nome,
               COUNT(subordinados.id) as total_subordinados
        FROM usuarios u
        LEFT JOIN perfis p ON u.perfil_id = p.id
        LEFT JOIN setores s ON u.setor_id = s.id
        LEFT JOIN funcoes f ON u.funcao_id = f.id
        LEFT JOIN usuarios supervisor ON u.supervisor_id = supervisor.id
        LEFT JOIN usuarios subordinados ON u.id = subordinados.supervisor_id AND subordinados.ativo = 1
        $where_clause
        GROUP BY u.id
        ORDER BY u.nome
    ");
    $stmt->execute($params);
    $usuarios = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar usuários: " . $e->getMessage());
    $usuarios = [];
    showMessage('danger', 'Erro ao carregar usuários.');
}

// Estatísticas
$total_usuarios = count($usuarios);
$usuarios_ativos = count(array_filter($usuarios, fn($u) => $u['ativo']));
$usuarios_inativos = $total_usuarios - $usuarios_ativos;
$primeiro_acesso = count(array_filter($usuarios, fn($u) => $u['primeiro_acesso']));
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-users-cog"></i> Gerenciamento de Usuários
                </h2>
                <p class="text-muted mb-0">Administração completa de usuários do sistema</p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/usuarios/logs.php" class="btn btn-outline-secondary">
                    <i class="fas fa-history"></i> Logs
                </a>
                <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#usuarioModal" onclick="openUsuarioModal()">
                    <i class="fas fa-plus"></i> Novo Usuário
                </button>
            </div>
        </div>
        
        <!-- Estatísticas -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-sc-blue"><?php echo $total_usuarios; ?></h3>
                        <p class="mb-0">Total de Usuários</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-success"><?php echo $usuarios_ativos; ?></h3>
                        <p class="mb-0">Usuários Ativos</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-secondary"><?php echo $usuarios_inativos; ?></h3>
                        <p class="mb-0">Usuários Inativos</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-warning"><?php echo $primeiro_acesso; ?></h3>
                        <p class="mb-0">Primeiro Acesso</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-filter"></i> Filtros
                </h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-2">
                        <label for="perfil" class="form-label-sc">Perfil</label>
                        <select class="form-select form-control-sc" id="perfil" name="perfil">
                            <option value="">Todos</option>
                            <?php foreach ($perfis as $perfil): ?>
                                <option value="<?php echo $perfil['id']; ?>" 
                                        <?php echo $filtro_perfil == $perfil['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($perfil['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="setor" class="form-label-sc">Setor</label>
                        <select class="form-select form-control-sc" id="setor" name="setor">
                            <option value="">Todos</option>
                            <?php foreach ($setores as $setor): ?>
                                <option value="<?php echo $setor['id']; ?>" 
                                        <?php echo $filtro_setor == $setor['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($setor['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="status" class="form-label-sc">Status</label>
                        <select class="form-select form-control-sc" id="status" name="status">
                            <option value="">Todos</option>
                            <option value="ativo" <?php echo $filtro_status === 'ativo' ? 'selected' : ''; ?>>Ativo</option>
                            <option value="inativo" <?php echo $filtro_status === 'inativo' ? 'selected' : ''; ?>>Inativo</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label for="busca" class="form-label-sc">Buscar</label>
                        <input type="text" class="form-control form-control-sc" id="busca" name="busca" 
                               placeholder="Nome ou email" value="<?php echo htmlspecialchars($filtro_busca); ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sc-outline">
                                <i class="fas fa-search"></i> Filtrar
                            </button>
                            <?php if ($filtro_perfil || $filtro_setor || $filtro_status || $filtro_busca): ?>
                                <a href="/avaliacao-scsaude/modules/usuarios/index.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="fas fa-times"></i> Limpar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Lista de Usuários -->
        <div class="card card-sc">
            <div class="card-body">
                <?php if (empty($usuarios)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum usuário encontrado</h5>
                        <p class="text-muted">
                            <?php if ($filtro_perfil || $filtro_setor || $filtro_status || $filtro_busca): ?>
                                Tente ajustar os filtros ou 
                                <a href="/avaliacao-scsaude/modules/usuarios/index.php">remover filtros</a>
                            <?php else: ?>
                                <button type="button" class="btn btn-sc-primary" data-bs-toggle="modal" data-bs-target="#usuarioModal" onclick="openUsuarioModal()">
                                    <i class="fas fa-plus"></i> Criar primeiro usuário
                                </button>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Usuário</th>
                                    <th>Email</th>
                                    <th>Perfil</th>
                                    <th>Setor/Função</th>
                                    <th>Supervisor</th>
                                    <th>Subordinados</th>
                                    <th>Status</th>
                                    <th>Último Acesso</th>
                                    <th class="no-sort">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usuarios as $usuario): ?>
                                    <tr>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($usuario['nome']); ?></strong>
                                                <?php if ($usuario['primeiro_acesso']): ?>
                                                    <br><small class="badge bg-warning">Primeiro acesso</small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <a href="mailto:<?php echo htmlspecialchars($usuario['email']); ?>" class="text-decoration-none">
                                                <?php echo htmlspecialchars($usuario['email']); ?>
                                            </a>
                                        </td>
                                        
                                        <td>
                                            <span class="badge <?php 
                                                echo $usuario['perfil_nivel'] == 1 ? 'bg-danger' : 
                                                    ($usuario['perfil_nivel'] == 2 ? 'bg-warning' : 
                                                    ($usuario['perfil_nivel'] == 3 ? 'bg-info' : 
                                                    ($usuario['perfil_nivel'] == 4 ? 'bg-primary' : 'bg-secondary'))); 
                                            ?>">
                                                <?php echo htmlspecialchars($usuario['perfil_nome']); ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($usuario['setor_nome'] ?? 'N/A'); ?></strong>
                                                <?php if ($usuario['funcao_nome']): ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($usuario['funcao_nome']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <?php echo htmlspecialchars($usuario['supervisor_nome'] ?? 'N/A'); ?>
                                        </td>
                                        
                                        <td>
                                            <span class="badge bg-info"><?php echo $usuario['total_subordinados']; ?></span>
                                        </td>
                                        
                                        <td>
                                            <?php if ($usuario['ativo']): ?>
                                                <span class="badge bg-success">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php echo formatDateTimeBR($usuario['ultimo_login']); ?>
                                        </td>
                                        
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editUsuario(<?php echo htmlspecialchars(json_encode($usuario), ENT_QUOTES); ?>)"
                                                        data-bs-toggle="tooltip" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="id" value="<?php echo $usuario['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-info btn-reset-password"
                                                            data-bs-toggle="tooltip" title="Resetar Senha">
                                                        <i class="fas fa-key"></i>
                                                    </button>
                                                </form>
                                                
                                                <?php if ($usuario['id'] != $_SESSION['user_id']): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="id" value="<?php echo $usuario['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                                                data-bs-toggle="tooltip" title="<?php echo $usuario['ativo'] ? 'Desativar' : 'Ativar'; ?>">
                                                            <i class="fas fa-<?php echo $usuario['ativo'] ? 'eye-slash' : 'eye'; ?>"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                
                                                <a href="/avaliacao-scsaude/modules/relatorios/individual.php?colaborador=<?php echo $usuario['id']; ?>" 
                                                   class="btn btn-sm btn-outline-success" data-bs-toggle="tooltip" title="Relatório">
                                                    <i class="fas fa-chart-line"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <small class="text-muted">
                            Mostrando <?php echo count($usuarios); ?> usuário(s)
                        </small>
                        
                        <div class="d-flex gap-2">
                            <a href="/avaliacao-scsaude/modules/usuarios/exportar.php?<?php echo http_build_query($_GET); ?>" 
                               class="btn btn-sm btn-outline-success">
                                <i class="fas fa-download"></i> Exportar
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal do Usuário -->
<div class="modal fade" id="usuarioModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" id="modalAction" value="create">
                <input type="hidden" name="id" id="modalId" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Usuário</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nome" class="form-label-sc">
                                <i class="fas fa-user"></i> Nome Completo *
                            </label>
                            <input type="text" class="form-control form-control-sc" id="nome" name="nome" 
                                   placeholder="Nome completo" required maxlength="100">
                            <div class="invalid-feedback">
                                Por favor, digite o nome completo.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label-sc">
                                <i class="fas fa-envelope"></i> Email *
                            </label>
                            <input type="email" class="form-control form-control-sc email-input" id="email" name="email" 
                                   placeholder="email@scsaude.com.br" required maxlength="100">
                            <div class="invalid-feedback">
                                Por favor, digite um email válido.
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="perfil_id" class="form-label-sc">
                                <i class="fas fa-shield-alt"></i> Perfil *
                            </label>
                            <select class="form-select form-control-sc" id="perfil_id" name="perfil_id" required>
                                <?php foreach ($perfis as $perfil): ?>
                                    <option value="<?php echo $perfil['id']; ?>" <?php echo $perfil['nivel'] == 5 ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($perfil['nome'] . ' - ' . $perfil['descricao']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">
                                Por favor, selecione o perfil.
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="data_admissao" class="form-label-sc">
                                <i class="fas fa-calendar"></i> Data de Admissão
                            </label>
                            <input type="text" class="form-control form-control-sc date-input date-mask" 
                                   id="data_admissao" name="data_admissao" placeholder="dd/mm/aaaa">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="setor_id" class="form-label-sc">
                                <i class="fas fa-building"></i> Setor
                            </label>
                            <select class="form-select form-control-sc" id="setor_id" name="setor_id" onchange="updateModalFuncoes()">
                                <option value="">Selecione o setor</option>
                                <?php foreach ($setores as $setor): ?>
                                    <option value="<?php echo $setor['id']; ?>">
                                        <?php echo htmlspecialchars($setor['nome']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="funcao_id" class="form-label-sc">
                                <i class="fas fa-user-cog"></i> Função
                            </label>
                            <select class="form-select form-control-sc" id="funcao_id" name="funcao_id">
                                <option value="">Selecione primeiro o setor</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="supervisor_id" class="form-label-sc">
                            <i class="fas fa-user-tie"></i> Supervisor
                        </label>
                        <select class="form-select form-control-sc" id="supervisor_id" name="supervisor_id">
                            <option value="">Selecione o supervisor (opcional)</option>
                            <?php foreach ($supervisores as $supervisor): ?>
                                <option value="<?php echo $supervisor['id']; ?>">
                                    <?php echo htmlspecialchars($supervisor['nome'] . ' - ' . ($supervisor['setor_nome'] ?? 'N/A')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text text-muted">
                            Define quem pode avaliar este usuário
                        </small>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-sc-primary">
                        <i class="fas fa-save"></i> Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const funcoesData = <?php echo json_encode($funcoes); ?>;

function updateModalFuncoes() {
    const setorId = document.getElementById('setor_id').value;
    const funcaoSelect = document.getElementById('funcao_id');
    
    funcaoSelect.innerHTML = '<option value="">Selecione a função</option>';
    
    funcoesData.forEach(funcao => {
        if (funcao.setor_id == setorId) {
            const option = document.createElement('option');
            option.value = funcao.id;
            option.textContent = funcao.nome;
            funcaoSelect.appendChild(option);
        }
    });
}

function openUsuarioModal() {
    $('#modalTitle').text('Novo Usuário');
    $('#modalAction').val('create');
    $('#modalId').val('');
    $('#nome').val('');
    $('#email').val('');
    $('#perfil_id').val('5');
    $('#setor_id').val('');
    $('#funcao_id').html('<option value="">Selecione primeiro o setor</option>');
    $('#data_admissao').val('');
    $('#supervisor_id').val('');
    $('.modal-content form')[0].classList.remove('was-validated');
}

function editUsuario(usuario) {
    $('#modalTitle').text('Editar Usuário');
    $('#modalAction').val('update');
    $('#modalId').val(usuario.id);
    $('#nome').val(usuario.nome);
    $('#email').val(usuario.email);
    $('#perfil_id').val(usuario.perfil_id);
    $('#setor_id').val(usuario.setor_id || '');
    $('#data_admissao').val(usuario.data_admissao ? new Date(usuario.data_admissao).toLocaleDateString('pt-BR') : '');
    $('#supervisor_id').val(usuario.supervisor_id || '');
    
    updateModalFuncoes();
    setTimeout(() => {
        $('#funcao_id').val(usuario.funcao_id || '');
    }, 100);
    
    $('.modal-content form')[0].classList.remove('was-validated');
    $('#usuarioModal').modal('show');
}

$(document).ready(function() {
    $('#usuarioModal').on('hidden.bs.modal', function() {
        openUsuarioModal();
    });
    
    $('.btn-reset-password').on('click', function(e) {
        if (!confirm('Tem certeza que deseja resetar a senha deste usuário? Ele precisará usar a senha padrão no próximo login.')) {
            e.preventDefault();
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
