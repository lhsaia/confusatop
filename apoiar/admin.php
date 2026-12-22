<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/login_info.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || (int)($_SESSION['admin_status'] ?? 0) !== 1) {
    header('Location: /index.php');
    exit;
}

require_once __DIR__ . '/config.php';

if (empty($_SESSION['apoiar_admin_csrf'])) {
    $_SESSION['apoiar_admin_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = $_SESSION['apoiar_admin_csrf'];

$feedbackMsg = '';
$feedbackType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedCsrf)) {
        $feedbackMsg = 'Token de segurança inválido. Recarregue a página e tente novamente.';
        $feedbackType = 'danger';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'save_custos') {
            $vigenciaMes = trim((string)($_POST['vigencia_mes'] ?? date('Y-m')));
            $vigenciaNota = trim((string)($_POST['vigencia_nota'] ?? ''));

            $rawItens = isset($_POST['itens']) && is_array($_POST['itens']) ? $_POST['itens'] : [];
            $novosItens = [];

            foreach ($rawItens as $itemRow) {
                if (!is_array($itemRow)) {
                    continue;
                }
                $nome = trim((string)($itemRow['nome'] ?? ''));
                if ($nome === '') {
                    continue;
                }
                $descricao = trim((string)($itemRow['descricao'] ?? ''));
                $rawValor = str_replace(',', '.', trim((string)($itemRow['valor_mensal'] ?? '0')));
                $valor = round(max(0.0, (float)$rawValor), 2);
                $ativo = !empty($itemRow['ativo']);

                $novosItens[] = [
                    'nome' => $nome,
                    'descricao' => $descricao,
                    'valor_mensal' => $valor,
                    'ativo' => $ativo
                ];
            }

            $resSave = apoiar_save_custos_e_vigencia($novosItens, $vigenciaMes, $vigenciaNota);
            if (!empty($resSave['ok'])) {
                $feedbackMsg = 'Custos atualizados no banco! Nova meta mensal de ' . apoiar_format_brl((float)$resSave['soma_ativos']) . ' aplicada a partir de ' . apoiar_format_ym($vigenciaMes) . '.';
                $feedbackType = 'success';
            } else {
                $feedbackMsg = (string)($resSave['error'] ?? 'Não foi possível salvar os custos no MySQL.');
                $feedbackType = 'danger';
            }
        } elseif ($action === 'save_vigencia') {
            $vigInicio = trim((string)($_POST['vigencia_inicio'] ?? ''));
            $rawValor = str_replace(',', '.', trim((string)($_POST['vigencia_valor'] ?? '0')));
            $vigValor = round(max(0.0, (float)$rawValor), 2);
            $vigNota = trim((string)($_POST['vigencia_nota'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}$/', $vigInicio)) {
                $feedbackMsg = 'Informe um mês válido no formato AAAA-MM.';
                $feedbackType = 'danger';
            } elseif (apoiar_upsert_vigencia($vigInicio, $vigValor, $vigNota)) {
                $feedbackMsg = 'Vigência de ' . apoiar_format_ym($vigInicio) . ' (' . apoiar_format_brl($vigValor) . '/mês) salva com sucesso.';
                $feedbackType = 'success';
            } else {
                $feedbackMsg = 'Não foi possível salvar a vigência no MySQL.';
                $feedbackType = 'danger';
            }
        } elseif ($action === 'delete_vigencia') {
            $targetInicio = trim((string)($_POST['vigencia_inicio'] ?? ''));
            $resDel = apoiar_delete_vigencia($targetInicio);
            if (!empty($resDel['ok'])) {
                $feedbackMsg = 'Vigência de ' . apoiar_format_ym($targetInicio) . ' removida com sucesso.';
                $feedbackType = 'success';
            } else {
                $feedbackMsg = (string)($resDel['error'] ?? 'Não foi possível remover a vigência.');
                $feedbackType = 'danger';
            }
        }
    }
}

$dbReady = (apoiar_get_db() !== null);
$custos = apoiar_read_custos();
$saldo = apoiar_read_saldo(50);
$webhookLogs = apoiar_read_webhook_logs(25);
$resumo = apoiar_calcular_resumo_financeiro($custos, $saldo);
$tokenSource = apoiar_get_token_source();
$webhookSecretSource = apoiar_get_webhook_secret_source();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'confusa.top';
$webhookUrl = $scheme . '://' . $host . '/apoiar/webhook.php';

$page_title = "Gerenciar Apoio & Custos - CONFUSA.top";
$css_filename = 'admin_redesign';
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'apoiar';
$css_versao = '1.0.0';

include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/header.php';
?>

<div class="admin-dashboard-container">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 20px; margin-bottom: 26px;">
        <div>
            <h1 class="admin-gradient-title">Apoio &amp; Custos Mensais</h1>
            <p style="margin: 8px 0 0 0; color: #94a3b8; font-size: 14px;">
                Configure os gastos recorrentes do CONFUSA.top, registre reajustes por mês e acompanhe as contribuições via Pix salvas no MySQL.
            </p>
        </div>
        <div class="header-actions-container">
            <a href="/apoiar/" class="admin-btn admin-btn-secondary">
                <span class="material-symbols-outlined">visibility</span>
                Ver página pública
            </a>
            <a href="/admin/index.php" class="admin-btn admin-btn-secondary">
                <span class="material-symbols-outlined">arrow_back</span>
                Voltar ao Admin
            </a>
        </div>
    </div>

    <?php if (APOIAR_APENAS_ADMIN): ?>
        <div class="alert alert-warning" style="margin-bottom: 20px; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.35); color: #fde68a; border-radius: 10px; padding: 12px 16px;">
            <strong>Modo de testes ativo:</strong> a página <code>/apoiar/</code> e o banner da Home estão visíveis apenas para administradores. Quando terminar os testes, altere <code>APOIAR_APENAS_ADMIN</code> para <code>false</code> em <code>apoiar/config.php</code>.
        </div>
    <?php endif; ?>

    <?php if ($feedbackMsg !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($feedbackType); ?>" style="margin-bottom: 22px;">
            <?php echo htmlspecialchars($feedbackMsg); ?>
        </div>
    <?php endif; ?>

    <!-- Resumo & Integração -->
    <div class="apoiar-admin-kpis">
        <div class="apoiar-admin-kpi">
            <span>Total Arrecadado</span>
            <strong style="color: #38bdf8;"><?php echo apoiar_format_brl($resumo['total_arrecadado']); ?></strong>
        </div>
        <div class="apoiar-admin-kpi">
            <span>Custo Mensal Vigente</span>
            <strong><?php echo apoiar_format_brl($resumo['custo_mensal']); ?>/mês</strong>
        </div>
        <div class="apoiar-admin-kpi">
            <span>Custo Acumulado (desde <?php echo htmlspecialchars(apoiar_format_ym($resumo['mes_inicio'])); ?>)</span>
            <strong><?php echo apoiar_format_brl($resumo['custo_acumulado']); ?></strong>
        </div>
        <div class="apoiar-admin-kpi">
            <span>Balanço Geral</span>
            <strong style="color: <?php echo $resumo['balanco'] >= 0 ? '#34d399' : '#fbbf24'; ?>;">
                <?php echo ($resumo['balanco'] >= 0 ? '+' : '-') . apoiar_format_brl(abs($resumo['balanco'])); ?>
            </strong>
        </div>
    </div>

    <div class="apoiar-admin-section">
        <h2>
            <span class="material-symbols-outlined" style="color: #38bdf8;">api</span>
            Integração Mercado Pago &amp; Banco de Dados
        </h2>
        <p style="font-size: 14px; color: #cbd5e1; margin-bottom: 8px;">
            Banco MySQL (<code>apoio_contribuicoes</code>, <code>apoio_custos</code>, <code>apoio_vigencias</code>):
            <?php if ($dbReady): ?>
                <strong style="color: #34d399;">Conectado e pronto</strong>
            <?php else: ?>
                <strong style="color: #f87171;">Indisponível</strong>
            <?php endif; ?>
        </p>
        <p style="font-size: 14px; color: #cbd5e1; margin-bottom: 10px;">
            Status do Access Token:
            <?php if ($tokenSource === 'env'): ?>
                <strong style="color: #34d399;">Configurado via .env (MP_ACCESS_TOKEN)</strong>
            <?php elseif ($tokenSource === 'fallback'): ?>
                <strong style="color: #34d399;">Configurado em apoiar/config.php</strong>
            <?php else: ?>
                <strong style="color: #f87171;">Não configurado</strong> — adicione <code>MP_ACCESS_TOKEN=...</code> no arquivo <code>.env</code> ou preencha <code>APOIAR_MP_ACCESS_TOKEN_FALLBACK</code> no topo de <code>apoiar/config.php</code>.
            <?php endif; ?>
        </p>
        <p style="font-size: 14px; color: #cbd5e1; margin-bottom: 10px;">
            Assinatura do Webhook (<code>x-signature</code>):
            <?php if ($webhookSecretSource === 'env'): ?>
                <strong style="color: #34d399;">Ativa via .env (MP_WEBHOOK_SECRET)</strong>
            <?php elseif ($webhookSecretSource === 'fallback'): ?>
                <strong style="color: #34d399;">Ativa via apoiar/config.php</strong>
            <?php else: ?>
                <strong style="color: #fbbf24;">Opcional (não configurada)</strong> — após cadastrar o webhook no painel do Mercado Pago, copie a Assinatura Secreta para <code>MP_WEBHOOK_SECRET</code> no <code>.env</code>.
            <?php endif; ?>
        </p>
        <p style="font-size: 13px; color: #94a3b8; margin-bottom: 4px;">
            URL do Webhook para cadastrar no painel do Mercado Pago (evento <code>order</code>):
        </p>
        <div class="apoiar-webhook-row">
            <input
                type="text"
                id="apoiar-webhook-url"
                class="apoiar-admin-input"
                style="max-width: 460px; font-family: 'Share Tech Mono', monospace;"
                readonly
                value="<?php echo htmlspecialchars($webhookUrl); ?>"
            />
            <button type="button" id="apoiar-copy-webhook" class="admin-btn admin-btn-secondary" style="padding: 8px 14px !important; font-size: 13px !important;">
                <span class="material-symbols-outlined" style="font-size: 16px;">content_copy</span>
                <span>Copiar URL</span>
            </button>
        </div>
    </div>

    <!-- Editor de Custos Recorrentes -->
    <div class="apoiar-admin-section">
        <h2>
            <span class="material-symbols-outlined" style="color: #34d399;">payments</span>
            Custos Recorrentes Mensais
        </h2>
        <p style="font-size: 13.5px; color: #94a3b8; margin-bottom: 16px;">
            Edite os gastos que compõem a meta mensal. Ao salvar, a soma dos itens ativos passa a valer a partir do mês escolhido em <strong>"Aplicar a partir de"</strong>, preservando o valor dos meses anteriores no cálculo acumulado (início atual pela vigência mais antiga: <strong><?php echo htmlspecialchars(apoiar_format_ym($resumo['mes_inicio'])); ?></strong>).
        </p>

        <form method="POST" action="/apoiar/admin.php" id="apoiar-admin-custos-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
            <input type="hidden" name="action" value="save_custos" />

            <div class="apoiar-admin-form-grid">
                <div class="apoiar-admin-field">
                    <label for="vigencia_mes">Aplicar alteração a partir do mês</label>
                    <input type="month" id="vigencia_mes" name="vigencia_mes" class="apoiar-admin-input" value="<?php echo htmlspecialchars(date('Y-m')); ?>" required />
                </div>
                <div class="apoiar-admin-field">
                    <label for="vigencia_nota">Motivo / observação (opcional)</label>
                    <input type="text" id="vigencia_nota" name="vigencia_nota" class="apoiar-admin-input" placeholder="Ex: Reajuste da hospedagem" />
                </div>
            </div>

            <div class="tbl_user_data">
                <table class="apoiar-admin-table" id="apoiar-itens-table">
                    <thead>
                        <tr>
                            <th>Nome do custo</th>
                            <th>Descrição pública</th>
                            <th>Valor mensal (R$)</th>
                            <th>Ativo</th>
                            <th class="apoiar-admin-actions-col">Ação</th>
                        </tr>
                    </thead>
                    <tbody id="apoiar-itens-tbody">
                        <?php foreach ($custos['itens'] as $idx => $item): ?>
                            <tr class="apoiar-item-row">
                                <td>
                                    <input type="text" name="itens[<?php echo (int)$idx; ?>][nome]" class="apoiar-admin-input" value="<?php echo htmlspecialchars($item['nome']); ?>" required />
                                </td>
                                <td>
                                    <input type="text" name="itens[<?php echo (int)$idx; ?>][descricao]" class="apoiar-admin-input" value="<?php echo htmlspecialchars($item['descricao']); ?>" />
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0" name="itens[<?php echo (int)$idx; ?>][valor_mensal]" class="apoiar-admin-input apoiar-admin-input-sm apoiar-item-valor" value="<?php echo number_format((float)$item['valor_mensal'], 2, '.', ''); ?>" required />
                                </td>
                                <td>
                                    <input type="checkbox" name="itens[<?php echo (int)$idx; ?>][ativo]" value="1" class="apoiar-item-ativo" <?php echo !empty($item['ativo']) ? 'checked' : ''; ?> />
                                </td>
                                <td class="apoiar-admin-actions-col">
                                    <button type="button" class="apoiar-icon-btn apoiar-remove-row" title="Remover item">
                                        <span class="material-symbols-outlined" style="font-size: 18px;">delete</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="apoiar-admin-toolbar">
                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <button type="button" id="apoiar-add-item-btn" class="admin-btn admin-btn-secondary">
                        <span class="material-symbols-outlined">add</span>
                        Adicionar custo
                    </button>
                    <span style="font-size: 14px; color: #cbd5e1;">
                        Soma mensal ativa: <strong id="apoiar-admin-total-preview" style="color: #38bdf8;"><?php echo apoiar_format_brl($resumo['custo_mensal']); ?></strong>
                    </span>
                </div>

                <button type="submit" class="admin-btn admin-btn-primary">
                    <span class="material-symbols-outlined">save</span>
                    Salvar custos e vigência
                </button>
            </div>
        </form>
    </div>

    <!-- Histórico de Vigências -->
    <div class="apoiar-admin-section">
        <h2>
            <span class="material-symbols-outlined" style="color: #fbbf24;">history</span>
            Histórico de Vigências Mensais
        </h2>
        <p style="font-size: 13px; color: #94a3b8; margin-bottom: 14px;">
            A vigência mais antiga determina o mês inicial do cálculo acumulado. Você pode adicionar ou corrigir um mês específico abaixo sem alterar os itens atuais.
        </p>

        <form method="POST" action="/apoiar/admin.php" class="apoiar-admin-form-grid" style="align-items: end; margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
            <input type="hidden" name="action" value="save_vigencia" />
            <div class="apoiar-admin-field">
                <label for="vig_manual_inicio">Mês da vigência</label>
                <input type="month" id="vig_manual_inicio" name="vigencia_inicio" class="apoiar-admin-input" value="<?php echo htmlspecialchars($resumo['mes_inicio']); ?>" required />
            </div>
            <div class="apoiar-admin-field">
                <label for="vig_manual_valor">Valor mensal (R$)</label>
                <input type="number" step="0.01" min="0" id="vig_manual_valor" name="vigencia_valor" class="apoiar-admin-input" value="<?php echo number_format((float)$resumo['custo_mensal'], 2, '.', ''); ?>" required />
            </div>
            <div class="apoiar-admin-field">
                <label for="vig_manual_nota">Observação</label>
                <input type="text" id="vig_manual_nota" name="vigencia_nota" class="apoiar-admin-input" placeholder="Ex: Mês inicial ou ajuste manual" />
            </div>
            <div class="apoiar-admin-field">
                <button type="submit" class="admin-btn admin-btn-secondary">
                    <span class="material-symbols-outlined">edit_calendar</span>
                    Salvar vigência
                </button>
            </div>
        </form>

        <div class="tbl_user_data">
            <table class="apoiar-admin-table">
                <thead>
                    <tr>
                        <th>Vigência a partir de</th>
                        <th>Valor mensal</th>
                        <th>Observação</th>
                        <th class="apoiar-admin-actions-col">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resumo['vigencias'] as $vig): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars(apoiar_format_ym($vig['inicio'])); ?></strong></td>
                            <td><?php echo apoiar_format_brl((float)$vig['valor_mensal']); ?>/mês</td>
                            <td><?php echo htmlspecialchars($vig['nota'] !== '' ? $vig['nota'] : '—'); ?></td>
                            <td class="apoiar-admin-actions-col">
                                <?php if (count($resumo['vigencias']) > 1): ?>
                                    <form method="POST" action="/apoiar/admin.php" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
                                        <input type="hidden" name="action" value="delete_vigencia" />
                                        <input type="hidden" name="vigencia_inicio" value="<?php echo htmlspecialchars($vig['inicio']); ?>" />
                                        <button type="submit" class="apoiar-icon-btn" title="Remover vigência" onclick="return confirm('Remover a vigência de <?php echo htmlspecialchars(apoiar_format_ym($vig['inicio'])); ?>?');">
                                            <span class="material-symbols-outlined" style="font-size: 18px;">delete</span>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #64748b; font-size: 12px;">Base</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Últimas Contribuições -->
    <div class="apoiar-admin-section">
        <h2>
            <span class="material-symbols-outlined" style="color: #38bdf8;">receipt</span>
            Últimas Contribuições Confirmadas (<?php echo (int)$saldo['quantidade']; ?>)
        </h2>
        <?php if (empty($saldo['historico'])): ?>
            <p style="font-size: 14px; color: #94a3b8; margin: 0;">Nenhuma contribuição Pix confirmada até o momento.</p>
        <?php else: ?>
            <div class="tbl_user_data">
                <table class="apoiar-admin-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Apoiador</th>
                            <th>Order ID (Mercado Pago)</th>
                            <th>Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($saldo['historico'] as $tx): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($tx['paid_at']); ?></td>
                                <td><?php echo !empty($tx['user_label']) ? htmlspecialchars($tx['user_label']) : '<span style="color:#94a3b8;">Visitante</span>'; ?></td>
                                <td style="font-family: 'Share Tech Mono', monospace;"><?php echo htmlspecialchars($tx['order_id']); ?></td>
                                <td style="color: #34d399; font-weight: 700;"><?php echo apoiar_format_brl((float)$tx['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Últimos Webhooks Recebidos -->
    <div class="apoiar-admin-section">
        <h2>
            <span class="material-symbols-outlined" style="color: #fbbf24;">webhook</span>
            Últimos Webhooks Recebidos (<?php echo count($webhookLogs); ?>)
        </h2>
        <?php if (empty($webhookLogs)): ?>
            <p style="font-size: 14px; color: #94a3b8; margin: 0;">Nenhuma notificação POST recebida em <code>/apoiar/webhook.php</code> até o momento.</p>
        <?php else: ?>
            <div class="tbl_user_data">
                <table class="apoiar-admin-table">
                    <thead>
                        <tr>
                            <th>Recebido em</th>
                            <th>Evento</th>
                            <th>Order ID</th>
                            <th>Assinatura</th>
                            <th>Status Order</th>
                            <th>HTTP</th>
                            <th>Detalhes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($webhookLogs as $wh): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)$wh['received_at']); ?></td>
                                <td><?php echo htmlspecialchars((string)$wh['event_type']); ?></td>
                                <td style="font-family: 'Share Tech Mono', monospace;"><?php echo htmlspecialchars($wh['order_id'] !== '' ? (string)$wh['order_id'] : '—'); ?></td>
                                <td><?php echo htmlspecialchars((string)$wh['signature_status']); ?></td>
                                <td><?php echo htmlspecialchars($wh['order_status'] !== '' ? (string)$wh['order_status'] : '—'); ?></td>
                                <td style="font-weight: 700; color: <?php echo (int)$wh['http_code'] === 200 ? '#34d399' : '#f87171'; ?>;">
                                    <?php echo (int)$wh['http_code']; ?>
                                </td>
                                <td><?php echo htmlspecialchars((string)$wh['details']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var tbody = document.getElementById('apoiar-itens-tbody');
    var addBtn = document.getElementById('apoiar-add-item-btn');
    var previewEl = document.getElementById('apoiar-admin-total-preview');
    var nextIdx = tbody ? tbody.querySelectorAll('.apoiar-item-row').length : 0;

    function recalcPreview() {
        if (!tbody || !previewEl) {
            return;
        }
        var total = 0;
        tbody.querySelectorAll('.apoiar-item-row').forEach(function (row) {
            var chk = row.querySelector('.apoiar-item-ativo');
            var inp = row.querySelector('.apoiar-item-valor');
            if (chk && chk.checked && inp) {
                var val = parseFloat(String(inp.value).replace(',', '.'));
                if (!isNaN(val) && val > 0) {
                    total += val;
                }
            }
        });
        previewEl.textContent = 'R$ ' + total.toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function bindRowEvents(row) {
        var removeBtn = row.querySelector('.apoiar-remove-row');
        var valInput = row.querySelector('.apoiar-item-valor');
        var ativoChk = row.querySelector('.apoiar-item-ativo');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                row.remove();
                recalcPreview();
            });
        }
        if (valInput) {
            valInput.addEventListener('input', recalcPreview);
        }
        if (ativoChk) {
            ativoChk.addEventListener('change', recalcPreview);
        }
    }

    if (tbody) {
        tbody.querySelectorAll('.apoiar-item-row').forEach(bindRowEvents);
    }

    if (addBtn && tbody) {
        addBtn.addEventListener('click', function () {
            var idx = nextIdx++;
            var tr = document.createElement('tr');
            tr.className = 'apoiar-item-row';
            tr.innerHTML =
                '<td>' +
                    '<input type="text" name="itens[' + idx + '][nome]" class="apoiar-admin-input" placeholder="Ex: CDN / Backup" required />' +
                '</td>' +
                '<td>' +
                    '<input type="text" name="itens[' + idx + '][descricao]" class="apoiar-admin-input" placeholder="Descrição opcional" />' +
                '</td>' +
                '<td>' +
                    '<input type="number" step="0.01" min="0" name="itens[' + idx + '][valor_mensal]" class="apoiar-admin-input apoiar-admin-input-sm apoiar-item-valor" value="0.00" required />' +
                '</td>' +
                '<td>' +
                    '<input type="checkbox" name="itens[' + idx + '][ativo]" value="1" class="apoiar-item-ativo" checked />' +
                '</td>' +
                '<td class="apoiar-admin-actions-col">' +
                    '<button type="button" class="apoiar-icon-btn apoiar-remove-row" title="Remover item">' +
                        '<span class="material-symbols-outlined" style="font-size: 18px;">delete</span>' +
                    '</button>' +
                '</td>';
            tbody.appendChild(tr);
            bindRowEvents(tr);
            recalcPreview();
        });
    }

    var copyWebhookBtn = document.getElementById('apoiar-copy-webhook');
    var webhookInput = document.getElementById('apoiar-webhook-url');
    if (copyWebhookBtn && webhookInput) {
        copyWebhookBtn.addEventListener('click', function () {
            var text = webhookInput.value;
            var labelSpan = copyWebhookBtn.querySelector('span:last-child');
            var done = function () {
                if (labelSpan) {
                    labelSpan.textContent = 'Copiada!';
                    setTimeout(function () {
                        labelSpan.textContent = 'Copiar URL';
                    }, 2200);
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {
                    webhookInput.select();
                    document.execCommand('copy');
                    done();
                });
            } else {
                webhookInput.select();
                document.execCommand('copy');
                done();
            }
        });
    }
})();
</script>

<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/footer.php';
?>
