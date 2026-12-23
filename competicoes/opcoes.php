<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
?>
<!DOCTYPE html>

<?php
$idCompeticao = $_GET['id'];

require_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true){
	
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");

$database = new Database();
$db = $database->getConnection();

$competicao = new Competicao_clube($db);

$info = $competicao->readInfo($idCompeticao);
$nome_competicao = $info['nome'];
$ano_competicao = $info['ano'];
$sede_competicao = $info['sede'];
$federacao_competicao = $info['federacao'];
$logo_competicao = $info['logo'];

$options = $competicao->getOptions($idCompeticao);

require_once $_SERVER['DOCUMENT_ROOT'] . "/competicoes/calendario_helper.php";
require_once $_SERVER['DOCUMENT_ROOT'] . "/competicoes/formato_helper.php";
$datasRodadasCfg = normalizarDatasRodadas(isset($options['datas_rodadas']) ? $options['datas_rodadas'] : null);
$modoCalendarioAtual = $datasRodadasCfg['modo'];
$configFormato = normalizarConfigFormato(isset($options['config_formato']) ? $options['config_formato'] : null, isset($options['tipocompeticao']) ? intval($options['tipocompeticao']) : 0, $ano_competicao);

$totalJogosGerados = 0;
$totalJogosSimulados = 0;
try {
    $stmtJogosStats = $db->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 1 OR timeA_gols IS NOT NULL OR timeB_gols IS NOT NULL THEN 1 ELSE 0 END) AS simulados FROM jogos_clube WHERE competicao_id = :id AND simulador_interno = 1");
    $stmtJogosStats->bindValue(':id', intval($idCompeticao), PDO::PARAM_INT);
    $stmtJogosStats->execute();
    $rowStats = $stmtJogosStats->fetch(PDO::FETCH_ASSOC);
    if ($rowStats) {
        $totalJogosGerados = intval($rowStats['total'] ?? 0);
        $totalJogosSimulados = intval($rowStats['simulados'] ?? 0);
    }
} catch (\Throwable $e) {}
$totalJogosPendentes = max(0, $totalJogosGerados - $totalJogosSimulados);

// Obter dados adicionais do MariaDB
$stmtTodosArb = $db->prepare("SELECT a.id, a.nomeArbitro, a.pais, a.nivel, p.federacao, p.nome as nomePais, p.sigla as siglaPais FROM arbitros a LEFT JOIN paises p ON a.pais = p.id ORDER BY a.nomeArbitro");
$stmtTodosArb->execute();
$todosArbitros = $stmtTodosArb->fetchAll(PDO::FETCH_ASSOC);

$stmtTodosPaises = $db->prepare("SELECT id, nome FROM paises ORDER BY nome");
$stmtTodosPaises->execute();
$todosPaises = $stmtTodosPaises->fetchAll(PDO::FETCH_ASSOC);

$stmtTodasFeds = $db->prepare("SELECT id, nome FROM federacoes ORDER BY nome");
$stmtTodasFeds->execute();
$todasFederacoes = $stmtTodasFeds->fetchAll(PDO::FETCH_ASSOC);

$stmtTodosCampeonatos = $db->prepare("SELECT id, nome, coeficiente FROM campeonatos ORDER BY nome");
$stmtTodosCampeonatos->execute();
$todosCampeonatos = $stmtTodosCampeonatos->fetchAll(PDO::FETCH_ASSOC);

// Determinar o ID da sede física se houver
$sede_id = 0;
if ($sede_competicao != "flag.png" && !empty($sede_competicao)) {
    $stmtSede = $db->prepare("SELECT id FROM paises WHERE bandeira = :ban LIMIT 1");
    $stmtSede->bindParam(':ban', $sede_competicao);
    $stmtSede->execute();
    $sedeRow = $stmtSede->fetch(PDO::FETCH_ASSOC);
    if ($sedeRow) {
        $sede_id = (int)$sedeRow['id'];
    }
}

// Buscar estádios (filtrar por sede se houver)
if ($sede_id > 0) {
    $stmtTodosEst = $db->prepare("SELECT id, Nome FROM estadio WHERE Pais = :pais ORDER BY Nome");
    $stmtTodosEst->bindParam(':pais', $sede_id, PDO::PARAM_INT);
} else {
    $stmtTodosEst = $db->prepare("SELECT id, Nome FROM estadio ORDER BY Nome");
}
$stmtTodosEst->execute();
$todosEstadios = $stmtTodosEst->fetchAll(PDO::FETCH_ASSOC);

// Buscar árbitros e estádios selecionados no SQLite
require_once $_SERVER['DOCUMENT_ROOT'] . "/config/sqliteDatabase.php";
$sqliteDb = new SQLiteDatabase();
$sqliteDb->fileName = $_SERVER['DOCUMENT_ROOT'] . "/competicoes/databases/" . $idCompeticao . "-database.db3";
$sdb = $sqliteDb->getConnection();

$selectedArbitros = [];
$selectedEstadios = [];

// Valores padrão do Hexacolor
$hexa_balizamento = 0;
$hexa_var = 1;
$hexa_subs = 3;
$hexa_paradas = 3;
$hexa_sub_extra = 1;
$hexa_limitar_lesoes = 0;
$hexa_tempo_limite = 180;
$hexa_cor1 = '#ffffff';
$hexa_cor2 = '#000000';
$hexa_cor3 = '#000000';

$hexa_gols = 10;
$hexa_faltas = 10;
$hexa_impedimentos = 5;
$hexa_cartoes = 5;
$hexa_estilo = 3;
$hexa_bandeiras = 1;

if ($sdb) {
    try {
        $sqliteDb->prepareTables();
        $selectedArbitros = array_column($sdb->query("SELECT ID FROM trioarbitragem")->fetchAll(PDO::FETCH_ASSOC), 'ID');
    } catch(Exception $e) {}
    try {
        $selectedEstadios = array_column($sdb->query("SELECT ID FROM estadio")->fetchAll(PDO::FETCH_ASSOC), 'ID');
    } catch(Exception $e) {}
    
    // Carregar tabela opcoes do Hexacolor
    try {
        $stmtHexaOp = $sdb->query("SELECT parametro, valor, valorLong FROM opcoes");
        if ($stmtHexaOp) {
            $rowsHexaOp = $stmtHexaOp->fetchAll(PDO::FETCH_ASSOC);
            $opMap = [];
            foreach ($rowsHexaOp as $r) {
                $opMap[$r['parametro']] = $r['valor'];
            }
            if (isset($opMap['balizamento'])) $hexa_balizamento = intval($opMap['balizamento']);
            if (isset($opMap['VAR'])) $hexa_var = intval($opMap['VAR']);
            if (isset($opMap['substituicoes'])) $hexa_subs = intval($opMap['substituicoes']);
            if (isset($opMap['paradas'])) $hexa_paradas = intval($opMap['paradas']);
            if (isset($opMap['subExtraProrrogacao'])) $hexa_sub_extra = intval($opMap['subExtraProrrogacao']);
            if (isset($opMap['limitarLesoes'])) $hexa_limitar_lesoes = intval($opMap['limitarLesoes']);
            if (isset($opMap['tempoLimite'])) $hexa_tempo_limite = intval($opMap['tempoLimite']);
            
            // Cores (ARGB decimal para hex)
            if (isset($opMap['partidaCor1'])) {
                $val = intval($opMap['partidaCor1']);
                $hexa_cor1 = sprintf('#%06X', $val & 0xFFFFFF);
            }
            if (isset($opMap['partidaCor2'])) {
                $val = intval($opMap['partidaCor2']);
                $hexa_cor2 = sprintf('#%06X', $val & 0xFFFFFF);
            }
            if (isset($opMap['partidaCor3'])) {
                $val = intval($opMap['partidaCor3']);
                $hexa_cor3 = sprintf('#%06X', $val & 0xFFFFFF);
            }
        }
    } catch(Exception $e) {}

    // Carregar tabela parametros e paispadrao do Hexacolor
    try {
        $stmtHexaParam = $sdb->query("SELECT * FROM parametros WHERE padrao = 1 LIMIT 1");
        if ($stmtHexaParam) {
            $rowParam = $stmtHexaParam->fetch(PDO::FETCH_ASSOC);
            if ($rowParam) {
                $hexa_gols = intval($rowParam['Gols']);
                $hexa_faltas = intval($rowParam['Faltas']);
                $hexa_impedimentos = intval($rowParam['Impedimentos']);
                $hexa_cartoes = intval($rowParam['Cartoes']);
                if (isset($rowParam['Chao'])) {
                    $chaoVal = floatval($rowParam['Chao']);
                    $calcEstilo = round((1.6 - $chaoVal) / 0.2);
                    if ($calcEstilo >= 1 && $calcEstilo <= 5) {
                        $hexa_estilo = (int)$calcEstilo;
                    }
                }
            }
        }
        $stmtHexaPais = $sdb->query("SELECT ExibirBandeiras FROM paispadrao LIMIT 1");
        if ($stmtHexaPais) {
            $rowPais = $stmtHexaPais->fetch(PDO::FETCH_ASSOC);
            if ($rowPais && isset($rowPais['ExibirBandeiras'])) {
                $hexa_bandeiras = intval($rowPais['ExibirBandeiras']);
            }
        }
    } catch(Exception $e) {}
}

// Carregar perfis do usuário no MySQL para preenchimento rápido opcional
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/parametros.php");
$parametroObj = new Parametro($db);
$stmtUserProfiles = $parametroObj->readAll(0, 100, $_SESSION['user_id']);
$userProfiles = $stmtUserProfiles ? $stmtUserProfiles->fetchAll(PDO::FETCH_ASSOC) : [];

$page_title = "Opções - " . $nome_competicao . " " . $ano_competicao;
$page_header = "Opções - " . $nome_competicao . " " . $ano_competicao;

$css_filename = "home_redesign";
$aux_css = 'opcoes_redesign';
$css_login = 'login';
$css_versao = date('h:i:s');
require_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

?>
<main class="propostas-container">
    <div id='errorbox'></div>
    <div class="propostas-card">
        <h2 class="propostas-title"><?php echo $page_title; ?></h2>
<?php if (empty($selectedArbitros)): ?>
        <div class="alert alert-warning" style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.4); border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; color: #92400e; display: flex; align-items: center; gap: 12px;">
            <span class="material-symbols-outlined" style="font-size: 1.8rem; color: #d97706; flex-shrink: 0;">warning</span>
            <div>
                <strong style="display: block; font-size: 0.95rem; margin-bottom: 2px;">Nenhum árbitro selecionado para a competição!</strong>
                <span>É obrigatório cadastrar pelo menos um trio de arbitragem para que as partidas possam ser simuladas pelo motor Hexacolor. Role até a seção <strong>Arbitragem da Competição</strong> abaixo para selecionar os árbitros.</span>
            </div>
        </div>
<?php endif; ?>
        <div id='inscricao'>
	<!-- Configurações Gerais -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">settings</span>
			Configurações Gerais
		</h3>
		
		<label for='input_numerotimes'>Número de times</label>
		<input type='number' min='2' max='128' name='input_numerotimes' id='input_numerotimes' value='<?php echo $options['numero_times']?>'/>
		
		<label for='input_datalimite'>Limite para envio de fichas</label>
		<input type='date' name='input_datalimite' id='input_datalimite' value='<?php echo $options['limite_fichas']?>'/>
		<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Deixe em branco caso não queira estipular data limite para o envio de fichas.</small>
		
		<label for='input_sorteio' style="margin-top: 15px;">Sorteio</label>
		<select name='input_sorteio' id='input_sorteio'>
			<option value='0' <?php echo ($options['sorteio']==0?"selected":"")?>>Automático (Distribuir times reais)</option>
			<option value='2' <?php echo ($options['sorteio']==2?"selected":"")?>>Intermediário (Gerar grade com slots / placeholders)</option>
			<option value='1' <?php echo ($options['sorteio']==1?"selected":"")?>>Totalmente Manual (Criar jogos um a um)</option>
		</select>
		
		<label style="margin-top: 15px;">Tipo de Participantes</label>
		<div class="tipo-times-container">
			<label class="radio-card-tipo <?php echo ($options['tipo_times'] == 0 ? 'active' : ''); ?>" for="tipo_times_clubes">
				<input type="radio" name="input_tipotimes" id="tipo_times_clubes" value="0" <?php echo ($options['tipo_times'] == 0 ? 'checked' : ''); ?>>
				<div class="radio-card-content">
					<span class="material-symbols-outlined">shield</span>
					<div class="radio-card-texts">
						<strong>Clubes</strong>
						<small>Competição entre clubes padrão</small>
					</div>
				</div>
			</label>
			<label class="radio-card-tipo <?php echo ($options['tipo_times'] == 1 ? 'active' : ''); ?>" for="tipo_times_selecoes">
				<input type="radio" name="input_tipotimes" id="tipo_times_selecoes" value="1" <?php echo ($options['tipo_times'] == 1 ? 'checked' : ''); ?>>
				<div class="radio-card-content">
					<span class="material-symbols-outlined">public</span>
					<div class="radio-card-texts">
						<strong>Seleções Nacionais</strong>
						<small>Jogos pontuam no Ranking Oficial</small>
					</div>
				</div>
			</label>
		</div>

		<!-- Opção de Campeonato Ranking (visível se Seleções) -->
		<div id="secao_ranking_selecoes" style="<?php echo ($options['tipo_times'] == 1 ? '' : 'display:none;'); ?> background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 8px; padding: 14px; margin-top: 14px;">
			<label for="input_campeonato_ranking" style="margin-top: 0; color: #0284c7;">
				<span class="material-symbols-outlined" style="vertical-align: middle; font-size: 1.1rem; margin-right: 4px;">leaderboard</span>
				Campeonato do Ranking (Cálculo de Pontos)
			</label>
			<select name="input_campeonato_ranking" id="input_campeonato_ranking">
				<?php 
				$selectedCamp = isset($options['campeonato_ranking']) ? intval($options['campeonato_ranking']) : 10;
				foreach ($todosCampeonatos as $camp): 
				?>
					<option value="<?php echo $camp['id']; ?>" <?php echo ($camp['id'] == $selectedCamp ? 'selected' : ''); ?>>
						<?php echo htmlspecialchars($camp['nome']) . " (Peso: " . $camp['coeficiente'] . ")"; ?>
					</option>
				<?php endforeach; ?>
			</select>
			<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 6px;">
				Os jogos finalizados desta competição serão inseridos no Ranking de Seleções usando o coeficiente deste campeonato.
			</small>
		</div>

		<label for='input_tipocompeticao' style="margin-top: 15px;">Tipo de competição</label>
		<select name='input_tipocompeticao' id='input_tipocompeticao'>
			<option value='0' <?php echo ($options['tipocompeticao']==0?"selected":"")?>>Misto (Grupos + Mata-mata)</option>
			<option value='1' <?php echo ($options['tipocompeticao']==1?"selected":"")?>>Mata-mata</option>
			<option value='2' <?php echo ($options['tipocompeticao']==2?"selected":"")?>>Pontos Corridos</option>
			<option value='3' <?php echo ($options['tipocompeticao']==3?"selected":"")?>>Conferências + Playoffs (Estilo EUA)</option>
			<option value='4' <?php echo ($options['tipocompeticao']==4?"selected":"")?>>Pontos Corridos com Split (Título / Rebaixamento)</option>
		</select>

		<!-- Configurações específicas para Torneio Misto (Fase de Grupos + Mata-Mata) -->
		<div id="secao_misto" style="<?php echo ($options['tipocompeticao']==0 ? '' : 'display:none;'); ?> background: rgba(2, 132, 199, 0.04); border: 1px dashed rgba(2, 132, 199, 0.25); border-radius: 8px; padding: 15px; margin-top: 15px;">
			<div style="display: flex; gap: 15px; flex-wrap: wrap;">
				<div style="flex: 1; min-width: 140px;">
					<label for='input_numgrupos' style="margin-top:0;">Número de grupos</label>
					<input type='number' min='1' max='16' name='input_numgrupos' id='input_numgrupos' value='<?php echo (isset($options['num_grupos']) && intval($options['num_grupos']) > 0) ? intval($options['num_grupos']) : 4; ?>'/>
				</div>
				<div style="flex: 1; min-width: 140px;">
					<label for='input_timesporgrupo' style="margin-top:0;">Times por grupo</label>
					<input type='number' min='2' max='16' name='input_timesporgrupo' id='input_timesporgrupo' value='<?php echo (isset($options['times_por_grupo']) && intval($options['times_por_grupo']) > 0) ? intval($options['times_por_grupo']) : 4; ?>'/>
				</div>
			</div>
			<small id="aviso_capacidade_grupos" style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 6px;">Capacidade dos grupos: <strong id="val_capacidade_grupos">16</strong> times.</small>

			<div class="form-grid-3" style="margin-top: 14px;">
				<div class="form-field-aligned">
					<label for='input_preliminar_formato'>Fase Preliminar (Se houver excedente)</label>
					<select name='input_preliminar_formato' id='input_preliminar_formato'>
						<option value='0' <?php echo (!isset($options['tipo_preliminar']) || $options['tipo_preliminar']==0) ? "selected" : ""; ?>>Apenas Ida (Jogo Único)</option>
						<option value='1' <?php echo (isset($options['tipo_preliminar']) && $options['tipo_preliminar']==1) ? "selected" : ""; ?>>Ida e Volta</option>
					</select>
				</div>
				<div class="form-field-aligned">
					<label for='input_turnosgrupos'>Jogos da Fase de Grupos</label>
					<select name='input_turnosgrupos' id='input_turnosgrupos'>
						<option value='0' <?php echo (isset($options['turnos_pontos_corridos']) && intval($options['turnos_pontos_corridos']) == 1) ? "selected" : ""; ?>>Apenas Ida (1 Turno)</option>
						<option value='1' <?php echo (!isset($options['turnos_pontos_corridos']) || intval($options['turnos_pontos_corridos']) >= 2) ? "selected" : ""; ?>>Ida e Volta (2 Turnos)</option>
					</select>
				</div>
				<div class="form-field-aligned">
					<label for='input_matamata_formato_misto'>Jogos do Mata-Mata (Pós-Grupos)</label>
					<select name='input_matamata_formato_misto' id='input_matamata_formato_misto'>
						<option value='0' <?php echo (!isset($options['tipo_preliminar']) || $options['tipo_preliminar']==0) ? "selected" : ""; ?>>Apenas Ida (Jogo Único)</option>
						<option value='1' <?php echo (isset($options['tipo_preliminar']) && $options['tipo_preliminar']==1) ? "selected" : ""; ?>>Ida e Volta</option>
					</select>
				</div>
			</div>

			<label class="checkbox-label" for='input_finalunica' style="margin-top: 12px;">
				<input type='checkbox' name='input_finalunica' id='input_finalunica' <?php echo ($options['finalunica']?"checked":"")?> />
				Final em jogo único
			</label>
		</div>

		<!-- Configurações específicas para Torneio Mata-Mata -->
		<div id="secao_matamata" style="<?php echo ($options['tipocompeticao']==1 ? '' : 'display:none;'); ?> background: rgba(2, 132, 199, 0.04); border: 1px dashed rgba(2, 132, 199, 0.25); border-radius: 8px; padding: 15px; margin-top: 15px;">
			<label for='input_matamata_formato' style="margin-top:0;">Formato dos Confrontos</label>
			<select name='input_matamata_formato' id='input_matamata_formato'>
				<option value='0' <?php echo (!isset($options['tipo_preliminar']) || $options['tipo_preliminar']==0) ? "selected" : ""; ?>>Apenas Ida (Jogo Único)</option>
				<option value='1' <?php echo (isset($options['tipo_preliminar']) && $options['tipo_preliminar']==1) ? "selected" : ""; ?>>Ida e Volta</option>
			</select>

			<label class="checkbox-label" for='input_finalunica_matamata' style="margin-top: 12px;">
				<input type='checkbox' name='input_finalunica_matamata' id='input_finalunica_matamata' <?php echo ($options['finalunica']?"checked":"")?> />
				Final em jogo único
			</label>
		</div>

		<!-- Configurações específicas para Pontos Corridos -->
		<div id="secao_pontoscorridos" style="<?php echo ($options['tipocompeticao']==2 ? '' : 'display:none;'); ?> background: rgba(2, 132, 199, 0.04); border: 1px dashed rgba(2, 132, 199, 0.25); border-radius: 8px; padding: 15px; margin-top: 15px;">
			<label for='input_turnospontoscorridos' style="margin-top:0;">Número de turnos</label>
			<select name='input_turnospontoscorridos' id='input_turnospontoscorridos'>
				<option value='1' <?php echo (isset($options['turnos_pontos_corridos']) && $options['turnos_pontos_corridos']==1) ? "selected" : ""; ?>>1 Turno (Apenas Ida)</option>
				<option value='2' <?php echo (!isset($options['turnos_pontos_corridos']) || $options['turnos_pontos_corridos']==2) ? "selected" : ""; ?>>2 Turnos (Ida e Volta)</option>
				<option value='3' <?php echo (isset($options['turnos_pontos_corridos']) && $options['turnos_pontos_corridos']==3) ? "selected" : ""; ?>>3 Turnos</option>
				<option value='4' <?php echo (isset($options['turnos_pontos_corridos']) && $options['turnos_pontos_corridos']==4) ? "selected" : ""; ?>>4 Turnos</option>
			</select>
		</div>

		<!-- Configurações específicas para Conferências + Playoffs -->
		<div id="secao_conferencias" style="<?php echo ($options['tipocompeticao']==3 ? '' : 'display:none;'); ?> background: rgba(2, 132, 199, 0.04); border: 1px dashed rgba(2, 132, 199, 0.25); border-radius: 8px; padding: 15px; margin-top: 15px;">
			<small id="aviso_conferencias" style="color: #64748b; font-size: 0.84rem; display: block; margin-bottom: 12px;"></small>

			<div style="display: flex; gap: 15px; flex-wrap: wrap;">
				<div style="flex: 1; min-width: 220px;">
					<label for='input_conf1_nome' style="margin-top:0;">Nome da Conferência 1</label>
					<input type='text' id='input_conf1_nome' maxlength='60' value='<?php echo htmlspecialchars($configFormato['conferencias']['1']['nome']); ?>'/>
					<div style="display: flex; gap: 10px; margin-top: 8px;">
						<div style="flex:1;">
							<label for='input_conf1_divA' style="margin-top:0; font-size:0.8rem;">Divisão A</label>
							<input type='text' id='input_conf1_divA' maxlength='45' value='<?php echo htmlspecialchars($configFormato['conferencias']['1']['divisoes']['A']); ?>'/>
						</div>
						<div style="flex:1;">
							<label for='input_conf1_divB' style="margin-top:0; font-size:0.8rem;">Divisão B</label>
							<input type='text' id='input_conf1_divB' maxlength='45' value='<?php echo htmlspecialchars($configFormato['conferencias']['1']['divisoes']['B']); ?>'/>
						</div>
					</div>
				</div>
				<div style="flex: 1; min-width: 220px;">
					<label for='input_conf2_nome' style="margin-top:0;">Nome da Conferência 2</label>
					<input type='text' id='input_conf2_nome' maxlength='60' value='<?php echo htmlspecialchars($configFormato['conferencias']['2']['nome']); ?>'/>
					<div style="display: flex; gap: 10px; margin-top: 8px;">
						<div style="flex:1;">
							<label for='input_conf2_divC' style="margin-top:0; font-size:0.8rem;">Divisão C</label>
							<input type='text' id='input_conf2_divC' maxlength='45' value='<?php echo htmlspecialchars($configFormato['conferencias']['2']['divisoes']['C']); ?>'/>
						</div>
						<div style="flex:1;">
							<label for='input_conf2_divD' style="margin-top:0; font-size:0.8rem;">Divisão D</label>
							<input type='text' id='input_conf2_divD' maxlength='45' value='<?php echo htmlspecialchars($configFormato['conferencias']['2']['divisoes']['D']); ?>'/>
						</div>
					</div>
				</div>
			</div>

			<div style="display: flex; gap: 15px; flex-wrap: wrap; margin-top: 14px;">
				<div style="flex: 1; min-width: 220px;">
					<label for='input_conf_cruzamento' style="margin-top:0;">Cruzamento Interconferência (1x por temporada)</label>
					<select id='input_conf_cruzamento'>
						<option value='padrao' <?php echo ($configFormato['cruzamento_interconf']==='padrao' ? 'selected' : ''); ?>>Padrão (Divisão A × C e Divisão B × D)</option>
						<option value='alternado' <?php echo ($configFormato['cruzamento_interconf']==='alternado' ? 'selected' : ''); ?>>Alternado (Divisão A × D e Divisão B × C)</option>
					</select>
					<small style="color: #64748b; font-size: 0.78rem; display: block; margin-top: 4px;">Alterne entre Padrão e Alternado de um ano para o outro.</small>
				</div>
				<div style="flex: 1; min-width: 220px;">
					<label for='input_conf_final_mando' style="margin-top:0;">Mando de Campo da Grande Final (Jogo Único)</label>
					<select id='input_conf_final_mando'>
						<option value='neutro' <?php echo ($configFormato['final_mando']==='neutro' ? 'selected' : ''); ?>>Campo Neutro (Estádio sorteado / Capacidade da Final)</option>
						<option value='melhor_seed' <?php echo ($configFormato['final_mando']==='melhor_seed' ? 'selected' : ''); ?>>Casa do Melhor Seed (Melhor campanha geral)</option>
					</select>
					<small style="color: #64748b; font-size: 0.78rem; display: block; margin-top: 4px;">Nas Semifinais e Finais de Conferência, o melhor seed sempre joga em casa.</small>
				</div>
			</div>

			<label class="checkbox-label" for='input_conf_avanco_auto' style="margin-top: 12px;">
				<input type='checkbox' id='input_conf_avanco_auto' <?php echo (!empty($configFormato['avanco_automatico']) ? 'checked' : ''); ?> />
				Gerar Playoffs e avançar fases automaticamente ao término no tempo real (botão manual também disponível)
			</label>
		</div>

		<!-- Configurações específicas para Pontos Corridos com Split -->
		<div id="secao_split" style="<?php echo ($options['tipocompeticao']==4 ? '' : 'display:none;'); ?> background: rgba(2, 132, 199, 0.04); border: 1px dashed rgba(2, 132, 199, 0.25); border-radius: 8px; padding: 15px; margin-top: 15px;">
			<small id="aviso_split" style="color: #64748b; font-size: 0.84rem; display: block; margin-bottom: 12px;"></small>

			<label for='input_split_turnos' style="margin-top:0;">Turnos da 2ª Fase (Pós-Split)</label>
			<select id='input_split_turnos'>
				<option value='1' <?php echo ($configFormato['turnos_pos_split']==1 ? 'selected' : ''); ?>>1 Turno (Returno dividido com inversão de mandos)</option>
				<option value='2' <?php echo ($configFormato['turnos_pos_split']==2 ? 'selected' : ''); ?>>2 Turnos (Ida e Volta dentro de cada metade)</option>
			</select>
			<small style="color: #64748b; font-size: 0.78rem; display: block; margin-top: 4px;">A 1ª Fase é disputada em turno único (todos contra todos) e os pontos acumulam na 2ª Fase.</small>

			<label class="checkbox-label" for='input_split_avanco_auto' style="margin-top: 12px;">
				<input type='checkbox' id='input_split_avanco_auto' <?php echo (!empty($configFormato['avanco_automatico']) ? 'checked' : ''); ?> />
				Gerar 2ª Fase (Split) automaticamente ao término do 1º turno no tempo real (botão manual também disponível)
			</label>
		</div>

		<label class="checkbox-label" for='input_subirjogoslive' style="margin-top: 15px;">
			<input type='checkbox' name='input_subirjogoslive' id='input_subirjogoslive' <?php echo ($options['subir_live']?"checked":"")?> />
			Subir jogos no Live?
		</label>
	</div>

	<!-- Regras de Desempate -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">sports_soccer</span>
			Regras de Desempate
		</h3>
		
		<?php
		$desempate_grupos = isset($options['desempate_grupos']) ? $options['desempate_grupos'] : 'SG,GP,VI,CD';
		$criterios_selecionados = explode(',', $desempate_grupos);
		while (count($criterios_selecionados) < 4) {
			$criterios_selecionados[] = 'SG';
		}
		$pontos_vitoria_val = (isset($options['pontos_vitoria']) && $options['pontos_vitoria'] !== '' && $options['pontos_vitoria'] !== null) ? intval($options['pontos_vitoria']) : 3;
		$pontos_empate_val = (isset($options['pontos_empate']) && $options['pontos_empate'] !== '' && $options['pontos_empate'] !== null) ? intval($options['pontos_empate']) : 1;
		?>
		<div id="secao_desempate_grupos" style="<?php echo ($options['tipocompeticao'] == 1 ? 'display:none;' : ''); ?>">
			<div style="display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 18px;">
				<div style="flex: 1; min-width: 160px;">
					<label for='input_pontos_vitoria' style="margin-top:0;">Pontos por Vitória</label>
					<input type='number' min='0' max='20' name='input_pontos_vitoria' id='input_pontos_vitoria' value='<?php echo $pontos_vitoria_val; ?>'/>
				</div>
				<div style="flex: 1; min-width: 160px;">
					<label for='input_pontos_empate' style="margin-top:0;">Pontos por Empate</label>
					<input type='number' min='0' max='20' name='input_pontos_empate' id='input_pontos_empate' value='<?php echo $pontos_empate_val; ?>'/>
				</div>
			</div>
			<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: -12px; margin-bottom: 16px;">Padrão: 3 pontos por vitória e 1 ponto por empate. Aplica-se à classificação, aproveitamento e confronto direto.</small>

			<label>Critérios de Desempate (Fase de Grupos) - Ordem de Prioridade</label>
			<div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
				<div style="flex: 1; min-width: 150px;">
					<span style="color: #38bdf8; font-size: 0.85rem; display: block; margin-bottom: 5px; text-shadow: none;">1º Critério</span>
					<select id="desempate_grupo_1" style="width: 100% !important;">
						<option value="SG" <?php echo $criterios_selecionados[0] == 'SG' ? 'selected' : ''; ?>>Saldo de Gols</option>
						<option value="GP" <?php echo $criterios_selecionados[0] == 'GP' ? 'selected' : ''; ?>>Gols Pró</option>
						<option value="VI" <?php echo $criterios_selecionados[0] == 'VI' ? 'selected' : ''; ?>>Vitórias</option>
						<option value="CD" <?php echo $criterios_selecionados[0] == 'CD' ? 'selected' : ''; ?>>Confronto Direto</option>
					</select>
				</div>
				<div style="flex: 1; min-width: 150px;">
					<span style="color: #38bdf8; font-size: 0.85rem; display: block; margin-bottom: 5px; text-shadow: none;">2º Critério</span>
					<select id="desempate_grupo_2" style="width: 100% !important;">
						<option value="SG" <?php echo $criterios_selecionados[1] == 'SG' ? 'selected' : ''; ?>>Saldo de Gols</option>
						<option value="GP" <?php echo $criterios_selecionados[1] == 'GP' ? 'selected' : ''; ?>>Gols Pró</option>
						<option value="VI" <?php echo $criterios_selecionados[1] == 'VI' ? 'selected' : ''; ?>>Vitórias</option>
						<option value="CD" <?php echo $criterios_selecionados[1] == 'CD' ? 'selected' : ''; ?>>Confronto Direto</option>
					</select>
				</div>
				<div style="flex: 1; min-width: 150px;">
					<span style="color: #38bdf8; font-size: 0.85rem; display: block; margin-bottom: 5px; text-shadow: none;">3º Critério</span>
					<select id="desempate_grupo_3" style="width: 100% !important;">
						<option value="SG" <?php echo $criterios_selecionados[2] == 'SG' ? 'selected' : ''; ?>>Saldo de Gols</option>
						<option value="GP" <?php echo $criterios_selecionados[2] == 'GP' ? 'selected' : ''; ?>>Gols Pró</option>
						<option value="VI" <?php echo $criterios_selecionados[2] == 'VI' ? 'selected' : ''; ?>>Vitórias</option>
						<option value="CD" <?php echo $criterios_selecionados[2] == 'CD' ? 'selected' : ''; ?>>Confronto Direto</option>
					</select>
				</div>
				<div style="flex: 1; min-width: 150px;">
					<span style="color: #38bdf8; font-size: 0.85rem; display: block; margin-bottom: 5px; text-shadow: none;">4º Critério</span>
					<select id="desempate_grupo_4" style="width: 100% !important;">
						<option value="SG" <?php echo $criterios_selecionados[3] == 'SG' ? 'selected' : ''; ?>>Saldo de Gols</option>
						<option value="GP" <?php echo $criterios_selecionados[3] == 'GP' ? 'selected' : ''; ?>>Gols Pró</option>
						<option value="VI" <?php echo $criterios_selecionados[3] == 'VI' ? 'selected' : ''; ?>>Vitórias</option>
						<option value="CD" <?php echo $criterios_selecionados[3] == 'CD' ? 'selected' : ''; ?>>Confronto Direto</option>
					</select>
				</div>
			</div>
		</div>

		<div id="secao_desempate_matamata" style="<?php echo (in_array((int)$options['tipocompeticao'], [2, 4], true) ? 'display:none;' : ''); ?>">
			<label for='input_criteriosdesempate'>Critérios de desempate (Mata-mata)</label>
			<select name='input_criteriosdesempate' id='input_criteriosdesempate'>
				<option value='0' <?php echo ($options['criteriodesempate']==0?"selected":"")?>>Prorrogação e pênaltis</option>
				<option value='1' <?php echo ($options['criteriodesempate']==1?"selected":"")?>>Pênaltis</option>
			</select>
			
			<label for='input_criteriosdesempatefinal'>Critérios de desempate na final (Mata-mata)</label>
			<select name='input_criteriosdesempatefinal' id='input_criteriosdesempatefinal'>
				<option value='0' <?php echo ($options['criteriodesempatefinal']==0?"selected":"")?>>Prorrogação e pênaltis</option>
				<option value='1' <?php echo ($options['criteriodesempatefinal']==1?"selected":"")?>>Pênaltis</option>
			</select>

			<label class="checkbox-label" for='input_golfora' style="margin-top: 15px;">
				<input type='checkbox' name='input_golfora' id='input_golfora' <?php echo ($options['golfora']?"checked":"")?>/>
				Desempate por gol fora de casa
			</label>
		</div>
	</div>

	<!-- Cores e Zonas da Tabela de Classificação -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">palette</span>
			Zonas e Cores da Tabela de Classificação
		</h3>
		
		<small style="color: #64748b; font-size: 0.85rem; display: block; margin-bottom: 12px;">
			Configure faixas de posições na tabela com cores customizadas e legendas explicativas (ex: Libertadores, Acesso, Rebaixamento).
		</small>

		<div id="container_zonas_tabela" class="zonas-tabela-container">
			<!-- As linhas de zonas serão inseridas aqui dinamicamente -->
		</div>

		<div style="display: flex; gap: 10px; align-items: center; margin-top: 12px; flex-wrap: wrap;">
			<button type="button" class="btn-add-zona" id="btn_add_zona">
				<span class="material-symbols-outlined" style="font-size: 1.1rem;">add_circle</span> Adicionar Zona / Faixa
			</button>
		</div>

		<div class="zonas-presets-bar">
			<span style="font-size: 0.8rem; font-weight: 600; color: #64748b;">Presets rápidos:</span>
			<button type="button" class="btn-preset-zona" data-preset="padrao_g4_z4">G4 + Z4 Padrão</button>
			<button type="button" class="btn-preset-zona" data-preset="brasileirao">Brasileirão (Libertadores, Sula, Z4)</button>
			<button type="button" class="btn-preset-zona" data-preset="top2_classifica">Top 2 Classificam</button>
			<button type="button" class="btn-preset-zona" data-preset="limpar">Limpar Zonas</button>
		</div>
	</div>

	<!-- Cartões & Suspensão -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">gavel</span>
			Cartões & Suspensões
		</h3>
		
		<label for='input_criteriossuspensao'>Critérios de suspensão</label>
		<select name='input_criteriossuspensao' id='input_criteriossuspensao'>
			<option value='0' <?php echo ($options['suspensao']==0?"selected":"")?>>Apenas vermelho suspende</option>
			<option value='1' <?php echo ($options['suspensao']==1?"selected":"")?>>Suspensão por 2 amarelos</option>
			<option value='2' <?php echo ($options['suspensao']==2?"selected":"")?>>Suspensão por 3 amarelos</option>
		</select>
		
		<label for='input_zeraamarelos'>Zerar amarelos</label>
		<select name='input_zeraamarelos' id='input_zeraamarelos'>
			<option value='0' <?php echo ($options['zeraramarelos']==0?"selected":"")?>>Zerar cartões nas quartas</option>
			<option value='1' <?php echo ($options['zeraramarelos']==1?"selected":"")?>>Zerar cartões após fase de grupos</option>
			<option value='2' <?php echo ($options['zeraramarelos']==2?"selected":"")?>>Não zerar cartões</option>
		</select>

		<label for='input_expulso_dois_amarelos'>Ao ser expulso por 2 amarelos no mesmo jogo</label>
		<select name='input_expulso_dois_amarelos' id='input_expulso_dois_amarelos'>
			<option value='0' <?php echo (!isset($options['expulso_dois_amarelos']) || $options['expulso_dois_amarelos']==0) ? "selected" : ""; ?>>Não contabilizar cartões amarelos (Padrão)</option>
			<option value='1' <?php echo (isset($options['expulso_dois_amarelos']) && $options['expulso_dois_amarelos']==1) ? "selected" : ""; ?>>Contabilizar 1 cartão amarelo</option>
			<option value='2' <?php echo (isset($options['expulso_dois_amarelos']) && $options['expulso_dois_amarelos']==2) ? "selected" : ""; ?>>Contabilizar os 2 cartões amarelos</option>
		</select>
		<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px; margin-bottom: 5px;">Define quantos amarelos permanecem no acúmulo individual do jogador após a suspensão pelo cartão vermelho.</small>
	</div>

	<!-- Calendário & Agendamento de Jogos -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">calendar_month</span>
			Calendário & Agendamento de Jogos
		</h3>

		<label style="margin-top: 0;">Modo de Agendamento das Rodadas</label>
		<div class="calendario-modo-grid">
			<label class="calendario-modo-card <?php echo ($modoCalendarioAtual !== 'personalizado' ? 'active' : ''); ?>" for="modo_calendario_auto">
				<input type="radio" name="input_modo_calendario" id="modo_calendario_auto" value="automatico" <?php echo ($modoCalendarioAtual !== 'personalizado' ? 'checked' : ''); ?>>
				<div class="radio-card-content">
					<span class="material-symbols-outlined">event_repeat</span>
					<div class="radio-card-texts">
						<strong>Automático (Intervalo Fixo)</strong>
						<small>Calcula as rodadas usando data inicial, dias da semana e intervalo</small>
					</div>
				</div>
			</label>
			<label class="calendario-modo-card <?php echo ($modoCalendarioAtual === 'personalizado' ? 'active' : ''); ?>" for="modo_calendario_custom">
				<input type="radio" name="input_modo_calendario" id="modo_calendario_custom" value="personalizado" <?php echo ($modoCalendarioAtual === 'personalizado' ? 'checked' : ''); ?>>
				<div class="radio-card-content">
					<span class="material-symbols-outlined">edit_calendar</span>
					<div class="radio-card-texts">
						<strong>Datas por Rodada (Estilo Scheduler)</strong>
						<small>Escolha manualmente a data de cada rodada ou fase do torneio</small>
					</div>
				</div>
			</label>
		</div>
		
		<div style="display: flex; gap: 15px; flex-wrap: wrap;">
			<div style="flex: 1; min-width: 180px;">
				<label for='input_datainicial' style="margin-top:0;">Data Inicial da Competição</label>
				<input type='date' name='input_datainicial' id='input_datainicial' value='<?php echo isset($options['data_inicial']) ? $options['data_inicial'] : ''; ?>'/>
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Data de início da primeira rodada (deixe em branco para usar a data de hoje).</small>
			</div>
			<div style="flex: 1; min-width: 180px;">
				<label for='input_maxjogosdia' style="margin-top:0;">Máx. Jogos por Dia</label>
				<input type='number' min='0' max='50' name='input_maxjogosdia' id='input_maxjogosdia' value='<?php echo isset($options['max_jogos_dia']) ? (int)$options['max_jogos_dia'] : 0; ?>'/>
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">0 para sem limite (todos os jogos da rodada no mesmo dia).</small>
			</div>
		</div>

		<?php
		$dias_configurados = (isset($options['dias_semana']) && trim((string)$options['dias_semana']) !== '') ? explode(',', $options['dias_semana']) : [];
		$dias_nomes = [
			'0' => 'Domingo',
			'1' => 'Segunda-feira',
			'2' => 'Terça-feira',
			'3' => 'Quarta-feira',
			'4' => 'Quinta-feira',
			'5' => 'Sexta-feira',
			'6' => 'Sábado'
		];
		?>
		<label style="margin-top: 15px;">Dias de Jogos na Semana (Pode escolher mais de um)</label>
		<div class="dias-semana-grid">
			<?php foreach($dias_nomes as $valDia => $nomeDia): ?>
				<label class="dia-semana-item">
					<input type="checkbox" class="chk_dia_semana" value="<?php echo $valDia; ?>" <?php echo in_array((string)$valDia, $dias_configurados) ? 'checked' : ''; ?>>
					<span><?php echo $nomeDia; ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: -6px; margin-bottom: 12px;">Se nenhum dia for marcado, as partidas serão agendadas consecutivamente.</small>

		<?php
		$intervalo_unidade_atual = (isset($options['intervalo_unidade']) && strtolower(trim((string)$options['intervalo_unidade'])) === 'dias') ? 'dias' : 'semanas';
		$intervalo_max_atual = ($intervalo_unidade_atual === 'dias') ? 365 : 52;
		$intervalo_valor_atual = (isset($options['intervalo_rodadas']) && intval($options['intervalo_rodadas']) > 0) ? intval($options['intervalo_rodadas']) : 1;
		?>
		<div style="display: flex; gap: 15px; flex-wrap: wrap;">
			<div style="flex: 1; min-width: 210px;">
				<label for='input_intervalorodadas' style="margin-top:0;">Intervalo entre Rodadas</label>
				<div class="intervalo-rodadas-group">
					<input type='number' min='1' max='<?php echo $intervalo_max_atual; ?>' name='input_intervalorodadas' id='input_intervalorodadas' value='<?php echo $intervalo_valor_atual; ?>'/>
					<select name='input_intervalo_unidade' id='input_intervalo_unidade' aria-label='Unidade do intervalo entre rodadas'>
						<option value='dias' <?php echo ($intervalo_unidade_atual === 'dias') ? 'selected' : ''; ?>>Dias</option>
						<option value='semanas' <?php echo ($intervalo_unidade_atual === 'semanas') ? 'selected' : ''; ?>>Semanas</option>
					</select>
				</div>
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Permite intervalos curtos em dias (ex: 1 a 6 dias) ou em semanas.</small>
			</div>
			<div style="flex: 2; min-width: 220px;">
				<label for='input_horariosjogos' style="margin-top:0;">Horários de Jogos (Separados por vírgula)</label>
				<input type='text' name='input_horariosjogos' id='input_horariosjogos' placeholder='Ex: 16:00, 19:00, 21:30' value='<?php echo htmlspecialchars(isset($options['horarios_jogos']) && $options['horarios_jogos'] !== '' ? $options['horarios_jogos'] : '16:00'); ?>'/>
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Jogos do mesmo dia serão distribuídos alternadamente entre estes horários.</small>
			</div>
		</div>

		<div id="secao_datas_bloqueadas" class="secao-datas-bloqueadas">
			<div class="bloqueios-header">
				<div class="bloqueios-title-wrap">
					<span class="material-symbols-outlined">event_busy</span>
					<span class="bloqueios-title-text">Datas Bloqueadas / Feriados (Sem Jogos)</span>
					<span id="contador_datas_bloqueadas" class="datas-rodadas-contador">0 bloqueio(s)</span>
				</div>
				<div class="bloqueios-presets">
					<button type="button" id="btn_preset_natal" class="btn-preset-bloqueio">+ Natal (24–26/12)</button>
					<button type="button" id="btn_preset_anonovo" class="btn-preset-bloqueio">+ Ano Novo (31/12–02/01)</button>
					<button type="button" id="btn_preset_recesso" class="btn-preset-bloqueio">+ Fim de Ano (23/12–02/01)</button>
				</div>
			</div>

			<div class="bloqueio-form-row">
				<div class="bloqueio-field-group">
					<label for="bloqueio_inicio">Início</label>
					<input type="date" id="bloqueio_inicio">
				</div>
				<div class="bloqueio-field-group">
					<label for="bloqueio_fim">Fim (opcional)</label>
					<input type="date" id="bloqueio_fim">
				</div>
				<div class="bloqueio-field-group bloqueio-field-desc">
					<label for="bloqueio_label">Descrição (opcional)</label>
					<input type="text" id="bloqueio_label" maxlength="60" placeholder="Descrição (ex: Natal, Carnaval)">
				</div>
				<button type="button" id="btn_add_bloqueio" class="btn-calendario-acao">
					<span class="material-symbols-outlined" style="font-size: 1rem;">event_busy</span>
					Adicionar
				</button>
			</div>

			<div id="lista_datas_bloqueadas" class="bloqueios-list"></div>
		</div>

		<?php if ($totalJogosGerados > 0): ?>
		<div class="datas-rodadas-reaplicar-box" style="margin-top: 14px;">
			<div class="datas-rodadas-reaplicar-info">
				<strong>Tabela já gerada:</strong> <?php echo $totalJogosPendentes; ?> jogo(s) pendente(s) serão atualizados com as novas datas.
				<?php if ($totalJogosSimulados > 0): ?>
					<span>(<?php echo $totalJogosSimulados; ?> jogo(s) já simulado(s) permanecerão intactos.)</span>
				<?php else: ?>
					<span>(Jogos já simulados nunca são alterados.)</span>
				<?php endif; ?>
			</div>
			<button type="button" id="btn_reaplicar_datas_jogos" class="btn-calendario-acao btn-calendario-apply">
				<span class="material-symbols-outlined" style="font-size: 1rem;">event_available</span>
				Aplicar nos jogos já gerados
			</button>
		</div>
		<?php endif; ?>

		<div id="hint_regra_base_custom" class="calendario-hint-custom" style="<?php echo ($modoCalendarioAtual === 'personalizado' ? '' : 'display:none;'); ?>">
			<span class="material-symbols-outlined" style="font-size: 1.2rem; flex-shrink: 0;">info</span>
			<span>Os parâmetros acima servem de modelo ao clicar em <strong>Preencher pela regra acima</strong>, e <strong>Máx. Jogos por Dia</strong> + <strong>Horários</strong> continuam valendo dentro de cada rodada personalizada.</span>
		</div>

		<div id="secao_datas_rodadas" class="secao-datas-rodadas" style="<?php echo ($modoCalendarioAtual === 'personalizado' ? '' : 'display:none;'); ?>">
			<div class="datas-rodadas-toolbar">
				<span id="contador_datas_rodadas" class="datas-rodadas-contador">0 / 0 datas definidas</span>
				<div class="datas-rodadas-toolbar-actions">
					<button type="button" id="btn_preencher_datas_regra" class="btn-calendario-acao">
						<span class="material-symbols-outlined" style="font-size: 1rem;">auto_fix_high</span>
						Preencher pela regra acima
					</button>
					<button type="button" id="btn_limpar_datas_rodadas" class="btn-calendario-acao btn-calendario-danger">
						<span class="material-symbols-outlined" style="font-size: 1rem;">delete_sweep</span>
						Limpar datas
					</button>
				</div>
			</div>

			<div id="lista_datas_rodadas" class="datas-rodadas-list"></div>
		</div>
	</div>

	<!-- Alterações de Elenco (Apenas para Competições Internacionais) -->
	<?php if(isset($info['tipo']) && intval($info['tipo']) != 1): ?>
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">group_add</span>
			Alterações de Elenco
		</h3>
		
		<label class="checkbox-label" for='input_permitiralteracoes' style="margin-bottom: 15px;">
			<input type='checkbox' name='input_permitiralteracoes' id='input_permitiralteracoes' <?php echo ($options['alteracoeselenco']?"checked":"")?> />
			Permitir alterações de elenco
		</label>
		
		<div id="secao_detalhes_alteracoes" style="<?php echo ($options['alteracoeselenco'] ? '' : 'display:none;'); ?>">
			<div style="display: flex; gap: 15px; flex-wrap: wrap;">
				<div style="flex: 1; min-width: 180px;">
					<label for='input_datainicioalteracoes' style="margin-top:0;">Início das alterações</label>
					<input type='date' name='input_datainicioalteracoes' id='input_datainicioalteracoes' value='<?php echo $options['inicioalteracoes']?>'/>
				</div>
				<div style="flex: 1; min-width: 180px;">
					<label for='input_datafimalteracoes' style="margin-top:0;">Fim das alterações</label>
					<input type='date' name='input_datafimalteracoes' id='input_datafimalteracoes' value='<?php echo $options['fimalteracoes']?>'/>
				</div>
			</div>
			
			<label for='input_numeroalteracoes' style="margin-top: 15px;">Quantos jogadores adicionais?</label>
			<input type='number' min='1' max='23' name='input_numeroalteracoes' id='input_numeroalteracoes' value='<?php echo $options['jogadoresadicionais']?>'/>
		</div>
	</div>
	<?php endif; ?>

	<!-- Importação do Select2 CDN -->
	<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
	<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

	<!-- Arbitragem -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">sports</span>
			Arbitragem da Competição
		</h3>
<?php if (empty($selectedArbitros)): ?>
		<div class="alert alert-warning" style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.4); border-radius: 8px; padding: 12px 16px; margin: 12px 0 16px 0; color: #92400e; display: flex; align-items: center; gap: 10px;">
			<span class="material-symbols-outlined" style="font-size: 1.5rem; color: #d97706; flex-shrink: 0;">error</span>
			<div>
				<strong>Atenção:</strong> Esta competição não possui nenhum árbitro vinculado. Selecione árbitros específicos ou inclua por País/Federação para que as partidas possam ser simuladas pelo motor Hexacolor.
			</div>
		</div>
<?php endif; ?>
		
		<label for='select_arbitros'>Selecionar Árbitros Específicos</label>
		<select name='select_arbitros[]' id='select_arbitros' class='select2-multiple' multiple='multiple' style='width: 92%;'>
			<?php foreach($todosArbitros as $arb): 
				$nivelNum = isset($arb['nivel']) ? (int)$arb['nivel'] : 0;
				switch ($nivelNum) {
					case 2:
						$nivelTexto = 'Internacional';
						break;
					case 1:
						$nivelTexto = 'Regional';
						break;
					case 0:
					default:
						$nivelTexto = 'Nacional';
						break;
				}
				$labelArbitro = htmlspecialchars($arb['nomeArbitro']) . ' [' . $nivelTexto . ']';
				if (!empty($arb['siglaPais'])) {
					$labelArbitro .= ' (' . htmlspecialchars($arb['siglaPais']) . ')';
				}
			?>
				<option value='<?php echo $arb['id']; ?>' data-pais='<?php echo $arb['pais'] ?? 0; ?>' data-fed='<?php echo $arb['federacao'] ?? 0; ?>' data-nivel='<?php echo $nivelNum; ?>' <?php echo in_array($arb['id'], $selectedArbitros) ? 'selected' : ''; ?>>
					<?php echo $labelArbitro; ?>
				</option>
			<?php endforeach; ?>
		</select>

		<!-- Filtro Combinado de Árbitros -->
		<div class="card-filtro-arbitros" style="margin-top: 18px; padding: 14px; background: rgba(248, 250, 252, 0.85); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 10px; width: 92%;">
			<div style="font-weight: 600; font-family: 'Outfit', sans-serif; font-size: 0.95rem; color: #1e293b; margin-bottom: 10px; display: flex; align-items: center; gap: 6px;">
				<span class="material-symbols-outlined" style="font-size: 1.2rem; color: #0284c7;">filter_alt</span>
				Seleção Rápida e Filtros Combinados
			</div>
			
			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 12px;">
				<div>
					<label for='filtro_arb_fed' style="font-size: 0.8rem; font-weight: 600; color: #475569; display: block; margin-bottom: 4px;">Federação</label>
					<select id='filtro_arb_fed' class='form-control' style="width: 100%; font-size: 0.85rem; padding: 6px 8px;">
						<option value='todas'>Todas as Federações</option>
						<?php foreach($todasFederacoes as $fed): ?>
							<option value='<?php echo $fed['id']; ?>'><?php echo htmlspecialchars($fed['nome']); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div>
					<label for='filtro_arb_pais' style="font-size: 0.8rem; font-weight: 600; color: #475569; display: block; margin-bottom: 4px;">País</label>
					<select id='filtro_arb_pais' class='form-control' style="width: 100%; font-size: 0.85rem; padding: 6px 8px;">
						<option value='todos'>Todos os Países</option>
						<?php foreach($todosPaises as $pais): ?>
							<option value='<?php echo $pais['id']; ?>'><?php echo htmlspecialchars($pais['nome']); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div>
					<label for='filtro_arb_nivel' style="font-size: 0.8rem; font-weight: 600; color: #475569; display: block; margin-bottom: 4px;">Nível / Tier</label>
					<select id='filtro_arb_nivel' class='form-control' style="width: 100%; font-size: 0.85rem; padding: 6px 8px;">
						<option value='todos'>Todos os Níveis</option>
						<option value='2'>⭐ Internacional</option>
						<option value='0'>Nacional</option>
						<option value='1'>Regional</option>
					</select>
				</div>
			</div>

			<div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
				<button type="button" id="btn_adicionar_arbitros_filtrados" class="btn-action-primary" style="background: #0284c7 !important; font-size: 0.82rem; padding: 6px 14px; display: inline-flex; align-items: center; gap: 4px; border: none; border-radius: 6px; color: #fff; cursor: pointer;">
					<span class="material-symbols-outlined" style="font-size: 16px;">add_circle</span> Adicionar Filtrados
				</button>
				<button type="button" id="btn_remover_arbitros_filtrados" class="btn-action-primary" style="background: #ef4444 !important; font-size: 0.82rem; padding: 6px 14px; display: inline-flex; align-items: center; gap: 4px; border: none; border-radius: 6px; color: #fff; cursor: pointer;">
					<span class="material-symbols-outlined" style="font-size: 16px;">remove_circle</span> Desmarcar Filtrados
				</button>
				<button type="button" id="btn_selecionar_todos_arbitros" class="btn-action-primary" style="background: #475569 !important; font-size: 0.82rem; padding: 6px 14px; display: inline-flex; align-items: center; gap: 4px; border: none; border-radius: 6px; color: #fff; cursor: pointer;">
					<span class="material-symbols-outlined" style="font-size: 16px;">select_all</span> Selecionar Todos
				</button>
				<button type="button" id="btn_limpar_todos_arbitros" class="btn-action-primary" style="background: #94a3b8 !important; font-size: 0.82rem; padding: 6px 14px; display: inline-flex; align-items: center; gap: 4px; border: none; border-radius: 6px; color: #fff; cursor: pointer;">
					<span class="material-symbols-outlined" style="font-size: 16px;">clear_all</span> Limpar Todos
				</button>
				<span id="feedback_filtro_arbitros" style="font-size: 0.8rem; color: #64748b; font-weight: 500; margin-left: 6px;"></span>
			</div>
		</div>
	</div>

	<!-- Estádios -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">stadium</span>
			Estádios da Competição
		</h3>

		<label for='select_estadios'>Estádios Extras / Campo Neutro <?php echo $sede_id > 0 ? '(Apenas da Sede)' : ''; ?></label>
		<select name='select_estadios[]' id='select_estadios' class='select2-multiple' multiple='multiple' style='width: 92%;'>
			<?php foreach($todosEstadios as $est): ?>
				<option value='<?php echo $est['id']; ?>' <?php echo in_array($est['id'], $selectedEstadios) ? 'selected' : ''; ?>>
					<?php echo htmlspecialchars($est['Nome']); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Estádios usados em jogos de campo neutro, finais únicas e disponibilizados como opção na Lista de Jogos. Se a opção abaixo estiver desmarcada, apenas os estádios selecionados aqui entram no sorteio ao gerar a tabela.</small>

		<label for='input_estadiostimes' style='margin-top: 15px;'>
			Incluir automaticamente os estádios dos times mandantes
			<input type='checkbox' name='input_estadiostimes' id='input_estadiostimes' <?php echo (!isset($options['estadios_times']) || $options['estadios_times'] ? 'checked' : ''); ?> />
		</label>
		<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Marcado: inclui automaticamente os estádios de todos os clubes participantes (sem precisar adicioná-los manualmente acima) e define o estádio do mandante nos jogos com mando. Desmarcado: a tabela sorteia apenas entre os estádios selecionados acima. Estádios alterados manualmente na Lista de Jogos são sempre respeitados.</small>

		<div style="display: flex; gap: 15px; flex-wrap: wrap; margin-top: 15px;">
			<div style="flex: 1; min-width: 200px;">
				<label for='input_capacidade_minima_estadio' style="margin-top:0;">Capacidade mínima (Estádios sorteados)</label>
				<input type='number' min='0' step='500' name='input_capacidade_minima_estadio' id='input_capacidade_minima_estadio' value='<?php echo isset($options['capacidade_minima_estadio']) ? intval($options['capacidade_minima_estadio']) : 0; ?>' placeholder='0 = sem restrição' />
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Capacidade mínima para sorteios de campo neutro / jogos sem mando.</small>
			</div>
			<div style="flex: 1; min-width: 200px;">
				<label for='input_capacidade_minima_final' style="margin-top:0;">Capacidade mínima para a Final (Estádios sorteados)</label>
				<input type='number' min='0' step='500' name='input_capacidade_minima_final' id='input_capacidade_minima_final' value='<?php echo isset($options['capacidade_minima_final']) ? intval($options['capacidade_minima_final']) : 0; ?>' placeholder='0 = usar regra geral' />
				<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px;">Permite exigir estádios de maior porte exclusivamente para a grande final.</small>
			</div>
		</div>
	</div>

	<!-- Opções do Simulador Hexacolor -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">tune</span>
			Opções do Simulador Hexacolor
		</h3>

		<label for='input_hexa_balizamento'>Balizamento de Simulação</label>
		<select name='input_hexa_balizamento' id='input_hexa_balizamento'>
			<option value='0' <?php echo ($hexa_balizamento == 0 ? 'selected' : ''); ?>>Balizamento Tradicional (Padrão)</option>
			<option value='1' <?php echo ($hexa_balizamento == 1 ? 'selected' : ''); ?>>Balizamento Internacional 2022</option>
		</select>

		<div class="balizamento-help-box" id="balizamento-desc-0" style="<?php echo ($hexa_balizamento == 0 ? '' : 'display: none;'); ?>">
			<strong>Balizamento Tradicional:</strong>
			<ul>
				<li>Mais propenso a zebras; goleadas entre equipes discrepantes são muito mais moderadas.</li>
				<li>Equipes são consideradas parelhas quando a diferença de nível é inferior a 3.</li>
				<li>Chance realista de vitória com diferença até 15 níveis; placares elásticos ocorrem apenas com grandes distâncias.</li>
			</ul>
		</div>

		<div class="balizamento-help-box" id="balizamento-desc-1" style="<?php echo ($hexa_balizamento == 1 ? '' : 'display: none;'); ?>">
			<strong>Balizamento Internacional 2022:</strong>
			<ul>
				<li>Muito menos propenso a zebras; goleadas entre equipes discrepantes são muito mais expressivas e elásticas.</li>
				<li>Equipes são consideradas parelhas apenas com diferença de nível inferior a 2.</li>
				<li>Diferenças acima de 40 níveis geram placares de ~15 gols; diferenças extremas (>80) chegam a ~30 gols.</li>
			</ul>
		</div>

		<div style="display: flex; gap: 15px; flex-wrap: wrap;">
			<div style="flex: 1; min-width: 140px;">
				<label for='input_hexa_subs' style="margin-top:0;">Número de Substituições</label>
				<input type='number' min='1' max='7' name='input_hexa_subs' id='input_hexa_subs' value='<?php echo $hexa_subs; ?>' />
			</div>
			<div style="flex: 1; min-width: 140px;">
				<label for='input_hexa_paradas' style="margin-top:0;">Paradas para Substituição</label>
				<input type='number' min='1' max='5' name='input_hexa_paradas' id='input_hexa_paradas' value='<?php echo $hexa_paradas; ?>' />
			</div>
		</div>

		<label for='input_hexa_sub_extra' style="margin-top: 15px;">
			Substituição extra na prorrogação?
			<input type='checkbox' name='input_hexa_sub_extra' id='input_hexa_sub_extra' <?php echo ($hexa_sub_extra ? 'checked' : ''); ?> />
		</label>

		<label for='input_hexa_var' style="margin-top: 15px;">
			Utilizar VAR (Árbitro de Vídeo)?
			<input type='checkbox' name='input_hexa_var' id='input_hexa_var' <?php echo ($hexa_var ? 'checked' : ''); ?> />
		</label>

		<label for='input_hexa_limitar_lesoes' style="margin-top: 15px;">
			Limitar tempo máximo de lesões?
			<input type='checkbox' name='input_hexa_limitar_lesoes' id='input_hexa_limitar_lesoes' <?php echo ($hexa_limitar_lesoes ? 'checked' : ''); ?> />
		</label>

		<div id="secao_tempo_lesao" style="<?php echo ($hexa_limitar_lesoes ? '' : 'display: none;'); ?> margin-top: 10px;">
			<label for='input_hexa_tempo_limite' style="margin-top: 0;">Tempo limite de lesão (em dias)</label>
			<input type='number' min='1' max='365' name='input_hexa_tempo_limite' id='input_hexa_tempo_limite' value='<?php echo $hexa_tempo_limite; ?>' />
		</div>

		<label style="margin-top: 20px;">Esquema de Cores do Simulador</label>
		<div class="hexa-cores-grid">
			<div class="hexa-cor-item">
				<label for='input_hexa_cor1'>Cor 1 (Fundo)</label>
				<input type='color' id='input_hexa_cor1' name='input_hexa_cor1' value='<?php echo $hexa_cor1; ?>' />
			</div>
			<div class="hexa-cor-item">
				<label for='input_hexa_cor2'>Cor 2 (Texto)</label>
				<input type='color' id='input_hexa_cor2' name='input_hexa_cor2' value='<?php echo $hexa_cor2; ?>' />
			</div>
			<div class="hexa-cor-item">
				<label for='input_hexa_cor3'>Cor 3 (Destaque)</label>
				<input type='color' id='input_hexa_cor3' name='input_hexa_cor3' value='<?php echo $hexa_cor3; ?>' />
			</div>
		</div>
	</div>

	<!-- Parâmetros de Jogo Hexacolor -->
	<div class="opcoes-secao">
		<h3 class="opcoes-secao-titulo">
			<span class="material-symbols-outlined">speed</span>
			Parâmetros de Jogo Hexacolor
		</h3>

		<?php if(!empty($userProfiles)): ?>
			<label for='select_perfil_hymt' style="margin-top: 0;">Carregar Preset de Perfil HYMT (Opcional)</label>
			<select id='select_perfil_hymt'>
				<option value=''>Selecione para carregar perfil...</option>
				<?php foreach($userProfiles as $prof): ?>
					<option value='<?php echo $prof['ID']; ?>'
						data-gols='<?php echo $prof['Gols']; ?>'
						data-faltas='<?php echo $prof['Faltas']; ?>'
						data-impedimentos='<?php echo $prof['Impedimentos']; ?>'
						data-cartoes='<?php echo $prof['Cartoes']; ?>'
						data-estilo='<?php echo $prof['Estilo']; ?>'
						data-bandeiras='<?php echo $prof['ExibirBandeiras']; ?>'>
						<?php echo htmlspecialchars($prof['Nome']); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 4px; margin-bottom: 15px;">Ao selecionar um perfil, os sliders abaixo serão preenchidos automaticamente com os valores configurados.</small>
		<?php endif; ?>

		<div class="slider-group-header">
			<label for='input_hexa_gols'>Frequência de Gols (1 a 20)</label>
			<span class="slider-badge-val" id="val_hexa_gols"><?php echo $hexa_gols; ?></span>
		</div>
		<input type='range' class='range-slider-control' min='1' max='20' id='input_hexa_gols' value='<?php echo $hexa_gols; ?>' />

		<div class="slider-group-header">
			<label for='input_hexa_faltas'>Frequência de Faltas (1 a 20)</label>
			<span class="slider-badge-val" id="val_hexa_faltas"><?php echo $hexa_faltas; ?></span>
		</div>
		<input type='range' class='range-slider-control' min='1' max='20' id='input_hexa_faltas' value='<?php echo $hexa_faltas; ?>' />

		<div class="slider-group-header">
			<label for='input_hexa_impedimentos'>Frequência de Impedimentos (1 a 10)</label>
			<span class="slider-badge-val" id="val_hexa_impedimentos"><?php echo $hexa_impedimentos; ?></span>
		</div>
		<input type='range' class='range-slider-control' min='1' max='10' id='input_hexa_impedimentos' value='<?php echo $hexa_impedimentos; ?>' />

		<div class="slider-group-header">
			<label for='input_hexa_cartoes'>Frequência de Cartões (1 a 10)</label>
			<span class="slider-badge-val" id="val_hexa_cartoes"><?php echo $hexa_cartoes; ?></span>
		</div>
		<input type='range' class='range-slider-control' min='1' max='10' id='input_hexa_cartoes' value='<?php echo $hexa_cartoes; ?>' />

		<label for='input_hexa_estilo' style="margin-top: 15px;">Estilo de Jogo Predominante</label>
		<select id='input_hexa_estilo' name='input_hexa_estilo'>
			<option value='1' <?php echo ($hexa_estilo == 1 ? 'selected' : ''); ?>>1 - Pelo chão</option>
			<option value='2' <?php echo ($hexa_estilo == 2 ? 'selected' : ''); ?>>2 - Mais pelo chão</option>
			<option value='3' <?php echo ($hexa_estilo == 3 ? 'selected' : ''); ?>>3 - Intermediário (Padrão)</option>
			<option value='4' <?php echo ($hexa_estilo == 4 ? 'selected' : ''); ?>>4 - Mais pelo alto</option>
			<option value='5' <?php echo ($hexa_estilo == 5 ? 'selected' : ''); ?>>5 - Pelo alto</option>
		</select>

		<label for='input_hexa_bandeiras' style="margin-top: 15px;">
			Exibir bandeiras das nacionalidades no simulador?
			<input type='checkbox' name='input_hexa_bandeiras' id='input_hexa_bandeiras' <?php echo ($hexa_bandeiras ? 'checked' : ''); ?> />
		</label>
	</div>

    <input type='submit' value='Salvar Configurações' id='salvar' />
</div>
</div>
        <div style="margin-top: 30px;">
            <a href="competitionstatus.php?id=<?php echo $idCompeticao; ?>" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;" onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
                ← Voltar para a Competição
            </a>
        </div>
</div>
</main>

<script>

$(document).ready(function($){
	
	var idCompeticao = <?php echo $idCompeticao?>;
	
	$("#input_numerotimes").on("change blur", function(){
		let val = parseInt($(this).val());
		if(isNaN(val) || val < 2) {
			$(this).val(2);
		} else if(val > 128) {
			$(this).val(128);
		}
	});
	
	$("#input_numeroalteracoes").on("change blur", function(){
		let val = parseInt($(this).val());
		if(!isNaN(val)) {
			if(val < 0) $(this).val(0);
			else if(val > 23) $(this).val(23);
		}
	});


  

	function atualizarCapacidadeGrupos() {
		let nGrupos = parseInt($("#input_numgrupos").val()) || 0;
		let tGrupo = parseInt($("#input_timesporgrupo").val()) || 0;
		let cap = nGrupos * tGrupo;
		$("#val_capacidade_grupos").text(cap);
		let nTimes = parseInt($("#input_numerotimes").val()) || 0;
		if (cap > nTimes && $("#input_tipocompeticao").val() == "0") {
			$("#aviso_capacidade_grupos").css("color", "#ef4444").html("Atenção: A capacidade dos grupos (" + cap + " times) é maior que o número total de times (" + nTimes + ")!");
		} else {
			$("#aviso_capacidade_grupos").css("color", "#64748b").html("Capacidade dos grupos: <strong id='val_capacidade_grupos'>" + cap + "</strong> times (Grupos x Times por grupo).");
		}

		// Validação informativa para Conferências (múltiplo de 4, mínimo 8)
		if (nTimes < 8 || nTimes % 4 !== 0) {
			$("#aviso_conferencias").css("color", "#ef4444").html("Atenção: O formato Conferências exige número de times múltiplo de 4 e mínimo de 8 times (atual: <strong>" + nTimes + "</strong>).");
		} else {
			let nPorDiv = nTimes / 4;
			let rodadasDivTurno = (nPorDiv % 2 === 0) ? (nPorDiv - 1) : nPorDiv;
			let totalRodReg = (rodadasDivTurno * 2) + (2 * nPorDiv);
			let totalJogosTime = (4 * nPorDiv) - 2;
			let rodText = (totalRodReg === totalJogosTime) ? (totalRodReg + " rodadas") : (totalJogosTime + " jogos em " + totalRodReg + " rodadas");
			$("#aviso_conferencias").css("color", "#64748b").html("Estrutura: <strong>2 Conferências × 2 Divisões × " + nPorDiv + " times</strong> (" + rodText + " na Temporada Regular + Playoffs com 4 times por conferência).");
		}

		// Validação informativa para Split (número par, mínimo 4)
		if (nTimes < 4 || nTimes % 2 !== 0) {
			$("#aviso_split").css("color", "#ef4444").html("Atenção: O formato Split exige número par de times e mínimo de 4 times (atual: <strong>" + nTimes + "</strong>).");
		} else {
			let metade = nTimes / 2;
			$("#aviso_split").css("color", "#64748b").html("Estrutura: <strong>1º Turno Geral (" + (nTimes - 1) + " rodadas)</strong> → Divisão em <strong>Grupo do Título (" + metade + " times)</strong> e <strong>Grupo do Rebaixamento (" + metade + " times)</strong>.");
		}
	}

	$("#input_numgrupos, #input_timesporgrupo, #input_numerotimes").on("input change", function(){
		atualizarCapacidadeGrupos();
	});
	atualizarCapacidadeGrupos();

	$("#input_tipocompeticao").on("change", function(){
		let tipo = $(this).val();
		$("#secao_misto, #secao_matamata, #secao_pontoscorridos, #secao_conferencias, #secao_split").slideUp(200);
		if(tipo == "0"){
			$("#secao_misto").slideDown(200);
			$("#secao_desempate_grupos").slideDown(200);
			$("#secao_desempate_matamata").slideDown(200);
		} else if(tipo == "1"){
			$("#secao_matamata").slideDown(200);
			$("#secao_desempate_grupos").slideUp(200);
			$("#secao_desempate_matamata").slideDown(200);
		} else if(tipo == "2"){
			$("#secao_pontoscorridos").slideDown(200);
			$("#secao_desempate_grupos").slideDown(200);
			$("#secao_desempate_matamata").slideUp(200);
		} else if(tipo == "3"){
			$("#secao_conferencias").slideDown(200);
			$("#secao_desempate_grupos").slideDown(200);
			$("#secao_desempate_matamata").slideDown(200);
		} else if(tipo == "4"){
			$("#secao_split").slideDown(200);
			$("#secao_desempate_grupos").slideDown(200);
			$("#secao_desempate_matamata").slideUp(200);
		}
		atualizarCapacidadeGrupos();
	});

	// Alternar tipo de participantes (Clubes vs Seleções)
	$('input[name="input_tipotimes"]').on("change", function(){
		let val = $(this).val();
		$('.radio-card-tipo').removeClass('active');
		$(this).closest('.radio-card-tipo').addClass('active');
		if(val == "1"){
			$("#secao_ranking_selecoes").slideDown(200);
		} else {
			$("#secao_ranking_selecoes").slideUp(200);
		}
	});

	$("#input_hexa_balizamento").on("change", function(){
		let bVal = $(this).val();
		if(bVal == "1"){
			$("#balizamento-desc-0").hide();
			$("#balizamento-desc-1").slideDown(200);
		} else {
			$("#balizamento-desc-1").hide();
			$("#balizamento-desc-0").slideDown(200);
		}
	});

	$("#input_hexa_limitar_lesoes").on("change", function(){
		if($(this).is(":checked")){
			$("#secao_tempo_lesao").slideDown(200);
		} else {
			$("#secao_tempo_lesao").slideUp(200);
		}
	});

	// Sincronização dos Sliders do Hexacolor com os Badges
	$("#input_hexa_gols").on("input change", function(){
		$("#val_hexa_gols").text($(this).val());
	});
	$("#input_hexa_faltas").on("input change", function(){
		$("#val_hexa_faltas").text($(this).val());
	});
	$("#input_hexa_impedimentos").on("input change", function(){
		$("#val_hexa_impedimentos").text($(this).val());
	});
	$("#input_hexa_cartoes").on("input change", function(){
		$("#val_hexa_cartoes").text($(this).val());
	});

	// Carregar preset de perfil HYMT
	$("#select_perfil_hymt").on("change", function(){
		let opt = $(this).find("option:selected");
		if(opt.val() !== ""){
			let gols = opt.data("gols");
			let faltas = opt.data("faltas");
			let imp = opt.data("impedimentos");
			let car = opt.data("cartoes");
			let estilo = opt.data("estilo");
			let ban = opt.data("bandeiras");

			if(gols !== undefined) {
				$("#input_hexa_gols").val(gols).trigger("change");
			}
			if(faltas !== undefined) {
				$("#input_hexa_faltas").val(faltas).trigger("change");
			}
			if(imp !== undefined) {
				$("#input_hexa_impedimentos").val(imp).trigger("change");
			}
			if(car !== undefined) {
				$("#input_hexa_cartoes").val(car).trigger("change");
			}
			if(estilo !== undefined) {
				$("#input_hexa_estilo").val(estilo);
			}
			if(ban !== undefined) {
				$("#input_hexa_bandeiras").prop("checked", ban == 1);
			}
		}
	});

	// Inicializar Select2
	$('.select2-multiple').select2({
		placeholder: "Selecione..."
	});

	// Lógica de seleção combinada para árbitros (Federação + País + Nível)
	function getArbitrosFiltrados() {
		let fedVal = $("#filtro_arb_fed").val();
		let paisVal = $("#filtro_arb_pais").val();
		let nivelVal = $("#filtro_arb_nivel").val();

		return $("#select_arbitros > option").filter(function(){
			let optFed = $(this).attr("data-fed");
			let optPais = $(this).attr("data-pais");
			let optNivel = $(this).attr("data-nivel");

			let matchFed = (fedVal === "todas" || optFed == fedVal);
			let matchPais = (paisVal === "todos" || optPais == paisVal);
			let matchNivel = (nivelVal === "todos" || optNivel == nivelVal);

			return matchFed && matchPais && matchNivel;
		});
	}

	$("#btn_adicionar_arbitros_filtrados").on("click", function(){
		let $matches = getArbitrosFiltrados();
		$matches.prop("selected", true);
		$("#select_arbitros").trigger("change");
		$("#feedback_filtro_arbitros").text($matches.length + " árbitro(s) adicionado(s)").fadeIn(200).delay(2500).fadeOut(400);
	});

	$("#btn_remover_arbitros_filtrados").on("click", function(){
		let $matches = getArbitrosFiltrados();
		$matches.prop("selected", false);
		$("#select_arbitros").trigger("change");
		$("#feedback_filtro_arbitros").text($matches.length + " árbitro(s) desmarcado(s)").fadeIn(200).delay(2500).fadeOut(400);
	});

	$("#btn_selecionar_todos_arbitros").on("click", function(){
		let $all = $("#select_arbitros > option");
		$all.prop("selected", true);
		$("#select_arbitros").trigger("change");
		$("#feedback_filtro_arbitros").text("Todos selecionados (" + $all.length + ")").fadeIn(200).delay(2500).fadeOut(400);
	});

	$("#btn_limpar_todos_arbitros").on("click", function(){
		$("#select_arbitros > option").prop("selected", false);
		$("#select_arbitros").trigger("change");
		$("#feedback_filtro_arbitros").text("Seleção limpa").fadeIn(200).delay(2500).fadeOut(400);
	});

	// Toggle da seção de alterações de elenco
	$("#input_permitiralteracoes").on("change", function(){
		if($(this).is(":checked")){
			$("#secao_detalhes_alteracoes").slideDown(200);
		} else {
			$("#secao_detalhes_alteracoes").slideUp(200);
		}
	});

	// --- Gerenciador de Zonas e Cores da Tabela ---
	let zonasConfig = [];
	try {
		let rawZonas = <?php echo !empty($options['zonas_tabela']) ? json_encode($options['zonas_tabela']) : '""'; ?>;
		if (rawZonas && typeof rawZonas === 'string') {
			zonasConfig = JSON.parse(rawZonas);
		} else if (Array.isArray(rawZonas)) {
			zonasConfig = rawZonas;
		}
	} catch (e) {
		zonasConfig = [];
	}

	function renderZonas() {
		let $cont = $("#container_zonas_tabela");
		$cont.empty();
		if (!zonasConfig || zonasConfig.length === 0) {
			$cont.html('<p style="color: #94a3b8; font-size: 0.85rem; font-style: italic; margin: 4px 0;">Nenhuma zona configurada. Use os botões abaixo para adicionar faixas ou carregar um preset.</p>');
			return;
		}

		zonasConfig.forEach(function(z, idx) {
			let deVal = z.de !== undefined ? z.de : 1;
			let ateVal = z.ate !== undefined ? z.ate : deVal;
			let corVal = z.cor || '#10b981';
			let descVal = z.descricao || '';

			let $row = $(`
				<div class="zona-item-row" data-index="${idx}">
					<div class="zona-input-pos">
						<span>Posição</span>
						<input type="number" min="1" max="128" class="zona-de" value="${deVal}">
						<span>até</span>
						<input type="number" min="1" max="128" class="zona-ate" value="${ateVal}">
					</div>
					<div class="zona-input-desc">
						<input type="text" class="zona-desc" placeholder="Descrição / Legenda (Ex: Libertadores)" value="${descVal}">
					</div>
					<div class="zona-input-cor">
						<input type="color" class="zona-cor" value="${corVal}">
					</div>
					<button type="button" class="btn-remove-zona" title="Remover Faixa">
						<span class="material-symbols-outlined" style="font-size: 1.1rem;">delete</span>
					</button>
				</div>
			`);
			$cont.append($row);
		});
	}

	function syncZonasFromUI() {
		let list = [];
		$("#container_zonas_tabela .zona-item-row").each(function() {
			let de = parseInt($(this).find(".zona-de").val()) || 1;
			let ate = parseInt($(this).find(".zona-ate").val()) || de;
			let desc = $(this).find(".zona-desc").val().trim();
			let cor = $(this).find(".zona-cor").val() || '#10b981';
			list.push({ de: de, ate: ate, descricao: desc, cor: cor });
		});
		zonasConfig = list;
		return list;
	}

	$(document).on("click", "#btn_add_zona", function() {
		syncZonasFromUI();
		let lastPos = 0;
		if (zonasConfig.length > 0) {
			lastPos = zonasConfig[zonasConfig.length - 1].ate;
		}
		let newDe = lastPos + 1;
		let newAte = newDe;
		zonasConfig.push({ de: newDe, ate: newAte, descricao: '', cor: '#0284c7' });
		renderZonas();
	});

	$(document).on("click", ".btn-remove-zona", function() {
		let idx = $(this).closest(".zona-item-row").data("index");
		syncZonasFromUI();
		zonasConfig.splice(idx, 1);
		renderZonas();
	});

	// Presets de Zonas
	$(document).on("click", ".btn-preset-zona", function() {
		let preset = $(this).data("preset");
		let nTimes = parseInt($("#input_numerotimes").val()) || 20;

		if (preset === "padrao_g4_z4") {
			let z4Start = Math.max(5, nTimes - 3);
			zonasConfig = [
				{ de: 1, ate: 4, descricao: 'Classificados (G4)', cor: '#10b981' },
				{ de: z4Start, ate: nTimes, descricao: 'Rebaixamento (Z4)', cor: '#ef4444' }
			];
		} else if (preset === "brasileirao") {
			let z4Start = Math.max(13, nTimes - 3);
			zonasConfig = [
				{ de: 1, ate: 4, descricao: 'Fase de Grupos Libertadores', cor: '#0284c7' },
				{ de: 5, ate: 6, descricao: 'Pré-Libertadores', cor: '#38bdf8' },
				{ de: 7, ate: 12, descricao: 'Copa Sul-Americana', cor: '#10b981' },
				{ de: z4Start, ate: nTimes, descricao: 'Zona de Rebaixamento', cor: '#ef4444' }
			];
		} else if (preset === "top2_classifica") {
			zonasConfig = [
				{ de: 1, ate: 2, descricao: 'Avançam de Fase', cor: '#10b981' }
			];
		} else if (preset === "limpar") {
			zonasConfig = [];
		}
		renderZonas();
	});

	renderZonas();

	// Swap inteligente entre os 4 critérios de desempate
	const desempateSelects = ["#desempate_grupo_1", "#desempate_grupo_2", "#desempate_grupo_3", "#desempate_grupo_4"];
	
	desempateSelects.forEach(function(selId){
		$(selId).data("prev", $(selId).val());
		$(selId).on("focus", function(){
			$(this).data("prev", $(this).val());
		});
		$(selId).on("change", function(){
			let newVal = $(this).val();
			let oldVal = $(this).data("prev");
			let currSel = this;

			desempateSelects.forEach(function(otherId){
				let otherEl = $(otherId)[0];
				if(otherEl !== currSel && $(otherId).val() === newVal) {
					$(otherId).val(oldVal);
					$(otherId).data("prev", oldVal);
				}
			});
			$(currSel).data("prev", newVal);
		});
	});

	$("#input_intervalo_unidade").on("change", function(){
		let unidade = $(this).val();
		let maxVal = (unidade === 'dias') ? 365 : 52;
		let $inputInt = $("#input_intervalorodadas");
		$inputInt.attr("max", maxVal);
		let curVal = parseInt($inputInt.val(), 10);
		if (isNaN(curVal) || curVal < 1) {
			$inputInt.val(1);
		} else if (curVal > maxVal) {
			$inputInt.val(maxVal);
		}
	});

	// --- Gerenciador de Datas Individuais por Rodada / Fase (Estilo Scheduler) ---
	window.datasRodadasState = <?php echo json_encode($datasRodadasCfg); ?>;
	if (!window.datasRodadasState || typeof window.datasRodadasState !== 'object') {
		window.datasRodadasState = { modo: 'automatico', rodadas: {}, fases: {}, bloqueios: [] };
	}
	if (!window.datasRodadasState.rodadas || Array.isArray(window.datasRodadasState.rodadas)) {
		window.datasRodadasState.rodadas = {};
	}
	if (!window.datasRodadasState.fases || Array.isArray(window.datasRodadasState.fases)) {
		window.datasRodadasState.fases = {};
	}
	if (!Array.isArray(window.datasRodadasState.bloqueios)) {
		window.datasRodadasState.bloqueios = [];
	}

	function isDateBlockedClient(ymd) {
		if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return false;
		let blqs = (window.datasRodadasState && Array.isArray(window.datasRodadasState.bloqueios)) ? window.datasRodadasState.bloqueios : [];
		for (let i = 0; i < blqs.length; i++) {
			let b = blqs[i];
			if (!b || !b.inicio) continue;
			let fim = b.fim || b.inicio;
			if (ymd >= b.inicio && ymd <= fim) {
				return true;
			}
		}
		return false;
	}

	function formatBrYmd(ymd) {
		if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return ymd || '';
		let p = ymd.split('-');
		return p[2] + '/' + p[1] + '/' + p[0];
	}

	function getCalendarBaseYear() {
		let rawStart = $("#input_datainicial").val();
		if (rawStart && /^(\d{4})-\d{2}-\d{2}$/.test(rawStart)) {
			return parseInt(rawStart.substring(0, 4), 10);
		}
		return <?php echo (is_numeric($ano_competicao) && intval($ano_competicao) >= 1900) ? intval($ano_competicao) : intval(date('Y')); ?>;
	}

	function renderDatasBloqueadas() {
		let $list = $("#lista_datas_bloqueadas");
		let blqs = (window.datasRodadasState && Array.isArray(window.datasRodadasState.bloqueios)) ? window.datasRodadasState.bloqueios : [];
		$list.empty();
		$("#contador_datas_bloqueadas").text(blqs.length + " bloqueio(s)");

		if (blqs.length === 0) {
			$list.append('<span class="bloqueio-empty">Nenhuma data bloqueada. Use os atalhos acima ou adicione feriados/recessos manualmente.</span>');
			return;
		}

		blqs.forEach(function(b, idx){
			let textData = (!b.fim || b.fim === b.inicio)
				? formatBrYmd(b.inicio)
				: (formatBrYmd(b.inicio) + ' a ' + formatBrYmd(b.fim));
			let $chip = $('<div class="bloqueio-chip"></div>');
			$chip.append($('<span class="bloqueio-chip-datas"></span>').text(textData));
			if (b.label) {
				$chip.append($('<span class="bloqueio-chip-label"></span>').text(b.label));
			}
			let $btnRem = $('<button type="button" class="btn-remover-bloqueio" title="Remover bloqueio"><span class="material-symbols-outlined" style="font-size: 1rem;">close</span></button>').attr('data-idx', idx);
			$chip.append($btnRem);
			$list.append($chip);
		});
	}

	function addBlockedRange(inicio, fim, label) {
		if (!inicio || !/^\d{4}-\d{2}-\d{2}$/.test(inicio)) {
			alert("Informe uma data de início válida para o bloqueio.");
			return false;
		}
		let end = (fim && /^\d{4}-\d{2}-\d{2}$/.test(fim)) ? fim : inicio;
		let start = inicio;
		if (end < start) {
			let tmp = start;
			start = end;
			end = tmp;
		}
		let cleanLabel = (label || '').trim().substring(0, 60);

		let blqs = window.datasRodadasState.bloqueios;
		let found = false;
		for (let i = 0; i < blqs.length; i++) {
			if (blqs[i].inicio === start && (blqs[i].fim || blqs[i].inicio) === end) {
				if (!blqs[i].label && cleanLabel) {
					blqs[i].label = cleanLabel;
				}
				found = true;
				break;
			}
		}
		if (!found) {
			blqs.push({ inicio: start, fim: end, label: cleanLabel });
			blqs.sort(function(a, b){
				if (a.inicio !== b.inicio) return a.inicio < b.inicio ? -1 : 1;
				let fa = a.fim || a.inicio;
				let fb = b.fim || b.inicio;
				return fa < fb ? -1 : (fa > fb ? 1 : 0);
			});
		}

		renderDatasBloqueadas();
		if (($('input[name="input_modo_calendario"]:checked').val() || 'automatico') === 'personalizado') {
			renderDatasRodadas();
		}
		return true;
	}

	$("#btn_add_bloqueio").on("click", function(){
		let inicio = $("#bloqueio_inicio").val();
		let fim = $("#bloqueio_fim").val();
		let label = $("#bloqueio_label").val();
		if (addBlockedRange(inicio, fim, label)) {
			$("#bloqueio_inicio").val('');
			$("#bloqueio_fim").val('');
			$("#bloqueio_label").val('');
		}
	});

	$("#btn_preset_natal").on("click", function(){
		let y = getCalendarBaseYear();
		addBlockedRange(y + "-12-24", y + "-12-26", "Natal");
	});

	$("#btn_preset_anonovo").on("click", function(){
		let y = getCalendarBaseYear();
		addBlockedRange(y + "-12-31", (y + 1) + "-01-02", "Ano Novo");
	});

	$("#btn_preset_recesso").on("click", function(){
		let y = getCalendarBaseYear();
		addBlockedRange(y + "-12-23", (y + 1) + "-01-02", "Recesso Fim de Ano");
	});

	$(document).on("click", ".btn-remover-bloqueio", function(){
		let idx = parseInt($(this).attr("data-idx"), 10);
		if (isNaN(idx) || idx < 0 || idx >= window.datasRodadasState.bloqueios.length) return;
		window.datasRodadasState.bloqueios.splice(idx, 1);
		renderDatasBloqueadas();
		if (($('input[name="input_modo_calendario"]:checked').val() || 'automatico') === 'personalizado') {
			renderDatasRodadas();
		}
	});

	function parseYmdUtc(ymd) {
		if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
		let parts = ymd.split('-');
		let dt = new Date(Date.UTC(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10)));
		if (isNaN(dt.getTime())) return null;
		return dt;
	}

	function formatYmdUtc(dt) {
		let y = dt.getUTCFullYear();
		let m = String(dt.getUTCMonth() + 1).padStart(2, '0');
		let d = String(dt.getUTCDate()).padStart(2, '0');
		return y + '-' + m + '-' + d;
	}

	function addDaysYmd(ymd, days) {
		let dt = parseYmdUtc(ymd);
		if (!dt) return '';
		dt.setUTCDate(dt.getUTCDate() + days);
		return formatYmdUtc(dt);
	}

	function diffDaysYmd(fromYmd, toYmd) {
		let a = parseYmdUtc(fromYmd);
		let b = parseYmdUtc(toYmd);
		if (!a || !b) return 0;
		return Math.round((b.getTime() - a.getTime()) / 86400000);
	}

	function weekdayShortYmd(ymd) {
		let dt = parseYmdUtc(ymd);
		if (!dt) return '--';
		const dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
		return dias[dt.getUTCDay()];
	}

	function getAllowedWeekdaysFromUI() {
		let arr = [];
		$(".chk_dia_semana:checked").each(function(){
			let v = parseInt($(this).val(), 10);
			if (!isNaN(v)) arr.push(v);
		});
		return arr;
	}

	function findNextValidUtcDate(utcDate, allowedDays, inclusive) {
		let dt = new Date(utcDate.getTime());
		if (!inclusive) {
			dt.setUTCDate(dt.getUTCDate() + 1);
		}
		let hasAllowed = (allowedDays && allowedDays.length > 0);
		let hasBlocks = (window.datasRodadasState && Array.isArray(window.datasRodadasState.bloqueios) && window.datasRodadasState.bloqueios.length > 0);
		if (!hasAllowed && !hasBlocks) {
			return dt;
		}
		for (let i = 0; i < 366; i++) {
			let weekdayOk = !hasAllowed || (allowedDays.indexOf(dt.getUTCDay()) !== -1);
			let notBlocked = !isDateBlockedClient(formatYmdUtc(dt));
			if (weekdayOk && notBlocked) {
				return dt;
			}
			dt.setUTCDate(dt.getUTCDate() + 1);
		}
		return dt;
	}

	function getIntervalDaysFromUI() {
		let val = parseInt($("#input_intervalorodadas").val(), 10) || 1;
		if (val < 1) val = 1;
		let unidade = $("#input_intervalo_unidade").val() || 'semanas';
		return (unidade === 'dias') ? val : (val * 7);
	}

	function getCustomDateValue(tipo, chave) {
		if (tipo === 'rodada') {
			return window.datasRodadasState.rodadas[chave] || '';
		}
		return window.datasRodadasState.fases[chave] || '';
	}

	function setCustomDateValue(tipo, chave, val) {
		let target = (tipo === 'rodada') ? window.datasRodadasState.rodadas : window.datasRodadasState.fases;
		if (val && /^\d{4}-\d{2}-\d{2}$/.test(val)) {
			target[chave] = val;
		} else {
			delete target[chave];
		}
	}

	function addKnockoutPhasesToList(list, startBracketSize, idaVolta, finalUnica, grupoLabel) {
		const sizesOrder = [128, 64, 32, 16, 8, 4, 2];
		const metaMap = {
			128: { id: 11, nome: '64-avos de Final' },
			64:  { id: 10, nome: '32-avos de Final' },
			32:  { id: 9,  nome: '16-avos de Final' },
			16:  { id: 3,  nome: 'Oitavas de Final' },
			8:   { id: 4,  nome: 'Quartas de Final' },
			4:   { id: 5,  nome: 'Semifinal' },
			2:   { id: 8,  nome: 'Final' }
		};
		let started = false;
		sizesOrder.forEach(function(sz){
			if (sz === startBracketSize) started = true;
			if (!started) return;
			let meta = metaMap[sz];
			let isFinal = (meta.id === 8);
			let temVoltaFase = idaVolta && !(isFinal && finalUnica);
			if (temVoltaFase) {
				list.push({ tipo: 'fase', chave: meta.id + '_ida', label: meta.nome + ' - Ida', grupoLabel: grupoLabel });
				list.push({ tipo: 'fase', chave: meta.id + '_volta', label: meta.nome + ' - Volta', grupoLabel: grupoLabel });
			} else {
				list.push({ tipo: 'fase', chave: meta.id + '_ida', label: meta.nome, grupoLabel: grupoLabel });
			}
		});
	}

	function calcularEstruturaRodadas() {
		let list = [];
		let tipoComp = $("#input_tipocompeticao").val();
		let numTeams = Math.max(2, parseInt($("#input_numerotimes").val(), 10) || 2);

		if (tipoComp == "2") {
			let turnos = Math.max(1, Math.min(4, parseInt($("#input_turnospontoscorridos").val(), 10) || 2));
			let rodadasTurno = (numTeams % 2 === 0) ? (numTeams - 1) : numTeams;
			let totalRodadas = rodadasTurno * turnos;
			for (let r = 1; r <= totalRodadas; r++) {
				list.push({
					tipo: 'rodada',
					chave: String(r),
					label: 'Rodada ' + r,
					grupoLabel: 'Pontos Corridos'
				});
			}
		} else if (tipoComp == "1") {
			let bracketSize = 2;
			while (bracketSize < numTeams && bracketSize < 128) {
				bracketSize *= 2;
			}
			let idaVolta = ($("#input_matamata_formato").val() == "1");
			let finalUnica = $("#input_finalunica_matamata").is(":checked");
			addKnockoutPhasesToList(list, bracketSize, idaVolta, finalUnica, 'Mata-Mata');
		} else if (tipoComp == "3") {
			let nPorDiv = Math.max(2, Math.floor(numTeams / 4));
			let rodadasDivTurno = (nPorDiv % 2 === 0) ? (nPorDiv - 1) : nPorDiv;
			let totalRodReg = (rodadasDivTurno * 2) + (2 * nPorDiv);
			for (let r = 1; r <= totalRodReg; r++) {
				list.push({
					tipo: 'rodada',
					chave: String(r),
					label: 'Rodada ' + r,
					grupoLabel: 'Temporada Regular'
				});
			}
			list.push({ tipo: 'fase', chave: '4_ida', label: 'Semifinais de Conferência', grupoLabel: 'Playoffs' });
			list.push({ tipo: 'fase', chave: '5_ida', label: 'Finais de Conferência', grupoLabel: 'Playoffs' });
			list.push({ tipo: 'fase', chave: '8_ida', label: 'Grande Final', grupoLabel: 'Playoffs' });
		} else if (tipoComp == "4") {
			let rodadasF1 = (numTeams % 2 === 0) ? (numTeams - 1) : numTeams;
			for (let r = 1; r <= rodadasF1; r++) {
				list.push({
					tipo: 'rodada',
					chave: String(r),
					label: 'Rodada ' + r,
					grupoLabel: '1ª Fase (Geral)'
				});
			}
			let metade = Math.max(2, Math.floor(numTeams / 2));
			let turnosSplit = parseInt($("#input_split_turnos").val(), 10) === 2 ? 2 : 1;
			let rodadasTurnoF2 = (metade % 2 === 0) ? (metade - 1) : metade;
			let totalRodadasF2 = rodadasTurnoF2 * turnosSplit;
			for (let r2 = 1; r2 <= totalRodadasF2; r2++) {
				let rNum = rodadasF1 + r2;
				list.push({
					tipo: 'rodada',
					chave: String(rNum),
					label: 'Rodada ' + rNum,
					grupoLabel: '2ª Fase (Split)'
				});
			}
		} else {
			let numGrupos = Math.max(1, parseInt($("#input_numgrupos").val(), 10) || 4);
			let timesPorGrupo = Math.max(2, parseInt($("#input_timesporgrupo").val(), 10) || 4);
			let capGrupos = numGrupos * timesPorGrupo;

			if (numTeams > capGrupos) {
				let prelimIdaVolta = ($("#input_preliminar_formato").val() == "1");
				if (prelimIdaVolta) {
					list.push({ tipo: 'fase', chave: 'preliminar_ida', label: 'Preliminar - Ida', grupoLabel: 'Preliminar' });
					list.push({ tipo: 'fase', chave: 'preliminar_volta', label: 'Preliminar - Volta', grupoLabel: 'Preliminar' });
				} else {
					list.push({ tipo: 'fase', chave: 'preliminar_ida', label: 'Fase Preliminar', grupoLabel: 'Preliminar' });
				}
			}

			let turnosGrupos = ($("#input_turnosgrupos").val() == "0") ? 1 : 2;
			let rodadasPorTurno = (timesPorGrupo % 2 === 0) ? (timesPorGrupo - 1) : timesPorGrupo;
			let totalRodadasGrupos = rodadasPorTurno * turnosGrupos;
			for (let r = 1; r <= totalRodadasGrupos; r++) {
				list.push({
					tipo: 'rodada',
					chave: String(r),
					label: 'Rodada ' + r,
					grupoLabel: 'Fase de Grupos'
				});
			}

			let classificados = Math.min(capGrupos, numGrupos * 2);
			if (classificados < 2) classificados = 2;
			let bracketSize = 2;
			while (bracketSize < classificados && bracketSize < 128) {
				bracketSize *= 2;
			}
			let mmIdaVolta = ($("#input_matamata_formato_misto").val() == "1");
			let finalUnicaMisto = $("#input_finalunica").is(":checked");
			addKnockoutPhasesToList(list, bracketSize, mmIdaVolta, finalUnicaMisto, 'Mata-Mata');
		}

		return list;
	}

	function renderDatasRodadas() {
		let $list = $("#lista_datas_rodadas");
		let items = calcularEstruturaRodadas();
		$list.empty();

		let definedCount = 0;
		let prevValidDate = '';

		items.forEach(function(item, idx){
			let val = getCustomDateValue(item.tipo, item.chave);
			if (val) definedCount++;

			let isOutOfOrder = (val !== '' && prevValidDate !== '' && val < prevValidDate);
			let isBlocked = (val !== '' && isDateBlockedClient(val));
			if (val !== '') {
				prevValidDate = val;
			}

			let $row = $('<div class="data-rodada-row"></div>')
				.attr('data-idx', idx)
				.attr('data-tipo', item.tipo)
				.attr('data-chave', item.chave);
			if (isOutOfOrder || isBlocked) {
				$row.addClass('has-warning');
			}

			let $labelWrap = $('<div class="data-rodada-label-wrap"></div>');
			let $badge = $('<span class="data-rodada-badge"></span>').text(item.grupoLabel);
			if (item.tipo === 'fase') {
				$badge.addClass('badge-fase');
			}
			let $lbl = $('<span class="data-rodada-label"></span>').text(item.label);
			$labelWrap.append($badge).append($lbl);

			let $controls = $('<div class="data-rodada-controls"></div>');
			let $dateInput = $('<input type="date" class="input-data-rodada">')
				.val(val)
				.attr('data-prev-date', val);
			let $weekday = $('<span class="data-rodada-dia-semana"></span>').text(weekdayShortYmd(val));

			$controls.append($dateInput).append($weekday);

			if (isOutOfOrder) {
				let $warn = $('<span class="data-rodada-alerta"><span class="material-symbols-outlined" style="font-size:0.95rem;">warning</span> Anterior à rodada prévia</span>');
				$controls.append($warn);
			}
			if (isBlocked) {
				let $warnBlk = $('<span class="data-rodada-alerta"><span class="material-symbols-outlined" style="font-size:0.95rem;">event_busy</span> Cai em data bloqueada</span>');
				$controls.append($warnBlk);
			}

			if (idx < items.length - 1) {
				let $btnShift = $('<button type="button" class="btn-propagar-rodada" title="Deslocar rodadas seguintes em cascata"><span class="material-symbols-outlined" style="font-size:1.1rem;">event_repeat</span></button>');
				$controls.append($btnShift);
			}

			$row.append($labelWrap).append($controls);
			$list.append($row);
		});

		$("#contador_datas_rodadas").text(definedCount + " / " + items.length + " datas definidas");
	}

	function toggleModoCalendarioUI() {
		let modo = $('input[name="input_modo_calendario"]:checked').val() || 'automatico';
		window.datasRodadasState.modo = modo;
		$('.calendario-modo-card').removeClass('active');
		$('input[name="input_modo_calendario"]:checked').closest('.calendario-modo-card').addClass('active');

		if (modo === 'personalizado') {
			$("#hint_regra_base_custom").slideDown(150);
			$("#secao_datas_rodadas").slideDown(200);
			renderDatasRodadas();
		} else {
			$("#hint_regra_base_custom").slideUp(150);
			$("#secao_datas_rodadas").slideUp(200);
		}
	}

	$('input[name="input_modo_calendario"]').on("change", function(){
		toggleModoCalendarioUI();
	});

	$("#input_numerotimes, #input_tipocompeticao, #input_numgrupos, #input_timesporgrupo, #input_preliminar_formato, #input_turnosgrupos, #input_matamata_formato_misto, #input_finalunica, #input_matamata_formato, #input_finalunica_matamata, #input_turnospontoscorridos, #input_split_turnos").on("change input", function(){
		if (($('input[name="input_modo_calendario"]:checked').val() || 'automatico') === 'personalizado') {
			renderDatasRodadas();
		}
	});

	$(document).on("change", ".input-data-rodada", function(){
		let $input = $(this);
		let $row = $input.closest(".data-rodada-row");
		let tipo = $row.attr("data-tipo");
		let chave = $row.attr("data-chave");
		let newVal = $input.val();
		let prevVal = $input.attr("data-prev-date") || '';

		setCustomDateValue(tipo, chave, newVal);

		let delta = (prevVal && newVal) ? diffDaysYmd(prevVal, newVal) : 0;
		renderDatasRodadas();

		if (delta !== 0) {
			let idx = $row.attr("data-idx");
			let $newRow = $('#lista_datas_rodadas .data-rodada-row[data-idx="' + idx + '"]');
			$newRow.attr("data-last-delta", delta);
			$newRow.find(".btn-propagar-rodada").addClass("has-delta").attr("title", "Deslocar rodadas seguintes em " + (delta > 0 ? "+" + delta : delta) + " dia(s)");
		}
	});

	$(document).on("click", ".btn-propagar-rodada", function(){
		let $row = $(this).closest(".data-rodada-row");
		let idx = parseInt($row.attr("data-idx"), 10);
		let items = calcularEstruturaRodadas();
		if (isNaN(idx) || idx < 0 || idx >= items.length) return;

		let curItem = items[idx];
		let curDate = getCustomDateValue(curItem.tipo, curItem.chave);
		if (!curDate) {
			alert("Defina primeiro uma data para esta rodada/fase antes de deslocar as seguintes.");
			return;
		}

		let lastDelta = parseInt($row.attr("data-last-delta"), 10);
		let defaultShift = (!isNaN(lastDelta) && lastDelta !== 0) ? lastDelta : getIntervalDaysFromUI();
		let resp = prompt("Deslocar todas as rodadas/fases seguintes em quantos dias? (use valor negativo para antecipar)", String(defaultShift));
		if (resp === null) return;

		let shiftDays = parseInt(resp, 10);
		if (isNaN(shiftDays) || shiftDays === 0) return;

		let intervalDays = getIntervalDaysFromUI();
		let allowedDays = getAllowedWeekdaysFromUI();
		let runningDate = curDate;

		for (let j = idx + 1; j < items.length; j++) {
			let nextItem = items[j];
			let existing = getCustomDateValue(nextItem.tipo, nextItem.chave);
			if (existing) {
				let shifted = addDaysYmd(existing, shiftDays);
				setCustomDateValue(nextItem.tipo, nextItem.chave, shifted);
				runningDate = shifted;
			} else {
				let baseNext = parseYmdUtc(addDaysYmd(runningDate, intervalDays));
				if (baseNext) {
					let snapped = formatYmdUtc(findNextValidUtcDate(baseNext, allowedDays, true));
					setCustomDateValue(nextItem.tipo, nextItem.chave, snapped);
					runningDate = snapped;
				}
			}
		}

		renderDatasRodadas();
	});

	$("#btn_preencher_datas_regra").on("click", function(){
		let items = calcularEstruturaRodadas();
		if (items.length === 0) return;

		let rawStart = $("#input_datainicial").val();
		let startDt = rawStart ? parseYmdUtc(rawStart) : null;
		if (!startDt) {
			let now = new Date();
			startDt = new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));
		}

		let allowedDays = getAllowedWeekdaysFromUI();
		let intervalDays = getIntervalDaysFromUI();
		let currentDt = findNextValidUtcDate(startDt, allowedDays, true);

		items.forEach(function(item, idx){
			if (idx > 0) {
				let nextDt = new Date(currentDt.getTime());
				nextDt.setUTCDate(nextDt.getUTCDate() + intervalDays);
				currentDt = findNextValidUtcDate(nextDt, allowedDays, true);
			}
			setCustomDateValue(item.tipo, item.chave, formatYmdUtc(currentDt));
		});

		renderDatasRodadas();
	});

	$("#btn_limpar_datas_rodadas").on("click", function(){
		if (!confirm("Deseja limpar todas as datas personalizadas desta competição?")) {
			return;
		}
		window.datasRodadasState.rodadas = {};
		window.datasRodadasState.fases = {};
		renderDatasRodadas();
	});

	$("#btn_reaplicar_datas_jogos").on("click", function(){
		if (!confirm("Deseja aplicar as datas configuradas aos jogos já gerados e ainda pendentes? Jogos que já foram simulados NÃO serão alterados.")) {
			return;
		}

		let diasArr = [];
		$(".chk_dia_semana:checked").each(function(){
			diasArr.push($(this).val());
		});

		let payloadDatas = {
			modo: $('input[name="input_modo_calendario"]:checked').val() || 'automatico',
			rodadas: window.datasRodadasState.rodadas || {},
			fases: window.datasRodadasState.fases || {},
			bloqueios: Array.isArray(window.datasRodadasState.bloqueios) ? window.datasRodadasState.bloqueios : []
		};

		let $btn = $(this);
		$btn.prop("disabled", true);

		$.ajax({
			method: "POST",
			url: "/competicoes/reaplicar_datas_rodadas.php",
			dataType: "json",
			data: {
				id_competicao: idCompeticao,
				data_inicial: $("#input_datainicial").val(),
				max_jogos_dia: $("#input_maxjogosdia").val(),
				dias_semana: diasArr.join(','),
				intervalo_rodadas: $("#input_intervalorodadas").val(),
				intervalo_unidade: $("#input_intervalo_unidade").val() || 'semanas',
				horarios_jogos: $("#input_horariosjogos").val(),
				datas_rodadas: JSON.stringify(payloadDatas)
			}
		}).done(function(res){
			$btn.prop("disabled", false);
			if (res && res.success) {
				alert("Datas reaplicadas com sucesso!\nJogos atualizados: " + (res.atualizados || 0) + "\nJogos simulados preservados: " + (res.simulados_preservados || 0));
			} else {
				alert("Não foi possível reaplicar as datas: " + ((res && res.error) ? res.error : "Erro desconhecido."));
			}
		}).fail(function(){
			$btn.prop("disabled", false);
			alert("Erro de conexão ao tentar reaplicar as datas dos jogos.");
		});
	});

	renderDatasBloqueadas();
	if (($('input[name="input_modo_calendario"]:checked').val() || 'automatico') === 'personalizado') {
		renderDatasRodadas();
	}

	$('#salvar').click(function(){
		var formData = new FormData();
		
		let numero_times = parseInt($("#input_numerotimes").val()) || 2;
		let data_limite = $("#input_datalimite").val();
		let subir_live = $("#input_subirjogoslive").prop("checked") * 1;
		let sorteio = $("#input_sorteio").val();
		let gol_fora = $("#input_golfora").prop("checked") * 1;
		let tipo_competicao = $("#input_tipocompeticao").val();
		let num_grupos = parseInt($("#input_numgrupos").val()) || 4;
		let times_por_grupo = parseInt($("#input_timesporgrupo").val()) || 4;
		
		let final_unica = 0;
		let tipo_preliminar = 1;
		let turnos_pontos_corridos = 2;

		if (tipo_competicao == "0") { // Misto
			let capGrupos = num_grupos * times_por_grupo;
			if (capGrupos > numero_times) {
				alert("Atenção: O número total de vagas nos grupos (" + num_grupos + " grupos x " + times_por_grupo + " times = " + capGrupos + ") não pode ser maior que o número total de times da competição (" + numero_times + "). Por favor, ajuste o número de grupos ou times por grupo.");
				return false;
			}
			turnos_pontos_corridos = parseInt($("#input_turnosgrupos").val()) == 0 ? 1 : 2; // 1 = 1 turno (apenas ida), 2 = 2 turnos (ida e volta)
			tipo_preliminar = parseInt($("#input_preliminar_formato").val()) || 0; // 0 = apenas ida, 1 = ida e volta
			final_unica = $("#input_finalunica").prop("checked") * 1;
		} else if (tipo_competicao == "1") { // Mata-Mata
			tipo_preliminar = parseInt($("#input_matamata_formato").val()) || 0; // 0 = apenas ida, 1 = ida e volta
			final_unica = $("#input_finalunica_matamata").prop("checked") * 1;
		} else if (tipo_competicao == "2") { // Pontos Corridos
			turnos_pontos_corridos = parseInt($("#input_turnospontoscorridos").val()) || 2;
		} else if (tipo_competicao == "3") { // Conferências + Playoffs
			if (numero_times < 8 || numero_times % 4 !== 0) {
				alert("Atenção: No formato Conferências + Playoffs, o número de times deve ser múltiplo de 4 e no mínimo 8 (ex: 8, 12, 16, 20, 24).");
				return false;
			}
			tipo_preliminar = 0; // Jogo único nos playoffs
			final_unica = 1;
		} else if (tipo_competicao == "4") { // Pontos Corridos com Split
			if (numero_times < 4 || numero_times % 2 !== 0) {
				alert("Atenção: No formato Pontos Corridos com Split, o número de times deve ser par e no mínimo 4.");
				return false;
			}
			turnos_pontos_corridos = 1;
		}

		let configFormatoPayload = {
			conferencias: {
				"1": {
					nome: ($("#input_conf1_nome").val() || "Conferência Leste").trim(),
					divisoes: {
						A: ($("#input_conf1_divA").val() || "Divisão A").trim(),
						B: ($("#input_conf1_divB").val() || "Divisão B").trim()
					}
				},
				"2": {
					nome: ($("#input_conf2_nome").val() || "Conferência Oeste").trim(),
					divisoes: {
						C: ($("#input_conf2_divC").val() || "Divisão C").trim(),
						D: ($("#input_conf2_divD").val() || "Divisão D").trim()
					}
				}
			},
			cruzamento_interconf: $("#input_conf_cruzamento").val() || "padrao",
			final_mando: $("#input_conf_final_mando").val() || "neutro",
			avanco_automatico: (tipo_competicao == "3")
				? ($("#input_conf_avanco_auto").is(":checked") ? 1 : 0)
				: ($("#input_split_avanco_auto").is(":checked") ? 1 : 0),
			turnos_pos_split: parseInt($("#input_split_turnos").val(), 10) === 2 ? 2 : 1
		};

		let criterio_desempate = $("#input_criteriosdesempate").val();
		let criterio_desempate_final = $("#input_criteriosdesempatefinal").val();
		let criterio_suspensao = $("#input_criteriossuspensao").val();
		let zerar_amarelos = $("#input_zeraamarelos").val();
		let expulso_dois_amarelos = $("#input_expulso_dois_amarelos").val();
		let permitir_alteracoes = $("#input_permitiralteracoes").prop("checked") * 1;
		let inicio_alteracoes = $("#input_datainicioalteracoes").val();
		let fim_alteracoes = $("#input_datafimalteracoes").val();
		let numero_alteracoes = $("#input_numeroalteracoes").val();
		if(numero_alteracoes == "") numero_alteracoes = 0;

		let data_inicial = $("#input_datainicial").val();
		
		// Validação das datas de alterações de elenco
		if (permitir_alteracoes == 1) {
			if (inicio_alteracoes !== "" && data_inicial !== "" && inicio_alteracoes < data_inicial) {
				alert("Atenção: A data de início das alterações de elenco (" + inicio_alteracoes + ") deve ser posterior ou igual à data de início da competição (" + data_inicial + ").");
				return false;
			}
			if (inicio_alteracoes !== "" && fim_alteracoes !== "" && fim_alteracoes < inicio_alteracoes) {
				alert("Atenção: A data de término das alterações de elenco (" + fim_alteracoes + ") deve ser posterior ou igual à data de início das alterações (" + inicio_alteracoes + ").");
				return false;
			}
		}

		let max_jogos_dia = $("#input_maxjogosdia").val();
		let intervalo_rodadas = $("#input_intervalorodadas").val();
		let intervalo_unidade = $("#input_intervalo_unidade").val() || 'semanas';
		let horarios_jogos = $("#input_horariosjogos").val();
		let dias_semana_arr = [];
		$(".chk_dia_semana:checked").each(function(){
			dias_semana_arr.push($(this).val());
		});
		let dias_semana = dias_semana_arr.join(',');

		let estadios_times = $("#input_estadiostimes").prop("checked") * 1;
		let capacidade_minima_estadio = parseInt($("#input_capacidade_minima_estadio").val()) || 0;
		let capacidade_minima_final = parseInt($("#input_capacidade_minima_final").val()) || 0;
		let selectedArbsCheck = $("#select_arbitros").val() || [];
		if (selectedArbsCheck.length === 0) {
			alert("Atenção: É obrigatório incluir pelo menos um árbitro na competição. Sem árbitros cadastrados, as partidas não podem ser simuladas.");
			$('html, body').animate({
				scrollTop: $("#select_arbitros").offset().top - 120
			}, 300);
			$("#select_arbitros").select2('open');
			return false;
		}
		
		let desempate_grupos = [
			$("#desempate_grupo_1").val(),
			$("#desempate_grupo_2").val(),
			$("#desempate_grupo_3").val(),
			$("#desempate_grupo_4").val()
		].join(',');

		let ptsVitRaw = parseInt($("#input_pontos_vitoria").val(), 10);
		let ptsEmpRaw = parseInt($("#input_pontos_empate").val(), 10);
		let pontos_vitoria = isNaN(ptsVitRaw) ? 3 : Math.max(0, Math.min(20, ptsVitRaw));
		let pontos_empate = isNaN(ptsEmpRaw) ? 1 : Math.max(0, Math.min(20, ptsEmpRaw));

		// Opções e Parâmetros Hexacolor
		let hexa_balizamento = $("#input_hexa_balizamento").val();
		let hexa_subs = $("#input_hexa_subs").val();
		let hexa_paradas = $("#input_hexa_paradas").val();
		let hexa_sub_extra = $("#input_hexa_sub_extra").prop("checked") * 1;
		let hexa_var = $("#input_hexa_var").prop("checked") * 1;
		let hexa_limitar_lesoes = $("#input_hexa_limitar_lesoes").prop("checked") * 1;
		let hexa_tempo_limite = $("#input_hexa_tempo_limite").val();
		let hexa_cor1 = $("#input_hexa_cor1").val();
		let hexa_cor2 = $("#input_hexa_cor2").val();
		let hexa_cor3 = $("#input_hexa_cor3").val();

		let hexa_gols = $("#input_hexa_gols").val();
		let hexa_faltas = $("#input_hexa_faltas").val();
		let hexa_impedimentos = $("#input_hexa_impedimentos").val();
		let hexa_cartoes = $("#input_hexa_cartoes").val();
		let hexa_estilo = $("#input_hexa_estilo").val();
		let hexa_bandeiras = $("#input_hexa_bandeiras").prop("checked") * 1;
	
		let tipo_times = $('input[name="input_tipotimes"]:checked').val() || 0;
		let campeonato_ranking = $("#input_campeonato_ranking").val() || 10;

		formData.append('numero_times',numero_times);
		formData.append('tipo_times',tipo_times);
		formData.append('campeonato_ranking',campeonato_ranking);
		formData.append('data_limite',data_limite);
		formData.append('subir_live',subir_live);
		formData.append('sorteio',sorteio);
		formData.append('gol_fora',gol_fora);
		formData.append('final_unica',final_unica);
		formData.append('tipo_competicao',tipo_competicao);
		formData.append('num_grupos',num_grupos);
		formData.append('times_por_grupo',times_por_grupo);
		formData.append('tipo_preliminar',tipo_preliminar);
		formData.append('turnos_pontos_corridos',turnos_pontos_corridos);
		formData.append('criterio_desempate',criterio_desempate);
		formData.append('criterio_desempate_final',criterio_desempate_final);
		formData.append('criterio_suspensao',criterio_suspensao);
		formData.append('zerar_amarelos',zerar_amarelos);
		formData.append('expulso_dois_amarelos',expulso_dois_amarelos);
		formData.append('permitir_alteracoes',permitir_alteracoes);
		formData.append('inicio_alteracoes',inicio_alteracoes);
		formData.append('fim_alteracoes',fim_alteracoes);
		formData.append('numero_alteracoes',numero_alteracoes);
		formData.append('id_competicao',idCompeticao);
		formData.append('estadios_times',estadios_times);
		formData.append('capacidade_minima_estadio',capacidade_minima_estadio);
		formData.append('capacidade_minima_final',capacidade_minima_final);
		formData.append('desempate_grupos',desempate_grupos);
		formData.append('pontos_vitoria',pontos_vitoria);
		formData.append('pontos_empate',pontos_empate);
		formData.append('data_inicial',data_inicial);
		formData.append('max_jogos_dia',max_jogos_dia);
		formData.append('dias_semana',dias_semana);
		formData.append('intervalo_rodadas',intervalo_rodadas);
		formData.append('intervalo_unidade',intervalo_unidade);
		formData.append('horarios_jogos',horarios_jogos);

		let datasRodadasPayload = {
			modo: $('input[name="input_modo_calendario"]:checked').val() || 'automatico',
			rodadas: (window.datasRodadasState && window.datasRodadasState.rodadas) ? window.datasRodadasState.rodadas : {},
			fases: (window.datasRodadasState && window.datasRodadasState.fases) ? window.datasRodadasState.fases : {},
			bloqueios: (window.datasRodadasState && Array.isArray(window.datasRodadasState.bloqueios)) ? window.datasRodadasState.bloqueios : []
		};
		formData.append('datas_rodadas', JSON.stringify(datasRodadasPayload));
		formData.append('config_formato', JSON.stringify(configFormatoPayload));

		// Zonas e Cores da Tabela
		let zonasList = syncZonasFromUI();
		formData.append('zonas_tabela', JSON.stringify(zonasList));

		// Hexacolor
		formData.append('hexa_balizamento', hexa_balizamento);
		formData.append('hexa_subs', hexa_subs);
		formData.append('hexa_paradas', hexa_paradas);
		formData.append('hexa_sub_extra', hexa_sub_extra);
		formData.append('hexa_var', hexa_var);
		formData.append('hexa_limitar_lesoes', hexa_limitar_lesoes);
		formData.append('hexa_tempo_limite', hexa_tempo_limite);
		formData.append('hexa_cor1', hexa_cor1);
		formData.append('hexa_cor2', hexa_cor2);
		formData.append('hexa_cor3', hexa_cor3);

		formData.append('hexa_gols', hexa_gols);
		formData.append('hexa_faltas', hexa_faltas);
		formData.append('hexa_impedimentos', hexa_impedimentos);
		formData.append('hexa_cartoes', hexa_cartoes);
		formData.append('hexa_estilo', hexa_estilo);
		formData.append('hexa_bandeiras', hexa_bandeiras);

		// Árbitros selecionados
		let selectedArbs = $("#select_arbitros").val() || [];
		selectedArbs.forEach(function(val) {
			formData.append('arbitros[]', val);
		});

		// Estádios selecionados
		let selectedEsts = $("#select_estadios").val() || [];
		selectedEsts.forEach(function(val) {
			formData.append('estadios[]', val);
		});

		$.ajax({
			method: "POST",
			url: "/competicoes/alteraropcoes.php",
			cache: false,
			contentType: false,
			processData: false,
			data: formData,
			dataType: 'json',
		}).done(function(data) {
			if (data && (data.success === false || data.success === 'false')) {
				alert('Não foi possível salvar as opções: ' + (data.error || 'Erro desconhecido.'));
				return;
			}
			window.location.href = 'competitionstatus.php?id=' + idCompeticao;
		}).fail(function(data) {
			$('#errorbox').html(data.error_msg);
		});
	});
});
</script>


<?php

} else {
  
  echo "Usuário, por favor refaça o login!";
}

require_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
