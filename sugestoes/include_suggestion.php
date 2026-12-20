<?php  

	require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

	$originador = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
	$titulo = isset($_POST['title']) ? trim((string)$_POST['title']) : '';
	$descricao = isset($_POST['description']) ? (string)$_POST['description'] : '';
	$tipo = isset($_POST['type']) ? trim((string)$_POST['type']) : '';

	if ($originador <= 0 || $titulo === '' || $tipo === '') {
		echo json_encode(false);
		exit;
	}

    include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
    include_once($_SERVER['DOCUMENT_ROOT']."/objetos/suggestion.php");
    
    $database = new Database();
    $db = $database->getConnection();
    
    $suggestion = new Suggestion($db);  

	if ($suggestion->insertSuggestion($titulo, $descricao, $tipo, $originador)) {
		$inserted_id = $db->lastInsertId();
		$return_arr = $suggestion->toggleVote($originador, $inserted_id);
	} else {
		$return_arr = false;
	}
    
    // Encoding array in JSON format
    echo json_encode($return_arr);
 ?>