<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");

$database = new Database();
$db = $database->getConnection();

$jogador = new Jogador($db);
$time = new Time($db);
$pais = new Pais($db);
$liga = new Liga($db);

$pageType = $_GET['type'] ?? 'maiores';
$page = isset($_GET['page']) ? $_GET['page'] : 1;
$records_per_page = 18;
$from_record_num = ($records_per_page * $page) - $records_per_page;
$isAjax = (isset($_GET['ajax']) && $_GET['ajax'] == 1);

switch($pageType){
    case 'maiores':
        $nomePagina = 'Maiores Transferências';


        $stmt = $time->maioresTransferencias($from_record_num, $records_per_page);
        $total_rows = $time->countAllTransfers(null, true);
        break;
    case 'ultimas':
        $nomePagina = 'Últimas Transferências';
        include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");

        $stmt = $time->ultimasTransferencias($from_record_num, $records_per_page);
        $total_rows = $time->countAllTransfers(null, true);
        break;
    case 'jogadores':
        $nomePagina = 'Jogadores mais Valiosos';
        $stmt = $jogador->maisValiosos($from_record_num, $records_per_page);
        $total_rows = $jogador->countAll();
        break;
    case 'janelas':
        $nomePagina = 'Janelas de Transferência';
        $stmt = $pais->janelasTransferencia($from_record_num, $records_per_page);
        $total_rows = $pais->countAllActive();
        break;
    case 'busca':
        $nomePagina = 'Busca Avançada de Jogadores';
        break;
    case 'buscaTecnico';
        $nomePagina = 'Busca Avançada de Técnicos';
        include_once($_SERVER['DOCUMENT_ROOT']."/objetos/tecnico.php");
        $tecnico = new Tecnico($db);
        break;
	case 'usuario':
        if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
            header('Location: /index.php');
            exit;
        }
		$nomePagina = 'Transferências de ' . ($_SESSION['nomereal'] ?? '');
        $userId = $_SESSION['user_id'] ?? 0;
        $stmt = $time->todasTransferenciasUsuario($from_record_num, $records_per_page, $userId);
        $total_rows = $time->countAllTransfers($userId);
        break;
    default:
        $nomePagina = 'Essa página não existe';
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = $nomePagina;
$css_filename = "home_redesign";
$aux_css = "transferencias_redesign";
$css_login = 'login';
$css_versao = date('h:i:s');
if (!$isAjax) {
    include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");
}

?>
<link href="https://cdn.jsdelivr.net/npm/select2@4.0.12/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.0.12/dist/js/select2.min.js"></script>

<?php if (!$isAjax): ?>
<main class="propostas-container">
    <div class="propostas-card">
<?php endif; ?>
        <div class="header-actions-container">
            <h2 class="propostas-title"><?php echo $nomePagina; ?></h2>
        </div>

<?php

if(isset($stmt)){
    $num = $stmt->rowCount();

    if ($pageType == 'usuario' && isset($userId) && $userId > 0) {
        $resumoFinanceiro = $time->resumoFinanceiroUsuario($userId);
        $vendasFmt = round((float)($resumoFinanceiro['totalVendas'] ?? 0) / 1000000, 2);
        $comprasFmt = round((float)($resumoFinanceiro['totalCompras'] ?? 0) / 1000000, 2);
        $balanco = (float)($resumoFinanceiro['totalVendas'] ?? 0) - (float)($resumoFinanceiro['totalCompras'] ?? 0);
        $balancoFmt = round($balanco / 1000000, 2);
        $balancoClass = $balanco > 0 ? 'positivo' : ($balanco < 0 ? 'negativo' : '');
        $balancoSinal = $balanco > 0 ? '+' : '';
        $totalTransacoes = (int)($resumoFinanceiro['totalTransacoes'] ?? 0);
        ?>
        <div class="fin-kpi-grid">
            <div class="fin-kpi-card receitas">
                <div class="kpi-label"><span class="material-symbols-outlined">trending_up</span> Total em Vendas</div>
                <div class="kpi-value">F$ <?php echo number_format($vendasFmt, 2, ',', '.'); ?> M</div>
                <span style="font-size: 0.8rem; color: #64748b;"><?php echo (int)($resumoFinanceiro['qtdVendas'] ?? 0); ?> vendas</span>
            </div>
            <div class="fin-kpi-card gastos">
                <div class="kpi-label"><span class="material-symbols-outlined">trending_down</span> Total em Compras</div>
                <div class="kpi-value">F$ <?php echo number_format($comprasFmt, 2, ',', '.'); ?> M</div>
                <span style="font-size: 0.8rem; color: #64748b;"><?php echo (int)($resumoFinanceiro['qtdCompras'] ?? 0); ?> compras</span>
            </div>
            <div class="fin-kpi-card balanco <?php echo $balancoClass; ?>">
                <div class="kpi-label"><span class="material-symbols-outlined">account_balance_wallet</span> Balanço Líquido</div>
                <div class="kpi-value">F$ <?php echo $balancoSinal . number_format($balancoFmt, 2, ',', '.'); ?> M</div>
                <span style="font-size: 0.8rem; color: #64748b;"><?php echo $balanco >= 0 ? 'Superávit comercial' : 'Déficit comercial'; ?></span>
            </div>
            <div class="fin-kpi-card">
                <div class="kpi-label"><span class="material-symbols-outlined">swap_horiz</span> Movimentações</div>
                <div class="kpi-value"><?php echo $totalTransacoes; ?></div>
                <span style="font-size: 0.8rem; color: #64748b;">
                    <?php 
                        $extraInfo = [];
                        if (!empty($resumoFinanceiro['qtdInternas'])) { $extraInfo[] = (int)$resumoFinanceiro['qtdInternas'] . ' internas'; }
                        if (!empty($resumoFinanceiro['qtdExterior'])) { $extraInfo[] = (int)$resumoFinanceiro['qtdExterior'] . ' no exterior'; }
                        echo !empty($extraInfo) ? implode(' • ', $extraInfo) : 'Total concluído';
                    ?>
                </span>
            </div>
        </div>
        <?php
    }

// the page where this paging is used
$page_url = "transferencias.php?type=".$pageType."&";

// count all products in the database to calculate total pages
$total_rows = min($total_rows,$records_per_page*10);

// paging buttons here
echo "<div style='clear:both;'></div>";
include_once($_SERVER['DOCUMENT_ROOT']."/elements/paging.php");



echo "<hr>";

// display the products if there are any
if($num>0){

//tabela transferencias (maiores, últimas e usuário)
if($pageType == 'maiores' || $pageType == 'ultimas' || $pageType == 'usuario'){
    echo "<div class='tbl_user_data'>";
    echo "<table id='tabelaPrincipal' class='table tabela-transferencias'>";
    echo "<thead>";
        echo "<tr>";
            echo "<th>Jogador</th>";
            echo "<th>Idade</th>";
            echo "<th>País</th>";
            echo "<th>Saiu de</th>";
            echo "<th>Foi para</th>";
            echo "<th>Data</th>";
            if($pageType == 'usuario'){
                echo "<th>Tipo</th>";
            }
            echo "<th>Valor</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
            extract($row);

            $jogadorExcluido = ((int)$id <= 0);
            if ($jogadorExcluido) {
                $genderCode = '';
                $genderClass = '';
                $posicaoBase = '';
                $idadeDisplay = '-';
            } else {
                if($sexo == 0){
                    $genderCode = "M";
                    $genderClass = "genderMas";
                } else {
                    $genderCode = "F";
                    $genderClass = "genderFem";
                }

                //calcular posicao se não tiver base definida ou se estiver marcada como Suplente
                if(empty($posicaoBase) || strcasecmp($posicaoBase, 'Suplente') === 0 || $posicaoBase == '0'){
                    $posIdx = strpos((string)$stringPosicoes, "1");
                    $posicaoBase = ($posIdx !== false) ? $jogador->nomePosicaoPorCodigo($posIdx + 1) : '';
                }
                $idadeDisplay = ($idade !== null && $idade !== '') ? $idade : '-';
            }

            //acerto escudo
            $escudoOrigemTratado = htmlspecialchars(html_entity_decode((string)($escudoOrigem ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
            $escudoDestinoTratado = htmlspecialchars(html_entity_decode((string)($escudoDestino ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

            //tratamento valor
            if($valor == 0){
                $valor = "F$ -";
            } else {
                $valor = "F$ ".round($valor/1000000,2)." M";
            }

            echo "<tr id='".$id."'>";
            if ($jogadorExcluido) {
                echo "<td class='nopadding nomeJogador'>" . htmlspecialchars((string)$nomeJogador) . " <small style='color:#94a3b8;'>(excluído)</small></td>";
            } else {
                echo "<td class='nopadding nomeJogador'>{$nomeJogador}<br><span class='posicao'>{$posicaoBase}</span><span class=' {$genderClass} genderSign'>{$genderCode}</span></td>";
            }
            echo "<td class='nopadding'>{$idadeDisplay}</td>";
            if((int)$nacionalidade > 0){
                echo "<td class='nopadding'><a href='/ligas/paisstatus.php?country=".$nacionalidade."'><img src='/images/bandeiras/{$bandeiraJogador}' class='bandeira nomePais' id='ban".$nacionalidade."' loading='lazy' decoding='async'/></a></td>";
            } else {
                echo "<td class='nopadding'>-</td>";
            }
            echo "<td class='nopadding'>";
            if((int)$idClubeOrigem > 0){
                echo "<a href='/ligas/teamstatus.php?team=".$idClubeOrigem."'>";
                echo "<img src=\"/images/escudos/".$escudoOrigemTratado."\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeOrigem);
                echo "</a>";
                if (!empty($idLigaOrigem)) {
                    echo "<br/><a class='posicao' href='/ligas/leaguestatus.php?league=".$idLigaOrigem."'><img src='/images/bandeiras/{$bandeiraClubeOrigem}' class='minithumb' id='ban".$paisClubeOrigem."' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$ligaOrigem) . "</a>";
                }
            } elseif ((int)$idClubeOrigem < 0) {
                echo "<span><img src=\"/images/escudos/0.png\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeOrigem) . " <small style='color:#94a3b8;'>(extinto)</small></span>";
            } else {
                echo "<span><img src=\"/images/escudos/".$escudoOrigemTratado."\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeOrigem) . "</span>";
            }
            echo "</td>";
            echo "<td class='nopadding'>";
            if((int)$idClubeDestino > 0){
                echo "<a href='/ligas/teamstatus.php?team=".$idClubeDestino."'>";
                echo "<img src=\"/images/escudos/".$escudoDestinoTratado."\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeDestino);
                echo "</a>";
                if (!empty($idLigaDestino)) {
                    echo "<br/><a class='posicao' href='/ligas/leaguestatus.php?league=".$idLigaDestino."'><img src='/images/bandeiras/{$bandeiraClubeDestino}' class='minithumb' id='ban".$paisClubeDestino."' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$ligaDestino) . "</a>";
                }
            } elseif ((int)$idClubeDestino < 0) {
                echo "<span><img src=\"/images/escudos/0.png\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeDestino) . " <small style='color:#94a3b8;'>(extinto)</small></span>";
            } else {
                echo "<span><img src=\"/images/escudos/".$escudoDestinoTratado."\" class='minithumb' loading='lazy' decoding='async'/>" . htmlspecialchars((string)$clubeDestino) . "</span>";
            }
            echo "</td>";
            echo "<td class='nopadding'>".date('d/m/Y', strtotime($data))."</td>";
            if($pageType == 'usuario'){
                $userIdNum = (int)($_SESSION['user_id'] ?? 0);
                $dOrigem = isset($donoOrigem) ? (int)$donoOrigem : 0;
                $dDestino = isset($donoDestino) ? (int)$donoDestino : 0;
                $dJogador = isset($donoJogador) ? (int)$donoJogador : 0;

                if ($dOrigem === $userIdNum && $dDestino === $userIdNum) {
                    $tipoTag = "<span class='tag-transf tag-interna' title='Transferência interna entre seus clubes'>Interna</span>";
                } else if ($dOrigem === $userIdNum) {
                    $tipoTag = "<span class='tag-transf tag-venda' title='Venda de atleta do seu clube'>Venda</span>";
                } else if ($dDestino === $userIdNum) {
                    $tipoTag = "<span class='tag-transf tag-compra' title='Compra de atleta para o seu clube'>Compra</span>";
                } else if ($dJogador === $userIdNum) {
                    $tipoTag = "<span class='tag-transf tag-exterior' title='Atleta nacional negociado no exterior'>Exterior</span>";
                } else {
                    $tipoTag = "<span class='tag-transf'>Transferência</span>";
                }
                echo "<td class='nopadding'>{$tipoTag}</td>";
            }
            echo "<td class='nopadding'>{$valor}</td>";


            echo "</tr>";

            }

    echo "</tbody>";
    echo "</table>";
    echo "</div>";

    }

    if($pageType == 'jogadores'){
        $isAdmin = (isset($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1);
        echo "<div class='tbl_user_data'>";
        echo "<table id='tabelaPrincipal' class='table tabela-jogadores'>";
        echo "<thead>";
            echo "<tr>";
                echo "<th>Jogador</th>";
                echo "<th>Idade</th>";
                echo "<th>Nível</th>";
                echo "<th>País</th>";
                echo "<th>Time</th>";
                echo "<th>Valor</th>";
                if ($isAdmin) {
                    echo "<th style='width: 80px; text-align: center;'>Opções</th>";
                }
            echo "</tr>";
            echo "</thead>";
            echo "<tbody>";

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                extract($row);

                if($sexo == 0){
                    $genderCode = "M";
                    $genderClass = "genderMas";
                } else {
                    $genderCode = "F";
                    $genderClass = "genderFem";
                }

                //calcular posicao se não tiver base definida ou se estiver marcada como Suplente
                if(empty($posicaoBase) || strcasecmp($posicaoBase, 'Suplente') === 0 || $posicaoBase == '0'){
                    $posicaoBase = $jogador->nomePosicaoPorCodigo((strpos($stringPosicoes, "1"))+1);
                }

                //tratamento valor
                $valorNum = (float)$valor;
                if($valorNum == 0){
                    $valorFormatado = "F$ -";
                } else {
                    $valorFormatado = "F$ ".round($valorNum/1000000,2)." M";
                }

                echo "<tr id='".$id."'>";
                echo "<td class='nopadding nomeJogador'>{$nomeJogador}<br><span class='posicao'>{$posicaoBase}</span><span class=' {$genderClass} genderSign'>{$genderCode}</span></td>";
                echo "<td class='nopadding'>{$idade}</td>";
                echo "<td class='nopadding'>{$Nivel}</td>";
                if($nacionalidade != 0){
                    echo "<td class='nopadding'><a href='/ligas/paisstatus.php?country=".$nacionalidade."'><img src='/images/bandeiras/{$bandeiraJogador}' class='bandeira nomePais' id='ban".$nacionalidade."' loading='lazy' decoding='async'/></a>";
                } else {
                    echo "<td>-";
                }
                echo "</td>";
                echo "<td class='nopadding'>";
                if(!empty($clube) && !empty($escudo) && $clube != 0){
                    $escudoTratado = htmlspecialchars(html_entity_decode((string)($escudo ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
                    echo "<a href='/ligas/teamstatus.php?team=".$clube."'>";
                    echo "<img src=\"/images/escudos/".$escudoTratado."\" class='smallthumb' loading='lazy' decoding='async'/>";
                    echo "</a>";
                } else {
                    echo "<span style='color: #94a3b8; font-size: 0.85rem;'>Sem clube</span>";
                }
                echo "</td>";
                echo "<td class='nopadding col-valor'><span class='valor-texto'>{$valorFormatado}</span><input type='number' step='100000' min='0' class='smallform input-valor' value='{$valorNum}' data-valor-original='{$valorNum}' style='display:none; max-width: 110px; text-align: right; margin: 0 auto;' /></td>";

                if ($isAdmin) {
                    echo "<td class='nopadding col-opcoes' style='text-align: center; white-space: nowrap;'>";
                    echo "<a id='edit_{$id}' title='Alterar valor' class='clickable editar-valor-jog'><span class='material-symbols-outlined inlineButton azul'>edit</span></a>";
                    echo "<a id='recalc_{$id}' title='Recalcular passe' class='clickable recalcular-valor-jog' style='margin-left: 3px;'><span class='material-symbols-outlined inlineButton ciano'>calculate</span></a>";
                    echo "<a id='sal_{$id}' title='Salvar' class='clickable salvar-valor-jog' style='display:none;'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
                    echo "<a id='can_{$id}' title='Cancelar' class='clickable cancelar-valor-jog' style='display:none; margin-left: 4px;'><span class='material-symbols-outlined inlineButton vermelho'>close</span></a>";
                    echo "</td>";
                }

                echo "</tr>";

            }

        echo "</tbody>";
        echo "</table>";
        echo "</div>";

    }

        if($pageType == 'janelas'){
            echo "<div class='tbl_user_data'>";
            echo "<table id='tabelaPrincipal' class='table'>";
            echo "<thead>";
                echo "<tr>";
                    echo "<th>País</th>";
                    echo "<th>Status</th>";
                    echo "<th>JAN</th>";
                    echo "<th>FEV</th>";
                    echo "<th>MAR</th>";
                    echo "<th>ABR</th>";
                    echo "<th>MAI</th>";
                    echo "<th>JUN</th>";
                    echo "<th>JUL</th>";
                    echo "<th>AGO</th>";
                    echo "<th>SET</th>";
                    echo "<th>OUT</th>";
                    echo "<th>NOV</th>";
                    echo "<th>DEZ</th>";
                    echo "<th>Opções</th>";
                echo "</tr>";
                echo "</thead>";
                echo "<tbody>";

                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    extract($row);

                    if($statusAtual == 0){
                        $statusAtual = 'Fechado';
                        $contagem = 0;

                    } else {
                        $statusAtual = 'Aberto';

                        if($totalTransfer != NULL){
                            $contagem = $totalTransfer;
                        } else {
                            $contagem = 0;
                        }
                    }

                    if($padraoAbertura != NULL){
                        $calendario = str_split($padraoAbertura);
                    } else {
                        $calendario = array(1,1,1,1,1,1,1,1,1,1,1,1);
                    }

                    echo "<tr id='".$idPais."'>";
                    echo "<td class='leftalign nopadding";
                    echo "'><a href='/ligas/paisstatus.php?country=".$idPais."'><img src='/images/bandeiras/{$bandeira}' class='paddingright bandeira nomePais' id='ban".$idPais."' loading='lazy' decoding='async'/>{$nome}</a>";
                    echo "<td class='nopadding mercado".$statusAtual."'>{$statusAtual}</td>";
                    foreach($calendario as $index => $mes){
                        if($mes == 1){
                            $statusMes = 'Aberto';
                            $icone = '<span class="material-symbols-outlined">door_open</span>';
                        } else {
                            $statusMes = 'Fechado';
                            $icone = '<span class="material-symbols-outlined">door_front</span>';
                        }
                        echo "<td class='nopadding mercado".$statusMes."'><span class='nomSM'>{$icone}</span><select class='selSM".$index."' hidden><option value=1>O</option><option value=0>X</option></select></td>";
                    }
                    $optionString = '';
                    if(isset($_SESSION['user_id']) && $_SESSION['user_id']===$idDonoPais){
                        $optionString .= "<a id='dem".$idPais."' title='Editar janela' class='clickable editar'><span class='material-symbols-outlined inlineButton azul'>edit</span></a>";
                        $optionString .= "<a hidden id='sal".$idPais."' title='Salvar' class='clickable salvar'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
                        $optionString .= "<a hidden id='can".$idPais."' title='Cancelar' class='clickable cancelar'><span class='material-symbols-outlined inlineButton vermelho'>close</span></a>";
                    }


                    echo "<td>".$optionString."</td>";

                    echo "</tr>";

                    }

            echo "</tbody>";
            echo "</table>";
            echo "</div>";

            }

 }

// tell the user there are no products
else{
     echo "<div class='alert alert-info'>Não há registros</div>";
}
} else {
?>

<div id='painel_busca_jogador'></div>
<form id='form_busca_jogador'>


    <p>
        <label for='range_niveis'>Faixa de níveis:</label>
        <input type='text' readonly id='mostrador_niveis' name='niveis' class='mostrador_range'/>
    </p>
    <div id='range_niveis'></div>

    <?php if($pageType === 'busca'){?>
    <p>
        <label for='range_idade'>Faixa de idade:</label>
        <input type='text' readonly id='mostrador_idade' name='idades' class='mostrador_range'/>
    </p>
    <div id='range_idade'></div>

    <p>
        <label for='range_valor'>Faixa de valor:</label>
        <input type='text' readonly id='mostrador_valor' name='valores' class='mostrador_range'/>
    </p>
    <div id='range_valor'></div>

<br>
  <fieldset>
    <legend> Posições: </legend>
    <div class="form-row">
        <label for="checkbox-1">G</label>
        <input type="checkbox" name="1" id="checkbox-1">
        <label for="checkbox-2">LD</label>
        <input type="checkbox" name="2" id="checkbox-2">
        <label for="checkbox-3">LE</label>
        <input type="checkbox" name="3" id="checkbox-3">
        <label for="checkbox-4">Z</label>
        <input type="checkbox" name="4" id="checkbox-4">
        <label for="checkbox-5">AD</label>
        <input type="checkbox" name="5" id="checkbox-5">
        <label for="checkbox-6">AE</label>
        <input type="checkbox" name="6" id="checkbox-6">
        <label for="checkbox-7">V</label>
        <input type="checkbox" name="7" id="checkbox-7">
        <label for="checkbox-8">MD</label>
        <input type="checkbox" name="8" id="checkbox-8">
        <label for="checkbox-9">ME</label>
        <input type="checkbox" name="9" id="checkbox-9">
    </div>
    <div class="form-row">
        <label for="checkbox-10">MC</label>
        <input type="checkbox" name="10" id="checkbox-10">
        <label for="checkbox-11">PD</label>
        <input type="checkbox" name="11" id="checkbox-11">
        <label for="checkbox-12">PE</label>
        <input type="checkbox" name="12" id="checkbox-12">
        <label for="checkbox-13">MA</label>
        <input type="checkbox" name="13" id="checkbox-13">
        <label for="checkbox-14">Am</label>
        <input type="checkbox" name="14" id="checkbox-14">
        <label for="checkbox-15">Aa</label>
        <input type="checkbox" name="15" id="checkbox-15">
    </div>
  </fieldset>

  <?php
    }
?>
  <br>

<fieldset>
    <legend>Outros requisitos:</legend>

    <div class="checkbox-req-row" style="margin-bottom: 15px; display: flex; flex-wrap: wrap; justify-content: center; gap: 8px;">
        <?php if($pageType === 'busca'){?>
        <label for="checkbox-16">Cobrador de Falta</label>
        <input type="checkbox" name="cfalta" id="checkbox-16">
        <label for="checkbox-17">Disponível</label>
        <input type="checkbox" name="disponivel" id="checkbox-17">
        <?php } ?>
        <label for="checkbox-18">Sem Clube</label>
        <input type="checkbox" name="semclube" id="checkbox-18">
    </div>

    <div class="form-grid-2col">
        <div class="search-field-group">
            <label for='input_nome'>Nome:</label>
            <input type='text' id='input_nome' name='nomejogador' class='smallform' placeholder='Buscar por nome...' />
        </div>

        <div class="search-field-group">
            <label for='input_nacionalidade'>Nacionalidade:</label>
            <select name='nacionalidade' id='input_nacionalidade' class='smallform'>
                <option selected value='0'>Qualquer uma</option>
                <?php
                // query caixa de seleção países desse dono
                $stmtPais = $pais->read();
                while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
                    extract($row_pais);
                    echo "<option value='".$id."'>".$nome."</option>";
                }
                ?>
            </select>
        </div>
        
        <div class="search-field-group">
            <label for='input_mentalidade'>Mentalidade:</label>
            <select id='input_mentalidade' name='mentalidade' class='smallform'>
                <option selected value='0'>Qualquer uma</option>
                <?php if($pageType === 'busca'){?>
                <option value='1'>Mascarado</option>
                <option value='2'>Sangue Frio</option>
                <option value='3'>Pacificador</option>
                <option value='4'>Neutro</option>
                <option value='5'>Lider</option>
                <option value='6'>Provocador</option>
                <option value='7'>Explosivo</option>
                <?php } else if ($pageType === 'buscaTecnico'){ ?>
                <option value='1'>Retranca</option>
                <option value='2'>Defensiva</option>
                <option value='3'>Balanceada</option>
                <option value='4'>Ofensiva</option>
                <option value='5'>Ataque Total</option>
                <?php } ?>
            </select>
        </div>
        
        <?php if ($pageType === 'buscaTecnico'){ ?>
        <div class="search-field-group">
            <label for='input_estilo'>Estilo:</label>
            <select id='input_estilo' name='estilo' class='smallform'>
                <option selected value='0'>Qualquer um</option>
                <option value='1'>Explorar contra-ataques</option>
                <option value='2'>Cadenciar o jogo</option>
                <option value='3'>Neutro</option>
                <option value='4'>Atacar pelas laterais</option>
                <option value='5'>Impôr ritmo ofensivo</option>
            </select>
        </div>
        <?php } ?>

        <div class="search-field-group">
            <label for='input_liga'>Liga:</label>
            <select name='liga' id='input_liga' class='smallform'>
                <option selected value='0'>Qualquer uma</option>
                <?php
                // query caixa de seleção países desse dono
                $stmtLiga = $liga->readAll(0,10000);
                while ($row_liga = $stmtLiga->fetch(PDO::FETCH_ASSOC)){
                    extract($row_liga);
                    echo "<option value='".$id."'>".$nomePais . " - " . $nome."</option>";
                }
                ?>
            </select>
        </div>
    </div>

  </fieldset>
  <br>
  <fieldset>
  <legend>Opções</legend>

  <label for='checkbox-21' id='toggleButtonLabel2'><span>Apenas CONFUSA</span>
    <input type="checkbox" id="checkbox-21" name='apenasConfusa'>
    </label>

    <label for='checkbox-22' id='toggleButtonLabel3'><span>Masculino</span>
    <input type="checkbox" id="checkbox-22" name='sexo'>
    </label>
    <?php if($pageType === 'busca'){?>
    <label for='checkbox-20' id='toggleButtonLabel'><span>Qualquer dentre as posições marcadas</span>
    <input type="checkbox" id="checkbox-20" name='contemtodos'>
    </label>
    <?php }?>
  </fieldset>

<br>

    <input type='hidden' name='tipoBusca' id='tipoBusca' value='<?php echo $pageType?>'>

    <div class="form-actions">
        <input type='submit' value='Buscar' class='ui-button ui-widget ui-corner-all'/>
        <input type='reset' value='Limpar' class='ui-button ui-widget ui-corner-all'/>
    </div>
</form>
<div id='errorbox'></div>
<img id='loading' src='/images/icons/ajax-loader.gif' hidden>
<div hidden id='maquinaSorvete'><?php echo $_SESSION['user_id'] ?? '' ?></div>

<div id='tabela_busca_jogador' class='tbl_user_data'></div>




<?php
}
if (!$isAjax) {
    echo('</div>'); // Closes propostas-card
    echo('</main>'); // Closes propostas-container
} else {
    exit;
}




?>

<div id="modalProposta" class="modal">

  <form id='formProposta' method="POST" class="modal-content animate larger" action="/jogadores/fazer_proposta.php">
    <div class="imgcontainer">
      <span onclick="document.getElementById('modalProposta').style.display='none'" class="close" title="Close Modal">&times;</span>
    </div>

    <div class="container">
        
      <label for="nomeJogadorTransf"><b>Jogador</b></label>
      <input id="nomeJogadorTransf"  type="text" name="nomeJogador" disabled>
        
      <!--inclusão de empréstimo/tempo determinado-->
    
      <label for="tipoTransacao"><b>Tipo</b></label>
      <select id="tipoTransacao" name="tipoTransacao" class="form-control" required>
          <option selected value="0">Venda (tempo indeterminado)</option>
          <option value="1">Venda (com data de encerramento)</option>
          <option value="2">Empréstimo</option>
          <option value="3">Extensão de Empréstimo</option>
      </select>
      
      <label for="fimContrato"><b>Encerramento</b></label>
      <input id="fimContrato" type="date" name="fimContrato" class="form-control" min=<?php 
      
$date = new DateTime('now'); // Y-m-d
$date->add(new DateInterval('P30D'));
echo $date->format('Y-m-d');
?>

      <label for="valorJogadorTransf"><b>Proposta de transferência</b></label>
      <input id="valorJogadorTransf" type="number" name="valorJogadorTransf" class='form-control' required>
      <label for="clubeDestinoTransf"><b>Clube de destino</b></label>
      <select id="clubeDestinoTransf"  name="clubeDestinoTransf" class="form-control" required>
          <?php
          if(isset($_SESSION['user_id']) && $_SESSION['user_id'] != null){
              $stmt = $time->read($_SESSION['user_id']);

              $closed_countries = [];
              $query_closed = "SELECT pais FROM janelas WHERE CASE WHEN padraoAbertura IS NULL THEN 1 ELSE CAST(SUBSTR(padraoAbertura, MONTH(NOW()), 1) AS UNSIGNED) END = 0";
              $stmt_closed = $db->prepare($query_closed);
              $stmt_closed->execute();
              while ($row_closed = $stmt_closed->fetch(PDO::FETCH_ASSOC)) {
                  $closed_countries[] = (int)$row_closed['pais'];
              }

              echo "<option value=''>Selecione time...</option>";

              while ($row_category = $stmt->fetch(PDO::FETCH_ASSOC)){
                  extract($row_category);
                  if (in_array((int)$paisTime, $closed_countries)) {
                      continue; // Não exibir times de países com janela fechada no período
                  }
                  $genderSuffix = ((int)$Sexo === 1) ? ' [F]' : ' [M]';
                  echo "<option value='{$id}' data-sexo='{$Sexo}'>{$nome}{$genderSuffix}</option>";
              }
          } else{
              echo "<option value='erro'>Usuário não logado</option>";
          }
          ?>
      </select>

      <label for="mensagemTransf"><b>Mensagem / Observação (opcional)</b></label>
      <textarea id="mensagemTransf" name="mensagemTransf" class="form-control" rows="2" maxlength="500" placeholder="Ex: Proposta com pagamento facilitado, aceitamos negociar..."></textarea>

      <input type="hidden" value="" name="idJogadorTransf" id="idJogadorTransf" required>
      <input type="hidden" value="" name="clubeOrigemTransf" id="clubeOrigemTransf" required>
      <input type="hidden" value="" name="isLoanedTransf" id="isLoanedTransf">
      <input type="hidden" value="" name="sorvete" id="sorvete" required>

      <button type="submit" name="newsubmit" class="submitbtn">Propor transferência</button>
    </div>

    <div class="container" style="background-color:#f1f1f1">
      <button type="button" onclick="document.getElementById('modalProposta').style.display='none'" class="cancelbtn">Cancelar</button>
    </div>
  </form>
</div>

<div id="modalPropostaTecnico" class="modal">

  <form id='formPropostaTecnico' method="POST" class="modal-content animate larger" action="/ligas/fazer_proposta_tecnico.php">
    <div class="imgcontainer">
      <span onclick="document.getElementById('modalPropostaTecnico').style.display='none'" class="close" title="Close Modal">&times;</span>
    </div>

    <div class="container">
      <label for="nomeTecnicoTransf"><b>Técnico</b></label>
      <input id="nomeTecnicoTransf"  type="text" name="nomeTecnico" disabled>

      <label for="clubeDestinoTecnico"><b>Clube de destino</b></label>
      <select id="clubeDestinoTecnico"  name="clubeDestinoTecnico" class="form-control" required>
          <?php
      // ler times do banco de dados
                $newStmt = $time->read($_SESSION['user_id'] ?? 0, false);

                echo "<option value=''>Selecione time...</option>";

                while ($new_row_category = $newStmt->fetch(PDO::FETCH_ASSOC)){
                    extract($new_row_category);
                    $genderSuffix = ((int)$Sexo === 1) ? ' [F]' : ' [M]';
                    echo "<option value='{$id}' data-sexo='{$Sexo}'>{$nome}{$genderSuffix}</option>";
                }

                ?>

      </select>

      <label for="mensagemTecnicoTransf"><b>Mensagem / Observação (opcional)</b></label>
      <textarea id="mensagemTecnicoTransf" name="mensagemTecnicoTransf" class="form-control" rows="2" maxlength="500" placeholder="Ex: Proposta para assumir o comando técnico da equipe..."></textarea>

      <input type="hidden" value="" name="idTecnicoTransf" id="idTecnicoTransf" required>
      <input type="hidden" value="" name="clubeOrigemTecnico" id="clubeOrigemTecnico" required>
      <input type="hidden" value="<?php echo $_SESSION['user_id'] ?? '' ?>" name="sorveteTec" required>

      <button type="submit" name="newsubmit" class="submitbtn">Propor transferência</button>
    </div>

    <div class="container" style="background-color:#f1f1f1">
      <button type="button" onclick="document.getElementById('modalPropostaTecnico').style.display='none'" class="cancelbtn">Cancelar</button>
    </div>
  </form>
</div>

<div id="modalConvocacao" class="modal">

  <form id='formConvocacao' method="POST" class="modal-content animate larger" action="">
    <div class="imgcontainer">
      <span onclick="document.getElementById('modalConvocacao').style.display='none'" class="close" title="Close Modal">&times;</span>
    </div>

    <div class="container">
      <label for="nomeJogadorConvoca"><b>Jogador</b></label>
      <input id="nomeJogadorConvoca"  type="text" name="nomeJogador" disabled>

      <label for="selecaoDestino"><b>Seleção</b></label>
      <select id="selecaoDestino"  name="selecaoDestino" class="form-control" required>
          <?php
      // ler times do banco de dados
      if(isset($_SESSION['user_id']) && $_SESSION['user_id'] != null){

            $stmt = $time->read($_SESSION['user_id'],true);


        while ($row_category = $stmt->fetch(PDO::FETCH_ASSOC)){
            extract($row_category);
            $genderSuffix = ((int)$Sexo === 1) ? ' [F]' : ' [M]';
            echo "<option value='{$id}' data-sexo='{$Sexo}' data-pais='{$paisTime}' data-status='{$status}'>{$nome}{$genderSuffix}</option>";
        }
      } else{
        echo "<option value='erro'>Usuário não logado</option>";
      }
                ?>

      </select>

      <input type="hidden" value="" name="idadeJogadorConvoca" id="idadeJogadorConvoca" required>
      <input type="hidden" value="" name="idJogadorConvoca" id="idJogadorConvoca" required>
      <input type="hidden" value="" name="nacionalidadeJogadorConvoca" id="nacionalidadeJogadorConvoca" required>


      <button type="submit" name="submit" class="submitbtn">Convocar</button>
    </div>

    <div class="container" style="background-color:#f1f1f1">
      <button type="button" onclick="document.getElementById('modalConvocacao').style.display='none'" class="cancelbtn">Cancelar</button>
    </div>
  </form>
</div>

<script>

var emTestes = <?php echo (!empty($_SESSION['emTestes'])) ? 'true' : 'false'; ?>;

$(document).ready(function(){

$(document).on('click', '.pagination a', function(e) {
    e.preventDefault();
    var url = $(this).attr('href');
    if (url && url !== '#') {
        $('.propostas-card').css('opacity', 0.5);
        var ajaxUrl = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1';
        $.ajax({
            url: ajaxUrl,
            type: 'GET',
            success: function(data) {
                $('.propostas-card').html(data);
                $('.propostas-card').css('opacity', 1);
                window.history.pushState({path: url}, '', url);
            },
            error: function() {
                $('.propostas-card').css('opacity', 1);
                alert('Erro ao carregar os dados.');
            }
        });
    }
});

$(document).on("click", '.editar', function(event){
    var tbl_row = $(this).closest('tr');
    var idPais = tbl_row.attr('id');

    tbl_row.find('span[class*=nomSM]').each(function(){
         $(this).hide();
     });
    tbl_row.find('select[class*=selSM]').each(function(){
        if($(this).parent().hasClass('mercadoAberto')){
            $(this).val(1);
        } else {
            $(this).val(0);
        }
         $(this).show();
     });

     tbl_row.find('.salvar').show();
     tbl_row.find('.cancelar').show();
     $(this).hide();

});

$(document).on("click", '.cancelar', function(event){
    var tbl_row = $(this).closest('tr');
    var idPais = tbl_row.attr('id');

    tbl_row.find('span[class*=nomSM]').each(function(){
         $(this).show();
     });
    tbl_row.find('select[class*=selSM]').each(function(){
         $(this).hide();
     });

     tbl_row.find('.salvar').hide();
     tbl_row.find('.editar').show();
     $(this).hide();

});

$(document).on("click", '.salvar', function(event){
    var tbl_row = $(this).closest('tr');
    var idPais = tbl_row.attr('id');
    var codeArray = [];

    tbl_row.find('span[class*=nomSM]').each(function(){
         $(this).show();

     });
    tbl_row.find('select[class*=selSM]').each(function(){
        codeArray.push($(this).val());
        $(this).hide();
     });

     tbl_row.find('.cancelar').hide();
     tbl_row.find('.editar').show();
     $(this).hide();

     var codeString ="";
    for (var member in codeArray) {
        codeString += codeArray[member];
    }

    var formData = {
        'idPais' : idPais,
        'codeString' : codeString
    };

    $.ajax({
            type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
            url         : 'alterar_janela.php', // the url where we want to POST
            data        : formData, // our data object
            dataType    : 'json', // what type of data do we expect back from the server
            encode          : true
        })

            .done(function(data) {

                // log data to the console so we can see
                //console.log(data);

                if (data.success) {

                    location.reload();

                } else {

                }

            // here we will handle errors and validation messages
            });

});

// Edição inline de valor do atleta (Admin)
$(document).on("click", '.editar-valor-jog', function(e){
    e.preventDefault();
    var tbl_row = $(this).closest('tr');
    
    tbl_row.find('.valor-texto').hide();
    var inputVal = tbl_row.find('.input-valor');
    inputVal.show().focus();
    
    tbl_row.find('.editar-valor-jog').hide();
    tbl_row.find('.recalcular-valor-jog').hide();
    tbl_row.find('.salvar-valor-jog').show();
    tbl_row.find('.cancelar-valor-jog').show();
});

$(document).on("click", '.cancelar-valor-jog', function(e){
    e.preventDefault();
    var tbl_row = $(this).closest('tr');
    var inputVal = tbl_row.find('.input-valor');
    
    inputVal.val(inputVal.data('valor-original')).hide();
    tbl_row.find('.valor-texto').show();
    
    tbl_row.find('.salvar-valor-jog').hide();
    tbl_row.find('.cancelar-valor-jog').hide();
    tbl_row.find('.editar-valor-jog').show();
    tbl_row.find('.recalcular-valor-jog').show();
});

$(document).on("click", '.salvar-valor-jog', function(e){
    e.preventDefault();
    var tbl_row = $(this).closest('tr');
    var idJogador = tbl_row.attr('id');
    var inputVal = tbl_row.find('.input-valor');
    var novoValor = inputVal.val();
    var btnSalvar = $(this);
    var btnCancelar = tbl_row.find('.cancelar-valor-jog');
    var btnEditar = tbl_row.find('.editar-valor-jog');
    var btnRecalc = tbl_row.find('.recalcular-valor-jog');
    var textoValor = tbl_row.find('.valor-texto');

    btnSalvar.prop('disabled', true);
    
    $.ajax({
        type: 'POST',
        url: 'alterar_valor_jogador.php',
        data: {
            idJogador: idJogador,
            valor: novoValor
        },
        dataType: 'json'
    }).done(function(data) {
        btnSalvar.prop('disabled', false);
        if (data && data.success) {
            textoValor.text(data.valor_formatado).show();
            inputVal.val(data.valor).data('valor-original', data.valor).hide();
            btnSalvar.hide();
            btnCancelar.hide();
            btnEditar.show();
            btnRecalc.show();
        } else {
            alert(data && data.error ? data.error : 'Erro ao salvar valor do atleta.');
        }
    }).fail(function() {
        btnSalvar.prop('disabled', false);
        alert('Erro na comunicação com o servidor ao alterar valor.');
    });
});

$(document).on("click", '.recalcular-valor-jog', function(e){
    e.preventDefault();
    var tbl_row = $(this).closest('tr');
    var idJogador = tbl_row.attr('id');
    var inputVal = tbl_row.find('.input-valor');
    var btnRecalc = $(this);
    var textoValor = tbl_row.find('.valor-texto');

    btnRecalc.css('opacity', '0.5');

    $.ajax({
        type: 'POST',
        url: 'recalcular_passe_jogador.php',
        data: {
            idJogador: idJogador
        },
        dataType: 'json'
    }).done(function(data) {
        btnRecalc.css('opacity', '1');
        if (data && data.success) {
            textoValor.text(data.valor_formatado).show();
            inputVal.val(data.valor).data('valor-original', data.valor);
        } else {
            alert(data && data.error ? data.error : 'Erro ao recalcular passe do atleta.');
        }
    }).fail(function() {
        btnRecalc.css('opacity', '1');
        alert('Erro na comunicação com o servidor ao recalcular passe.');
    });
});

$(document).on("keydown", '.input-valor', function(e){
    if (e.which === 13) { // Enter
        e.preventDefault();
        $(this).closest('tr').find('.salvar-valor-jog').trigger('click');
    } else if (e.which === 27) { // Escape
        e.preventDefault();
        $(this).closest('tr').find('.cancelar-valor-jog').trigger('click');
    }
});

    $( function() {
    $( "input[id*='checkbox']" ).checkboxradio({
      icon: false
    });
  } );

  var tipoPagina = $("#tipoBusca").val();
  if (tipoPagina.localeCompare('busca') == 0){
      var nivelMin = 0;
      var nivelMax = 100;
      var valMin = 50;
      var valMax = 90;
  } else if(tipoPagina.localeCompare('buscaTecnico') == 0){
    var nivelMin = 0;
    var nivelMax = 10;
    var valMin = 5;
    var valMax = 9;
  }

  $( function() {

    $( "#range_niveis" ).slider({
      range: true,
      min: nivelMin,
      max: nivelMax,
      values: [ valMin, valMax ],
      slide: function( event, ui ) {
        $( "#mostrador_niveis" ).val(  ui.values[ 0 ] + " - " + ui.values[ 1 ] );
      }
    });
    $( "#mostrador_niveis" ).val( $( "#range_niveis" ).slider( "values", 0 ) +
      " - " + $( "#range_niveis" ).slider( "values", 1 ) );

    $( "#range_idade" ).slider({
        range: true,
        min: 14,
        max: 45,
        values: [ 18, 30 ],
        slide: function( event, ui ) {
            $( "#mostrador_idade" ).val(  ui.values[ 0 ] + " - " + ui.values[ 1 ] );
        }
    });
    $( "#mostrador_idade" ).val( $( "#range_idade" ).slider( "values", 0 ) +
    " - " + $( "#range_idade" ).slider( "values", 1 ) );

    $( "#range_valor" ).slider({
        range: true,
        min: 0,
        max: 50000,
        step: 250,
        values: [ 500, 7000 ],
        slide: function( event, ui ) {
            $( "#mostrador_valor" ).val(  ui.values[ 0 ] + "k - " + ui.values[ 1 ] + "k" );
        }
    });
    $( "#mostrador_valor" ).val( $( "#range_valor" ).slider( "values", 0 ) +
    "k - " + $( "#range_valor" ).slider( "values", 1 ) + "k" );
    } );

    $('input[type=reset]').on("click",function(e){

  var $slider = $("#range_idade");
  $slider.slider("values", [18, 30]);
  var $slider = $("#range_niveis");
  $slider.slider("values",[50, 90]);
  $( "#mostrador_niveis" ).val("50 - 90");
  $( "#mostrador_idade" ).val("18 - 30");
  e.preventDefault();
  $("input[type=checkbox]").each(function(){
      $(this).prop("checked", false).change();
  });
  $("#input_nome").val("");
  $("select.smallform").each(function(){
      $(this).val("0").trigger('change');
  });

$('span', '#toggleButtonLabel').text('Qualquer dentre as posições marcadas');
$('span', '#toggleButtonLabel2').text('Apenas CONFUSA');
$('span', '#toggleButtonLabel3').text('Masculino');

    });

    $('#input_nacionalidade').select2({
        placeholder: "Qualquer uma",
        width: '100%'
    });
    $('#input_liga').select2({
        placeholder: "Qualquer uma",
        width: '100%'
    });
    $('#input_mentalidade').select2({
        width: '100%'
    });
    if($("#input_estilo").length != 0) {
        $('#input_estilo').select2({
            width: '100%'
        });
    }



    $('#toggleButtonLabel').click(function () {
        var checked = $('input', this).is(':checked');
        $('span', this).text(checked ? 'Todas as posições marcadas' : 'Qualquer dentre as posições marcadas');
    });

    $('#toggleButtonLabel2').click(function () {
        var checked = $('input', this).is(':checked');
        $('span', this).text(checked ? 'Incluir NC-Board e reais' : 'Apenas CONFUSA');
    });

    $('#toggleButtonLabel3').click(function () {
        var checked = $('input', this).is(':checked');
        $('span', this).text(checked ? 'Feminino' : 'Masculino');
    });

var localData = [];
var asc = true;
var activeSort = '';

$(document).ready(function($){
    
    $('#fimContrato').hide();
    $('label[for="fimContrato"]').hide();
    $('#fimContrato').val('');

//adicionado para ocultar data de encerramento em caso de venda direta
$('#tipoTransacao').change(function(){
    if($(this).val() == 0){
        $('#fimContrato').hide();
        $('label[for="fimContrato"]').hide();
        $('#fimContrato').val('');
    } else {
        $('#fimContrato').show();
        $('label[for="fimContrato"]').show();
    }
});



$('#form_busca_jogador').submit(function(e){
    e.preventDefault();


        var searchForm = $('#form_busca_jogador').serialize();
        //$('#loading').show();  // show loading indicator

        //console.log(searchForm);
        $('#loading').show();  // show loading indicator

        $.ajax({
            url:"pesquisa.php",
            method:"POST",
            cache:false,
            data: searchForm,
            success:function(data){
                $('#loading').hide();  // hide loading indicator
                updateTable(JSON.parse(data),1,0,0);
                localData = JSON.parse(data);
                //console.log(data);
            }
        });

});







function updateTable(ajax_data, current_page, highlighted, direction){

    var results_per_page = 17;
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
    var pgn = pagination(treated_page, total_pages);
    var tbl = '';
    tbl += pgn;
    tbl += "<hr>";
    tbl += "<table id='tabelajogos' class='table'>";
        tbl += "<thead id='headings'>";
            tbl += "<tr>";
            if(tipoPagina.localeCompare('busca') == 0){
                tbl += "<th asc='' id='nomeJogador' class='headings'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspJogador / Clube</th>";
            }  if(tipoPagina.localeCompare('buscaTecnico') == 0){
                tbl += "<th asc='' id='nomeJogador' class='headings'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspTécnico / Clube</th>";
            }
                tbl +=  "<th asc='' id='idadeJogador' class='headings' ><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspIdade</th>";
                tbl +=  "<th asc='' id='bandeira' class='headings'><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspNac.</th>";
                tbl +=  "<th asc='' id='nivel' class='headings' ><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspNível</th>";
                if(tipoPagina.localeCompare('busca') == 0){
                tbl +=  "<th asc='' id='valor' class='headings' ><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspValor</th>";
                }
                tbl += "<th asc=''  ><span class='material-symbols-outlined ascending hidden'>arrow_drop_up</span><span class='material-symbols-outlined descending hidden'>arrow_drop_down</span>&nbspOpções</td>";
            tbl +=  "</tr>";
        tbl +=  "</thead>";
        tbl +=  "<tbody>";

        // criar linhas
        $.each(ajax_data, function(index, val){

            if(index>=(from_result_num-1) && index<=(from_result_num+results_per_page-2)){

                var valor = "F$ " + Math.round(parseFloat(val['valor']/10000))/100 + " M";

                var isEmprestado = (val['estaEmprestado'] == 1 || (val['idClubeVinculado'] && val['idClubeVinculado'] != 0 && val['idClubeVinculado'] != val['idClube']));
                var rowClass = isEmprestado ? "class='jogador-emprestado'" : "";

            tbl += "<tr id='"+val['idJogador']+"' "+rowClass+">";
                if(tipoPagina.localeCompare('busca') == 0){
                    tbl += "<td class='nopadding nomeJogador'>";
                    // Player Link
                    tbl += "<a href='/ligas/playerstatus.php?player="+val['idJogador']+"'>"+val['nomeJogador']+"</a>";
                    
                    // Main Position (only show if set)
                    if(val['posicaoBaseJogador'] && val['posicaoBaseJogador'].trim() !== ''){
                        tbl += " <span class='posicao' style='display:inline-block !important;'>("+val['posicaoBaseJogador']+")</span>";
                    }
                    
                    // Emprestado Badge
                    if(isEmprestado){
                        tbl += " <span class='badge-emprestado' title='Jogador atualmente emprestado'><span class='material-symbols-outlined' style='font-size: 11px; vertical-align: -1px; margin-right: 2px;'>lock</span>EMPRESTADO</span>";
                    }
                    
                    // Disponibilidade Badge
                    if(!isEmprestado && val['disponibilidade'] && (val['disponibilidade'] === 'Sim' || val['disponibilidade'] === '1')){
                        tbl += " <span style='background-color: rgba(52, 211, 153, 0.15); color: #059669; font-size: 0.65rem; padding: 2px 6px; border-radius: 4px; font-weight: 700; display: inline-block; vertical-align: middle; margin-left: 6px;'>DISP.</span>";
                    }
                    
                    // Other Positions
                    var outrasPos = val['posicoes'] ? val['posicoes'].slice(0,-1) : '';
                    if(outrasPos && outrasPos.trim() !== '' && outrasPos.trim() !== val['posicaoBaseJogador']){
                        tbl += "<br><span style='font-size:0.7rem; color:#64748b; font-weight: 500;'>Outras posições: " + outrasPos + "</span>";
                    }
                    
                    // Club & League
                    tbl += "<br><span class='sub-info' style='font-size: 0.72rem; color: #64748b; font-weight: 500;'>";
                    if(val['idClube'] != 0){
                        var escudoClubeTratado = (val['escudoClube'] || '').replace(/"/g, '&quot;');
                        tbl += "<a href='/ligas/teamstatus.php?team="+val['idClube']+"' style='color: #64748b !important; font-weight: 500 !important;'><img src=\"/images/escudos/"+escudoClubeTratado+"\" class='minithumb' loading='lazy' decoding='async'/>"+val['nomeClube']+"</a>";
                        if(isEmprestado && val['nomeClubeOrigem'] && val['nomeClubeOrigem'] !== val['nomeClube']){
                            tbl += " <span style='font-size: 0.7rem; color: #d97706; font-weight: 600;'>(Empréstimo de "+val['nomeClubeOrigem']+")</span>";
                        }
                        tbl += " | <a href='/ligas/leaguestatus.php?league="+val['idLiga']+"' style='color: #64748b !important; font-weight: 500 !important;'><img src='/images/bandeiras/"+val['bandeiraClube']+"' class='minithumb' id='ban"+val['paisClube']+"' loading='lazy' decoding='async'/>"+val['ligaClube']+"</a>";
                    } else {
                        tbl += "Sem Clube";
                    }
                    tbl += "</span>";

                    // Mentalidade & Falta Info
                    tbl += "<br><span class='sub-info-meta' style='font-size: 0.72rem; color: #475569; display: block; margin-top: 2px; font-weight: 500;'>Mentalidade: <span style='color:#0f172a;'>"+val['mentalidade']+"</span> | Falta: <span style='color:#0284c7;'>"+val['cobrancaFalta']+"</span></span>";
                    
                    tbl += "</td>";
                } else  if(tipoPagina.localeCompare('buscaTecnico') == 0){
                    tbl += "<td class='nopadding nomeJogador'>";
                    // Coach name
                    tbl += val['nomeJogador'];
                    
                    // Label
                    tbl += " <span class='posicao' style='display:inline-block !important;'>(Técnico)</span>";
                    
                    // Club & League
                    tbl += "<br><span class='sub-info' style='font-size: 0.72rem; color: #64748b; font-weight: 500;'>";
                    if(val['idClube'] != 0){
                        var escudoTecClubeTratado = (val['escudoClube'] || '').replace(/"/g, '&quot;');
                        tbl += "<a href='/ligas/teamstatus.php?team="+val['idClube']+"' style='color: #64748b !important; font-weight: 500 !important;'><img src=\"/images/escudos/"+escudoTecClubeTratado+"\" class='minithumb' loading='lazy' decoding='async'/>"+val['nomeClube']+"</a>";
                        tbl += " | <a href='/ligas/leaguestatus.php?league="+val['idLiga']+"' style='color: #64748b !important; font-weight: 500 !important;'><img src='/images/bandeiras/"+val['bandeiraClube']+"' class='minithumb' id='ban"+val['paisClube']+"' loading='lazy' decoding='async'/>"+val['ligaClube']+"</a>";
                    } else {
                        tbl += "Sem Clube";
                    }
                    tbl += "</span>";

                    // Mentalidade & Estilo Info
                    tbl += "<br><span class='sub-info-meta' style='font-size: 0.72rem; color: #475569; display: block; margin-top: 2px; font-weight: 500;'>Postura: <span style='color:#0f172a;'>"+val['mentalidade']+"</span> | Estilo: <span style='color:#0284c7;'>"+val['estilo']+"</span></span>";

                    tbl += "</td>";
                }
                tbl += "<td class='nopadding'>"+val['idadeJogador']+"</td>";
                if(val['nacionalidade'] != 0){
                tbl += "<td class='nopadding'><a href='/ligas/paisstatus.php?country="+val['nacionalidade']+"'><img src='/images/bandeiras/"+val['bandeira']+"' class='bandeira nomePais' id='ban"+val['nacionalidade']+"' loading='lazy' decoding='async'/></a>";
                } else {
                tbl += "<td>";
                }
                tbl += "</td>";
                tbl +=  "<td class='nopadding'>"+val['nivel']+"</td>";
                if(tipoPagina.localeCompare('busca') == 0){
                    tbl +=  "<td class='nopadding'>"+valor+"</td>";
                }
                tbl +=  "<td class='nopadding'>";

                var isDonoClubeAtual = (val['donoClubeAtual'] == 1 || val['donoClubeAtual'] === true);

                if(isEmprestado && !isDonoClubeAtual){
                    tbl += "<span title='Jogador emprestado ao "+val['nomeClube']+" - Apenas o clube atual pode negociar durante o empréstimo' class='inlineButton disabled' style='opacity: 0.45; cursor: not-allowed; display: inline-flex; align-items: center; justify-content: center;'><span class='material-symbols-outlined'>lock</span></span>";
                } else if((tipoPagina.localeCompare('busca') == 0 && !emTestes) || (tipoPagina.localeCompare('busca') == 0 && emTestes && val['donoJogador'] == 1) ){
                    var titleProposta = isEmprestado ? 'Fazer Proposta (Comprar em definitivo / Estender empréstimo)' : 'Fazer Proposta';
                    tbl += "<a id='pro"+val['idJogador']+"' title='"+titleProposta+"' class='clickable proposta'><span class='material-symbols-outlined inlineButton'>payments</span></a>";
                } else if((tipoPagina.localeCompare('buscaTecnico') == 0 && !emTestes) || (tipoPagina.localeCompare('buscaTecnico') == 0 && emTestes && val['donoJogador'] == 1)){
                    tbl += "<a id='pro"+val['idJogador']+"' title='Fazer Proposta' class='clickable propostaTecnico'><span class='material-symbols-outlined inlineButton'>payments</span></a>";
                }


                    if(val['donoJogador'] == 1) {
                        if(tipoPagina.localeCompare('busca') == 0){
                            tbl += "<a id='pro"+val['idJogador']+"' title='Convocar' class='clickable convocar'><span class='material-symbols-outlined inlineButton'>public</span></a>";
                        } else if(tipoPagina.localeCompare('buscaTecnico') == 0){
                            tbl += "<a id='pro"+val['idJogador']+"' title='Convocar' class='clickable convocarTecnico'><span class='material-symbols-outlined inlineButton'>public</span></a>";
                        }

                    }

                tbl += "</td>";

            tbl +=  "</tr>";
            }
        });

        tbl += '</tbody>';
    tbl += '</table>';

    //mostrar dados da tabela
    $(document).find('.tbl_user_data').html(tbl);
    addFilters();

    $(document).find('#'+highlighted).addClass('highlighted');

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
}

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

$(document).ready(function(){
    addFilters();
});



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

//console.log(localData);

if(prop == 'nivelJogador' || prop == "idadeJogador" || prop == "valor"){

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

});


$(document).on("click", '.convocar', function(event){
    let propId = $(this).prop("id");
    let jogId = parseInt(propId.replace(/\D/g,''));
	

    var arrayJogador = localData.find(jogador => jogador.idJogador == jogId);

    var nome = arrayJogador.nomeJogador;
    var sexoJogador = arrayJogador.sexoJogador;
    var idadeJogador = arrayJogador.idadeJogador;
    var nacionalidadeJogador = arrayJogador.nacionalidade;

    var counter = 0;
    var firstMatchSelected = false;
    $("#selecaoDestino option").each(function(){

        var isEligible = false;
        if($(this).attr("data-sexo") == sexoJogador && $(this).attr("data-pais") == nacionalidadeJogador && $(this).val() !== 'erro'){
            if($(this).attr("data-status") == 1){
                isEligible = true;
            } else if($(this).attr("data-status") == 2 && idadeJogador <= 21 ){
                isEligible = true;
            } else if($(this).attr("data-status") == 3 && idadeJogador <= 20 ){
                isEligible = true;
            } else if($(this).attr("data-status") == 4 && idadeJogador <= 18 ){
                isEligible = true;
            }
        }

        if(isEligible){
            $(this).show();
            counter = counter + 1;
            if(!firstMatchSelected){
                $(this).prop('selected', true);
                firstMatchSelected = true;
            } else {
                $(this).prop('selected', false);
            }
        } else {
            $(this).hide();
            $(this).prop('selected', false);
        }

    });

    if(counter == 0){
        $("#errorbox").html("<div class='alert alert-danger'>Não há seleções disponíveis para esse(a) jogador(a)!</div>");
    } else {
        $('#nomeJogadorConvoca').val(nome);
        $("#idJogadorConvoca").val(jogId);
        $("#idadeJogadorConvoca").val(idadeJogador);
        $("#nacionalidadeJogadorConvoca").val(nacionalidadeJogador);

        $('#modalConvocacao').show();
    }

});

$(document).on("click", '.convocarTecnico', function(event){
    let propId = $(this).prop("id");
    let jogId = parseInt(propId.replace(/\D/g,''));

    var arrayJogador = localData.find(jogador => jogador.idJogador == jogId);

    var nome = arrayJogador.nomeJogador;
    var nacionalidadeJogador = arrayJogador.nacionalidade;

    var counter = 0;
    var firstMatchSelected = false;
    $("#selecaoDestino option").each(function(){

        if($(this).attr("data-pais") == nacionalidadeJogador && $(this).val() !== 'erro'){
            $(this).show();
            if(!firstMatchSelected){
                $(this).prop('selected', true);
                firstMatchSelected = true;
            } else {
                $(this).prop('selected', false);
            }
            counter = counter + 1;
        } else {
            $(this).hide();
            $(this).prop('selected', false);
        }

    });

    if(counter == 0){
        window.scrollTo(0, 0);
        $("#errorbox").html("<div class='alert alert-danger'>Não há seleções disponíveis para esse(a) técnico(a)!</div>");
    } else {
        $('#nomeJogadorConvoca').val(nome);
        $("#idJogadorConvoca").val(jogId);
        $("#nacionalidadeJogadorConvoca").val(nacionalidadeJogador);

        $('#modalConvocacao').show();
    }

});


$(document).on("click", '.proposta', function(event) {

    let propId = $(this).prop("id");
    let jogId = parseInt(propId.replace(/\D/g,''));

	var arrayJogador = localData.find( jogador => jogador.idJogador == jogId );

	//console.log(localData);

var nome = arrayJogador.nomeJogador;
var valorInicial = arrayJogador.valor;
var clube = arrayJogador.idClube;
var sorvete = $("#maquinaSorvete").html();
var sexoJogador = arrayJogador.sexoJogador;
var idDonoVinculado = arrayJogador.idDonoVinculado;

if (idDonoVinculado != 0 && idDonoVinculado != null) {
    $('#tipoTransacao option[value="3"]').show();
    $('#tipoTransacao option[value="2"]').hide();
    if ($('#tipoTransacao').val() == '2') {
        $('#tipoTransacao').val('0');
        $('#tipoTransacao').trigger('change');
    }

    $("#clubeDestinoTransf option").each(function(){
        if($(this).val() == clube){
            $(this).show();
            $(this).removeAttr("disabled");
            $(this).prop("selected", true);
        } else {
            $(this).attr("disabled", "disabled");
            $(this).hide();
        }
    });
} else {
    $('#tipoTransacao option[value="3"]').hide();
    $('#tipoTransacao option[value="2"]').show();
    if ($('#tipoTransacao').val() == '3') {
        $('#tipoTransacao').val('0');
        $('#tipoTransacao').trigger('change');
    }

    $("#clubeDestinoTransf option").each(function(){
        if($(this).attr("data-sexo") == sexoJogador){
            if($(this).val() == clube){
                $(this).prop("disabled", true);
                $(this).hide();
            } else {
                $(this).show();
                $(this).prop("disabled", false);
            }
        } else {
            $(this).attr("disabled", "disabled");
            $(this).hide();
        }
    });
}

if(clube != 0){
    $('#valorJogadorTransf').val(valorInicial);
} else {
    $('#valorJogadorTransf').val(0);
}

// Limpa qualquer selecao anterior e forca o trigger para renderizar correto o Selectmenu, caso use o jQuery UI
var idDonoVinculadoNum = idDonoVinculado == null ? 0 : idDonoVinculado;
$("#isLoanedTransf").val((idDonoVinculadoNum != 0) ? 1 : 0);

$('#nomeJogadorTransf').val(nome);
$("#idJogadorTransf").val(jogId);
$("#clubeOrigemTransf").val(clube);
$('#sorvete').val(sorvete);
$('#modalProposta').appendTo('body').css('display', 'flex').show().scrollTop(0);
});

$(document).on("click", '.propostaTecnico', function(event) {

    let propId = $(this).prop("id");
    let jogId = parseInt(propId.replace(/\D/g,''));


var arrayJogador = localData.find(jogador => jogador.idJogador == jogId);

var nome = arrayJogador.nomeJogador;
var clube = arrayJogador.idClube;
var sorvete = $("#maquinaSorvete").html();
var sexoJogador = arrayJogador.sexoJogador;

$("#clubeDestinoTecnico option").each(function(){


        if($(this).val() == clube){
          $(this).attr("disabled", "disabled");
            $(this).hide();
        } else {
            $(this).show();
            $(this).removeAttr("disabled");
        }


});

$('#nomeTecnicoTransf').val(nome);
$("#idTecnicoTransf").val(jogId);
$("#clubeOrigemTecnico").val(clube);
$('#sorveteTec').val(sorvete);
$('#modalPropostaTecnico').appendTo('body').css('display', 'flex').show().scrollTop(0);
});

$("#formPropostaTecnico").submit(function(event){

    var clubeOrigem = $('input[name=clubeOrigemTecnico]').val();
    var clubeDestino = $('select[name=clubeDestinoTecnico]').val();
    var formData = {
        'idTecnico' : $('input[name=idTecnicoTransf]').val(),
        'clubeOrigem' : clubeOrigem,
        'clubeDestino' : clubeDestino,
        'sorveteTec' : $('input[name=sorveteTec]').val(),
        'mensagem' : $('#mensagemTecnicoTransf').val()
    };

    if(clubeOrigem == clubeDestino){
        $('#errorbox').html("<div class='alert alert-danger'>O técnico não pode ir para seu time atual!</div>");
    }

    //console.log(formData);

     $.ajax({
            type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
            url         : '/ligas/fazer_proposta_tecnico.php', // the url where we want to POST
            data        : formData, // our data object
            dataType    : 'json', // what type of data do we expect back from the server
                        encode          : true
        })

                    .done(function(data) {

// log data to the console so we can see
//console.log(data);
window.scrollTo(0, 0);

if (! data.success) {
    $('#modalPropostaTecnico').hide();
     $('#errorbox').append('<div class="alert alert-danger">Não foi possível realizar o pedido, '+data.error+'</div>');


} else {

$('#modalPropostaTecnico').hide();
     $('#errorbox').append("<div class='alert alert-success'>O pedido foi realizado com sucesso!</div>");

}

// here we will handle errors and validation messages
}).fail(function(jqXHR, textStatus, errorThrown ){
    // console.log("Erro");
    // console.log(jqXHR);
    // console.log(textStatus);
    // console.log(errorThrown);
});


    event.preventDefault();
});


$("#formProposta").submit(function(event){

    event.preventDefault();

    var clubeOrigem = $('input[name=clubeOrigemTransf]').val();
    var clubeDestino = $('select[name=clubeDestinoTransf]').val();
    var formData = {
        'idJogador' : $('input[name=idJogadorTransf]').val(),
        'clubeOrigem' : clubeOrigem,
        'clubeDestino' : clubeDestino,
        'valor' : $('input[name=valorJogadorTransf]').val(),
        'sorvete' : $('input[name=sorvete]').val(),
        'tipoTransacao' : $('#tipoTransacao').val(),
        'fimContrato' : $('#fimContrato').val(),
        'mensagem' : $('#mensagemTransf').val()
    };

    //console.log(formData);
    
    var isLoaned = $('#isLoanedTransf').val() == 1;

    if(clubeOrigem == clubeDestino && !isLoaned){
        $('#errorbox').html("<div class='alert alert-danger'>O jogador não pode ir para seu time atual!</div>");

    } else {
        $.ajax({
            type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
            url         : '/jogadores/fazer_proposta.php', // the url where we want to POST
            data        : formData, // our data object
            dataType    : 'json', // what type of data do we expect back from the server
                        encode          : true
        })

                    .done(function(data) {

// log data to the console so we can see
//console.log(data);
window.scrollTo(0, 0);

if (! data.success) {
    $('#modalProposta').hide();
     $('#errorbox').html('<div class="alert alert-danger">Não foi possível realizar o pedido, '+data.error+'</div>');


} else {

$('#modalProposta').hide();
     $('#errorbox').html("<div class='alert alert-success'>O pedido foi realizado com sucesso!</div>");

}

// here we will handle errors and validation messages
}).fail(function(jqXHR, textStatus, errorThrown ){
    // console.log("Erro");
    //console.log(jqXHR);
    //console.log(textStatus);
    //console.log(errorThrown);
});
    }

});


$("#formConvocacao").submit(function(event){

    event.preventDefault();

    var selecaoDestino = $('select[name=selecaoDestino]').val();
    var idJogador = $('input[name=idJogadorConvoca]').val();
    var tipoContrato = $('option:selected', $('select[name=selecaoDestino]')).attr('data-status');
    var formData = {
        'selecaoDestino' : selecaoDestino,
        'idJogador' : idJogador,
        'tipoContrato' : tipoContrato
    };

    //console.log(formData);

    if(tipoPagina.localeCompare('busca') == 0){
        var url = '/jogadores/convocar.php';
    } else if(tipoPagina.localeCompare('buscaTecnico') == 0){
        var url = '/ligas/convocar_tecnico.php';
    }

        $.ajax({
            type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
            url         : url, // the url where we want to POST
            data        : formData, // our data object
            dataType    : 'json', // what type of data do we expect back from the server
                        encode          : true
        })
        .done(function(data) {
            window.scrollTo(0, 0);

            if (!data.success) {
                $('#modalConvocacao').hide();
                $('#errorbox').html('<div class="alert alert-danger">Não foi possível fazer a convocação, '+data.error+'</div>');
            } else {
                $('#modalConvocacao').hide();
                $('#errorbox').html("<div class='alert alert-success'>Convocação realizada com sucesso!</div>");
            }
        })
        .fail(function(jqXHR, textStatus, errorThrown) {
            window.scrollTo(0, 0);
            $('#modalConvocacao').hide();
            $('#errorbox').html('<div class="alert alert-danger">Erro de comunicação com o servidor.</div>');
            // console.error("AJAX Error: ", textStatus, errorThrown, jqXHR.responseText);
        });






});

});
</script>   

<?php

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
