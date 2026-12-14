<?php

include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/federacoes.php");

$database = new Database();
$db = $database->getConnection();

$federacao = new Federacao($db);

$fedParam = isset($_GET['fed']) ? trim((string)$_GET['fed']) : '';
$idFed = ($fedParam !== '') ? substr($fedParam, -1, 1) : null;
if ($idFed !== null && is_numeric($idFed)) {
    $idstmt = $federacao->selFederacao($idFed);
    $idrow = $idstmt->fetch(PDO::FETCH_ASSOC);
    if ($idrow && isset($idrow["nome"])) {
        $nomeFed = $idrow["nome"];
    } else {
        $idFed = null;
        $nomeFed = "Todas as Federações";
    }
} else {
    $idFed = null;
    $nomeFed = "Todas as Federações";
}

ini_set( 'display_errors', true );
error_reporting( E_ALL );
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Ligas - ". $nomeFed;
$css_filename = "home_redesign";
$aux_css = "ligas_redesign";
$css_login = 'login';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

?>


<main class="propostas-container" style="padding-top: 80px; padding-bottom: 60px;">
<div class="propostas-card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem; border-bottom: 1px solid rgba(0,0,0,0.06); padding-bottom: 1rem; width: 100%;">
        <h2 class="propostas-title" style="margin: 0; font-family: 'Outfit', sans-serif; font-size: 1.6rem; color: #1e293b;">🏆 Quadro de ligas - <?php echo $nomeFed?></h2>
    </div>

<?php

// page given in URL parameter, default page is one
$page = (isset($_GET['page']) && is_numeric($_GET['page']) && (int)$_GET['page'] > 0) ? (int)$_GET['page'] : 1;

// set number of records per page
$records_per_page = 18;

// calculate for the query LIMIT clause
$from_record_num = ($records_per_page * $page) - $records_per_page;

//estabelecer conexão com banco de dados
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");

$database = new Database();
$db = $database->getConnection();

$usuario = new Usuario($db);
$time = new Time($db);
$pais = new Pais($db);
$liga = new Liga($db);

// query caixa de seleção países desse dono
$stmtPais = $pais->read();
$listaPaises = array();
while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
    extract($row_pais);
    $addArray = array($id, $nome);
    $listaPaises[] = $addArray;
}

//queries de ligas e estadios

//query de ligas
$stmt = $liga->readAll($from_record_num, $records_per_page, null, $idFed);

$num = $stmt->rowCount();

// the page where this paging is used
$page_url = ($fedParam !== '') ? "geral.php?fed=" . urlencode($fedParam) . "&" : "geral.php?";

    // count all products in the database to calculate total pages
    $total_rows = $liga->countAll(null, $idFed);


    // paging buttons here
    echo "<div style='clear:both;'></div>";
    include_once($_SERVER['DOCUMENT_ROOT']."/elements/paging.php");



// display the products if there are any
if($num>0){

    echo "<table id='tabelaPrincipal' class='table'>";
    echo "<thead>";
        echo "<tr>";
           // echo "<th>Id</th>";
            echo "<th>Liga</th>";
            echo "<th>Logo</th>";
            echo "<th>Tier</th>";
            echo "<th>Idade Máx.</th>";
            echo "<th class='wide'>País</th>";

        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";


        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){

            extract($row);

            $logo = ($logo == "0" ? "0.png" : $logo);
            if($sexo == 0){
                $genderCode = "M";
                $genderClass = "genderMas";
            } else {
                $genderCode = "F";
                $genderClass = "genderFem";
            }

            $limiteIdadeDisplay = (!empty($limite_idade) && intval($limite_idade) > 0) ? $limite_idade : '-';

            echo "<tr id='".$id."'>";
                //echo "<td><span id=".$id.">{$id}</span></td>";
                echo "<td><a class='nomeEditavel' href='leaguestatus.php?league=".$id."' id='nom".$id."'>{$nome}<span class=' {$genderClass} genderSign'>{$genderCode}</span></a></td>";
                echo "<td><img src='/images/ligas/{$logo}' width='auto' height='35px'></td>";
                echo "<td><span class='nomeEditavel' id='tie".$id."'>{$tier}</span></td>";
                echo "<td><span class='idade-badge' id='ida".$id."'>{$limiteIdadeDisplay}</span></td>";
                if($idPais != 0){
                    echo "<td class='wide'><img src='/images/bandeiras/{$bandeiraPais}' class='bandeira nomePais' id='ban".$id."'>  <span class='nomePais' id='pai".$id."'>{$siglaPais}</span>";
                } else {
                    echo "<td>";
                }
                echo " <select class='comboPais editavel ' id='{$idPais}' hidden>'  ";
                    echo "<option>Selecione país...</option>";
                    for($i = 0; $i < count($listaPaises);$i++){
                        echo "<option value='{$listaPaises[$i][0]}'>{$listaPaises[$i][1]}</option>";
                    }
                    echo "</select>";
                    echo "</td>";

                 echo "</tr>";

            }

    echo "</tbody>";
    echo "</table>";

}

// tell the user there are no products
else{
    echo "<div class='alert alert-info'>Não há ligas</div>";
}

echo('</div>');
echo('</main>');

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
