<?php

//  definir informações do time
if(!function_exists('changeName')){
    function changeName($node, $name) {

       $stringname = "<".$name."></".$name.">";
       $newnode = new SimpleXMLElement($stringname);
 
       $newnode = dom_import_simplexml($newnode);

       //$node = $newnode->ownerDocument->importNode($node, true);

       foreach ($node->childNodes as $child){
           $child = $newnode->ownerDocument->importNode($child, true);
           $newnode->appendChild($child);
       }

       return $newnode;
   }
}

                //determinação do pais
                if(isset($paisLigaSelecionada) && $paisLigaSelecionada != 0){
                    $time->pais = $paisLigaSelecionada;
                    $estadio->pais = $paisLigaSelecionada;
                    $clima->pais = $paisLigaSelecionada;
                    $tecnico->pais = $paisLigaSelecionada;
                } else {
                    $teste_pais = array();
                    foreach($xml->nacionalidades->string as $pais_provavel){
                        //$array = explode(".",$pais_provavel);
                        $array = (string)$pais_provavel;
                        //$array = mb_substr($pais_provavel, 0, 3);
                        $teste_pais[] = $array;
                    }
                    $pais_recorrente = array_count_values($teste_pais);
                    arsort($pais_recorrente);
                    $pais_real = array_slice(array_keys($pais_recorrente),0,1,true);
                    
                    $bandeiraImport = $pais_real[0];
                    $bandeiraImport = explode(".",$bandeiraImport);
                    $bandeiraImport = $bandeiraImport[0];

                    if($bandeiraImport <> '-'){
                        $idObtida = $pais->idPorBandeira($bandeiraImport);
                        if($idObtida == null){
                            $error_msg .= "Erro ao inserir o país, não foi possível determinar a nacionalidade do time!";
                            $is_success = false;
                            die(json_encode([ 'success'=> $is_success, 'error'=> $error_msg]));
                        }
                        $time->pais = $idObtida;
                        $estadio->pais = $idObtida;
                        $clima->pais = $idObtida;
                        $tecnico->pais = $idObtida;
                    } else {
                        $time->pais = 0;
                        $estadio->pais = 0;
                        $clima->pais = 0;
                        $tecnico->pais = 0;
                    }
                }

                //criar e vincular clima
                $clima->nome = (string)$xml->clima->Nome;
                $clima->tempVerao = (string)$xml->clima->TempVerao;
                $clima->estiloVerao = (string)$xml->clima->EstiloVerao;
                $clima->tempOutono = (string)$xml->clima->TempOutono;
                $clima->estiloOutono = (string)$xml->clima->EstiloOutono;
                $clima->tempInverno = (string)$xml->clima->TempInverno;
                $clima->estiloInverno = (string)$xml->clima->EstiloInverno;
                $clima->tempPrimavera = (string)$xml->clima->TempPrimavera;
                $clima->estiloPrimavera = (string)$xml->clima->EstiloPrimavera;
                $clima->hemisferio = (string)$xml->clima->Hemisferio;


                // verificar se clima já existe (mesmo nome e país)
                if($clima->verificar() == 0){
                    if($clima->create()){
                        $codigo_clima = $db->lastInsertId();
                    } else {
                        $error_msg .= 'Houve erros durante a inserção do clima. ';
                        $codigo_clima = 0;
                    }
                } else {
                    $codigo_clima = $clima->codigoPorNomeEPais();
                }

            
                //criar e vincular estadio
                $estadio->nome = trim(html_entity_decode((string)$xml->estadio->Nome, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $estadio->capacidade = (int)$xml->estadio->Capacidade;
                $estadio->altitude = (string)$xml->estadio->Altitude;
                $estadio->caldeirao = (string)$xml->estadio->Caldeirao;
                $estadio->clima = $codigo_clima;       
                
                $assoc_estadio = isset($team_associations['estadio']) ? $team_associations['estadio'] : null;
                if ($assoc_estadio && $assoc_estadio['action'] === 'match' && !empty($assoc_estadio['player_id'])) {
                    $codigo_estadio = $assoc_estadio['player_id'];
                } else {
                    if($estadio->verificar()==0){
                        if($estadio->create()){
                            $codigo_estadio = $db->lastInsertId();
                        } else {
                            $error_msg .= 'Houve erros durante a inserção do estádio. ';
                            $codigo_estadio = 0;
                        }
                    } else { 
                        $codigo_estadio = $estadio->codigoPorNomeEPais();
                    }
                }
                

                $time->nome = (string)$xml->clube->Nome;
                $time->sigla = (string)$xml->clube->TresLetras;
                $time->uniforme1cor1 = (string)$xml->clube->Uni1Cor1;
                $time->uniforme1cor2 = (string)$xml->clube->Uni1Cor2;
                $time->uniforme1cor3 = (string)$xml->clube->Uni1Cor3;
                $time->uniforme2cor1 = (string)$xml->clube->Uni2Cor1;
                $time->uniforme2cor2 = (string)$xml->clube->Uni2Cor2;
                $time->uniforme2cor3 = (string)$xml->clube->Uni2Cor3;

                //$time->escudo = (string)$xml->escudoBase64[0];
                $upload_dir = "/images/escudos/";
                $formato_arquivo = (string)$xml->formatoEscudoBase64[0];
                $conferencia_arquivo = (string)$xml->escudoBase64[0];

                $clean_club_file = preg_replace('/[^A-Za-z0-9_-]/', '', str_replace([' ', "'", '"'], ['_', '', ''], $time->nome)) ?: 'clube_' . time();
                $uniqImgSuffix = '-' . time() . '-' . mt_rand(100, 999);

                if($formato_arquivo !== "null" && strlen($conferencia_arquivo) > 0){
                    $escudoFileName = $_SESSION['user_id'] ."-" . $clean_club_file . $uniqImgSuffix . "." . $formato_arquivo;
                    $output_file = $_SERVER['DOCUMENT_ROOT'] .$upload_dir .$escudoFileName;
                    $preEscudo = (string)$xml->escudoBase64[0];
                    $preEscudoDecoded = base64_decode($preEscudo);
                    $escudo_file = fopen($output_file, "wb");
                    fwrite($escudo_file, $preEscudoDecoded);
                    fclose($escudo_file);
                    $time->escudo = $escudoFileName;
                } else {
                    $time->escudo = $time->escudoPadrao();
                }
                

                //$time->escudo .= ".";
                //$time->escudo .= (string)$xml->formatoEscudoBase64[0];
                //$time->uniforme1 = (string)$xml->uniforme1Base64[0];
                $upload_dir = "/images/uniformes/";
                $formato_arquivo = (string)$xml->formatoUniforme1Base64[0];
                if($formato_arquivo !== "null"){
                    $uni1FileName = $_SESSION['user_id'] ."-" . $clean_club_file . $uniqImgSuffix . "-1." . $formato_arquivo;
                    $output_file = $_SERVER['DOCUMENT_ROOT'] .$upload_dir .$uni1FileName;
                    $preUniforme1 = (string)$xml->uniforme1Base64[0];
                    $preUniforme1Decoded = base64_decode($preUniforme1);
                    $uniforme1_file = fopen($output_file, "wb");
                    fwrite($uniforme1_file, $preUniforme1Decoded);
                    fclose($uniforme1_file);
                    $time->uniforme1 = $uni1FileName;
                } else {
                    $time->uniforme1 = $time->uniforme1Padrao();
                }
   

                //$time->uniforme1 .= ".";
                //$time->uniforme1 .= (string)$xml->formatoUniforme1Base64[0];
                //$time->uniforme2 = (string)$xml->uniforme2Base64[0];
                $upload_dir = "/images/uniformes/";
                $formato_arquivo = (string)$xml->formatoUniforme2Base64[0];
                if($formato_arquivo !== "null"){
                    $uni2FileName = $_SESSION['user_id'] ."-" . $clean_club_file . $uniqImgSuffix . "-2." . $formato_arquivo;
                    $output_file = $_SERVER['DOCUMENT_ROOT'] .$upload_dir .$uni2FileName;
                    $preUniforme2 = (string)$xml->uniforme2Base64[0];
                    $preUniforme2Decoded = base64_decode($preUniforme2);
                    $uniforme2_file = fopen($output_file, "wb");
                    fwrite($uniforme2_file, $preUniforme2Decoded);
                    fclose($uniforme2_file);
                    $time->uniforme2 = $uni2FileName;
                } else {
                    $time->uniforme2 = $time->uniforme2Padrao();
                }


                //$time->uniforme2 .= ".";
                //$time->uniforme2 .= (string)$xml->formatoUniforme2Base64[0];
                $time->maxTorcedores = (string)$xml->clube->MaxTorcedores;
                $time->fidelidade = (string)$xml->clube->Fidelidade;
                $time->estadio = $codigo_estadio;
                $time->liga = !empty($ligaSelecionada) ? (int)$ligaSelecionada : 0;
                $time->sexo = $sexo;
                if ($time->liga > 0) {
                    $stmt_liga_sexo = $db->prepare("SELECT Sexo FROM liga WHERE id = ? LIMIT 1");
                    $stmt_liga_sexo->execute([$time->liga]);
                    $liga_sexo_db = $stmt_liga_sexo->fetchColumn();
                    if ($liga_sexo_db !== false && $liga_sexo_db !== null && $liga_sexo_db !== '') {
                        $time->sexo = (int)$liga_sexo_db;
                    }
                }

             $assoc_clube = isset($team_associations['clube']) ? $team_associations['clube'] : null;
             if ($assoc_clube && $assoc_clube['action'] === 'match' && !empty($assoc_clube['player_id'])) {
                 $codigo_time = (int)$assoc_clube['player_id'];
                 $time->id = $codigo_time;
                 if (empty($ligaSelecionada)) {
                     $stmt_current_liga = $db->prepare("SELECT liga FROM clube WHERE id = ?");
                     $stmt_current_liga->execute([$codigo_time]);
                     $liga_db = $stmt_current_liga->fetchColumn();
                     if ($liga_db) {
                         $time->liga = (int)$liga_db;
                     }
                 }
                 if ($time->alterar()) {
                     $is_success = true;
                 } else {
                     $is_success = false;
                     $error_msg .= (!empty($time->ultimo_erro) ? $time->ultimo_erro : 'Houve erros ao atualizar o time existente.');
                     die(json_encode([ 'success'=> $is_success, 'error'=> $error_msg]));
                 }
             } else if ($assoc_clube && $assoc_clube['action'] === 'new') {
                 if($time->create()){
                     $is_success = true;
                     $codigo_time = (int)($time->id ?: $db->lastInsertId());
                 } else {
                     $is_success = false;
                     $error_msg .= 'Houve erros durante a inserção do time, possivelmente duplicado.';
                     die(json_encode([ 'success'=> $is_success, 'error'=> $error_msg]));
                 }
             } else {
                 $is_admin_check = (isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == '1' && empty($_SESSION['impersonated']));
                 $current_user_id = (int)($_SESSION['user_id'] ?? 0);
                 $target_liga_id = !empty($ligaSelecionada) ? (int)$ligaSelecionada : 0;
                 
                 $existing_time_id = null;
                 if ($target_liga_id > 0) {
                     $time_nome_decoded = html_entity_decode((string)$time->nome, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                     $time_nome_html = htmlspecialchars($time_nome_decoded, ENT_QUOTES, 'UTF-8');
                     if ($is_admin_check) {
                         $stmt_check_time = $db->prepare("SELECT id FROM clube WHERE (Nome = ? OR Nome = ?) AND liga = ? AND Sexo = ? LIMIT 1");
                         $stmt_check_time->execute([$time_nome_decoded, $time_nome_html, $target_liga_id, $time->sexo]);
                         $existing_time_id = $stmt_check_time->fetchColumn();
                         if (!$existing_time_id) {
                             require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/clube_historico.php';
                             new ClubeHistorico($db);
                             $stmt_check_hist = $db->prepare("SELECT c.ID FROM clube c INNER JOIN clube_historico ch ON ch.clube_id = c.ID WHERE (ch.nome = ? OR ch.nome = ?) AND c.liga = ? AND c.Sexo = ? ORDER BY ch.data_fim DESC LIMIT 1");
                             $stmt_check_hist->execute([$time_nome_decoded, $time_nome_html, $target_liga_id, $time->sexo]);
                             $existing_time_id = $stmt_check_hist->fetchColumn();
                         }
                     } else {
                         // Para usuário comum: só sobrescreve se o time pertencer à MESMA LIGA e for de um país/liga pertencente ao próprio usuário e mesmo sexo
                         $stmt_check_time = $db->prepare("SELECT c.id FROM clube c INNER JOIN liga l ON c.liga = l.id INNER JOIN paises p ON l.pais = p.id WHERE (c.Nome = ? OR c.Nome = ?) AND c.liga = ? AND c.Sexo = ? AND p.dono = ? LIMIT 1");
                         $stmt_check_time->execute([$time_nome_decoded, $time_nome_html, $target_liga_id, $time->sexo, $current_user_id]);
                         $existing_time_id = $stmt_check_time->fetchColumn();
                         if (!$existing_time_id) {
                             require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/clube_historico.php';
                             new ClubeHistorico($db);
                             $stmt_check_hist = $db->prepare("SELECT c.ID FROM clube c INNER JOIN clube_historico ch ON ch.clube_id = c.ID INNER JOIN liga l ON c.liga = l.id INNER JOIN paises p ON l.pais = p.id WHERE (ch.nome = ? OR ch.nome = ?) AND c.liga = ? AND c.Sexo = ? AND p.dono = ? ORDER BY ch.data_fim DESC LIMIT 1");
                             $stmt_check_hist->execute([$time_nome_decoded, $time_nome_html, $target_liga_id, $time->sexo, $current_user_id]);
                             $existing_time_id = $stmt_check_hist->fetchColumn();
                         }
                     }
                 }

                 if ($existing_time_id) {
                     $codigo_time = (int)$existing_time_id;
                     $time->id = $codigo_time;
                     if (empty($ligaSelecionada)) {
                         $stmt_current_liga = $db->prepare("SELECT liga FROM clube WHERE id = ?");
                         $stmt_current_liga->execute([$codigo_time]);
                         $liga_db = $stmt_current_liga->fetchColumn();
                         if ($liga_db) {
                             $time->liga = (int)$liga_db;
                         }
                     }
                     if ($time->alterar()) {
                         $is_success = true;
                     } else {
                         $is_success = false;
                         $error_msg .= (!empty($time->ultimo_erro) ? $time->ultimo_erro : 'Houve erros ao atualizar o time existente.');
                         die(json_encode([ 'success'=> $is_success, 'error'=> $error_msg]));
                     }
                 } else {
                     if($time->create()){
                         $is_success = true;
                         $codigo_time = (int)($time->id ?: $db->lastInsertId());
                     } else {
                         $is_success = false;
                         $error_msg .= 'Houve erros durante a inserção do time, possivelmente duplicado. O processo para os times que viriam na sequência foi interrompido';
                         die(json_encode([ 'success'=> $is_success, 'error'=> $error_msg]));
                     }
                 }
             }

             //importar tecnico
             $tecnico->nome = trim(preg_replace('/\s*\[.*?\]\s*$/', '', (string)$xml->tecnico->Nome));
             $tecnico->nascimento = (int)$xml->tecnico->Idade;
             $tecnico->nivel = (int)$xml->tecnico->Nivel;
             $tecnico->mentalidade = (int)$xml->tecnico->Mentalidade;
             $tecnico->estilo = (int)$xml->tecnico->Estilo;
             $tecnico->sexo = (int)$sexo;

             $assoc_tecnico = isset($team_associations['tecnico']) ? $team_associations['tecnico'] : null;
             if ($assoc_tecnico && $assoc_tecnico['action'] === 'match' && !empty($assoc_tecnico['player_id'])) {
                 $codigo_tecnico = (int)$assoc_tecnico['player_id'];
             } else {
                 if($tecnico->create()){
                    $codigo_tecnico = (int)($tecnico->id ?: $db->lastInsertId());
                 } else {
                     $error_msg .= 'Houve erros durante a inserção do tecnico. ';
                     $codigo_tecnico = 0;
                 }
             }

             // Check if there was a previous coach and terminate their contract if it's a different person
             $stmt_prev_coach = $db->prepare("SELECT tecnico FROM contratos_tecnico WHERE clube = ? AND tipoContrato = 0");
             $stmt_prev_coach->execute([$codigo_time]);
             $prev_coaches = $stmt_prev_coach->fetchAll(PDO::FETCH_COLUMN);
             foreach ($prev_coaches as $prev_c) {
                 if ((int)$prev_c !== (int)$codigo_tecnico) {
                     $stmt_break = $db->prepare("DELETE FROM contratos_tecnico WHERE tecnico = ? AND tipoContrato = 0");
                     $stmt_break->execute([$prev_c]);
                 }
             }

            if ($codigo_tecnico > 0) {
                $tecnico->transferir($codigo_tecnico,$codigo_time);
            }

            //importar jogadores

            $total_de_jogadores = $xml->elenco->Jogador->int->count();
            $count_goleiro = 0;
            $array_jogadores = array();

            for($j = 0;$j<$total_de_jogadores;$j++){

             //importar e vincular jogadores
             $dom_info = dom_import_simplexml($xml->jogadores->jogador[$j]);
             $dom_nacionalidade = dom_import_simplexml($xml->nacionalidades->string[$j]);
             $dom_nacionalidade = changeName($dom_nacionalidade, 'nacionalidade');
             $dom_posicoes = dom_import_simplexml($xml->posicoesJogador->posicoes[$j]);
             $dom_posicoes = changeName($dom_posicoes, 'posicoesJogador');

            //verificacao se é goleiro ou não
            if($xml->posicoesJogador->posicoes[$j]->G == 'true'){
            $verificacao_goleiro = true;
            } else {
            $verificacao_goleiro = false;
            }

             if($verificacao_goleiro){
                $dom_atributos = dom_import_simplexml($xml->atributosGoleiro->atributosGoleiro[$count_goleiro]);
                $count_goleiro++;
             } else {
                $dom_atributos = dom_import_simplexml($xml->atributosJogador->atributosJogador[$j-$count_goleiro]);
             }
             
             //criacao de um xml de jogador
             $xmlJogador = new SimpleXMLElement("<jogadorExportacao></jogadorExportacao>");

             //adição das crianças
             $dom_jogador = dom_import_simplexml($xmlJogador);

             // Import the node, and all its children, to the document
                $dom_info = $dom_jogador->ownerDocument->importNode($dom_info, true);
                $dom_jogador->appendChild($dom_info);
                $dom_nacionalidade = $dom_jogador->ownerDocument->importNode($dom_nacionalidade, true);
                $dom_jogador->appendChild($dom_nacionalidade);
                $dom_posicoes = $dom_jogador->ownerDocument->importNode($dom_posicoes, true);
                $dom_jogador->appendChild($dom_posicoes);
                $dom_atributos = $dom_jogador->ownerDocument->importNode($dom_atributos, true);
                $dom_jogador->appendChild($dom_atributos);


             $novoXml = simplexml_import_dom($dom_jogador);

             
             
             $array_jogadores[] = $novoXml;
            }

            $capitaoId = $xml->escalacao->Capitao;

            $penaltisId = array();
            foreach($xml->escalacao->Penalti->int as $cobrador){
                $penaltisId[] = $cobrador;
            }
            $titularesPos = array();
            foreach($xml->escalacao->Pos->string as $posicaoTitular){
                $titularesPos[] = $posicaoTitular;
            }

            $titularesId = array();
            foreach($xml->escalacao->Jogador->int as $idTitular){
                $titularesId[] = $idTitular;
            }
            
            // Query current players before processing the import
             $stmt_current_players = $db->prepare("SELECT jogador FROM contratos_jogador WHERE clube = ? AND tipoContrato = 0");
             $stmt_current_players->execute([$codigo_time]);
             $current_player_ids = $stmt_current_players->fetchAll(PDO::FETCH_COLUMN);
             $imported_player_ids = [];

             foreach($array_jogadores as $index => $xmlIterator){

                 $xml = $xmlIterator;
                 
                 if (isset($associations[$index])) {
                     $assoc = $associations[$index];
                     if ($assoc['action'] === 'match' && !empty($assoc['player_id'])) {
                         $id_jogador_existente = $assoc['player_id'];
                     } else {
                         unset($id_jogador_existente);
                     }
                 } else {
                     unset($id_jogador_existente);
                 }
                 
                 unset($timeSelecionado);
                 include($_SERVER['DOCUMENT_ROOT']."/jogadores/tratamento_jogador.php");
                 $codigo_jogador = (isset($id_jogador_existente) && $id_jogador_existente > 0) ? (int)$id_jogador_existente : (int)($jogador->id ?: $db->lastInsertId());
                 if ($codigo_jogador > 0) {
                     $imported_player_ids[] = (int)$codigo_jogador;
                 }

                 //verificar se é capitao ou penaltis (+ posicao base)
                 $idVerificacao = $xml->jogador->ID;
                 if(strcmp($idVerificacao,$capitaoId) == 0){
                     $isCapitao = 1;
                 } else {
                     $isCapitao = 0;
                 }

                 $isPenalti = 0;
                 foreach($penaltisId as $numero => $cobrador){
                     if(strcmp($idVerificacao,$cobrador) == 0){
                         $isPenalti = $numero+1;
                     }
                 }

                 $titularidade = 0;
                 $posicaoBase = '';
                 foreach($titularesId as $numero => $titular){
                     if(strcmp($idVerificacao, $titular) == 0){
                         $titularidade = 1;
                         $posicaoBase = $titularesPos[$numero];
                     }
                 }

                 if(strcmp($posicaoBase,'') != 0){
                     $posicaoBase = $jogador->posicaoPorSigla($posicaoBase);
                 }

                 //transferir
                 if ($codigo_jogador > 0 && $codigo_time > 0) {
                     $jogador->transferir($codigo_jogador,$codigo_time,$isCapitao,$isPenalti,$titularidade,$posicaoBase);
                 }

             }

             // Demote remaining (leftover) players who are not in the XML to suplentes (titularidade = -1, posicaoBase = 0)
             $leftover_player_ids = array_diff($current_player_ids, $imported_player_ids);
             if (!empty($leftover_player_ids)) {
                 $in_clause = implode(',', array_fill(0, count($leftover_player_ids), '?'));
                 $stmt_demote = $db->prepare("UPDATE contratos_jogador SET titularidade = -1, posicaoBase = 0, capitao = 0, cobrancaPenalti = 0 WHERE clube = ? AND jogador IN ($in_clause) AND tipoContrato = 0");
                 $stmt_demote->execute(array_merge([$codigo_time], $leftover_player_ids));
             }
             
             

?>