<?php
declare(strict_types=1);

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/login_info.php';

// Apenas administradores
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || (int)($_SESSION['admin_status'] ?? 0) !== 1) {
    header('Location: /index.php');
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

$database = new Database();
$db = $database->getConnection();
$userObj = new Usuario($db);

$feedback_msg = '';
$feedback_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['ajax']) || isset($_POST['alterar_status_usuario']))) {
    $isAjax = (($_POST['ajax'] ?? '') === '1');
    $targetUserId = (int)($_POST['user_id'] ?? 0);
    $rawEmTeste = $_POST['em_teste'] ?? '';

    $erro = '';
    if ($targetUserId <= 0) {
        $erro = 'ID de usuário inválido.';
    } elseif ($rawEmTeste !== '0' && $rawEmTeste !== '1') {
        $erro = 'Status de destino inválido.';
    } else {
        $emTeste = (int)$rawEmTeste;
        if ($emTeste === 1 && $userObj->isAdmin($targetUserId)) {
            $erro = 'Não é permitido colocar administradores em período de teste.';
        } else {
            $ok = $userObj->definirStatusTeste($targetUserId, $emTeste);
            if (!$ok) {
                $erro = 'Erro ao atualizar status no banco de dados.';
            } else {
                if ((int)($_SESSION['user_id'] ?? 0) === $targetUserId) {
                    $_SESSION['emTestes'] = ($emTeste === 1);
                }

                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => true,
                        'user_id' => $targetUserId,
                        'em_teste' => $emTeste
                    ]);
                    exit;
                }

                $feedback_msg = $emTeste === 0
                    ? 'Usuário promovido para conta Normal com sucesso!'
                    : 'Usuário movido para Período de Teste com sucesso!';
                $feedback_type = 'success';
            }
        }
    }

    if ($erro !== '') {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $erro]);
            exit;
        }
        $feedback_msg = $erro;
        $feedback_type = 'error';
    }
}

$listaUsuarios = $userObj->listarUsuariosStatusTeste();
$totalUsuarios = count($listaUsuarios);
$totalEmTeste = 0;
foreach ($listaUsuarios as $uCount) {
    if ((int)($uCount['emTeste'] ?? 0) === 1) {
        $totalEmTeste++;
    }
}
$totalNormais = $totalUsuarios - $totalEmTeste;

$page_title = "Status de Usuários";
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'admin_redesign';
$css_versao = date('h:i:s');
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/header.php';
?>

<div class="admin-dashboard-container">
    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 20px; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
        <div>
            <h1 class="admin-gradient-title">Status de Usuários</h1>
            <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 14px;">
                Promova usuários do período de teste para conta normal (membro efetivo) ou reverta quando necessário.
            </p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="/admin/index.php" class="admin-btn admin-btn-secondary">
                <span class="material-symbols-outlined" style="font-size: 18px;">arrow_back</span>
                Voltar ao Painel
            </a>
        </div>
    </div>

    <?php if (!empty($feedback_msg)): ?>
        <div style="background: <?= $feedback_type === 'success' ? '#064e3b' : '#7f1d1d' ?>; border: 1px solid <?= $feedback_type === 'success' ? '#059669' : '#dc2626' ?>; color: <?= $feedback_type === 'success' ? '#a7f3d0' : '#fca5a5' ?>; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; font-weight: 500;">
            <?= htmlspecialchars($feedback_msg) ?>
        </div>
    <?php endif; ?>

    <div class="admin-info-note">
        <span class="material-symbols-outlined" style="color: #38bdf8; font-size: 20px; flex-shrink: 0;">info</span>
        <span>
            Caso o usuário já esteja conectado no momento da alteração, o novo status entrará em vigor no próximo login. Ao promover para <strong>Normal</strong>, o token MCP é gerado automaticamente caso ainda não exista.
        </span>
    </div>

    <div class="admin-toolbar-row">
        <div class="admin-search-wrapper">
            <input type="text" id="filtroUsuario" class="admin-input admin-search-input" placeholder="Buscar por nome, usuário, e-mail ou país..." />
            <span class="material-symbols-outlined admin-search-icon">search</span>
        </div>

        <div class="status-filter-group">
            <button type="button" class="status-filter-btn active" data-filter="all">
                <span>Todos</span>
                <span class="status-filter-count" id="countTodos"><?= $totalUsuarios ?></span>
            </button>
            <button type="button" class="status-filter-btn filter-teste" data-filter="teste">
                <span>Em Teste</span>
                <span class="status-filter-count" id="countTeste"><?= $totalEmTeste ?></span>
            </button>
            <button type="button" class="status-filter-btn filter-normal" data-filter="normal">
                <span>Normal</span>
                <span class="status-filter-count" id="countNormal"><?= $totalNormais ?></span>
            </button>
        </div>
    </div>

    <div class="admin-table-container">
        <table class="admin-table" id="tabelaStatusUsuarios">
            <thead>
                <tr>
                    <th style="width: 26%;">Usuário</th>
                    <th style="width: 22%;">E-mail</th>
                    <th style="width: 24%;">Países Sob Gestão</th>
                    <th style="width: 14%; text-align: center;">Status</th>
                    <th style="width: 14%; text-align: center;">Ação</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($listaUsuarios as $u):
                    $uId = (int)$u['id'];
                    $isAdmin = ((int)($u['admin_status'] ?? 0) === 1);
                    $isEmTeste = ((int)($u['emTeste'] ?? 0) === 1);
                    $displayName = $u['nome'] ?: $u['nomeusuario'];
                    $paisesList = !empty($u['nomes_paises']) ? explode(', ', $u['nomes_paises']) : [];
                    $searchData = strtolower($displayName . ' ' . $u['nomeusuario'] . ' ' . $u['email'] . ' ' . ($u['nomes_paises'] ?? ''));
                ?>
                    <tr class="linha-usuario"
                        data-user-id="<?= $uId ?>"
                        data-status="<?= $isEmTeste ? 'teste' : 'normal' ?>"
                        data-search="<?= htmlspecialchars($searchData) ?>">
                        <td>
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div class="admin-user-avatar">
                                    <?= htmlspecialchars(strtoupper(substr($displayName, 0, 2))) ?>
                                </div>
                                <div>
                                    <strong style="color: #f8fafc; font-size: 14px; display: block;">
                                        <?= htmlspecialchars($displayName) ?>
                                    </strong>
                                    <span style="color: #94a3b8; font-size: 12px;">@<?= htmlspecialchars($u['nomeusuario']) ?></span>
                                    <?php if ($isAdmin): ?>
                                        <span class="admin-badge admin-badge-warning" style="margin-left: 6px; font-size: 10px;">Admin</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="color: #cbd5e1; font-size: 13px;"><?= htmlspecialchars($u['email']) ?></span>
                        </td>
                        <td>
                            <?php if (!empty($paisesList)): ?>
                                <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                                    <?php foreach ($paisesList as $paisNome): ?>
                                        <span class="country-tag"><?= htmlspecialchars($paisNome) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhum país vinculado</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center; white-space: nowrap;">
                            <span class="admin-badge status-badge <?= $isEmTeste ? 'admin-badge-warning' : 'admin-badge-success' ?>">
                                <?= $isEmTeste ? 'Período de Teste' : 'Normal' ?>
                            </span>
                        </td>
                        <td style="text-align: center; white-space: nowrap;">
                            <?php if ($isAdmin && !$isEmTeste): ?>
                                <span class="admin-badge admin-badge-success" style="font-size: 11px;">
                                    Admin
                                </span>
                            <?php else:
                                $targetStatus = $isEmTeste ? 0 : 1;
                            ?>
                                <form method="POST" action="/admin/status_usuarios.php" class="form-toggle-status" style="margin: 0; display: inline-block;">
                                    <input type="hidden" name="alterar_status_usuario" value="1" />
                                    <input type="hidden" name="user_id" value="<?= $uId ?>" />
                                    <input type="hidden" name="em_teste" class="input-target-status" value="<?= $targetStatus ?>" />
                                    <button type="submit"
                                            class="admin-btn admin-btn-sm btn-toggle-status <?= $isEmTeste ? 'admin-btn-success' : 'admin-btn-warning' ?>"
                                            data-user-id="<?= $uId ?>"
                                            data-target-status="<?= $targetStatus ?>"
                                            data-user-name="<?= htmlspecialchars($displayName) ?>">
                                        <span class="material-symbols-outlined btn-toggle-icon" style="font-size: 15px;">
                                            <?= $isEmTeste ? 'verified_user' : 'hourglass_top' ?>
                                        </span>
                                        <span class="btn-toggle-label">
                                            <?= $isEmTeste ? 'Promover p/ Normal' : 'Colocar em Teste' ?>
                                        </span>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="emptyFilterRow" style="display: none;">
                    <td colspan="5" style="padding: 36px; text-align: center; color: #64748b;">
                        Nenhum usuário encontrado para o filtro selecionado.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<div id="toastNotification" class="admin-toast">
    <span class="material-symbols-outlined" id="toastIcon" style="color: #38bdf8; font-size: 20px;">check_circle</span>
    <span id="toastMessage">Status atualizado!</span>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const inputFiltro = document.getElementById('filtroUsuario');
    const filterButtons = document.querySelectorAll('.status-filter-btn');
    const linhas = document.querySelectorAll('.linha-usuario');
    const emptyRow = document.getElementById('emptyFilterRow');
    const countTesteEl = document.getElementById('countTeste');
    const countNormalEl = document.getElementById('countNormal');
    const toast = document.getElementById('toastNotification');
    const toastMsg = document.getElementById('toastMessage');
    const toastIcon = document.getElementById('toastIcon');

    let currentFilter = 'all';
    let toastTimer = null;

    function showToast(message, isError) {
        if (toastTimer) clearTimeout(toastTimer);
        toastMsg.textContent = message;
        if (isError) {
            toast.classList.add('error');
            toastIcon.style.color = '#ef4444';
            toastIcon.textContent = 'error';
        } else {
            toast.classList.remove('error');
            toastIcon.style.color = '#38bdf8';
            toastIcon.textContent = 'check_circle';
        }
        toast.classList.add('show');

        toastTimer = setTimeout(function() {
            toast.classList.remove('show');
        }, 3200);
    }

    function aplicarFiltros() {
        const termo = (inputFiltro.value || '').toLowerCase().trim();
        let visiveis = 0;

        linhas.forEach(function(linha) {
            const texto = linha.getAttribute('data-search') || '';
            const status = linha.getAttribute('data-status') || '';
            const matchTexto = (termo === '' || texto.indexOf(termo) !== -1);
            const matchStatus = (currentFilter === 'all' || status === currentFilter);

            if (matchTexto && matchStatus) {
                linha.style.display = '';
                visiveis++;
            } else {
                linha.style.display = 'none';
            }
        });

        if (emptyRow) {
            emptyRow.style.display = (visiveis === 0) ? '' : 'none';
        }
    }

    function atualizarContadores() {
        let teste = 0;
        let normal = 0;
        linhas.forEach(function(linha) {
            if (linha.getAttribute('data-status') === 'teste') {
                teste++;
            } else {
                normal++;
            }
        });
        if (countTesteEl) countTesteEl.textContent = teste;
        if (countNormalEl) countNormalEl.textContent = normal;
    }

    inputFiltro.addEventListener('input', aplicarFiltros);

    filterButtons.forEach(function(btn) {
        btn.addEventListener('click', function() {
            filterButtons.forEach(function(b) { b.classList.remove('active'); });
            this.classList.add('active');
            currentFilter = this.getAttribute('data-filter') || 'all';
            aplicarFiltros();
        });
    });

    document.querySelectorAll('.form-toggle-status').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const btn = form.querySelector('.btn-toggle-status');
            const hiddenTarget = form.querySelector('.input-target-status');
            const linha = form.closest('.linha-usuario');
            const badge = linha ? linha.querySelector('.status-badge') : null;
            const icon = btn.querySelector('.btn-toggle-icon');
            const label = btn.querySelector('.btn-toggle-label');

            const userId = btn.getAttribute('data-user-id');
            const targetStatus = parseInt(btn.getAttribute('data-target-status'), 10);
            const userName = btn.getAttribute('data-user-name') || 'este usuário';

            if (targetStatus === 1) {
                if (!confirm('Colocar "' + userName + '" de volta em período de teste?')) {
                    return;
                }
            }

            const prevLabel = label.textContent;
            btn.disabled = true;
            label.textContent = 'Salvando...';

            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('user_id', userId);
            formData.append('em_teste', String(targetStatus));

            fetch('/admin/status_usuarios.php', {
                method: 'POST',
                body: formData
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (!data.success) {
                    throw new Error(data.error || 'Erro ao atualizar status');
                }

                const agoraEmTeste = (parseInt(data.em_teste, 10) === 1);
                const novoTarget = agoraEmTeste ? 0 : 1;

                if (linha) {
                    linha.setAttribute('data-status', agoraEmTeste ? 'teste' : 'normal');
                }

                if (badge) {
                    badge.textContent = agoraEmTeste ? 'Período de Teste' : 'Normal';
                    badge.classList.remove('admin-badge-warning', 'admin-badge-success');
                    badge.classList.add(agoraEmTeste ? 'admin-badge-warning' : 'admin-badge-success');
                }

                btn.setAttribute('data-target-status', String(novoTarget));
                if (hiddenTarget) hiddenTarget.value = String(novoTarget);

                btn.classList.remove('admin-btn-success', 'admin-btn-warning');
                btn.classList.add(agoraEmTeste ? 'admin-btn-success' : 'admin-btn-warning');

                if (icon) {
                    icon.textContent = agoraEmTeste ? 'verified_user' : 'hourglass_top';
                }
                label.textContent = agoraEmTeste ? 'Promover p/ Normal' : 'Colocar em Teste';

                atualizarContadores();
                aplicarFiltros();

                showToast(
                    agoraEmTeste
                        ? userName + ' movido para Período de Teste.'
                        : userName + ' promovido para conta Normal!',
                    false
                );
            })
            .catch(function(err) {
                label.textContent = prevLabel;
                showToast('Erro: ' + err.message, true);
            })
            .finally(function() {
                btn.disabled = false;
            });
        });
    });
});
</script>

<?php
include_once $_SERVER['DOCUMENT_ROOT'] . '/elements/footer.php';
?>
