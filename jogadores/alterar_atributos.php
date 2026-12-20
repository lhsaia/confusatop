<?php

ini_set('display_errors', false);
error_reporting(0);
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

header('Content-Type: application/json; charset=utf-8');

$is_success = false;
$error_msg = '';
$attribute_array = array();
$personalidade = array();
$aderencia = null;
$aderenciaSalva = null;
$extraResponse = array();

if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true) {

    include_once($_SERVER['DOCUMENT_ROOT'] . "/config/database.php");
    include_once($_SERVER['DOCUMENT_ROOT'] . "/objetos/jogador.php");
    require_once($_SERVER['DOCUMENT_ROOT'] . "/lib/functions.php");
    require_once($_SERVER['DOCUMENT_ROOT'] . "/lib/aderencia_jogador.php");

    $database = new Database();
    $db = $database->getConnection();
    $jogador = new Jogador($db);

    $isAdmin = (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1 && empty($_SESSION['impersonated']));
    $acao = $_POST['acao'] ?? '';
    $idJogador = isset($_POST['idJogador']) && is_numeric($_POST['idJogador']) ? (int)$_POST['idJogador'] : 0;

    if ($acao === 'preview_arquetipo' || $acao === 'preview_puxao') {
        if ($idJogador <= 0) {
            die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Jogador inválido.', 'personalidade' => []]));
        }

        $infoJogador = $jogador->readInfo($idJogador);
        if (empty($infoJogador['nome'])) {
            die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Jogador não encontrado.', 'personalidade' => []]));
        }
        if ((int)($infoJogador['disponibilidade'] ?? 0) === -3 || !empty($infoJogador['data_falecimento'])) {
            die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Jogador falecido não pode ter seus atributos alterados.', 'personalidade' => []]));
        }
        if ((int)($infoJogador['donoPais'] ?? 0) !== (int)$_SESSION['user_id'] && !$isAdmin) {
            die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Você não tem permissão para alterar este jogador.', 'personalidade' => []]));
        }

        $posStr = str_pad((string)($infoJogador['stringPosicoes'] ?? ''), 15, '0');
        $isGoleiro = ($posStr[0] === '1');
        $nivel = (float)($infoJogador['Nivel'] ?? 0);
        $perfis = $jogador->listarPerfis();
        $attrsSalvos = aderencia_extrair_atributos($infoJogador, $isGoleiro);
        $diagSalvo = aderencia_avaliar($attrsSalvos, $posStr, $perfis);

        if ($acao === 'preview_arquetipo') {
            if ($diagSalvo['estado'] !== 'zerado') {
                die(json_encode([
                    'success' => false,
                    'attributeArray' => [],
                    'error' => 'Preenchimento por arquétipo disponível apenas para jogadores sem atributos definidos.',
                    'personalidade' => [],
                    'aderencia' => $diagSalvo,
                    'aderenciaSalva' => $diagSalvo
                ]));
            }

            if (empty($diagSalvo['perfisCompativeis'])) {
                die(json_encode([
                    'success' => false,
                    'attributeArray' => [],
                    'error' => 'Jogador sem posição definida para escolher um arquétipo.',
                    'personalidade' => [],
                    'aderencia' => $diagSalvo,
                    'aderenciaSalva' => $diagSalvo
                ]));
            }

            $perfilSolicitado = trim((string)($_POST['perfil'] ?? ''));
            if ($perfilSolicitado === '' || !in_array($perfilSolicitado, $diagSalvo['perfisCompativeis'], true)) {
                $perfilSolicitado = $diagSalvo['perfisCompativeis'][0];
            }

            $attribute_array = aderencia_gerar_por_arquetipo($idJogador, $nivel, $isGoleiro, $perfilSolicitado, $perfis);
            $personalidade = $jogador->avaliarPersonalidadeDinamica($attribute_array);
            $aderencia = aderencia_avaliar($attribute_array, $posStr, $perfis);
            $aderenciaSalva = $diagSalvo;
            $is_success = true;
            $extraResponse['perfilAplicado'] = $perfilSolicitado;
        } else {
            if ($diagSalvo['estado'] !== 'baixa' || $isGoleiro) {
                die(json_encode([
                    'success' => false,
                    'attributeArray' => [],
                    'error' => 'Aproximação suave disponível apenas para jogadores de linha com baixa aderência à posição.',
                    'personalidade' => [],
                    'aderencia' => $diagSalvo,
                    'aderenciaSalva' => $diagSalvo
                ]));
            }

            $perfilAlvo = $diagSalvo['melhorPerfilPosicao'] ?? null;
            if (empty($perfilAlvo)) {
                die(json_encode([
                    'success' => false,
                    'attributeArray' => [],
                    'error' => 'Não foi possível identificar um arquétipo compatível para a posição atual.',
                    'personalidade' => [],
                    'aderencia' => $diagSalvo,
                    'aderenciaSalva' => $diagSalvo
                ]));
            }

            $attribute_array = aderencia_puxao_suave($attrsSalvos, $nivel, false, $perfilAlvo, $perfis, 0.35);
            $personalidade = $jogador->avaliarPersonalidadeDinamica($attribute_array);
            $aderencia = aderencia_avaliar($attribute_array, $posStr, $perfis);
            $aderenciaSalva = $diagSalvo;
            $is_success = true;
            $extraResponse['perfilAlvo'] = $perfilAlvo;
        }
    } else {
        $salvar = isset($_POST['salvar']);

        if ($salvar) {
            $infoJogador = $jogador->readInfo($idJogador);
            if ((int)($infoJogador['disponibilidade'] ?? 0) === -3 || !empty($infoJogador['data_falecimento'])) {
                die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Jogador falecido não pode ter seus atributos alterados.', 'personalidade' => []]));
            }
            if ((int)($infoJogador['donoPais'] ?? 0) !== (int)$_SESSION['user_id'] && !$isAdmin) {
                die(json_encode(['success' => false, 'attributeArray' => [], 'error' => 'Você não tem permissão para alterar este jogador.', 'personalidade' => []]));
            }

            $isGoleiro = !empty($_POST['isGoleiro']);
            if ($isGoleiro) {
                $attribute_array = adjustAttributes(true, $_POST['level'], 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, $_POST['reflexos'], $_POST['seguranca'], $_POST['saida_bola'], $_POST['jogo_aereo'], $_POST['lancamentos'], $_POST['penaltis']);
            } else {
                $attribute_array = adjustAttributes(false, $_POST['level'], $_POST['marcacao'], $_POST['desarme'], $_POST['visao'], $_POST['movimentacao'], $_POST['cruzamentos'], $_POST['cabeceamento'], $_POST['tecnica'], $_POST['controle'], $_POST['finalizacao'], $_POST['faroGol'], $_POST['velocidade'], $_POST['forca'], 0, 0, 0, 0, 0, 0);
            }

            if ($jogador->alterarAtributos($idJogador, $attribute_array, $isGoleiro)) {
                $is_success = true;
                $error_msg = "";
            } else {
                $is_success = false;
                $error_msg = "Falha ao salvar atributos do jogador";
            }
            $personalidade = $jogador->avaliarPersonalidade($idJogador);

            $infoAtualizado = $jogador->readInfo($idJogador);
            $perfis = $jogador->listarPerfis();
            $posAtualizada = str_pad((string)($infoAtualizado['stringPosicoes'] ?? ''), 15, '0');
            $isGoleiroAtual = ($posAtualizada[0] === '1');
            $aderenciaSalva = aderencia_avaliar(aderencia_extrair_atributos($infoAtualizado, $isGoleiroAtual), $posAtualizada, $perfis);
            $aderencia = $aderenciaSalva;
        } else {
            $isGoleiro = !empty($_POST['isGoleiro']);
            if ($isGoleiro) {
                $attribute_array = adjustAttributes(true, $_POST['level'], 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, $_POST['reflexos'], $_POST['seguranca'], $_POST['saida_bola'], $_POST['jogo_aereo'], $_POST['lancamentos'], $_POST['penaltis']);
            } else {
                $attribute_array = adjustAttributes(false, $_POST['level'], $_POST['marcacao'], $_POST['desarme'], $_POST['visao'], $_POST['movimentacao'], $_POST['cruzamentos'], $_POST['cabeceamento'], $_POST['tecnica'], $_POST['controle'], $_POST['finalizacao'], $_POST['faroGol'], $_POST['velocidade'], $_POST['forca'], 0, 0, 0, 0, 0, 0);
            }

            $personalidade = $jogador->avaliarPersonalidadeDinamica($attribute_array);

            if ($idJogador > 0) {
                $infoJogador = $jogador->readInfo($idJogador);
                if (!empty($infoJogador['nome'])) {
                    $perfis = $jogador->listarPerfis();
                    $posStr = str_pad((string)($infoJogador['stringPosicoes'] ?? ''), 15, '0');
                    $isGolSalvo = ($posStr[0] === '1');
                    $aderencia = aderencia_avaliar($attribute_array, $posStr, $perfis);
                    $aderenciaSalva = aderencia_avaliar(aderencia_extrair_atributos($infoJogador, $isGolSalvo), $posStr, $perfis);
                }
            }

            $is_success = true;
            $error_msg = "";
        }
    }
} else {
    $is_success = false;
    $error_msg = "Usuário não tem acesso para realizar essa ação";
}

$response = array_merge([
    'success' => $is_success,
    'attributeArray' => $attribute_array,
    'error' => $error_msg,
    'personalidade' => $personalidade,
    'aderencia' => $aderencia,
    'aderenciaSalva' => $aderenciaSalva,
], $extraResponse);

die(json_encode($response));
?>
