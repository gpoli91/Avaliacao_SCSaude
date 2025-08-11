-- Criar banco de dados para Sistema de Avaliação SC Saúde
CREATE DATABASE IF NOT EXISTS avaliacao_scsaude CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE avaliacao_scsaude;

-- Tabela de perfis/níveis de usuário
CREATE TABLE perfis (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL UNIQUE,
    descricao TEXT,
    nivel INT NOT NULL, -- 1=TI, 2=RH, 3=Superintendente, 4=Gerente, 5=Supervisor
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabela de setores
CREATE TABLE setores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    responsavel VARCHAR(100),
    ativo BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Tabela de funções
CREATE TABLE funcoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    setor_id INT NOT NULL,
    nivel_hierarquico INT NOT NULL, -- 1=Superintendente, 2=Gerente, 3=Supervisor, 4=Colaborador
    ativo BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE CASCADE
);

-- Tabela de usuários
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    perfil_id INT NOT NULL,
    setor_id INT,
    funcao_id INT,
    data_admissao DATE,
    supervisor_id INT, -- Quem avalia este usuário
    ativo BOOLEAN DEFAULT TRUE,
    primeiro_acesso BOOLEAN DEFAULT TRUE,
    ultimo_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (perfil_id) REFERENCES perfis(id),
    FOREIGN KEY (setor_id) REFERENCES setores(id),
    FOREIGN KEY (funcao_id) REFERENCES funcoes(id),
    FOREIGN KEY (supervisor_id) REFERENCES usuarios(id) ON DELETE SET NULL
);

-- Tabela de períodos de avaliação
CREATE TABLE periodos_avaliacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL, -- Ex: "1º Trimestre 2025"
    data_inicio DATE NOT NULL,
    data_fim DATE NOT NULL,
    data_limite_avaliacao DATE NOT NULL,
    ativo BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabela de critérios de avaliação
CREATE TABLE criterios_avaliacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categoria VARCHAR(50) NOT NULL, -- Assiduidade, Disciplina, Ética, Produtividade, Comprometimento
    numero INT NOT NULL, -- 1 ou 2
    pergunta TEXT NOT NULL,
    ordem INT NOT NULL,
    ativo BOOLEAN DEFAULT TRUE
);

-- Tabela de avaliações
CREATE TABLE avaliacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    avaliado_id INT NOT NULL,
    avaliador_id INT NOT NULL,
    periodo_id INT NOT NULL,
    data_avaliacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    observacoes_gerais TEXT,
    finalizada BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (avaliado_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (avaliador_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (periodo_id) REFERENCES periodos_avaliacao(id) ON DELETE CASCADE,
    UNIQUE KEY unique_avaliacao (avaliado_id, periodo_id)
);

-- Tabela de respostas das avaliações
CREATE TABLE avaliacoes_respostas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    avaliacao_id INT NOT NULL,
    criterio_id INT NOT NULL,
    nota INT, -- 1 a 10, NULL se não atingiu nota mínima
    observacao TEXT, -- Justificativa quando nota está vazia
    FOREIGN KEY (avaliacao_id) REFERENCES avaliacoes(id) ON DELETE CASCADE,
    FOREIGN KEY (criterio_id) REFERENCES criterios_avaliacao(id) ON DELETE CASCADE,
    UNIQUE KEY unique_resposta (avaliacao_id, criterio_id)
);

-- Tabela de logs do sistema
CREATE TABLE logs_sistema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT,
    acao VARCHAR(100) NOT NULL,
    tabela_afetada VARCHAR(50),
    registro_id INT,
    dados_anteriores JSON,
    dados_novos JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
);

-- Inserir perfis padrão
INSERT INTO perfis (nome, descricao, nivel) VALUES 
('TI', 'Tecnologia da Informação - Acesso total para manutenção', 1),
('RH', 'Recursos Humanos - Cadastros e relatórios', 2),
('Superintendente', 'Superintendente - Avalia gerentes', 3),
('Gerente', 'Gerente - Avalia supervisores', 4),
('Supervisor', 'Supervisor - Avalia colaboradores', 5);

-- Inserir critérios de avaliação padrão
INSERT INTO criterios_avaliacao (categoria, numero, pergunta, ordem) VALUES 
('Assiduidade', 1, 'O(a) colaborador(a) apresenta frequência diária no trabalho e cumpre com os horários estabelecidos em seu respectivo contrato?', 1),
('Assiduidade', 2, 'O(a) colaborador(a) distribui as suas atividades de forma organizada durante a sua carga horária diária evitando ociosidade e dispersões desnecessárias?', 2),
('Disciplina', 1, 'O(a) colaborador(a) relaciona-se de forma cordial com os colegas de trabalho, clientes e fornecedores da empresa, empregando tom de voz adequado e linguajar condizente com o desempenho de suas atribuições?', 3),
('Disciplina', 2, 'O(a) colaborador(a) respeita as normas da empresa que constam no Regimento Interno apresentando-se ao trabalho com asseio pessoal e utilizando de forma correta o uniforme e o crachá de identificação?', 4),
('Ética', 1, 'O(a) colaborador(a) utiliza de discrição e mantém sigilo relativo às demandas do seu setor com os demais colegas de outros setores e não expõe fora da empresa informações reservadas da mesma?', 5),
('Ética', 2, 'No desenvolvimento de suas atribuições o(a) colaborador(a): se porta de forma respeitosa com os seus colegas evitando comentários desnecessários e/ou críticas não construtivas; valoriza o seu local de trabalho fazendo uso racional e responsável dos recursos da empresa (internet, energia elétrica, material de expediente, etc)?', 6),
('Produtividade', 1, 'O(a) colaborador(a) propõe alterações, otimizações e melhorias nos processos dos quais faz parte e antecipa ações adotando uma postura proativa não se limitando apenas a condutas reativas?', 7),
('Produtividade', 2, 'Estabelecidos os prazos referentes aos compromissos da empresa e de cada setor, o(a) colaborador(a) age em conformidade assumindo suas demandas entregando-as em tempo hábil?', 8),
('Comprometimento', 1, 'O(a) colaborador(a) demonstra estar alinhado aos interesses da empresa e contribui com efetividade na obtenção dos resultados corporativos?', 9),
('Comprometimento', 2, 'O(a) colaborador(a) apresenta desejável domínio sobre suas atribuições e sempre que possível compartilha o conhecimento adquirido com seus colegas facilitando o trabalho em equipe?', 10);

-- Criar usuário administrativo padrão (senha: admin123)
INSERT INTO usuarios (nome, email, senha, perfil_id, ativo, primeiro_acesso) VALUES 
('Administrador', 'admin@scsaude.com.br', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, TRUE, FALSE);
