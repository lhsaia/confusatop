<?php

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo "Este utilitário deve ser executado apenas via linha de comando (CLI).\n";
    exit(1);
}

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/media_auditor.php';

$options = getopt('', [
    'summary',
    'category:',
    'min-months:',
    'grace-days:',
    'limit:',
    'quarantine',
    'list-quarantine',
    'min-quarantine-days:',
    'restore:',
    'purge',
    'confirm:',
    'help',
]);

if ($options === false || isset($options['help'])) {
    echo "CONFUSA.top - Auditoria de Mídia Órfã & Quarentena (CLI)\n\n";
    echo "Uso:\n";
    echo "  php utils/auditar_imagens.php --summary [--min-months=6] [--grace-days=7]\n";
    echo "  php utils/auditar_imagens.php --category=KEY [--min-months=6] [--grace-days=7] [--limit=50]\n";
    echo "  php utils/auditar_imagens.php --quarantine --category=KEY [--min-months=6] [--grace-days=7] [--limit=50]\n";
    echo "  php utils/auditar_imagens.php --list-quarantine [--category=KEY] [--min-quarantine-days=0] [--limit=50]\n";
    echo "  php utils/auditar_imagens.php --restore=REL_PATH\n";
    echo "  php utils/auditar_imagens.php --purge --confirm=EXCLUIR [--category=KEY] [--min-quarantine-days=30] [--limit=50]\n\n";
    echo "Exemplos:\n";
    echo "  php utils/auditar_imagens.php --summary --min-months=6\n";
    echo "  php utils/auditar_imagens.php --category=escudos --min-months=12 --limit=50\n";
    echo "  php utils/auditar_imagens.php --quarantine --category=escudos --min-months=12 --limit=50\n";
    echo "  php utils/auditar_imagens.php --restore=images/escudos/exemplo.png\n";
    echo "  php utils/auditar_imagens.php --purge --confirm=EXCLUIR --min-quarantine-days=30 --limit=50\n";
    exit(0);
}

function cliFormatBytes($bytes)
{
    $b = (float)$bytes;
    if ($b < 1024) {
        return ((int)$b) . ' B';
    }
    $kb = $b / 1024;
    if ($kb < 1024) {
        return number_format($kb, 1, '.', '') . ' KB';
    }
    $mb = $kb / 1024;
    if ($mb < 1024) {
        return number_format($mb, 2, '.', '') . ' MB';
    }
    return number_format($mb / 1024, 2, '.', '') . ' GB';
}

function cliCreateAuditor($connectDbs)
{
    $docRoot = $_SERVER['DOCUMENT_ROOT'];
    $mainDb = null;
    $octaDb = null;
    $mainErr = '';
    $octaErr = '';

    if ($connectDbs) {
        require_once $docRoot . '/config/database.php';
        require_once $docRoot . '/octamotor/config/database.php';

        try {
            $database = new Database();
            $mainDb = $database->getConnection();
        } catch (Throwable $e) {
            $mainDb = null;
            $mainErr = $e->getMessage();
        }

        try {
            ob_start();
            $octaDatabase = new OctamotorDatabase();
            $octaDb = $octaDatabase->getConnection();
            $octaOut = trim((string)ob_get_clean());
            if (!$octaDb instanceof PDO) {
                $octaErr = $octaOut !== '' ? $octaOut : 'Conexão com banco Octamotor indisponível.';
            }
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $octaDb = null;
            $octaErr = $e->getMessage();
        }
    }

    return new MediaAuditor($mainDb, $octaDb, $docRoot, $mainErr, $octaErr);
}

$minMonths = isset($options['min-months']) ? max(0, (int)$options['min-months']) : 6;
$graceDays = isset($options['grace-days']) ? max(7, (int)$options['grace-days']) : 7;
$limit = isset($options['limit']) ? max(1, min(200, (int)$options['limit'])) : 50;
$minQDays = isset($options['min-quarantine-days']) ? max(0, (int)$options['min-quarantine-days']) : 0;
$category = isset($options['category']) ? trim((string)$options['category']) : '';

// 1. --restore=REL_PATH
if (isset($options['restore'])) {
    $rel = trim((string)$options['restore']);
    $auditor = cliCreateAuditor(false);
    $res = $auditor->restoreFiles([$rel], 'cli', 0);
    if (!empty($res['restored'])) {
        echo "[OK] Restaurado: " . implode(', ', $res['restored']) . " (" . cliFormatBytes($res['restored_bytes']) . ")\n";
        exit(0);
    }
    foreach ($res['skipped'] as $s) {
        echo "[IGNORADO] {$s}\n";
    }
    foreach ($res['errors'] as $e) {
        echo "[ERRO] {$e}\n";
    }
    exit(1);
}

// 2. --list-quarantine
if (isset($options['list-quarantine'])) {
    $auditor = cliCreateAuditor(false);
    $qData = $auditor->listQuarantined([
        'category' => $category !== '' ? $category : 'all',
        'min_quarantine_days' => $minQDays,
        'sort' => 'q_oldest',
        'page' => 1,
        'per_page' => $limit,
    ]);

    echo "=== QUARENTENA REVERSÍVEL ===\n";
    echo "Total na quarentena: {$qData['total_all']} | Filtrados: {$qData['total_filtered']} (" . cliFormatBytes($qData['total_filtered_bytes']) . ")\n";
    echo str_repeat('-', 96) . "\n";
    foreach ($qData['items'] as $item) {
        printf(
            "%-48s | %9s | %3dd em quarentena | por: %s\n",
            $item['rel_path'],
            cliFormatBytes($item['size_bytes']),
            $item['quarantined_days'],
            $item['quarantined_by']
        );
    }
    exit(0);
}

// 3. --purge
if (isset($options['purge'])) {
    $confirm = isset($options['confirm']) ? trim((string)$options['confirm']) : '';
    if ($confirm !== 'EXCLUIR') {
        echo "[ERRO] Para excluir definitivamente da quarentena, informe --confirm=EXCLUIR.\n";
        exit(1);
    }
    if (!isset($options['min-quarantine-days'])) {
        $minQDays = 30;
    }

    $auditor = cliCreateAuditor(false);
    $qData = $auditor->listQuarantined([
        'category' => $category !== '' ? $category : 'all',
        'min_quarantine_days' => $minQDays,
        'sort' => 'q_oldest',
        'page' => 1,
        'per_page' => $limit,
    ]);

    $paths = [];
    foreach ($qData['items'] as $it) {
        $paths[] = $it['rel_path'];
    }

    if (empty($paths)) {
        echo "Nenhum arquivo em quarentena elegível para exclusão (mínimo: {$minQDays} dias).\n";
        exit(0);
    }

    $res = $auditor->purgeQuarantined($paths, 'cli', 0, $minQDays);
    echo "Excluídos definitivamente: " . count($res['deleted']) . " (" . cliFormatBytes($res['deleted_bytes']) . ")\n";
    foreach ($res['skipped'] as $s) {
        echo "  [IGNORADO] {$s}\n";
    }
    foreach ($res['errors'] as $e) {
        echo "  [ERRO] {$e}\n";
    }
    exit(empty($res['errors']) ? 0 : 1);
}

// 4. --quarantine (requer --category)
if (isset($options['quarantine'])) {
    if ($category === '') {
        echo "[ERRO] Informe --category=KEY para mover lote para quarentena.\n";
        exit(1);
    }
    $auditor = cliCreateAuditor(true);
    if (!$auditor->getCategory($category)) {
        echo "[ERRO] Categoria desconhecida: {$category}\n";
        exit(1);
    }

    $audit = $auditor->auditCategory($category, [
        'min_age_months' => $minMonths,
        'grace_days' => $graceDays,
        'sort' => 'oldest',
    ]);

    if ($audit['status'] !== 'ok' || empty($audit['can_quarantine'])) {
        echo "[BLOQUEADO] Categoria '{$category}' não pode ser auditada/movida: {$audit['error_reason']}\n";
        exit(1);
    }

    $slice = array_slice($audit['eligible_orphans'], 0, $limit);
    if (empty($slice)) {
        echo "Nenhum arquivo órfão elegível em '{$category}' (min-months={$minMonths}, grace-days={$graceDays}).\n";
        exit(0);
    }

    $paths = [];
    foreach ($slice as $it) {
        $paths[] = $it['rel_path'];
    }

    $res = $auditor->quarantineFiles($paths, 'cli', 0, $limit, $graceDays);
    echo "=== QUARENTENA EM LOTE ({$category}) ===\n";
    echo "Movidos: " . count($res['moved']) . " (" . cliFormatBytes($res['moved_bytes']) . ")\n";
    foreach ($res['moved'] as $m) {
        echo "  [MOVIDO] {$m}\n";
    }
    foreach ($res['skipped'] as $s) {
        echo "  [IGNORADO] {$s}\n";
    }
    foreach ($res['errors'] as $e) {
        echo "  [ERRO] {$e}\n";
    }
    exit(empty($res['errors']) ? 0 : 1);
}

// 5. --category=KEY (listar órfãos elegíveis sem mover)
if ($category !== '' && !isset($options['summary'])) {
    $auditor = cliCreateAuditor(true);
    if (!$auditor->getCategory($category)) {
        echo "[ERRO] Categoria desconhecida: {$category}\n";
        exit(1);
    }

    $audit = $auditor->auditCategory($category, [
        'min_age_months' => $minMonths,
        'grace_days' => $graceDays,
        'sort' => 'oldest',
    ]);

    echo "=== AUDITORIA: {$audit['label']} ({$audit['rel_dir']}) ===\n";
    echo "Status: {$audit['status']}";
    if ($audit['error_reason'] !== '') {
        echo " | Motivo: {$audit['error_reason']}";
    }
    echo "\n";
    echo "Disco: {$audit['total_disk_count']} (" . cliFormatBytes($audit['total_disk_bytes']) . ") | ";
    echo "MySQL: {$audit['used_mysql']} | Hist/Aux: {$audit['used_history']} | SQLite: {$audit['used_sqlite']} | ";
    echo "SchemaExtra: {$audit['used_extra_schema']} | Whitelist: {$audit['used_whitelist']}\n";
    echo "Órfãs totais: {$audit['orphans_total_count']} | Carência (<{$graceDays}d): {$audit['recent_protected_count']} | Elegíveis (>= {$minMonths}m): {$audit['eligible_count']} (" . cliFormatBytes($audit['eligible_bytes']) . ")\n";
    echo str_repeat('-', 96) . "\n";

    $slice = array_slice($audit['eligible_orphans'], 0, $limit);
    foreach ($slice as $it) {
        printf("%-55s | %9s | %s (%dd)\n", $it['rel_path'], cliFormatBytes($it['size_bytes']), $it['mtime_br'], $it['age_days']);
    }
    if ($audit['eligible_count'] > $limit) {
        echo "... mostrando {$limit} de {$audit['eligible_count']} elegíveis. Use --limit=N (máx 200).\n";
    }
    exit(0);
}

// 6. --summary (padrão)
$auditor = cliCreateAuditor(true);
$data = $auditor->auditAll([
    'min_age_months' => $minMonths,
    'grace_days' => $graceDays,
    'summary_only' => true,
]);

echo "=== RESUMO DE AUDITORIA DE MÍDIA ÓRFÃ (min-months={$minMonths}, grace-days={$graceDays}) ===\n";
echo "MySQL Principal: " . ($data['db_status']['main_ok'] ? 'OK' : 'INDISPONÍVEL (' . $data['db_status']['main_error'] . ')') . "\n";
echo "MySQL Octamotor: " . ($data['db_status']['octamotor_ok'] ? 'OK' : 'INDISPONÍVEL (' . $data['db_status']['octamotor_error'] . ')') . "\n";
echo "SQLite .db3: {$data['sqlite']['files_ok']}/{$data['sqlite']['files_total']}" . ($data['sqlite']['blocked'] ? ' [BLOQUEADO]' : ' [OK]') . "\n\n";

printf(
    "%-18s | %-7s | %-6s | %-6s | %-6s | %-6s | %-6s | %-8s | %-10s | %s\n",
    'Categoria', 'Disco', 'MySQL', 'Hist', 'SQLite', 'Extra', 'White', 'Elegíveis', 'Tamanho', 'Status'
);
echo str_repeat('-', 112) . "\n";

foreach ($data['categories'] as $key => $c) {
    printf(
        "%-18s | %7d | %6d | %6d | %6d | %6d | %6d | %8d | %10s | %s\n",
        $key,
        $c['total_disk_count'],
        $c['used_mysql'],
        $c['used_history'],
        $c['used_sqlite'],
        $c['used_extra_schema'],
        $c['used_whitelist'],
        $c['eligible_count'],
        cliFormatBytes($c['eligible_bytes']),
        strtoupper($c['status'])
    );
}

echo str_repeat('-', 112) . "\n";
echo "Total Elegíveis: {$data['totals']['all']['eligible_count']} (" . cliFormatBytes($data['totals']['all']['eligible_bytes']) . ")\n";
echo "Total Órfãs (todas idades): {$data['totals']['all']['orphans_total_count']} (" . cliFormatBytes($data['totals']['all']['orphans_total_bytes']) . ")\n";
echo "Em Quarentena: {$data['quarantine']['count']} (" . cliFormatBytes($data['quarantine']['bytes']) . ")\n";
exit(0);
