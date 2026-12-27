<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

// page given in URL parameter, default page is one
$page = (isset($_GET['page']) && is_numeric($_GET['page']) && (int)$_GET['page'] > 0) ? (int)$_GET['page'] : 1;

// set number of records per page
$records_per_page = 15;

// calculate for the query LIMIT clause
$from_record_num = ($records_per_page * $page) - $records_per_page;

$id_jogador = (isset($_GET['player']) && is_numeric($_GET['player'])) ? (int)$_GET['player'] : 0;

//estabelecer conexão com banco de dados
require_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/tecnico.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");
require_once($_SERVER['DOCUMENT_ROOT']."/objetos/estadio.php");
require_once($_SERVER['DOCUMENT_ROOT']."/lib/functions.php");
require_once($_SERVER['DOCUMENT_ROOT']."/lib/aderencia_jogador.php");

$database = new Database();
$db = $database->getConnection();

$pais = new Pais($db);
$jogador = new Jogador($db);
$tecnicoObj = new Tecnico($db);
$time = new Time($db);
$liga = new Liga($db);

// query times
$info = $jogador->readInfo($id_jogador);

$nome_jogador = $info['nome']; //ok entrada pagina
$foto_jogador = $info['foto'];
$pais_jogador = $info['Pais']; //ok
$time_jogador = $info['time']; //ok entrada pagina
$liga_time = $info['liga']; //ok entrada pagina
$pais_time = $info['paisTime']; //ok
$tier_liga = $info['tier']; //ok
$id_time = $info['idTime']; //ok
$id_liga = $info['idLiga']; //ok
$id_pais = $info['idPais']; //ok
$logo_liga = $info['logoLiga']; //ok
$escudo_time = $info['escudoTime']; //ok
$bandeira_pais = $info['bandeiraPais']; //ok
$donoPais = $info['donoPais'];
$idade_jogador = $info['idade']; //ok
$nascimento_jogador = $info['nascimento']; //ok
$posicoes_jogador = str_pad($info['stringPosicoes'] ?? '', 15, '0');
$isGoleiro = ($posicoes_jogador[0] == 1? 1:0);
$valor_jogador = $info['valor']; //ok
$salario_jogador = $info['salario']; //ok
$desde_quando = $info['inicioContrato'];
$ate_quando = $info['fimContrato'];
$nome_pais_time = $info['nomePaisTime']; //ok
$bandeira_pais_time = $info['bandeiraPaisTime']; //ok
$nivel_jogador = $info['Nivel'];
$lesionado_ate = $info['lesionado_ate'] ?? null;
$numero_camisa = $info['numeroCamisa'] ?? null;
$disponibilidade_jogador = $info['disponibilidade'] ?? 0;
$data_falecimento = $info['data_falecimento'] ?? null;
$isFalecido = ((int)$disponibilidade_jogador === -3 || !empty($data_falecimento));


$jogadorValido = ($id_jogador > 0 && !empty($info['nome']));

if(isset($_SESSION['user_id']) && $donoPais == $_SESSION["user_id"]){
    $donoLogado = true;
} else {
    $donoLogado = false;
}
$isAdmin = (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1 && empty($_SESSION['impersonated']));

$estatisticas_clube = $jogadorValido ? $jogador->obterEstatisticasPorClube($id_jogador) : [];
$personalidade = $jogador->avaliarPersonalidade($id_jogador);
$atributosBrutosBanco = $jogadorValido ? aderencia_extrair_atributos($info, (bool)$isGoleiro) : [];
$perfisLista = $jogadorValido ? $jogador->listarPerfis() : [];
$diagAderencia = $jogadorValido ? aderencia_avaliar($atributosBrutosBanco, $posicoes_jogador, $perfisLista) : null;
$tecnicoVinculado = $jogadorValido ? $tecnicoObj->buscarPorIdJogador($id_jogador) : null;
$sugestaoTecnico = $jogadorValido ? Tecnico::sugerirAtributosPorJogador($info) : ['nivel' => 6, 'mentalidade' => 3, 'estilo' => 3];
$podeGerenciarCarreira = ($jogadorValido && ($donoLogado || $isAdmin));

if($isGoleiro){
	$attribute_array = adjustAttributes(true, $info['Nivel'], 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, $info['Reflexos'], $info['Seguranca'],  $info['Saidas'],  $info['JogoAereo'],  $info['Lancamentos'],  $info['DefesaPenaltis']);
} else {
	$attribute_array = adjustAttributes(false, $info['Nivel'], $info['Marcacao'], $info['Desarme'], $info['VisaoJogo'], $info['Movimentacao'], $info['Cruzamentos'], $info['Cabeceamento'], $info['Tecnica'], $info['ControleBola'], $info['Finalizacao'], $info['FaroGol'], $info['Velocidade'], $info['Forca'], 0, 0, 0, 0, 0, 0);
}


$page_title = $nome_jogador;
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'playerstatus_redesign';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");
?>
<style>
.stamp {
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: bold;
    text-transform: uppercase;
    display: inline-block;
    margin-left: 5px;
    vertical-align: middle;
}
.stamp-definitiva { background-color: #2e7d32; color: white; }
.stamp-semcusto { background-color: #546e7a; color: white; }
.stamp-emprestimo { background-color: #1976d2; color: white; }
.stamp-extensao { background-color: #7b1fa2; color: white; }
.stamp-retorno { background-color: #f57c00; color: white; }
.stamp-fim { background-color: #c62828; color: white; }
</style>


<script>




$("document").ready(function(){
	
	var donoLogado = <?php echo $donoLogado?1:0 ?>;
	var idJogadorAtual = <?php echo (int)$id_jogador; ?>;
	var results = <?php echo json_encode($attribute_array); ?>;
	var isGoleiro = <?php echo $isGoleiro; ?>;

	var isFalecido = <?php echo $isFalecido ? 1 : 0; ?>;
	var podeEditarAderencia = (donoLogado === 1 && !isFalecido);
	var aderenciaSalva = <?php echo json_encode($diagAderencia, JSON_UNESCAPED_UNICODE); ?>;
	var aderenciaAtual = aderenciaSalva;
	var mapaPosicoesCss = ['posGoleiro','posLD','posLE','posZagueiro','posAD','posAE','posVolante','posMD','posME','posMeia','posPD','posPE','posArmador','posAtacanteMov','posAtacanteArea'];

	attribute_chart(results, isGoleiro);
	render_aderencia(aderenciaAtual, aderenciaSalva, false);
	
	if(donoLogado && !isFalecido){
		$("#form-atributos :input").change(function() {
			level_distributor();
			$("#container-salvar-atributos").show();
		});
	} else if(isFalecido){
		$("#form-atributos :input").prop("disabled", true);
	}

function escapeHtmlAderencia(str){
	return String(str || '').replace(/[&<>"']/g, function(m) {
		return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
	});
}

function atualizar_campinho_posicoes(stringPosicoes){
	var sp = String(stringPosicoes || '').padEnd(15, '0');
	for(var i = 0; i < mapaPosicoesCss.length; i++){
		var el = document.querySelector('#info_posicionamento .' + mapaPosicoesCss[i]);
		if(!el) continue;
		if(sp.charAt(i) === '1'){
			el.removeAttribute('hidden');
		} else {
			el.setAttribute('hidden', 'hidden');
		}
	}
}

function render_aderencia(diagAtual, diagSalvo, isPreview, customNote){
	var $card = $("#card-aderencia-posicao");
	if(!$card.length) return;
	if(!diagAtual){
		$card.hide();
		return;
	}
	$card.show();

	var estado = diagAtual.estado || 'coerente';
	var perc = (typeof diagAtual.aderencia === 'number') ? diagAtual.aderencia : 0;
	var siglasAtuais = (diagAtual.posicoesAtuais || []).map(function(p){ return p.sigla; }).join('-') || 'Sem posição';

	var badgeLabel = 'Coerente';
	var badgeCls = 'is-coerente';
	if(estado === 'zerado'){
		badgeLabel = 'Sem atributos';
		badgeCls = 'is-zerado';
	} else if(estado === 'baixa'){
		badgeLabel = 'Baixa aderência';
		badgeCls = 'is-baixa';
	}

	var percText = (estado === 'zerado') ? '—' : (perc + '%');
	var barWidth = (estado === 'zerado') ? 0 : Math.max(4, Math.min(100, perc));

	var resumoHtml = '';
	if(estado === 'zerado'){
		resumoHtml = 'Jogador sem distribuição de atributos definida para <strong>' + escapeHtmlAderencia(siglasAtuais) + '</strong>.';
	} else if(estado === 'baixa'){
		var melhorGlobal = diagAtual.melhorPerfilGlobal || 'outro perfil';
		var sugSiglas = (diagAtual.posicoesSugeridas || []).map(function(s){ return s.sigla; }).join(' / ');
		if(sugSiglas){
			resumoHtml = 'Atributos combinam mais com <strong>' + escapeHtmlAderencia(sugSiglas) + '</strong> do que com <strong>' + escapeHtmlAderencia(siglasAtuais) + '</strong> (perfil mais próximo: <strong>' + escapeHtmlAderencia(melhorGlobal) + '</strong>).';
		} else {
			resumoHtml = 'Atributos pouco definidos para <strong>' + escapeHtmlAderencia(siglasAtuais) + '</strong> (perfil mais próximo: <strong>' + escapeHtmlAderencia(melhorGlobal) + '</strong>).';
		}
	} else {
		var melhorPos = diagAtual.melhorPerfilPosicao || '';
		resumoHtml = 'Atributos alinhados à posição (<strong>' + escapeHtmlAderencia(siglasAtuais) + '</strong>)' +
			(melhorPos ? ' — perfil mais próximo: <strong>' + escapeHtmlAderencia(melhorPos) + '</strong>.' : '.');
	}

	var html = '' +
		'<div class="aderencia-header">' +
			'<span class="aderencia-titulo">Aderência à Posição</span>' +
			'<span class="aderencia-badge ' + badgeCls + '">' + badgeLabel + (estado !== 'zerado' ? ' &bull; ' + percText : '') + '</span>' +
		'</div>' +
		'<div class="aderencia-barra-bg"><div class="aderencia-barra-fill ' + badgeCls + '" style="width:' + barWidth + '%;"></div></div>' +
		'<p class="aderencia-resumo">' + resumoHtml + '</p>';

	if(isPreview && customNote){
		html += '<p class="aderencia-preview-note">' + customNote + '</p>';
	} else if(isPreview){
		html += '<p class="aderencia-preview-note">Prévia não salva — clique em <strong>Salvar Atributos</strong> para confirmar.</p>';
	}

	if(podeEditarAderencia && diagSalvo){
		if(diagSalvo.estado === 'zerado' && (diagSalvo.perfisCompativeis || []).length > 0){
			var opts = (diagSalvo.perfisCompativeis || []).map(function(nome){
				return '<option value="' + escapeHtmlAderencia(nome) + '">' + escapeHtmlAderencia(nome) + '</option>';
			}).join('');
			html += '<div class="aderencia-acoes">' +
				'<select id="select-arquetipo-aderencia" class="aderencia-select">' + opts + '</select>' +
				'<button type="button" id="btn-aplicar-arquetipo" class="btn-aderencia-primary">' +
					'<span class="material-symbols-outlined">auto_fix_high</span> Preencher por arquétipo' +
				'</button>' +
			'</div>';
		} else if(diagSalvo.estado === 'baixa'){
			html += '<div class="aderencia-acoes">';
			if(!diagSalvo.isGoleiro && diagSalvo.melhorPerfilPosicao){
				html += '<button type="button" id="btn-puxao-suave" class="btn-aderencia-primary">' +
					'<span class="material-symbols-outlined">tune</span> Aproximar atributos da posição' +
				'</button>';
			}
			var sugs = diagSalvo.posicoesSugeridas || [];
			if(sugs.length > 0){
				html += '<div class="aderencia-pos-box">';
				if(sugs.length > 1){
					var posOpts = sugs.map(function(s){
						return '<option value="' + s.idx + '" data-sigla="' + escapeHtmlAderencia(s.sigla) + '" data-nome="' + escapeHtmlAderencia(s.nome) + '">' +
							escapeHtmlAderencia(s.sigla + ' — ' + s.nome) +
						'</option>';
					}).join('');
					html += '<select id="select-posicao-aderencia" class="aderencia-select">' + posOpts + '</select>';
				}
				var firstSug = sugs[0];
				var btnPosTexto = (sugs.length === 1) ? ('Ajustar posição para ' + firstSug.sigla) : 'Ajustar posição';
				html += '<button type="button" id="btn-ajustar-posicao" class="btn-aderencia-secondary" data-single-idx="' + (sugs.length === 1 ? firstSug.idx : '') + '">' +
					'<span class="material-symbols-outlined">swap_horiz</span> <span class="btn-pos-label">' + escapeHtmlAderencia(btnPosTexto) + '</span>' +
				'</button>';
				if(diagSalvo.podeAdicionarPosicao){
					html += '<label class="aderencia-check-manter">' +
						'<input type="checkbox" id="chk-manter-posicoes"> Manter posições atuais (adicionar)' +
					'</label>';
				}
				html += '</div>';
			}
			html += '</div>';
		}
	}

	$card.html(html);
}

$("#card-aderencia-posicao").on("click", "#btn-aplicar-arquetipo", function(){
	var $btn = $(this);
	var perfil = $("#select-arquetipo-aderencia").val() || '';
	$btn.prop("disabled", true);
	var fd = new FormData();
	fd.append('acao', 'preview_arquetipo');
	fd.append('idJogador', idJogadorAtual);
	fd.append('perfil', perfil);

	$.ajax({
		url: '../jogadores/alterar_atributos.php',
		type: 'POST',
		dataType: 'json',
		cache: false,
		processData: false,
		contentType: false,
		data: fd
	}).done(function(data){
		if(data.success){
			attribute_chart(data.attributeArray, isGoleiro);
			update_personality(data.personalidade || {});
			aderenciaAtual = data.aderencia || aderenciaAtual;
			if(data.aderenciaSalva) aderenciaSalva = data.aderenciaSalva;
			var note = 'Prévia aplicada (<strong>' + escapeHtmlAderencia(data.perfilAplicado || perfil) + '</strong>) — clique em <strong>Salvar Atributos</strong> para confirmar.';
			render_aderencia(aderenciaAtual, aderenciaSalva, true, note);
			$("#container-salvar-atributos").show();
		} else {
			alert(data.error || 'Não foi possível aplicar o arquétipo.');
		}
	}).fail(function(){
		alert('Erro ao comunicar com o servidor.');
	}).always(function(){
		$btn.prop("disabled", false);
	});
});

$("#card-aderencia-posicao").on("click", "#btn-puxao-suave", function(){
	var $btn = $(this);
	$btn.prop("disabled", true);
	var fd = new FormData();
	fd.append('acao', 'preview_puxao');
	fd.append('idJogador', idJogadorAtual);

	$.ajax({
		url: '../jogadores/alterar_atributos.php',
		type: 'POST',
		dataType: 'json',
		cache: false,
		processData: false,
		contentType: false,
		data: fd
	}).done(function(data){
		if(data.success){
			attribute_chart(data.attributeArray, isGoleiro);
			update_personality(data.personalidade || {});
			aderenciaAtual = data.aderencia || aderenciaAtual;
			if(data.aderenciaSalva) aderenciaSalva = data.aderenciaSalva;
			var note = 'Prévia aproximada em direção a <strong>' + escapeHtmlAderencia(data.perfilAlvo || '') + '</strong> — clique em <strong>Salvar Atributos</strong> para confirmar.';
			render_aderencia(aderenciaAtual, aderenciaSalva, true, note);
			$("#container-salvar-atributos").show();
		} else {
			alert(data.error || 'Não foi possível aproximar os atributos.');
		}
	}).fail(function(){
		alert('Erro ao comunicar com o servidor.');
	}).always(function(){
		$btn.prop("disabled", false);
	});
});

$("#card-aderencia-posicao").on("click", "#btn-ajustar-posicao", function(){
	var $btn = $(this);
	var sugs = (aderenciaSalva && aderenciaSalva.posicoesSugeridas) ? aderenciaSalva.posicoesSugeridas : [];
	var posIndex = $btn.attr('data-single-idx');
	if(!posIndex){
		posIndex = $("#select-posicao-aderencia").val();
	}
	posIndex = parseInt(posIndex, 10);
	if(isNaN(posIndex)) return;

	var sugObj = null;
	for(var i = 0; i < sugs.length; i++){
		if(parseInt(sugs[i].idx, 10) === posIndex){
			sugObj = sugs[i];
			break;
		}
	}
	var novaSigla = sugObj ? sugObj.sigla : '';
	var atuaisSiglas = (aderenciaSalva && aderenciaSalva.posicoesAtuais ? aderenciaSalva.posicoesAtuais : []).map(function(p){ return p.sigla; }).join('-') || 'Sem posição';
	var manter = $("#chk-manter-posicoes").is(":checked");
	var modo = manter ? 'adicionar' : 'substituir';
	var resumoMudanca = manter
		? ('Adicionar ' + novaSigla + ' mantendo as posições atuais (' + atuaisSiglas + ')?')
		: ('Alterar posição de ' + atuaisSiglas + ' para ' + novaSigla + '?');

	if(!confirm(resumoMudanca + '\nO valor de passe do jogador será mantido inalterado.')){
		return;
	}

	$btn.prop("disabled", true);
	var fd = new FormData();
	fd.append('idJogador', idJogadorAtual);
	fd.append('posIndex', posIndex);
	fd.append('modo', modo);

	$.ajax({
		url: '../jogadores/ajustar_posicao_aderencia.php',
		type: 'POST',
		dataType: 'json',
		cache: false,
		processData: false,
		contentType: false,
		data: fd
	}).done(function(data){
		if(data.success){
			atualizar_campinho_posicoes(data.stringPosicoes);
			aderenciaSalva = data.aderenciaSalva || data.aderencia;
			aderenciaAtual = aderenciaSalva;
			render_aderencia(aderenciaAtual, aderenciaSalva, false);
		} else {
			alert(data.error || 'Não foi possível ajustar a posição.');
			$btn.prop("disabled", false);
		}
	}).fail(function(){
		alert('Erro ao comunicar com o servidor.');
		$btn.prop("disabled", false);
	});
});
	
function update_personality(personalidade){
	var keys = Object.keys(personalidade || {}).slice(0, 3);
	var vals = Object.values(personalidade || {}).slice(0, 3);
	if(keys.length === 0){
		$("#personalidade").html("<p class='aderencia-sem-perfil'>Sem perfil definido para os atributos atuais.</p>");
		return;
	}
	var html = "";
	for(var i = 0; i < keys.length; i++){
		var v = Number(vals[i]) || 0;
		html += "<div class='fundo-barra'><div class='barra-cheia' style='width:" + v + "%'></div><p class='texto-barra'>" + escapeHtmlAderencia(keys[i]) + " (" + v.toFixed(2) + "%)</p></div>";
	}
	$("#personalidade").html(html);
}
	
	
function attribute_chart(results, isGoleiro){

if(isGoleiro){
	 data = [{
		  type: 'scatterpolar',
		  mode: "markers",
		  r: Object.values(results),
		  theta: ['REF','SEG','SAI','JOG', 'LAN','PEN'],
		  fill: 'toself'
		}]
} else {
	 data = [{
		  type: 'scatterpolar',
		  mode: "markers",
		  r: Object.values(results),
		  theta: ['MAR','DES','VIS','MOV', 'CRU','CAB', 'TEC', 'CON', 'FIN', 'FAR', 'VEL', 'FOR'],
		  fill: 'toself'
		}]
}

 layout = {
  margin: {
   l: 40,
   r: 40,
   b: 40,
   t: 40,
   pad: 4
 },
  polar: {
    radialaxis: {
      visible: true,
      range: [0, 10],
      color:"#000000",
      showline: false,
      linewidth: 0,
      ticks: "",
      showticklabels: false
    },
    angularaxis: {
      color:"#000000",
      type: "category"
    },
    bgcolor: 'rgba(0,0,0,0)',
  },
  showlegend: false,
  paper_bgcolor: 'rgba(0,0,0,0)',
  plot_bgcolor: 'rgba(0,0,0,0)',
  font: {
    color:"#334155"
  },
  gridshape: "linear"


}

if(isGoleiro){
	$("#jogo-aereo").val(results.jogoAereo);
	$("#reflexos").val(results.reflexos);
	$("#lancamentos").val(results.lancamentos);
	$("#penaltis").val(results.defesaPenaltis);
	$("#saida-bola").val(results.saidas);
	$("#seguranca").val(results.seguranca);
} else {
	$("#movimentacao").val(results.movimentacao);
	$("#visao").val(results.visaoJogo);
	$("#desarme").val(results.desarme);
	$("#marcacao").val(results.marcacao);
	$("#forca").val(results.forca);
	$("#velocidade").val(results.velocidade);
	$("#faroGol").val(results.faroGol);
	$("#finalizacao").val(results.finalizacao);
	$("#controle").val(results.controleBola);
	$("#tecnica").val(results.tecnica);
	$("#cabeceamento").val(results.cabeceamento);
	$("#cruzamentos").val(results.cruzamentos);

}

Plotly.newPlot("attribute-chart", data, layout, {staticPlot: true, responsive: true},
{displayModeBar: false});

}


	
function level_distributor(){
  var level = <?php echo $nivel_jogador;?> ;
  
  var formData = new FormData();
  formData.append('idJogador', idJogadorAtual);

  
  if(isGoleiro){
	var jogo_aereo = $("#jogo-aereo").val();
	var saida_bola = $("#saida-bola").val();
	var seguranca = $("#seguranca").val();
	var reflexos = $("#reflexos").val();
	var penaltis = $("#penaltis").val();
	var lancamentos = $("#lancamentos").val();
	
	formData.append('isGoleiro', isGoleiro);
	formData.append('level', level);
	formData.append('jogo_aereo', jogo_aereo);
	formData.append('saida_bola', saida_bola);
	formData.append('seguranca', seguranca);
	formData.append('reflexos', reflexos);
	formData.append('penaltis', penaltis);
	formData.append('lancamentos', lancamentos);

	
  } else {
	var movimentacao = $("#movimentacao").val();
	var visao = $("#visao").val();
	var desarme = $("#desarme").val();
	var marcacao = $("#marcacao").val();
	var forca = $("#forca").val();
	var velocidade = $("#velocidade").val();
	var faroGol = $("#faroGol").val();
	var finalizacao = $("#finalizacao").val();
	var controle = $("#controle").val();
	var tecnica = $("#tecnica").val();
	var cabeceamento = $("#cabeceamento").val();
	var cruzamentos = $("#cruzamentos").val();
	
	formData.append('isGoleiro', isGoleiro);
	formData.append('level', level);
	formData.append('movimentacao', movimentacao);
	formData.append('visao', visao);
	formData.append('desarme', desarme);
	formData.append('marcacao', marcacao);
	formData.append('forca', forca);
	formData.append('velocidade', velocidade);
	formData.append('faroGol', faroGol);
	formData.append('finalizacao', finalizacao);
	formData.append('controle', controle);
	formData.append('tecnica', tecnica);
	formData.append('cabeceamento', cabeceamento);
	formData.append('cruzamentos', cruzamentos);

  }
 

   $.ajax({
    url: '../jogadores/alterar_atributos.php',
    type: 'POST',
    dataType: 'json',
	cache: false,
	processData: false,
	contentType: false,
    data: formData 
  })
  .done(function(data) {
	  
	  //console.log("Nivel: " + level);
	  
	 let attributeValues = Object.values(data.attributeArray);
	 
	  
	  let sumAttributes = attributeValues.reduce((a, b) => a + b, 0);

		//console.log("Soma atributos: " + sumAttributes);
		
		//console.log(data.personalidade);
	  
	  attribute_chart(data.attributeArray, isGoleiro);
	  update_personality (data.personalidade);
	  if(data.aderencia){
		  aderenciaAtual = data.aderencia;
		  if(data.aderenciaSalva) aderenciaSalva = data.aderenciaSalva;
		  render_aderencia(aderenciaAtual, aderenciaSalva, true);
	  }
	  });
  
  

  
}


		$('#salvarDados').click(function(){
			
			let idJogador = <?php echo $id_jogador;?> ;	
			let level = <?php echo $nivel_jogador;?> ;
			let formData = new FormData();
			
			formData.append('isGoleiro', isGoleiro);
			formData.append('level', level);
			formData.append('idJogador', idJogador);
			formData.append('salvar', true);
		  
		  if(isGoleiro){
			let jogo_aereo = $("#jogo-aereo").val();
			let saida_bola = $("#saida-bola").val();
			let seguranca = $("#seguranca").val();
			let reflexos = $("#reflexos").val();
			let penaltis = $("#penaltis").val();
			let lancamentos = $("#lancamentos").val();
		
			formData.append('jogo_aereo', jogo_aereo);
			formData.append('saida_bola', saida_bola);
			formData.append('seguranca', seguranca);
			formData.append('reflexos', reflexos);
			formData.append('penaltis', penaltis);
			formData.append('lancamentos', lancamentos);
			
		  } else {
			let movimentacao = $("#movimentacao").val();
			let visao = $("#visao").val();
			let desarme = $("#desarme").val();
			let marcacao = $("#marcacao").val();
			let forca = $("#forca").val();
			let velocidade = $("#velocidade").val();
			let faroGol = $("#faroGol").val();
			let finalizacao = $("#finalizacao").val();
			let controle = $("#controle").val();
			let tecnica = $("#tecnica").val();
			let cabeceamento = $("#cabeceamento").val();
			let cruzamentos = $("#cruzamentos").val();
			
			formData.append('movimentacao', movimentacao);
			formData.append('visao', visao);
			formData.append('desarme', desarme);
			formData.append('marcacao', marcacao);
			formData.append('forca', forca);
			formData.append('velocidade', velocidade);
			formData.append('faroGol', faroGol);
			formData.append('finalizacao', finalizacao);
			formData.append('controle', controle);
			formData.append('tecnica', tecnica);
			formData.append('cabeceamento', cabeceamento);
			formData.append('cruzamentos', cruzamentos);
		  }

			// let total = 0;

			// for (var value of formData.values()) {
			 // total += parseInt(value);
			// }

			// console.log(total);

			// for (var key of formData.entries()) {
				 // console.log(key[0] + ', ' + key[1]);
			 // }

			 $.ajax({
				url: '../jogadores/alterar_atributos.php',
				 processData: false,
				contentType: false,
				cache: false,
				type: "POST",
				dataType: 'json',
				 data: formData,
					  success: function(data) {
						  if(data.error != ''){
							alert(data.error)
						  }
						  $("#container-salvar-atributos").hide();
						    attribute_chart(data.attributeArray, isGoleiro);
							update_personality (data.personalidade);
							if(data.aderenciaSalva){
								aderenciaSalva = data.aderenciaSalva;
								aderenciaAtual = data.aderencia || data.aderenciaSalva;
								render_aderencia(aderenciaAtual, aderenciaSalva, false);
							}
						  
					  },
					  error: function(data) {
						  successmessage = 'Error';
						  alert("Erro, o procedimento não foi realizado, tente novamente.");
					  }
				  });
		 });	

});


</script>



<?php

echo "<main class='propostas-container' style='padding-top: 80px; padding-bottom: 60px;'>";
echo "<div class='propostas-card'>";
echo "<div id='quadro-container'>";
echo "<div id='quadro-superior'>";
echo "<div id='quadro-nomes'>";
echo "<h2>";
if ($numero_camisa !== null && $numero_camisa !== '') {
    echo "<span class='jersey-icon' title='Número da camisa'>{$numero_camisa}</span> ";
}
echo $nome_jogador;
if ($isFalecido) {
    $dataFalecFmt = !empty($data_falecimento) ? date('d/m/Y', strtotime($data_falecimento)) : "";
    $labelFalec = $dataFalecFmt ? "Falecido em " . $dataFalecFmt : "Falecido";
    echo " <span class='stamp stamp-falecido' title='{$labelFalec}'><span class='cruz-morte'>†</span> <svg class='luto-icon' viewBox='0 0 24 24' width='14' height='14' fill='currentColor'><path d='M12 2C8.69 2 6 4.69 6 8c0 2.21 1.2 4.15 3 5.19V22l3-2 3 2v-8.81c1.8-1.04 3-2.98 3-5.19 0-3.31-2.69-6-6-6zm0 2c2.21 0 4 1.79 4 4 0 1.25-.58 2.37-1.49 3.1-.47.38-.51 1.07-.09 1.5.42.43 1.12.43 1.58.01C17.26 11.45 18 9.82 18 8c0-3.31-2.69-6-6-6s-6 2.69-6 6c0 1.82.74 3.45 1.99 4.61.47.42 1.16.42 1.59-.01.42-.43.38-1.12-.09-1.5C8.58 10.37 8 9.25 8 8c0-2.21 1.79-4 4-4z'/></svg> " . $labelFalec . "</span>";
}
if (!empty($lesionado_ate) && strtotime($lesionado_ate) >= strtotime(date('Y-m-d'))) {
    echo " <span class='stamp stamp-fim' style='background-color:#d32f2f; color:#fff;'><span class='material-symbols-outlined' style='font-size:0.8rem; vertical-align:middle;'>medical_services</span> Lesionado até " . date('d/m/Y', strtotime($lesionado_ate)) . "</span>";
}
echo " </h2>";
if ($id_time == 0) {
    echo "<h3><span>".$time_jogador."</span></h3>";
} else {
    echo "<h3><a href='paisstatus.php?country=".$pais_time."'><img class='smallthumb' src='/images/bandeiras/{$bandeira_pais_time}'>&nbsp" . $nome_pais_time ."</a><a href='leaguestatus.php?league=".$id_liga."'> - <img class='smallthumb' src='/images/ligas/{$logo_liga}'>&nbsp" . $liga_time ." (tier {$tier_liga})</a><a href='teamstatus.php?team=".$id_time."'> - <img class='smallthumb' src='/images/escudos/{$escudo_time}'>&nbsp".$time_jogador." </a></h3> ";
}
if ($tecnicoVinculado) {
    $statusTecLabel = 'Sem clube';
    if ((int)$tecnicoVinculado['disponibilidade'] === -3 || !empty($tecnicoVinculado['data_falecimento'])) {
        $statusTecLabel = 'Falecido';
    } elseif ((int)$tecnicoVinculado['disponibilidade'] === -1) {
        $statusTecLabel = 'Aposentado';
    } elseif (!empty($tecnicoVinculado['idTime']) && (int)$tecnicoVinculado['idTime'] > 0) {
        $statusTecLabel = htmlspecialchars($tecnicoVinculado['time']);
    }
    echo "<div class='vinculo-carreira-bar'>";
    echo "  <a href='/ligas/coachstatus.php?coach=" . (int)$tecnicoVinculado['id'] . "' class='vinculo-carreira-link'>";
    echo "    <span class='material-symbols-outlined'>sports</span>";
    echo "    <span>Carreira como Técnico: <strong>" . $statusTecLabel . "</strong></span>";
    echo "    <span class='material-symbols-outlined vinculo-arrow'>arrow_forward</span>";
    echo "  </a>";
    if ($podeGerenciarCarreira) {
        echo "  <button type='button' class='btn-desvincular-carreira' onclick='desvincularTecnico(" . (int)$tecnicoVinculado['id'] . ")' title='Desvincular perfil de técnico'><span class='material-symbols-outlined'>link_off</span></button>";
    }
    echo "</div>";
} elseif ($podeGerenciarCarreira && !$isFalecido) {
    echo "<div class='vinculo-carreira-bar'>";
    echo "  <button type='button' class='btn-tornar-tecnico' onclick='abrirModalTornarTecnico()'>";
    echo "    <span class='material-symbols-outlined'>sports</span>";
    echo "    <span>Tornar Técnico</span>";
    echo "  </button>";
    echo "</div>";
}
echo "</div>";
$fotoClass = $isFalecido ? 'margin-left foto-falecido' : 'margin-left';
echo "<div id='quadro-foto'><img id='bandeiraGrande' class='{$fotoClass}' src='/images/jogadores/".$foto_jogador."' height='100px'></div>";
echo "</div>";
echo "<hr>";

if (!empty($nascimento_jogador) && strpos($nascimento_jogador, '-') !== false) {
    $nasc_parts = explode("-", $nascimento_jogador);
    $nascimento_jogador = (count($nasc_parts) === 3) 
        ? $nasc_parts[2] . "/" . $nasc_parts[1] . "/" . $nasc_parts[0] 
        : "-";
} else {
    $nascimento_jogador = "-";
}

$valor_jogador = $valor_jogador / 1000;
$salario_jogador = $salario_jogador / 1000;

if(empty($ate_quando) || $ate_quando == 0 || $ate_quando == "0000-00-00"){
    $ate_quando = "Indeterminado";
}

if(empty($desde_quando)){
    $desde_quando = "-";
} else {
    $desde_quando_parts = explode(" ", $desde_quando);
    $desde_quando_date_parts = explode("-", $desde_quando_parts[0]);
    $desde_quando = (count($desde_quando_date_parts) === 3) 
        ? $desde_quando_date_parts[2] . "/" . $desde_quando_date_parts[1] . "/" . $desde_quando_date_parts[0] 
        : "-";
}

//$posicoes_jogador = "111111111111111";

echo "<div id='info_geral'>";
 echo "<div id='info-jogos' class='info_jogador'>";
  echo "<div id='nacionalidade' class='infoblock large' title='Nacionalidade'><span class='material-symbols-outlined'>flag</span><div><span class='informacao'>{$pais_jogador}&nbsp<img class='smallthumb' src='/images/bandeiras/{$bandeira_pais}'></span><span style='font-size: 0.75rem; color: #64748b;'>Nacionalidade</span></div></div>";
  if ($isFalecido && !empty($data_falecimento)) {
      $dataFalecFmt = date('d/m/Y', strtotime($data_falecimento));
      $nascimento_display_full = "{$nascimento_jogador} &bull; &dagger; {$dataFalecFmt} ({$idade_jogador} anos)";
      echo "<div id='idade' class='infoblock large' title='Nascimento e Falecimento'><span class='material-symbols-outlined'>church</span><div><span class='informacao' style='font-size:0.85rem;'>{$nascimento_display_full}</span><span style='font-size: 0.75rem; color: #64748b;'>Nascimento &bull; Falecimento</span></div></div>";
  } else {
      echo "<div id='idade' class='infoblock large' title='Nascimento (idade)'><span class='material-symbols-outlined'>cake</span><div><span class='informacao'>{$nascimento_jogador} ({$idade_jogador} anos)</span><span style='font-size: 0.75rem; color: #64748b;'>Nascimento (idade)</span></div></div>";
  }
  echo "<div id='valor' class='infoblock large' title='Valor (em F$)'><span class='material-symbols-outlined'>price_change</span><div><span class='informacao'>{$valor_jogador} k</span><span style='font-size: 0.75rem; color: #64748b;'>Valor de Mercado</span></div></div>";
  echo "<div id='salario' class='infoblock large' title='Salário (em F$)'><span class='material-symbols-outlined'>paid</span><div><span class='informacao'>{$salario_jogador} k</span><span style='font-size: 0.75rem; color: #64748b;'>Salário</span></div></div>";
  echo "<div id='inicioContrato' class='infoblock large' title='Início do contrato'><span class='material-symbols-outlined'>contract_edit</span><div><span class='informacao'>{$desde_quando}</span><span style='font-size: 0.75rem; color: #64748b;'>Início do Contrato</span></div></div>";
  echo "<div id='fimContrato' class='infoblock large' title='Fim do contrato'><span class='material-symbols-outlined'>contract_delete</span><div><span class='informacao'>{$ate_quando}</span><span style='font-size: 0.75rem; color: #64748b;'>Fim do Contrato</span></div></div>";
 echo "</div>";

 echo "<div id='info_posicionamento'>";
 echo "<div ".($posicoes_jogador[0] == '1'?"":" hidden ")." class='posicaoCampao posGoleiro'></div>";
 echo "<div ".($posicoes_jogador[1] == '1'?"":" hidden ")." class='posicaoCampao posLD'></div>";
 echo "<div ".($posicoes_jogador[2] == '1'?"":" hidden ")." class='posicaoCampao posLE'></div>";
 echo "<div ".($posicoes_jogador[3] == '1'?"":" hidden ")." class='posicaoCampao posZagueiro'></div>";
 echo "<div ".($posicoes_jogador[4] == '1'?"":" hidden ")." class='posicaoCampao posAD'></div>";
 echo "<div ".($posicoes_jogador[5] == '1'?"":" hidden ")." class='posicaoCampao posAE'></div>";
 echo "<div ".($posicoes_jogador[6] == '1'?"":" hidden ")." class='posicaoCampao posVolante'></div>";
 echo "<div ".($posicoes_jogador[7] == '1'?"":" hidden ")." class='posicaoCampao posMD'></div>";
 echo "<div ".($posicoes_jogador[8] == '1'?"":" hidden ")." class='posicaoCampao posME'></div>";
 echo "<div ".($posicoes_jogador[9] == '1'?"":" hidden ")." class='posicaoCampao posMeia'></div>";
 echo "<div ".($posicoes_jogador[12] == '1'?"":" hidden ")." class='posicaoCampao posArmador'></div>";
 echo "<div ".($posicoes_jogador[13] == '1'?"":" hidden ")." class='posicaoCampao posAtacanteMov'></div>";
 echo "<div ".($posicoes_jogador[14] == '1'?"":" hidden ")." class='posicaoCampao posAtacanteArea'></div>";
 echo "<div ".($posicoes_jogador[10] == '1'?"":" hidden ")." class='posicaoCampao posPD'></div>";
 echo "<div ".($posicoes_jogador[11] == '1'?"":" hidden ")." class='posicaoCampao posPE'></div>";
 echo "</div>";
  $golsTotais = $info['golsTime'] + $info['golsSelecao'];
  $amarelosTotais = $info['amarelosTime'] + $info['amarelosSelecao'];
  $vermelhosTotais = $info['vermelhosTime'] + $info['vermelhosSelecao'];
  echo "<div class='carreira-secao'>";
  echo "  <span class='carreira-titulo'>Marcas na carreira</span>";
  echo "  <div class='carreira-grid'>";
  echo "    <div id='jogosSelecao' class='infoblock small' title='Jogos'><span class='material-symbols-outlined'>calendar_check</span><div><span class='informacao_carreira'>{$info['jogosTime']}</span><span style='font-size:0.65rem; color:#64748b;'>Jogos</span></div></div>";
  echo "    <div id='golsSelecao' class='infoblock small' title='Gols'><span class='material-symbols-outlined'>sports_and_outdoors</span><div><span class='informacao_carreira'>{$golsTotais}</span><span style='font-size:0.65rem; color:#64748b;'>Gols</span></div></div>";
  echo "    <div id='amarelosSelecao' class='infoblock small' title='Amarelos'><span class='material-symbols-outlined' style='font-variation-settings: \"FILL\" 1; color: #fbbf24;'>crop_portrait</span><div><span class='informacao_carreira'>{$amarelosTotais}</span><span style='font-size:0.65rem; color:#64748b;'>Amarelos</span></div></div>";
  echo "    <div id='vermelhosSelecao' class='infoblock small' title='Vermelhos'><span class='material-symbols-outlined' style='font-variation-settings: \"FILL\" 1; color: #ef4444;'>crop_portrait</span><div><span class='informacao_carreira'>{$vermelhosTotais}</span><span style='font-size:0.65rem; color:#64748b;'>Vermelhos</span></div></div>";
  echo "  </div>";
  echo "</div>";
  echo "<div id='secao-atributos'>";
 if($donoLogado){
	 $disabledAttr = $isFalecido ? "disabled" : "";
	 $formClass = $isFalecido ? "bloqueado-falecido" : "";
 ?>
 <form id="form-atributos" class="<?php echo $formClass; ?>">
 <div class="form-master-group">
            <div class='form-group'>
              <label>Atributos</label>
            </div>
			
<?php if($posicoes_jogador[0] == "1") { ?>
	
            <div class='form-group'>
              <label for="jogo-aereo">Jogo Aéreo</label>
              <input type="range" min="1" max="10" id="jogo-aereo" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="saida-bola">Saída de Bola</label>
              <input type="range" min="1" max="10" id="saida-bola" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="seguranca">Segurança</label>
              <input type="range" min="1" max="10" id="seguranca" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="reflexos">Reflexos</label>
              <input type="range" min="1" max="10" id="reflexos" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="penaltis">Defesa de Pênaltis</label>
              <input type="range" min="1" max="10" id="penaltis" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="lancamentos">Lançamentos</label>
              <input type="range" min="1" max="10" id="lancamentos" <?php echo $disabledAttr; ?>/>
            </div>
			
			<?php 
} else {
	?>
	            <div class='form-group'>
              <label for="movimentacao">Movimentação</label>
              <input type="range" min="1" max="7" id="movimentacao" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="visao">Visão de Jogo</label>
              <input type="range" min="1" max="7" id="visao" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="desarme">Desarme</label>
              <input type="range" min="1" max="7" id="desarme" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="marcacao">Marcação</label>
              <input type="range" min="1" max="7" id="marcacao" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="forca">Força</label>
              <input type="range" min="1" max="5" id="forca" <?php echo $disabledAttr; ?>/>
            </div>
            <div class='form-group'>
              <label for="velocidade">Velocidade</label>
              <input type="range" min="1" max="5" id="velocidade" <?php echo $disabledAttr; ?>/>
            </div>
			<div class='form-group'>
              <label for="faroGol">Faro de Gol</label>
              <input type="range" min="1" max="7" id="faroGol" <?php echo $disabledAttr; ?>/>
            </div>
			<div class='form-group'>
              <label for="finalizacao">Finalização</label>
              <input type="range" min="1" max="7" id="finalizacao" <?php echo $disabledAttr; ?>/>
            </div>
						<div class='form-group'>
              <label for="controle">Controle de Bola</label>
              <input type="range" min="1" max="7" id="controle" <?php echo $disabledAttr; ?>/>
            </div>
						<div class='form-group'>
              <label for="tecnica">Técnica</label>
              <input type="range" min="1" max="7" id="tecnica" <?php echo $disabledAttr; ?>/>
            </div>
						<div class='form-group'>
              <label for="cabeceamento">Cabeceamento</label>
              <input type="range" min="1" max="7" id="cabeceamento" <?php echo $disabledAttr; ?>/>
            </div>
						<div class='form-group'>
              <label for="cruzamentos">Cruzamentos</label>
              <input type="range" min="1" max="7" id="cruzamentos" <?php echo $disabledAttr; ?>/>
            </div>
			
	<?php
	
}

			
     echo "</div>";
     if(!$isFalecido){
         echo "<div id='container-salvar-atributos' style='display:none; text-align:right; margin-top:20px;'>";
         echo "  <button type='button' id='salvarDados' class='btn-historico'><span class='material-symbols-outlined' style='font-size:1.1rem; vertical-align:middle; color:#fff !important; background:none !important; padding:0 !important;'>save</span> Salvar Atributos</button>";
         echo "</div>";
     }
	 echo "</form>";
	 
 }
		  
 $mostradorClass = $isFalecido ? "bloqueado-falecido" : "";
 echo "<div id='mostrador-atributos' class='{$mostradorClass}'>";
	 echo "<div id='attribute-chart'></div>";
	 echo "<div id='personalidade'>";
	 if (!empty($personalidade)) {
		foreach (array_slice($personalidade, 0, 3, true) as $nomePerfil => $percPerfil) {
			echo "<div class='fundo-barra'><div class='barra-cheia' style='width:" . $percPerfil . "%'></div><p class='texto-barra'>" . htmlspecialchars((string)$nomePerfil) . " (" . $percPerfil . "%)</p></div>";
		}
	 } else {
		echo "<p class='aderencia-sem-perfil'>Sem perfil definido para os atributos atuais.</p>";
	 }
	 echo "</div>";
	 echo "<div id='card-aderencia-posicao' class='aderencia-card'></div>";
 echo "</div>";
 echo "</div>";
 echo "</div>";

 echo "<br>";

 // Buscar as últimas partidas em que o jogador foi escalado
 $ultimas_partidas_jogador = method_exists($jogador, 'buscarUltimasPartidasJogador') 
     ? $jogador->buscarUltimasPartidasJogador($id_jogador, 4) 
     : [];

 if (!empty($ultimas_partidas_jogador)) {
     echo "<div class='player-recent-matches-section'>";
     echo "  <div class='section-title-container' style='display:flex; align-items:center; justify-content:space-between; margin-bottom:15px; border-bottom:1px solid rgba(0,0,0,0.08); padding-bottom:8px;'>";
     echo "    <h3 style='font-family:\"Outfit\", sans-serif; font-size:1.15rem; font-weight:700; color:#0f172a; margin:0; display:flex; align-items:center; gap:8px;'>";
     echo "      <span class='material-symbols-outlined' style='color:#0284c7; font-size:1.4rem;'>sports_soccer</span> Últimas Partidas Escalado";
     echo "    </h3>";
     echo "    <span style='font-size:0.8rem; color:#64748b; font-weight:500;'>Total de " . count($ultimas_partidas_jogador) . " partida(s) recente(s)</span>";
     echo "  </div>";

     echo "  <div class='player-matches-grid'>";
     foreach ($ultimas_partidas_jogador as $partida) {
         $mId = (int)$partida['match_id'];
         $isHome = ((int)$partida['timeA_id'] === (int)$partida['jogador_time_id']);
         $isAway = ((int)$partida['timeB_id'] === (int)$partida['jogador_time_id']);
         
         $golsPro = $isHome ? $partida['timeA_gols'] : ($isAway ? $partida['timeB_gols'] : null);
         $golsContra = $isHome ? $partida['timeB_gols'] : ($isAway ? $partida['timeA_gols'] : null);

         $resultado_classe = 'empate';
         $resultado_rotulo = 'E';
         if ($golsPro !== null && $golsContra !== null) {
             if ($golsPro > $golsContra) {
                 $resultado_classe = 'vitoria';
                 $resultado_rotulo = 'V';
             } elseif ($golsPro < $golsContra) {
                 $resultado_classe = 'derrota';
                 $resultado_rotulo = 'D';
             }
         }

         $dataFormatada = !empty($partida['data_jogo']) ? date('d/m/Y', strtotime($partida['data_jogo'])) : '-';
         
         $numGols = count($partida['gols_jogador']);
         $numAmarelos = count($partida['amarelos_jogador']);
         $numVermelhos = count($partida['vermelhos_jogador']);

         $titularStatus = (!empty($partida['jogador_titular'])) ? "Titular" : "Banco / Substituto";
         if (empty($partida['jogador_titular']) && !empty($partida['jogador_entrada_minuto'])) {
             $titularStatus = "Entrou aos " . $partida['jogador_entrada_minuto'] . "'";
         }

         echo "<a href='/competicoes/sumula_partida.php?id={$mId}' class='player-match-card-link' title='Ver Súmula Oficial'>";
         echo "  <div class='player-match-card result-{$resultado_classe}'>";
         
         // Cabeçalho do Card (Competição + Desfecho)
         $nomeCompeticao = (string)($partida['competicao_nome'] ?? 'Competição');
         echo "    <div class='match-card-top'>";
         echo "      <span class='match-comp-title' title='".htmlspecialchars($nomeCompeticao)."'>".htmlspecialchars($nomeCompeticao)."</span>";
         echo "      <span class='match-outcome-badge badge-{$resultado_classe}'>{$resultado_rotulo}</span>";
         echo "    </div>";

         // Duelo / Placar
         echo "    <div class='match-duel-container'>";
         
         // Time A
         $teamAClass = ($isHome) ? "is-player-team" : "";
         $nomeTimeAOriginal = (string)($partida['timeA_nome'] ?? (!empty($partida['timeA_id']) ? "Time #{$partida['timeA_id']}" : "Time A"));
         $nomeTimeA = function_exists('abreviarNomeClube') ? abreviarNomeClube($nomeTimeAOriginal) : $nomeTimeAOriginal;
         $escudoTimeA = !empty($partida['timeA_escudo']) ? $partida['timeA_escudo'] : '0.png';
         echo "      <div class='match-duel-team {$teamAClass}'>";
         echo "        <img src='/images/escudos/{$escudoTimeA}' class='match-crest' alt='".htmlspecialchars($nomeTimeAOriginal)."' />";
         echo "        <span class='match-team-label'>".htmlspecialchars((string)$nomeTimeA)."</span>";
         echo "      </div>";

         // Placar
         echo "      <div class='match-score-pill'>";
         echo "        <span class='score-num'>".(isset($partida['timeA_gols']) ? $partida['timeA_gols'] : 0)."</span>";
         echo "        <span class='score-sep'>-</span>";
         echo "        <span class='score-num'>".(isset($partida['timeB_gols']) ? $partida['timeB_gols'] : 0)."</span>";
         if (($partida['timeA_penaltis'] !== null && $partida['timeA_penaltis'] !== '') || ($partida['timeB_penaltis'] !== null && $partida['timeB_penaltis'] !== '')) {
             echo "      <span class='pen-score'>({$partida['timeA_penaltis']} x {$partida['timeB_penaltis']} p)</span>";
         }
         echo "      </div>";

         // Time B
         $teamBClass = ($isAway) ? "is-player-team" : "";
         $nomeTimeBOriginal = (string)($partida['timeB_nome'] ?? (!empty($partida['timeB_id']) ? "Time #{$partida['timeB_id']}" : "Time B"));
         $nomeTimeB = function_exists('abreviarNomeClube') ? abreviarNomeClube($nomeTimeBOriginal) : $nomeTimeBOriginal;
         $escudoTimeB = !empty($partida['timeB_escudo']) ? $partida['timeB_escudo'] : '0.png';
         echo "      <div class='match-duel-team {$teamBClass}'>";
         echo "        <img src='/images/escudos/{$escudoTimeB}' class='match-crest' alt='".htmlspecialchars($nomeTimeBOriginal)."' />";
         echo "        <span class='match-team-label'>".htmlspecialchars((string)$nomeTimeB)."</span>";
         echo "      </div>";
         echo "    </div>";
         // Eventos e Atuação Individual do Jogador
         echo "    <div class='player-performance-box'>";
         echo "      <div class='player-status-line'>";
         echo "        <span class='player-role-badge'><span class='material-symbols-outlined' style='font-size:13px;'>person</span> {$titularStatus}</span>";
         if (!empty($partida['jogador_posicao'])) {
             echo "    <span class='player-pos-badge'>{$partida['jogador_posicao']}</span>";
         }
         echo "      </div>";

         // Destaque de Gols e Cartões
         echo "      <div class='player-events-row'>";
         if ($numGols > 0) {
             $txtGols = $numGols > 1 ? "{$numGols} gols" : "1 gol";
             $minsGols = implode("', ", $partida['gols_jogador']) . "'";
             echo "    <span class='player-event-pill pill-goal' title='Marcou gol aos {$minsGols}'><span class='material-symbols-outlined' style='font-size:14px;'>sports_soccer</span> {$txtGols}</span>";
         }
         if ($numAmarelos > 0) {
             $minsCA = implode("', ", $partida['amarelos_jogador']) . "'";
             echo "    <span class='player-event-pill pill-yellow' title='Cartão amarelo aos {$minsCA}'><span class='material-symbols-outlined icon-card-yellow'>crop_portrait</span> Cartão Amarelo</span>";
         }
         if ($numVermelhos > 0) {
             $minsCV = implode("', ", $partida['vermelhos_jogador']) . "'";
             echo "    <span class='player-event-pill pill-red' title='Cartão vermelho aos {$minsCV}'><span class='material-symbols-outlined icon-card-red'>crop_portrait</span> Cartão Vermelho</span>";
         }
         if ($numGols == 0 && $numAmarelos == 0 && $numVermelhos == 0) {
             echo "    <span class='player-event-pill pill-clean'><span class='material-symbols-outlined' style='font-size:13px; color:#10b981;'>check_circle</span> Sem advertências</span>";
         }
         echo "      </div>";
         echo "    </div>";

         // Rodapé do Card
         echo "    <div class='match-card-bottom'>";
         echo "      <span class='match-date-tag'><span class='material-symbols-outlined' style='font-size:14px;'>calendar_today</span> {$dataFormatada}</span>";
         echo "      <span class='view-sumula-tag'>Súmula <span class='material-symbols-outlined' style='font-size:13px;'>arrow_forward</span></span>";
         echo "    </div>";

         echo "  </div>";
         echo "</a>";
     }
     echo "  </div>";
     echo "</div>";
     echo "<br>";
 }

//query transferencias jogador
if ($jogadorValido) {
    $transferencias_stmt = $jogador->readTransferencias($from_record_num, $records_per_page, $id_jogador);

    // the page where this paging is used
    $page_url = "playerstatus.php?player=" . $id_jogador . "&";

    // count all products in the database to calculate total pages
    $total_rows = $jogador->countAllTransferencias($id_jogador);
} else {
    $transferencias_stmt = null;
    $page_url = "playerstatus.php?player=" . $id_jogador . "&";
    $total_rows = 0;
}

echo "<div style='clear:both; float:center'></div>";
echo "<hr>";
echo "<p align='center'>Transferências</p>";
if ($donoLogado || $isAdmin) {
    echo "<div align='center' style='margin-bottom: 15px;'>";
    echo "<button type='button' onclick='abrirModalNovo()' class='btn-historico'>+ Adicionar Transferência Histórica</button>";
    echo "</div>";
}

    // paging buttons here
    echo "<div style='clear:both; float:center'></div>";
    echo "<div align='center'>";
    include_once($_SERVER['DOCUMENT_ROOT']."/elements/paging.php");
    echo "</div>";
echo "<hr>";

// display the products if there are any

echo "<table id='tabelaElenco' class='table'>";
echo "<thead>";
echo "<tr>";
echo "<th>Data</th>";
echo "<th>Saiu de</th>";
echo "<th>Foi para</th>";
echo "<th>Valor</th>";
if ($donoLogado || $isAdmin) {
    echo "<th>Ações</th>";
}
echo "</tr>";
echo "</thead>";
echo "<tbody>";

        if ($transferencias_stmt) {
        while ($row = $transferencias_stmt->fetch(PDO::FETCH_ASSOC)){

            extract($row);

             //$escudoOrigem = explode(".",$escudoOrigem);
             //$escudoDestino = explode(".",$escudoDestino);
             $valor_raw = $valor;
             $valor = $valor/1000;
             $data = explode(" ",$data);
             $data = explode("-", $data[0]);
             $data = $data[2] . "/" . $data[1] . "/" . $data[0];

             $stamp = "";
             if ($emprestimo == 1) {
                 $stamp = "<span class='stamp stamp-emprestimo'>Empréstimo</span>";
             } else if ($emprestimo == 2) {
                 $stamp = "<span class='stamp stamp-extensao'>Extensão</span>";
             } else if ($emprestimo == 3) {
                 $stamp = "<span class='stamp stamp-retorno'>Retorno</span>";
             } else if ($emprestimo == 4) {
                 $stamp = "<span class='stamp stamp-fim'>Fim de Contrato</span>";
             } else if ($emprestimo == 0) {
                 if ($valor_raw == 0) {
                     $stamp = "<span class='stamp stamp-semcusto'>Sem Custo</span>";
                 } else {
                     $stamp = "<span class='stamp stamp-definitiva'>Definitiva</span>";
                 }
             }

            echo "<tr>";
            echo "<td class='nopadding'>{$data}{$stamp}</td>";
            echo "<td class='nopadding'>";
                if((int)$idOrigem > 0){
                    echo "<a href='/ligas/teamstatus.php?team=".$idOrigem."'>";
                    echo "<img src='/images/escudos/".$escudoOrigem."' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeOrigem);
                    echo "</a>";
                    if(!empty($idLigaOrigem)){
                        echo "<br/><a class='posicao' href='/ligas/leaguestatus.php?league=".$idLigaOrigem."'><img src='/images/bandeiras/{$bandeiraOrigem}' class='minithumb' id='ban".$paisOrigem."' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeLigaOrigem)."</a>";
                    }
                } elseif ((int)$idOrigem < 0) {
                    echo "<span><img src='/images/escudos/0.png' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeOrigem)." <small style='color:#94a3b8;'>(extinto)</small></span>";
                } else {
                    echo "<span><img src='/images/escudos/".$escudoOrigem."' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeOrigem)."</span>";
                }
                echo "</td>";
                echo "<td class='nopadding'>";
                if((int)$idDestino > 0){
                    echo "<a href='/ligas/teamstatus.php?team=".$idDestino."'>";
                    echo "<img src='/images/escudos/".$escudoDestino."' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeDestino);
                    echo "</a>";
                    if(!empty($idLigaDestino)){
                        echo "<br/><a class='posicao' href='/ligas/leaguestatus.php?league=".$idLigaDestino."'><img src='/images/bandeiras/{$bandeiraDestino}' class='minithumb' id='ban".$paisDestino."' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeLigaDestino)."</a>";
                    }
                    $jogos_cl = 0;
                    $gols_cl = 0;
                    $amarelos_cl = 0;
                    $vermelhos_cl = 0;
                    if (isset($estatisticas_clube[$idDestino])) {
                        $clStats = $estatisticas_clube[$idDestino];
                        $jogos_cl = $clStats['jogos'];
                        $gols_cl = $clStats['gols'];
                        $amarelos_cl = $clStats['amarelos'];
                        $vermelhos_cl = $clStats['vermelhos'];
                    }
                    echo "<br/><span class='performance-clube-tabela' title='Jogos / Gols / Amarelos / Vermelhos no clube'><span class='material-symbols-outlined' style='font-size:0.75rem; vertical-align:middle; margin-right:2px;'>sports_soccer</span><b>{$jogos_cl}</b>j <b>{$gols_cl}</b>g <b>{$amarelos_cl}</b>CA <b>{$vermelhos_cl}</b>CV</span>";
                } elseif ((int)$idDestino < 0) {
                    echo "<span><img src='/images/escudos/0.png' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeDestino)." <small style='color:#94a3b8;'>(extinto)</small></span>";
                } else {
                    echo "<span><img src='/images/escudos/".$escudoDestino."' class='minithumb' loading='lazy' decoding='async'/>".htmlspecialchars((string)$nomeDestino)."</span>";
                }
                echo "</td>";
                echo "<td class='nopadding'>F$ {$valor} k</td>";
                if ($donoLogado || $isAdmin) {
                    $userIdLogado = $_SESSION['user_id'] ?? 0;
                    $donoOrigemRow = (int)($donoOrigem ?? 0);
                    $donoDestinoRow = (int)($donoDestino ?? 0);

                    $envolveOutraPessoa = (($idOrigem > 0 && $donoOrigemRow > 0 && $donoOrigemRow !== (int)$userIdLogado) ||
                                           ($idDestino > 0 && $donoDestinoRow > 0 && $donoDestinoRow !== (int)$userIdLogado));

                    $podeAlterar = $isAdmin || (!$envolveOutraPessoa && $donoLogado);

                    echo "<td class='nopadding' style='white-space: nowrap; text-align: center;'>";
                    if ($podeAlterar) {
                        $data_input = explode(" ", $row['data'])[0];
                        echo "  <button type='button' class='btn-tabela-editar btn-tabela-acao' data-id='{$id}' data-origem='{$idOrigem}' data-destino='{$idDestino}' data-valor='{$valor_raw}' data-data='{$data_input}' data-tipo='{$emprestimo}' title='Editar'><span class='material-symbols-outlined' style='font-size:1.1rem; vertical-align:middle;'>edit</span></button>";
                        echo "  <button type='button' class='btn-tabela-excluir btn-tabela-acao' data-id='{$id}' title='Excluir'><span class='material-symbols-outlined' style='font-size:1.1rem; vertical-align:middle;'>delete</span></button>";
                    } else {
                        echo "  <span title='Envolve clube de outro usuário (apenas administradores podem alterar)' class='material-symbols-outlined' style='font-size:1.2rem; color:#94a3b8; vertical-align:middle; cursor:help;'>lock</span>";
                    }
                    echo "</td>";
                }

            echo "</tr>";

        }
        }

        echo "</tbody>";




echo "</table>";



echo "</div>";
echo "</div>";
echo "</main>";

if ($donoLogado || $isAdmin) {
    ?>
    <div id="modalHistorico" class="modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background-color:rgba(0,0,0,0.6); overflow-y:auto; padding-top:60px;">
      <form id="formHistorico" method="POST" class="modal-content animate larger" style="background-color:#ffffff; border: 1px solid rgba(0, 0, 0, 0.1); color:#0f172a; border-radius:12px; padding:20px; max-width:500px; margin:0 auto;">
        <input type="hidden" id="idTransferenciaHist" name="idTransferencia" value="">
        <div class="container" style="padding: 10px;">
          <h3 id="modalHistoricoTitulo" style="margin-top:0; color:#0284c7;">Adicionar Transferência Histórica</h3>
          <p style="font-size:0.9rem; opacity:0.8; margin-bottom:20px;">Isso registrará a transferência no histórico do jogador, sem alterar seu clube ou contrato atual.</p>
          
          <div class="form-group" style="margin-bottom:15px;">
              <label for="clubeOrigemHist" style="display:block; margin-bottom:5px; font-weight:bold;">Clube de Origem</label>
              <select id="clubeOrigemHist" name="clubeOrigem" class="form-control" required style="background:#ffffff; border:1px solid #cbd5e1; color:#0f172a; width:100%; padding:8px; border-radius:4px;">
                  <option value="0">Sem clube / Livre</option>
                  <?php
                  $times_origem = $isAdmin ? $time->read() : $time->read($_SESSION['user_id']);
                  while ($row_t = $times_origem->fetch(PDO::FETCH_ASSOC)) {
                      echo "<option value='{$row_t['id']}'>{$row_t['nome']}</option>";
                  }
                  ?>
              </select>
          </div>

          <div class="form-group" style="margin-bottom:15px;">
              <label for="clubeDestinoHist" style="display:block; margin-bottom:5px; font-weight:bold;">Clube de Destino</label>
              <select id="clubeDestinoHist" name="clubeDestino" class="form-control" required style="background:#ffffff; border:1px solid #cbd5e1; color:#0f172a; width:100%; padding:8px; border-radius:4px;">
                  <option value="0">Sem clube / Livre</option>
                  <?php
                  $times_destino = $isAdmin ? $time->read() : $time->read($_SESSION['user_id']);
                  while ($row_t = $times_destino->fetch(PDO::FETCH_ASSOC)) {
                      echo "<option value='{$row_t['id']}'>{$row_t['nome']}</option>";
                  }
                  ?>
              </select>
          </div>

          <div class="form-group" style="margin-bottom:15px;">
              <label for="valorHist" style="display:block; margin-bottom:5px; font-weight:bold;">Valor (F$)</label>
              <input id="valorHist" type="number" name="valor" class="form-control" required style="background:#ffffff; border:1px solid #cbd5e1; color:#0f172a; width:100%; padding:8px; border-radius:4px;" placeholder="Ex: 5000000">
          </div>

          <div class="form-group" style="margin-bottom:15px;">
              <label for="dataHist" style="display:block; margin-bottom:5px; font-weight:bold;">Data da Transferência</label>
              <input id="dataHist" type="date" name="data" class="form-control" required style="background:#ffffff; border:1px solid #cbd5e1; color:#0f172a; width:100%; padding:8px; border-radius:4px;">
          </div>

          <div class="form-group" style="margin-bottom:20px;">
              <label for="tipoHist" style="display:block; margin-bottom:5px; font-weight:bold;">Tipo de Negócio</label>
              <select id="tipoHist" name="emprestimo" class="form-control" required style="background:#ffffff; border:1px solid #cbd5e1; color:#0f172a; width:100%; padding:8px; border-radius:4px;">
                  <option value="0">Permanente</option>
                  <option value="1">Empréstimo</option>
                  <option value="3">Retorno / Fim de Empréstimo</option>
                  <option value="4">Sem custo / Fim de Contrato</option>
              </select>
          </div>

          <div style="display:flex; justify-content:flex-end; gap:10px;">
              <button type="button" onclick="document.getElementById('modalHistorico').style.display='none'" class="btn-modal-cancelar">Cancelar</button>
              <button type="submit" class="btn-modal-salvar">Salvar</button>
          </div>
        </div>
      </form>
    </div>

    <script>
    function abrirModalNovo() {
        document.getElementById('formHistorico').reset();
        document.getElementById('idTransferenciaHist').value = '';
        document.getElementById('modalHistoricoTitulo').innerText = 'Adicionar Transferência Histórica';
        document.getElementById('modalHistorico').style.display = 'block';
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.btn-tabela-editar').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = this.getAttribute('data-id');
                var origem = this.getAttribute('data-origem');
                var destino = this.getAttribute('data-destino');
                var valor = this.getAttribute('data-valor');
                var data = this.getAttribute('data-data');
                var tipo = this.getAttribute('data-tipo');

                document.getElementById('idTransferenciaHist').value = id;
                document.getElementById('clubeOrigemHist').value = origem;
                document.getElementById('clubeDestinoHist').value = destino;
                document.getElementById('valorHist').value = valor;
                document.getElementById('dataHist').value = data;
                document.getElementById('tipoHist').value = tipo;

                document.getElementById('modalHistoricoTitulo').innerText = 'Editar Transferência Histórica';
                document.getElementById('modalHistorico').style.display = 'block';
            });
        });

        document.querySelectorAll('.btn-tabela-excluir').forEach(function(btn) {
            btn.addEventListener('click', function() {
                if (confirm('Deseja realmente apagar esta transferência do histórico? Esta ação é irreversível e não afetará o contrato atual.')) {
                    var idTransferencia = this.getAttribute('data-id');
                    var idJogador = <?php echo (int)$id_jogador; ?>;

                    var formData = new FormData();
                    formData.append('idJogador', idJogador);
                    formData.append('alteracao', 12);
                    formData.append('idTransferencia', idTransferencia);

                    fetch('/jogadores/editar_jogador.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload();
                        } else {
                            alert('Erro: ' + data.error);
                        }
                    })
                    .catch(error => {
                        // console.error('Error:', error);
                        alert('Erro ao processar requisição.');
                    });
                }
            });
        });
    });

    document.getElementById('formHistorico').addEventListener('submit', function(e) {
        e.preventDefault();
        
        var idJogador = <?php echo (int)$id_jogador; ?>;
        var idTransferencia = document.getElementById('idTransferenciaHist').value;
        var alteracao = idTransferencia ? 13 : 11;
        var clubeOrigem = document.getElementById('clubeOrigemHist').value;
        var clubeDestino = document.getElementById('clubeDestinoHist').value;
        var valor = document.getElementById('valorHist').value;
        var data = document.getElementById('dataHist').value;
        var emprestimo = document.getElementById('tipoHist').value;
        
        var formData = new FormData();
        formData.append('idJogador', idJogador);
        formData.append('alteracao', alteracao);
        if (idTransferencia) {
            formData.append('idTransferencia', idTransferencia);
        }
        formData.append('clubeOrigem', clubeOrigem);
        formData.append('clubeDestino', clubeDestino);
        formData.append('valor', valor);
        formData.append('data', data);
        formData.append('emprestimo', emprestimo);
        
        fetch('/jogadores/editar_jogador.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Erro: ' + data.error);
            }
        })
        .catch(error => {
            // console.error('Error:', error);
            alert('Erro ao enviar requisição.');
        });
    });
    </script>
    <?php
}

if ($podeGerenciarCarreira && !$tecnicoVinculado && !$isFalecido) {
    $nascRawJogador = (!empty($info['nascimento']) && $info['nascimento'] !== '0000-00-00') ? $info['nascimento'] : '';
    $nascFmtJogador = (!empty($nascRawJogador)) ? date('d/m/Y', strtotime($nascRawJogador)) : '-';
    ?>
    <div id="modalTornarTecnico" class="modal modal-carreira-overlay">
      <div class="modal-content modal-carreira-box">
        <div class="modal-carreira-header">
          <h3><span class="material-symbols-outlined">sports</span> Tornar Técnico</h3>
          <button type="button" class="btn-modal-fechar" onclick="fecharModalTornarTecnico()" aria-label="Fechar">&times;</button>
        </div>

        <div class="modal-carreira-tabs">
          <button type="button" class="carreira-tab-btn active" data-tab="criar" onclick="trocarAbaCarreira('criar')">Criar novo técnico</button>
          <button type="button" class="carreira-tab-btn" data-tab="vincular" onclick="trocarAbaCarreira('vincular')">Vincular a técnico existente</button>
        </div>

        <div id="abaCarreiraCriar" class="carreira-tab-panel active">
          <form id="formCriarTecnicoDeJogador">
            <input type="hidden" name="action" value="criar_de_jogador">
            <input type="hidden" name="idJogador" value="<?php echo (int)$id_jogador; ?>">

            <div class="carreira-form-grid">
              <div class="carreira-form-group full">
                <label for="tecNomeModal">Nome como Técnico</label>
                <input type="text" id="tecNomeModal" name="nome" value="<?php echo htmlspecialchars($nome_jogador); ?>" required>
              </div>
              <div class="carreira-form-group">
                <label for="tecNascModal">Nascimento</label>
                <input type="date" id="tecNascModal" name="nascimento" value="<?php echo htmlspecialchars($nascRawJogador); ?>" required>
              </div>
              <div class="carreira-form-group">
                <label for="tecSexoModal">Gênero</label>
                <select id="tecSexoModal" name="sexo">
                  <option value="0" <?php echo ((int)($info['sexo'] ?? 0) === 0) ? 'selected' : ''; ?>>Masculino</option>
                  <option value="1" <?php echo ((int)($info['sexo'] ?? 0) === 1) ? 'selected' : ''; ?>>Feminino</option>
                </select>
              </div>
              <div class="carreira-form-group full">
                <label for="tecPaisModal">Nacionalidade</label>
                <select id="tecPaisModal" name="pais" required>
                  <?php
                  $stmtPaisesModal = $pais->read();
                  while ($rowPaisM = $stmtPaisesModal->fetch(PDO::FETCH_ASSOC)) {
                      $selP = ((int)$rowPaisM['id'] === (int)$id_pais) ? 'selected' : '';
                      echo "<option value='{$rowPaisM['id']}' {$selP}>" . htmlspecialchars($rowPaisM['nome']) . "</option>";
                  }
                  ?>
                </select>
              </div>
              <div class="carreira-form-group">
                <label for="tecNivelModal">Nível (1 a 10)</label>
                <input type="number" id="tecNivelModal" name="nivel" min="1" max="10" value="<?php echo (int)$sugestaoTecnico['nivel']; ?>" required>
              </div>
              <div class="carreira-form-group">
                <label for="tecMentalidadeModal">Mentalidade</label>
                <select id="tecMentalidadeModal" name="mentalidade">
                  <option value="1" <?php echo ($sugestaoTecnico['mentalidade'] == 1) ? 'selected' : ''; ?>>Retranca</option>
                  <option value="2" <?php echo ($sugestaoTecnico['mentalidade'] == 2) ? 'selected' : ''; ?>>Defensiva</option>
                  <option value="3" <?php echo ($sugestaoTecnico['mentalidade'] == 3) ? 'selected' : ''; ?>>Balanceada</option>
                  <option value="4" <?php echo ($sugestaoTecnico['mentalidade'] == 4) ? 'selected' : ''; ?>>Ofensiva</option>
                  <option value="5" <?php echo ($sugestaoTecnico['mentalidade'] == 5) ? 'selected' : ''; ?>>Ataque Total</option>
                </select>
              </div>
              <div class="carreira-form-group full">
                <label for="tecEstiloModal">Estilo de Jogo</label>
                <select id="tecEstiloModal" name="estilo">
                  <option value="1" <?php echo ($sugestaoTecnico['estilo'] == 1) ? 'selected' : ''; ?>>Explorar contra-ataques</option>
                  <option value="2" <?php echo ($sugestaoTecnico['estilo'] == 2) ? 'selected' : ''; ?>>Cadenciar o jogo</option>
                  <option value="3" <?php echo ($sugestaoTecnico['estilo'] == 3) ? 'selected' : ''; ?>>Neutro</option>
                  <option value="4" <?php echo ($sugestaoTecnico['estilo'] == 4) ? 'selected' : ''; ?>>Atacar pelas laterais</option>
                  <option value="5" <?php echo ($sugestaoTecnico['estilo'] == 5) ? 'selected' : ''; ?>>Impôr ritmo ofensivo</option>
                </select>
              </div>
            </div>

            <p class="carreira-hint">Nível, mentalidade e estilo são sugestões baseadas no perfil de atleta — você pode ajustar livremente antes de confirmar.</p>

            <div class="carreira-checks">
              <label class="carreira-check-item">
                <input type="checkbox" name="copiar_foto" value="1" checked>
                <span>Copiar foto do jogador para o perfil de técnico</span>
              </label>
              <?php if ((int)$disponibilidade_jogador >= 0): ?>
              <label class="carreira-check-item">
                <input type="checkbox" name="aposentar_jogador" value="1" checked>
                <span>Aposentar automaticamente como jogador (desmarque para atuar simultaneamente como jogador-treinador)</span>
              </label>
              <?php else: ?>
              <p class="carreira-hint" style="margin: 4px 0 0;">Este jogador já não está em atividade como atleta.</p>
              <?php endif; ?>
            </div>

            <div class="modal-carreira-actions">
              <button type="button" class="btn-modal-cancelar" onclick="fecharModalTornarTecnico()">Cancelar</button>
              <button type="submit" class="btn-modal-salvar" id="btnConfirmarCriarTec">Confirmar e Criar Técnico</button>
            </div>
          </form>
        </div>

        <div id="abaCarreiraVincular" class="carreira-tab-panel">
          <div class="carreira-form-group full">
            <label for="buscaTecnicoExistente">Buscar técnico já cadastrado (sem vínculo)</label>
            <input type="text" id="buscaTecnicoExistente" placeholder="Digite o nome do técnico..." autocomplete="off">
          </div>
          <div id="listaTecnicosExistentes" class="carreira-busca-lista">
            <p class="carreira-hint">Carregando sugestões...</p>
          </div>
          <div id="boxSyncNascimentoJog" class="sync-nascimento-box" style="display:none;"></div>
          <div class="modal-carreira-actions">
            <button type="button" class="btn-modal-cancelar" onclick="fecharModalTornarTecnico()">Cancelar</button>
            <button type="button" class="btn-modal-salvar" id="btnConfirmarVincularTec" disabled onclick="confirmarVinculoTecnico()">Confirmar Vínculo</button>
          </div>
        </div>
      </div>
    </div>

    <script>
    (function() {
        var jogadorNascRaw = <?php echo json_encode($nascRawJogador); ?>;
        var jogadorNascFmt = <?php echo json_encode($nascFmtJogador); ?>;
        var idJogadorAtual = <?php echo (int)$id_jogador; ?>;
        var tecnicoSelecionado = null;
        var buscaTimer = null;

        window.abrirModalTornarTecnico = function() {
            document.getElementById('modalTornarTecnico').style.display = 'block';
            trocarAbaCarreira('criar');
        };

        window.fecharModalTornarTecnico = function() {
            document.getElementById('modalTornarTecnico').style.display = 'none';
        };

        window.trocarAbaCarreira = function(aba) {
            document.querySelectorAll('.carreira-tab-btn').forEach(function(btn) {
                btn.classList.toggle('active', btn.getAttribute('data-tab') === aba);
            });
            document.getElementById('abaCarreiraCriar').classList.toggle('active', aba === 'criar');
            document.getElementById('abaCarreiraVincular').classList.toggle('active', aba === 'vincular');
            if (aba === 'vincular') {
                buscarTecnicosDisponiveis('');
            }
        };

        function buscarTecnicosDisponiveis(q) {
            var lista = document.getElementById('listaTecnicosExistentes');
            lista.innerHTML = '<p class="carreira-hint">Buscando...</p>';
            tecnicoSelecionado = null;
            document.getElementById('btnConfirmarVincularTec').disabled = true;
            document.getElementById('boxSyncNascimentoJog').style.display = 'none';

            fetch('/tecnicos/vincular_jogador.php?action=buscar_tecnicos&idJogador=' + idJogadorAtual + '&q=' + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success || !data.items || data.items.length === 0) {
                        lista.innerHTML = '<p class="carreira-hint">Nenhum técnico disponível encontrado para os critérios.</p>';
                        return;
                    }
                    lista.innerHTML = '';
                    data.items.forEach(function(item) {
                        var div = document.createElement('div');
                        div.className = 'carreira-busca-item';
                        var clubeStr = item.clube ? item.clube : 'Sem clube';
                        div.innerHTML = '<div class="carreira-busca-info"><strong>' + escapeHtml(item.nome) + '</strong><small>' + escapeHtml(item.pais) + ' &bull; Nasc.: ' + escapeHtml(item.nascimento_fmt) + ' &bull; ' + escapeHtml(clubeStr) + '</small></div><span class="carreira-busca-nivel">Nív. ' + item.nivel + '</span>';
                        div.addEventListener('click', function() {
                            document.querySelectorAll('#listaTecnicosExistentes .carreira-busca-item').forEach(function(el) {
                                el.classList.remove('selected');
                            });
                            div.classList.add('selected');
                            tecnicoSelecionado = item;
                            document.getElementById('btnConfirmarVincularTec').disabled = false;
                            atualizarBoxSyncNascimento(item);
                        });
                        lista.appendChild(div);
                    });
                })
                .catch(function() {
                    lista.innerHTML = '<p class="carreira-hint">Erro ao buscar técnicos.</p>';
                });
        }

        function atualizarBoxSyncNascimento(tec) {
            var box = document.getElementById('boxSyncNascimentoJog');
            var tecNasc = (tec.nascimento || '').substring(0, 10);
            var jogNasc = (jogadorNascRaw || '').substring(0, 10);
            if (tecNasc && jogNasc && tecNasc !== jogNasc && tecNasc !== '0000-00-00' && jogNasc !== '0000-00-00') {
                box.innerHTML = '<strong>Datas de nascimento diferentes detectadas:</strong>' +
                    '<div class="sync-opcoes">' +
                    '  <label><input type="radio" name="syncNascimentoJog" value="jogador" checked> Usar a data do jogador (<strong>' + escapeHtml(jogadorNascFmt) + '</strong>) em ambos</label>' +
                    '  <label><input type="radio" name="syncNascimentoJog" value="tecnico"> Usar a data do técnico (<strong>' + escapeHtml(tec.nascimento_fmt) + '</strong>) em ambos</label>' +
                    '  <label><input type="radio" name="syncNascimentoJog" value="manter"> Manter cada cadastro com sua data atual</label>' +
                    '</div>';
                box.style.display = 'block';
            } else {
                box.innerHTML = '';
                box.style.display = 'none';
            }
        }

        function escapeHtml(str) {
            return String(str || '').replace(/[&<>"']/g, function(m) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
            });
        }

        document.getElementById('buscaTecnicoExistente').addEventListener('input', function() {
            var val = this.value.trim();
            clearTimeout(buscaTimer);
            buscaTimer = setTimeout(function() {
                if (val.length === 0 || val.length >= 2) {
                    buscarTecnicosDisponiveis(val);
                }
            }, 300);
        });

        document.getElementById('formCriarTecnicoDeJogador').addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = document.getElementById('btnConfirmarCriarTec');
            btn.disabled = true;
            var fd = new FormData(this);
            if (!this.querySelector('[name="copiar_foto"]').checked) {
                fd.set('copiar_foto', '0');
            }
            var aposEl = this.querySelector('[name="aposentar_jogador"]');
            if (aposEl && !aposEl.checked) {
                fd.set('aposentar_jogador', '0');
            }
            fetch('/tecnicos/vincular_jogador.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        window.location.href = data.url || location.href;
                    } else {
                        alert(data.error || 'Erro ao criar técnico.');
                        btn.disabled = false;
                    }
                })
                .catch(function() {
                    alert('Erro na requisição.');
                    btn.disabled = false;
                });
        });

        window.confirmarVinculoTecnico = function() {
            if (!tecnicoSelecionado) return;
            var btn = document.getElementById('btnConfirmarVincularTec');
            btn.disabled = true;
            var radioSync = document.querySelector('input[name="syncNascimentoJog"]:checked');
            var fd = new FormData();
            fd.append('action', 'vincular');
            fd.append('origem', 'jogador');
            fd.append('idJogador', idJogadorAtual);
            fd.append('idTecnico', tecnicoSelecionado.id);
            fd.append('sync_nascimento', radioSync ? radioSync.value : 'manter');

            fetch('/tecnicos/vincular_jogador.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert(data.error || 'Erro ao vincular.');
                        btn.disabled = false;
                    }
                })
                .catch(function() {
                    alert('Erro na requisição.');
                    btn.disabled = false;
                });
        };
    })();
    </script>
    <?php
}

if ($podeGerenciarCarreira && $tecnicoVinculado) {
    ?>
    <script>
    function desvincularTecnico(idTecnico) {
        if (!confirm('Deseja desvincular o perfil de técnico deste jogador? Os dois cadastros continuarão existindo separadamente.')) {
            return;
        }
        var fd = new FormData();
        fd.append('action', 'desvincular');
        fd.append('idTecnico', idTecnico);
        fetch('/tecnicos/vincular_jogador.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.error || 'Erro ao desvincular.');
                }
            })
            .catch(function() {
                alert('Erro na requisição.');
            });
    }
    </script>
    <?php
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");
?>
