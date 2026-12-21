<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    echo json_encode(['success' => false, 'error' => 'Usuário não autenticado.']);
    exit;
}

if ($_SESSION['emTestes'] ?? false) {
    echo json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem gerar jogadores via Hexagen.']);
    exit;
}

$idClube = (int)($_POST['clube'] ?? 0);
$acao = trim((string)($_POST['acao'] ?? 'diagnostico')); // 'diagnostico' ou 'executar'

if ($idClube <= 0) {
    echo json_encode(['success' => false, 'error' => 'Clube inválido.']);
    exit;
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/paises.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/time.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/jogador.php';

$database = new Database();
$db = $database->getConnection();

$paisObj = new Pais($db);
$timeObj = new Time($db);
$jogadorObj = new Jogador($db);

// 1. Obter informações do clube e verificar permissão do dono
$infoClube = $timeObj->readInfo($idClube);
if (empty($infoClube) || empty($infoClube['id'])) {
    echo json_encode(['success' => false, 'error' => 'Clube não encontrado.']);
    exit;
}

$idPais = (int)($infoClube['pais_id'] ?? 0);
$donoPais = (int)($infoClube['donoPais'] ?? 0);
$sexo = (int)($infoClube['sexo'] ?? 0);
$nomeClube = $infoClube['Nome'] ?? 'Clube';

$isAdmin = (!empty($_SESSION['admin']) && (int)$_SESSION['admin'] === 1);
if (!$isAdmin && $donoPais !== (int)$_SESSION['user_id']) {
    echo json_encode(['success' => false, 'error' => 'Você não tem permissão para gerenciar a base deste clube.']);
    exit;
}

// 2. Mapeamento de posições do sistema (Sigla => ID)
$mapSiglaParaId = [
    'G'   => 1,
    'LD'  => 2,
    'LE'  => 3,
    'Z'   => 4,
    'AD'  => 5,
    'AE'  => 6,
    'V'   => 7,
    'MD'  => 8,
    'ME'  => 9,
    'MC'  => 10,
    'PD'  => 11,
    'PE'  => 12,
    'MA'  => 13,
    'Am'  => 14,
    'Aa'  => 15
];

// Nomes legíveis das siglas para exibição amigável
$nomesPosicoes = [
    'G'   => 'Goleiro',
    'LD'  => 'Lateral Direito',
    'LE'  => 'Lateral Esquerdo',
    'Z'   => 'Zagueiro',
    'AD'  => 'Ala Direito',
    'AE'  => 'Ala Esquerdo',
    'V'   => 'Volante',
    'MD'  => 'Meia Direito',
    'ME'  => 'Meia Esquerdo',
    'MC'  => 'Meia Central',
    'PD'  => 'Ponta Direita',
    'PE'  => 'Ponta Esquerda',
    'MA'  => 'Meia-Armador',
    'Am'  => 'Atacante de Movimentação',
    'Aa'  => 'Atacante de Área'
];

// Carregar posições do banco para garantir compatibilidade caso haja IDs extras
try {
    $stmtPosAll = $db->query("SELECT ID, Sigla, Nome FROM posicoes WHERE ID >= 1 ORDER BY ID ASC");
    while ($rPos = $stmtPosAll->fetch(PDO::FETCH_ASSOC)) {
        $sig = trim($rPos['Sigla']);
        $mapSiglaParaId[$sig] = (int)$rPos['ID'];
        if (!empty($rPos['Nome'])) {
            $nomesPosicoes[$sig] = $rPos['Nome'];
        }
    }
} catch (Exception $e) {
    // Mantém mapa padrão
}

$mapIdParaSigla = [];
foreach ($mapSiglaParaId as $sig => $idPos) {
    $mapIdParaSigla[(int)$idPos] = $sig;
}

/**
 * Infere a sigla da posição apenas quando a StringPosicoes possui exatamente 1 bit ativo ('1').
 */
$inferirSiglaUnica = static function (string $strPos) use ($mapIdParaSigla): string {
    $indicesAtivos = [];
    $len = strlen($strPos);
    for ($i = 0; $i < $len; $i++) {
        if ($strPos[$i] === '1') {
            $indicesAtivos[] = $i + 1;
        }
    }
    if (count($indicesAtivos) === 1 && isset($mapIdParaSigla[$indicesAtivos[0]])) {
        return $mapIdParaSigla[$indicesAtivos[0]];
    }
    return '';
};

// 3. Buscar elenco atual do clube (apenas contratos profissionais tipoContrato = 0)
$queryElenco = "
    SELECT 
        j.ID as idJogador, 
        j.StringPosicoes, 
        c.posicaoBase, 
        c.titularidade,
        p.Sigla as siglaPosicaoBase
    FROM contratos_jogador c
    INNER JOIN jogador j ON c.jogador = j.ID
    LEFT JOIN posicoes p ON p.ID = c.posicaoBase
    WHERE c.clube = :clubeId AND c.tipoContrato = 0
    ORDER BY c.titularidade DESC, c.posicaoBase ASC, j.ID ASC
";
$stmtElenco = $db->prepare($queryElenco);
$stmtElenco->bindParam(':clubeId', $idClube, PDO::PARAM_INT);
$stmtElenco->execute();
$jogadoresAtuais = $stmtElenco->fetchAll(PDO::FETCH_ASSOC);

$totalJogadoresAtual = count($jogadoresAtuais);

// 4. Identificar titulares atuais e suas posições base
$titulares = [];
foreach ($jogadoresAtuais as $jog) {
    if ((int)$jog['titularidade'] === 1) {
        $siglaTitular = trim((string)($jog['siglaPosicaoBase'] ?? ''));
        if ($siglaTitular === '') {
            $siglaTitular = $inferirSiglaUnica((string)($jog['StringPosicoes'] ?? ''));
        }
        if ($siglaTitular !== '') {
            $titulares[] = $siglaTitular;
        }
    }
}

// 5. Definir Meta Ideal de Posições
$metaPosicoes = [];

if (count($titulares) === 11) {
    // Opção 2 (Prioridade): Baseado na formação dos 11 titulares atuais
    // Regra:
    // - Para cada vaga titular: 2 jogadores (1 titular + 1 reserva imediato)
    // - Para Goleiro: pelo menos 3 (titular + 2 reservas)
    foreach ($titulares as $sigla) {
        $metaPosicoes[$sigla] = ($metaPosicoes[$sigla] ?? 0) + 2;
    }
    // Garantir pelo menos 3 goleiros
    if (($metaPosicoes['G'] ?? 0) < 3) {
        $metaPosicoes['G'] = 3;
    }
} else {
    // Opção 1 (Fallback): Esquema padrão equilibrado de 22 jogadores
    $metaPosicoes = [
        'G'  => 3,
        'LD' => 2,
        'LE' => 2,
        'Z'  => 4,
        'V'  => 2,
        'MC' => 3,
        'MD' => 1,
        'ME' => 1,
        'MA' => 2,
        'Am' => 1,
        'Aa' => 1
    ];
}

// Ordenar as metas pela ordem canônica das posições (G sempre primeiro)
uksort($metaPosicoes, static function (string $a, string $b) use ($mapSiglaParaId): int {
    return ($mapSiglaParaId[$a] ?? 999) <=> ($mapSiglaParaId[$b] ?? 999);
});

// 6. Contabilizar cobertura atual por posição no elenco de forma determinística (máx. 1 vaga por atleta)
$contagemPorPosicao = [];
foreach ($metaPosicoes as $sigla => $meta) {
    $contagemPorPosicao[$sigla] = 0;
}

$alocados = [];

// Passo 1: Titulares (titularidade === 1) ocupam primeiro suas vagas na meta
foreach ($jogadoresAtuais as $idx => $jog) {
    if ((int)$jog['titularidade'] !== 1) {
        continue;
    }
    $siglaBase = trim((string)($jog['siglaPosicaoBase'] ?? ''));
    if ($siglaBase === '') {
        $siglaBase = $inferirSiglaUnica((string)($jog['StringPosicoes'] ?? ''));
    }
    if ($siglaBase !== '' && isset($metaPosicoes[$siglaBase])) {
        $contagemPorPosicao[$siglaBase]++;
        $alocados[$idx] = true;
    }
}

// Passo 2: Reservas/Suplentes com posicaoBase definida dentro de $metaPosicoes
foreach ($jogadoresAtuais as $idx => $jog) {
    if (isset($alocados[$idx])) {
        continue;
    }
    $siglaBase = trim((string)($jog['siglaPosicaoBase'] ?? ''));
    if ($siglaBase !== '' && isset($metaPosicoes[$siglaBase])) {
        $contagemPorPosicao[$siglaBase]++;
        $alocados[$idx] = true;
    }
}

// Passo 3: Demais atletas não alocados (sem posicaoBase ou fora da formação), priorizando especialistas
$candidatosString = [];
foreach ($jogadoresAtuais as $idx => $jog) {
    if (isset($alocados[$idx])) {
        continue;
    }
    $strPos = (string)($jog['StringPosicoes'] ?? '');
    $compativeis = [];
    foreach ($metaPosicoes as $sigla => $meta) {
        $posId = $mapSiglaParaId[$sigla] ?? 0;
        if ($posId > 0 && isset($strPos[$posId - 1]) && $strPos[$posId - 1] === '1') {
            $compativeis[] = $sigla;
        }
    }
    if (!empty($compativeis)) {
        $candidatosString[] = [
            'idx'         => $idx,
            'idJogador'   => (int)$jog['idJogador'],
            'compativeis' => $compativeis,
            'qtd'         => count($compativeis)
        ];
    }
}

usort($candidatosString, static function (array $a, array $b): int {
    if ($a['qtd'] !== $b['qtd']) {
        return $a['qtd'] <=> $b['qtd'];
    }
    return $a['idJogador'] <=> $b['idJogador'];
});

foreach ($candidatosString as $cand) {
    $melhorSigla = null;
    $melhorDeficit = 0;
    $menorAtual = PHP_INT_MAX;
    $menorPosId = PHP_INT_MAX;

    foreach ($cand['compativeis'] as $sigla) {
        $meta = $metaPosicoes[$sigla];
        $atual = $contagemPorPosicao[$sigla];
        if ($atual >= $meta) {
            continue;
        }
        $deficit = $meta - $atual;
        $posId = $mapSiglaParaId[$sigla] ?? 999;

        if (
            $deficit > $melhorDeficit ||
            ($deficit === $melhorDeficit && $atual < $menorAtual) ||
            ($deficit === $melhorDeficit && $atual === $menorAtual && $posId < $menorPosId)
        ) {
            $melhorSigla = $sigla;
            $melhorDeficit = $deficit;
            $menorAtual = $atual;
            $menorPosId = $posId;
        }
    }

    if ($melhorSigla !== null) {
        $contagemPorPosicao[$melhorSigla]++;
        $alocados[$cand['idx']] = true;
    }
}

// 7. Calcular Carências (Posições que faltam)
$posicoesFaltantes = [];
foreach ($metaPosicoes as $sigla => $meta) {
    $atual = $contagemPorPosicao[$sigla] ?? 0;
    if ($atual < $meta) {
        $dif = $meta - $atual;
        for ($k = 0; $k < $dif; $k++) {
            $posicoesFaltantes[] = $sigla;
        }
    }
}

// Agrupamento resumido para o usuário (ex: "1 Goleiro, 2 Zagueiros, 1 Lateral Esquerdo")
$resumoCarencias = [];
$contagemFaltantes = array_count_values($posicoesFaltantes);
foreach ($contagemFaltantes as $sig => $qtd) {
    $nomePos = $nomesPosicoes[$sig] ?? $sig;
    $resumoCarencias[] = "{$qtd}x {$sig} ({$nomePos})";
}

// 8. Se a ação for apenas DIAGNÓSTICO, retornar para o modal
if ($acao === 'diagnostico') {
    echo json_encode([
        'success'           => true,
        'clubeId'           => $idClube,
        'clubeNome'         => $nomeClube,
        'totalAtual'        => $totalJogadoresAtual,
        'carenciasTotal'    => count($posicoesFaltantes),
        'posicoesFaltantes' => $posicoesFaltantes,
        'resumoFormatado'   => implode(', ', $resumoCarencias),
        'jaCompleto'        => (count($posicoesFaltantes) === 0)
    ]);
    exit;
}

// 9. Se a ação for EXECUTAR, criar os jogadores jovens correspondentes
if ($acao === 'executar') {
    if (count($posicoesFaltantes) === 0) {
        echo json_encode(['success' => false, 'error' => 'O elenco já possui cobertura ideal ou atingiu o limite de atletas.']);
        exit;
    }

    // Configurações do jovem da base via Hexagen
    $idadeMin = 17;
    $idadeMax = 20;

    // Nível calculado a partir da média do clube
    $nivelMedClube = (float)$timeObj->mediaNiveis($idClube);
    if ($nivelMedClube <= 0) {
        $nivelMedClube = 55;
    }
    $nivelMin = max(20, round($nivelMedClube - 15));
    $nivelMed = max(25, round($nivelMedClube - 10));
    $nivelMax = min(75, round($nivelMedClube + 5));

    $criados = 0;
    $erros = [];

    // Dados demográficos do país
    $origemNomes = $paisObj->sorteioDemografico($idPais, 0, $sexo);
    $origemSobrenomes = $paisObj->sorteioDemografico($idPais, 1, $sexo);
    $indiceMiscigenacao = $paisObj->verificarMiscigenacao($idPais, $origemNomes);
    $ocorrenciaNomeDuplo = $paisObj->verificarNomeDuplo($idPais, $origemNomes);

    foreach ($posicoesFaltantes as $siglaPos) {
        $codPos = $mapSiglaParaId[$siglaPos] ?? null;

        // Instanciar novo objeto Jogador limpo
        $novoJogador = new Jogador($db);
        $novoJogador->randomPlayer(
            $codPos,
            $idPais,
            $origemNomes,
            $origemSobrenomes,
            $idadeMin,
            $idadeMax,
            $nivelMin,
            $nivelMax,
            $nivelMed,
            0,
            $ocorrenciaNomeDuplo,
            $indiceMiscigenacao,
            $sexo
        );

        $novoJogador->condicao = 'true';
        $novoJogador->determinacaoOriginal = $novoJogador->determinacao;
        $novoJogador->sexo = $sexo;

        if ($novoJogador->create(true)) {
            $idCriado = (int)$db->lastInsertId();
            // Inserir como Suplente (titularidade = -1) e sem atrapalhar a escalação titular
            if ($novoJogador->transferir($idCriado, $idClube, 0, 0, -1, $codPos)) {
                $criados++;
            } else {
                $erros[] = "Erro ao vincular jogador {$novoJogador->nome} ao clube.";
            }
        } else {
            $erros[] = "Erro ao criar jogador da posição {$siglaPos}.";
        }
    }

    if ($criados > 0) {
        echo json_encode([
            'success'   => true,
            'criados'   => $criados,
            'mensagem'  => "{$criados} jogador(es) da base foram promovidos com sucesso para o {$nomeClube}!",
            'erros'     => $erros
        ]);
    } else {
        echo json_encode([
            'success'   => false,
            'error'     => 'Não foi possível gerar os jogadores da base: ' . implode('; ', $erros)
        ]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Ação inválida.']);
