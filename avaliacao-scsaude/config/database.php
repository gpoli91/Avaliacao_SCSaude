<?php
/**
 * Configuração do Banco de Dados
 * Sistema de Avaliação SC Saúde
 */

// Configurações do banco de dados
define('DB_HOST', 'localhost');
define('DB_NAME', 'avaliacao_scsaude');
define('DB_USER', 'scsaude_user'); // Altere conforme sua configuração
define('DB_PASS', 'senha_forte_aqui'); // Altere conforme sua configuração
define('DB_CHARSET', 'utf8mb4');

// Configurações do sistema
define('SITE_NAME', 'Sistema de Avaliação - SC Saúde');
define('SITE_URL', 'http://localhost/avaliacao-scsaude');
define('UPLOAD_PATH', '/var/www/html/avaliacao-scsaude/assets/uploads/');

// Configurações de sessão
define('SESSION_TIMEOUT', 3600); // 1 hora em segundos

// Configurações de segurança
define('HASH_ALGO', 'sha256');
define('ENCRYPTION_KEY', 'scsaude_2025_avaliacao_sistema'); // Altere para uma chave única

class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log("Erro de conexão com banco de dados: " . $e->getMessage());
            die("Erro de conexão com o banco de dados. Contate o administrador.");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
}

// Função para obter conexão com o banco
function getDB() {
    return Database::getInstance()->getConnection();
}

// Configurações de timezone
date_default_timezone_set('America/Sao_Paulo');

// Configurações de erro (remover em produção)
if ($_SERVER['SERVER_NAME'] === 'localhost' || $_SERVER['SERVER_NAME'] === '127.0.0.1') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', '/var/log/php/error.log');
}
?>
