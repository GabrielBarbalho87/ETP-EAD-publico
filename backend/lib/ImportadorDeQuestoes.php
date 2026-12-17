<?php
// ============================================================
// ImportadorDeQuestoes.php — LÊ AS LINHAS DO ARQUIVO E DESCOBRE
// ONDE ESTÃO AS PERGUNTAS.
//
// POR QUE ISTO EXISTE (pedido da direção, 21/08/2026)
// ---------------------------------------------------
// "Ao invés de ir criar as questões dentro da plataforma, o
// professor sobe as questões salvas no Word e elas já dão pra
// responder dentro da plataforma."
//
// Digitar 40 questões uma a uma na tela é o que trava o
// professor. Ele já tem a prova pronta no Word — o trabalho do
// sistema é aproveitar esse arquivo.
//
// ⚠️ A REGRA DE OURO DESTE ARQUIVO: ELE NÃO SALVA NADA.
// Ele lê e devolve uma proposta. Quem decide é o professor, na
// tela de conferência, e só depois de ele clicar em "Salvar
// banco" alguma coisa encosta no banco de dados. Nenhum leitor
// de documento acerta 100% — deixar ele gravar direto seria
// deixar entrar lixo no banco de questões dos alunos, e ninguém
// descobriria antes do aluno reclamar.
//
// COMO ELE ENTENDE O DOCUMENTO
// ----------------------------
//   Aula 2                     <- daqui pra baixo é da aula 2
//   1) Qual é o sinal vital…   <- número + pontuação = pergunta
//   a) Temperatura             <- letra + pontuação = alternativa
//   b) Pressão                    (a certa vem em negrito, ou
//   c) Pulso                       marcada com *, ou no gabarito)
//   Resposta: B                <- gabarito de uma pergunta só
//   …
//   GABARITO                   <- ou o gabarito de todas, no fim
//   1-A, 2-C, 3-B
//
// A escola vai distribuir um MODELO do Word pros professores
// (frontend/public/modelo-questoes-etp.docx), então o formato
// acima é o que se espera. Mesmo assim o leitor aceita as
// variações mais comuns — quem escreve é gente, não máquina.
// ============================================================

final class ImportadorDeQuestoes
{
    /** Teto de sanidade. Prova de 300 questões não existe; o que
     *  existe é arquivo estranho virando milhares de "perguntas"
     *  e travando a tela do professor. */
    private const MAX_QUESTOES = 300;

    /** Quantas alternativas uma pergunta pode ter (a…h). */
    private const MAX_ALTERNATIVAS = 8;

    /**
     * @param array      $linhas     o que o LeitorDocx devolveu
     * @param array      $aulas      [['id','ordem','titulo'], …] do módulo
     * @param int|null   $aulaPadrao onde cai o que o arquivo não disser
     *
     * @return array ['questoes' => [...], 'avisos' => [...], 'resumo' => [...]]
     */
    public static function ler(array $linhas, array $aulas, ?int $aulaPadrao = null): array
    {
        $avisos    = [];
        $questoes  = [];
        $atual     = null;          // a pergunta sendo montada
        $aulaAtual = $aulaPadrao;
        $ondeEstou = 'enunciado';   // 'enunciado' ou 'alternativa'

        $noGabarito     = false;
        $textoGabarito  = '';
        // Quantas linhas com cara de pergunta apareceram DEPOIS do
        // "Gabarito". Ver o aviso lá embaixo: é o caso do professor
        // que põe um gabarito no fim de cada aula.
        $engolidasPeloGabarito = 0;

        $guardar = function () use (&$atual, &$questoes) {
            if ($atual !== null) {
                $questoes[] = $atual;
                $atual = null;
            }
        };

        foreach ($linhas as $linha) {
            $texto = trim($linha['texto'] ?? '');
            if ($texto === '') {
                continue;
            }

            // ---- Depois do "GABARITO", tudo é gabarito ----
            if ($noGabarito) {
                $textoGabarito .= ' ' . $texto;
                // "1) " seguido de um texto comprido não é uma linha
                // de gabarito ("1-A" tem 3 letras) — é pergunta que
                // ficou do lado errado da divisa.
                if (preg_match('/^\(?\s*\d{1,3}\s*[).\-–—:]\s*(.{15,})$/u', $texto)) {
                    $engolidasPeloGabarito++;
                }
                continue;
            }

            // ---- "Resposta: B" logo depois de uma pergunta ----
            // ⚠️ Vem ANTES do teste de seção de gabarito, senão a
            // palavra "Resposta" abriria a seção final e o resto do
            // arquivo (as outras 30 perguntas) seria engolido.
            if ($atual !== null && preg_match(
                '/^(?:resposta|gabarito|resp\.?)\s*(?:correta|certa)?\s*[:\-–—]?\s*\(?\s*([a-hA-H])\s*\)?\.?$/iu',
                $texto,
                $m
            )) {
                $atual['gabarito_letra'] = strtolower($m[1]);
                continue;
            }

            // ---- A seção de gabarito do arquivo inteiro ----
            if (preg_match(
                '/^(?:gabarito|respostas?\s*(?:corretas?)?)\s*[:\-–—]?\s*(.*)$/iu',
                $texto,
                $m
            ) && self::pareceCabecalhoDeGabarito($m[1] ?? '')) {
                $noGabarito    = true;
                $textoGabarito = ' ' . ($m[1] ?? '');
                $guardar();
                continue;
            }

            // ---- "Aula 3" / "Perguntas gerais" ----
            $marcadorDeAula = self::acharMarcadorDeAula($texto, $aulas);
            if ($marcadorDeAula !== null) {
                $guardar();
                $aulaAtual = $marcadorDeAula['aula_id'];
                if (!empty($marcadorDeAula['aviso'])) {
                    $avisos[] = $marcadorDeAula['aviso'];
                }
                continue;
            }

            // ---- Uma alternativa ----
            // Só faz sentido se já existe uma pergunta aberta; solta
            // no meio do nada, é texto comum.
            if ($atual !== null && preg_match(
                '/^\(?\s*([a-hA-H])\s*[).\-–—:]\s*(.*)$/u',
                $texto,
                $m
            )) {
                [$conteudo, $marcadoNoTexto] = self::separarMarca(trim($m[2]));

                $atual['alternativas'][] = [
                    'letra'   => strtolower($m[1]),
                    'texto'   => $conteudo,
                    'marcada' => $marcadoNoTexto || !empty($linha['marcada']),
                ];
                $ondeEstou = 'alternativa';
                continue;
            }

            // ---- Uma pergunta nova ----
            $inicio = self::acharInicioDePergunta($texto, $linha, $atual);
            if ($inicio !== null) {
                $guardar();
                $atual = [
                    'numero'         => $inicio['numero'],
                    'enunciado'      => $inicio['enunciado'],
                    'aula_id'        => $aulaAtual,
                    'alternativas'   => [],
                    'gabarito_letra' => null,
                ];
                $ondeEstou = 'enunciado';
                continue;
            }

            // ---- Nada disso: é continuação do que veio antes ----
            // Pergunta com duas linhas, alternativa comprida que
            // virou de linha. Sem isto, metade do texto sumiria.
            if ($atual === null) {
                continue;   // ainda nem começou: é título, cabeçalho…
            }
            if ($ondeEstou === 'alternativa' && $atual['alternativas']) {
                $ultima = count($atual['alternativas']) - 1;
                $atual['alternativas'][$ultima]['texto'] =
                    trim($atual['alternativas'][$ultima]['texto'] . ' ' . $texto);
                if (!empty($linha['marcada'])) {
                    $atual['alternativas'][$ultima]['marcada'] = true;
                }
            } else {
                $atual['enunciado'] = trim($atual['enunciado'] . ' ' . $texto);
            }
        }

        $guardar();

        // ------------------------------------------------------------
        // Agora que tudo foi lido: aplicar o gabarito e conferir.
        // ------------------------------------------------------------
        $doGabarito = self::lerGabarito($textoGabarito);

        if ($engolidasPeloGabarito > 0) {
            $avisos[] = "Depois da palavra “Gabarito” ainda havia {$engolidasPeloGabarito} linha(s) "
                      . 'com cara de pergunta. O sistema considera que o gabarito vem no FIM do '
                      . 'arquivo — se você separa gabarito por aula, mande um arquivo por aula.';
        }

        return self::fechar($questoes, $doGabarito, $avisos);
    }

    // ------------------------------------------------------------
    // "ISTO AQUI É O COMEÇO DE UMA PERGUNTA?"
    // ------------------------------------------------------------
    private static function acharInicioDePergunta(string $texto, array $linha, ?array $atual): ?array
    {
        // "Questão 4 -", "Pergunta 4)", "4)", "4 -", "4."
        if (preg_match(
            '/^(?:quest[ãa]o|pergunta)?\s*0*(\d{1,3})\s*[).\-–—:]\s*(.*)$/iu',
            $texto,
            $m
        )) {
            return ['numero' => (int)$m[1], 'enunciado' => trim($m[2])];
        }

        // "Questão 4" sem pontuação nenhuma depois do número.
        if (preg_match('/^(?:quest[ãa]o|pergunta)\s*0*(\d{1,3})\s*$/iu', $texto, $m)) {
            return ['numero' => (int)$m[1], 'enunciado' => ''];
        }

        // ⚠️ O PLANO B: o Word numerando sozinho.
        // Quem usa o botão de lista numerada do Word NÃO tem o "1)"
        // escrito no arquivo — o número é desenhado na hora de
        // exibir e não existe no texto. Sem este caso, um arquivo
        // inteiro feito com lista automática seria lido como um
        // parágrafo gigante e nenhuma pergunta apareceria.
        // Nível 0 = a numeração de fora (as perguntas); os níveis
        // de dentro são as alternativas, tratadas mais acima.
        if (!empty($linha['lista']) && (int)($linha['nivel'] ?? 0) === 0) {
            // Só vale como pergunta nova se a de antes já tiver
            // alternativas — senão duas linhas seguidas do enunciado
            // virariam duas perguntas vazias.
            if ($atual === null || !empty($atual['alternativas'])) {
                return ['numero' => null, 'enunciado' => $texto];
            }
        }

        return null;
    }

    // ------------------------------------------------------------
    // "AULA 2", "AULA: SINAIS VITAIS", "PERGUNTAS GERAIS"
    //
    // 🔒 A trava do tamanho é o que impede um enunciado que começa
    // com "Aula 2 apresentou o conceito de…" de ser confundido com
    // um marcador e engolir a pergunta inteira. Marcador é curto e
    // não pergunta nada.
    // ------------------------------------------------------------
    private static function acharMarcadorDeAula(string $texto, array $aulas): ?array
    {
        if (mb_strlen($texto) > 90 || str_contains($texto, '?')) {
            return null;
        }

        // "Perguntas gerais do módulo" — as que só caem na revisão.
        if (preg_match('/^(?:perguntas?\s+)?gerais(?:\s+do\s+m[óo]dulo)?\s*[:.]?$/iu', $texto)) {
            return ['aula_id' => null];
        }

        // "Aula 3", "Aula 3 - Sinais vitais", "AULA 03:"
        if (preg_match('/^aula\s*0*(\d{1,3})\b\s*[:.\-–—]?\s*(.*)$/iu', $texto, $m)) {
            $numero = (int)$m[1];
            foreach ($aulas as $a) {
                if ((int)$a['ordem'] === $numero) {
                    return ['aula_id' => (int)$a['id']];
                }
            }
            return [
                'aula_id' => null,
                'aviso'   => "O arquivo fala em “Aula {$numero}”, mas este módulo não tem uma aula "
                           . "com esse número. As perguntas daí em diante ficaram como gerais do "
                           . "módulo — arrume a aula delas antes de salvar.",
            ];
        }

        // "Aula: Sinais vitais" — pelo nome.
        if (preg_match('/^aula\s*[:\-–—]\s*(.+?)\s*[.:]?$/iu', $texto, $m)) {
            $procurado = self::semAcento($m[1]);
            foreach ($aulas as $a) {
                if (self::semAcento($a['titulo']) === $procurado) {
                    return ['aula_id' => (int)$a['id']];
                }
            }
            return [
                'aula_id' => null,
                'aviso'   => "O arquivo fala na aula “{$m[1]}”, que não existe neste módulo. "
                           . "As perguntas daí em diante ficaram como gerais do módulo.",
            ];
        }

        return null;
    }

    /**
     * A palavra "Gabarito"/"Resposta" só abre a seção final quando
     * ela é o assunto da linha.
     *
     * ⚠️ ISTO É MAIS DELICADO DO QUE PARECE. A partir daqui o
     * leitor para de procurar perguntas — então um falso positivo
     * apaga em silêncio todo o resto do arquivo. Uma alternativa
     * escrita como "Resposta: a pressão arterial" abriria a seção
     * e o professor perderia 30 questões sem entender por quê.
     *
     * Por isso a exigência: depois da palavra ou não vem nada
     * (é um título), ou vem algo com cara de gabarito mesmo —
     * número e letra, tipo "1-A".
     *
     * @param string $resto o que veio DEPOIS da palavra
     */
    private static function pareceCabecalhoDeGabarito(string $resto): bool
    {
        $resto = trim($resto);

        if ($resto === '') {
            return true;   // "GABARITO" sozinho na linha
        }
        if (mb_strlen($resto) > 200) {
            return false;  // é frase, não é lista de respostas
        }

        return (bool)preg_match('/\d\s*[-–—.:)]?\s*[a-hA-H](?![\p{L}\p{N}])/u', $resto);
    }

    // ------------------------------------------------------------
    // MARCAS ESCRITAS DENTRO DA ALTERNATIVA
    //
    // Além do negrito, muita gente aponta a certa com um asterisco,
    // um (X) ou escrevendo "(correta)" no fim. Elas precisam sair
    // do texto: "Brasília*" apareceria assim pro aluno.
    // ------------------------------------------------------------
    private static function separarMarca(string $texto): array
    {
        $marcado = false;

        // No começo: * , ** , (X) , [x] , ✔ , →
        if (preg_match('/^(\*+|\[\s*[xX✓✔]\s*\]|\(\s*[xX✓✔]\s*\)|[✓✔→»›])\s*/u', $texto, $m)) {
            $texto   = trim(mb_substr($texto, mb_strlen($m[0])));
            $marcado = true;
        }

        // No fim: * , ✔ , (correta) , (certa) , (R) , - correta
        if (preg_match(
            '/\s*(?:\*+|[✓✔]|\(\s*(?:correta|certa|resposta|r|x)\s*\)|[-–—]\s*(?:correta|certa|resposta))\s*$/iu',
            $texto,
            $m
        )) {
            $texto   = trim(mb_substr($texto, 0, mb_strlen($texto) - mb_strlen($m[0])));
            $marcado = true;
        }

        return [trim($texto), $marcado];
    }

    // ------------------------------------------------------------
    // O GABARITO DO FIM: "1-A, 2-C, 3-B" (ou um por linha)
    // ------------------------------------------------------------
    private static function lerGabarito(string $texto): array
    {
        $mapa = [];
        if (trim($texto) === '') {
            return $mapa;
        }

        // Número, uma pontuação qualquer no meio (ou nenhuma), e a
        // letra. O "(?![\p{L}\p{N}])" no fim é o que impede
        // "questão 3 alternativa..." de virar (3 → a): ali a letra
        // "a" é o começo de uma palavra, não uma resposta.
        preg_match_all(
            '/(\d{1,3})\s*[-–—.:)]?\s*([a-hA-H])(?![\p{L}\p{N}])/u',
            $texto,
            $achados,
            PREG_SET_ORDER
        );

        foreach ($achados as $a) {
            $numero = (int)$a[1];
            // O primeiro vale. Gabarito repetido é erro de digitação
            // do professor, e sobrescrever silenciosamente seria pior.
            if (!isset($mapa[$numero])) {
                $mapa[$numero] = strtolower($a[2]);
            }
        }

        return $mapa;
    }

    // ------------------------------------------------------------
    // O FECHAMENTO: decide a resposta certa de cada pergunta e
    // escreve os avisos que o professor vai ler na tela.
    // ------------------------------------------------------------
    private static function fechar(array $questoes, array $doGabarito, array $avisos): array
    {
        $prontas    = [];
        $descartadas = 0;
        $semResposta = 0;
        $vistas      = [];   // pra achar pergunta repetida no arquivo

        // ⚠️ NUMERAÇÃO QUE RECOMEÇA.
        // Arquivo com "Aula 1: 1,2,3 / Aula 2: 1,2,3" tem duas
        // perguntas número 1 — e um gabarito único no fim não tem
        // como saber de qual delas é o "1-A". Melhor avisar do que
        // distribuir gabarito errado calado.
        if ($doGabarito) {
            $numeros = array_filter(array_column($questoes, 'numero'), fn($n) => $n !== null);
            if (count($numeros) !== count(array_unique($numeros))) {
                $avisos[] = 'A numeração das perguntas recomeça no meio do arquivo (existe mais de '
                          . 'uma pergunta com o mesmo número). O gabarito do fim pode ter caído na '
                          . 'pergunta errada — confira as marcações uma a uma.';
            }
        }

        foreach ($questoes as $posicao => $q) {
            $numeroNaTela = $q['numero'] ?? ($posicao + 1);
            $comoChamar   = 'A pergunta ' . $numeroNaTela;

            $enunciado = trim($q['enunciado']);
            $alts      = $q['alternativas'];

            // --- Lixo: nem enunciado nem alternativas ---
            if ($enunciado === '' && !$alts) {
                $descartadas++;
                continue;
            }

            // --- Sem alternativa nenhuma: provavelmente não era
            //     uma pergunta, era um título numerado ---
            if (!$alts) {
                $descartadas++;
                $avisos[] = "{$comoChamar} foi ignorada: ela não tem alternativa nenhuma embaixo "
                          . "(“" . self::resumir($enunciado) . "”).";
                continue;
            }

            if (count($alts) > self::MAX_ALTERNATIVAS) {
                $alts = array_slice($alts, 0, self::MAX_ALTERNATIVAS);
                $avisos[] = "{$comoChamar} tinha mais de " . self::MAX_ALTERNATIVAS
                          . " alternativas; guardei as primeiras.";
            }

            // --- Quem está marcada no próprio texto? ---
            $marcadas = [];
            foreach ($alts as $i => $a) {
                if ($a['marcada']) {
                    $marcadas[] = $i;
                }
            }

            // ⚠️ Se TODAS aparecem marcadas, não é marcação: é o
            // documento inteiro em negrito (ou com bolinha antes de
            // cada item). Marcar as quatro como certas seria pior do
            // que não marcar nenhuma.
            if (count($marcadas) === count($alts) && count($alts) > 1) {
                $marcadas = [];
            }

            $certa = null;
            $deOnde = '';

            if ($marcadas) {
                $certa  = $marcadas[0];
                $deOnde = 'texto';
                if (count($marcadas) > 1) {
                    $avisos[] = "{$comoChamar} tem mais de uma alternativa marcada como certa. "
                              . "Deixei a “" . strtoupper($alts[$marcadas[0]]['letra']) . "” — confira.";
                }
            }

            // --- O gabarito: o da própria pergunta ou o do fim ---
            //
            // ⚠️ Quando a pergunta TEM número escrito no arquivo, só
            // vale o gabarito daquele número. Cair na posição como
            // plano B parece gentileza, mas é o contrário: num
            // arquivo onde o professor pulou do 7 pro 9, a posição
            // está deslocada de um — e o gabarito entraria errado
            // em TODAS as perguntas seguintes, em silêncio.
            $letraDoGabarito = $q['gabarito_letra'] ?? ($q['numero'] !== null
                ? ($doGabarito[$q['numero']] ?? null)
                : ($doGabarito[$posicao + 1] ?? null));

            if ($letraDoGabarito !== null) {
                $indice = self::indiceDaLetra($letraDoGabarito, $alts);

                if ($indice === null) {
                    $avisos[] = "{$comoChamar} tem gabarito “" . strtoupper($letraDoGabarito)
                              . "”, mas ela só tem " . count($alts) . " alternativas.";
                } elseif ($certa === null) {
                    $certa = $indice;
                } elseif ($certa !== $indice) {
                    // 🔑 CONFLITO. Vale a marca que está do lado da
                    // alternativa, não a lista do fim: uma lista de
                    // gabarito sai do lugar inteirinha quando o
                    // professor apaga uma questão no meio, e ninguém
                    // percebe. A marca no texto erra uma por vez.
                    $avisos[] = "{$comoChamar} está em desacordo: no texto a marcada é a “"
                              . strtoupper($alts[$certa]['letra']) . "” e o gabarito diz “"
                              . strtoupper($letraDoGabarito) . "”. Deixei a do texto — confira.";
                }
            }

            if ($certa === null) {
                $semResposta++;
                $avisos[] = "{$comoChamar} ficou sem resposta certa: marque a bolinha da alternativa "
                          . "correta antes de salvar.";
                $certa = -1;   // nenhuma marcada: a tela cobra isso no salvar
            }

            if ($enunciado === '') {
                $avisos[] = "{$comoChamar} ficou sem enunciado — só vieram as alternativas. "
                          . "Escreva a pergunta antes de salvar.";
            }

            // --- Pergunta repetida dentro do mesmo arquivo ---
            $impressao = self::semAcento($enunciado);
            if ($impressao !== '' && isset($vistas[$impressao])) {
                $avisos[] = "{$comoChamar} está escrita igualzinha à pergunta {$vistas[$impressao]}. "
                          . "Se foi engano, tire uma das duas.";
            } elseif ($impressao !== '') {
                $vistas[$impressao] = $numeroNaTela;
            }

            $prontas[] = [
                'enunciado'    => mb_substr($enunciado, 0, 5000),
                'assunto'      => '',
                'aula_id'      => $q['aula_id'],
                'peso'         => 1,
                'alternativas' => array_map(
                    fn(array $a, int $i) => [
                        'texto'   => mb_substr($a['texto'], 0, 2000),
                        'correta' => $i === $certa,
                    ],
                    $alts,
                    array_keys($alts)
                ),
            ];

            if (count($prontas) >= self::MAX_QUESTOES) {
                $avisos[] = 'O arquivo tem mais de ' . self::MAX_QUESTOES
                          . ' perguntas. Li as primeiras — divida em mais de um arquivo.';
                break;
            }
        }

        // --- O aviso mais importante: não entendi nada ---
        if (!$prontas) {
            $avisos[] = 'Não achei nenhuma pergunta neste arquivo. Confira se cada pergunta começa '
                      . 'com um número (1, 2, 3…) e se as alternativas começam com letra '
                      . '(a, b, c…). O jeito mais fácil é baixar o modelo aqui do lado e '
                      . 'escrever por cima dele.';
        }

        // Quantas ficaram em cada aula — é o que a tela mostra.
        $porAula = [];
        foreach ($prontas as $q) {
            $chave = $q['aula_id'] === null ? 'geral' : (string)$q['aula_id'];
            $porAula[$chave] = ($porAula[$chave] ?? 0) + 1;
        }

        return [
            'questoes' => $prontas,
            'avisos'   => $avisos,
            'resumo'   => [
                'total'          => count($prontas),
                'sem_resposta'   => $semResposta,
                'descartadas'    => $descartadas,
                'com_gabarito'   => count($prontas) - $semResposta,
                'por_aula'       => $porAula,
            ],
        ];
    }

    /**
     * De qual alternativa é a letra do gabarito.
     *
     * Primeiro tenta pela letra que o próprio arquivo escreveu
     * (o professor pulou o "c"? então "d" continua sendo o "d"
     * dele). Só se não achar é que usa a posição.
     */
    private static function indiceDaLetra(string $letra, array $alts): ?int
    {
        foreach ($alts as $i => $a) {
            if ($a['letra'] === $letra) {
                return $i;
            }
        }

        $posicao = ord($letra) - ord('a');
        return ($posicao >= 0 && $posicao < count($alts)) ? $posicao : null;
    }

    /** Deixa o texto comparável: sem acento, sem maiúscula, sem
     *  espaço sobrando. Serve pra casar nome de aula e achar
     *  pergunta repetida. */
    private static function semAcento(string $texto): string
    {
        $de   = ['á','à','ã','â','ä','é','ê','ë','è','í','ì','î','ï','ó','ò','õ','ô','ö','ú','ù','û','ü','ç'];
        $para = ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c'];
        $t = mb_strtolower(trim($texto));
        $t = str_replace($de, $para, $t);
        return preg_replace('/\s+/u', ' ', $t) ?? $t;
    }

    /** Um pedacinho do texto, pra citar num aviso sem despejar
     *  um parágrafo inteiro na tela. */
    private static function resumir(string $texto, int $tamanho = 60): string
    {
        return mb_strlen($texto) <= $tamanho
            ? $texto
            : mb_substr($texto, 0, $tamanho) . '…';
    }
}
