# Sistema de Avaliação - SC Saúde

Sistema web modular para avaliação trimestral de colaboradores da SC Saúde, desenvolvido em PHP com Bootstrap 5.

## 📋 Características

- **Modular**: Organizado em módulos independentes
- **Responsivo**: Interface adaptável a diferentes dispositivos
- **Seguro**: Sistema de autenticação e controle de permissões
- **Auditável**: Log completo de todas as ações
- **Backup**: Sistema automático de backup do banco de dados

## 🖥️ Tecnologias Utilizadas

- **Backend**: PHP 8.0+
- **Banco de Dados**: MariaDB/MySQL
- **Frontend**: HTML5, Bootstrap 5, JavaScript, jQuery
- **Servidor Web**: Apache/Nginx
- **Sistema Operacional**: Ubuntu Server

## 🎨 Design

- **Cores**: Vermelho (#E42320), Azul (#005BBB), Branco (#FFFFFF)
- **Fonte**: Roboto
- **Framework CSS**: Bootstrap 5
- **Ícones**: Font Awesome 6

## 📁 Estrutura do Projeto

```
avaliacao-scsaude/
├── config/                 # Configurações do sistema
├── assets/                 # Recursos estáticos (CSS, JS, imagens)
├── includes/               # Arquivos de inclusão
├── modules/                # Módulos do sistema
│   ├── auth/              # Autenticação
│   ├── cadastros/         # Cadastros básicos
│   ├── avaliacoes/        # Módulo de avaliações
│   ├── relatorios/        # Relatórios
│   ├── usuarios/          # Gerenciamento de usuários
│   └── sistema/           # Configurações do sistema
├── database/              # Scripts do banco de dados
├── scripts/               # Scripts auxiliares
├── backups/               # Backups automáticos
└── README.md
```

## 🚀 Instalação

### Pré-requisitos

- Ubuntu Server 20.04 LTS ou superior
- Apache2 ou Nginx
- PHP 8.0 ou superior
- MariaDB 10.4 ou superior
- Composer (opcional)

### Passo 1: Preparar o Ambiente

```bash
# Atualizar sistema
sudo apt update && sudo apt upgrade -y

# Instalar dependências
sudo apt install apache2 mariadb-server php8.0 php8.0-mysql php8.0-mbstring php8.0-xml php8.0-zip php8.0-gd php8.0-curl -y

# Iniciar e habilitar serviços
sudo systemctl start apache2 mariadb
sudo systemctl enable apache2 mariadb
```

### Passo 2: Configurar MariaDB

```bash
# Executar configuração segura
sudo mysql_secure_installation

# Acessar MariaDB
sudo mysql -u root -p

# Criar banco de dados e usuário
CREATE DATABASE avaliacao_scsaude CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'scsaude_user'@'localhost' IDENTIFIED BY 'senha_forte_aqui';
GRANT ALL PRIVILEGES ON avaliacao_scsaude.* TO 'scsaude_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### Passo 3: Instalar o Sistema

```bash
# Criar estrutura de diretórios
sudo mkdir -p /var/www/html/avaliacao-scsaude/{config,assets/{css,js,img,uploads},includes,modules/{auth,cadastros,avaliacoes,relatorios,usuarios,sistema},database,backups,scripts}

# Definir permissões
sudo chown -R www-data:www-data /var/www/html/avaliacao-scsaude/
sudo chmod -R 755 /var/www/html/avaliacao-scsaude/
sudo chmod -R 775 /var/www/html/avaliacao-scsaude/{backups,assets/uploads}
```

### Passo 4: Configurar Banco de Dados

```bash
# Executar script de criação do banco
sudo mysql -u root -p avaliacao_scsaude < /var/www/html/avaliacao-scsaude/database/create_database.sql
```

### Passo 5: Configurar PHP

Edite o arquivo `/var/www/html/avaliacao-scsaude/config/database.php` com suas configurações:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'avaliacao_scsaude');
define('DB_USER', 'scsaude_user');
define('DB_PASS', 'sua_senha_aqui');
```

### Passo 6: Configurar Apache

Crie o virtual host `/etc/apache2/sites-available/avaliacao-scsaude.conf`:

```apache
<VirtualHost *:80>
    ServerName avaliacao.scsaude.local
    DocumentRoot /var/www/html/avaliacao-scsaude
    
    <Directory /var/www/html/avaliacao-scsaude>
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog ${APACHE_LOG_DIR}/avaliacao-scsaude_error.log
    CustomLog ${APACHE_LOG_DIR}/avaliacao-scsaude_access.log combined
</VirtualHost>
```

```bash
# Habilitar site e módulos
sudo a2ensite avaliacao-scsaude
sudo a2enmod rewrite headers expires deflate
sudo systemctl reload apache2
```

### Passo 7: Configurar Backup Automático (Opcional)

```bash
# Tornar script executável
sudo chmod +x /var/www/html/avaliacao-scsaude/scripts/auto_backup.php

# Adicionar ao cron para execução diária às 2h
sudo crontab -e
# Adicionar linha:
0 2 * * * /usr/bin/php /var/www/html/avaliacao-scsaude/scripts/auto_backup.php
```

## 👤 Acesso Inicial

### Usuário Padrão
- **Email**: admin@scsaude.com.br
- **Senha**: admin123
- **Perfil**: TI (acesso total)

⚠️ **IMPORTANTE**: Altere a senha padrão imediatamente após o primeiro acesso!

## 🔐 Níveis de Permissão

1. **TI (Nível 1)**: Acesso total ao sistema
2. **RH (Nível 2)**: Cadastros e relatórios
3. **Superintendente (Nível 3)**: Avalia gerentes
4. **Gerente (Nível 4)**: Avalia supervisores
5. **Supervisor (Nível 5)**: Avalia colaboradores

## 📊 Módulos do Sistema

### 1. Cadastros
- **Setores**: Gerenciamento de setores da empresa
- **Funções**: Funções vinculadas aos setores
- **Colaboradores**: Cadastro de colaboradores e hierarquia
- **Períodos**: Configuração de períodos de avaliação

### 2. Avaliações
- **Nova Avaliação**: Criar novas avaliações
- **Minhas Avaliações**: Gerenciar avaliações do usuário
- **Todas as Avaliações**: Visão geral (apenas RH)

### 3. Relatórios
- **Individual**: Histórico de um colaborador
- **Por Setor**: Análise de desempenho por setor
- **Por Função**: Comparativo entre funções

### 4. Sistema (apenas TI)
- **Usuários**: Gerenciamento completo de usuários
- **Logs**: Auditoria de ações do sistema
- **Backup**: Gestão de backups

## 🔧 Configurações Importantes

### Segurança
- Senhas criptografadas com password_hash()
- Tokens CSRF em todos os formulários
- Controle de sessões com timeout
- Headers de segurança configurados
- Proteção contra XSS e SQL Injection

### Performance
- Cache de recursos estáticos
- Compressão GZIP
- Otimização de consultas SQL
- Índices apropriados no banco

### Backup
- Backup automático configurável
- Compactação de arquivos
- Limpeza automática de backups antigos
- Logs detalhados de operações

## 🐛 Solução de Problemas

### Erro de Conexão com Banco
1. Verificar credenciais em `config/database.php`
2. Confirmar se o serviço MariaDB está ativo
3. Verificar permissões do usuário no banco

### Erro de Permissões
```bash
sudo chown -R www-data:www-data /var/www/html/avaliacao-scsaude/
sudo chmod -R 755 /var/www/html/avaliacao-scsaude/
```

### Erro de Upload
- Verificar configurações de PHP (`upload_max_filesize`, `post_max_size`)
- Confirmar permissões no diretório `assets/uploads/`

### Problema com .htaccess
```bash
sudo a2enmod rewrite
sudo systemctl reload apache2
```

## 📈 Manutenção

### Backups
- Configurar backup automático via interface
- Verificar logs em `/backups/auto_backup.log`
- Manter pelo menos 7 backups recentes

### Logs
- Monitorar logs do sistema regularmente
- Limpar logs antigos conforme necessário
- Verificar tentativas de acesso não autorizado

### Atualizações
- Manter PHP e MariaDB atualizados
- Verificar logs de erro regularmente
- Monitorar uso de disco e performance

## 📞 Suporte

### Contatos
- **TI**: Responsável técnico do sistema
- **RH**: Gestão de usuários e processos

### Logs de Debug
Em ambiente de desenvolvimento, habilite logs detalhados:

```php
// Em config/database.php
ini_set('display_errors', 1);
error_reporting(E_ALL);
```

## 📄 Licença

Sistema desenvolvido exclusivamente para SC Saúde - Plano de Saúde.
Uso restrito e confidencial.

---

**Sistema de Avaliação SC Saúde v1.0.0**  
*Desenvolvido em 2025*
