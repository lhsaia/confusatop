<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';

$ctx = sync_require_auth(false);
/** @var PDO $db */
$db = $ctx['db'];
$userId = $ctx['user_id'];
$isAdmin = $ctx['is_admin'];
$body = $ctx['body'];

$action = (string)($body['action'] ?? ($_GET['action'] ?? 'meta'));

if ($action === 'meta' || $action === 'summary') {
    if ($isAdmin) {
        $stmtLigas = $db->query("
            SELECT l.id, l.nome, l.pais, COALESCE(p.nome, '') AS pais_nome
            FROM liga l
            LEFT JOIN paises p ON p.id = l.pais
            ORDER BY l.nome ASC
        ");
        $stmtCopas = $db->query("
            SELECT id, nome, dono
            FROM campeonatos_clube
            ORDER BY nome ASC
        ");
    } else {
        $stmtLigas = $db->prepare("
            SELECT l.id, l.nome, l.pais, COALESCE(p.nome, '') AS pais_nome
            FROM liga l
            INNER JOIN paises p ON p.id = l.pais
            WHERE p.dono = :dono OR p.dono = 0
            ORDER BY l.nome ASC
        ");
        $stmtLigas->execute([':dono' => $userId]);

        $stmtCopas = $db->prepare("
            SELECT id, nome, dono
            FROM campeonatos_clube
            WHERE dono = :dono OR dono = 0
            ORDER BY nome ASC
        ");
        $stmtCopas->execute([':dono' => $userId]);
    }

    $stmtPaises = $db->query("SELECT id, nome, bandeira FROM paises ORDER BY nome ASC");

    sync_respond(200, [
        'ok'          => true,
        'user_id'     => $userId,
        'is_admin'    => $isAdmin,
        'server_time' => date('Y-m-d H:i:s'),
        'ligas'       => $stmtLigas->fetchAll(PDO::FETCH_ASSOC),
        'copas'       => $stmtCopas->fetchAll(PDO::FETCH_ASSOC),
        'paises'      => $stmtPaises->fetchAll(PDO::FETCH_ASSOC),
    ]);
}

if ($action === 'check_matches') {
    $matches = $body['matches'] ?? [];
    if (!is_array($matches)) {
        sync_respond(400, ['ok' => false, 'error' => 'Campo matches deve ser uma lista.']);
    }

    $stmtFind = $db->prepare("
        SELECT id, timeA_gols, timeB_gols, competicao_id, competicao_tipo,
               path, simulador_interno,
               (SELECT COUNT(*) FROM jogos_clube_eventos e WHERE e.id_jogo = j.id) AS ev_cnt,
               (SELECT COUNT(*) FROM jogos_clube_escalacao s WHERE s.id_partida = j.id) AS esc_cnt
        FROM jogos_clube j
        WHERE j.timeA_id = ? AND j.timeB_id = ? AND j.data = ?
        LIMIT 1
    ");

    $existing = [];
    foreach ($matches as $m) {
        if (!is_array($m)) {
            continue;
        }
        $key = (string)($m['key'] ?? '');
        $aId = (int)($m['timeA_id'] ?? 0);
        $bId = (int)($m['timeB_id'] ?? 0);
        $dt  = trim((string)($m['data'] ?? ''));
        if ($key === '' || $aId <= 0 || $bId <= 0 || $dt === '') {
            continue;
        }
        $stmtFind->execute([$aId, $bId, $dt]);
        $row = $stmtFind->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $existing[$key] = [
                'id'              => (int)$row['id'],
                'timeA_gols'      => (int)$row['timeA_gols'],
                'timeB_gols'      => (int)$row['timeB_gols'],
                'competicao_id'   => (int)$row['competicao_id'],
                'competicao_tipo' => (int)$row['competicao_tipo'],
                'has_hyl'         => (!empty(trim((string)($row['path'] ?? ''))) || (int)($row['simulador_interno'] ?? 0) === 1),
                'has_events'      => ((int)$row['ev_cnt']) > 0,
                'has_lineups'     => ((int)$row['esc_cnt']) > 0,
                'events_count'    => (int)$row['ev_cnt'],
                'lineups_count'   => (int)$row['esc_cnt'],
            ];
        }
    }

    sync_respond(200, [
        'ok'       => true,
        'checked'  => count($matches),
        'existing' => $existing,
    ]);
}

if ($action === 'check_players') {
    $players = $body['players'] ?? [];
    $clubs   = $body['clubs'] ?? [];
    if (!is_array($players) || !is_array($clubs)) {
        sync_respond(400, ['ok' => false, 'error' => 'Campos players e clubs devem ser listas.']);
    }

    $stmtByExt = $db->prepare("SELECT ID, Nome, Nascimento, Pais, disponibilidade FROM jogador WHERE externalID = ? LIMIT 1");
    $stmtExact = $db->prepare("
        SELECT j.ID, j.Nome, j.Nascimento, j.Pais, COALESCE(p.bandeira, '') AS bandeira,
               j.disponibilidade, COALESCE(cl.Nome, '') AS clube_atual, COALESCE(cl.ID, 0) AS clube_id
        FROM jogador j
        LEFT JOIN paises p ON p.id = j.Pais
        LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
        LEFT JOIN clube cl ON cl.ID = cj.clube
        WHERE LOWER(j.Nome) = LOWER(?)
        ORDER BY j.ID ASC
        LIMIT 8
    ");
    $stmtLike = $db->prepare("
        SELECT j.ID, j.Nome, j.Nascimento, j.Pais, COALESCE(p.bandeira, '') AS bandeira,
               j.disponibilidade, COALESCE(cl.Nome, '') AS clube_atual, COALESCE(cl.ID, 0) AS clube_id
        FROM jogador j
        LEFT JOIN paises p ON p.id = j.Pais
        LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
        LEFT JOIN clube cl ON cl.ID = cj.clube
        WHERE j.Nome LIKE ?
        ORDER BY j.ID ASC
        LIMIT 5
    ");

    $playersOut = [];
    foreach ($players as $pl) {
        if (!is_array($pl)) {
            continue;
        }
        $puid = (int)($pl['player_uid'] ?? 0);
        $name = trim((string)($pl['name'] ?? ''));
        if ($puid <= 0 || $name === '') {
            continue;
        }

        $extRow = null;
        $stmtByExt->execute([$puid]);
        $extFound = $stmtByExt->fetch(PDO::FETCH_ASSOC);
        if ($extFound) {
            $extRow = [
                'id'              => (int)$extFound['ID'],
                'nome'            => $extFound['Nome'],
                'nascimento'      => $extFound['Nascimento'],
                'pais'            => (int)$extFound['Pais'],
                'disponibilidade' => (int)$extFound['disponibilidade'],
            ];
        }

        $stmtExact->execute([$name]);
        $matches = $stmtExact->fetchAll(PDO::FETCH_ASSOC);
        if (empty($matches) && mb_strlen($name, 'UTF-8') >= 4) {
            $stmtLike->execute(['%' . $name . '%']);
            $matches = $stmtLike->fetchAll(PDO::FETCH_ASSOC);
        }

        $formatted = [];
        foreach ($matches as $m) {
            $formatted[] = [
                'id'              => (int)$m['ID'],
                'nome'            => $m['Nome'],
                'nascimento'      => $m['Nascimento'],
                'pais'            => (int)$m['Pais'],
                'bandeira'        => $m['bandeira'],
                'disponibilidade' => (int)$m['disponibilidade'],
                'clube_atual'     => $m['clube_atual'],
                'clube_id'        => (int)$m['clube_id'],
            ];
        }

        $playersOut[(string)$puid] = [
            'external_match' => $extRow,
            'candidates'     => $formatted,
        ];
    }

    $stmtClubExt = $db->prepare("SELECT ID, Nome, Pais FROM clube WHERE externalID = ? LIMIT 1");
    $stmtClubName = $db->prepare("
        SELECT c.ID, c.Nome, c.Pais, COALESCE(p.nome, '') AS pais_nome
        FROM clube c
        LEFT JOIN paises p ON p.id = c.Pais
        WHERE LOWER(c.Nome) = LOWER(?) OR c.Nome LIKE ?
        LIMIT 5
    ");

    $clubsOut = [];
    foreach ($clubs as $cl) {
        if (!is_array($cl)) {
            continue;
        }
        $cuid = (int)($cl['club_uid'] ?? 0);
        $cname = trim((string)($cl['name'] ?? ''));
        if ($cuid <= 0 || $cname === '') {
            continue;
        }
        $stmtClubExt->execute([$cuid]);
        $extFound = $stmtClubExt->fetch(PDO::FETCH_ASSOC);
        $stmtClubName->execute([$cname, '%' . $cname . '%']);
        $cands = $stmtClubName->fetchAll(PDO::FETCH_ASSOC);
        $clubsOut[(string)$cuid] = [
            'external_match' => $extFound ? ['id' => (int)$extFound['ID'], 'nome' => $extFound['Nome'], 'pais' => (int)$extFound['Pais']] : null,
            'candidates'     => array_map(static function ($r) {
                return ['id' => (int)$r['ID'], 'nome' => $r['Nome'], 'pais' => (int)$r['Pais'], 'pais_nome' => $r['pais_nome']];
            }, $cands),
        ];
    }

    sync_respond(200, [
        'ok'      => true,
        'players' => $playersOut,
        'clubs'   => $clubsOut,
    ]);
}

if ($action === 'check_transfers') {
    $playerIds = $body['player_ids'] ?? [];
    if (!is_array($playerIds)) {
        sync_respond(400, ['ok' => false, 'error' => 'Campo player_ids deve ser uma lista.']);
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $playerIds), static fn($v) => $v > 0)));
    if (empty($ids)) {
        sync_respond(200, ['ok' => true, 'transfers' => [], 'contracts' => []]);
    }

    $transfersByPlayer = [];
    $contractsByPlayer = [];

    foreach (array_chunk($ids, 200) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));

        $stmtT = $db->prepare("
            SELECT ID, jogador, clubeOrigem, clubeDestino, valor, data, dataConclusao, emprestimo
            FROM transferencias
            WHERE status_execucao = 1 AND jogador IN ({$ph})
            ORDER BY COALESCE(NULLIF(dataConclusao, '0000-00-00 00:00:00'), data) ASC, ID ASC
        ");
        $stmtT->execute($chunk);
        while ($row = $stmtT->fetch(PDO::FETCH_ASSOC)) {
            $jid = (string)(int)$row['jogador'];
            $transfersByPlayer[$jid][] = [
                'id'            => (int)$row['ID'],
                'clube_origem'  => (int)$row['clubeOrigem'],
                'clube_destino' => (int)$row['clubeDestino'],
                'valor'         => (float)$row['valor'],
                'data'          => substr((string)($row['dataConclusao'] && $row['dataConclusao'] !== '0000-00-00 00:00:00' ? $row['dataConclusao'] : $row['data']), 0, 10),
                'emprestimo'    => (int)$row['emprestimo'],
            ];
        }

        $stmtC = $db->prepare("
            SELECT jogador, clube
            FROM contratos_jogador
            WHERE tipoContrato = 0 AND jogador IN ({$ph})
        ");
        $stmtC->execute($chunk);
        while ($row = $stmtC->fetch(PDO::FETCH_ASSOC)) {
            $contractsByPlayer[(string)(int)$row['jogador']] = (int)$row['clube'];
        }
    }

    sync_respond(200, [
        'ok'        => true,
        'transfers' => $transfersByPlayer,
        'contracts' => $contractsByPlayer,
    ]);
}

sync_respond(400, ['ok' => false, 'error' => 'Ação desconhecida em status.php: ' . $action]);
