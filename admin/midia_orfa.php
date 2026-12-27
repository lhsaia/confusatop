<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/login_info.php';

// Apenas administradores
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || (int)($_SESSION['admin_status'] ?? 0) !== 1) {
    header('Location: /index.php');
    exit;
}

if (empty($_SESSION['midia_orfa_csrf'])) {
    $_SESSION['midia_orfa_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = $_SESSION['midia_orfa_csrf'];

$page_title = "Mídia Órfã & Quarentena";
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'admin_redesign';
$css_versao = date('YmdHis');
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/header.php';
?>
<link rel="stylesheet" href="/css/admin_midia_orfa.css?v=<?php echo $css_versao; ?>">

<div class="midia-container" id="midiaApp" data-csrf="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="midia-header">
        <div class="midia-header-text">
            <h1 class="admin-gradient-title">Mídia Órfã &amp; Quarentena</h1>
            <p>Auditoria de imagens substituídas ou sem referência no Futebol e Octamotor (MySQL, histórico de clubes e SQLite .db3), com movimentação em lotes para quarentena reversível.</p>
        </div>
        <div class="header-actions-container">
            <button type="button" class="midia-btn midia-btn-primary" id="btnRefreshAll">
                <span class="material-symbols-outlined">refresh</span>
                Reanalisar Tudo
            </button>
            <a href="/admin/index.php" class="midia-btn midia-btn-secondary">
                <span class="material-symbols-outlined">arrow_back</span>
                Voltar ao Admin
            </a>
        </div>
    </div>

    <!-- KPIs -->
    <div class="midia-kpi-grid">
        <div class="midia-kpi-card midia-kpi-amber">
            <div class="midia-kpi-label">
                <span class="material-symbols-outlined">photo_library</span>
                Órfãs Elegíveis (Filtro)
            </div>
            <div class="midia-kpi-value" id="kpiEligibleCount">--</div>
            <div class="midia-kpi-sub" id="kpiEligibleBytes">Carregando...</div>
        </div>
        <div class="midia-kpi-card">
            <div class="midia-kpi-label">
                <span class="material-symbols-outlined">folder_off</span>
                Total Órfãs (Todas Idades)
            </div>
            <div class="midia-kpi-value" id="kpiTotalOrphansCount">--</div>
            <div class="midia-kpi-sub" id="kpiTotalOrphansBytes">--</div>
        </div>
        <div class="midia-kpi-card midia-kpi-cyan">
            <div class="midia-kpi-label">
                <span class="material-symbols-outlined">inventory_2</span>
                Em Quarentena
            </div>
            <div class="midia-kpi-value" id="kpiQuarantineCount">--</div>
            <div class="midia-kpi-sub" id="kpiQuarantineBytes">--</div>
        </div>
        <div class="midia-kpi-card midia-kpi-emerald">
            <div class="midia-kpi-label">
                <span class="material-symbols-outlined">verified_user</span>
                Bancos .db3 Protegidos
            </div>
            <div class="midia-kpi-value" id="kpiSqliteCount">--</div>
            <div class="midia-kpi-sub" id="kpiSqliteStatus">--</div>
        </div>
    </div>

    <!-- Alertas de diagnóstico / feedback -->
    <div class="midia-alerts" id="midiaAlerts"></div>

    <!-- Abas -->
    <div class="midia-tabs" role="tablist">
        <button type="button" class="midia-tab-btn active" data-tab="audit" id="tabBtnAudit">
            <span class="material-symbols-outlined">image_search</span>
            1. Auditoria de Imagens Órfãs
            <span class="midia-tab-badge" id="badgeTabAudit">0</span>
        </button>
        <button type="button" class="midia-tab-btn" data-tab="quarantine" id="tabBtnQuarantine">
            <span class="material-symbols-outlined">restore_from_trash</span>
            2. Quarentena Reversível
            <span class="midia-tab-badge" id="badgeTabQuarantine">0</span>
        </button>
    </div>

    <!-- ABA 1: AUDITORIA -->
    <section id="panelAudit">
        <div class="midia-filters-bar">
            <div class="midia-filter-field">
                <label for="auditMinMonths">Não modificado há mais de</label>
                <select id="auditMinMonths" class="midia-select">
                    <option value="0">Qualquer idade (carência 7 dias)</option>
                    <option value="1">1 mês</option>
                    <option value="3">3 meses</option>
                    <option value="6" selected>6 meses (recomendado)</option>
                    <option value="12">12 meses</option>
                    <option value="24">24 meses</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="auditPerPage">Tamanho do lote / página</label>
                <select id="auditPerPage" class="midia-select">
                    <option value="25">25 arquivos</option>
                    <option value="50" selected>50 arquivos</option>
                    <option value="100">100 arquivos</option>
                    <option value="200">200 arquivos (máx.)</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="auditSort">Ordenar por</label>
                <select id="auditSort" class="midia-select">
                    <option value="oldest" selected>Mais antigos primeiro</option>
                    <option value="largest">Maiores arquivos primeiro</option>
                    <option value="newest">Mais recentes primeiro</option>
                    <option value="name">Nome (A-Z)</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="auditSearch">Buscar nome do arquivo</label>
                <input type="text" id="auditSearch" class="midia-input" placeholder="Ex: escudo, 2023, .png...">
            </div>
            <button type="button" class="midia-btn midia-btn-secondary" id="btnApplyAuditFilter">
                <span class="material-symbols-outlined">filter_alt</span>
                Aplicar
            </button>
        </div>

        <!-- Grupos de Categorias -->
        <div class="midia-category-groups">
            <div class="midia-group-block">
                <div class="midia-group-title">
                    <span class="material-symbols-outlined">sports_soccer</span>
                    Futebol (images/*)
                </div>
                <div class="midia-chips-wrap" id="chipsFutebol"></div>
            </div>
            <div class="midia-group-block">
                <div class="midia-group-title">
                    <span class="material-symbols-outlined">directions_car</span>
                    Octamotor (octamotor/images/*)
                </div>
                <div class="midia-chips-wrap" id="chipsOctamotor"></div>
            </div>
        </div>

        <!-- Breakdown da categoria selecionada -->
        <div class="midia-cat-stats" id="activeCategoryStats">
            <div class="midia-stat-pills" id="activeCategoryPills">
                <span class="midia-stat-pill">Selecione uma categoria acima...</span>
            </div>
        </div>

        <!-- Barra de ação em lote -->
        <div class="midia-batch-bar">
            <div class="midia-batch-left">
                <label class="midia-check-label">
                    <input type="checkbox" id="auditSelectPage">
                    Selecionar lote desta página (<span id="auditPageCount">0</span>)
                </label>
                <button type="button" class="midia-btn midia-btn-secondary" id="auditClearSel">Limpar seleção</button>
                <span class="midia-selected-info" id="auditSelectedInfo">0 selecionados (0 KB)</span>
            </div>
            <div class="midia-batch-right">
                <button type="button" class="midia-btn midia-btn-warning" id="btnMoveToQuarantine" disabled>
                    <span class="material-symbols-outlined">drive_file_move</span>
                    Mover selecionados para Quarentena
                </button>
            </div>
        </div>

        <!-- Grid de órfãos -->
        <div id="auditGrid" class="midia-grid"></div>
        <div id="auditEmpty" class="midia-empty-state midia-panel-hidden"></div>
        <div class="midia-pagination-wrap" id="auditPaginationWrap"></div>
    </section>

    <!-- ABA 2: QUARENTENA -->
    <section id="panelQuarantine" class="midia-panel-hidden">
        <div class="midia-filters-bar">
            <div class="midia-filter-field">
                <label for="qCategory">Categoria</label>
                <select id="qCategory" class="midia-select">
                    <option value="all" selected>Todas as categorias</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="qMinDays">Em quarentena há mais de</label>
                <select id="qMinDays" class="midia-select">
                    <option value="0" selected>Qualquer tempo</option>
                    <option value="7">7 dias</option>
                    <option value="15">15 dias</option>
                    <option value="30">30 dias</option>
                    <option value="60">60 dias</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="qPerPage">Lote / página</label>
                <select id="qPerPage" class="midia-select">
                    <option value="25">25 arquivos</option>
                    <option value="50" selected>50 arquivos</option>
                    <option value="100">100 arquivos</option>
                    <option value="200">200 arquivos</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="qSort">Ordenar por</label>
                <select id="qSort" class="midia-select">
                    <option value="q_newest" selected>Movidos recentemente</option>
                    <option value="q_oldest">Mais antigos na quarentena</option>
                    <option value="largest">Maiores arquivos</option>
                    <option value="name">Nome (A-Z)</option>
                </select>
            </div>
            <div class="midia-filter-field">
                <label for="qSearch">Buscar nome</label>
                <input type="text" id="qSearch" class="midia-input" placeholder="Nome ou caminho...">
            </div>
            <button type="button" class="midia-btn midia-btn-secondary" id="btnApplyQFilter">
                <span class="material-symbols-outlined">filter_alt</span>
                Filtrar
            </button>
        </div>

        <div class="midia-batch-bar">
            <div class="midia-batch-left">
                <label class="midia-check-label">
                    <input type="checkbox" id="qSelectPage">
                    Selecionar lote desta página (<span id="qPageCount">0</span>)
                </label>
                <button type="button" class="midia-btn midia-btn-secondary" id="qClearSel">Limpar seleção</button>
                <span class="midia-selected-info" id="qSelectedInfo">0 selecionados (0 KB)</span>
            </div>
            <div class="midia-batch-right">
                <button type="button" class="midia-btn midia-btn-success" id="btnRestoreSelected" disabled>
                    <span class="material-symbols-outlined">settings_backup_restore</span>
                    Restaurar selecionados
                </button>
                <button type="button" class="midia-btn midia-btn-danger" id="btnOpenPurgeModal" disabled>
                    <span class="material-symbols-outlined">delete_forever</span>
                    Excluir definitivamente
                </button>
            </div>
        </div>

        <div id="qGrid" class="midia-grid"></div>
        <div id="qEmpty" class="midia-empty-state midia-panel-hidden"></div>
        <div class="midia-pagination-wrap" id="qPaginationWrap"></div>
    </section>
</div>

<!-- Modal de Confirmação de Exclusão Definitiva -->
<div id="purgeModalBackdrop" class="midia-modal-backdrop midia-panel-hidden" role="dialog" aria-modal="true">
    <div class="midia-modal">
        <h3>
            <span class="material-symbols-outlined">warning</span>
            Confirmar Exclusão Definitiva
        </h3>
        <p id="purgeModalDesc">Você está prestes a excluir definitivamente os arquivos selecionados da quarentena. Esta ação não pode ser desfeita.</p>
        <div class="midia-filter-field">
            <label for="purgeConfirmInput">Digite <strong>EXCLUIR</strong> para confirmar</label>
            <input type="text" id="purgeConfirmInput" class="midia-input" placeholder="EXCLUIR" autocomplete="off">
        </div>
        <div class="midia-modal-actions">
            <button type="button" class="midia-btn midia-btn-secondary" id="btnCancelPurge">Cancelar</button>
            <button type="button" class="midia-btn midia-btn-danger" id="btnConfirmPurge">
                <span class="material-symbols-outlined">delete_forever</span>
                Apagar do Disco
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    const app = document.getElementById('midiaApp');
    const csrfToken = app.getAttribute('data-csrf') || '';
    const apiBase = '/admin/midia_orfa_api.php';

    const state = {
        activeTab: 'audit',
        activeCategory: 'escudos',
        summaryData: null,
        auditPage: 1,
        auditItems: [],
        auditSelected: new Map(), // rel_path => size_bytes
        qPage: 1,
        qItems: [],
        qSelected: new Map() // rel_path => size_bytes
    };

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatBytes(bytes) {
        const b = Number(bytes || 0);
        if (b < 1024) return b + ' B';
        const kb = b / 1024;
        if (kb < 1024) return kb.toFixed(1) + ' KB';
        const mb = kb / 1024;
        if (mb < 1024) return mb.toFixed(2) + ' MB';
        return (mb / 1024).toFixed(2) + ' GB';
    }

    function addAlert(type, htmlMsg, persistent) {
        const box = document.getElementById('midiaAlerts');
        const div = document.createElement('div');
        div.className = 'midia-alert midia-alert-' + type;
        if (!persistent) {
            div.setAttribute('data-transient', '1');
        }
        const iconMap = {
            info: 'info',
            warning: 'warning',
            danger: 'error',
            success: 'check_circle'
        };
        div.innerHTML = '<span class="material-symbols-outlined">' + (iconMap[type] || 'info') + '</span><div>' + htmlMsg + '</div>';
        box.appendChild(div);
    }

    function clearAlerts(onlyTransient) {
        const box = document.getElementById('midiaAlerts');
        if (!onlyTransient) {
            box.innerHTML = '';
            return;
        }
        box.querySelectorAll('[data-transient="1"]').forEach(el => el.remove());
    }

    async function apiGet(params) {
        const qs = new URLSearchParams(params);
        const resp = await fetch(apiBase + '?' + qs.toString(), { credentials: 'same-origin' });
        const data = await resp.json();
        if (!resp.ok || !data.success) {
            throw new Error(data.error || ('Erro HTTP ' + resp.status));
        }
        return data;
    }

    async function apiPost(action, payload) {
        const body = Object.assign({ action: action, csrf_token: csrfToken }, payload || {});
        const resp = await fetch(apiBase, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(body)
        });
        const data = await resp.json();
        if (!resp.ok && !data.result) {
            throw new Error(data.error || ('Erro HTTP ' + resp.status));
        }
        return data;
    }

    function renderDiagnostics(data) {
        const box = document.getElementById('midiaAlerts');
        // Keep transient alerts if any, rebuild system diagnostics
        box.querySelectorAll(':not([data-transient="1"])').forEach(el => el.remove());

        if (!data.db_status.main_ok) {
            addAlert('danger', '<strong>Banco principal indisponível:</strong> ' + esc(data.db_status.main_error || 'Falha de conexão') + '. Todas as categorias do Futebol estão bloqueadas (fail-closed).', true);
        }
        if (!data.db_status.octamotor_ok) {
            addAlert('warning', '<strong>Banco Octamotor indisponível neste ambiente:</strong> ' + esc(data.db_status.octamotor_error || 'Não conectado') + '. As categorias do Octamotor ficam protegidas e bloqueadas para quarentena.', true);
        }
        if (data.sqlite && data.sqlite.blocked) {
            addAlert('danger', '<strong>Falha ao ler bancos SQLite (.db3):</strong> ' + esc((data.sqlite.errors || []).join(' | ')) + '. Escudos, uniformes e bandeiras foram bloqueados por segurança.', true);
        }

        const extraMain = (data.discovered_extra_columns && data.discovered_extra_columns.main) || [];
        const extraOcta = (data.discovered_extra_columns && data.discovered_extra_columns.octamotor) || [];
        const allExtra = extraMain.map(c => 'main.' + c.table + '.' + c.column + ' (' + c.refs_count + ')')
            .concat(extraOcta.map(c => 'octa.' + c.table + '.' + c.column + ' (' + c.refs_count + ')'));

        if (allExtra.length > 0) {
            const det = document.createElement('details');
            det.className = 'midia-schema-details';
            det.innerHTML = '<summary>Proteção automática de Schema: ' + allExtra.length + ' colunas extras de imagem detectadas via INFORMATION_SCHEMA e protegidas</summary>' +
                '<div class="midia-schema-tags">' + allExtra.map(t => '<span class="midia-schema-tag">' + esc(t) + '</span>').join('') + '</div>';
            box.appendChild(det);
        }
    }

    function populateQuarantineCategories(categories) {
        const sel = document.getElementById('qCategory');
        const current = sel.value || 'all';
        let opts = '<option value="all">Todas as categorias</option>';
        Object.keys(categories).forEach(key => {
            const c = categories[key];
            opts += '<option value="' + esc(key) + '">' + esc(c.label) + '</option>';
        });
        sel.innerHTML = opts;
        sel.value = current;
    }

    function renderChips(categories) {
        const futBox = document.getElementById('chipsFutebol');
        const octaBox = document.getElementById('chipsOctamotor');
        futBox.innerHTML = '';
        octaBox.innerHTML = '';

        Object.keys(categories).forEach(key => {
            const c = categories[key];
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'midia-cat-chip' + (state.activeCategory === key ? ' active' : '') + (c.status !== 'ok' ? ' is-blocked' : '');
            let badgeHtml = '';
            if (c.status !== 'ok') {
                badgeHtml = '<span class="midia-chip-count blocked">bloqueada</span>';
            } else {
                const cls = c.eligible_count === 0 ? ' zero' : '';
                badgeHtml = '<span class="midia-chip-count' + cls + '">' + c.eligible_count + ' (' + formatBytes(c.eligible_bytes) + ')</span>';
            }
            btn.innerHTML = '<span>' + esc(c.label) + '</span> ' + badgeHtml;
            btn.addEventListener('click', function() {
                state.activeCategory = key;
                state.auditPage = 1;
                state.auditSelected.clear();
                updateAuditSelectionBar();
                renderChips(state.summaryData.categories);
                loadAuditCategory();
            });
            if (c.group === 'octamotor') {
                octaBox.appendChild(btn);
            } else {
                futBox.appendChild(btn);
            }
        });
    }

    function updateKPIs(data) {
        const t = data.totals.all;
        const q = data.quarantine;
        const sq = data.sqlite;

        document.getElementById('kpiEligibleCount').textContent = t.eligible_count.toLocaleString('pt-BR');
        document.getElementById('kpiEligibleBytes').textContent = formatBytes(t.eligible_bytes) + ' liberáveis pelo filtro atual';

        document.getElementById('kpiTotalOrphansCount').textContent = t.orphans_total_count.toLocaleString('pt-BR');
        document.getElementById('kpiTotalOrphansBytes').textContent = formatBytes(t.orphans_total_bytes) + ' (' + t.recent_protected_count + ' em carência <7d)';

        document.getElementById('kpiQuarantineCount').textContent = q.count.toLocaleString('pt-BR');
        document.getElementById('kpiQuarantineBytes').textContent = formatBytes(q.bytes) + ' aguardando decisão';

        document.getElementById('kpiSqliteCount').textContent = sq.files_ok + ' / ' + sq.files_total;
        document.getElementById('kpiSqliteStatus').textContent = sq.blocked ? 'Atenção: erro na leitura' : 'Referências .db3 protegidas';

        document.getElementById('badgeTabAudit').textContent = t.eligible_count;
        document.getElementById('badgeTabQuarantine').textContent = q.count;
    }

    async function loadSummary() {
        const minMonths = document.getElementById('auditMinMonths').value;
        const res = await apiGet({
            action: 'summary',
            min_age_months: minMonths,
            grace_days: 7
        });
        state.summaryData = res.data;
        renderDiagnostics(res.data);
        updateKPIs(res.data);
        renderChips(res.data.categories);
        populateQuarantineCategories(res.data.categories);
    }

    function renderCategoryStats(cat) {
        const pills = document.getElementById('activeCategoryPills');
        if (!cat) {
            pills.innerHTML = '';
            return;
        }
        if (cat.status !== 'ok') {
            pills.innerHTML =
                '<span class="midia-stat-pill"><strong>' + esc(cat.label) + '</strong> (' + esc(cat.rel_dir) + ')</span>' +
                '<span class="midia-stat-pill">Disco: <strong>' + cat.total_disk_count + '</strong> (' + formatBytes(cat.total_disk_bytes) + ')</span>' +
                '<span class="midia-stat-pill" style="border-color:rgba(239,68,68,0.5);color:#fca5a5;"><strong>Bloqueada:</strong> ' + esc(cat.error_reason) + '</span>';
            return;
        }

        pills.innerHTML =
            '<span class="midia-stat-pill"><strong>' + esc(cat.label) + '</strong> (' + esc(cat.rel_dir) + ')</span>' +
            '<span class="midia-stat-pill">Disco: <strong>' + cat.total_disk_count + '</strong> (' + formatBytes(cat.total_disk_bytes) + ')</span>' +
            '<span class="midia-stat-pill">MySQL atual: <strong>' + cat.used_mysql + '</strong></span>' +
            '<span class="midia-stat-pill history">Histórico/Aux: <strong>' + cat.used_history + '</strong></span>' +
            '<span class="midia-stat-pill sqlite">SQLite .db3: <strong>' + cat.used_sqlite + '</strong></span>' +
            '<span class="midia-stat-pill">Schema extra: <strong>' + cat.used_extra_schema + '</strong></span>' +
            '<span class="midia-stat-pill">Whitelist: <strong>' + cat.used_whitelist + '</strong></span>' +
            '<span class="midia-stat-pill">Recentes (&lt;7d): <strong>' + cat.recent_protected_count + '</strong></span>' +
            '<span class="midia-stat-pill orphan">Órfãs elegíveis: <strong>' + cat.eligible_count + '</strong> (' + formatBytes(cat.eligible_bytes) + ')</span>';
    }

    function updateAuditSelectionBar() {
        let totalBytes = 0;
        state.auditSelected.forEach(sz => { totalBytes += Number(sz || 0); });
        const count = state.auditSelected.size;
        document.getElementById('auditSelectedInfo').textContent = count + ' selecionado(s) (' + formatBytes(totalBytes) + ')';
        document.getElementById('btnMoveToQuarantine').disabled = (count === 0);

        const pageCount = state.auditItems.length;
        document.getElementById('auditPageCount').textContent = pageCount;
        const allPageSelected = pageCount > 0 && state.auditItems.every(it => state.auditSelected.has(it.rel_path));
        document.getElementById('auditSelectPage').checked = allPageSelected;
    }

    function renderPagination(containerId, page, totalPages, totalItems, onPageClick) {
        const wrap = document.getElementById(containerId);
        if (totalItems === 0 || totalPages <= 1) {
            wrap.innerHTML = totalItems > 0 ? '<div class="midia-kpi-sub">Exibindo ' + totalItems + ' item(ns)</div>' : '';
            return;
        }

        const ul = document.createElement('ul');
        ul.className = 'pagination midia-pagination';

        function addBtn(label, targetPage, disabled, active) {
            const li = document.createElement('li');
            if (active) li.className = 'active';
            if (disabled) li.className = 'disabled';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.innerHTML = label;
            btn.disabled = !!disabled;
            if (!disabled && !active) {
                btn.addEventListener('click', function() { onPageClick(targetPage); });
            }
            li.appendChild(btn);
            ul.appendChild(li);
        }

        addBtn('&laquo;', page - 1, page <= 1, false);
        const start = Math.max(1, page - 3);
        const end = Math.min(totalPages, page + 3);
        if (start > 1) {
            addBtn('1', 1, false, false);
            if (start > 2) addBtn('...', page, true, false);
        }
        for (let p = start; p <= end; p++) {
            addBtn(String(p) + (p === page ? '<span class="sr-only"> (current)</span>' : ''), p, false, p === page);
        }
        if (end < totalPages) {
            if (end < totalPages - 1) addBtn('...', page, true, false);
            addBtn(String(totalPages), totalPages, false, false);
        }
        addBtn('&raquo;', page + 1, page >= totalPages, false);

        wrap.innerHTML = '';
        const info = document.createElement('div');
        info.className = 'midia-kpi-sub';
        info.textContent = 'Página ' + page + ' de ' + totalPages + ' • ' + totalItems + ' arquivo(s)';
        wrap.appendChild(info);
        wrap.appendChild(ul);
    }

    async function loadAuditCategory() {
        const grid = document.getElementById('auditGrid');
        const empty = document.getElementById('auditEmpty');
        grid.innerHTML = '<div class="midia-empty-state" style="grid-column:1/-1;">Analisando arquivos...</div>';
        empty.classList.add('midia-panel-hidden');

        try {
            const res = await apiGet({
                action: 'list_orphans',
                category: state.activeCategory,
                min_age_months: document.getElementById('auditMinMonths').value,
                grace_days: 7,
                sort: document.getElementById('auditSort').value,
                search: document.getElementById('auditSearch').value.trim(),
                page: state.auditPage,
                per_page: document.getElementById('auditPerPage').value
            });

            renderCategoryStats(res.category);
            state.auditItems = res.items || [];
            grid.innerHTML = '';

            if (res.category.status !== 'ok') {
                empty.classList.remove('midia-panel-hidden');
                empty.textContent = 'Categoria bloqueada por segurança: ' + (res.category.error_reason || 'erro desconhecido.');
                renderPagination('auditPaginationWrap', 1, 1, 0, function() {});
                updateAuditSelectionBar();
                return;
            }

            if (state.auditItems.length === 0) {
                empty.classList.remove('midia-panel-hidden');
                empty.textContent = 'Nenhuma imagem órfã elegível encontrada com os filtros atuais nesta categoria.';
                renderPagination('auditPaginationWrap', 1, 1, 0, function() {});
                updateAuditSelectionBar();
                return;
            }

            state.auditItems.forEach(item => {
                const card = document.createElement('div');
                const isChecked = state.auditSelected.has(item.rel_path);
                card.className = 'midia-card' + (isChecked ? ' selected' : '');
                card.innerHTML =
                    '<div class="midia-thumb-wrap">' +
                        '<input type="checkbox" class="midia-card-check" ' + (isChecked ? 'checked' : '') + '>' +
                        '<a class="midia-card-open" href="' + esc(item.web_url) + '" target="_blank" rel="noopener" title="Abrir original em nova aba">' +
                            '<span class="material-symbols-outlined" style="font-size:16px;">open_in_new</span>' +
                        '</a>' +
                        '<img src="' + esc(item.web_url) + '" alt="' + esc(item.filename) + '" loading="lazy">' +
                    '</div>' +
                    '<div class="midia-card-body">' +
                        '<div class="midia-card-name">' + esc(item.filename) + '</div>' +
                        '<div class="midia-card-meta">' + formatBytes(item.size_bytes) + ' • ' + esc(item.mtime_br) + '</div>' +
                        '<span class="midia-card-tag">há ' + item.age_months + ' meses (' + item.age_days + 'd)</span>' +
                    '</div>';

                const chk = card.querySelector('.midia-card-check');
                const link = card.querySelector('.midia-card-open');
                link.addEventListener('click', function(e) { e.stopPropagation(); });

                function toggle(val) {
                    if (val) {
                        if (state.auditSelected.size >= 200 && !state.auditSelected.has(item.rel_path)) {
                            addAlert('warning', 'Limite máximo de <strong>200 arquivos por lote</strong> atingido. Mova este lote para a quarentena antes de selecionar mais.', false);
                            chk.checked = false;
                            return;
                        }
                        state.auditSelected.set(item.rel_path, item.size_bytes);
                        card.classList.add('selected');
                    } else {
                        state.auditSelected.delete(item.rel_path);
                        card.classList.remove('selected');
                    }
                    chk.checked = val;
                    updateAuditSelectionBar();
                }

                chk.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggle(chk.checked);
                });
                card.addEventListener('click', function() {
                    toggle(!chk.checked);
                });

                grid.appendChild(card);
            });

            renderPagination(
                'auditPaginationWrap',
                res.pagination.page,
                res.pagination.total_pages,
                res.pagination.total_items,
                function(nextPage) {
                    state.auditPage = nextPage;
                    loadAuditCategory();
                }
            );
            updateAuditSelectionBar();
        } catch (err) {
            grid.innerHTML = '';
            empty.classList.remove('midia-panel-hidden');
            empty.textContent = 'Erro ao listar arquivos: ' + err.message;
        }
    }

    function updateQuarantineSelectionBar() {
        let totalBytes = 0;
        state.qSelected.forEach(sz => { totalBytes += Number(sz || 0); });
        const count = state.qSelected.size;
        document.getElementById('qSelectedInfo').textContent = count + ' selecionado(s) (' + formatBytes(totalBytes) + ')';
        document.getElementById('btnRestoreSelected').disabled = (count === 0);
        document.getElementById('btnOpenPurgeModal').disabled = (count === 0);

        const pageCount = state.qItems.length;
        document.getElementById('qPageCount').textContent = pageCount;
        const allPageSelected = pageCount > 0 && state.qItems.every(it => state.qSelected.has(it.rel_path));
        document.getElementById('qSelectPage').checked = allPageSelected;
    }

    async function loadQuarantine() {
        const grid = document.getElementById('qGrid');
        const empty = document.getElementById('qEmpty');
        grid.innerHTML = '<div class="midia-empty-state" style="grid-column:1/-1;">Carregando quarentena...</div>';
        empty.classList.add('midia-panel-hidden');

        try {
            const res = await apiGet({
                action: 'list_quarantine',
                category: document.getElementById('qCategory').value,
                min_quarantine_days: document.getElementById('qMinDays').value,
                sort: document.getElementById('qSort').value,
                search: document.getElementById('qSearch').value.trim(),
                page: state.qPage,
                per_page: document.getElementById('qPerPage').value
            });

            const qData = res.data;
            state.qItems = qData.items || [];
            grid.innerHTML = '';

            if (res.summary) {
                document.getElementById('kpiQuarantineCount').textContent = res.summary.count.toLocaleString('pt-BR');
                document.getElementById('kpiQuarantineBytes').textContent = formatBytes(res.summary.bytes) + ' aguardando decisão';
                document.getElementById('badgeTabQuarantine').textContent = res.summary.count;
            }

            if (state.qItems.length === 0) {
                empty.classList.remove('midia-panel-hidden');
                empty.textContent = 'Nenhum arquivo na quarentena com os filtros selecionados.';
                renderPagination('qPaginationWrap', 1, 1, 0, function() {});
                updateQuarantineSelectionBar();
                return;
            }

            state.qItems.forEach(item => {
                const previewUrl = apiBase + '?action=preview_quarantine&rel=' + encodeURIComponent(item.rel_path);
                const card = document.createElement('div');
                const isChecked = state.qSelected.has(item.rel_path);
                card.className = 'midia-card' + (isChecked ? ' selected' : '');
                card.innerHTML =
                    '<div class="midia-thumb-wrap">' +
                        '<input type="checkbox" class="midia-card-check" ' + (isChecked ? 'checked' : '') + '>' +
                        '<a class="midia-card-open" href="' + esc(previewUrl) + '" target="_blank" rel="noopener" title="Abrir miniatura em nova aba">' +
                            '<span class="material-symbols-outlined" style="font-size:16px;">open_in_new</span>' +
                        '</a>' +
                        '<img src="' + esc(previewUrl) + '" alt="' + esc(item.filename) + '" loading="lazy">' +
                    '</div>' +
                    '<div class="midia-card-body">' +
                        '<div class="midia-card-name">' + esc(item.filename) + '</div>' +
                        '<div class="midia-card-meta">' +
                            esc(item.rel_path) + '<br>' +
                            formatBytes(item.size_bytes) + ' • Movido: ' + esc(item.quarantined_br) + '<br>' +
                            'Por: ' + esc(item.quarantined_by) +
                        '</div>' +
                        '<span class="midia-card-tag">em quarentena há ' + item.quarantined_days + 'd</span>' +
                    '</div>';

                const chk = card.querySelector('.midia-card-check');
                const link = card.querySelector('.midia-card-open');
                link.addEventListener('click', function(e) { e.stopPropagation(); });

                function toggle(val) {
                    if (val) {
                        state.qSelected.set(item.rel_path, item.size_bytes);
                        card.classList.add('selected');
                    } else {
                        state.qSelected.delete(item.rel_path);
                        card.classList.remove('selected');
                    }
                    chk.checked = val;
                    updateQuarantineSelectionBar();
                }

                chk.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggle(chk.checked);
                });
                card.addEventListener('click', function() {
                    toggle(!chk.checked);
                });

                grid.appendChild(card);
            });

            renderPagination(
                'qPaginationWrap',
                qData.page,
                qData.total_pages,
                qData.total_filtered,
                function(nextPage) {
                    state.qPage = nextPage;
                    loadQuarantine();
                }
            );
            updateQuarantineSelectionBar();
        } catch (err) {
            grid.innerHTML = '';
            empty.classList.remove('midia-panel-hidden');
            empty.textContent = 'Erro ao carregar quarentena: ' + err.message;
        }
    }

    function switchTab(tab) {
        state.activeTab = tab;
        const pAudit = document.getElementById('panelAudit');
        const pQ = document.getElementById('panelQuarantine');
        const bAudit = document.getElementById('tabBtnAudit');
        const bQ = document.getElementById('tabBtnQuarantine');

        if (tab === 'quarantine') {
            pAudit.classList.add('midia-panel-hidden');
            pQ.classList.remove('midia-panel-hidden');
            bAudit.classList.remove('active');
            bQ.classList.add('active');
            loadQuarantine();
        } else {
            pQ.classList.add('midia-panel-hidden');
            pAudit.classList.remove('midia-panel-hidden');
            bQ.classList.remove('active');
            bAudit.classList.add('active');
        }
    }

    // Listeners de abas
    document.getElementById('tabBtnAudit').addEventListener('click', function() { switchTab('audit'); });
    document.getElementById('tabBtnQuarantine').addEventListener('click', function() { switchTab('quarantine'); });

    // Listeners de filtro Auditoria
    document.getElementById('btnApplyAuditFilter').addEventListener('click', async function() {
        state.auditPage = 1;
        state.auditSelected.clear();
        await loadSummary();
        await loadAuditCategory();
    });
    document.getElementById('auditMinMonths').addEventListener('change', async function() {
        state.auditPage = 1;
        state.auditSelected.clear();
        await loadSummary();
        await loadAuditCategory();
    });
    document.getElementById('auditPerPage').addEventListener('change', function() {
        state.auditPage = 1;
        loadAuditCategory();
    });
    document.getElementById('auditSort').addEventListener('change', function() {
        state.auditPage = 1;
        loadAuditCategory();
    });
    document.getElementById('auditSearch').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            state.auditPage = 1;
            loadAuditCategory();
        }
    });

    // Seleção em lote Auditoria
    document.getElementById('auditSelectPage').addEventListener('change', function(e) {
        const checked = e.target.checked;
        state.auditItems.forEach(item => {
            if (checked) {
                if (state.auditSelected.size < 200 || state.auditSelected.has(item.rel_path)) {
                    state.auditSelected.set(item.rel_path, item.size_bytes);
                }
            } else {
                state.auditSelected.delete(item.rel_path);
            }
        });
        loadAuditCategory();
    });
    document.getElementById('auditClearSel').addEventListener('click', function() {
        state.auditSelected.clear();
        loadAuditCategory();
    });

    // Mover para quarentena
    document.getElementById('btnMoveToQuarantine').addEventListener('click', async function() {
        if (state.auditSelected.size === 0) return;
        const paths = Array.from(state.auditSelected.keys());
        const btn = this;
        btn.disabled = true;
        clearAlerts(true);
        try {
            const resp = await apiPost('quarantine', { paths: paths, grace_days: 7 });
            const r = resp.result || {};
            const movedCount = (r.moved || []).length;
            const skippedCount = (r.skipped || []).length;
            const errCount = (r.errors || []).length;

            if (movedCount > 0) {
                addAlert('success', '<strong>' + movedCount + ' arquivo(s)</strong> (' + formatBytes(r.moved_bytes) + ') movidos para a quarentena com segurança.', false);
            }
            if (skippedCount > 0) {
                addAlert('warning', '<strong>' + skippedCount + ' arquivo(s) ignorados</strong> (protegidos): ' + esc((r.skipped || []).slice(0, 4).join('; ')), false);
            }
            if (errCount > 0) {
                addAlert('danger', '<strong>Erros:</strong> ' + esc((r.errors || []).slice(0, 4).join('; ')), false);
            }
            state.auditSelected.clear();
            await loadSummary();
            await loadAuditCategory();
        } catch (err) {
            addAlert('danger', 'Falha ao mover lote para quarentena: ' + esc(err.message), false);
            updateAuditSelectionBar();
        }
    });

    // Filtros Quarentena
    document.getElementById('btnApplyQFilter').addEventListener('click', function() {
        state.qPage = 1;
        state.qSelected.clear();
        loadQuarantine();
    });
    document.getElementById('qCategory').addEventListener('change', function() {
        state.qPage = 1;
        state.qSelected.clear();
        loadQuarantine();
    });
    document.getElementById('qMinDays').addEventListener('change', function() {
        state.qPage = 1;
        state.qSelected.clear();
        loadQuarantine();
    });
    document.getElementById('qPerPage').addEventListener('change', function() {
        state.qPage = 1;
        loadQuarantine();
    });
    document.getElementById('qSort').addEventListener('change', function() {
        state.qPage = 1;
        loadQuarantine();
    });
    document.getElementById('qSearch').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            state.qPage = 1;
            loadQuarantine();
        }
    });

    document.getElementById('qSelectPage').addEventListener('change', function(e) {
        const checked = e.target.checked;
        state.qItems.forEach(item => {
            if (checked) {
                state.qSelected.set(item.rel_path, item.size_bytes);
            } else {
                state.qSelected.delete(item.rel_path);
            }
        });
        loadQuarantine();
    });
    document.getElementById('qClearSel').addEventListener('click', function() {
        state.qSelected.clear();
        loadQuarantine();
    });

    // Restaurar da quarentena
    document.getElementById('btnRestoreSelected').addEventListener('click', async function() {
        if (state.qSelected.size === 0) return;
        const paths = Array.from(state.qSelected.keys());
        this.disabled = true;
        clearAlerts(true);
        try {
            const resp = await apiPost('restore', { paths: paths });
            const r = resp.result || {};
            if ((r.restored || []).length > 0) {
                addAlert('success', '<strong>' + r.restored.length + ' arquivo(s)</strong> (' + formatBytes(r.restored_bytes) + ') restaurados para os caminhos originais.', false);
            }
            if ((r.errors || []).length > 0) {
                addAlert('danger', '<strong>Avisos/Erros na restauração:</strong> ' + esc(r.errors.slice(0, 4).join('; ')), false);
            }
            state.qSelected.clear();
            await loadSummary();
            await loadQuarantine();
        } catch (err) {
            addAlert('danger', 'Falha ao restaurar arquivos: ' + esc(err.message), false);
            updateQuarantineSelectionBar();
        }
    });

    // Modal Exclusão Definitiva
    const modal = document.getElementById('purgeModalBackdrop');
    const confirmInput = document.getElementById('purgeConfirmInput');

    document.getElementById('btnOpenPurgeModal').addEventListener('click', function() {
        if (state.qSelected.size === 0) return;
        let totalBytes = 0;
        state.qSelected.forEach(sz => { totalBytes += Number(sz || 0); });
        document.getElementById('purgeModalDesc').innerHTML =
            'Você está prestes a excluir definitivamente <strong>' + state.qSelected.size + ' arquivo(s)</strong> (' + formatBytes(totalBytes) + ') da quarentena. Esta ação apaga do disco e não pode ser desfeita.';
        confirmInput.value = '';
        modal.classList.remove('midia-panel-hidden');
        confirmInput.focus();
    });

    document.getElementById('btnCancelPurge').addEventListener('click', function() {
        modal.classList.add('midia-panel-hidden');
    });

    document.getElementById('btnConfirmPurge').addEventListener('click', async function() {
        if (confirmInput.value.trim() !== 'EXCLUIR') {
            confirmInput.focus();
            return;
        }
        const paths = Array.from(state.qSelected.keys());
        this.disabled = true;
        clearAlerts(true);
        try {
            const resp = await apiPost('purge', {
                paths: paths,
                confirm_text: 'EXCLUIR',
                min_quarantine_days: document.getElementById('qMinDays').value
            });
            const r = resp.result || {};
            if ((r.deleted || []).length > 0) {
                addAlert('success', '<strong>' + r.deleted.length + ' arquivo(s)</strong> (' + formatBytes(r.deleted_bytes) + ') excluídos definitivamente do disco.', false);
            }
            if ((r.skipped || []).length > 0) {
                addAlert('warning', '<strong>Ignorados:</strong> ' + esc(r.skipped.slice(0, 4).join('; ')), false);
            }
            if ((r.errors || []).length > 0) {
                addAlert('danger', '<strong>Erros:</strong> ' + esc(r.errors.slice(0, 4).join('; ')), false);
            }
            modal.classList.add('midia-panel-hidden');
            state.qSelected.clear();
            await loadSummary();
            await loadQuarantine();
        } catch (err) {
            addAlert('danger', 'Erro ao excluir definitivamente: ' + esc(err.message), false);
        } finally {
            this.disabled = false;
        }
    });

    document.getElementById('btnRefreshAll').addEventListener('click', async function() {
        clearAlerts(true);
        await loadSummary();
        if (state.activeTab === 'quarantine') {
            await loadQuarantine();
        } else {
            await loadAuditCategory();
        }
    });

    // Inicialização
    (async function init() {
        try {
            await loadSummary();
            await loadAuditCategory();
        } catch (err) {
            addAlert('danger', 'Falha ao inicializar auditoria: ' + esc(err.message), true);
        }
    })();
})();
</script>

<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/footer.php';
?>
