<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$idCompeticao = $_GET['id'];

include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");

$database = new Database();
$db = $database->getConnection();

$competicao = new Competicao_clube($db);

$info = $competicao->readInfo($idCompeticao);
if (!$info) {
	die("Competição não encontrada.");
}
$nome_competicao = $info['nome'] ?? '';
$ano_competicao = $info['ano'] ?? '';
$sede_competicao = $info['sede'] ?? '';
$federacao_nome = $info['federacao'] ?? '';
$logo_competicao = $info['logo'] ?? '';
$trofeu_competicao = $info['trofeu'] ?? '';
$total_times = (int)($info['total_times'] ?? 0);
$times_inseridos = (int)($info['times_inseridos'] ?? 0);

$all_options = $competicao->checkOptionsFilled($idCompeticao);

// Consultar status real dos jogos da competição
$stmtJogosStatus = $db->prepare("
    SELECT 
        COUNT(*) as total_jogos,
        SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as jogos_simulados,
        SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as jogos_pendentes,
        SUM(CASE WHEN fase = 8 AND status = 1 THEN 1 ELSE 0 END) as final_simulada
    FROM jogos_clube 
    WHERE competicao_id = :idComp AND simulador_interno = 1
");
$stmtJogosStatus->execute([':idComp' => $idCompeticao]);
$statsJogos = $stmtJogosStatus->fetch(PDO::FETCH_ASSOC);

$totalJogos = (int)($statsJogos['total_jogos'] ?? 0);
$jogosSimulados = (int)($statsJogos['jogos_simulados'] ?? 0);
$jogosPendentes = (int)($statsJogos['jogos_pendentes'] ?? 0);
$finalSimulada = (int)($statsJogos['final_simulada'] ?? 0);

$optionsCompStatus = $competicao->getOptions($idCompeticao);
$tipoFormatoComp = isset($optionsCompStatus['tipocompeticao']) ? intval($optionsCompStatus['tipocompeticao']) : 0;

// Se a competição tem mata-mata (tipo 0, 1 ou 3, ou possui jogos com fase > 2), só finaliza quando a Final (fase 8) for simulada.
$stmtHasKnockout = $db->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND fase > 2 LIMIT 1");
$stmtHasKnockout->execute([':idComp' => $idCompeticao]);
$hasKnockout = (bool)$stmtHasKnockout->fetch();

$isFinalizada = false;
if ($hasKnockout || $tipoFormatoComp === 3) {
	$isFinalizada = ($finalSimulada > 0);
} elseif ($tipoFormatoComp === 4) {
	$stmtHasSplit = $db->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase = 2 AND grupo IN ('T', 'R') LIMIT 1");
	$stmtHasSplit->execute([':idComp' => $idCompeticao]);
	$hasSplitPhase2 = (bool)$stmtHasSplit->fetch();
	$isFinalizada = ($hasSplitPhase2 && $totalJogos > 0 && $jogosPendentes === 0 && $jogosSimulados > 0);
} else {
	$isFinalizada = ($totalJogos > 0 && $jogosPendentes === 0 && $jogosSimulados > 0);
}

if ($all_options != null) {
	$codigo_status_competicao = 0; // Em criação (opções não preenchidas)
} elseif ($times_inseridos < $total_times) {
	$codigo_status_competicao = 1; // Aguardando times
} elseif ($isFinalizada) {
	$codigo_status_competicao = 4; // Finalizada
} elseif ($jogosSimulados > 0) {
	$codigo_status_competicao = 3; // Em andamento (já teve jogos simulados)
} else {
	$codigo_status_competicao = 2; // Pronta para simular
}

$status_competicao = "";
$status_badge_class = "";

switch($codigo_status_competicao){
	case 0:
		$status_competicao = "Em criação";
		$status_badge_class = "status-em-criacao";
		break;
	case 1:
		$status_competicao = "Aguardando times";
		$status_badge_class = "status-aguardando-times";
		break;
	case 2:
		$status_competicao = "Pronta para simular";	
		$status_badge_class = "status-pronta-simular";
		break;
	case 3: 
		$status_competicao = "Em andamento";
		$status_badge_class = "status-em-andamento";
		break;
	case 4:
		$status_competicao = "Finalizada";
		$status_badge_class = "status-finalizada";
		break;
	default:
		$status_competicao = "Status não disponível";
		$status_badge_class = "status-default";
		break;
}

$page_title = "Tela principal - " . $nome_competicao . " " . $ano_competicao ;
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'competition_status_redesign';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

$tipo_competicao = intval($info['tipo'] ?? 0);
$is_nacional = ($tipo_competicao === 1);
$sede_nome = $info['sedeNome'] ?? '';
$sede_id_comp = intval($info['sedeId'] ?? 0);
$id_liga_vinculada = intval($info['id_liga'] ?? 0);
$nome_liga_vinculada = (string)($info['ligaNome'] ?? '');

// Calculate percentage for progress bar
$percentual_times = ($total_times > 0) ? min(100, round(($times_inseridos / $total_times) * 100)) : 0;
?>

<main class="status-container">
	<?php if (!empty($_SESSION['comp_flash_notice'])):
		$notice = $_SESSION['comp_flash_notice'];
		unset($_SESSION['comp_flash_notice']);
		$noticeTypeClass = (isset($notice['type']) && $notice['type'] === 'success') ? 'is-success' : 'is-warning';
		$noticeIcon = ($noticeTypeClass === 'is-success') ? 'check_circle' : 'warning';
	?>
		<div class="comp-flash-banner <?php echo $noticeTypeClass; ?>">
			<span class="material-symbols-outlined comp-flash-icon"><?php echo $noticeIcon; ?></span>
			<div class="comp-flash-content">
				<?php if (!empty($notice['title'])): ?>
					<strong class="comp-flash-title"><?php echo htmlspecialchars((string)$notice['title']); ?></strong>
				<?php endif; ?>
				<?php if (!empty($notice['message'])): ?>
					<p class="comp-flash-message"><?php echo htmlspecialchars((string)$notice['message']); ?></p>
				<?php endif; ?>
				<?php if (!empty($notice['skipped']) && is_array($notice['skipped'])): ?>
					<ul class="comp-flash-skipped-list">
						<?php foreach ($notice['skipped'] as $sk): ?>
							<li>
								<strong><?php echo htmlspecialchars((string)($sk['nome'] ?? 'Time')); ?>:</strong>
								<?php echo htmlspecialchars(implode('; ', (array)($sk['reasons'] ?? []))); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<button type="button" class="comp-flash-close" onclick="this.closest('.comp-flash-banner').remove()" aria-label="Fechar aviso">&times;</button>
		</div>
	<?php endif; ?>
	
	<!-- Hero Banner -->
	<section class="competition-hero">
		<div class="hero-main-info">
			<img class="hero-logo" src="/images/competicoes/<?php echo $logo_competicao; ?>" alt="Logo Competição" />
			<?php if(!empty($trofeu_competicao)): ?>
				<img class="hero-trophy" src="/images/trofeus/<?php echo htmlspecialchars($trofeu_competicao); ?>" alt="Troféu Competição" title="Troféu da Competição" style="height: 60px; max-width: 60px; object-fit: contain; filter: drop-shadow(0 4px 8px rgba(0,0,0,0.2));" />
			<?php endif; ?>
			<div class="hero-text-block">
				<h2 class="hero-title"><?php echo $nome_competicao . " " . $ano_competicao; ?></h2>
				<span class="hero-subtitle">
					<span class="material-symbols-outlined">emoji_events</span>
					Painel da Competição <?php if($is_nacional): ?>• <strong style="color: #0284c7;">Nacional (<?php echo htmlspecialchars($sede_nome); ?>)</strong><?php else: ?>• <span>Internacional</span><?php endif; ?>
					<?php if ($id_liga_vinculada > 0 && $nome_liga_vinculada !== ''): ?>
						• Liga: <a href="/ligas/leaguestatus.php?league=<?php echo $id_liga_vinculada; ?>" class="hero-league-link"><?php echo htmlspecialchars($nome_liga_vinculada, ENT_QUOTES, 'UTF-8'); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</div>
		
		<div class="hero-badge-container">
			<a href="exportar_excel.php?id=<?php echo $idCompeticao; ?>" class="btn-hero-export" title="Exportar dados da competição para Excel">
				<span class="material-symbols-outlined">download</span>
				<span>Exportar Excel</span>
			</a>
			<a href="exportar_notas.php?id=<?php echo $idCompeticao; ?>" class="btn-hero-export btn-hero-notas" title="Exportar notas (médias) dos jogadores para Excel">
				<span class="material-symbols-outlined">grade</span>
				<span>Exportar Notas</span>
			</a>

			<?php 
			$isDonoOrAdmin = false;
			$canDelete = false;
			$isAdmin = false;
			if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
				$userId = (int)($_SESSION['user_id'] ?? 0);
				$isAdmin = (isset($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1) || !empty($_SESSION['impersonated']);
				if ($isAdmin || $userId === (int)($info['dono'] ?? 0)) {
					$isDonoOrAdmin = true;
					// Usuário comum só pode excluir se não tiver jogos simulados; Admin pode excluir a qualquer momento
					if ($isAdmin || $jogosSimulados === 0) {
						$canDelete = true;
					}
				}
			}
			?>
			<?php if ($isDonoOrAdmin && $jogosSimulados > 0): ?>
				<a href="baixar_pacote_sumulas.php?id=<?php echo $idCompeticao; ?>" class="btn-hero-export btn-hero-sumulas" title="Baixar pacote (.zip) com todos os arquivos .hyl e .hyj da competição">
					<span class="material-symbols-outlined">folder_zip</span>
					<span>Baixar Súmulas (.zip)</span>
				</a>
			<?php endif; ?>
			<?php if ($isDonoOrAdmin && empty($_SESSION['emTestes'])): ?>
				<button type="button" id="btn-vincular-liga-comp" class="btn-hero-liga" title="Vincular ou alterar a liga associada a esta competição">
					<span class="material-symbols-outlined">link</span>
					<span><?php echo ($id_liga_vinculada > 0) ? 'Alterar Liga' : 'Vincular à Liga'; ?></span>
				</button>
			<?php endif; ?>
			<?php if ($canDelete): ?>
				<a href="javascript:void(0)" id="btn-excluir-competicao" class="btn-hero-delete" title="Excluir Competição">
					<span class="material-symbols-outlined">delete</span>
					<span>Excluir Competição</span>
				</a>
			<?php endif; ?>

			<?php if($federacao_nome != "" && $federacao_nome != "0"): ?>
				<img class="hero-federation-logo" src="/images/<?php echo strtolower($federacao_nome); ?>.png" alt="Federação" />
			<?php else: ?>
				<img class="hero-federation-logo" src="/images/confusalogo.png" alt="Federação" />
			<?php endif; ?>

			<?php if($sede_competicao == "flag.png"): ?>
				<span class="no-fixed-venue">Sem sede fixa</span>
			<?php else: ?>
				<img class="hero-country-flag" src="/images/bandeiras/<?php echo $sede_competicao; ?>" alt="Sede" />
			<?php endif; ?>
		</div>
	</section>

	<!-- Progress & Status Info Card -->
	<section class="status-progress-card">
		<div class="status-header-row">
			<div class="teams-count-text">
				<span class="material-symbols-outlined" style="color: #0284c7;">groups</span>
				<span>Times Inseridos:</span>
				<span><?php echo $times_inseridos; ?> / <?php echo $total_times; ?></span>
			</div>
			
			<span class="status-badge-pill <?php echo $status_badge_class; ?>">
				<?php echo $status_competicao; ?>
			</span>
		</div>
		
		<div class="progress-bar-container">
			<div class="progress-bar-fill" style="width: <?php echo $percentual_times; ?>%;"></div>
		</div>
	</section>

	<!-- Action Modules Grid -->
	<section class="redesign-grid">
		
		<!-- 1. Lista de Times -->
		<?php if($codigo_status_competicao != 0): ?>
			<a href="listatimes.php?id=<?php echo $idCompeticao; ?>" class="hub-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/listatimes.webp" alt="Lista de times" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Lista de Times</span>
						<span class="material-symbols-outlined hub-card-arrow">arrow_forward</span>
					</h3>
					<p class="hub-card-desc">Gerencie e veja a lista de times participantes desta competição.</p>
				</div>
			</a>
		<?php else: ?>
			<div class="hub-card disabled-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/listatimes.webp" alt="Lista de times" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Lista de Times</span>
						<span class="badge-status">Bloqueado</span>
					</h3>
					<p class="hub-card-desc">Disponível assim que as configurações da competição forem concluídas.</p>
				</div>
			</div>
		<?php endif; ?>

		<!-- 2. Opções -->
		<a href="opcoes.php?id=<?php echo $idCompeticao; ?>" class="hub-card">
			<div class="hub-card-hero-image">
				<img src="/images/competicoes/opcoes.webp" alt="Opções" />
			</div>
			<div class="hub-card-body">
				<h3 class="hub-card-title">
					<span>Configurações</span>
					<span class="material-symbols-outlined hub-card-arrow">arrow_forward</span>
				</h3>
				<p class="hub-card-desc">Ajuste os parâmetros, regras e definições básicas do torneio.</p>
			</div>
		</a>

		<!-- 3. Lista de Jogos -->
		<?php if($codigo_status_competicao != 0): ?>
			<a href="listajogos.php?id=<?php echo $idCompeticao; ?>" class="hub-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/listajogos.webp" alt="Lista de Jogos" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Tabela & Rodadas</span>
						<span class="material-symbols-outlined hub-card-arrow">arrow_forward</span>
					</h3>
					<p class="hub-card-desc">Acompanhe os confrontos, simulações de partidas e o andamento dos jogos.</p>
				</div>
			</a>
		<?php else: ?>
			<div class="hub-card disabled-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/listajogos.webp" alt="Lista de Jogos" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Tabela & Rodadas</span>
						<span class="badge-status">Bloqueado</span>
					</h3>
					<p class="hub-card-desc">Disponível assim que as configurações da competição forem concluídas.</p>
				</div>
			</div>
		<?php endif; ?>

		<!-- 4. Estatísticas -->
		<?php if($codigo_status_competicao != 0): ?>
			<a href="estatisticas.php?id=<?php echo $idCompeticao; ?>" class="hub-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/estatisticas.webp" alt="Estatísticas" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Estatísticas</span>
						<span class="material-symbols-outlined hub-card-arrow">arrow_forward</span>
					</h3>
					<p class="hub-card-desc">Veja artilharia, cartões, melhores elencos e desempenho geral.</p>
				</div>
			</a>
		<?php else: ?>
			<div class="hub-card disabled-card">
				<div class="hub-card-hero-image">
					<img src="/images/competicoes/estatisticas.webp" alt="Estatísticas" />
				</div>
				<div class="hub-card-body">
					<h3 class="hub-card-title">
						<span>Estatísticas</span>
						<span class="badge-status">Bloqueado</span>
					</h3>
					<p class="hub-card-desc">Disponível assim que as configurações da competição forem concluídas.</p>
				</div>
			</div>
		<?php endif; ?>

	</section>

	<div style="margin-top: 30px; text-align: center;">
		<a href="index.php" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;" onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
			← Voltar para Índice de Competições
		</a>
	</div>

</main>

<?php if ($isDonoOrAdmin && empty($_SESSION['emTestes'])): ?>
<div id="modal-vincular-liga-comp" class="comp-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="modal-liga-comp-titulo">
	<div class="comp-modal-dialog">
		<div class="comp-modal-header">
			<h3 id="modal-liga-comp-titulo">
				<span class="material-symbols-outlined">link</span>
				Vincular Competição a uma Liga
			</h3>
			<button type="button" class="comp-modal-close" id="btn-fechar-modal-liga-comp" aria-label="Fechar">&times;</button>
		</div>
		<div class="comp-modal-body">
			<p class="comp-modal-desc">Escolha a liga à qual esta temporada pertence para exibi-la diretamente na página da liga.</p>
			<label for="select-liga-comp" class="comp-modal-label">Liga vinculada</label>
			<select id="select-liga-comp" class="comp-modal-select">
				<option value="0">Carregando ligas...</option>
			</select>
		</div>
		<div class="comp-modal-footer">
			<button type="button" class="comp-modal-btn-cancel" id="btn-cancelar-modal-liga-comp">Cancelar</button>
			<button type="button" class="comp-modal-btn-save" id="btn-salvar-liga-comp">
				<span class="material-symbols-outlined">check</span>
				<span>Salvar</span>
			</button>
		</div>
	</div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
	var btnExcluir = document.getElementById('btn-excluir-competicao');
	if (btnExcluir) {
		btnExcluir.addEventListener('click', function() {
			var nomeComp = <?php echo json_encode($nome_competicao . ' ' . $ano_competicao); ?>;
			var temSimulados = <?php echo ($jogosSimulados > 0) ? 'true' : 'false'; ?>;
			var confirmMsg = temSimulados
				? 'ATENÇÃO (ADMIN): A competição "' + nomeComp + '" já possui jogos simulados!\n\nDeseja realmente excluir esta competição e TODOS os seus confrontos simulados e agendados permanentemente?\n(Esta ação apagará tabelas, estatísticas, suspensões e registros do simulador interno).'
				: 'Tem certeza de que deseja excluir a competição "' + nomeComp + '"?\nEsta ação apagará todas as configurações e confrontos agendados permanentemente.';
			if (confirm(confirmMsg)) {
				$.ajax({
					url: 'excluir_competicao.php',
					type: 'POST',
					dataType: 'json',
					data: { id: <?php echo (int)$idCompeticao; ?> }
				}).done(function(data) {
					if (data.success) {
						alert('Competição excluída com sucesso!');
						window.location.href = 'index.php';
					} else {
						alert('Não foi possível excluir a competição: ' + (data.error || 'Erro desconhecido.'));
					}
				}).fail(function(jqXHR, textStatus, errorThrown) {
					alert('Erro na requisição ao excluir competição: ' + errorThrown);
				});
			}
		});
	}
	var btnVincularLiga = document.getElementById('btn-vincular-liga-comp');
	var modalLiga = document.getElementById('modal-vincular-liga-comp');
	if (btnVincularLiga && modalLiga) {
		var selectLiga = document.getElementById('select-liga-comp');
		var btnFechar = document.getElementById('btn-fechar-modal-liga-comp');
		var btnCancelar = document.getElementById('btn-cancelar-modal-liga-comp');
		var btnSalvar = document.getElementById('btn-salvar-liga-comp');
		var currentLinkedLiga = <?php echo (int)$id_liga_vinculada; ?>;
		var preferPais = <?php echo (int)$sede_id_comp; ?>;
		var ligasLoaded = false;

		function fecharModalLiga() {
			modalLiga.style.display = 'none';
		}

		btnVincularLiga.addEventListener('click', function() {
			modalLiga.style.display = 'flex';
			if (!ligasLoaded) {
				$.ajax({
					url: '/competicoes/vincular_liga.php',
					type: 'GET',
					dataType: 'json',
					data: { action: 'ligas_pais', all_user: 1, prefer_pais: preferPais }
				}).done(function(res) {
					selectLiga.innerHTML = '';
					var optNone = document.createElement('option');
					optNone.value = '0';
					optNone.textContent = 'Nenhuma (desvincular)';
					selectLiga.appendChild(optNone);

					if (res && res.success && Array.isArray(res.ligas)) {
						var groups = {};
						res.ligas.forEach(function(l) {
							var pNome = l.paisNome || 'Outras Ligas';
							if (!groups[pNome]) {
								groups[pNome] = document.createElement('optgroup');
								groups[pNome].label = pNome;
								selectLiga.appendChild(groups[pNome]);
							}
							var opt = document.createElement('option');
							opt.value = String(parseInt(l.id, 10));
							var sexoLabel = (parseInt(l.sexo, 10) === 1) ? 'F' : 'M';
							var tierLabel = l.tier ? (' • Tier ' + l.tier) : '';
							opt.textContent = l.nome + ' (' + sexoLabel + ')' + tierLabel;
							groups[pNome].appendChild(opt);
						});
					}
					selectLiga.value = String(currentLinkedLiga);
					ligasLoaded = true;
				}).fail(function() {
					selectLiga.innerHTML = '<option value="0">Erro ao carregar ligas</option>';
				});
			}
		});

		if (btnFechar) btnFechar.addEventListener('click', fecharModalLiga);
		if (btnCancelar) btnCancelar.addEventListener('click', fecharModalLiga);
		modalLiga.addEventListener('click', function(e) {
			if (e.target === modalLiga) fecharModalLiga();
		});

		if (btnSalvar) {
			btnSalvar.addEventListener('click', function() {
				btnSalvar.disabled = true;
				$.ajax({
					url: '/competicoes/vincular_liga.php',
					type: 'POST',
					dataType: 'json',
					data: {
						id_competicao: <?php echo (int)$idCompeticao; ?>,
						id_liga: parseInt(selectLiga.value, 10) || 0
					}
				}).done(function(res) {
					if (res && res.success) {
						location.reload();
					} else {
						alert((res && res.error) || 'Não foi possível salvar o vínculo com a liga.');
						btnSalvar.disabled = false;
					}
				}).fail(function() {
					alert('Erro de comunicação ao salvar vínculo com a liga.');
					btnSalvar.disabled = false;
				});
			});
		}
	}
});
</script>

<?php
include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");
?>
