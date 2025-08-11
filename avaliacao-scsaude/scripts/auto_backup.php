<?php
/**
 * Script de Backup Automático
 * Sistema de Avaliação SC Saúde
 * 
 * Este script deve ser executado via cron job para realizar backups automáticos
 * Exemplo de cron job (executa diariamente às 2h da manhã):
 * 0 2 * * * /usr/bin/php /var/www/html/avaliacao-scsaude/scripts/auto_backup.php
 */

// Definir que este é um script CLI
if (php_sapi_name() !== 'cli') {
    die('Este script deve ser executado apenas via linha de comando.');
}

// Incluir configurações
require_once __DIR__ . '/../config/database.php';

// Configurações
$backup_dir = '/var/www/html/avaliacao-scsaude/backups/';
$config_file = $backup_dir . 'backup_config.json';
$log_file = $backup_dir . 'auto_backup.log';

// Função para log
function logMessage($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[$timestamp] $message" . PHP_EOL;
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    echo $log_entry;
}

// Função para verificar se deve executar backup
function shouldRunBackup($config) {
    if (!$config['enable_auto_backup']) {
        return false;
    }
    
    $last_backup_file = $GLOBALS['backup_dir'] . '.last_auto_backup';
    $last_backup_time = file_exists($last_backup_file) ? (int)file_get_contents($last_backup_file) : 0;
    $current_time = time();
    
    switch ($config['backup_frequency']) {
        case 'daily':
            return ($current_time - $last_backup_time) >= (24 * 60 * 60); // 24 horas
        case 'weekly':
            return ($current_time - $last_backup_time) >= (7 * 24 * 60 * 60); // 7 dias
        case 'monthly':
            return ($current_time - $last_backup_time) >= (30 * 24 * 60 * 60); // 30 dias
        default:
            return false;
    }
}

// Função para criar backup
function createBackup() {
    global $backup_dir;
    
    try {
        $timestamp = date('Y-m-d_H-i-s');
        $backup_filename = "auto_backup_scsaude_$timestamp.sql";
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
            // Compactar o backup se possível
            $zip_filename = "auto_backup_scsaude_$timestamp.zip";
            $zip_path = $backup_dir . $zip_filename;
            
            if (class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($zip_path, ZipArchive::CREATE) === TRUE) {
                    $zip->addFile($backup_path, $backup_filename);
                    $zip->close();
                    
                    // Remover arquivo SQL não compactado
                    unlink($backup_path);
                    
                    logMessage("Backup automático criado e compactado: $zip_filename (" . formatBytes(filesize($zip_path)) . ")");
                    return $zip_path;
                } else {
                    logMessage("Backup automático criado (falha na compactação): $backup_filename (" . formatBytes(filesize($backup_path)) . ")");
                    return $backup_path;
                }
            } else {
                logMessage("Backup automático criado: $backup_filename (" . formatBytes(filesize($backup_path)) . ")");
                return $backup_path;
            }
        } else {
            throw new Exception('Erro ao executar mysqldump: ' . implode("\n", $output));
        }
        
    } catch (Exception $e) {
        logMessage("ERRO ao criar backup automático: " . $e->getMessage());
        return false;
    }
}

// Função para limpar backups antigos
function cleanOldBackups($max_backups) {
    global $backup_dir;
    
    try {
        // Buscar apenas backups automáticos
        $backup_files = [];
        $files = scandir($backup_dir);
        
        foreach ($files as $file) {
            if (strpos($file, 'auto_backup_') === 0 && in_array(pathinfo($file, PATHINFO_EXTENSION), ['sql', 'zip'])) {
                $file_path = $backup_dir . $file;
                $backup_files[] = [
                    'name' => $file,
                    'path' => $file_path,
                    'time' => filemtime($file_path)
                ];
            }
        }
        
        // Ordenar por data (mais antigo primeiro)
        usort($backup_files, function($a, $b) {
            return $a['time'] - $b['time'];
        });
        
        // Remover backups em excesso
        $files_to_remove = count($backup_files) - $max_backups;
        
        if ($files_to_remove > 0) {
            for ($i = 0; $i < $files_to_remove; $i++) {
                if (unlink($backup_files[$i]['path'])) {
                    logMessage("Backup antigo removido: " . $backup_files[$i]['name']);
                } else {
                    logMessage("ERRO ao remover backup antigo: " . $backup_files[$i]['name']);
                }
            }
        }
        
    } catch (Exception $e) {
        logMessage("ERRO ao limpar backups antigos: " . $e->getMessage());
    }
}

// Função para registrar último backup
function updateLastBackupTime() {
    global $backup_dir;
    $last_backup_file = $backup_dir . '.last_auto_backup';
    file_put_contents($last_backup_file, time());
}

// Função auxiliar para formatar bytes
function formatBytes($size, $precision = 2) {
    if ($size == 0) return '0 B';
    $base = log($size, 1024);
    $suffixes = array('B', 'KB', 'MB', 'GB', 'TB');
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[floor($base)];
}

// Função para verificar espaço em disco
function checkDiskSpace() {
    global $backup_dir;
    
    $disk_free = disk_free_space($backup_dir);
    $disk_total = disk_total_space($backup_dir);
    $disk_used_percent = round((($disk_total - $disk_free) / $disk_total) * 100, 1);
    
    logMessage("Espaço em disco: " . formatBytes($disk_free) . " livre de " . formatBytes($disk_total) . " total ($disk_used_percent% usado)");
    
    // Verificar se há espaço suficiente (pelo menos 500MB livres)
    if ($disk_free < (500 * 1024 * 1024)) {
        logMessage("AVISO: Pouco espaço em disco disponível!");
        return false;
    }
    
    return true;
}

// Início da execução
logMessage("=== INÍCIO DO BACKUP AUTOMÁTICO ===");

try {
    // Verificar se o diretório de backup existe
    if (!is_dir($backup_dir)) {
        if (!mkdir($backup_dir, 0755, true)) {
            throw new Exception("Não foi possível criar o diretório de backup: $backup_dir");
        }
        logMessage("Diretório de backup criado: $backup_dir");
    }
    
    // Carregar configurações
    $backup_config = [
        'enable_auto_backup' => false,
        'backup_frequency' => 'daily',
        'max_backups' => 7
    ];
    
    if (file_exists($config_file)) {
        $loaded_config = json_decode(file_get_contents($config_file), true);
        if ($loaded_config) {
            $backup_config = array_merge($backup_config, $loaded_config);
        }
    }
    
    logMessage("Configurações carregadas: " . json_encode($backup_config));
    
    // Verificar se o backup automático está habilitado
    if (!$backup_config['enable_auto_backup']) {
        logMessage("Backup automático está desabilitado. Saindo...");
        exit(0);
    }
    
    // Verificar se deve executar o backup
    if (!shouldRunBackup($backup_config)) {
        logMessage("Backup não necessário neste momento (baseado na frequência configurada).");
        exit(0);
    }
    
    // Verificar espaço em disco
    if (!checkDiskSpace()) {
        logMessage("ERRO: Espaço em disco insuficiente para realizar backup.");
        exit(1);
    }
    
    // Criar o backup
    logMessage("Iniciando criação do backup...");
    $backup_path = createBackup();
    
    if ($backup_path) {
        // Atualizar timestamp do último backup
        updateLastBackupTime();
        
        // Limpar backups antigos
        logMessage("Limpando backups antigos (mantendo máximo de {$backup_config['max_backups']})...");
        cleanOldBackups($backup_config['max_backups']);
        
        logMessage("Backup automático concluído com sucesso!");
        
        // Registrar no banco de dados se possível
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                INSERT INTO logs_sistema (usuario_id, acao, tabela_afetada, dados_novos, ip_address, user_agent) 
                VALUES (NULL, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                'Backup automático criado',
                'sistema',
                json_encode(['arquivo' => basename($backup_path), 'tamanho' => filesize($backup_path)]),
                '127.0.0.1',
                'Auto Backup Script'
            ]);
            logMessage("Log registrado no banco de dados.");
        } catch (Exception $e) {
            logMessage("Aviso: Não foi possível registrar no banco de dados: " . $e->getMessage());
        }
        
    } else {
        logMessage("ERRO: Falha ao criar backup automático.");
        exit(1);
    }
    
} catch (Exception $e) {
    logMessage("ERRO FATAL: " . $e->getMessage());
    exit(1);
}

logMessage("=== FIM DO BACKUP AUTOMÁTICO ===");
exit(0);
?>
