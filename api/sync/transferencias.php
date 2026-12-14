<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once SYNC_BASE_ROOT . '/objetos/jogador.php';

const MAX_ALLOWED_DATE_EXCLUSIVE = '2018-07-01';

$ctx = sync_require_auth(true);
/** @var PDO $db */
$db = $ctx['db'];
$body = $ctx['body'];

$dryRun = !empty($body['dry_run']);
$transfers = $body['transfers'] ?? [];
if (!is_array($transfers)) {
    sync_respond(400, ['ok' => false, 'error' => 'Campo transfers deve ser uma lista.']);
}

$jogadorObj = new Jogador($db);

$stmtPlayerExists = $db->prepare("SELECT ID FROM jogador WHERE ID = ? LIMIT 1");
$stmtDup = $db->prepare("
    SELECT ID
    FROM transferencias
    WHERE jogador = ?
      AND clubeOrigem = ?
      AND clubeDestino = ?
      AND status_execucao = 1
      AND ABS(DATEDIFF(COALESCE(NULLIF(dataConclusao, '0000-00-00 00:00:00'), data), ?)) <= 120
    LIMIT 1
");

$inserted = 0;
$skipped  = 0;
$blocked  = 0;
$errors   = [];

foreach ($transfers as $tr) {
    if (!is_array($tr)) {
        continue;
    }
    $key        = $tr['key'] ?? null;
    $idJogador  = (int)($tr['id_jogador'] ?? 0);
    $origem     = (int)($tr['clube_origem'] ?? 0);
    $destino    = (int)($tr['clube_destino'] ?? 0);
    $valor      = (float)($tr['valor'] ?? 0.0);
    $data       = trim((string)($tr['data'] ?? ''));
    $emprestimo = (int)($tr['emprestimo'] ?? 0);

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        $errors[] = ['key' => $key, 'error' => "Data inválida: '{$data}' (esperado YYYY-MM-DD)."];
        continue;
    }

    if ($data >= MAX_ALLOWED_DATE_EXCLUSIVE) {
        $blocked++;
        $errors[] = [
            'key'   => $key,
            'error' => "Data bloqueada ({$data}): transferências em ou após " . MAX_ALLOWED_DATE_EXCLUSIVE . " não são permitidas.",
        ];
        continue;
    }

    if ($idJogador <= 0 || $origem === $destino || ($origem <= 0 && $destino <= 0)) {
        $errors[] = ['key' => $key, 'error' => 'IDs de jogador/clubes inválidos na transferência.'];
        continue;
    }

    $stmtPlayerExists->execute([$idJogador]);
    if (!$stmtPlayerExists->fetchColumn()) {
        $errors[] = ['key' => $key, 'error' => "Jogador ID {$idJogador} não encontrado no confusa.top."];
        continue;
    }

    $stmtDup->execute([$idJogador, $origem, $destino, $data]);
    if ($stmtDup->fetchColumn()) {
        $skipped++;
        continue;
    }

    if ($dryRun) {
        $inserted++;
        continue;
    }

    try {
        $dataFull = $data . ' 00:00:00';
        if ($jogadorObj->adicionarTransferenciaHistorica($idJogador, $origem, $destino, $valor, $dataFull, $emprestimo)) {
            $inserted++;
        } else {
            $errors[] = ['key' => $key, 'error' => 'Falha ao inserir transferência histórica.'];
        }
    } catch (\Throwable $e) {
        $errors[] = ['key' => $key, 'error' => $e->getMessage()];
    }
}

sync_respond(200, [
    'ok'       => empty($errors) && $blocked === 0,
    'dry_run'  => $dryRun,
    'inserted' => $inserted,
    'skipped'  => $skipped,
    'blocked'  => $blocked,
    'errors'   => $errors,
]);
