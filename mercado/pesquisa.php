<?php  
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
ini_set('memory_limit', '512M');
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

$tipoBusca = $_POST['tipoBusca'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($tipoBusca !== 'busca' && $tipoBusca !== 'buscaTecnico')) {
    http_response_code(400);
    echo json_encode([]);
    exit;
}

$niveis = explode(" - ", (string)($_POST['niveis'] ?? ''));
if (count($niveis) < 2) {
    http_response_code(400);
    echo json_encode([]);
    exit;
}
$nivelMin = $niveis[0];
$nivelMax = $niveis[1];

if ($tipoBusca === "busca") {
    $idades = explode(" - ", (string)($_POST['idades'] ?? ''));
    $valores = explode(" - ", (string)($_POST['valores'] ?? ''));
    if (count($idades) < 2 || count($valores) < 2) {
        http_response_code(400);
        echo json_encode([]);
        exit;
    }

    $idadeMin = $idades[0];
    $idadeMax = $idades[1];
    $valorMin = (int)preg_replace('/[^0-9]/', '', $valores[0]) * 1000;
    $valorMax = (int)preg_replace('/[^0-9]/', '', $valores[1]) * 1000;
    if($valorMax == 50000000){
        $valorMax = 99999999999;
    }
    $cobrancaFalta = (isset($_POST['cfalta'])) ? 1 : null;
    $disponivel = (isset($_POST['disponivel'])) ? 1 : null;
    $seletorPosicoes = (isset($_POST['contemtodos'])) ? 1 : null;

    $stringPosicoes = '';

    for($i = 1;$i < 16;$i++){
        if(isset($_POST[$i])){
            $stringPosicoes .= "1";
        } else {
            $stringPosicoes .= "0";
        }
    }   
} else if ($tipoBusca === "buscaTecnico") {
    $estilo = (isset($_POST['estilo']) && $_POST['estilo'] != 0) ? $_POST['estilo'] : null; 
}

    $semclube = (isset($_POST['semclube'])) ? 1 : null;
    $nomeJogador = (string)($_POST['nomejogador'] ?? '');
    $nome = ($nomeJogador !== '') ? $nomeJogador : null;
    $nacionalidade = (isset($_POST['nacionalidade']) && $_POST['nacionalidade'] != 0) ? $_POST['nacionalidade'] : null;
    $liga = (isset($_POST['liga']) && $_POST['liga'] != 0) ? $_POST['liga'] : null;
    $mentalidade = (isset($_POST['mentalidade']) && $_POST['mentalidade'] != 0) ? $_POST['mentalidade'] : null;
    $sexo = (isset($_POST['sexo'])) ? 1 : 0;
    $apenasConfusa = (isset($_POST['apenasConfusa'])) ? 1 : null;

    include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");

    if ($tipoBusca === "busca") {
        include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
    } else if ($tipoBusca === "buscaTecnico") {
        include_once($_SERVER['DOCUMENT_ROOT']."/objetos/tecnico.php");
    }

    $database = new Database();
    $db = $database->getConnection();

    if(isset($_SESSION['user_id'])){
        $usuarioLogado = $_SESSION['user_id'];
    } else {
        $usuarioLogado = -1;
    }

    $stmt = null;

    if ($tipoBusca === "busca") {
        $jogador = new Jogador($db); 
        $stmt = $jogador->pesquisaAvancada($nivelMin, $nivelMax, $idadeMin, $idadeMax, $cobrancaFalta, $disponivel, $nome, $nacionalidade, $mentalidade, $stringPosicoes, $seletorPosicoes, $semclube, $valorMin, $valorMax, $sexo, $apenasConfusa, $usuarioLogado, $liga);
    } else if ($tipoBusca === "buscaTecnico") {
        $tecnico = new Tecnico($db); 
        $stmt = $tecnico->pesquisaAvancada($nivelMin, $nivelMax, $nome, $nacionalidade, $mentalidade, $estilo, $semclube, $sexo, $apenasConfusa, $usuarioLogado, $liga);
    }
    
    $return_arr = ($stmt instanceof PDOStatement) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
    // Encoding array in JSON format
    echo json_encode($return_arr);
 ?>