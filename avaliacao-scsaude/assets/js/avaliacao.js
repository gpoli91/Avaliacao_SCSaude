/**
 * JavaScript específico para o módulo de avaliações
 * Sistema de Avaliação SC Saúde
 */

// Estender o módulo de avaliação
const AvaliacaoModule = window.AvaliacaoModule || {};

// Calcular média das notas
AvaliacaoModule.calculateAverage = function() {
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
    $('#media-notas').text(average.toFixed(1));
    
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
    
    // Atualizar progresso visual
    updateProgressIndicator(average, count);
};

// Atualizar indicador de progresso
function updateProgressIndicator(average, completedCount) {
    const totalCriterios = $('.criterio-item').length;
    const progressPercent = totalCriterios > 0 ? (completedCount / totalCriterios) * 100 : 0;
    
    // Atualizar barra de progresso se existir
    if ($('#progress-bar').length > 0) {
        $('#progress-bar').css('width', progressPercent + '%')
                          .attr('aria-valuenow', progressPercent)
                          .text(Math.round(progressPercent) + '%');
    }
    
    // Atualizar contador de critérios preenchidos
    if ($('#criterios-count').length > 0) {
        $('#criterios-count').text(`${completedCount}/${totalCriterios} critérios preenchidos`);
    }
}

// Validar formulário de avaliação
AvaliacaoModule.validateEvaluationForm = function() {
    let isValid = true;
    const requiredFields = [];
    
    $('.criterio-item').each(function() {
        const $item = $(this);
        const $notaInput = $item.find('.nota-input');
        const $obsInput = $item.find('.observacao-input');
        const criterio = $item.find('.criterio-header').text();
        
        const nota = $notaInput.val();
        const observacao = $obsInput.val().trim();
        
        // Limpar validações anteriores
        $notaInput.removeClass('is-invalid');
        $obsInput.removeClass('is-invalid');
        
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
        
        // Validar range da nota
        if (nota && (nota < 1 || nota > 10)) {
            $notaInput.addClass('is-invalid');
            isValid = false;
        }
    });
    
    if (!isValid) {
        SCAvaliacaoApp.showToast('warning', 
            `Por favor, preencha as notas (1-10) ou observações para: ${requiredFields.join(', ')}`);
    }
    
    return isValid;
};

// Salvar rascunho da avaliação
AvaliacaoModule.saveDraft = function(evaluationId) {
    const formData = $('#avaliacaoForm').serialize();
    
    SCAvaliacaoApp.ajax({
        url: window.location.href,
        data: formData + '&action=save_draft',
        showLoading: false,
        success: function(response) {
            if (response.success) {
                $('#last-saved').text('Salvo em ' + new Date().toLocaleTimeString()).show().fadeOut(3000);
            }
        }
    });
};

// Função para destacar critérios com problemas
AvaliacaoModule.highlightIncompleteItems = function() {
    $('.criterio-item').each(function() {
        const $item = $(this);
        const $notaInput = $item.find('.nota-input');
        const $obsInput = $item.find('.observacao-input');
        
        const nota = $notaInput.val();
        const observacao = $obsInput.val().trim();
        
        if (!nota && !observacao) {
            $item.addClass('border-warning');
            $item.removeClass('border-success');
        } else {
            $item.addClass('border-success');
            $item.removeClass('border-warning');
        }
    });
};

// Função para auto-completar observação quando nota é baixa
AvaliacaoModule.autoSuggestObservation = function($notaInput) {
    const nota = parseInt($notaInput.val());
    const $obsInput = $notaInput.closest('.criterio-item').find('.observacao-input');
    
    if (nota && nota < 6 && !$obsInput.val().trim()) {
        const sugestoes = [
            'Necessita melhorar neste aspecto.',
            'Requer desenvolvimento adicional.',
            'Precisa de acompanhamento mais próximo.',
            'Área que necessita atenção especial.'
        ];
        
        const sugestao = sugestoes[Math.floor(Math.random() * sugestoes.length)];
        
        // Mostrar tooltip com sugestão
        $obsInput.attr('placeholder', `Sugestão: ${sugestao}`);
        $obsInput.focus();
    }
};

// Função para validação em tempo real de notas
AvaliacaoModule.validateNoteInput = function($input) {
    const value = parseInt($input.val());
    const $feedback = $input.siblings('.invalid-feedback');
    
    if (value && (value < 1 || value > 10)) {
        $input.addClass('is-invalid');
        if ($feedback.length === 0) {
            $input.after('<div class="invalid-feedback">A nota deve estar entre 1 e 10.</div>');
        }
    } else {
        $input.removeClass('is-invalid');
        $feedback.remove();
    }
};

// Função para gerar relatório rápido de progresso
AvaliacaoModule.generateProgressReport = function() {
    const totalCriterios = $('.criterio-item').length;
    let preenchidos = 0;
    let notasAltas = 0; // >= 8
    let notasBaixas = 0; // < 6
    let semNota = 0;
    
    $('.criterio-item').each(function() {
        const nota = parseInt($(this).find('.nota-input').val());
        const observacao = $(this).find('.observacao-input').val().trim();
        
        if (nota || observacao) {
            preenchidos++;
        }
        
        if (nota) {
            if (nota >= 8) notasAltas++;
            else if (nota < 6) notasBaixas++;
        } else {
            semNota++;
        }
    });
    
    return {
        total: totalCriterios,
        preenchidos: preenchidos,
        percentualCompleto: Math.round((preenchidos / totalCriterios) * 100),
        notasAltas: notasAltas,
        notasBaixas: notasBaixas,
        semNota: semNota
    };
};

// Função para exibir resumo antes de finalizar
AvaliacaoModule.showFinalizationSummary = function() {
    const report = this.generateProgressReport();
    const media = this.calculateCurrentAverage();
    
    const summaryHtml = `
        <div class="alert alert-info">
            <h6><i class="fas fa-chart-line"></i> Resumo da Avaliação</h6>
            <div class="row">
                <div class="col-md-6">
                    <p><strong>Progresso:</strong> ${report.percentualCompleto}% (${report.preenchidos}/${report.total})</p>
                    <p><strong>Média atual:</strong> ${media.toFixed(1)}</p>
                </div>
                <div class="col-md-6">
                    <p><strong>Notas altas (≥8):</strong> ${report.notasAltas}</p>
                    <p><strong>Notas baixas (<6):</strong> ${report.notasBaixas}</p>
                    <p><strong>Sem nota:</strong> ${report.semNota}</p>
                </div>
            </div>
        </div>
    `;
    
    return summaryHtml;
};

// Calcular média atual
AvaliacaoModule.calculateCurrentAverage = function() {
    let total = 0;
    let count = 0;
    
    $('.nota-input').each(function() {
        const value = parseFloat($(this).val());
        if (!isNaN(value) && value > 0) {
            total += value;
            count++;
        }
    });
    
    return count > 0 ? (total / count) : 0;
};

// Inicialização específica do módulo
$(document).ready(function() {
    // Auto-salvar rascunho a cada 2 minutos
    if ($('#avaliacaoForm').length > 0) {
        const evaluationId = $('#avaliacaoForm').data('evaluation-id');
        if (evaluationId) {
            setInterval(() => {
                if (!$('#avaliacaoForm').data('submitting')) {
                    AvaliacaoModule.saveDraft(evaluationId);
                }
            }, 120000); // 2 minutos
        }
        
        // Calcular média quando as notas mudarem
        $(document).on('input', '.nota-input', function() {
            AvaliacaoModule.calculateAverage();
            AvaliacaoModule.validateNoteInput($(this));
            AvaliacaoModule.autoSuggestObservation($(this));
            AvaliacaoModule.highlightIncompleteItems();
        });
        
        // Destacar itens quando observações mudarem
        $(document).on('input', '.observacao-input', function() {
            AvaliacaoModule.highlightIncompleteItems();
        });
        
        // Validar antes de submeter
        $('#avaliacaoForm').on('submit', function(e) {
            const action = $('#form_action').val();
            
            if (action === 'finalize' && !AvaliacaoModule.validateEvaluationForm()) {
                e.preventDefault();
                return false;
            }
            
            // Mostrar resumo antes de finalizar
            if (action === 'finalize') {
                const summary = AvaliacaoModule.showFinalizationSummary();
                
                // Criar modal de confirmação com resumo
                const modalHtml = `
                    <div class="modal fade" id="confirmFinalizationModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Confirmar Finalização</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    ${summary}
                                    <p class="text-warning">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        <strong>Atenção:</strong> Após finalizada, a avaliação não poderá mais ser editada.
                                    </p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="button" class="btn btn-danger" id="confirmFinalize">
                                        <i class="fas fa-check-circle"></i> Finalizar Avaliação
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                
                e.preventDefault();
                
                $('body').append(modalHtml);
                $('#confirmFinalizationModal').modal('show');
                
                $('#confirmFinalize').on('click', function() {
                    $('#confirmFinalizationModal').modal('hide');
                    $('#avaliacaoForm').data('submitting', true);
                    $('#avaliacaoForm')[0].submit();
                });
                
                $('#confirmFinalizationModal').on('hidden.bs.modal', function() {
                    $(this).remove();
                });
                
                return false;
            }
        });
        
        // Inicialização
        AvaliacaoModule.calculateAverage();
        AvaliacaoModule.highlightIncompleteItems();
    }
    
    // Adicionar atalhos de teclado
    $(document).on('keydown', function(e) {
        // Ctrl+S para salvar rascunho
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            if ($('#avaliacaoForm').length > 0) {
                $('#form_action').val('save_draft');
                $('#avaliacaoForm').submit();
            }
        }
    });
    
    // Tooltip para notas
    $('.nota-input').each(function() {
        $(this).attr('title', 'Escala: 1=Muito Ruim, 5=Regular, 8=Bom, 10=Excelente');
    });
    
    // Contador de caracteres para observações
    $('.observacao-input').each(function() {
        const $textarea = $(this);
        const maxLength = 500; // Limite sugerido
        
        $textarea.after(`<small class="form-text text-muted char-count">0/${maxLength} caracteres</small>`);
        
        $textarea.on('input', function() {
            const currentLength = $(this).val().length;
            const $counter = $(this).siblings('.char-count');
            $counter.text(`${currentLength}/${maxLength} caracteres`);
            
            if (currentLength > maxLength * 0.9) {
                $counter.addClass('text-warning');
            } else {
                $counter.removeClass('text-warning');
            }
        });
    });
});
