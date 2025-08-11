</div> <!-- Fim da row -->
    </div> <!-- Fim do container-fluid -->
    
    <!-- Footer -->
    <footer class="footer-sc mt-auto">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-white mb-3">Sistema de Avaliação - SC Saúde</h6>
                    <p class="mb-1">Plano de Saúde SC Saúde</p>
                    <p class="mb-0">Sistema interno para avaliação trimestral de colaboradores</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <p class="mb-1">
                        <i class="fas fa-calendar"></i> 
                        Desenvolvido em <?php echo date('Y'); ?>
                    </p>
                    <p class="mb-1">
                        <i class="fas fa-code"></i> 
                        Versão 1.0.0
                    </p>
                    <p class="mb-0">
                        <i class="fas fa-shield-alt"></i> 
                        Acesso restrito - Intranet
                    </p>
                </div>
            </div>
            <hr class="my-3" style="border-color: rgba(255,255,255,0.2);">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <p class="mb-0">
                        <small>&copy; <?php echo date('Y'); ?> SC Saúde. Todos os direitos reservados.</small>
                    </p>
                </div>
                <div class="col-md-6 text-md-end">
                    <small>
                        <i class="fas fa-clock"></i> 
                        Último acesso: <?php echo isset($_SESSION['last_activity']) ? formatDateTimeBR($_SESSION['last_activity']) : 'N/A'; ?>
                    </small>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts JavaScript -->
    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery (para funcionalidades extras) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.0/jquery.min.js"></script>
    
    <!-- Máscara para campos -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
    
    <!-- Script personalizado -->
    <script src="/avaliacao-scsaude/assets/js/script.js"></script>
    
    <!-- Scripts específicos da página -->
    <?php if (isset($page_scripts)): ?>
        <?php foreach ($page_scripts as $script): ?>
            <script src="<?php echo $script; ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <script>
        // Configurações globais
        $(document).ready(function() {
            // Auto-dismiss para alertas após 5 segundos
            setTimeout(function() {
                $('.alert').fadeOut('slow');
            }, 5000);
            
            // Máscaras para campos
            $('.date-mask').mask('00/00/0000');
            $('.cpf-mask').mask('000.000.000-00');
            $('.phone-mask').mask('(00) 00000-0000');
            
            // Tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Confirmação para exclusões
            $('.btn-delete').on('click', function(e) {
                if (!confirm('Tem certeza que deseja excluir este registro? Esta ação não pode ser desfeita.')) {
                    e.preventDefault();
                }
            });
            
            // Atualizar timestamp da sessão
            updateSessionTimestamp();
            setInterval(updateSessionTimestamp, 300000); // 5 minutos
        });
        
        // Função para atualizar timestamp da sessão
        function updateSessionTimestamp() {
            $.post('/avaliacao-scsaude/modules/auth/update_session.php', {
                action: 'update_timestamp'
            });
        }
        
        // Função para mostrar loading
        function showLoading(element) {
            $(element).html('<i class="fas fa-spinner fa-spin"></i> Carregando...');
            $(element).prop('disabled', true);
        }
        
        // Função para esconder loading
        function hideLoading(element, originalText) {
            $(element).html(originalText);
            $(element).prop('disabled', false);
        }
        
        // Função para exibir toast
        function showToast(type, message) {
            const toastHTML = `
                <div class="toast align-items-center text-white bg-${type} border-0 position-fixed top-0 end-0 m-3" role="alert" style="z-index: 9999;">
                    <div class="d-flex">
                        <div class="toast-body">
                            ${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `;
            
            $('body').append(toastHTML);
            const toast = new bootstrap.Toast($('.toast').last());
            toast.show();
            
            // Remove o toast do DOM após 5 segundos
            setTimeout(function() {
                $('.toast').last().remove();
            }, 5000);
        }
        
        // Validação de formulários
        (function() {
            'use strict';
            window.addEventListener('load', function() {
                var forms = document.getElementsByClassName('needs-validation');
                var validation = Array.prototype.filter.call(forms, function(form) {
                    form.addEventListener('submit', function(event) {
                        if (form.checkValidity() === false) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        form.classList.add('was-validated');
                    }, false);
                });
            }, false);
        })();
    </script>

</body>
</html>
