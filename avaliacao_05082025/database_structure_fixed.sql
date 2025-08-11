-- Sistema de Avaliação Trimestral
-- Estrutura do Banco de Dados - VERSÃO CORRIGIDA

-- Remover banco se existir e criar novo
DROP DATABASE IF EXISTS sistema_avaliacoes;
CREATE DATABASE sistema_avaliacoes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistema_avaliacoes;

-- Criar usuário específico para a aplicação
DROP USER IF EXISTS 'app_avaliacoes'@'localhost';
CREATE USER 'app_avaliacoes'@'localhost' IDENTIFIED BY 'senha_segura_123';
GRANT ALL PRIVILEGES ON sistema_avaliacoes.* TO 'app_avaliacoes'@'localhost';
FLUSH PRIVILEGES;

-- 1. Tabela de Setores (sem dependências)
CREATE TABLE setores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    descricao TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabela de Funções (sem dependências)
CREATE TABLE funcoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    nivel ENUM('superintendente', 'gerente', 'supervisor', 'colaborador') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Tabela de Colaboradores (com auto-referência para supervisor)
CREATE TABLE colaboradores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    matricula VARCHAR(20) NOT NULL UNIQUE,
    senha VARCHAR(255) NULL,
    setor_id INT NULL,
    funcao_id INT NULL,
    nivel ENUM('superintendente', 'gerente', 'supervisor', 'colaborador') NOT NULL,
    supervisor_id INT NULL,
    ativo BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_matricula (matricula),
    INDEX idx_setor (setor_id),
    INDEX idx_funcao (funcao_id),
    INDEX idx_nivel (nivel),
    INDEX idx_supervisor (supervisor_id),
    INDEX idx_ativo (ativo),
    INDEX idx_senha (senha)
) ENGINE=InnoDB;

-- Adicionar chaves estrangeiras para colaboradores APÓS criar a tabela
ALTER TABLE colaboradores 
    ADD CONSTRAINT fk_colaboradores_setor 
    FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE colaboradores 
    ADD CONSTRAINT fk_colaboradores_funcao 
    FOREIGN KEY (funcao_id) REFERENCES funcoes(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE colaboradores 
    ADD CONSTRAINT fk_colaboradores_supervisor 
    FOREIGN KEY (supervisor_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE;

-- 4. Tabela de Perguntas de Avaliação (sem dependências)
CREATE TABLE perguntas_avaliacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria VARCHAR(100) NOT NULL,
    numero INT NOT NULL,
    pergunta TEXT NOT NULL,
    ativa BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_categoria (categoria),
    INDEX idx_ativa (ativa)
) ENGINE=InnoDB;

-- 5. Tabela de Avaliações (depende de colaboradores)
CREATE TABLE avaliacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    colaborador_id INT NOT NULL,
    avaliador_id INT NOT NULL,
    trimestre TINYINT NOT NULL CHECK (trimestre BETWEEN 1 AND 4),
    ano YEAR NOT NULL,
    status ENUM('pendente', 'em_andamento', 'concluida') DEFAULT 'pendente',
    score_total INT DEFAULT 0,
    observacoes_avaliador TEXT,
    observacoes_colaborador TEXT,
    data_inicio TIMESTAMP NULL,
    data_conclusao TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    CONSTRAINT fk_avaliacoes_colaborador 
        FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_avaliacoes_avaliador 
        FOREIGN KEY (avaliador_id) REFERENCES colaboradores(id) ON DELETE CASCADE ON UPDATE CASCADE,
    
    UNIQUE INDEX idx_colaborador_periodo (colaborador_id, trimestre, ano),
    INDEX idx_avaliador (avaliador_id),
    INDEX idx_periodo (ano, trimestre),
    INDEX idx_status (status),
    INDEX idx_periodo_status (ano, trimestre, status)
) ENGINE=InnoDB;

-- 6. Tabela de Respostas das Avaliações (depende de avaliacoes e perguntas_avaliacao)
CREATE TABLE respostas_avaliacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    avaliacao_id INT NOT NULL,
    pergunta_id INT NOT NULL,
    nota TINYINT NULL CHECK (nota BETWEEN 1 AND 10),
    justificativa TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    CONSTRAINT fk_respostas_avaliacao 
        FOREIGN KEY (avaliacao_id) REFERENCES avaliacoes(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_respostas_pergunta 
        FOREIGN KEY (pergunta_id) REFERENCES perguntas_avaliacao(id) ON DELETE CASCADE ON UPDATE CASCADE,
    
    UNIQUE INDEX idx_avaliacao_pergunta (avaliacao_id, pergunta_id),
    INDEX idx_nota (nota)
) ENGINE=InnoDB;

-- 7. Tabela de Logs do Sistema
CREATE TABLE logs_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL,
    acao VARCHAR(100) NOT NULL,
    tabela VARCHAR(50) NULL,
    registro_id INT NULL,
    dados_anteriores JSON NULL,
    dados_novos JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_usuario (usuario_id),
    INDEX idx_acao (acao),
    INDEX idx_tabela (tabela),
    INDEX idx_created_at (created_at),
    
    CONSTRAINT fk_logs_usuario 
        FOREIGN KEY (usuario_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 8. Tabela de Tentativas de Login
CREATE TABLE tentativas_login (
    id INT AUTO_INCREMENT PRIMARY KEY,
    matricula VARCHAR(20) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    sucesso BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_matricula (matricula),
    INDEX idx_ip (ip_address),
    INDEX idx_created_at (created_at),
    INDEX idx_sucesso (sucesso)
) ENGINE=InnoDB;

-- 9. Tabela de Sessões Ativas
CREATE TABLE sessoes_ativas (
    id VARCHAR(128) PRIMARY KEY,
    usuario_id INT NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_usuario (usuario_id),
    INDEX idx_last_activity (last_activity),
    
    CONSTRAINT fk_sessoes_usuario 
        FOREIGN KEY (usuario_id) REFERENCES colaboradores(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 10. Tabela de Configurações do Sistema
CREATE TABLE configuracoes_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(100) NOT NULL UNIQUE,
    valor TEXT,
    descricao TEXT,
    tipo ENUM('string', 'integer', 'boolean', 'json') DEFAULT 'string',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_chave (chave)
) ENGINE=InnoDB;

-- INSERIR DADOS INICIAIS

-- Setores
INSERT INTO setores (nome, descricao) VALUES
('Recursos Humanos', 'Setor responsável pela gestão de pessoas'),
('Tecnologia da Informação', 'Setor responsável pela tecnologia e sistemas'),
('Financeiro', 'Setor responsável pelas finanças e contabilidade'),
('Comercial', 'Setor responsável pelas vendas e relacionamento com clientes'),
('Operações', 'Setor responsável pelas operações e logística'),
('Marketing', 'Setor responsável pelo marketing e comunicação'),
('Jurídico', 'Setor responsável pelos assuntos jurídicos'),
('Auditoria', 'Setor responsável pela auditoria interna');

-- Funções
INSERT INTO funcoes (nome, nivel) VALUES
('Superintendente Geral', 'superintendente'),
('Gerente de RH', 'gerente'),
('Gerente de TI', 'gerente'),
('Gerente Financeiro', 'gerente'),
('Gerente Comercial', 'gerente'),
('Supervisor de Operações', 'supervisor'),
('Supervisor de Vendas', 'supervisor'),
('Supervisor de Atendimento', 'supervisor'),
('Analista de RH', 'colaborador'),
('Desenvolvedor', 'colaborador'),
('Analista Financeiro', 'colaborador'),
('Vendedor', 'colaborador'),
('Assistente Administrativo', 'colaborador'),
('Estagiário', 'colaborador');

-- Colaboradores (inserir em ordem hierárquica)
INSERT INTO colaboradores (nome, matricula, senha, setor_id, funcao_id, nivel, supervisor_id) VALUES
-- Superintendente (sem supervisor)
('Maria Silva Santos', 'SUP001', 'SUP001', 1, 1, 'superintendente', NULL);

-- Gerentes (supervisor = superintendente)
INSERT INTO colaboradores (nome, matricula, senha, setor_id, funcao_id, nivel, supervisor_id) VALUES
('João Paulo Oliveira', 'GER001', 'GER001', 1, 2, 'gerente', 1),
('Ana Carolina Souza', 'GER002', 'nova_senha_123', 2, 3, 'gerente', 1),
('Carlos Eduardo Lima', 'GER003', 'GER003', 3, 4, 'gerente', 1),
('Patricia Mendes Silva', 'GER004', 'GER004', 4, 5, 'gerente', 1);

-- Supervisores (supervisores dos gerentes)
INSERT INTO colaboradores (nome, matricula, senha, setor_id, funcao_id, nivel, supervisor_id) VALUES
('Ricardo Santos Costa', 'SUV001', 'SUV001', 5, 6, 'supervisor', 2),
('Fernanda Lima Alves', 'SUV002', 'nova_senha_456', 4, 7, 'supervisor', 5),
('Roberto Carlos Pereira', 'SUV003', 'SUV003', 4, 8, 'supervisor', 5);

-- Colaboradores
INSERT INTO colaboradores (nome, matricula, senha, setor_id, funcao_id, nivel, supervisor_id) VALUES
('Mariana Costa Silva', 'COL001', 'COL001', 1, 9, 'colaborador', 2),
('Lucas Fernando Santos', 'COL002', 'COL002', 2, 10, 'colaborador', 3),
('Juliana Alves Pereira', 'COL003', 'COL003', 3, 11, 'colaborador', 4),
('Pedro Henrique Lima', 'COL004', 'COL004', 4, 12, 'colaborador', 6),
('Camila Rodrigues Costa', 'COL005', 'COL005', 4, 12, 'colaborador', 7),
('Felipe Silva Oliveira', 'COL006', 'COL006', 5, 13, 'colaborador', 6),
('Gabriela Santos Alves', 'COL007', 'COL007', 1, 13, 'colaborador', 2),
('Bruno Lima Santos', 'COL008', 'COL008', 2, 10, 'colaborador', 3),
('Carolina Pereira Silva', 'COL009', 'COL009', 3, 11, 'colaborador', 4),
('Rafael Costa Oliveira', 'COL010', 'COL010', 4, 12, 'colaborador', 8),
('Amanda Silva Costa', 'COL011', 'COL011', 2, 10, 'colaborador', 3),
('Thiago Santos Lima', 'COL012', 'COL012', 3, 11, 'colaborador', 4),
('Larissa Oliveira Pereira', 'COL013', 'COL013', 1, 14, 'colaborador', 2),
('Rodrigo Costa Santos', 'COL014', 'COL014', 4, 12, 'colaborador', 7),
('Natália Alves Silva', 'COL015', 'COL015', 5, 13, 'colaborador', 6);

-- Perguntas de Avaliação
INSERT INTO perguntas_avaliacao (categoria, numero, pergunta, ativa) VALUES
-- Categoria: Qualidade no Trabalho
('Qualidade no Trabalho', 1, 'Demonstra conhecimento técnico necessário para execução das suas atividades', TRUE),
('Qualidade no Trabalho', 2, 'Executa as atividades com qualidade, atenção e precisão', TRUE),
('Qualidade no Trabalho', 3, 'Organiza adequadamente o trabalho, cumprindo prazos estabelecidos', TRUE),
('Qualidade no Trabalho', 4, 'Demonstra capacidade de resolver problemas e tomar decisões', TRUE),
('Qualidade no Trabalho', 5, 'Busca continuamente o aperfeiçoamento e atualização profissional', TRUE),

-- Categoria: Relacionamento Interpessoal
('Relacionamento Interpessoal', 1, 'Mantém relacionamento respeitoso e cordial com colegas e superiores', TRUE),
('Relacionamento Interpessoal', 2, 'Demonstra capacidade de trabalhar em equipe', TRUE),
('Relacionamento Interpessoal', 3, 'Comunica-se de forma clara e objetiva', TRUE),
('Relacionamento Interpessoal', 4, 'Mostra-se receptivo a críticas e sugestões', TRUE),
('Relacionamento Interpessoal', 5, 'Contribui para um ambiente de trabalho harmonioso', TRUE),

-- Categoria: Compromisso Organizacional
('Compromisso Organizacional', 1, 'Demonstra comprometimento com os objetivos da empresa', TRUE),
('Compromisso Organizacional', 2, 'Cumpre normas, políticas e procedimentos da organização', TRUE),
('Compromisso Organizacional', 3, 'Mantém sigilo sobre informações confidenciais', TRUE),
('Compromisso Organizacional', 4, 'Demonstra pontualidade e assiduidade', TRUE),
('Compromisso Organizacional', 5, 'Utiliza adequadamente os recursos da empresa', TRUE);

-- Configurações do Sistema
INSERT INTO configuracoes_sistema (chave, valor, descricao, tipo) VALUES
('sistema_nome', 'Sistema de Avaliação Trimestral', 'Nome do sistema', 'string'),
('sistema_versao', '1.0.0', 'Versão atual do sistema', 'string'),
('forcar_alteracao_senha', '1', 'Forçar alteração de senha no primeiro acesso', 'boolean'),
('tempo_sessao', '480', 'Tempo de sessão em minutos', 'integer'),
('tentativas_login_max', '5', 'Máximo de tentativas de login por IP', 'integer'),
('backup_automatico', '0', 'Backup automático habilitado', 'boolean'),
('manutencao_modo', '0', 'Sistema em modo manutenção', 'boolean');

-- Inserir algumas avaliações de exemplo
INSERT INTO avaliacoes (colaborador_id, avaliador_id, trimestre, ano, status, score_total, data_inicio, data_conclusao) VALUES
(9, 2, 1, 2024, 'concluida', 85, '2024-04-01 08:00:00', '2024-04-05 14:30:00'),
(10, 3, 1, 2024, 'concluida', 78, '2024-04-02 09:15:00', '2024-04-06 16:45:00'),
(11, 4, 1, 2024, 'concluida', 92, '2024-04-03 10:30:00', '2024-04-07 11:20:00'),
(12, 6, 2, 2024, 'concluida', 88, '2024-07-01 08:30:00', '2024-07-05 15:15:00'),
(13, 7, 2, 2024, 'em_andamento', 0, '2024-07-15 09:00:00', NULL),
(14, 6, 3, 2024, 'pendente', 0, NULL, NULL),
(15, 2, 1, 2024, 'concluida', 75, '2024-04-01 14:00:00', '2024-04-10 10:30:00'),
(16, 3, 1, 2024, 'concluida', 82, '2024-04-02 11:20:00', '2024-04-08 13:45:00'),
(17, 4, 2, 2024, 'concluida', 90, '2024-07-01 08:15:00', '2024-07-07 16:30:00'),
(18, 6, 2, 2024, 'concluida', 86, '2024-07-02 09:45:00', '2024-07-09 12:15:00'),
(19, 7, 3, 2024, 'em_andamento', 0, '2024-10-01 08:00:00', NULL);

-- Inserir respostas para as avaliações concluídas
-- Avaliação ID 1 (Mariana - COL001)
INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota, justificativa) VALUES
(1, 1, 9, 'Excelente conhecimento técnico, sempre atualizada'),
(1, 2, 8, 'Trabalho de qualidade, com atenção aos detalhes'),
(1, 3, 8, 'Boa organização, cumpre prazos na maioria das vezes'),
(1, 4, 7, 'Demonstra capacidade de resolver problemas simples'),
(1, 5, 9, 'Sempre busca aprender e se aperfeiçoar'),
(1, 6, 9, 'Excelente relacionamento com toda equipe'),
(1, 7, 8, 'Trabalha muito bem em equipe'),
(1, 8, 8, 'Comunicação clara e objetiva'),
(1, 9, 7, 'Receptiva a feedback, mas às vezes defensiva'),
(1, 10, 9, 'Contribui muito para o ambiente harmonioso'),
(1, 11, 8, 'Comprometida com os objetivos da empresa'),
(1, 12, 9, 'Segue todas as normas e procedimentos'),
(1, 13, 10, 'Mantém total sigilo sobre informações'),
(1, 14, 8, 'Pontual e assídua'),
(1, 15, 8, 'Usa recursos de forma consciente');

-- Avaliação ID 2 (Lucas - COL002) - Respostas mais simples
INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota) VALUES
(2, 1, 8), (2, 2, 7), (2, 3, 8), (2, 4, 8), (2, 5, 7),
(2, 6, 8), (2, 7, 7), (2, 8, 8), (2, 9, 8), (2, 10, 7),
(2, 11, 8), (2, 12, 8), (2, 13, 9), (2, 14, 7), (2, 15, 8);

-- Avaliação ID 3 (Juliana - COL003) - Avaliação excelente
INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota) VALUES
(3, 1, 10), (3, 2, 9), (3, 3, 9), (3, 4, 9), (3, 5, 9),
(3, 6, 9), (3, 7, 9), (3, 8, 9), (3, 9, 9), (3, 10, 9),
(3, 11, 9), (3, 12, 9), (3, 13, 10), (3, 14, 9), (3, 15, 9);

-- Avaliação ID 4 (Pedro - COL004)
INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota) VALUES
(4, 1, 9), (4, 2, 9), (4, 3, 8), (4, 4, 9), (4, 5, 8),
(4, 6, 9), (4, 7, 9), (4, 8, 9), (4, 9, 8), (4, 10, 9),
(4, 11, 9), (4, 12, 9), (4, 13, 9), (4, 14, 9), (4, 15, 8);

-- Continuar com outras avaliações...
INSERT INTO respostas_avaliacao (avaliacao_id, pergunta_id, nota) VALUES
-- Avaliação ID 6 (Larissa)
(6, 1, 7), (6, 2, 8), (6, 3, 7), (6, 4, 6), (6, 5, 8),
(6, 6, 8), (6, 7, 7), (6, 8, 7), (6, 9, 8), (6, 10, 8),
(6, 11, 7), (6, 12, 8), (6, 13, 9), (6, 14, 7), (6, 15, 7),

-- Avaliação ID 7 (Amanda)
(7, 1, 8), (7, 2, 8), (7, 3, 9), (7, 4, 8), (7, 5, 7),
(7, 6, 9), (7, 7, 8), (7, 8, 8), (7, 9, 8), (7, 10, 8),
(7, 11, 8), (7, 12, 8), (7, 13, 9), (7, 14, 8), (7, 15, 8),

-- Avaliação ID 8 (Carolina)
(8, 1, 9), (8, 2, 9), (8, 3, 9), (8, 4, 9), (8, 5, 9),
(8, 6, 9), (8, 7, 9), (8, 8, 9), (8, 9, 9), (8, 10, 9),
(8, 11, 9), (8, 12, 9), (8, 13, 10), (8, 14, 9), (8, 15, 9),

-- Avaliação ID 9 (Rodrigo)
(9, 1, 9), (9, 2, 8), (9, 3, 9), (9, 4, 9), (9, 5, 8),
(9, 6, 9), (9, 7, 9), (9, 8, 8), (9, 9, 8), (9, 10, 9),
(9, 11, 8), (9, 12, 9), (9, 13, 9), (9, 14, 9), (9, 15, 8);

-- Inserir alguns logs de exemplo
INSERT INTO logs_sistema (usuario_id, acao, tabela, registro_id, ip_address, user_agent) VALUES
(1, 'LOGIN', 'colaboradores', 1, '192.168.1.100', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(2, 'ALTERAR_SENHA', 'colaboradores', 2, '192.168.1.101', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'),
(3, 'CRIAR_AVALIACAO', 'avaliacoes', 1, '192.168.1.102', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36'),
(4, 'LOGIN', 'colaboradores', 4, '192.168.1.103', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36'),
(2, 'FINALIZAR_AVALIACAO', 'avaliacoes', 1, '192.168.1.101', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');

-- Inserir tentativas de login para demonstração
INSERT INTO tentativas_login (matricula, ip_address, sucesso) VALUES
('SUP001', '192.168.1.100', TRUE),
('GER001', '192.168.1.101', TRUE),
('GER002', '192.168.1.102', TRUE),
('SUV001', '192.168.1.103', TRUE),
('COL001', '192.168.1.104', TRUE),
('INVALID', '192.168.1.200', FALSE),
('INVALID', '192.168.1.200', FALSE),
('WRONG', '192.168.1.201', FALSE);

-- CRIAR TRIGGERS PARA ATUALIZAÇÃO AUTOMÁTICA DE SCORE
DELIMITER //

CREATE TRIGGER tr_atualizar_score_total_insert
AFTER INSERT ON respostas_avaliacao
FOR EACH ROW
BEGIN
    UPDATE avaliacoes 
    SET score_total = (
        SELECT COALESCE(SUM(nota), 0)
        FROM respostas_avaliacao 
        WHERE avaliacao_id = NEW.avaliacao_id
        AND nota IS NOT NULL
    )
    WHERE id = NEW.avaliacao_id;
END //

CREATE TRIGGER tr_atualizar_score_total_update
AFTER UPDATE ON respostas_avaliacao
FOR EACH ROW
BEGIN
    UPDATE avaliacoes 
    SET score_total = (
        SELECT COALESCE(SUM(nota), 0)
        FROM respostas_avaliacao 
        WHERE avaliacao_id = NEW.avaliacao_id
        AND nota IS NOT NULL
    )
    WHERE id = NEW.avaliacao_id;
END //

CREATE TRIGGER tr_atualizar_score_total_delete
AFTER DELETE ON respostas_avaliacao
FOR EACH ROW
BEGIN
    UPDATE avaliacoes 
    SET score_total = (
        SELECT COALESCE(SUM(nota), 0)
        FROM respostas_avaliacao 
        WHERE avaliacao_id = OLD.avaliacao_id
        AND nota IS NOT NULL
    )
    WHERE id = OLD.avaliacao_id;
END //

DELIMITER ;

-- CRIAR VIEWS ÚTEIS
CREATE VIEW vw_colaboradores_completo AS
SELECT 
    c.id,
    c.nome,
    c.matricula,
    c.nivel,
    c.ativo,
    s.nome as setor_nome,
    f.nome as funcao_nome,
    sup.nome as supervisor_nome,
    c.created_at
FROM colaboradores c
LEFT JOIN setores s ON c.setor_id = s.id
LEFT JOIN funcoes f ON c.funcao_id = f.id
LEFT JOIN colaboradores sup ON c.supervisor_id = sup.id;

CREATE VIEW vw_avaliacoes_completo AS
SELECT 
    a.id,
    a.trimestre,
    a.ano,
    a.status,
    a.score_total,
    c.nome as colaborador_nome,
    c.matricula as colaborador_matricula,
    av.nome as avaliador_nome,
    s.nome as setor_nome,
    a.created_at,
    a.data_conclusao
FROM avaliacoes a
JOIN colaboradores c ON a.colaborador_id = c.id
JOIN colaboradores av ON a.avaliador_id = av.id
LEFT JOIN setores s ON c.setor_id = s.id;

CREATE VIEW vw_estatisticas_setor AS
SELECT 
    s.id as setor_id,
    s.nome as setor_nome,
    COUNT(a.id) as total_avaliacoes,
    COUNT(CASE WHEN a.status = 'concluida' THEN 1 END) as avaliacoes_concluidas,
    AVG(CASE WHEN a.status = 'concluida' THEN a.score_total END) as media_scores,
    MAX(a.ano) as ultimo_ano,
    MAX(a.trimestre) as ultimo_trimestre
FROM setores s
LEFT JOIN colaboradores c ON s.id = c.setor_id
LEFT JOIN avaliacoes a ON c.id = a.colaborador_id
GROUP BY s.id, s.nome;

-- STORED PROCEDURES
DELIMITER //

CREATE PROCEDURE sp_estatisticas_colaborador(
    IN p_colaborador_id INT
)
BEGIN
    SELECT 
        COUNT(*) as total_avaliacoes,
        COUNT(CASE WHEN status = 'concluida' THEN 1 END) as avaliacoes_concluidas,
        AVG(CASE WHEN status = 'concluida' THEN score_total END) as media_scores,
        MAX(CASE WHEN status = 'concluida' THEN score_total END) as melhor_score,
        MIN(CASE WHEN status = 'concluida' THEN score_total END) as pior_score,
        COUNT(CASE WHEN status IN ('pendente', 'em_andamento') THEN 1 END) as avaliacoes_pendentes
    FROM avaliacoes 
    WHERE colaborador_id = p_colaborador_id;
END //

CREATE PROCEDURE sp_registrar_tentativa_login(
    IN p_matricula VARCHAR(20),
    IN p_ip_address VARCHAR(45),
    IN p_sucesso BOOLEAN
)
BEGIN
    INSERT INTO tentativas_login (matricula, ip_address, sucesso)
    VALUES (p_matricula, p_ip_address, p_sucesso);
    
    -- Limpar tentativas antigas (mais de 24 horas)
    DELETE FROM tentativas_login 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR);
END //

CREATE PROCEDURE sp_limpar_sessoes_expiradas()
BEGIN
    DECLARE tempo_sessao INT DEFAULT 480; -- 8 horas
    
    -- Buscar configuração de tempo de sessão
    SELECT CAST(valor AS UNSIGNED) INTO tempo_sessao
    FROM configuracoes_sistema 
    WHERE chave = 'tempo_sessao'
    LIMIT 1;
    
    -- Remover sessões inativas
    DELETE FROM sessoes_ativas
    WHERE last_activity < DATE_SUB(NOW(), INTERVAL tempo_sessao MINUTE);
    
    SELECT ROW_COUNT() as sessoes_removidas;
END //

CREATE PROCEDURE sp_criar_avaliacoes_trimestre(
    IN p_trimestre TINYINT,
    IN p_ano YEAR
)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_colaborador_id INT;
    DECLARE v_supervisor_id INT;
    DECLARE avaliacoes_criadas INT DEFAULT 0;
    
    DECLARE cur_colaboradores CURSOR FOR 
        SELECT c.id, c.supervisor_id
        FROM colaboradores c
        WHERE c.ativo = TRUE 
        AND c.nivel != 'superintendente'
        AND c.supervisor_id IS NOT NULL
        AND NOT EXISTS (
            SELECT 1 FROM avaliacoes a 
            WHERE a.colaborador_id = c.id 
            AND a.trimestre = p_trimestre 
            AND a.ano = p_ano
        );
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN cur_colaboradores;
    
    read_loop: LOOP
        FETCH cur_colaboradores INTO v_colaborador_id, v_supervisor_id;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        INSERT INTO avaliacoes (colaborador_id, avaliador_id, trimestre, ano, status)
        VALUES (v_colaborador_id, v_supervisor_id, p_trimestre, p_ano, 'pendente');
        
        SET avaliacoes_criadas = avaliacoes_criadas + 1;
    END LOOP;
    
    CLOSE cur_colaboradores;
    
    SELECT avaliacoes_criadas as avaliacoes_criadas;
END //

DELIMITER ;

-- FUNÇÕES ÚTEIS
DELIMITER //

CREATE FUNCTION fn_nivel_desempenho(score INT)
RETURNS VARCHAR(20)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE nivel VARCHAR(20);
    
    CASE 
        WHEN score >= 90 THEN SET nivel = 'Excepcional';
        WHEN score >= 80 THEN SET nivel = 'Muito Bom';
        WHEN score >= 70 THEN SET nivel = 'Bom';
        WHEN score >= 60 THEN SET nivel = 'Regular';
        WHEN score >= 50 THEN SET nivel = 'Abaixo do Esperado';
        ELSE SET nivel = 'Insatisfatório';
    END CASE;
    
    RETURN nivel;
END //

CREATE FUNCTION fn_ip_bloqueado(p_ip_address VARCHAR(45))
RETURNS BOOLEAN
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE tentativas INT DEFAULT 0;
    DECLARE max_tentativas INT DEFAULT 5;
    
    -- Buscar configuração de máximo de tentativas
    SELECT CAST(valor AS UNSIGNED) INTO max_tentativas
    FROM configuracoes_sistema 
    WHERE chave = 'tentativas_login_max'
    LIMIT 1;
    
    -- Contar tentativas falhadas nas últimas 2 horas
    SELECT COUNT(*) INTO tentativas
    FROM tentativas_login
    WHERE ip_address = p_ip_address 
    AND sucesso = FALSE
    AND created_at > DATE_SUB(NOW(), INTERVAL 2 HOUR);
    
    RETURN tentativas >= max_tentativas;
END //

DELIMITER ;

-- VIEW PARA MONITORAMENTO DE SEGURANÇA
CREATE VIEW vw_seguranca_dashboard AS
SELECT 
    (SELECT COUNT(*) FROM tentativas_login WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) AND sucesso = FALSE) as tentativas_falhadas_24h,
    (SELECT COUNT(DISTINCT ip_address) FROM tentativas_login WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) AND sucesso = FALSE) as ips_suspeitos_24h,
    (SELECT COUNT(*) FROM sessoes_ativas) as sessoes_ativas,
    (SELECT COUNT(*) FROM colaboradores WHERE senha = matricula) as usuarios_senha_padrao,
    (SELECT COUNT(*) FROM logs_sistema WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)) as atividades_24h;

-- CRIAR USUÁRIO SOMENTE LEITURA PARA RELATÓRIOS
DROP USER IF EXISTS 'relatorios_avaliacoes'@'localhost';
CREATE USER 'relatorios_avaliacoes'@'localhost' IDENTIFIED BY 'relatorios_123';
GRANT SELECT ON sistema_avaliacoes.* TO 'relatorios_avaliacoes'@'localhost';
FLUSH PRIVILEGES;

-- CONFIGURAR EVENTOS AUTOMÁTICOS
SET GLOBAL event_scheduler = ON;

DELIMITER //

CREATE EVENT IF NOT EXISTS ev_limpeza_automatica
ON SCHEDULE EVERY 1 HOUR
DO
BEGIN
    -- Limpar sessões expiradas
    CALL sp_limpar_sessoes_expiradas();
    
    -- Limpar tentativas de login antigas (mais de 7 dias)
    DELETE FROM tentativas_login 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
    
    -- Limpar logs antigos (manter apenas 90 dias)
    DELETE FROM logs_sistema 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
END //

DELIMITER ;

-- VERIFICAÇÕES FINAIS E ESTATÍSTICAS
SELECT 'VERIFICAÇÃO DA INSTALAÇÃO' as titulo;

SELECT 
    'Setores criados' as item,
    COUNT(*) as quantidade
FROM setores

UNION ALL

SELECT 
    'Funções criadas' as item,
    COUNT(*) as quantidade
FROM funcoes

UNION ALL

SELECT 
    'Colaboradores criados' as item,
    COUNT(*) as quantidade
FROM colaboradores

UNION ALL

SELECT 
    'Perguntas de avaliação' as item,
    COUNT(*) as quantidade
FROM perguntas_avaliacao

UNION ALL

SELECT 
    'Avaliações de exemplo' as item,
    COUNT(*) as quantidade
FROM avaliacoes

UNION ALL

SELECT 
    'Respostas de exemplo' as item,
    COUNT(*) as quantidade
FROM respostas_avaliacao

UNION ALL

SELECT 
    'Logs do sistema' as item,
    COUNT(*) as quantidade
FROM logs_sistema

UNION ALL

SELECT 
    'Configurações' as item,
    COUNT(*) as quantidade
FROM configuracoes_sistema;

-- VERIFICAR INTEGRIDADE DAS CHAVES ESTRANGEIRAS
SELECT 'VERIFICAÇÃO DE INTEGRIDADE' as titulo;

SELECT 
    'Colaboradores sem setor válido' as verificacao,
    COUNT(*) as problemas
FROM colaboradores c
LEFT JOIN setores s ON c.setor_id = s.id
WHERE c.setor_id IS NOT NULL AND s.id IS NULL

UNION ALL

SELECT 
    'Colaboradores sem função válida' as verificacao,
    COUNT(*) as problemas
FROM colaboradores c
LEFT JOIN funcoes f ON c.funcao_id = f.id
WHERE c.funcao_id IS NOT NULL AND f.id IS NULL

UNION ALL

SELECT 
    'Colaboradores com supervisor inválido' as verificacao,
    COUNT(*) as problemas
FROM colaboradores c1
LEFT JOIN colaboradores c2 ON c1.supervisor_id = c2.id
WHERE c1.supervisor_id IS NOT NULL AND c2.id IS NULL

UNION ALL

SELECT 
    'Avaliações com colaborador inválido' as verificacao,
    COUNT(*) as problemas
FROM avaliacoes a
LEFT JOIN colaboradores c ON a.colaborador_id = c.id
WHERE c.id IS NULL

UNION ALL

SELECT 
    'Avaliações com avaliador inválido' as verificacao,
    COUNT(*) as problemas
FROM avaliacoes a
LEFT JOIN colaboradores c ON a.avaliador_id = c.id
WHERE c.id IS NULL;

-- MOSTRAR HIERARQUIA ORGANIZACIONAL
SELECT 'HIERARQUIA ORGANIZACIONAL' as titulo;

SELECT 
    CASE 
        WHEN c.nivel = 'superintendente' THEN '1. SUPERINTENDENTE'
        WHEN c.nivel = 'gerente' THEN '2. GERENTE'
        WHEN c.nivel = 'supervisor' THEN '3. SUPERVISOR'
        WHEN c.nivel = 'colaborador' THEN '4. COLABORADOR'
    END as nivel_hierarquico,
    c.nome,
    c.matricula,
    s.nome as setor,
    f.nome as funcao,
    sup.nome as supervisor
FROM colaboradores c
LEFT JOIN setores s ON c.setor_id = s.id
LEFT JOIN funcoes f ON c.funcao_id = f.id
LEFT JOIN colaboradores sup ON c.supervisor_id = sup.id
WHERE c.ativo = TRUE
ORDER BY 
    CASE c.nivel 
        WHEN 'superintendente' THEN 1
        WHEN 'gerente' THEN 2
        WHEN 'supervisor' THEN 3
        WHEN 'colaborador' THEN 4
    END,
    c.nome;

-- USUÁRIOS PARA TESTE
SELECT 'USUÁRIOS PARA TESTE' as titulo;

SELECT 
    CONCAT(c.nivel, ' - ', c.nome) as usuario,
    c.matricula as login,
    CASE 
        WHEN c.senha = c.matricula THEN c.matricula
        ELSE 'senha_alterada'
    END as senha,
    CASE 
        WHEN c.senha = c.matricula THEN 'Primeira vez (será redirecionado para alterar senha)'
        ELSE 'Senha já foi alterada'
    END as status_senha
FROM colaboradores c
WHERE c.matricula IN ('SUP001', 'GER001', 'GER002', 'SUV001', 'SUV002', 'COL001', 'COL002')
ORDER BY 
    CASE c.nivel 
        WHEN 'superintendente' THEN 1
        WHEN 'gerente' THEN 2
        WHEN 'supervisor' THEN 3
        WHEN 'colaborador' THEN 4
    END;

SELECT 'INSTALAÇÃO CONCLUÍDA COM SUCESSO!' as status, NOW() as data_instalacao;

-- INSTRUÇÕES FINAIS
SELECT '
PRÓXIMOS PASSOS:
1. Faça login com os usuários de teste mostrados acima
2. Teste a funcionalidade de alterar senha
3. Crie algumas avaliações de teste
4. Verifique os relatórios
5. Configure o sistema conforme necessário

OBSERVAÇÕES IMPORTANTES:
- Usuários com senha = matrícula serão redirecionados para alterar senha
- GER002 e SUV002 já têm senhas alteradas para demonstração
- O sistema de limpeza automática está configurado
- Logs e tentativas de login são monitorados automaticamente
' as instrucoes;