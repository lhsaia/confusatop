<?php

// ini_set( 'display_errors', true );
// error_reporting( E_ALL );
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Índice de competições";
$css_filename = "home_redesign";
$aux_css = "competicoes_redesign";
$css_login = 'login';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
	
	if (isset($_SESSION['success_message'])) {
		echo "<div class='alert alert-success alert-btn' id='success-toast'><span class='closebtn'>&times;</span>" . htmlspecialchars($_SESSION['success_message']) . "</div>";
		echo "<script>
			document.addEventListener('DOMContentLoaded', function() {
				var toast = document.getElementById('success-toast');
				if (toast) {
					var closeBtn = toast.querySelector('.closebtn');
					if (closeBtn) {
						closeBtn.addEventListener('click', function() {
							toast.classList.add('fade-out');
							setTimeout(function() { toast.style.display = 'none'; }, 400);
						});
					}
					setTimeout(function() {
						toast.classList.add('fade-out');
						setTimeout(function() { toast.style.display = 'none'; }, 400);
					}, 5000);
				}
			});
		</script>";
		unset($_SESSION['success_message']);
	}
	
	//estabelecer conexão com banco de dados
	include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/federacoes.php");
	include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");

	$database = new Database();
	$db = $database->getConnection();

	$usuario = new Usuario($db);
	$pais = new Pais($db);
	$federacao_comp = new Federacao($db);
	$competicao = new Competicao_clube($db);

	// query caixa de seleção países
	$stmtPais = $pais->read(null, null, false);
	$listaPaises = array();
	while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
		extract($row_pais);
		$addArray = array($id, $nome);
		$listaPaises[] = $addArray;
	}
	
	// query caixa de seleção federações
	$stmtFederacao = $federacao_comp->read();
	$listaFederacoes = array();
	while ($row_federacao = $stmtFederacao->fetch(PDO::FETCH_ASSOC)){
		extract($row_federacao);
		$addArray = array($id, $nome);
		$listaFederacoes[] = $addArray;
	}
	
?>

<script>

var localData = [];
var asc = true;
var activeSort = '';

var listaPaises =  <?php echo json_encode($listaPaises); ?>;

var listaFederacoes =  <?php echo json_encode($listaFederacoes); ?>;

 var logged ='<?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true){
		echo "true";
	 } else {
		echo "false";
	 };?>';
	 
  var admin ="<?php if(isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1){
	echo 'true';
 } else {
	echo 'false';
 };?>";
 
   var user_id ='<?php if(isset($_SESSION['user_id']) ){
	echo $_SESSION['user_id'];
 } else {
	echo $_SESSION['user_id'];
 };?>';

$(document).ready(function($){
	
load_data();

	function delay(fn, ms){
		let timer = 0;
		return function(...args){
			clearTimeout(timer)
			timer = setTimeout(fn.bind(this, ...args), ms || 0)
		}
	}

	//on keyup, start the countdown
	$('#caixa_pesquisa').keyup(delay(function(e){
		load_data();
	},800));

function load_data(){

var searchText = $('#caixa_pesquisa').val();
$('#loading').show();  // show loading indicator

$.ajax({
    url:"search_competicao.php",
    method:"POST",
    cache:false,
    data:{searchText:searchText},
    success:function(data){
        $('#loading').hide();  // hide loading indicator
        updateTable(JSON.parse(data),1,0,0);
        localData = JSON.parse(data);
    }
});
}

function updateTable(ajax_data, current_page, highlighted, direction){

    if (!ajax_data || ajax_data.length === 0) {
        var searchText = ($('#caixa_pesquisa').val() || '').trim();
        var emptyHtml = '';
        emptyHtml += '<div class="empty-state-card">';
        emptyHtml += '  <div class="empty-state-icon-wrapper">';
        emptyHtml += '    <span class="material-symbols-outlined">emoji_events</span>';
        emptyHtml += '  </div>';
        if (searchText !== '') {
            var escapedSearch = $('<div>').text(searchText).html();
            emptyHtml += '  <h3 class="empty-state-title">Nenhuma competição encontrada</h3>';
            emptyHtml += '  <p class="empty-state-desc">Não encontramos nenhuma competição correspondente à pesquisa "<strong>' + escapedSearch + '</strong>". Tente buscar por outros termos ou limpe o filtro.</p>';
            emptyHtml += '  <div class="empty-state-actions">';
            emptyHtml += '    <button type="button" class="empty-state-clear-btn" id="btn-limpar-pesquisa">';
            emptyHtml += '      <span class="material-symbols-outlined">backspace</span>';
            emptyHtml += '      <span>Limpar Pesquisa</span>';
            emptyHtml += '    </button>';
            emptyHtml += '  </div>';
        } else {
            emptyHtml += '  <h3 class="empty-state-title">Nenhuma competição cadastrada</h3>';
            emptyHtml += '  <p class="empty-state-desc">Ainda não há competições cadastradas no sistema. Crie sua primeira competição para gerenciar clubes, tabelas e partidas!</p>';
            if (logged == "true") {
                emptyHtml += '  <div class="empty-state-actions">';
                emptyHtml += '    <a href="/competicoes/criar_competicao.php" class="empty-state-btn">';
                emptyHtml += '      <span class="material-symbols-outlined">add_circle</span>';
                emptyHtml += '      <span>Criar Primeira Competição</span>';
                emptyHtml += '    </a>';
                emptyHtml += '  </div>';
            }
        }
        emptyHtml += '</div>';

        $(document).find('.tbl_user_data').html(emptyHtml);

        $('#btn-limpar-pesquisa').on('click', function() {
            $('#caixa_pesquisa').val('');
            load_data();
        });
        return;
    }

    var results_per_page = 18;
    var total_results = ajax_data.length;
    var total_pages = Math.ceil(total_results/results_per_page);

    var treated_page;
    if(current_page == 'final'){
        treated_page = total_pages;
    } else if(current_page == 'inicio'){
        treated_page = 1;
    } else {
        treated_page = current_page;
    }

    var from_result_num = (results_per_page * treated_page) - results_per_page;

    var pgn = pagination(treated_page,total_pages);

    //criar tabela dinamicamente
    var tbl = '';
    tbl += pgn;
    tbl += "<hr>";
    tbl += "<table id='tabelaPrincipal' class='table'>";
        tbl += "<thead id='headings'>";
			tbl += "<tr>";
				tbl += "<th asc='' class='headings' width='26%' id='nome'><span class='th-content'>Competição<span class='material-symbols-outlined ascending hidden'>expand_less</span><span class='material-symbols-outlined descending hidden'>expand_more</span></span></th>";
				tbl += "<th class='headings' width='10%'>Logo</th>";
				tbl += "<th class='headings' width='10%'>Troféu</th>";
				tbl += "<th asc='' class='headings' width='10%' id='ano'><span class='th-content'>Ano<span class='material-symbols-outlined ascending hidden'>expand_less</span><span class='material-symbols-outlined descending hidden'>expand_more</span></span></th>";
				tbl += "<th asc='' class='headings' width='18%' id='federacao'><span class='th-content'>Federação<span class='material-symbols-outlined ascending hidden'>expand_less</span><span class='material-symbols-outlined descending hidden'>expand_more</span></span></th>";
				tbl += "<th asc='' class='headings' width='16%' id='sede'><span class='th-content'>Sede<span class='material-symbols-outlined ascending hidden'>expand_less</span><span class='material-symbols-outlined descending hidden'>expand_more</span></span></th>";
				tbl += "<th class='headings' width='10%'>Opções</th>";
			tbl += "</tr>";
        tbl +=  "</thead>";
        tbl +=  "<tbody>";

        // criar linhas
        $.each(ajax_data, function(index, val){

            if(index>=(from_result_num-1) && index<=(from_result_num+results_per_page-2)){
			
			// genero
			let genderCode = ""
			let genderClass = ""
			if(val['genero'] == 0){
                genderCode = "M";
                genderClass = "genderMas";
            } else {
                genderCode = "F";
                genderClass = "genderFem";
            }
			
			// geração da tabela
            let isAgrupada = (parseInt(val['is_agrupada'] || 0) === 1);
            let rowClass = isAgrupada ? "class='row-competicao-agrupada'" : "";
			let tipoBadge = "";
            if (isAgrupada) {
                tipoBadge = "<span class='badge-tipo-agrupada'><span class='material-symbols-outlined'>calculate</span>Agregada</span>";
            } else if (parseInt(val['tipo']) === 1) {
                tipoBadge = "<span class='badge-tipo-nacional'>Nacional</span>";
            }

            let compLink = isAgrupada 
                ? "/competicoes/soma_tabelas.php?comp1=" + val['id_competicao_1'] + "&comp2=" + val['id_competicao_2']
                : "/competicoes/competitionstatus.php?id=" + val['id'];

            let trofeuHtml = "";
            if (isAgrupada) {
                trofeuHtml = "<span class='material-symbols-outlined' style='color:#6366f1; font-size:1.4rem;' title='Tabela Acumulada'>functions</span>";
            } else {
                trofeuHtml = (val['trofeu'] && val['trofeu'] !== '') 
                    ? "<img class='thumb trofeuThumb' src='/images/trofeus/"+val['trofeu']+"' title='Troféu' />" 
                    : "<img class='thumb trofeuThumb trofeu-hidden' src='' title='Troféu' /><span class='trofeuEmpty' style='font-size:0.85rem; color:#94a3b8;'>-</span>";
                trofeuHtml += "<label for='trofeu"+val['id']+"' class='hiddenInput btn-upload-inline' data-default-label='Trocar troféu' title='Escolher novo troféu' style='display:none;'>Trocar troféu</label>";
                trofeuHtml += "<input type='file' id='trofeu"+val['id']+"' class='file-input-hidden' name='trofeu' accept='.jpg,.png,.jpeg,.webp' />";
            }

            let logoHtml = "";
            if (isAgrupada) {
                logoHtml = "<span class='material-symbols-outlined' style='color:#0284c7; font-size:1.4rem;' title='Tabela Agregada'>table_chart</span>";
            } else {
                logoHtml = "<img class='thumb logoThumb' src='/images/competicoes/"+val['logo']+"' title='Logo' />";
                logoHtml += "<label for='logo"+val['id']+"' class='hiddenInput btn-upload-inline' data-default-label='Trocar logo' title='Escolher novo logo' style='display:none;'>Trocar logo</label>";
                logoHtml += "<input type='file' id='logo"+val['id']+"' class='file-input-hidden' name='logo' accept='.jpg,.png,.jpeg,.webp' />";
            }

			tbl += "<tr id='"+val['id']+"' data-sexo='"+val['sexo']+"' data-agrupada='"+(isAgrupada ? "1" : "0")+"' " + rowClass + " >";
				tbl +=  "<td data-label='Competição'><span class='nomeEditavel' id='nom"+val['id']+"'><a class='linkNome' href='"+compLink+"' style='"+(isAgrupada ? "font-weight:700; color:#4338ca;" : "")+"'>"+val['nome']+"</a></span>" + (isAgrupada ? "" : "<span class=' "+genderClass+" genderSign'>"+genderCode+"</span>") + tipoBadge + "</td>";
				tbl += "<td data-label='Logo'><div class='imageUpload'>"+logoHtml+"</div></td>";
				tbl += "<td data-label='Troféu'><div class='imageUpload'>"+trofeuHtml+"</div></td>";
				tbl += "<td data-label='Ano'><span class='fidelidadeFixo'>"+(val['ano'] || "-")+"</span><input type='number' min='1' max='2100' class=' fidelidade inputHerdeiro' value='"+val['ano']+"' id='ano"+val['id']+"' hidden></td>";
                
				if(val['federacao'] != null){
                    tbl += "<td class='wide' data-label='Federação'>  <span class='nomePais' id='fed"+val['id']+"'>"+val['federacao']+"</span>";
                } else {
                    tbl += "<td data-label='Federação'><span class='nomePais' id='fed"+val['id']+"'>-</span>";
                }
                tbl += " <select class='comboLiga editavel ' id='selfed"+val['idFederacao']+"' hidden>'  ";
				tbl += "<option value='0'>-</option>";
					listaFederacoes.forEach(function(value, key){
						tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
					});

                tbl += "</select>";
				tbl += "</td>";
				
				if(val['idSede'] != 0 && !isAgrupada){
                    tbl += "<td class='wide' data-label='Sede'><img src='/images/bandeiras/"+val['bandeiraSede']+"' class='bandeira nomePais' id='ban"+val['id']+"'>  <span class='nomePais' id='pai"+val['id']+"'>"+val['siglaSede']+"</span>";
                } else {
                    tbl += "<td data-label='Sede'><span class='nomePais' id='pai"+val['id']+"'>" + (isAgrupada ? "-" : "Sem sede fixa") + "</span>";
                }
                tbl += "<select class='comboPais editavel' id='"+val['idSede']+"' hidden>'  ";
						tbl += "<option value='0'>Sem sede fixa</option>";
					listaPaises.forEach(function(value, key){
						tbl += "<option value='"+value[0]+"'>"+value[1]+"</option>";
					});

                tbl += "</select>";
                tbl += "</td>";

                let optionsString = "<td class='wide' data-label='Opções'>";

                if(logged == "true"){
                    if (isAgrupada) {
                        if(admin == "true" || user_id == val['dono']){
                            optionsString += "<a href='"+compLink+"' title='Abrir Dashboard Agregado' class='clickable' style='margin-right:6px;'><span class='material-symbols-outlined inlineButton' style='color:#0284c7;'>open_in_new</span></a>";
                            optionsString += "<a id='delAgr"+val['id']+"' data-id-agrupada='"+val['id']+"' title='Remover Visão Agregada' class='clickable deletar-agrupada'><span class='material-symbols-outlined inlineButton negative'>delete</span></a>";
                        }
                    } else {
                        if(admin == "true" || user_id == val['dono'] || user_id == val['idDonoPais']){
                            optionsString += "<a id='edi"+val['id']+"' title='Editar' class='clickable editar'><span class='material-symbols-outlined inlineButton'>edit</span></a>";
                            let numSimulados = parseInt(val['jogos_simulados'] || 0);
                            if (numSimulados === 0 || admin == "true") {
                                let delTitle = (numSimulados > 0) ? 'Excluir Competição (Possui jogos simulados - Admin)' : 'Excluir Competição';
                                optionsString += "<a id='del"+val['id']+"' data-simulados='"+numSimulados+"' title='"+delTitle+"' class='clickable deletar'><span class='material-symbols-outlined inlineButton negative'>delete</span></a>";
                            }
                            optionsString += "<a hidden id='sal"+val['id']+"' title='Salvar' class='clickable salvar'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
                            optionsString += "<a hidden id='can"+val['id']+"' title='Cancelar' class='clickable cancelar'><span class='material-symbols-outlined inlineButton negative'>close</span></a>";
                        }
                    }
                }
                optionsString += "</td>";
                tbl += optionsString;

                 tbl += "</tr>";


            }
        });

        tbl += '</tbody>';
    tbl += '</table>';
	
	

    //mostrar dados da tabela
    $(document).find('.tbl_user_data').html(tbl);

    addFilters();

    //$(document).find('#'+highlighted).addClass('highlighted');

    if(direction == 1){
        asc = activeDirection;
    }
    if(asc){
        $(document).find('#'+highlighted).find('.descending').addClass('hidden');
        $(document).find('#'+highlighted).find('.ascending').removeClass('hidden');
    } else {
        $(document).find('#'+highlighted).find('.ascending').addClass('hidden');
        $(document).find('#'+highlighted).find('.descending').removeClass('hidden');
    }

    activeSort = highlighted;
    activeDirection = asc;
	
	// inclusão de formulas de edição
	
	 $('.editar').click(function(){
		var tbl_row =  $(this).closest('tr');
		tbl_row.find('span').each(function(index, val){
			$(this).attr('original_entry', $(this).html());
		});
		tbl_row.find('.linkNome').css("cursor","text");
		tbl_row.find('.linkNome').css("pointer-events","none");
		tbl_row.find('.nomeEditavel').attr('contenteditable', 'true').addClass('editavel');
		tbl_row.find('.salvar').show();
		tbl_row.find('.cancelar').show();
		tbl_row.find('.editar').hide();
		tbl_row.find('.deletar').hide();
		tbl_row.find('.nomePais').hide();
		tbl_row.find('.hiddenInput').show();
		tbl_row.find('.fidelidadeFixo').hide();
		tbl_row.find('.fidelidade').show().val(tbl_row.find('.fidelidadeFixo').html());
		
		tbl_row.find('img.thumb').each(function(){
			$(this).attr('data-original-src', $(this).attr('src') || '');
			$(this).attr('data-was-hidden', $(this).hasClass('trofeu-hidden') ? '1' : '0');
		});
		tbl_row.find('.thumb').addClass('editableThumb');

		var paisId = tbl_row.find('.comboPais').attr('id');
		tbl_row.find('.comboPais').show().val(paisId);

		var ligaId = tbl_row.find('.comboLiga').attr('id').replace(/\D/g,'');;
		tbl_row.find('.comboLiga').show().val(ligaId);

});

    $('.imageUpload').on('click', '.thumb.editableThumb', function(){
        $(this).closest('.imageUpload').find('input[type="file"]').trigger('click');
    });

    $('.file-input-hidden').change(function(){
        var input = this;
        var container = $(this).closest('.imageUpload');
        var labelBtn = container.find('.btn-upload-inline');
        var thumb = container.find('img.thumb');
        var emptySpan = container.find('.trofeuEmpty');
        var defaultLabel = labelBtn.attr('data-default-label') || 'Selecionar';

        if (input.files && input.files[0]) {
            var file = input.files[0];
            labelBtn.text('✓ Selecionado').attr('title', file.name).addClass('has-file');
            var reader = new FileReader();
            reader.onload = function(e) {
                thumb.attr('src', e.target.result).removeClass('trofeu-hidden');
                if (emptySpan.length) {
                    emptySpan.hide();
                }
            };
            reader.readAsDataURL(file);
        } else {
            labelBtn.text(defaultLabel).attr('title', defaultLabel).removeClass('has-file');
        }
    });

    $('.cancelar').click(function(){
    var tbl_row =  $(this).closest('tr');
    tbl_row.find('.linkNome').css("cursor","pointer");
    tbl_row.find('.linkNome').css("pointer-events","auto");

    tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
    tbl_row.find('.comboPais').hide();
    tbl_row.find('.comboLiga').hide();
    tbl_row.find('.nomePais').show();
    tbl_row.find('.salvar').hide();
    tbl_row.find('.cancelar').hide();
    tbl_row.find('.editar').show();
    tbl_row.find('.deletar').show();
    tbl_row.find('.thumb').removeClass('editableThumb');
    tbl_row.find('.hiddenInput').hide();
    tbl_row.find('.fidelidadeFixo').show();
    tbl_row.find('.fidelidade').hide();

    tbl_row.find('.file-input-hidden').val('');
    tbl_row.find('.btn-upload-inline').each(function(){
        var defaultLabel = $(this).attr('data-default-label') || 'Selecionar';
        $(this).text(defaultLabel).attr('title', defaultLabel).removeClass('has-file');
    });
    tbl_row.find('img.thumb').each(function(){
        var origSrc = $(this).attr('data-original-src');
        if (origSrc !== undefined) {
            $(this).attr('src', origSrc);
        }
        if ($(this).attr('data-was-hidden') === '1') {
            $(this).addClass('trofeu-hidden');
        } else {
            $(this).removeClass('trofeu-hidden');
        }
    });
    tbl_row.find('.trofeuEmpty').show();

    tbl_row.find('span').each(function(index, val){
        $(this).html($(this).attr('original_entry'));
    });
});

  $(".fidelidade").each(function(){

    $(this).keydown(function () {
    // Save old value.
    if (!$(this).val() || (parseInt($(this).val()) <= 10 && parseInt($(this).val()) >= 1))
    $(this).data("old", $(this).val());
  });

  });

  $(".fidelidade").each(function(){

    $(this).keyup(function () {
    // Check correct, else revert back to old value.
    if (!$(this).val() || (parseInt($(this).val()) <= 10 && parseInt($(this).val()) >= 1));
    else
      $(this).val($(this).data("old"));
  });


  });
  
     
$('.salvar').click(function(){
    var tbl_row =  $(this).closest('tr');
    tbl_row.find('.linkNome').css("cursor","pointer");
    tbl_row.find('.linkNome').css("pointer-events","auto");

    tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
    tbl_row.find('.comboPais').hide();
    tbl_row.find('.comboLiga').hide();
    tbl_row.find('.nomePais').show();
    tbl_row.find('.salvar').hide();
    tbl_row.find('.cancelar').hide();
    tbl_row.find('.editar').show();
    tbl_row.find('.deletar').show();
    tbl_row.find('.thumb').removeClass('editableThumb');
    tbl_row.find('.hiddenInput').hide();
    tbl_row.find('.fidelidadeFixo').show();
    tbl_row.find('.fidelidade').hide();

    var id = tbl_row.attr('id');
    var nome = tbl_row.find('#nom'+id).text();
    var ano = tbl_row.find('#ano'+id).val();
    var federacao = tbl_row.find('.comboLiga').val();
    var sede = tbl_row.find('.comboPais').val();

    //escudo
    var inputLogo = (tbl_row.find('#logo'+id))[0];
    var logo;

    if (inputLogo && inputLogo.files.length > 0) {
       logo = inputLogo.files[0];
    } else {
       logo = null;
    }

    var inputTrofeu = (tbl_row.find('#trofeu'+id))[0];
    var trofeu;

    if (inputTrofeu && inputTrofeu.files.length > 0) {
       trofeu = inputTrofeu.files[0];
    } else {
       trofeu = null;
    }

    var formData = new FormData();
    formData.append('id', id);
    formData.append('nome', nome);
    formData.append('ano', ano);
    formData.append('sede', sede);
    formData.append('federacao', federacao);
     if(logo != null){
        formData.append('logo', logo);
     }
     if(trofeu != null){
        formData.append('trofeu', trofeu);
     }


for (var key of formData.entries()) {
     // console.log(key[0] + ', ' + key[1]);
 }

     $.ajax({
         url: 'alterar_competicao.php',
         processData: false,
		 contentType: false,
         cache: false,
         type: "POST",
         dataType: 'json',
         data: formData,
		 })

                .done(function(data) {

        // log data to the console so we can see
        // console.log(data);


        if (! data.success) {
            window.scrollTo(0, 0);
            $('#modalProposta').hide();
            $('#errorbox').append('<div class="alert alert-danger">Não foi possível editar a competição: '+data.error+'</div>');


        } else {

        $('#modalProposta').hide();
            //$('#errorbox').append("<div class='alert alert-success'>A ação foi concluída com sucesso!</div>");

            location.reload();

        }

        // here we will handle errors and validation messages
        }).fail(function(jqXHR, textStatus, errorThrown ){
            // console.log("Erro");
            // console.log(jqXHR);
            // console.log(textStatus);
            // console.log(errorThrown);
            $('#modalProposta').hide();
            $('#errorbox').append('<div class="alert alert-danger">Não foi possível editar a competição: '+errorThrown+'</div>');
        });

});

$(document).on('click', '.deletar', function(){
    var tbl_row = $(this).closest('tr');
    var id = tbl_row.attr('id');
    var nome = tbl_row.find('#nom'+id).text().trim();

    var numSim = parseInt($(this).data('simulados') || 0);
    var confirmMsg = (numSim > 0)
        ? 'ATENÇÃO (ADMIN): A competição "' + nome + '" possui ' + numSim + ' jogo(s) simulado(s)!\n\nDeseja realmente excluir esta competição e TODOS os seus confrontos simulados e agendados permanentemente?\n(Esta ação apagará tabelas, estatísticas, suspensões e registros do simulador interno).'
        : 'Tem certeza de que deseja excluir a competição "' + nome + '"?\nEsta ação apagará as configurações e jogos agendados não iniciados permanentemente.';

    if (confirm(confirmMsg)) {
        $.ajax({
            url: 'excluir_competicao.php',
            type: 'POST',
            dataType: 'json',
            data: { id: id }
        }).done(function(data) {
            if (!data.success) {
                window.scrollTo(0, 0);
                $('#errorbox').html('<div class="alert alert-danger">Não foi possível excluir a competição: ' + (data.error || 'Erro desconhecido') + '</div>');
            } else {
                location.reload();
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            window.scrollTo(0, 0);
            $('#errorbox').html('<div class="alert alert-danger">Erro de comunicação ao excluir competição: ' + errorThrown + '</div>');
        });
    }
});

$(document).on('click', '.deletar-agrupada', function(){
    var tbl_row = $(this).closest('tr');
    var idAgrupada = $(this).data('id-agrupada') || tbl_row.attr('id');
    var nome = tbl_row.find('#nom'+idAgrupada).text().trim();

    if (confirm('Deseja remover a visão agrupada "' + nome + '" da sua lista? (As competições originais não serão afetadas).')) {
        $.ajax({
            url: 'excluir_visao_agrupada.php',
            type: 'POST',
            dataType: 'json',
            data: { id: idAgrupada }
        }).done(function(data) {
            if (!data.success) {
                alert('Não foi possível remover: ' + (data.error || 'Erro desconhecido'));
            } else {
                location.reload();
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            alert('Erro de comunicação: ' + errorThrown);
        });
    }
});


$(document).on('click', '.pagination_link', function(){
    var page = $(this).attr('id');
    updateTable(localData, page,activeSort, 1);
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
    $(document).find('.headings').click(function(){
       treatResults(this);


    });
}

function treatResults(item){
    var id = $(item).attr('id');

    sortResults(id, asc);

    if(asc){
        asc = false;
    } else {
        asc = true;
    }

}

function sortResults(prop, asc) {

if(prop == 'pontos'){

    localData = localData.sort(
        function(a,b){
            if (asc) return a[prop] - b[prop];
            if (!asc) return b[prop] - a[prop];
            else return 0;
        }
    );
} else {
    localData = localData.sort(
        function(a, b) {
            if (((a[prop] < b[prop]) && (!asc))||((a[prop] > b[prop]) && (asc))) return 1;
            else if (((a[prop] > b[prop]) && (!asc))||((a[prop] < b[prop]) && (asc))) return -1;
            else return 0;
        }
    );
}


    updateTable(localData, 1,prop,0);

}
 
}

});

</script>

<main class="propostas-container">
    <div id='errorbox'></div>
    <div id='error_box'></div>

    <div class="propostas-card">
        <div class="header-actions-container">
            <h2 class="propostas-title">🏆 Índice de Competições</h2>
            <div class="header-buttons-wrapper">
                <div id='search_wrapper'>
                    <input type="text" id='caixa_pesquisa' placeholder='Pesquisar...'>
                    <span class='material-symbols-outlined'>search</span>
                </div>
                <a href="/competicoes/soma_tabelas.php" class="btn-action-primary" id="btn-soma-tabelas" style="background: #0284c7;" title="Somar tabelas e estatísticas de duas competições (Modo Apertura & Clausura)">
                    <span class="material-symbols-outlined">calculate</span>
                    <span>Soma de Tabelas</span>
                </a>
                <?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true && !($_SESSION['emTestes'] ?? false)): ?>
                    <a href="/competicoes/criar_competicao.php" class="btn-action-primary" id="btn-criar-competicao">
                        <span class="material-symbols-outlined">add_circle</span>
                        <span>Criar Competição</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class='tbl_user_data'>
            <div id='loading' style='display:none; text-align:center; padding: 2rem;'><img src='/images/icons/ajax-loader.gif'></div>
        </div>
    </div>
</main>

<?php
} else {
    echo "Usuário, por favor refaça o login.";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
