<?php

ini_set( 'display_errors', true );
error_reporting( E_ALL );
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Meus jogadores - ".($_SESSION['nomereal'] ?? '');
$css_filename = "home_redesign";
$aux_css = "home_redesign";
$extra_css = "meusjogadores_redesign";
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
	
	//estabelecer conexão com banco de dados
	include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
	require_once($_SERVER['DOCUMENT_ROOT']."/lib/exclusao_audit.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");

	$database = new Database();
	$db = $database->getConnection();
	
	$usuario = new Usuario($db);
	$time = new Time($db);
	$jogador = new Jogador($db);
	$pais = new Pais($db);
	
	// query caixa de seleção países desse dono
	$stmtPais = $pais->read($_SESSION['user_id'] ?? 0);
	$listaPaises = array();
	while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
		extract($row_pais);
		$addArray = array($id, $nome);
		$listaPaises[] = $addArray;
	}
	
	// query caixa de seleção de posições
	$stmtPos = $jogador->selectPosicoes();
	$listaPosicoes = array();
	while ($row_pos = $stmtPos->fetch(PDO::FETCH_ASSOC)){
		extract($row_pos);
		$addArray = array($ID, $Sigla);
		$listaPosicoes[] = $addArray;
	}
	
	// query caixa de seleção de posições
	$stmtMen = $jogador->listaMentalidade();
	$listaMentalidades = array();
	while ($row_men = $stmtMen->fetch(PDO::FETCH_ASSOC)){
		extract($row_men);
		$addArray = array($ID, $Nome);
		$listaMentalidades[] = $addArray;
	}
	
		// query caixa de seleção de posições
	$stmtCob = $jogador->listaCobradorFalta();
	$listaCobradores = array();
	while ($row_cob = $stmtCob->fetch(PDO::FETCH_ASSOC)){
		extract($row_cob);
		$addArray = array($ID, $Nome);
		$listaCobradores[] = $addArray;
	}
?>

<script>

var csrfTokenExclusao = <?php echo json_encode(getExclusaoCsrfToken()); ?>;
var rawPlayerData = [];
var localData = [];
var asc = true;
var activeSort = '';
var activeDirection = true;
var currentPage = 1;
var selectedGender = 'all';
var selectedCountry = 'all';

var listaPaises =  <?php echo json_encode($listaPaises); ?>;

var listaPosicoes =  <?php echo json_encode($listaPosicoes); ?>;

var listaMentalidades =  <?php echo json_encode($listaMentalidades); ?>;

var listaCobradores =  <?php echo json_encode($listaCobradores); ?>;

 var logged ='<?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true){
		echo "true";
	 } else {
		echo "false";
	 };?>';
	 
  var admin ='<?php if(isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1){
	echo "true";
 } else {
	echo "false";
 };?>';
 
   var user_id ='<?php if(isset($_SESSION['user_id']) ){
	echo $_SESSION['user_id'];
 } else {
	echo $_SESSION['user_id'];
 };?>';
 
 $(document).ready(function($){
	 
	function selectElement(id, valueToSelect) {    
		let element = document.getElementById(id);
		element.value = valueToSelect;
	}
	 
	function createPositionString(stringPosicoes){
		if (!stringPosicoes) return "";
		if (stringPosicoes[0] == '1') return "G";
		
		var predicateArray = stringPosicoes.substring(1);
		predicateArray = predicateArray.split("");
		predicateArray = predicateArray.map(function(e) { 
			e = parseInt(e);
			return !!e;
		});
		var data = listaPosicoes.map(function(x) {
			return x[1];
		});
		var results = data.filter((d, ind) => predicateArray[ind]);
		
		results = results.join("-");
		
		return results;
	}
	 
	load_data();

	function delay(fn, ms){
		let timer = 0;
		return function(...args){
			clearTimeout(timer)
			timer = setTimeout(fn.bind(this, ...args), ms || 0)
		}
	}

	function sortLocalData(column, isAsc) {
		localData.sort(function(a, b){
			var valA = a[column];
			var valB = b[column];

			if(column === 'Nivel' || column === 'valor' || column === 'valorAtualizado' || column === 'disponibilidade' || column === 'Idade'){
				valA = Number(valA) || 0;
				valB = Number(valB) || 0;
				return isAsc ? (valA - valB) : (valB - valA);
			} else if(column === 'Nascimento'){
				valA = valA || '';
				valB = valB || '';
				return isAsc ? valA.localeCompare(valB) : valB.localeCompare(valA);
			} else if(column === 'StringPosicoes'){
				var posA = createPositionString(valA || '');
				var posB = createPositionString(valB || '');
				return isAsc ? posA.localeCompare(posB, 'pt-BR', { sensitivity: 'base' }) : posB.localeCompare(posA, 'pt-BR', { sensitivity: 'base' });
			} else {
				valA = (valA !== null && valA !== undefined) ? valA.toString().trim() : '';
				valB = (valB !== null && valB !== undefined) ? valB.toString().trim() : '';
				return isAsc ? valA.localeCompare(valB, 'pt-BR', { sensitivity: 'base', numeric: true }) : valB.localeCompare(valA, 'pt-BR', { sensitivity: 'base', numeric: true });
			}
		});
	}

	function applyFilters(resetPage){
		if (resetPage === true) {
			currentPage = 1;
		}
		var searchText = ($('#caixa_pesquisa').val() || '').trim().toLowerCase();
		
		localData = rawPlayerData.filter(function(item){
			// Filtro de gênero
			if (selectedGender !== 'all') {
				if (String(item.sexo) !== String(selectedGender)) {
					return false;
				}
			}

			// Filtro de país
			if (selectedCountry !== 'all') {
				if (String(item.idPais) !== String(selectedCountry)) {
					return false;
				}
			}

			// Filtro de texto (nome, clube vinculado, sigla de país)
			if (searchText !== '') {
				var nome = (item.Nome || '').toLowerCase();
				var clube = (item.clubeVinculado || '').toLowerCase();
				var sigla = (item.siglaPais || '').toLowerCase();
				if (nome.indexOf(searchText) === -1 && clube.indexOf(searchText) === -1 && sigla.indexOf(searchText) === -1) {
					return false;
				}
			}

			return true;
		});

		// Reaplicar ordenação se existir coluna ativa
		if (activeSort) {
			sortLocalData(activeSort, activeDirection);
		}

		updateTable(localData, currentPage, activeSort, activeDirection ? 1 : 0);
	}

	// Filtro textual em tempo real
	$('#caixa_pesquisa').on('input keyup', delay(function(e){
		applyFilters(true);
	}, 150));

	// Filtro de gênero (Pill buttons)
	$(document).on('click', '.gender-btn', function(){
		$('.gender-btn').removeClass('active');
		$(this).addClass('active');
		selectedGender = $(this).attr('data-gender');
		applyFilters(true);
	});

	// Filtro de país (Dropdown)
	$(document).on('change', '#filtro_pais', function(){
		selectedCountry = $(this).val();
		applyFilters(true);
	});
	
	function load_data(){
		var cacheKey = 'confusa_meusjogadores_' + user_id;
		var cached = sessionStorage.getItem(cacheKey);

		if (cached && rawPlayerData.length === 0) {
			try {
				rawPlayerData = JSON.parse(cached);
				applyFilters();
			} catch(e){}
		} else if (rawPlayerData.length === 0) {
			$('#loading').show();
		}

		$.ajax({
			url:"search_player.php",
			method:"POST",
			cache:false,
			data:{searchText: ''},
			success:function(data){
				$('#loading').hide();
				rawPlayerData = (typeof data === 'string') ? JSON.parse(data) : data;
				try {
					sessionStorage.setItem(cacheKey, JSON.stringify(rawPlayerData));
				} catch(e){}
				applyFilters();
			},
			error:function(){
				$('#loading').hide();
			}
		});
	}
	
	function updateTable(ajax_data, current_page, highlighted, direction){
		var results_per_page = 18;
		var total_results = ajax_data.length;
		var total_pages = Math.ceil(total_results/results_per_page);

		var treated_page;
		if(current_page == 'final'){
			treated_page = total_pages;
		} else if(current_page == 'inicio'){
			treated_page = 1;
		} else {
			treated_page = parseInt(current_page) || 1;
		}

		currentPage = treated_page;

		var from_result_num = (results_per_page * treated_page) - results_per_page;
		var pgn = pagination(treated_page, total_pages);

		//criar tabela dinamicamente
		var tbl = '';
		tbl += pgn;
		tbl += "<div class='tbl_user_data'>";
		tbl += "<table id='tabelaPrincipal' class='table'>";
			tbl += "<thead id='headings"+user_id+"'>";
				tbl += "<tr>";
					tbl += "<th width='2%'>Foto</th>";
					tbl += "<th id='Nome' class='headings' width='15%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Nome</th>";
					tbl += "<th id='Nascimento' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Nascimento (idade)</th>";
					tbl += "<th id='Mentalidade' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Mentalidade</th>";
					tbl += "<th id='CobradorFalta' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Cobrança de Falta</th>";
					tbl += "<th id='valor' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Valor [Calculado]</th>";
					tbl += "<th id='StringPosicoes' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Posições</th>";
					tbl += "<th id='Nivel' class='headings' width='3%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Nível</th>";
					tbl += "<th id='siglaPais' class='headings' width='3%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;País</th>";
					tbl += "<th id='clubeVinculado' class='headings' width='10%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Clube</th>";
					tbl += "<th id='disponibilidade' class='headings' width='5%'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbsp;Status</th>";
					tbl += "<th width='10%'>Opções</th>";
				tbl += "</tr>";
			tbl +=  "</thead>";
			tbl +=  "<tbody>";

			if(total_results === 0){
				tbl += "<tr><td colspan='12' style='text-align:center; padding: 2rem;'>Nenhum jogador encontrado.</td></tr>";
			} else {
				// criar linhas
				$.each(ajax_data, function(index, val){
					if(index >= from_result_num && index < (from_result_num + results_per_page)){
						// genero
						let genderCode = ""
						let genderClass = ""
						if(val['sexo'] == 0){
							genderCode = "M";
							genderClass = "genderMas";
						} else {
							genderCode = "F";
							genderClass = "genderFem";
						}
						
						var options = { year: 'numeric', month: '2-digit', day: '2-digit'};
						var dataNascimento = new Date(val['Nascimento'].replace(/-/g, '\/'));
						var nascimentoDisplay = dataNascimento.toLocaleDateString("pt-BR", options);
						
						var valorDisplay = "F$ " +  Math.round((parseInt(val['valor'])/1000), 2) + "k";
						if(val['valorAtualizado'] != null){
							var valorCalcDisplay = " <br>[F$ " +  Math.round((parseInt(val['valorAtualizado'])/1000), 2) + "k] ";
						} else {
							var valorCalcDisplay = "";
						}
						
						// geração da tabela
						let isFalecido = (parseInt(val['disponibilidade']) === -3);
						let fotoClass = isFalecido ? "playerThumb foto-falecido" : "playerThumb";

						tbl += "<tr id='"+val['ID']+"' data-sexo='"+val['sexo']+"' data-dono-pais='"+val['idDonoPais']+"' >";
							tbl += "<td><div class='imageUpload'><img class='"+fotoClass+"' src='/images/jogadores/"+val['foto']+"' loading='lazy' /> <input type='file' hidden id='foto"+val['ID']+"' class='hiddenInput custom-file-upload' name='foto' accept='.jpg,.png,.jpeg,.webp'/></div></td>";
							tbl +=  "<td><span class='nomeEditavel' id='nom"+val['ID']+"'><a class='linkNome' href='/ligas/playerstatus.php?player="+val['ID']+"' >"+val['Nome']+"</a></span><span class=' "+genderClass+" genderSign'>"+genderCode+"</span></td>";
							tbl += "<td><span class='nomeNascimento' id='nas"+ val['ID']+"'>"+ nascimentoDisplay + " (" +val['Idade']+") "+" </span><input id='selnas"+val['ID']+"' class='nascimentoEditavel editavel' type='date' value='"+val['Nascimento']+"' hidden/></td>";
							tbl += "<td><span class='nomeMentalidade' id='men"+ val['ID']+"'>"+ val['Mentalidade'] +"</span><select id='selmen"+val['ID']+"' class='comboMentalidade editavel' value='"+val['Mentalidade']+"' hidden>";
									listaMentalidades.forEach(function(value, key){
										tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
									});
								tbl += "</select>";	
							tbl += "</td>";
							tbl += "<td><span class='nomeCobrador' id='cob"+ val['ID']+"'>"+ val['CobradorFalta'] +"</span><select id='selcob"+val['ID']+"' class='comboCobrador editavel'  hidden>";
									listaCobradores.forEach(function(value, key){
										tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
									});
								tbl += "</select>";	
							tbl += "</td>";
							tbl += "<td><span class='nomeValor' id='val" + val['ID']+"'>" + valorDisplay + " "+valorCalcDisplay+"</span><span class='valorEditavel editavel' contenteditable='true' hidden>" + val['valor'] + "</span></td>";
							

							let splitPositions = createPositionString(val['StringPosicoes']);
							

							tbl += "<td><span class='nomePosicao posicoesAtuais' id='pos"+ val['ID']+"'>"+ splitPositions +"</span>";
							tbl += " <select multiple class='comboPosicoes editavel' hidden>'  ";
								listaPosicoes.forEach(function(value, key){
									tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
								});
							
							tbl +=  "</select>";
							tbl += "</td>";

							tbl += "<td><span class='nivelEditavel' id='niv"+val['ID']+"'>"+val['Nivel']+"</span></td>";
							
							if(val['idPais'] != 0){
								tbl += "<td class='wide'><img src='/images/bandeiras/"+val['bandeiraPais']+"' class='bandeira nomePais' id='ban"+val['ID']+"' loading='lazy'>  <span class='nomePais' id='pai"+val['ID']+"'>"+val['siglaPais']+"</span>";
							} else {
								tbl += "<td>";
							}
							tbl += "<select class='comboPais editavel' id='"+val['idPais']+"' hidden>'  ";
								listaPaises.forEach(function(value, key){
									tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
								});

							tbl += "</select>";
							tbl += "</td>";
							
							if(val['clubeVinculado'] != null){
								tbl += "<td><a href='/ligas/teamstatus.php?team="+val['idClubeVinculado']+"' id='dis"+val['ID']+"'><img class='minithumb' src='/images/escudos/"+val['escudoClubeVinculado']+"' loading='lazy'>"+val['clubeVinculado']+"</a><span class='donoClubeVinculado' hidden>"+val['donoClubeVinculado']+"</span></td>";
							} else {
								tbl += "<td>-</td>";
							}
							
							
							var nomeDisponibilidade = "";
							var dataFalecFmt = "";
							if(val['data_falecimento']){
								var dF = new Date(val['data_falecimento'].replace(/-/g, '\/'));
								dataFalecFmt = dF.toLocaleDateString("pt-BR", options);
							}
							
							switch(parseInt(val['disponibilidade'])){
								case -3:
									var txtDataFalec = dataFalecFmt ? dataFalecFmt : "Falecido";
									nomeDisponibilidade = "<span class='badge-falecido' title='Falecido em " + (dataFalecFmt || "data não informada") + "'><span class='cruz-morte'>†</span> <svg class='luto-icon' viewBox='0 0 24 24' width='13' height='13' fill='currentColor'><path d='M12 2C8.69 2 6 4.69 6 8c0 2.21 1.2 4.15 3 5.19V22l3-2 3 2v-8.81c1.8-1.04 3-2.98 3-5.19 0-3.31-2.69-6-6-6zm0 2c2.21 0 4 1.79 4 4 0 1.25-.58 2.37-1.49 3.1-.47.38-.51 1.07-.09 1.5.42.43 1.12.43 1.58.01C17.26 11.45 18 9.82 18 8c0-3.31-2.69-6-6-6s-6 2.69-6 6c0 1.82.74 3.45 1.99 4.61.47.42 1.16.42 1.59-.01.42-.43.38-1.12-.09-1.5C8.58 10.37 8 9.25 8 8c0-2.21 1.79-4 4-4z'/></svg> " + txtDataFalec + "</span>";
									break;
								case -2:
									nomeDisponibilidade = "Expatriado";
									break;
								case -1:
									nomeDisponibilidade = "Aposentado"; 
									break;
								case 0:
									nomeDisponibilidade = "Ativo";
									break;
								case 1:
									nomeDisponibilidade = "Ativo (disponível)";
									break;
							}
							
							var valDataFalecimento = val['data_falecimento'] ? val['data_falecimento'] : new Date().toISOString().split('T')[0];

							tbl += "<td><span class='nomeAtividade' id='dis"+val['ID']+"'>"+nomeDisponibilidade+"</span>";
							tbl += "<div class='container-edit-atividade' style='display:inline-flex; flex-direction:column; gap:4px;'>";
							tbl += "<select data-idTime='"+(val['idClubeVinculado'] ? val['idClubeVinculado'] : 0)+"' class='comboAtividade editavel' id='seldis"+val['ID']+"' hidden >";
							tbl += "<option value='1' title='Ativo e disponível para negociar'>Ativo (disponível)</option>";
							tbl += "<option value='0' title='Ativo'>Ativo</option>";
							tbl += "<option value='-1' title='Aposentado, não pode ser contratado'>Aposentado</option>";
							tbl += "<option value='-2' title='Jogando em clubes fora do Portal, não pode ser contratado'>Expatriado</option>";
							tbl += "<option value='-3' title='Falecido'>Falecido</option>";
							tbl += "</select>";
							tbl += "<input type='date' class='falecimentoEditavel editavel' id='selfalec"+val['ID']+"' value='"+valDataFalecimento+"' title='Data de Falecimento' hidden style='font-size:0.75rem; padding:2px 4px; max-width:125px;' />";
							tbl += "</div></td>";

							
							let optionsString = "<td class='wide'>";

							if(logged == "true"){
								if(admin == "true" || user_id == val['idDonoPais']){
									if(val['referencia'] && val['referencia'].trim() !== ''){
										optionsString += "<a href='"+val['referencia']+"' target='_blank' id='ref"+val['ID']+"' title='Ver Referência' class='clickable'><span class='material-symbols-outlined inlineButton positive'>link</span></a>";
									} else {
										optionsString += "<a id='ref"+val['ID']+"' title='Adicionar Referência' class='clickable add-referencia' data-id='"+val['ID']+"'><span class='material-symbols-outlined inlineButton'>link</span></a>";
									}
									optionsString += "<a id='edi"+val['ID']+"' title='Editar jogador' class='clickable editar'><span class='material-symbols-outlined inlineButton'>edit</span></a>";
									optionsString += "<a id='apa"+val['ID']+"' title='Apagar jogador' class='clickable apagar'><span class='material-symbols-outlined inlineButton negative'>delete</span></a>";
									optionsString += "<a hidden id='sal"+val['ID']+"' title='Salvar' class='clickable salvar'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
									optionsString += "<a hidden id='can"+val['ID']+"' title='Cancelar' class='clickable cancelar'><span class='material-symbols-outlined inlineButton negative'>close</span></a>";
								}
								optionsString += "</td>";
								tbl += optionsString;
							}

							tbl += "</tr>";
					}
				});
			}

			tbl += '</tbody>';
		tbl += '</table>';
		tbl += '</div>';

		//mostrar dados da tabela
		$('#table-container').html(tbl);

		var showAsc = (direction === 2) ? activeDirection : (direction === 1);

		if(highlighted){
			$('#'+highlighted).addClass('highlighted');
			if(showAsc){
				$('#'+highlighted).find('.descending').addClass('hidden');
				$('#'+highlighted).find('.ascending').removeClass('hidden');
			} else {
				$('#'+highlighted).find('.ascending').addClass('hidden');
				$('#'+highlighted).find('.descending').removeClass('hidden');
			}
			activeSort = highlighted;
			activeDirection = showAsc;
		}

		addFilters();
		bindEvents();
		updateBatchFloatingBar();
	}

	function bindEvents(){
		$(".editar").off("click").on("click", function(){
			var tbl_row = $(this).closest("tr");
			tbl_row.addClass("in-edition");

			tbl_row.find('a').each(function(index, val){
				$(this).attr('original_entry', $(this).html());
			});

			tbl_row.find('span').each(function(index, val){
				$(this).attr('original_entry', $(this).html());
			});

			tbl_row.find('input').each(function(index, val){
				$(this).attr('data-original-entry', $(this).val());
			});

			tbl_row.find(".salvar").show();
			tbl_row.find(".cancelar").show();
			tbl_row.find(".editar").hide();
			tbl_row.find(".apagar").hide();
			tbl_row.find(".add-referencia").hide();
			tbl_row.find("a[id^='ref']").hide();
			tbl_row.find('.hiddenInput').show();
			tbl_row.find('.playerThumb').addClass('editableThumb');

			//garantir que o dono do time está logado e que ele é o dono do jogador também (duplo check, JS e PHP)
			var donoTime = tbl_row.find(".donoClubeVinculado").html();
			var donoJogador = $("#tabelaPrincipal").find('thead').prop("id").replace(/\D/g, "");
			var donoPais = tbl_row.attr("data-dono-pais");

			var isDonoJogador = (typeof donoPais !== 'undefined' && donoPais.localeCompare(donoJogador) == 0) || donoPais == "0";
			var isDonoTime = (typeof donoTime === 'undefined' || !donoTime || donoTime === "null" || donoTime === "0" || donoTime.localeCompare(donoJogador) == 0);

			if(isDonoJogador && isDonoTime){
				// Dono de ambos (ou sem clube de outro dono) -> Todos os campos editáveis
				tbl_row.find('.comboMentalidade').show();
				tbl_row.find('.comboAtividade').show();
				tbl_row.find('.nomeCobrador').hide();
				tbl_row.find('.nomeMentalidade').hide();
				
				tbl_row.find('.nomeAtividade').hide();
				tbl_row.find('.nomeNascimento').hide();
				tbl_row.find('.nascimentoEditavel').show();
				tbl_row.find('.nomeValor').hide();
				tbl_row.find('.valorEditavel').show();
				tbl_row.find('.comboCobrador').show();

				tbl_row.find('.nomePais').hide();
				var paisId = tbl_row.find('.comboPais').attr('id');
				tbl_row.find('.comboPais').show().val(paisId);

				tbl_row.find('.nivelEditavel').attr('contenteditable', 'true').addClass('editavel');

				tbl_row.find('.comboCobrador option').filter(function() {
					return $(this).text().trim() == tbl_row.find('.nomeCobrador').text().trim();
				}).prop("selected", true);

				tbl_row.find('.comboMentalidade option').filter(function() {
					return $(this).text().trim() == tbl_row.find('.nomeMentalidade').text().trim();
				}).prop("selected", true);

				let currentDisponibilidade = tbl_row.find('.comboAtividade option').filter(function() {
					return $(this).text().trim() == tbl_row.find('.nomeAtividade').text().trim();
				});
				if(currentDisponibilidade.length > 0) {
					currentDisponibilidade.prop("selected", true);
				} else if(tbl_row.find('.badge-falecido').length > 0) {
					tbl_row.find('.comboAtividade').val("-3");
				}

				if(tbl_row.find('.comboAtividade').val() == "-3"){
					tbl_row.find('.falecimentoEditavel').show();
				} else {
					tbl_row.find('.falecimentoEditavel').hide();
				}

				//verificar se é goleiro
				var stringPosicoes = tbl_row.find('.posicoesAtuais').html();
				var isGoleiro = stringPosicoes.localeCompare("G");

				if(isGoleiro){
					tbl_row.find('.posicoesAtuais').hide();
					tbl_row.find('.comboPosicoes').show();
				}

				//valor original posicoes
				var arrPosicoes = stringPosicoes.split('-');

				tbl_row.find('.comboPosicoes option').each(function(){
					if($.inArray($(this).html(), arrPosicoes) !== -1){
						$(this).prop("selected","selected");
					} else {
						$(this).prop("selected", false);
					}
				});
			} else if(isDonoJogador && !isDonoTime){
				// Jogador do usuário no exterior (clube de outro dono) -> Trava mantida para atributos, APENAS O NOME É EDITÁVEL
			}

			// Nome é sempre editável pelo dono do jogador
			tbl_row.find('.nomeEditavel').attr('contenteditable', 'true').addClass('editavel');
			tbl_row.find('.linkNome').css("cursor","text");
			tbl_row.find('.linkNome').css("pointer-events","none");

			updateBatchFloatingBar();
		});

		$('.cancelar').off('click').on('click', function(){
			var tbl_row =  $(this).closest('tr');
			tbl_row.removeClass("in-edition");
			tbl_row.find(".salvar").hide();
			tbl_row.find(".cancelar").hide();
			tbl_row.find(".editar").show();
			tbl_row.find(".apagar").show();
			tbl_row.find(".add-referencia").show();
			tbl_row.find("a[id^='ref']").show();
			tbl_row.find('.linkNome').css("cursor","pointer");
			tbl_row.find('.linkNome').css("pointer-events","auto");

			tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
			tbl_row.find('.nivelEditavel').attr('contenteditable', 'false').removeClass('editavel');
			tbl_row.find('.comboCobrador').hide();
			tbl_row.find('.comboMentalidade').hide();
			tbl_row.find('.comboPais').hide();
			tbl_row.find('.comboAtividade').hide();
			tbl_row.find('.falecimentoEditavel').hide();
			tbl_row.find('.nomeCobrador').show();
			tbl_row.find('.nomeMentalidade').show();
			tbl_row.find('.nomePais').show();
			tbl_row.find('.nomeAtividade').show();
			tbl_row.find('.nomeNascimento').show();
			tbl_row.find('.nascimentoEditavel').hide();
			tbl_row.find('.nomeValor').show();
			tbl_row.find('.valorEditavel').hide();
			tbl_row.find('.nomePosicao').show();
			tbl_row.find('.comboPosicoes').hide();
			tbl_row.find('.hiddenInput').hide();
			tbl_row.find('.playerThumb').removeClass('editableThumb');
			
			tbl_row.find('a').each(function(index, val){
				$(this).html($(this).attr('original_entry'));
			});

			tbl_row.find('span').each(function(index, val){
				$(this).html($(this).attr('original_entry'));
			});

			tbl_row.find('input').each(function(index, val){
				$(this).val($(this).attr('data-original-entry'));
			});

			updateBatchFloatingBar();
		});

		$('.apagar').off('click').on('click', function(){
			var tbl_row =  $(this).closest('tr');
			var jogadorId = tbl_row.prop('id');
			var r = confirm("Você tem certeza que deseja apagar esse jogador? Essa ação não pode ser desfeita!");
			if (r) {
				$.ajax({
					type: "POST",
					url: '/jogadores/apagar_jogador.php',
					data: {jogadorId:jogadorId, csrf_token:csrfTokenExclusao},
					dataType: 'json',
					success: function(data) {
					  if(!data.success){
						$('#errorbox').html('<div class="alert alert-danger">Não foi possível apagar o jogador. '+ (data.error || '') +'</div>');
						$('html, body').animate({ scrollTop: Math.max(0, $('#errorbox').offset().top - 80) }, 250);
					  } else {
						$('#errorbox').html('<div class="alert alert-success">Jogador apagado com sucesso!</div>');
						load_data();
					  }
					},
					error: function(xhr) {
						var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : '';
						$('#errorbox').html('<div class="alert alert-danger">Não foi possível apagar o jogador. ' + msg + '</div>');
						$('html, body').animate({ scrollTop: Math.max(0, $('#errorbox').offset().top - 80) }, 250);
					}
				});
			}
		});

		$('.salvar').off('click').on('click', function(){
			var tbl_row = $(this).closest('tr');
			savePlayerRowAjax(tbl_row).then(function(){
				load_data();
			}).catch(function(err){
				$('#errorbox').append('<div class="alert alert-danger">Não foi possível editar o jogador: ' + err + '</div>');
				load_data();
			});
		});
	}

	function getPlayerRowFormData(tbl_row) {
		var donoTime = tbl_row.find(".donoClubeVinculado").html();
		var donoJogador = $("#tabelaPrincipal").find('thead').prop("id").replace(/\D/g, "");
		var donoPais = tbl_row.attr("data-dono-pais");

		var isDonoJogador = (typeof donoPais !== 'undefined' && donoPais.localeCompare(donoJogador) == 0) || donoPais == "0";
		var isDonoTime = (typeof donoTime === 'undefined' || !donoTime || donoTime === "null" || donoTime === "0" || donoTime.localeCompare(donoJogador) == 0);

		var idJogador = tbl_row.prop('id');
		var nome = tbl_row.find('.nomeEditavel').text().trim();
		var formData = new FormData();

		formData.append('idJogador', idJogador);
		formData.append('alteracao', 9);
		formData.append('nome', nome);

		if(isDonoJogador && !isDonoTime){
			formData.append('somenteNome', 1);
			return formData;
		}

		var nascimento = tbl_row.find(".nascimentoEditavel").val();
		var valor = parseInt(tbl_row.find(".valorEditavel").html());
		var determinacao = "1";
		var mentalidade = tbl_row.find(".comboMentalidade").val();
		var cobrancaFalta = tbl_row.find(".comboCobrador").val();
		var atividade = tbl_row.find(".comboAtividade").val();
		var rawTime = tbl_row.find(".comboAtividade").attr("data-idTime");
		var timeParaDemissao = (rawTime && rawTime !== "null" && rawTime !== "undefined") ? parseInt(rawTime) : 0;
		var dataFalecimento = tbl_row.find(".falecimentoEditavel").val();
		var nacionalidade = tbl_row.find(".comboPais").val();
		var nivel = tbl_row.find(".nivelEditavel").html();

		//foto
		var inputFoto = (tbl_row.find('#foto'+idJogador))[0];
		var foto;

		if (inputFoto && inputFoto.files && inputFoto.files.length > 0) {
		   foto = inputFoto.files[0];
		} else {
		   foto = null;
		}

		var stringPosicoes = tbl_row.find('.posicoesAtuais').html();
		var isGoleiro = stringPosicoes.localeCompare("G");
	
		if(isGoleiro == 0){
			var posicoes = ["1"];
		} else {
			var posicoes = tbl_row.find(".comboPosicoes").val();
		}

		formData.append('posicoes', posicoes);
		formData.append('nivel', nivel);
		formData.append('nacionalidade', nacionalidade);
		formData.append('nascimento', nascimento);
		formData.append('valor', valor);
		formData.append('determinacao', determinacao);
		formData.append('mentalidade', mentalidade);
		formData.append('cobrancaFalta', cobrancaFalta);
		formData.append('atividade', atividade);
		formData.append('timeParaDemissao', timeParaDemissao);
		formData.append('dataFalecimento', dataFalecimento);

		if(foto != null){
			formData.append('foto', foto);
		}

		return formData;
	}

	function savePlayerRowAjax(tbl_row) {
		return new Promise(function(resolve, reject){
			var formData = getPlayerRowFormData(tbl_row);
			$.ajax({
				type        : 'POST',
				url         : '/jogadores/editar_jogador.php',
				data        : formData,
				processData : false,
				contentType : false,
				cache       : false,
				dataType    : 'json'
			})
			.done(function(data) {
				if (! data.success) {
					reject(data.error || "Erro ao editar jogador");
				} else {
					tbl_row.removeClass('in-edition');
					resolve(data);
				}
			}).fail(function(jqXHR, textStatus, errorThrown ){
				reject(errorThrown || textStatus);
			});
		});
	}

	function updateBatchFloatingBar() {
		var editingRows = $('tr.in-edition');
		var count = editingRows.length;
		var bar = $('#floating-batch-bar');

		if (count > 1) {
			if (bar.length === 0) {
				var barHtml = '<div id="floating-batch-bar" class="floating-batch-actions">' +
					'<div class="floating-batch-info">' +
					'<span class="material-symbols-outlined">edit_note</span>' +
					'<span id="batch-count-badge" class="floating-batch-badge">' + count + '</span>' +
					'<span>linhas em edição</span>' +
					'</div>' +
					'<button type="button" id="btn-batch-save-all" class="btn-batch-save">' +
					'<span class="material-symbols-outlined">done_all</span> Aceitar todos' +
					'</button>' +
					'<button type="button" id="btn-batch-cancel-all" class="btn-batch-cancel">' +
					'<span class="material-symbols-outlined">close</span> Cancelar' +
					'</button>' +
					'</div>';
				$('body').append(barHtml);

				$('#btn-batch-save-all').off('click').on('click', function(){
					var rowsToSave = $('tr.in-edition');
					if (rowsToSave.length === 0) return;
					var $btn = $(this);
					$btn.prop('disabled', true).html('<span class="material-symbols-outlined">hourglass_top</span> Salvando...');

					var promises = [];
					rowsToSave.each(function(){
						promises.push(savePlayerRowAjax($(this)));
					});

					Promise.allSettled(promises).then(function(results){
						var errors = results.filter(function(r){ return r.status === 'rejected'; });
						if(errors.length > 0) {
							$('#errorbox').append('<div class="alert alert-danger">Houve erro ao salvar ' + errors.length + ' jogador(es).</div>');
						}
						load_data();
					});
				});

				$('#btn-batch-cancel-all').off('click').on('click', function(){
					$('tr.in-edition').find('.cancelar').trigger('click');
				});
			} else {
				$('#batch-count-badge').text(count);
				bar.fadeIn(200);
			}
		} else {
			if (bar.length > 0) {
				bar.fadeOut(200);
			}
		}
	}

	$(document).on("change", ".comboAtividade", function(){
		let tbl_row = $(this).closest("tr");
		if($(this).val() == "-3"){
			tbl_row.find(".falecimentoEditavel").show();
		} else {
			tbl_row.find(".falecimentoEditavel").hide();
		}
	});

	$(document).on('click', '.add-referencia', function(){
		var jogadorId = $(this).attr('data-id');
		var referencia = prompt("Insira o link de referência para este jogador:");
		if (referencia !== null && referencia.trim() !== "") {
			$.ajax({
				type: "POST",
				url: '/jogadores/editar_jogador.php',
				data: {idJogador: jogadorId, alteracao: 10, referencia: referencia},
				dataType: 'json',
				success: function(data) {
					if(!data.success){
						$('#errorbox').html('<div class="alert alert-danger">'+ data.error +'</div>');
					} else {
						load_data();
					}
				},
				error: function() {
					$('#errorbox').html('<div class="alert alert-danger">Não foi possível adicionar a referência.</div>');
				}
			});
		}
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

	function addFilters(){
		$('.headings').off('click').on('click', function(){
			var column = $(this).attr('id');
			if(!column) return;

			if(activeSort !== column){
				activeDirection = true;
			} else {
				activeDirection = !activeDirection;
			}
			activeSort = column;

			sortLocalData(activeSort, activeDirection);
			updateTable(localData, 1, activeSort, activeDirection ? 1 : 0);
		});

		$('.pagination_link').off('click').on('click', function(e){
			e.preventDefault();
			var page = $(this).attr('id');
			updateTable(localData, page, activeSort, 2);
		});
	}

});

</script>


<main class="propostas-container">
    <div class="propostas-card">
        <div class="header-actions-container">
            <h2 class="propostas-title">Quadro de jogadores - <?php echo $_SESSION['nomereal']?></h2>
            <div class="header-buttons-wrapper">
                <button class='btn-action-primary' onclick="window.location='/jogadores/criar_jogador.php';"><span class="material-symbols-outlined">person_add</span> Criar jogador</button>
                <button class='btn-action-primary' onclick="window.location='/jogadores/importar_jogador.php';"><span class="material-symbols-outlined">upload</span> Importar jogador</button>
            </div>
        </div>

        <!-- Barra de Filtros e Busca -->
        <div class="filter-controls-bar">
            <div id='search_wrapper'><input type='text' id='caixa_pesquisa' placeholder='Pesquisar jogador...'><span class="material-symbols-outlined">search</span></div>
            
            <div class="filter-select-wrapper">
                <span class="material-symbols-outlined filter-icon">public</span>
                <select id="filtro_pais" class="filter-select">
                    <option value="all">Todos os países</option>
                    <?php foreach($listaPaises as $p): ?>
                        <option value="<?php echo htmlspecialchars($p[0]); ?>"><?php echo htmlspecialchars($p[1]); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="gender-toggle-group" id="filtro_genero">
                <button type="button" class="gender-btn active" data-gender="all">Todos</button>
                <button type="button" class="gender-btn" data-gender="0">
                    <span class="gender-badge-icon male">
                        <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="14" r="5"></circle><line x1="19" y1="5" x2="13.6" y2="10.4"></line><polyline points="15 5 19 5 19 9"></polyline></svg>
                    </span>
                    Masculino
                </button>
                <button type="button" class="gender-btn" data-gender="1">
                    <span class="gender-badge-icon female">
                        <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="5"></circle><line x1="12" y1="14" x2="12" y2="21"></line><line x1="9" y1="18" x2="15" y2="18"></line></svg>
                    </span>
                    Feminino
                </button>
            </div>
        </div>
        
        <div id='errorbox'></div>

        <div id="loading" style="text-align:center; padding: 20px; display:none;"><img src='/images/icons/ajax-loader.gif'></div>
        <div id='table-container'></div>
    </div>
</main>

<?php

} else {
    echo "<main class='propostas-container'><div class='propostas-card'><p>Usuário, por favor refaça o login.</p></div></main>";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
