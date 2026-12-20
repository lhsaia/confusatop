<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

$user_id = $_SESSION['user_id'] ?? null;

// ini_set( 'display_errors', true );
// error_reporting( E_ALL );

$selected_id = $_POST["selected_id"] ?? '';
$get_user = $_POST["user_id"] ?? null;
$team_name = $_POST["team_name"] ?? '';
$is_success = false;

if($team_name != ""){


require_once $_SERVER['DOCUMENT_ROOT'] . "/config/database.php";
require_once $_SERVER['DOCUMENT_ROOT'] . "/objetos/escudos_pop.php";

$database = new Database();
$db = $database->getConnection();

$escudos_pop = new EscudosPop($db);

if($user_id !== null && $user_id !== '' && $get_user !== null && $get_user == $user_id){
  if($escudos_pop->gravarPalpite($user_id, $selected_id, $team_name)){
    $is_success = true;
  } else {
    $is_success = false;
  }

} else {
  $is_success = false;
}

}

die(json_encode(["success" => $is_success]));


 ?>



 ?>
