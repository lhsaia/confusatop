<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';

$ctx = sync_require_auth(true);
/** @var PDO $db */
$db = $ctx['db'];
$userId = $ctx['user_id'];
$body = $ctx['body'];

$dryRun = !empty($body['dry_run']);
$mode = (string)($body['mode'] ?? 'skip_existing');
if (!in_array($mode, ['skip_existing', 'fill_missing_details'], true)) {
    sync_respond(400, ['ok' => false, 'error' => 'Modo inválido. Sobrescrita de jogos existentes é proibida para proteger súmulas .hyl. Use skip_existing ou fill_missing_details.']);
}

$games = $body['games'] ?? [];
if (!is_array($games)) {
    sync_respond(400, ['ok' => false, 'error' => 'Campo games deve ser uma lista.']);
}

$stmtFind = $db->prepare("SELECT id, path, simulador_interno FROM jogos_clube WHERE timeA_id = ? AND timeB_id = ? AND data = ? LIMIT 1");
$stmtInsertGame = $db->prepare("
    INSERT INTO jogos_clube
        (timeA_id, timeA_nome, timeA_gols, timeB_id, timeB_nome, timeB_gols,
         timeA_penaltis, timeB_penaltis, data, competicao_id, estadio_nome,
         estadio_id, fase, competicao_tipo, dono, status, simulador_interno, neutro, tipo_times)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, ?, 0)
");
$stmtCountEv  = $db->prepare("SELECT COUNT(*) FROM jogos_clube_eventos WHERE id_jogo = ?");
$stmtCountEsc = $db->prepare("SELECT COUNT(*) FROM jogos_clube_escalacao WHERE id_partida = ?");
$stmtInsEv    = $db->prepare("
    INSERT INTO jogos_clube_eventos
        (id_jogo, tempo, minutos, tipo, id_jogador, nome_jogador, id_time, nome_time)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");
$stmtInsEsc   = $db->prepare("
    INSERT INTO jogos_clube_escalacao
        (id_partida, id_time, nome_time, id_jogador, nome_jogador, numero, posicao,
         titular, entrada_tempo, entrada_minuto, saida_tempo, saida_minuto)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$inserted = 0;
$updated  = 0;
$skipped  = 0;
$protectedHyl = 0;
$eventsInserted  = 0;
$lineupsInserted = 0;
$errors = [];

$calcHalf = static function ($minute): int {
    if ($minute === null || $minute === '' || (int)$minute <= 0) {
        return 0;
    }
    return ((int)$minute <= 45) ? 1 : 2;
};

foreach ($games as $g) {
    if (!is_array($g)) {
        continue;
    }
    $matchUid  = $g['match_uid'] ?? null;
    $aId       = (int)($g['timeA_id'] ?? 0);
    $aNome     = trim((string)($g['timeA_nome'] ?? ''));
    $aGols     = (int)($g['timeA_gols'] ?? 0);
    $bId       = (int)($g['timeB_id'] ?? 0);
    $bNome     = trim((string)($g['timeB_nome'] ?? ''));
    $bGols     = (int)($g['timeB_gols'] ?? 0);
    $aPen      = ($g['timeA_penaltis'] !== null && $g['timeA_penaltis'] !== '') ? (int)$g['timeA_penaltis'] : null;
    $bPen      = ($g['timeB_penaltis'] !== null && $g['timeB_penaltis'] !== '') ? (int)$g['timeB_penaltis'] : null;
    $data      = trim((string)($g['data'] ?? ''));
    $compId    = (int)($g['competicao_id'] ?? 0);
    $compTipo  = (int)($g['competicao_tipo'] ?? 0);
    $fase      = (int)($g['fase'] ?? 0);
    $estNome   = trim((string)($g['estadio_nome'] ?? ''));
    $estId     = (int)($g['estadio_id'] ?? 0);
    $neutro    = !empty($g['neutro']) ? 1 : 0;
    $eventos   = is_array($g['eventos'] ?? null) ? $g['eventos'] : [];
    $escalacao = is_array($g['escalacao'] ?? null) ? $g['escalacao'] : [];

    if ($aId <= 0 || $bId <= 0 || $compId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        $errors[] = ['match_uid' => $matchUid, 'error' => 'Campos obrigatórios inválidos (timeA_id, timeB_id, competicao_id ou data).'];
        continue;
    }

    $stmtFind->execute([$aId, $bId, $data]);
    $existingRow = $stmtFind->fetch(PDO::FETCH_ASSOC);
    $existingId = $existingRow ? (int)$existingRow['id'] : 0;
    $isHylProtected = $existingRow && (
        !empty(trim((string)($existingRow['path'] ?? ''))) ||
        (int)($existingRow['simulador_interno'] ?? 0) === 1
    );

    if ($existingId > 0 && $isHylProtected) {
        $protectedHyl++;
        $skipped++;
        continue;
    }

    if ($existingId > 0 && $mode === 'skip_existing') {
        $skipped++;
        continue;
    }

    if ($dryRun) {
        if ($existingId > 0) {
            $stmtCountEv->execute([$existingId]);
            $evCnt = (int)$stmtCountEv->fetchColumn();
            $stmtCountEsc->execute([$existingId]);
            $escCnt = (int)$stmtCountEsc->fetchColumn();
            if (($evCnt === 0 && !empty($eventos)) || ($escCnt === 0 && !empty($escalacao))) {
                $updated++;
                if ($evCnt === 0) $eventsInserted += count($eventos);
                if ($escCnt === 0) $lineupsInserted += count($escalacao);
            } else {
                $skipped++;
            }
        } else {
            $inserted++;
            $eventsInserted += count($eventos);
            $lineupsInserted += count($escalacao);
        }
        continue;
    }

    try {
        $db->beginTransaction();

        if ($existingId > 0) {
            $idJogo = $existingId;
            $stmtCountEv->execute([$idJogo]);
            $needEv = ((int)$stmtCountEv->fetchColumn() === 0) && !empty($eventos);
            $stmtCountEsc->execute([$idJogo]);
            $needEsc = ((int)$stmtCountEsc->fetchColumn() === 0) && !empty($escalacao);
            if (!$needEv && !$needEsc) {
                $db->commit();
                $skipped++;
                continue;
            }
            $writeEv  = $needEv;
            $writeEsc = $needEsc;
            $updated++;
        } else {
            $stmtInsertGame->execute([
                $aId, $aNome, $aGols, $bId, $bNome, $bGols,
                $aPen, $bPen, $data, $compId, $estNome,
                $estId, $fase, $compTipo, $userId, $neutro
            ]);
            $idJogo = (int)$db->lastInsertId();
            $inserted++;
            $writeEv  = !empty($eventos);
            $writeEsc = !empty($escalacao);
        }

        if ($writeEv) {
            foreach ($eventos as $ev) {
                $min = ($ev['minutos'] !== null && $ev['minutos'] !== '' && is_numeric($ev['minutos']))
                    ? (int)$ev['minutos']
                    : null;
                $tempo = isset($ev['tempo']) && (int)$ev['tempo'] > 0
                    ? (int)$ev['tempo']
                    : (($min !== null && $min > 45) ? 2 : 1);
                $tipo = (int)($ev['tipo'] ?? 1);
                $pid  = (int)($ev['id_jogador'] ?? 0);
                $pnom = mb_substr(trim((string)($ev['nome_jogador'] ?? '')), 0, 40, 'UTF-8');
                $tid  = (int)($ev['id_time'] ?? 0);
                $tnom = trim((string)($ev['nome_time'] ?? ''));
                $stmtInsEv->execute([$idJogo, $tempo, $min, $tipo, $pid, $pnom, $tid, $tnom]);
                $eventsInserted++;
            }
        }

        if ($writeEsc) {
            foreach ($escalacao as $p) {
                $tid   = (int)($p['id_time'] ?? 0);
                $tnom  = trim((string)($p['nome_time'] ?? ''));
                $pid   = (int)($p['id_jogador'] ?? 0);
                $pnom  = mb_substr(trim((string)($p['nome_jogador'] ?? '')), 0, 40, 'UTF-8');
                $num   = isset($p['numero']) && is_numeric($p['numero']) ? (int)$p['numero'] : null;
                $pos   = mb_substr(trim((string)($p['posicao'] ?? '')), 0, 10, 'UTF-8');
                $tit   = !empty($p['titular']) ? 1 : 0;
                $enMin = (isset($p['entrada_minuto']) && $p['entrada_minuto'] !== '' && is_numeric($p['entrada_minuto']))
                    ? (int)$p['entrada_minuto']
                    : null;
                $saMin = (isset($p['saida_minuto']) && $p['saida_minuto'] !== '' && is_numeric($p['saida_minuto']))
                    ? (int)$p['saida_minuto']
                    : null;
                $enTmp = $calcHalf($enMin);
                $saTmp = $calcHalf($saMin);
                $stmtInsEsc->execute([
                    $idJogo, $tid, $tnom, $pid, $pnom, $num, $pos,
                    $tit, $enTmp, $enMin, $saTmp, $saMin
                ]);
                $lineupsInserted++;
            }
        }

        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $errors[] = ['match_uid' => $matchUid, 'error' => $e->getMessage()];
    }
}

sync_respond(200, [
    'ok'               => empty($errors),
    'dry_run'          => $dryRun,
    'mode'             => $mode,
    'inserted'         => $inserted,
    'updated'          => $updated,
    'skipped'          => $skipped,
    'protected_hyl'    => $protectedHyl,
    'events_inserted'  => $eventsInserted,
    'lineups_inserted' => $lineupsInserted,
    'errors'           => $errors,
]);
