<?php
$page_title = 'Backup do Sistema';
require_once __DIR__ . '/../../includes/header.php';
requireLogin();

// Verificar permissão (apenas TI)
if (!hasPermission(1)) {
    showMessage('danger', 'Você não tem permissão para acessar esta página.');
    header('Location: /avaliacao-scsaude/dashboard.php');
    exit;
}

$backup_dir = '/var/www/html/avaliacao-scsaude/backups/';

// Criar diretório de backup se não existir
if (!is_dir($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        showMessage('danger', 'Token de segurança inválido.');
    } else {
        switch ($action) {
            case 'create_backup':
                try {
                    $timestamp = date('Y-m-d_H-i-s');
                    $backup_filename = "backup_scsaude_$timestamp.sql";
                    $backup_path = $backup_dir . $backup_filename;
                    
                    // Configurações do banco de dados
                    $host = DB_HOST;
                    $database = DB_NAME;
                    $username = DB_USER;
                    $password = DB_PASS;
                    
                    // Comando mysqldump
                    $command = "mysqldump --host=$host --user=$username --password='$password' --single-transaction --routines --triggers $database > $backup_path 2>&1";
                    
                    // Executar backup
                    $output = [];
                    $return_var = 0;
                    exec($command, $output, $return_var);
                    
                    if ($return_var === 0 && file_exists($backup_path) && filesize($backup_path) > 0) {
                        // Compactar o backup
                        $zip_filename = "backup_scsaude_$timestamp.zip";
                        $zip_path = $backup_dir . $zip_filename;
                        
                        $zip = new ZipArchive();
                        if ($zip->open($zip_path, ZipArchive::CREATE) === TRUE) {
                            $zip->addFile($backup_path, $backup_filename);
                            $zip->close();
                            
                            // Remover arquivo SQL não compactado
                            unlink($backup_path);
                            
                            logAction('Backup criado', 'sistema', null, null, ['arquivo' => $zip_filename, 'tamanho' => filesize($zip_path)]);
                            showMessage('success', "Backup criado com sucesso! Arquivo: $zip_filename");
                        } else {
                            logAction('Backup criado (sem compactação)', 'sistema', null, null, ['arquivo' => $backup_filename, 'tamanho' => filesize($backup_path)]);
                            showMessage('success', "Backup criado com sucesso! Arquivo: $backup_filename");
                        }
                    } else {
                        throw new Exception('Erro ao executar mysqldump: ' . implode("\n", $output));
                    }
                    
                } catch (Exception $e) {
                    error_log("Erro ao criar backup: " . $e->getMessage());
                    showMessage('danger', 'Erro ao criar backup: ' . $e->getMessage());
                }
                break;
                
            case 'delete_backup':
                $filename = cleanInput($_POST['filename'] ?? '');
                
                if (empty($filename)) {
                    showMessage('danger', 'Nome do arquivo inválido.');
                } else {
                    $file_path = $backup_dir . $filename;
                    
                    if (file_exists($file_path)) {
                        if (unlink($file_path)) {
                            logAction('Backup deletado', 'sistema', null, null, ['arquivo' => $filename]);
                            showMessage('success', 'Backup deletado com sucesso!');
                        } else {
                            showMessage('danger', 'Erro ao deletar backup.');
                        }
                    } else {
                        showMessage('danger', 'Arquivo de backup não encontrado.');
                    }
                }
                break;
                
            case 'download_backup':
                $filename = cleanInput($_POST['filename'] ?? '');
                
                if (empty($filename)) {
                    showMessage('danger', 'Nome do arquivo inválido.');
                } else {
                    $file_path = $backup_dir . $filename;
                    
                    if (file_exists($file_path)) {
                        logAction('Backup baixado', 'sistema', null, null, ['arquivo' => $filename]);
                        
                        header('Content-Type: application/octet-stream');
                        header('Content-Disposition: attachment; filename="' . $filename . '"');
                        header('Content-Length: ' . filesize($file_path));
                        readfile($file_path);
                        exit;
                    } else {
                        showMessage('danger', 'Arquivo de backup não encontrado.');
                    }
                }
                break;
                
            case 'auto_backup_config':
                $enable_auto = isset($_POST['enable_auto_backup']);
                $backup_frequency = cleanInput($_POST['backup_frequency'] ?? 'daily');
                $max_backups = (int)($_POST['max_backups'] ?? 7);
                
                // Salvar configurações em arquivo
                $config = [
                    'enable_auto_backup' => $enable_auto,
                    'backup_frequency' => $backup_frequency,
                    'max_backups' => $max_backups,
                    'last_update' => date('Y-m-d H:i:s')
                ];
                
                $config_file = $backup_dir . 'backup_config.json';
                if (file_put_contents($config_file, json_encode($config, JSON_PRETTY_PRINT))) {
                    logAction('Configuração de backup atualizada', 'sistema', null, null, $config);
                    showMessage('success', 'Configurações de backup atualizadas com sucesso!');
                } else {
                    showMessage('danger', 'Erro ao salvar configurações.');
                }
                break;
        }
    }
}

// Buscar arquivos de backup
$backup_files = [];
if (is_dir($backup_dir)) {
    $files = scandir($backup_dir);
    foreach ($files as $file) {
        if (in_array(pathinfo($file, PATHINFO_EXTENSION), ['sql', 'zip'])) {
            $file_path = $backup_dir . $file;
            $backup_files[] = [
                'name' => $file,
                'size' => filesize($file_path),
                'date' => filemtime($file_path),
                'type' => pathinfo($file, PATHINFO_EXTENSION)
            ];
        }
    }
    
    // Ordenar por data (mais recente primeiro)
    usort($backup_files, function($a, $b) {
        return $b['date'] - $a['date'];
    });
}

// Carregar configurações de backup automático
$backup_config = [
    'enable_auto_backup' => false,
    'backup_frequency' => 'daily',
    'max_backups' => 7
];

$config_file = $backup_dir . 'backup_config.json';
if (file_exists($config_file)) {
    $loaded_config = json_decode(file_get_contents($config_file), true);
    if ($loaded_config) {
        $backup_config = array_merge($backup_config, $loaded_config);
    }
}

// Verificar espaço em disco
$disk_free = disk_free_space($backup_dir);
$disk_total = disk_total_space($backup_dir);
$disk_used_percent = round((($disk_total - $disk_free) / $disk_total) * 100, 1);

// Calcular tamanho total dos backups
$total_backup_size = 0;
foreach ($backup_files as $file) {
    $total_backup_size += $file['size'];
}
?>

<div class="col-12">
    <div class="content-area">
        <!-- Cabeçalho -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="text-sc-blue mb-2">
                    <i class="fas fa-database"></i> Backup do Sistema
                </h2>
                <p class="text-muted mb-0">Gerenciamento de backups e restauração do banco de dados</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#configModal">
                    <i class="fas fa-cog"></i> Configurações
                </button>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="action" value="create_backup">
                    <button type="submit" class="btn btn-sc-primary" onclick="return confirm('Deseja criar um novo backup? Isso pode demorar alguns minutos.')">
                        <i class="fas fa-plus"></i> Criar Backup
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Informações do Sistema -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-sc-blue"><?php echo count($backup_files); ?></h3>
                        <p class="mb-0">Backups Disponíveis</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-info"><?php echo formatBytes($total_backup_size); ?></h3>
                        <p class="mb-0">Espaço Usado</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="text-success"><?php echo formatBytes($disk_free); ?></h3>
                        <p class="mb-0">Espaço Livre</p>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-sc h-100">
                    <div class="card-body text-center">
                        <h3 class="<?php echo $disk_used_percent > 90 ? 'text-danger' : ($disk_used_percent > 75 ? 'text-warning' : 'text-success'); ?>">
                            <?php echo $disk_used_percent; ?>%
                        </h3>
                        <p class="mb-0">Disco Usado</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Status do Backup Automático -->
        <div class="card card-sc mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-robot"></i> Status do Backup Automático
                </h5>
            </div>
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <?php if ($backup_config['enable_auto_backup']): ?>
                            <div class="d-flex align-items-center">
                                <span class="badge bg-success me-3">Ativo</span>
                                <div>
                                    <p class="mb-1">
                                        <strong>Frequência:</strong> 
                                        <?php 
                                        $frequencies = [
                                            'daily' => 'Diário',
                                            'weekly' => 'Semanal',
                                            'monthly' => 'Mensal'
                                        ];
                                        echo $frequencies[$backup_config['backup_frequency']] ?? 'Não definido'; 
                                        ?>
                                    </p>
                                    <p class="mb-0">
                                        <strong>Máximo de backups:</strong> <?php echo $backup_config['max_backups']; ?>
                                    </p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex align-items-center">
                                <span class="badge bg-secondary me-3">Inativo</span>
                                <p class="mb-0">Backup automático está desabilitado</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#configModal">
                            <i class="fas fa-cog"></i> Configurar
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Lista de Backups -->
        <div class="card card-sc">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-archive"></i> Arquivos de Backup
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($backup_files)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-database fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Nenhum backup encontrado</h5>
                        <p class="text-muted">Clique em "Criar Backup" para gerar seu primeiro backup</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nome do Arquivo</th>
                                    <th>Tipo</th>
                                    <th>Tamanho</th>
                                    <th>Data de Criação</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($backup_files as $file): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-<?php echo $file['type'] === 'zip' ? 'file-archive' : 'database'; ?> me-2 text-muted"></i>
                                                <strong><?php echo htmlspecialchars($file['name']); ?></strong>
                                            </div>
                                        </td>
                                        
                                        <td>
                                            <span class="badge <?php echo $file['type'] === 'zip' ? 'bg-info' : 'bg-secondary'; ?>">
                                                <?php echo strtoupper($file['type']); ?>
                                            </span>
                                        </td>
                                        
                                        <td>
                                            <?php echo formatBytes($file['size']); ?>
                                        </td>
                                        
                                        <td>
                                            <?php echo date('d/m/Y H:i:s', $file['date']); ?>
                                        </td>
                                        
                                        <td>
                                            <div class="btn-group" role="group">
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="download_backup">
                                                    <input type="hidden" name="filename" value="<?php echo htmlspecialchars($file['name']); ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Download">
                                                        <i class="fas fa-download"></i>
                                                    </button>
                                                </form>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="delete_backup">
                                                    <input type="hidden" name="filename" value="<?php echo htmlspecialchars($file['name']); ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-delete" 
                                                            data-bs-toggle="tooltip" title="Excluir">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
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
    </div>
</div>

<!-- Modal de Configurações -->
<div class="modal fade" id="configModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="auto_backup_config">
                
                <div class="modal-header">
                    <h5 class="modal-title">Configurações de Backup Automático</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="enable_auto_backup" 
                                   name="enable_auto_backup" <?php echo $backup_config['enable_auto_backup'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="enable_auto_backup">
                                <strong>Habilitar Backup Automático</strong>
                            </label>
                        </div>
                        <small class="form-text text-muted">
                            Executa backups automaticamente de acordo com a frequência configurada
                        </small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="backup_frequency" class="form-label-sc">Frequência</label>
                        <select class="form-select form-control-sc" id="backup_frequency" name="backup_frequency">
                            <option value="daily" <?php echo $backup_config['backup_frequency'] === 'daily' ? 'selected' : ''; ?>>
                                Diário
                            </option>
                            <option value="weekly" <?php echo $backup_config['backup_frequency'] === 'weekly' ? 'selected' : ''; ?>>
                                Semanal
                            </option>
                            <option value="monthly" <?php echo $backup_config['backup_frequency'] === 'monthly' ? 'selected' : ''; ?>>
                                Mensal
                            </option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="max_backups" class="form-label-sc">Máximo de Backups</label>
                        <input type="number" class="form-control form-control-sc" id="max_backups" 
                               name="max_backups" value="<?php echo $backup_config['max_backups']; ?>" 
                               min="1" max="30">
                        <small class="form-text text-muted">
                            Número máximo de backups automáticos a manter. Backups mais antigos serão removidos automaticamente.
                        </small>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        <strong>Importante:</strong> Para que o backup automático funcione, você deve configurar um cron job no servidor:
                        <br><br>
                        <code>0 2 * * * /usr/bin/php /var/www/html/avaliacao-scsaude/scripts/auto_backup.php</code>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-sc-primary">
                        <i class="fas fa-save"></i> Salvar Configurações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
// Função auxiliar para formatar bytes
function formatBytes($size, $precision = 2) {
    $base = log($size, 1024);
    $suffixes = array('B', 'KB', 'MB', 'GB', 'TB');
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[floor($base)];
}
?>

<script>
$(document).ready(function() {
    // Confirmação para deletar backup
    $('.btn-delete').on('click', function(e) {
        if (!confirm('Tem certeza que deseja excluir este backup? Esta ação não pode ser desfeita.')) {
            e.preventDefault();
        }
    });
    
    // Habilitar/desabilitar campos baseado no checkbox
    $('#enable_auto_backup').on('change', function() {
        const enabled = $(this).is(':checked');
        $('#backup_frequency, #max_backups').prop('disabled', !enabled);
    });
    
    // Trigger inicial
    $('#enable_auto_backup').trigger('change');
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
