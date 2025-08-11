<?php
$page_title = 'Logs do Sistema';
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
$filtro_usuario = (int)($_GET['usuario'] ?? 0);
$filtro_acao = cleanInput($_GET['acao'] ?? '');
$filtro_tabela = cleanInput($_GET['tabela'] ?? '');
$filtro_data_inicio = $_GET['data_inicio'] ?? '';
$filtro_data_fim = $_GET['data_fim'] ?? '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'clear_logs':
                $dias = (int)($_POST['dias'] ?? 30);
                
                if ($dias < 7) {
                    showMessage('danger', 'Não é possível limpar logs com menos de 7 dias.');
                } else {
                    try {
                        $stmt = $db->prepare("DELETE FROM logs_sistema WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
                        $stmt->execute([$dias]);
                        $linhas_afetadas = $stmt->rowCount();
                        
                        logAction("Limpeza de logs", 'logs_sistema', null, null, ['dias' => $dias, 'linhas_removidas' => $linhas_afetadas]);
                        showMessage('success', "Logs limpos com sucesso! $linhas_afetadas registros removidos.");
                    } catch (Exception $e) {
                        error_log("Erro ao limpar logs: " . $e->getMessage());
                        showMessage('danger', 'Erro ao limpar logs.');
                    }
                }
                break;
                
            case 'export_logs':
                $data_inicio = $_POST['export_data_inicio'] ?? '';
                $data_fim = $_POST['export_data_fim'] ?? '';
                
                if (empty($data_inicio) || empty($data_fim)) {
                    showMessage('danger', 'Datas de início e fim são obrigatórias para exportação.');
                } else {
                    // Redirecionar para página de exportação
                    $params = http_build_query([
                        'data_inicio' => $data_inicio,
                        'data_fim' => $data_fim,
                        'usuario' => $filtro_usuario,
                        'acao' => $filtro_acao,
                        'tabela' => $filtro_tabela
                    ]);
                    
                    header("Location: /avaliacao-scsaude/modules/usuarios/export_logs.php?$params");
                    exit;
                }
                break;
        }
    }
}

// Buscar usuários para filtro
try {
    $stmt = $db->prepare("
        SELECT DISTINCT u.id, u.nome 
        FROM usuarios u 
        JOIN logs_sistema l ON u.id = l.usuario_id 
        ORDER BY u.nome
    ");
    $stmt->execute();
    $usuarios_filtro = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar usuários para filtro: " . $e->getMessage());
    $usuarios_filtro = [];
}

// Buscar ações e tabelas para filtro
try {
    $stmt = $db->prepare("SELECT DISTINCT acao FROM logs_sistema ORDER BY acao");
    $stmt->execute();
    $acoes_filtro = $stmt->fetchAll();
    
    $stmt = $db->prepare("SELECT DISTINCT tabela_afetada FROM logs_sistema WHERE tabela_afetada IS NOT NULL ORDER BY tabela_afetada");
    $stmt->execute();
    $tabelas_filtro = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Erro ao buscar filtros: " . $e->getMessage());
    $acoes_filtro = $tabelas_filtro = [];
}

// Construir query de logs
$where_conditions = ['1=1'];
$params = [];

if ($filtro_usuario > 0) {
    $where_conditions[] = 'l.usuario_id = ?';
    $params[] = $filtro_usuario;
}

if (!empty($filtro_acao)) {
    $where_conditions[] = 'l.acao LIKE ?';
    $params[] = '%' . $filtro_acao . '%';
}

if (!empty($filtro_tabela)) {
    $where_conditions[] = 'l.tabela_afetada = ?';
    $params[] = $filtro_tabela;
}

if (!empty($filtro_data_inicio)) {
    $where_conditions[] = 'DATE(l.created_at) >= ?';
    $params[] = $filtro_data_inicio;
}

if (!empty($filtro_data_fim)) {
    $where_conditions[] = 'DATE(l.created_at) <= ?';
    $params[] = $filtro_data_fim;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Paginação
$page = (int)($_GET['page'] ?? 1);
$per_page = 50;
$offset = ($page - 1) * $per_page;

// Buscar logs
try {
    // Contar total
    $stmt = $db->prepare("
        SELECT COUNT(*) 
        FROM logs_sistema l 
        LEFT JOIN usuarios u ON l.usuario_id = u.id 
        $where_clause
    ");
    $stmt->execute($params);
    $total_logs = $stmt->fetchColumn();
    
    // Buscar logs paginados
    $stmt = $db->prepare("
        SELECT l.*, u.nome as usuario_nome
        FROM logs_sistema l
        LEFT JOIN usuarios u ON l.usuario_id = u.id
        $where_clause
        ORDER BY l.created_at DESC
        LIMIT $per_page OFFSET $offset
    ");
    $stmt->execute($params);
    $logs = $stmt->fetchAll();
    
    $total_pages = ceil($total_logs / $per_page);
} catch (Exception $e) {
    error_log("Erro ao buscar logs: " . $e->getMessage());
    $logs = [];
    $total_logs = 0;
    $total_pages = 0;
    showMessage('danger', 'Erro ao carregar logs.');
}

// Estatísticas dos logs
try {
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_logs,
            COUNT(DISTINCT usuario_id) as usuarios_ativos,
            COUNT(DISTINCT DATE(created_at)) as dias_com_atividade
        FROM logs_sistema 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $estatisticas = $stmt->fetch();
    
    // Top ações
    $stmt = $db->prepare("
        SELECT acao, COUNT(*) as total
        FROM logs_sistema 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY acao
        ORDER BY total DESC
        LIMIT 5
    ");
    $stmt->execute();
    $top_acoes = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Erro ao buscar estatísticas: " . $e->getMessage());
    $estatisticas = ['total_logs' => 0, 'usuarios_ativos' => 0, 'dias_com_atividade' => 0];
    $top_acoes = [];
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-history"></i> Logs do Sistema
                </h2>
                <p class="text-muted mb-0">Auditoria completa de ações do sistema</p>
            </div>
            <div class="d-flex gap-2">
                <a href="/avaliacao-scsaude/modules/usuarios/index.php" class="btn btn-outline-secondary">
                    <i class="fas fa-users"></i> Usuários
                </a>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#clearLogsModal">
                    <i class="fas fa-trash"></i> Limpar Logs
                </button>
                <button type="button" class="btn btn-sc-outline" data-bs-toggle="modal" data-bs-target="#exportLogsModal">
                    <i class="fas fa-download"></i> Exportar
                </button>
            </div>
        </div>
        
        <!-- Estatísticas dos Logs -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-sc-blue"><?php echo number_format($estatisticas['total_logs']); ?></h3>
                        <p class="mb-0">Logs (30 dias)</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-success"><?php echo $estatisticas['usuarios_ativos']; ?></h3>
                        <p class="mb-0">Usuários Ativos</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-info"><?php echo $estatisticas['dias_com_atividade']; ?></h3>
                        <p class="mb-0">Dias com Atividade</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-warning"><?php echo number_format($total_logs); ?></h3>
                        <p class="mb-0">Total Encontrado</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Top Ações -->
        <?php if (!empty($top_acoes)): ?>
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-chart-bar"></i> Top Ações (30 dias)
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($top_acoes as $acao): ?>
                        <div class="col-md-6 col-lg-4 mb-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span><?php echo htmlspecialchars($acao['acao']); ?></span>
                                <span class="badge bg-primary"><?php echo number_format($acao['total']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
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
                        <label for="usuario" class="form-label-sc">Usuário</label>
                        <select class="form-select form-control-sc" id="usuario" name="usuario">
                            <option value="">Todos</option>
                            <?php foreach ($usuarios_filtro as $usuario): ?>
                                <option value="<?php echo $usuario['id']; ?>" 
                                        <?php echo $filtro_usuario == $usuario['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($usuario['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="acao" class="form-label-sc">Ação</label>
                        <select class="form-select form-control-sc" id="acao" name="acao">
                            <option value="">Todas</option>
                            <?php foreach ($acoes_filtro as $acao): ?>
                                <option value="<?php echo htmlspecialchars($acao['acao']); ?>" 
                                        <?php echo $filtro_acao === $acao['acao'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($acao['acao']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="tabela" class="form-label-sc">Tabela</label>
                        <select class="form-select form-control-sc" id="tabela" name="tabela">
                            <option value="">Todas</option>
                            <?php foreach ($tabelas_filtro as $tabela): ?>
                                <option value="<?php echo htmlspecialchars($tabela['tabela_afetada']); ?>" 
                                        <?php echo $filtro_tabela === $tabela['tabela_afetada'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tabela['tabela_afetada']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <label for="data_inicio" class="form-label-sc">Data Início</label>
                        <input type="date" class="form-control form-control-sc" id="data_inicio" name="data_inicio" 
                               value="<?php echo htmlspecialchars($filtro_data_inicio); ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <label for="data_fim" class="form-label-sc">Data Fim</label>
                        <input type="date" class="form-control form-control-sc" id="data_fim" name="data_fim" 
                               value="<?php echo htmlspecialchars($filtro_data_fim); ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-sc-outline">
                                <i class="fas fa-search"></i> Filtrar
                            </button>
                            <?php if ($filtro_usuario || $filtro_acao || $filtro_tabela || $filtro_data_inicio || $filtro_data_fim): ?>
                                <a href="/avaliacao-scsaude/modules/usuarios/logs.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="fas fa-times"></i> Limpar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Lista de Logs -->
        <div class="card card-sc">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="fas fa-list"></i> Registros de Log
                    </h5>
                    <small class="text-muted">
                        Página <?php echo $page; ?> de <?php echo $total_pages; ?> 
                        (<?php echo number_format($total_logs); ?> registros)
                    </small>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($logs)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-history fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum log encontrado</h5>
                        <p class="text-muted">
                            <?php if ($filtro_usuario || $filtro_acao || $filtro_tabela || $filtro_data_inicio || $filtro_data_fim): ?>
                                Tente ajustar os filtros ou 
                                <a href="/avaliacao-scsaude/modules/usuarios/logs.php">remover filtros</a>
                            <?php else: ?>
                                Não há registros de log no sistema
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm">
                            <thead>
                                <tr>
                                    <th>Data/Hora</th>
                                    <th>Usuário</th>
                                    <th>Ação</th>
                                    <th>Tabela</th>
                                    <th>Registro ID</th>
                                    <th>IP</th>
                                    <th>Detalhes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td>
                                            <small><?php echo formatDateTimeBR($log['created_at']); ?></small>
                                        </td>
                                        
                                        <td>
                                            <?php if ($log['usuario_nome']): ?>
                                                <small><?php echo htmlspecialchars($log['usuario_nome']); ?></small>
                                            <?php else: ?>
                                                <small class="text-muted">Sistema</small>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <span class="badge <?php 
                                                if (strpos($log['acao'], 'Login') !== false) echo 'bg-success';
                                                elseif (strpos($log['acao'], 'Logout') !== false) echo 'bg-secondary';
                                                elseif (strpos($log['acao'], 'criado') !== false) echo 'bg-primary';
                                                elseif (strpos($log['acao'], 'atualizado') !== false) echo 'bg-info';
                                                elseif (strpos($log['acao'], 'deletado') !== false) echo 'bg-danger';
                                                else echo 'bg-warning';
                                            ?>">
                                                <?php echo htmlspecialchars($log['acao']); ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <?php if ($log['tabela_afetada']): ?>
                                                <code><?php echo htmlspecialchars($log['tabela_afetada']); ?></code>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <?php if ($log['registro_id']): ?>
                                                <small><?php echo $log['registro_id']; ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <td>
                                            <small class="text-muted"><?php echo htmlspecialchars($log['ip_address']); ?></small>
                                        </td>
                                        
                                        <td>
                                            <?php if ($log['dados_anteriores'] || $log['dados_novos']): ?>
                                                <button type="button" class="btn btn-sm btn-outline-info" 
                                                        onclick="showLogDetails(<?php echo htmlspecialchars(json_encode($log), ENT_QUOTES); ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Paginação -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Paginação dos logs" class="mt-3">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php
                                $start = max(1, $page - 2);
                                $end = min($total_pages, $page + 2);
                                
                                for ($i = $start; $i <= $end; $i++):
                                ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                            <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Detalhes do Log -->
<div class="modal fade" id="logDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalhes do Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="logDetailsContent"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Limpeza de Logs -->
<div class="modal fade" id="clearLogsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="clear_logs">
                
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Limpar Logs do Sistema</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Atenção!</strong> Esta ação é irreversível. Os logs removidos não poderão ser recuperados.
                    </div>
                    
                    <div class="mb-3">
                        <label for="dias" class="form-label-sc">Remover logs com mais de:</label>
                        <select class="form-select form-control-sc" id="dias" name="dias" required>
                            <option value="30">30 dias</option>
                            <option value="60">60 dias</option>
                            <option value="90">90 dias</option>
                            <option value="180">6 meses</option>
                            <option value="365">1 ano</option>
                        </select>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Limpar Logs
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal de Exportação -->
<div class="modal fade" id="exportLogsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="export_logs">
                
                <div class="modal-header">
                    <h5 class="modal-title">Exportar Logs</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="export_data_inicio" class="form-label-sc">Data Início *</label>
                            <input type="date" class="form-control form-control-sc" id="export_data_inicio" 
                                   name="export_data_inicio" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="export_data_fim" class="form-label-sc">Data Fim *</label>
                            <input type="date" class="form-control form-control-sc" id="export_data_fim" 
                                   name="export_data_fim" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        Os filtros aplicados na tela serão mantidos na exportação.
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-sc-primary">
                        <i class="fas fa-download"></i> Exportar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showLogDetails(log) {
    let content = `
        <div class="row mb-3">
            <div class="col-md-6">
                <strong>ID:</strong> ${log.id}<br>
                <strong>Data/Hora:</strong> ${new Date(log.created_at).toLocaleString('pt-BR')}<br>
                <strong>Usuário:</strong> ${log.usuario_nome || 'Sistema'}<br>
            </div>
            <div class="col-md-6">
                <strong>Ação:</strong> ${log.acao}<br>
                <strong>Tabela:</strong> ${log.tabela_afetada || '-'}<br>
                <strong>IP:</strong> ${log.ip_address}<br>
            </div>
        </div>
    `;
    
    if (log.user_agent) {
        content += `
            <div class="mb-3">
                <strong>User Agent:</strong><br>
                <small class="text-muted">${log.user_agent}</small>
            </div>
        `;
    }
    
    if (log.dados_anteriores) {
        try {
            const dadosAnteriores = JSON.parse(log.dados_anteriores);
            content += `
                <div class="mb-3">
                    <strong>Dados Anteriores:</strong>
                    <pre class="bg-light p-2 border rounded"><code>${JSON.stringify(dadosAnteriores, null, 2)}</code></pre>
                </div>
            `;
        } catch (e) {
            content += `
                <div class="mb-3">
                    <strong>Dados Anteriores:</strong>
                    <pre class="bg-light p-2 border rounded"><code>${log.dados_anteriores}</code></pre>
                </div>
            `;
        }
    }
    
    if (log.dados_novos) {
        try {
            const dadosNovos = JSON.parse(log.dados_novos);
            content += `
                <div class="mb-3">
                    <strong>Dados Novos:</strong>
                    <pre class="bg-light p-2 border rounded"><code>${JSON.stringify(dadosNovos, null, 2)}</code></pre>
                </div>
            `;
        } catch (e) {
            content += `
                <div class="mb-3">
                    <strong>Dados Novos:</strong>
                    <pre class="bg-light p-2 border rounded"><code>${log.dados_novos}</code></pre>
                </div>
            `;
        }
    }
    
    document.getElementById('logDetailsContent').innerHTML = content;
    new bootstrap.Modal(document.getElementById('logDetailsModal')).show();
}

$(document).ready(function() {
    // Definir data padrão para filtros se não definido
    if (!$('#data_inicio').val() && !$('#data_fim').val()) {
        const hoje = new Date();
        const umMesAtras = new Date(hoje.getTime() - (30 * 24 * 60 * 60 * 1000));
        
        $('#data_inicio').val(umMesAtras.toISOString().split('T')[0]);
        $('#data_fim').val(hoje.toISOString().split('T')[0]);
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
