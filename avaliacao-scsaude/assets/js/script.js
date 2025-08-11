/**
 * JavaScript Personalizado - Sistema de Avaliação SC Saúde
 */

// Configurações globais
const SCAvaliacaoApp = {
    baseUrl: '/avaliacao-scsaude',
    
    // Inicialização
    init: function() {
        this.setupEventHandlers();
        this.setupFormValidation();
        this.setupDataTables();
        this.setupDatePickers();
    },
    
    // Configurar manipuladores de eventos
    setupEventHandlers: function() {
        // Confirmação de exclusão
        $(document).on('click', '.btn-delete', function(e) {
            if (!confirm('Tem certeza que deseja excluir este registro? Esta ação não pode ser desfeita.')) {
                e.preventDefault();
                return false;
            }
        });
        
        // Botões de loading
        $(document).on('click', '.btn-loading', function() {
            const $btn = $(this);
            const originalText = $btn.html();
            $btn.data('original-text', originalText);
            $btn.html('<i class="fas fa-spinner fa-spin"></i> Processando...');
            $btn.prop('disabled', true);
        });
        
        // Reset de formulários
        $(document).on('click', '.btn-reset', function() {
            const formId = $(this).data('form');
            if (formId) {
                $(`#${formId}`)[0].reset();
                $(`#${formId}`).removeClass('was-validated');
            }
        });
        
        // Toggle de senhas
        $(document).on('click', '.toggle-password', function() {
            const target = $(this).data('target');
            const $input = $(target);
            const $icon = $(this).find('i');
            
            if ($input.attr('type') === 'password') {
                $input.attr('type', 'text');
                $icon.removeClass('fa-eye').addClass('fa-eye-slash');
            } else {
                $input.attr('type', 'password');
                $icon.removeClass('fa-eye-slash').addClass('fa-eye');
            }
        });
    },
    
    // Configurar validação de formulários
    setupFormValidation: function() {
        // Validação em tempo real
        $('.form-control').on('blur', function() {
            const $input = $(this);
            if ($input[0].checkValidity()) {
                $input.removeClass('is-invalid').addClass('is-valid');
            } else {
                $input.removeClass('is-valid').addClass('is-invalid');
            }
        });
        
        // Validação de CPF
        $('.cpf-input').on('blur', function() {
            const cpf = $(this).val().replace(/\D/g, '');
            if (cpf && !SCAvaliacaoApp.validateCPF(cpf)) {
                $(this).addClass('is-invalid');
                $(this).siblings('.invalid-feedback').text('CPF inválido');
            }
        });
        
        // Validação de email
        $('.email-input').on('blur', function() {
            const email = $(this).val();
            if (email && !SCAvaliacaoApp.validateEmail(email)) {
                $(this).addClass('is-invalid');
                $(this).siblings('.invalid-feedback').text('Email inválido');
            }
        });
    },
    
    // Configurar DataTables
    setupDataTables: function() {
        if ($.fn.DataTable) {
            $('.data-table').DataTable({
                language: {
                    url: 'https://cdn.datatables.net/plug-ins/1.13.4/i18n/pt-BR.json'
                },
                responsive: true,
                pageLength: 25,
                order: [[0, 'desc']],
                dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>' +
                     '<"row"<"col-sm-12"tr>>' +
                     '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>',
                columnDefs: [
                    {
                        targets: 'no-sort',
                        orderable: false
                    }
                ]
            });
        }
    },
    
    // Configurar seletores de data
    setupDatePickers: function() {
        // Configurar campos de data
        $('.date-input').attr('placeholder', 'dd/mm/aaaa');
        
        // Validação de data
        $('.date-input').on('blur', function() {
            const date = $(this).val();
            if (date && !SCAvaliacaoApp.validateDate(date)) {
                $(this).addClass('is-invalid');
                $(this).siblings('.invalid-feedback').text('Data inválida');
            }
        });
    },
    
    // Validar CPF
    validateCPF: function(cpf) {
        cpf = cpf.replace(/\D/g, '');
        
        if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) {
            return false;
        }
        
        let sum = 0;
        for (let i = 0; i < 9; i++) {
            sum += parseInt(cpf.charAt(i)) * (10 - i);
        }
        
        let remainder = 11 - (sum % 11);
        if (remainder === 10 || remainder === 11) remainder = 0;
        if (remainder !== parseInt(cpf.charAt(9))) return false;
        
        sum = 0;
        for (let i = 0; i < 10; i++) {
            sum += parseInt(cpf.charAt(i)) * (11 - i);
        }
        
        remainder = 11 - (sum % 11);
        if (remainder === 10 || remainder === 11) remainder = 0;
        
        return remainder === parseInt(cpf.charAt(10));
    },
    
    // Validar email
    validateEmail: function(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    },
    
    // Validar data brasileira
    validateDate: function(date) {
        const dateRegex = /^(\d{2})\/(\d{2})\/(\d{4})$/;
        const match = date.match(dateRegex);
        
        if (!match) return false;
        
        const day = parseInt(match[1], 10);
        const month = parseInt(match[2], 10);
        const year = parseInt(match[3], 10);
        
        const dateObj = new Date(year, month - 1, day);
        
        return dateObj.getFullYear() === year &&
               dateObj.getMonth() === month - 1 &&
               dateObj.getDate() === day;
    },
    
    // Mostrar modal de loading
    showLoadingModal: function(message = 'Carregando...') {
        const modalHTML = `
            <div class="modal fade" id="loadingModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-sm modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-body text-center py-4">
                            <div class="spinner-sc mx-auto mb-3"></div>
                            <p class="mb-0">${message}</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        $('body').append(modalHTML);
        $('#loadingModal').modal('show');
    },
    
    // Esconder modal de loading
    hideLoadingModal: function() {
        $('#loadingModal').modal('hide');
        setTimeout(() => {
            $('#loadingModal').remove();
        }, 300);
    },
    
    // AJAX helper
    ajax: function(options) {
        const defaults = {
            type: 'POST',
            dataType: 'json',
            beforeSend: function() {
                if (options.showLoading !== false) {
                    SCAvaliacaoApp.showLoadingModal();
                }
            },
            complete: function() {
                if (options.showLoading !== false) {
                    SCAvaliacaoApp.hideLoadingModal();
                }
            },
            error: function(xhr, status, error) {
                console.error('Erro AJAX:', error);
                SCAvaliacaoApp.showToast('danger', 'Erro ao processar solicitação. Tente novamente.');
            }
        };
        
        return $.ajax($.extend(defaults, options));
    },
    
    // Mostrar toast
    showToast: function(type, message, duration = 5000) {
        const toastId = 'toast_' + Date.now();
        const iconClass = {
            'success': 'fa-check-circle',
            'danger': 'fa-exclamation-triangle',
            'warning': 'fa-exclamation-circle',
            'info': 'fa-info-circle'
        };
        
        const toastHTML = `
            <div id="${toastId}" class="toast align-items-center text-white bg-${type} border-0 position-fixed" 
                 style="top: 20px; right: 20px; z-index: 9999;" role="alert">
                <div class="d-flex">
                    <div class="toast-body">
                        <i class="fas ${iconClass[type]}"></i> ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;
        
        $('body').append(toastHTML);
        const toast = new bootstrap.Toast(document.getElementById(toastId));
        toast.show();
        
        setTimeout(() => {
            $(`#${toastId}`).remove();
        }, duration);
    },
    
    // Formatar moeda brasileira
    formatCurrency: function(value) {
        return new Intl.NumberFormat('pt-BR', {
            style: 'currency',
            currency: 'BRL'
        }).format(value);
    },
    
    // Formatar números
    formatNumber: function(value, decimals = 2) {
        return new Intl.NumberFormat('pt-BR', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        }).format(value);
    },
    
    // Submissão de formulário via AJAX
    submitForm: function(formSelector, options = {}) {
        const $form = $(formSelector);
        const formData = new FormData($form[0]);
        
        const defaults = {
            url: $form.attr('action') || window.location.href,
            type: $form.attr('method') || 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    SCAvaliacaoApp.showToast('success', response.message || 'Operação realizada com sucesso!');
                    if (response.redirect) {
                        setTimeout(() => {
                            window.location.href = response.redirect;
                        }, 1500);
                    }
                } else {
                    SCAvaliacaoApp.showToast('danger', response.message || 'Erro ao processar formulário.');
                }
            }
        };
        
        this.ajax($.extend(defaults, options));
    },
    
    // Carregar conteúdo via AJAX
    loadContent: function(url, targetSelector, options = {}) {
        const defaults = {
            url: url,
            type: 'GET',
            success: function(response) {
                $(targetSelector).html(response);
            }
        };
        
        this.ajax($.extend(defaults, options));
    }
};

// Funções específicas para avaliações
const AvaliacaoModule = {
    // Calcular média das notas
    calculateAverage: function() {
        let total = 0;
        let count = 0;
        
        $('.nota-input').each(function() {
            const value = parseFloat($(this).val());
            if (!isNaN(value) && value > 0) {
                total += value;
                count++;
            }
        });
        
        const average = count > 0 ? (total / count) : 0;
        $('#media-notas').text(SCAvaliacaoApp.formatNumber(average, 1));
        
        // Atualizar classe da média
        const $media = $('#media-notas');
        $media.removeClass('text-success text-warning text-danger');
        
        if (average >= 8) {
            $media.addClass('text-success');
        } else if (average >= 6) {
            $media.addClass('text-warning');
        } else if (average > 0) {
            $media.addClass('text-danger');
        }
    },
    
    // Validar formulário de avaliação
    validateEvaluationForm: function() {
        let isValid = true;
        const requiredFields = [];
        
        $('.criterio-item').each(function() {
            const $item = $(this);
            const $notaInput = $item.find('.nota-input');
            const $obsInput = $item.find('.observacao-input');
            const criterio = $item.find('.criterio-header').text();
            
            const nota = $notaInput.val();
            const observacao = $obsInput.val().trim();
            
            // Se não tem nota, deve ter observação
            if (!nota && !observacao) {
                requiredFields.push(criterio);
                $notaInput.addClass('is-invalid');
                $obsInput.addClass('is-invalid');
                isValid = false;
            } else {
                $notaInput.removeClass('is-invalid');
                $obsInput.removeClass('is-invalid');
            }
        });
        
        if (!isValid) {
            SCAvaliacaoApp.showToast('warning', 
                `Por favor, preencha as notas ou observações para: ${requiredFields.join(', ')}`);
        }
        
        return isValid;
    },
    
    // Salvar rascunho da avaliação
    saveDraft: function(evaluationId) {
        const formData = $('#avaliacaoForm').serialize();
        
        SCAvaliacaoApp.ajax({
            url: SCAvaliacaoApp.baseUrl + '/modules/avaliacoes/save_draft.php',
            data: formData + '&action=save_draft&evaluation_id=' + evaluationId,
            showLoading: false,
            success: function(response) {
                if (response.success) {
                    $('#last-saved').text('Salvo em ' + new Date().toLocaleTimeString());
                }
            }
        });
    }
};

// Inicializar quando o documento estiver pronto
$(document).ready(function() {
    SCAvaliacaoApp.init();
    
    // Auto-salvar rascunho a cada 2 minutos
    if ($('#avaliacaoForm').length > 0) {
        const evaluationId = $('#avaliacaoForm').data('evaluation-id');
        if (evaluationId) {
            setInterval(() => {
                AvaliacaoModule.saveDraft(evaluationId);
            }, 120000); // 2 minutos
        }
        
        // Calcular média quando as notas mudarem
        $(document).on('input', '.nota-input', function() {
            AvaliacaoModule.calculateAverage();
        });
        
        // Validar antes de submeter
        $('#avaliacaoForm').on('submit', function(e) {
            if (!AvaliacaoModule.validateEvaluationForm()) {
                e.preventDefault();
                return false;
            }
        });
    }
});
