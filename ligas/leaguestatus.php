<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
?>
<!DOCTYPE html>

<?php
include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");
require($_SERVER['DOCUMENT_ROOT']."/lib/functions.php");

// page given in URL parameter, default page is one
$page = (isset($_GET['page']) && is_numeric($_GET['page']) && (int)$_GET['page'] > 0) ? (int)$_GET['page'] : 1;

// set number of records per page
$records_per_page = 40;

// calculate for the query LIMIT clause
$from_record_num = ($records_per_page * $page) - $records_per_page;

$idLiga = (isset($_GET['league']) && is_scalar($_GET['league'])) ? trim((string)$_GET['league']) : '';

if ($idLiga === '' || !is_numeric($idLiga) || (int)$idLiga < 0) {
    header('Location: /index.php');
    exit;
}
$idLiga = (int)$idLiga;

//estabelecer conexão com banco de dados
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/tecnico.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/estadio.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");

$database = new Database();
$db = $database->getConnection();

$pais = new Pais($db);
$jogador = new Jogador($db);
$time = new Time($db);
$tecnico = new Tecnico($db);
$liga = new Liga($db);
$estadio = new Estadio($db);
$competicaoObj = new Competicao_clube($db);

// query times
$info = $liga->readInfo($idLiga);
$nome_liga = (string)($info['nome'] ?? '');
if ($idLiga === 0 && trim($nome_liga) === '') {
    $nome_liga = 'Sem Liga';
}
$logo_liga = (string)($info['logo'] ?? '');
$trofeu_liga = (string)($info['trofeu'] ?? '');
$pais_liga = (string)($info['Pais'] ?? '');
$tier_liga = (string)($info['tier'] ?? '');
$limite_idade_liga = isset($info['limite_idade']) ? $info['limite_idade'] : null;
$idPais = (string)($info['idPais'] ?? '');
$idDonoPais = (string)($info['idDonoPais'] ?? '');
$sexoLiga = (string)($info['Sexo'] ?? '');

// query caixa de seleção países desse dono
$listaLigas = array();
if ((int)$idPais > 0) {
    $stmtPais = $liga->lerPorPais($idPais,$sexoLiga);
    while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
        extract($row_pais);
        $addArray = array($id, $nome);
        $listaLigas[] = $addArray;
    }
}

//outras informações para infoblock
$mediaIdade = number_format((float)($info['mediaIdade'] ?? 0), 1);
$estrangeiros = $info['estrangeiros'];
$valor_total_clube = number_format((float)($info['valorTotal'] ?? 0) / 1000000000, 2) . "B";
$jogadores = $info['jogadores'];
$nivel_medio = number_format((float)($info['mediaNivel'] ?? 0), 1);
$nivel_medio_onze = number_format((float)($info['mediaNivelOnze'] ?? 0), 1);

$page_title = $nome_liga;
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'ligas_status_redesign';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

$isOwnerOrAdmin = (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true && (
    (isset($_SESSION['user_id']) && (int)$idDonoPais > 0 && (int)$_SESSION['user_id'] === (int)$idDonoPais) ||
    (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1)
));
$isAdminOnly = (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true && !empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1);

if ($isOwnerOrAdmin) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/exclusao_audit.php';
}

if($isOwnerOrAdmin){     
	$baseLink = "/ligas/teamstatus";
} else {
	$baseLink = "/times/team_presentation_magazine";
}

$total_rows = $time->countAll(null, $idLiga);
$isOfficialConfusaCountry = false;
if ((int)$idPais > 0) {
	$stCheckPaisLiga = $db->prepare("SELECT federacao, dono FROM paises WHERE id = ? LIMIT 1");
	$stCheckPaisLiga->execute([(int)$idPais]);
	$rPaisLiga = $stCheckPaisLiga->fetch(PDO::FETCH_ASSOC);
	if ($rPaisLiga && !empty($rPaisLiga['federacao']) && intval($rPaisLiga['dono']) !== 0 && in_array(intval($rPaisLiga['federacao']), [1, 2, 3, 4], true)) {
		$isOfficialConfusaCountry = true;
	}
}
$canCreateFromLeague = ($idLiga > 0 && $isOwnerOrAdmin && empty($_SESSION['emTestes']) && $total_rows >= 2 && $total_rows <= 128 && $isOfficialConfusaCountry);
$isLoggedIn = (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true);
$canLinkSeasons = ($idLiga > 0 && $isOwnerOrAdmin && empty($_SESSION['emTestes']));

$dadosTemporadas = ($idLiga > 0)
    ? $competicaoObj->listarTemporadasPorLiga($idLiga)
    : ['temporadas' => [], 'agrupadas' => []];
$temporadasSimuladas = $dadosTemporadas['temporadas'];
$temporadasAgrupadas = $dadosTemporadas['agrupadas'];
?>

<iframe id="results_sheet" hidden></iframe>

<main class="propostas-container" style="padding-top: 80px; padding-bottom: 60px;">
<div class="propostas-card">
    <div class="league-header-bar">
        <div class="league-header-identity">
            <?php if(!empty($logo_liga)): ?>
                <img id="bandeiraGrande" src="/images/ligas/<?php echo htmlspecialchars((string)$logo_liga); ?>" style="height: 60px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.15);">
            <?php endif; ?>
            <?php if(!empty($trofeu_liga)): ?>
                <img src="/images/trofeus/<?php echo htmlspecialchars((string)$trofeu_liga); ?>" alt="Troféu da Liga" title="Troféu da Liga" style="height: 60px; max-width: 60px; object-fit: contain; filter: drop-shadow(0 4px 8px rgba(0,0,0,0.2));">
            <?php endif; ?>
            <div>
                <h2 class="propostas-title" style="margin: 0; text-align: left;"><?php echo htmlspecialchars((string)$nome_liga); ?></h2>
                <?php if ((int)$idPais > 0 || $tier_liga !== '' || !empty($limite_idade_liga)): ?>
                    <h3 style="margin: 4px 0 0 0; font-size: 1rem;"><a href="paisstatus.php?country=<?php echo $idPais; ?>" style="color: #0284c7; text-decoration: none; font-weight: 600;"><?php echo htmlspecialchars((string)$pais_liga); ?></a> - Tier <?php echo $tier_liga; ?><?php if(!empty($limite_idade_liga)) echo " • <span style='background: rgba(2, 132, 199, 0.1); color: #0284c7; font-weight: 600; padding: 2px 8px; border-radius: 4px; font-size: 0.85rem;'>Sub-" . htmlspecialchars((string)$limite_idade_liga) . "</span>"; ?></h3>
                <?php elseif ($idLiga === 0): ?>
                    <h3 style="margin: 4px 0 0 0; font-size: 1rem; color: #64748b;">Clubes sem liga vinculada</h3>
                <?php endif; ?>
            </div>
        </div>
        <?php if($canCreateFromLeague || $isAdminOnly): ?>
            <div class="header-actions-container">
                <?php if($canCreateFromLeague): ?>
                    <a href="/competicoes/criar_competicao.php?from_liga=<?php echo $idLiga; ?>" class="btn-montar-campeonato" title="Criar uma nova competição já preenchida com todos os times desta liga">
                        <span class="material-symbols-outlined">emoji_events</span>
                        <span>Montar Campeonato</span>
                    </a>
                <?php endif; ?>
                <?php if($isAdminOnly): ?>
                    <button type="button" id="btnLimparLigaAdmin" class="btn-limpar-liga-admin" title="Analisar e apagar recursivamente os clubes elegíveis desta liga (Admin)">
                        <span class="material-symbols-outlined">delete_sweep</span>
                        <span>Limpar Times Elegíveis</span>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <div id="errorbox"></div>

    <hr style="border: none; border-bottom: 1px solid rgba(0,0,0,0.08); margin: 20px 0;">

    <?php
    //query jogos time
    $time_stmt = $time->readAll($from_record_num,$records_per_page,null,$idLiga);

    // the page where this paging is used
    $page_url = "leaguestatus.php?league=" . $idLiga . "&";

    $perc_estrangeiros = $jogadores > 0 ? number_format(($estrangeiros / $jogadores)*100,1)."%" : "0%";
    ?>

    <div id="info-jogos">
        <div class="infoblock" title="Quantidade de times">
            <span class="material-symbols-outlined">shield</span>
            <div>
                <span class="informacao"><?php echo $total_rows; ?></span>
                <span style="font-size: 0.75rem; color: #64748b;">Times</span>
            </div>
        </div>
        <div class="infoblock" title="Quantidade de jogadores">
            <span class="material-symbols-outlined">groups</span>
            <div>
                <span class="informacao"><?php echo $jogadores; ?></span>
                <span style="font-size: 0.75rem; color: #64748b;">Jogadores</span>
            </div>
        </div>
        <div class="infoblock" title="Média de idade">
            <span class="material-symbols-outlined">elderly</span>
            <div>
                <span class="informacao"><?php echo $mediaIdade; ?></span>
                <span style="font-size: 0.75rem; color: #64748b;">Média Idade</span>
            </div>
        </div>
        <div class="infoblock" title="Estrangeiros">
            <span class="material-symbols-outlined">globe_location_pin</span>
            <div>
                <span class="informacao"><?php echo $estrangeiros; ?> <span class="informacao micro">(<?php echo $perc_estrangeiros; ?>)</span></span>
                <span style="font-size: 0.75rem; color: #64748b;">Estrangeiros</span>
            </div>
        </div>
        <div class="infoblock" title="Valor de mercado (em F$)">
            <span class="material-symbols-outlined">attach_money</span>
            <div>
                <span class="informacao menor"><?php echo $valor_total_clube; ?></span>
                <span style="font-size: 0.75rem; color: #64748b;">Valor total</span>
            </div>
        </div>
        <div class="infoblock" title="Média de Nível (titulares/total)">
            <span class="material-symbols-outlined">star_half</span>
            <div>
                <span class="informacao"><?php echo $nivel_medio_onze; ?> <span class="informacao micro">/ <?php echo $nivel_medio; ?></span></span>
                <span style="font-size: 0.75rem; color: #64748b;">Nível Tit./Geral</span>
            </div>
        </div>
    </div>

    <hr style="border: none; border-bottom: 1px solid rgba(0,0,0,0.08); margin: 20px 0;">

    <?php if (!empty($temporadasSimuladas) || !empty($temporadasAgrupadas) || $canLinkSeasons): ?>
    <section id="temporadas-simuladas" class="league-seasons-section">
        <div class="league-seasons-header">
            <div class="league-seasons-title-wrap">
                <h3 class="league-seasons-title">
                    <span class="material-symbols-outlined">emoji_events</span>
                    Temporadas Simuladas
                </h3>
                <?php if (count($temporadasSimuladas) > 0): ?>
                    <span class="league-seasons-count"><?php echo count($temporadasSimuladas); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($canLinkSeasons): ?>
                <button type="button" id="btn-abrir-vincular-temporada" class="btn-vincular-temporada">
                    <span class="material-symbols-outlined">add_link</span>
                    <span>Vincular Temporada</span>
                </button>
            <?php endif; ?>
        </div>

        <?php if (empty($temporadasSimuladas)): ?>
            <div class="league-seasons-empty">
                <span class="material-symbols-outlined">sports_soccer</span>
                <span>Nenhuma temporada simulada vinculada a esta liga ainda. Crie uma nova em <strong>Montar Campeonato</strong> ou clique em <strong>Vincular Temporada</strong> para associar edições já existentes.</span>
            </div>
        <?php else: ?>
            <div class="league-seasons-grid">
                <?php foreach ($temporadasSimuladas as $idxTemp => $temp):
                    $tempId = intval($temp['id']);
                    $tempLogo = !empty($temp['logo']) ? basename((string)$temp['logo']) : '0.png';
                    $tempTrofeu = !empty($temp['trofeu']) ? basename((string)$temp['trofeu']) : '';
                    $tempUrl = $isLoggedIn
                        ? ("/competicoes/competitionstatus.php?id=" . $tempId)
                        : ($temp['total_jogos'] > 0 ? ("/poltronascore/?comp=" . $tempId) : ("/competicoes/competitionstatus.php?id=" . $tempId));
                    $isExtraCard = ($idxTemp >= 6);
                ?>
                    <article class="season-card<?php echo $isExtraCard ? ' season-card-extra' : ''; ?>" data-season-id="<?php echo $tempId; ?>">
                        <div class="season-card-top">
                            <a href="<?php echo htmlspecialchars($tempUrl, ENT_QUOTES, 'UTF-8'); ?>" class="season-card-identity">
                                <img src="/images/competicoes/<?php echo htmlspecialchars($tempLogo, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo" class="season-card-logo" onerror="this.src='/images/competicoes/0.png';" loading="lazy" />
                                <?php if ($tempTrofeu !== ''): ?>
                                    <img src="/images/trofeus/<?php echo htmlspecialchars($tempTrofeu, ENT_QUOTES, 'UTF-8'); ?>" alt="Troféu" class="season-card-trophy" loading="lazy" />
                                <?php endif; ?>
                                <div class="season-card-title-block">
                                    <div class="season-card-badges-line">
                                        <?php if ($temp['ano'] !== ''): ?>
                                            <span class="season-year-badge"><?php echo htmlspecialchars((string)$temp['ano'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                        <span class="season-status-pill <?php echo htmlspecialchars((string)$temp['status_class'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars((string)$temp['status_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </div>
                                    <h4 class="season-card-name"><?php echo htmlspecialchars((string)$temp['nome'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                </div>
                            </a>
                            <?php if ($canLinkSeasons): ?>
                                <button type="button"
                                        class="btn-desvincular-temporada"
                                        data-comp-id="<?php echo $tempId; ?>"
                                        data-comp-nome="<?php echo htmlspecialchars(trim((string)$temp['nome'] . ' ' . (string)$temp['ano']), ENT_QUOTES, 'UTF-8'); ?>"
                                        title="Desvincular temporada desta liga">
                                    <span class="material-symbols-outlined">link_off</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <div class="season-card-meta">
                            <span class="season-format-pill"><?php echo htmlspecialchars((string)$temp['formato_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="season-matches-counter">
                                <?php if ($temp['total_jogos'] > 0): ?>
                                    <?php echo intval($temp['jogos_simulados']); ?>/<?php echo intval($temp['total_jogos']); ?> jogos
                                <?php else: ?>
                                    <?php echo intval($temp['times_inseridos']); ?>/<?php echo intval($temp['numero_times']); ?> times
                                <?php endif; ?>
                            </span>
                        </div>

                        <?php if ($temp['total_jogos'] > 0): ?>
                            <div class="season-progress-track" title="<?php echo intval($temp['progresso_jogos']); ?>% dos jogos simulados">
                                <div class="season-progress-fill" style="width: <?php echo intval($temp['progresso_jogos']); ?>%;"></div>
                            </div>
                        <?php endif; ?>

                        <div class="season-card-actions">
                            <?php if ($isLoggedIn): ?>
                                <a href="/competicoes/competitionstatus.php?id=<?php echo $tempId; ?>" class="season-action-pill is-primary">
                                    <span class="material-symbols-outlined">dashboard</span>
                                    <span>Painel</span>
                                </a>
                                <?php if (intval($temp['status_codigo']) !== 0): ?>
                                    <a href="/competicoes/listajogos.php?id=<?php echo $tempId; ?>" class="season-action-pill">
                                        <span class="material-symbols-outlined">calendar_month</span>
                                        <span>Tabela & Jogos</span>
                                    </a>
                                    <a href="/competicoes/estatisticas.php?id=<?php echo $tempId; ?>" class="season-action-pill">
                                        <span class="material-symbols-outlined">leaderboard</span>
                                        <span>Estatísticas</span>
                                    </a>
                                <?php endif; ?>
                                <?php if (intval($temp['total_jogos']) > 0): ?>
                                    <a href="/poltronascore/?comp=<?php echo $tempId; ?>" class="season-action-pill is-poltrona">
                                        <span class="material-symbols-outlined">live_tv</span>
                                        <span>Poltrona Score</span>
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (intval($temp['total_jogos']) > 0): ?>
                                    <a href="/poltronascore/?comp=<?php echo $tempId; ?>" class="season-action-pill is-primary">
                                        <span class="material-symbols-outlined">live_tv</span>
                                        <span>Ver no Poltrona Score</span>
                                    </a>
                                <?php endif; ?>
                                <a href="/competicoes/competitionstatus.php?id=<?php echo $tempId; ?>" class="season-action-pill">
                                    <span class="material-symbols-outlined">dashboard</span>
                                    <span>Painel</span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if (count($temporadasSimuladas) > 6): ?>
                <div class="league-seasons-toggle-wrap">
                    <button type="button" id="btn-toggle-all-seasons" class="btn-toggle-all-seasons" data-total="<?php echo count($temporadasSimuladas); ?>">
                        <span class="material-symbols-outlined">expand_more</span>
                        <span>Ver todas as <?php echo count($temporadasSimuladas); ?> temporadas</span>
                    </button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($temporadasAgrupadas) && $isLoggedIn): ?>
            <div class="league-aggregated-bar">
                <span class="league-aggregated-label">
                    <span class="material-symbols-outlined">calculate</span>
                    Tabelas Acumuladas:
                </span>
                <div class="league-aggregated-pills">
                    <?php foreach ($temporadasAgrupadas as $agr): ?>
                        <a href="/competicoes/soma_tabelas.php?comp1=<?php echo intval($agr['id_competicao_1']); ?>&comp2=<?php echo intval($agr['id_competicao_2']); ?>" class="league-aggregated-pill">
                            <span><?php echo htmlspecialchars((string)$agr['nome'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="material-symbols-outlined">open_in_new</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <hr style="border: none; border-bottom: 1px solid rgba(0,0,0,0.08); margin: 20px 0;">
    <?php endif; ?>
    
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 15px;">
        <h3 style="font-family: 'Outfit', sans-serif; color: #1e293b; font-size: 1.2rem; margin: 0;">Times na Liga</h3>
        <div>
            <?php include_once($_SERVER['DOCUMENT_ROOT']."/elements/paging.php"); ?>
        </div>
    </div>

    <div class="league-mobile-sort-bar">
        <label for="mobileSortCol" class="mobile-sort-label">Ordenar:</label>
        <select id="mobileSortCol" class="mobile-sort-select" aria-label="Ordenar times por coluna">
            <option value="">Padrão</option>
            <option value="nome">Time</option>
            <option value="elenco">Elenco</option>
            <option value="idade">Média Idade</option>
            <option value="estrangeiros">Estrangeiros</option>
            <option value="nivel_geral">Nível (geral)</option>
            <option value="nivel_titulares">Nível (titulares)</option>
            <option value="valor_mercado">Valor Mercado</option>
            <option value="valor_medio">Média / Jogador</option>
        </select>
        <button type="button" id="mobileSortDir" class="mobile-sort-dir-btn" title="Alternar ordem crescente/decrescente" aria-label="Alternar direção da ordenação" disabled>
            <span class="material-symbols-outlined">unfold_more</span>
        </button>
    </div>

    <div style="overflow-x: auto; width: 100%;">
        <table id="tabelaElenco" class="table">
            <thead>
                <tr>
                    <th class="sortable-col" data-sort-key="nome" data-sort-type="text" data-sort-default="asc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Time</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th>Uniformes</th>
                    <th class="sortable-col" data-sort-key="elenco" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Elenco</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="idade" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Média Idade</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="estrangeiros" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Estrangeiros</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="nivel_geral" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Nível (geral)</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="nivel_titulares" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Nível (titulares)</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="valor_mercado" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Valor Mercado</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <th class="sortable-col" data-sort-key="valor_medio" data-sort-type="number" data-sort-default="desc" tabindex="0" role="button" aria-sort="none"><span class="th-sort-inner"><span>Média / Jogador</span><span class="material-symbols-outlined sort-icon" aria-hidden="true">unfold_more</span></span></th>
                    <?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true): ?>
                        <th class="wide">Opções</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $time_stmt->fetch(PDO::FETCH_ASSOC)):
                    $idTime = $row['ID'];
                    $info = $time->readInfo($idTime);

                    $elencoPorTime = $info['jogadores'] ?? 0;
                    $rawElenco = (int)$elencoPorTime;
                    $rawMediaIdade = (float)($info['mediaIdade'] ?? 0);
                    $mediaIdadePorTime = number_format($rawMediaIdade, 1);
                    $estrangeirosPorTime = $info['estrangeiros'] ?? 0;
                    $rawEstrangeiros = (int)$estrangeirosPorTime;
                    $rawValorTotal = (float)($info['valorTotal'] ?? 0);
                    $rawValorMedio = $elencoPorTime > 0 ? ($rawValorTotal / $elencoPorTime) : 0;
                    $valorMercadoPorTime = "F$ ". number_format(($rawValorTotal/1000000), 2)."M";
                    $valorMedioJogador = "F$ ". number_format(($elencoPorTime > 0 ? ($rawValorTotal/($elencoPorTime*1000000)) : 0), 2)."M";
                    $escudos = $info['Escudo'] ?? '';
                    $uniforme1 = $info['Uniforme1'] ?? '';
                    $uniforme2 = $info['Uniforme2'] ?? '';
                    $rawNivelGeral = (float)($info['mediaNivel'] ?? 0);
                    $rawNivelTitulares = (float)($info['mediaNivelOnze'] ?? 0);
                    $nivel_medio = number_format($rawNivelGeral, 1);
                    $nivel_medio_onze = number_format($rawNivelTitulares, 1);
                    $estadioId = $row['estadioId'] ?? $info['estadioId'] ?? 0;
                    $maxTorcedores = $row['MaxTorcedores'] ?? $info['MaxTorcedores'] ?? 0;
                    $fidelidade = $row['Fidelidade'] ?? $info['Fidelidade'] ?? 10;
                    $uni1cor1 = $row['Uni1Cor1'] ?? $info['Uni1Cor1'] ?? '000000';
                    $uni1cor2 = $row['Uni1Cor2'] ?? $info['Uni1Cor2'] ?? '000000';
                    $uni1cor3 = $row['Uni1Cor3'] ?? $info['Uni1Cor3'] ?? '000000';
                    $uni2cor1 = $row['Uni2Cor1'] ?? $info['Uni2Cor1'] ?? '000000';
                    $uni2cor2 = $row['Uni2Cor2'] ?? $info['Uni2Cor2'] ?? '000000';
                    $uni2cor3 = $row['Uni2Cor3'] ?? $info['Uni2Cor3'] ?? '000000';
                ?>
                    <tr id="<?php echo $idTime; ?>" class="<?php echo $idLiga; ?>" data-pais="<?php echo $idPais; ?>" data-estadio="<?php echo $estadioId; ?>" data-maxtorcedores="<?php echo $maxTorcedores; ?>" data-fidelidade="<?php echo $fidelidade; ?>" data-u1c1="<?php echo $uni1cor1; ?>" data-u1c2="<?php echo $uni1cor2; ?>" data-u1c3="<?php echo $uni1cor3; ?>" data-u2c1="<?php echo $uni2cor1; ?>" data-u2c2="<?php echo $uni2cor2; ?>" data-u2c3="<?php echo $uni2cor3; ?>">
                        <td class="cell-clube">
                            <div class="imageUpload">
                                <img class="logoliga thumb" src="/images/escudos/<?php echo htmlspecialchars($escudos); ?>" height="30px" loading="lazy" decoding="async"/>
                                <?php if($isOwnerOrAdmin): ?>
                                    <input type="file" hidden id="escudo<?php echo $idTime; ?>" class="hiddenInput" name="escudo" accept=".jpg,.png,.jpeg"/>
                                <?php endif; ?>
                            </div>
                            <a class="linkNome" href="<?php echo $baseLink; ?>.php?team=<?php echo $idTime; ?>" style="color: #0284c7; text-decoration: none; font-weight: 600;">
                                <span class="nomeEditavel" id="nom<?php echo $idTime; ?>"><?php echo htmlspecialchars($row['Nome']); ?></span>
                            </a>
                        </td>
                        <td data-label="Uniformes">
                            <span class="cell-value">
                                <div class="imageUpload" style="margin-right: 5px;">
                                    <img class="thumb thumb-uni1" src="<?php echo !empty($uniforme1) ? '/images/uniformes/' . htmlspecialchars($uniforme1) : '/images/placeholder.png'; ?>" height="30px" loading="lazy" decoding="async"/>
                                    <?php if($isOwnerOrAdmin): ?>
                                        <input type="file" hidden id="uni1<?php echo $idTime; ?>" class="hiddenInput" name="uni1" accept=".jpg,.png,.jpeg"/>
                                    <?php endif; ?>
                                </div>
                                <div class="imageUpload">
                                    <img class="thumb thumb-uni2" src="<?php echo !empty($uniforme2) ? '/images/uniformes/' . htmlspecialchars($uniforme2) : '/images/placeholder.png'; ?>" height="30px" loading="lazy" decoding="async"/>
                                    <?php if($isOwnerOrAdmin): ?>
                                        <input type="file" hidden id="uni2<?php echo $idTime; ?>" class="hiddenInput" name="uni2" accept=".jpg,.png,.jpeg"/>
                                    <?php endif; ?>
                                </div>
                            </span>
                        </td>
                        <td data-label="Elenco" data-sort-value="<?php echo $rawElenco; ?>">
                            <span class="cell-value"><?php echo $elencoPorTime; ?></span>
                        </td>
                        <td data-label="Média Idade" data-sort-value="<?php echo $rawMediaIdade; ?>">
                            <span class="cell-value"><?php echo $mediaIdadePorTime; ?></span>
                        </td>
                        <td data-label="Estrangeiros" data-sort-value="<?php echo $rawEstrangeiros; ?>">
                            <span class="cell-value"><?php echo $estrangeirosPorTime; ?></span>
                        </td>
                        <td data-label="Nível Geral" data-sort-value="<?php echo $rawNivelGeral; ?>">
                            <span class="cell-value"><?php echo $nivel_medio; ?></span>
                        </td>
                        <td data-label="Nível Titulares" data-sort-value="<?php echo $rawNivelTitulares; ?>">
                            <span class="cell-value"><?php echo $nivel_medio_onze; ?></span>
                        </td>
                        <td data-label="Valor Mercado" data-sort-value="<?php echo $rawValorTotal; ?>">
                            <span class="cell-value"><?php echo $valorMercadoPorTime; ?></span>
                        </td>
                        <td data-label="Valor Médio" data-sort-value="<?php echo $rawValorMedio; ?>">
                            <span class="cell-value"><?php echo $valorMedioJogador; ?></span>
                        </td>
                        <?php if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true): ?>
                            <td data-label="Opções">
                                <span class="cell-value">
                                    <a id="dow<?php echo $idTime; ?>" title="Baixar arquivo .ymt" class="clickable exportar" style="cursor: pointer; margin-right: 8px;">
                                        <span class="material-symbols-outlined inlineButton azul">download</span>
                                    </a>
                                    <?php if($isOwnerOrAdmin): ?>
                                        <a id="edi<?php echo $idTime; ?>" title="Editar Time" class="clickable editar" style="cursor: pointer; margin-right: 8px;">
                                            <span class="material-symbols-outlined inlineButton azul">edit</span>
                                        </a>
                                        <a id="mov<?php echo $idTime; ?>" title="Mover" class="clickable mover" style="cursor: pointer; margin-right: 8px;">
                                            <span class="material-symbols-outlined inlineButton azul">swap_vert</span>
                                        </a>
                                        <a id="apa<?php echo $idTime; ?>" title="Apagar Time" class="clickable apagar" style="cursor: pointer; margin-right: 8px;">
                                            <span class="material-symbols-outlined inlineButton vermelho">delete</span>
                                        </a>
                                        <select id="sel<?php echo $idTime; ?>" title="Selecionar liga" class="selecionar_liga" style="display: none; padding: 4px; border-radius: 4px; margin-right: 8px;">
                                            <?php for($i = 0; $i < count($listaLigas); $i++): ?>
                                                <option value="<?php echo $listaLigas[$i][0]; ?>"><?php echo htmlspecialchars($listaLigas[$i][1]); ?></option>
                                            <?php endfor; ?>
                                        </select>
                                        <a style="display: none; cursor: pointer; margin-right: 8px;" id="sal<?php echo $idTime; ?>" title="Salvar" class="clickable salvar">
                                            <span class="material-symbols-outlined inlineButton" style="color: #10b981;">check</span>
                                        </a>
                                        <a style="display: none; cursor: pointer;" id="can<?php echo $idTime; ?>" title="Cancelar" class="clickable cancelar">
                                            <span class="material-symbols-outlined inlineButton vermelho">close</span>
                                        </a>
                                    <?php endif; ?>
                                </span>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div style="margin-top: 30px;">
        <a href="paisstatus.php?country=<?php echo $idPais; ?>" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;"
           onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
            ← Voltar para País
        </a>
    </div>
</div>
</main>

<?php if ($canLinkSeasons): ?>
<div id="modal-vincular-temporada" class="season-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="modal-vincular-titulo">
    <div class="season-modal-dialog">
        <div class="season-modal-header">
            <h3 id="modal-vincular-titulo">
                <span class="material-symbols-outlined">add_link</span>
                Vincular Temporada à Liga
            </h3>
            <button type="button" class="season-modal-close" id="btn-fechar-modal-vincular" aria-label="Fechar">&times;</button>
        </div>
        <div class="season-modal-body">
            <p class="season-modal-desc">Selecione uma ou mais competições já cadastradas para exibi-las na página de <strong><?php echo htmlspecialchars((string)$nome_liga, ENT_QUOTES, 'UTF-8'); ?></strong>.</p>
            <div class="season-modal-search-wrap">
                <span class="material-symbols-outlined">search</span>
                <input type="text" id="busca-candidata-temporada" placeholder="Filtrar por nome ou ano..." autocomplete="off" />
            </div>
            <div id="lista-candidatas-temporada" class="season-candidates-list">
                <div class="season-candidates-loading">Carregando competições disponíveis...</div>
            </div>
        </div>
        <div class="season-modal-footer">
            <button type="button" class="season-modal-btn-cancel" id="btn-cancelar-modal-vincular">Cancelar</button>
            <button type="button" class="season-modal-btn-save" id="btn-confirmar-vincular-temporadas" disabled>
                <span class="material-symbols-outlined">check</span>
                <span>Vincular Selecionadas</span>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isAdminOnly): ?>
<div id="modalLimparLigaAdmin" class="season-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="modal-limpar-liga-titulo">
    <div class="season-modal-dialog league-purge-dialog">
        <div class="season-modal-header">
            <h3 id="modal-limpar-liga-titulo">
                <span class="material-symbols-outlined" style="color: #dc2626;">delete_sweep</span>
                Limpeza Recursiva da Liga (Admin)
            </h3>
            <button type="button" class="season-modal-close" id="btnFecharLimparLiga" aria-label="Fechar">&times;</button>
        </div>
        <div class="season-modal-body" id="limparLigaBody">
            <div class="season-candidates-loading">Analisando clubes, jogadores e técnicos desta liga...</div>
        </div>
        <div class="season-modal-footer">
            <button type="button" class="season-modal-btn-cancel league-purge-btn-cancel" id="btnCancelarLimparLiga">Cancelar</button>
            <button type="button" class="league-purge-btn-danger" id="btnExecutarLimparLiga" disabled>
                <span class="material-symbols-outlined">delete_forever</span>
                <span>Executar Exclusão</span>
            </button>
            <button type="button" class="season-modal-btn-save" id="btnFecharAtualizarLimparLiga" style="display: none;">
                <span class="material-symbols-outlined">refresh</span>
                <span>Fechar e Atualizar</span>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>

        $(document).ready(function() {

var modoEdicao = null; // 'mover' ou 'editar'
var csrfTokenExclusao = <?php echo json_encode($isOwnerOrAdmin ? getExclusaoCsrfToken() : ''); ?>;

$('.mover').click(function(){
    var idLiga = $(this).closest('tr').attr("class");
    var tbl_row =  $(this).closest('tr');
    modoEdicao = 'mover';

    tbl_row.find('.selecionar_liga').show().val(idLiga);
    tbl_row.find('.salvar').show();
    tbl_row.find('.cancelar').show();
    tbl_row.find('.mover').hide();
    tbl_row.find('.editar').hide();
    tbl_row.find('.exportar').hide();
    tbl_row.find('.apagar').hide();
});

$('.editar').click(function(){
    var tbl_row = $(this).closest('tr');
    modoEdicao = 'editar';

    tbl_row.find('.nomeEditavel').each(function(){
        $(this).attr('original_entry', $(this).text());
    });

    tbl_row.find('.thumb').each(function(){
        $(this).attr('original_src', $(this).attr('src'));
    });

    tbl_row.find('.linkNome').css("cursor", "text").css("pointer-events", "none");
    tbl_row.find('.nomeEditavel').attr('contenteditable', 'true').addClass('editavel');
    tbl_row.find('.thumb').addClass('editableThumb');
    tbl_row.find('.hiddenInput').show();

    tbl_row.find('.salvar').show();
    tbl_row.find('.cancelar').show();
    tbl_row.find('.editar').hide();
    tbl_row.find('.mover').hide();
    tbl_row.find('.exportar').hide();
    tbl_row.find('.apagar').hide();
    tbl_row.find('.selecionar_liga').hide();
});

// Preview imediato ao selecionar nova imagem
$(document).on('change', '.hiddenInput', function(){
    var input = this;
    var img = $(this).closest('.imageUpload').find('.thumb');
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) {
            img.attr('src', e.target.result);
        };
        reader.readAsDataURL(input.files[0]);
    }
});

$('.cancelar').click(function(){
    var tbl_row = $(this).closest('tr');

    if (modoEdicao === 'editar') {
        tbl_row.find('.linkNome').css("cursor", "pointer").css("pointer-events", "auto");
        tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
        tbl_row.find('.thumb').removeClass('editableThumb');
        tbl_row.find('.hiddenInput').hide().val('');

        tbl_row.find('.nomeEditavel').each(function(){
            if ($(this).attr('original_entry') !== undefined) {
                $(this).text($(this).attr('original_entry'));
            }
        });

        tbl_row.find('.thumb').each(function(){
            if ($(this).attr('original_src') !== undefined) {
                $(this).attr('src', $(this).attr('original_src'));
            }
        });
    }

    tbl_row.find('.salvar').hide();
    tbl_row.find('.cancelar').hide();
    tbl_row.find('.mover').show();
    tbl_row.find('.editar').show();
    tbl_row.find('.exportar').show();
    tbl_row.find('.apagar').show();
    tbl_row.find('.selecionar_liga').hide();
    modoEdicao = null;
});

$('.apagar').click(function(){
    var tbl_row = $(this).closest('tr');
    var idTime = tbl_row.attr("id");
    var nomeClube = tbl_row.find('.nomeEditavel').text().trim();

    if(confirm("ATENÇÃO: Deseja realmente apagar o clube '" + nomeClube + "'? Essa ação não pode ser desfeita!")){
        $.ajax({
            type: "POST",
            url: '/times/apagar_time.php',
            data: { timeId: idTime, csrf_token: csrfTokenExclusao },
            dataType: 'json',
            success: function(data){
                if(!data.success){
                    $('#errorbox').html('<div class="alert alert-danger"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>Não foi possível apagar o clube. ' + (data.error || '') + '</div>');
                    $('html, body').animate({ scrollTop: Math.max(0, $('#errorbox').offset().top - 80) }, 250);
                } else {
                    $('#errorbox').html('<div class="alert alert-success"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>Clube apagado com sucesso!</div>');
                    setTimeout(function(){ location.reload(); }, 600);
                }
            },
            error: function(xhr){
                var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : '';
                $('#errorbox').html('<div class="alert alert-danger"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>Não foi possível apagar o clube. ' + msg + '</div>');
                $('html, body').animate({ scrollTop: Math.max(0, $('#errorbox').offset().top - 80) }, 250);
            }
        });
    }
});

$('.salvar').click(function(){
    var tbl_row = $(this).closest('tr');
    var idTime = tbl_row.attr("id");

    if (modoEdicao === 'mover') {
        tbl_row.find('.salvar').hide();
        tbl_row.find('.cancelar').hide();
        tbl_row.find('.mover').show();
        tbl_row.find('.editar').show();
        tbl_row.find('.exportar').show();
        tbl_row.find('.apagar').show();
        tbl_row.find('.selecionar_liga').hide();

        var idNovaLiga = tbl_row.find('.selecionar_liga').val();

        var formData = new FormData();
        formData.append('idTime', idTime);
        formData.append('idNovaLiga', idNovaLiga);

        $.ajax({
            url: 'mover_time_liga.php',
            processData: false,
            contentType: false,
            cache: false,
            type: "POST",
            dataType: 'json',
            data: formData,
            success: function(data) {
                if(data.error != ''){
                    alert(data.error);
                }
                location.reload();
            },
            error: function() {
                alert("Erro, o procedimento não foi realizado, tente novamente.");
            }
        });
    } else if (modoEdicao === 'editar') {
        tbl_row.find('.linkNome').css("cursor", "pointer").css("pointer-events", "auto");
        tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
        tbl_row.find('.thumb').removeClass('editableThumb');
        tbl_row.find('.hiddenInput').hide();

        tbl_row.find('.salvar').hide();
        tbl_row.find('.cancelar').hide();
        tbl_row.find('.editar').show();
        tbl_row.find('.mover').show();
        tbl_row.find('.exportar').show();
        tbl_row.find('.apagar').show();

        var nomeTime = tbl_row.find('#nom' + idTime).text().trim();
        var pais = tbl_row.data('pais');
        var estadio = tbl_row.data('estadio');
        var liga = tbl_row.attr('class');
        var maxTorcedores = tbl_row.data('maxtorcedores');
        var fidelidade = tbl_row.data('fidelidade');
        var uni1cor1 = tbl_row.data('u1c1');
        var uni1cor2 = tbl_row.data('u1c2');
        var uni1cor3 = tbl_row.data('u1c3');
        var uni2cor1 = tbl_row.data('u2c1');
        var uni2cor2 = tbl_row.data('u2c2');
        var uni2cor3 = tbl_row.data('u2c3');

        var inputEscudo = tbl_row.find('#escudo' + idTime)[0];
        var escudo = (inputEscudo && inputEscudo.files.length > 0) ? inputEscudo.files[0] : null;

        var inputUni1 = tbl_row.find('#uni1' + idTime)[0];
        var uni1 = (inputUni1 && inputUni1.files.length > 0) ? inputUni1.files[0] : null;

        var inputUni2 = tbl_row.find('#uni2' + idTime)[0];
        var uni2 = (inputUni2 && inputUni2.files.length > 0) ? inputUni2.files[0] : null;

        var formData = new FormData();
        formData.append('id', idTime);
        formData.append('nomeTime', nomeTime);
        formData.append('pais', pais);
        formData.append('estadio', estadio);
        formData.append('liga', liga);
        formData.append('maxTorcedores', maxTorcedores);
        formData.append('fidelidade', fidelidade);
        formData.append('uni1cor1', uni1cor1);
        formData.append('uni1cor2', uni1cor2);
        formData.append('uni1cor3', uni1cor3);
        formData.append('uni2cor1', uni2cor1);
        formData.append('uni2cor2', uni2cor2);
        formData.append('uni2cor3', uni2cor3);

        if(escudo != null){
            formData.append('escudo', escudo);
        }
        if(uni1 != null){
            formData.append('uni1', uni1);
        }
        if(uni2 != null){
            formData.append('uni2', uni2);
        }

        $.ajax({
            url: '/usuario/alterar_time.php',
            processData: false,
            contentType: false,
            cache: false,
            type: "POST",
            dataType: 'json',
            data: formData,
            success: function(data) {
                if(data.error && data.error !== ''){
                    alert(data.error);
                }
                location.reload();
            },
            error: function() {
                alert("Erro, o procedimento não foi realizado, tente novamente.");
                location.reload();
            }
        });
    }

    modoEdicao = null;
});


     $('.exportar').click(function(){

       var tbl_row =  $(this).closest('tr');
       var idTime = $(this).closest('tr').attr("id");
       

        $.ajax({
          url: 'get_ymt_info.php',
          type: 'POST',
          dataType: 'json',
          data: {idTime: idTime}
        })
        .done(function(response) {
		   
		   // console.log(response);

         if(response.error){
             window.scrollTo(0, 0);
             $('#errorbox').html('<div class="alert alert-danger"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>' + response.error + '</div>');
             return;
         }

         if(!response[2] || response[2].length === 0){
             window.scrollTo(0, 0);
             $('#errorbox').html('<div class="alert alert-danger"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>Este time não possui nenhum técnico registrado. Para exportar um time, é obrigatório contratar um técnico primeiro.</div>');
             return;
         }

         if(!response[3] || response[3].length === 0 || !response[4] || response[4].length === 0){
             window.scrollTo(0, 0);
             $('#errorbox').html('<div class="alert alert-danger"><span class="closebtn" style="float: right; cursor: pointer; font-weight: bold;" onclick="$(this).parent().fadeOut();">&times;</span>O estádio deste time não possui clima associado/cadastrado. Para exportar o arquivo .ymt, é obrigatório cadastrar e vincular um clima ao estádio.</div>');
             return;
         }

         let arquivoEsc;
         let arquivoUni1;
         let arquivoUni2;

         if(response[5] != ""){
           arquivoEsc = "Escudos/team"+idTime+".png";
         } else {
           arquivoEsc = "null";
         }

         if(response[6] != ""){
           arquivoUni1 = "Uniformes/1-team"+idTime+".png";
         } else {
           arquivoUni1 = "null";
         }

         if(response[7] != ""){
           arquivoUni2 = "Uniformes/2-team"+idTime+".png";
         } else {
           arquivoUni2 = "null";
         }


         var estilo = 1;
         var xmlData = "<clubeExportado>\n <clube>\n <ID>"+
         idTime+"</ID>\n  <Nome>"+
         response[0][0].Nome+"</Nome>\n  <TresLetras>"+
         response[0][0].TresLetras+"</TresLetras>\n  <bdEstadio>"+
         response[0][0].Estadio+"</bdEstadio>\n  <Escudo>"+
         arquivoEsc+"</Escudo>\n <Uni1Cor1>"+
         response[0][0].Uni1Cor1+"</Uni1Cor1>\n <Uni1Cor2>"+
         response[0][0].Uni1Cor2+"</Uni1Cor2>\n <Uni1Cor3>"+
         response[0][0].Uni1Cor3+"</Uni1Cor3>\n <Uniforme1>"+
         arquivoUni1+"</Uniforme1>\n <Uni2Cor1>"+
         response[0][0].Uni2Cor1+"</Uni2Cor1>\n <Uni2Cor2>"+
         response[0][0].Uni2Cor2+"</Uni2Cor2>\n <Uni2Cor3>"+
         response[0][0].Uni2Cor3+"</Uni2Cor3>\n <Uniforme2>"+
         arquivoUni2+"</Uniforme2>\n <MaxTorcedores>"+
         response[0][0].MaxTorcedores+"</MaxTorcedores>\n <Fidelidade>"+
         response[0][0].Fidelidade+"</Fidelidade>\n <numJogadores>"+
         0+"</numJogadores>\n <numReservas>"+
         0+"</numReservas>\n <Moral>"+
         100+"</Moral>\n <bonusContraAtaque>"+
         0+"</bonusContraAtaque>\n <cobPenaltis/>\n </clube>\n <elenco>\n <Clube>"+
         idTime+"</Clube>\n <Jogador>\n ";
         for(let jogador of response[1]){
           xmlData += "<int>" + jogador.idJogador + "</int>\n";
         }
         xmlData += "</Jogador>\n <Tecnico>"+
         response[2][0].id+"</Tecnico>\n </elenco>\n <escalacao>\n <Clube>"+
         idTime+"</Clube>\n <Pos>\n";
         for(i = 0;i<11;i++){
           xmlData += "<string>" + response[1][i].siglaPosicao + "</string>\n";
         }
         xmlData += "</Pos>\n <Jogador>\n";
         for(i = 0;i<11;i++){
           xmlData += "<int>" + response[1][i].idJogador + "</int>\n";
         }
         xmlData += "</Jogador>\n <Capitao>";
         for(i = 0;i<11;i++){
           if(response[1][i].capitao == 1){
             xmlData += response[1][i].idJogador;
           }
         }
         xmlData += "</Capitao>\n <Penalti>\n";
         for(posicaoCobrador = 1;posicaoCobrador<4;posicaoCobrador++){
           for(i = 0;i<11;i++){
             if(response[1][i].cobrancaPenalti == posicaoCobrador){
               xmlData += "<int>" + response[1][i].idJogador + "</int>\n";
             }
           }
         }
         xmlData += "</Penalti>\n <JogadorImportado/>\n <CapitaoOriginal>0</CapitaoOriginal>\n <PenaltisOriginais/>\n </escalacao>\n <jogadores>\n";
         for(let jogador of response[1]){
           xmlData += "<jogador>\n <ID>" +
           jogador.idJogador + "</ID>\n <Nome>" +
           jogador.nomeJogador +  "</Nome>\n <Idade>" +
           jogador.Idade +  "</Idade>\n <Nivel>" +
           jogador.Nivel +  "</Nivel>\n <Potencial>" +
           0 +  "</Potencial>\n <CrescBase>" +
           0 +  "</CrescBase>\n <Mentalidade>" +
           jogador.Mentalidade +  "</Mentalidade>\n <CobradorFalta>" +
           jogador.CobradorFalta +  "</CobradorFalta>\n <apto>" +
           "true" +  "</apto>\n </jogador>\n";
         }
         xmlData += "</jogadores>\n <nacionalidades>\n ";
         for(let jogador of response[1]){
           xmlData += "<string>" + jogador.Nacionalidade + "</string>";
         }
         //console.log(response[2][0]);
         xmlData += "</nacionalidades>\n <tecnico>\n <ID>"+
         response[2][0].id +"</ID>\n <Nome>"+
         response[2][0].Nome+"</Nome>\n <Idade>"+
         response[2][0].Idade+"</Idade>\n <Nivel>"+
         response[2][0].Nivel+"</Nivel>\n <Mentalidade>"+
         response[2][0].Mentalidade+"</Mentalidade>\n <Estilo>"+
         response[2][0].Estilo+"</Estilo>\n </tecnico>\n <estadio>\n <ID>"+
         response[3][0].id+"</ID>\n <Nome>"+
         response[3][0].Nome+"</Nome>\n <Capacidade>"+
         response[3][0].Capacidade+"</Capacidade>\n <bdClima>"+
         response[3][0].Clima+"</bdClima>\n <Altitude>"+
         response[3][0].Altitude+"</Altitude>\n <Caldeirao>"+
         response[3][0].Caldeirao+"</Caldeirao>\n </estadio>\n <clima>\n <ID>"+
         response[4][0].id+"</ID>\n <Nome>"+
         response[4][0].Nome+"</Nome>\n <TempVerao>"+
         response[4][0].TempVerao+"</TempVerao>\n <EstiloVerao>"+
         response[4][0].EstiloVerao+"</EstiloVerao>\n <TempOutono>"+
         response[4][0].TempOutono+"</TempOutono>\n <EstiloOutono>"+
         response[4][0].EstiloOutono+"</EstiloOutono>\n <TempInverno>"+
         response[4][0].TempInverno+"</TempInverno>\n <EstiloInverno>"+
         response[4][0].EstiloInverno+"</EstiloInverno>\n <TempPrimavera>"+
         response[4][0].TempPrimavera+"</TempPrimavera>\n <EstiloPrimavera>"+
         response[4][0].EstiloPrimavera+"</EstiloPrimavera>\n <Hemisferio>"+
         response[4][0].Hemisferio+"</Hemisferio>\n </clima>\n <atributosJogador>\n ";
         for(let jogador of response[1]){
           if(jogador.StringPosicoes[0] == "0"){
            xmlData += "<atributosJogador>\n <Jogador>" +
            jogador.idJogador + "</Jogador>\n <Marcacao>" +
            jogador.Marcacao +  "</Marcacao>\n <Desarme>" +
            jogador.Desarme +  "</Desarme>\n <VisaoJogo>" +
            jogador.VisaoJogo +  "</VisaoJogo>\n <Movimentacao>" +
            jogador.Movimentacao +  "</Movimentacao>\n <Cruzamentos>" +
            jogador.Cruzamentos +  "</Cruzamentos>\n <Cabeceamento>" +
            jogador.Cabeceamento +  "</Cabeceamento>\n <Tecnica>" +
            jogador.Tecnica +  "</Tecnica>\n <ControleBola>" +
            jogador.ControleBola +  "</ControleBola>\n <Finalizacao>" +
            jogador.Finalizacao +  "</Finalizacao>\n <FaroGol>" +
            jogador.FaroGol +  "</FaroGol>\n <Velocidade>" +
            jogador.Velocidade +  "</Velocidade>\n <Forca>" +
            jogador.Forca +  "</Forca>\n <Determinacao>" +
            "1" +  "</Determinacao>\n <DeterminacaoOriginal>" +
            "1" +  "</DeterminacaoOriginal>\n <CondicaoFisica>" +
            "100.0"+  "</CondicaoFisica>\n <modificador>" +
            "1.0" +  "</modificador>\n </atributosJogador>\n";
           }
         }

         xmlData += "</atributosJogador>\n <atributosGoleiro>\n ";
         for(let jogador of response[1]){
           if(jogador.StringPosicoes[0] == "1"){
            xmlData += "<atributosGoleiro>\n <Goleiro>" +
            jogador.idJogador + "</Goleiro>\n <Reflexos>" +
            jogador.Reflexos +  "</Reflexos>\n <Seguranca>" +
            jogador.Seguranca +  "</Seguranca>\n <Saidas>" +
            jogador.Saidas +  "</Saidas>\n <JogoAereo>" +
            jogador.JogoAereo +  "</JogoAereo>\n <Lancamentos>" +
            jogador.Lancamentos +  "</Lancamentos>\n <DefesaPenaltis>" +
            jogador.DefesaPenaltis +  "</DefesaPenaltis>\n <Determinacao>" +
            '1' +  "</Determinacao>\n <DeterminacaoOriginal>" +
            '1' +  "</DeterminacaoOriginal>\n <CondicaoFisica>" +
            "100.0"+  "</CondicaoFisica>\n </atributosGoleiro>\n";
           }
         }
         xmlData += "</atributosGoleiro>\n <posicoesJogador>\n ";
         for(let jogador of response[1]){
            xmlData += "<posicoes>\n <Jogador>" +
            jogador.idJogador + "</Jogador>\n <G>" +
            !!+jogador.StringPosicoes[0] +  "</G>\n <LD>" +
            !!+jogador.StringPosicoes[1] +  "</LD>\n <LE>" +
            !!+jogador.StringPosicoes[2] +  "</LE>\n <Z>" +
            !!+jogador.StringPosicoes[3] +  "</Z>\n <AD>" +
            !!+jogador.StringPosicoes[4] +  "</AD>\n <AE>" +
            !!+jogador.StringPosicoes[5] +  "</AE>\n <V>" +
            !!+jogador.StringPosicoes[6] +  "</V>\n <MD>" +
            !!+jogador.StringPosicoes[7] +  "</MD>\n <ME>" +
            !!+jogador.StringPosicoes[8] +  "</ME>\n <MC>" +
            !!+jogador.StringPosicoes[9] +  "</MC>\n <PD>" +
            !!+jogador.StringPosicoes[10] +  "</PD>\n <PE>" +
            !!+jogador.StringPosicoes[11] +  "</PE>\n <MA>" +
            !!+jogador.StringPosicoes[12] +  "</MA>\n <Am>" +
            !!+jogador.StringPosicoes[13] +  "</Am>\n <Aa>" +
            !!+jogador.StringPosicoes[14] +  "</Aa>\n </posicoes>\n";
         }

         // recuperacao de imagens

         let formatoEsc;
         let formatoUni1;
         let formatoUni2;

         if(response[5] != ""){
           formatoEsc = (response[0][0].Escudo).slice(((response[0][0].Escudo).lastIndexOf(".") - 1 >>> 0) + 2);
           if(formatoEsc === "webp") { formatoEsc = "png"; }
         } else {
           formatoEsc = "null";
         }

         if(response[6] != ""){
           formatoUni1 = (response[0][0].Uniforme1).slice(((response[0][0].Uniforme1).lastIndexOf(".") - 1 >>> 0) + 2);
           if(formatoUni1 === "webp") { formatoUni1 = "png"; }
         } else {
          formatoUni1 = "null";
         }

         if(response[7] != ""){
           formatoUni2 = (response[0][0].Uniforme2).slice(((response[0][0].Uniforme2).lastIndexOf(".") - 1 >>> 0) + 2);
           if(formatoUni2 === "webp") { formatoUni2 = "png"; }
         } else {
           formatoUni2 = "null";
         }

         xmlData += "</posicoesJogador>\n <escudoBase64>"+
         response[5]+"</escudoBase64>\n <uniforme1Base64>"+
         response[6]+"</uniforme1Base64>\n <uniforme2Base64>"+
         response[7]+"</uniforme2Base64>\n <formatoEscudoBase64>"+
         formatoEsc +"</formatoEscudoBase64>\n <formatoUniforme1Base64>"+
         formatoUni1 +"</formatoUniforme1Base64>\n <formatoUniforme2Base64>"+
         formatoUni2 +"</formatoUniforme2Base64>\n "+
         "</clubeExportado>";

         var fileName = response[0][0].Nome+".ymt";
         
         // console.log("here");

         function download(filename, text) {
             var element = document.createElement('a');
             element.setAttribute('href', 'data:text/plain;charset=utf-8,' + encodeURIComponent(text));
             element.setAttribute('download', filename);

             element.style.display = 'none';
             document.body.appendChild(element);

             element.click();

             document.body.removeChild(element);
         }

         download(fileName,xmlData);
       })
       .fail(function() {
         // console.log("error");
       });


     });

    // Temporadas Simuladas: expandir/recolher, vincular e desvincular
    $('#btn-toggle-all-seasons').on('click', function() {
        var $btn = $(this);
        var $extras = $('.season-card-extra');
        var expanded = $btn.data('expanded') === true;
        var total = $btn.data('total');
        if (expanded) {
            $extras.hide();
            $btn.data('expanded', false);
            $btn.find('.material-symbols-outlined').text('expand_more');
            $btn.find('span:last').text('Ver todas as ' + total + ' temporadas');
        } else {
            $extras.show();
            $btn.data('expanded', true);
            $btn.find('.material-symbols-outlined').text('expand_less');
            $btn.find('span:last').text('Mostrar menos');
        }
    });

    var leagueIdAtual = <?php echo (int)$idLiga; ?>;
    var candidatasCache = [];

    function fecharModalVincularTemporada() {
        $('#modal-vincular-temporada').fadeOut(150);
    }

    function renderListaCandidatas(filtro) {
        var q = (filtro || '').trim().toLowerCase();
        var filtradas = candidatasCache.filter(function(item) {
            if (!q) return true;
            var txt = ((item.nome || '') + ' ' + (item.ano || '')).toLowerCase();
            return txt.indexOf(q) !== -1;
        });

        var $lista = $('#lista-candidatas-temporada');
        if (!filtradas.length) {
            $lista.html('<div class="season-candidates-empty">Nenhuma competição disponível encontrada para vincular.</div>');
            $('#btn-confirmar-vincular-temporadas').prop('disabled', true);
            return;
        }

        var html = '';
        filtradas.forEach(function(c) {
            var logo = c.logo ? c.logo : '0.png';
            var nomeEsc = $('<div>').text(c.nome || '').html();
            var anoEsc = $('<div>').text(c.ano || '').html();
            var metaTxt = (c.total_jogos > 0)
                ? (c.jogos_simulados + '/' + c.total_jogos + ' jogos')
                : 'Sem jogos gerados';
            var badgeSug = '';
            if (c.sugerida) {
                var hint = (c.overlap_clubes > 0) ? (' • ' + c.overlap_clubes + ' time(s) desta liga') : '';
                badgeSug = '<span class="season-candidate-suggested">Sugerida' + hint + '</span>';
            }
            html += '<label class="season-candidate-item">';
            html += '  <input type="checkbox" class="chk-candidata-temporada" value="' + parseInt(c.id, 10) + '" />';
            html += '  <img src="/images/competicoes/' + encodeURIComponent(logo) + '" class="season-candidate-logo" onerror="this.src=\'/images/competicoes/0.png\';" alt="" />';
            html += '  <div class="season-candidate-info">';
            html += '    <div class="season-candidate-title">' + nomeEsc + (anoEsc ? ' <span class="season-candidate-year">' + anoEsc + '</span>' : '') + '</div>';
            html += '    <div class="season-candidate-sub">' + metaTxt + badgeSug + '</div>';
            html += '  </div>';
            html += '</label>';
        });
        $lista.html(html);
        atualizarBotaoConfirmarVinculo();
    }

    function atualizarBotaoConfirmarVinculo() {
        var count = $('.chk-candidata-temporada:checked').length;
        var $btn = $('#btn-confirmar-vincular-temporadas');
        $btn.prop('disabled', count === 0);
        $btn.find('span:last').text(count > 0 ? ('Vincular Selecionadas (' + count + ')') : 'Vincular Selecionadas');
    }

    $(document).on('change', '.chk-candidata-temporada', atualizarBotaoConfirmarVinculo);

    $('#busca-candidata-temporada').on('input', function() {
        renderListaCandidatas($(this).val());
    });

    $('#btn-abrir-vincular-temporada').on('click', function() {
        $('#busca-candidata-temporada').val('');
        $('#btn-confirmar-vincular-temporadas').prop('disabled', true);
        $('#lista-candidatas-temporada').html('<div class="season-candidates-loading">Carregando competições disponíveis...</div>');
        $('#modal-vincular-temporada').fadeIn(150);

        $.ajax({
            url: '/competicoes/vincular_liga.php',
            type: 'GET',
            dataType: 'json',
            data: { action: 'candidatas', id_liga: leagueIdAtual }
        }).done(function(res) {
            if (res && res.success) {
                candidatasCache = res.candidatas || [];
                renderListaCandidatas('');
            } else {
                $('#lista-candidatas-temporada').html('<div class="season-candidates-empty">' + $('<div>').text((res && res.error) || 'Erro ao carregar competições.').html() + '</div>');
            }
        }).fail(function() {
            $('#lista-candidatas-temporada').html('<div class="season-candidates-empty">Falha de comunicação com o servidor.</div>');
        });
    });

    $('#btn-fechar-modal-vincular, #btn-cancelar-modal-vincular').on('click', fecharModalVincularTemporada);
    $('#modal-vincular-temporada').on('click', function(e) {
        if (e.target === this) {
            fecharModalVincularTemporada();
        }
    });

    $('#btn-confirmar-vincular-temporadas').on('click', function() {
        var ids = [];
        $('.chk-candidata-temporada:checked').each(function() {
            ids.push($(this).val());
        });
        if (!ids.length) return;

        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: '/competicoes/vincular_liga.php',
            type: 'POST',
            dataType: 'json',
            data: {
                id_liga: leagueIdAtual,
                id_competicoes: ids
            }
        }).done(function(res) {
            if (res && res.success) {
                location.reload();
            } else {
                alert((res && res.error) || 'Não foi possível vincular as temporadas.');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            alert('Erro ao comunicar com o servidor.');
            $btn.prop('disabled', false);
        });
    });

    $(document).on('click', '.btn-desvincular-temporada', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var compId = $(this).data('comp-id');
        var compNome = $(this).data('comp-nome') || 'esta temporada';
        if (!confirm('Deseja desvincular "' + compNome + '" desta liga?\n(A competição e seus jogos não serão excluídos, apenas deixarão de aparecer aqui).')) {
            return;
        }
        $.ajax({
            url: '/competicoes/vincular_liga.php',
            type: 'POST',
            dataType: 'json',
            data: {
                id_competicao: compId,
                id_liga: 0
            }
        }).done(function(res) {
            if (res && res.success) {
                location.reload();
            } else {
                alert((res && res.error) || 'Não foi possível desvincular a temporada.');
            }
        }).fail(function() {
            alert('Erro ao comunicar com o servidor.');
        });
    });

    <?php if ($isAdminOnly): ?>
    function escLigaHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    var previewLigaData = null;

    function fecharModalLimparLiga() {
        $('#modalLimparLigaAdmin').fadeOut(150);
    }

    $('#btnFecharLimparLiga, #btnCancelarLimparLiga').on('click', fecharModalLimparLiga);
    $('#modalLimparLigaAdmin').on('click', function(e) {
        if (e.target === this) {
            fecharModalLimparLiga();
        }
    });

    $('#btnFecharAtualizarLimparLiga').on('click', function() {
        location.reload();
    });

    $('#btnLimparLigaAdmin').on('click', function() {
        previewLigaData = null;
        $('#btnExecutarLimparLiga').show().prop('disabled', true);
        $('#btnCancelarLimparLiga').show();
        $('#btnFecharAtualizarLimparLiga').hide();
        $('#limparLigaBody').html('<div class="season-candidates-loading">Analisando clubes, contratos, estatísticas e bancos .db3 da liga...</div>');
        $('#modalLimparLigaAdmin').fadeIn(150);

        $.ajax({
            url: '/ligas/apagar_times_liga.php',
            type: 'GET',
            dataType: 'json',
            data: { action: 'preview', ligaId: <?php echo (int)$idLiga; ?> }
        }).done(function(res) {
            if (!res || !res.success) {
                $('#limparLigaBody').html('<div class="alert alert-danger" style="margin:0;">' + escLigaHtml((res && res.error) || 'Falha ao analisar liga.') + '</div>');
                return;
            }
            previewLigaData = res;
            var html = '';
            html += '<p class="season-modal-desc">Prévia da limpeza recursiva na liga <strong>' + escLigaHtml(res.liga_nome) + '</strong> (' + res.total_clubes + ' clubes no total). Apenas clubes sem partidas, competições, financeiro ou transferências e seus jogadores/técnicos exclusivos sem histórico serão removidos.</p>';

            html += '<div class="league-purge-kpis">';
            html += '<div class="league-purge-kpi danger"><div class="league-purge-kpi-label">Clubes a Apagar</div><div class="league-purge-kpi-val">' + res.clubes_elegiveis_count + '</div><div class="league-purge-kpi-sub">de ' + res.total_clubes + '</div></div>';
            html += '<div class="league-purge-kpi warn"><div class="league-purge-kpi-label">Clubes Protegidos</div><div class="league-purge-kpi-val">' + res.clubes_bloqueados_count + '</div><div class="league-purge-kpi-sub">preservados</div></div>';
            html += '<div class="league-purge-kpi"><div class="league-purge-kpi-label">Jogadores</div><div class="league-purge-kpi-val">' + res.jogadores_apagar_count + '</div><div class="league-purge-kpi-sub">' + res.jogadores_preservar_count + ' preservados</div></div>';
            html += '<div class="league-purge-kpi"><div class="league-purge-kpi-label">Técnicos</div><div class="league-purge-kpi-val">' + res.tecnicos_apagar_count + '</div><div class="league-purge-kpi-sub">' + res.tecnicos_preservar_count + ' preservados</div></div>';
            html += '</div>';

            if (res.clubes_elegiveis && res.clubes_elegiveis.length > 0) {
                html += '<div class="league-purge-section-title">Clubes elegíveis para exclusão (' + res.clubes_elegiveis.length + ')</div>';
                html += '<div class="league-purge-list">';
                res.clubes_elegiveis.forEach(function(c) {
                    html += '<div class="league-purge-item">';
                    html += '<span class="league-purge-item-name">' + escLigaHtml(c.nome) + '</span>';
                    html += '<span class="league-purge-item-meta">' + c.jogadores_apagar + ' jog. apagar (' + c.jogadores_preservar + ' pres.) • ' + c.tecnicos_apagar + ' téc. apagar (' + c.tecnicos_preservar + ' pres.)</span>';
                    html += '</div>';
                });
                html += '</div>';
            } else {
                html += '<div class="alert alert-info" style="margin:0;">Nenhum clube desta liga atende às travas para exclusão no momento.</div>';
            }

            if (res.clubes_bloqueados && res.clubes_bloqueados.length > 0) {
                html += '<div class="league-purge-section-title">Clubes protegidos / bloqueados (' + res.clubes_bloqueados.length + ')</div>';
                html += '<div class="league-purge-list">';
                res.clubes_bloqueados.forEach(function(b) {
                    html += '<div class="league-purge-item blocked">';
                    html += '<span class="league-purge-item-name">' + escLigaHtml(b.nome) + '</span>';
                    html += '<span class="league-purge-item-meta">' + escLigaHtml(b.motivo) + '</span>';
                    html += '</div>';
                });
                html += '</div>';
            }

            if (res.clubes_elegiveis_count > 0) {
                html += '<div class="league-purge-confirm-box">';
                html += '<label for="inputConfirmLimparLiga">Para confirmar a exclusão permanente dos ' + res.clubes_elegiveis_count + ' clubes elegíveis e seus atletas/técnicos exclusivos, digite <strong>APAGAR</strong>:</label>';
                html += '<input type="text" id="inputConfirmLimparLiga" class="league-purge-confirm-input" placeholder="APAGAR" autocomplete="off">';
                html += '</div>';
            }

            $('#limparLigaBody').html(html);

            $('#inputConfirmLimparLiga').on('input', function() {
                var ok = (previewLigaData && previewLigaData.clubes_elegiveis_count > 0 && $(this).val().trim() === 'APAGAR');
                $('#btnExecutarLimparLiga').prop('disabled', !ok);
            });
        }).fail(function(xhr) {
            var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Erro de conexão ao consultar a prévia.';
            $('#limparLigaBody').html('<div class="alert alert-danger" style="margin:0;">' + escLigaHtml(msg) + '</div>');
        });
    });

    $('#btnExecutarLimparLiga').on('click', function() {
        var confirmVal = ($('#inputConfirmLimparLiga').val() || '').trim();
        if (confirmVal !== 'APAGAR') {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true);
        $('#btnCancelarLimparLiga').prop('disabled', true);

        $.ajax({
            url: '/ligas/apagar_times_liga.php',
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'execute',
                ligaId: <?php echo (int)$idLiga; ?>,
                confirm_text: 'APAGAR',
                csrf_token: csrfTokenExclusao
            }
        }).done(function(res) {
            if (!res || !res.success) {
                alert((res && res.error) || 'Não foi possível executar a limpeza.');
                $btn.prop('disabled', false);
                $('#btnCancelarLimparLiga').prop('disabled', false);
                return;
            }

            var rep = '';
            rep += '<div class="league-purge-report-box">';
            rep += '<strong>Limpeza concluída na liga ' + escLigaHtml(res.liga_nome) + ':</strong><br>';
            rep += '• Clubes apagados: <strong>' + res.clubes_apagados_count + '</strong> (bloqueados: ' + res.clubes_bloqueados_count + ', erros: ' + res.clubes_erro_count + ')<br>';
            rep += '• Jogadores exclusivos apagados: <strong>' + res.jogadores_apagados_count + '</strong> (preservados: ' + res.jogadores_preservados_count + ')<br>';
            rep += '• Técnicos exclusivos apagados: <strong>' + res.tecnicos_apagados_count + '</strong> (preservados: ' + res.tecnicos_preservados_count + ')';
            rep += '</div>';

            if (res.erros_detalhes && res.erros_detalhes.length > 0) {
                rep += '<div class="league-purge-section-title">Detalhes de erros</div>';
                rep += '<div class="league-purge-list">';
                res.erros_detalhes.forEach(function(err) {
                    rep += '<div class="league-purge-item blocked"><span class="league-purge-item-meta" style="text-align:left;">' + escLigaHtml(err) + '</span></div>';
                });
                rep += '</div>';
            }

            $('#limparLigaBody').html(rep);
            $('#btnExecutarLimparLiga').hide();
            $('#btnCancelarLimparLiga').hide().prop('disabled', false);
            $('#btnFecharAtualizarLimparLiga').show();
        }).fail(function(xhr) {
            var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Erro de conexão durante a limpeza.';
            alert(msg);
            $btn.prop('disabled', false);
            $('#btnCancelarLimparLiga').prop('disabled', false);
        });
    });
    <?php endif; ?>

    var $tbodyTabela = $('#tabelaElenco tbody');
    $tbodyTabela.children('tr').each(function(idx) {
        $(this).attr('data-orig-idx', idx);
    });

    var currentSortKey = null;
    var currentSortDir = null;

    function ordenarTabelaLiga(sortKey, dir) {
        var $headers = $('#tabelaElenco thead th.sortable-col');
        var rows = $tbodyTabela.children('tr').get();

        if (!sortKey) {
            rows.sort(function(a, b) {
                return parseInt(a.getAttribute('data-orig-idx'), 10) - parseInt(b.getAttribute('data-orig-idx'), 10);
            });
            $tbodyTabela.append(rows);

            $headers.removeClass('sort-asc sort-desc').attr('aria-sort', 'none');
            $headers.find('.sort-icon').text('unfold_more');

            currentSortKey = null;
            currentSortDir = null;
            $('#mobileSortCol').val('');
            $('#mobileSortDir').prop('disabled', true).attr('title', 'Alternar ordem crescente/decrescente');
            $('#mobileSortDir .material-symbols-outlined').text('unfold_more');
            return;
        }

        var $targetTh = $headers.filter('[data-sort-key="' + sortKey + '"]');
        if (!$targetTh.length) {
            return;
        }

        var colIndex = $targetTh.index();
        var sortType = $targetTh.data('sort-type') || 'number';
        var multiplier = (dir === 'asc') ? 1 : -1;

        rows.sort(function(a, b) {
            var cmp = 0;
            if (sortType === 'text') {
                var txtA = $(a).find('.nomeEditavel').text().trim();
                var txtB = $(b).find('.nomeEditavel').text().trim();
                cmp = txtA.localeCompare(txtB, 'pt-BR', { sensitivity: 'base', numeric: true });
            } else {
                var cellA = a.cells[colIndex];
                var cellB = b.cells[colIndex];
                var valA = cellA ? parseFloat(cellA.getAttribute('data-sort-value')) : NaN;
                var valB = cellB ? parseFloat(cellB.getAttribute('data-sort-value')) : NaN;
                if (isNaN(valA)) valA = -Infinity;
                if (isNaN(valB)) valB = -Infinity;
                cmp = valA - valB;
            }

            if (cmp !== 0) {
                return cmp * multiplier;
            }
            return parseInt(a.getAttribute('data-orig-idx'), 10) - parseInt(b.getAttribute('data-orig-idx'), 10);
        });

        $tbodyTabela.append(rows);

        $headers.removeClass('sort-asc sort-desc').attr('aria-sort', 'none');
        $headers.find('.sort-icon').text('unfold_more');

        $targetTh.addClass(dir === 'asc' ? 'sort-asc' : 'sort-desc')
            .attr('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
        $targetTh.find('.sort-icon').text(dir === 'asc' ? 'arrow_upward' : 'arrow_downward');

        currentSortKey = sortKey;
        currentSortDir = dir;

        $('#mobileSortCol').val(sortKey);
        $('#mobileSortDir')
            .prop('disabled', false)
            .attr('title', dir === 'asc' ? 'Ordem crescente (clique para decrescente)' : 'Ordem decrescente (clique para crescente)');
        $('#mobileSortDir .material-symbols-outlined').text(dir === 'asc' ? 'arrow_upward' : 'arrow_downward');
    }

    $('#tabelaElenco thead').on('click', 'th.sortable-col', function() {
        var key = $(this).data('sort-key');
        var defaultDir = $(this).data('sort-default') || 'desc';
        var nextDir = (currentSortKey === key)
            ? (currentSortDir === 'asc' ? 'desc' : 'asc')
            : defaultDir;
        ordenarTabelaLiga(key, nextDir);
    });

    $('#tabelaElenco thead').on('keydown', 'th.sortable-col', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    $('#mobileSortCol').on('change', function() {
        var key = $(this).val();
        if (!key) {
            ordenarTabelaLiga(null, null);
            return;
        }
        var defaultDir = $('#tabelaElenco thead th.sortable-col[data-sort-key="' + key + '"]').data('sort-default') || 'desc';
        ordenarTabelaLiga(key, defaultDir);
    });

    $('#mobileSortDir').on('click', function() {
        if (!currentSortKey) {
            return;
        }
        var nextDir = (currentSortDir === 'asc') ? 'desc' : 'asc';
        ordenarTabelaLiga(currentSortKey, nextDir);
    });

});
</script>

<?php


include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
