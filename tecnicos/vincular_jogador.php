<?php
header('Content-Type: application/json; charset=utf-8');

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/tecnico.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/jogador.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Usuário não autenticado.']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$isAdmin = (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1 && empty($_SESSION['impersonated']));

$database = new Database();
$db = $database->getConnection();
$tecnicoObj = new Tecnico($db);
$jogadorObj = new Jogador($db);
$usuarioObj = new Usuario($db);

function formatarDataBr($dataStr) {
    if (empty($dataStr) || $dataStr === '0000-00-00') {
        return '-';
    }
    $parts = explode('-', substr($dataStr, 0, 10));
    if (count($parts) === 3) {
        return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
    }
    return $dataStr;
}

function podeGerenciarJogador($db, $idJogador, $userId, $isAdmin) {
    if ($isAdmin) {
        return true;
    }
    $stmt = $db->prepare("SELECT p.dono as donoPais, pc.dono as donoClube
                          FROM jogador j
                          LEFT JOIN paises p ON j.Pais = p.id
                          LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
                          LEFT JOIN clube c ON c.ID = cj.clube
                          LEFT JOIN paises pc ON c.Pais = pc.id
                          WHERE j.ID = ? LIMIT 1");
    $stmt->execute([(int)$idJogador]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return false;
    }
    return ((int)($row['donoPais'] ?? 0) === $userId || (int)($row['donoClube'] ?? 0) === $userId);
}

function podeGerenciarTecnico($db, $idTecnico, $userId, $isAdmin) {
    if ($isAdmin) {
        return true;
    }
    $stmt = $db->prepare("SELECT p.dono as donoPais, pc.dono as donoClube
                          FROM tecnico t
                          LEFT JOIN paises p ON t.Pais = p.id
                          LEFT JOIN contratos_tecnico ct ON ct.tecnico = t.ID AND ct.tipoContrato = 0
                          LEFT JOIN clube c ON c.ID = ct.clube
                          LEFT JOIN paises pc ON c.Pais = pc.id
                          WHERE t.ID = ? LIMIT 1");
    $stmt->execute([(int)$idTecnico]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return false;
    }
    return ((int)($row['donoPais'] ?? 0) === $userId || (int)($row['donoClube'] ?? 0) === $userId);
}

$action = isset($_REQUEST['action']) ? trim((string)$_REQUEST['action']) : '';

if ($action === 'buscar_jogadores') {
    $q = isset($_REQUEST['q']) ? trim((string)$_REQUEST['q']) : '';
    $idTecnico = isset($_REQUEST['idTecnico']) ? (int)$_REQUEST['idTecnico'] : 0;
    $somenteMeus = isset($_REQUEST['somenteMeus']) ? (int)$_REQUEST['somenteMeus'] : 0;

    $tecRef = null;
    if ($idTecnico > 0) {
        $stmtTec = $db->prepare("SELECT ID, Nome, Pais, Nascimento FROM tecnico WHERE ID = ? LIMIT 1");
        $stmtTec->execute([$idTecnico]);
        $tecRef = $stmtTec->fetch(PDO::FETCH_ASSOC);
    }

    $where = ["j.ID NOT IN (SELECT id_jogador FROM tecnico WHERE id_jogador IS NOT NULL)"];
    $params = [];

    if ($idTecnico <= 0) {
        // Modo criar_tecnico.php: não sugerir/vincular atletas falecidos na criação de técnico novo
        $where[] = "j.disponibilidade <> -3";
    }

    if ($somenteMeus === 1 && !$isAdmin) {
        $where[] = "(p.dono = ? OR pc.dono = ?)";
        $params[] = $userId;
        $params[] = $userId;
    }

    $lenQ = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen($q);
    if ($q !== '' && $lenQ < 2) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'tecnicoNascimento' => $tecRef ? $tecRef['Nascimento'] : null,
            'tecnicoNascimentoFmt' => $tecRef ? formatarDataBr($tecRef['Nascimento']) : '-'
        ]);
        exit;
    }

    if ($q !== '') {
        $where[] = "j.Nome LIKE ?";
        $params[] = '%' . $q . '%';
        $limit = 20;
    } else {
        // Sugestões automáticas
        if ($tecRef) {
            $nomeParts = preg_split('/\s+/', trim((string)$tecRef['Nome']));
            $primeiroNome = isset($nomeParts[0]) ? $nomeParts[0] : '';
            $ultimoNome = count($nomeParts) > 1 ? $nomeParts[count($nomeParts) - 1] : $primeiroNome;

            $subCond = [];
            if (!empty($tecRef['Nascimento']) && $tecRef['Nascimento'] !== '0000-00-00') {
                $subCond[] = "j.Nascimento = ?";
                $params[] = $tecRef['Nascimento'];
            }
            if (strlen($primeiroNome) >= 3) {
                $subCond[] = "j.Nome LIKE ?";
                $params[] = '%' . $primeiroNome . '%';
            }
            if (strlen($ultimoNome) >= 3 && $ultimoNome !== $primeiroNome) {
                $subCond[] = "j.Nome LIKE ?";
                $params[] = '%' . $ultimoNome . '%';
            }
            if (!empty($subCond)) {
                $where[] = "(" . implode(" OR ", $subCond) . ")";
            } elseif ((int)$tecRef['Pais'] > 0) {
                $where[] = "j.Pais = ?";
                $params[] = (int)$tecRef['Pais'];
            }
        } elseif (!$isAdmin) {
            $where[] = "(p.dono = ? OR pc.dono = ?)";
            $params[] = $userId;
            $params[] = $userId;
        }
        $limit = 8;
    }

    $orderClauses = [];
    if ($tecRef) {
        if (!empty($tecRef['Nascimento']) && $tecRef['Nascimento'] !== '0000-00-00') {
            $orderClauses[] = "(j.Nascimento = " . $db->quote($tecRef['Nascimento']) . ") DESC";
        }
        if ((int)$tecRef['Pais'] > 0) {
            $orderClauses[] = "(j.Pais = " . (int)$tecRef['Pais'] . ") DESC";
        }
    }
    if (!$isAdmin) {
        $orderClauses[] = "(p.dono = " . $userId . ") DESC";
    }
    $orderClauses[] = "(j.disponibilidade = -1) DESC";
    $orderClauses[] = "j.Nome ASC";

    $sql = "SELECT j.ID as id, j.Nome as nome, j.Nascimento as nascimento, j.Pais as idPais, j.Sexo as sexo,
                   j.Nivel as nivel, j.disponibilidade as disponibilidade, j.foto as foto,
                   j.StringPosicoes as stringPosicoes, j.VisaoJogo, j.Cruzamentos, j.Finalizacao,
                   p.nome as pais, p.bandeira as bandeira, c.Nome as clube
            FROM jogador j
            LEFT JOIN paises p ON j.Pais = p.id
            LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
            LEFT JOIN clube c ON c.ID = cj.clube
            LEFT JOIN paises pc ON c.Pais = pc.id
            WHERE " . implode(" AND ", $where) . "
            ORDER BY " . implode(", ", $orderClauses) . "
            LIMIT " . (int)$limit;

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    foreach ($rows as $row) {
        $sugestao = Tecnico::sugerirAtributosPorJogador($row);
        $items[] = [
            'id' => (int)$row['id'],
            'nome' => $row['nome'],
            'nascimento' => $row['nascimento'],
            'nascimento_fmt' => formatarDataBr($row['nascimento']),
            'idPais' => (int)$row['idPais'],
            'pais' => $row['pais'] ?? '',
            'bandeira' => $row['bandeira'] ?? '',
            'sexo' => (int)$row['sexo'],
            'nivel' => (int)$row['nivel'],
            'disponibilidade' => (int)$row['disponibilidade'],
            'foto' => $row['foto'] ?? 'avatar.png',
            'clube' => $row['clube'] ?? '',
            'sugestao' => $sugestao
        ];
    }

    echo json_encode([
        'success' => true,
        'items' => $items,
        'tecnicoNascimento' => $tecRef ? $tecRef['Nascimento'] : null,
        'tecnicoNascimentoFmt' => $tecRef ? formatarDataBr($tecRef['Nascimento']) : '-'
    ]);
    exit;
}

if ($action === 'buscar_tecnicos') {
    $q = isset($_REQUEST['q']) ? trim((string)$_REQUEST['q']) : '';
    $idJogador = isset($_REQUEST['idJogador']) ? (int)$_REQUEST['idJogador'] : 0;

    $jogRef = null;
    if ($idJogador > 0) {
        $stmtJog = $db->prepare("SELECT ID, Nome, Pais, Nascimento FROM jogador WHERE ID = ? LIMIT 1");
        $stmtJog->execute([$idJogador]);
        $jogRef = $stmtJog->fetch(PDO::FETCH_ASSOC);
    }

    $where = ["t.id_jogador IS NULL"];
    $params = [];

    $lenQ = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen($q);
    if ($q !== '' && $lenQ < 2) {
        echo json_encode([
            'success' => true,
            'items' => [],
            'jogadorNascimento' => $jogRef ? $jogRef['Nascimento'] : null,
            'jogadorNascimentoFmt' => $jogRef ? formatarDataBr($jogRef['Nascimento']) : '-'
        ]);
        exit;
    }

    if ($q !== '') {
        $where[] = "t.Nome LIKE ?";
        $params[] = '%' . $q . '%';
        $limit = 20;
    } else {
        if ($jogRef) {
            $nomeParts = preg_split('/\s+/', trim((string)$jogRef['Nome']));
            $primeiroNome = isset($nomeParts[0]) ? $nomeParts[0] : '';
            $ultimoNome = count($nomeParts) > 1 ? $nomeParts[count($nomeParts) - 1] : $primeiroNome;

            $subCond = [];
            if (!empty($jogRef['Nascimento']) && $jogRef['Nascimento'] !== '0000-00-00') {
                $subCond[] = "t.Nascimento = ?";
                $params[] = $jogRef['Nascimento'];
            }
            if (strlen($primeiroNome) >= 3) {
                $subCond[] = "t.Nome LIKE ?";
                $params[] = '%' . $primeiroNome . '%';
            }
            if (strlen($ultimoNome) >= 3 && $ultimoNome !== $primeiroNome) {
                $subCond[] = "t.Nome LIKE ?";
                $params[] = '%' . $ultimoNome . '%';
            }
            if (!empty($subCond)) {
                $where[] = "(" . implode(" OR ", $subCond) . ")";
            } elseif ((int)$jogRef['Pais'] > 0) {
                $where[] = "t.Pais = ?";
                $params[] = (int)$jogRef['Pais'];
            }
        }
        $limit = 8;
    }

    $orderClauses = [];
    if ($jogRef) {
        if (!empty($jogRef['Nascimento']) && $jogRef['Nascimento'] !== '0000-00-00') {
            $orderClauses[] = "(t.Nascimento = " . $db->quote($jogRef['Nascimento']) . ") DESC";
        }
        if ((int)$jogRef['Pais'] > 0) {
            $orderClauses[] = "(t.Pais = " . (int)$jogRef['Pais'] . ") DESC";
        }
    }
    if (!$isAdmin) {
        $orderClauses[] = "(p.dono = " . $userId . ") DESC";
    }
    $orderClauses[] = "t.Nome ASC";

    $sql = "SELECT t.ID as id, t.Nome as nome, t.Nascimento as nascimento, t.Pais as idPais,
                   t.Nivel as nivel, t.disponibilidade as disponibilidade,
                   p.nome as pais, p.bandeira as bandeira, c.Nome as clube
            FROM tecnico t
            LEFT JOIN paises p ON t.Pais = p.id
            LEFT JOIN contratos_tecnico ct ON ct.tecnico = t.ID AND ct.tipoContrato = 0
            LEFT JOIN clube c ON c.ID = ct.clube
            WHERE " . implode(" AND ", $where) . "
            ORDER BY " . implode(", ", $orderClauses) . "
            LIMIT " . (int)$limit;

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'id' => (int)$row['id'],
            'nome' => $row['nome'],
            'nascimento' => $row['nascimento'],
            'nascimento_fmt' => formatarDataBr($row['nascimento']),
            'idPais' => (int)$row['idPais'],
            'pais' => $row['pais'] ?? '',
            'bandeira' => $row['bandeira'] ?? '',
            'nivel' => (int)$row['nivel'],
            'disponibilidade' => (int)$row['disponibilidade'],
            'clube' => $row['clube'] ?? ''
        ];
    }

    echo json_encode([
        'success' => true,
        'items' => $items,
        'jogadorNascimento' => $jogRef ? $jogRef['Nascimento'] : null,
        'jogadorNascimentoFmt' => $jogRef ? formatarDataBr($jogRef['Nascimento']) : '-'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método HTTP inválido.']);
    exit;
}

if ($action === 'criar_de_jogador') {
    $idJogador = isset($_POST['idJogador']) ? (int)$_POST['idJogador'] : 0;
    $nome = isset($_POST['nome']) ? trim((string)$_POST['nome']) : '';
    $nascimento = isset($_POST['nascimento']) ? trim((string)$_POST['nascimento']) : '';
    $pais = isset($_POST['pais']) ? (int)$_POST['pais'] : 0;
    $sexo = isset($_POST['sexo']) ? (int)$_POST['sexo'] : 0;
    $nivel = isset($_POST['nivel']) ? (int)$_POST['nivel'] : 6;
    $mentalidade = isset($_POST['mentalidade']) ? (int)$_POST['mentalidade'] : 3;
    $estilo = isset($_POST['estilo']) ? (int)$_POST['estilo'] : 3;
    $aposentarJogador = isset($_POST['aposentar_jogador']) ? (int)$_POST['aposentar_jogador'] : 0;
    $copiarFoto = isset($_POST['copiar_foto']) ? (int)$_POST['copiar_foto'] : 1;

    if ($idJogador <= 0 || $nome === '' || $nascimento === '' || $pais <= 0) {
        echo json_encode(['success' => false, 'error' => 'Preencha todos os campos obrigatórios.']);
        exit;
    }

    if (!podeGerenciarJogador($db, $idJogador, $userId, $isAdmin)) {
        echo json_encode(['success' => false, 'error' => 'Você não tem permissão para gerenciar este jogador.']);
        exit;
    }

    $stmtJog = $db->prepare("SELECT j.ID, j.disponibilidade, j.data_falecimento, j.foto, cj.clube as idClube
                             FROM jogador j
                             LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
                             WHERE j.ID = ? LIMIT 1");
    $stmtJog->execute([$idJogador]);
    $jogRow = $stmtJog->fetch(PDO::FETCH_ASSOC);

    if (!$jogRow) {
        echo json_encode(['success' => false, 'error' => 'Jogador não encontrado.']);
        exit;
    }

    if ((int)$jogRow['disponibilidade'] === -3 || !empty($jogRow['data_falecimento'])) {
        echo json_encode(['success' => false, 'error' => 'Não é possível tornar um jogador falecido em técnico.']);
        exit;
    }

    if ($tecnicoObj->buscarPorIdJogador($idJogador)) {
        echo json_encode(['success' => false, 'error' => 'Este jogador já possui um perfil de técnico vinculado.']);
        exit;
    }

    $nivel = max(1, min(10, $nivel));
    $mentalidade = max(1, min(5, $mentalidade));
    $estilo = max(1, min(5, $estilo));

    $tecnicoObj->nome = $nome;
    $tecnicoObj->nascimento = $nascimento;
    $tecnicoObj->pais = $pais;
    $tecnicoObj->sexo = $sexo;
    $tecnicoObj->nivel = $nivel;
    $tecnicoObj->mentalidade = $mentalidade;
    $tecnicoObj->estilo = $estilo;
    $tecnicoObj->idJogador = $idJogador;

    if ($copiarFoto === 1 && !empty($jogRow['foto'])) {
        $fotoCopiada = $tecnicoObj->copiarFotoDeJogador($jogRow['foto'], $idJogador);
        if ($fotoCopiada) {
            $tecnicoObj->foto = $fotoCopiada;
        }
    }

    if (!$tecnicoObj->create(true)) {
        echo json_encode(['success' => false, 'error' => 'Erro ao criar registro de técnico.']);
        exit;
    }

    if ($aposentarJogador === 1 && (int)$jogRow['disponibilidade'] >= 0) {
        $idClubeAtual = (int)($jogRow['idClube'] ?? 0);
        $jogadorObj->aposentar($idJogador, $idClubeAtual);
    }

    $usuarioObj->atualizarAlteracao($userId);

    echo json_encode([
        'success' => true,
        'idTecnico' => (int)$tecnicoObj->id,
        'url' => '/ligas/coachstatus.php?coach=' . (int)$tecnicoObj->id
    ]);
    exit;
}

if ($action === 'vincular') {
    $idTecnico = isset($_POST['idTecnico']) ? (int)$_POST['idTecnico'] : 0;
    $idJogador = isset($_POST['idJogador']) ? (int)$_POST['idJogador'] : 0;
    $syncNascimento = isset($_POST['sync_nascimento']) ? trim((string)$_POST['sync_nascimento']) : 'manter';
    $origem = isset($_POST['origem']) ? trim((string)$_POST['origem']) : '';

    if (!in_array($syncNascimento, ['manter', 'jogador', 'tecnico'], true)) {
        $syncNascimento = 'manter';
    }

    if ($idTecnico <= 0 || $idJogador <= 0) {
        echo json_encode(['success' => false, 'error' => 'Selecione um jogador e um técnico válidos.']);
        exit;
    }

    $temPermissao = false;
    if ($origem === 'tecnico') {
        $temPermissao = podeGerenciarTecnico($db, $idTecnico, $userId, $isAdmin);
    } elseif ($origem === 'jogador') {
        $temPermissao = podeGerenciarJogador($db, $idJogador, $userId, $isAdmin);
    } else {
        $temPermissao = podeGerenciarTecnico($db, $idTecnico, $userId, $isAdmin) || podeGerenciarJogador($db, $idJogador, $userId, $isAdmin);
    }

    if (!$temPermissao) {
        echo json_encode(['success' => false, 'error' => 'Você não tem permissão para vincular este perfil.']);
        exit;
    }

    $res = $tecnicoObj->vincularJogador($idTecnico, $idJogador, $syncNascimento);
    if (!empty($res['success'])) {
        $usuarioObj->atualizarAlteracao($userId);
        echo json_encode([
            'success' => true,
            'urlTecnico' => '/ligas/coachstatus.php?coach=' . $idTecnico,
            'urlJogador' => '/ligas/playerstatus.php?player=' . $idJogador
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => $res['error'] ?? 'Falha ao vincular registros.']);
    }
    exit;
}

if ($action === 'desvincular') {
    $idTecnico = isset($_POST['idTecnico']) ? (int)$_POST['idTecnico'] : 0;
    $idJogador = isset($_POST['idJogador']) ? (int)$_POST['idJogador'] : 0;

    if ($idTecnico <= 0 && $idJogador > 0) {
        $tecFound = $tecnicoObj->buscarPorIdJogador($idJogador);
        if ($tecFound) {
            $idTecnico = (int)$tecFound['id'];
        }
    }

    if ($idTecnico <= 0) {
        echo json_encode(['success' => false, 'error' => 'Vínculo não encontrado.']);
        exit;
    }

    $stmtTec = $db->prepare("SELECT id_jogador FROM tecnico WHERE ID = ? LIMIT 1");
    $stmtTec->execute([$idTecnico]);
    $idJogAtual = (int)$stmtTec->fetchColumn();

    if (!podeGerenciarTecnico($db, $idTecnico, $userId, $isAdmin) && !podeGerenciarJogador($db, $idJogAtual, $userId, $isAdmin)) {
        echo json_encode(['success' => false, 'error' => 'Você não tem permissão para desvincular este perfil.']);
        exit;
    }

    if ($tecnicoObj->desvincularJogador($idTecnico)) {
        $usuarioObj->atualizarAlteracao($userId);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Erro ao desvincular perfis.']);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Ação inválida.']);
