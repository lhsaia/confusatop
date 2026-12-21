<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

$idCompeticao = $_GET['id'];

include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/export_torneios.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");

$database = new Database();
$db = $database->getConnection();

$pais = new Pais($db);
$time = new Time($db);
$torneio = new ExportTorneio($db);
$competicao = new Competicao_clube($db);

$info = $competicao->readInfo($idCompeticao);
if (!$info) {
	die("Competição não encontrada.");
}
$nome_competicao = $info['nome'] ?? '';
$ano_competicao = $info['ano'] ?? '';
$sede_competicao = $info['sede'] ?? '';
$federacao_competicao = $info['federacao'] ?? '';
$federacao_id = $info['federacaoId'] ?? 0;
$logo_competicao = $info['logo'] ?? '';
$genero_competicao = $info['genero'] ?? '';
$dono_competicao = $info['dono'] ?? '';

$tipo_competicao_escopo = intval($info['tipo'] ?? 0);
$is_nacional = ($tipo_competicao_escopo === 1);
$pais_nacional_id = intval($info['sedeId'] ?? 0);
$pais_nacional_nome = $info['sedeNome'] ?? '';

$options = $competicao->getOptions($idCompeticao);
require_once $_SERVER['DOCUMENT_ROOT'] . "/competicoes/formato_helper.php";
$configFormato = normalizarConfigFormato(isset($options['config_formato']) ? $options['config_formato'] : null, isset($options['tipocompeticao']) ? intval($options['tipocompeticao']) : 0, $ano_competicao);

// query caixa de seleção países
$stmtPais = $pais->read(null,null,false,true);
$listaPaises = array();
while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
    extract($row_pais);
    $addArray = array($id, $nome, $federacao, $dono, $bandeira);
	if($is_nacional){
		if($addArray[0] == $pais_nacional_id){
			$listaPaises[] = $addArray;
		}
	} else {
		if($addArray[2] == $federacao_id || $federacao_id == 0){
			$listaPaises[] = $addArray;
		}
	}
}

// query caixa de seleção torneios
$stmtTorneio = $torneio->readAll();
$listaTorneios = array();
while ($row_torneios = $stmtTorneio->fetch(PDO::FETCH_ASSOC)){
    extract($row_torneios);
    $addArray = array($ID, $Nome, $Federacao, $Genero, $NumParticipantes, $Participantes, $Sede);
    $listaTorneios[] = $addArray;
}

// query caixa de seleção times

$stmtTime = $time->read(null,false,true);
$listaTimes = array();
while ($row_times = $stmtTime->fetch(PDO::FETCH_ASSOC)){
    extract($row_times);
    $addArray = array($id, $nome, $paisTime, $Sexo, $nomePais, $escudo);
	if($addArray[3] == $genero_competicao){
		if(!$is_nacional || $addArray[2] == $pais_nacional_id){
			$listaTimes[] = $addArray;
		}
	}
    
}

// Get information from tournament
$stmtLista = $competicao->carregarListaTimes($idCompeticao);
$listaCompeticao = array();
while ($row_lista = $stmtLista->fetch(PDO::FETCH_ASSOC)){
    extract($row_lista);
    $addArray = array($pais_time);
	$listaCompeticao[$codigo_time] = $addArray;
}


include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Lista de Times";
$css_filename = "home_redesign";
$aux_css = "lista_times_redesign";
$css_login = 'login';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
?>
<main class="propostas-container">
    <div id='errorbox'></div>
    <div class="propostas-card">
        <h2 class="propostas-title"><?php echo $page_title; ?></h2>
        <hr>
        
        <?php if($is_nacional): ?>
            <div class="bulk-country-bar" style="background: rgba(2, 132, 199, 0.06); border-color: rgba(2, 132, 199, 0.25);">
                <div class="bulk-country-left" style="width: 100%;">
                    <span class="material-symbols-outlined icon-bulk" style="color: #0284c7;">flag</span>
                    <span class="bulk-title" style="color: #0369a1; font-size: 0.95rem;">
                        <strong>Competição Nacional:</strong> Vagas vinculadas exclusivamente a <strong><?php echo htmlspecialchars($pais_nacional_nome ?: 'País Sede'); ?></strong>. (Importação de arquivos YMT desabilitada)
                    </span>
                </div>
            </div>
        <?php else: ?>
            <?php $can_bulk_edit = ((isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1) || (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $dono_competicao) || !empty($_SESSION['impersonated'])); ?>
            <div class="bulk-country-bar">
                <div class="bulk-country-left">
                    <span class="material-symbols-outlined icon-bulk">public</span>
                    <span class="bulk-title">Definir mesmo país para todas as vagas:</span>
                    <select id="bulk_selecao_pais" class="smallform selecaoPaisBulk" <?php echo $can_bulk_edit ? '' : 'disabled'; ?>>
                        <option data-flag="flag.png" value="0">Selecione o país...</option>
                        <?php foreach($listaPaises as $p): ?>
                            <option data-flag="<?php echo htmlspecialchars($p[4]); ?>" data-dono="<?php echo htmlspecialchars($p[3]); ?>" data-federacao="<?php echo htmlspecialchars($p[2]); ?>" value="<?php echo htmlspecialchars($p[0]); ?>"><?php echo htmlspecialchars($p[1]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" id="btn_aplicar_pais_todos" class="btn-bulk-country" <?php echo $can_bulk_edit ? '' : 'disabled'; ?> title="Atribuir este país para todas as vagas da competição">
                    <span class="material-symbols-outlined" style="font-size: 1.1rem;">done_all</span>
                    <span>Aplicar a todos</span>
                </button>
            </div>
        <?php endif; ?>

        <?php $random_loader = rand(1,5); ?>
        <div id='loading'><img src='/images/loaders/loader_style<?php echo $random_loader; ?>.gif'/></div>
        
        <div id='quadro_equipes_torneio'>
            <!-- Vagas carregadas via JS -->
        </div>
        <div style="margin-top: 30px;">
            <a href="competitionstatus.php?id=<?php echo $idCompeticao; ?>" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;" onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
                ← Voltar para a Competição
            </a>
        </div>
    </div>

<style>
.par_pais_equipe.vaga-alterada {
    border-left: 5px solid #0284c7 !important;
    background: rgba(2, 132, 199, 0.04) !important;
    box-shadow: 0 4px 14px rgba(2, 132, 199, 0.12) !important;
}
@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>

</main>

<!-- Modal de Verificação de Integridade -->
<div id="modalVerificacaoTime" class="modal-verificacao-overlay">
    <div class="modal-verificacao-card">
        <div class="modal-verificacao-header">
            <h3 id="modalVerificacaoTitulo">
                <span class="material-symbols-outlined">fact_check</span>
                <span>Verificação de Integridade</span>
            </h3>
            <button type="button" class="modal-verificacao-close" id="btnFecharModalVerificacao">&times;</button>
        </div>
        <div class="modal-verificacao-body" id="modalVerificacaoConteudo">
            <!-- Conteúdo dinâmico via JS -->
        </div>
        <div class="modal-verificacao-footer">
            <button type="button" class="modal-verificacao-btn-fechar" id="btnOkModalVerificacao">Fechar</button>
        </div>
    </div>
</div>
<?php
 
 ?>

<link href="https://cdn.jsdelivr.net/npm/select2@4.0.12/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.0.12/dist/js/select2.min.js"></script>

<script>

function showToast(msg, type = 'error') {
	var isError = (type === 'error' || type === 'danger');
	var isSuccess = (type === 'success');
	var color = isSuccess ? '#059669' : isError ? '#dc2626' : '#0284c7';
	var icon = isSuccess ? '✓' : isError ? '⚠' : 'ℹ';
	
	var toast = $('<div>').css({
		position: 'fixed',
		top: '80px',
		right: '24px',
		zIndex: 999999,
		background: color,
		color: '#ffffff',
		padding: '14px 20px',
		borderRadius: '12px',
		fontFamily: 'Montserrat, sans-serif',
		fontWeight: '600',
		fontSize: '0.9rem',
		lineHeight: '1.45',
		boxShadow: '0 8px 30px rgba(0,0,0,0.25)',
		maxWidth: 'min(480px, calc(100vw - 48px))',
		minWidth: '280px',
		width: 'max-content',
		display: 'block',
		whiteSpace: 'normal',
		wordBreak: 'normal',
		opacity: 0,
		transition: 'opacity 0.3s cubic-bezier(0.4, 0, 0.2, 1)',
		boxSizing: 'border-box'
	}).html('<div style="display:flex; align-items:flex-start; gap:10px; width:100%;"><span style="font-size:1.25rem; flex-shrink:0; line-height:1.2;">' + icon + '</span><div style="flex:1; min-width:0; color:#ffffff; font-size:0.88rem; font-weight:500;">' + msg + '</div><span style="cursor:pointer; margin-left:8px; font-size:1.3rem; line-height:1; opacity:0.8;" onclick="$(this).parent().parent().remove();">&times;</span></div>');

	$('body').append(toast);
	setTimeout(function() { toast.css('opacity', 1); }, 10);
	
	var timeout = isError ? 9000 : 3500;
	setTimeout(function() {
		toast.css('opacity', 0);
		setTimeout(function() { toast.remove(); }, 350);
	}, timeout);
}

$( document ).ready(function(){

	 $("#toolbar").html(
		'<div id="verificar_todos_times" title="Verificar integridade de todos os times da competição"><span class="material-symbols-outlined">fact_check</span><span>Verificar Todos os Times</span></div>' +
		'<div id="gerar_tabela"><span class="material-symbols-outlined">grid_view</span><span>Gerar Tabela</span></div>'
	 );
	 
	 $(document).on('click', '#gerar_tabela', function(){
		if(confirm("Deseja gerar a tabela de jogos? Isso apagará os jogos atuais desta competição!")){
			$('#loading').show();
			$.ajax({
				url: "gerar_tabela.php",
				method: "POST",
				data: {id: '<?php echo $idCompeticao ?>', tipo: '<?php echo isset($options['tipocompeticao']) ? (int)$options['tipocompeticao'] : 0; ?>'},
				success: function(data){
					$('#loading').hide();
					try {
						let res = typeof data === 'object' ? data : JSON.parse(data);
						if(res.success){
							alert("Sucesso! Foram gerados " + (res.total_jogos || 0) + " jogos. Redirecionando para os jogos...");
							window.location.href = 'listajogos.php?id=<?php echo $idCompeticao ?>';
						} else {
							alert("Erro ao gerar tabela: " + res.error);
						}
					} catch(err) {
						alert("Erro no parse do servidor: " + data);
					}
				},
				error: function(xhr, status, error){
					$('#loading').hide();
					alert("Erro de conexão ao gerar tabela: " + error);
				}
			});
		}
	});

	var codigo_competicao = '<?php echo $idCompeticao ?>';
	var numero_times = '<?php echo $options['numero_times'] ?>';
	var is_nacional = <?php echo $is_nacional ? 'true' : 'false'; ?>;
	var pais_nacional_id = parseInt('<?php echo (int)$pais_nacional_id; ?>') || 0;
	var lista_paises = <?php echo json_encode($listaPaises) ?>;
	var lista_times = <?php echo json_encode($listaTimes) ?>;
	var configFormatoComp = <?php echo json_encode($configFormato) ?>;
	function getSlotDisplayLabel(sVal) {
		let tipo = parseInt('<?php echo isset($options['tipocompeticao']) ? (int)$options['tipocompeticao'] : 0; ?>');
		if (tipo === 3 && configFormatoComp && configFormatoComp.conferencias) {
			let m = /^([ABCD])(\d+)$/i.exec(sVal);
			if (m) {
				let d = m[1].toUpperCase();
				let confObj = (d === 'A' || d === 'B') ? configFormatoComp.conferencias['1'] : configFormatoComp.conferencias['2'];
				let divNome = (confObj && confObj.divisoes && confObj.divisoes[d]) ? confObj.divisoes[d] : ('Divisão ' + d);
				return sVal + " (" + (confObj ? confObj.nome : '') + " - " + divNome + ")";
			}
		}
		return "Slot " + sVal;
	}
	var dono_competicao = '<?php echo $dono_competicao ?>';
	// console.log("Total de times disponíveis carregados:", lista_times.length);
	// console.log("O time 817 está na lista?", lista_times.find(t => t[0] == 817));
	
	 var logged ='<?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true){
		echo "true";
	 } else {
		echo "false";
	 };?>';
	 
  var admin ='<?php if((isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1) || (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $dono_competicao) || !empty($_SESSION['impersonated'])){
	echo "true";
 } else {
	echo "false";
 };?>';
 
   var user_id ='<?php if(isset($_SESSION['user_id']) ){
	echo $_SESSION['user_id'];
 } else {
	echo $_SESSION['user_id'];
 };?>';
	
	var localData = [];
	load_data();

	
	function load_data(callback){
		let savedScrollY = $(window).scrollTop();
		$('#loading').show(); 
		$.ajax({
			url:"refresh_team_list.php",
			method:"POST",
			cache:false,
			data:{codigo_competicao:codigo_competicao},
			success:function(data){
				$('#loading').hide();  // hide loading indicator
				if(typeof data === 'object'){
					localData = data;
				} else {
					try {
						localData = JSON.parse(data);
					} catch(e) {
						console.error("Erro no parse dos dados:", e, data);
						localData = [];
					}
				}
				update_table();
				if (savedScrollY > 0) {
					setTimeout(function() {
						$(window).scrollTop(savedScrollY);
					}, 20);
				}
				if (typeof callback === 'function') callback();
			},
			error:function(xhr, status, error){
				$('#loading').hide();
				console.error("Erro AJAX refresh_team_list:", error);
			}
		});
	}

	function getSlotLabel(i) {
		let tipo = parseInt('<?php echo isset($options['tipocompeticao']) ? (int)$options['tipocompeticao'] : 0; ?>');
		let numGrupos = parseInt('<?php echo (isset($options['num_grupos']) && (int)$options['num_grupos'] > 0) ? (int)$options['num_grupos'] : 4; ?>');
		let timesPorGrupo = parseInt('<?php echo (isset($options['times_por_grupo']) && (int)$options['times_por_grupo'] > 0) ? (int)$options['times_por_grupo'] : 4; ?>');
		let totalTimes = parseInt(numero_times);
		
		if (tipo === 0) { // Misto
			let capacidade = numGrupos * timesPorGrupo;
			let tot = Math.max(totalTimes, capacidade);
			let excedente = tot > capacidade ? (tot - capacidade) : 0;
			let numPreliminar = excedente * 2;
			if (i <= numPreliminar) {
				return "P" + i;
			} else {
				let groupVaga = i - numPreliminar - 1;
				let g = Math.floor(groupVaga / timesPorGrupo);
				let k = (groupVaga % timesPorGrupo) + 1;
				let letra = String.fromCharCode(65 + g);
				return letra + k;
			}
		} else {
			if (tipo === 3) {
				let nPorDiv = Math.max(2, Math.floor(Math.max(8, totalTimes) / 4));
				let divs = ['A', 'B', 'C', 'D'];
				let dIdx = Math.min(3, Math.floor((i - 1) / nPorDiv));
				let posDiv = ((i - 1) % nPorDiv) + 1;
				return divs[dIdx] + posDiv;
			}
			return "Slot " + i;
		}
	}

	function getAllAvailableSlots() {
		let allSlots = [];
		for(let k = 1; k <= numero_times; k++) {
			allSlots.push(getSlotLabel(k));
		}
		return allSlots;
	}

	function update_table(){

    //criar tabela dinamicamente
    var tbl = '';
	var status_time = '';
	var cor_status = '';
	var font_status = '';
	let adminStatus = (admin === "true" || parseInt(dono_competicao) === parseInt(user_id)) ? "" : "disabled";
	
	for (var i = 1; i <= numero_times; i++) {
		var status_time = '';
		var cor_status = '';
		var font_status = '';
		
		let matchData = localData.find(element => parseInt(element.codigo_time) === parseInt(i));
		if(matchData){
			var checkTeam = (parseInt(matchData.has_team) === 1);
			// console.log("Vaga "+i+" | has_team:", matchData.has_team, " | Resultado:", checkTeam);
			if (checkTeam){
				status_time = 'Time pronto';
				cor_status = 'rgba(52, 211, 153, 0.1)';
				font_status = '#059669';
			} else {
				status_time = 'Aguardando time';
				cor_status = 'rgba(251, 191, 36, 0.1)';
				font_status = '#d97706';
			}
		} else {
			status_time = 'Aguardando país';
			cor_status = 'rgba(56, 189, 248, 0.1)';
			font_status = '#0284c7';
		}

		// Dropdown de Slot / Posição do Sorteio
		let currentSlot = (matchData && matchData.slot) ? matchData.slot : '';
		let isSlotLocked = (currentSlot !== '');
		let slotDisabled = (adminStatus === "disabled" || isSlotLocked) ? "disabled" : "";
		let slotClass = isSlotLocked ? "smallform selecaoSlot slot-definido" : "smallform selecaoSlot";
		let slotTitle = isSlotLocked ? (getSlotDisplayLabel(currentSlot) + " definido e bloqueado") : "Definir slot do sorteio";
		let slotOptions = "<option value=''>Definir Slot...</option>";
		let allSlots = getAllAvailableSlots();
		$.each(allSlots, function(sIdx, sVal){
			let isSelected = (currentSlot === sVal) ? " selected " : "";
			let inUseBy = localData.find(el => parseInt(el.codigo_time) !== parseInt(i) && el.slot === sVal);
			if (inUseBy) {
				slotOptions += "<option value='" + sVal + "' disabled>" + getSlotDisplayLabel(sVal) + " (Vaga #" + inUseBy.codigo_time + ")</option>";
			} else {
				slotOptions += "<option value='" + sVal + "'" + isSelected + ">" + (isSlotLocked ? getSlotDisplayLabel(sVal) + " ✓" : getSlotDisplayLabel(sVal)) + "</option>";
			}
		});

		// geração da tabela
		var selectedOwner = 0;
		var selectedCountry = is_nacional ? pais_nacional_id : 0;
		tbl += "<div class='par_pais_equipe' id='par_pais_equipe"+i+"'>";
			tbl += "<span class='slot-badge'>Vaga #" + i + "</span>";
			
			let countryDisabled = (is_nacional || adminStatus === "disabled") ? "disabled" : "";
			tbl += "<select id='selecaoPais"+i+"' name='pais"+i+"' class='smallform selecaoPais' placeholder='País...' "+countryDisabled+">";
				if(!is_nacional){
					tbl += "<option data-flag='flag.png' value=0 >Selecione o país...</option>";
				}
				$.each(lista_paises, function(index, val){
					if((matchData && val[0] == matchData.pais_time) || (is_nacional && val[0] == pais_nacional_id)){
						var selected = " selected ";
						selectedOwner = val[3];
						selectedCountry = val[0];
					} else {
						var selected = "";
					}
					tbl += "<option data-flag='"+val[4]+"' data-dono='"+val[3]+"' data-federacao='"+val[2]+"' value='"+val[0]+"' "+selected+">"+val[1]+"</option>";
				});
			tbl += "</select>";

			let disabledStatus = (admin === "true" || parseInt(dono_competicao) === parseInt(user_id) || selectedOwner == user_id) ? "" : "disabled";
			tbl += "<select id='selecaoTime"+i+"' name='equipe"+i+"' class='smallform selecaoTime' placeholder='Equipe...' "+disabledStatus+">";
				tbl += "<option data-flag='/images/escudos/0.png' value=0>Selecione o time...</option>";
				
				var timesUsadosOutrasVagas = [];
				if(Array.isArray(localData)){
					timesUsadosOutrasVagas = localData
						.filter(function(d){ return d.codigo_time != i && d.id_time_portal; })
						.map(function(d){ return parseInt(d.id_time_portal); });
				}

				$.each(lista_times, function(index, val){
					if(val[2] == selectedCountry){
						var isCurrentTeam = (matchData && val[0] == matchData.id_time_portal);
						if(!isCurrentTeam && timesUsadosOutrasVagas.indexOf(parseInt(val[0])) !== -1){
							return; // Oculta time já selecionado em outra vaga desta competição
						}
						var selectedTeam = isCurrentTeam ? " selected " : "";
						tbl += "<option data-flag='/images/escudos/"+val[5]+"' data-genero='"+val[3]+"' data-pais='"+val[2]+"' value='"+val[0]+"' "+selectedTeam+">"+val[1]+"</option>";
					}
				});
				if(matchData && matchData.has_team == 1 && matchData.id_time_portal == null){
					tbl += "<option data-flag='0.png'  value='' selected>Teste</option>";
				}
			tbl += "</select>";
  
			tbl += "<select id='selecaoSlot"+i+"' name='slot"+i+"' class='"+slotClass+"' data-vaga='"+i+"' "+slotDisabled+" title='"+slotTitle+"'>"+slotOptions+"</select>";
			if(!is_nacional){
				tbl += "<span class='fileUploader ui-button ui-widget'>Importar .ymt temporário</span><input id='import_team"+i+"' type='file' accept='.ymt' value='Importar .ymt temporário' hidden class='hiddenInput import_team' />";
			}
			tbl += "<input id='update_team"+i+"' type='submit' value='Salvar' class='ui-button ui-widget update_team' disabled/>";
			if((admin === "true" || parseInt(dono_competicao) === parseInt(user_id)) && matchData && matchData.id_time_portal && parseInt(matchData.id_time_portal) > 0){
				tbl += "<button type='button' id='sync_team"+i+"' class='sync_team' data-vaga='"+i+"' data-time-portal='"+matchData.id_time_portal+"' data-pais-id='"+selectedCountry+"' title='Ressincronizar dados deste time com o portal'><span class='material-symbols-outlined' style='font-size:1.15rem; line-height:1;'>sync</span></button>";
			}
			tbl += "<button type='button' id='verificar_time"+i+"' class='verificar_team' data-vaga='"+i+"' title='Verificar integridade deste time (elenco, técnico, escalação, estádio)'><span class='material-symbols-outlined' style='font-size:1.15rem; line-height:1;'>fact_check</span></button>";
			tbl += "<span class='status_competicao' style='background-color:"+cor_status+" !important; color:"+font_status+" !important; border: 1px solid "+font_status+"20 !important;'>" +status_time + "</span>";
			
		tbl += "</div>";
	}
	
	    //mostrar dados da tabela
    $(document).find('#quadro_equipes_torneio').html(tbl);
    init_page_elements();
}

function init_page_elements(){
		$(".selecaoPais").select2({
			templateResult: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || 'flag.png';
				var baseUrl = "/images/bandeiras/";
				return $('<span><img src="' + baseUrl + flag + '" class="bandeira" /><span class="opcaoPaisNome"> ' + country.text + '</span></span>');
			},
			templateSelection: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || 'flag.png';
				var baseUrl = "/images/bandeiras/";
				return $('<span><img src="' + baseUrl + flag + '" id="bs01" class="bandeiraSelect" /><span> ' + country.text + '</span></span>');
			},
			width:'resolve'
		});
		
		$(".selecaoTime").select2({
			templateResult: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || '/images/escudos/0.png';
				return $('<span><img src="' + flag + '" class="bandeira" /><span class="opcaoPaisNome"> ' + country.text + '</span></span>');
			},
			templateSelection: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || '/images/escudos/0.png';
				return $('<span><img src="' + flag + '" id="bs01" class="bandeiraSelect" /><span> ' + country.text + '</span></span>');
			},
			width:'resolve'
		});
		$(".selecaoPaisBulk").select2({
			templateResult: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || 'flag.png';
				var baseUrl = "/images/bandeiras/";
				return $('<span><img src="' + baseUrl + flag + '" class="bandeira" /><span class="opcaoPaisNome"> ' + country.text + '</span></span>');
			},
			templateSelection: function (country) {
				if (!country.id || !country.element) return country.text;
				var flag = $(country.element).attr('data-flag') || $(country.element).data('flag') || 'flag.png';
				var baseUrl = "/images/bandeiras/";
				return $('<span><img src="' + baseUrl + flag + '" id="bs01" class="bandeiraSelect" /><span> ' + country.text + '</span></span>');
			},
			width:'resolve'
		});

        // Prevenir salto de scroll do Select2 ao fechar/selecionar
        $('.selecaoPais, .selecaoTime, .selecaoPaisBulk').on('select2:closing select2:close', function (e) {
            let currentScroll = $(window).scrollTop();
            setTimeout(function() {
                $(window).scrollTop(currentScroll);
            }, 1);
        });

        $(".selecaoPais").trigger("change", true);
}

// Ação em massa: Aplicar país a todas as vagas
$(document).on("click", "#btn_aplicar_pais_todos", function(e){
    e.preventDefault();
    var pais_id = $("#bulk_selecao_pais").val();
    var pais_nome = $("#bulk_selecao_pais option:selected").text().trim();
    
    if(!pais_id || pais_id == '0'){
        alert("Por favor, selecione um país para aplicar a todas as vagas.");
        return;
    }
    
    if(!confirm("Deseja realmente definir o país '" + pais_nome + "' para TODAS as vagas desta competição?")){
        return;
    }
    
    $('#loading').show();
    
    var formData = new FormData();
    formData.append('tipo_alteracao', 3);
    formData.append('codigo_competicao', codigo_competicao);
    formData.append('pais_time', pais_id);
    formData.append('numero_times', numero_times);
    
    $.ajax({
        type: 'POST',
        url: 'alterar_times_competicao.php',
        data: formData,
        dataType: 'json',
        processData: false,
        contentType: false,
        cache: false
    }).done(function(res) {
        $('#loading').hide();
        if(res.success){
            showToast("País aplicado a todas as vagas com sucesso!", "success");
            load_data();
        } else {
            showToast("Não foi possível aplicar o país em lote:<br>" + (res.errors || res.error || "Erro desconhecido"), 'error');
        }
    }).fail(function(xhr, status, error) {
        $('#loading').hide();
        showToast("Houve um erro não esperado ao aplicar o país em todas as vagas.", 'error');
    });
});

// Event Delegation
$(document).on("change", ".selecaoSlot", function(){
    let vaga = $(this).data('vaga');
    let newSlot = $(this).val();
    if(!newSlot) return;

    if(!confirm("Confirmar a atribuição do Slot " + newSlot + " para esta vaga? Após definido, o slot será bloqueado e preencherá os jogos automaticamente.")){
        $(this).val('');
        return;
    }

    $('#loading').show();
    $.ajax({
        url: "salvar_slot_time.php",
        method: "POST",
        data: {
            id_competicao: codigo_competicao,
            codigo_time: vaga,
            slot: newSlot
        },
        dataType: "json",
        success: function(res){
            $('#loading').hide();
            if(res.success){
                load_data();
            } else {
                alert("Erro ao definir slot: " + (res.error || "Desconhecido"));
                load_data();
            }
        },
        error: function(xhr, status, error){
            $('#loading').hide();
            alert("Erro de conexão ao definir slot: " + error);
        }
    });
});

// Event Delegation
function updateBulkFloatingBar() {
    var alteredRows = $('.par_pais_equipe.vaga-alterada');
    var count = alteredRows.length;
    var bar = $('#floating-bulk-save-bar');

    if (count > 0) {
        if (bar.length === 0) {
            var barHtml = '<div id="floating-bulk-save-bar" class="floating-batch-actions">' +
                '<div class="floating-batch-info">' +
                '<span class="material-symbols-outlined" style="color:#38bdf8;">checklist</span>' +
                '<span>Vagas alteradas:</span>' +
                '<span class="floating-batch-badge" id="bulk-altered-count">' + count + '</span>' +
                '</div>' +
                '<button type="button" id="btn-salvar-todas-vagas" class="btn-batch-save">' +
                '<span class="material-symbols-outlined">done_all</span> Salvar Todas as Vagas' +
                '</button>' +
                '<button type="button" id="btn-cancelar-todas-vagas" class="btn-batch-cancel">' +
                '<span class="material-symbols-outlined">restart_alt</span> Descartar' +
                '</button>' +
                '</div>';
            $('body').append(barHtml);
        } else {
            $('#bulk-altered-count').text(count);
            bar.fadeIn(200);
        }
    } else {
        if (bar.length > 0) {
            bar.fadeOut(200);
        }
    }
}

$(document).on("change", ".selecaoTime", function(){
    var tbl_row = $(this).closest('.par_pais_equipe');
    tbl_row.find('.update_team').prop("disabled", false);
    tbl_row.addClass('vaga-alterada');
    updateBulkFloatingBar();
});

$(document).on("change", ".selecaoPais", function(e, unlock){
    var tbl_row = $(this).closest('.par_pais_equipe');
    if(!unlock) {
        tbl_row.find('.update_team').prop("disabled", false);
        tbl_row.addClass('vaga-alterada');
        updateBulkFloatingBar();
    }
    
    var donoPais = $(this).find(':selected').data('dono');
    if(admin === "true" || parseInt(dono_competicao) === parseInt(user_id) || parseInt(user_id) === parseInt(donoPais)){
        tbl_row.find('.selecaoTime').prop("disabled", false);
    } else {
        tbl_row.find('.selecaoTime').prop("disabled", true);
    }
    
    
    var codigo_time = parseInt($(this).attr('id').replace( /^\D+/g, ''));
    var pais_selecionado = parseInt($(this).val());
    var opt = "<option data-flag='/images/escudos/0.png' value=0>Selecione o time...</option>";
    
    var timesUsadosOutrasVagas = [];
    $(".selecaoTime").each(function(){
        var otherSlot = parseInt($(this).attr('id').replace(/^\D+/g, ''));
        var otherVal = parseInt($(this).val());
        if(otherSlot !== codigo_time && otherVal > 0 && otherVal !== 99999999) {
            timesUsadosOutrasVagas.push(otherVal);
        }
    });
    if(Array.isArray(localData)){
        localData.forEach(function(d){
            if(d.codigo_time != codigo_time && d.id_time_portal){
                var tid = parseInt(d.id_time_portal);
                if(timesUsadosOutrasVagas.indexOf(tid) === -1) timesUsadosOutrasVagas.push(tid);
            }
        });
    }

    $.each(lista_times, function(index, val){
        if(val[2] == pais_selecionado){
            var match = localData.find(element => element.codigo_time == codigo_time);
            var isCurrentTeam = (match && val[0] == match.id_time_portal);
            if(!isCurrentTeam && timesUsadosOutrasVagas.indexOf(parseInt(val[0])) !== -1){
                return; // Oculta time já selecionado em outra vaga
            }
            var selectedTeam = isCurrentTeam ? " selected " : "";
            opt += "<option data-flag='/images/escudos/"+val[5]+"' data-genero='"+val[3]+"' data-pais='"+val[2]+"' value='"+val[0]+"' "+selectedTeam+">"+val[1]+"</option>";
        }
    });
    
    var currentMatch = localData.find(element => element.codigo_time == codigo_time);
    if(currentMatch && currentMatch.has_team == 1 && currentMatch.id_time_portal == null){
        $.ajax({
            url:"lerTimeExterno.php",
            method:"POST",
            cache:false,
            data:{codigo_time:codigo_time, codigo_competicao:codigo_competicao},
            success:function(data){
                var new_data = (typeof data === 'object') ? data : JSON.parse(data);
                opt += "<option data-flag='"+new_data.Escudo+"'  value='99999999' selected>"+new_data.Nome+" (externo)</option>";
                $("#selecaoTime" + codigo_time ).html(opt).trigger('change.select2');
            }
        });
    } else {
        $("#selecaoTime" + codigo_time).html(opt).trigger('change.select2');
    }
});
	
$(document).on("click", ".update_team", function(e){
		e.preventDefault();
		$('#loading').show(); 
		var codigo_time = parseInt($(this).attr('id').replace( /^\D+/g, ''));
		var tbl_row =  $(this).closest('.par_pais_equipe');
		var pais_time = tbl_row.find('.selecaoPais').val();
		if($("#selecaoTime" + codigo_time).val() === '0' && $("#selecaoPais" + codigo_time).val() != 0){
			formData = new FormData();
			formData.append('tipo_alteracao',0);
			formData.append('codigo_time',codigo_time);
			formData.append('codigo_competicao',codigo_competicao);
			formData.append('pais_time',pais_time);
			
			// console.log("Enviando TIPO 0 (Apenas País)");
			$.ajax({
                type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
                url         : 'alterar_times_competicao.php', // the url where we want to POST
                data        : formData, // our data object
                dataType    : 'json', // what type of data do we expect back from the server
                processData: false,
                contentType: false,
                cache: false
            }).done(function(new_response) {
				// console.log("Resposta TIPO 0:", new_response);
                if(new_response.success){
					showToast("País alterado com sucesso!", "success");
					load_data();
                } else {
					showToast("Não foi possível realizar a alteração:<br>" + new_response.errors, 'error');
                }
			}).fail(function(new_response) {
                  showToast("Houve um erro não esperado, por favor contacte o admin.", 'error');
                }).always(function(){
							tbl_row.find('.update_team').prop("disabled", "disabled");
						});
		} else if ($("#selecaoTime" + codigo_time).val() != '0' && $("#selecaoPais" + codigo_time).val() != '0') {
			var time_portal = tbl_row.find('.selecaoTime').val();
			formData = new FormData();
			formData.append('tipo_alteracao',1);
			formData.append('codigo_time',codigo_time);
			formData.append('codigo_competicao',codigo_competicao);
			formData.append('pais_time',pais_time);
			formData.append('time_portal',time_portal);
			formData.append('num_equipes',0);
			formData.append('codigo_genero', '<?php echo $genero_competicao ?>');
			formData.append('codigo_sede',pais_time);
			formData.append('codigo_federacao', '<?php echo $federacao_id ?>');
			formData.append('array_times',time_portal);
			
			
			// for (var key of formData.entries()) {
				// console.log(key[0] + ', ' + key[1]);
			// }
			
			// console.log("Enviando TIPO 1 (País + Time)");
						$.ajax({
                type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
                url         : '/export/verificar_exportacao.php', // the url where we want to POST
                data        : formData, // our data object
                dataType    : 'json', // what type of data do we expect back from the server
                processData: false,
                contentType: false,
                cache: false
            }).done(function(new_response) {
				// console.log("Resposta verificar_exportacao:", new_response);
                if(new_response.success){
					
					$.ajax({
						type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
						url         : 'alterar_times_competicao.php', // the url where we want to POST
						data        : formData, // our data object
						dataType    : 'json', // what type of data do we expect back from the server
						processData: false,
						contentType: false,
						cache: false
					}).done(function(new_response) {
						// console.log("Resposta Final alterar_times_competicao:", new_response);
						if(new_response.success){
							
							showToast("Time inserido com sucesso!", "success");
							load_data();
							
						} else {
							$('#loading').hide();
							showToast("Não foi possível inserir o time:<br>" + new_response.errors, 'error');
							
						}
					}).fail(function(new_response) {
						  showToast("Houve um erro não esperado, por favor contacte o admin.", 'error');
						}).always(function(){
							tbl_row.find('.update_team').prop("disabled", "disabled");
						});
					
                } else {
					$('#loading').hide();
					showToast("Não foi possível inserir o time:<br>" + new_response.errors, 'error');
					
                }
			}).fail(function(new_response) {
                  showToast("Houve um erro não esperado, por favor contacte o admin.", 'error');
                });
			
		}
	});
	
	
// Salvar todas as vagas alteradas em lote
$(document).on('click', '#btn-salvar-todas-vagas', function(e){
    e.preventDefault();
    var alteredRows = $('.par_pais_equipe.vaga-alterada');
    if (alteredRows.length === 0) return;

    var vagasPayload = [];
    var timesParaConferir = [];
    var temVagaIncompleta = false;

    alteredRows.each(function(){
        var row = $(this);
        var vIndex = parseInt(row.attr('id').replace(/^\D+/g, ''));
        var pId = parseInt(row.find('.selecaoPais').val()) || 0;
        var tId = parseInt(row.find('.selecaoTime').val()) || 0;

        if (pId > 0 && tId > 0 && tId !== 99999999) {
            timesParaConferir.push(tId);
            vagasPayload.push({
                codigo_time: vIndex,
                pais_time: pId,
                time_portal: tId
            });
        } else if (pId > 0 && tId === 0) {
            // Apenas atribuição de país sem time
            vagasPayload.push({
                codigo_time: vIndex,
                pais_time: pId,
                time_portal: 0
            });
        }
    });

    if (vagasPayload.length === 0) {
        showToast("Nenhuma vaga com dados válidos para salvar.", "error");
        return;
    }

    var $btn = $(this);
    $btn.prop('disabled', true).html('<span class="material-symbols-outlined" style="animation:spin 1s linear infinite;">sync</span> Salvando...');
    $('#loading').show();

    // 1. Se houver times selecionados, realiza conferência prévia via verificar_exportacao
    function executarGravacaoEmLote() {
        var formDataBulk = new FormData();
        formDataBulk.append('tipo_alteracao', 'bulk_salvar_times');
        formDataBulk.append('codigo_competicao', codigo_competicao);
        formDataBulk.append('vagas', JSON.stringify(vagasPayload));

        $.ajax({
            type: 'POST',
            url: 'alterar_times_competicao.php',
            data: formDataBulk,
            dataType: 'json',
            processData: false,
            contentType: false,
            cache: false
        }).done(function(res) {
            $('#loading').hide();
            $btn.prop('disabled', false).html('<span class="material-symbols-outlined">done_all</span> Salvar Todas as Vagas');
            if (res.success) {
                showToast("✓ " + (res.message || "Vagas salvas com sucesso!"), "success");
                load_data(function(){
                    updateBulkFloatingBar();
                });
            } else {
                showToast("Não foi possível salvar as vagas:<br>" + (res.errors || res.error || "Erro desconhecido"), 'error');
            }
        }).fail(function(xhr, status, error) {
            $('#loading').hide();
            $btn.prop('disabled', false).html('<span class="material-symbols-outlined">done_all</span> Salvar Todas as Vagas');
            showToast("Houve um erro de comunicação ao salvar as vagas em lote.", 'error');
        });
    }

    if (timesParaConferir.length > 0) {
        var formDataVerif = new FormData();
        formDataVerif.append('tipo_alteracao', 1);
        formDataVerif.append('codigo_competicao', codigo_competicao);
        formDataVerif.append('codigo_genero', '<?php echo $genero_competicao ?>');
        formDataVerif.append('codigo_federacao', '<?php echo $federacao_id ?>');
        formDataVerif.append('array_times', timesParaConferir.join(','));

        $.ajax({
            type: 'POST',
            url: '/export/verificar_exportacao.php',
            data: formDataVerif,
            dataType: 'json',
            processData: false,
            contentType: false,
            cache: false
        }).done(function(new_response) {
            if (new_response.success) {
                executarGravacaoEmLote();
            } else {
                $('#loading').hide();
                $btn.prop('disabled', false).html('<span class="material-symbols-outlined">done_all</span> Salvar Todas as Vagas');
                showToast("Pendências na conferência de um ou mais times:<br>" + new_response.errors, 'error');
            }
        }).fail(function() {
            $('#loading').hide();
            $btn.prop('disabled', false).html('<span class="material-symbols-outlined">done_all</span> Salvar Todas as Vagas');
            showToast("Erro ao conectar com serviço de conferência de times.", 'error');
        });
    } else {
        executarGravacaoEmLote();
    }
});

// Descartar alterações em massa
$(document).on('click', '#btn-cancelar-todas-vagas', function(e){
    e.preventDefault();
    if (confirm("Deseja descartar as alterações não salvas e recarregar os dados originais?")) {
        load_data(function(){
            updateBulkFloatingBar();
        });
    }
});
$(document).on("click", ".fileUploader", function() {
		alert('Ao importar arquivo .ymt e não usar time do portal, as estatísticas do time não serão computadas no histórico geral, apenas na competição.');
		var tbl_row =  $(this).closest('.par_pais_equipe');
		tbl_row.find('.import_team').click();
	});
	
	$(document).on("change", ".import_team", function (e) {

		$('#loading').show(); 
		var codigo_time = parseInt($(this).attr('id').replace( /^\D+/g, ''));
		var tbl_row =  $(this).closest('.par_pais_equipe');
		var pais_time = tbl_row.find('.selecaoPais').val();
		
		var inputFile = $(this)[0];
		var file;

		if (inputFile.files.length > 0) {
		   file = inputFile.files[0];
		} else {
		   file = null;
		}
		

		formData = new FormData();
		formData.append('files',file);
		formData.append('codigo_time',codigo_time);
		formData.append('id_competicao',codigo_competicao);
		formData.append('pais_time',pais_time);
	
	// for (var key of formData.entries()) {
		// console.log(key[0] + ', ' + key[1]);
	// }
	
				$.ajax({
        type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
        url         : 'importar_time_ymt.php', // the url where we want to POST
        data        : formData, // our data object
        dataType    : 'json', // what type of data do we expect back from the server
        processData: false,
        contentType: false,
        cache: false
    }).done(function(new_response) {
        if(new_response.success){
			showToast("Arquivo .ymt importado com sucesso!", "success");
			load_data();
			update_table();
		} else {
			$('#loading').hide();
			showToast("Não foi possível inserir o time:<br>" + new_response.errors, 'error');
		}
	}).fail(function(new_response) {
		showToast("Houve um erro não esperado, por favor contacte o admin.", 'error');
	});

	});

	$(document).on("click", ".sync_team", function(e){
		e.preventDefault();
		var btn = $(this);
		var vaga = btn.data('vaga');
		var time_portal = btn.data('time-portal');
		var pais_id = btn.data('pais-id');
		
		if(!time_portal || time_portal == 0){
			showToast("Nenhum time do portal vinculado a esta vaga.", 'error');
			return;
		}
		
		if(!confirm("Deseja ressincronizar a Vaga #" + vaga + " com os dados atuais do portal?\nIsso atualizará elenco, comissão técnica, escalação e atributos no banco da competição.")){
			return;
		}
		
		$('#loading').show();
		btn.prop('disabled', true);
		
		var formData = new FormData();
		formData.append('tipo_alteracao', 1);
		formData.append('codigo_time', vaga);
		formData.append('codigo_competicao', codigo_competicao);
		formData.append('pais_time', pais_id);
		formData.append('time_portal', time_portal);
		formData.append('num_equipes', 0);
		formData.append('codigo_genero', '<?php echo $genero_competicao ?>');
		formData.append('codigo_sede', pais_id);
		formData.append('codigo_federacao', '<?php echo $federacao_id ?>');
		formData.append('array_times', time_portal);
		
		// Executar conferência antes da ressincronização
		$.ajax({
			type: 'POST',
			url: '/export/verificar_exportacao.php',
			data: formData,
			dataType: 'json',
			processData: false,
			contentType: false,
			cache: false
		}).done(function(verifResponse) {
			if(verifResponse.success){
				$.ajax({
					type: 'POST',
					url: 'alterar_times_competicao.php',
					data: formData,
					dataType: 'json',
					processData: false,
					contentType: false,
					cache: false
				}).done(function(saveResponse) {
					$('#loading').hide();
					btn.prop('disabled', false);
					if(saveResponse.success){
						showToast("Time da Vaga #" + vaga + " ressincronizado com sucesso!", "success");
						load_data();
					} else {
						showToast("Não foi possível ressincronizar o time:<br>" + (saveResponse.errors || saveResponse.error || "Erro desconhecido"), 'error');
					}
				}).fail(function() {
					$('#loading').hide();
					btn.prop('disabled', false);
					showToast("Houve um erro não esperado ao salvar a sincronização.", 'error');
				});
			} else {
				$('#loading').hide();
				btn.prop('disabled', false);
				var err = verifResponse.errors || verifResponse.error || "O time selecionado possui pendências de conferência.";
				showToast("Não foi possível ressincronizar. Problemas na conferência:<br>" + err, 'error');
			}
		}).fail(function() {
			$('#loading').hide();
			btn.prop('disabled', false);
			showToast("Erro de conexão ao realizar a conferência do time.", 'error');
		});
	});

	function abrirModalVerificacao(titulo, htmlConteudo) {
		$('#modalVerificacaoTitulo span:last').text(titulo);
		$('#modalVerificacaoConteudo').html(htmlConteudo);
		$('#modalVerificacaoTime').css('display', 'flex');
	}

	function fecharModalVerificacao() {
		$('#modalVerificacaoTime').hide();
	}

	$(document).on('click', '#btnFecharModalVerificacao, #btnOkModalVerificacao', function() {
		fecharModalVerificacao();
	});

	$(document).on('click', '#modalVerificacaoTime', function(e) {
		if ($(e.target).is('#modalVerificacaoTime')) {
			fecharModalVerificacao();
		}
	});

	// Verificar integridade do time da vaga diretamente no SQLite da competição
	$(document).on("click", ".verificar_team", function(e){
		e.preventDefault();
		var btn = $(this);
		var vaga = btn.data('vaga');
		var tbl_row = btn.closest('.par_pais_equipe');
		var matchData = (Array.isArray(localData)) ? localData.find(element => parseInt(element.codigo_time) === parseInt(vaga)) : null;

		if (!matchData || (matchData.has_team != 1 && (!matchData.id_time_portal || matchData.id_time_portal == 0))) {
			showToast("Esta vaga ainda não possui nenhum time salvo ou importado no SQLite da competição.", "info");
			return;
		}

		$('#loading').show();
		btn.prop('disabled', true);

		$.ajax({
			type: 'POST',
			url: 'verificar_time_sqlite.php',
			data: {
				codigo_competicao: codigo_competicao,
				vaga: vaga,
				clube_id: (matchData && matchData.id_time_portal) ? parseInt(matchData.id_time_portal) : 0
			},
			dataType: 'json'
		}).done(function(res) {
			$('#loading').hide();
			btn.prop('disabled', false);

			if (!res.success && res.error) {
				showToast(res.error, "error");
				return;
			}

			var timeNome = res.nome || ("Vaga #" + vaga);
			var safeNome = $('<div>').text(timeNome).html();
			var det = res.detalhes || {};

			if (res.success) {
				var html = '<div class="verif-box-success">' +
					'<span class="material-symbols-outlined" style="font-size: 2.2rem; color: #059669; flex-shrink: 0;">check_circle</span>' +
					'<div>' +
						'<h4 style="margin: 0 0 6px 0; font-family: \'Outfit\', sans-serif; font-size: 1.15rem; color: #065f46;">Time 100% Íntegro no SQLite da Competição!</h4>' +
						'<p style="margin: 0 0 10px 0; font-size: 0.9rem; color: #047857;">O time <strong>' + safeNome + '</strong> (Vaga #' + vaga + ') cumpre todos os requisitos no banco SQLite e está pronto para simulações:</p>' +
						'<ul class="verif-checklist">' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Elenco no SQLite:</strong> ' + (det.total_jogadores || 0) + ' jogadores aptos</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Técnico:</strong> ' + $('<div>').text(det.tecnico || '').html() + '</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Estádio e Clima:</strong> ' + $('<div>').text(det.estadio || '').html() + ' (' + $('<div>').text(det.clima || '').html() + ')</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Goleiro titular:</strong> ' + $('<div>').text(det.goleiro || '').html() + '</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Capitão:</strong> ' + $('<div>').text(det.capitao || '').html() + '</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Escalação e Pênaltis:</strong> 11 titulares e 3 batedores definidos</li>' +
							'<li class="verif-checklist-item"><span class="material-symbols-outlined" style="color:#059669;">check</span> <strong>Atributos e Posições:</strong> validados no SQLite</li>' +
						'</ul>' +
					'</div>' +
				'</div>';
				abrirModalVerificacao("Integridade no SQLite: " + timeNome, html);
				showToast("✓ " + timeNome + " está íntegro no SQLite!", "success");
			} else {
				var listaErrosHtml = '';
				if (Array.isArray(res.erros)) {
					listaErrosHtml = '<ul style="margin: 0; padding-left: 18px;">';
					res.erros.forEach(function(err){
						listaErrosHtml += '<li style="margin-bottom: 6px;">' + $('<div>').text(err).html() + '</li>';
					});
					listaErrosHtml += '</ul>';
				} else {
					listaErrosHtml = res.erros || res.error || "Inconsistências encontradas.";
				}

				var html = '<div class="verif-box-error">' +
					'<div style="display: flex; gap: 12px; align-items: flex-start; margin-bottom: 12px;">' +
						'<span class="material-symbols-outlined" style="font-size: 2.2rem; color: #dc2626; flex-shrink: 0;">error</span>' +
						'<div>' +
							'<h4 style="margin: 0 0 6px 0; font-family: \'Outfit\', sans-serif; font-size: 1.15rem; color: #991b1b;">Inconsistências no SQLite da Competição</h4>' +
							'<p style="margin: 0; font-size: 0.9rem; color: #7f1d1d;">O time <strong>' + safeNome + '</strong> (Vaga #' + vaga + ') possui as seguintes falhas registradas no SQLite:</p>' +
						'</div>' +
					'</div>' +
					'<div style="background: #ffffff; border-radius: 8px; padding: 14px 18px; border: 1px solid rgba(239, 68, 68, 0.2); font-size: 0.88rem; line-height: 1.6; color: #991b1b;">' +
						listaErrosHtml +
					'</div>' +
					'<p style="margin: 14px 0 0 0; font-size: 0.82rem; color: #64748b;">Se for um time do portal, utilize o botão <strong>Ressincronizar</strong> (ícone azul de recarregar) para atualizá-lo no SQLite. Se for um time importado (.ymt), revise o arquivo e faça o upload novamente.</p>' +
				'</div>';
				abrirModalVerificacao("Integridade no SQLite: " + timeNome, html);
				showToast("O time possui pendências no SQLite da competição.", "error");
			}
		}).fail(function() {
			$('#loading').hide();
			btn.prop('disabled', false);
			showToast("Erro de conexão ao verificar o banco SQLite da competição.", "error");
		});
	});

	// Verificar todos os times vinculados à competição no SQLite
	$(document).on("click", "#verificar_todos_times", function(e){
		e.preventDefault();
		$('#loading').show();

		$.ajax({
			type: 'POST',
			url: 'verificar_time_sqlite.php',
			data: {
				codigo_competicao: codigo_competicao,
				todos: 1
			},
			dataType: 'json'
		}).done(function(res) {
			$('#loading').hide();

			if (!res.success && res.error && !res.resultados) {
				showToast(res.error, "error");
				return;
			}

			if (res.success) {
				var html = '<div class="verif-box-success">' +
					'<span class="material-symbols-outlined" style="font-size: 2.2rem; color: #059669; flex-shrink: 0;">verified</span>' +
					'<div>' +
						'<h4 style="margin: 0 0 6px 0; font-family: \'Outfit\', sans-serif; font-size: 1.15rem; color: #065f46;">Todos os ' + res.total_verificados + ' times estão 100% íntegros no SQLite!</h4>' +
						'<p style="margin: 0; font-size: 0.9rem; color: #047857;">Todos os times gravados no banco de dados SQLite desta competição (sejam importados via .ymt ou sincronizados do portal) cumprem as regras oficiais e estão aptos para simulações.</p>' +
					'</div>' +
				'</div>';
				abrirModalVerificacao("Integridade Geral da Competição (SQLite)", html);
				showToast("✓ Todos os " + res.total_verificados + " times estão íntegros no SQLite!", "success");
			} else {
				var blocosHtml = '';
				if (Array.isArray(res.resultados)) {
					res.resultados.forEach(function(item){
						if (!item.success) {
							var safeNome = $('<div>').text(item.nome).html();
							blocosHtml += '<div style="margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid rgba(239, 68, 68, 0.15);">';
							blocosHtml += '<strong style="color: #991b1b; font-size: 0.92rem;">' + safeNome + ' (Vaga #' + item.vaga + '):</strong>';
							blocosHtml += '<ul style="margin: 6px 0 0 0; padding-left: 20px; color: #7f1d1d; font-size: 0.85rem;">';
							item.erros.forEach(function(err){
								blocosHtml += '<li>' + $('<div>').text(err).html() + '</li>';
							});
							blocosHtml += '</ul></div>';
						}
					});
				}

				var html = '<div class="verif-box-error">' +
					'<div style="display: flex; gap: 12px; align-items: flex-start; margin-bottom: 12px;">' +
						'<span class="material-symbols-outlined" style="font-size: 2.2rem; color: #dc2626; flex-shrink: 0;">error</span>' +
						'<div>' +
							'<h4 style="margin: 0 0 6px 0; font-family: \'Outfit\', sans-serif; font-size: 1.15rem; color: #991b1b;">' + res.total_com_erros + ' de ' + res.total_verificados + ' times com inconsistências no SQLite</h4>' +
							'<p style="margin: 0; font-size: 0.9rem; color: #7f1d1d;">Os seguintes times gravados no banco SQLite da competição possuem pendências:</p>' +
						'</div>' +
					'</div>' +
					'<div style="background: #ffffff; border-radius: 8px; padding: 14px 18px; border: 1px solid rgba(239, 68, 68, 0.2); max-height: 320px; overflow-y: auto;">' +
						blocosHtml +
					'</div>' +
					'<p style="margin: 14px 0 0 0; font-size: 0.82rem; color: #64748b;">Corrija as inconsistências antes de iniciar ou simular partidas para evitar falhas no motor de simulação.</p>' +
				'</div>';
				abrirModalVerificacao("Integridade Geral da Competição (SQLite)", html);
				showToast("Foram encontradas inconsistências em times no SQLite.", "error");
			}
		}).fail(function() {
			$('#loading').hide();
			showToast("Erro ao verificar os times no banco SQLite da competição.", "error");
		});
	});

});
</script>

<?php

} else {
    echo "Usuário, por favor refaça o login.";
}

// footer
include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
