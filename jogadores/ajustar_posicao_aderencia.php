<?php

ini_set('display_errors', false);
error_reporting(0);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] != true) {
    die(json_encode(['success' => false, 'error' => 'Usuário não tem acesso para realizar essa ação.']));
}

$idJogador = isset($_POST['idJogador']) && is_numeric($_POST['idJogador']) ? (int)$_POST['idJogador'] : 0;
$posIndex = isset($_POST['posIndex']) && is_numeric($_POST['posIndex']) ? (int)$_POST['posIndex'] : -1;
$modo = ($_POST['modo'] ?? 'substituir') === 'adicionar' ? 'adicionar' : 'substituir';

if ($idJogador <= 0 || $posIndex < 1 || $posIndex > 14) {
    die(json_encode(['success' => false, 'error' => 'Parâmetros inválidos para ajuste de posição.']));
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/jogador.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/aderencia_jogador.php';

$database = new Database();
$db = $database->getConnection();
$jogador = new Jogador($db);
$usuario = new Usuario($db);

$isAdmin = (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1 && empty($_SESSION['impersonated']));
$info = $jogador->readInfo($idJogador);

if (empty($info['nome'])) {
    die(json_encode(['success' => false, 'error' => 'Jogador não encontrado.']));
}
if ((int)($info['disponibilidade'] ?? 0) === -3 || !empty($info['data_falecimento'])) {
    die(json_encode(['success' => false, 'error' => 'Jogador falecido não pode ter sua posição alterada.']));
}
if ((int)($info['donoPais'] ?? 0) !== (int)$_SESSION['user_id'] && !$isAdmin) {
    die(json_encode(['success' => false, 'error' => 'Você não tem permissão para alterar este jogador.']));
}

$posAtual = str_pad((string)($info['stringPosicoes'] ?? ''), 15, '0');
if ($posAtual[0] === '1') {
    die(json_encode(['success' => false, 'error' => 'Não é possível converter goleiro para posição de linha por este assistente.']));
}

$perfis = $jogador->listarPerfis();
$attrsBrutos = aderencia_extrair_atributos($info, false);
$diagAtual = aderencia_avaliar($attrsBrutos, $posAtual, $perfis);

if ($diagAtual['estado'] !== 'baixa') {
    die(json_encode(['success' => false, 'error' => 'Ajuste automático de posição disponível apenas para jogadores com baixa aderência.']));
}

$sugestaoValida = false;
foreach ($diagAtual['posicoesSugeridas'] as $sug) {
    if ((int)$sug['idx'] === $posIndex) {
        $sugestaoValida = true;
        break;
    }
}
if (!$sugestaoValida) {
    die(json_encode(['success' => false, 'error' => 'A posição selecionada não está entre as sugestões compatíveis com os atributos atuais.']));
}

$qtdPosAtual = substr_count($posAtual, '1');
if ($modo === 'adicionar' && $qtdPosAtual > 0 && $qtdPosAtual < 3) {
    $novaStringPosicoes = $posAtual;
    $novaStringPosicoes[$posIndex] = '1';
} else {
    $novaStringPosicoes = str_repeat('0', 15);
    $novaStringPosicoes[$posIndex] = '1';
}

if (!$jogador->atualizarStringPosicoesSemPasse($idJogador, $novaStringPosicoes)) {
    die(json_encode(['success' => false, 'error' => 'Falha ao atualizar a posição do jogador.']));
}

$usuario->atualizarAlteracao($_SESSION['user_id']);
$novoDiag = aderencia_avaliar($attrsBrutos, $novaStringPosicoes, $perfis);

die(json_encode([
    'success' => true,
    'stringPosicoes' => $novaStringPosicoes,
    'aderencia' => $novoDiag,
    'aderenciaSalva' => $novoDiag,
]));
?>
