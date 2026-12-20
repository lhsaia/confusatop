<?php  
	require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

	$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
	$suggestion_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

	if ($user_id <= 0 || $suggestion_id <= 0) {
		echo json_encode(false);
		exit;
	}

    include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
    include_once($_SERVER['DOCUMENT_ROOT']."/objetos/suggestion.php");
    
    $database = new Database();
    $db = $database->getConnection();
    
    $suggestion = new Suggestion($db);  

	$return_arr = $suggestion->toggleVote($user_id, $suggestion_id);
	
    // Encoding array in JSON format
    echo json_encode($return_arr);
 ?>