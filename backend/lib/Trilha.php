<?php
// ============================================================
// Trilha.php — A REGRA DE QUEM PODE VER O QUÊ.
//
// Este arquivo responde uma pergunta só, e é a pergunta mais
// importante do sistema para o aluno:
//
//     "O Módulo 3 já abriu pra mim?"
//
// A REGRA, em português:
//   • ALUNO COM DATA DE ENTRADA CADASTRADA: o módulo abre quando
//     DUAS coisas forem verdade ao mesmo tempo —
//       1) o PRAZO dele já passou, e
//       2) o módulo ANTERIOR está concluído.
//     🔑 CADA MÓDULO DIZ EM QUANTOS DIAS ELE ABRE (09/09/2026):
//     o número mora no próprio módulo (`dias_para_abrir`) e conta
//     da DATA DE ENTRADA do aluno, não do módulo anterior nem da
//     conclusão dele. Módulo sem número cai no padrão de sempre:
//     (posição − 1) × 180. A válvula de escape é a liberação na
//     mão da secretaria, que ganha de tudo, inclusive do prazo.
//
//     📌 09/09/2026b — O "E" É NOVO. De 01/09 até aqui valia SÓ O
//     TEMPO: concluir o anterior não destravava nada e quem não
//     abria nada avançava igual. A escola viu funcionando e
//     mudou — o prazo virou o PISO, não o suficiente.
//     ⚠️ Quem nunca concluir o módulo 1 não abre o 2 nunca.
//   • ALUNO SEM DATA CADASTRADA: continua como sempre foi — o
//     primeiro módulo aberto, e os outros abrindo quando o
//     ANTERIOR é concluído. É o caso de todo mundo no dia em que
//     o prazo entrou no ar.
//   • Um módulo está concluído quando o aluno assistiu TODAS as
//     aulas dele E respondeu os exercícios delas.
//   • Dentro do módulo aberto, as DISCIPLINAS abrem uma de cada
//     vez: a 2ª só depois de concluída a 1ª (regra de 29/08/2026).
//   • Dentro de uma disciplina aberta, as aulas abrem UMA DE CADA
//     VEZ quando têm exercício: a seguinte só libera depois que o
//     exercício da anterior for RESPONDIDO (regra de 01/09/2026).
//     Aula sem exercício cadastrado não segura ninguém, e rever
//     aula já aberta continua livre.
//   • AULA SEM DISCIPLINA (o conteúdo cadastrado antes de
//     29/08/2026) segue só o cadeado do módulo, como sempre
//     seguiu. É o que faz o curso antigo continuar funcionando
//     sem ninguém precisar migrar nada.
//
// ⚠️ DISCIPLINA VAZIA CONTA COMO CONCLUÍDA, pelo mesmo motivo do
// módulo vazio, logo abaixo.
//
// ⚠️ O QUIZ PASSOU A TRAVAR (01/09/2026) — e a escola decidiu
// exatamente quanto:
//   • trava por RESPONDER, nunca por acertar. A nota não entra
//     em cadeado nenhum. O motivo é duro: são 2 tentativas por
//     exercício, e exigir nota mínima prenderia para sempre quem
//     tirasse 4 nas duas, sem saída dentro do sistema;
//   • o exercício SOLTO do módulo (sem aula) continua não
//     travando nada: ele é a revisão do conjunto;
//   • e responder os exercícios das aulas passou a fazer parte
//     de CONCLUIR a disciplina e o módulo — senão o exercício da
//     última aula não seguraria nada, que é justo onde o
//     professor costuma pô-lo.
// Quem vale de verdade continua sendo a PROVA PRESENCIAL.
//
// ⚠️ MÓDULO VAZIO NÃO TRANCA NINGUÉM. Se a escola criou o
// "Módulo 4" e ainda não cadastrou nenhuma aula nele, esse
// módulo conta como concluído para efeito de liberar o Módulo 5.
// Sem essa regra, um módulo esquecido pela metade prenderia a
// turma inteira e ninguém entenderia por quê.
//
// 🔒 E O MAIS IMPORTANTE: quem decide isso é o SERVIDOR, aqui.
// A tela do aluno vai desenhar cadeados, mas cadeado desenhado
// não segura ninguém — quem abrir o F12 passa por cima. Por isso
// a rota que entrega o vídeo pergunta a ESTE arquivo antes de
// entregar o video_id.
// ============================================================

class Trilha
{
    // Quanto do vídeo precisa ser assistido pra aula contar como
    // concluída. Não é 100% porque quase ninguém fica até o último
    // segundo dos créditos — e travar o curso por causa de 8
    // segundos de despedida geraria ligação pra secretaria.
    //
    // 📌 Era 0.9 até 01/09/2026. A direção baixou pra 70%.
    public const FRACAO_CONCLUSAO = 0.7;

    // O PADRÃO DA ESCOLA, para o módulo que ainda não tem prazo
    // digitado: o 2º abre aos 180 dias da entrada, o 3º aos 360, o
    // 4º aos 540.
    //
    // 📌 09/09/2026 — ISTO VIROU A RESERVA, não mais a regra. O
    // prazo passou a morar em cada módulo (`dias_para_abrir`),
    // porque a escola precisava de tempos DIFERENTES para módulos
    // diferentes. Este número continua valendo só para o módulo que
    // ninguém preencheu — e é ele que faz o dia da migração passar
    // sem nada mudar para ninguém.
    public const DIAS_POR_MODULO = 180;

    // ------------------------------------------------------------
    // 🕒 O FUSO DA ESCOLA — e por que ele está escrito aqui.
    //
    // 📌 01/09/2026b. O prazo é a única regra do sistema que
    // depende de QUE DIA É HOJE, e "hoje" não é uma coisa só:
    //
    //   • o PHP responde pelo fuso do `php.ini` do servidor (no
    //     XAMPP daqui vem `Europe/Berlin`, 5 horas à frente);
    //   • o MySQL responde pelo relógio do sistema operacional.
    //
    // Enquanto ninguém fixa nada, os dois discordam do dia inteiro
    // toda noite: às 21h de Pernambuco o PHP já virou a página e o
    // banco não. Um módulo abriria um dia antes — e só à noite,
    // que é o horário em que quase ninguém confere.
    //
    // 🔑 A saída não é acertar o php.ini (que muda sem aviso numa
    // atualização da hospedagem): é NÃO PERGUNTAR A NINGUÉM. Todo
    // lugar que precisa saber o dia chama `Trilha::hoje()`, que
    // carrega o fuso junto e dá a mesma resposta em qualquer
    // servidor.
    // ------------------------------------------------------------
    public const FUSO = 'America/Recife';

    // ------------------------------------------------------------
    // hoje — o dia de hoje NA ESCOLA, como "2026-09-01".
    //
    // ⚠️ Use SEMPRE isto, nunca `new DateTimeImmutable('today')`:
    // o segundo pergunta o fuso ao servidor, e a resposta muda de
    // hospedagem pra hospedagem.
    // ------------------------------------------------------------
    public static function hoje(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::FUSO)))->format('Y-m-d');
    }

    // ------------------------------------------------------------
    // dataDeEntrada — de quando conta o relógio deste aluno.
    //
    // Devolve null quando ele NÃO tem data cadastrada, e aí ele
    // segue a regra antiga (o módulo abre concluindo o anterior).
    //
    // 📌 01/09/2026b — ISSO DEIXOU DE SER O CASO COMUM. A data de
    // entrada passou a nascer sozinha no primeiro acesso do aluno
    // (ver `aluno_registrar_entrada`), então quase todo mundo tem
    // prazo. Sobram sem data só dois casos, os dois de propósito:
    // o aluno de quem a secretaria TIROU o prazo, e a linha criada
    // à mão por uma tela antiga. O caminho continua existindo
    // porque é o desfazer desta entrega, um aluno de cada vez.
    //
    // 📌 09/09/2026 — ANTES SE CHAMAVA `prazoDoAluno` e devolvia
    // também o intervalo dele. O intervalo saiu do aluno e foi pro
    // módulo; o NOME mudou junto de propósito, pra qualquer chamada
    // esquecida por aí estourar na hora em vez de calcular uma data
    // errada em silêncio.
    // ------------------------------------------------------------
    public static function dataDeEntrada(int $unidadeId, string $matricula): ?string
    {
        $stmt = Database::conn()->prepare(
            'SELECT data_entrada
               FROM alunos
              WHERE unidade_id = ? AND matricula = ? AND data_entrada IS NOT NULL'
        );
        $stmt->execute([$unidadeId, $matricula]);
        $linha = $stmt->fetch();

        if (!$linha || empty($linha['data_entrada'])) {
            return null;
        }

        return (string)$linha['data_entrada'];
    }

    // ------------------------------------------------------------
    // diasAteAbrir — EM QUANTOS DIAS DEPOIS DA MATRÍCULA este
    // módulo abre. É a conta desta entrega inteira (09/09/2026).
    //
    // 🔑 O primeiro parâmetro é o valor CRU do banco
    // (`modulos.dias_para_abrir`), e NULL e 0 são coisas
    // diferentes:
    //   • NULL / '' = ninguém digitou → o padrão da escola,
    //     (posição − 1) × 180. É por isso que o dia da migração
    //     passa sem nada mudar para ninguém.
    //   • 0 = abre NA data de entrada. É o que se põe no 1º módulo.
    //
    // ⚠️ Por isso NÃO se pode escrever `(int)$m['dias_para_abrir']`
    // antes de chamar aqui: o cast transforma o NULL em 0, e o
    // módulo que ninguém preencheu abriria para todo mundo de uma
    // vez. O valor tem que chegar cru.
    //
    // Número negativo é relógio andando pra trás: vira 0.
    // ------------------------------------------------------------
    public static function diasAteAbrir($diasDoModulo, int $posicao): int
    {
        if ($diasDoModulo === null || $diasDoModulo === '') {
            return max(0, $posicao - 1) * self::DIAS_POR_MODULO;
        }

        return max(0, (int)$diasDoModulo);
    }

    // ------------------------------------------------------------
    // dataDeAbertura — em que DIA abre, para quem entrou em tal
    // data, o módulo que abre daqui a tantos dias.
    //
    // A conta mora aqui sozinha porque três lugares precisam dela e
    // não podem discordar: o cadeado do aluno, o texto que ele lê
    // no cadeado, e a tela onde a secretaria confere o que digitou.
    // ------------------------------------------------------------
    public static function dataDeAbertura(string $dataEntrada, int $diasCorridos): string
    {
        return (new DateTimeImmutable($dataEntrada))
            ->modify('+' . max(0, $diasCorridos) . ' days')
            ->format('Y-m-d');
    }

    // ------------------------------------------------------------
    // alvoDeConclusao — quantos segundos de vídeo o aluno precisa
    // assistir nesta aula. A conta é uma só, e mora aqui, pra tela
    // e servidor nunca discordarem sobre o que é "70%".
    // ------------------------------------------------------------
    public static function alvoDeConclusao(int $duracaoSeg): int
    {
        // ⚠️ O `round` antes do `floor` não é firula: no computador
        // 1320 × 0.7 dá 923,99999…, e o corte devolveria 923 em vez
        // de 924. É um segundo só, mas é um segundo que aparece em
        // umas durações e não em outras — e conta que muda sozinha
        // conforme o número é conta em que ninguém confia.
        return (int)floor(round($duracaoSeg * self::FRACAO_CONCLUSAO, 3));
    }

    // ------------------------------------------------------------
    // recalcularConclusoes — A DURAÇÃO DA AULA MUDOU: QUEM JÁ TINHA
    // ASSISTIDO O BASTANTE VIRA "CONCLUÍDO" NA HORA.
    //
    // 📌 Por que existe (01/09/2026): a escola cadastrou uma aula
    // com o vídeo errado, de 22 minutos, e depois trocou pelo certo,
    // de 14. O aluno continuou perseguindo 70% de 22 minutos — e a
    // aula, que ele já tinha assistido inteira, seguia "não
    // concluída". Corrigir a duração precisa corrigir também quem
    // já estudou; senão a correção só vale pra quem voltar a
    // assistir, e ninguém volta a uma aula que já viu.
    //
    // 🔒 SÓ MARCA. Nunca tira conclusão de ninguém: se a aula nova
    // for mais LONGA, quem já concluiu continua concluído — retirar
    // um "concluído" já dado seria arrancar do aluno um degrau que
    // ele subiu, e ainda trancaria a disciplina seguinte na cara
    // dele.
    //
    // Devolve quantos alunos passaram a constar como concluídos.
    // ------------------------------------------------------------
    public static function recalcularConclusoes(int $aulaId, ?int $duracaoSeg): int
    {
        // Sem duração não há alvo: é o caso da aula que ainda vai
        // ter a duração medida pelo player. O recálculo acontece
        // sozinho no dia em que ela for aprendida.
        if ($duracaoSeg === null || $duracaoSeg <= 0) {
            return 0;
        }

        $stmt = Database::conn()->prepare(
            // ⚠️ `atualizado_em = atualizado_em` de propósito: a
            // coluna se atualiza sozinha a cada UPDATE, e ela é o
            // relógio que limita o crédito da próxima batida do
            // aluno. Mexer nela aqui faria o aluno perder segundos
            // por causa de uma correção do cadastro.
            'UPDATE aula_progresso
                SET concluida = 1, atualizado_em = atualizado_em
              WHERE aula_id = ? AND concluida = 0 AND segundos_assistidos >= ?'
        );
        $stmt->execute([$aulaId, self::alvoDeConclusao($duracaoSeg)]);

        return $stmt->rowCount();
    }

    // ------------------------------------------------------------
    // montar — devolve o curso inteiro do aluno, módulo por módulo,
    // já dizendo o que está aberto, o que está trancado e por quê.
    //
    // É isto que a tela do aluno desenha como "trilha".
    // ------------------------------------------------------------
    public static function montar(int $cursoId, int $unidadeId, string $matricula): array
    {
        $pdo = Database::conn();

        // --- 1. Os módulos do curso, na ordem ---
        $stmt = $pdo->prepare(
            'SELECT id, numero, titulo, descricao, ordem, dias_para_abrir, minicurso, carga_horaria
               FROM modulos
              WHERE curso_id = ? AND ativo = 1
              ORDER BY ordem, id'
        );
        $stmt->execute([$cursoId]);
        $modulos = $stmt->fetchAll();

        if (!$modulos) {
            return [];
        }

        // --- 2. Todas as aulas de uma vez ---
        // Uma consulta só para o curso inteiro, em vez de uma por
        // módulo. Com 8 módulos isso é a diferença entre 1 ida ao
        // banco e 9 — e no celular do aluno, na rede da escola,
        // isso se sente.
        $ids  = array_column($modulos, 'id');
        $vaga = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare(
            "SELECT a.id, a.modulo_id, a.disciplina_id, a.titulo, a.descricao,
                    a.ordem, a.duracao_seg,
                    p.concluida, p.segundos_assistidos, p.posicao_seg
               FROM aulas a
               LEFT JOIN aula_progresso p
                      ON p.aula_id = a.id
                     AND p.unidade_id = ?
                     AND p.matricula = ?
              WHERE a.modulo_id IN ({$vaga}) AND a.ativo = 1
              ORDER BY a.ordem, a.id"
        );
        $stmt->execute(array_merge([$unidadeId, $matricula], $ids));

        $todasAsAulas = $stmt->fetchAll();

        // --- 2b. As disciplinas de todos os módulos, de uma vez ---
        //
        // ⚠️ Só as ATIVAS. A lista de ativas precisa ser lida ANTES
        // de distribuir as aulas — o porquê está logo abaixo.
        $stmt = $pdo->prepare(
            "SELECT id, modulo_id, titulo, descricao, ordem
               FROM disciplinas
              WHERE modulo_id IN ({$vaga}) AND ativo = 1
              ORDER BY ordem, id"
        );
        $stmt->execute($ids);

        $disciplinasPorModulo = [];
        $disciplinaAtiva      = [];
        foreach ($stmt->fetchAll() as $d) {
            $disciplinasPorModulo[(int)$d['modulo_id']][] = $d;
            $disciplinaAtiva[(int)$d['id']] = true;
        }

        // As aulas entram em DUAS gavetas: a da disciplina a que
        // pertencem e, quando não pertencem a nenhuma, a de "soltas
        // no módulo" — que é onde está todo o conteúdo cadastrado
        // antes de 29/08/2026.
        //
        // 🔑 A CONDIÇÃO DA DISCIPLINA ATIVA NÃO É DETALHE:
        // se a escola DESATIVA uma disciplina, as aulas dela
        // continuam apontando para ela. Sem esta linha essas aulas
        // não cairiam em gaveta nenhuma e **sumiriam da tela do
        // aluno em silêncio** — junto com a contagem do módulo, que
        // passaria a dizer "3 de 3 aulas" num módulo de 8.
        //
        // Aula sem disciplina VÁLIDA volta a ser aula solta, que é o
        // comportamento seguro: ela reaparece e segue o cadeado do
        // módulo. É também o que faz o "desligar as disciplinas"
        // funcionar como volta-atrás desta alteração inteira.
        $aulasPorDisciplina = [];
        $aulasSoltas        = [];
        foreach ($todasAsAulas as $a) {
            $disc = $a['disciplina_id'] !== null ? (int)$a['disciplina_id'] : 0;

            if ($disc > 0 && isset($disciplinaAtiva[$disc])) {
                $aulasPorDisciplina[$disc][] = $a;
            } else {
                $aulasSoltas[(int)$a['modulo_id']][] = $a;
            }
        }

        // --- 3. Os exercícios (quiz) de cada módulo ---
        // Vem junto pra tela poder mostrar "este módulo tem 2
        // exercícios, você fez 1". Repare que aqui NÃO entra
        // pergunta nem alternativa nem gabarito — só o aviso de
        // que o quiz existe. As perguntas só saem na rota de
        // abrir o exercício, uma por vez.
        $stmt = $pdo->prepare(
            "SELECT e.id, e.modulo_id, e.aula_id, e.titulo, e.tipo, e.nota_maxima, e.prova,
                    -- 📌 03/09/2026 — ENTROU PORQUE O EXERCÍCIO PASSOU
                    -- A APARECER NA TRILHA, embaixo da aula dele. Antes
                    -- a trilha só mostrava o aviso \"Exercício
                    -- pendente\" e não havia onde clicar, então o limite
                    -- de tentativas não fazia falta aqui.
                    -- Agora faz: quem já usou as 2 tentativas leva 409
                    -- ao abrir (aluno_barrar_se_acabou), e a tela
                    -- precisa saber disso ANTES de oferecer o clique.
                    e.tentativas_max,
                    (SELECT MAX(t.nota) FROM tentativas t
                      WHERE t.exercicio_id = e.id
                        AND t.unidade_id = ?
                        AND t.matricula = ?
                        AND t.enviada_em IS NOT NULL) AS minha_melhor_nota,
                    -- 📌 RESPONDEU, não ACERTOU (01/09/2026). O cadeado
                    -- novo olha só se existe tentativa ENVIADA — a nota
                    -- não entra na conta. Contar nota prenderia pra
                    -- sempre quem tirasse zero nas duas tentativas.
                    (SELECT COUNT(*) FROM tentativas t2
                      WHERE t2.exercicio_id = e.id
                        AND t2.unidade_id = ?
                        AND t2.matricula = ?
                        AND t2.enviada_em IS NOT NULL) AS minhas_respostas
               FROM exercicios e
              WHERE e.modulo_id IN ({$vaga}) AND e.ativo = 1
              ORDER BY e.id"
        );
        $stmt->execute(array_merge(
            [$unidadeId, $matricula, $unidadeId, $matricula],
            $ids
        ));

        // Quais AULAS têm exercício esperando resposta deste aluno.
        // É o mapa que o cadeado novo consulta. Exercício SOLTO do
        // módulo (sem aula_id) nunca entra aqui: ele é revisão do
        // conjunto e não tranca nada — decisão da escola, 29/08/2026.
        $exercicioPendente = [];

        $exerciciosPorModulo = [];
        // 📌 25/11/2026 — a PROVA do minicurso sai da lista comum e vai
        // num lugar próprio do módulo: ela tem cadeado (assistir tudo)
        // e resultado (aprovado/reprovado) que exercício comum não tem.
        $provaPorModulo = [];
        foreach ($stmt->fetchAll() as $e) {
            $respondido = (int)$e['minhas_respostas'] > 0;
            $aulaDoEx   = $e['aula_id'] !== null ? (int)$e['aula_id'] : 0;

            // A prova é sempre solta do módulo, então nunca segura aula.
            if ($aulaDoEx > 0 && !$respondido && empty($e['prova'])) {
                $exercicioPendente[$aulaDoEx] = true;
            }

            $destino = !empty($e['prova']) ? 'prova' : 'lista';
            $item = [
                'id'                => (int)$e['id'],
                'titulo'            => $e['titulo'],
                'tipo'              => $e['tipo'],
                'aula_id'           => $aulaDoEx > 0 ? $aulaDoEx : null,
                'nota_maxima'       => (float)$e['nota_maxima'],
                'minha_melhor_nota' => $e['minha_melhor_nota'] !== null
                    ? (float)$e['minha_melhor_nota'] : null,
                'respondido'        => $respondido,

                // Quantas vezes ele já respondeu e quantas pode. A
                // MESMA conta de aluno_limite_de_tentativas(), e o
                // valor 0 continua significando "sem limite" (é o que
                // os exercícios antigos guardam).
                //
                // ⚠️ Sem 'pode_refazer' a trilha ofereceria um clique
                // que o servidor recusa com 409 — o erro seco que esta
                // tela existe pra evitar.
                'minhas_tentativas' => (int)$e['minhas_respostas'],
                'tentativas_max'    => (int)$e['tentativas_max'],
                'pode_refazer'      => (int)$e['tentativas_max'] <= 0
                    || (int)$e['minhas_respostas'] < (int)$e['tentativas_max'],
            ];

            if ($destino === 'prova') {
                // Uma por minicurso (o routes/exercicios.php segura);
                // se por acaso houver duas, vale a primeira.
                if (!isset($provaPorModulo[(int)$e['modulo_id']])) {
                    $provaPorModulo[(int)$e['modulo_id']] = $item;
                }
            } else {
                $exerciciosPorModulo[(int)$e['modulo_id']][] = $item;
            }
        }

        // --- 4. As liberações feitas na mão pela escola ---
        //
        // São DUAS origens, e as duas valem igual: a que a
        // secretaria fez para ESTE aluno, e a que ela fez para a
        // TURMA dele. Juntar as duas aqui é o que faz o resto do
        // arquivo não precisar saber que existe turma.
        $stmt = $pdo->prepare(
            "SELECT modulo_id FROM modulo_liberacoes
              WHERE unidade_id = ? AND matricula = ? AND modulo_id IN ({$vaga})"
        );
        $stmt->execute(array_merge([$unidadeId, $matricula], $ids));
        $liberadosNaMao = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

        // 📌 01/09/2026b — A LIBERAÇÃO DA TURMA.
        //
        // 🔑 Repare que a consulta parte da TURMA DO ALUNO, e não de
        // uma lista de matrículas guardada lá atrás. É isso que faz
        // a liberação valer para quem entrar DEPOIS (decisão dela):
        // o aluno que abrir o EAD pela primeira vez amanhã cai na
        // turma dele no login e já encontra o módulo aberto, sem
        // ninguém ter que voltar na tela.
        //
        // Aluno sem turma (o Sponte não mandou, matrícula em
        // montagem) simplesmente não casa com nada aqui — não dá
        // erro, ele só não pega carona em liberação nenhuma.
        $stmt = $pdo->prepare(
            "SELECT tl.modulo_id
               FROM turma_liberacoes tl
               JOIN alunos a
                 ON a.unidade_id = tl.unidade_id
                AND a.turma_id   = tl.turma_id
              WHERE a.unidade_id = ? AND a.matricula = ?
                AND tl.modulo_id IN ({$vaga})"
        );
        $stmt->execute(array_merge([$unidadeId, $matricula], $ids));
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $moduloDaTurma) {
            $liberadosNaMao[(int)$moduloDaTurma] = true;
        }

        // --- 4b. O PRAZO deste aluno (01/09/2026) ---
        // null = ele não tem data cadastrada e segue a regra antiga.
        // 📌 09/09/2026 — só a DATA sai do aluno; de quantos dias é
        // cada módulo agora sai do próprio módulo, lá no laço.
        $dataEntrada = self::dataDeEntrada($unidadeId, $matricula);
        $hoje        = self::hoje();   // 🕒 o fuso da escola, não o do servidor

        // --- 5. Percorre os módulos NA ORDEM aplicando a regra ---
        //
        // A variável $anteriorConcluido é a chave de tudo: ela
        // carrega, de um módulo para o próximo, a resposta de
        // "o de trás terminou?".
        $saida = [];
        $anteriorConcluido = true;   // o primeiro módulo abre sempre
        $anteriorTitulo    = null;
        $posicao           = 0;      // 1 = o primeiro módulo do curso

        foreach ($modulos as $m) {
            $moduloId    = (int)$m['id'];

            // 📌 17/11/2026 — O MINICURSO FICA FORA DA FILA.
            // Ele é livre (decisão dela): não conta posição, não
            // espera o anterior e NÃO SEGURA o módulo seguinte. Por
            // isso a posição e o "$anteriorConcluido" só andam nos
            // módulos comuns — senão um minicurso no meio da lista
            // empurraria o prazo dos módulos de depois uma casa.
            $ehMinicurso = !empty($m['minicurso']);
            if (!$ehMinicurso) {
                $posicao++;
            }
            $disciplinas = $disciplinasPorModulo[$moduloId] ?? [];
            $soltas      = $aulasSoltas[$moduloId] ?? [];

            // A lista COMPLETA do módulo, na ordem em que a tela
            // desenha: as disciplinas primeiro, cada uma com as suas
            // aulas, e as soltas no fim.
            //
            // 🔑 Esta lista continua existindo (e continua se
            // chamando 'aulas') porque o resto do sistema conta com
            // ela: o "continue de onde parou", o progresso do curso e
            // a tela de aula. A disciplina acrescenta uma visão nova,
            // não substitui a antiga.
            $aulas = [];
            foreach ($disciplinas as $d) {
                foreach ($aulasPorDisciplina[(int)$d['id']] ?? [] as $a) {
                    $aulas[] = $a;
                }
            }
            foreach ($soltas as $a) {
                $aulas[] = $a;
            }

            $total     = count($aulas);
            $feitas    = 0;
            foreach ($aulas as $a) {
                if (!empty($a['concluida'])) {
                    $feitas++;
                }
            }

            // 📌 01/09/2026 — O EXERCÍCIO ENTROU NA CONTA.
            // Assistir deixou de bastar: o módulo só fecha quando os
            // exercícios presos às aulas dele também foram
            // RESPONDIDOS. Sem isto, o exercício da ÚLTIMA aula não
            // seguraria nada (não há "próxima aula" depois dela) e o
            // aluno passaria adiante deixando-o em branco — que é
            // justamente onde o professor costuma pôr o exercício.
            $pendentes = 0;
            foreach ($aulas as $a) {
                if (!empty($exercicioPendente[(int)$a['id']])) {
                    $pendentes++;
                }
            }

            // Módulo vazio conta como concluído (ver o aviso lá em cima).
            $concluido = $total === 0 ? true : ($feitas === $total && $pendentes === 0);

            // ------------------------------------------------------
            // 🔐 O CADEADO DO MÓDULO, EM TRÊS DEGRAUS (01/09/2026).
            //
            // A ordem importa e foi decidida pela escola:
            //
            //  1º A LIBERAÇÃO NA MÃO manda em tudo. Se a secretaria
            //     liberou este módulo pra este aluno — ou pra TURMA
            //     dele (01/09/2026b) — abre e não se olha mais nada.
            //     É a válvula de escape de todo o resto, inclusive
            //     do prazo. As duas origens já vieram juntas no
            //     passo 4; aqui elas são a mesma coisa.
            //
            //  2º O PRAZO **E** O ANTERIOR CONCLUÍDO, para quem TEM
            //     data de entrada. As DUAS coisas, não uma ou outra.
            //
            //     📌 09/09/2026b — ESTA É A MUDANÇA. De 01/09 até
            //     aqui valia "SÓ O TEMPO MANDA": concluir o módulo
            //     anterior não destravava mais nada, e quem não
            //     tinha aberto nada avançava do mesmo jeito. A
            //     escola viu isso funcionando e mudou de ideia: o
            //     prazo passou a ser o PISO, não o suficiente.
            //
            //     ⚠️ A CONSEQUÊNCIA, que foi aceita: quem NUNCA
            //     concluir o módulo 1 não abre o 2 nem daqui a dez
            //     anos. O tempo sozinho não empurra mais ninguém.
            //     A válvula continua sendo o degrau 1º — a
            //     liberação na mão da secretaria.
            //
            //     🔑 E o prazo continua contando da MATRÍCULA, não
            //     da conclusão do anterior: a data que a tela
            //     mostra é FIXA para quem entrou no mesmo dia.
            //     Concluir cedo não antecipa nada.
            //
            //  3º SEM DATA, a regra de sempre: o anterior concluído.
            //     📌 01/09/2026b — este degrau ficou RARO. A data
            //     passou a nascer sozinha no primeiro acesso, então
            //     cair aqui quer dizer que a secretaria tirou o
            //     prazo daquele aluno de propósito. Continua sendo
            //     o desfazer da entrega, um aluno de cada vez.
            // ------------------------------------------------------
            $liberadoNaMao = isset($liberadosNaMao[$moduloId]);

            // Em que dia este módulo abre para este aluno. Null
            // quando ele não tem prazo — aí não há data nenhuma a
            // mostrar, e o cadeado volta a falar de conclusão.
            //
            // 🔑 09/09/2026 — os dias vêm DO MÓDULO. Repare que
            // `dias_para_abrir` é passado CRU: o NULL de quem nunca
            // preencheu é justamente o que faz cair no padrão da
            // escola (ver `diasAteAbrir`).
            $abreEm = ($dataEntrada !== null && !$ehMinicurso)
                ? self::dataDeAbertura(
                    $dataEntrada,
                    self::diasAteAbrir($m['dias_para_abrir'] ?? null, $posicao)
                  )
                : null;

            // As duas metades do cadeado, separadas — o texto lá
            // embaixo precisa saber QUAL delas está faltando.
            $prazoChegou = $abreEm === null || $hoje >= $abreEm;

            if ($liberadoNaMao || $ehMinicurso) {
                // 🔑 O minicurso abre sempre. As disciplinas e a fila
                // do exercício DENTRO dele continuam valendo, como em
                // qualquer módulo aberto.
                $liberado = true;
            } else {
                // 📌 09/09/2026b — o E no lugar do OU. Sem prazo
                // ($abreEm null) o `$prazoChegou` já é true, e a
                // conta vira só "o anterior concluído", que é a
                // regra antiga de quem não tem data.
                $liberado = $prazoChegou && $anteriorConcluido;
            }

            // O motivo é o texto que a tela mostra no cadeado.
            // Escrito para o ALUNO ler, não para o programador.
            //
            // 🔑 Ele diz TUDO que falta, não só a primeira coisa.
            // Se dissesse só a data, o aluno esperaria até lá,
            // voltaria e acharia o cadeado no mesmo lugar — sem
            // nenhuma pista do que fazer. Foi por isso que este
            // trecho deixou de ser um "ou" e virou três casos.
            $motivo = null;
            if (!$liberado) {
                $oAnterior = $anteriorTitulo !== null
                    ? "\"{$anteriorTitulo}\""
                    : 'o módulo anterior';

                if (!$prazoChegou && !$anteriorConcluido) {
                    $motivo = 'Este módulo abre em '
                        . (new DateTimeImmutable($abreEm))->format('d/m/Y')
                        . ', e você também precisa concluir ' . $oAnterior . '.';
                } elseif (!$prazoChegou) {
                    // A data por extenso, no formato daqui.
                    $motivo = 'Este módulo abre em '
                        . (new DateTimeImmutable($abreEm))->format('d/m/Y') . '.';
                } else {
                    $motivo = 'Conclua ' . $oAnterior . ' para liberar este módulo.';
                }
            }

            // ------------------------------------------------------
            // 🔐 O CADEADO DAS DISCIPLINAS.
            //
            // A regra (decidida em 29/08/2026): a disciplina 2 só
            // abre depois que o aluno cursar a 1. Dentro dela as
            // aulas continuam livres — a trava é ENTRE disciplinas.
            //
            // Mesma mecânica do cadeado dos módulos, uma linha
            // acima: a variável $anteriorConcluida carrega, de uma
            // disciplina para a seguinte, a resposta de "a de trás
            // terminou?".
            //
            // ⚠️ DISCIPLINA VAZIA CONTA COMO CONCLUÍDA, pelo mesmo
            // motivo que módulo vazio: uma disciplina criada e ainda
            // sem aula prenderia a turma inteira num lugar onde não
            // há nada para assistir.
            // ------------------------------------------------------
            $liberadaPorAula   = [];   // aula_id => pode ver o vídeo?
            $motivoPorAula     = [];   // aula_id => por que está trancada
            $disciplinasSaida  = [];
            $anteriorConcluida = true;
            $anteriorNome      = null;

            foreach ($disciplinas as $d) {
                $disciplinaId = (int)$d['id'];
                $dAulas       = $aulasPorDisciplina[$disciplinaId] ?? [];

                $dTotal  = count($dAulas);
                $dFeitas = 0;
                $dPendentes = 0;
                foreach ($dAulas as $a) {
                    if (!empty($a['concluida'])) { $dFeitas++; }
                    if (!empty($exercicioPendente[(int)$a['id']])) { $dPendentes++; }
                }
                // Mesma conta do módulo: assistir tudo E responder os
                // exercícios das aulas.
                $dConcluida = $dTotal === 0
                    ? true
                    : ($dFeitas === $dTotal && $dPendentes === 0);

                // 🔒 Trancado o módulo, trancada a disciplina. O
                // cadeado de fora vale sempre: sem esta parte, a
                // primeira disciplina de um módulo trancado abriria.
                $dLiberada = $liberado && $anteriorConcluida;

                $dMotivo = null;
                if (!$dLiberada) {
                    $dMotivo = !$liberado
                        ? 'Este módulo ainda não abriu.'
                        : ($anteriorNome !== null
                            ? "Conclua \"{$anteriorNome}\" para liberar esta disciplina."
                            : 'Conclua a disciplina anterior para liberar esta.');
                }

                self::cadeadoDoExercicio(
                    $dAulas, $dLiberada, $dMotivo,
                    $exercicioPendente, $liberadaPorAula, $motivoPorAula
                );

                $disciplinasSaida[] = [
                    'id'           => $disciplinaId,
                    'titulo'       => $d['titulo'],
                    'descricao'    => $d['descricao'],
                    'ordem'        => (int)$d['ordem'],
                    'liberada'     => $dLiberada,
                    'motivo'       => $dMotivo,
                    'concluida'    => $dConcluida,
                    'total_aulas'  => $dTotal,
                    'aulas_feitas' => $dFeitas,
                    // Quantas aulas desta disciplina têm exercício
                    // esperando resposta. É o que explica na tela uma
                    // disciplina com todas as aulas assistidas e ainda
                    // sem o check de concluída.
                    'exercicios_pendentes' => $dPendentes,
                    'aulas'        => array_map(
                        fn(array $a) => self::formatarAula(
                            $a,
                            $liberadaPorAula[(int)$a['id']] ?? $dLiberada,
                            $motivoPorAula[(int)$a['id']] ?? null,
                            !empty($exercicioPendente[(int)$a['id']])
                        ),
                        $dAulas
                    ),
                ];

                $anteriorConcluida = $dConcluida;
                $anteriorNome      = $d['titulo'];
            }

            // 🔑 AULA SOLTA NÃO ENTRA NA FILA DAS DISCIPLINAS: ela
            // segue só o cadeado do módulo, como sempre seguiu. É o
            // que faz o conteúdo antigo continuar funcionando exatamente
            // como antes desta alteração — e o que impede uma aula
            // esquecida fora de disciplina de travar a fila.
            //
            // ⚠️ Mas a fila DO EXERCÍCIO vale aqui também: entre as
            // aulas soltas, uma continua abrindo a outra. Elas são a
            // trilha inteira do conteúdo antigo — deixá-las de fora
            // seria a regra nova não valer para o curso que a escola
            // tem hoje no ar.
            self::cadeadoDoExercicio(
                $soltas, $liberado, $motivo,
                $exercicioPendente, $liberadaPorAula, $motivoPorAula
            );

            $saida[] = [
                'id'         => $moduloId,
                'numero'     => (int)$m['numero'],
                'titulo'     => $m['titulo'],
                'descricao'  => $m['descricao'],
                // 📌 17/11/2026 — a tela separa por isto: módulo vai
                // pros cartões numerados, minicurso pros dele.
                'minicurso'  => $ehMinicurso,
                'liberado'   => $liberado,
                'motivo'     => $motivo,
                // O dia em que este módulo abre por prazo (null =
                // este aluno não tem prazo). Vai pra tela poder
                // mostrar a data também no módulo JÁ aberto — o
                // aluno gosta de saber quando vem o próximo.
                'abre_em'    => $abreEm,
                'concluido'  => $concluido,
                'total_aulas'=> $total,
                'aulas_feitas' => $feitas,
                // Quantas aulas do módulo têm exercício esperando
                // resposta. Sem este número a tela mostraria "8 de 8
                // aulas" num módulo que não fecha, e o aluno não teria
                // como adivinhar o que falta.
                'exercicios_pendentes' => $pendentes,

                // As disciplinas do módulo, na ordem, cada uma com o
                // próprio cadeado. Lista VAZIA é o normal do conteúdo
                // antigo — e é o sinal pra tela desenhar a lista
                // simples de aulas, como era antes.
                'disciplinas' => $disciplinasSaida,

                // 🔒 As aulas de módulo TRANCADO vão sem o vídeo.
                // O aluno vê o título (pra saber o que vem pela
                // frente e se animar), mas o video_id não sai
                // daqui — nem escondido no meio da resposta, que é
                // onde quem abre o F12 procuraria primeiro.
                //
                // ⚠️ Agora cada aula carrega o SEU cadeado (o do
                // módulo E o da disciplina dela), não mais o do
                // módulo para todas. É esta lista que a rota do
                // vídeo consulta.
                'aulas' => array_map(
                    fn(array $a) => self::formatarAula(
                        $a,
                        $liberadaPorAula[(int)$a['id']] ?? $liberado,
                        $motivoPorAula[(int)$a['id']] ?? null,
                        !empty($exercicioPendente[(int)$a['id']])
                    ),
                    $aulas
                ),

                // Os quizzes do módulo. Em módulo trancado a lista
                // vem vazia — não adianta mostrar exercício que ele
                // não pode abrir, e assim nem o título vaza.
                'exercicios' => $liberado ? ($exerciciosPorModulo[$moduloId] ?? []) : [],

                // 📌 25/11/2026 — a prova do minicurso (null = não tem).
                // Só em minicurso: um módulo que deixou de ser minicurso
                // não dá certificado, mesmo com a marca esquecida.
                // 🔒 'liberada' segue a regra dela: todas as aulas
                // assistidas (e os exercícios das aulas respondidos —
                // a mesma conta de "concluído").
                'prova' => ($ehMinicurso && isset($provaPorModulo[$moduloId]))
                    ? $provaPorModulo[$moduloId] + ['liberada' => $liberado && $concluido]
                    : null,
                'carga_horaria' => $ehMinicurso && $m['carga_horaria'] !== null
                    ? (int)$m['carga_horaria'] : null,
            ];

            if (!$ehMinicurso) {
                $anteriorConcluido = $concluido;
                $anteriorTitulo    = $m['titulo'];
            }
        }

        return $saida;
    }

    // ------------------------------------------------------------
    // cadeadoDoExercicio — A FILA DENTRO DA LISTA DE AULAS.
    //
    // 📌 A 4ª entrega da direção (aprovada em 29/08/2026, construída
    // em 01/09): O EXERCÍCIO DESTRAVA A PRÓXIMA AULA. Antes disto,
    // dentro de uma disciplina aberta as aulas eram todas livres e o
    // aluno escolhia a ordem.
    //
    // A regra, em português:
    //   • a aula seguinte só abre se a de cima tiver o exercício
    //     RESPONDIDO — responder basta, a NOTA não conta;
    //   • aula sem exercício cadastrado não segura ninguém;
    //   • quem trancou tranca todo o resto da lista: sem isso o
    //     aluno pularia a aula travada e continuaria da seguinte.
    //
    // 🔑 Por que "responder" e não "acertar": o exercício tem 2
    // tentativas. Exigir nota mínima prenderia PARA SEMPRE o aluno
    // que tirasse 4 nas duas — sem saída nenhuma dentro do sistema.
    //
    // Preenche os dois mapas por referência (aula_id => valor).
    // ------------------------------------------------------------
    private static function cadeadoDoExercicio(
        array $aulas,
        bool $baseLiberada,
        ?string $motivoDeFora,
        array $exercicioPendente,
        array &$liberadaPorAula,
        array &$motivoPorAula
    ): void {
        // O título da aula cujo exercício está segurando a fila.
        // Enquanto for null, a fila anda.
        $seguraram = null;

        foreach ($aulas as $a) {
            $aulaId = (int)$a['id'];

            $liberadaPorAula[$aulaId] = $baseLiberada && $seguraram === null;

            // O cadeado de FORA (módulo ou disciplina) ganha do de
            // dentro na hora de explicar: dizer "responda o exercício
            // da aula 2" para quem nem abriu o módulo seria mandar o
            // aluno para uma porta que também está fechada.
            $motivoPorAula[$aulaId] = !$baseLiberada
                ? $motivoDeFora
                : ($seguraram !== null
                    ? "Responda o exercício da aula \"{$seguraram}\" para liberar esta."
                    : null);

            if ($seguraram === null && !empty($exercicioPendente[$aulaId])) {
                $seguraram = $a['titulo'];
            }
        }
    }

    // ------------------------------------------------------------
    // Uma aula do jeito que a tela do aluno espera.
    // Repare no que NÃO tem aqui: o video_id. Ele só é entregue na
    // rota de abrir a aula, uma por vez, depois de conferir tudo.
    // ------------------------------------------------------------
    private static function formatarAula(
        array $a,
        bool $liberada,
        ?string $motivo = null,
        bool $exercicioPendente = false
    ): array {
        return [
            'id'          => (int)$a['id'],
            'titulo'      => $a['titulo'],
            'duracao_seg' => $a['duracao_seg'] !== null ? (int)$a['duracao_seg'] : null,
            'concluida'   => !empty($a['concluida']),
            'posicao_seg' => (int)($a['posicao_seg'] ?? 0),
            // Vazio = aula solta no módulo (o conteúdo antigo).
            'disciplina_id' => isset($a['disciplina_id']) && $a['disciplina_id'] !== null
                ? (int)$a['disciplina_id'] : null,
            // ⚠️ Isto já vem com o cadeado do módulo, o da disciplina
            // E o do exercício somados. Quem consulta não precisa
            // saber qual dos três trancou.
            'liberada'    => $liberada,
            // Escrito para o ALUNO ler. Null quando ela está aberta.
            'motivo'      => $motivo,
            // Esta aula tem exercício esperando resposta dele. É o
            // que a tela usa pra marcar "Exercício pendente" — o
            // aviso que diz onde a fila parou.
            'exercicio_pendente' => $exercicioPendente,
        ];
    }

    // ------------------------------------------------------------
    // moduloLiberado — a MESMA regra, respondida para um módulo só.
    //
    // É esta função que a rota do vídeo chama antes de entregar o
    // video_id. Ela reaproveita o montar() de propósito: se um dia
    // a regra mudar, muda num lugar só e as duas telas continuam
    // combinando. Duas cópias da regra é como nasce o bug de "a
    // tela mostra cadeado mas o vídeo abre assim mesmo".
    // ------------------------------------------------------------
    public static function moduloLiberado(int $moduloId, int $cursoId, int $unidadeId, string $matricula): bool
    {
        foreach (self::montar($cursoId, $unidadeId, $matricula) as $m) {
            if ($m['id'] === $moduloId) {
                return $m['liberado'];
            }
        }
        return false;   // módulo que não é do curso dele
    }

    // ------------------------------------------------------------
    // moduloConcluido — "este módulo terminou para este aluno?"
    //
    // 📌 Existe desde 01/09/2026 para MATAR UMA CÓPIA DA REGRA: a
    // rota do progresso do aluno tinha a própria conta de módulo
    // concluído (um COUNT de aulas assistidas). No dia em que o
    // exercício entrou na conta, essa cópia passaria a discordar
    // daqui — e o aluno veria "Módulo concluído!" na tela enquanto o
    // módulo seguinte continuava com cadeado.
    // ------------------------------------------------------------
    public static function moduloConcluido(int $moduloId, int $cursoId, int $unidadeId, string $matricula): bool
    {
        foreach (self::montar($cursoId, $unidadeId, $matricula) as $m) {
            if ($m['id'] === $moduloId) {
                return $m['concluido'];
            }
        }
        return false;
    }

    // ------------------------------------------------------------
    // aulaLiberada — O CADEADO RESPONDIDO PARA UMA AULA SÓ.
    //
    // 🔒 ESTA É A FUNÇÃO QUE SEGURA A DISCIPLINA DE VERDADE.
    // Desde 29/08/2026 não basta perguntar "o módulo abriu?": a
    // aula pode estar dentro de uma disciplina que ainda não abriu.
    // Perguntar só pelo módulo entregaria o vídeo da disciplina 3
    // para quem nem começou a 1 — e o cadeado desenhado na tela não
    // segura ninguém que saiba montar o endereço na mão.
    //
    // Reaproveita o montar() de propósito, pelo mesmo motivo do
    // moduloLiberado: a regra mora num lugar só.
    // ------------------------------------------------------------
    public static function aulaLiberada(int $aulaId, int $cursoId, int $unidadeId, string $matricula): bool
    {
        $a = self::aulaSituacao($aulaId, $cursoId, $unidadeId, $matricula);
        return $a !== null && $a['liberada'];
    }

    // ------------------------------------------------------------
    // aulaSituacao — a aula inteira do jeito que a trilha a vê:
    // liberada ou não, e o MOTIVO escrito para o aluno.
    //
    // 📌 Existe desde 01/09/2026 porque agora há TRÊS motivos
    // diferentes para uma aula estar trancada (o módulo, a
    // disciplina e o exercício da aula de cima). A mensagem fixa
    // "conclua a disciplina anterior" passou a estar errada na
    // maioria das vezes — e mandar o aluno para o lugar errado é
    // pior do que não explicar.
    //
    // Devolve null quando a aula não é do curso dele.
    // ------------------------------------------------------------
    public static function aulaSituacao(int $aulaId, int $cursoId, int $unidadeId, string $matricula): ?array
    {
        foreach (self::montar($cursoId, $unidadeId, $matricula) as $m) {
            foreach ($m['aulas'] as $a) {
                if ($a['id'] === $aulaId) {
                    return $a;
                }
            }
        }
        return null;   // aula que não é do curso dele
    }

    // ------------------------------------------------------------
    // ondeParei — a frase "você parou em: Módulo 2 · Aula 3".
    //
    // Devolve a primeira aula NÃO concluída de um módulo liberado.
    // Se o aluno já terminou tudo, devolve null (a tela mostra
    // "curso concluído" em vez do botão "continuar").
    //
    // ⚠️ 01/09/2026 — "AULA COM EXERCÍCIO PENDENTE" TAMBÉM É ONDE
    // ELE PAROU. Sem esta parte, quem assistiu tudo mas deixou um
    // exercício em branco via a home dizer que estava tudo em dia,
    // enquanto o módulo seguinte continuava trancado — e não havia
    // nada na tela apontando para o que faltava.
    // ------------------------------------------------------------
    public static function ondeParei(array $trilha): ?array
    {
        foreach ($trilha as $m) {
            // 📌 17/11/2026 — o "Continuar" é do CURSO: minicurso
            // não entra (decisão dela, fica à parte).
            if (!$m['liberado'] || !empty($m['minicurso'])) {
                continue;
            }
            foreach ($m['aulas'] as $a) {
                // ⚠️ Pula a aula que está dentro de disciplina ainda
                // trancada. Sem isto, o cartão da home mandaria o
                // aluno para uma aula que ele não pode abrir — e o
                // botão "Assistir a aula" cairia num cadeado.
                if (!$a['liberada']) {
                    continue;
                }
                if (!$a['concluida'] || !empty($a['exercicio_pendente'])) {
                    return [
                        'modulo_id'     => $m['id'],
                        'modulo_titulo' => $m['titulo'],
                        'disciplina_id' => $a['disciplina_id'],
                        'aula_id'       => $a['id'],
                        'aula_titulo'   => $a['titulo'],
                        'posicao_seg'   => $a['posicao_seg'],
                        // A home troca o texto do botão: quem já
                        // assistiu não precisa "assistir a aula" de
                        // novo, precisa responder o exercício dela.
                        'exercicio_pendente' => !empty($a['exercicio_pendente']),
                        'ja_assistida'       => (bool)$a['concluida'],
                    ];
                }
            }
        }
        return null;
    }
}
