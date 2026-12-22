<?php
$chCssVer = @filemtime($_SERVER['DOCUMENT_ROOT'] . '/css/clube_historico.css') ?: time();
?>
<link rel="stylesheet" href="/css/clube_historico.css?v=<?php echo $chCssVer; ?>">

<div id="modalClubeHistorico" class="ch-overlay" role="dialog" aria-modal="true" aria-labelledby="chModalTitulo">
    <div class="ch-dialog">
        <div class="ch-header">
            <div class="ch-header-club">
                <img id="chHeaderCrest" class="ch-header-crest" src="/images/escudos/0.png" alt="Escudo">
                <div>
                    <h3 id="chModalTitulo" class="ch-header-title">Histórico de Identidade</h3>
                    <p id="chHeaderSub" class="ch-header-subtitle">Carregando...</p>
                </div>
            </div>
            <button type="button" id="chBtnFechar" class="ch-close-btn" title="Fechar">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div class="ch-tabs">
            <button type="button" class="ch-tab-btn active" data-ch-tab="eras">
                <span class="material-symbols-outlined" style="font-size:18px;">history</span>
                <span>Eras Anteriores (Retroativo)</span>
            </button>
            <button type="button" class="ch-tab-btn" id="chTabBtnRebrand" data-ch-tab="rebrand" style="display:none;">
                <span class="material-symbols-outlined" style="font-size:18px;">published_with_changes</span>
                <span>Registrar Rebrand</span>
            </button>
        </div>

        <div class="ch-body">
            <div id="chAlertError" class="ch-alert ch-alert-error"></div>
            <div id="chAlertSuccess" class="ch-alert ch-alert-success"></div>

            <!-- ABA: ERAS ANTERIORES / RETROATIVO -->
            <div id="chPanelEras">
                <div class="ch-toolbar-row">
                    <span style="font-size:0.84rem; color:#475569;">
                        Cadastre nomes, escudos e uniformes antigos para preservar o passado do time sem dividir suas estatísticas.
                    </span>
                    <button type="button" id="chBtnAbrirFormEra" class="ch-btn-primary" style="display:none;">
                        <span class="material-symbols-outlined" style="font-size:18px;">add</span>
                        <span>Adicionar Era Antiga</span>
                    </button>
                </div>

                <!-- Formulário de Era Retroativa (Adicionar / Editar) -->
                <form id="chFormEra" class="ch-form-card" style="display:none;" enctype="multipart/form-data">
                    <h4 id="chFormEraTitulo" class="ch-form-title">Adicionar Era Histórica</h4>
                    <input type="hidden" id="chEraIdInput" name="era_id" value="">

                    <div class="ch-form-grid">
                        <div class="ch-field">
                            <label for="chEraNome">Nome na época *</label>
                            <input type="text" id="chEraNome" name="nome" required placeholder="Ex: Palestra Itália">
                        </div>
                        <div class="ch-field">
                            <label for="chEraSigla">Sigla na época (opcional)</label>
                            <input type="text" id="chEraSigla" name="sigla" maxlength="10" placeholder="Ex: PAL">
                        </div>
                        <div class="ch-field">
                            <label for="chEraInicio">Início (ano ou data, opcional)</label>
                            <input type="text" id="chEraInicio" name="data_inicio" placeholder="Ex: 1914 ou 1914-08-26">
                            <small>Aceita ano (1914), AAAA-MM-DD ou DD/MM/AAAA</small>
                        </div>
                        <div class="ch-field">
                            <label for="chEraFim">Fim dessa identidade *</label>
                            <input type="text" id="chEraFim" name="data_fim" required placeholder="Ex: 1942 ou 1942-09-14">
                            <small>Jogos e edições até essa data usarão esta era</small>
                        </div>
                        <div class="ch-field ch-field-full">
                            <label for="chEraObs">Observação (opcional)</label>
                            <input type="text" id="chEraObs" name="observacao" maxlength="255" placeholder="Ex: Nome de fundação antes da mudança de 1942">
                        </div>
                        <div class="ch-field">
                            <label for="chEraEscudo">Escudo da época</label>
                            <input type="file" id="chEraEscudo" name="escudo" accept=".png,.jpg,.jpeg,.webp">
                            <small id="chEraEscudoAtualInfo"></small>
                        </div>
                        <div class="ch-field">
                            <label for="chEraMascote">Mascote da época (opcional)</label>
                            <input type="file" id="chEraMascote" name="mascote" accept=".png,.jpg,.jpeg,.webp">
                            <small id="chEraMascoteAtualInfo"></small>
                        </div>
                        <div class="ch-field">
                            <label for="chEraUni1">Uniforme 1 da época (opcional)</label>
                            <input type="file" id="chEraUni1" name="uni1" accept=".png,.jpg,.jpeg,.webp">
                            <small id="chEraUni1AtualInfo"></small>
                        </div>
                        <div class="ch-field">
                            <label for="chEraUni2">Uniforme 2 da época (opcional)</label>
                            <input type="file" id="chEraUni2" name="uni2" accept=".png,.jpg,.jpeg,.webp">
                            <small id="chEraUni2AtualInfo"></small>
                        </div>
                        <div class="ch-field ch-field-full" id="chEraBaseCheckRow">
                            <div class="ch-check-row">
                                <label class="ch-check-label">
                                    <input type="checkbox" id="chChkUsarEscudoAtual" name="usar_escudo_atual" value="1">
                                    <span>Copiar escudo atual (se não enviar arquivo novo)</span>
                                </label>
                                <label class="ch-check-label">
                                    <input type="checkbox" id="chChkUsarUnisAtuais" name="usar_uniformes_atuais" value="1">
                                    <span>Copiar uniformes atuais (se não enviar arquivos novos)</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="ch-form-footer">
                        <button type="button" id="chBtnCancelarEra" class="ch-btn-secondary">Cancelar</button>
                        <button type="submit" id="chBtnSalvarEra" class="ch-btn-primary">Salvar Era</button>
                    </div>
                </form>

                <div id="chErasListContainer" class="ch-eras-list"></div>
            </div>

            <!-- ABA: REGISTRAR REBRAND -->
            <div id="chPanelRebrand" style="display:none;">
                <div class="ch-info-note">
                    <strong>Como funciona:</strong> a identidade atual (nome, sigla, escudo e uniformes atuais) será salva automaticamente no histórico até a data informada, e os novos dados passarão a ser a identidade atual do mesmo ID.
                </div>

                <form id="chFormRebrand" class="ch-form-card" enctype="multipart/form-data">
                    <div class="ch-form-grid">
                        <div class="ch-field">
                            <label for="chRebrandNovoNome">Novo Nome *</label>
                            <input type="text" id="chRebrandNovoNome" name="novo_nome" required>
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandNovaSigla">Nova Sigla (opcional)</label>
                            <input type="text" id="chRebrandNovaSigla" name="nova_sigla" maxlength="3" style="text-transform:uppercase;">
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandDataFim">Identidade atual vigorou até *</label>
                            <input type="text" id="chRebrandDataFim" name="data_fim_anterior" required placeholder="Ex: 2026-12-21 ou 2025">
                            <small>Último dia/ano do nome ou escudo anterior</small>
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandObs">Motivo / Observação</label>
                            <input type="text" id="chRebrandObs" name="observacao" maxlength="255" placeholder="Ex: Novo escudo / SAF / Mudança de nome">
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandEscudo">Novo Escudo (opcional — mantém o atual se vazio)</label>
                            <input type="file" id="chRebrandEscudo" name="escudo" accept=".png,.jpg,.jpeg,.webp">
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandMascote">Novo Mascote (opcional)</label>
                            <input type="file" id="chRebrandMascote" name="mascote" accept=".png,.jpg,.jpeg,.webp">
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandUni1">Novo Uniforme 1 (opcional)</label>
                            <input type="file" id="chRebrandUni1" name="uni1" accept=".png,.jpg,.jpeg,.webp">
                        </div>
                        <div class="ch-field">
                            <label for="chRebrandUni2">Novo Uniforme 2 (opcional)</label>
                            <input type="file" id="chRebrandUni2" name="uni2" accept=".png,.jpg,.jpeg,.webp">
                        </div>
                    </div>

                    <div class="ch-form-footer">
                        <button type="submit" id="chBtnSalvarRebrand" class="ch-btn-primary">
                            <span class="material-symbols-outlined" style="font-size:18px;">published_with_changes</span>
                            <span>Arquivar Atual e Aplicar Rebrand</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    if (window.__chModalInitialized) return;
    window.__chModalInitialized = true;

    var state = {
        clubeId: 0,
        podeEditar: false,
        clube: null,
        eras: [],
        onSaved: null
    };

    function escHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showAlert(type, msg) {
        $('#chAlertError, #chAlertSuccess').hide().empty();
        if (!msg) return;
        var el = type === 'success' ? $('#chAlertSuccess') : $('#chAlertError');
        var icon = type === 'success' ? 'check_circle' : 'error';
        el.html('<span class="material-symbols-outlined" style="font-size:18px; flex-shrink:0;">' + icon + '</span><span>' + escHtml(msg) + '</span>').css('display', 'flex');
    }

    function switchTab(tab) {
        $('.ch-tab-btn').removeClass('active');
        $('.ch-tab-btn[data-ch-tab="' + tab + '"]').addClass('active');
        if (tab === 'rebrand' && state.podeEditar) {
            $('#chPanelEras').hide();
            $('#chPanelRebrand').show();
        } else {
            $('#chPanelRebrand').hide();
            $('#chPanelEras').show();
        }
    }

    function resetEraForm() {
        var form = document.getElementById('chFormEra');
        if (form) form.reset();
        $('#chEraIdInput').val('');
        $('#chFormEraTitulo').text('Adicionar Era Antiga (Retroativo)');
        $('#chBtnSalvarEra').text('Salvar Era');
        $('#chEraEscudoAtualInfo, #chEraUni1AtualInfo, #chEraUni2AtualInfo, #chEraMascoteAtualInfo').text('');
        $('#chEraBaseCheckRow').show();
        $('#chFormEra').hide();
    }

    function renderModalData(data) {
        state.clube = data.clube || {};
        state.eras = Array.isArray(data.eras) ? data.eras : [];
        if (typeof data.pode_editar !== 'undefined') {
            state.podeEditar = !!data.pode_editar;
        }

        var crestFile = state.clube.escudo || '0.png';
        $('#chHeaderCrest').attr('src', '/images/escudos/' + encodeURIComponent(crestFile));
        $('#chModalTitulo').text('Identidade Histórica — ' + (state.clube.nome || ''));
        $('#chHeaderSub').text(
            state.eras.length > 0
                ? state.eras.length + (state.eras.length === 1 ? ' era anterior registrada' : ' eras anteriores registradas')
                : 'Nenhuma era anterior registrada ainda'
        );

        if (state.podeEditar) {
            $('#chTabBtnRebrand').css('display', 'inline-flex');
            $('#chBtnAbrirFormEra').css('display', 'inline-flex');
        } else {
            $('#chTabBtnRebrand').hide();
            $('#chBtnAbrirFormEra').hide();
            switchTab('eras');
        }

        // Pre-preencher Rebrand com valores atuais como referência
        $('#chRebrandNovoNome').val(state.clube.nome || '');
        $('#chRebrandNovaSigla').val(state.clube.sigla || '');
        if (!$('#chRebrandDataFim').val()) {
            var ontem = new Date(Date.now() - 86400000);
            var yyyy = ontem.getFullYear();
            var mm = String(ontem.getMonth() + 1).padStart(2, '0');
            var dd = String(ontem.getDate()).padStart(2, '0');
            $('#chRebrandDataFim').val(yyyy + '-' + mm + '-' + dd);
        }

        var listEl = $('#chErasListContainer');
        if (state.eras.length === 0) {
            listEl.html('<div class="ch-empty-state">Nenhuma identidade anterior registrada para este time.' + (state.podeEditar ? ' Use <strong>Adicionar Era Antiga</strong> para cadastrar passados retroativamente ou <strong>Registrar Rebrand</strong> para mudar o atual.' : '') + '</div>');
            return;
        }

        var html = '';
        state.eras.forEach(function(era) {
            var escudoSrc = era.escudo ? '/images/escudos/' + encodeURIComponent(era.escudo) : '/images/escudos/' + encodeURIComponent(crestFile);
            html += '<div class="ch-era-item" data-era-id="' + era.id + '">';
            html += '  <div class="ch-era-main">';
            html += '    <img class="ch-era-crest" src="' + escudoSrc + '" alt="' + escHtml(era.nome) + '">';
            html += '    <div class="ch-era-info">';
            html += '      <div class="ch-era-name-row">';
            html += '        <span class="ch-era-name">' + escHtml(era.nome) + '</span>';
            if (era.sigla) {
                html += '        <span class="ch-era-sigla">' + escHtml(era.sigla) + '</span>';
            }
            if (era.periodo_formatado) {
                html += '        <span class="ch-era-period">' + escHtml(era.periodo_formatado) + '</span>';
            }
            html += '      </div>';
            if (era.observacao) {
                html += '      <p class="ch-era-obs">' + escHtml(era.observacao) + '</p>';
            }
            html += '    </div>';
            if (era.uniforme1 || era.uniforme2) {
                html += '    <div class="ch-era-kits">';
                if (era.uniforme1) {
                    html += '<img class="ch-era-kit" src="/images/uniformes/' + encodeURIComponent(era.uniforme1) + '" title="Uniforme 1">';
                }
                if (era.uniforme2) {
                    html += '<img class="ch-era-kit" src="/images/uniformes/' + encodeURIComponent(era.uniforme2) + '" title="Uniforme 2">';
                }
                html += '    </div>';
            }
            html += '  </div>';
            if (state.podeEditar) {
                html += '  <div class="ch-era-actions">';
                html += '    <button type="button" class="ch-btn-icon-sm ch-edit-era-btn" data-era-id="' + era.id + '" title="Editar era"><span class="material-symbols-outlined" style="font-size:17px;">edit</span></button>';
                html += '    <button type="button" class="ch-btn-danger-sm ch-delete-era-btn" data-era-id="' + era.id + '" title="Excluir era"><span class="material-symbols-outlined" style="font-size:17px;">delete</span></button>';
                html += '  </div>';
            }
            html += '</div>';
        });
        listEl.html(html);
    }

    function loadHistorico(clubeId, initialTab) {
        showAlert('', '');
        resetEraForm();
        $('#chErasListContainer').html('<div class="ch-empty-state">Carregando histórico...</div>');

        $.ajax({
            url: '/times/clube_historico_api.php',
            type: 'GET',
            dataType: 'json',
            cache: false,
            data: { action: 'list', clube_id: clubeId }
        }).done(function(res) {
            if (!res || !res.success) {
                showAlert('error', (res && res.error) ? res.error : 'Não foi possível carregar o histórico.');
                return;
            }
            renderModalData(res);
            if (initialTab === 'add_era' && state.podeEditar) {
                switchTab('eras');
                $('#chFormEra').slideDown(150);
            } else {
                switchTab(initialTab || 'eras');
            }
        }).fail(function() {
            showAlert('error', 'Erro de comunicação ao buscar o histórico do clube.');
        });
    }

    window.openClubeHistoricoModal = function(clubeId, initialTab, onSavedCallback) {
        state.clubeId = parseInt(clubeId, 10) || 0;
        state.onSaved = (typeof onSavedCallback === 'function') ? onSavedCallback : null;
        if (!state.clubeId) return;

        $('#modalClubeHistorico').css('display', 'flex').hide().fadeIn(180);
        loadHistorico(state.clubeId, initialTab || 'eras');
    };

    $(document).on('click', '.ch-tab-btn', function() {
        switchTab($(this).attr('data-ch-tab'));
    });

    $(document).on('click', '#chBtnFechar', function() {
        $('#modalClubeHistorico').fadeOut(180);
    });

    $(document).on('click', '#modalClubeHistorico', function(e) {
        if ($(e.target).is('#modalClubeHistorico')) {
            $('#modalClubeHistorico').fadeOut(180);
        }
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $('#modalClubeHistorico').is(':visible')) {
            $('#modalClubeHistorico').fadeOut(180);
        }
    });

    $(document).on('click', '#chBtnAbrirFormEra', function() {
        showAlert('', '');
        resetEraForm();
        $('#chFormEra').slideDown(150);
    });

    $(document).on('click', '#chBtnCancelarEra', function() {
        resetEraForm();
    });

    $(document).on('click', '.ch-edit-era-btn', function() {
        var eraId = parseInt($(this).attr('data-era-id'), 10);
        var era = state.eras.find(function(item) { return parseInt(item.id, 10) === eraId; });
        if (!era) return;

        showAlert('', '');
        var form = document.getElementById('chFormEra');
        if (form) form.reset();
        $('#chEraIdInput').val(era.id);
        $('#chFormEraTitulo').text('Editar Era Histórica');
        $('#chBtnSalvarEra').text('Atualizar Era');
        $('#chEraNome').val(era.nome || '');
        $('#chEraSigla').val(era.sigla || '');
        $('#chEraInicio').val(era.data_inicio || '');
        $('#chEraFim').val(era.data_fim || '');
        $('#chEraObs').val(era.observacao || '');
        $('#chEraEscudoAtualInfo').text(era.escudo ? 'Atual: ' + era.escudo : 'Sem escudo próprio (usa fallback)');
        $('#chEraUni1AtualInfo').text(era.uniforme1 ? 'Atual: ' + era.uniforme1 : '');
        $('#chEraUni2AtualInfo').text(era.uniforme2 ? 'Atual: ' + era.uniforme2 : '');
        $('#chEraMascoteAtualInfo').text(era.mascote ? 'Atual: ' + era.mascote : '');
        $('#chEraBaseCheckRow').hide();
        $('#chFormEra').slideDown(150);
    });

    $(document).on('click', '.ch-delete-era-btn', function() {
        var eraId = parseInt($(this).attr('data-era-id'), 10);
        if (!eraId || !confirm('Remover esta era do histórico? As imagens não serão apagadas do disco.')) {
            return;
        }
        showAlert('', '');
        $.ajax({
            url: '/times/clube_historico_api.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'delete_era', clube_id: state.clubeId, era_id: eraId }
        }).done(function(res) {
            if (res && res.success) {
                renderModalData(res);
                showAlert('success', res.message || 'Era removida.');
                if (state.onSaved) state.onSaved(res);
            } else {
                showAlert('error', (res && res.error) ? res.error : 'Não foi possível excluir a era.');
            }
        }).fail(function() {
            showAlert('error', 'Erro ao conectar com o servidor.');
        });
    });

    $(document).on('submit', '#chFormEra', function(e) {
        e.preventDefault();
        showAlert('', '');
        var eraId = ($('#chEraIdInput').val() || '').trim();
        var formData = new FormData(this);
        formData.append('action', eraId ? 'update_era' : 'add_era');
        formData.append('clube_id', state.clubeId);

        var btn = $('#chBtnSalvarEra').prop('disabled', true);
        $.ajax({
            url: '/times/clube_historico_api.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            cache: false,
            dataType: 'json'
        }).done(function(res) {
            btn.prop('disabled', false);
            if (res && res.success) {
                resetEraForm();
                renderModalData(res);
                showAlert('success', res.message || 'Era salva com sucesso!');
                if (state.onSaved) state.onSaved(res);
            } else {
                showAlert('error', (res && res.error) ? res.error : 'Erro ao salvar era.');
            }
        }).fail(function() {
            btn.prop('disabled', false);
            showAlert('error', 'Erro de comunicação ao salvar era.');
        });
    });

    $(document).on('submit', '#chFormRebrand', function(e) {
        e.preventDefault();
        showAlert('', '');
        var formData = new FormData(this);
        formData.append('action', 'rebrand');
        formData.append('clube_id', state.clubeId);

        var btn = $('#chBtnSalvarRebrand').prop('disabled', true);
        $.ajax({
            url: '/times/clube_historico_api.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            cache: false,
            dataType: 'json'
        }).done(function(res) {
            btn.prop('disabled', false);
            if (res && res.success) {
                document.getElementById('chFormRebrand').reset();
                renderModalData(res);
                switchTab('eras');
                showAlert('success', res.message || 'Rebrand registrado!');
                if (state.onSaved) state.onSaved(res);
            } else {
                showAlert('error', (res && res.error) ? res.error : 'Erro ao registrar rebrand.');
            }
        }).fail(function() {
            btn.prop('disabled', false);
            showAlert('error', 'Erro de comunicação ao registrar rebrand.');
        });
    });
})();
</script>
