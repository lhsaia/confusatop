<?php
/**
 * Motor de diagnóstico e ajuste de aderência entre Posição e Atributos.
 */

require_once __DIR__ . '/functions.php';

/**
 * Chaves dos atributos de jogador de linha (10 com teto 7 + 2 com teto 5).
 *
 * @return array
 */
function aderencia_chaves_linha() {
    return [
        'marcacao', 'desarme', 'visaoJogo', 'movimentacao',
        'cruzamentos', 'cabeceamento', 'tecnica', 'controleBola',
        'finalizacao', 'faroGol', 'velocidade', 'forca'
    ];
}

/**
 * Chaves dos atributos de goleiro (6 com teto 10).
 *
 * @return array
 */
function aderencia_chaves_goleiro() {
    return [
        'reflexos', 'seguranca', 'saidas',
        'jogoAereo', 'lancamentos', 'defesaPenaltis'
    ];
}

/**
 * Catálogo das 15 posições (índices 0..14 da StringPosicoes) e perfis compatíveis.
 *
 * @return array
 */
function aderencia_mapa_posicoes() {
    return [
        0  => ['sigla' => 'G',  'nome' => 'Goleiro',          'lado' => 'C', 'css' => 'posGoleiro',      'perfis' => ['Goleiro Ágil', 'Goleiro Seguro', 'Goleiro Espalhafatoso', 'Pegador de Pênaltis', 'Goleiro de Presença', 'Goleiro Líbero']],
        1  => ['sigla' => 'LD', 'nome' => 'Lateral Direito',  'lado' => 'D', 'css' => 'posLD',           'perfis' => ['Lateral Defensivo', 'Lateral Incansável', 'Lateral Construtor', 'Ala Ofensivo']],
        2  => ['sigla' => 'LE', 'nome' => 'Lateral Esquerdo', 'lado' => 'E', 'css' => 'posLE',           'perfis' => ['Lateral Defensivo', 'Lateral Incansável', 'Lateral Construtor', 'Ala Ofensivo']],
        3  => ['sigla' => 'Z',  'nome' => 'Zagueiro',         'lado' => 'C', 'css' => 'posZagueiro',     'perfis' => ['Beque Central', 'Quarto Zagueiro', 'Líbero']],
        4  => ['sigla' => 'AD', 'nome' => 'Ala Direito',      'lado' => 'D', 'css' => 'posAD',           'perfis' => ['Ala Ofensivo', 'Lateral Incansável', 'Meia Lateral']],
        5  => ['sigla' => 'AE', 'nome' => 'Ala Esquerdo',     'lado' => 'E', 'css' => 'posAE',           'perfis' => ['Ala Ofensivo', 'Lateral Incansável', 'Meia Lateral']],
        6  => ['sigla' => 'V',  'nome' => 'Volante',          'lado' => 'C', 'css' => 'posVolante',      'perfis' => ['Cabeça de Área', 'Volante de Raça', '2º Volante']],
        7  => ['sigla' => 'MD', 'nome' => 'Meia Direito',     'lado' => 'D', 'css' => 'posMD',           'perfis' => ['Meia Lateral', 'Carregador de Piano', 'Ala Ofensivo']],
        8  => ['sigla' => 'ME', 'nome' => 'Meia Esquerdo',    'lado' => 'E', 'css' => 'posME',           'perfis' => ['Meia Lateral', 'Carregador de Piano', 'Ala Ofensivo']],
        9  => ['sigla' => 'M',  'nome' => 'Meia Central',     'lado' => 'C', 'css' => 'posMeia',         'perfis' => ['Meia Controlador', 'Carregador de Piano', '2º Volante', 'Armador de Cadência', 'Armador Arisco']],
        10 => ['sigla' => 'PD', 'nome' => 'Ponta Direito',    'lado' => 'D', 'css' => 'posPD',           'perfis' => ['Ponta Fixo', 'Ponta Agudo', 'Atacante de Movimentação']],
        11 => ['sigla' => 'PE', 'nome' => 'Ponta Esquerdo',   'lado' => 'E', 'css' => 'posPE',           'perfis' => ['Ponta Fixo', 'Ponta Agudo', 'Atacante de Movimentação']],
        12 => ['sigla' => 'MA', 'nome' => 'Armador',          'lado' => 'C', 'css' => 'posArmador',      'perfis' => ['Armador de Cadência', 'Armador Arisco']],
        13 => ['sigla' => 'AM', 'nome' => 'Atacante Móvel',   'lado' => 'C', 'css' => 'posAtacanteMov',  'perfis' => ['Atacante de Movimentação', '2º Atacante']],
        14 => ['sigla' => 'AA', 'nome' => 'Atacante de Área', 'lado' => 'C', 'css' => 'posAtacanteArea', 'perfis' => ['Atacante de Área', 'Centroavante Oportunista']],
    ];
}

/**
 * Mapeamento primário de cada perfil para índices de posição sugerida (Opção B).
 *
 * @return array
 */
function aderencia_perfil_para_posicoes() {
    return [
        'Lateral Defensivo'        => [1, 2],
        'Lateral Incansável'       => [1, 2],
        'Lateral Construtor'       => [1, 2],
        'Ala Ofensivo'             => [4, 5],
        'Beque Central'            => [3],
        'Quarto Zagueiro'          => [3],
        'Líbero'                   => [3],
        'Cabeça de Área'           => [6],
        'Volante de Raça'          => [6],
        '2º Volante'               => [6],
        'Meia Lateral'             => [7, 8],
        'Carregador de Piano'      => [9],
        'Meia Controlador'         => [9],
        'Armador de Cadência'      => [12],
        'Armador Arisco'           => [12],
        'Ponta Fixo'               => [10, 11],
        'Ponta Agudo'              => [10, 11],
        'Atacante de Movimentação' => [13],
        '2º Atacante'              => [13],
        'Atacante de Área'         => [14],
        'Centroavante Oportunista' => [14],
        'Goleiro Ágil'             => [0],
        'Goleiro Seguro'           => [0],
        'Goleiro Espalhafatoso'    => [0],
        'Pegador de Pênaltis'      => [0],
        'Goleiro de Presença'      => [0],
        'Goleiro Líbero'           => [0],
    ];
}

/**
 * Três novos perfis complementares para ampliar cobertura sem duplicar existentes.
 *
 * @return array
 */
function aderencia_perfis_extras() {
    return [
        [
            'nome' => 'Ponta Agudo',
            'marcacao' => 3, 'desarme' => 3, 'visaoJogo' => 5, 'movimentacao' => 7,
            'cruzamentos' => 5, 'cabeceamento' => 3, 'tecnica' => 7, 'controleBola' => 7,
            'finalizacao' => 7, 'faroGol' => 6, 'velocidade' => 5, 'forca' => 3,
            'reflexos' => 0, 'seguranca' => 0, 'saidas' => 0, 'jogoAereo' => 0, 'lancamentos' => 0, 'defesaPenaltis' => 0,
            'soma' => 61
        ],
        [
            'nome' => 'Lateral Construtor',
            'marcacao' => 6, 'desarme' => 6, 'visaoJogo' => 6, 'movimentacao' => 6,
            'cruzamentos' => 6, 'cabeceamento' => 3, 'tecnica' => 5, 'controleBola' => 6,
            'finalizacao' => 4, 'faroGol' => 3, 'velocidade' => 4, 'forca' => 4,
            'reflexos' => 0, 'seguranca' => 0, 'saidas' => 0, 'jogoAereo' => 0, 'lancamentos' => 0, 'defesaPenaltis' => 0,
            'soma' => 59
        ],
        [
            'nome' => 'Goleiro Líbero',
            'marcacao' => 0, 'desarme' => 0, 'visaoJogo' => 0, 'movimentacao' => 0,
            'cruzamentos' => 0, 'cabeceamento' => 0, 'tecnica' => 0, 'controleBola' => 0,
            'finalizacao' => 0, 'faroGol' => 0, 'velocidade' => 0, 'forca' => 0,
            'reflexos' => 8, 'seguranca' => 7, 'saidas' => 10, 'jogoAereo' => 6, 'lancamentos' => 10, 'defesaPenaltis' => 6,
            'soma' => 47
        ],
    ];
}

/**
 * Normaliza as chaves de um registro de atributos ou perfil para camelCase padrão.
 *
 * @param array $raw
 * @return array
 */
function aderencia_normalizar_registro(array $raw) {
    $lowerMap = [];
    foreach ($raw as $k => $v) {
        $lowerMap[strtolower((string)$k)] = $v;
    }

    $todasChaves = array_merge(aderencia_chaves_linha(), aderencia_chaves_goleiro());
    $out = [];
    if (isset($lowerMap['nome'])) {
        $out['nome'] = (string)$lowerMap['nome'];
    }
    foreach ($todasChaves as $key) {
        $lk = strtolower($key);
        $out[$key] = isset($lowerMap[$lk]) ? (float)$lowerMap[$lk] : 0.0;
    }
    return $out;
}

/**
 * Extrai apenas os atributos relevantes da categoria (linha ou goleiro).
 *
 * @param array $source
 * @param bool $isGoleiro
 * @return array
 */
function aderencia_extrair_atributos(array $source, $isGoleiro) {
    $norm = aderencia_normalizar_registro($source);
    $keys = $isGoleiro ? aderencia_chaves_goleiro() : aderencia_chaves_linha();
    $out = [];
    foreach ($keys as $k) {
        $out[$k] = $norm[$k];
    }
    return $out;
}

/**
 * Mescla perfis vindos do banco com os 3 extras garantidos (sem duplicar por nome).
 *
 * @param array $perfisDb
 * @return array
 */
function aderencia_mesclar_perfis(array $perfisDb) {
    $resultado = [];
    $vistos = [];

    foreach ($perfisDb as $p) {
        $norm = aderencia_normalizar_registro((array)$p);
        $nome = trim((string)($norm['nome'] ?? ''));
        if ($nome === '' || isset($vistos[$nome])) {
            continue;
        }
        $vistos[$nome] = true;
        $resultado[] = $norm;
    }

    foreach (aderencia_perfis_extras() as $extra) {
        $norm = aderencia_normalizar_registro($extra);
        $nome = trim((string)($norm['nome'] ?? ''));
        if ($nome === '' || isset($vistos[$nome])) {
            continue;
        }
        $vistos[$nome] = true;
        $resultado[] = $norm;
    }

    return $resultado;
}

/**
 * Detecta se os atributos estão zerados ou chapados (uniformes, respeitando tetos 5 vs 7 vs 10).
 *
 * @param array $attrsBrutos
 * @param bool $isGoleiro
 * @return bool
 */
function aderencia_is_zerado(array $attrsBrutos, $isGoleiro) {
    $attrs = aderencia_extrair_atributos($attrsBrutos, $isGoleiro);
    $soma = array_sum($attrs);
    if ($soma <= 0.001) {
        return true;
    }

    if ($isGoleiro) {
        return (max($attrs) - min($attrs)) <= 0.25;
    }

    $keysTeto7 = [
        'marcacao', 'desarme', 'visaoJogo', 'movimentacao',
        'cruzamentos', 'cabeceamento', 'tecnica', 'controleBola',
        'finalizacao', 'faroGol'
    ];
    $vals10 = [];
    foreach ($keysTeto7 as $k) {
        $vals10[] = $attrs[$k];
    }
    $amp10 = max($vals10) - min($vals10);
    if ($amp10 > 0.25) {
        return false;
    }

    $vel = $attrs['velocidade'];
    $for = $attrs['forca'];
    if (abs($vel - $for) > 0.25) {
        return false;
    }

    $media10 = array_sum($vals10) / count($vals10);
    if (abs($vel - $media10) <= 0.35) {
        return true;
    }

    // Fallback uniforme em níveis altos onde velocidade e força batem no teto 5 junto aos demais >= 4.75
    return ($vel >= 4.75 && $for >= 4.75 && $media10 >= 4.75);
}

/**
 * Executa adjustAttributes a partir de um array associativo de atributos.
 *
 * @param bool $isGoleiro
 * @param float|int $nivel
 * @param array $attrs
 * @return array
 */
function aderencia_chamar_adjust($isGoleiro, $nivel, array $attrs) {
    $n = aderencia_normalizar_registro($attrs);
    return adjustAttributes(
        (bool)$isGoleiro,
        (float)$nivel,
        $n['marcacao'], $n['desarme'], $n['visaoJogo'], $n['movimentacao'],
        $n['cruzamentos'], $n['cabeceamento'], $n['tecnica'], $n['controleBola'],
        $n['finalizacao'], $n['faroGol'], $n['velocidade'], $n['forca'],
        $n['reflexos'], $n['seguranca'], $n['saidas'], $n['jogoAereo'],
        $n['lancamentos'], $n['defesaPenaltis']
    );
}

/**
 * Correlação de Pearson sobre atributos normalizados pelo teto (5, 7 ou 10).
 *
 * @param array $a
 * @param array $b
 * @param bool $isGoleiro
 * @return float
 */
function aderencia_correlacao_pearson(array $a, array $b, $isGoleiro) {
    $keys = $isGoleiro ? aderencia_chaves_goleiro() : aderencia_chaves_linha();
    $va = [];
    $vb = [];

    foreach ($keys as $k) {
        if ($isGoleiro) {
            $teto = 10.0;
        } elseif ($k === 'velocidade' || $k === 'forca') {
            $teto = 5.0;
        } else {
            $teto = 7.0;
        }
        $va[] = ((float)($a[$k] ?? 0.0)) / $teto;
        $vb[] = ((float)($b[$k] ?? 0.0)) / $teto;
    }

    $n = count($va);
    if ($n === 0) {
        return 0.0;
    }

    $ma = array_sum($va) / $n;
    $mb = array_sum($vb) / $n;
    $num = 0.0;
    $da = 0.0;
    $db = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $xa = $va[$i] - $ma;
        $xb = $vb[$i] - $mb;
        $num += $xa * $xb;
        $da += $xa * $xa;
        $db += $xb * $xb;
    }

    if ($da <= 1e-9 || $db <= 1e-9) {
        return 0.0;
    }
    return $num / sqrt($da * $db);
}

/**
 * Calcula aderência entre StringPosicoes e atributos do jogador.
 *
 * @param array $attrsBrutos
 * @param string $stringPosicoes
 * @param array $perfisDb
 * @return array
 */
function aderencia_avaliar(array $attrsBrutos, $stringPosicoes, array $perfisDb) {
    $sp = str_pad((string)$stringPosicoes, 15, '0');
    $mapa = aderencia_mapa_posicoes();
    $posIndices = [];
    $posicoesAtuais = [];
    $perfisCompativeis = [];
    $vistosPerfis = [];

    for ($i = 0; $i < 15; $i++) {
        if ($sp[$i] === '1' && isset($mapa[$i])) {
            $posIndices[] = $i;
            $posicoesAtuais[] = [
                'idx' => $i,
                'sigla' => $mapa[$i]['sigla'],
                'nome' => $mapa[$i]['nome'],
                'lado' => $mapa[$i]['lado'],
            ];
            foreach ($mapa[$i]['perfis'] as $pNome) {
                if (!isset($vistosPerfis[$pNome])) {
                    $vistosPerfis[$pNome] = true;
                    $perfisCompativeis[] = $pNome;
                }
            }
        }
    }

    $isGoleiro = ($sp[0] === '1');
    $semPosicao = (count($posIndices) === 0);
    $perfisTodos = aderencia_mesclar_perfis($perfisDb);

    $keys = $isGoleiro ? aderencia_chaves_goleiro() : aderencia_chaves_linha();
    $perfisCategoria = [];
    foreach ($perfisTodos as $p) {
        $somaCat = 0.0;
        foreach ($keys as $k) {
            $somaCat += $p[$k];
        }
        if ($somaCat > 0.0) {
            $perfisCategoria[] = $p;
        }
    }

    $podeAdicionarPosicao = (!$isGoleiro && count($posIndices) > 0 && count($posIndices) < 3);

    if (aderencia_is_zerado($attrsBrutos, $isGoleiro)) {
        return [
            'estado' => 'zerado',
            'aderencia' => 0,
            'isGoleiro' => $isGoleiro,
            'semPosicao' => $semPosicao,
            'posicoesAtuais' => $posicoesAtuais,
            'perfisCompativeis' => $perfisCompativeis,
            'melhorPerfilPosicao' => null,
            'melhorPerfilGlobal' => null,
            'posicoesSugeridas' => [],
            'podeAdicionarPosicao' => $podeAdicionarPosicao,
        ];
    }

    $attrsCat = aderencia_extrair_atributos($attrsBrutos, $isGoleiro);
    $ranking = [];
    foreach ($perfisCategoria as $p) {
        $ranking[] = [
            'nome' => $p['nome'],
            'r' => aderencia_correlacao_pearson($attrsCat, $p, $isGoleiro),
        ];
    }

    usort($ranking, function ($a, $b) {
        return $b['r'] <=> $a['r'];
    });

    $melhorGlobal = $ranking[0] ?? ['nome' => null, 'r' => 0.0];
    $melhorPos = null;
    foreach ($ranking as $item) {
        if (isset($vistosPerfis[$item['nome']])) {
            $melhorPos = $item;
            break;
        }
    }

    if ($isGoleiro) {
        $rPos = $melhorPos ? $melhorPos['r'] : $melhorGlobal['r'];
        $aderencia = (int)round(100.0 * max(0.0, min(1.0, ($rPos + 0.15) / 1.0)));
        $aderencia = max(60, $aderencia);
        return [
            'estado' => 'coerente',
            'aderencia' => $aderencia,
            'isGoleiro' => true,
            'semPosicao' => $semPosicao,
            'posicoesAtuais' => $posicoesAtuais,
            'perfisCompativeis' => $perfisCompativeis,
            'melhorPerfilPosicao' => $melhorPos['nome'] ?? $melhorGlobal['nome'],
            'melhorPerfilGlobal' => $melhorGlobal['nome'],
            'posicoesSugeridas' => [],
            'podeAdicionarPosicao' => false,
        ];
    }

    if ($semPosicao || $melhorPos === null) {
        $aderencia = 0;
        $estado = 'baixa';
    } else {
        $rPos = $melhorPos['r'];
        $rGlobal = $melhorGlobal['r'];
        $gap = max(0.0, $rGlobal - $rPos);
        $scoreAbs = max(0.0, min(1.0, ($rPos + 0.15) / 1.0));
        $penalidadeGap = max(0.0, min(1.0, $gap / 0.45));
        $aderencia = (int)round(100.0 * max(0.0, min(1.0, $scoreAbs * (1.0 - 0.65 * $penalidadeGap))));
        $estado = ($aderencia < 60) ? 'baixa' : 'coerente';
    }

    $posicoesSugeridas = [];
    if ($estado === 'baixa' && !empty($ranking)) {
        $posicoesSugeridas = aderencia_sugerir_posicoes($ranking, $posIndices, $posicoesAtuais);
    }

    return [
        'estado' => $estado,
        'aderencia' => $aderencia,
        'isGoleiro' => false,
        'semPosicao' => $semPosicao,
        'posicoesAtuais' => $posicoesAtuais,
        'perfisCompativeis' => $perfisCompativeis,
        'melhorPerfilPosicao' => $melhorPos['nome'] ?? null,
        'melhorPerfilGlobal' => $melhorGlobal['nome'],
        'posicoesSugeridas' => $posicoesSugeridas,
        'podeAdicionarPosicao' => $podeAdicionarPosicao,
    ];
}

/**
 * Gera sugestões de posição preservando o lado de campo (D/E) quando aplicável.
 *
 * @param array $ranking
 * @param array $posIndices
 * @param array $posicoesAtuais
 * @return array
 */
function aderencia_sugerir_posicoes(array $ranking, array $posIndices, array $posicoesAtuais) {
    $mapa = aderencia_mapa_posicoes();
    $perfilParaPos = aderencia_perfil_para_posicoes();

    $temD = false;
    $temE = false;
    foreach ($posicoesAtuais as $pa) {
        if ($pa['lado'] === 'D') $temD = true;
        if ($pa['lado'] === 'E') $temE = true;
    }
    $ladoPreferencial = null;
    if ($temD && !$temE) {
        $ladoPreferencial = 'D';
    } elseif ($temE && !$temD) {
        $ladoPreferencial = 'E';
    }

    $rMax = $ranking[0]['r'];
    $candidatosPerfis = [$ranking[0]];
    if (isset($ranking[1]) && ($rMax - $ranking[1]['r']) <= 0.08) {
        $p1Pos = $perfilParaPos[$ranking[0]['nome']] ?? [];
        $p2Pos = $perfilParaPos[$ranking[1]['nome']] ?? [];
        if ($p1Pos !== $p2Pos) {
            $candidatosPerfis[] = $ranking[1];
        }
    }

    $sugestoes = [];
    $indicesVistos = [];
    $atuaisSet = array_flip($posIndices);

    foreach ($candidatosPerfis as $cand) {
        $indicesAlvo = $perfilParaPos[$cand['nome']] ?? [];
        if (empty($indicesAlvo)) {
            continue;
        }

        $ladoPreservado = false;
        if (count($indicesAlvo) === 2 && $ladoPreferencial !== null) {
            $filtrados = [];
            foreach ($indicesAlvo as $idx) {
                if (isset($mapa[$idx]) && $mapa[$idx]['lado'] === $ladoPreferencial) {
                    $filtrados[] = $idx;
                }
            }
            if (!empty($filtrados)) {
                $indicesAlvo = $filtrados;
                $ladoPreservado = true;
            }
        }

        foreach ($indicesAlvo as $idx) {
            if (isset($atuaisSet[$idx]) || isset($indicesVistos[$idx]) || !isset($mapa[$idx])) {
                continue;
            }
            $indicesVistos[$idx] = true;
            $sugestoes[] = [
                'idx' => $idx,
                'sigla' => $mapa[$idx]['sigla'],
                'nome' => $mapa[$idx]['nome'],
                'lado' => $mapa[$idx]['lado'],
                'perfilOrigem' => $cand['nome'],
                'ladoPreservado' => $ladoPreservado,
            ];
        }
    }

    return $sugestoes;
}

/**
 * Gera vetor de atributos normalizado para jogador zerado/chapado a partir de um arquétipo,
 * com ruído determinístico leve proporcional ao teto de cada atributo (5, 7 ou 10).
 *
 * @param int $idJogador
 * @param float|int $nivel
 * @param bool $isGoleiro
 * @param string $nomePerfil
 * @param array $perfisDb
 * @return array
 */
function aderencia_gerar_por_arquetipo($idJogador, $nivel, $isGoleiro, $nomePerfil, array $perfisDb) {
    $perfisTodos = aderencia_mesclar_perfis($perfisDb);
    $perfilEscolhido = null;
    foreach ($perfisTodos as $p) {
        if ($p['nome'] === $nomePerfil) {
            $perfilEscolhido = $p;
            break;
        }
    }

    if ($perfilEscolhido === null) {
        return aderencia_chamar_adjust($isGoleiro, $nivel, []);
    }

    $keys = $isGoleiro ? aderencia_chaves_goleiro() : aderencia_chaves_linha();
    $attrs = [];
    foreach ($keys as $k) {
        if ($isGoleiro) {
            $teto = 10.0;
        } elseif ($k === 'velocidade' || $k === 'forca') {
            $teto = 5.0;
        } else {
            $teto = 7.0;
        }

        // Mapeia crc32 para [-1.0, +1.0] de forma determinística por jogador+perfil+atributo
        $hash = crc32("confusa_arq:" . (int)$idJogador . ":" . $nomePerfil . ":" . $k);
        $signed = (($hash % 2001) / 1000.0) - 1.0;
        $val = $perfilEscolhido[$k] + ($signed * 0.08 * $teto);
        $attrs[$k] = max(0.5, $val);
    }

    return aderencia_chamar_adjust($isGoleiro, $nivel, $attrs);
}

/**
 * Aplica puxão suave (blend linear) entre atributos salvos e arquétipo-alvo da posição,
 * mantendo ambos na mesma escala do nível antes e depois da interpolação.
 *
 * @param array $attrsSalvos
 * @param float|int $nivel
 * @param bool $isGoleiro
 * @param string $nomePerfilAlvo
 * @param array $perfisDb
 * @param float $alpha
 * @return array
 */
function aderencia_puxao_suave(array $attrsSalvos, $nivel, $isGoleiro, $nomePerfilAlvo, array $perfisDb, $alpha = 0.35) {
    $perfisTodos = aderencia_mesclar_perfis($perfisDb);
    $perfilAlvo = null;
    foreach ($perfisTodos as $p) {
        if ($p['nome'] === $nomePerfilAlvo) {
            $perfilAlvo = $p;
            break;
        }
    }

    $atualAjustado = aderencia_chamar_adjust($isGoleiro, $nivel, $attrsSalvos);
    if ($perfilAlvo === null) {
        return $atualAjustado;
    }

    $alvoAjustado = aderencia_chamar_adjust($isGoleiro, $nivel, $perfilAlvo);
    $keys = $isGoleiro ? aderencia_chaves_goleiro() : aderencia_chaves_linha();
    $blended = [];
    foreach ($keys as $k) {
        $blended[$k] = ((1.0 - $alpha) * (float)$atualAjustado[$k]) + ($alpha * (float)$alvoAjustado[$k]);
    }

    return aderencia_chamar_adjust($isGoleiro, $nivel, $blended);
}
