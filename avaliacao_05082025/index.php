<?php
require_once 'config/database.php';
verificarLogin();

// Verificar se precisa alterar senha
if (verificarNecessidadeAlterarSenha()) {
    header("Location: alterar_senha.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$user_id = $_SESSION['user_id'];
$nivel = $_SESSION['nivel'];

// Buscar dados do usuário logado
$stmt = $db->prepare("
    SELECT c.nome, c.matricula, s.nome as setor, f.nome as funcao, c.nivel 
    FROM colaboradores c 
    LEFT JOIN setores s ON c.setor_id = s.id 
    LEFT JOIN funcoes f ON c.funcao_id = f.id 
    WHERE c.id = ?
");
$stmt->execute([$user_id]);
$usuario = $stmt->fetch();

// Obter estatísticas do dashboard
$stats = obterEstatisticasDashboard($user_id, $nivel);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo SISTEMA_NOME; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        .header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            padding: 1rem 2rem;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
            position: relative;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
            gap: 1rem;
        }

        .logo h1 {
            color: white;
            font-size: 1.8rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .user-section {
            display: flex;
            align-items: center;
            gap: 1rem;
            position: relative;
        }

        .user-info {
            color: white;
            text-align: right;
            cursor: pointer;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.1);
            min-width: 200px;
        }

        .user-info:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .user-info .name {
            font-weight: 600;
            font-size: 1.1rem;
            display: block;
            margin-bottom: 0.2rem;
        }

        .user-info .details {
            font-size: 0.85rem;
            opacity: 0.9;
            display: block;
        }

        .user-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            min-width: 220px;
            padding: 0.5rem 0;
            display: none;
            z-index: 1001;
            margin-top: 0.5rem;
        }

        .user-menu.show {
            display: block;
        }

        .user-menu a {
            display: block;
            padding: 0.75rem 1rem;
            color: #333;
            text-decoration: none;
            transition: background 0.2s;
            font-size: 0.9rem;
            position: relative;
            z-index: 1002;
        }

        .user-menu a:hover {
            background: #f8f9fa;
        }

        .user-menu hr {
            margin: 0.5rem 0;
            border: none;
            border-top: 1px solid #e9ecef;
        }

        .logout-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            font-weight: 500;
            white-space: nowrap;
            font-size: 0.9rem;
        }

        .logout-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .mobile-menu-toggle {
            display: none;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 0.75rem;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.2rem;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .mobile-menu-toggle:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .dashboard {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .card h3 {
            color: #333;
            margin-bottom: 1rem;
            font-size: 1.4rem;
        }

        .card p {
            color: #666;
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }

        .btn {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 0.8rem 1.5rem;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .btn-secondary {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .btn-secondary:hover {
            box-shadow: 0 5px 15px rgba(240, 147, 251, 0.3);
        }

        .btn-success {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }

        .btn-success:hover {
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.3);
        }

        .nav-menu {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .nav-menu h2 {
            color: #333;
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .menu-item {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .menu-item:hover {
            background: #e9ecef;
            transform: translateY(-2px);
            border-color: #667eea;
        }

        .menu-item h4 {
            color: #333;
            margin-bottom: 0.5rem;
        }

        .menu-item p {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border-left: 4px solid;
        }

        .alert-info {
            background: #e3f2fd;
            color: #1976d2;
            border-left-color: #2196f3;
        }

        .alert-warning {
            background: #fff3e0;
            color: #f57c00;
            border-left-color: #ff9800;
        }

        .notification-badge {
            background: #f44336;
            color: white;
            border-radius: 50%;
            padding: 0.2rem 0.5rem;
            font-size: 0.8rem;
            font-weight: bold;
            margin-left: 0.5rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            border-left: 4px solid #667eea;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }

        .quick-actions {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            z-index: 100;
        }

        .quick-actions .fab {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 50%;
            width: 60px;
            height: 60px;
            font-size: 1.5rem;
            cursor: pointer;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
        }

        .quick-actions .fab:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
        }

        .welcome-banner {
            background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(255,255,255,0.85) 100%);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .welcome-banner h2 {
            color: #333;
            margin-bottom: 1rem;
        }

        .welcome-banner p {
            color: #666;
            font-size: 1.1rem;
        }

        /* MEDIA QUERIES RESPONSIVAS */
        @media (max-width: 1024px) {
            .header {
                padding: 1rem 1.5rem;
            }
            
            .container {
                padding: 0 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .header {
                padding: 1rem;
            }
            
            .header-content {
                flex-wrap: wrap;
                justify-content: center;
                text-align: center;
            }
            
            .logo {
                order: 1;
                width: 100%;
                margin-bottom: 1rem;
            }
            
            .logo h1 {
                font-size: 1.5rem;
            }
            
            .user-section {
                order: 2;
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
                gap: 0.5rem;
            }
            
            .user-info {
                min-width: auto;
                text-align: center;
                flex: 1;
                max-width: 250px;
            }
            
            .user-info .name {
                font-size: 1rem;
            }
            
            .user-info .details {
                font-size: 0.8rem;
            }
            
            .logout-btn {
                padding: 0.6rem 1rem;
                font-size: 0.85rem;
            }
            
            .mobile-menu-toggle {
                display: block;
                order: 3;
                margin-top: 0.5rem;
            }
            
            .user-menu {
                position: fixed;
                top: auto;
                bottom: 0;
                left: 0;
                right: 0;
                border-radius: 15px 15px 0 0;
                min-width: auto;
                max-height: 50vh;
                overflow-y: auto;
                z-index: 1001;
            }
            
            .container {
                padding: 0 1rem;
                margin: 1rem auto;
            }
            
            .dashboard {
                grid-template-columns: 1fr;
            }

            .menu-grid {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .welcome-banner {
                padding: 1.5rem;
            }

            .welcome-banner h2 {
                font-size: 1.5rem;
            }

            .welcome-banner p {
                font-size: 1rem;
            }

            .quick-actions {
                bottom: 1rem;
                right: 1rem;
            }

            .quick-actions .fab {
                width: 50px;
                height: 50px;
                font-size: 1.2rem;
            }
        }

        @media (max-width: 480px) {
            .header {
                padding: 0.75rem;
            }
            
            .logo h1 {
                font-size: 1.3rem;
            }
            
            .user-info {
                padding: 0.5rem 0.75rem;
            }
            
            .user-info .name {
                font-size: 0.9rem;
            }
            
            .user-info .details {
                font-size: 0.75rem;
            }
            
            .logout-btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.8rem;
            }
            
            .container {
                padding: 0 0.5rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .welcome-banner {
                padding: 1rem;
            }

            .nav-menu {
                padding: 1.5rem;
            }

            .card {
                padding: 1.5rem;
            }
        }

        @media (max-width: 360px) {
            .header-content {
                gap: 0.5rem;
            }
            
            .user-section {
                gap: 0.3rem;
            }
            
            .user-info {
                font-size: 0.85rem;
                padding: 0.4rem 0.6rem;
            }
            
            .logout-btn {
                padding: 0.4rem 0.6rem;
                font-size: 0.75rem;
            }
        }

        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Overlay para mobile menu */
        .mobile-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            backdrop-filter: blur(2px);
        }

        .mobile-overlay.show {
            display: block;
        }

        @media (min-width: 769px) {
            .mobile-overlay {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-content">
            <div class="logo">
                <h1><?php echo SISTEMA_NOME; ?></h1>
            </div>
            
            <div class="user-section">
                <div class="user-info" onclick="toggleUserMenu(event)">
                    <span class="name"><?php echo explode(' ', $usuario['nome'])[0] . ' ' . (explode(' ', $usuario['nome'])[1] ?? ''); ?></span>
                    <span class="details">
                        <?php echo ucfirst($usuario['nivel']); ?> • 
                        <?php echo $usuario['funcao']; ?><br>
                        <small><?php echo $usuario['setor']; ?></small>
                    </span>
                    <div class="user-menu" id="userMenu" onclick="preventMenuClose(event)">
                        <a href="alterar_senha.php">🔑 Alterar Senha</a>
                        <a href="avaliacoes/minhas.php">📋 Minhas Avaliações</a>
                        <?php if (in_array($nivel, ['superintendente', 'gerente'])): ?>
                        <a href="relatorios/index.php">📊 Relatórios</a>
                        <?php endif; ?>
                        <hr>
                        <a href="logout.php" onclick="return confirmLogout(event)">🚪 Sair do Sistema</a>
                    </div>
                </div>
                
                <a href="logout.php" class="logout-btn" onclick="return confirmLogout(event)">
                    🚪 Sair
                </a>
            </div>
        </div>
    </header>

    <!-- Overlay para mobile -->
    <div class="mobile-overlay" id="mobileOverlay" onclick="closeUserMenu()"></div>

    <div class="container">
        <!-- Banner de Boas-vindas -->
        <div class="welcome-banner fade-in">
            <h2>Bem-vindo, <?php echo explode(' ', $usuario['nome'])[0]; ?>! 👋</h2>
            <p>
                Acesso realizado em <?php echo date('d/m/Y H:i'); ?> • 
                Trimestre atual: <?php echo obterTrimestreAtual(); ?>º/<?php echo date('Y'); ?>
            </p>
        </div>

        <!-- Alertas importantes -->
        <?php if (isPrimeiroAcesso($user_id)): ?>
        <div class="alert alert-warning fade-in">
            ⚠️ <strong>Primeiro acesso detectado!</strong> 
            Recomendamos que você <a href="alterar_senha.php" style="color: #f57c00; text-decoration: underline;">altere sua senha</a> 
            para manter sua conta segura.
        </div>
        <?php endif; ?>

        <!-- Estatísticas rápidas -->
        <?php if (isset($stats['avaliacoes_pendentes']) && $stats['avaliacoes_pendentes'] > 0): ?>
        <div class="stats-grid fade-in">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['avaliacoes_pendentes']; ?></div>
                <div class="stat-label">Avaliações Pendentes</div>
            </div>
        </div>
        <?php endif; ?>

        <div class="nav-menu fade-in">
            <h2>Menu Principal</h2>
            <div class="menu-grid">
                <?php if (in_array($nivel, ['superintendente', 'gerente', 'supervisor'])): ?>
                <div class="menu-item">
                    <h4>🎯 Realizar Avaliações</h4>
                    <p>Avaliar colaboradores subordinados</p>
                    <a href="avaliacoes/listar.php" class="btn">
                        Acessar
                        <?php if (isset($stats['avaliacoes_pendentes']) && $stats['avaliacoes_pendentes'] > 0): ?>
                            <span class="notification-badge"><?php echo $stats['avaliacoes_pendentes']; ?></span>
                        <?php endif; ?>
                    </a>
                </div>
                <?php endif; ?>

                <div class="menu-item">
                    <h4>📋 Minhas Avaliações</h4>
                    <p>Visualizar minhas avaliações recebidas</p>
                    <a href="avaliacoes/minhas.php" class="btn btn-secondary">Ver Avaliações</a>
                </div>

                <?php if (in_array($nivel, ['superintendente', 'gerente'])): ?>
                <div class="menu-item">
                    <h4>📊 Relatórios</h4>
                    <p>Relatórios e estatísticas</p>
                    <a href="relatorios/index.php" class="btn btn-success">Relatórios</a>
                </div>
                <?php endif; ?>

                <?php if ($nivel == 'superintendente'): ?>
                <div class="menu-item">
                    <h4>⚙️ Cadastros</h4>
                    <p>Gerenciar colaboradores e setores</p>
                    <a href="cadastros/index.php" class="btn">Cadastros</a>
                </div>
                <?php endif; ?>

                <div class="menu-item">
                    <h4>🔑 Configurações</h4>
                    <p>Alterar senha e configurações pessoais</p>
                    <a href="alterar_senha.php" class="btn btn-secondary">Configurar</a>
                </div>
            </div>
        </div>

        <div class="dashboard">
            <?php
            // Estatísticas rápidas
            if (in_array($nivel, ['superintendente', 'gerente', 'supervisor'])) {
                // Contar avaliações pendentes
                $stmt = $db->prepare("
                    SELECT COUNT(*) as pendentes 
                    FROM avaliacoes a 
                    JOIN colaboradores c ON a.colaborador_id = c.id 
                    WHERE a.avaliador_id = ? AND a.status = 'pendente'
                ");
                $stmt->execute([$user_id]);
                $pendentes = $stmt->fetch()['pendentes'];
                
                if ($pendentes > 0) {
                    echo '<div class="card">';
                    echo '<h3>⏰ Avaliações Pendentes</h3>';
                    echo '<p>Você possui ' . $pendentes . ' avaliação(ões) pendente(s) para realizar.</p>';
                    echo '<a href="avaliacoes/listar.php" class="btn">Ver Pendentes</a>';
                    echo '</div>';
                }
            }

            // Última avaliação recebida
            if (isset($stats['ultima_avaliacao']) && $stats['ultima_avaliacao']) {
                $ultima_avaliacao = $stats['ultima_avaliacao'];
                
                echo '<div class="card">';
                echo '<h3>📈 Última Avaliação Recebida</h3>';
                echo '<p><strong>Período:</strong> ' . $ultima_avaliacao['trimestre'] . 'º Trimestre de ' . $ultima_avaliacao['ano'] . '</p>';
                echo '<p><strong>Avaliador:</strong> ' . $ultima_avaliacao['avaliador_nome'] . '</p>';
                echo '<p><strong>Data:</strong> ' . $ultima_avaliacao['data_formatada'] . '</p>';
                echo '<p><strong>Status:</strong> ' . ucfirst($ultima_avaliacao['status']) . '</p>';
                
                if ($ultima_avaliacao['status'] == 'concluida') {
                    echo '<a href="avaliacoes/visualizar.php?id=' . $ultima_avaliacao['id'] . '" class="btn btn-secondary">Ver Detalhes</a>';
                } else {
                    echo '<p style="color: #666; font-style: italic;">Avaliação em andamento...</p>';
                }
                echo '</div>';
            }

            // Card de informações úteis
            echo '<div class="card">';
            echo '<h3>💡 Informações Úteis</h3>';
            echo '<p>• Trimestre atual: <strong>' . obterTrimestreAtual() . 'º trimestre de ' . date('Y') . '</strong></p>';
            echo '<p>• Último login: <strong>' . date('d/m/Y H:i') . '</strong></p>';
            echo '<p>• Seu nível: <strong>' . ucfirst($nivel) . '</strong></p>';
            if ($nivel != 'colaborador') {
                echo '<p>• Você pode realizar avaliações</p>';
            }
            echo '<a href="avaliacoes/minhas.php" class="btn btn-success">Ver Meu Histórico</a>';
            echo '</div>';
            ?>
        </div>

        <!-- Ações rápidas (botão flutuante) -->
        <div class="quick-actions">
            <?php if (in_array($nivel, ['superintendente', 'gerente', 'supervisor'])): ?>
            <a href="avaliacoes/listar.php" class="fab" title="Nova Avaliação">
                ➕
            </a>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Função para confirmar logout
        function confirmLogout(event) {
            event.stopPropagation();
            const confirmed = confirm('Tem certeza que deseja sair do sistema?');
            if (confirmed) {
                closeUserMenu();
                return true; // Permite o redirecionamento
            }
            return false; // Cancela o redirecionamento
        }

        // Controle do menu do usuário
        let userMenuOpen = false;

        function toggleUserMenu(event) {
            event.stopPropagation();
            
            const userMenu = document.getElementById('userMenu');
            const overlay = document.getElementById('mobileOverlay');
            
            if (userMenuOpen) {
                closeUserMenu();
            } else {
                openUserMenu();
            }
        }

        function openUserMenu() {
            const userMenu = document.getElementById('userMenu');
            const overlay = document.getElementById('mobileOverlay');
            
            userMenu.classList.add('show');
            
            // Apenas mostrar overlay em mobile
            if (window.innerWidth <= 768) {
                overlay.classList.add('show');
            }
            
            userMenuOpen = true;

            // Adicionar listener para fechar ao clicar fora
            setTimeout(() => {
                document.addEventListener('click', closeMenuOnClickOutside);
            }, 100);
        }

        function closeUserMenu() {
            const userMenu = document.getElementById('userMenu');
            const overlay = document.getElementById('mobileOverlay');
            
            userMenu.classList.remove('show');
            overlay.classList.remove('show');
            userMenuOpen = false;

            document.removeEventListener('click', closeMenuOnClickOutside);
        }

        function closeMenuOnClickOutside(event) {
            const userInfo = document.querySelector('.user-info');
            const userMenu = document.getElementById('userMenu');
            
            // Verificar se o clique foi fora do menu e da área do usuário
            if (!userInfo.contains(event.target) && !userMenu.contains(event.target)) {
                closeUserMenu();
            }
        }

        // Prevenir fechamento quando clicar nos links do menu
        function preventMenuClose(event) {
            event.stopPropagation();
        }

        // Fechar menu com ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && userMenuOpen) {
                closeUserMenu();
            }
        });

        // Atualizar hora em tempo real
        function atualizarHora() {
            const agora = new Date();
            const hora = agora.toLocaleString('pt-BR');
            
            const elemHora = document.querySelector('.hora-atual');
            if (elemHora) {
                elemHora.textContent = hora;
            }
        }

        // Animações de entrada
        function animarCards() {
            const cards = document.querySelectorAll('.card, .menu-item');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        }

        // Redimensionamento da janela
        function handleResize() {
            if (window.innerWidth > 768 && userMenuOpen) {
                const overlay = document.getElementById('mobileOverlay');
                overlay.classList.remove('show');
            }
        }

        // Eventos de inicialização
        document.addEventListener('DOMContentLoaded', function() {
            animarCards();
            
            // Timer para atualizar hora (se necessário)
            setInterval(atualizarHora, 60000);
            
            // Listener para redimensionamento
            window.addEventListener('resize', handleResize);
            
            // Inicializar event listeners do menu
            const userMenu = document.getElementById('userMenu');
            const menuLinks = userMenu.querySelectorAll('a:not([href="logout.php"])'); // Excluir links de logout
            
            // Prevenir propagação de eventos apenas nos links que não são de logout
            menuLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.stopPropagation();
                    // Fechar o menu após um pequeno delay
                    setTimeout(() => {
                        closeUserMenu();
                    }, 100);
                });
            });
        });

        // Atalhos de teclado
        document.addEventListener('keydown', function(e) {
            // Alt + A = Avaliar
            if (e.altKey && e.key === 'a') {
                <?php if (in_array($nivel, ['superintendente', 'gerente', 'supervisor'])): ?>
                window.location.href = 'avaliacoes/listar.php';
                <?php endif; ?>
            }
            
            // Alt + M = Minhas avaliações
            if (e.altKey && e.key === 'm') {
                window.location.href = 'avaliacoes/minhas.php';
            }
            
            // Alt + R = Relatórios
            if (e.altKey && e.key === 'r') {
                <?php if (in_array($nivel, ['superintendente', 'gerente'])): ?>
                window.location.href = 'relatorios/index.php';
                <?php endif; ?>
            }
            
            // Alt + S = Sair
            if (e.altKey && e.key === 's') {
                if (confirm('Tem certeza que deseja sair do sistema?')) {
                    window.location.href = 'logout.php';
                }
            }
        });

        // Tooltip para atalhos - configurar após DOM carregado
        document.addEventListener('DOMContentLoaded', function() {
            const tooltips = {
                'avaliacoes/listar.php': 'Atalho: Alt + A',
                'avaliacoes/minhas.php': 'Atalho: Alt + M',
                'relatorios/index.php': 'Atalho: Alt + R',
                'logout.php': 'Atalho: Alt + S'
            };
            
            Object.keys(tooltips).forEach(href => {
                const links = document.querySelectorAll(`a[href*="${href}"]:not([onclick*="confirmLogout"])`);
                links.forEach(link => {
                    link.title = link.title ? link.title + ' • ' + tooltips[href] : tooltips[href];
                });
            });
        });

        // Smooth scroll para âncoras
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>
