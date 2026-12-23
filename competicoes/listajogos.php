<?php

// ini_set( 'display_errors', true );
// error_reporting( E_ALL );
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

	$idCompeticao = isset($_GET['id']) ? $_GET['id'] : 0;

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Lista de Jogos - ".($_SESSION['nomereal'] ?? '');
$css_filename = "home_redesign";
$aux_css = "lista_jogos_redesign";
$css_login = 'login';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
	
	include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/config/sqliteDatabase.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/clube_historico.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/arbitros.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/estadio.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");

	$database = new Database();
	$db = $database->getConnection();
	
	$compDatabase = new SQLiteDatabase();
	$compDatabase->fileName = $_SERVER['DOCUMENT_ROOT']."/competicoes/databases/".$idCompeticao."-database.db3";
	$cdb = $compDatabase->getConnection();
	
	$usuario = new Usuario($db);
	$time = new Time($cdb);
	$arbitro = new TrioArbitragem($cdb);
	$estadio = new Estadio($cdb);
	$jogador = new Jogador($db);
	$pais = new Pais($db);
	$competicao = new Competicao_clube($db);
	
	$options = $competicao->getOptions($idCompeticao);
	require_once $_SERVER['DOCUMENT_ROOT'] . "/competicoes/calendario_helper.php";
	$datasRodadasCfg = normalizarDatasRodadas(isset($options['datas_rodadas']) ? $options['datas_rodadas'] : null);
	$usaDatasPersonalizadas = ($datasRodadasCfg['modo'] === 'personalizado');
	$qtdDatasDefinidas = count($datasRodadasCfg['rodadas']) + count($datasRodadasCfg['fases']);
	$datasBloqueadasCfg = isset($datasRodadasCfg['bloqueios']) ? $datasRodadasCfg['bloqueios'] : [];
	$qtdBloqueios = count($datasBloqueadasCfg);
	$compInfo = $competicao->readInfo($idCompeticao);
	$donoCompeticao = isset($compInfo['dono']) ? (int)$compInfo['dono'] : 0;
	$tipoCompeticao = isset($options['tipocompeticao']) ? (int)$options['tipocompeticao'] : 0;
	$numTeamsComp = isset($options['numero_times']) ? (int)$options['numero_times'] : 0;
	$statusAvancoDinamico = $competicao->obterStatusAvancoDinamico($idCompeticao);
	$podeAvancarManual = ((isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1) || (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $donoCompeticao)) && !($_SESSION['emTestes'] ?? false);

	$competicao->sincronizarSlotsJogos($idCompeticao);

	// Carregar vagas / slots para identificação de BYEs e resolução de nomes
	$assignedSlotTeams = [];
	$timesInscritos = [];
	$stmtTimesSlots = $competicao->carregarListaTimes($idCompeticao);
	while ($rSlot = $stmtTimesSlots->fetch(PDO::FETCH_ASSOC)) {
		$cod = intval($rSlot['codigo_time']);
		$sRaw = trim($rSlot['slot'] ?? '');
		$cIdTeam = 0;
		if (!empty($rSlot['id_time_portal']) && intval($rSlot['id_time_portal']) > 0) {
			$cIdTeam = intval($rSlot['id_time_portal']);
		} else if ($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1') {
			$cIdTeam = -1 * abs($cod);
		} else if ($cdb) {
			$stC = $cdb->prepare("SELECT ID FROM clube WHERE ID = :negId OR ID = :posId LIMIT 1");
			$negId = -1 * abs($cod);
			$posId = abs($cod);
			$stC->execute([':negId' => $negId, ':posId' => $posId]);
			if ($stC->fetch()) {
				$cIdTeam = -1 * abs($cod);
			}
		}
		if ($cIdTeam != 0) {
			$timesInscritos[] = [
				'id' => $cIdTeam,
				'codigo' => $cod,
				'slot' => $sRaw
			];
		}
		if ($cIdTeam != 0 && $sRaw !== '') {
			$assignedSlotTeams[$sRaw] = $cIdTeam;
			$sWithout = preg_replace('/^Slot\s+/i', '', $sRaw);
			$assignedSlotTeams[$sWithout] = $cIdTeam;
			$assignedSlotTeams['Slot ' . $sWithout] = $cIdTeam;
			if (preg_match('/^([A-Z])\s*(\d+)$/i', $sWithout, $mG)) {
				$gL = strtoupper($mG[1]);
				$sN = intval($mG[2]);
				$assignedSlotTeams[$gL . $sN] = $cIdTeam;
				$assignedSlotTeams[$gL . ' ' . $sN] = $cIdTeam;
				$assignedSlotTeams[$gL . '-' . $sN] = $cIdTeam;
			} else {
				$assignedSlotTeams['Slot ' . $cod] = $cIdTeam;
			}
		}
	}

	// query caixa de seleção países desse dono
	$stmtPais = $pais->read();
	$listaPaises = array();
	while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
		extract($row_pais);
		$addArray = array($id, $sigla);
		$listaPaises[] = $addArray;
	}
	
		// query caixa de seleção de posições
	$stmt = $competicao->lerFases();
	$listaFases = array();
	while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
		extract($row);
		$addArray = array($id, $nome);
		$listaFases[] = $addArray;
	}
	
	// 1. Carregar mapa geral de nomes de clubes (SQLite local e MariaDB)
	$todosClubesMap = array();
	if($cdb){
		try {
			$stmtSqlite = $cdb->query("SELECT ID, Nome FROM clube");
			if($stmtSqlite){
				while ($row = $stmtSqlite->fetch(PDO::FETCH_ASSOC)){
					$cId = (int)($row['ID'] ?? ($row['id'] ?? 0));
					$cNome = trim(html_entity_decode(html_entity_decode(stripslashes($row['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
					if($cId != 0 && $cNome !== ''){
						$todosClubesMap[$cId] = $cNome;
					}
				}
			}
		} catch (\Throwable $e) {}
	}
	try {
		$stmtMaria = $db->query("SELECT id, nome FROM clube");
		if($stmtMaria){
			$compPortalIds = [];
			if (!empty($timesInscritos)) {
				foreach ($timesInscritos as $tIns) {
					$tPortalId = (int)($tIns['id'] ?? 0);
					if ($tPortalId > 0) {
						$compPortalIds[$tPortalId] = $tPortalId;
					}
				}
			}
			$histMapLista = [];
			$compRefDate = '';
			if (!empty($compPortalIds)) {
				$clubeHistLista = new ClubeHistorico($db);
				$compRefDate = !empty($options['data_inicial']) ? substr((string)$options['data_inicial'], 0, 10) : (!empty($compInfo['ano']) ? ((int)$compInfo['ano'] . '-06-01') : date('Y-m-d'));
				$histMapLista = $clubeHistLista->carregarMapaPorClubes(array_values($compPortalIds));
			}
			while ($rowM = $stmtMaria->fetch(PDO::FETCH_ASSOC)){
				$mId = (int)($rowM['id'] ?? 0);
				$mNome = trim(html_entity_decode(html_entity_decode(stripslashes($rowM['nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				if($mId > 0 && $mNome !== ''){
					if (!empty($histMapLista[$mId])) {
						$resHist = ClubeHistorico::resolverNoMapa($histMapLista, $mId, $compRefDate, $mNome);
						if (!isset($todosClubesMap[$mId]) || !empty($resHist['is_historico'])) {
							$todosClubesMap[$mId] = $resHist['nome'];
						}
					} elseif (!isset($todosClubesMap[$mId])) {
						$todosClubesMap[$mId] = $mNome;
					}
				}
			}
		}
	} catch (\Throwable $e) {}

	// 2. Montar $listaTimes RESTRITA ESTRITAMENTE aos times desta competição (vagas / times confirmados)
	$listaTimes = array();
	$timesJaAdicionados = array();

	// A) Adicionar times inscritos/confirmados em competicao_times
	if (!empty($timesInscritos)) {
		foreach ($timesInscritos as $tIns) {
			$tId = (int)$tIns['id'];
			if ($tId != 0 && !isset($timesJaAdicionados[$tId])) {
				$tNome = $todosClubesMap[$tId] ?? (!empty($tIns['slot']) ? $tIns['slot'] : ("Time " . $tIns['codigo']));
				$listaTimes[] = array($tId, $tNome);
				$timesJaAdicionados[$tId] = $tNome;
			}
		}
	}

	// B) Adicionar clubes do SQLite da própria competição se não estiverem na lista
	if ($cdb) {
		try {
			$stmtSqliteComp = $cdb->query("SELECT ID, Nome FROM clube");
			if ($stmtSqliteComp) {
				while ($rowC = $stmtSqliteComp->fetch(PDO::FETCH_ASSOC)) {
					$cId = (int)($rowC['ID'] ?? ($rowC['id'] ?? 0));
					$cNome = trim(html_entity_decode(html_entity_decode(stripslashes($rowC['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
					if ($cId != 0 && !isset($timesJaAdicionados[$cId]) && $cNome !== '') {
						$listaTimes[] = array($cId, $cNome);
						$timesJaAdicionados[$cId] = $cNome;
					}
				}
			}
		} catch (\Throwable $e) {}
	}

	// Ordenar alfabeticamente pelo nome do clube para facilitar a seleção
	usort($listaTimes, function($a, $b) {
		return strcasecmp($a[1], $b[1]);
	});

	// Detectar grupos da competição para gerar opções de placeholders (A1, A2, etc.)
	$gruposDisponiveis = [];
	try {
		$stG = $db->prepare("SELECT DISTINCT grupo FROM jogos_clube WHERE competicao_id = :idComp AND fase = 2 AND grupo IS NOT NULL AND grupo != '' ORDER BY grupo ASC");
		$stG->execute([':idComp' => $idCompeticao]);
		while ($rG = $stG->fetch(PDO::FETCH_ASSOC)) {
			$gUpper = strtoupper(trim($rG['grupo']));
			if ($gUpper !== '' && !in_array($gUpper, $gruposDisponiveis)) {
				$gruposDisponiveis[] = $gUpper;
			}
		}
	} catch (\Throwable $e) {}

	if (empty($gruposDisponiveis) && isset($options['num_grupos']) && intval($options['num_grupos']) > 0) {
		$nGrp = intval($options['num_grupos']);
		for ($gi = 0; $gi < $nGrp; $gi++) {
			$gruposDisponiveis[] = chr(65 + $gi);
		}
	}

	//query lista árbitros
	$stmt = $arbitro->carregarListaArbitrosSqlite();
	$listaArbitros = array();
	while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
		extract($row);
		$addArray = array($ID, $Arbitro, $Auxiliar1, $Auxiliar2, $Estilo);
		$listaArbitros[] = $addArray;
	}
	
	//query lista estádios
	$stmt = $estadio->carregarListaEstadiosSqlite();
	$listaEstadios = array();
	$estadiosIdsPresentes = array();
	while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
		extract($row);
		$addArray = array($ID, $Nome);
		$listaEstadios[] = $addArray;
		$estadiosIdsPresentes[(int)$ID] = true;
	}

	// Garantir que estádios já vinculados a jogos no MariaDB também apareçam na lista
	try {
		$stmtEstJogos = $db->prepare("SELECT DISTINCT e.ID, e.Nome
		                              FROM jogos_clube j
		                              INNER JOIN estadio e ON e.ID = j.estadio_id
		                              WHERE j.competicao_id = :idComp AND j.simulador_interno = 1 AND j.estadio_id > 0");
		$stmtEstJogos->bindValue(':idComp', (int)$idCompeticao, PDO::PARAM_INT);
		$stmtEstJogos->execute();
		while ($rEstJ = $stmtEstJogos->fetch(PDO::FETCH_ASSOC)) {
			$eIdJ = (int)$rEstJ['ID'];
			if (!isset($estadiosIdsPresentes[$eIdJ])) {
				$listaEstadios[] = array($eIdJ, html_entity_decode((string)$rEstJ['Nome'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				$estadiosIdsPresentes[$eIdJ] = true;
			}
		}
	} catch (\Throwable $e) {}

	// query lista de competições para espelhamento (Apertura / Clausura)
	$listaOutrasCompeticoes = [];
	try {
		$stmtOutras = $db->prepare("SELECT id, nome, ano FROM competicao_lista WHERE id != :id ORDER BY ano DESC, nome ASC");
		$stmtOutras->bindParam(':id', $idCompeticao, PDO::PARAM_INT);
		$stmtOutras->execute();
		while ($rOutra = $stmtOutras->fetch(PDO::FETCH_ASSOC)) {
			$listaOutrasCompeticoes[] = [
				'id' => (int)$rOutra['id'],
				'nome' => $rOutra['nome'] . " " . $rOutra['ano']
			];
		}
	} catch (\Throwable $e) {}
	
	echo '<div class="bg"></div><div class="bg bg2"></div><div class="bg bg3"></div>';
?>

<style>
#toolbar {
  display: flex !important;
  gap: 10px !important;
  align-items: center !important;
  height: 100% !important;
  margin: 0 !important;
  padding: 0 !important;
}

#gerar_tabela, #exportar_excel, #exportar_notas, #importar_excel, #baixar_sumulas_pack {
  border: none !important;
  color: #ffffff !important;
  border-radius: 8px !important;
  padding: 6px 14px !important;
  font-weight: 600 !important;
  font-family: 'Outfit', sans-serif !important;
  display: inline-flex !important;
  align-items: center !important;
  gap: 6px !important;
  transition: all 0.2s ease !important;
  margin: 0 !important;
  cursor: pointer !important;
  height: 32px !important;
  box-sizing: border-box !important;
  line-height: 1 !important;
}

/* Estilo do Ícone (tamanho padrão idêntico ao criar competição) */
#toolbar > div span.material-symbols-outlined {
  padding-left: 0 !important;
  font-size: 1.15rem !important;
  display: inline-block !important;
  vertical-align: middle !important;
}

/* Estilo do Texto (tamanho padrão de botão para manter harmonia) */
#toolbar > div span.btn-text {
  font-size: 0.85rem !important;
  font-family: 'Outfit', sans-serif !important;
  font-weight: 600 !important;
  display: inline-block !important;
  vertical-align: middle !important;
}

#gerar_tabela {
  background: #0284c7 !important;
  box-shadow: 0 2px 8px rgba(2, 132, 199, 0.25) !important;
}
#gerar_tabela:hover {
  background: #0369a1 !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35) !important;
}

#exportar_excel {
  background: #16a34a !important;
  box-shadow: 0 2px 8px rgba(22, 163, 74, 0.25) !important;
}
#exportar_excel:hover {
  background: #15803d !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 4px 12px rgba(22, 163, 74, 0.35) !important;
}

#exportar_notas {
  background: #0284c7 !important;
  box-shadow: 0 2px 8px rgba(2, 132, 199, 0.25) !important;
}
#exportar_notas:hover {
  background: #0369a1 !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35) !important;
}

#importar_excel {
  background: #0d9488 !important;
  box-shadow: 0 2px 8px rgba(13, 148, 136, 0.25) !important;
}
#importar_excel:hover {
  background: #0f766e !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 4px 12px rgba(13, 148, 136, 0.35) !important;
}

#baixar_sumulas_pack {
  background: #0284c7 !important;
  box-shadow: 0 2px 8px rgba(2, 132, 199, 0.25) !important;
}
#baixar_sumulas_pack:hover {
  background: #0369a1 !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35) !important;
}

.btn-file-dl {
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  padding: 3px 6px !important;
  font-size: 0.70rem !important;
  font-weight: 700 !important;
  font-family: 'Outfit', sans-serif !important;
  text-decoration: none !important;
  border-radius: 5px !important;
  line-height: 1 !important;
  transition: all 0.15s ease !important;
  width: auto !important;
  max-width: fit-content !important;
  flex-shrink: 0 !important;
  cursor: pointer !important;
  box-sizing: border-box !important;
}

.btn-hyl-dl {
  background: rgba(2, 132, 199, 0.12) !important;
  color: #0284c7 !important;
  border: 1px solid rgba(2, 132, 199, 0.35) !important;
}
.btn-hyl-dl:hover {
  background: #0284c7 !important;
  color: #ffffff !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 2px 6px rgba(2, 132, 199, 0.25) !important;
}

.btn-hyj-dl {
  background: rgba(13, 148, 136, 0.12) !important;
  color: #0f766e !important;
  border: 1px solid rgba(13, 148, 136, 0.35) !important;
}
.btn-hyj-dl:hover {
  background: #0d9488 !important;
  color: #ffffff !important;
  transform: translateY(-1px) !important;
  box-shadow: 0 2px 6px rgba(13, 148, 136, 0.25) !important;
}

/* Responsividade: oculta o texto dos botões em telas menores que 1500px para nunca sobrepor o login */
@media (max-width: 1500px) {
  #toolbar > div span.btn-text {
    display: none !important;
  }
  #toolbar > div {
    padding: 6px 10px !important;
    width: 32px !important;
    justify-content: center !important;
  }
}
</style>

<script>

$(document).ready(function($){

	var loadingInterval;
	function showLoading(isSimulation) {
		if (isSimulation) {
			$('#loading-step').show();
			$('#loading-bar-container').show();
			$('#loading-title').text("Simulando Partida");
			startLoadingProgress();
		} else {
			$('#loading-step').hide();
			$('#loading-bar-container').hide();
			$('#loading-title').text("Carregando Dados");
		}
		$('#loading').css('display', 'flex').hide().fadeIn(200);
	}
	
	function hideLoading() {
		clearInterval(loadingInterval);
		$('#loading-bar').css('width', '100%');
		setTimeout(function() {
			$('#loading').fadeOut(200);
		}, 200);
	}
	
	function startLoadingProgress() {
		var steps = [
			{ time: 0, text: "Preparando conexão com o banco de dados...", progress: 15 },
			{ time: 1000, text: "Carregando elencos e táticas das equipes...", progress: 30 },
			{ time: 2200, text: "Verificando departamento médico e suspensões...", progress: 45 },
			{ time: 3500, text: "Inicializando o motor de simulação Hexacolor...", progress: 65 },
			{ time: 5500, text: "Processando lances, gols e cartões em tempo real...", progress: 80 },
			{ time: 7000, text: "Finalizando simulação e consolidando a súmula...", progress: 95 }
		];
		
		var stepIndex = 0;
		$('#loading-step').text(steps[0].text);
		$('#loading-bar').css('width', steps[0].progress + '%');
		
		clearInterval(loadingInterval);
		loadingInterval = setInterval(function() {
			stepIndex++;
			if (stepIndex < steps.length) {
				$('#loading-step').text(steps[stepIndex].text);
				$('#loading-bar').css('width', steps[stepIndex].progress + '%');
			} else {
				clearInterval(loadingInterval);
			}
		}, 1200);
	}

	 var listaTimes =  <?php echo json_encode($listaTimes); ?>;
	 var listaFases =  <?php echo json_encode($listaFases); ?>;
	 var listaArbitros =  <?php echo json_encode($listaArbitros); ?>;
	 var listaEstadios =  <?php echo json_encode($listaEstadios); ?>;
	 var assignedSlotTeams = <?php echo json_encode($assignedSlotTeams); ?>;
	 var timesInscritos = <?php echo json_encode($timesInscritos); ?>;
	 var gruposDisponiveis = <?php echo json_encode($gruposDisponiveis); ?>;
	 var tipoCompeticao = <?php echo (int)$tipoCompeticao; ?>;
	 var numTeamsComp = <?php echo (int)$numTeamsComp; ?>;
	 var tipoPreliminar = <?php echo isset($options['tipo_preliminar']) ? (int)$options['tipo_preliminar'] : 1; ?>;
	 var finalUnica = <?php echo isset($options['finalunica']) ? (int)$options['finalunica'] : 0; ?>;
	 var turnosPontosCorridos = <?php echo isset($options['turnos_pontos_corridos']) ? (int)$options['turnos_pontos_corridos'] : 1; ?>;
	 var datasBloqueadasComp = <?php echo json_encode($datasBloqueadasCfg); ?>;

	 var codigo_competicao = '<?php echo $idCompeticao ?>';
	 var currentYearMin = '<?php echo date('Y'); ?>-01-01';
	 var localData = [];
	 var currentPage = 1;
	 var logged ='<?php echo (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true) ? "true" : "false"; ?>';
	 var admin ='<?php echo ((isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1) || (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $donoCompeticao)) ? "true" : "false"; ?>';
	 var is_admin_user ='<?php echo (isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1) ? "true" : "false"; ?>';
	 var user_id ='<?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0; ?>';
	 
	$('body').append('<input type="file" id="excel_file_input" style="display:none;" accept=".xls,.xlsx"/>');
	 
	let btnHtml = '<div id="gerar_tabela"><span class="material-symbols-outlined">grid_view</span><span class="btn-text">Gerar Tabela</span></div>';
	btnHtml += '<div id="exportar_excel"><span class="material-symbols-outlined">download</span><span class="btn-text">Exportar Excel</span></div>';
	btnHtml += '<div id="exportar_notas" title="Exportar notas (médias) dos jogadores para Excel"><span class="material-symbols-outlined">grade</span><span class="btn-text">Exportar Notas</span></div>';
	btnHtml += '<div id="importar_excel"><span class="material-symbols-outlined">upload</span><span class="btn-text">Importar Excel</span></div>';
	if (admin == "true") {
		btnHtml += '<div id="remarcar_data_lote" title="Remarcar todos os jogos de uma data em lote"><span class="material-symbols-outlined">edit_calendar</span><span class="btn-text">Remarcar Data</span></div>';
		btnHtml += '<div id="baixar_sumulas_pack" title="Baixar pacote (.zip) com as súmulas (.hyl e .hyj)"><span class="material-symbols-outlined">folder_zip</span><span class="btn-text">Baixar Súmulas</span></div>';
	}
	$("#toolbar").html(btnHtml);

	$(document).on('click', '#baixar_sumulas_pack', function(){
		window.location.href = 'baixar_pacote_sumulas.php?id=' + codigo_competicao;
	});

	function isDateBlockedLote(ymd) {
		if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return false;
		if (!Array.isArray(datasBloqueadasComp)) return false;
		for (let i = 0; i < datasBloqueadasComp.length; i++) {
			let b = datasBloqueadasComp[i];
			if (!b || !b.inicio) continue;
			let fim = b.fim || b.inicio;
			if (ymd >= b.inicio && ymd <= fim) return true;
		}
		return false;
	}

	function parseLoteYmdUtc(ymd) {
		if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
		let p = ymd.split('-');
		let dt = new Date(Date.UTC(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10)));
		return isNaN(dt.getTime()) ? null : dt;
	}

	function formatBrDateWithWeekday(ymd) {
		let dt = parseLoteYmdUtc(ymd);
		if (!dt) return ymd || '';
		const dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
		let p = ymd.split('-');
		return p[2] + '/' + p[1] + '/' + p[0] + ' (' + dias[dt.getUTCDay()] + ')';
	}

	function addDaysLoteYmd(ymd, days) {
		let dt = parseLoteYmdUtc(ymd);
		if (!dt) return '';
		dt.setUTCDate(dt.getUTCDate() + days);
		let y = dt.getUTCFullYear();
		let m = String(dt.getUTCMonth() + 1).padStart(2, '0');
		let d = String(dt.getUTCDate()).padStart(2, '0');
		return y + '-' + m + '-' + d;
	}

	function diffDaysLoteYmd(a, b) {
		let dtA = parseLoteYmdUtc(a);
		let dtB = parseLoteYmdUtc(b);
		if (!dtA || !dtB) return 0;
		return Math.round((dtB.getTime() - dtA.getTime()) / 86400000);
	}

	function getPendingDateStatsLote() {
		let counts = {};
		if (Array.isArray(localData)) {
			localData.forEach(function(m){
				if (!m || m.is_bye) return;
				if (parseInt(m.status, 10) !== 0) return;
				let raw = m.data ? String(m.data).trim() : '';
				let ymd = raw.substring(0, 10);
				if (/^\d{4}-\d{2}-\d{2}$/.test(ymd)) {
					counts[ymd] = (counts[ymd] || 0) + 1;
				}
			});
		}
		return counts;
	}

	function updateLotePreview() {
		let $box = $('#lote_preview_box');
		let origem = $('#lote_data_origem').val() || '';
		let nova = $('#lote_nova_data').val() || '';
		let cascata = $('#lote_deslocar_posteriores').is(':checked');
		let novoHor = ($('#lote_novo_horario').val() || '').trim();
		let counts = getPendingDateStatsLote();

		if (!origem) {
			$box.html('Selecione uma data de origem.');
			return;
		}

		let directMatches = counts[origem] || 0;
		let totalMatches = 0;
		let posteriorDates = 0;
		Object.keys(counts).forEach(function(d){
			if (d === origem) {
				totalMatches += counts[d];
			} else if (cascata && d > origem) {
				totalMatches += counts[d];
				posteriorDates++;
			}
		});

		let delta = nova ? diffDaysLoteYmd(origem, nova) : 0;
		let deltaText = delta === 0
			? 'mesma data'
			: ((delta > 0 ? '+' : '') + delta + ' dia(s)');

		let html = '<strong>' + totalMatches + ' jogo(s) pendente(s)</strong> serão remarcados';
		if (cascata) {
			html += ' (' + directMatches + ' na data selecionada + ' + (totalMatches - directMatches) + ' em ' + posteriorDates + ' data(s) posterior(es), deslocamento de <strong>' + deltaText + '</strong>).';
		} else {
			html += ' da data <strong>' + formatBrDateWithWeekday(origem) + '</strong> para <strong>' + (nova ? formatBrDateWithWeekday(nova) : '--') + '</strong> (' + deltaText + ').';
		}
		if (novoHor) {
			html += ' Horário será alterado para <strong>' + novoHor + '</strong>.';
		} else {
			html += ' Horários originais preservados.';
		}

		if (nova && isDateBlockedLote(nova)) {
			html += '<div class="lote-preview-warn"><span class="material-symbols-outlined" style="font-size:1rem;">warning</span> Atenção: a nova data escolhida cai em um período bloqueado/feriado configurado nas Opções.</div>';
		}

		$box.html(html);
	}

	$(document).on('click', '#remarcar_data_lote', function(){
		let counts = getPendingDateStatsLote();
		let dates = Object.keys(counts).sort();
		if (dates.length === 0) {
			alert('Não há jogos pendentes agendados para remarcar.');
			return;
		}

		let $sel = $('#lote_data_origem');
		$sel.empty();
		let firstBlockedDate = '';
		dates.forEach(function(d){
			let blocked = isDateBlockedLote(d);
			if (blocked && !firstBlockedDate) {
				firstBlockedDate = d;
			}
			let label = formatBrDateWithWeekday(d) + ' — ' + counts[d] + ' jogo(s)' + (blocked ? ' [Feriado/Bloqueada]' : '');
			$sel.append($('<option></option>').val(d).text(label));
		});

		let initialDate = firstBlockedDate || dates[0];
		$sel.val(initialDate);
		$('#lote_nova_data').val(initialDate);
		$('#lote_novo_horario').val('');
		$('#lote_deslocar_posteriores').prop('checked', false);

		if (Array.isArray(datasBloqueadasComp) && datasBloqueadasComp.length > 0) {
			$('#wrapper_lote_pular_bloqueios').show();
			$('#lote_pular_bloqueios').prop('checked', true);
		} else {
			$('#wrapper_lote_pular_bloqueios').hide();
		}

		updateLotePreview();
		$('#modalRemarcarData').css('display', 'flex').hide().fadeIn(200);
	});

	$(document).on('click', '#btn-fechar-modal-remarcar, #btn-cancelar-remarcar', function(){
		$('#modalRemarcarData').fadeOut(200);
	});

	$(document).on('change', '#lote_data_origem', function(){
		let d = $(this).val();
		if (d) {
			$('#lote_nova_data').val(d);
		}
		updateLotePreview();
	});

	$(document).on('change input', '#lote_nova_data, #lote_deslocar_posteriores, #lote_pular_bloqueios, #lote_novo_horario', function(){
		updateLotePreview();
	});

	$(document).on('click', '.lote-shift-btn', function(){
		let days = parseInt($(this).attr('data-days'), 10);
		if (isNaN(days) || days === 0) return;
		let base = $('#lote_nova_data').val() || $('#lote_data_origem').val();
		if (!base) return;
		let shifted = addDaysLoteYmd(base, days);
		if (shifted) {
			$('#lote_nova_data').val(shifted);
			updateLotePreview();
		}
	});

	$(document).on('click', '#btn-confirmar-remarcar-lote', function(){
		let dataOrigem = $('#lote_data_origem').val() || '';
		let novaData = $('#lote_nova_data').val() || '';
		let cascata = $('#lote_deslocar_posteriores').is(':checked') ? 1 : 0;
		let pularBloqueios = $('#lote_pular_bloqueios').is(':checked') ? 1 : 0;
		let novoHorario = ($('#lote_novo_horario').val() || '').trim();

		if (!dataOrigem || !novaData) {
			alert('Selecione a data original e informe a nova data.');
			return;
		}
		if (dataOrigem === novaData && novoHorario === '') {
			alert('Informe uma nova data diferente da data original ou um novo horário.');
			return;
		}

		let summaryText = $('#lote_preview_box').text().trim();
		if (!confirm('Confirmar remarcação em lote?\n\n' + summaryText + '\n\nJogos já simulados não serão alterados.')) {
			return;
		}

		$('#modalRemarcarData').hide();
		showLoading();

		$.ajax({
			url: 'remarcar_data_lote.php',
			method: 'POST',
			dataType: 'json',
			data: {
				id_competicao: codigo_competicao,
				data_origem: dataOrigem,
				nova_data: novaData,
				deslocar_posteriores: cascata,
				pular_bloqueios: pularBloqueios,
				novo_horario: novoHorario
			},
			success: function(res){
				hideLoading();
				if (res && res.success) {
					alert('Remarcação concluída!\nJogos atualizados: ' + (res.atualizados || 0) + '\nJogos simulados preservados: ' + (res.simulados_preservados || 0));
					load_data();
				} else {
					alert('Não foi possível remarcar os jogos: ' + ((res && res.error) ? res.error : 'Erro desconhecido.'));
				}
			},
			error: function(xhr, status, error){
				hideLoading();
				alert('Erro de comunicação ao remarcar jogos: ' + error);
			}
		});
	});

	$(document).on('click', '#exportar_excel', function(){
		window.location.href = 'exportar_excel.php?id=' + codigo_competicao;
	});

	$(document).on('click', '#exportar_notas', function(){
		window.location.href = 'exportar_notas.php?id=' + codigo_competicao;
	});

	$(document).on('click', '#importar_excel', function(){
		$('#excel_file_input').trigger('click');
	});

	$(document).on('change', '#excel_file_input', function(){
		var file_data = $('#excel_file_input').prop('files')[0];
		if (!file_data) return;
		
		var form_data = new FormData();
		form_data.append('planilha_excel', file_data);
		form_data.append('id', codigo_competicao);
		
		showLoading();
		$.ajax({
			url: 'importar_excel.php',
			dataType: 'json',
			cache: false,
			contentType: false,
			processData: false,
			data: form_data,
			type: 'post',
			success: function(response){
				hideLoading();
				$('#excel_file_input').val('');
				if(response.success){
					alert(response.message);
					load_data();
				} else {
					alert(response.error);
				}
			},
			error: function(xhr, status, error){
				hideLoading();
				$('#excel_file_input').val('');
				alert('Erro ao enviar arquivo para importação: ' + error);
			}
		});
	});
	 
	$(document).on('click', '#btn_toggle_novo_jogo', function(){
		$('#new_match').slideToggle(200);
	});

	$(document).on('click', '#gerar_tabela', function(){
		$('#modalGerarTabela').fadeIn(200);
	});

	$(document).on('click', '#btn-fechar-modal-gerar, #btn-cancelar-gerar', function(){
		$('#modalGerarTabela').fadeOut(200);
	});

	$('input[name="modo_geracao_tabela"]').on('change', function(){
		if($(this).val() === 'espelho'){
			$('#wrapper_competicao_espelho').slideDown(150);
		} else {
			$('#wrapper_competicao_espelho').slideUp(150);
		}
	});

	$(document).on('click', '#btn_avancar_fase_dinamica', function(){
		let label = $(this).data('label') || 'avançar para a próxima fase';
		if(!confirm("Deseja " + label + " agora?")){
			return;
		}
		showLoading();
		$.ajax({
			url: "avancar_fase_dinamica.php",
			method: "POST",
			dataType: "json",
			data: { id: codigo_competicao },
			success: function(res){
				hideLoading();
				if(res && res.success){
					alert(res.message || "Fase gerada com sucesso!");
					location.reload();
				} else {
					alert("Não foi possível avançar: " + ((res && res.error) ? res.error : "Erro desconhecido."));
				}
			},
			error: function(xhr, status, error){
				hideLoading();
				alert("Erro de conexão ao gerar próxima fase: " + error);
			}
		});
	});

	$(document).on('click', '#btn-confirmar-gerar-tabela', function(){
		let modo = $('input[name="modo_geracao_tabela"]:checked').val();
		let espelharId = 0;

		if(modo === 'espelho'){
			espelharId = $('#select_competicao_espelho').val();
			if(!espelharId || parseInt(espelharId) <= 0){
				alert("Por favor, selecione a competição de origem para espelhar.");
				return;
			}
		}

		let confirmMsg = (modo === 'espelho')
			? "Deseja espelhar os confrontos da competição selecionada invertendo todos os mandos de campo? Isso apagará os jogos atuais desta competição!"
			: "Deseja gerar a tabela de jogos automaticamente? Isso apagará os jogos atuais desta competição!";

		if(!confirm(confirmMsg)){
			return;
		}

		$('#modalGerarTabela').hide();
		showLoading();

		$.ajax({
			url: "gerar_tabela.php",
			method: "POST",
			data: {
				id: codigo_competicao,
				tipo: '<?php echo isset($options['tipocompeticao']) ? (int)$options['tipocompeticao'] : 0; ?>',
				espelhar_id: espelharId
			},
			success: function(data){
				hideLoading();
				try {
					let res = typeof data === 'object' ? data : JSON.parse(data);
					if(res.success){
						alert("Sucesso! Foram gerados " + (res.total_jogos || 0) + " jogos para a competição.");
						location.reload();
					} else {
						alert("Erro ao gerar tabela: " + res.error);
					}
				} catch(err) {
					alert("Erro na resposta do servidor: " + data);
				}
			},
			error: function(xhr, status, error){
				hideLoading();
				alert("Erro de conexão ao gerar tabela: " + error);
			}
		});
	});
	 
	function selectElement(id, valueToSelect) {    
		let element = document.getElementById(id);
		element.value = valueToSelect;
	}
	 
	load_data();

	function load_data(){

	showLoading();  // show loading indicator

	$.ajax({
		url:"refresh_match_list.php",
		method:"POST",
		cache:false,
		data:{codigo_competicao:codigo_competicao},
		success:function(data){
			// console.log("API de Jogos retornou:", data);
			hideLoading();
			try {
				var ajax_data = JSON.parse(data);
				// console.log("Total de jogos processados:", ajax_data.length);
				updateTable(ajax_data, currentPage);
				localData = ajax_data;
			} catch(e) {
				// console.error("Erro ao processar JSON de jogos:", e);
			}
		}
	});
	}
	
	
	function updateTable(ajax_data, current_page){
		// console.log("Iniciando updateTable com " + ajax_data.length + " jogos.");

		// Calcular e mesclar BYEs na lista de itens se for torneio de mata-mata com BYEs
		let allItems = [];
		if (ajax_data && ajax_data.length > 0) {
			allItems = ajax_data.slice(0);
		}

		if (tipoCompeticao == 1 && allItems.length > 0) {
			// Encontrar a primeira fase de mata-mata
			let fasesPresentes = [];
			$.each(allItems, function(i, jg){
				let f = parseInt(jg['fase']);
				if (f > 2 && !fasesPresentes.includes(f)) {
					fasesPresentes.push(f);
				}
			});

			let faseOrder = {11: 0, 10: 1, 9: 2, 3: 3, 4: 4, 5: 5, 6: 6, 8: 7};
			fasesPresentes.sort(function(a, b){
				return (faseOrder[a] !== undefined ? faseOrder[a] : 100) - (faseOrder[b] !== undefined ? faseOrder[b] : 100);
			});

			let primeiraFaseId = fasesPresentes.length > 0 ? fasesPresentes[0] : 0;

			if (primeiraFaseId > 0) {
				let jogandoPrimeiraFaseIds = {};
				let jogandoPrimeiraFaseNomes = {};
				let firstDate = allItems[0] && allItems[0]['data'] ? allItems[0]['data'] : new Date().toISOString().slice(0, 19).replace('T', ' ');

				$.each(allItems, function(i, jg){
					if (parseInt(jg['fase']) == primeiraFaseId) {
						if (parseInt(jg['timeA_id']) != 0) jogandoPrimeiraFaseIds[parseInt(jg['timeA_id'])] = true;
						if (jg['timeA_nome']) jogandoPrimeiraFaseNomes[$.trim(jg['timeA_nome'])] = true;
						if (parseInt(jg['timeB_id']) != 0) jogandoPrimeiraFaseIds[parseInt(jg['timeB_id'])] = true;
						if (jg['timeB_nome']) jogandoPrimeiraFaseNomes[$.trim(jg['timeB_nome'])] = true;
					}
				});

				let byeList = [];
				let seenByeKeys = {};

				if (timesInscritos && timesInscritos.length > 0) {
					$.each(timesInscritos, function(i, tInfo){
						let cId = parseInt(tInfo.id);
						let sName = tInfo.slot ? $.trim(tInfo.slot) : '';
						let isNoJogo = false;
						if (cId != 0 && jogandoPrimeiraFaseIds[cId]) isNoJogo = true;
						if (sName !== '' && jogandoPrimeiraFaseNomes[sName]) isNoJogo = true;

						let dedupKey = (cId != 0) ? ('id_' + cId) : ('slot_' + sName);
						if (!isNoJogo && !seenByeKeys[dedupKey]) {
							seenByeKeys[dedupKey] = true;
							let tObj = (cId != 0) ? listaTimes.find(t => t[0] == cId) : null;
							let tNome = tObj ? tObj[1] : (sName !== '' ? sName : ('Time ' + tInfo.codigo));

							byeList.push({
								is_bye: true,
								id: 'bye_' + (cId != 0 ? cId : sName),
								timeA_id: cId,
								timeA_nome: tNome,
								fase: primeiraFaseId,
								data: firstDate,
								status: 1
							});
						}
					});
				} else if (assignedSlotTeams && Object.keys(assignedSlotTeams).length > 0) {
					$.each(assignedSlotTeams, function(slotName, cId){
						let cIdInt = parseInt(cId);
						let isNoJogo = false;
						if (cIdInt != 0 && jogandoPrimeiraFaseIds[cIdInt]) isNoJogo = true;
						if (jogandoPrimeiraFaseNomes[$.trim(slotName)]) isNoJogo = true;

						let dedupKey = (cIdInt != 0) ? ('id_' + cIdInt) : ('slot_' + slotName);
						if (!isNoJogo && !seenByeKeys[dedupKey]) {
							seenByeKeys[dedupKey] = true;
							let tObj = (cIdInt != 0) ? listaTimes.find(t => t[0] == cIdInt) : null;
							let tNome = tObj ? tObj[1] : slotName;

							byeList.push({
								is_bye: true,
								id: 'bye_' + (cIdInt != 0 ? cIdInt : slotName),
								timeA_id: (cIdInt != 0) ? cIdInt : 0,
								timeA_nome: tNome,
								fase: primeiraFaseId,
								data: firstDate,
								status: 1
							});
						}
					});
				}

				if (byeList.length > 0) {
					allItems = byeList.concat(allItems);
				}
			}
		}

		// Mapa de detecção de Ida/Volta e Rodada dos jogos
		let confrontationLegMap = {};
		let matchdayRoundMap = {};

		if (allItems && allItems.length > 0) {
			let pairMatches = {};
			let groupMatchesByGroup = {};

			$.each(allItems, function(i, jg){
				if (jg['is_bye']) return;
				let tA = parseInt(jg['timeA_id']) || 0;
				let tB = parseInt(jg['timeB_id']) || 0;
				let sA = $.trim(jg['timeA_nome'] || '');
				let sB = $.trim(jg['timeB_nome'] || '');
				let f = parseInt(jg['fase']) || 0;
				let grp = $.trim(jg['grupo'] || '');

				// Agrupar jogos de fase de grupos para cálculo de rodadas
				if (f == 2 && grp !== '') {
					if (!groupMatchesByGroup[grp]) {
						groupMatchesByGroup[grp] = [];
					}
					groupMatchesByGroup[grp].push(jg);
				}

				let keyPair = '';
				if (tA !== 0 && tB !== 0) {
					keyPair = 'f_' + f + '_g_' + grp + '_t_' + Math.min(tA, tB) + '_' + Math.max(tA, tB);
				} else if (sA !== '' && sB !== '') {
					let sMin = (sA < sB) ? sA : sB;
					let sMax = (sA < sB) ? sB : sA;
					keyPair = 'f_' + f + '_g_' + grp + '_s_' + sMin + '_' + sMax;
				}

				if (keyPair !== '') {
					if (!pairMatches[keyPair]) {
						pairMatches[keyPair] = [];
					}
					pairMatches[keyPair].push(jg);
				}
			});

			// Calcular Ida / Volta / Único
			$.each(pairMatches, function(k, mList){
				if (mList.length === 2) {
					mList.sort(function(a, b){
						let dtA = a['data'] ? new Date(a['data'].replace(/-/g, '/')).getTime() : 0;
						let dtB = b['data'] ? new Date(b['data'].replace(/-/g, '/')).getTime() : 0;
						if (dtA !== dtB) return dtA - dtB;
						return (parseInt(a['id']) || 0) - (parseInt(b['id']) || 0);
					});
					confrontationLegMap[mList[0]['id']] = 'Ida';
					confrontationLegMap[mList[1]['id']] = 'Volta';
				} else if (mList.length === 1) {
					let singleFase = parseInt(mList[0]['fase']) || 0;
					if (singleFase > 2 && (tipoCompeticao == 1 || tipoCompeticao == 2 || tipoCompeticao == 3)) {
						if (singleFase == 8 && finalUnica == 1) {
							confrontationLegMap[mList[0]['id']] = 'Único';
						} else if (tipoPreliminar == 0) {
							confrontationLegMap[mList[0]['id']] = 'Único';
						}
					}
				}
			});

			// Calcular número da Rodada para cada Grupo (particionando cronologicamente as partidas de cada time)
			$.each(groupMatchesByGroup, function(grpName, gMatches){
				gMatches.sort(function(a, b){
					let dtA = a['data'] ? new Date(a['data'].replace(/-/g, '/')).getTime() : 0;
					let dtB = b['data'] ? new Date(b['data'].replace(/-/g, '/')).getTime() : 0;
					if (dtA !== dtB) return dtA - dtB;
					return (parseInt(a['id']) || 0) - (parseInt(b['id']) || 0);
				});

				let teamMatchCounts = {};
				$.each(gMatches, function(idx, gMatch){
					let tA = parseInt(gMatch['timeA_id']) || 0;
					let tB = parseInt(gMatch['timeB_id']) || 0;
					let kA = (tA !== 0) ? ('id_' + tA) : ('name_' + $.trim(gMatch['timeA_nome'] || ''));
					let kB = (tB !== 0) ? ('id_' + tB) : ('name_' + $.trim(gMatch['timeB_nome'] || ''));

					let countA = teamMatchCounts[kA] || 0;
					let countB = teamMatchCounts[kB] || 0;
					let assignedRound = Math.max(countA, countB) + 1;

					teamMatchCounts[kA] = assignedRound;
					teamMatchCounts[kB] = assignedRound;
					matchdayRoundMap[gMatch['id']] = assignedRound;
				});
			});
		}
		var results_per_page = 18;
		var total_results = allItems.length;
		var total_pages = Math.ceil(total_results/results_per_page);

		var treated_page;
		if(current_page == 'final'){
			treated_page = total_pages;
		} else if(current_page == 'inicio'){
			treated_page = 1;
		} else {
			treated_page = parseInt(current_page);
		}

		if (isNaN(treated_page) || treated_page < 1) {
			treated_page = 1;
		}
		if (total_pages > 0 && treated_page > total_pages) {
			treated_page = total_pages;
		}
		currentPage = treated_page;

		var from_result_num = (results_per_page * treated_page) - results_per_page;

		var pgn = pagination(treated_page,total_pages);

		//criar tabela dinamicamente
		var tbl = '';
		tbl += pgn;
		tbl += "<hr>";
		tbl += "<table id='tabelaPrincipal' class='table'>";
			tbl += "<thead id='headings'>";
				tbl += "<tr>";
					tbl += "<th asc='' class='headings' width='10%'>Time A</th>";
					tbl += "<th asc='' class='headings' width='5%'>X</th>";
					tbl += "<th asc='' class='headings' width='10%'>Time B</th>";
					tbl += "<th asc='' class='headings' width='10%'>Fase</th>";
					tbl += "<th asc='' class='headings' width='5%'>Grupo</th>";
					tbl += "<th asc='' class='headings' width='10%'>Árbitro</th>";
					tbl += "<th asc='' class='headings' width='10%'>Estádio</th>";
					tbl += "<th asc='' class='headings' width='5%'>Data</th>";
					tbl += "<th asc='' class='headings' width='5%'>Hora</th>";
					tbl += "<th asc='' class='headings' width='5%'>Neutro</th>";
					tbl += "<th asc='' class='headings' width='5%'>Live</th>";
					tbl += "<th asc='' class='headings' width='5%'>Simular</th>";
					tbl += "<th asc='' class='headings' width='5%'>Status</th>";
					tbl += "<th asc='' class='headings' width='10%' class=''>Opções</th>";
				tbl += "</tr>";
			tbl +=  "</thead>";
			tbl +=  "<tbody>";

			// criar linhas
			$.each(allItems, function(index, val){

				if(index >= from_result_num && index < (from_result_num + results_per_page)){
				
				var dataDisplay = "";
				var horaDisplay = "";
				var hora = "";
				try {
					var rawDate = val['data'] || "";
					var options = { year: 'numeric', month: '2-digit', day: '2-digit'};
					var data = new Date(rawDate.replace(/-/g, '\/'));
					dataDisplay = data.toLocaleDateString("pt-BR", options);
					hora = data.toLocaleTimeString("pt-BR", {hour: '2-digit', minute:'2-digit'});
					horaDisplay = hora;
				} catch(dateErr) {
					dataDisplay = val['data'] || "";
					horaDisplay = "00:00";
					hora = "00:00";
				}
				
				// Criação das variáveis de exibição
				let tA_id = parseInt(val['timeA_id']) || 0;
				let tA_nome_raw = $.trim(val['timeA_nome'] || '');

				if (tA_id === 0 && tA_nome_raw !== '' && typeof assignedSlotTeams !== 'undefined' && assignedSlotTeams) {
					if (assignedSlotTeams[tA_nome_raw] !== undefined) {
						tA_id = parseInt(assignedSlotTeams[tA_nome_raw]);
					} else if (assignedSlotTeams['Slot ' + tA_nome_raw] !== undefined) {
						tA_id = parseInt(assignedSlotTeams['Slot ' + tA_nome_raw]);
					} else {
						let cleanSlot = tA_nome_raw.replace(/^Slot\s+/i, '');
						if (assignedSlotTeams[cleanSlot] !== undefined) {
							tA_id = parseInt(assignedSlotTeams[cleanSlot]);
						}
					}
				}

				let teamA = (tA_id !== 0) ? listaTimes.find(t => t[0] == tA_id) : null;
				let nomeTimeA = teamA ? teamA[1] : (tA_nome_raw !== '' ? tA_nome_raw : (tA_id !== 0 ? "Time " + tA_id : "A definir"));

				let tB_id = parseInt(val['timeB_id']) || 0;
				let tB_nome_raw = $.trim(val['timeB_nome'] || '');

				if (tB_id === 0 && tB_nome_raw !== '' && typeof assignedSlotTeams !== 'undefined' && assignedSlotTeams) {
					if (assignedSlotTeams[tB_nome_raw] !== undefined) {
						tB_id = parseInt(assignedSlotTeams[tB_nome_raw]);
					} else if (assignedSlotTeams['Slot ' + tB_nome_raw] !== undefined) {
						tB_id = parseInt(assignedSlotTeams['Slot ' + tB_nome_raw]);
					} else {
						let cleanSlot = tB_nome_raw.replace(/^Slot\s+/i, '');
						if (assignedSlotTeams[cleanSlot] !== undefined) {
							tB_id = parseInt(assignedSlotTeams[cleanSlot]);
						}
					}
				}

				let teamB = (tB_id !== 0) ? listaTimes.find(t => t[0] == tB_id) : null;
				let nomeTimeB = teamB ? teamB[1] : (tB_nome_raw !== '' ? tB_nome_raw : (tB_id !== 0 ? "Time " + tB_id : "A definir"));
				
				let faseObj = listaFases.find(f => f[0] == val['fase']);
				let fase = faseObj ? faseObj[1] : "Fase " + val['fase'];
				
				let arbitro = "Aleatório";
				
				let estObj = listaEstadios.find(e => e[0] == val['estadio']);
				let estadio = estObj ? estObj[1] : "N/A";
				
				let grupo = val['grupo'] || "";
				let grupoDisplay = grupo;
				if (tipoCompeticao == 4 && parseInt(val['fase']) == 2) {
					if (grupo === 'T') grupoDisplay = 'Título';
					else if (grupo === 'R') grupoDisplay = 'Rebaixamento';
					else if (grupo === '') grupoDisplay = '1ª Fase';
				} else if (tipoCompeticao == 3 && parseInt(val['fase']) > 2 && grupo !== '') {
					let gInt = parseInt(grupo, 10);
					if (gInt === 1 || gInt === 2) grupoDisplay = 'Conf. 1';
					else if (gInt === 3 || gInt === 4) grupoDisplay = 'Conf. 2';
				}
				
				// Sigilo Temporal no Frontend (se o jogo terminou no tempo real)
				let gameDateObj = new Date(val['data'] ? val['data'].replace(/-/g, '/') : Date.now());
				let duracaoMs = (val['timeA_penaltis'] || val['timeB_penaltis']) ? (150 * 60 * 1000) : (120 * 60 * 1000);
				let jaTerminou = (Date.now() >= (gameDateObj.getTime() + duracaoMs));
				let podeVerResultado = jaTerminou;

				let scoreDisplay = "VS";
				let statusClass = "status-agendado";
				let statusText = "Agendado";

				if (val['status'] == 1) {
					statusClass = "status-simulado";
					if (jaTerminou) {
						let penStr = (val['timeA_penaltis'] !== null && val['timeA_penaltis'] !== '' && val['timeA_penaltis'] !== undefined) ? " ("+val['timeA_penaltis']+"x"+val['timeB_penaltis']+")" : "";
						scoreDisplay = val['timeA_gols'] + " X " + val['timeB_gols'] + penStr;
						statusText = "Encerrado";
					} else {
						scoreDisplay = "VS";
						statusText = "Simulado";
					}
				}

				let arbOptions = "<option value='0' selected>Aleatório</option>";

				let estOptions = "<option value='0'>N/A</option>";
				$.each(listaEstadios, function(i, e){
					estOptions += "<option value='"+e[0]+"' "+ (e[0] == val['estadio'] ? 'selected' : '') +">"+e[1]+"</option>";
				});

				let faseOptions = "";
				$.each(listaFases, function(i, f){
					faseOptions += "<option value='"+f[0]+"' "+ (f[0] == val['fase'] ? 'selected' : '') +">"+f[1]+"</option>";
				});

				let dateOnly = val['data'] ? val['data'].substring(0,10) : "";

				// Geração dos links de escalação (apenas se o jogo não foi simulado/encerrado e se o time estiver definido)
				let escLinkA = "";
				let escLinkB = "";
				let effectiveIdA = teamA ? teamA[0] : tA_id;
				let effectiveIdB = teamB ? teamB[0] : tB_id;
				if(logged == "true" && val['status'] == 0){
					if (effectiveIdA != 0) {
						escLinkA = " <a href='/competicoes/escalacao_jogo.php?comp="+codigo_competicao+"&team="+effectiveIdA+"&jogo="+val['id']+"' title='Escalação "+nomeTimeA+"' class='clickable lineup-btn'><span class='material-symbols-outlined'>assignment</span></a>";
					}
					if (effectiveIdB != 0) {
						escLinkB = " <a href='/competicoes/escalacao_jogo.php?comp="+codigo_competicao+"&team="+effectiveIdB+"&jogo="+val['id']+"' title='Escalação "+nomeTimeB+"' class='clickable lineup-btn'><span class='material-symbols-outlined'>assignment</span></a>";
					}
				}

				let curValA = (effectiveIdA != 0) ? String(effectiveIdA) : tA_nome_raw;
				let curValB = (effectiveIdB != 0) ? String(effectiveIdB) : tB_nome_raw;

				let placeholderGroupHtml = "<optgroup label='Classificação / Avanço'>";
				placeholderGroupHtml += "<option value='BYE'>BYE (Avança Direto)</option>";
				if (gruposDisponiveis && gruposDisponiveis.length > 0) {
					$.each(gruposDisponiveis, function(idx, gL){
						for (let pNum = 1; pNum <= 8; pNum++) {
							let pCode = gL + pNum;
							placeholderGroupHtml += "<option value='" + pCode + "'>" + pNum + "º do Grupo " + gL + " (" + pCode + ")</option>";
						}
					});
				}
				placeholderGroupHtml += "</optgroup>";

				let clubOptionsHtml = "<optgroup label='Clubes Confirmados'>";
				$.each(listaTimes, function(i, t){
					clubOptionsHtml += "<option value='"+t[0]+"'>"+t[1]+"</option>";
				});
				clubOptionsHtml += "</optgroup>";

				let timeAOptions = "<option value='0'>A definir / Manter Slot</option>" + placeholderGroupHtml + clubOptionsHtml;
				let timeBOptions = "<option value='0'>A definir / Manter Slot</option>" + placeholderGroupHtml + clubOptionsHtml;

				// Geração da tabela
				if (val['is_bye']) {
					tbl += "<tr id='"+val['id']+"' class='bye-row'>";
						tbl += "<td class='time-casa' data-label='Time A'><div style='display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px;'><span class='nomeTimeA'>"+ nomeTimeA +"</span></div></td>";
						tbl += "<td class='placar-celula-agendado' data-label='Placar'><span class='bye-badge-table'>BYE</span></td>";
						tbl += "<td class='time-fora' data-label='Time B' style='color: #64748b; font-style: italic;'>Avança direto</td>";
						tbl += "<td data-label='Fase'><span class='fase'>"+ fase +"</span></td>";
						tbl += "<td data-label='Grupo'>-</td>";
						tbl += "<td data-label='Árbitro'>-</td>";
						tbl += "<td data-label='Estádio'>-</td>";
						tbl += "<td data-label='Data'>-</td>";
						tbl += "<td data-label='Hora'>-</td>";
						tbl += "<td data-label='Neutro'>-</td>";
						tbl += "<td data-label='Live'>-</td>";
						tbl += "<td data-label='Simular'>-</td>";
						tbl += "<td data-label='Status'><span class='status-badge status-simulado'>Classificado</span></td>";
						tbl += "<td class='wide' data-label='Opções'>-</td>";
					tbl += "</tr>";
				} else {
					let isLiveChecked = (val['subir_live'] == 1 || val['subir_live'] === '1' || val['subir_live'] === true);
					tbl += "<tr id='"+val['id']+"'>";
						tbl += "<td class='time-casa' data-label='Time A'><div style='display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px;'><span class='nomeTimeA' id='timeA"+ val['id']+"'>"+ nomeTimeA +"</span>" + escLinkA + "</div><select id='selTimeA"+val['id']+"' data-initval='" + (curValA || '0') + "' class='comboTimeA editavel' style='display:none;'>"+timeAOptions+"</select></td>";
						let scoreClass = (val['status'] == 1 && podeVerResultado) ? 'gameScore placar-celula' : 'placar-celula-agendado';
						tbl += "<td class='" + scoreClass + "' data-label='Placar'><span>"+scoreDisplay+"</span></td>";
						tbl += "<td class='time-fora' data-label='Time B'><div style='display: inline-flex; align-items: center; justify-content: flex-start; gap: 4px;'><span class='nomeTimeB' id='timeB"+ val['id']+"'>"+ nomeTimeB +"</span>" + escLinkB + "</div><select id='selTimeB"+val['id']+"' data-initval='" + (curValB || '0') + "' class='comboTimeB editavel' style='display:none;'>"+timeBOptions+"</select></td>";
												let legBadgeHtml = "";
						if (confrontationLegMap[val['id']]) {
							let legType = confrontationLegMap[val['id']];
							let legBadgeClass = (legType === 'Ida') ? 'badge-ida' : ((legType === 'Volta') ? 'badge-volta' : 'badge-unico');
							legBadgeHtml = " <span class='badge-leg " + legBadgeClass + "'>" + legType + "</span>";
						}
						tbl += "<td data-label='Fase'><div style='display: inline-flex; align-items: center; justify-content: center; gap: 6px; flex-wrap: wrap;'><span class='fase' id='fase"+ val['id']+"'>"+ fase +"</span>" + legBadgeHtml + "</div><select id='selFase"+val['id']+"' class='comboFase editavel' style='display:none;'>"+faseOptions+"</select></td>";
												let rodadaBadgeHtml = "";
						if (matchdayRoundMap[val['id']]) {
							rodadaBadgeHtml = " <span class='badge-rodada' title='Rodada " + matchdayRoundMap[val['id']] + "'>" + matchdayRoundMap[val['id']] + "R</span>";
						}
						tbl += "<td data-label='Grupo'><div style='display: inline-flex; align-items: center; gap: 4px; justify-content: center;'><span class='grupo' id='grupo"+ val['id']+"'>"+ grupoDisplay +"</span>" + rodadaBadgeHtml + "</div><input id='selGrupo"+val['id']+"' class='grupoEditavel editavel' type='text' value='"+grupo+"' style='display:none; max-width:60px;'/></td>";
						tbl += "<td data-label='Árbitro'><span class='arbitro' id='arbitro"+ val['id']+"'>"+ arbitro +"</span><select id='selArbitro"+val['id']+"' class='comboArbitro editavel' style='display:none;' disabled>"+arbOptions+"</select></td>";
						tbl += "<td data-label='Estádio'><span class='estadio' id='estadio"+ val['id']+"'>"+ estadio +"</span><select id='selEstadio"+val['id']+"' class='comboEstadio editavel' style='display:none;'>"+estOptions+"</select></td>";
						tbl += "<td data-label='Data'><span class='dataPartida' id='dat"+ val['id']+"'>"+ dataDisplay+" </span><input id='selDat"+val['id']+"' class='dataEditavel editavel' type='date' value='"+dateOnly+"' min='"+currentYearMin+"' style='display:none;'/></td>";
						tbl += "<td data-label='Hora'><span class='horaPartida' id='hor"+ val['id']+"'>"+ horaDisplay+" </span><input id='selHor"+val['id']+"' class='horaEditavel editavel' type='time' value='"+hora+"' style='display:none;'/></td>";
						tbl += "<td data-label='Neutro'><input type='checkbox' class='neutro' id='alt"+ val['id']+"' "+ (val['neutro'] == 1? 'checked' : '')+" disabled></td>";
						tbl += "<td data-label='Live'><input type='checkbox' class='subir_live_chk' id='live"+ val['id']+"' "+ (isLiveChecked ? 'checked' : '')+" disabled></td>";
						let temEstadioValido = parseInt(val['estadio']) != 0 && estObj !== undefined;
						let simularBtnHtml = "";
						if (logged == "true" && is_admin_user == "true" && val['status'] == 0) {
							if (temEstadioValido) {
								simularBtnHtml = "<a title='Simular partida' class='clickable simular-match'><span class='material-symbols-outlined inlineButton simular-btn'>sports_soccer</span></a>";
							} else {
								simularBtnHtml = "<span title='Estádio não definido (N/A). Defina um estádio válido para simular.' style='opacity: 0.35; cursor: not-allowed;'><span class='material-symbols-outlined inlineButton'>sports_soccer</span></span>";
							}
						}
						tbl += "<td data-label='Simular'>" + simularBtnHtml + "</td>";
						tbl += "<td data-label='Status'><span class='status-badge "+statusClass+"' id='status"+ val['id']+"'>"+ statusText +"</span></td>";

						let optionsString = "<td class='wide' data-label='Opções'>";
						if(logged == "true" && val['status'] == 0){
							if(admin == "true" || user_id === val['idDonoPais']){
								optionsString += "<a id='edi"+val['id']+"' title='Editar jogo' class='clickable editar'><span class='material-symbols-outlined inlineButton'>edit</span></a>";
								optionsString += "<a id='apa"+val['id']+"' title='Apagar jogo' class='clickable apagar'><span class='material-symbols-outlined inlineButton negativo'>delete</span></a>";
								optionsString += "<a id='sal"+val['id']+"' title='Salvar' class='clickable salvar' style='display:none;'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
								optionsString += "<a id='can"+val['id']+"' title='Cancelar' class='clickable cancelar' style='display:none;'><span class='material-symbols-outlined inlineButton negative'>close</span></a>";
							}
						} else if (logged == "true" && val['status'] == 1 && admin == "true") {
							optionsString += "<div style='display: inline-flex; align-items: center; justify-content: center; gap: 4px;'>";
							optionsString += "<a href='baixar_sumula.php?jogo="+val['id']+"&tipo=hyl' title='Baixar arquivo .hyl da partida' class='btn-file-dl btn-hyl-dl' download>.hyl</a>";
							optionsString += "<a href='baixar_sumula.php?jogo="+val['id']+"&tipo=hyj' title='Baixar arquivo .hyj da partida' class='btn-file-dl btn-hyj-dl' download>.hyj</a>";
							if (is_admin_user == "true") {
								optionsString += "<a id='apa"+val['id']+"' data-simulado='1' title='Apagar partida simulada (Admin)' class='clickable apagar'><span class='material-symbols-outlined inlineButton negativo'>delete</span></a>";
							}
							optionsString += "</div>";
						}
						optionsString += "</td>";
						tbl += optionsString;
					tbl += "</tr>";
				}


				}
			});

			tbl += '</tbody>';
		tbl += '</table>';
		
		

		//mostrar dados da tabela
		$(document).find('.tbl_user_data').html(tbl);
	}

	$(document).on("click", ".gameScore", function(){
		var tbl_row = $(this).closest("tr");
		var matchId = tbl_row.attr("id");
		
		let href = "./sumula_partida.php?id=" + matchId;
		
		window.open(href, '_blank');
	
	});

	$(document).on("click", ".editar", function(){
		var tbl_row = $(this).closest("tr");

		// Esconde apenas os spans de dados, não os ícones dos botões
		tbl_row.find('span.arbitro, span.estadio, span.fase, span.grupo, span.dataPartida, span.horaPartida, span.nomeTimeA, span.nomeTimeB, a.lineup-btn').hide();
		
		tbl_row.find('.editavel').show();
		let sA = tbl_row.find('.comboTimeA');
		if (sA.data('initval')) { sA.val(sA.data('initval')); }
		let sB = tbl_row.find('.comboTimeB');
		if (sB.data('initval')) { sB.val(sB.data('initval')); }
		tbl_row.find('.gameScore span').show(); // Mantém o placar visível
		
		tbl_row.find(".salvar").show();
		tbl_row.find(".cancelar").show();
		tbl_row.find(".editar").hide();
		tbl_row.find(".apagar").hide();
		
		tbl_row.find('.neutro').prop('disabled', false);
		tbl_row.find('.subir_live_chk').prop('disabled', false);
	});

	$(document).on("click", ".cancelar", function(){
		var tbl_row = $(this).closest("tr");

		tbl_row.find('span, a.lineup-btn').show();
		tbl_row.find('.editavel').hide();
		
		tbl_row.find(".salvar").hide();
		tbl_row.find(".cancelar").hide();
		tbl_row.find(".editar").show();
		tbl_row.find(".apagar").show();
		
		tbl_row.find('.neutro').prop('disabled', true);
		tbl_row.find('.subir_live_chk').prop('disabled', true);
	});

	$(document).on("click", ".salvar", function(){
		var tbl_row = $(this).closest("tr");
		var matchId = tbl_row.attr("id");
		
		var timeA_id = tbl_row.find(".comboTimeA").val();
		var timeB_id = tbl_row.find(".comboTimeB").val();
		var arbitro = tbl_row.find(".comboArbitro").val();
		var estadio = tbl_row.find(".comboEstadio").val();
		var fase = tbl_row.find(".comboFase").val();
		var grupo = tbl_row.find(".grupoEditavel").val();
		var data = tbl_row.find(".dataEditavel").val();
		var hora = tbl_row.find(".horaEditavel").val();
		var neutro = tbl_row.find(".neutro").is(":checked") ? 1 : 0;
		var subir_live = tbl_row.find(".subir_live_chk").is(":checked") ? 1 : 0;

		$.ajax({
			type: "POST",
			url: 'editar_jogo.php',
			data: {
				idPartida: matchId,
				timeA_id: timeA_id,
				timeB_id: timeB_id,
				arbitro: arbitro,
				estadio: estadio,
				fase: fase,
				grupo: grupo,
				data: data,
				hora: hora,
				neutro: neutro,
				subir_live: subir_live
			},
			dataType: 'json',
			success: function(data) {
				if(!data.success){
					$('#errorbox').append('<div class="alert alert-danger">Não foi possível salvar as alterações. '+ data.error +'</div>');
				} else {
					load_data();
				}
			},
			error: function() {
				$('#errorbox').append('<div class="alert alert-danger">Erro de comunicação com o servidor.</div>');
			}
		});
	});

	$(document).on("click", ".apagar", function(){
		var tbl_row = $(this).closest("tr");
		var matchId = tbl_row.attr("id");
		var isSimulado = $(this).data('simulado') == 1;
		var confirmMsg = isSimulado 
			? "ATENÇÃO (ADMIN): Esta partida JÁ FOI SIMULADA!\nDeseja realmente apagar esta partida simulada permanentemente?\n(Súmula, notas e eventos serão removidos do simulador interno)."
			: "Deseja apagar este jogo agendado?";
		
		if(confirm(confirmMsg)){
			$.ajax({
				type: "POST",
				url: 'apagar_jogo.php',
				data: {matchId: matchId},
				dataType: 'json',
				success: function(data) {
					if(!data.success){
						$('#errorbox').append('<div class="alert alert-danger">Não foi possível apagar o jogo.</div>');
					} else {
						load_data();
					}
				}
			});
		}
	});

	var isSimulatingMatch = false;
	$(document).on("click", ".simular-match", function(e){
		e.preventDefault();
		if (is_admin_user !== "true") {
			alert('Apenas administradores do sistema podem simular partidas manualmente.');
			return;
		}
		if (isSimulatingMatch) {
			return;
		}
		var $btn = $(this);
		var tbl_row = $btn.closest("tr");
		var matchId = tbl_row.attr("id");
		
		if(confirm("Deseja simular esta partida agora?")){
			isSimulatingMatch = true;
			$btn.css({'pointer-events': 'none', 'opacity': '0.4'});
			showLoading(true);
			$.ajax({
				type: "POST",
				url: '/competicoes/hexacolor/simular_partida.php',
				data: { matchId: matchId },
				dataType: 'json',
				success: function(data) {
					isSimulatingMatch = false;
					hideLoading();
					if(!data.success){
						$btn.css({'pointer-events': '', 'opacity': ''});
						alert('Não foi possível simular a partida: ' + (data.error || 'Erro desconhecido.'));
					} else {
						load_data();
					}
				},
				error: function(xhr, status, error) {
					isSimulatingMatch = false;
					$btn.css({'pointer-events': '', 'opacity': ''});
					hideLoading();
					var extraDetail = (xhr && xhr.responseText) ? ('\nDetalhe do servidor: ' + xhr.responseText.substring(0, 350)) : '';
					alert('Erro de comunicação com o simulador: ' + error + extraDetail);
				}
			});
		}
	});


	    $('#confirmar_insercao').click(function(){
        $("#new_match").hide();
		
        //coleta de valores
        let timeA = $("#new_time_a").val();
		let timeB = $("#new_time_b").val();
		let fase = $("#new_fase").val();
		let arbitro = $("#new_arbitro").val();
		let estadio = $("#new_estadio").val();
		let datetime = $("#new_date").val() + " " + $("#new_time").val() + ":00";
		let hora = $("#new_time").val();
		let neutro = $("#new_neutro").is(":checked");
		let subir_live = $("#new_subir_live").is(":checked") ? 1 : 0;

		var formData = new FormData();
		
		formData.append('codigo_competicao',codigo_competicao);
		formData.append('timeA',timeA);
		formData.append('timeB',timeB);
		formData.append('fase',fase);
		formData.append('arbitro',arbitro);
		formData.append('estadio',estadio);
		formData.append('datetime',datetime);
		formData.append('neutro',neutro);
		formData.append('subir_live',subir_live);


		// for (var key of formData.entries()) {
			 // console.log(key[0] + ', ' + key[1]);
		 // }

   
		$.ajax({
				type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
				url         : '/competicoes/inserir_jogo.php', // the url where we want to POST
				data        : formData, // our data object
				processData : false,
				contentType : false,
				cache: false,
				dataType    : 'json', // what type of data do we expect back from the server
							//encode          : true
			})

						.done(function(data) {

				// log data to the console so we can see
				// console.log(data);


				if (! data.success) {
					$('#errorbox').append('<div class="alert alert-danger">Não foi possível inserir o jogo, '+data.error+'</div>');

				} else {

					//$('#errorbox').append("<div class='alert alert-success'>A ação foi concluída com sucesso!</div>");

					load_data();

				}

				// here we will handle errors and validation messages
				}).fail(function(jqXHR, textStatus, errorThrown ){
					// console.log("Erro");
					// console.log(jqXHR);
					// console.log(textStatus);
					// console.log(errorThrown);
					$('#modalProposta').hide();
					$('#errorbox').append('<div class="alert alert-danger">Não foi possível inserir o jogo, '+errorThrown+'</div>');
				});


    });

	$(document).on('click', '.pagination_link', function(){
		var page = $(this).attr('id');
		updateTable(localData, page);
	});

	function pagination(current_page, total_pages){
		var pgn = '<ul class="pagination">';
		if(total_pages > 1){
			var prev_page = parseInt(current_page) - 1;
			var next_page = parseInt(current_page) + 1;

			if(current_page > 1){
				pgn += '<li><button class="pagination_link" id="inicio" title="Primeira Página">&laquo;</button></li>';
				pgn += '<li><button class="pagination_link" id="' + prev_page + '" title="Página Anterior">&lsaquo;</button></li>';
			}

			var range = 2;
			var initial_num = parseInt(current_page) - range;
			var condition_limit_num = parseInt(current_page) + range + 1;

			for (var x = initial_num; x < condition_limit_num; x++) {
				if ((x > 0) && (x <= total_pages)) {
					if (x == current_page) {
						pgn += '<li><button class="pagination_link" id="' + x + '" disabled>' + x + '<span class="sr-only">(current)</span></button></li>';
					} else {
						pgn += '<li><button class="pagination_link" id="' + x + '">' + x + '</button></li>';
					}
				}
			}

			if(current_page < total_pages){
				pgn += '<li><button class="pagination_link" id="' + next_page + '" title="Próxima Página">&rsaquo;</button></li>';
				pgn += '<li><button class="pagination_link" id="final" title="Última Página">&raquo;</button></li>';
			}
		}
		pgn += '</ul>';
		return pgn;
	}

});

</script>

?>

<main class="propostas-container">
    <div id='errorbox'></div>
    
    <div class="propostas-card">
        <h2 class="propostas-title">Lista de Jogos</h2>
        <hr>

        <?php if (!empty($statusAvancoDinamico['pode_avancar']) && $podeAvancarManual): ?>
            <div style="background: rgba(2, 132, 199, 0.08); border: 1px solid rgba(2, 132, 199, 0.3); border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="flex: 1; min-width: 220px;">
                    <strong style="color: #0369a1; display: block; font-size: 0.95rem;"><?php echo htmlspecialchars($statusAvancoDinamico['label_botao']); ?></strong>
                    <span style="color: #475569; font-size: 0.84rem;"><?php echo htmlspecialchars($statusAvancoDinamico['descricao']); ?></span>
                </div>
                <button type="button" id="btn_avancar_fase_dinamica" data-label="<?php echo htmlspecialchars($statusAvancoDinamico['label_botao']); ?>" style="width: auto !important; max-width: fit-content; flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; border: none; background: #0284c7; color: #ffffff; font-family: 'Outfit', sans-serif; font-weight: 600; font-size: 0.88rem; cursor: pointer; box-shadow: 0 2px 8px rgba(2, 132, 199, 0.25);">
                    <span class="material-symbols-outlined" style="font-size: 1.1rem;">fast_forward</span>
                    <span><?php echo htmlspecialchars($statusAvancoDinamico['label_botao']); ?></span>
                </button>
            </div>
        <?php elseif (!empty($statusAvancoDinamico['info_banner'])): ?>
            <div style="background: rgba(248, 250, 252, 0.9); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 10px; padding: 10px 14px; margin-bottom: 16px; color: #475569; font-size: 0.85rem; display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: #0284c7; font-size: 1.2rem; flex-shrink: 0;">info</span>
                <span><?php echo htmlspecialchars($statusAvancoDinamico['info_banner']); ?></span>
            </div>
        <?php endif; ?>

        <div id="new_match">
            <select id="new_time_a">
                <option value="0">A definir / Manter Slot</option>
                <optgroup label="Classificação / Avanço">
                    <option value="BYE">BYE (Avança Direto)</option>
                    <?php if (!empty($gruposDisponiveis)): ?>
                        <?php foreach($gruposDisponiveis as $gL): ?>
                            <?php for($pNum = 1; $pNum <= 8; $pNum++): $pCode = $gL . $pNum; ?>
                                <option value="<?php echo $pCode; ?>"><?php echo $pNum; ?>º do Grupo <?php echo $gL; ?> (<?php echo $pCode; ?>)</option>
                            <?php endfor; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </optgroup>
                <optgroup label="Clubes Confirmados">
                    <?php foreach($listaTimes as $time): ?>
                        <option value='<?php echo $time[0]; ?>'><?php echo $time[1]; ?></option>
                    <?php endforeach; ?>
                </optgroup>
            </select>
            
            <span id="cross">X</span>
            
            <select id="new_time_b">
                <option value="0">A definir / Manter Slot</option>
                <optgroup label="Classificação / Avanço">
                    <option value="BYE">BYE (Avança Direto)</option>
                    <?php if (!empty($gruposDisponiveis)): ?>
                        <?php foreach($gruposDisponiveis as $gL): ?>
                            <?php for($pNum = 1; $pNum <= 8; $pNum++): $pCode = $gL . $pNum; ?>
                                <option value="<?php echo $pCode; ?>"><?php echo $pNum; ?>º do Grupo <?php echo $gL; ?> (<?php echo $pCode; ?>)</option>
                            <?php endfor; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </optgroup>
                <optgroup label="Clubes Confirmados">
                    <?php foreach($listaTimes as $time): ?>
                        <option value='<?php echo $time[0]; ?>'><?php echo $time[1]; ?></option>
                    <?php endforeach; ?>
                </optgroup>
            </select>
            
            <select id="new_fase">
                <?php foreach($listaFases as $fase): ?>
                    <option value='<?php echo $fase[0]; ?>'><?php echo $fase[1]; ?></option>
                <?php endforeach; ?>
            </select>
            
            <select id="new_arbitro" disabled>
                <option value="0">Auto Árbitro</option>
                <?php foreach($listaArbitros as $arbitro): ?>
                    <option value='<?php echo $arbitro[0]; ?>'><?php echo $arbitro[1]; ?></option>
                <?php endforeach; ?>
            </select>
            
            <select id="new_estadio">
                <option value="0">Auto Estádio</option>
                <?php foreach($listaEstadios as $estadio): ?>
                    <option value='<?php echo $estadio[0]; ?>'><?php echo $estadio[1]; ?></option>
                <?php endforeach; ?>
            </select>
            
            <input type="date" id="new_date" min="<?php echo date('Y'); ?>-01-01"/>
            <input type="time" id="new_time"/>
            <label for="new_neutro">
                Campo neutro
                <input type="checkbox" id="new_neutro"/>
            </label>
            <label for="new_subir_live">
                Live
                <input type="checkbox" id="new_subir_live" <?php echo (!empty($options['subir_live']) ? 'checked' : ''); ?>/>
            </label>
            <a id="confirmar_insercao" title="Salvar" class="clickable">
                <span class="material-symbols-outlined inlineButton positive">check</span>
            </a>
        </div>

        <div style='clear:both;'></div>
        
        <?php $random_loader = rand(1,5); ?>
        <div id='loading' style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(9, 13, 22, 0.85); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); z-index:99999; flex-direction:column; justify-content:center; align-items:center; color:#fff; font-family:'Montserrat', sans-serif;">
            <div style="background:rgba(15, 23, 42, 0.8); padding:35px 40px; border-radius:18px; border:1px solid rgba(255,255,255,0.1); text-align:center; box-shadow:0 15px 35px rgba(0,0,0,0.6); max-width:420px; width:90%; box-sizing:border-box;">
                <img src="/images/loaders/loader_style<?php echo $random_loader; ?>.gif" style="height:70px; margin-bottom:20px;"/>
                <h3 id="loading-title" style="font-family:'Outfit', sans-serif; color:#38bdf8; margin:0 0 10px 0; font-size:1.4rem; font-weight:600; text-transform:uppercase; letter-spacing:1px;">Simulando Partida</h3>
                <p id="loading-step" style="margin:0; font-size:0.95rem; color:#cbd5e1; min-height:24px;">Iniciando...</p>
                <div id="loading-bar-container" style="width:100%; background:rgba(255,255,255,0.08); height:6px; border-radius:3px; margin-top:20px; overflow:hidden; border:1px solid rgba(255,255,255,0.05);">
                    <div id="loading-bar" style="width:5%; height:100%; background:linear-gradient(90deg, #38bdf8, #34d399); border-radius:3px; transition:width 0.4s ease-in-out;"></div>
                </div>
            </div>
        </div>
        
        <div class='tbl_user_data'></div>
        
        <div style='height: 50px; clear: both;'></div>
        <div style="margin-top: 30px;">
            <a href="competitionstatus.php?id=<?php echo $idCompeticao; ?>" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;" onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
                ← Voltar para a Competição
            </a>
        </div>
    </div>

    <!-- Modal de Geração de Tabela (Normal ou Espelhada/Apertura-Clausura) -->
    <div id="modalGerarTabela" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(9, 13, 22, 0.6); backdrop-filter:blur(8px); -webkit-backdrop-filter:blur(8px); z-index:9999; justify-content:center; align-items:center;">
        <div style="position:relative; top:50%; transform:translateY(-50%); margin:0 auto; background:rgba(255, 255, 255, 0.98); border-radius:18px; border:1px solid rgba(0,0,0,0.08); box-shadow:0 20px 40px rgba(0,0,0,0.25); max-width:480px; width:92%; padding:25px; box-sizing:border-box;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; border-bottom:1px solid rgba(0,0,0,0.06); padding-bottom:10px;">
                <h3 style="margin:0; font-family:'Outfit', sans-serif; font-size:1.25rem; color:#0f172a; display:flex; align-items:center; gap:8px;">
                    <span class="material-symbols-outlined" style="color:#0284c7;">table_rows</span>
                    Gerar Tabela de Jogos
                </h3>
                <span id="btn-fechar-modal-gerar" style="cursor:pointer; color:#64748b; font-size:1.4rem;" class="material-symbols-outlined">close</span>
            </div>

            <p style="font-size:0.88rem; color:#64748b; margin-top:0; margin-bottom:16px; line-height:1.4;">
                Escolha como deseja montar o calendário e os confrontos desta competição:
            </p>

            <?php if ($usaDatasPersonalizadas): ?>
            <div style="display:flex; align-items:flex-start; gap:10px; background:rgba(2, 132, 199, 0.08); border:1px solid rgba(2, 132, 199, 0.28); border-radius:10px; padding:10px 12px; margin-bottom:16px; font-size:0.82rem; color:#0369a1; line-height:1.4;">
                <span class="material-symbols-outlined" style="font-size:1.25rem; flex-shrink:0; margin-top:1px;">edit_calendar</span>
                <div>
                    <strong>Datas personalizadas por rodada ativas</strong> (<?php echo $qtdDatasDefinidas; ?> data(s) configurada(s)). A tabela usará exatamente essas datas.
                    <a href="opcoes.php?id=<?php echo intval($idCompeticao); ?>" style="color:#0284c7; font-weight:700; text-decoration:underline; margin-left:4px;">Ajustar em Opções</a>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($qtdBloqueios > 0): ?>
            <div style="display:flex; align-items:flex-start; gap:10px; background:rgba(245, 158, 11, 0.1); border:1px solid rgba(217, 119, 6, 0.3); border-radius:10px; padding:10px 12px; margin-bottom:16px; font-size:0.82rem; color:#b45309; line-height:1.4;">
                <span class="material-symbols-outlined" style="font-size:1.25rem; flex-shrink:0; margin-top:1px;">event_busy</span>
                <div>
                    <strong><?php echo $qtdBloqueios; ?> período(s) bloqueado(s)/feriado(s) ativo(s)</strong>. O agendador automático pulará essas datas ao gerar a tabela.
                    <a href="opcoes.php?id=<?php echo intval($idCompeticao); ?>" style="color:#b45309; font-weight:700; text-decoration:underline; margin-left:4px;">Gerenciar em Opções</a>
                </div>
            </div>
            <?php endif; ?>

            <div style="display:flex; flex-direction:column; gap:12px; margin-bottom:20px;">
                <label style="display:flex; align-items:flex-start; gap:10px; background:#f8fafc; padding:12px 14px; border-radius:10px; border:1px solid #e2e8f0; cursor:pointer;">
                    <input type="radio" name="modo_geracao_tabela" value="normal" checked style="margin-top:3px; accent-color:#0284c7;"/>
                    <div>
                        <strong style="display:block; font-size:0.92rem; color:#1e293b; font-family:'Outfit', sans-serif;">Geração Automática Padrão</strong>
                        <span style="font-size:0.8rem; color:#64748b;">Sorteia ou monta os confrontos de acordo com a fórmula e parâmetros definidos nas opções da competição.</span>
                    </div>
                </label>

                <label style="display:flex; align-items:flex-start; gap:10px; background:#f8fafc; padding:12px 14px; border-radius:10px; border:1px solid #e2e8f0; cursor:pointer;">
                    <input type="radio" name="modo_geracao_tabela" value="espelho" style="margin-top:3px; accent-color:#0284c7;"/>
                    <div>
                        <strong style="display:block; font-size:0.92rem; color:#1e293b; font-family:'Outfit', sans-serif;">Modo Apertura & Clausura (Inverter Mandos)</strong>
                        <span style="font-size:0.8rem; color:#64748b;">Espelha exatamente a mesma ordem de confrontos e grupos de outra competição, invertendo os mandantes e visitantes.</span>
                    </div>
                </label>
            </div>

            <div id="wrapper_competicao_espelho" style="display:none; margin-bottom:20px; background:#f0f9ff; padding:12px 14px; border-radius:10px; border:1px solid #bae6fd;">
                <label for="select_competicao_espelho" style="display:block; font-size:0.82rem; font-weight:600; color:#0369a1; margin-bottom:6px;">
                    Selecione a Competição Base (ex: Apertura / Turno 1):
                </label>
                <select id="select_competicao_espelho" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid #93c5fd; background:#fff; font-size:0.88rem; color:#0f172a;">
                    <option value="">-- Selecione a competição de origem --</option>
                    <?php foreach($listaOutrasCompeticoes as $outraComp): ?>
                        <option value="<?php echo $outraComp['id']; ?>"><?php echo htmlspecialchars($outraComp['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <button type="button" id="btn-cancelar-gerar" style="padding:8px 16px; background:#f1f5f9; border:1px solid #cbd5e1; border-radius:8px; font-weight:600; font-size:0.85rem; color:#475569; cursor:pointer;">
                    Cancelar
                </button>
                <button type="button" id="btn-confirmar-gerar-tabela" style="padding:8px 20px; background:#0284c7; border:none; border-radius:8px; font-weight:600; font-size:0.85rem; color:#fff; cursor:pointer; display:flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined" style="font-size:1.1rem;">check_circle</span>
                    Confirmar Geração
                </button>
            </div>
        </div>
    </div>

    <!-- Modal de Remarcação de Jogos por Data (Em Lote) -->
    <div id="modalRemarcarData">
        <div class="modal-remarcar-card">
            <div class="modal-remarcar-header">
                <h3>
                    <span class="material-symbols-outlined">edit_calendar</span>
                    Remarcar Jogos por Data
                </h3>
                <span id="btn-fechar-modal-remarcar" class="material-symbols-outlined modal-remarcar-close">close</span>
            </div>

            <p class="modal-remarcar-desc">
                Mova todos os jogos pendentes de uma data para outro dia de uma só vez. Partidas já simuladas são preservadas intactas.
            </p>

            <div class="lote-field">
                <label for="lote_data_origem">Data dos jogos (pendentes)</label>
                <select id="lote_data_origem"></select>
            </div>

            <div class="lote-field">
                <label for="lote_nova_data">Nova data</label>
                <input type="date" id="lote_nova_data"/>
                <div class="lote-shift-chips">
                    <button type="button" class="lote-shift-btn" data-days="-7">-7 dias</button>
                    <button type="button" class="lote-shift-btn" data-days="-1">-1 dia</button>
                    <button type="button" class="lote-shift-btn" data-days="1">+1 dia</button>
                    <button type="button" class="lote-shift-btn" data-days="2">+2 dias</button>
                    <button type="button" class="lote-shift-btn" data-days="3">+3 dias</button>
                    <button type="button" class="lote-shift-btn" data-days="7">+7 dias</button>
                </div>
            </div>

            <label class="lote-checkbox-row" for="lote_deslocar_posteriores">
                <input type="checkbox" id="lote_deslocar_posteriores"/>
                <span>Deslocar também todas as datas posteriores pelo mesmo intervalo (efeito cascata)</span>
            </label>

            <label class="lote-checkbox-row" id="wrapper_lote_pular_bloqueios" for="lote_pular_bloqueios" style="display:none;">
                <input type="checkbox" id="lote_pular_bloqueios" checked/>
                <span>Na cascata, pular datas bloqueadas/feriados configurados nas Opções</span>
            </label>

            <div class="lote-field">
                <label for="lote_novo_horario">Alterar horário (opcional)</label>
                <input type="time" id="lote_novo_horario"/>
                <span class="lote-field-hint">Deixe em branco para manter o horário original de cada partida.</span>
            </div>

            <div id="lote_preview_box" class="lote-preview-box"></div>

            <div class="modal-remarcar-actions">
                <button type="button" id="btn-cancelar-remarcar" class="btn-remarcar-cancelar">Cancelar</button>
                <button type="button" id="btn-confirmar-remarcar-lote" class="btn-remarcar-confirmar">
                    <span class="material-symbols-outlined" style="font-size:1.1rem;">event_available</span>
                    Aplicar Remarcação
                </button>
            </div>
        </div>
    </div>
</main>

<?php
} else {
    echo "Usuário, por favor refaça o login.";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
