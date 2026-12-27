<?php  

    $item_pesquisado = isset($_POST['searchText']) ? $_POST['searchText'] : '';

    include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
    include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogos_clube.php");
    
    $database = new Database();
    $db = $database->getConnection();
    
    $jogo = new Jogo($db);  

    // Uses the same generic search as ranking, which works well for general listing
    $stmt = $jogo->pesquisaGeral($item_pesquisado);
    $return_arr = $jogo->aplicarHistoricoEmJogos($stmt->fetchAll(PDO::FETCH_ASSOC));
    foreach ($return_arr as &$row) {
        $liberado = Jogo::resultadoLiberado($row);
        $row['liberado'] = $liberado ? 1 : 0;
        if (!$liberado) {
            $row['timeAgols'] = null;
            $row['timeBgols'] = null;
            $row['timeApenaltis'] = null;
            $row['timeBpenaltis'] = null;
        }
    }
    unset($row);

    echo json_encode($return_arr);
 ?>
