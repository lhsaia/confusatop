<?php
// Enable CORS for MCP Client connections
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Session-Id, X-Confusatop-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// -------------------------------------------------------------
// Debug Logger
// -------------------------------------------------------------
$sessionDir = __DIR__ . '/session_data';
if (!is_dir($sessionDir)) {
    mkdir($sessionDir, 0777, true);
}

function mcp_log($message) {
    global $sessionDir;
    file_put_contents($sessionDir . '/mcp_debug.log', '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND);
}

$rawBody = file_get_contents('php://input');
mcp_log("Request: " . $_SERVER['REQUEST_METHOD'] . " " . $_SERVER['REQUEST_URI'] . " | IP: " . ($_SERVER['REMOTE_ADDR'] ?? '') . " | Body: " . $rawBody);

// -------------------------------------------------------------
// Authentication Check & Database Initialisation
// -------------------------------------------------------------
$headers = getallheaders();

// Normalize header casing
$clientToken = null;
foreach ($headers as $key => $value) {
    if (strcasecmp($key, 'X-Confusatop-Token') === 0) {
        $clientToken = $value;
        break;
    }
}

// Fallback to GET/POST parameter if headers are not available (e.g. ChatGPT Plugins UI)
if (empty($clientToken)) {
    $clientToken = $_GET['token'] ?? $_POST['token'] ?? null;
}

if (empty($clientToken)) {
    mcp_log("Auth Failed: Missing Token");
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized - Missing X-Confusatop-Token header or 'token' query parameter."]);
    exit(0);
}

// Load database connection
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/objetos/jogador.php';
require_once __DIR__ . '/objetos/time.php';

$database = new Database();
$db = $database->getConnection();

// Query user by token
$queryUser = "SELECT id FROM usuarios WHERE mcp_token = ? LIMIT 1";
$stmtUser = $db->prepare($queryUser);
$stmtUser->execute([$clientToken]);
$userId = $stmtUser->fetchColumn();

if (!$userId) {
    mcp_log("Auth Failed: Invalid Token '" . $clientToken . "'");
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized - Invalid token."]);
    exit(0);
}

$usuarioLogado = intval($userId);
mcp_log("Auth Success: User ID " . $usuarioLogado);

// Helper function to resolve ID or Name to a valid Club ID
function obterIdClube($db, $clubeIdentificador, $usuarioLogado) {
    if (empty($clubeIdentificador)) {
        // Fallback to user's club
        $query = "SELECT c.ID FROM clube c LEFT JOIN paises p ON c.Pais = p.id WHERE p.dono = ? LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([$usuarioLogado]);
        return intval($stmt->fetchColumn());
    }
    
    if (is_numeric($clubeIdentificador)) {
        return intval($clubeIdentificador);
    }
    
    // Resolve by name
    $query = "SELECT ID FROM clube WHERE Nome LIKE ? LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute(['%' . $clubeIdentificador . '%']);
    $id = $stmt->fetchColumn();
    
    return $id ? intval($id) : 0;
}

// Helper function to resolve coach by ID, Name or Club Contract
function obterIdOuInfoTecnico($db, $tecnicoIdentificador, $idClube = 0) {
    if (empty($tecnicoIdentificador)) {
        if ($idClube > 0) {
            $query = "SELECT t.ID, t.Nome, t.Nivel, t.Mentalidade, t.Estilo, c.modificadorNivel 
                      FROM contratos_tecnico c 
                      JOIN tecnico t ON c.tecnico = t.ID 
                      WHERE c.clube = ? LIMIT 1";
            $stmt = $db->prepare($query);
            $stmt->execute([$idClube]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($res) return $res;
        }
        return null;
    }

    if (is_numeric($tecnicoIdentificador)) {
        $query = "SELECT t.ID, t.Nome, t.Nivel, t.Mentalidade, t.Estilo, 0 as modificadorNivel 
                  FROM tecnico t WHERE t.ID = ? LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([intval($tecnicoIdentificador)]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    $query = "SELECT t.ID, t.Nome, t.Nivel, t.Mentalidade, t.Estilo, 0 as modificadorNivel 
              FROM tecnico t WHERE t.Nome LIKE ? LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute(['%' . $tecnicoIdentificador . '%']);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);
    return $res ?: null;
}

// Helper function to resolve national team (seleção)
function obterInfoSelecao($db, $selecaoIdentificador) {
    if (empty($selecaoIdentificador)) {
        return null;
    }

    if (is_numeric($selecaoIdentificador)) {
        $query = "SELECT c.ID, c.Nome, c.Pais as idPais, c.Sexo, c.status as statusSelecao, p.nome as nomePais 
                  FROM clube c 
                  LEFT JOIN paises p ON c.Pais = p.id 
                  WHERE c.ID = ? AND c.status > 0 LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([intval($selecaoIdentificador)]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res) return $res;
    }

    $query = "SELECT c.ID, c.Nome, c.Pais as idPais, c.Sexo, c.status as statusSelecao, p.nome as nomePais 
              FROM clube c 
              LEFT JOIN paises p ON c.Pais = p.id 
              WHERE c.Nome LIKE ? AND c.status > 0 LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute(['%' . $selecaoIdentificador . '%']);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($res) return $res;

    // Search by country name/sigla
    $queryPais = "SELECT id, nome FROM paises WHERE nome LIKE ? OR sigla LIKE ? LIMIT 1";
    $stmtPais = $db->prepare($queryPais);
    $stmtPais->execute(['%' . $selecaoIdentificador . '%', $selecaoIdentificador]);
    $paisRow = $stmtPais->fetch(PDO::FETCH_ASSOC);
    if ($paisRow) {
        $querySel = "SELECT c.ID, c.Nome, c.Pais as idPais, c.Sexo, c.status as statusSelecao, p.nome as nomePais 
                     FROM clube c 
                     LEFT JOIN paises p ON c.Pais = p.id 
                     WHERE c.Pais = ? AND c.status = 1 LIMIT 1";
        $stmtSel = $db->prepare($querySel);
        $stmtSel->execute([$paisRow['id']]);
        $res = $stmtSel->fetch(PDO::FETCH_ASSOC);
        if ($res) return $res;

        $querySelQualquer = "SELECT c.ID, c.Nome, c.Pais as idPais, c.Sexo, c.status as statusSelecao, p.nome as nomePais 
                             FROM clube c 
                             LEFT JOIN paises p ON c.Pais = p.id 
                             WHERE c.Pais = ? AND c.status > 0 LIMIT 1";
        $stmtSelQualquer = $db->prepare($querySelQualquer);
        $stmtSelQualquer->execute([$paisRow['id']]);
        $resQualquer = $stmtSelQualquer->fetch(PDO::FETCH_ASSOC);
        if ($resQualquer) return $resQualquer;
    }

    return null;
}

// Helper function to resolve league by ID, URL (?league=X) or Name
function obterInfoLiga($db, $ligaIdentificador) {
    if ($ligaIdentificador === null || $ligaIdentificador === '') {
        return null;
    }

    $str = trim((string)$ligaIdentificador);
    $ligaId = null;
    if (is_numeric($str)) {
        $ligaId = intval($str);
    } elseif (preg_match('/[?&]league=(\d+)/i', $str, $m)) {
        $ligaId = intval($m[1]);
    }

    if ($ligaId !== null) {
        $query = "SELECT l.id, l.nome, l.tier, l.limite_idade, l.Pais as idPais, l.Sexo, p.nome as nomePais, p.sigla as siglaPais
                  FROM liga l
                  LEFT JOIN paises p ON l.Pais = p.id
                  WHERE l.id = ? LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([$ligaId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $query = "SELECT l.id, l.nome, l.tier, l.limite_idade, l.Pais as idPais, l.Sexo, p.nome as nomePais, p.sigla as siglaPais
                  FROM liga l
                  LEFT JOIN paises p ON l.Pais = p.id
                  WHERE l.nome LIKE ?
                  ORDER BY l.tier ASC, l.id ASC
                  LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute(['%' . $str . '%']);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$res) {
        return null;
    }

    $res['janelaAberta'] = true;
    $idPais = intval($res['idPais'] ?? 0);
    if ($idPais > 0) {
        try {
            $queryJanela = "SELECT CASE WHEN padraoAbertura IS NULL THEN 1 ELSE CAST(SUBSTR(padraoAbertura, MONTH(NOW()), 1) AS UNSIGNED) END as statusAtual FROM janelas WHERE pais = ? LIMIT 1";
            $stmtJan = $db->prepare($queryJanela);
            $stmtJan->execute([$idPais]);
            $statusAtual = $stmtJan->fetchColumn();
            if ($statusAtual !== false) {
                $res['janelaAberta'] = (intval($statusAtual) !== 0);
            }
        } catch (Exception $e) {
            // Mantém padrão aberto caso a tabela não esteja acessível
        }
    }

    return $res;
}

$mapeamentoPosicoesGlobais = ['G', 'LD', 'LE', 'Z', 'AD', 'AE', 'V', 'MD', 'ME', 'MC', 'PD', 'PE', 'MA', 'Am', 'Aa'];

function decodificarPosicoesAtleta($stringPosicoes) {
    global $mapeamentoPosicoesGlobais;
    $posList = [];
    for ($i = 0; $i < 15; $i++) {
        if (isset($stringPosicoes[$i]) && $stringPosicoes[$i] === '1') {
            $posList[] = $mapeamentoPosicoesGlobais[$i];
        }
    }
    return $posList;
}

/**
 * Recalcula os atributos reais/efetivos segundo as fórmulas do ControladorAtributos do Hexacolor YMT.
 * Os atributos cadastrados no banco são valores proporcionais que a engine redimensiona
 * para uma soma teórica baseada no Nível do jogador:
 *   - Jogadores de linha: soma alvo = Nivel * 0.65 (teto de 7.0, piso de 0.5 por atributo)
 *   - Goleiros: soma alvo = Nivel * 0.50 (teto de 10.0, piso de 0.5 por atributo)
 */
function recalcularAtributosYMT($atleta, $isGoleiro = false) {
    $nivel = floatval($atleta['NivelReal'] ?? $atleta['Nivel'] ?? 50);
    if ($isGoleiro) {
        $somaDesejada = ($nivel * 50.0) / 100.0;
        $chaves = ['Reflexos', 'Seguranca', 'Saidas', 'JogoAereo', 'Lancamentos', 'DefesaPenaltis'];
        $maximo = 10.0;
    } else {
        $somaDesejada = ($nivel * 65.0) / 100.0;
        $chaves = ['Marcacao', 'Desarme', 'VisaoJogo', 'Movimentacao', 'Cruzamentos', 'Cabeceamento', 'Tecnica', 'ControleBola', 'Finalizacao', 'FaroGol', 'Velocidade', 'Forca'];
        $maximo = 7.0;
    }

    $somaOriginal = 0.0;
    foreach ($chaves as $k) {
        $somaOriginal += floatval($atleta[$k] ?? 0);
    }

    $fator = ($somaOriginal > 0) ? ($somaDesejada / $somaOriginal) : 1.0;
    $resultado = [];
    $excesso = 0.0;
    $aptos = 0;

    foreach ($chaves as $k) {
        $val = floatval($atleta[$k] ?? 0) * $fator;
        if ($val > $maximo) {
            $excesso += ($val - $maximo);
            $val = $maximo;
        } elseif ($val < 0.5) {
            $excesso -= (0.5 - $val);
            $val = 0.5;
        } else {
            $aptos++;
        }
        $resultado[$k] = $val;
    }

    if ($excesso > 0.001 && $aptos > 0) {
        $parcela = $excesso / $aptos;
        foreach ($chaves as $k) {
            if ($resultado[$k] < $maximo && $resultado[$k] > 0.5) {
                $resultado[$k] = min($maximo, $resultado[$k] + $parcela);
            }
        }
    }

    return $resultado;
}

function formatarMoedaConfusa($valor) {
    $num = floatval($valor);
    $sinal = ($num < 0) ? '-' : '';
    $abs = abs($num);
    if ($abs >= 1000000) {
        return 'F$ ' . $sinal . number_format($abs / 1000000, 2, ',', '.') . 'M';
    }
    if ($abs >= 1000) {
        return 'F$ ' . $sinal . number_format($abs / 1000, 0, ',', '.') . 'k';
    }
    return 'F$ ' . $sinal . number_format($abs, 0, ',', '.');
}

function resumoTopAtributosYMT($atleta, $isGoleiro = false, $qtd = 5) {
    $atrEf = recalcularAtributosYMT($atleta, $isGoleiro);
    $mapaCurto = $isGoleiro
        ? ['Reflexos' => 'Ref', 'Saidas' => 'Sai', 'JogoAereo' => 'JoA', 'Seguranca' => 'Seg', 'Lancamentos' => 'Lan', 'DefesaPenaltis' => 'Pen']
        : ['Marcacao' => 'Mar', 'Desarme' => 'Des', 'VisaoJogo' => 'Vis', 'Movimentacao' => 'Mov', 'Cruzamentos' => 'Cru', 'Cabeceamento' => 'Cab', 'Tecnica' => 'Tec', 'ControleBola' => 'Cnt', 'Finalizacao' => 'Fin', 'FaroGol' => 'Far', 'Velocidade' => 'Vel', 'Forca' => 'For'];

    arsort($atrEf);
    $partes = [];
    foreach ($atrEf as $k => $v) {
        $sigla = $mapaCurto[$k] ?? $k;
        $partes[] = $sigla . '=' . number_format($v, 1, '.', '');
        if (count($partes) >= $qtd) {
            break;
        }
    }
    return implode(' ', $partes);
}

function obterFinancasClubes($db, $clubIds) {
    $idsLimpos = array_values(array_unique(array_filter(array_map('intval', (array)$clubIds), function($id) {
        return $id > 0;
    })));
    if (empty($idsLimpos)) {
        return [];
    }

    $mapa = [];
    foreach ($idsLimpos as $cid) {
        $mapa[$cid] = [
            'saldoFin' => 0.0,
            'recTransf' => 0.0,
            'despTransf' => 0.0,
            'saldoCaixa' => 0.0,
            'balancoTransf' => 0.0,
            'qtdFin' => 0
        ];
    }

    $placeholders = implode(',', array_fill(0, count($idsLimpos), '?'));

    try {
        $qFin = "SELECT time as clubeId, COALESCE(SUM(CASE WHEN fluxo_caixa = '0' THEN valor * -1 ELSE valor END), 0) as saldoFin, COUNT(*) as qtdFin
                 FROM financeiro
                 WHERE time IN ({$placeholders})
                 GROUP BY time";
        $stFin = $db->prepare($qFin);
        $stFin->execute($idsLimpos);
        while ($row = $stFin->fetch(PDO::FETCH_ASSOC)) {
            $cid = intval($row['clubeId']);
            if (isset($mapa[$cid])) {
                $mapa[$cid]['saldoFin'] = floatval($row['saldoFin']);
                $mapa[$cid]['qtdFin'] = intval($row['qtdFin']);
            }
        }
    } catch (Exception $e) {
        // Segue com lançamentos manuais zerados caso tabela financeiro falhe
    }

    $qIn = "SELECT clubeOrigem as clubeId, COALESCE(SUM(valor), 0) as recTransf
            FROM transferencias
            WHERE status_execucao = 1 AND clubeDestino <> 0 AND clubeOrigem IN ({$placeholders})
            GROUP BY clubeOrigem";
    $stIn = $db->prepare($qIn);
    $stIn->execute($idsLimpos);
    while ($row = $stIn->fetch(PDO::FETCH_ASSOC)) {
        $cid = intval($row['clubeId']);
        if (isset($mapa[$cid])) {
            $mapa[$cid]['recTransf'] = floatval($row['recTransf']);
        }
    }

    $qOut = "SELECT clubeDestino as clubeId, COALESCE(SUM(valor), 0) as despTransf
             FROM transferencias
             WHERE status_execucao = 1 AND clubeOrigem <> 0 AND clubeDestino IN ({$placeholders})
             GROUP BY clubeDestino";
    $stOut = $db->prepare($qOut);
    $stOut->execute($idsLimpos);
    while ($row = $stOut->fetch(PDO::FETCH_ASSOC)) {
        $cid = intval($row['clubeId']);
        if (isset($mapa[$cid])) {
            $mapa[$cid]['despTransf'] = floatval($row['despTransf']);
        }
    }

    foreach ($mapa as $cid => &$dados) {
        $dados['balancoTransf'] = $dados['recTransf'] - $dados['despTransf'];
        $dados['saldoCaixa'] = $dados['saldoFin'] + $dados['balancoTransf'];
    }
    unset($dados);

    return $mapa;
}

function obterRotuloHexacolor() {
    static $rotulo = null;
    if ($rotulo !== null) {
        return $rotulo;
    }
    $rotulo = 'Hexacolor YMT';
    if (!class_exists('ZipArchive')) {
        return $rotulo;
    }
    $caminhosJar = [
        __DIR__ . '/competicoes/hexacolor/HexacolorYMTv2.jar',
        __DIR__ . '/hexacolor_repo/HexacolorYMTv2.jar'
    ];
    foreach ($caminhosJar as $jarPath) {
        if (!is_file($jarPath)) {
            continue;
        }
        $zip = new ZipArchive();
        if ($zip->open($jarPath) === true) {
            $bytes = $zip->getFromName('ferramentas/About.class');
            $zip->close();
            if (is_string($bytes) && $bytes !== '') {
                if (preg_match('/(?:Hexacolor\s*YMT|Vers[aã]o|Version)[^0-9\x00]{0,16}v?(\d+\.\d+(?:\.\d+)?)/iu', $bytes, $m)) {
                    $rotulo = 'Hexacolor YMT v' . $m[1];
                    break;
                }
            }
        }
    }
    return $rotulo;
}

$mapMentalidadesTecnico = [
    1 => "Retranca / Muito Defensiva (-0.10 Ataque, +0.10 Defesa)",
    2 => "Defensiva (-0.05 Ataque, +0.05 Defesa)",
    3 => "Balanceada / Equilibrada (0.0 Neutro)",
    4 => "Ofensiva (+0.05 Ataque, -0.05 Defesa)",
    5 => "Ataque Total / Muito Ofensiva (+0.10 Ataque, -0.10 Defesa)"
];

$mapEstilosTecnico = [
    1 => "Explorar Contra-Ataques (+0.20 Invasão/Velocidade, -0.10 Finalização, +0.05 DefInvasão - valoriza Am e pontas velozes de transição rápida)",
    2 => "Cadenciar o Jogo / Posse de Bola (+0.15 Finalização, -0.05 Invasão - valoriza meias técnicos de passe e arremates de longe)",
    3 => "Neutro / Equilibrado (0.0)",
    4 => "Atacar pelas Laterais (+0.10 CabD/CabE - valoriza pontas/alas com alto Cruzamento e centroavante cabeceador)",
    5 => "Impôr Ritmo Ofensivo / Pressão Alta (+0.10 Finalização, +0.05 Aéreo, -0.10 DefInvasão - ataque agressivo e chutes constantes)"
];

// -------------------------------------------------------------
// 1. SSE Connection Setup (GET)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Disable PHP output buffering
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    ob_implicit_flush(true);

    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no'); // Prevent buffering in Nginx
    header('Content-Encoding: none'); // Prevent gzip compression in Apache/Nginx

    // Generate a unique session ID
    $sessionId = bin2hex(random_bytes(16));
    
    // The absolute path where the client should POST messages
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $endpointUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/mcp_server.php?sessionId=' . $sessionId . '&token=' . urlencode($clientToken);

    // Send the endpoint event
    echo "event: endpoint\n";
    echo "data: " . $endpointUrl . "\n\n";
    ob_flush();
    flush();

    // Loop to stream messages back to client
    $queueFile = $sessionDir . '/mcp_queue_' . $sessionId . '.json';
    
    set_time_limit(120);
    $startTime = time();
    $lastHeartbeat = time();

    while (time() - $startTime < 110) {
        if (file_exists($queueFile)) {
            $content = file_get_contents($queueFile);
            if (!empty($content)) {
                $messages = json_decode($content, true);
                if (is_array($messages)) {
                    foreach ($messages as $msg) {
                        echo "event: message\n";
                        echo "data: " . json_encode($msg) . "\n\n";
                    }
                }
                file_put_contents($queueFile, '');
                ob_flush();
                flush();
            }
        }
        
        // Send keep-alive heartbeat only every 15 seconds
        if (time() - $lastHeartbeat >= 15) {
            echo ":\n\n";
            ob_flush();
            flush();
            $lastHeartbeat = time();
        }

        usleep(500000); // 500ms sleep (2 checks per second)
    }

    if (file_exists($queueFile)) {
        unlink($queueFile);
    }
    exit(0);
}

// -------------------------------------------------------------
// 2. Handling Messages (POST)
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionId = $_GET['sessionId'] ?? '';

    $rawInput = file_get_contents('php://input');
    $request = json_decode($rawInput, true);

    if (!$request || !isset($request['jsonrpc']) || $request['jsonrpc'] !== '2.0') {
        http_response_code(400);
        echo json_encode(["error" => "Invalid JSON-RPC request"]);
        exit(0);
    }

    $requestId = $request['id'] ?? null;
    $method = $request['method'] ?? '';

    $responseResult = null;
    $error = null;

    try {
        if ($method === 'initialize') {
            $responseResult = [
                "protocolVersion" => "2024-11-05",
                "capabilities" => [
                    "tools" => new stdClass()
                ],
                "serverInfo" => [
                    "name" => "Confusatop",
                    "version" => "1.0.0",
                    "description" => "Acesse consultas de elencos, análises táticas e mercado de jogadores no Confusatop.",
                    "iconUrl" => "https://confusa.top/apple-touch-icon.png"
                ],
                "instructions" => "Você é o assistente oficial do jogo Confusatop. Para responder a perguntas sobre elencos, táticas, seleções, mercado, ligas ou clubes, use SEMPRE e EXCLUSIVAMENTE as ferramentas locais deste servidor — NÃO use navegação na web (web search/browse) nem tente abrir URLs do confusa.top externamente. Roteamento obrigatório em pedidos naturais: (1) Sempre que o usuário pedir compras, vendas, trocas, empréstimos, análise de mercado de uma liga ou enviar uma URL/link como leaguestatus.php?league=X, chame diretamente `propor_negociacoes_liga` passando o ID ou a própria URL; (2) Para convocações e escalações de seleções nacionais, chame diretamente `sugerir_convocacao_selecao`; (3) Para tática, formação e escalação ideal de um clube, chame diretamente `analisar_taticas`."
            ];
        } elseif ($method === 'tools/list') {
            $rotuloHexa = obterRotuloHexacolor();
            $tools = [
                [
                    "name" => "listar_clubes",
                    "description" => "Retorna a lista de clubes cadastrados no Confusatop. Exibe o nome do dono de cada clube e permite filtrar por parte do nome.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "nome" => [
                                "type" => "string",
                                "description" => "Opcional. Nome ou parte do nome do clube para filtrar."
                            ]
                        ]
                    ]
                ],
                [
                    "name" => "obter_meu_clube",
                    "description" => "Retorna os detalhes e ID do clube pertencente ao usuário autenticado atual, com o respectivo dono.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => new stdClass()
                    ]
                ],
                [
                    "name" => "obter_elenco",
                    "description" => "Retorna a lista de jogadores de um clube específico, incluindo todos os seus atributos, posições e nacionalidade. Se precisar comparar dois times, use a ferramenta comparar_elencos.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "clube" => [
                                "type" => ["integer", "string"],
                                "description" => "Opcional. ID (número) ou Nome (texto) do clube. Se omitido, busca o clube do usuário autenticado."
                            ]
                        ]
                    ]
                ],
                [
                    "name" => "pesquisar_mercado",
                    "description" => "Realiza uma busca avançada de jogadores no mercado de transferências interno do Confusatop (jogadores à venda/disponíveis no jogo).",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "nome" => ["type" => "string", "description" => "Busca por parte do nome."],
                            "posicao" => ["type" => "string", "description" => "Opcional. Posição (ex: G, Z, LD, LE, V, MC, MA, A, PD, PE)."],
                            "nivel_min" => ["type" => "integer", "description" => "Nível mínimo do jogador."],
                            "nivel_max" => ["type" => "integer", "description" => "Nível máximo do jogador."],
                            "idade_min" => ["type" => "integer", "description" => "Idade mínima."],
                            "idade_max" => ["type" => "integer", "description" => "Idade máxima."],
                            "valor_max" => ["type" => "number", "description" => "Valor máximo do passe."]
                        ]
                    ]
                ],
                [
                    "name" => "analisar_taticas",
                    "description" => "Analisa o elenco e o técnico de um clube, sugerindo esquemas táticos e a escalação dos 11 titulares ideais com base nas regras e bônus matemáticos do motor de simulação {$rotuloHexa} (pesos por setor, duelos de atributos e penalidade severa por improvisação).",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "clube" => [
                                "type" => ["integer", "string"],
                                "description" => "Opcional. ID (número) ou Nome (texto) do clube. Se omitido, busca o clube do usuário autenticado."
                            ]
                        ]
                    ]
                ],
                [
                    "name" => "sugerir_convocacao_selecao",
                    "description" => "Analisa todos os jogadores elegíveis de um país para a seleção nacional (principal ou de categorias de base), cruza com o perfil do treinador (estilo tático e mentalidade) e com as regras matemáticas do motor {$rotuloHexa}, recomendando a lista de convocados ideal e os 11 titulares para maximizar o rendimento no simulador.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "selecao" => [
                                "type" => ["integer", "string"],
                                "description" => "ID (número) ou Nome da seleção nacional (ex: 'Brasil', 'Tarmaquestão', 'Itália Sub-20') ou nome/sigla do país."
                            ],
                            "tecnico" => [
                                "type" => ["integer", "string"],
                                "description" => "Opcional. ID ou Nome do técnico a ser considerado. Se omitido, busca o técnico atualmente vinculado à seleção."
                            ],
                            "tamanho_convocacao" => [
                                "type" => "integer",
                                "description" => "Opcional. Quantidade total de atletas a convocar (padrão: 23, máximo: 30)."
                            ]
                        ],
                        "required" => ["selecao"]
                    ]
                ],
                [
                    "name" => "propor_negociacoes_liga",
                    "description" => "Lê todos os clubes de uma liga (ex: ID 1 ou URL de leaguestatus.php?league=1) e opcionalmente das divisões inferiores do mesmo país como mercado auxiliar de entrada e saída (mantendo o foco exclusivo em melhorar os clubes da liga principal), analisando elencos completos (titulares, reservas e suplentes), treinadores, caixa/finanças reais, valores de passe, idades e contratos segundo o motor {$rotuloHexa} para propor compras, vendas, trocas e empréstimos.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "liga" => [
                                "type" => ["integer", "string"],
                                "description" => "ID (número), Nome da liga ou URL do leaguestatus.php?league=X (ex: '1' ou 'https://confusa.top/ligas/leaguestatus.php?league=1')."
                            ],
                            "clube_foco" => [
                                "type" => ["integer", "string"],
                                "description" => "Opcional. ID ou Nome de um clube específico da liga para focar as recomendações de compras, vendas, trocas e empréstimos."
                            ],
                            "incluir_emprestimos" => [
                                "type" => "boolean",
                                "description" => "Opcional. Considerar empréstimos, especialmente para clubes com pouco caixa ou jovens/reservas sem espaço (padrão: true)."
                            ],
                            "incluir_divisoes_inferiores" => [
                                "type" => "boolean",
                                "description" => "Opcional. Quando verdadeiro (padrão), inclui divisões inferiores do mesmo país (tier maior) como mercado auxiliar de entrada (puxar destaques/promessas) e saída (vender excedentes ou emprestar jovens da liga principal), mantendo o foco exclusivo em melhorar a liga principal."
                            ],
                            "idade_max" => [
                                "type" => "integer",
                                "description" => "Opcional. Idade máxima para alvos de transferência ou empréstimo (padrão: 45, teto rígido: 45)."
                            ]
                        ],
                        "required" => ["liga"]
                    ]
                ],
                [
                    "name" => "comparar_elencos",
                    "description" => "Busca e compara os elencos de dois clubes informando seus níveis e posições. Use esta ferramenta SEMPRE que o usuário pedir para comparar dois times.",
                    "inputSchema" => [
                        "type" => "object",
                        "properties" => [
                            "clube_a" => [
                                "type" => ["integer", "string"],
                                "description" => "ID ou Nome do primeiro clube para comparação."
                            ],
                            "clube_b" => [
                                "type" => ["integer", "string"],
                                "description" => "ID ou Nome do segundo clube para comparação."
                            ]
                        ],
                        "required" => ["clube_a", "clube_b"]
                    ]
                ]
            ];

            $responseResult = ["tools" => $tools];
        } elseif ($method === 'tools/call') {
            $toolName = $request['params']['name'] ?? '';
            $arguments = $request['params']['arguments'] ?? [];

            if ($toolName === 'listar_clubes') {
                $nome = $arguments['nome'] ?? '';
                $query = "SELECT c.ID, c.Nome, c.TresLetras as Sigla, p.nome as Pais, u.nome as Dono 
                          FROM clube c 
                          LEFT JOIN paises p ON c.Pais = p.id 
                          LEFT JOIN usuarios u ON p.dono = u.id ";
                
                if (!empty($nome)) {
                    $query .= "WHERE c.Nome LIKE ? ORDER BY c.Nome ASC";
                    $stmt = $db->prepare($query);
                    $stmt->execute(['%' . $nome . '%']);
                } else {
                    $query .= "ORDER BY c.Nome ASC";
                    $stmt = $db->prepare($query);
                    $stmt->execute();
                }
                $clubes = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($clubes)) {
                    $text = "Nenhum clube encontrado com o nome '" . htmlspecialchars($nome) . "'.";
                } else {
                    $text = "Lista de clubes encontrados:\n";
                    foreach ($clubes as $c) {
                        $donoStr = $c['Dono'] ? "Dono: {$c['Dono']}" : "Sem dono";
                        $text .= "- ID: {$c['ID']} | {$c['Nome']} ({$c['Sigla']}) | País: {$c['Pais']} | {$donoStr}\n";
                    }
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'obter_meu_clube') {
                $query = "SELECT c.ID, c.Nome, c.TresLetras as Sigla, p.nome as Pais, u.nome as Dono 
                          FROM clube c 
                          LEFT JOIN paises p ON c.Pais = p.id 
                          LEFT JOIN usuarios u ON p.dono = u.id
                          WHERE p.dono = ?";
                $stmt = $db->prepare($query);
                $stmt->execute([$usuarioLogado]);
                $clubes = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($clubes)) {
                    $text = "Nenhum clube encontrado pertencente à sua conta (ID de Usuário: {$usuarioLogado}).";
                } else {
                    $text = "Seus clubes cadastrados:\n\n";
                    foreach ($clubes as $c) {
                        $text .= "- ID: {$c['ID']} | Nome: {$c['Nome']} ({$c['Sigla']}) | País: {$c['Pais']} | Dono: {$c['Dono']}\n";
                    }
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'obter_elenco') {
                $clubeArg = $arguments['clube'] ?? $arguments['clube_id'] ?? null;
                $clube_id = obterIdClube($db, $clubeArg, $usuarioLogado);

                if ($clube_id <= 0) {
                    throw new Exception("Não foi possível identificar o clube informado.");
                }

                $query = "SELECT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), Nascimento))/365) as Idade, Mentalidade, CobradorFalta, StringPosicoes, (Nivel + c.ModificadorNivel) as Nivel, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao, DeterminacaoOriginal, posicoes.Sigla as siglaPosicao, p.nome as Nacionalidade 
                          FROM jogador a 
                          LEFT JOIN contratos_jogador c ON c.jogador = a.ID 
                          LEFT JOIN posicoes ON posicoes.ID = c.posicaoBase 
                          LEFT JOIN paises p ON a.Pais = p.id
                          WHERE c.clube = ? AND c.tipoContrato = 0 
                          ORDER BY c.titularidade DESC, c.posicaoBase ASC";
                
                $stmt = $db->prepare($query);
                $stmt->execute([$clube_id]);
                $jogadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($jogadores)) {
                    $text = "Nenhum jogador encontrado para o clube ID {$clube_id}.";
                } else {
                    $text = "Elenco do clube (ID {$clube_id}):\n\n";
                    foreach ($jogadores as $j) {
                        $posicao = $j['siglaPosicao'] ?: 'Sem Posição Base';
                        $text .= "- ID: {$j['idJogador']} | {$j['nomeJogador']} | Nível: {$j['Nivel']} | Idade: {$j['Idade']} anos | Posição: {$posicao} | Nacionalidade: {$j['Nacionalidade']}\n";
                        $text .= "  Atributos: Vel={$j['Velocidade']} For={$j['Forca']} Tec={$j['Tecnica']} Marc={$j['Marcacao']} Des={$j['Desarme']} Vis={$j['VisaoJogo']} Cruz={$j['Cruzamentos']} Cab={$j['Cabeceamento']} Contr={$j['ControleBola']} Fin={$j['Finalizacao']} Faro={$j['FaroGol']} Det={$j['Determinacao']}\n";
                    }
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'pesquisar_mercado') {
                $nome = $arguments['nome'] ?? null;
                $posicao = $arguments['posicao'] ?? null;
                $nivel_min = isset($arguments['nivel_min']) ? intval($arguments['nivel_min']) : 1;
                $nivel_max = isset($arguments['nivel_max']) ? intval($arguments['nivel_max']) : 999;
                $idade_min = isset($arguments['idade_min']) ? intval($arguments['idade_min']) : 15;
                $idade_max = isset($arguments['idade_max']) ? intval($arguments['idade_max']) : 50;
                $valor_max = isset($arguments['valor_max']) ? floatval($arguments['valor_max']) : 99999999999;

                $query = "SELECT j.ID, j.Nome, j.Nivel, FLOOR((DATEDIFF(CURDATE(), j.Nascimento))/365) as Idade, j.valor, j.StringPosicoes, cl.Nome as ClubeNome, u.nome as DonoClube, p.nome as Nacionalidade
                          FROM jogador j
                          LEFT JOIN paises p ON j.Pais = p.id
                          LEFT JOIN contratos_jogador c ON j.ID = c.jogador AND c.tipoContrato = 0
                          LEFT JOIN clube cl ON c.clube = cl.ID
                          LEFT JOIN paises pl ON cl.Pais = pl.id
                          LEFT JOIN usuarios u ON pl.dono = u.id
                          WHERE j.Nivel BETWEEN ? AND ?
                            AND FLOOR((DATEDIFF(CURDATE(), j.Nascimento))/365) BETWEEN ? AND ?
                            AND j.valor <= ?";
                
                $params = [$nivel_min, $nivel_max, $idade_min, $idade_max, $valor_max];
                
                if ($nome) {
                    $query .= " AND j.Nome LIKE ?";
                    $params[] = '%' . $nome . '%';
                }

                $mapeamentoPosicoes = ['G', 'LD', 'LE', 'Z', 'AD', 'AE', 'V', 'MD', 'ME', 'MC', 'PD', 'PE', 'MA', 'Am', 'Aa'];
                if ($posicao) {
                    $posicaoMap = [
                        'goleiro' => 'G', 'g' => 'G',
                        'lateral direito' => 'LD', 'ld' => 'LD',
                        'lateral esquerdo' => 'LE', 'le' => 'LE',
                        'zagueiro' => 'Z', 'z' => 'Z',
                        'ala direita' => 'AD', 'ad' => 'AD',
                        'ala esquerda' => 'AE', 'ae' => 'AE',
                        'volante' => 'V', 'v' => 'V',
                        'meia direita' => 'MD', 'md' => 'MD',
                        'meia esquerda' => 'ME', 'me' => 'ME',
                        'meia central' => 'MC', 'meia' => 'MC', 'mc' => 'MC',
                        'ponta direita' => 'PD', 'pd' => 'PD',
                        'ponta esquerda' => 'PE', 'pe' => 'PE',
                        'meia atacante' => 'MA', 'ma' => 'MA',
                        'atacante recuado' => 'Am', 'am' => 'Am',
                        'centroavante' => 'Aa', 'atacante' => 'Aa', 'aa' => 'Aa', 'a' => 'Aa'
                    ];
                    
                    $posKey = strtolower(trim($posicao));
                    $posSigla = $posicaoMap[$posKey] ?? null;

                    if ($posSigla) {
                        $index = array_search($posSigla, $mapeamentoPosicoes);
                        if ($index !== false) {
                            $query .= " AND SUBSTRING(j.StringPosicoes, ?, 1) = '1'";
                            $params[] = $index + 1;
                        }
                    }
                }
                
                $query .= " ORDER BY j.Nivel DESC LIMIT 30";
                
                $stmt = $db->prepare($query);
                $stmt->execute($params);
                $jogadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($jogadores)) {
                    $text = "Nenhum jogador encontrado com as características fornecidas.";
                } else {
                    $text = "Resultados da pesquisa no mercado:\n\n";
                    foreach ($jogadores as $j) {
                        $clubeStr = $j['ClubeNome'] ? "Clube: {$j['ClubeNome']}" : "Sem Clube";
                        $donoStr = $j['DonoClube'] ? " (Dono: {$j['DonoClube']})" : "";
                        
                        // Parse StringPosicoes to readable list
                        $posStr = $j['StringPosicoes'];
                        $posList = [];
                        for ($i = 0; $i < 15; $i++) {
                            if (isset($posStr[$i]) && $posStr[$i] === '1') {
                                $posList[] = $mapeamentoPosicoes[$i];
                            }
                        }
                        $posText = implode(', ', $posList) ?: 'Nenhuma';

                        $text .= "- ID: {$j['ID']} | {$j['Nome']} | Nível: {$j['Nivel']} | Posições: {$posText} | Idade: {$j['Idade']} anos | Nacionalidade: {$j['Nacionalidade']} | Valor: R$ " . number_format($j['valor'], 2, ',', '.') . " | {$clubeStr}{$donoStr}\n";
                    }
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'analisar_taticas') {
                $clubeArg = $arguments['clube'] ?? $arguments['clube_id'] ?? null;
                $clube_id = obterIdClube($db, $clubeArg, $usuarioLogado);

                if ($clube_id <= 0) {
                    throw new Exception("Não foi possível identificar o clube informado.");
                }

                // Nome do clube
                $stmtNomeClube = $db->prepare("SELECT Nome FROM clube WHERE ID = ? LIMIT 1");
                $stmtNomeClube->execute([$clube_id]);
                $nomeClube = $stmtNomeClube->fetchColumn() ?: "Clube #{$clube_id}";

                // Obter treinador atual do clube
                $tecnicoInfo = obterIdOuInfoTecnico($db, null, $clube_id);

                $query = "SELECT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), Nascimento))/365) as Idade, StringPosicoes, (Nivel + IFNULL(c.ModificadorNivel, 0)) as Nivel, a.Nivel as NivelBase, IFNULL(c.ModificadorNivel, 0) as ModificadorNivel, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao
                          FROM jogador a 
                          LEFT JOIN contratos_jogador c ON c.jogador = a.ID AND c.tipoContrato = 0
                          WHERE c.clube = ?
                            AND a.disponibilidade >= 0
                          ORDER BY c.titularidade DESC, c.posicaoBase ASC, (Nivel + IFNULL(c.ModificadorNivel, 0)) DESC";
                $stmt = $db->prepare($query);
                $stmt->execute([$clube_id]);
                $jogadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($jogadores)) {
                    $text = "Nenhum jogador encontrado para o clube '{$nomeClube}' (ID {$clube_id}) para análise tática.";
                } else {
                    $rotuloHexa = obterRotuloHexacolor();
                    $rotuloHexaUpper = strtoupper($rotuloHexa);
                    $text = "=== ANÁLISE TÁTICA AVANÇADA (ENGINE {$rotuloHexaUpper}) ===\n";
                    $text .= "Clube: {$nomeClube} (ID: {$clube_id})\n";
                    
                    if ($tecnicoInfo) {
                        $mentIdx = intval($tecnicoInfo['Mentalidade']);
                        $estIdx = intval($tecnicoInfo['Estilo']);
                        $mentDesc = $mapMentalidadesTecnico[$mentIdx] ?? "Balanceada (0.0)";
                        $estDesc = $mapEstilosTecnico[$estIdx] ?? "Equilibrado";
                        $text .= "Treinador: {$tecnicoInfo['Nome']} (Nível: {$tecnicoInfo['Nivel']})\n";
                        $text .= "- Mentalidade do Técnico: {$mentDesc}\n";
                        $text .= "- Estilo do Técnico: {$estDesc}\n\n";
                    } else {
                        $text .= "Treinador: Sem técnico vinculado cadastrado (considere estilo neutro ou recomende o perfil ideal de treinador).\n\n";
                    }

                    $text .= "--- DIRETRIZES DA ENGINE HEXACOLOR YMT (FÍSICA DE SIMULAÇÃO) ---\n";
                    $text .= "1. RECÁLCULO PROPORCIONAL DE ATRIBUTOS COM O NÍVEL (ControladorAtributos):\n";
                    $text .= "   - Os atributos no banco de dados representam proporções do perfil do atleta. O simulador recalcula a soma total para atingir Nível * 0.65 (linha) ou Nível * 0.50 (goleiro).\n";
                    $text .= "   - Nos duelos de jogadas e finalizações (ControladorDisputas), o valor de confronto confronta diretamente (Nível + AtributoRecalculado).\n";
                    $text .= "   - Portanto, o Nível Geral é a âncora soberana: um atleta com Nível 85 e atributo 5.5 supera amplamente um atleta de Nível 72 com atributo 6.5.\n";
                    $text .= "2. BÔNUS DE CRIAÇÃO E DEFESA POR POSIÇÃO (bonusposcriacao):\n";
                    $text .= "   - Goleiro (G): Defesa pura. Reflexos combate Finalização; Saídas combate Faro de Gol e infiltrações; Jogo Aéreo combate Cabeceamento; Segurança reduz rebotes.\n";
                    $text .= "   - Zagueiro (Z): Proteção geral máxima (DefInvasão: 0.40, DefFinalização: 0.35, DefCabeceio: 0.45). Atributos vitais: Marcação, Desarme, Força, Cabeceamento e Velocidade.\n";
                    $text .= "   - Laterais/Alas (LD/LE, AD/AE): Combatem jogadas aéreas do setor (DefCab: 0.60) e geram bolas na área (Cab: 0.45-0.55). Atributos vitais: Velocidade, Cruzamento e Desarme.\n";
                    $text .= "   - Volante (V): Barreira central contra chutes de média distância (DefFinalização: 0.50, maior do jogo!). Atributos vitais: Desarme, Marcação, Força e Visão de Jogo.\n";
                    $text .= "   - Meias (MC / MA): MA tem o maior peso em arremates diretos (Finalização: 0.55); MC é articulador de passe. Atributos vitais: Visão de Jogo (confronta Marcação), Técnica, Controle de Bola e Finalização.\n";
                    $text .= "   - Pontas (PD/PE) e Meias Abertos (MD/ME): Líderes em cruzamentos no motor (CabD/CabE: 0.70). Atributos vitais: Velocidade, Cruzamento, Técnica e Finalização.\n";
                    $text .= "   - 2º Atacante / Movimentação (Am): Maior bônus de infiltração do simulador (Invasão: 0.65). Atributos vitais: Movimentação, Velocidade, Técnica e Faro de Gol.\n";
                    $text .= "   - Centroavante (Aa): Especialista de área e finalização aérea (Finalização: 0.40, Cabeceio: 0.50). Atributos vitais: Finalização, Faro de Gol, Cabeceamento e Força.\n";
                    $text .= "3. REGRA DE IMPROVISAÇÃO ESTRITA: O simulador penaliza severamente atributos de qualquer atleta escalado fora de posições com bit '1' na sua lista de posições. NUNCA improvise jogadores em posições que eles não suportam.\n";
                    $text .= "4. SINERGIA COM O TÉCNICO: A formação tática deve se alinhar ao Estilo e à Mentalidade do treinador para extrair os multiplicadores positivos do motor.\n\n";

                    $text .= "--- ELENCO DISPONÍVEL ---\n";
                    foreach ($jogadores as $j) {
                        $posicoes = decodificarPosicoesAtleta($j['StringPosicoes']);
                        $posListStr = !empty($posicoes) ? implode(', ', $posicoes) : 'Nenhuma';
                        $isGoleiro = in_array('G', $posicoes);
                        $atrEf = recalcularAtributosYMT($j, $isGoleiro);

                        $modStr = ($j['ModificadorNivel'] != 0) ? " [Base:{$j['NivelBase']}, Mod:{$j['ModificadorNivel']}]" : "";
                        $text .= "- {$j['nomeJogador']} (ID: {$j['idJogador']}) | NÍVEL GERAL: {$j['Nivel']}{$modStr} | Idade: {$j['Idade']} anos | Posições: [{$posListStr}]\n";
                        if ($isGoleiro) {
                            $text .= sprintf(
                                "  Atributos GK Efetivos (YMT): Ref=%.1f Sai=%.1f JoA=%.1f Seg=%.1f Pen=%.1f\n",
                                $atrEf['Reflexos'] ?? 0, $atrEf['Saidas'] ?? 0, $atrEf['JogoAereo'] ?? 0, $atrEf['Seguranca'] ?? 0, $atrEf['DefesaPenaltis'] ?? 0
                            );
                        } else {
                            $text .= sprintf(
                                "  Atributos Linha Efetivos (YMT): Vel=%.1f For=%.1f Marc=%.1f Des=%.1f Vis=%.1f Cruz=%.1f Cab=%.1f Tec=%.1f Contr=%.1f Fin=%.1f Faro=%.1f Mov=%.1f\n",
                                $atrEf['Velocidade'] ?? 0, $atrEf['Forca'] ?? 0, $atrEf['Marcacao'] ?? 0, $atrEf['Desarme'] ?? 0, $atrEf['VisaoJogo'] ?? 0, $atrEf['Cruzamentos'] ?? 0, $atrEf['Cabeceamento'] ?? 0, $atrEf['Tecnica'] ?? 0, $atrEf['ControleBola'] ?? 0, $atrEf['Finalizacao'] ?? 0, $atrEf['FaroGol'] ?? 0, $atrEf['Movimentacao'] ?? 0
                            );
                        }
                    }

                    $text .= "\n--- INSTRUÇÕES DE RESPOSTA ---\n";
                    $text .= "Com base nas diretrizes do {$rotuloHexa} e nos atributos deste elenco:\n";
                    $text .= "1. Sugira o Esquema Tático Ideal (ex: 4-3-3, 3-5-2, 4-2-3-1, 4-4-2, etc.) que maximize as forças do elenco e a sinergia com o treinador.\n";
                    $text .= "2. Escale os 11 Titulares ideais indicando a posição exata de cada um (respeitando estritamente as posições suportadas por cada atleta, sem improvisação).\n";
                    $text .= "3. Justifique a escolha de cada setor (Goleiro, Defesa, Meio-campo e Ataque) com base nos duelos e bônus do simulador.\n";
                    $text .= "4. Indique cobradores ideais (Faltas, Pênaltis e Escanteios) e os principais reservas imediatos para mudanças táticas.\n";
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'sugerir_convocacao_selecao') {
                $selecaoArg = $arguments['selecao'] ?? null;
                $tecnicoArg = $arguments['tecnico'] ?? null;
                $tamanhoConvocacao = isset($arguments['tamanho_convocacao']) ? min(30, max(15, intval($arguments['tamanho_convocacao']))) : 23;

                $selInfo = obterInfoSelecao($db, $selecaoArg);
                if (!$selInfo) {
                    throw new Exception("Não foi possível encontrar a seleção nacional informada ('" . htmlspecialchars($selecaoArg) . "'). Verifique o nome da seleção ou do país.");
                }

                $idSelecao = intval($selInfo['ID']);
                $nomeSelecao = $selInfo['Nome'];
                $idPais = intval($selInfo['idPais']);
                $nomePais = $selInfo['nomePais'] ?: $nomeSelecao;
                $sexoSelecao = intval($selInfo['Sexo'] ?? 0);
                $statusSelecao = intval($selInfo['statusSelecao'] ?? 1);

                // Categoria e limite de idade
                $categoriaStr = "Principal (Sem limite de idade)";
                $dataMinima = '1900-01-01';
                $temLimiteIdade = 0;
                if ($statusSelecao === 2) {
                    $categoriaStr = "Olímpica / Sub-23 (<= 23 anos)";
                    $temLimiteIdade = 1;
                    $dataMinima = date('Y-m-d', strtotime("-23 years"));
                } elseif ($statusSelecao === 3) {
                    $categoriaStr = "Sub-20 (<= 20 anos)";
                    $temLimiteIdade = 1;
                    $dataMinima = date('Y-m-d', strtotime("-20 years"));
                } elseif ($statusSelecao === 4) {
                    $categoriaStr = "Sub-18 (<= 18 anos)";
                    $temLimiteIdade = 1;
                    $dataMinima = date('Y-m-d', strtotime("-18 years"));
                }

                // Identificar o técnico
                $tecnicoInfo = null;
                if (!empty($tecnicoArg)) {
                    $tecnicoInfo = obterIdOuInfoTecnico($db, $tecnicoArg);
                }
                if (!$tecnicoInfo) {
                    // Buscar técnico vinculado à seleção em contratos_tecnico
                    $tecnicoInfo = obterIdOuInfoTecnico($db, null, $idSelecao);
                }

                // Consultar todos os jogadores elegíveis do país
                $queryElegiveis = "
                    SELECT 
                        j.ID as idJogador,
                        j.Nome as nomeJogador,
                        TIMESTAMPDIFF(YEAR, j.Nascimento, CURDATE()) as Idade,
                        (j.Nivel + IFNULL(c.ModificadorNivel, 0)) as NivelReal,
                        j.Nivel as NivelBase,
                        IFNULL(c.ModificadorNivel, 0) as ModificadorNivel,
                        j.StringPosicoes,
                        j.Marcacao, j.Desarme, j.VisaoJogo, j.Movimentacao, j.Cruzamentos, j.Cabeceamento,
                        j.Tecnica, j.ControleBola, j.Finalizacao, j.FaroGol, j.Velocidade, j.Forca,
                        j.Reflexos, j.Seguranca, j.Saidas, j.JogoAereo, j.Lancamentos, j.DefesaPenaltis, j.Determinacao,
                        b.Nome as clubeAtual
                    FROM jogador j
                    LEFT JOIN contratos_jogador c ON j.ID = c.jogador AND c.tipoContrato = 0
                    LEFT JOIN clube b ON c.clube = b.ID
                    WHERE j.Pais = :paisId
                      AND j.Sexo = :sexoSelecao
                      AND j.disponibilidade >= 0
                      AND (j.data_falecimento IS NULL OR j.data_falecimento = '0000-00-00')
                      AND (:temLimite = 0 OR j.Nascimento >= :dataMinima)
                    GROUP BY j.ID
                    ORDER BY NivelReal DESC, j.Nome ASC
                ";
                $stmtEleg = $db->prepare($queryElegiveis);
                $stmtEleg->bindValue(':paisId', $idPais, PDO::PARAM_INT);
                $stmtEleg->bindValue(':sexoSelecao', $sexoSelecao, PDO::PARAM_INT);
                $stmtEleg->bindValue(':temLimite', $temLimiteIdade, PDO::PARAM_INT);
                $stmtEleg->bindValue(':dataMinima', $dataMinima);
                $stmtEleg->execute();
                $todosElegiveis = $stmtEleg->fetchAll(PDO::FETCH_ASSOC);

                if (empty($todosElegiveis)) {
                    $text = "Nenhum atleta elegível encontrado para a seleção '{$nomeSelecao}' ({$nomePais} - {$categoriaStr}).";
                } else {
                    $totalElegiveis = count($todosElegiveis);
                    $rotuloHexa = obterRotuloHexacolor();
                    $rotuloHexaUpper = strtoupper($rotuloHexa);

                    $text = "=== SUGESTÃO DE CONVOCAÇÃO & ESCALAÇÃO DE SELEÇÃO ({$rotuloHexaUpper}) ===\n";
                    $text .= "Seleção: {$nomeSelecao} (País: {$nomePais} | ID: {$idSelecao})\n";
                    $text .= "Categoria: {$categoriaStr} | Vagas a convocar: {$tamanhoConvocacao} atletas (Total de elegíveis em atividade: {$totalElegiveis})\n";

                    if ($tecnicoInfo) {
                        $mentIdx = intval($tecnicoInfo['Mentalidade']);
                        $estIdx = intval($tecnicoInfo['Estilo']);
                        $mentDesc = $mapMentalidadesTecnico[$mentIdx] ?? "Balanceada (0.0)";
                        $estDesc = $mapEstilosTecnico[$estIdx] ?? "Equilibrado";
                        $text .= "\nTREINADOR SELECIONADO: {$tecnicoInfo['Nome']} (ID: {$tecnicoInfo['ID']} | Nível: {$tecnicoInfo['Nivel']})\n";
                        $text .= "- Mentalidade: {$mentDesc}\n";
                        $text .= "- Estilo Tático: {$estDesc}\n";
                    } else {
                        $text .= "\nTREINADOR: Não especificado (análise considerando perfil balanceado / recomende o perfil ideal para esta geração de atletas).\n";
                    }

                    $text .= "\n--- REGRAS DE SIMULAÇÃO HEXACOLOR YMT: NÍVEL + ATRIBUTOS ---\n";
                    $text .= "1. RECÁLCULO PROPORCIONAL DE ATRIBUTOS COM O NÍVEL (ControladorAtributos):\n";
                    $text .= "   - No Hexacolor YMT, os atributos cadastrados são proporções da soma teórica (Nível * 0.65 para linha ou Nível * 0.50 para goleiro).\n";
                    $text .= "   - A engine recalcula dinamicamente cada atributo do jogador multiplicando pelo fator (SomaDesejada / SomaInformada).\n";
                    $text .= "   - Nos duelos de jogadas e finalizações (ControladorDisputas), o confronto é calculado com (Nível + AtributoRecalculado).\n";
                    $text .= "   - Portanto, os 'Atributos Efetivos (YMT)' listados abaixo já foram recalculados proporcionalmente pelo motor. O NÍVEL GERAL continua sendo o balizador central primário de consistência e tempo de reação.\n";
                    $text .= "   - CRITÉRIO MANDATÓRIO: Convocação e 11 titulares DEVEM priorizar os atletas de MAIOR NÍVEL GERAL em cada setor. Os atributos servem para desempatar atletas de mesmo patamar ou encaixar o perfil tático ideal.\n";
                    $text .= "2. PROIBIÇÃO ABSOLUTA DE ATLETAS APOSENTADOS:\n";
                    $text .= "   - Todos os atletas listados abaixo estão ativos e confirmados como NÃO-aposentados. É expressamente proibido sugerir, inventar ou convocar atletas que já estejam aposentados ou que não constem na lista ativa deste relatório.\n";
                    $text .= "3. COBERTURA TOTAL DE POSIÇÕES: Uma convocação deve ter no mínimo 3 Goleiros e pelo menos 2 atletas naturais para cada posição tática planejada, evitando buracos por lesão/suspensão.\n";
                    $text .= "4. TOLERÂNCIA ZERO À IMPROVISAÇÃO: O simulador penaliza brutalmente atletas escalados fora das posições marcadas com '1' no seu StringPosicoes. Todos os 11 titulares e reservas devem estar em suas posições naturais.\n";
                    $text .= "5. BÔNUS POR SETOR DA ENGINE:\n";
                    $text .= "   - Goleiros (G): Nível + Reflexos (chutes diretos), Saídas (infiltrações), Jogo Aéreo (bolas altas), Segurança (rebotes).\n";
                    $text .= "   - Zagueiros (Z): Maior proteção defensiva global (DefInvasão: 0.40, DefFinalização: 0.35, DefCabeceio: 0.45). Nível + Marcação, Desarme, Cabeceamento, Força, Velocidade.\n";
                    $text .= "   - Laterais/Alas (LD/LE, AD/AE): Protegem laterais (DefCab: 0.60) e geram bolas na área (CabD/CabE: 0.45-0.55). Nível + Velocidade, Cruzamento, Desarme.\n";
                    $text .= "   - Volantes (V): Bloqueiam finalizações centrais (DefFinalização: 0.50). Nível + Desarme, Marcação, Força e Visão de Jogo.\n";
                    $text .= "   - Meias (MC/MA): MA arremata de longe (Finalização: 0.55); MC dita passe e cadência. Nível + Visão de Jogo (assistências), Técnica, Controle de Bola e Finalização.\n";
                    $text .= "   - Pontas (PD/PE): Especialistas em cruzamento (CabD/CabE: 0.70). Nível + Velocidade, Cruzamento, Técnica.\n";
                    $text .= "   - 2º Atacante (Am): Maior bônus de infiltração do jogo (Invasão: 0.65). Nível + Movimentação, Velocidade, Técnica e Faro.\n";
                    $text .= "   - Centroavante (Aa): Homem-gol no chão e no alto (Finalização: 0.40, Cabeceio: 0.50). Nível + Finalização, Faro de Gol, Cabeceamento e Força.\n";
                    $text .= "6. SINERGIA COM O TÉCNICO: Se o treinador for de Contra-Ataque, priorize atletas de alta Velocidade e Infiltração (Am, PD/PE); se for de Laterais Ofensivos, priorize alas com alto Cruzamento e atacante de área cabeceador; se for de Posse/Cadenciar, privilegie meias técnicos e finalizadores.\n\n";

                    // Agrupar atletas elegíveis por setores para entregar ao LLM os mais relevantes
                    $goleiros = [];
                    $defensores = [];
                    $laterais = [];
                    $meioCampistas = [];
                    $atacantes = [];

                    foreach ($todosElegiveis as $atleta) {
                        $posicoes = decodificarPosicoesAtleta($atleta['StringPosicoes']);
                        $atleta['posicoesLista'] = $posicoes;

                        if (in_array('G', $posicoes)) {
                            $goleiros[] = $atleta;
                        }
                        if (in_array('Z', $posicoes)) {
                            $defensores[] = $atleta;
                        }
                        if (in_array('LD', $posicoes) || in_array('LE', $posicoes) || in_array('AD', $posicoes) || in_array('AE', $posicoes)) {
                            $laterais[] = $atleta;
                        }
                        if (in_array('V', $posicoes) || in_array('MC', $posicoes) || in_array('MA', $posicoes) || in_array('MD', $posicoes) || in_array('ME', $posicoes)) {
                            $meioCampistas[] = $atleta;
                        }
                        if (in_array('Aa', $posicoes) || in_array('Am', $posicoes) || in_array('PD', $posicoes) || in_array('PE', $posicoes)) {
                            $atacantes[] = $atleta;
                        }
                    }

                    // Função local para formatar lista resumida de atletas para o LLM com recálculo YMT
                    $formatarSetor = function($lista, $limite, $isGoleiro = false) {
                        $out = "";
                        $count = 0;
                        foreach ($lista as $j) {
                            if ($count++ >= $limite) break;
                            $posStr = implode('/', $j['posicoesLista']) ?: 'Sem Posição';
                            $clubeStr = $j['clubeAtual'] ? " ({$j['clubeAtual']})" : " (Sem clube)";
                            $modStr = ($j['ModificadorNivel'] != 0) ? " [Base:{$j['NivelBase']}, Mod:{$j['ModificadorNivel']}]" : "";
                            $atrEf = recalcularAtributosYMT($j, $isGoleiro);

                            $out .= "- [ID: {$j['idJogador']}] {$j['nomeJogador']}{$clubeStr} | NÍVEL GERAL: {$j['NivelReal']}{$modStr} | Idade: {$j['Idade']} anos | Posições: [{$posStr}]\n";
                            if ($isGoleiro) {
                                $out .= sprintf(
                                    "  Atributos GK Efetivos (YMT): Ref=%.1f Sai=%.1f JoA=%.1f Seg=%.1f Pen=%.1f\n",
                                    $atrEf['Reflexos'] ?? 0, $atrEf['Saidas'] ?? 0, $atrEf['JogoAereo'] ?? 0, $atrEf['Seguranca'] ?? 0, $atrEf['DefesaPenaltis'] ?? 0
                                );
                            } else {
                                $out .= sprintf(
                                    "  Atributos Linha Efetivos (YMT): Vel=%.1f For=%.1f Marc=%.1f Des=%.1f Vis=%.1f Cruz=%.1f Cab=%.1f Tec=%.1f Contr=%.1f Fin=%.1f Faro=%.1f Mov=%.1f\n",
                                    $atrEf['Velocidade'] ?? 0, $atrEf['Forca'] ?? 0, $atrEf['Marcacao'] ?? 0, $atrEf['Desarme'] ?? 0, $atrEf['VisaoJogo'] ?? 0, $atrEf['Cruzamentos'] ?? 0, $atrEf['Cabeceamento'] ?? 0, $atrEf['Tecnica'] ?? 0, $atrEf['ControleBola'] ?? 0, $atrEf['Finalizacao'] ?? 0, $atrEf['FaroGol'] ?? 0, $atrEf['Movimentacao'] ?? 0
                                );
                            }
                        }
                        return $out;
                    };

                    $text .= "--- PRINCIPAIS CANDIDATOS ATIVOS POR SETOR ---\n";
                    $text .= "### GOLEIROS DISPONÍVEIS:\n" . $formatarSetor($goleiros, 6, true) . "\n";
                    $text .= "### ZAGUEIROS DISPONÍVEIS:\n" . $formatarSetor($defensores, 10, false) . "\n";
                    $text .= "### LATERAIS E ALAS DISPONÍVEIS:\n" . $formatarSetor($laterais, 10, false) . "\n";
                    $text .= "### MEIO-CAMPISTAS E VOLANTES DISPONÍVEIS:\n" . $formatarSetor($meioCampistas, 12, false) . "\n";
                    $text .= "### ATACANTES E PONTAS DISPONÍVEIS:\n" . $formatarSetor($atacantes, 12, false) . "\n";

                    $text .= "--- MISSÃO DO ASSISTENTE ---\n";
                    $text .= "1. LISTA DE CONVOCAÇÃO FINAL ({$tamanhoConvocacao} Atletas):\n";
                    $text .= "   - Selecione exatamente {$tamanhoConvocacao} atletas dentre os candidatos ativos acima.\n";
                    $text .= "   - Lembre-se: O NÍVEL GERAL é a base primária da hierarquia de convocação e dos titulares. Use os atributos específicos para refinar o perfil e desempatar atletas de mesmo nível.\n";
                    $text .= "   - Garanta cobertura com 3 Goleiros e pelo menos 2 atletas naturais para cada função.\n\n";
                    $text .= "2. ESQUEMA TÁTICO E ESCALAÇÃO DOS 11 TITULARES:\n";
                    $text .= "   - Determine a melhor formação tática (ex: 4-3-3, 3-5-2, 4-2-3-1, 4-4-2) alinhada ao Estilo e à Mentalidade do treinador.\n";
                    $text .= "   - Escale os 11 titulares priorizando os atletas de MAIOR NÍVEL GERAL para cada posição suportada naturalmente no StringPosicoes (proibida qualquer improvisação).\n";
                    $text .= "   - Justifique a escolha demonstrando como Nível Geral + Atributos superam os adversários no simulador.\n\n";
                    $text .= "3. BATEDORES E ESTRATÉGIA:\n";
                    $text .= "   - Aponte o Capitão, cobrador de pênaltis, faltas e escanteios.\n";
                    $text .= "   - Resuma a estratégia de jogo no simulador (ex: explorar cruzamentos, infiltração em velocidade, arremates de longe, solidez defensiva).\n";
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'propor_negociacoes_liga') {
                $ligaArg = $arguments['liga'] ?? null;
                $clubeFocoArg = $arguments['clube_foco'] ?? null;
                $incluirEmprestimos = array_key_exists('incluir_emprestimos', $arguments) ? (bool)$arguments['incluir_emprestimos'] : true;
                $incluirDivisoesInferiores = array_key_exists('incluir_divisoes_inferiores', $arguments) ? (bool)$arguments['incluir_divisoes_inferiores'] : true;
                $idadeMax = min(45, max(16, isset($arguments['idade_max']) ? intval($arguments['idade_max']) : 45));

                $ligaInfo = obterInfoLiga($db, $ligaArg);
                if (!$ligaInfo) {
                    throw new Exception("Não foi possível encontrar a liga informada ('" . htmlspecialchars((string)$ligaArg) . "'). Verifique o ID, nome ou URL.");
                }

                $idLiga = intval($ligaInfo['id']);
                $nomeLiga = $ligaInfo['nome'] ?: "Liga #{$idLiga}";
                $idPaisLiga = intval($ligaInfo['idPais'] ?? 0);
                $sexoLiga = intval($ligaInfo['Sexo'] ?? 0);
                $nomePaisLiga = $ligaInfo['nomePais'] ?: 'País N/D';
                $tierLiga = $ligaInfo['tier'] !== null && $ligaInfo['tier'] !== '' ? $ligaInfo['tier'] : '-';
                $tierLigaNum = is_numeric($ligaInfo['tier'] ?? null) ? intval($ligaInfo['tier']) : 0;
                $limiteIdadeLiga = !empty($ligaInfo['limite_idade']) ? intval($ligaInfo['limite_idade']) : 0;
                $idadeMaxAlvo = ($limiteIdadeLiga > 0) ? min($idadeMax, $limiteIdadeLiga) : $idadeMax;
                $janelaStatusStr = !empty($ligaInfo['janelaAberta']) ? "ABERTA neste mês" : "FECHADA neste mês (atenção: propostas reais podem ficar bloqueadas até a abertura da janela)";

                // Carregar todos os clubes da liga (apenas clubes reais, status = 0 ou NULL)
                $queryClubes = "SELECT c.ID, c.Nome, c.TresLetras as Sigla, c.Pais as idPais, c.Sexo, p.nome as nomePais, u.nome as nomeDono
                                FROM clube c
                                LEFT JOIN paises p ON c.Pais = p.id
                                LEFT JOIN usuarios u ON p.dono = u.id
                                WHERE c.liga = ? AND (c.status = 0 OR c.status IS NULL)
                                ORDER BY c.Nome ASC";
                $stmtClubes = $db->prepare($queryClubes);
                $stmtClubes->execute([$idLiga]);
                $clubesLiga = $stmtClubes->fetchAll(PDO::FETCH_ASSOC);

                if (empty($clubesLiga)) {
                    $text = "Nenhum clube ativo encontrado na liga '{$nomeLiga}' (ID {$idLiga}).";
                } else {
                    $clubesPorId = [];
                    $clubIds = [];
                    foreach ($clubesLiga as $cl) {
                        $cid = intval($cl['ID']);
                        $clubIds[] = $cid;
                        $clubesPorId[$cid] = $cl;
                    }

                    // Resolver clube foco, se informado
                    $clubeFocoId = 0;
                    if (!empty($clubeFocoArg)) {
                        if (is_numeric($clubeFocoArg) && isset($clubesPorId[intval($clubeFocoArg)])) {
                            $clubeFocoId = intval($clubeFocoArg);
                        } else {
                            $termoFoco = trim((string)$clubeFocoArg);
                            foreach ($clubesPorId as $cid => $cl) {
                                if (strcasecmp($cl['Nome'], $termoFoco) === 0 || strcasecmp((string)$cl['Sigla'], $termoFoco) === 0) {
                                    $clubeFocoId = $cid;
                                    break;
                                }
                            }
                            if ($clubeFocoId === 0) {
                                foreach ($clubesPorId as $cid => $cl) {
                                    if (stripos($cl['Nome'], $termoFoco) !== false) {
                                        $clubeFocoId = $cid;
                                        break;
                                    }
                                }
                            }
                        }
                        if ($clubeFocoId === 0) {
                            throw new Exception("O clube foco '{$clubeFocoArg}' não foi encontrado entre os clubes da liga '{$nomeLiga}' (ID {$idLiga}).");
                        }
                    }

                    $placeholders = implode(',', array_fill(0, count($clubIds), '?'));

                    // 1. Consulta em lote de técnicos vinculados
                    $tecnicosPorClube = [];
                    $qTec = "SELECT ct.clube, t.ID, t.Nome, t.Nivel, t.Mentalidade, t.Estilo, IFNULL(ct.modificadorNivel, 0) as modificadorNivel
                             FROM contratos_tecnico ct
                             INNER JOIN tecnico t ON ct.tecnico = t.ID
                             WHERE ct.clube IN ({$placeholders})";
                    $stTec = $db->prepare($qTec);
                    $stTec->execute($clubIds);
                    while ($rt = $stTec->fetch(PDO::FETCH_ASSOC)) {
                        $cid = intval($rt['clube']);
                        if (!isset($tecnicosPorClube[$cid])) {
                            $tecnicosPorClube[$cid] = $rt;
                        }
                    }

                    // 2. Consulta em lote de finanças / caixa
                    $financasPorClube = obterFinancasClubes($db, $clubIds);

                    // 3. Consulta em lote de jogadores ativos dos clubes da liga
                    $qJog = "SELECT c.clube as idClube,
                                    j.ID as idJogador,
                                    j.Nome as nomeJogador,
                                    TIMESTAMPDIFF(YEAR, j.Nascimento, CURDATE()) as Idade,
                                    (j.Nivel + IFNULL(c.ModificadorNivel, 0)) as NivelReal,
                                    j.Nivel as NivelBase,
                                    IFNULL(c.ModificadorNivel, 0) as ModificadorNivel,
                                    j.StringPosicoes,
                                    j.valor,
                                    j.disponibilidade,
                                    c.titularidade,
                                    c.posicaoBase,
                                    c.clubeVinculado,
                                    pos.Sigla as siglaPosBase,
                                    cv.Nome as nomeClubeVinculado,
                                    p.sigla as nacSigla,
                                    j.Marcacao, j.Desarme, j.VisaoJogo, j.Movimentacao, j.Cruzamentos, j.Cabeceamento,
                                    j.Tecnica, j.ControleBola, j.Finalizacao, j.FaroGol, j.Velocidade, j.Forca,
                                    j.Reflexos, j.Seguranca, j.Saidas, j.JogoAereo, j.Lancamentos, j.DefesaPenaltis, j.Determinacao
                             FROM contratos_jogador c
                             INNER JOIN jogador j ON j.ID = c.jogador
                             LEFT JOIN posicoes pos ON pos.ID = c.posicaoBase
                             LEFT JOIN clube cv ON cv.ID = c.clubeVinculado AND c.clubeVinculado <> 0
                             LEFT JOIN paises p ON p.id = j.Pais
                             WHERE c.clube IN ({$placeholders})
                               AND c.tipoContrato = 0
                               AND j.disponibilidade >= 0
                               AND (j.data_falecimento IS NULL OR j.data_falecimento = '0000-00-00')
                             ORDER BY c.clube ASC, c.titularidade DESC, NivelReal DESC, j.Nome ASC";
                    $stJog = $db->prepare($qJog);
                    $stJog->execute($clubIds);

                    $jogadoresPorClube = [];
                    foreach ($clubIds as $cid) {
                        $jogadoresPorClube[$cid] = [];
                    }

                    $somaValorLiga = 0.0;
                    $totalJogadoresLiga = 0;

                    while ($rj = $stJog->fetch(PDO::FETCH_ASSOC)) {
                        $idade = intval($rj['Idade']);
                        if ($idade > 45) {
                            continue;
                        }
                        $cid = intval($rj['idClube']);
                        $posLista = decodificarPosicoesAtleta($rj['StringPosicoes'] ?? '');
                        $isGoleiro = in_array('G', $posLista);
                        $rj['posicoesLista'] = $posLista;
                        $rj['isGoleiro'] = $isGoleiro;
                        $rj['topAtrYMT'] = resumoTopAtributosYMT($rj, $isGoleiro, 5);
                        $rj['NivelReal'] = intval($rj['NivelReal']);
                        $rj['Idade'] = $idade;
                        $rj['valor'] = floatval($rj['valor']);
                        $rj['disponibilidade'] = intval($rj['disponibilidade']);
                        $rj['titularidade'] = intval($rj['titularidade']);
                        $rj['clubeVinculado'] = intval($rj['clubeVinculado'] ?? 0);
                        $rj['emprestadoTerceiro'] = ($rj['clubeVinculado'] > 0 && $rj['clubeVinculado'] !== $cid);

                        $jogadoresPorClube[$cid][] = $rj;
                        $somaValorLiga += $rj['valor'];
                        $totalJogadoresLiga++;
                    }

                    $valorMedioJogadorLiga = ($totalJogadoresLiga > 0) ? ($somaValorLiga / $totalJogadoresLiga) : 1000000.0;
                    $limiteApertado = max(1000000.0, $valorMedioJogadorLiga);
                    $limiteConfortavel = max(3000000.0, $valorMedioJogadorLiga * 3.0);

                    // Analisar cada clube (métricas, liquidez, carências e excedentes)
                    $analisesClubes = [];
                    $radarLuxoVenda = [];
                    $radarJovens = [];

                    foreach ($clubIds as $cid) {
                        $cl = $clubesPorId[$cid];
                        $lista = $jogadoresPorClube[$cid];
                        $fin = $financasPorClube[$cid] ?? ['saldoCaixa' => 0.0, 'balancoTransf' => 0.0, 'saldoFin' => 0.0, 'qtdFin' => 0];
                        $saldoCaixa = $fin['saldoCaixa'];

                        if ($saldoCaixa <= 0) {
                            $liquidez = 'CRÍTICO/NEGATIVO';
                        } elseif ($saldoCaixa < $limiteApertado) {
                            $liquidez = 'APERTADO';
                        } elseif ($saldoCaixa < $limiteConfortavel) {
                            $liquidez = 'MODERADO';
                        } else {
                            $liquidez = 'CONFORTÁVEL';
                        }

                        $titulares = [];
                        $reservas = [];
                        $suplentes = [];
                        $contagemPosNaturais = [];
                        $valorElenco = 0.0;
                        $somaNvGeral = 0;

                        foreach ($lista as $j) {
                            $valorElenco += $j['valor'];
                            $somaNvGeral += $j['NivelReal'];
                            foreach ($j['posicoesLista'] as $posSigla) {
                                $contagemPosNaturais[$posSigla] = ($contagemPosNaturais[$posSigla] ?? 0) + 1;
                            }
                            if ($j['titularidade'] === 1) {
                                $titulares[] = $j;
                            } elseif ($j['titularidade'] === 0) {
                                $reservas[] = $j;
                            } else {
                                $suplentes[] = $j;
                            }
                        }

                        $qtdTotal = count($lista);
                        $mediaGeral = ($qtdTotal > 0) ? ($somaNvGeral / $qtdTotal) : 0.0;

                        $somaNvTit = 0;
                        $somaIdadeTit = 0;
                        $qtdTit = count($titulares);
                        foreach ($titulares as $t) {
                            $somaNvTit += $t['NivelReal'];
                            $somaIdadeTit += $t['Idade'];
                        }
                        $mediaTit = ($qtdTit > 0) ? ($somaNvTit / $qtdTit) : $mediaGeral;
                        $mediaIdadeTit = ($qtdTit > 0) ? ($somaIdadeTit / $qtdTit) : 0.0;

                        // Detectar carências automáticas
                        $carencias = [];
                        if ($qtdTit < 11) {
                            $carencias[] = "Escalação incompleta ({$qtdTit}/11 titulares)";
                        }

                        foreach ($titulares as &$t) {
                            $flagsTit = [];
                            $posBase = trim((string)($t['siglaPosBase'] ?? ''));
                            if ($posBase !== '' && !in_array($posBase, $t['posicoesLista'])) {
                                $flagsTit[] = "IMPROVISADO em {$posBase}";
                                $carencias[] = "Improvisação: {$t['nomeJogador']} (Nv {$t['NivelReal']}, nat: " . (implode('/', $t['posicoesLista']) ?: 'N/D') . ") escalado em {$posBase}";
                            }
                            if ($t['NivelReal'] <= ($mediaTit - 3)) {
                                $flagsTit[] = "ABAIXO DA MÉDIA";
                                $carencias[] = "Elo fraco titular: {$t['nomeJogador']} (" . ($posBase ?: implode('/', $t['posicoesLista'])) . ", Nv {$t['NivelReal']} vs média tit. " . number_format($mediaTit, 1, '.', '') . ")";
                            }
                            if ($t['Idade'] >= 35) {
                                $flagsTit[] = "VET {$t['Idade']}a";
                                $carencias[] = "Risco aposentadoria: {$t['nomeJogador']} ({$t['Idade']} anos, " . ($posBase ?: implode('/', $t['posicoesLista'])) . ", Nv {$t['NivelReal']})";
                            }
                            $t['flags'] = $flagsTit;
                        }
                        unset($t);

                        // Cobertura natural por setor
                        $cntG = $contagemPosNaturais['G'] ?? 0;
                        $cntZ = $contagemPosNaturais['Z'] ?? 0;
                        $cntLD = ($contagemPosNaturais['LD'] ?? 0) + ($contagemPosNaturais['AD'] ?? 0);
                        $cntLE = ($contagemPosNaturais['LE'] ?? 0) + ($contagemPosNaturais['AE'] ?? 0);
                        $cntV = $contagemPosNaturais['V'] ?? 0;
                        $cntAtq = ($contagemPosNaturais['Aa'] ?? 0) + ($contagemPosNaturais['Am'] ?? 0) + ($contagemPosNaturais['PD'] ?? 0) + ($contagemPosNaturais['PE'] ?? 0);

                        if ($cntG < 2) $carencias[] = "Poucos goleiros ({$cntG} no elenco)";
                        if ($cntZ < 3) $carencias[] = "Poucos zagueiros ({$cntZ} no elenco)";
                        if ($cntLD < 1) $carencias[] = "Sem LD/AD natural";
                        if ($cntLE < 1) $carencias[] = "Sem LE/AE natural";
                        if ($cntV < 1) $carencias[] = "Sem volante (V) natural";
                        if ($cntAtq < 2) $carencias[] = "Poucos atacantes/pontas ({$cntAtq} no elenco)";

                        // Identificar excedentes / reservas de luxo / jovens emprestáveis
                        $naoTitulares = array_merge($reservas, $suplentes);
                        usort($naoTitulares, function($a, $b) {
                            if ($a['NivelReal'] !== $b['NivelReal']) return $b['NivelReal'] - $a['NivelReal'];
                            return $a['Idade'] - $b['Idade'];
                        });

                        $negociaveis = [];
                        foreach ($naoTitulares as $nt) {
                            $flagsNt = [];
                            if ($nt['emprestadoTerceiro']) {
                                $origemStr = $nt['nomeClubeVinculado'] ?: 'outro clube';
                                $flagsNt[] = "EMPRESTADO de {$origemStr} - bloqueado para terceiros";
                                $nt['flags'] = $flagsNt;
                                $negociaveis[] = $nt;
                                continue;
                            }

                            if ($nt['Idade'] > $idadeMaxAlvo) {
                                continue;
                            }

                            if ($nt['disponibilidade'] === 1) {
                                $flagsNt[] = "À VENDA";
                            }
                            $isLuxo = ($nt['NivelReal'] >= ($mediaTit - 4));
                            if ($isLuxo) {
                                $flagsNt[] = "LUXO";
                            }
                            if ($nt['Idade'] <= 23) {
                                $flagsNt[] = "JOVEM EMPRESTÁVEL";
                            }
                            foreach ($nt['posicoesLista'] as $posSigla) {
                                $limiteCong = ($posSigla === 'G') ? 2 : 3;
                                if (($contagemPosNaturais[$posSigla] ?? 0) >= $limiteCong) {
                                    $flagsNt[] = "EXCEDENTE {$posSigla}";
                                    break;
                                }
                            }
                            if ($nt['Idade'] >= 35) {
                                $flagsNt[] = "VET {$nt['Idade']}a";
                            }

                            $nt['flags'] = $flagsNt;
                            $negociaveis[] = $nt;

                            if ($nt['disponibilidade'] === 1 || $isLuxo) {
                                $radarLuxoVenda[] = [
                                    'clubeNome' => $cl['Nome'],
                                    'clubeSigla' => $cl['Sigla'],
                                    'clubeId' => $cid,
                                    'liquidez' => $liquidez,
                                    'jogador' => $nt
                                ];
                            }
                            if ($incluirEmprestimos && $nt['Idade'] <= 23) {
                                $radarJovens[] = [
                                    'clubeNome' => $cl['Nome'],
                                    'clubeSigla' => $cl['Sigla'],
                                    'clubeId' => $cid,
                                    'liquidez' => $liquidez,
                                    'jogador' => $nt
                                ];
                            }
                        }

                        $analisesClubes[$cid] = [
                            'clube' => $cl,
                            'tecnico' => $tecnicosPorClube[$cid] ?? null,
                            'fin' => $fin,
                            'liquidez' => $liquidez,
                            'valorElenco' => $valorElenco,
                            'qtdTotal' => $qtdTotal,
                            'qtdTit' => $qtdTit,
                            'qtdRes' => count($reservas),
                            'qtdSup' => count($suplentes),
                            'mediaTit' => $mediaTit,
                            'mediaGeral' => $mediaGeral,
                            'mediaIdadeTit' => $mediaIdadeTit,
                            'titulares' => $titulares,
                            'negociaveis' => $negociaveis,
                            'carencias' => $carencias
                        ];
                    }

                    // Ordenar radares globais
                    usort($radarLuxoVenda, function($a, $b) {
                        if ($a['jogador']['NivelReal'] !== $b['jogador']['NivelReal']) {
                            return $b['jogador']['NivelReal'] - $a['jogador']['NivelReal'];
                        }
                        return $b['jogador']['disponibilidade'] - $a['jogador']['disponibilidade'];
                    });
                    usort($radarJovens, function($a, $b) {
                        if ($a['jogador']['NivelReal'] !== $b['jogador']['NivelReal']) {
                            return $b['jogador']['NivelReal'] - $a['jogador']['NivelReal'];
                        }
                        return $a['jogador']['Idade'] - $b['jogador']['Idade'];
                    });

                    // Montar relatório para o LLM
                    $rotuloHexa = obterRotuloHexacolor();
                    $rotuloHexaUpper = strtoupper($rotuloHexa);
                    $text = "=== INTELIGÊNCIA DE MERCADO E NEGOCIAÇÕES DA LIGA ({$rotuloHexaUpper}) ===\n";
                    $text .= "Liga: {$nomeLiga} (ID: {$idLiga} | País: {$nomePaisLiga} | Tier: {$tierLiga})\n";
                    $text .= "Clubes ativos: " . count($analisesClubes) . " | Atletas analisados: {$totalJogadoresLiga} | Passe médio na liga: " . formatarMoedaConfusa($valorMedioJogadorLiga) . "\n";
                    $text .= "Janela de Transferências: {$janelaStatusStr}\n";
                    $text .= "Limite Etário da Análise: <= {$idadeMaxAlvo} anos (teto absoluto do jogo: 45 anos; atenção a veteranos >= 35 anos, pois muitos aposentam entre 35-40 anos).\n";
                    if ($clubeFocoId > 0) {
                        $text .= "CLUBE FOCO SELECIONADO: {$clubesPorId[$clubeFocoId]['Nome']} (ID: {$clubeFocoId})\n";
                    }

                    $text .= "\n--- REGRAS DE MERCADO & ENGINE {$rotuloHexaUpper} ---\n";
                    $text .= "1. NÍVEL + ATRIBUTOS EFETIVOS YMT: Os atributos exibidos abaixo já passaram pelo recálculo proporcional do ControladorAtributos (Nível * 0.65 linha / 0.50 goleiro). Duelos confrontam (Nível + Atributo), logo o Nível Real baliza a consistência e os atributos definem o encaixe tático/estilo do treinador.\n";
                    $text .= "2. TOLERÂNCIA ZERO À IMPROVISAÇÃO: Escalados fora de suas posições naturais recebem penalidade severa. Priorize corrigir todas as marcações [IMPROVISADO].\n";
                    $text .= "3. VIABILIDADE FINANCEIRA & EMPRÉSTIMOS:\n";
                    $text .= "   - O Caixa Calculado reflete lançamentos da tabela `financeiro` somados ao saldo líquido de `transferencias` concluídas.\n";
                    $text .= "   - Clubes com caixa CRÍTICO/NEGATIVO ou APERTADO devem evitar compras caras à vista: recomende EMPRÉSTIMOS (principalmente jovens <=23 ou reservas de luxo sem espaço em elencos fortes), trocas envolvendo jogadores excedentes, ou vendas para fazer caixa.\n";
                    $text .= "   - Clubes com caixa CONFORTÁVEL podem investir à vista para elevar o Nível Titular e corrigir carências.\n";
                    $text .= "4. BLOQUEIO DE TERCEIROS EM EMPRÉSTIMOS: Atletas marcados como [EMPRESTADO de Clube X] pertencem ao Clube X e só podem ser comprados/estendidos pelo clube atual onde atuam (não podem ser transferidos diretamente a terceiros durante o empréstimo).\n";

                    $text .= "\n--- PANORAMA DOS CLUBES DA LIGA ---\n";
                    foreach ($analisesClubes as $cid => $ac) {
                        $cl = $ac['clube'];
                        $dono = $cl['nomeDono'] ?: 'Sem dono';
                        $tec = $ac['tecnico'];
                        if ($tec) {
                            $mentCurta = explode(' (', $mapMentalidadesTecnico[intval($tec['Mentalidade'])] ?? 'Balanceada')[0];
                            $estCurto = explode(' (', $mapEstilosTecnico[intval($tec['Estilo'])] ?? 'Neutro')[0];
                            $tecStr = "{$tec['Nome']} (Nv {$tec['Nivel']}, {$estCurto} / {$mentCurta})";
                        } else {
                            $tecStr = "Sem técnico";
                        }
                        $focoBadge = ($cid === $clubeFocoId) ? " [CLUBE FOCO]" : "";
                        $text .= "- [{$cid}] {$cl['Nome']} ({$cl['Sigla']}){$focoBadge} | Dono: {$dono} | Téc: {$tecStr}\n";
                        $text .= "  Caixa: " . formatarMoedaConfusa($ac['fin']['saldoCaixa']) . " ({$ac['liquidez']}) | Balanço Transf: " . formatarMoedaConfusa($ac['fin']['balancoTransf']) . " | Valor Elenco: " . formatarMoedaConfusa($ac['valorElenco']) . "\n";
                        $text .= "  Elenco: {$ac['qtdTotal']} ({$ac['qtdTit']}T/{$ac['qtdRes']}R/{$ac['qtdSup']}S) | Méd Nv Tit/Ger: " . number_format($ac['mediaTit'], 1, '.', '') . " / " . number_format($ac['mediaGeral'], 1, '.', '') . " | Idade Méd Tit: " . number_format($ac['mediaIdadeTit'], 1, '.', '') . "a\n";
                    }

                    $text .= "\n--- RADAR GLOBAL: TOP 25 RESERVAS DE LUXO & JOGADORES À VENDA NA LIGA ---\n";
                    if (empty($radarLuxoVenda)) {
                        $text .= "Nenhum reserva/suplente de luxo ou à venda encontrado dentro dos critérios atuais.\n";
                    } else {
                        foreach (array_slice($radarLuxoVenda, 0, 25) as $item) {
                            $j = $item['jogador'];
                            $posStr = implode('/', $j['posicoesLista']) ?: 'Sem Pos';
                            $flagsStr = !empty($j['flags']) ? (' [' . implode(', ', $j['flags']) . ']') : '';
                            $statusSlot = ($j['titularidade'] === 0) ? 'Res' : 'Sup';
                            $text .= "- [ID {$j['idJogador']}] {$j['nomeJogador']} ({$item['clubeNome']} - {$statusSlot}, Caixa {$item['liquidez']}) | Nv {$j['NivelReal']} | {$j['Idade']}a | Pos [{$posStr}] | Passe: " . formatarMoedaConfusa($j['valor']) . "{$flagsStr}\n";
                            $text .= "  YMT: {$j['topAtrYMT']}\n";
                        }
                    }

                    if ($incluirEmprestimos) {
                        $text .= "\n--- RADAR GLOBAL: TOP 15 JOVENS PROMESSAS NA RESERVA/SUPLÊNCIA (<= 23 ANOS, IDEAIS PARA EMPRÉSTIMO) ---\n";
                        if (empty($radarJovens)) {
                            $text .= "Nenhum jovem na reserva/suplência encontrado na liga.\n";
                        } else {
                            foreach (array_slice($radarJovens, 0, 15) as $item) {
                                $j = $item['jogador'];
                                $posStr = implode('/', $j['posicoesLista']) ?: 'Sem Pos';
                                $statusSlot = ($j['titularidade'] === 0) ? 'Res' : 'Sup';
                                $text .= "- [ID {$j['idJogador']}] {$j['nomeJogador']} ({$item['clubeNome']} - {$statusSlot}) | Nv {$j['NivelReal']} | {$j['Idade']}a | Pos [{$posStr}] | Passe: " . formatarMoedaConfusa($j['valor']) . " | YMT: {$j['topAtrYMT']}\n";
                            }
                        }
                    }

                    $limiteNegociaveisPorClube = (count($analisesClubes) > 24) ? 6 : 8;

                    $text .= "\n--- RAIO-X DETALHADO POR CLUBE (CARÊNCIAS, TITULARES E EXCEDENTES) ---\n";
                    // Colocar clube foco primeiro, se existir
                    $ordemClubIds = $clubIds;
                    if ($clubeFocoId > 0) {
                        $ordemClubIds = array_values(array_merge([$clubeFocoId], array_diff($clubIds, [$clubeFocoId])));
                    }

                    foreach ($ordemClubIds as $cid) {
                        $ac = $analisesClubes[$cid];
                        $cl = $ac['clube'];
                        $isFoco = ($cid === $clubeFocoId);
                        $text .= "\n### [{$cid}] {$cl['Nome']} | Caixa: " . formatarMoedaConfusa($ac['fin']['saldoCaixa']) . " ({$ac['liquidez']}) | Méd Tit: " . number_format($ac['mediaTit'], 1, '.', '') . ($isFoco ? " *** CLUBE FOCO ***" : "") . "\n";

                        if (!empty($ac['carencias'])) {
                            $carenciasExibir = array_slice(array_unique($ac['carencias']), 0, $isFoco ? 12 : 6);
                            $text .= "  Carências detectadas: " . implode(' | ', $carenciasExibir) . "\n";
                        } else {
                            $text .= "  Carências detectadas: Nenhuma carência crítica estrutural detectada.\n";
                        }

                        if (!$clubeFocoId || $isFoco) {
                            $text .= "  Titulares ({$ac['qtdTit']}):\n";
                            foreach ($ac['titulares'] as $t) {
                                $posNat = implode('/', $t['posicoesLista']) ?: 'N/D';
                                $posAtu = $t['siglaPosBase'] ?: '?';
                                $flagStr = !empty($t['flags']) ? (' [' . implode(', ', $t['flags']) . ']') : '';
                                $text .= "    * [ID {$t['idJogador']}] {$t['nomeJogador']} | Em {$posAtu} (Nat: {$posNat}) | Nv {$t['NivelReal']} | {$t['Idade']}a | " . formatarMoedaConfusa($t['valor']) . "{$flagStr} | {$t['topAtrYMT']}\n";
                            }
                        } else {
                            // Resumo compacto de titulares quando há clube foco para economizar contexto
                            $titCompacto = [];
                            foreach ($ac['titulares'] as $t) {
                                $posAtu = $t['siglaPosBase'] ?: (implode('/', $t['posicoesLista']) ?: '?');
                                $alerta = !empty($t['flags']) ? '!' : '';
                                $titCompacto[] = "{$posAtu}:{$t['nomeJogador']}({$t['NivelReal']}/{$t['Idade']}a{$alerta})";
                            }
                            $text .= "  Titulares: " . implode(', ', $titCompacto) . "\n";
                        }

                        $negList = $isFoco ? $ac['negociaveis'] : array_slice($ac['negociaveis'], 0, $limiteNegociaveisPorClube);
                        if (!empty($negList)) {
                            $text .= "  Reservas/Suplentes relevantes (" . count($ac['negociaveis']) . " no total):\n";
                            foreach ($negList as $n) {
                                $posNat = implode('/', $n['posicoesLista']) ?: 'N/D';
                                $slot = ($n['titularidade'] === 0) ? 'Res' : 'Sup';
                                $flagStr = !empty($n['flags']) ? (' [' . implode(', ', $n['flags']) . ']') : '';
                                $text .= "    - [ID {$n['idJogador']}] {$n['nomeJogador']} ({$slot}) | Pos [{$posNat}] | Nv {$n['NivelReal']} | {$n['Idade']}a | " . formatarMoedaConfusa($n['valor']) . "{$flagStr} | {$n['topAtrYMT']}\n";
                            }
                        } else {
                            $text .= "  Reservas/Suplentes relevantes: Nenhum disponível dentro dos filtros.\n";
                        }
                    }

                    // Mercado Auxiliar: Divisões Inferiores do Mesmo País (apenas entrada e saída para fortalecer a liga principal)
                    $temDivisoesInferiores = false;
                    if ($incluirDivisoesInferiores && $idPaisLiga > 0 && $tierLigaNum > 0) {
                        $qLigasInf = "SELECT l.id, l.nome, l.tier, l.limite_idade
                                      FROM liga l
                                      WHERE l.Pais = ?
                                        AND l.id <> ?
                                        AND COALESCE(l.Sexo, 0) = ?
                                        AND CAST(l.tier AS UNSIGNED) > ?
                                        AND (? > 0 OR l.limite_idade IS NULL OR l.limite_idade = 0)
                                      ORDER BY CAST(l.tier AS UNSIGNED) ASC, l.nome ASC";
                        $stLigasInf = $db->prepare($qLigasInf);
                        $stLigasInf->execute([$idPaisLiga, $idLiga, $sexoLiga, $tierLigaNum, $limiteIdadeLiga]);
                        $ligasInf = $stLigasInf->fetchAll(PDO::FETCH_ASSOC);

                        if (!empty($ligasInf)) {
                            $ligasInfPorId = [];
                            $ligasInfIds = [];
                            $ligasInfLabels = [];
                            foreach ($ligasInf as $li) {
                                $lid = intval($li['id']);
                                $ligasInfIds[] = $lid;
                                $ligasInfPorId[$lid] = $li;
                                $ligasInfLabels[] = "{$li['nome']} (Tier {$li['tier']}, ID {$lid})";
                            }

                            $phLigasInf = implode(',', array_fill(0, count($ligasInfIds), '?'));
                            $qClubesInf = "SELECT c.ID, c.Nome, c.TresLetras as Sigla, c.liga as idLiga, u.nome as nomeDono
                                           FROM clube c
                                           LEFT JOIN paises p ON c.Pais = p.id
                                           LEFT JOIN usuarios u ON p.dono = u.id
                                           WHERE c.liga IN ({$phLigasInf}) AND (c.status = 0 OR c.status IS NULL)
                                           ORDER BY c.Nome ASC";
                            $stClubesInf = $db->prepare($qClubesInf);
                            $stClubesInf->execute($ligasInfIds);
                            $clubesInf = $stClubesInf->fetchAll(PDO::FETCH_ASSOC);

                            if (!empty($clubesInf)) {
                                $temDivisoesInferiores = true;
                                $clubesInfPorId = [];
                                $clubIdsInf = [];
                                $jogInfPorClube = [];
                                foreach ($clubesInf as $ci) {
                                    $cidInf = intval($ci['ID']);
                                    $lidInf = intval($ci['idLiga']);
                                    $ci['ligaNome'] = $ligasInfPorId[$lidInf]['nome'] ?? "Liga #{$lidInf}";
                                    $ci['ligaTier'] = intval($ligasInfPorId[$lidInf]['tier'] ?? 99);
                                    $clubIdsInf[] = $cidInf;
                                    $clubesInfPorId[$cidInf] = $ci;
                                    $jogInfPorClube[$cidInf] = [];
                                }

                                $financasInf = obterFinancasClubes($db, $clubIdsInf);
                                $phClubesInf = implode(',', array_fill(0, count($clubIdsInf), '?'));
                                $qJogInf = "SELECT c.clube as idClube,
                                                   j.ID as idJogador,
                                                   j.Nome as nomeJogador,
                                                   TIMESTAMPDIFF(YEAR, j.Nascimento, CURDATE()) as Idade,
                                                   (j.Nivel + IFNULL(c.ModificadorNivel, 0)) as NivelReal,
                                                   j.StringPosicoes,
                                                   j.valor,
                                                   j.disponibilidade,
                                                   c.titularidade,
                                                   c.clubeVinculado,
                                                   pos.Sigla as siglaPosBase,
                                                   j.Marcacao, j.Desarme, j.VisaoJogo, j.Movimentacao, j.Cruzamentos, j.Cabeceamento,
                                                   j.Tecnica, j.ControleBola, j.Finalizacao, j.FaroGol, j.Velocidade, j.Forca,
                                                   j.Reflexos, j.Seguranca, j.Saidas, j.JogoAereo, j.Lancamentos, j.DefesaPenaltis, j.Determinacao
                                            FROM contratos_jogador c
                                            INNER JOIN jogador j ON j.ID = c.jogador
                                            LEFT JOIN posicoes pos ON pos.ID = c.posicaoBase
                                            WHERE c.clube IN ({$phClubesInf})
                                              AND c.tipoContrato = 0
                                              AND j.disponibilidade >= 0
                                              AND (j.data_falecimento IS NULL OR j.data_falecimento = '0000-00-00')
                                            ORDER BY NivelReal DESC, j.Nome ASC";
                                $stJogInf = $db->prepare($qJogInf);
                                $stJogInf->execute($clubIdsInf);

                                $poolEntradaInf = [];
                                while ($rji = $stJogInf->fetch(PDO::FETCH_ASSOC)) {
                                    $idade = intval($rji['Idade']);
                                    if ($idade > 45) {
                                        continue;
                                    }
                                    $cidInf = intval($rji['idClube']);
                                    $posLista = decodificarPosicoesAtleta($rji['StringPosicoes'] ?? '');
                                    $rji['posicoesLista'] = $posLista;
                                    $rji['isGoleiro'] = in_array('G', $posLista);
                                    $rji['NivelReal'] = intval($rji['NivelReal']);
                                    $rji['Idade'] = $idade;
                                    $rji['valor'] = floatval($rji['valor']);
                                    $rji['disponibilidade'] = intval($rji['disponibilidade']);
                                    $rji['titularidade'] = intval($rji['titularidade']);
                                    $rji['clubeVinculado'] = intval($rji['clubeVinculado'] ?? 0);
                                    $rji['emprestadoTerceiro'] = ($rji['clubeVinculado'] > 0 && $rji['clubeVinculado'] !== $cidInf);

                                    $jogInfPorClube[$cidInf][] = $rji;

                                    if ($idade <= $idadeMaxAlvo && !$rji['emprestadoTerceiro']) {
                                        $poolEntradaInf[] = [
                                            'clubeInf' => $clubesInfPorId[$cidInf],
                                            'jogador' => $rji
                                        ];
                                    }
                                }

                                usort($poolEntradaInf, function($a, $b) {
                                    if ($a['jogador']['NivelReal'] !== $b['jogador']['NivelReal']) {
                                        return $b['jogador']['NivelReal'] - $a['jogador']['NivelReal'];
                                    }
                                    if ($a['jogador']['disponibilidade'] !== $b['jogador']['disponibilidade']) {
                                        return $b['jogador']['disponibilidade'] - $a['jogador']['disponibilidade'];
                                    }
                                    return $a['jogador']['Idade'] - $b['jogador']['Idade'];
                                });

                                $top25EntradaInf = array_slice($poolEntradaInf, 0, 25);
                                $idsTop25Inf = [];
                                foreach ($top25EntradaInf as $itemInf) {
                                    $idsTop25Inf[intval($itemInf['jogador']['idJogador'])] = true;
                                }

                                $top10JovensInf = [];
                                if ($incluirEmprestimos) {
                                    foreach ($poolEntradaInf as $itemInf) {
                                        $jidInf = intval($itemInf['jogador']['idJogador']);
                                        if ($itemInf['jogador']['Idade'] <= 23 && !isset($idsTop25Inf[$jidInf])) {
                                            $top10JovensInf[] = $itemInf;
                                            if (count($top10JovensInf) >= 10) {
                                                break;
                                            }
                                        }
                                    }
                                }

                                // Resumo de destinos de saída nas divisões inferiores
                                $saidasInf = [];
                                foreach ($clubIdsInf as $cidInf) {
                                    $ci = $clubesInfPorId[$cidInf];
                                    $listaInf = $jogInfPorClube[$cidInf];
                                    $finInf = $financasInf[$cidInf] ?? ['saldoCaixa' => 0.0];
                                    $saldoInf = $finInf['saldoCaixa'];

                                    if ($saldoInf <= 0) {
                                        $liqInf = 'CRÍTICO/NEGATIVO';
                                    } elseif ($saldoInf < $limiteApertado) {
                                        $liqInf = 'APERTADO';
                                    } elseif ($saldoInf < $limiteConfortavel) {
                                        $liqInf = 'MODERADO';
                                    } else {
                                        $liqInf = 'CONFORTÁVEL';
                                    }

                                    $titInf = [];
                                    $somaGeralInf = 0;
                                    $contPosInf = [];
                                    foreach ($listaInf as $ji) {
                                        $somaGeralInf += $ji['NivelReal'];
                                        foreach ($ji['posicoesLista'] as $pSigla) {
                                            $contPosInf[$pSigla] = ($contPosInf[$pSigla] ?? 0) + 1;
                                        }
                                        if ($ji['titularidade'] === 1) {
                                            $titInf[] = $ji;
                                        }
                                    }

                                    $qtdInf = count($listaInf);
                                    $mediaGeralInf = ($qtdInf > 0) ? ($somaGeralInf / $qtdInf) : 0.0;
                                    $somaTitInf = 0;
                                    foreach ($titInf as $ti) {
                                        $somaTitInf += $ti['NivelReal'];
                                    }
                                    $mediaTitInf = (count($titInf) > 0) ? ($somaTitInf / count($titInf)) : $mediaGeralInf;

                                    $carenciasInf = [];
                                    foreach ($titInf as $ti) {
                                        $posBase = trim((string)($ti['siglaPosBase'] ?? ''));
                                        if ($posBase !== '' && !in_array($posBase, $ti['posicoesLista'])) {
                                            $carenciasInf[] = "Impr. {$posBase}";
                                        }
                                        if ($ti['NivelReal'] <= ($mediaTitInf - 3)) {
                                            $posLabel = $posBase ?: (implode('/', $ti['posicoesLista']) ?: '?');
                                            $carenciasInf[] = "{$posLabel} fraco (Nv {$ti['NivelReal']})";
                                        }
                                    }
                                    if (($contPosInf['G'] ?? 0) < 2) $carenciasInf[] = "Falta G";
                                    if (($contPosInf['Z'] ?? 0) < 3) $carenciasInf[] = "Falta Z";
                                    if ((($contPosInf['LD'] ?? 0) + ($contPosInf['AD'] ?? 0)) < 1) $carenciasInf[] = "Sem LD/AD";
                                    if ((($contPosInf['LE'] ?? 0) + ($contPosInf['AE'] ?? 0)) < 1) $carenciasInf[] = "Sem LE/AE";
                                    if (($contPosInf['V'] ?? 0) < 1) $carenciasInf[] = "Sem V";
                                    $cntAtqInf = ($contPosInf['Aa'] ?? 0) + ($contPosInf['Am'] ?? 0) + ($contPosInf['PD'] ?? 0) + ($contPosInf['PE'] ?? 0);
                                    if ($cntAtqInf < 2) $carenciasInf[] = "Falta Atq";

                                    $saidasInf[] = [
                                        'clubeInf' => $ci,
                                        'saldoCaixa' => $saldoInf,
                                        'liquidez' => $liqInf,
                                        'qtdTotal' => $qtdInf,
                                        'mediaTit' => $mediaTitInf,
                                        'carencias' => array_slice(array_unique($carenciasInf), 0, 3)
                                    ];
                                }

                                usort($saidasInf, function($a, $b) {
                                    if ($a['clubeInf']['ligaTier'] !== $b['clubeInf']['ligaTier']) {
                                        return $a['clubeInf']['ligaTier'] - $b['clubeInf']['ligaTier'];
                                    }
                                    if ($a['saldoCaixa'] != $b['saldoCaixa']) {
                                        return ($b['saldoCaixa'] <=> $a['saldoCaixa']);
                                    }
                                    return ($b['mediaTit'] <=> $a['mediaTit']);
                                });

                                $text .= "\n=== MERCADO AUXILIAR: DIVISÕES INFERIORES DO MESMO PAÍS (FOCO EXCLUSIVO NA LIGA PRINCIPAL) ===\n";
                                $text .= "Divisões inferiores consultadas: " . implode(', ', $ligasInfLabels) . "\n";
                                $text .= "Regra: Use este bloco APENAS para beneficiar os clubes da liga principal ({$nomeLiga}), garimpando reforços acessíveis (entrada) ou desovando excedentes/emprestando jovens sem espaço (saída).\n";

                                $text .= "\n--- ENTRADA: TOP 25 DESTAQUES/ALVOS DAS DIVISÕES INFERIORES (PARA REFORÇAR A LIGA PRINCIPAL) ---\n";
                                if (empty($top25EntradaInf)) {
                                    $text .= "Nenhum destaque elegível encontrado nas divisões inferiores dentro dos filtros atuais.\n";
                                } else {
                                    foreach ($top25EntradaInf as $itemInf) {
                                        $j = $itemInf['jogador'];
                                        $ci = $itemInf['clubeInf'];
                                        $posStr = implode('/', $j['posicoesLista']) ?: 'Sem Pos';
                                        $topAtrInf = resumoTopAtributosYMT($j, $j['isGoleiro'], 5);
                                        $flagsInf = [];
                                        if ($j['disponibilidade'] === 1) $flagsInf[] = "À VENDA";
                                        if ($j['Idade'] <= 23) $flagsInf[] = "JOVEM";
                                        if ($j['Idade'] >= 35) $flagsInf[] = "VET {$j['Idade']}a";
                                        $flagsInfStr = !empty($flagsInf) ? (' [' . implode(', ', $flagsInf) . ']') : '';
                                        $text .= "- [ID {$j['idJogador']}] {$j['nomeJogador']} ({$ci['Nome']} - {$ci['ligaNome']}) | Nv {$j['NivelReal']} | {$j['Idade']}a | Pos [{$posStr}] | Passe: " . formatarMoedaConfusa($j['valor']) . "{$flagsInfStr}\n";
                                        $text .= "  YMT: {$topAtrInf}\n";
                                    }
                                }

                                if ($incluirEmprestimos && !empty($top10JovensInf)) {
                                    $text .= "\n--- ENTRADA: TOP 10 JOVENS PROMESSAS (<= 23 ANOS) DAS DIVISÕES INFERIORES ---\n";
                                    foreach ($top10JovensInf as $itemInf) {
                                        $j = $itemInf['jogador'];
                                        $ci = $itemInf['clubeInf'];
                                        $posStr = implode('/', $j['posicoesLista']) ?: 'Sem Pos';
                                        $topAtrInf = resumoTopAtributosYMT($j, $j['isGoleiro'], 5);
                                        $dispStr = ($j['disponibilidade'] === 1) ? ' [À VENDA]' : '';
                                        $text .= "- [ID {$j['idJogador']}] {$j['nomeJogador']} ({$ci['Nome']} - {$ci['ligaNome']}) | Nv {$j['NivelReal']} | {$j['Idade']}a | Pos [{$posStr}] | Passe: " . formatarMoedaConfusa($j['valor']) . "{$dispStr} | YMT: {$topAtrInf}\n";
                                    }
                                }

                                $text .= "\n--- SAÍDA: CLUBES DAS DIVISÕES INFERIORES COMO DESTINO DE VENDAS/EMPRÉSTIMOS DA LIGA PRINCIPAL ---\n";
                                foreach (array_slice($saidasInf, 0, 25) as $sInf) {
                                    $ci = $sInf['clubeInf'];
                                    $donoInf = $ci['nomeDono'] ?: 'Sem dono';
                                    $carInfStr = !empty($sInf['carencias']) ? implode(', ', $sInf['carencias']) : 'Sem carência crítica';
                                    $text .= "- [{$ci['ID']}] {$ci['Nome']} ({$ci['ligaNome']}, Dono: {$donoInf}) | Caixa: " . formatarMoedaConfusa($sInf['saldoCaixa']) . " ({$sInf['liquidez']}) | Elenco: {$sInf['qtdTotal']} | Méd Tit: " . number_format($sInf['mediaTit'], 1, '.', '') . " | Carências: {$carInfStr}\n";
                                }
                            }
                        }
                    }

                    $text .= "\n--- MISSÃO DO ASSISTENTE ---\n";
                    if ($clubeFocoId > 0) {
                        $text .= "Foque no clube {$clubesPorId[$clubeFocoId]['Nome']} e proponha um plano completo de mercado dentro da liga {$nomeLiga}:\n";
                    } else {
                        $text .= "Mapeie e proponha as melhores negociações internas entre os clubes da liga {$nomeLiga}:\n";
                    }
                    $text .= "1. COMPRAS & VENDAS DIRETAS: Indique negócios que resolvam carências reais (improvisações, setores abaixo da média, reposição para veteranos 35+) tirando reservas de luxo ou atletas à venda de clubes excedentes, respeitando o Caixa/Liquidez de quem compra.\n";
                    if ($incluirEmprestimos) {
                        $text .= "2. EMPRÉSTIMOS ESTRATÉGICOS: Para clubes com caixa CRÍTICO/APERTADO ou para jovens <= 23 anos / reservas encostados, proponha empréstimos com justificativa tática.\n";
                    }
                    $text .= "3. TROCAS GANHA-GANHA: Sugira trocas diretas (jogador A por jogador B + eventual compensação financeira) onde ambos os times cubram posições carentes ou adequem seus estilos de treinador.\n";
                    if ($temDivisoesInferiores) {
                        $text .= "4. OPORTUNIDADES COM DIVISÕES INFERIORES (ENTRADA E SAÍDA — FOCO NA LIGA PRINCIPAL): Sugira reforços pinçados das divisões inferiores (compras de baixo/médio custo ou empréstimos) para clubes da liga principal, e também vendas de excedentes ou empréstimos de jovens/reservas sem espaço da liga principal para clubes das divisões inferiores (com caixa ou carência compatível). Nunca otimize clubes da divisão inferior por si só — toda proposta deve beneficiar um clube da liga principal.\n";
                        $text .= "5. JUSTIFICATIVA NO HEXACOLOR YMT: Sempre cite Nível Real, Atributos Efetivos YMT, idade/risco de aposentadoria, compatibilidade com a posição natural (zero improvisação) e o impacto financeiro aproximado (F\$).\n";
                    } else {
                        $text .= "4. JUSTIFICATIVA NO HEXACOLOR YMT: Sempre cite Nível Real, Atributos Efetivos YMT, idade/risco de aposentadoria, compatibilidade com a posição natural (zero improvisação) e o impacto financeiro aproximado (F\$).\n";
                    }
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } elseif ($toolName === 'comparar_elencos') {
                $clubeA_arg = $arguments['clube_a'];
                $clubeB_arg = $arguments['clube_b'];

                $clubeA_id = obterIdClube($db, $clubeA_arg, $usuarioLogado);
                $clubeB_id = obterIdClube($db, $clubeB_arg, $usuarioLogado);

                if ($clubeA_id <= 0 || $clubeB_id <= 0) {
                    throw new Exception("Não foi possível identificar um ou ambos os clubes informados.");
                }

                // Query details for Club A
                $queryA = "SELECT a.Nome as nomeJogador, (Nivel + c.ModificadorNivel) as Nivel, posicoes.Sigla as siglaPosicao 
                           FROM jogador a 
                           LEFT JOIN contratos_jogador c ON c.jogador = a.ID 
                           LEFT JOIN posicoes ON posicoes.ID = c.posicaoBase 
                           WHERE c.clube = ? AND c.tipoContrato = 0";
                $stmtA = $db->prepare($queryA);
                $stmtA->execute([$clubeA_id]);
                $jogadoresA = $stmtA->fetchAll(PDO::FETCH_ASSOC);

                // Query details for Club B
                $stmtB = $db->prepare($queryA);
                $stmtB->execute([$clubeB_id]);
                $jogadoresB = $stmtB->fetchAll(PDO::FETCH_ASSOC);

                $text = "Dados do Clube A (ID {$clubeA_id}):\n";
                foreach ($jogadoresA as $j) {
                    $text .= "- {$j['nomeJogador']} | Nível: {$j['Nivel']} | Posição: {$j['siglaPosicao']}\n";
                }

                $text .= "\nDados do Clube B (ID {$clubeB_id}):\n";
                foreach ($jogadoresB as $j) {
                    $text .= "- {$j['nomeJogador']} | Nível: {$j['Nivel']} | Posição: {$j['siglaPosicao']}\n";
                }

                $responseResult = [
                    "content" => [["type" => "text", "text" => $text]]
                ];
            } else {
                $error = [
                    "code" => -32601,
                    "message" => "Method not found: {$toolName}"
                ];
            }
        } else {
            $error = [
                "code" => -32601,
                "message" => "Method not found: {$method}"
            ];
        }
    } catch (Exception $e) {
        $error = [
            "code" => -32000,
            "message" => $e->getMessage()
        ];
    }

    // Build JSON-RPC response
    $jsonRpcResponse = [
        "jsonrpc" => "2.0",
        "id" => $requestId
    ];
    if ($error) {
        $jsonRpcResponse['error'] = $error;
    } else {
        $jsonRpcResponse['result'] = $responseResult;
    }

    // If sessionId is present, write to queue for SSE.
    // If sessionId is NOT present, respond directly to the POST request!
    if (!empty($sessionId)) {
        $queueFile = $sessionDir . '/mcp_queue_' . $sessionId . '.json';
        $existing = [];
        if (file_exists($queueFile) && !empty(file_get_contents($queueFile))) {
            $existing = json_decode(file_get_contents($queueFile), true) ?: [];
        }
        $existing[] = $jsonRpcResponse;
        file_put_contents($queueFile, json_encode($existing));

        // Respond to POST with 202 Accepted
        header('Content-Type: application/json');
        http_response_code(202);
        echo json_encode(["status" => "accepted"]);
        exit(0);
    } else {
        mcp_log("Responding directly to POST without SSE (sessionId empty)");
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode($jsonRpcResponse);
        exit(0);
    }
}
