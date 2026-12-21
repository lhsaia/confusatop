<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

include_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$page_title = "Minhas ligas - ".($_SESSION['nomereal'] ?? '');
$css_filename = "home_redesign";
$aux_css = "home_redesign";
$extra_css = "ligas_redesign";
$css_versao = date('h:i:s');
include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin']==true){
?>

<main class="propostas-container">
    <div class="propostas-card">
        <div class="header-actions-container">
            <h2 class="propostas-title">Quadro de Ligas</h2>
            <div class="d-flex" style="gap: 10px;">
                <a href="/ligas/gerenciador/gerenciar_competicoes.php" class="btn-action-primary"><span class="material-symbols-outlined">trophy</span> Minhas Copas</a>
                <a href="/ligas/criar_liga.php" class="btn-action-primary"><span class="material-symbols-outlined">add_circle</span> Criar Liga</a>
            </div>
        </div>
        
        <div id='error_box'></div>
<?php

// page given in URL parameter, default page is one
$page = isset($_GET['page']) ? $_GET['page'] : 1;

// set number of records per page
$records_per_page = 18;

// calculate for the query LIMIT clause
$from_record_num = ($records_per_page * $page) - $records_per_page;

//estabelecer conexão com banco de dados
include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/usuarios.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/time.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/paises.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/liga.php");

$database = new Database();
$db = $database->getConnection();

$usuario = new Usuario($db);
$time = new Time($db);
$pais = new Pais($db);
$liga = new Liga($db);

// query caixa de seleção países desse dono
$stmtPais = $pais->read($_SESSION['user_id']);
$listaPaises = array();
while ($row_pais = $stmtPais->fetch(PDO::FETCH_ASSOC)){
    extract($row_pais);
    $addArray = array($id, $nome);
    $listaPaises[] = $addArray;
}

//queries de ligas e estadios

//query de ligas
$stmt = $liga->readAll($from_record_num, $records_per_page, $_SESSION['user_id'], null, null, true);

$num = $stmt->rowCount();

// the page where this paging is used
$page_url = "minhasligas.php?";

    // count all products in the database to calculate total pages
    $total_rows = $liga->countAll($_SESSION['user_id']);


    // paging buttons here
    echo "<div class='d-flex justify-content-center my-3'>";
    include_once($_SERVER['DOCUMENT_ROOT']."/elements/paging.php");
    echo "</div>";

if($num>0){

    echo "<div class='tbl_user_data'>";
    echo "<table id='tabelaPrincipal' class='table'>";
    echo "<thead>";
        echo "<tr>";
           // echo "<th>Id</th>";
            echo "<th width='24%'>Liga</th>";
            echo "<th width='12%'>Logo</th>";
            echo "<th width='12%'>Troféu</th>";
            echo "<th width='8%'>Tier</th>";
            echo "<th width='12%'>Idade Máx.</th>";
            echo "<th width='16%' class='wide'>País</th>";
            echo "<th width='16%' class='wide'>Opções</th>";

        echo "</tr>";
        echo "</thead>";

        echo "<tbody>";


        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){

            extract($row);

            $logo = ($logo == "0" ? "0.png" : $logo);
            if($sexo == 0){
                $genderCode = "M";
                $genderClass = "genderMas";
            } else {
                $genderCode = "F";
                $genderClass = "genderFem";
            }

            $limiteIdadeDisplay = (!empty($limite_idade) && intval($limite_idade) > 0) ? $limite_idade : '-';
            $trofeuHtml = (!empty($trofeu)) 
                ? "<img class='trofeuimage' id='trof".$id."' src='/images/trofeus/".$trofeu."' height='35px' title='Troféu da Liga' style='object-fit:contain;' loading='lazy' decoding='async'/>" 
                : "<span class='trofeuimage' id='trof".$id."' style='font-size:0.85rem; color:#94a3b8;'>-</span>";

            $isPaisInativo = !isset($paisAtivo) || (int)$paisAtivo !== 1;
            $rowClassAttr = $isPaisInativo ? " class='pais-inativo'" : "";

            echo "<tr id='".$id."' data-sexo='".$sexo."'".$rowClassAttr.">";
                //echo "<td><span id=".$id.">{$id}</span></td>";
                echo "<td><a class='nomeLiga fw-bold' href='../ligas/leaguestatus.php?league=".$id."' style='text-decoration:none;'><span class='nomeEditavel' id='nom".$id."'>{$nome}</span></a><span class=' {$genderClass} genderSign'>{$genderCode}</span></td>";
                echo "<td><img class='logoimage' id='log".$id."' src='../images/ligas/".$logo."' height='35px' loading='lazy' decoding='async'/><div class='newlogoedit' hidden> <input type='file' id='newlogo".$id."' class=' custom-file-upload' name='file' accept='.jpg,.png,.jpeg,.webp'/></div></td>";
                echo "<td>".$trofeuHtml."<div class='newtrofeuedit' hidden> <input type='file' id='newtrofeu".$id."' class=' custom-file-upload' name='trofeu_file' accept='.jpg,.png,.jpeg,.webp'/></div></td>";
                echo "<td><span class='tier-badge nomeEditavel' id='tie".$id."'>{$tier}</span></td>";
                echo "<td><span class='idade-badge nomeEditavel' id='ida".$id."' title='Limite de idade (vazio ou - para sem limite)'>{$limiteIdadeDisplay}</span></td>";
                if($idPais != 0){
                    echo "<td class='wide'><img src='/images/bandeiras/{$bandeiraPais}' class='bandeira nomePais' id='ban".$id."' loading='lazy' decoding='async'>  <span class='nomePais' id='pai".$id."'>{$siglaPais}</span>";
                } else {
                    echo "<td>";
                }
                echo " <select class='comboPais editavel ' id='{$idPais}' hidden>  ";
                    //echo "<option>Selecione país...</option>";
                    for($i = 0; $i < count($listaPaises);$i++){
                        $selected = ($listaPaises[$i][0] == $idPais) ? "selected" : "";
                        echo "<option value='{$listaPaises[$i][0]}' {$selected}>{$listaPaises[$i][1]}</option>";
                    }
                    echo "</select>";
                    echo "</td>";
                    $optionsString = "<td class='wide'>";

                        $optionsString .= "<a id='edi".$id."' title='Editar' class='clickable editar'><span class='material-symbols-outlined inlineButton'>edit</span></a>";
                        $optionsString .= "<a hidden id='sal".$id."' title='Salvar' class='clickable salvar'><span class='material-symbols-outlined inlineButton positive'>check</span></a>";
                        $optionsString .= "<a hidden id='can".$id."' title='Cancelar' class='clickable cancelar'><span class='material-symbols-outlined inlineButton negative'>close</span></a>";
                        $optionsString .= "<a id='del".$id."' title='Deletar' class='clickable deletar'><span class='material-symbols-outlined inlineButton negative'>delete</span></a>";
                        $optionsString .= "<a id='dra".$id."' title='Criar jogadores para draft' class='clickable draftar'><span class='material-symbols-outlined inlineButton'>pan_tool_alt</span></a>";
                    $optionsString .= "</td>";
                    echo $optionsString;

                 echo "</tr>";

            }

    echo "</tbody>";
    echo "</table>";
    echo "</div>";

}

// tell the user there are no products
else{
    echo "<div class='alert alert-info'>Não há ligas</div>";
}

echo "</div>"; // closes propostas-card
echo "</main>"; // closes propostas-container

?>

<script>

    $(document).ready(function() {

    function getLeagueRowFormData(tbl_row) {
        var id = tbl_row.attr('id');
        var nomeLiga = tbl_row.find('#nom'+id).text().trim();
        var tierLiga = tbl_row.find('#tie'+id).text().trim();
        var limiteIdade = tbl_row.find('#ida'+id).text().trim();
        if (limiteIdade === '-' || limiteIdade === '') {
            limiteIdade = '';
        }
        var pais = tbl_row.find('.comboPais').val() || tbl_row.find('.comboPais').attr('id');

        var input = (tbl_row.find('#newlogo'+id))[0];
        var logo = (input && input.files.length > 0) ? input.files[0] : null;

        var trofeuInput = (tbl_row.find('#newtrofeu'+id))[0];
        var trofeu = (trofeuInput && trofeuInput.files.length > 0) ? trofeuInput.files[0] : null;

        var formData = new FormData();
        formData.append('id', id);
        formData.append('nomeLiga', nomeLiga);
        formData.append('tierLiga', tierLiga);
        formData.append('limiteIdade', limiteIdade);
        formData.append('pais', pais);
        if(logo != null){
            formData.append('logo', logo);
        }
        if(trofeu != null){
            formData.append('trofeu', trofeu);
        }
        return formData;
    }

    function saveLeagueRowAjax(tbl_row) {
        return new Promise(function(resolve, reject){
            var id = tbl_row.attr('id');
            var formData = getLeagueRowFormData(tbl_row);

            $.ajax({
                url: 'alterar_liga.php',
                processData: false,
                contentType: false,
                cache: false,
                type: "POST",
                dataType: 'json',
                data: formData,
                success: function(data) {
                    if(data.error && data.error !== ''){
                        reject(data.error);
                    } else {
                        var nomeLiga = tbl_row.find('#nom'+id).text().trim();
                        var tierLiga = tbl_row.find('#tie'+id).text().trim();
                        var limiteIdade = tbl_row.find('#ida'+id).text().trim();
                        var paisNome = tbl_row.find('.comboPais option:selected').text();
                        var paisId = tbl_row.find('.comboPais').val();

                        tbl_row.find('#nom'+id).text(nomeLiga);
                        tbl_row.find('#tie'+id).text(tierLiga);
                        tbl_row.find('#ida'+id).text(limiteIdade === '' ? '-' : limiteIdade);
                        tbl_row.find('#pai'+id).text(paisNome);
                        tbl_row.find('.comboPais').attr('id', paisId);

                        var inputLogo = (tbl_row.find('#newlogo'+id))[0];
                        if (inputLogo && inputLogo.files.length > 0) {
                            var reader = new FileReader();
                            reader.onload = function(e) {
                                tbl_row.find('#log'+id).attr('src', e.target.result);
                            };
                            reader.readAsDataURL(inputLogo.files[0]);
                            tbl_row.find('#newlogo'+id).val('');
                        }

                        var inputTrofeu = (tbl_row.find('#newtrofeu'+id))[0];
                        if (inputTrofeu && inputTrofeu.files.length > 0) {
                            var reader2 = new FileReader();
                            reader2.onload = function(e) {
                                if(tbl_row.find('#trof'+id).is('img')){
                                    tbl_row.find('#trof'+id).attr('src', e.target.result);
                                } else {
                                    tbl_row.find('#trof'+id).replaceWith("<img class='trofeuimage' id='trof"+id+"' src='"+e.target.result+"' height='35px' title='Troféu da Liga' style='object-fit:contain;'/>");
                                }
                            };
                            reader2.readAsDataURL(inputTrofeu.files[0]);
                            tbl_row.find('#newtrofeu'+id).val('');
                        }

                        tbl_row.removeClass('in-edition');
                        tbl_row.find('.nomeLiga').css("pointer-events","auto").css("cursor","auto");
                        tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
                        tbl_row.find('.comboPais').hide();
                        tbl_row.find('.nomePais').show();
                        tbl_row.find('.salvar').hide();
                        tbl_row.find('.cancelar').hide();
                        tbl_row.find('.editar').show();
                        tbl_row.find('.deletar').show();
                        tbl_row.find('.draftar').show();
                        tbl_row.find('.newlogoedit').hide();
                        tbl_row.find('.logoimage').show();
                        tbl_row.find('.newtrofeuedit').hide();
                        tbl_row.find('.trofeuimage').show();

                        resolve(data);
                    }
                },
                error: function() {
                    reject("Erro, o procedimento não foi realizado, tente novamente.");
                }
            });
        });
    }

    function updateBatchFloatingBar() {
        var editingRows = $('tr.in-edition');
        var count = editingRows.length;
        var bar = $('#floating-batch-bar');

        if (count > 1) {
            if (bar.length === 0) {
                var barHtml = '<div id="floating-batch-bar" class="floating-batch-actions">' +
                    '<div class="floating-batch-info">' +
                    '<span class="material-symbols-outlined">edit_note</span>' +
                    '<span id="batch-count-badge" class="floating-batch-badge">' + count + '</span>' +
                    '<span>linhas em edição</span>' +
                    '</div>' +
                    '<button type="button" id="btn-batch-save-all" class="btn-batch-save">' +
                    '<span class="material-symbols-outlined">done_all</span> Aceitar todos' +
                    '</button>' +
                    '<button type="button" id="btn-batch-cancel-all" class="btn-batch-cancel">' +
                    '<span class="material-symbols-outlined">close</span> Cancelar' +
                    '</button>' +
                    '</div>';
                $('body').append(barHtml);

                $('#btn-batch-save-all').off('click').on('click', function(){
                    var rowsToSave = $('tr.in-edition');
                    if (rowsToSave.length === 0) return;
                    var $btn = $(this);
                    $btn.prop('disabled', true).html('<span class="material-symbols-outlined">hourglass_top</span> Salvando...');

                    var promises = [];
                    rowsToSave.each(function(){
                        promises.push(saveLeagueRowAjax($(this)));
                    });

                    Promise.allSettled(promises).then(function(results){
                        var errors = results.filter(function(r){ return r.status === 'rejected'; });
                        if (errors.length > 0) {
                            alert("Algumas ligas não puderam ser salvas (" + errors.length + " erro(s)).");
                        }
                        updateBatchFloatingBar();
                    });
                });

                $('#btn-batch-cancel-all').off('click').on('click', function(){
                    $('tr.in-edition').find('.cancelar').click();
                });
            } else {
                $('#batch-count-badge').text(count);
                bar.show();
            }
        } else {
            if (bar.length > 0) {
                bar.remove();
            }
        }
    }

    $('.editar').click(function(){
        var tbl_row =  $(this).closest('tr');
        tbl_row.addClass('in-edition');
        tbl_row.find('span').each(function(index, val){
            $(this).attr('original_entry', $(this).html());
        });
        tbl_row.find('.nomeEditavel').css("cursor","text");
        tbl_row.find('.nomeLiga').css("cursor","text");
        tbl_row.find('.nomeLiga').css("pointer-events","none");
        tbl_row.find('.nomeEditavel').attr('contenteditable', 'true').addClass('editavel');
        tbl_row.find('.salvar').show();
        tbl_row.find('.cancelar').show();
        tbl_row.find('.editar').hide();
        tbl_row.find('.deletar').hide();
        tbl_row.find('.draftar').hide();
        tbl_row.find('.nomePais').hide();
        tbl_row.find('.newlogoedit').show();
        tbl_row.find('.logoimage').hide();
        tbl_row.find('.newtrofeuedit').show();
        tbl_row.find('.trofeuimage').hide();

        var paisId = tbl_row.find('.comboPais').attr('id');
        tbl_row.find('.comboPais').show().val(paisId);
        updateBatchFloatingBar();
    });

    $('.cancelar').click(function(){
        var tbl_row =  $(this).closest('tr');
        tbl_row.removeClass('in-edition');
        tbl_row.find('.nomeLiga').css("pointer-events","auto");
        tbl_row.find('.nomeLiga').css("cursor","auto");
        tbl_row.find('.nomeEditavel').attr('contenteditable', 'false').removeClass('editavel');
        tbl_row.find('.comboPais').hide();
        tbl_row.find('.nomePais').show();
        tbl_row.find('.salvar').hide();
        tbl_row.find('.cancelar').hide();
        tbl_row.find('.editar').show();
        tbl_row.find('.deletar').show();
        tbl_row.find('.draftar').show();
        tbl_row.find('.newlogoedit').hide();
        tbl_row.find('.logoimage').show();
        tbl_row.find('.newtrofeuedit').hide();
        tbl_row.find('.trofeuimage').show();

        tbl_row.find('span').each(function(index, val){
            $(this).html($(this).attr('original_entry'));
        });
        updateBatchFloatingBar();
    });

    $('.salvar').click(function(){
        var tbl_row = $(this).closest('tr');
        saveLeagueRowAjax(tbl_row).then(function(){
            updateBatchFloatingBar();
        }).catch(function(err){
            alert("Erro: " + err);
            updateBatchFloatingBar();
        });
    });

});

$('.deletar').click(function(){
        var ligaId = $(this).attr("id").replace(/\D/g, "");
        var r = confirm("Você tem certeza que deseja apagar essa liga?");
        if (r) {
            $.ajax({
                type: "POST",
                url: '/ligas/apagar_liga.php',
                data: {ligaId:ligaId},
                success: function(data) {
                    successmessage = 'Deu certo'; // modificar depois
                    //$("label#successmessage").text(successmessage);
                    location.reload();
                },
                error: function(data) {
                    successmessage = 'Error';
                    alert("Erro, o procedimento não foi realizado, tente novamente.");
                }
            });
        }


    });

$('.draftar').click(function(){
    var liga = $(this).closest('tr').attr("id");
    var nacionalidade = $(this).closest('tr').find('.comboPais').attr("id");
    var sexo = $(this).closest('tr').attr('data-sexo');

    var formData = {
        'nacionalidade' : nacionalidade,
        'codigoPosicao' : 0,
        'inserir' : true,
        'base' : true,
        'liga' : liga,
        'sexo' : sexo
    }

     $.ajax({
            type        : 'POST', // define the type of HTTP verb we want to use (POST for our form)
            url         : '/jogadores/hexagen.php', // the url where we want to POST
            data        : formData, // our data object
            dataType    : 'json', // what type of data do we expect back from the server
                        encode          : true
            })

                    .done(function(data) {

            // log data to the console so we can see
            // console.log(data);


            if (data.success) {
                $('#error_box').append('<div class="alert alert-success">Os jogadores foram criados com sucesso!</div>');
            } else {
                $('#error_box').append('<div class="alert alert-danger">Não foi possível realizar a inserção, '+data.error+'</div>');
            }

}).fail(function(jqXHR, textStatus, errorThrown ){
            // console.log("Erro");
            // console.log(jqXHR);
            // console.log(textStatus);
            // console.log(errorThrown);
            });

});



</script>

<?php

} else {
    echo "Usuário, por favor refaça o login.";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");

?>
