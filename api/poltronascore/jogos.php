<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

require_once isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' 
    ? $_SERVER['DOCUMENT_ROOT'] . '/config/database.php' 
    : dirname(__DIR__, 2) . '/config/database.php';

require_once isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' 
    ? $_SERVER['DOCUMENT_ROOT'] . '/lib/scraper.php' 
    : dirname(__DIR__, 2) . '/lib/scraper.php';

require_once isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' 
    ? $_SERVER['DOCUMENT_ROOT'] . '/objetos/clube_historico.php' 
    : dirname(__DIR__, 2) . '/objetos/clube_historico.php';

$scraperInit = new PoltronaScraper();

try {
    $db = new Database();
    $conn = $db->getConnection();
    
    // 1. Get Live Matches (ordered chronologically)
    $stmtLive = $conn->query("SELECT * FROM poltrona_matches WHERE status = 'live' ORDER BY match_date ASC, match_time ASC, id ASC");
    $liveMatches = $stmtLive->fetchAll(PDO::FETCH_ASSOC);
    
    // 2. Get Next Matches (ordered chronologically ASC - soonest first)
    $stmtNext = $conn->query("SELECT * FROM poltrona_matches WHERE status = 'next' ORDER BY match_date ASC, match_time ASC, id ASC");
    $allNextMatches = $stmtNext->fetchAll(PDO::FETCH_ASSOC);

    // Filter out "next" matches whose date+time has already passed (stale status from source).
    // match_date is "DD/MM", match_time is "HH:MM". Year is inferred as current year (or next if month already passed).
    $nowTs = time();
    $currentYear = (int)date('Y');
    $nextMatches = [];
    $staleNextIds = [];
    foreach ($allNextMatches as $m) {
        $dateParts = explode('/', $m['match_date'] ?? '');
        if (count($dateParts) === 2) {
            $day   = (int)$dateParts[0];
            $month = (int)$dateParts[1];
            $timeParts = explode(':', $m['match_time'] ?? '00:00');
            $hour   = isset($timeParts[0]) ? (int)$timeParts[0] : 0;
            $minute = isset($timeParts[1]) ? (int)$timeParts[1] : 0;
            // If the month already passed this year, assume next year
            $year = ($month < (int)date('n')) ? $currentYear + 1 : $currentYear;
            $matchTs = mktime($hour, $minute, 0, $month, $day, $year);
            if ($matchTs !== false && $matchTs < $nowTs) {
                // This "next" match is in the past — auto-correct status in DB
                $staleNextIds[] = (int)$m['id'];
                // Treat it as previous for this response
                $m['status'] = 'previous';
                // Add to previous list (will be sorted below)
                // We'll collect them into $prevMatches after fetching
                continue;
            }
        }
        $nextMatches[] = $m;
    }
    // Auto-correct stale "next" matches to "previous" in the database
    if (!empty($staleNextIds)) {
        $placeholdersFix = implode(',', array_fill(0, count($staleNextIds), '?'));
        $stmtFix = $conn->prepare("UPDATE poltrona_matches SET status = 'previous' WHERE id IN ($placeholdersFix)");
        $stmtFix->execute($staleNextIds);
    }

    // 3. Get Previous Matches (we will sort them robustly in PHP next)
    $stmtPrev = $conn->query("SELECT * FROM poltrona_matches WHERE status = 'previous'");
    $prevMatches = $stmtPrev->fetchAll(PDO::FETCH_ASSOC);

    // Mapear escudos oficiais do portal (tabela clube + paises) para substituir escudos ausentes ou gerados com template padrão
    $portalLogosByName = [];
    try {
        $stmtClubs = $conn->query("
            SELECT c.Nome, c.Escudo, c.status, p.bandeira 
            FROM clube c 
            LEFT JOIN paises p ON c.Pais = p.id 
            WHERE c.Escudo IS NOT NULL AND c.Escudo != ''
        ");
        if ($stmtClubs) {
            while ($rc = $stmtClubs->fetch(PDO::FETCH_ASSOC)) {
                $cNameKey = mb_strtolower(trim((string)$rc['Nome']), 'UTF-8');
                $escFile = trim((string)$rc['Escudo']);
                if ($cNameKey !== '' && $escFile !== '' && stripos($escFile, 'padrao') === false) {
                    $isSel = ((int)($rc['status'] ?? 0) > 0);
                    $logoUrl = ($isSel && !empty($rc['bandeira']))
                        ? '/images/bandeiras/' . $rc['bandeira']
                        : '/images/escudos/' . $escFile;
                    if (!isset($portalLogosByName[$cNameKey])) {
                        $portalLogosByName[$cNameKey] = $logoUrl;
                    }
                }
            }
        }
        new ClubeHistorico($conn);
        $stmtHistLogos = $conn->query("
            SELECT ch.nome, COALESCE(NULLIF(ch.escudo, ''), c.Escudo) as Escudo, c.status, p.bandeira
            FROM clube_historico ch
            INNER JOIN clube c ON c.ID = ch.clube_id
            LEFT JOIN paises p ON c.Pais = p.id
            ORDER BY ch.data_fim DESC, ch.id DESC
        ");
        if ($stmtHistLogos) {
            while ($rh = $stmtHistLogos->fetch(PDO::FETCH_ASSOC)) {
                $hNameKey = mb_strtolower(ClubeHistorico::decodeText($rh['nome'] ?? ''), 'UTF-8');
                $escFile = trim((string)($rh['Escudo'] ?? ''));
                if ($hNameKey !== '' && $escFile !== '' && stripos($escFile, 'padrao') === false) {
                    $isSel = ((int)($rh['status'] ?? 0) > 0);
                    $logoUrl = ($isSel && !empty($rh['bandeira']))
                        ? '/images/bandeiras/' . $rh['bandeira']
                        : '/images/escudos/' . $escFile;
                    if (!isset($portalLogosByName[$hNameKey])) {
                        $portalLogosByName[$hNameKey] = $logoUrl;
                    }
                }
            }
        }
    } catch (\Throwable $e) {}

    $isGenericOrEmptyLogo = function($logoUrl) {
        $l = trim((string)$logoUrl);
        return empty($l) 
            || $l === '0.png' 
            || stripos($l, 'padrao') !== false 
            || stripos($l, 'cache_images') !== false;
    };

    $enrichMatchLogos = function(&$matchList) use ($portalLogosByName, $isGenericOrEmptyLogo) {
        foreach ($matchList as &$m) {
            $hKey = mb_strtolower(trim((string)($m['home_team'] ?? '')), 'UTF-8');
            $aKey = mb_strtolower(trim((string)($m['away_team'] ?? '')), 'UTF-8');
            if ($hKey !== '' && $isGenericOrEmptyLogo($m['home_logo'] ?? '') && isset($portalLogosByName[$hKey])) {
                $m['home_logo'] = $portalLogosByName[$hKey];
            }
            if ($aKey !== '' && $isGenericOrEmptyLogo($m['away_logo'] ?? '') && isset($portalLogosByName[$aKey])) {
                $m['away_logo'] = $portalLogosByName[$aKey];
            }
        }
        unset($m);
    };

    $enrichMatchLogos($liveMatches);
    $enrichMatchLogos($nextMatches);
    $enrichMatchLogos($prevMatches);
    
    // Sort previous matches chronologically (DESC - most recent first)
    usort($prevMatches, function($a, $b) {
        $dateA = explode('/', $a['match_date'] ?? '');
        $dateB = explode('/', $b['match_date'] ?? '');
        
        $dayA = isset($dateA[0]) ? (int)$dateA[0] : 0;
        $monthA = isset($dateA[1]) ? (int)$dateA[1] : 0;
        
        $dayB = isset($dateB[0]) ? (int)$dateB[0] : 0;
        $monthB = isset($dateB[1]) ? (int)$dateB[1] : 0;
        
        if ($monthA !== $monthB) {
            return $monthB <=> $monthA;
        }
        if ($dayA !== $dayB) {
            return $dayB <=> $dayA;
        }
        
        $timeA = $a['match_time'] ?? '00:00';
        $timeB = $b['match_time'] ?? '00:00';
        if ($timeA !== $timeB) {
            return strcmp($timeB, $timeA);
        }
        
        return $b['id'] <=> $a['id'];
    });
    
    // Group helper function (for live and next - by championship)
    $groupByChampionship = function($matches) {
        $grouped = [];
        foreach ($matches as $match) {
            $champKey = $match['championship'];
            if (!empty($match['rodada'])) {
                $champKey .= ' - ' . $match['rodada'];
            }
            if (empty($champKey)) {
                $champKey = "Outras Competições";
            }
            $grouped[$champKey][] = $match;
        }
        return $grouped;
    };

    // Group helper function (for previous - by date)
    $groupByDate = function($matches) {
        $grouped = [];
        foreach ($matches as $match) {
            $dateKey = $match['match_date'];
            if (empty($dateKey)) {
                $dateKey = "Sem Data";
            }
            $grouped[$dateKey][] = $match;
        }
        return $grouped;
    };
    
    // Get last scrape status
    $stmtStatus = $conn->query("SELECT started_at, success FROM poltrona_scraper_runs ORDER BY id DESC LIMIT 1");
    $statusData = $stmtStatus->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'last_update' => $statusData ? $statusData['started_at'] : null,
        'last_update_success' => $statusData ? (bool)$statusData['success'] : false,
        'data' => [
            'live' => $groupByChampionship($liveMatches),
            'next' => $groupByChampionship($nextMatches),
            'previous' => $groupByDate($prevMatches)
        ]
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
