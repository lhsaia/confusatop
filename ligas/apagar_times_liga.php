<?php

if (!defined('LEAGUE_PURGE_NO_HTTP')) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/exclusao_audit.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/time.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/jogador.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/tecnico.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

    header('Content-Type: application/json; charset=utf-8');
}

function respostaLigaJson($payload, $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!defined('LEAGUE_PURGE_NO_HTTP')) {
    if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] != true || (int)($_SESSION['admin_status'] ?? 0) !== 1) {
        respostaLigaJson(['success' => false, 'error' => 'Acesso restrito a administradores.'], 403);
    }

    $action = isset($_POST['action']) ? (string)$_POST['action'] : (isset($_GET['action']) ? (string)$_GET['action'] : 'preview');
    $rawLigaId = isset($_POST['ligaId']) ? trim((string)$_POST['ligaId']) : (isset($_GET['ligaId']) ? trim((string)$_GET['ligaId']) : '');

    if ($rawLigaId === '' || !is_numeric($rawLigaId) || (int)$rawLigaId < 0) {
        respostaLigaJson(['success' => false, 'error' => 'ID de liga inválido.'], 400);
    }
    $idLiga = (int)$rawLigaId;

    $database = new Database();
    $db = $database->getConnection();
}

function executarLimpezaLiga($db, $idLiga, $action, $usuarioLogado = 0, $usernameLogado = '')
{
    $time = new Time($db);
    $jogador = new Jogador($db);
    $tecnico = new Tecnico($db);

    $stmtLiga = $db->prepare("SELECT nome FROM liga WHERE id = ? LIMIT 1");
    $stmtLiga->execute([(int)$idLiga]);
    $ligaNome = $stmtLiga->fetchColumn();
    if ($ligaNome === false) {
        if ((int)$idLiga === 0) {
            $ligaNome = 'Sem Liga (ID 0)';
        } else {
            return ['success' => false, 'error' => 'Liga não encontrada.'];
        }
    }

    $stmtClubes = $db->prepare("SELECT ID, Nome, TresLetras FROM clube WHERE liga = ? ORDER BY Nome ASC");
    $stmtClubes->execute([(int)$idLiga]);
    $clubes = $stmtClubes->fetchAll(PDO::FETCH_ASSOC);

    if ($action === 'preview') {
        $clubesElegiveis = [];
        $clubesBloqueados = [];
        $totalJogApagar = 0;
        $totalJogPreservar = 0;
        $totalTecApagar = 0;
        $totalTecPreservar = 0;
        $seenJogadores = [];
        $seenTecnicos = [];

        $stmtJogClube = $db->prepare("SELECT DISTINCT cj.jogador AS id, j.Nome AS nome FROM contratos_jogador cj INNER JOIN jogador j ON j.ID = cj.jogador WHERE cj.clube = ?");
        $stmtTecClube = $db->prepare("SELECT DISTINCT ct.tecnico AS id, t.Nome AS nome FROM contratos_tecnico ct INNER JOIN tecnico t ON t.ID = ct.tecnico WHERE ct.clube = ?");

        foreach ($clubes as $c) {
            $idClube = (int)$c['ID'];
            $nomeClube = (string)$c['Nome'];
            $check = $time->possivelApagar($idClube);

            if (empty($check['pode'])) {
                $clubesBloqueados[] = [
                    'id' => $idClube,
                    'nome' => $nomeClube,
                    'motivo' => (string)$check['motivo'],
                ];
                continue;
            }

            $jogApagar = 0;
            $jogPreservar = 0;
            $stmtJogClube->execute([$idClube]);
            while ($jRow = $stmtJogClube->fetch(PDO::FETCH_ASSOC)) {
                $idJog = (int)$jRow['id'];
                if ($idJog <= 0 || isset($seenJogadores[$idJog])) {
                    continue;
                }
                $seenJogadores[$idJog] = true;
                if ($jogador->possivelApagarComClube($idJog, $idClube)) {
                    $jogApagar++;
                    $totalJogApagar++;
                } else {
                    $jogPreservar++;
                    $totalJogPreservar++;
                }
            }

            $tecApagar = 0;
            $tecPreservar = 0;
            $stmtTecClube->execute([$idClube]);
            while ($tRow = $stmtTecClube->fetch(PDO::FETCH_ASSOC)) {
                $idTec = (int)$tRow['id'];
                if ($idTec <= 0 || isset($seenTecnicos[$idTec])) {
                    continue;
                }
                $seenTecnicos[$idTec] = true;
                if ($tecnico->possivelApagarComClube($idTec, $idClube)) {
                    $tecApagar++;
                    $totalTecApagar++;
                } else {
                    $tecPreservar++;
                    $totalTecPreservar++;
                }
            }

            $clubesElegiveis[] = [
                'id' => $idClube,
                'nome' => $nomeClube,
                'jogadores_apagar' => $jogApagar,
                'jogadores_preservar' => $jogPreservar,
                'tecnicos_apagar' => $tecApagar,
                'tecnicos_preservar' => $tecPreservar,
            ];
        }

        return [
            'success' => true,
            'liga_nome' => (string)$ligaNome,
            'total_clubes' => count($clubes),
            'clubes_elegiveis_count' => count($clubesElegiveis),
            'clubes_bloqueados_count' => count($clubesBloqueados),
            'jogadores_apagar_count' => $totalJogApagar,
            'jogadores_preservar_count' => $totalJogPreservar,
            'tecnicos_apagar_count' => $totalTecApagar,
            'tecnicos_preservar_count' => $totalTecPreservar,
            'clubes_elegiveis' => $clubesElegiveis,
            'clubes_bloqueados' => $clubesBloqueados,
        ];
    }

    // action === 'execute'
    $clubesApagados = [];
    $clubesBloqueados = [];
    $clubesErro = [];
    $jogadoresApagados = 0;
    $jogadoresPreservados = 0;
    $tecnicosApagados = 0;
    $tecnicosPreservados = 0;
    $errosDetalhes = [];

    $stmtJogIds = $db->prepare("SELECT DISTINCT cj.jogador AS id, j.Nome AS nome FROM contratos_jogador cj LEFT JOIN jogador j ON j.ID = cj.jogador WHERE cj.clube = ?");
    $stmtTecIds = $db->prepare("SELECT DISTINCT ct.tecnico AS id, t.Nome AS nome FROM contratos_tecnico ct LEFT JOIN tecnico t ON t.ID = ct.tecnico WHERE ct.clube = ?");

    foreach ($clubes as $c) {
        $idClube = (int)$c['ID'];
        $nomeClube = (string)$c['Nome'];
        $check = $time->possivelApagar($idClube);

        if (empty($check['pode'])) {
            $clubesBloqueados[] = [
                'id' => $idClube,
                'nome' => $nomeClube,
                'motivo' => (string)$check['motivo'],
            ];
            continue;
        }

        // Coletar jogadores e técnicos ligados ao clube antes de removê-lo
        $stmtJogIds->execute([$idClube]);
        $jogRows = $stmtJogIds->fetchAll(PDO::FETCH_ASSOC);

        $stmtTecIds->execute([$idClube]);
        $tecRows = $stmtTecIds->fetchAll(PDO::FETCH_ASSOC);

        if (!$time->apagar($idClube, $usuarioLogado, $usernameLogado)) {
            $errMsg = !empty($time->ultimo_erro) ? $time->ultimo_erro : 'Falha desconhecida ao apagar clube.';
            $clubesErro[] = [
                'id' => $idClube,
                'nome' => $nomeClube,
                'erro' => $errMsg,
            ];
            $errosDetalhes[] = "Clube {$nomeClube} (#{$idClube}): {$errMsg}";
            continue;
        }

        $clubesApagados[] = ['id' => $idClube, 'nome' => $nomeClube];

        foreach ($jogRows as $jr) {
            $idJog = (int)$jr['id'];
            if ($idJog <= 0) {
                continue;
            }
            $chkJ = $jogador->possivelApagarDetalhado($idJog);
            if (!empty($chkJ['pode'])) {
                if ($jogador->apagar($idJog, $usuarioLogado, $usernameLogado)) {
                    $jogadoresApagados++;
                } else {
                    $jogadoresPreservados++;
                    $errosDetalhes[] = "Jogador " . ($jr['nome'] ?: "#{$idJog}") . ": " . ($jogador->ultimo_erro ?: 'falha ao apagar');
                }
            } else {
                $jogadoresPreservados++;
            }
        }

        foreach ($tecRows as $tr) {
            $idTec = (int)$tr['id'];
            if ($idTec <= 0) {
                continue;
            }
            $chkT = $tecnico->possivelApagarDetalhado($idTec);
            if (!empty($chkT['pode'])) {
                if ($tecnico->apagar($idTec, $usuarioLogado, $usernameLogado)) {
                    $tecnicosApagados++;
                } else {
                    $tecnicosPreservados++;
                    $errosDetalhes[] = "Técnico " . ($tr['nome'] ?: "#{$idTec}") . ": " . ($tecnico->ultimo_erro ?: 'falha ao apagar');
                }
            } else {
                $tecnicosPreservados++;
            }
        }
    }

    return [
        'success' => true,
        'liga_nome' => (string)$ligaNome,
        'clubes_apagados_count' => count($clubesApagados),
        'clubes_bloqueados_count' => count($clubesBloqueados),
        'clubes_erro_count' => count($clubesErro),
        'jogadores_apagados_count' => $jogadoresApagados,
        'jogadores_preservados_count' => $jogadoresPreservados,
        'tecnicos_apagados_count' => $tecnicosApagados,
        'tecnicos_preservados_count' => $tecnicosPreservados,
        'clubes_apagados' => $clubesApagados,
        'clubes_bloqueados' => $clubesBloqueados,
        'clubes_erro' => $clubesErro,
        'erros_detalhes' => $errosDetalhes,
    ];
}

if (!defined('LEAGUE_PURGE_NO_HTTP')) {
    if ($action === 'preview') {
        $res = executarLimpezaLiga($db, $idLiga, 'preview');
        respostaLigaJson($res, !empty($res['success']) ? 200 : 404);
    }

    if ($action === 'execute') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            respostaLigaJson(['success' => false, 'error' => 'Método não permitido.'], 405);
        }
        if (!validarExclusaoCsrfToken()) {
            respostaLigaJson(['success' => false, 'error' => 'Token de segurança (CSRF) inválido ou expirado. Recarregue a página e tente novamente.'], 403);
        }
        $confirmText = isset($_POST['confirm_text']) ? trim((string)$_POST['confirm_text']) : '';
        if ($confirmText !== 'APAGAR') {
            respostaLigaJson(['success' => false, 'error' => 'Confirmação inválida. Digite APAGAR para executar a exclusão.'], 400);
        }

        $usuarioLogado = (int)($_SESSION['user_id'] ?? 0);
        $usernameLogado = (string)($_SESSION['username'] ?? 'admin');

        $res = executarLimpezaLiga($db, $idLiga, 'execute', $usuarioLogado, $usernameLogado);
        if (!empty($res['success']) && !empty($res['clubes_apagados_count'])) {
            $usuario = new Usuario($db);
            $usuario->atualizarAlteracao($usuarioLogado);
        }

        respostaLigaJson($res, !empty($res['success']) ? 200 : 404);
    }

    respostaLigaJson(['success' => false, 'error' => 'Ação inválida.'], 400);
}
