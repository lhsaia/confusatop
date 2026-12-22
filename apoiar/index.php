<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/login_info.php';
require_once __DIR__ . '/config.php';

if (!apoiar_usuario_pode_ver()) {
    header('Location: /index.php');
    exit;
}

$resumo = apoiar_calcular_resumo_financeiro();
$isAdmin = apoiar_is_admin();

$page_title = "Apoiar o Projeto - CONFUSA.top";
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'apoiar';
$css_versao = '1.0.1';

include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/header.php';

$aguardandoInicio = !empty($resumo['aguardando_inicio']);
$covered = $aguardandoInicio || ($resumo['balanco'] >= 0);
$progressCovered = $aguardandoInicio
    ? ($resumo['meta_referencia'] > 0 && $resumo['total_arrecadado'] >= $resumo['meta_referencia'])
    : ($resumo['balanco'] >= 0);
$percentFormatado = number_format($resumo['percentual_real'], 1, ',', '.');
?>

<main class="apoiar-light-wrapper">
    <div class="apoiar-container">

        <header class="apoiar-page-header">
            <div class="apoiar-title-group">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="apoiar-eyebrow">
                        <span class="material-symbols-outlined">volunteer_activism</span>
                        Transparência &amp; Apoio Comunitário
                    </span>
                    <?php if (APOIAR_APENAS_ADMIN): ?>
                        <span class="apoiar-pill apoiar-pill-amber">Modo de testes (somente admin)</span>
                    <?php endif; ?>
                </div>
                <h1>Apoie o CONFUSA.top</h1>
                <p class="apoiar-subtitle">
                    O portal é mantido de forma independente para toda a comunidade. As contribuições via Pix ajudam a cobrir os custos reais de hospedagem e domínio, com acompanhamento acumulado e transparente em tempo real.
                </p>
            </div>

            <?php if ($isAdmin): ?>
                <div class="header-actions-container">
                    <a href="/apoiar/admin.php" class="apoiar-btn apoiar-btn-secondary">
                        <span class="material-symbols-outlined" style="font-size:18px;">tune</span>
                        Gerenciar custos
                    </a>
                </div>
            <?php endif; ?>
        </header>

        <div class="apoiar-grid">
            <!-- Coluna Esquerda: Transparência e Detalhamento dos Custos -->
            <section class="apoiar-column">
                <article class="apoiar-card">
                    <div class="apoiar-card-header">
                        <h2 class="apoiar-card-title">
                            <span class="material-symbols-outlined">monitoring</span>
                            Balanço Acumulado
                        </h2>
                        <span id="apoiar-status-pill" class="apoiar-pill <?php echo $covered ? 'apoiar-pill-emerald' : 'apoiar-pill-amber'; ?>">
                            <?php echo $aguardandoInicio ? 'Contas em dia' : ($covered ? 'Custos cobertos' : 'Em arrecadação'); ?>
                        </span>
                    </div>

                    <div class="apoiar-kpis">
                        <div class="apoiar-kpi-box">
                            <span class="apoiar-kpi-label">Total arrecadado</span>
                            <strong id="kpi-total-arrecadado" class="apoiar-kpi-value is-cyan">
                                <?php echo apoiar_format_brl($resumo['total_arrecadado']); ?>
                            </strong>
                            <span class="apoiar-kpi-sub">Acumulado contínuo</span>
                        </div>

                        <div class="apoiar-kpi-box">
                            <span class="apoiar-kpi-label">Custos acumulados</span>
                            <strong id="kpi-custo-acumulado" class="apoiar-kpi-value">
                                <?php echo apoiar_format_brl($resumo['custo_acumulado']); ?>
                            </strong>
                            <span id="kpi-periodo-info" class="apoiar-kpi-sub">
                                <?php if ($aguardandoInicio && !empty($resumo['pago_ate'])): ?>
                                    Pago até <?php echo htmlspecialchars(apoiar_format_ym($resumo['pago_ate'])); ?> · inicia em <?php echo htmlspecialchars(apoiar_format_ym($resumo['mes_inicio'])); ?>
                                <?php else: ?>
                                    Desde <?php echo htmlspecialchars(apoiar_format_ym($resumo['mes_inicio'])); ?> (<?php echo (int)$resumo['meses_contabilizados']; ?> <?php echo $resumo['meses_contabilizados'] === 1 ? 'mês' : 'meses'; ?>)
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="apoiar-kpi-box">
                            <span id="kpi-saldo-label" class="apoiar-kpi-label">
                                <?php echo $aguardandoInicio ? 'Reserva antecipada' : ($covered ? 'Reserva em caixa' : 'Falta para cobrir'); ?>
                            </span>
                            <strong id="kpi-saldo-valor" class="apoiar-kpi-value <?php echo $covered ? 'is-emerald' : 'is-amber'; ?>">
                                <?php
                                if ($aguardandoInicio) {
                                    echo $resumo['excedente'] > 0 ? '+' . apoiar_format_brl($resumo['excedente']) : apoiar_format_brl(0);
                                } else {
                                    echo $covered ? '+' . apoiar_format_brl($resumo['excedente']) : apoiar_format_brl($resumo['falta_para_cobrir']);
                                }
                                ?>
                            </strong>
                            <span id="kpi-saldo-sub" class="apoiar-kpi-sub">
                                <?php
                                if ($aguardandoInicio) {
                                    if ($resumo['meses_reserva'] > 0) {
                                        echo '~' . number_format($resumo['meses_reserva'], 1, ',', '.') . ' mês(es) a partir de ' . htmlspecialchars(apoiar_format_ym($resumo['mes_inicio']));
                                    } else {
                                        echo 'Pago até ' . htmlspecialchars(apoiar_format_ym((string)$resumo['pago_ate']));
                                    }
                                } elseif ($covered && $resumo['meses_reserva'] > 0) {
                                    echo '~' . number_format($resumo['meses_reserva'], 1, ',', '.') . ' mês(es) à frente';
                                } elseif ($covered) {
                                    echo 'Contas em dia';
                                } else {
                                    echo 'Meta mensal: ' . apoiar_format_brl($resumo['custo_mensal']);
                                }
                                ?>
                            </span>
                        </div>
                    </div>

                    <div class="apoiar-progress-block">
                        <div class="apoiar-progress-top">
                            <span id="apoiar-progress-title" class="apoiar-progress-title">
                                <?php
                                if ($aguardandoInicio) {
                                    echo 'Reserva para o próximo ciclo (a partir de ' . htmlspecialchars(apoiar_format_ym($resumo['mes_inicio'])) . ')';
                                } else {
                                    echo 'Cobertura dos custos acumulados';
                                }
                                ?>
                            </span>
                            <span id="apoiar-progress-percent" class="apoiar-progress-percent">
                                <?php echo $percentFormatado; ?>%
                            </span>
                        </div>
                        <div class="apoiar-progress-track">
                            <div
                                id="apoiar-progress-fill"
                                class="apoiar-progress-fill <?php echo $progressCovered ? 'is-covered' : ''; ?>"
                                style="width: <?php echo number_format($resumo['percentual_cobertura'], 2, '.', ''); ?>%;"
                            ></div>
                        </div>
                        <div class="apoiar-progress-meta">
                            <span>Custo mensal vigente: <strong id="kpi-custo-mensal"><?php echo apoiar_format_brl($resumo['custo_mensal']); ?>/mês</strong></span>
                            <span id="apoiar-progress-caption">
                                <?php if ($aguardandoInicio): ?>
                                    <?php echo apoiar_format_brl($resumo['total_arrecadado']); ?> de <?php echo apoiar_format_brl($resumo['meta_referencia']); ?> (1º mês)
                                <?php else: ?>
                                    <?php echo apoiar_format_brl($resumo['total_arrecadado']); ?> de <?php echo apoiar_format_brl($resumo['custo_acumulado']); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </article>

                <article class="apoiar-card">
                    <div class="apoiar-card-header">
                        <h2 class="apoiar-card-title">
                            <span class="material-symbols-outlined">receipt_long</span>
                            Para onde vai o dinheiro
                        </h2>
                        <span class="apoiar-pill apoiar-pill-cyan">Mensal</span>
                    </div>

                    <div class="apoiar-cost-list">
                        <?php if (empty($resumo['itens_ativos'])): ?>
                            <p class="apoiar-subtitle">Nenhum custo recorrente cadastrado no momento.</p>
                        <?php else: ?>
                            <?php foreach ($resumo['itens_ativos'] as $item): ?>
                                <div class="apoiar-cost-row">
                                    <div class="apoiar-cost-info">
                                        <strong><?php echo htmlspecialchars($item['nome']); ?></strong>
                                        <?php if (!empty($item['descricao'])): ?>
                                            <span><?php echo htmlspecialchars($item['descricao']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="apoiar-cost-price">
                                        <?php echo apoiar_format_brl((float)$item['valor_mensal']); ?>/mês
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="apoiar-cost-total-row">
                            <span>Total mensal recorrente</span>
                            <strong><?php echo apoiar_format_brl($resumo['custo_mensal']); ?>/mês</strong>
                        </div>
                    </div>

                    <?php if (count($resumo['vigencias']) > 1): ?>
                        <details class="apoiar-vigencias-details">
                            <summary>Ver histórico de reajustes mensais (<?php echo count($resumo['vigencias']); ?>)</summary>
                            <ul class="apoiar-vigencias-list">
                                <?php foreach ($resumo['vigencias'] as $vig): ?>
                                    <li>
                                        <span>
                                            A partir de <strong><?php echo htmlspecialchars(apoiar_format_ym($vig['inicio'])); ?></strong>
                                            <?php if (!empty($vig['nota'])): ?>
                                                — <?php echo htmlspecialchars($vig['nota']); ?>
                                            <?php endif; ?>
                                        </span>
                                        <strong><?php echo apoiar_format_brl((float)$vig['valor_mensal']); ?>/mês</strong>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </article>
            </section>

            <!-- Coluna Direita: Contribuição via Pix -->
            <section class="apoiar-column">
                <article class="apoiar-card">
                    <div class="apoiar-card-header">
                        <h2 class="apoiar-card-title">
                            <span class="material-symbols-outlined">qr_code_2</span>
                            Contribuir via Pix
                        </h2>
                        <span class="apoiar-pill apoiar-pill-emerald">Instantâneo</span>
                    </div>

                    <form id="apoiar-pix-form" novalidate>
                        <span class="apoiar-chips-label">Escolha um valor rápido ou digite o quanto desejar:</span>

                        <div class="apoiar-chips-row">
                            <button type="button" class="apoiar-chip" data-valor="1">R$ 1</button>
                            <button type="button" class="apoiar-chip" data-valor="2">R$ 2</button>
                            <button type="button" class="apoiar-chip is-active" data-valor="5">R$ 5</button>
                            <button type="button" class="apoiar-chip" data-valor="10">R$ 10</button>
                            <button type="button" class="apoiar-chip" data-valor="20">R$ 20</button>
                        </div>

                        <div class="apoiar-input-row">
                            <div class="apoiar-currency-field">
                                <span class="apoiar-currency-prefix">R$</span>
                                <input
                                    type="number"
                                    id="apoiar-valor-input"
                                    name="valor"
                                    class="apoiar-currency-input"
                                    min="1.00"
                                    step="0.01"
                                    value="5.00"
                                    inputmode="decimal"
                                    required
                                    aria-label="Valor da contribuição em reais"
                                />
                            </div>
                            <button type="submit" id="apoiar-gerar-btn" class="apoiar-btn apoiar-btn-primary">
                                <span class="material-symbols-outlined" style="font-size:20px;">pix</span>
                                Gerar Pix
                            </button>
                        </div>
                        <p class="apoiar-hint">Valor mínimo: R$ 1,00. Pagamento processado via Mercado Pago.</p>
                        <?php if (APOIAR_APENAS_ADMIN && $isAdmin): ?>
                            <label class="apoiar-sandbox-toggle" for="apoiar-simular-apro">
                                <input type="checkbox" id="apoiar-simular-apro" checked />
                                <span>Simular aprovação automática no Sandbox (<code>first_name: APRO</code>)</span>
                            </label>
                        <?php endif; ?>
                    </form>

                    <div id="apoiar-error-box" class="apoiar-alert apoiar-alert-error is-hidden" role="alert">
                        <span class="material-symbols-outlined" style="font-size:20px;">error</span>
                        <span id="apoiar-error-msg"></span>
                    </div>

                    <div id="apoiar-pix-result" class="apoiar-pix-result is-hidden">
                        <div id="apoiar-pix-waiting" class="apoiar-pix-status-badge">
                            <span class="apoiar-pulse-dot"></span>
                            <span>Aguardando pagamento do Pix (<strong id="apoiar-pix-amount-label"></strong>)...</span>
                        </div>

                        <div id="apoiar-qr-wrapper" class="apoiar-qr-frame">
                            <img id="apoiar-qr-img" src="" alt="QR Code Pix para apoio ao CONFUSA.top" />
                        </div>

                        <div id="apoiar-copy-box" class="apoiar-copy-box">
                            <label for="apoiar-copia-cola">Pix Copia e Cola</label>
                            <div class="apoiar-copy-row">
                                <input
                                    type="text"
                                    id="apoiar-copia-cola"
                                    class="apoiar-copy-input"
                                    readonly
                                    value=""
                                />
                                <button type="button" id="apoiar-copy-btn" class="apoiar-btn apoiar-btn-secondary apoiar-btn-sm">
                                    <span class="material-symbols-outlined" style="font-size:17px;">content_copy</span>
                                    <span id="apoiar-copy-label">Copiar</span>
                                </button>
                            </div>
                        </div>

                        <div id="apoiar-thanks-box" class="apoiar-thanks-box is-hidden">
                            <span class="material-symbols-outlined">verified</span>
                            <h3>Obrigado pelo apoio!</h3>
                            <p id="apoiar-thanks-text">Seu Pix foi confirmado e o saldo do portal já foi atualizado.</p>
                        </div>
                    </div>
                </article>
            </section>
        </div>

    </div>
</main>

<script src="https://www.mercadopago.com/v2/security.js" view="checkout"></script>
<script src="/js/apoiar.js?v=1.0.4"></script>

<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/footer.php';
?>
