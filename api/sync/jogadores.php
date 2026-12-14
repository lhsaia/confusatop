<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once SYNC_BASE_ROOT . '/objetos/jogador.php';
require_once SYNC_BASE_ROOT . '/objetos/time.php';

$ctx = sync_require_auth(true);
/** @var PDO $db */
$db = $ctx['db'];
$body = $ctx['body'];

$dryRun = !empty($body['dry_run']);
$players = $body['players'] ?? [];
$clubs   = $body['clubs'] ?? [];

if (!is_array($players) || !is_array($clubs)) {
    sync_respond(400, ['ok' => false, 'error' => 'Campos players e clubs devem ser listas.']);
}

$jogadorObj = new Jogador($db);
$timeObj    = new Time($db);

$stmtFindPlayerExt   = $db->prepare("SELECT ID FROM jogador WHERE externalID = ? LIMIT 1");
$stmtFindPlayerExact = $db->prepare("SELECT ID FROM jogador WHERE LOWER(Nome) = LOWER(?) AND Nascimento = ? AND Pais = ? LIMIT 1");
$stmtSetPlayerDisp   = $db->prepare("UPDATE jogador SET disponibilidade = ?, data_falecimento = ? WHERE ID = ?");

$stmtFindClubExt     = $db->prepare("SELECT ID FROM clube WHERE externalID = ? LIMIT 1");
$stmtFindClubName    = $db->prepare("SELECT ID FROM clube WHERE LOWER(Nome) = LOWER(?) LIMIT 1");

$playerMap = [];
$clubMap   = [];
$createdPlayers = 0;
$existingPlayers = 0;
$createdClubs = 0;
$existingClubs = 0;
$errors = [];
$details = [];

foreach ($clubs as $cl) {
    if (!is_array($cl)) {
        continue;
    }
    $cuid = (int)($cl['club_uid'] ?? 0);
    $nome = trim((string)($cl['nome'] ?? ($cl['name'] ?? '')));
    $sigla = strtoupper(trim((string)($cl['sigla'] ?? ($cl['tri'] ?? ''))));
    $paisId = (int)($cl['pais_id'] ?? 3);
    if ($cuid <= 0 || $nome === '') {
        $errors[] = ['type' => 'club', 'club_uid' => $cuid, 'error' => 'club_uid ou nome inválido.'];
        continue;
    }

    $stmtFindClubExt->execute([$cuid]);
    $foundId = (int)($stmtFindClubExt->fetchColumn() ?: 0);
    if ($foundId <= 0) {
        $stmtFindClubName->execute([$nome]);
        $foundId = (int)($stmtFindClubName->fetchColumn() ?: 0);
    }

    if ($foundId > 0) {
        $existingClubs++;
        $clubMap[(string)$cuid] = $foundId;
        $details[] = ['type' => 'club', 'club_uid' => $cuid, 'nome' => $nome, 'status' => 'existing', 'confusa_top_id' => $foundId];
        continue;
    }

    if ($dryRun) {
        $createdClubs++;
        $details[] = ['type' => 'club', 'club_uid' => $cuid, 'nome' => $nome, 'status' => 'would_create', 'confusa_top_id' => null];
        continue;
    }

    $timeObj->nome = $nome;
    $timeObj->sigla = mb_substr($sigla !== '' ? $sigla : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $nome), 0, 3)), 0, 3);
    $timeObj->estadio = 0;
    $timeObj->escudo = '0.png';
    $timeObj->uniforme1cor1 = '#1e293b';
    $timeObj->uniforme1cor2 = '#ffffff';
    $timeObj->uniforme1cor3 = '#0f172a';
    $timeObj->uniforme2cor1 = '#ffffff';
    $timeObj->uniforme2cor2 = '#1e293b';
    $timeObj->uniforme2cor3 = '#cbd5e1';
    $timeObj->uniforme1 = method_exists($timeObj, 'uniforme1Padrao') ? $timeObj->uniforme1Padrao() : '0.png';
    $timeObj->uniforme2 = method_exists($timeObj, 'uniforme2Padrao') ? $timeObj->uniforme2Padrao() : '0.png';
    $timeObj->maxTorcedores = 20000;
    $timeObj->fidelidade = 5;
    $timeObj->pais = $paisId;
    $timeObj->liga = 0;
    $timeObj->sexo = 0;
    $timeObj->status = 0;
    $timeObj->mascote = '';
    $timeObj->externalID = $cuid;

    if ($timeObj->create()) {
        $newCid = (int)$db->lastInsertId();
        $createdClubs++;
        $clubMap[(string)$cuid] = $newCid;
        $details[] = ['type' => 'club', 'club_uid' => $cuid, 'nome' => $nome, 'status' => 'created', 'confusa_top_id' => $newCid];
    } else {
        $errors[] = ['type' => 'club', 'club_uid' => $cuid, 'nome' => $nome, 'error' => $timeObj->ultimo_erro ?: 'Falha ao criar clube.'];
    }
}

foreach ($players as $pl) {
    if (!is_array($pl)) {
        continue;
    }
    $puid = (int)($pl['player_uid'] ?? 0);
    $nome = trim((string)($pl['nome'] ?? ($pl['name'] ?? '')));
    $nascimento = trim((string)($pl['nascimento'] ?? '1990-06-15'));
    $paisId = (int)($pl['pais_id'] ?? 3);
    $stringPos = trim((string)($pl['stringPosicoes'] ?? '000000000100000'));
    $nivel = max(35, min(95, (int)($pl['nivel'] ?? 62)));
    $disp = (int)($pl['disponibilidade'] ?? -1);
    $dataFalec = isset($pl['data_falecimento']) && trim((string)$pl['data_falecimento']) !== ''
        ? trim((string)$pl['data_falecimento'])
        : null;
    $sexo = (int)($pl['sexo'] ?? 0);

    if ($puid <= 0 || $nome === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento)) {
        $errors[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'error' => 'Dados inválidos (player_uid, nome ou nascimento).'];
        continue;
    }
    if (!preg_match('/^[01]{15}$/', $stringPos)) {
        $stringPos = '000000000100000';
    }

    $stmtFindPlayerExt->execute([$puid]);
    $foundId = (int)($stmtFindPlayerExt->fetchColumn() ?: 0);
    if ($foundId <= 0) {
        $stmtFindPlayerExact->execute([$nome, $nascimento, $paisId]);
        $foundId = (int)($stmtFindPlayerExact->fetchColumn() ?: 0);
    }

    if ($foundId > 0) {
        $existingPlayers++;
        $playerMap[(string)$puid] = $foundId;
        $details[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'status' => 'existing', 'confusa_top_id' => $foundId];
        continue;
    }

    if ($dryRun) {
        $createdPlayers++;
        $details[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'status' => 'would_create', 'confusa_top_id' => null];
        continue;
    }

    $isGk = ($stringPos[0] === '1');
    $attrLine = max(1, min(20, (int)round($nivel / 5)));

    $jogadorObj->nomeJogador = $nome;
    $jogadorObj->nascimento = $nascimento;
    $jogadorObj->mentalidade = 1;
    $jogadorObj->cobradorFalta = 1;
    $jogadorObj->pais = $paisId;
    $jogadorObj->stringPosicoes = $stringPos;
    $jogadorObj->valor = 0;
    $jogadorObj->nivel = $nivel;
    $jogadorObj->determinacao = 5;
    $jogadorObj->determinacaoOriginal = 5;
    $jogadorObj->sexo = $sexo;
    $jogadorObj->externalID = $puid;

    if ($isGk) {
        $jogadorObj->reflexos = $attrLine;
        $jogadorObj->seguranca = $attrLine;
        $jogadorObj->saidas = $attrLine;
        $jogadorObj->jogoAereo = $attrLine;
        $jogadorObj->lancamentos = $attrLine;
        $jogadorObj->defesaPenaltis = $attrLine;
        $jogadorObj->visaoJogo = max(1, $attrLine - 4);
        $jogadorObj->velocidade = max(1, $attrLine - 3);
        $jogadorObj->forca = max(1, $attrLine - 2);
        $jogadorObj->marcacao = 0;
        $jogadorObj->desarme = 0;
        $jogadorObj->movimentacao = 0;
        $jogadorObj->cruzamentos = 0;
        $jogadorObj->cabeceamento = 0;
        $jogadorObj->tecnica = 0;
        $jogadorObj->controleBola = 0;
        $jogadorObj->finalizacao = 0;
        $jogadorObj->faroGol = 0;
    } else {
        $jogadorObj->marcacao = $attrLine;
        $jogadorObj->desarme = $attrLine;
        $jogadorObj->visaoJogo = $attrLine;
        $jogadorObj->movimentacao = $attrLine;
        $jogadorObj->cruzamentos = $attrLine;
        $jogadorObj->cabeceamento = $attrLine;
        $jogadorObj->tecnica = $attrLine;
        $jogadorObj->controleBola = $attrLine;
        $jogadorObj->finalizacao = $attrLine;
        $jogadorObj->faroGol = $attrLine;
        $jogadorObj->velocidade = $attrLine;
        $jogadorObj->forca = $attrLine;
        $jogadorObj->reflexos = 0;
        $jogadorObj->seguranca = 0;
        $jogadorObj->saidas = 0;
        $jogadorObj->jogoAereo = 0;
        $jogadorObj->lancamentos = 0;
        $jogadorObj->defesaPenaltis = 0;
    }

    try {
        if ($jogadorObj->create(true)) {
            $newId = (int)$jogadorObj->id;
            if ($newId <= 0) {
                $newId = (int)$db->lastInsertId();
            }
            if ($newId > 0) {
                $stmtSetPlayerDisp->execute([$disp, $dataFalec, $newId]);
            }
            $createdPlayers++;
            $playerMap[(string)$puid] = $newId;
            $details[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'status' => 'created', 'confusa_top_id' => $newId];
        } else {
            $errors[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'error' => 'Jogador::create() retornou falso.'];
        }
    } catch (\Throwable $e) {
        $errors[] = ['type' => 'player', 'player_uid' => $puid, 'nome' => $nome, 'error' => $e->getMessage()];
    }
}

sync_respond(200, [
    'ok'               => empty($errors),
    'dry_run'          => $dryRun,
    'created_players'  => $createdPlayers,
    'existing_players' => $existingPlayers,
    'created_clubs'    => $createdClubs,
    'existing_clubs'   => $existingClubs,
    'player_map'       => $playerMap,
    'club_map'         => $clubMap,
    'errors'           => $errors,
    'details'          => $details,
]);
