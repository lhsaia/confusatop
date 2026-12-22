<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

// include database and object files
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/lib/image_helper.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/arbitros.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/estadio.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/clima.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");
include_once($_SERVER['DOCUMENT_ROOT']."/config/sqliteDatabase.php");
require_once($_SERVER['DOCUMENT_ROOT']."/competicoes/formato_helper.php");

// get database connection
$database = new Database();
$db = $database->getConnection();

// pass connection to objects
$pais = new Pais($db);
$usuario = new Usuario($db);
$competicao = new Competicao_clube($db);
$arbitro_read = new TrioArbitragem($db);
$estadio_read = new Estadio($db);
$clima_read = new Clima($db);
$liga_read = new Liga($db);

if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] != true){
    header("Location: /index.php");
    exit;
}

if($_SESSION['emTestes'] ?? false){
    $_SESSION['flash_msg'] = "<div class='alert alert-warning' style='background: rgba(251, 191, 36, 0.15); color: #d97706; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-weight: 500;'>Usuários em período de testes não possuem permissão para criar competições.</div>";
    header("Location: /competicoes/index.php");
    exit;
}

$error_msg = '';
$alert_html = '';

$fromLigaId = 0;
if (isset($_POST['from_liga']) && is_numeric($_POST['from_liga'])) {
    $fromLigaId = intval($_POST['from_liga']);
} elseif (isset($_GET['from_liga']) && is_numeric($_GET['from_liga'])) {
    $fromLigaId = intval($_GET['from_liga']);
}
if ($fromLigaId < 0) {
    $fromLigaId = 0;
}

$leagueInfo = null;
$leagueTeams = [];
$leagueModeValid = false;
$league_load_error = '';
$leagueValidation = ['valid' => [], 'invalid' => [], 'errorsByClubId' => []];

if ($fromLigaId > 0) {
    $leagueInfo = $liga_read->readInfo($fromLigaId);

    $idPaisLiga = intval($leagueInfo['idPais'] ?? 0);
    if (!$leagueInfo || empty($leagueInfo['nome']) || $idPaisLiga <= 0) {
        $league_load_error = "Liga não encontrada ou sem país vinculado.";
    } else {
        $stCheckPaisLiga = $db->prepare("SELECT federacao, dono FROM paises WHERE id = ? LIMIT 1");
        $stCheckPaisLiga->execute([$idPaisLiga]);
        $rPaisLiga = $stCheckPaisLiga->fetch(PDO::FETCH_ASSOC);
        $donoPaisLiga = intval($rPaisLiga['dono'] ?? 0);
        $isLeagueOwnerOrAdmin = (
            ($donoPaisLiga > 0 && isset($_SESSION['user_id']) && intval($_SESSION['user_id']) === $donoPaisLiga) ||
            (!empty($_SESSION['admin_status']) && intval($_SESSION['admin_status']) === 1)
        );
        if (!$rPaisLiga || empty($rPaisLiga['federacao']) || $donoPaisLiga === 0 || !in_array(intval($rPaisLiga['federacao']), [1, 2, 3, 4], true)) {
            $league_load_error = "Apenas ligas de países membros oficiais da CONFUSA podem gerar competições automaticamente.";
        } elseif (!$isLeagueOwnerOrAdmin) {
            $league_load_error = "Você não tem permissão para montar um campeonato a partir de uma liga pertencente a outro usuário.";
        } else {
            $stLeagueTeams = $db->prepare("SELECT ID, Nome, Escudo, Pais FROM clube WHERE liga = ? ORDER BY Nome ASC");
            $stLeagueTeams->execute([$fromLigaId]);
            $leagueTeams = $stLeagueTeams->fetchAll(PDO::FETCH_ASSOC);

            if (count($leagueTeams) < 2 || count($leagueTeams) > 128) {
                $league_load_error = "A liga precisa ter entre 2 e 128 times cadastrados para montar um campeonato (atual: " . count($leagueTeams) . ").";
            } else {
                $leagueModeValid = true;
                $leagueValidation = $competicao->validarIntegridadeTimesPortal($leagueTeams);
            }
        }
    }
}

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true && !($_SESSION['emTestes'] ?? false)){
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['criar'])){
        if ($fromLigaId > 0 && !$leagueModeValid) {
            $error_msg .= $league_load_error . "<br>";
        } elseif ($fromLigaId > 0 && $leagueModeValid) {
            $formatoLigaPreCheck = isset($_POST['formato_liga']) ? intval($_POST['formato_liga']) : 2;
            $numTimesLigaPre = count($leagueTeams);
            if ($formatoLigaPreCheck === 3 && ($numTimesLigaPre < 8 || $numTimesLigaPre % 4 !== 0)) {
                $error_msg .= "O formato Conferências + Playoffs exige número de times múltiplo de 4 e mínimo de 8 (a liga possui {$numTimesLigaPre}).<br>";
            } elseif ($formatoLigaPreCheck === 4 && ($numTimesLigaPre < 4 || $numTimesLigaPre % 2 !== 0)) {
                $error_msg .= "O formato Pontos Corridos com Split exige número par de times e mínimo de 4 (a liga possui {$numTimesLigaPre}).<br>";
            }
        }
        if(isset($_POST['nome']) && isset($_POST['ano']) ){
            $competicao->nome = $_POST['nome'];
            $competicao->ano = $_POST['ano'];
            $tipo_comp = isset($_POST['tipo']) ? intval($_POST['tipo']) : 0;
            $competicao->tipo = $tipo_comp;
            $competicao->genero = $_POST['genero'];
            $competicao->dono = $_SESSION['user_id'];
            $competicao->id_liga = null;
            
            if($tipo_comp == 1){
                // Competição Nacional: vinculada a um país obrigatório, que também é a sede
                $pais_nacional_id = isset($_POST['pais_nacional']) ? intval($_POST['pais_nacional']) : 0;
                if($pais_nacional_id <= 0){
                    $error_msg .= "Para competições nacionais, selecione o país da competição.<br>";
                }
                $competicao->sede = $pais_nacional_id;
                
                // Buscar federação do país no banco de dados
                $stPaisFed = $db->prepare("SELECT federacao FROM paises WHERE id = ? LIMIT 1");
                $stPaisFed->execute([$pais_nacional_id]);
                $rPaisFed = $stPaisFed->fetch(PDO::FETCH_ASSOC);
                $competicao->federacao = ($rPaisFed && !empty($rPaisFed['federacao'])) ? intval($rPaisFed['federacao']) : 0;

                if ($fromLigaId > 0 && $leagueModeValid) {
                    $competicao->id_liga = $fromLigaId;
                } elseif (!empty($_POST['id_liga']) && intval($_POST['id_liga']) > 0) {
                    $selectedLigaId = intval($_POST['id_liga']);
                    $stValLiga = $db->prepare("SELECT l.id, l.Pais, p.dono FROM liga l LEFT JOIN paises p ON p.id = l.Pais WHERE l.id = ? LIMIT 1");
                    $stValLiga->execute([$selectedLigaId]);
                    $rowValLiga = $stValLiga->fetch(PDO::FETCH_ASSOC);
                    $isAdminUser = (!empty($_SESSION['admin_status']) && intval($_SESSION['admin_status']) === 1) || !empty($_SESSION['impersonated']);
                    if (!$rowValLiga || intval($rowValLiga['Pais'] ?? 0) !== $pais_nacional_id) {
                        $error_msg .= "A liga selecionada não pertence ao país escolhido.<br>";
                    } elseif (!$isAdminUser && intval($rowValLiga['dono'] ?? 0) !== intval($_SESSION['user_id'] ?? 0)) {
                        $error_msg .= "Você não tem permissão para vincular esta competição à liga selecionada.<br>";
                    } else {
                        $competicao->id_liga = $selectedLigaId;
                    }
                }
            } else {
                // Competição Internacional
                $competicao->federacao = isset($_POST['federacao']) ? intval($_POST['federacao']) : 0;
                $competicao->sede = isset($_POST['sede']) ? intval($_POST['sede']) : 0;
                if ($fromLigaId > 0 && $leagueModeValid) {
                    $competicao->id_liga = $fromLigaId;
                }
            }
            
            $listaArbitros = array();
            if ($tipo_comp == 1) {
                if ($competicao->sede > 0) {
                    $stmt = $arbitro_read->read(0, 0, $competicao->sede);
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                        extract($row);
                        $addArray = array($id, $nomeArbitro, $nomeAuxiliarUm, $nomeAuxiliarDois, $estilo, $siglaPais);
                        $listaArbitros[] = $addArray;
                    }
                }
            } else {
                if($competicao->federacao != 0){
                    $nivelCompeticao = 1;
                } else {
                    $nivelCompeticao = 1; // CONFUSA inclui todos os arbitros
                }
                
                $stmt = $arbitro_read->read($nivelCompeticao, $competicao->federacao);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    extract($row);
                    $addArray = array($id, $nomeArbitro, $nomeAuxiliarUm, $nomeAuxiliarDois, $estilo, $siglaPais);
                    $listaArbitros[] = $addArray;
                }
            }
            
            if($competicao->sede != 0){
                $stmt = $clima_read->exportacao($competicao->sede);
                $listaClimas = array();
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    extract($row);
                    $addArray = array($idClima, $nomeClima, $TempVerao, $EstiloVerao, $TempOutono, $EstiloOutono, $TempInverno, $EstiloInverno, $TempPrimavera, $EstiloPrimavera, $Hemisferio);
                    $listaClimas[] = $addArray;
                }
                
                $stmt = $estadio_read->exportacao($competicao->sede);
                $listaEstadios = array();
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    extract($row);
                    $addArray = array($ID, $Nome, $Capacidade, $Clima, $Altitude, $Caldeirao);
                    $listaEstadios[] = $addArray;
                }
            }
            
            if(isset($_FILES['logo']) && !empty($_FILES['logo']['tmp_name']) && (file_exists($_FILES['logo']['tmp_name']) || is_uploaded_file($_FILES['logo']['tmp_name']))){
                $fileName = $_FILES['logo']['name'];
                $fileExplode = explode(".",$fileName);
                $fileBase = preg_replace("/[^a-zA-Z0-9]/", "", $fileExplode[0]) ?: "competicao";
                $fileName = strtolower($fileBase) . mt_rand(1,10000).".webp";
                $fileSize = $_FILES['logo']['size'];
                $filePath = $_FILES['logo']['tmp_name'];
                $upload_dir = "/images/competicoes/";

                if($fileSize <= 5000000){
                    $upload_path = $_SERVER['DOCUMENT_ROOT'] .$upload_dir .$_SESSION['user_id'] ."-" . $fileName;
                    if(processAndSaveWebPImage($filePath, $upload_path, 300, 90)){
                        $localizacao_foto = $_SESSION['user_id'] ."-" .$fileName;
                        $competicao->logo = $localizacao_foto;
                    } else {
                        $error_msg .= "Não foi possível processar o logo da competição em WebP.";
                    }
                } else {
                    $error_msg .= "Arquivo de imagem do logo deve ser menor que 5MB.";
                }
            } elseif ($fromLigaId > 0 && $leagueModeValid && !empty($leagueInfo['logo']) && $leagueInfo['logo'] !== '0.png') {
                $srcLogo = $_SERVER['DOCUMENT_ROOT'] . "/images/ligas/" . basename((string)$leagueInfo['logo']);
                if (file_exists($srcLogo)) {
                    $ext = strtolower(pathinfo($srcLogo, PATHINFO_EXTENSION)) ?: 'webp';
                    $destFileName = $_SESSION['user_id'] . "-liga" . $fromLigaId . "-" . mt_rand(1, 10000) . "." . $ext;
                    $destLogo = $_SERVER['DOCUMENT_ROOT'] . "/images/competicoes/" . $destFileName;
                    if (@copy($srcLogo, $destLogo)) {
                        $competicao->logo = $destFileName;
                    }
                }
            }

            if(isset($_FILES['trofeu']) && !empty($_FILES['trofeu']['tmp_name']) && (file_exists($_FILES['trofeu']['tmp_name']) || is_uploaded_file($_FILES['trofeu']['tmp_name']))){
                $trofeuName = $_FILES['trofeu']['name'];
                $trofeuExplode = explode(".", $trofeuName);
                $trofeuBase = preg_replace("/[^a-zA-Z0-9]/", "", $trofeuExplode[0]) ?: "competicao_trofeu";
                $trofeuFileName = "comp-" . strtolower($trofeuBase) . mt_rand(1,10000).".webp";
                $trofeuSize = $_FILES['trofeu']['size'];
                $trofeuFilePath = $_FILES['trofeu']['tmp_name'];
                $upload_trofeu_dir = "/images/trofeus/";

                if($trofeuSize <= 5000000){
                    $upload_trofeu_path = $_SERVER['DOCUMENT_ROOT'] . $upload_trofeu_dir . $_SESSION['user_id'] . "-" . $trofeuFileName;
                    if(processAndSaveWebPImage($trofeuFilePath, $upload_trofeu_path, 400, 90)){
                        $competicao->trofeu = $_SESSION['user_id'] . "-" . $trofeuFileName;
                    } else {
                        $error_msg .= "Não foi possível processar o troféu da competição em WebP. ";
                    }
                } else {
                    $error_msg .= "Arquivo de imagem do troféu deve ser menor que 5MB. ";
                }
            } elseif ($fromLigaId > 0 && $leagueModeValid && !empty($leagueInfo['trofeu'])) {
                $srcTrofeu = $_SERVER['DOCUMENT_ROOT'] . "/images/trofeus/" . basename((string)$leagueInfo['trofeu']);
                if (file_exists($srcTrofeu)) {
                    $ext = strtolower(pathinfo($srcTrofeu, PATHINFO_EXTENSION)) ?: 'webp';
                    $destTrofeuName = $_SESSION['user_id'] . "-comp-liga" . $fromLigaId . "-" . mt_rand(1, 10000) . "." . $ext;
                    $destTrofeu = $_SERVER['DOCUMENT_ROOT'] . "/images/trofeus/" . $destTrofeuName;
                    if (@copy($srcTrofeu, $destTrofeu)) {
                        $competicao->trofeu = $destTrofeuName;
                    }
                }
            }

            if($error_msg == ''){
                if($competicao->inserir(true)){
                    $sqlite = new SQLiteDatabase();
                    $comp_id = $db->lastInsertId();
                    $sqlite->fileName = $_SERVER['DOCUMENT_ROOT'] . "/competicoes/databases/".$comp_id."-database.db3";
                    $ldb= $sqlite->getConnection();
                    $sqlite->prepareTables();
                    $sqlite->initialMainValues();
                    $sqlite->competitionParameters();
                    
                    $competicao->inserirOpcoes($comp_id);

                    $arbitro = new TrioArbitragem($ldb);
                    foreach($listaArbitros as $novoArbitro){
                        $arbitro->id = $novoArbitro[0];
                        $arbitro->nomeArbitro = $novoArbitro[1] . " [" .$novoArbitro[5] ."]";
                        $arbitro->nomeAuxiliarUm = $novoArbitro[2]. " [" .$novoArbitro[5] ."]";
                        $arbitro->nomeAuxiliarDois = $novoArbitro[3]. " [" .$novoArbitro[5] ."]";
                        $arbitro->estilo = $novoArbitro[4];
                        $arbitro->createSqlite();
                    }
                    
                    if($competicao->sede != 0){
                        $clima = new Clima($ldb);
                        foreach($listaClimas as $novoClima){
                            $clima->id = $novoClima[0];
                            $clima->nome = $novoClima[1];
                            $clima->tempVerao = $novoClima[2];
                            $clima->estiloVerao = $novoClima[3];
                            $clima->tempOutono=$novoClima[4];
                            $clima->estiloOutono=$novoClima[5];
                            $clima->tempInverno=$novoClima[6];
                            $clima->estiloInverno=$novoClima[7];
                            $clima->tempPrimavera=$novoClima[8];
                            $clima->estiloPrimavera=$novoClima[9];
                            $clima->hemisferio=$novoClima[10];
                            $clima->createSqlite();
                        }
                        
                        $estadio = new Estadio($ldb);
                        foreach($listaEstadios as $novoEstadio){
                            $estadio->id = $novoEstadio[0];
                            $estadio->nome = $novoEstadio[1];
                            $estadio->capacidade = $novoEstadio[2];
                            $estadio->clima = $novoEstadio[3];
                            $estadio->altitude = $novoEstadio[4];
                            $estadio->caldeirao = $novoEstadio[5];
                            $estadio->createSqlite();
                        }
                    }
                    
                    if ($fromLigaId > 0 && $leagueModeValid) {
                        $formatoLiga = isset($_POST['formato_liga']) ? intval($_POST['formato_liga']) : 2;
                        if (!in_array($formatoLiga, [0, 1, 2, 3, 4], true)) {
                            $formatoLiga = 2;
                        }
                        $turnosLiga = isset($_POST['turnos_liga']) ? intval($_POST['turnos_liga']) : 2;
                        if ($turnosLiga < 1) $turnosLiga = 1;
                        if ($turnosLiga > 4) $turnosLiga = 4;

                        $numTimesLiga = count($leagueTeams);
                        $numGrupos = 4;
                        $timesPorGrupo = 4;
                        $tipoPrelimLiga = 1;
                        $finalUnicaLiga = 0;
                        $configFormatoJsonLiga = null;

                        if ($formatoLiga === 0 && ($numGrupos * $timesPorGrupo > $numTimesLiga)) {
                            if ($numTimesLiga >= 4) {
                                $numGrupos = 2;
                                $timesPorGrupo = max(2, (int)floor($numTimesLiga / 2));
                            } else {
                                $numGrupos = 1;
                                $timesPorGrupo = $numTimesLiga;
                            }
                        } elseif ($formatoLiga === 3) {
                            $finalUnicaLiga = 1;
                            $tipoPrelimLiga = 0;
                            $numGrupos = 4;
                            $timesPorGrupo = max(2, intdiv($numTimesLiga, 4));
                            $cfgArrLiga = normalizarConfigFormato([
                                'cruzamento_interconf' => isset($_POST['cruzamento_interconf_liga']) ? $_POST['cruzamento_interconf_liga'] : null,
                                'final_mando' => isset($_POST['final_mando_liga']) ? $_POST['final_mando_liga'] : 'neutro',
                                'avanco_automatico' => 1
                            ], 3, $competicao->ano);
                            $configFormatoJsonLiga = json_encode($cfgArrLiga);
                        } elseif ($formatoLiga === 4) {
                            $turnosLiga = 1;
                            $finalUnicaLiga = 0;
                            $tipoPrelimLiga = 1;
                            $cfgArrLiga = normalizarConfigFormato([
                                'turnos_pos_split' => isset($_POST['turnos_split_liga']) ? intval($_POST['turnos_split_liga']) : 1,
                                'avanco_automatico' => 1
                            ], 4, $competicao->ano);
                            $configFormatoJsonLiga = json_encode($cfgArrLiga);
                        }

                        $competicao->alterarOpcoes(
                            $_SESSION['user_id'],
                            $numTimesLiga,
                            '',
                            0,
                            0,
                            0,
                            $finalUnicaLiga,
                            $formatoLiga,
                            0,
                            0,
                            0,
                            2,
                            0,
                            '',
                            '',
                            0,
                            $comp_id,
                            1,
                            'SG,GP,VI,CD',
                            $numGrupos,
                            $timesPorGrupo,
                            $tipoPrelimLiga,
                            $turnosLiga,
                            null,
                            0,
                            '',
                            1,
                            '16:00',
                            0,
                            null,
                            0,
                            10,
                            0,
                            0,
                            'semanas',
                            null,
                            $configFormatoJsonLiga
                        );

                        $importResult = $competicao->importarTimesLiga($comp_id, $leagueTeams, (int)$leagueInfo['idPais'], $sqlite);
                        if (!empty($importResult['sqlite_error'])) {
                            $_SESSION['comp_flash_notice'] = [
                                'type' => 'warning',
                                'title' => 'Competição criada, mas houve erro ao gravar os times no SQLite',
                                'message' => 'Erro técnico ao gravar no banco da competição: ' . $importResult['sqlite_error'],
                                'skipped' => []
                            ];
                        } elseif (empty($importResult['skipped'])) {
                            $_SESSION['comp_flash_notice'] = [
                                'type' => 'success',
                                'title' => 'Campeonato montado a partir da liga!',
                                'message' => $importResult['imported'] . ' de ' . $importResult['total'] . " times de '" . $leagueInfo['nome'] . "' foram importados automaticamente. Você já pode ajustar as configurações ou gerar a tabela de jogos.",
                                'skipped' => []
                            ];
                        } else {
                            $_SESSION['comp_flash_notice'] = [
                                'type' => 'warning',
                                'title' => 'Campeonato criado com pendências em alguns times',
                                'message' => $importResult['imported'] . ' de ' . $importResult['total'] . ' times foram importados automaticamente. Os times abaixo ficaram aguardando ajuste:',
                                'skipped' => $importResult['skipped']
                            ];
                        }

                        header("Location: /competicoes/competitionstatus.php?id=" . $comp_id);
                        exit();
                    }

                    $_SESSION['success_message'] = "Competição inserida com sucesso!";
                    header("Location: /competicoes/index.php");
                    exit();
                } else{
                    $alert_html = "<div class='alert alert-danger alert-btn'><span class='closebtn'>&times;</span>Houve um erro ao inserir a competição!</div>";
                }
            } else {
                $alert_html = "<div class='alert alert-danger alert-btn'><span class='closebtn'>&times;</span>" . $error_msg . "</div>";
            }
        }  else {
            $alert_html = "<div class='alert alert-danger alert-btn'><span class='closebtn'>&times;</span>Houve um erro ao inserir a competição, campos em branco!</div>";
        }
    }
}
?>
<!DOCTYPE HTML>

<?php
$page_title = ($fromLigaId > 0 && $leagueModeValid) ? "Montar Campeonato da Liga" : "Criar Competição";
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'criar_pais_redesign';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

echo"<div>";

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
    echo $alert_html;

    $formNome = isset($_POST['nome']) ? (string)$_POST['nome'] : ($leagueModeValid ? (string)$leagueInfo['nome'] : '');
    $formAno = isset($_POST['ano']) ? (string)$_POST['ano'] : date("Y");
    $formTipo = isset($_POST['tipo']) ? (string)$_POST['tipo'] : ($leagueModeValid ? '1' : '0');
    $formPaisNacional = isset($_POST['pais_nacional']) ? intval($_POST['pais_nacional']) : ($leagueModeValid ? intval($leagueInfo['idPais']) : 0);
    $formGenero = isset($_POST['genero']) ? intval($_POST['genero']) : ($leagueModeValid ? intval($leagueInfo['Sexo']) : 0);
    $formFormatoLiga = isset($_POST['formato_liga']) ? intval($_POST['formato_liga']) : 2;
    $formTurnosLiga = isset($_POST['turnos_liga']) ? intval($_POST['turnos_liga']) : 2;
    $anoDefaultCruz = (is_numeric($formAno) && intval($formAno) % 2 !== 0) ? 'alternado' : 'padrao';
    $formCruzamentoLiga = isset($_POST['cruzamento_interconf_liga']) ? (string)$_POST['cruzamento_interconf_liga'] : $anoDefaultCruz;
    $formFinalMandoLiga = isset($_POST['final_mando_liga']) ? (string)$_POST['final_mando_liga'] : 'neutro';
    $formTurnosSplitLiga = isset($_POST['turnos_split_liga']) ? intval($_POST['turnos_split_liga']) : 1;
    $formIdLiga = isset($_POST['id_liga']) ? intval($_POST['id_liga']) : 0;

    $leagueLogoFile = ($leagueModeValid && !empty($leagueInfo['logo']) && $leagueInfo['logo'] !== '0.png') ? basename((string)$leagueInfo['logo']) : '';
    $hasLeagueLogoPreview = ($leagueLogoFile !== '' && file_exists($_SERVER['DOCUMENT_ROOT'] . '/images/ligas/' . $leagueLogoFile));
    $leagueTrofeuFile = ($leagueModeValid && !empty($leagueInfo['trofeu'])) ? basename((string)$leagueInfo['trofeu']) : '';
    $hasLeagueTrofeuPreview = ($leagueTrofeuFile !== '' && file_exists($_SERVER['DOCUMENT_ROOT'] . '/images/trofeus/' . $leagueTrofeuFile));
?>

<div class="bg"></div><div class="bg bg2"></div><div class="bg bg3"></div>

<main class="propostas-container">
    <div class="propostas-card">
        <h2 class="propostas-title"><?php echo ($fromLigaId > 0 && $leagueModeValid) ? '🏆 Montar Campeonato da Liga' : '➕ Criar Competição'; ?></h2>
        <?php if($fromLigaId > 0 && !$leagueModeValid): ?>
            <div class="league-import-warning" style="margin-bottom: 20px;">
                <strong>Não foi possível carregar a liga selecionada:</strong>
                <p style="margin: 6px 0 0 0;"><?php echo htmlspecialchars($league_load_error); ?></p>
            </div>
        <?php elseif($fromLigaId > 0 && $leagueModeValid): ?>
            <?php
            $totalLeagueTeams = count($leagueTeams);
            $readyLeagueTeams = count($leagueValidation['valid']);
            $hasPendingTeams = !empty($leagueValidation['invalid']);
            ?>
            <div class="league-import-box">
                <div class="league-import-header">
                    <div class="league-import-identity">
                        <?php if($hasLeagueLogoPreview): ?>
                            <img src="/images/ligas/<?php echo htmlspecialchars($leagueLogoFile); ?>" alt="Logo da Liga" class="league-import-logo">
                        <?php endif; ?>
                        <div>
                            <strong class="league-import-name"><?php echo htmlspecialchars((string)$leagueInfo['nome']); ?></strong>
                            <span class="league-import-meta"><?php echo htmlspecialchars((string)$leagueInfo['Pais']); ?> • Tier <?php echo htmlspecialchars((string)$leagueInfo['tier']); ?></span>
                        </div>
                    </div>
                    <span class="league-import-badge <?php echo $hasPendingTeams ? 'has-warnings' : 'is-ready'; ?>">
                        <?php echo $readyLeagueTeams; ?> / <?php echo $totalLeagueTeams; ?> times prontos
                    </span>
                </div>

                <?php if($hasPendingTeams): ?>
                    <div class="league-import-warning">
                        <strong>Alguns times possuem pendências de elenco/escalação:</strong>
                        <ul>
                            <?php foreach($leagueValidation['invalid'] as $invItem): ?>
                                <li>
                                    <strong><?php echo htmlspecialchars((string)$invItem['club']['Nome']); ?>:</strong>
                                    <?php echo htmlspecialchars(implode('; ', $invItem['reasons'])); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <small>Os times válidos serão importados automaticamente e os pendentes ficarão reservados como vagas em aberto.</small>
                    </div>
                <?php endif; ?>

                <div class="league-team-chips">
                    <?php foreach($leagueTeams as $lt):
                        $ltId = intval($lt['ID']);
                        $isPending = isset($leagueValidation['errorsByClubId'][$ltId]);
                        $escudoFile = !empty($lt['Escudo']) ? basename((string)$lt['Escudo']) : '0.png';
                    ?>
                        <div class="league-team-chip <?php echo $isPending ? 'is-pending' : ''; ?>" title="<?php echo $isPending ? htmlspecialchars(implode('; ', $leagueValidation['errorsByClubId'][$ltId])) : 'Time pronto para importação'; ?>">
                            <img src="/images/escudos/<?php echo htmlspecialchars($escudoFile); ?>" alt="" loading="lazy">
                            <span><?php echo htmlspecialchars((string)$lt['Nome']); ?></span>
                            <span class="material-symbols-outlined chip-status-icon"><?php echo $isPending ? 'warning' : 'check_circle'; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        <div id='inscricao'>
            <form method="POST" enctype="multipart/form-data" action='<?php echo $_SERVER['PHP_SELF']; ?>'>
                <?php if($fromLigaId > 0): ?>
                    <input type="hidden" name="from_liga" value="<?php echo $fromLigaId; ?>">
                <?php endif; ?>

                <label for='nome'>Nome</label>
                <input type='text' name='nome' id='nome' class='form-control' value='<?php echo htmlspecialchars($formNome, ENT_QUOTES); ?>' required />

                <label for='ano'>Ano</label>
                <input type='number' id='ano' name='ano' value='<?php echo htmlspecialchars($formAno, ENT_QUOTES); ?>' min='1900' max='2100' class='form-control' required />

                <label for='tipo'>Abrangência / Tipo</label>
                <select class='form-control' id='tipo' name='tipo'>
                    <option value='0' <?php echo ($formTipo === '0') ? 'selected' : ''; ?>>Internacional</option>
                    <option value='1' <?php echo ($formTipo === '1') ? 'selected' : ''; ?>>Nacional</option>
                </select>

                <div id='bloco-federacao'>
                    <label for='federacao'>Federação</label>
                    <?php
                        echo "<select class='form-control' id='federacao' name='federacao'>";
                        echo "<option selected value='0'>CONFUSA (Geral - Todas as Federações)</option>";
                        echo "<option value='1'>FEASCO</option>";
                        echo "<option value='2'>FEMIFUS</option>";
                        echo "<option value='3'>COMPACTA</option>";
                        echo "</select>";
                    ?>
                </div>

                <div id='bloco-sede'>
                    <label for='sede'>País Sede</label>
                    <?php
                        $stmt = $pais->read(null, null, false);
                        $paisesArray = array();
                        echo "<select class='form-control' id='sede' name='sede'>";
                        echo "<option value='0'>Sem sede fixa</option>";
                        while ($row_category = $stmt->fetch(PDO::FETCH_ASSOC)){
                            extract($row_category);
                            $paisesArray[] = array('id' => $id, 'nome' => $nome);
                            echo "<option value='{$id}'>{$nome}</option>";
                        }
                        echo "</select>";
                    ?>
                </div>

                <div id='bloco-pais-nacional' style='display: none;'>
                    <label for='pais_nacional'>País da Competição</label>
                    <select class='form-control' id='pais_nacional' name='pais_nacional'>
                        <option value='' disabled <?php echo ($formPaisNacional <= 0) ? 'selected' : ''; ?>>Selecione o país...</option>
                        <?php
                            foreach($paisesArray as $pItem){
                                $selectedPaisNac = ((int)$pItem['id'] === $formPaisNacional) ? 'selected' : '';
                                echo "<option value='{$pItem['id']}' {$selectedPaisNac}>" . htmlspecialchars((string)$pItem['nome']) . "</option>";
                            }
                        ?>
                    </select>
                    <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">A sede e federação serão associadas automaticamente ao país selecionado.</small>
                    <?php if(!($fromLigaId > 0 && $leagueModeValid)): ?>
                    <div id='bloco-liga-vinculada' style='margin-top: 12px;'>
                        <label for='id_liga'>Vincular a uma Liga (Opcional)</label>
                        <select class='form-control' id='id_liga' name='id_liga'>
                            <option value='0'>Nenhuma (não vincular a uma liga)</option>
                        </select>
                        <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Quando vinculada, esta competição aparecerá automaticamente na página da liga como temporada simulada.</small>
                    </div>
                    <?php endif; ?>
                </div>

                <label>Logo da Competição</label>
                <label class='custom-file-upload' for='logo'>
                    <span class="material-symbols-outlined" style="font-size: 24px; color: #0284c7;">cloud_upload</span>
                    <img id='logo-preview' <?php echo $hasLeagueLogoPreview ? 'src="/images/ligas/' . htmlspecialchars($leagueLogoFile) . '" data-default-src="/images/ligas/' . htmlspecialchars($leagueLogoFile) . '" style="max-height:40px; max-width:60px; object-fit:contain; border-radius:4px;"' : 'style="display:none; max-height:40px; max-width:60px; object-fit:contain; border-radius:4px;"'; ?>>
                    <span id='nomeLogo'><?php echo $hasLeagueLogoPreview ? 'Usando logo da liga (clique para substituir)' : 'Clique para selecionar a Logo'; ?></span>
                </label>
                <input type="file" id='logo' class='form-control' name='logo' data-max-size="2048" multiple='false' accept='image/*' style="display: none !important;">

                <label>Troféu da Competição (Opcional)</label>
                <label class='custom-file-upload' for='trofeu'>
                    <span class="material-symbols-outlined" style="font-size: 24px; color: #f59e0b;">emoji_events</span>
                    <img id='trofeu-preview' <?php echo $hasLeagueTrofeuPreview ? 'src="/images/trofeus/' . htmlspecialchars($leagueTrofeuFile) . '" data-default-src="/images/trofeus/' . htmlspecialchars($leagueTrofeuFile) . '" style="max-height:40px; max-width:60px; object-fit:contain; border-radius:4px;"' : 'style="display:none; max-height:40px; max-width:60px; object-fit:contain; border-radius:4px;"'; ?>>
                    <span id='nomeTrofeu'><?php echo $hasLeagueTrofeuPreview ? 'Usando troféu da liga (clique para substituir)' : 'Clique para selecionar o Troféu (opcional)'; ?></span>
                </label>
                <input type="file" id='trofeu' class='form-control' name='trofeu' data-max-size="2048" multiple='false' accept='image/*' style="display: none !important;">

                <label for='genero'>Masculina/Feminina</label>
                <select class='form-control' id='genero' name='genero'>
                    <option value='0' <?php echo ($formGenero === 0) ? 'selected' : ''; ?>>Masculina</option>
                    <option value='1' <?php echo ($formGenero === 1) ? 'selected' : ''; ?>>Feminina</option>
                </select>

                <?php if($fromLigaId > 0 && $leagueModeValid): ?>
                <div class="league-format-section">
                    <label for='formato_liga' style="margin-top: 0 !important;">Formato Inicial da Competição</label>
                    <select class='form-control' id='formato_liga' name='formato_liga'>
                        <option value='2' <?php echo ($formFormatoLiga === 2) ? 'selected' : ''; ?>>Pontos Corridos</option>
                        <option value='0' <?php echo ($formFormatoLiga === 0) ? 'selected' : ''; ?>>Misto (Grupos + Mata-mata)</option>
                        <option value='1' <?php echo ($formFormatoLiga === 1) ? 'selected' : ''; ?>>Mata-mata</option>
                        <option value='3' <?php echo ($formFormatoLiga === 3) ? 'selected' : ''; ?>>Conferências + Playoffs (Estilo EUA)</option>
                        <option value='4' <?php echo ($formFormatoLiga === 4) ? 'selected' : ''; ?>>Pontos Corridos com Split (Título / Rebaixamento)</option>
                    </select>

                    <div id='bloco-turnos-liga' style="<?php echo ($formFormatoLiga === 2) ? '' : 'display: none;'; ?>">
                        <label for='turnos_liga'>Número de Turnos</label>
                        <select class='form-control' id='turnos_liga' name='turnos_liga'>
                            <option value='1' <?php echo ($formTurnosLiga === 1) ? 'selected' : ''; ?>>1 Turno (Apenas Ida)</option>
                            <option value='2' <?php echo ($formTurnosLiga === 2) ? 'selected' : ''; ?>>2 Turnos (Ida e Volta)</option>
                            <option value='3' <?php echo ($formTurnosLiga === 3) ? 'selected' : ''; ?>>3 Turnos</option>
                            <option value='4' <?php echo ($formTurnosLiga === 4) ? 'selected' : ''; ?>>4 Turnos</option>
                        </select>
                    </div>

                    <div id='bloco-conferencias-liga' style="<?php echo ($formFormatoLiga === 3) ? '' : 'display: none;'; ?>">
                        <?php if ($totalLeagueTeams < 8 || $totalLeagueTeams % 4 !== 0): ?>
                            <small style="color: #dc2626; font-size: 0.82rem; font-weight: 600; display: block; margin-top: 8px;">Atenção: Este formato exige número de times múltiplo de 4 e mínimo de 8 (a liga possui <?php echo $totalLeagueTeams; ?>).</small>
                        <?php else: ?>
                            <small style="color: #0284c7; font-size: 0.82rem; font-weight: 600; display: block; margin-top: 8px;">2 Conferências × 2 Divisões × <?php echo intdiv($totalLeagueTeams, 4); ?> times + Playoffs (melhor seed joga em casa).</small>
                        <?php endif; ?>
                        <label for='cruzamento_interconf_liga'>Cruzamento Interconferência</label>
                        <select class='form-control' id='cruzamento_interconf_liga' name='cruzamento_interconf_liga'>
                            <option value='padrao' <?php echo ($formCruzamentoLiga === 'padrao') ? 'selected' : ''; ?>>Padrão (Divisão A × C e Divisão B × D)</option>
                            <option value='alternado' <?php echo ($formCruzamentoLiga === 'alternado') ? 'selected' : ''; ?>>Alternado (Divisão A × D e Divisão B × C)</option>
                        </select>
                        <label for='final_mando_liga'>Mando de Campo da Grande Final</label>
                        <select class='form-control' id='final_mando_liga' name='final_mando_liga'>
                            <option value='neutro' <?php echo ($formFinalMandoLiga === 'neutro') ? 'selected' : ''; ?>>Campo Neutro</option>
                            <option value='melhor_seed' <?php echo ($formFinalMandoLiga === 'melhor_seed') ? 'selected' : ''; ?>>Casa do Melhor Seed (Melhor campanha geral)</option>
                        </select>
                    </div>

                    <div id='bloco-split-liga' style="<?php echo ($formFormatoLiga === 4) ? '' : 'display: none;'; ?>">
                        <?php if ($totalLeagueTeams < 4 || $totalLeagueTeams % 2 !== 0): ?>
                            <small style="color: #dc2626; font-size: 0.82rem; font-weight: 600; display: block; margin-top: 8px;">Atenção: Este formato exige número par de times e mínimo de 4 (a liga possui <?php echo $totalLeagueTeams; ?>).</small>
                        <?php else: $metadeLiga = intdiv($totalLeagueTeams, 2); ?>
                            <small style="color: #0284c7; font-size: 0.82rem; font-weight: 600; display: block; margin-top: 8px;">1º Turno Geral → Grupo do Título (<?php echo $metadeLiga; ?> times) + Grupo do Rebaixamento (<?php echo $metadeLiga; ?> times).</small>
                        <?php endif; ?>
                        <label for='turnos_split_liga'>Turnos da 2ª Fase (Pós-Split)</label>
                        <select class='form-control' id='turnos_split_liga' name='turnos_split_liga'>
                            <option value='1' <?php echo ($formTurnosSplitLiga === 1) ? 'selected' : ''; ?>>1 Turno (Returno dividido com inversão de mandos)</option>
                            <option value='2' <?php echo ($formTurnosSplitLiga === 2) ? 'selected' : ''; ?>>2 Turnos (Ida e Volta dentro de cada metade)</option>
                        </select>
                    </div>
                    <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 8px;">Você poderá ajustar nomes das conferências/divisões, calendário, zonas da tabela, cartões, arbitragem e opções do Hexacolor depois em Configurações.</small>
                </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" name="criar" id="salvar" class="btn">
                        <span class="material-symbols-outlined"><?php echo ($fromLigaId > 0 && $leagueModeValid) ? 'emoji_events' : 'add_circle'; ?></span>
                        <?php echo ($fromLigaId > 0 && $leagueModeValid) ? 'Montar Campeonato' : 'Inserir Competição'; ?>
                    </button>
                    <button type="reset" name="reset" class="btn">
                        <span class="material-symbols-outlined">restart_alt</span> Limpar
                    </button>
                </div>
                <?php if($fromLigaId > 0): ?>
                    <div class="league-back-link-wrapper">
                        <a href="/ligas/leaguestatus.php?league=<?php echo $fromLigaId; ?>" class="btn-voltar-liga">← Voltar para a Liga</a>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</main>
  <script>

$(document).ready(function(){
	$(function () {
  $("#ano").keydown(function () {
    // Save old value.
    if (!$(this).val() || (parseInt($(this).val()) <= 2100 && parseInt($(this).val()) >= 1))
    $(this).data("old", $(this).val());
  });
  $("#ano").keyup(function () {
    // Check correct, else revert back to old value.
    if (!$(this).val() || (parseInt($(this).val()) <= 2100 && parseInt($(this).val()) >= 1))
      ;
    else
      $(this).val($(this).data("old"));
  });
});

    // Alternar campos entre Internacional e Nacional
    function atualizarCamposTipo() {
        var tipo = $('#tipo').val();
        if (tipo === '1') { // Nacional
            $('#bloco-federacao').hide();
            $('#bloco-sede').hide();
            $('#bloco-pais-nacional').show();
            $('#pais_nacional').prop('required', true);
        } else { // Internacional
            $('#bloco-federacao').show();
            $('#bloco-sede').show();
            $('#bloco-pais-nacional').hide();
            $('#pais_nacional').prop('required', false);
        }
    }

    $('#tipo').on('change', atualizarCamposTipo);
    atualizarCamposTipo();

    var initialIdLiga = <?php echo intval($formIdLiga); ?>;
    function carregarLigasDoPais(paisId, preserveVal) {
        var $sel = $('#id_liga');
        if (!$sel.length) return;
        if (!paisId || parseInt(paisId, 10) <= 0) {
            $sel.html("<option value='0'>Nenhuma (não vincular a uma liga)</option>");
            return;
        }
        $.ajax({
            url: '/competicoes/vincular_liga.php',
            type: 'GET',
            dataType: 'json',
            data: { action: 'ligas_pais', id_pais: paisId }
        }).done(function(res) {
            var opts = "<option value='0'>Nenhuma (não vincular a uma liga)</option>";
            if (res && res.success && Array.isArray(res.ligas)) {
                res.ligas.forEach(function(l) {
                    var sexoLabel = (parseInt(l.sexo, 10) === 1) ? 'F' : 'M';
                    var tierLabel = l.tier ? (' • Tier ' + l.tier) : '';
                    var label = $('<div>').text(l.nome + ' (' + sexoLabel + ')' + tierLabel).html();
                    opts += "<option value='" + parseInt(l.id, 10) + "'>" + label + "</option>";
                });
            }
            $sel.html(opts);
            if (preserveVal && parseInt(preserveVal, 10) > 0) {
                $sel.val(String(parseInt(preserveVal, 10)));
            }
        });
    }

    if ($('#id_liga').length) {
        $('#pais_nacional').on('change', function() {
            carregarLigasDoPais($(this).val(), 0);
        });
        if ($('#pais_nacional').val()) {
            carregarLigasDoPais($('#pais_nacional').val(), initialIdLiga);
        }
    }

    function atualizarCamposFormatoLiga() {
        var fmt = $('#formato_liga').val();
        $('#bloco-turnos-liga').toggle(fmt === '2');
        $('#bloco-conferencias-liga').toggle(fmt === '3');
        $('#bloco-split-liga').toggle(fmt === '4');
    }
    if ($('#formato_liga').length) {
        $('#formato_liga').on('change', atualizarCamposFormatoLiga);
        atualizarCamposFormatoLiga();
    }
    
    function readURL(input, target_div) {
       if (input.files && input.files[0]) {
           var reader = new FileReader();
            
           reader.onload = function (e) {
               $('#'+target_div + "-preview")
                   .attr('src', e.target.result).removeClass("hidden").show();
           };

           reader.readAsDataURL(input.files[0]);
       }
   }
   
    $('#logo').change(function(){
        $("#nomeLogo").text("");
        readURL(this, 'logo');
    });

    $('#trofeu').change(function(){
        $("#nomeTrofeu").text("");
        readURL(this, 'trofeu');
    });

    $('button[type="reset"]').on('click', function(){
        var defaultLogo = $('#logo-preview').attr('data-default-src');
        if (defaultLogo) {
            $('#nomeLogo').text('Usando logo da liga (clique para substituir)');
            $('#logo-preview').attr('src', defaultLogo).show();
        } else {
            $('#nomeLogo').text('Clique para selecionar a Logo');
            $('#logo-preview').hide().attr('src', '');
        }
        var defaultTrofeu = $('#trofeu-preview').attr('data-default-src');
        if (defaultTrofeu) {
            $('#nomeTrofeu').text('Usando troféu da liga (clique para substituir)');
            $('#trofeu-preview').attr('src', defaultTrofeu).show();
        } else {
            $('#nomeTrofeu').text('Clique para selecionar o Troféu (opcional)');
            $('#trofeu-preview').hide().attr('src', '');
        }
        setTimeout(function() {
            atualizarCamposTipo();
            if ($('#formato_liga').length) {
                atualizarCamposFormatoLiga();
            }
        }, 0);
    });
	
});
</script>

<?php

    } else {

    echo "Usuário sem permissão para criar competições, por favor faça o login.";
}

echo "</div>";

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");
?>
