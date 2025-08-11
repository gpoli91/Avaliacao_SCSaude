<?php
/**
 * Script de Instalação do Sistema de Avaliação SC Saúde
 * 
 * Este script verifica e configura automaticamente o sistema
 * Execute apenas uma vez após a instalação dos arquivos
 */

// Verificar se já foi instalado
$config_file = __DIR__ . '/config/database.php';
$install_lock = __DIR__ . '/.installed';

if (file_exists($install_lock)) {
    die('⚠️ Sistema já foi instalado! Para reinstalar, remova o arquivo .installed');
}

// Função para verificar requisitos
function checkRequirements() {
    $requirements = [
        'PHP Version >= 7.4' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'PDO Extension' => extension_loaded('pdo'),
        'PDO MySQL Extension' => extension_loaded('pdo_mysql'),
        'MBString Extension' => extension_loaded('mbstring'),
        'ZIP Extension' => extension_loaded('zip'),
        'GD Extension' => extension_loaded('gd'),
        'Writable backups directory' => is_writable(__DIR__ . '/backups'),
        'Writable uploads directory' => is_writable(__DIR__ . '/assets/uploads'),
    ];
    
    return $requirements;
}

// Função para testar conexão com banco
function testDatabaseConnection($host, $database, $username, $password) {
    try {
        $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return true;
    } catch (PDOException $e) {
        return $e->getMessage();
    }
}

// Processar formulário de instalação
$step = $_GET['step'] ?? 1;
$errors = [];
$success = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($_POST['action']) {
        case 'configure_database':
            $db_host = trim($_POST['db_host']);
            $db_name = trim($_POST['db_name']);
            $db_user = trim($_POST['db_user']);
            $db_pass = $_POST['db_pass'];
            $site_url = trim($_POST['site_url']);
            
            // Validar campos
            if (empty($db_host) || empty($db_name) || empty($db_user)) {
                $errors[] = 'Todos os campos são obrigatórios, exceto a senha.';
            } else {
                // Testar conexão
                $connection_test = testDatabaseConnection($db_host, $db_name, $db_user, $db_pass);
                
                if ($connection_test === true) {
                    // Gerar arquivo de configuração
                    $config_content = "<?php\n";
                    $config_content .= "/**\n * Configuração do Banco de Dados\n * Sistema de Avaliação SC Saúde\n */\n\n";
                    $config_content .= "// Configurações do banco de dados\n";
                    $config_content .= "define('DB_HOST', '$db_host');\n";
                    $config_content .= "define('DB_NAME', '$db_name');\n";
                    $config_content .= "define('DB_USER', '$db_user');\n";
                    $config_content .= "define('DB_PASS', '$db_pass');\n";
                    $config_content .= "define('DB_CHARSET', 'utf8mb4');\n\n";
                    $config_content .= "// Configurações do sistema\n";
                    $config_content .= "define('SITE_NAME', 'Sistema de Avaliação - SC Saúde');\n";
                    $config_content .= "define('SITE_URL', '$site_url');\n";
                    $config_content .= "define('UPLOAD_PATH', '" . __DIR__ . "/assets/uploads/');\n\n";
                    $config_content .= "// Configurações de sessão\n";
                    $config_content .= "define('SESSION_TIMEOUT', 3600);\n\n";
                    $config_content .= "// Configurações de segurança\n";
                    $config_content .= "define('HASH_ALGO', 'sha256');\n";
                    $config_content .= "define('ENCRYPTION_KEY', '" . bin2hex(random_bytes(32)) . "');\n\n";
                    
                    // Adicionar classe Database
                    $config_content .= file_get_contents(__DIR__ . '/database/database_class.php');
                    
                    if (file_put_contents($config_file, $config_content)) {
                        $success[] = 'Arquivo de configuração criado com sucesso!';
                        $step = 3;
                    } else {
                        $errors[] = 'Erro ao criar arquivo de configuração. Verifique as permissões.';
                    }
                } else {
                    $errors[] = 'Erro na conexão com o banco de dados: ' . $connection_test;
                }
            }
            break;
            
        case 'install_database':
            if (file_exists($config_file)) {
                require_once $config_file;
                
                try {
                    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", 
                                   DB_USER, DB_PASS, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);
                    
                    // Executar script de criação do banco
                    $sql_script = file_get_contents(__DIR__ . '/database/create_database.sql');
                    
                    // Remover USE database do script
                    $sql_script = preg_replace('/USE\s+[^;]+;/', '', $sql_script);
                    
                    // Executar comandos SQL
                    $statements = array_filter(array_map('trim', explode(';', $sql_script)));
                    
                    foreach ($statements as $statement) {
                        if (!empty($statement)) {
                            $pdo->exec($statement);
                        }
                    }
                    
                    // Criar arquivo de lock
                    file_put_contents($install_lock, date('Y-m-d H:i:s'));
                    
                    $success[] = 'Banco de dados instalado com sucesso!';
                    $step = 4;
                    
                } catch (Exception $e) {
                    $errors[] = 'Erro ao instalar banco de dados: ' . $e->getMessage();
                }
            } else {
                $errors[] = 'Arquivo de configuração não encontrado. Execute o passo anterior.';
            }
            break;
    }
}

// Verificar requisitos
$requirements = checkRequirements();
$requirements_ok = !in_array(false, $requirements);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalação - Sistema de Avaliação SC Saúde</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #005BBB 0%, #E42320 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .install-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            margin: 2rem auto;
            max-width: 800px;
        }
        .install-header {
            background: linear-gradient(135deg, #005BBB 0%, #E42320 100%);
            color: white;
            padding: 2rem;
            border-radius: 15px 15px 0 0;
            text-align: center;
        }
        .step-indicator {
            display: flex;
            justify-content: center;
            margin: 2rem 0;
        }
        .step {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 1rem;
            font-weight: bold;
        }
        .step.active {
            background-color: #005BBB;
            color: white;
        }
        .step.completed {
            background-color: #28a745;
            color: white;
        }
        .step.pending {
            background-color: #e9ecef;
            color: #6c757d;
        }
        .requirement {
            display: flex;
            justify-content: between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid #e9ecef;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="install-container">
            <div class="install-header">
                <h1><i class="fas fa-cogs"></i> Instalação do Sistema</h1>
                <p class="mb-0">Sistema de Avaliação - SC Saúde</p>
            </div>
            
            <!-- Indicador de Passos -->
            <div class="step-indicator">
                <div class="step <?php echo $step >= 1 ? ($step == 1 ? 'active' : 'completed') : 'pending'; ?>">1</div>
                <div class="step <?php echo $step >= 2 ? ($step == 2 ? 'active' : 'completed') : 'pending'; ?>">2</div>
                <div class="step <?php echo $step >= 3 ? ($step == 3 ? 'active' : 'completed') : 'pending'; ?>">3</div>
                <div class="step <?php echo $step >= 4 ? 'active' : 'pending'; ?>">4</div>
            </div>
            
            <div class="p-4">
                <!-- Mensagens -->
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php foreach ($errors as $error): ?>
                            <div><?php echo htmlspecialchars($error); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php foreach ($success as $msg): ?>
                            <div><?php echo htmlspecialchars($msg); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($step == 1): ?>
                    <!-- Passo 1: Verificar Requisitos -->
                    <h3><i class="fas fa-check-circle text-primary"></i> Verificação de Requisitos</h3>
                    <p class="text-muted">Verificando se o servidor atende aos requisitos mínimos...</p>
                    
                    <div class="card">
                        <div class="card-body">
                            <?php foreach ($requirements as $req_name => $req_status): ?>
                                <div class="requirement">
                                    <span><?php echo $req_name; ?></span>
                                    <span class="ms-auto">
                                        <?php if ($req_status): ?>
                                            <i class="fas fa-check-circle text-success"></i> OK
                                        <?php else: ?>
                                            <i class="fas fa-times-circle text-danger"></i> ERRO
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="d-grid mt-4">
                        <?php if ($requirements_ok): ?>
                            <a href="?step=2" class="btn btn-primary btn-lg">
                                <i class="fas fa-arrow-right"></i> Continuar para Configuração
                            </a>
                        <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Alguns requisitos não foram atendidos.</strong><br>
                                Corrija os problemas e recarregue a página.
                            </div>
                            <a href="?step=1" class="btn btn-outline-primary">
                                <i class="fas fa-redo"></i> Verificar Novamente
                            </a>
                        <?php endif; ?>
                    </div>
                
                <?php elseif ($step == 2): ?>
                    <!-- Passo 2: Configuração do Banco -->
                    <h3><i class="fas fa-database text-primary"></i> Configuração do Banco de Dados</h3>
                    <p class="text-muted">Configure a conexão com o banco de dados MariaDB/MySQL.</p>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="configure_database">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Host do Banco *</label>
                                <input type="text" class="form-control" name="db_host" value="localhost" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nome do Banco *</label>
                                <input type="text" class="form-control" name="db_name" value="avaliacao_scsaude" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Usuário *</label>
                                <input type="text" class="form-control" name="db_user" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Senha</label>
                                <input type="password" class="form-control" name="db_pass">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">URL do Site *</label>
                            <input type="url" class="form-control" name="site_url" 
                                   value="http://<?php echo $_SERVER['HTTP_HOST']; ?>/avaliacao-scsaude" required>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save"></i> Configurar Banco de Dados
                            </button>
                        </div>
                    </form>
                
                <?php elseif ($step == 3): ?>
                    <!-- Passo 3: Instalar Banco -->
                    <h3><i class="fas fa-server text-primary"></i> Instalação do Banco de Dados</h3>
                    <p class="text-muted">Criando tabelas e dados iniciais no banco de dados...</p>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        <strong>Importante:</strong> Este passo criará todas as tabelas necessárias e os dados iniciais do sistema.
                        Certifique-se de que o banco de dados está vazio ou faça um backup antes de continuar.
                    </div>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="install_database">
                        <div class="d-grid">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-download"></i> Instalar Banco de Dados
                            </button>
                        </div>
                    </form>
                
                <?php elseif ($step == 4): ?>
                    <!-- Passo 4: Concluído -->
                    <h3><i class="fas fa-check-circle text-success"></i> Instalação Concluída!</h3>
                    
                    <div class="alert alert-success">
                        <h5><i class="fas fa-party-horn"></i> Parabéns!</h5>
                        O Sistema de Avaliação SC Saúde foi instalado com sucesso.
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-key"></i> Credenciais de Acesso</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Email:</strong> admin@scsaude.com.br
                                </div>
                                <div class="col-md-6">
                                    <strong>Senha:</strong> admin123
                                </div>
                            </div>
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>IMPORTANTE:</strong> Altere a senha padrão imediatamente após o primeiro acesso!
                            </div>
                        </div>
                    </div>
                    
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5><i class="fas fa-tasks"></i> Próximos Passos</h5>
                        </div>
                        <div class="card-body">
                            <ol>
                                <li>Acesse o sistema com as credenciais acima</li>
                                <li>Altere a senha do administrador</li>
                                <li>Configure os setores da empresa</li>
                                <li>Cadastre as funções por setor</li>
                                <li>Cadastre os colaboradores</li>
                                <li>Configure os períodos de avaliação</li>
                                <li><strong>Remova este arquivo (install.php) por segurança</strong></li>
                            </ol>
                        </div>
                    </div>
                    
                    <div class="d-grid mt-4">
                        <a href="index.php" class="btn btn-primary btn-lg">
                            <i class="fas fa-sign-in-alt"></i> Acessar Sistema
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
// Criar arquivo da classe Database se não existir
$db_class_file = __DIR__ . '/database/database_class.php';
if (!file_exists($db_class_file)) {
    $db_class_content = '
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

function getDB() {
    return Database::getInstance()->getConnection();
}

date_default_timezone_set("America/Sao_Paulo");

if ($_SERVER["SERVER_NAME"] === "localhost" || $_SERVER["SERVER_NAME"] === "127.0.0.1") {
    ini_set("display_errors", 1);
    ini_set("display_startup_errors", 1);
    error_reporting(E_ALL);
} else {
    ini_set("display_errors", 0);
    ini_set("log_errors", 1);
    ini_set("error_log", "/var/log/php/error.log");
}
?>';
    
    file_put_contents($db_class_file, $db_class_content);
}
?>
