<?php
// ============================================================
// Banco.php — O BANCO DE QUESTÕES DO MÓDULO E O SORTEIO.
//
// POR QUE ISTO EXISTE
// -------------------
// O aluno pode refazer o quiz quantas vezes quiser (decisão da
// escola: o quiz é pra estudar, quem vale nota é a prova
// presencial). Só que as perguntas eram sempre as mesmas, na
// mesma ordem — então na segunda vez ele não estudava, lembrava.
//
// A direção pediu (19/08/2026) um BANCO DE PERGUNTAS por módulo:
// o professor cadastra muitas, o sistema sorteia algumas.
//
// 🔑 REGRA DE OURO, IGUAL À DA Trilha.php:
// A regra do sorteio vive SÓ AQUI. Se um dia existirem duas
// cópias dela, vai aparecer o bug clássico de "a tela mostra uma
// pergunta e a correção cobra outra".
//
// 🔒 ESTE ARQUIVO NUNCA DEVOLVE GABARITO. Ele trabalha só com
// IDs de pergunta. Quem monta o que o aluno vê é o routes/
// aluno.php, e lá a coluna "correta" continua fora do SELECT.
// ============================================================

class Banco
{
    /**
     * Por quanto tempo uma prova aberta e não enviada continua
     * valendo (em horas).
     *
     * Enquanto vale, o aluno que atualizar a página, cair a
     * internet ou fechar o navegador sem querer volta e encontra
     * AS MESMAS perguntas — ninguém perde a prova por acidente.
     * Passado o prazo, a gente considera que ele desistiu e
     * sorteia de novo; senão ele ficaria preso pra sempre àquele
     * sorteio de três semanas atrás.
     */
    public const HORAS_PROVA_ABERTA = 6;

    /**
     * O pedaço de SQL que responde "esta pergunta pode cair?".
     *
     * Uma pergunta pela metade (sem gabarito marcado, ou com uma
     * alternativa só) não pode ser sorteada: o aluno receberia
     * uma questão impossível e perderia ponto por erro nosso. O
     * cadastro já barra isso na hora de salvar — isto aqui é o
     * cinto de segurança, para o caso de alguém mexer no banco
     * pelo phpMyAdmin.
     */
    private const QUESTAO_USAVEL = '
        (SELECT COUNT(*) FROM alternativas a WHERE a.questao_id = q.id) >= 2
        AND (SELECT COUNT(*) FROM alternativas a WHERE a.questao_id = q.id AND a.correta = 1) = 1
    ';


    // ------------------------------------------------------------
    // DE ONDE ESTE EXERCÍCIO SORTEIA (a regra, num lugar só).
    //
    // Decisão da escola em 19/08/2026:
    //   • exercício preso à AULA X → só as perguntas da aula X.
    //     Se o aluno acabou de assistir a aula 2, não pode cair
    //     pergunta da aula 5 — que ele nem viu, e que num módulo
    //     travado ele nem tinha como ver.
    //   • exercício solto no MÓDULO → todas as aulas dele, mais as
    //     perguntas "gerais do módulo". É a revisão geral.
    //
    // Devolve [pedaço de SQL, parâmetros].
    // ------------------------------------------------------------
    private static function ondeSortear(int $moduloId, ?int $aulaId): array
    {
        if ($aulaId !== null && $aulaId > 0) {
            return ['q.aula_id = :aula', ['aula' => $aulaId]];
        }
        return ['q.modulo_id = :mod', ['mod' => $moduloId]];
    }


    // ------------------------------------------------------------
    // Quantas perguntas estão prontas para uso?
    //
    // $aulaId nulo = o banco do módulo inteiro (o número que a
    // tela do professor mostra em cima). $aulaId preenchido = só
    // as daquela aula — que é o teto real de um exercício de aula.
    // ------------------------------------------------------------
    public static function tamanho(int $moduloId, ?int $aulaId = null): int
    {
        [$onde, $parametros] = self::ondeSortear($moduloId, $aulaId);

        $stmt = Database::conn()->prepare(
            "SELECT COUNT(*) FROM questoes q
              WHERE {$onde} AND q.ativo = 1 AND " . self::QUESTAO_USAVEL
        );
        $stmt->execute($parametros);
        return (int)$stmt->fetchColumn();
    }


    // ============================================================
    // 📌 02/09/2026 — IMPEDIR A MESMA PERGUNTA DE ENTRAR DUAS VEZES
    //
    // Pedido dela: *"impedir do professor subir o arquivo em word
    // repetido para a mesma aula, para não dar erro"*.
    //
    // O que acontecia: importar o mesmo .docx de novo acrescentava
    // tudo outra vez. O banco da aula ficava com 40 perguntas
    // sendo 20 cópias — e aí o SORTEIO podia entregar a mesma
    // pergunta duas vezes na mesma prova, que é o "erro" que o
    // aluno via.
    //
    // 🔑 A REGRA DE COMPARAÇÃO MORA AQUI, NUM LUGAR SÓ. Ela é
    // usada contra o banco JÁ SALVO e contra o que ainda está na
    // tela do professor, e as duas comparações têm que concordar —
    // se a tela usasse uma normalização e o servidor outra, a
    // mesma pergunta seria "repetida" numa e "nova" na outra.
    // Por isso a tela não compara nada: ela manda o que tem e
    // pergunta aqui.
    // ============================================================

    // ------------------------------------------------------------
    // chaveDoEnunciado — o "mesmo texto" para efeito de repetição.
    //
    // Duas perguntas são a mesma quando o enunciado bate depois de:
    //   • tirar acento  (Assepsia / Assépsia)
    //   • ignorar maiúscula
    //   • juntar espaços repetidos e quebras de linha em um espaço
    //     (o Word solta espaço duplo e quebra onde não se espera)
    //   • tirar pontuação de borda ("1." "a)" " ?" no fim)
    //
    // ⚠️ De propósito NÃO compara alternativas. O professor que
    // corrige uma alternativa errada e reimporta o arquivo está
    // mandando a MESMA pergunta — e o que ele quer é que ela não
    // duplique, não que entre de novo por ter mudado uma letra.
    // ------------------------------------------------------------
    public static function chaveDoEnunciado(string $enunciado): string
    {
        $t = trim($enunciado);

        // Tira acento sem depender de extensão instalada no
        // servidor: a tabela cobre o que aparece em português.
        $t = strtr(
            $t,
            [
                'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
                'é'=>'e','ê'=>'e','è'=>'e','ë'=>'e',
                'í'=>'i','î'=>'i','ì'=>'i','ï'=>'i',
                'ó'=>'o','ô'=>'o','õ'=>'o','ò'=>'o','ö'=>'o',
                'ú'=>'u','û'=>'u','ù'=>'u','ü'=>'u',
                'ç'=>'c','ñ'=>'n',
                'Á'=>'a','À'=>'a','Ã'=>'a','Â'=>'a','Ä'=>'a',
                'É'=>'e','Ê'=>'e','È'=>'e','Ë'=>'e',
                'Í'=>'i','Î'=>'i','Ì'=>'i','Ï'=>'i',
                'Ó'=>'o','Ô'=>'o','Õ'=>'o','Ò'=>'o','Ö'=>'o',
                'Ú'=>'u','Û'=>'u','Ù'=>'u','Ü'=>'u',
                'Ç'=>'c','Ñ'=>'n',
            ]
        );

        $t = mb_strtolower($t, 'UTF-8');

        // Espaço, tabulação e quebra de linha viram UM espaço só.
        $t = preg_replace('/\s+/u', ' ', $t);

        // Numeração e pontuação nas pontas: "1. " no começo e "?"
        // no fim não fazem duas perguntas serem diferentes.
        $t = preg_replace('/^[\s\d]*[\.\)\-–]\s*/u', '', $t);
        $t = trim($t, " .;:!?-–\t\n\r");

        return $t;
    }


    // ------------------------------------------------------------
    // chaveNaAula — a chave que junta A AULA e o enunciado.
    //
    // 🔑 A REPETIÇÃO É POR AULA, e isso é decisão de produto: a
    // mesma pergunta pode existir de propósito na aula 1 e na
    // aula 5 do mesmo módulo (um conceito que volta). Barrar isso
    // seria decidir pela escola.
    // ------------------------------------------------------------
    public static function chaveNaAula(?int $aulaId, string $enunciado): string
    {
        $texto = self::chaveDoEnunciado($enunciado);
        if ($texto === '') {
            return '';
        }
        // Aula vazia = pergunta geral do módulo. Ela tem o próprio
        // espaço: repetir na "geral" o que existe na aula 3 não é
        // repetição, são bancos diferentes.
        return ($aulaId !== null ? (string)$aulaId : 'geral') . '|' . $texto;
    }


    // ------------------------------------------------------------
    // jaExistem — o que já está no banco DESTE MÓDULO, por aula.
    //
    // Devolve [chaveNaAula => true].
    //
    // ⚠️ O MÓDULO INTEIRO DE UMA VEZ, e não só a aula escolhida na
    // tela de importar. 🪤 Foi exatamente aqui que eu errei na
    // primeira tentativa (02/09/2026), e o teste pegou: o arquivo
    // do Word pode mandar cada pergunta pra uma aula diferente
    // (basta uma linha "Aula 2" no meio dele). Comparando tudo
    // contra a aula escolhida no seletor, a pergunta destinada à
    // aula 2 era medida contra o banco da aula 1 — e passava.
    //
    // ⚠️ Olha também a pergunta APOSENTADA (`ativo = 0`). Ela não
    // é sorteada, mas continua no banco segurando o histórico de
    // quem respondeu — reimportar criaria uma gêmea viva ao lado
    // da aposentada, e o professor veria a pergunta que ele tirou
    // "voltar" sem ter pedido.
    // ------------------------------------------------------------
    public static function jaExistem(int $moduloId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT aula_id, enunciado FROM questoes
              WHERE modulo_id = ? AND exercicio_id IS NULL'
        );
        $stmt->execute([$moduloId]);

        $mapa = [];
        foreach ($stmt->fetchAll() as $q) {
            $chave = self::chaveNaAula(
                $q['aula_id'] !== null ? (int)$q['aula_id'] : null,
                (string)$q['enunciado']
            );
            if ($chave !== '') {
                $mapa[$chave] = true;
            }
        }
        return $mapa;
    }


    // ------------------------------------------------------------
    // O SORTEIO.
    //
    // Devolve os ids das perguntas que vão cair, já na ordem em
    // que devem aparecer.
    //
    // A ORDEM DO SORTEIO (foi decisão da escola, 19/08/2026):
    // primeiro as que este aluno AINDA NÃO VIU neste exercício,
    // depois as que ele viu menos vezes. Entre as empatadas, é
    // sorteio puro (RAND()).
    //
    // Por que isso e não aleatório puro? Porque o objetivo do
    // pedido é ele estudar MAIS conteúdo. No aleatório puro, um
    // banco de 30 com sorteio de 10 pode devolver a mesma
    // pergunta três vezes seguidas por azar, e ele acha que o
    // sistema está quebrado.
    // ------------------------------------------------------------
    public static function sortear(
        int $exercicioId,
        int $moduloId,
        ?int $aulaId,
        int $quantidade,
        int $unidadeId,
        string $matricula
    ): array {
        $quantidade = max(1, $quantidade);
        [$onde, $doEscopo] = self::ondeSortear($moduloId, $aulaId);

        $stmt = Database::conn()->prepare(
            "SELECT q.id
               FROM questoes q
               LEFT JOIN (
                     SELECT tq.questao_id, COUNT(*) AS vezes
                       FROM tentativa_questoes tq
                       JOIN tentativas t ON t.id = tq.tentativa_id
                      WHERE t.exercicio_id = :ex
                        AND t.unidade_id   = :uni
                        AND t.matricula    = :mat
                        AND t.enviada_em IS NOT NULL
                      GROUP BY tq.questao_id
                    ) vistas ON vistas.questao_id = q.id
              WHERE {$onde} AND q.ativo = 1 AND " . self::QUESTAO_USAVEL . '
              ORDER BY COALESCE(vistas.vezes, 0) ASC, RAND()
              LIMIT ' . (int)$quantidade
        );
        $stmt->execute(array_merge([
            'ex'  => $exercicioId,
            'uni' => $unidadeId,
            'mat' => $matricula,
        ], $doEscopo));

        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }


    // ------------------------------------------------------------
    // ABRIR A PROVA — o coração da coisa.
    //
    // Devolve [ id da tentativa, ids das perguntas na ordem ].
    //
    // 1. Se este aluno já tem uma prova ABERTA e ainda dentro do
    //    prazo, devolve EXATAMENTE aquela. É o que faz "atualizar
    //    a página" não trocar as perguntas no meio.
    // 2. Se não tem (ou a de antes venceu), sorteia uma nova e
    //    guarda o que caiu.
    //
    // A tentativa nasce com enviada_em NULO = "ainda respondendo".
    // Todas as contas do sistema (melhor nota, média, notas da
    // turma, quantos responderam) já filtram por enviada_em NOT
    // NULL, então uma prova aberta não polui nada.
    // ------------------------------------------------------------
    public static function abrirTentativa(
        int $exercicioId,
        int $moduloId,
        ?int $aulaId,
        int $quantidade,
        int $unidadeId,
        string $matricula,
        ?string $alunoNome
    ): array {
        $pdo = Database::conn();

        // --- 1. Existe prova aberta e dentro do prazo? ---
        $stmt = $pdo->prepare(
            'SELECT id FROM tentativas
              WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ?
                AND enviada_em IS NULL
                AND iniciada_em >= DATE_SUB(NOW(), INTERVAL ' . self::HORAS_PROVA_ABERTA . ' HOUR)
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$exercicioId, $unidadeId, $matricula]);
        $abertaId = (int)$stmt->fetchColumn();

        if ($abertaId > 0) {
            $questoes = self::questoesDaTentativa($abertaId);
            // Se as perguntas dela sumiram (o professor apagou o
            // banco no meio), cai fora e sorteia de novo em vez de
            // entregar uma prova vazia.
            if ($questoes) {
                return [$abertaId, $questoes];
            }
            $pdo->prepare('DELETE FROM tentativas WHERE id = ?')->execute([$abertaId]);
        }

        // --- 2. Limpa provas abandonadas e sorteia uma nova ---
        $pdo->prepare(
            'DELETE FROM tentativas
              WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ? AND enviada_em IS NULL'
        )->execute([$exercicioId, $unidadeId, $matricula]);

        $questoes = self::sortear(
            $exercicioId, $moduloId, $aulaId, $quantidade, $unidadeId, $matricula
        );
        if (!$questoes) {
            return [0, []];
        }

        $pdo->beginTransaction();
        try {
            // O "numero" da tentativa conta só as ENVIADAS + 1: se
            // contasse as abertas, quem abrisse e desistisse três
            // vezes veria "tentativa 4" na primeira que enviasse.
            $stmt = $pdo->prepare(
                'SELECT COALESCE(MAX(numero), 0) + 1 FROM tentativas
                  WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ?
                    AND enviada_em IS NOT NULL'
            );
            $stmt->execute([$exercicioId, $unidadeId, $matricula]);
            $numero = (int)$stmt->fetchColumn();

            $pdo->prepare(
                'INSERT INTO tentativas
                        (exercicio_id, unidade_id, matricula, aluno_nome, numero, iniciada_em)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            )->execute([
                $exercicioId, $unidadeId, $matricula,
                ($alunoNome !== null && $alunoNome !== '') ? $alunoNome : null,
                $numero,
            ]);

            $tentativaId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare(
                'INSERT INTO tentativa_questoes (tentativa_id, questao_id, ordem) VALUES (?, ?, ?)'
            );
            foreach ($questoes as $i => $qid) {
                $ins->execute([$tentativaId, $qid, $i + 1]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [$tentativaId, $questoes];
    }


    // ------------------------------------------------------------
    // Quais perguntas caíram nesta tentativa (na ordem em que
    // foram mostradas ao aluno).
    // ------------------------------------------------------------
    public static function questoesDaTentativa(int $tentativaId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT questao_id FROM tentativa_questoes
              WHERE tentativa_id = ? ORDER BY ordem, id'
        );
        $stmt->execute([$tentativaId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'questao_id'));
    }


    // ------------------------------------------------------------
    // A prova aberta deste aluno neste exercício (a que ele está
    // respondendo agora). 0 se não houver.
    //
    // É o que a hora de ENVIAR usa: a correção não pergunta "quais
    // são as perguntas do exercício?", pergunta "quais perguntas
    // eu entreguei PARA ESTE ALUNO?". Sem isso, ele seria corrigido
    // por perguntas que nunca viu.
    // ------------------------------------------------------------
    public static function tentativaAberta(int $exercicioId, int $unidadeId, string $matricula): int
    {
        $stmt = Database::conn()->prepare(
            'SELECT id FROM tentativas
              WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ?
                AND enviada_em IS NULL
                AND iniciada_em >= DATE_SUB(NOW(), INTERVAL ' . self::HORAS_PROVA_ABERTA . ' HOUR)
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$exercicioId, $unidadeId, $matricula]);
        return (int)$stmt->fetchColumn();
    }


    // ============================================================
    // O CADASTRO DAS PERGUNTAS
    //
    // Estas duas funções são usadas por DOIS donos diferentes: o
    // quiz de lista fixa (routes/exercicios.php) e o banco do
    // módulo (routes/banco.php). São as mesmas regras nos dois —
    // por isso moram aqui, e não duplicadas em cada rota.
    // ============================================================

    /**
     * Confere a lista INTEIRA antes de gravar qualquer coisa.
     *
     * Por que antes e não durante: se a pergunta 7 estiver
     * errada, o professor não pode ficar com as 6 primeiras
     * salvas e o resto não. Ou entra tudo, ou não entra nada.
     */
    public static function validarLista(array $questoes): void
    {
        foreach ($questoes as $i => $q) {
            $enunciado = trim((string)($q['enunciado'] ?? ''));
            if ($enunciado === '') {
                Http::error('A pergunta ' . ($i + 1) . ' está sem enunciado.', 400);
            }

            $alts = $q['alternativas'] ?? [];
            if (!is_array($alts) || count($alts) < 2) {
                Http::error('A pergunta ' . ($i + 1) . ' precisa de pelo menos 2 alternativas.', 400);
            }

            $corretas = 0;
            foreach ($alts as $a) {
                if (trim((string)($a['texto'] ?? '')) === '') {
                    Http::error('A pergunta ' . ($i + 1) . ' tem alternativa sem texto.', 400);
                }
                if (!empty($a['correta'])) { $corretas++; }
            }

            // A escola escolheu só múltipla escolha de resposta
            // única: exatamente uma certa, nem zero nem duas.
            if ($corretas === 0) {
                Http::error('Marque a resposta certa da pergunta ' . ($i + 1) . '.', 400);
            }
            if ($corretas > 1) {
                Http::error(
                    'A pergunta ' . ($i + 1) . ' tem mais de uma resposta marcada como certa.',
                    400
                );
            }
        }
    }


    /**
     * Deixa o banco de dados igual à lista que veio da tela.
     *
     *   veio COM id      → atualiza aquela pergunta;
     *   veio SEM id      → é nova, cria;
     *   sumiu da lista   → sai (ver abaixo).
     *
     * ⚠️ ATUALIZAR EM VEZ DE APAGAR-E-RECRIAR NÃO É FRESCURA: as
     * respostas dos alunos apontam para a questão e para a
     * alternativa. Se a gente apagasse tudo e recriasse a cada
     * "salvar", o professor corrigir uma vírgula num enunciado
     * apagaria o histórico da turma inteira.
     *
     * $preservarHistorico = true (o banco do módulo): pergunta que
     * sumiu da lista mas JÁ FOI RESPONDIDA por alguém é APOSENTADA
     * (ativo = 0), não apagada. Ela para de ser sorteada e as
     * notas de quem a respondeu continuam de pé. No banco isso é
     * essencial: a mesma pergunta é reusada por turmas inteiras.
     *
     * $campoDono é 'exercicio_id' ou 'modulo_id' — os dois donos
     * possíveis de uma pergunta (ver o comentário da tabela no
     * schema.sql).
     *
     * Devolve quantas perguntas ficaram valendo.
     */
    public static function sincronizar(
        array $questoes,
        string $campoDono,
        int $donoId,
        bool $preservarHistorico,
        // Só no banco: os ids de aula que valem neste módulo. A
        // pergunta que apontar pra fora da lista vira "geral do
        // módulo" em vez de gravar um vínculo inventado.
        ?array $aulasValidas = null
    ): int {
        if ($campoDono !== 'exercicio_id' && $campoDono !== 'modulo_id') {
            throw new InvalidArgumentException('Dono de questão inválido: ' . $campoDono);
        }

        $pdo = Database::conn();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("SELECT id FROM questoes WHERE {$campoDono} = ?");
            $stmt->execute([$donoId]);
            $existentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $mantidas   = [];

            $ordem = 0;
            foreach ($questoes as $q) {
                $ordem++;
                $enunciado = trim((string)$q['enunciado']);
                $peso      = (float)($q['peso'] ?? 1);
                if ($peso <= 0) { $peso = 1; }
                $assunto = trim((string)($q['assunto'] ?? ''));
                $assunto = $assunto === '' ? null : mb_substr($assunto, 0, 120);

                // De qual AULA é a pergunta. Vale só no banco; num
                // quiz de lista fixa a pergunta já é do exercício.
                $aulaDaQuestao = null;
                if ($campoDono === 'modulo_id') {
                    $pedida = (int)($q['aula_id'] ?? 0);
                    // 🔒 Só aceita aula DESTE módulo. Sem esta
                    // conferência, dava pra pendurar a pergunta
                    // numa aula de outro curso trocando o número.
                    if ($pedida > 0 && $aulasValidas !== null && in_array($pedida, $aulasValidas, true)) {
                        $aulaDaQuestao = $pedida;
                    }
                }

                $questaoId = (int)($q['id'] ?? 0);

                if ($questaoId > 0 && in_array($questaoId, $existentes, true)) {
                    if ($campoDono === 'modulo_id') {
                        $pdo->prepare(
                            'UPDATE questoes
                                SET enunciado = ?, peso = ?, ordem = ?, tipo = ?, assunto = ?,
                                    aula_id = ?, ativo = 1
                              WHERE id = ?'
                        )->execute([$enunciado, $peso, $ordem, 'unica', $assunto, $aulaDaQuestao, $questaoId]);
                    } else {
                        $pdo->prepare(
                            'UPDATE questoes
                                SET enunciado = ?, peso = ?, ordem = ?, tipo = ?, assunto = ?, ativo = 1
                              WHERE id = ?'
                        )->execute([$enunciado, $peso, $ordem, 'unica', $assunto, $questaoId]);
                    }
                } else {
                    $pdo->prepare(
                        "INSERT INTO questoes
                                ({$campoDono}, aula_id, ordem, enunciado, tipo, assunto, peso, ativo)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
                    )->execute([$donoId, $aulaDaQuestao, $ordem, $enunciado, 'unica', $assunto, $peso]);
                    $questaoId = (int)$pdo->lastInsertId();
                }
                $mantidas[] = $questaoId;

                self::sincronizarAlternativas($pdo, $questaoId, $q['alternativas']);
            }

            $sumiram = array_values(array_diff($existentes, $mantidas));
            if ($sumiram) {
                self::retirarOuApagar($pdo, $sumiram, $preservarHistorico);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            // Deu errado no meio: desfaz TUDO. Melhor o professor
            // clicar em salvar de novo do que ficar com meio quiz.
            $pdo->rollBack();
            throw $e;
        }

        return count($questoes);
    }


    /** As alternativas de uma pergunta, mesma lógica de sincronia. */
    private static function sincronizarAlternativas(PDO $pdo, int $questaoId, array $alternativas): void
    {
        $stmt = $pdo->prepare('SELECT id FROM alternativas WHERE questao_id = ?');
        $stmt->execute([$questaoId]);
        $existentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $mantidas   = [];

        $ordem = 0;
        foreach ($alternativas as $a) {
            $ordem++;
            $texto   = trim((string)$a['texto']);
            $correta = !empty($a['correta']) ? 1 : 0;
            $altId   = (int)($a['id'] ?? 0);

            if ($altId > 0 && in_array($altId, $existentes, true)) {
                $pdo->prepare(
                    'UPDATE alternativas SET texto = ?, correta = ?, ordem = ? WHERE id = ?'
                )->execute([$texto, $correta, $ordem, $altId]);
            } else {
                $pdo->prepare(
                    'INSERT INTO alternativas (questao_id, ordem, texto, correta) VALUES (?, ?, ?, ?)'
                )->execute([$questaoId, $ordem, $texto, $correta]);
                $altId = (int)$pdo->lastInsertId();
            }
            $mantidas[] = $altId;
        }

        $sumiram = array_values(array_diff($existentes, $mantidas));
        if ($sumiram) {
            $vaga = implode(',', array_fill(0, count($sumiram), '?'));
            $pdo->prepare("DELETE FROM alternativas WHERE id IN ({$vaga})")->execute($sumiram);
        }
    }


    /**
     * As perguntas que o professor tirou da lista.
     * Quem já foi respondido é aposentado; o resto vai embora.
     */
    private static function retirarOuApagar(PDO $pdo, array $ids, bool $preservarHistorico): void
    {
        $vaga = implode(',', array_fill(0, count($ids), '?'));

        if ($preservarHistorico) {
            $stmt = $pdo->prepare(
                "SELECT DISTINCT questao_id FROM respostas WHERE questao_id IN ({$vaga})"
            );
            $stmt->execute($ids);
            $comHistorico = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

            if ($comHistorico) {
                $v2 = implode(',', array_fill(0, count($comHistorico), '?'));
                $pdo->prepare("UPDATE questoes SET ativo = 0 WHERE id IN ({$v2})")
                    ->execute($comHistorico);
            }

            $ids = array_values(array_diff($ids, $comHistorico));
            if (!$ids) { return; }
            $vaga = implode(',', array_fill(0, count($ids), '?'));
        }

        $pdo->prepare("DELETE FROM questoes WHERE id IN ({$vaga})")->execute($ids);
    }


    // ------------------------------------------------------------
    // Embaralha as alternativas de uma pergunta.
    //
    // Fica aqui e não no navegador de propósito: se a ordem viesse
    // pronta do servidor e o embaralho fosse na tela, bastaria o
    // aluno olhar o F12 pra ver a ordem original — e a ordem
    // original é a que o professor digitou, que costuma ter a
    // certa em primeiro lugar enquanto ele monta.
    // ------------------------------------------------------------
    public static function embaralhar(array $alternativas): array
    {
        shuffle($alternativas);
        return $alternativas;
    }
}
