<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

// include database and object files
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/tecnico.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/jogador.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");

// get database connection
$database = new Database();
$db = $database->getConnection();

// pass connection to objects
$tecnico = new Tecnico($db);
$jogadorObj = new Jogador($db);
$pais = new Pais($db);
$usuario = new Usuario($db);

$feedback_html = '';
if(isset($_SESSION['flash_msg'])){
    $feedback_html = $_SESSION['flash_msg'];
    unset($_SESSION['flash_msg']);
}

// se formulário foi submetido
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['criar'])){
    if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
        if(!empty($_POST['nome']) && !empty($_POST['nascimento']) && !empty($_POST['pais'])){

            $tecnico->nome = $_POST['nome'];
            $tecnico->nascimento = $_POST['nascimento'];
            $tecnico->mentalidade = $_POST['mentalidade'];
            $tecnico->estilo = $_POST['estilo'];
            $tecnico->pais = $_POST['pais'];
            $tecnico->nivel = $_POST['nivel'];
            $tecnico->sexo = $_POST['sexo'];

            $idJogadorVinc = isset($_POST['id_jogador']) ? (int)$_POST['id_jogador'] : 0;
            $jogVincRow = null;
            if ($idJogadorVinc > 0) {
                $userId = (int)($_SESSION['user_id'] ?? 0);
                $isAdmin = (!empty($_SESSION['admin_status']) && (int)$_SESSION['admin_status'] === 1 && empty($_SESSION['impersonated']));
                $stmtJV = $db->prepare("SELECT j.ID, j.disponibilidade, j.data_falecimento, j.foto, p.dono as donoPais, pc.dono as donoClube, cj.clube as idClube
                                        FROM jogador j
                                        LEFT JOIN paises p ON j.Pais = p.id
                                        LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
                                        LEFT JOIN clube c ON c.ID = cj.clube
                                        LEFT JOIN paises pc ON c.Pais = pc.id
                                        WHERE j.ID = ? LIMIT 1");
                $stmtJV->execute([$idJogadorVinc]);
                $jogVincRow = $stmtJV->fetch(PDO::FETCH_ASSOC);

                if (!$jogVincRow) {
                    $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Jogador selecionado para vínculo não encontrado.</div>";
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit;
                }
                if (!$isAdmin && (int)($jogVincRow['donoPais'] ?? 0) !== $userId && (int)($jogVincRow['donoClube'] ?? 0) !== $userId) {
                    $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Você não tem permissão para vincular este jogador.</div>";
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit;
                }
                if ((int)$jogVincRow['disponibilidade'] === -3 || !empty($jogVincRow['data_falecimento'])) {
                    $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Não é possível criar técnico a partir de um jogador falecido.</div>";
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit;
                }
                if ($tecnico->buscarPorIdJogador($idJogadorVinc)) {
                    $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Este jogador já está vinculado a outro técnico.</div>";
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit;
                }

                $tecnico->idJogador = $idJogadorVinc;
                $copiarFoto = isset($_POST['copiar_foto']) ? (int)$_POST['copiar_foto'] : 1;
                if ($copiarFoto === 1 && !empty($jogVincRow['foto'])) {
                    $fotoCopiada = $tecnico->copiarFotoDeJogador($jogVincRow['foto'], $idJogadorVinc);
                    if ($fotoCopiada) {
                        $tecnico->foto = $fotoCopiada;
                    }
                }
            }

            if($tecnico->create(true)){
                if ($idJogadorVinc > 0 && $jogVincRow && !empty($_POST['aposentar_jogador']) && (int)$jogVincRow['disponibilidade'] >= 0) {
                    $jogadorObj->aposentar($idJogadorVinc, (int)($jogVincRow['idClube'] ?? 0));
                }
                $usuario->atualizarAlteracao($_SESSION['user_id']);
                $linkPerfil = "/ligas/coachstatus.php?coach=" . (int)$tecnico->id;
                $_SESSION['flash_msg'] = "<div class='alert alert-success'><span>Técnico inserido com sucesso! <a href='{$linkPerfil}' style='color:#166534; font-weight:700; text-decoration:underline; margin-left:6px;'>Ver perfil</a></span><span class='closebtn'>&times;</span></div>";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit;
            } else {
                $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Houve um erro ao inserir o técnico!</div>";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit;
            }
        } else {
            $_SESSION['flash_msg'] = "<div class='alert alert-danger'><span class='closebtn'>&times;</span>Preencha todos os campos obrigatórios!</div>";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
    }
}

$page_title = "Criar Técnico";
$css_filename = "home_redesign";
$css_login = 'login';
$aux_css = 'home_redesign';
$extra_css = 'criar_tecnico_redesign';
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
?>

<main class="propostas-container">
    <div class="propostas-card">
        <div class="card-header-flex">
            <h2 class="propostas-title">➕ Criar Técnico</h2>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <button type="button" id="btnImportarJogador" class="btn-hexagen-top btn-from-player">
                    <span class="material-symbols-outlined">person_search</span>
                    <span>A partir de Jogador</span>
                </button>
                <button type="button" id="hexagen" class="btn-hexagen-top">
                    <span class="material-symbols-outlined">casino</span>
                    <span>Hexagen</span>
                </button>
                <a href="/usuario/meustecnicos.php" class="btn-voltar">Voltar</a>
            </div>
        </div>

        <?php echo $feedback_html; ?>

        <div id='inscricao'>
            <form method="POST" action='<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>' id="formCriarTecnico">
                <input type="hidden" name="id_jogador" id="idJogadorVinculado" value="">
                <input type="hidden" name="copiar_foto" id="copiarFotoJogador" value="1">

                <div id="bannerJogadorVinculado" class="banner-vinculo-jogador" style="display:none;">
                    <div class="banner-vinculo-texto">
                        <span class="material-symbols-outlined">link</span>
                        <span>Vinculando ao jogador <strong id="nomeJogadorVinculadoBanner"></strong> &mdash; os campos abaixo foram preenchidos com sugestões editáveis.</span>
                    </div>
                    <button type="button" id="btnLimparVinculoJogador" class="btn-limpar-vinculo" title="Remover vínculo">&times;</button>
                </div>
                
                <label for="nomeTecnico">Nome</label>
                <input type='text' name='nome' id='nomeTecnico' class='form-control' required placeholder="Ex: Abel Ferreira" />

                <label for="nascimentoTecnico">Data de Nascimento</label>
                <input type='date' id='nascimentoTecnico' name='nascimento' class='form-control' required />

                <label for="mentalidade">Mentalidade</label>
                <select class='form-control' id='mentalidade' name='mentalidade'>
                    <option value='1'>Retranca</option>
                    <option value='2'>Defensiva</option>
                    <option selected value='3'>Balanceada</option>
                    <option value='4'>Ofensiva</option>
                    <option value='5'>Ataque Total</option>
                </select>

                <label for="estilo">Estilo</label>
                <select class='form-control' id='estilo' name='estilo'>
                    <option value='1'>Explorar contra-ataques</option>
                    <option value='2'>Cadenciar o jogo</option>
                    <option selected value='3'>Neutro</option>
                    <option value='4'>Atacar pelas laterais</option>
                    <option value='5'>Impôr ritmo ofensivo</option>
                </select>

                <label for="nivel">Nível (1 a 10)</label>
                <input type='number' id='nivel' value='6' max='10' min='1' name='nivel' class='form-control' required />

                <label for="sexo">Gênero</label>
                <select class='form-control' id='sexo' name='sexo'>
                    <option value='0'>Masculino</option>
                    <option value='1'>Feminino</option>
                </select>

                <label for="pais">Nacionalidade</label>
                <select class='form-control' id='pais' name='pais' required>
                    <option value=''>Selecione o país...</option>
                    <?php
                    $stmt = $pais->read();
                    while ($row_category = $stmt->fetch(PDO::FETCH_ASSOC)){
                        extract($row_category);
                        echo "<option value='{$id}'>{$nome}</option>";
                    }
                    ?>
                </select>

                <div id="boxAposentarJogador" class="box-aposentar-jogador" style="display:none;">
                    <label class="label-check-vinculo">
                        <input type="checkbox" name="aposentar_jogador" id="aposentarJogadorCheck" value="1" checked>
                        <span>Aposentar automaticamente como jogador (desmarque para atuar simultaneamente como jogador-treinador)</span>
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" name="criar" id="salvar" class="btn">
                        <span class="material-symbols-outlined">add_circle</span> Inserir
                    </button>
                    <button type="reset" name="reset" class="btn">
                        <span class="material-symbols-outlined">restart_alt</span> Limpar
                    </button>
                </div>
            </form>
        </div>
    </div>
</main>

<script>
$(document).ready(function(){
    $(document).on('click', '.closebtn', function(){
        var div = $(this).parent();
        div.fadeOut(300, function(){ $(this).remove(); });
    });

    $("#nivel").on("keydown keyup", function () {
        var val = parseInt($(this).val());
        if (val > 10) $(this).val(10);
        if (val < 1 && $(this).val() !== '') $(this).val(1);
    });

    $("#hexagen").on("click", function(){
        limparVinculoJogador();
        var nacionalidade = $("#pais").val();
        var sexo = $("#sexo").val();

        var formData = {
            'nacionalidade': nacionalidade,
            'sexo': sexo
        };

        $.ajax({
            type: 'POST',
            url: '/ligas/hexagen_tecnico.php',
            data: formData,
            dataType: 'json',
            encode: true
        }).done(function(data) {
            if (data.success) {
                $("#nomeTecnico").val(data.tec_info.nome);
                $("#nascimentoTecnico").val(data.tec_info.nascimento);
                $("#mentalidade").val(data.tec_info.mentalidade);
                $("#estilo").val(data.tec_info.estilo);
                $("#nivel").val(data.tec_info.nivel);
                $("#pais").val(data.tec_info.pais);
            }
        }).fail(function(){
            alert("Não foi possível gerar dados aleatórios no momento.");
        });
    });

    function limparVinculoJogador() {
        $("#idJogadorVinculado").val("");
        $("#bannerJogadorVinculado").hide();
        $("#boxAposentarJogador").hide();
    }

    $("#btnLimparVinculoJogador").on("click", limparVinculoJogador);
    $("#formCriarTecnico").on("reset", function(){
        setTimeout(limparVinculoJogador, 0);
    });

    var buscaCriarTimer = null;
    $("#btnImportarJogador").on("click", function(){
        $("#modalBuscarJogadorCriar").show();
        buscarJogadoresCriar("");
    });
    $("#btnFecharModalJogadorCriar, #btnCancelarModalJogadorCriar").on("click", function(){
        $("#modalBuscarJogadorCriar").hide();
    });
    $("#buscaJogadorCriarInput").on("input", function(){
        var val = $.trim($(this).val());
        clearTimeout(buscaCriarTimer);
        buscaCriarTimer = setTimeout(function(){
            if (val.length === 0 || val.length >= 2) {
                buscarJogadoresCriar(val);
            }
        }, 300);
    });

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    function buscarJogadoresCriar(q) {
        var lista = $("#listaJogadoresCriar");
        lista.html('<p class="carreira-hint">Buscando...</p>');
        $.getJSON('/tecnicos/vincular_jogador.php', {
            action: 'buscar_jogadores',
            somenteMeus: 1,
            q: q
        }).done(function(data){
            if (!data.success || !data.items || data.items.length === 0) {
                lista.html('<p class="carreira-hint">Nenhum jogador elegível encontrado nos seus países/clubes.</p>');
                return;
            }
            lista.empty();
            data.items.forEach(function(item){
                var statusStr = item.disponibilidade === -1 ? 'Aposentado' : (item.clube || 'Sem clube');
                var row = $('<div class="carreira-busca-item"></div>');
                row.html('<div class="carreira-busca-info"><strong>' + escapeHtml(item.nome) + '</strong><small>' + escapeHtml(item.pais) + ' &bull; Nasc.: ' + escapeHtml(item.nascimento_fmt) + ' &bull; ' + escapeHtml(statusStr) + '</small></div><span class="carreira-busca-nivel">Nív. ' + item.nivel + '</span>');
                row.on('click', function(){
                    $("#idJogadorVinculado").val(item.id);
                    $("#nomeJogadorVinculadoBanner").text(item.nome);
                    $("#bannerJogadorVinculado").css('display', 'flex');

                    $("#nomeTecnico").val(item.nome);
                    if (item.nascimento && item.nascimento !== '0000-00-00') {
                        $("#nascimentoTecnico").val(item.nascimento.substring(0, 10));
                    }
                    if (item.idPais > 0) {
                        $("#pais").val(item.idPais);
                    }
                    $("#sexo").val(item.sexo);
                    if (item.sugestao) {
                        $("#nivel").val(item.sugestao.nivel);
                        $("#mentalidade").val(item.sugestao.mentalidade);
                        $("#estilo").val(item.sugestao.estilo);
                    }

                    if (item.disponibilidade >= 0) {
                        $("#aposentarJogadorCheck").prop("checked", true);
                        $("#boxAposentarJogador").show();
                    } else {
                        $("#boxAposentarJogador").hide();
                    }
                    $("#modalBuscarJogadorCriar").hide();
                });
                lista.append(row);
            });
        }).fail(function(){
            lista.html('<p class="carreira-hint">Erro ao carregar jogadores.</p>');
        });
    }
});
</script>

<div id="modalBuscarJogadorCriar" class="modal-carreira-overlay">
    <div class="modal-carreira-box">
        <div class="modal-carreira-header">
            <h3><span class="material-symbols-outlined">person_search</span> Criar Técnico a partir de Jogador</h3>
            <button type="button" id="btnFecharModalJogadorCriar" class="btn-modal-fechar" aria-label="Fechar">&times;</button>
        </div>
        <div class="modal-busca-campo">
            <label for="buscaJogadorCriarInput">Buscar jogador (apenas sem vínculo de técnico)</label>
            <input type="text" id="buscaJogadorCriarInput" placeholder="Digite o nome do jogador..." autocomplete="off">
        </div>
        <div id="listaJogadoresCriar" class="carreira-busca-lista">
            <p class="carreira-hint">Carregando sugestões...</p>
        </div>
        <div class="modal-carreira-actions">
            <button type="button" id="btnCancelarModalJogadorCriar" class="btn-modal-cancelar">Fechar</button>
        </div>
    </div>
</div>

<?php
} else {
    echo "<main class='propostas-container'><div class='propostas-card'><p>Usuário sem permissão para criar técnicos, por favor faça o login.</p></div></main>";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");
?>
