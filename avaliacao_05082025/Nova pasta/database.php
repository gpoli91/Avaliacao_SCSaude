<?php
class Database {
    private $host = 'localhost';
    private $db_name = 'sistema_avaliacoes';
    private $username = 'app_avaliacoes';
    private $password = 'senha_segura_123';
    private $conn;

    public function getConnection() {
        $this->conn = null;
        
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password,
                array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
                )
            );
        } catch(PDOException $exception) {
            error_log("Erro de conexão: " . $exception->getMessage());
            die("Erro de conexão com o banco de dados. Verifique as configurações.");
        }
        
        return $this->conn;
    }
}

// Função para verificar se o usuário está logado
function verificarLogin() {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
}

// Função para verificar permissões
function verificarPermissao($nivel_requerido) {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    if (!isset($_SESSION['nivel'])) {
        header("Location: login.php");
        exit();
    }
    
    $niveis = ['colaborador', 'supervisor', 'gerente', 'superintendente'];
    $nivel_atual = $_SESSION['nivel'];
    
    $index_atual = array_search($nivel_atual, $niveis);
    $index_requerido = array_search($nivel_requerido, $niveis);
    
    if ($index_atual < $index_requerido) {
        header("Location: acesso_negado.php");
        exit();
    }
}

// Função para sanitizar dados
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Função para verificar se é primeiro acesso (senha = matrícula)
function isPrimeiroAcesso($user_id) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $stmt = $db->prepare("SELECT matricula, senha FROM colaboradores WHERE id = ?");
        $stmt->execute([$user_id]);
        $usuario = $stmt->fetch();
        
        if (!$usuario) return false;
        
        // Se senha não está definida ou é igual à matrícula, é primeiro acesso
        $senha_atual = $usuario['senha'] ?? $usuario['matricula'];
        
        return $senha_atual === $usuario['matricula'];
        
    } catch (Exception $e) {
        error_log("Erro em isPrimeiroAcesso: " . $e->getMessage());
        return false;
    }
}

// Função para verificar senha (CORRIGIDA)
function verificarSenha($matricula, $senha) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $stmt = $db->prepare("
            SELECT c.id, c.nome, c.matricula, c.nivel, c.senha,
                   s.nome as setor, f.nome as funcao
            FROM colaboradores c 
            LEFT JOIN setores s ON c.setor_id = s.id 
            LEFT JOIN funcoes f ON c.funcao_id = f.id 
            WHERE c.matricula = ? AND c.ativo = 1
        ");
        $stmt->execute([$matricula]);
        $usuario = $stmt->fetch();
        
        if (!$usuario) {
            error_log("Usuário não encontrado: " . $matricula);
            return false;
        }
        
        // Verificar senha - se não tem senha definida, usa a matrícula como padrão
        $senha_bd = $usuario['senha'];
        if (empty($senha_bd)) {
            $senha_bd = $usuario['matricula'];
        }
        
        if ($senha === $senha_bd) {
            return $usuario;
        }
        
        error_log("Senha incorreta para usuário: " . $matricula);
        return false;
        
    } catch (Exception $e) {
        error_log("Erro em verificarSenha: " . $e->getMessage());
        return false;
    }
}

// Função para registrar log de atividade
function registrarLog($usuario_id, $acao, $tabela = null, $registro_id = null, $dados_anteriores = null, $dados_novos = null) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $stmt = $db->prepare("
            INSERT INTO logs_sistema (
                usuario_id, acao, tabela, registro_id, 
                dados_anteriores, dados_novos, ip_address, user_agent
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $usuario_id,
            $acao,
            $tabela,
            $registro_id,
            $dados_anteriores ? json_encode($dados_anteriores) : null,
            $dados_novos ? json_encode($dados_novos) : null,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 500)
        ]);
        
    } catch (Exception $e) {
        error_log("Erro ao registrar log: " . $e->getMessage());
    }
}

// Função para verificar se precisa alterar senha
function verificarNecessidadeAlterarSenha() {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    if (!isset($_SESSION['user_id'])) return false;
    
    // Verificar se é primeiro acesso
    if (isPrimeiroAcesso($_SESSION['user_id'])) {
        // Se não estiver na página de alterar senha, redirecionar
        $current_page = basename($_SERVER['PHP_SELF']);
        if ($current_page !== 'alterar_senha.php' && $current_page !== 'logout.php') {
            return true;
        }
    }
    
    return false;
}

// Função para formatar data brasileira
function formatarDataBR($data) {
    if (!$data) return '';
    return date('d/m/Y H:i', strtotime($data));
}

// Função para calcular idade em dias
function calcularIdadeDias($data) {
    if (!$data) return 0;
    $hoje = new DateTime();
    $data_obj = new DateTime($data);
    return $hoje->diff($data_obj)->days;
}

// Função para obter nome do mês
function obterNomeMes($numero) {
    $meses = [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
    ];
    return $meses[$numero] ?? '';
}

// Função para obter trimestre atual
function obterTrimestreAtual() {
    $mes = date('n');
    if ($mes <= 3) return 1;
    if ($mes <= 6) return 2;
    if ($mes <= 9) return 3;
    return 4;
}

// Função para validar CPF (caso precise no futuro)
function validarCPF($cpf) {
    $cpf = preg_replace('/[^0-9]/', '', $cpf);
    
    if (strlen($cpf) != 11) return false;
    if (preg_match('/(\d)\1{10}/', $cpf)) return false;
    
    for ($t = 9; $t < 11; $t++) {
        for ($d = 0, $c = 0; $c < $t; $c++) {
            $d += $cpf[$c] * (($t + 1) - $c);
        }
        $d = ((10 * $d) % 11) % 10;
        if ($cpf[$c] != $d) return false;
    }
    
    return true;
}

// Função para gerar matrícula automática
function gerarMatricula($nivel) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $prefixos = [
            'superintendente' => 'SUP',
            'gerente' => 'GER',
            'supervisor' => 'SUV',
            'colaborador' => 'COL'
        ];
        
        $prefixo = $prefixos[$nivel] ?? 'COL';
        
        // Buscar último número usado
        $stmt = $db->prepare("
            SELECT matricula FROM colaboradores 
            WHERE matricula LIKE ? 
            ORDER BY matricula DESC 
            LIMIT 1
        ");
        $stmt->execute([$prefixo . '%']);
        $ultima = $stmt->fetch();
        
        if ($ultima) {
            $numero = intval(substr($ultima['matricula'], 3)) + 1;
        } else {
            $numero = 1;
        }
        
        return $prefixo . str_pad($numero, 3, '0', STR_PAD_LEFT);
        
    } catch (Exception $e) {
        error_log("Erro ao gerar matrícula: " . $e->getMessage());
        return $prefixos[$nivel] . '001';
    }
}

// Função para verificar se matrícula existe
function matriculaExiste($matricula, $excluir_id = null) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $sql = "SELECT COUNT(*) FROM colaboradores WHERE matricula = ?";
        $params = [$matricula];
        
        if ($excluir_id) {
            $sql .= " AND id != ?";
            $params[] = $excluir_id;
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchColumn() > 0;
        
    } catch (Exception $e) {
        error_log("Erro ao verificar matrícula: " . $e->getMessage());
        return false;
    }
}

// Função para obter estatísticas do dashboard (CORRIGIDA)
function obterEstatisticasDashboard($user_id, $nivel) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $stats = [];
        
        if (in_array($nivel, ['superintendente', 'gerente', 'supervisor'])) {
            // Avaliações pendentes que o usuário deve fazer
            $where_clause = "";
            $params = [$user_id];
            
            if ($nivel == 'supervisor') {
                $where_clause = "AND c.supervisor_id = ?";
                $params[] = $user_id;
            } elseif ($nivel == 'gerente') {
                $where_clause = "AND c.nivel IN ('supervisor', 'colaborador') AND c.setor_id IN (
                    SELECT setor_id FROM colaboradores WHERE id = ?
                )";
                $params[] = $user_id;
            }
            
            $stmt = $db->prepare("
                SELECT COUNT(*) as pendentes 
                FROM avaliacoes a 
                JOIN colaboradores c ON a.colaborador_id = c.id 
                WHERE a.avaliador_id = ? AND a.status = 'pendente' $where_clause
            ");
            $stmt->execute($params);
            $result = $stmt->fetch();
            $stats['avaliacoes_pendentes'] = $result ? $result['pendentes'] : 0;
        }
        
        // Última avaliação recebida pelo usuário
        $stmt = $db->prepare("
            SELECT a.*, DATE_FORMAT(a.created_at, '%d/%m/%Y') as data_formatada, 
                   av.nome as avaliador_nome
            FROM avaliacoes a 
            JOIN colaboradores av ON a.avaliador_id = av.id
            WHERE a.colaborador_id = ? 
            ORDER BY a.created_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$user_id]);
        $stats['ultima_avaliacao'] = $stmt->fetch();
        
        return $stats;
        
    } catch (Exception $e) {
        error_log("Erro ao obter estatísticas do dashboard: " . $e->getMessage());
        return ['avaliacoes_pendentes' => 0, 'ultima_avaliacao' => null];
    }
}

// Inicialização de sessão segura
function iniciarSessaoSegura() {
    // Configurações de segurança da sessão
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', 0); // Mudar para 1 em HTTPS
    
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    // Regenerar ID da sessão periodicamente
    if (!isset($_SESSION['last_regeneration'])) {
        $_SESSION['last_regeneration'] = time();
    } elseif (time() - $_SESSION['last_regeneration'] > 300) { // 5 minutos
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
}

// Função para verificar força da senha
function verificarForcaSenha($senha) {
    $score = 0;
    $feedback = [];
    
    if (strlen($senha) >= 8) {
        $score += 2;
    } elseif (strlen($senha) >= 6) {
        $score += 1;
        $feedback[] = "Aumente para pelo menos 8 caracteres";
    } else {
        $feedback[] = "Muito curta (mínimo 6 caracteres)";
    }
    
    if (preg_match('/[a-z]/', $senha)) $score += 1;
    else $feedback[] = "Adicione letras minúsculas";
    
    if (preg_match('/[A-Z]/', $senha)) $score += 1;
    else $feedback[] = "Adicione letras maiúsculas";
    
    if (preg_match('/[0-9]/', $senha)) $score += 1;
    else $feedback[] = "Adicione números";
    
    if (preg_match('/[^A-Za-z0-9]/', $senha)) $score += 1;
    else $feedback[] = "Adicione caracteres especiais";
    
    $nivel = 'fraca';
    if ($score >= 6) $nivel = 'muito_forte';
    elseif ($score >= 5) $nivel = 'forte';
    elseif ($score >= 4) $nivel = 'boa';
    elseif ($score >= 3) $nivel = 'razoavel';
    
    return [
        'score' => $score,
        'nivel' => $nivel,
        'feedback' => $feedback
    ];
}

// Função para enviar notificação (placeholder para futuro)
function enviarNotificacao($usuario_id, $tipo, $mensagem) {
    registrarLog($usuario_id, 'NOTIFICACAO', null, null, null, [
        'tipo' => $tipo,
        'mensagem' => $mensagem
    ]);
    
    return true;
}

// Configurações globais do sistema
define('SISTEMA_NOME', 'Sistema de Avaliação Trimestral');
define('SISTEMA_VERSAO', '1.0.0');
define('SISTEMA_ANO', date('Y'));

// Configurações de paginação
define('ITENS_POR_PAGINA', 20);

// Status válidos para avaliações
define('STATUS_AVALIACOES', [
    'pendente' => 'Pendente',
    'em_andamento' => 'Em Andamento',
    'concluida' => 'Concluída'
]);

// Níveis hierárquicos
define('NIVEIS_HIERARQUICOS', [
    'colaborador' => 'Colaborador',
    'supervisor' => 'Supervisor', 
    'gerente' => 'Gerente',
    'superintendente' => 'Superintendente'
]);

// Função para debug (apenas em desenvolvimento)
function debug($data, $die = false) {
    if (defined('DEBUG') && DEBUG) {
        echo '<pre>';
        print_r($data);
        echo '</pre>';
        
        if ($die) die();
    }
}

// Definir se está em modo debug
define('DEBUG', false); // Mudar para true em desenvolvimento

// Função para verificar se tabelas existem
function verificarTabelasExistem() {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $stmt = $db->prepare("SHOW TABLES LIKE 'colaboradores'");
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
        
    } catch (Exception $e) {
        error_log("Erro ao verificar tabelas: " . $e->getMessage());
        return false;
    }
}

// Verificar se o banco está configurado corretamente ao incluir este arquivo
if (!verificarTabelasExistem()) {
    error_log("ATENÇÃO: Tabelas do banco de dados não encontradas. Execute o script database_structure_fixed.sql");
}


?>
