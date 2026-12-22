(function () {
    'use strict';

    var form = document.getElementById('apoiar-pix-form');
    if (!form) {
        return;
    }

    var valorInput = document.getElementById('apoiar-valor-input');
    var gerarBtn = document.getElementById('apoiar-gerar-btn');
    var simularAproEl = document.getElementById('apoiar-simular-apro');
    var chips = document.querySelectorAll('.apoiar-chip[data-valor]');
    var errorBox = document.getElementById('apoiar-error-box');
    var errorMsg = document.getElementById('apoiar-error-msg');

    var pixResult = document.getElementById('apoiar-pix-result');
    var pixWaiting = document.getElementById('apoiar-pix-waiting');
    var pixAmountLabel = document.getElementById('apoiar-pix-amount-label');
    var qrWrapper = document.getElementById('apoiar-qr-wrapper');
    var qrImg = document.getElementById('apoiar-qr-img');
    var copyBox = document.getElementById('apoiar-copy-box');
    var copiaColaInput = document.getElementById('apoiar-copia-cola');
    var copyBtn = document.getElementById('apoiar-copy-btn');
    var copyLabel = document.getElementById('apoiar-copy-label');
    var thanksBox = document.getElementById('apoiar-thanks-box');
    var thanksText = document.getElementById('apoiar-thanks-text');

    var activeOrderId = null;
    var pollTimer = null;
    var copyFeedbackTimer = null;

    function formatBrl(num) {
        var val = Number(num || 0);
        return 'R$ ' + val.toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function formatYm(ym) {
        var match = /^(\d{4})-(\d{2})$/.exec(String(ym || ''));
        return match ? (match[2] + '/' + match[1]) : String(ym || '');
    }

    function showError(message) {
        errorMsg.textContent = message;
        errorBox.classList.remove('is-hidden');
    }

    function hideError() {
        errorBox.classList.add('is-hidden');
        errorMsg.textContent = '';
    }

    function stopPolling() {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function syncActiveChip() {
        var currentVal = parseFloat(String(valorInput.value).replace(',', '.'));
        chips.forEach(function (chip) {
            var chipVal = parseFloat(chip.getAttribute('data-valor'));
            if (!isNaN(currentVal) && Math.abs(currentVal - chipVal) < 0.001) {
                chip.classList.add('is-active');
            } else {
                chip.classList.remove('is-active');
            }
        });
    }

    function updateDashboard(data) {
        if (!data || !data.success) {
            return;
        }

        var kpiTotal = document.getElementById('kpi-total-arrecadado');
        var kpiCustoAcum = document.getElementById('kpi-custo-acumulado');
        var kpiPeriodoInfo = document.getElementById('kpi-periodo-info');
        var kpiCustoMensal = document.getElementById('kpi-custo-mensal');
        var kpiSaldoLabel = document.getElementById('kpi-saldo-label');
        var kpiSaldoValor = document.getElementById('kpi-saldo-valor');
        var kpiSaldoSub = document.getElementById('kpi-saldo-sub');
        var statusPill = document.getElementById('apoiar-status-pill');
        var progressTitle = document.getElementById('apoiar-progress-title');
        var progressPercent = document.getElementById('apoiar-progress-percent');
        var progressFill = document.getElementById('apoiar-progress-fill');
        var progressCaption = document.getElementById('apoiar-progress-caption');

        var aguardandoInicio = Boolean(data.aguardando_inicio);
        var covered = aguardandoInicio || Number(data.balanco) >= 0;
        var metaRef = Number(data.meta_referencia || data.custo_acumulado || 0);
        var progressCovered = aguardandoInicio
            ? (metaRef > 0 && Number(data.total || 0) >= metaRef)
            : (Number(data.balanco) >= 0);

        if (kpiTotal) {
            kpiTotal.textContent = formatBrl(data.total);
        }
        if (kpiCustoAcum) {
            kpiCustoAcum.textContent = formatBrl(data.custo_acumulado);
        }
        if (kpiPeriodoInfo) {
            if (aguardandoInicio && data.pago_ate) {
                kpiPeriodoInfo.textContent = 'Pago até ' + formatYm(data.pago_ate) + ' · inicia em ' + formatYm(data.mes_inicio);
            } else {
                var qtdMeses = Number(data.meses_contabilizados || 1);
                kpiPeriodoInfo.textContent = 'Desde ' + formatYm(data.mes_inicio) + ' (' + qtdMeses + (qtdMeses === 1 ? ' mês)' : ' meses)');
            }
        }
        if (kpiCustoMensal) {
            kpiCustoMensal.textContent = formatBrl(data.custo_mensal) + '/mês';
        }
        if (kpiSaldoLabel) {
            kpiSaldoLabel.textContent = aguardandoInicio ? 'Reserva antecipada' : (covered ? 'Reserva em caixa' : 'Falta para cobrir');
        }
        if (kpiSaldoValor) {
            if (aguardandoInicio) {
                kpiSaldoValor.textContent = Number(data.excedente) > 0 ? '+' + formatBrl(data.excedente) : formatBrl(0);
            } else {
                kpiSaldoValor.textContent = covered
                    ? '+' + formatBrl(data.excedente)
                    : formatBrl(data.falta_para_cobrir);
            }
            kpiSaldoValor.classList.toggle('is-emerald', covered);
            kpiSaldoValor.classList.toggle('is-amber', !covered);
        }
        if (kpiSaldoSub) {
            if (aguardandoInicio) {
                if (Number(data.meses_reserva) > 0) {
                    kpiSaldoSub.textContent = '~' + Number(data.meses_reserva).toLocaleString('pt-BR', {
                        minimumFractionDigits: 1,
                        maximumFractionDigits: 1
                    }) + ' mês(es) a partir de ' + formatYm(data.mes_inicio);
                } else {
                    kpiSaldoSub.textContent = 'Pago até ' + formatYm(data.pago_ate);
                }
            } else if (covered && Number(data.meses_reserva) > 0) {
                kpiSaldoSub.textContent = '~' + Number(data.meses_reserva).toLocaleString('pt-BR', {
                    minimumFractionDigits: 1,
                    maximumFractionDigits: 1
                }) + ' mês(es) à frente';
            } else if (covered) {
                kpiSaldoSub.textContent = 'Contas em dia';
            } else {
                kpiSaldoSub.textContent = 'Meta mensal: ' + formatBrl(data.custo_mensal);
            }
        }
        if (statusPill) {
            statusPill.textContent = aguardandoInicio ? 'Contas em dia' : (covered ? 'Custos cobertos' : 'Em arrecadação');
            statusPill.classList.toggle('apoiar-pill-emerald', covered);
            statusPill.classList.toggle('apoiar-pill-amber', !covered);
        }
        if (progressTitle) {
            progressTitle.textContent = aguardandoInicio
                ? 'Reserva para o próximo ciclo (a partir de ' + formatYm(data.mes_inicio) + ')'
                : 'Cobertura dos custos acumulados';
        }
        if (progressPercent) {
            progressPercent.textContent = Number(data.percentual_real || 0).toLocaleString('pt-BR', {
                minimumFractionDigits: 1,
                maximumFractionDigits: 1
            }) + '%';
        }
        if (progressFill) {
            progressFill.style.width = Math.min(100, Math.max(0, Number(data.percentual_cobertura || 0))) + '%';
            progressFill.classList.toggle('is-covered', progressCovered);
        }
        if (progressCaption) {
            progressCaption.textContent = aguardandoInicio
                ? formatBrl(data.total) + ' de ' + formatBrl(metaRef) + ' (1º mês)'
                : formatBrl(data.total) + ' de ' + formatBrl(data.custo_acumulado);
        }
    }

    function pollOrderStatus() {
        if (!activeOrderId) {
            stopPolling();
            return;
        }

        fetch('/apoiar/status.php?order_id=' + encodeURIComponent(activeOrderId), {
            cache: 'no-store'
        })
            .then(function (resp) {
                return resp.json();
            })
            .then(function (data) {
                updateDashboard(data);

                if (data && data.paid === true) {
                    stopPolling();
                    pixWaiting.classList.add('is-hidden');
                    qrWrapper.classList.add('is-hidden');
                    copyBox.classList.add('is-hidden');
                    thanksText.textContent = 'Seu Pix foi confirmado e o saldo total arrecadado já foi atualizado para ' + formatBrl(data.total) + '.';
                    thanksBox.classList.remove('is-hidden');
                }
            })
            .catch(function () {
                // Ignora falhas transitórias de rede durante o polling
            });
    }

    chips.forEach(function (chip) {
        chip.addEventListener('click', function () {
            var val = parseFloat(chip.getAttribute('data-valor'));
            valorInput.value = val.toFixed(2);
            syncActiveChip();
            hideError();
        });
    });

    valorInput.addEventListener('input', function () {
        syncActiveChip();
        hideError();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        hideError();

        var raw = String(valorInput.value || '').replace(',', '.');
        var valor = parseFloat(raw);
        if (isNaN(valor) || valor < 1.0) {
            showError('Informe um valor válido de pelo menos R$ 1,00.');
            valorInput.focus();
            return;
        }

        stopPolling();
        activeOrderId = null;

        var originalHtml = gerarBtn.innerHTML;
        gerarBtn.disabled = true;
        gerarBtn.innerHTML = '<span class="material-symbols-outlined" style="font-size:20px;">hourglass_top</span> Gerando...';

        var deviceId = (typeof window.MP_DEVICE_SESSION_ID !== 'undefined' && window.MP_DEVICE_SESSION_ID)
            ? String(window.MP_DEVICE_SESSION_ID)
            : '';

        fetch('/apoiar/criar_pix.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                valor: valor,
                simular_apro: Boolean(simularAproEl && simularAproEl.checked),
                device_id: deviceId
            })
        })
            .then(function (resp) {
                return resp.json().then(function (json) {
                    return { ok: resp.ok, json: json };
                });
            })
            .then(function (result) {
                if (!result.ok || !result.json || !result.json.success) {
                    var msg = (result.json && result.json.error)
                        ? result.json.error
                        : 'Não foi possível gerar o Pix agora.';
                    showError(msg);
                    return;
                }

                var data = result.json;
                activeOrderId = data.order_id;

                pixAmountLabel.textContent = formatBrl(data.amount);
                qrImg.src = 'data:image/png;base64,' + data.qr_code_base64;
                copiaColaInput.value = data.qr_code;

                pixWaiting.classList.remove('is-hidden');
                qrWrapper.classList.remove('is-hidden');
                copyBox.classList.remove('is-hidden');
                thanksBox.classList.add('is-hidden');
                pixResult.classList.remove('is-hidden');

                pixResult.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

                pollTimer = setInterval(pollOrderStatus, 5000);
            })
            .catch(function () {
                showError('Falha de comunicação ao gerar o Pix. Tente novamente em instantes.');
            })
            .finally(function () {
                gerarBtn.disabled = false;
                gerarBtn.innerHTML = originalHtml;
            });
    });

    copyBtn.addEventListener('click', function () {
        var code = copiaColaInput.value;
        if (!code) {
            return;
        }

        function setCopiedFeedback() {
            copyLabel.textContent = 'Copiado!';
            copyBtn.classList.add('apoiar-btn-emerald');
            copyBtn.classList.remove('apoiar-btn-secondary');
            if (copyFeedbackTimer !== null) {
                clearTimeout(copyFeedbackTimer);
            }
            copyFeedbackTimer = setTimeout(function () {
                copyLabel.textContent = 'Copiar';
                copyBtn.classList.remove('apoiar-btn-emerald');
                copyBtn.classList.add('apoiar-btn-secondary');
            }, 2500);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(setCopiedFeedback).catch(function () {
                copiaColaInput.select();
                document.execCommand('copy');
                setCopiedFeedback();
            });
        } else {
            copiaColaInput.select();
            document.execCommand('copy');
            setCopiedFeedback();
        }
    });

    // Atualiza os valores ao carregar a página para evitar cache desatualizado
    fetch('/apoiar/status.php', { cache: 'no-store' })
        .then(function (resp) {
            return resp.json();
        })
        .then(function (data) {
            updateDashboard(data);
        })
        .catch(function () {
            // Mantém valores renderizados no servidor
        });
})();
