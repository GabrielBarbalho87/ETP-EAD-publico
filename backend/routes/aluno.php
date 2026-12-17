<?php
// ============================================================
// aluno.php — O LADO DE QUEM ESTUDA.
//
// Rotas:
//   GET  /aluno/curso            → a trilha inteira (com cadeados)
//   GET  /aluno/aulas/{id}       → abre UMA aula (aqui sai o vídeo)
//   POST /aluno/aulas/{id}/visto → a batida do player ("assisti +30s")
//
// 🔒 A ideia central: o navegador do aluno NUNCA diz o que ele
// pode ver. Ele só diz QUAL aula quer. Quem confere se pode é o
// servidor, toda vez, do zero — usando o cursoId que está dentro
// do crachá (e que foi descoberto no Sponte na hora do login,
// não enviado pelo navegador).
// ============================================================


// ------------------------------------------------------------
// Pega do crachá os três dados que identificam o aluno e o que
// ele tem direito de ver. Todas as rotas daqui começam por isto.
// ------------------------------------------------------------
function aluno_contexto(): array
{
    $p = Auth::requireAluno();

    $cursoId   = (int)($p['cursoId'] ?? 0);
    $unidadeId = (int)($p['unidadeId'] ?? 0);
    $matricula = (string)($p['matricula'] ?? '');

    if ($unidadeId <= 0 || $matricula === '') {
        Http::error('Sessão inválida. Faça login novamente.', 401);
    }

    // 📌 08/12/2026 — todos os cursos vigentes do aluno. Crachá
    // antigo (sem 'cursoIds') vale só pelo 'cursoId', como antes.
    $cursoIds = [];
    foreach ((array)($p['cursoIds'] ?? []) as $id) {
        if ((int)$id > 0) $cursoIds[] = (int)$id;
    }
    if (!$cursoIds && $cursoId > 0) $cursoIds = [$cursoId];
    if ($cursoId <= 0 && $cursoIds) $cursoId = $cursoIds[0];

    return [
        'cursoId'   => $cursoId,
        'cursoIds'  => array_values(array_unique($cursoIds)),
        'unidadeId' => $unidadeId,
        'matricula' => $matricula,
    ];
}


// ------------------------------------------------------------
// 📌 08/12/2026 — ALUNO COM MAIS DE UM CURSO.
//
// As rotas de baixo conferem tudo contra $ctx['cursoId'] (a aula é
// do curso dele? o módulo está liberado?). Com dois cursos, a aula
// do minicurso é de OUTRO curso — e daria "não encontrada".
//
// Esta função descobre de qual curso é a aula / o exercício / o
// módulo pedido e, SE esse curso é um dos do crachá, devolve o
// contexto daquele curso. Daí pra frente as mesmas conferências de
// sempre rodam sem mudar uma linha.
//
// 🔒 Curso que não está no crachá: o contexto volta igual, a
// conferência de sempre não acha nada e o aluno recebe o mesmo 404
// de antes. A lista vem do crachá (Sponte), nunca do navegador.
// ------------------------------------------------------------
function aluno_no_curso_de(array $ctx, string $tipo, int $id): array
{
    $sql = [
        'aula'      => 'SELECT m.curso_id FROM aulas a JOIN modulos m ON m.id = a.modulo_id WHERE a.id = ?',
        'exercicio' => 'SELECT m.curso_id FROM exercicios e JOIN modulos m ON m.id = e.modulo_id WHERE e.id = ?',
        'modulo'    => 'SELECT curso_id FROM modulos WHERE id = ?',
    ][$tipo];

    if (count($ctx['cursoIds']) < 2) return $ctx;

    $stmt = Database::conn()->prepare($sql);
    $stmt->execute([$id]);
    $cursoId = (int)$stmt->fetchColumn();

    if ($cursoId > 0 && in_array($cursoId, $ctx['cursoIds'], true)) {
        $ctx['cursoId'] = $cursoId;
    }
    return $ctx;
}


// A trilha de TODOS os cursos do aluno, o principal primeiro.
function aluno_trilha_de_todos(array $ctx): array
{
    $tudo = [];
    foreach ($ctx['cursoIds'] as $cursoId) {
        foreach (Trilha::montar($cursoId, $ctx['unidadeId'], $ctx['matricula']) as $m) {
            $tudo[] = $m;
        }
    }
    return $tudo;
}


// ------------------------------------------------------------
// GET /aluno/curso — a tela principal do aluno.
// ------------------------------------------------------------
function aluno_curso(): void
{
    $ctx = aluno_contexto();

    // cursoId = 0 significa que o curso do aluno no Sponte ainda
    // não foi cadastrado aqui, ou não tem conteúdo. Não é erro
    // dele nem bug: é conteúdo que a escola ainda não montou.
    if ($ctx['cursoId'] <= 0) {
        Http::json([
            'curso'   => null,
            'modulos' => [],
            'aviso'   => 'Seu curso ainda não tem aulas disponíveis. Fale com a secretaria.',
        ]);
    }

    $stmt = Database::conn()->prepare('SELECT id, nome FROM cursos WHERE id = ? AND ativo = 1');
    $stmt->execute([$ctx['cursoId']]);
    $curso = $stmt->fetch();

    if (!$curso) {
        Http::json([
            'curso'   => null,
            'modulos' => [],
            'aviso'   => 'Seu curso ainda não tem aulas disponíveis. Fale com a secretaria.',
        ]);
    }

    // 📌 08/12/2026 — ALUNO COM MAIS DE UM CURSO ("tudo numa tela",
    // escolha dela). O curso PRINCIPAL (o 1º do crachá) segue igual:
    // módulos, barrinha e "Continuar". Os minicursos de TODOS os
    // cursos do aluno entram juntos no bloco "Minicursos". Se outro
    // curso tiver módulos comuns, eles vêm em 'outros_cursos', cada
    // um com o nome do curso em cima.
    $trilha       = [];
    $minicursos   = [];
    $outrosCursos = [];
    $nomeDoCurso  = Database::conn()->prepare('SELECT nome FROM cursos WHERE id = ? AND ativo = 1');

    foreach ($ctx['cursoIds'] as $cursoId) {
        $principal = $cursoId === (int)$curso['id'];
        if (!$principal) {
            $nomeDoCurso->execute([$cursoId]);
            $nome = $nomeDoCurso->fetchColumn();
            if ($nome === false) continue;   // curso desativado aqui
        }

        // 📌 17/11/2026 — MÓDULOS E MINICURSOS SAEM SEPARADOS.
        // 'modulos' continua sendo SÓ os módulos do curso, com o mesmo
        // nome de sempre: assim a home, a lateral da aula e o resto que
        // já lia 'modulos' seguem mostrando exatamente o que mostravam.
        // Os minicursos vão numa lista própria e ficam fora da barrinha.
        $comuns = [];
        foreach (Trilha::montar($cursoId, $ctx['unidadeId'], $ctx['matricula']) as $m) {
            if (!empty($m['minicurso'])) {
                // 📌 25/11/2026 — a prova e o certificado do minicurso
                // (null = minicurso sem prova). Ver lib/Certificados.php.
                $m['certificado'] = Certificados::situacao($m, $ctx['unidadeId'], $ctx['matricula']);
                $minicursos[] = $m;
            } else {
                $comuns[] = $m;
            }
        }

        if ($principal) {
            $trilha = $comuns;
        } elseif ($comuns) {
            $outrosCursos[] = [
                'curso'   => ['id' => $cursoId, 'nome' => $nome],
                'modulos' => $comuns,
            ];
        }
    }

    // Números para a barrinha de progresso do curso inteiro.
    $totalAulas = 0;
    $feitas     = 0;
    foreach ($trilha as $m) {
        $totalAulas += $m['total_aulas'];
        $feitas     += $m['aulas_feitas'];
    }

    Http::json([
        'curso' => ['id' => (int)$curso['id'], 'nome' => $curso['nome']],
        'progresso' => [
            'aulas_total'   => $totalAulas,
            'aulas_feitas'  => $feitas,
            'porcentagem'   => $totalAulas > 0 ? (int)round($feitas * 100 / $totalAulas) : 0,
        ],
        'onde_parei' => Trilha::ondeParei($trilha),
        'modulos'    => $trilha,
        'minicursos' => $minicursos,
        'outros_cursos' => $outrosCursos,
    ]);
}


// ------------------------------------------------------------
// GET /aluno/aulas/{id} — ABRE A AULA. É aqui que o vídeo sai.
//
// 🔒 Esta é a rota mais sensível do sistema para o aluno. Ela é
// a única que entrega o video_id, e só entrega depois de:
//   1. conferir que o crachá é de aluno e vale;
//   2. conferir que a aula é de um módulo do curso DELE;
//   3. conferir que aquele módulo está LIBERADO pra ele.
//
// O passo 3 é o que faz a trava valer de verdade. Sem ele, o
// cadeado seria só um desenho: bastaria o aluno chutar o número
// da aula na URL pra assistir o curso inteiro no primeiro dia.
// ------------------------------------------------------------
function aluno_abrir_aula(int $aulaId): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'aula', $aulaId);

    if ($ctx['cursoId'] <= 0) {
        Http::error('Aula não encontrada.', 404);
    }

    // Passo 2: a aula é do curso dele? (sobe aula → módulo → curso)
    $stmt = Database::conn()->prepare(
        'SELECT a.*, m.id AS mod_id, m.titulo AS modulo_titulo, m.curso_id
           FROM aulas a
           JOIN modulos m ON m.id = a.modulo_id
          WHERE a.id = ? AND a.ativo = 1 AND m.ativo = 1 AND m.curso_id = ?'
    );
    $stmt->execute([$aulaId, $ctx['cursoId']]);
    $aula = $stmt->fetch();

    // "Não encontrada" e não "proibido": não confirmamos nem que
    // a aula existe, pra não virar um jogo de adivinhar números.
    if (!$aula) {
        Http::error('Aula não encontrada.', 404);
    }

    // Passo 3: esta aula está liberada pra ele?
    //
    // ⚠️ MUDOU EM 29/08/2026: antes bastava perguntar pelo MÓDULO.
    // Agora a aula pode estar dentro de uma disciplina que ainda
    // não abriu, e perguntar só pelo módulo entregaria o vídeo da
    // disciplina 3 para quem não começou a 1.
    $situacao = Trilha::aulaSituacao(
        $aulaId, $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']
    );

    if ($situacao === null || !$situacao['liberada']) {
        // Aqui a mensagem é clara de propósito (423 = trancado):
        // não é segredo que a aula existe — ela aparece com
        // cadeado na tela. O que não pode sair é o VÍDEO.
        //
        // ⚠️ E o motivo vem da trilha, não escrito à mão: desde
        // 01/09/2026 são três cadeados diferentes (módulo,
        // disciplina e o exercício da aula de cima), e a frase fixa
        // que estava aqui mandava o aluno resolver a coisa errada.
        Http::error(
            $situacao['motivo'] ?? 'Esta aula ainda está bloqueada.',
            423
        );
    }

    // Progresso dele nesta aula (pra retomar de onde parou).
    $stmt = Database::conn()->prepare(
        'SELECT concluida, segundos_assistidos, posicao_seg
           FROM aula_progresso
          WHERE aula_id = ? AND unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula']]);
    $prog = $stmt->fetch() ?: null;

    // Os exercícios ligados a ESTA aula (o professor pode amarrar
    // um quiz a uma aula específica, e é assim que ele aparece
    // logo embaixo do vídeo, como no desenho aprovado).
    //
    // 🔒 Aqui sai só o AVISO de que o quiz existe — título, nota
    // máxima e a melhor nota dele. Pergunta, alternativa e
    // gabarito NÃO passam por aqui: eles só saem na rota de abrir
    // o exercício, e mesmo lá a coluna da resposta certa nunca é
    // consultada.
    $stmt = Database::conn()->prepare(
        'SELECT e.id, e.titulo, e.tipo, e.nota_maxima, e.tentativas_max,
                (SELECT MAX(t.nota) FROM tentativas t
                  WHERE t.exercicio_id = e.id
                    AND t.unidade_id = ?
                    AND t.matricula  = ?
                    AND t.enviada_em IS NOT NULL) AS minha_melhor_nota,
                (SELECT COUNT(*) FROM tentativas t
                  WHERE t.exercicio_id = e.id
                    AND t.unidade_id = ?
                    AND t.matricula  = ?
                    AND t.enviada_em IS NOT NULL) AS minhas_tentativas
           FROM exercicios e
          WHERE e.aula_id = ? AND e.ativo = 1
          ORDER BY e.id'
    );
    $stmt->execute([
        $ctx['unidadeId'], $ctx['matricula'],
        $ctx['unidadeId'], $ctx['matricula'],
        $aulaId,
    ]);

    $exercicios = array_map(
        fn(array $e) => [
            'id'                => (int)$e['id'],
            'titulo'            => $e['titulo'],
            'tipo'              => $e['tipo'],
            'nota_maxima'       => (float)$e['nota_maxima'],
            'minha_melhor_nota' => $e['minha_melhor_nota'] !== null
                ? (float)$e['minha_melhor_nota'] : null,
            // Regra da direção desde 27/08/2026: 2 tentativas. Vai
            // junto aqui também porque o botão "Refazer" desta tela
            // leva pro mesmo exercício — e oferecer um caminho que
            // termina em erro é pior do que não oferecer.
            'minhas_tentativas' => (int)$e['minhas_tentativas'],
            'tentativas_max'    => (int)$e['tentativas_max'],
            'pode_refazer'      => (int)$e['tentativas_max'] <= 0
                || (int)$e['minhas_tentativas'] < (int)$e['tentativas_max'],
        ],
        $stmt->fetchAll()
    );

    Http::json([
        'id'        => (int)$aula['id'],
        'titulo'    => $aula['titulo'],
        'descricao' => $aula['descricao'],
        'modulo'    => ['id' => (int)$aula['mod_id'], 'titulo' => $aula['modulo_titulo']],
        'exercicios' => $exercicios,

        // 🎬 O vídeo vai em duas partes, nunca como link pronto:
        // a casa e o número da casa. No dia da migração pro
        // provedor pago, muda a casa e mais nada.
        'video_provedor' => $aula['video_provedor'],
        'video_id'       => $aula['video_id'],
        'duracao_seg'    => $aula['duracao_seg'] !== null ? (int)$aula['duracao_seg'] : null,

        'progresso' => [
            'concluida'           => !empty($prog['concluida']),
            'segundos_assistidos' => (int)($prog['segundos_assistidos'] ?? 0),
            'posicao_seg'         => (int)($prog['posicao_seg'] ?? 0),
        ],

        // O material de apoio que o professor deixou. Vem com o
        // endereço de download já assinado (ver Auth::assinarMaterial):
        // o aluno só recebe isso depois de tudo conferido acima.
        // Lista vazia = o professor não cadastrou nada, e a tela
        // simplesmente não mostra o bloco.
        'materiais' => materiais_da_aula($aulaId, true),

        // 📓 O caderno dele (📌 02/09/2026). Vai JUNTO com a aula,
        // e não numa chamada separada, por dois motivos: é uma ida
        // ao servidor a menos ao abrir a aula, e a caixa aparece
        // já preenchida em vez de piscar vazia e encher depois —
        // o que faria o aluno começar a digitar por cima do que
        // ele mesmo tinha escrito.
        'anotacao' => aluno_anotacao_texto($aulaId, $ctx),
    ]);
}


// ------------------------------------------------------------
// 📓 AS ANOTAÇÕES DO ALUNO (02/09/2026).
//
// Pedido dela: uma caixa por aula pro aluno anotar.
//
// 🔒 PRIVADA. Só o dono lê e escreve — a matrícula sai SEMPRE do
// crachá, nunca do que o navegador manda. Não existe rota nenhuma
// que devolva a anotação de outra pessoa, nem tela de professor.
// Caderno que alguém pode ler deixa de ser caderno.
// ------------------------------------------------------------

// Quanto cabe numa anotação. Generoso de propósito — a ideia é
// que ninguém esbarre nisso escrevendo de verdade; o limite existe
// pra impedir que alguém use a caixa como depósito de arquivo.
const ALUNO_ANOTACAO_MAX = 20000;


function aluno_anotacao_texto(int $aulaId, array $ctx): ?string
{
    $stmt = Database::conn()->prepare(
        'SELECT texto FROM aula_anotacoes
          WHERE aula_id = ? AND unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula']]);
    $texto = $stmt->fetchColumn();

    return $texto === false ? null : (string)$texto;
}


// ------------------------------------------------------------
// PUT /aluno/aulas/{id}/anotacao — salva o que ele escreveu.
//
// Corpo: { "texto": "..." }
//
// A tela chama isto sozinha, uns 2 segundos depois que o aluno
// para de digitar (decisão dela: quem esquece de clicar em
// "salvar" perde a anotação e acha que o sistema apagou).
//
// ⚠️ PASSA PELA MESMA PORTA DA AULA. Aula que não é do curso dele
// responde 404; aula trancada responde 423. Sem isso, alguém
// poderia usar esta rota pra descobrir quais ids de aula existem
// — e escreveria em aula que nem pode abrir.
// ------------------------------------------------------------
function aluno_salvar_anotacao(int $aulaId): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'aula', $aulaId);

    if ($ctx['cursoId'] <= 0) {
        Http::error('Aula não encontrada.', 404);
    }

    // A aula é do curso dele?
    $stmt = Database::conn()->prepare(
        'SELECT a.id
           FROM aulas a
           JOIN modulos m ON m.id = a.modulo_id
          WHERE a.id = ? AND a.ativo = 1 AND m.ativo = 1 AND m.curso_id = ?'
    );
    $stmt->execute([$aulaId, $ctx['cursoId']]);
    if (!$stmt->fetch()) {
        Http::error('Aula não encontrada.', 404);
    }

    // Está liberada pra ele? (o mesmo cadeado de três degraus)
    $situacao = Trilha::aulaSituacao(
        $aulaId, $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']
    );
    if ($situacao === null || !$situacao['liberada']) {
        Http::error($situacao['motivo'] ?? 'Esta aula ainda está bloqueada.', 423);
    }

    $b     = Http::body();
    $texto = (string)($b['texto'] ?? '');

    // ⚠️ Corta pelo NÚMERO DE CARACTERES, não de bytes: em UTF-8
    // um "ç" ocupa 2 bytes, e cortar por byte partiria a letra ao
    // meio e gravaria lixo no lugar dela.
    if (mb_strlen($texto) > ALUNO_ANOTACAO_MAX) {
        Http::error(
            'A anotação passou de ' . ALUNO_ANOTACAO_MAX . ' caracteres.',
            413
        );
    }

    // 🔑 Anotação apagada é linha apagada, e não linha vazia. Sem
    // isto, o aluno que limpasse a caixa deixaria pra trás uma
    // linha em branco por aula, pra sempre.
    if (trim($texto) === '') {
        Database::conn()->prepare(
            'DELETE FROM aula_anotacoes
              WHERE aula_id = ? AND unidade_id = ? AND matricula = ?'
        )->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula']]);

        Http::json(['salvo' => true, 'vazia' => true]);
    }

    Database::conn()->prepare(
        'INSERT INTO aula_anotacoes (aula_id, unidade_id, matricula, texto)
              VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE texto = VALUES(texto)'
    )->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula'], $texto]);

    Http::json(['salvo' => true, 'vazia' => false]);
}


// ------------------------------------------------------------
// POST /aluno/aulas/{id}/visto — A BATIDA DO PLAYER.
//
// De tempos em tempos (a cada ~15 segundos) enquanto o vídeo
// roda, a tela avisa aqui: "assisti mais X segundos, e agora
// estou no minuto Y".
//
// ⚠️ AQUI MORA A PARTE MAIS DELICADA DA TRAVA DE MÓDULO.
//
// O aluno pode arrastar a barra do vídeo — os controles são do
// YouTube, e isso foi uma escolha da escola (é o que faz a tela
// cheia funcionar no iPhone). Então a defesa não é impedir o
// arrasto: é NÃO CONTAR o que foi arrastado.
//
// Duas travas, uma dentro da outra:
//
//   1ª) O servidor NÃO aceita o total. Ele aceita só o pedacinho
//       novo. Se aceitasse total, bastaria mandar "assisti 9999"
//       uma vez e o curso inteiro se concluía sozinho.
//
//   2ª) O pedacinho tem teto DUPLO: nunca maior que o limite fixo
//       de uma batida, e nunca maior que o tempo de relógio que
//       passou desde a última batida deste aluno nesta aula.
//       Ou seja: pra dizer que assistiu 10 minutos, o aluno
//       precisa ficar 10 minutos ali. Não tem atalho — e essa
//       segunda parte é o que impede alguém de disparar 40
//       batidas de 30 segundos no mesmo instante.
//
// Isso não é à prova de alguém determinado (nada que roda no
// navegador do usuário é). Mas dá conta do que a escola quer:
// que a ordem das aulas seja respeitada de verdade por quem
// está estudando.
// ------------------------------------------------------------

// Teto de uma batida só. O player bate a cada ~15s; 60 dá folga
// de sobra pra internet ruim e pra aba que ficou em segundo plano.
const ALUNO_MAX_SEGUNDOS_POR_BATIDA = 60;

// A velocidade máxima que o YouTube oferece nos controles. Serve
// de teto pro crédito: mesmo que a tela jure que o aluno assistiu
// 40 segundos de vídeo em 1 segundo de relógio, o servidor só
// aceita o dobro do relógio. É o que impede arrastar a bolinha
// até o fim e sair "concluindo" o curso numa tarde.
const ALUNO_VELOCIDADE_MAX = 2.0;

function aluno_marcar_visto(int $aulaId): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'aula', $aulaId);
    $b   = Http::body();

    if ($ctx['cursoId'] <= 0) {
        Http::error('Aula não encontrada.', 404);
    }

    // As MESMAS três conferências da rota de abrir a aula. Não dá
    // pra pular nenhuma só porque "o aluno já estava assistindo":
    // cada pedido chega sozinho, sem memória do anterior.
    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'SELECT a.id, a.modulo_id, a.duracao_seg
           FROM aulas a
           JOIN modulos m ON m.id = a.modulo_id
          WHERE a.id = ? AND a.ativo = 1 AND m.ativo = 1 AND m.curso_id = ?'
    );
    $stmt->execute([$aulaId, $ctx['cursoId']]);
    $aula = $stmt->fetch();

    if (!$aula) {
        Http::error('Aula não encontrada.', 404);
    }

    // ⚠️ Aula, não módulo (ver o comentário na rota de abrir a aula).
    // Aqui a trava importa por um motivo diferente: sem ela dava
    // pra gravar progresso — e portanto CONCLUIR — uma aula
    // trancada, e assim destravar a disciplina seguinte sem
    // assistir nada.
    if (!Trilha::aulaLiberada((int)$aula['id'], $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula'])) {
        Http::error('Esta aula ainda está bloqueada.', 423);
    }

    // --- O que o player mandou ---
    $novos   = max(0, (int)($b['segundos'] ?? 0));      // segundos de RELÓGIO com o vídeo tocando
    $posicao = max(0, (int)($b['posicao'] ?? 0));       // onde a bolinha está

    // Segundos de VÍDEO que passaram nesse mesmo pedaço. Em 1x os
    // dois números são iguais; em 2x este vem o dobro do relógio.
    //
    // 📌 Por que existe (01/09/2026): antes o crédito era o relógio,
    // então quem assistia em 1.5x via a aula inteira e a aula NUNCA
    // concluía — a barra andava mais rápido que o crédito. Quem
    // achou foi ela, assistindo uma aula de Enfermagem como aluna.
    //
    // Build antigo no navegador de alguém não manda este campo:
    // nesse caso vale o relógio, exatamente como era antes.
    $video = max(0, (int)($b['segundos_video'] ?? $novos));

    // O player descobre a duração do vídeo sozinho. Se a escola
    // não digitou a duração no cadastro, a gente aprende dele na
    // primeira vez — assim ninguém precisa cronometrar aula na mão.
    $duracao = $aula['duracao_seg'] !== null ? (int)$aula['duracao_seg'] : null;
    $duracaoInformada = max(0, (int)($b['duracao'] ?? 0));
    if ($duracao === null && $duracaoInformada > 0) {
        $duracao = $duracaoInformada;
        $aprender = $pdo->prepare(
            'UPDATE aulas SET duracao_seg = ? WHERE id = ? AND duracao_seg IS NULL'
        );
        $aprender->execute([$duracao, $aulaId]);

        // Aprendeu agora a duração de verdade. Se a aula já tinha
        // alunos com progresso — o caso de quem assistiu ANTES de a
        // escola trocar o link do vídeo — eles são recalculados na
        // hora, senão a correção só valeria pra quem voltasse a
        // assistir uma aula que já viu.
        //
        // A conferência do rowCount importa: duas batidas podem
        // chegar no mesmo instante, e só uma delas ensinou.
        if ($aprender->rowCount() > 0) {
            Trilha::recalcularConclusoes($aulaId, $duracao);
        }
    }

    // --- Linha de progresso deste aluno nesta aula ---
    $stmt = $pdo->prepare(
        'SELECT id, concluida, segundos_assistidos,
                TIMESTAMPDIFF(SECOND, atualizado_em, NOW()) AS desde_ultima
           FROM aula_progresso
          WHERE aula_id = ? AND unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula']]);
    $prog = $stmt->fetch();

    // A 2ª trava: o teto do pedacinho.
    $tetoRelogio = ALUNO_MAX_SEGUNDOS_POR_BATIDA;
    if ($prog) {
        // Quanto tempo de RELÓGIO passou desde a última batida?
        // Mais um segundinho de folga pro arredondamento.
        $decorrido   = max(0, (int)$prog['desde_ultima']) + 1;
        $tetoRelogio = min($tetoRelogio, $decorrido);
    }

    // 🔒 O CRÉDITO É DE SEGUNDOS DE VÍDEO, LIMITADO PELO RELÓGIO.
    //
    // O relógio continua sendo o dono da conta — só que agora ele
    // limita em DOBRO, porque em 2x cabem mesmo 2 segundos de vídeo
    // em 1 de relógio. Quem assiste acelerado passa a ser creditado
    // do jeito certo; quem arrasta a bolinha na velocidade normal
    // não ganha nada, porque arrastar não faz o relógio andar.
    $teto     = (int)floor($tetoRelogio * ALUNO_VELOCIDADE_MAX);
    $creditar = min($video, $teto);

    $acumulado = (int)($prog['segundos_assistidos'] ?? 0) + $creditar;

    // --- Já deu pra considerar assistida? ---
    $concluida = !empty($prog['concluida']);
    if (!$concluida && $duracao !== null && $duracao > 0) {
        $alvo = Trilha::alvoDeConclusao($duracao);
        if ($acumulado >= $alvo) {
            $concluida = true;
        }
    }

    if ($prog) {
        $pdo->prepare(
            'UPDATE aula_progresso
                SET segundos_assistidos = ?, posicao_seg = ?, concluida = ?
              WHERE id = ?'
        )->execute([$acumulado, $posicao, $concluida ? 1 : 0, (int)$prog['id']]);
    } else {
        $pdo->prepare(
            'INSERT INTO aula_progresso
                    (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$aulaId, $ctx['unidadeId'], $ctx['matricula'], $concluida ? 1 : 0, $acumulado, $posicao]);
    }

    // A tela precisa saber se ESTA batida foi a que destravou o
    // módulo seguinte — é o momento de mostrar a comemoração e
    // recarregar a trilha com o cadeado a menos.
    $moduloConcluido = aluno_modulo_concluido((int)$aula['modulo_id'], $ctx);

    Http::json([
        'segundos_assistidos' => $acumulado,
        'concluida'           => $concluida,
        'modulo_concluido'    => $moduloConcluido,
    ]);
}


// ============================================================
// O QUIZ, DO LADO DE QUEM RESPONDE.
//
// 🔒🔒 A REGRA MAIS IMPORTANTE DESTE ARQUIVO INTEIRO:
//
//     O GABARITO NUNCA SAI DAQUI ANTES DA RESPOSTA.
//
// Existe um jeito errado de fazer quiz que é MUITO comum: o
// servidor manda a pergunta com o campo "correta" junto e a tela
// só não desenha. Só que o dado JÁ CHEGOU no computador do aluno
// — ele aperta F12, olha o que veio pela rede e lê o gabarito
// inteiro antes de marcar qualquer coisa. Esconder na tela não
// esconde nada.
//
// Por isso, aqui: a montagem da lista para o aluno NÃO SELECIONA
// a coluna "correta" do banco. Não é "seleciona e depois tira" —
// é não pedir pro banco. Assim não tem como esquecer de tirar.
//
// A correção acontece depois, no servidor, quando ele envia. Aí
// sim a resposta certa aparece — porque aí já não dá pra colar.
// ============================================================


// ------------------------------------------------------------
// Confere que este exercício é do curso do aluno E que o módulo
// dele está liberado. Devolve o exercício.
// ------------------------------------------------------------
function aluno_exercicio_permitido(int $exercicioId, array $ctx): array
{
    if ($ctx['cursoId'] <= 0) {
        Http::error('Exercício não encontrado.', 404);
    }

    $stmt = Database::conn()->prepare(
        'SELECT e.*, m.id AS mod_id, m.titulo AS modulo_titulo
           FROM exercicios e
           JOIN modulos m ON m.id = e.modulo_id
          WHERE e.id = ? AND e.ativo = 1 AND m.ativo = 1 AND m.curso_id = ?'
    );
    $stmt->execute([$exercicioId, $ctx['cursoId']]);
    $ex = $stmt->fetch();

    if (!$ex) {
        Http::error('Exercício não encontrado.', 404);
    }

    // A MESMA trava das aulas: quiz de módulo trancado não abre.
    if (!Trilha::moduloLiberado((int)$ex['mod_id'], $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula'])) {
        Http::error('Este módulo ainda está bloqueado. Conclua o módulo anterior.', 423);
    }

    // 📌 25/11/2026 — A PROVA DO MINICURSO só abre com TODAS as aulas
    // assistidas (decisão dela). A trilha já calculou isso em
    // 'prova.liberada'; aqui é a tranca de verdade, porque quem souber
    // o endereço chama sem passar pela tela.
    if (!empty($ex['prova'])) {
        $doMinicurso = null;
        foreach (Trilha::montar($ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']) as $m) {
            if ($m['id'] === (int)$ex['mod_id']) {
                $doMinicurso = $m;
                break;
            }
        }
        // (Módulo que DEIXOU de ser minicurso com a marca esquecida:
        // vira exercício comum — senão trancaria para sempre.)
        if ($doMinicurso !== null && !empty($doMinicurso['minicurso'])
            && empty($doMinicurso['prova']['liberada'])) {
            Http::error('Assista todas as aulas do minicurso para liberar a prova.', 423);
        }
    }

    // ⚠️ E, desde 29/08/2026, o exercício PRESO A UMA AULA segue o
    // cadeado dela. Sem isto, o exercício da disciplina 3 abriria
    // para quem ainda não começou a 1 — e, como ele mostra o
    // enunciado das perguntas, seria um vazamento do conteúdo da
    // disciplina trancada por uma porta lateral.
    //
    // O exercício SOLTO do módulo (sem aula_id) continua seguindo só
    // o módulo: ele é a revisão do conjunto, não é de disciplina
    // nenhuma.
    if (!empty($ex['aula_id'])) {
        $situacao = Trilha::aulaSituacao(
            (int)$ex['aula_id'], $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']
        );

        if ($situacao === null || !$situacao['liberada']) {
            // O motivo vem da trilha (ver a rota de abrir a aula):
            // com o cadeado do exercício, a frase fixa antiga
            // mandava o aluno resolver a coisa errada.
            Http::error(
                $situacao['motivo'] ?? 'Este exercício ainda está bloqueado.',
                423
            );
        }
    }

    return $ex;
}


// ------------------------------------------------------------
// QUAIS PERGUNTAS ESTE EXERCÍCIO ENTREGA AGORA?
//
// Dois caminhos, e é o próprio exercício que diz qual:
//
//   sorteio_qtd = 0  → LISTA FIXA. As perguntas do próprio
//     exercício, na ordem que o professor montou. É como o
//     sistema nasceu e continua valendo pra quem não usa banco.
//
//   sorteio_qtd > 0  → SORTEIO DO BANCO DO MÓDULO. Pede ao
//     Banco uma prova, priorizando o que este aluno ainda não
//     viu. O Banco também guarda o que caiu, pra correção cobrar
//     exatamente isto e pra "atualizar a página" não trocar as
//     perguntas no meio.
//
// Devolve [ ids das perguntas na ordem, id da tentativa aberta ].
// A tentativa é 0 quando é lista fixa (aí ela só nasce no envio,
// como sempre foi).
// ------------------------------------------------------------
function aluno_questoes_da_vez(array $ex, array $ctx, bool $abrindo): array
{
    $id         = (int)$ex['id'];
    $sorteioQtd = (int)($ex['sorteio_qtd'] ?? 0);

    if ($sorteioQtd <= 0) {
        $stmt = Database::conn()->prepare(
            'SELECT id FROM questoes
              WHERE exercicio_id = ? AND ativo = 1 ORDER BY ordem, id'
        );
        $stmt->execute([$id]);
        return [array_map('intval', array_column($stmt->fetchAll(), 'id')), 0];
    }

    if ($abrindo) {
        $p    = Auth::payload();
        $nome = mb_substr((string)($p['user']['nome'] ?? ''), 0, 120);

        // 🎯 A aula do exercício define DE ONDE ele sorteia:
        // preso a uma aula = só as perguntas daquela aula; solto
        // no módulo = todas as aulas (a revisão). Ver Banco.php.
        [$tentativaId, $ids] = Banco::abrirTentativa(
            $id,
            (int)$ex['mod_id'],
            $ex['aula_id'] !== null ? (int)$ex['aula_id'] : null,
            $sorteioQtd,
            $ctx['unidadeId'],
            $ctx['matricula'],
            $nome
        );
        return [$ids, $tentativaId];
    }

    // Enviando: a prova é a que ELE recebeu, não "as perguntas do
    // exercício". Se fosse pelo exercício, ele seria corrigido por
    // perguntas que nunca apareceram na tela dele.
    $tentativaId = Banco::tentativaAberta($id, $ctx['unidadeId'], $ctx['matricula']);
    if ($tentativaId <= 0) {
        return [[], 0];
    }
    return [Banco::questoesDaTentativa($tentativaId), $tentativaId];
}


// ------------------------------------------------------------
// Monta as perguntas do jeito que vão para a TELA DO ALUNO.
//
// 🔒 Repare no SELECT: id, enunciado, texto. A coluna "correta"
// não está em lugar nenhum aqui, e é isso que garante que ela
// não vaze. Não é "seleciona e depois tira" — é não pedir, para
// não ter como esquecer.
// ------------------------------------------------------------
function aluno_montar_questoes(array $ids, bool $embaralharAlternativas): array
{
    if (!$ids) {
        return [];
    }

    $pdo  = Database::conn();
    $vaga = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("SELECT id, enunciado FROM questoes WHERE id IN ({$vaga})");
    $stmt->execute($ids);
    $enunciados = array_column($stmt->fetchAll(), 'enunciado', 'id');

    $stmt = $pdo->prepare(
        "SELECT id, questao_id, texto FROM alternativas
          WHERE questao_id IN ({$vaga}) ORDER BY ordem, id"
    );
    $stmt->execute($ids);

    $porQuestao = [];
    foreach ($stmt->fetchAll() as $a) {
        $porQuestao[(int)$a['questao_id']][] = [
            'id'    => (int)$a['id'],
            'texto' => $a['texto'],
        ];
    }

    // A ordem é a de $ids (a ordem do professor, ou a do sorteio),
    // não a ordem que o banco de dados devolveu.
    $lista = [];
    foreach ($ids as $qid) {
        if (!isset($enunciados[$qid])) {
            continue;   // pergunta apagada no meio do caminho
        }
        $alts = $porQuestao[$qid] ?? [];
        if ($embaralharAlternativas) {
            $alts = Banco::embaralhar($alts);
        }
        $lista[] = [
            'id'           => (int)$qid,
            'enunciado'    => $enunciados[$qid],
            'alternativas' => $alts,
        ];
    }

    return $lista;
}


// ============================================================
// QUANTAS VEZES ESTE ALUNO JÁ FEZ, E AINDA PODE FAZER?
//
// ⚠️ REGRA DA ESCOLA DESDE 27/08/2026: o aluno faz o exercício
// no máximo DUAS VEZES. Antes era à vontade.
//
// 🔑 SÓ CONTA TENTATIVA ENVIADA (enviada_em IS NOT NULL). A prova
// que ele tem aberta neste momento não conta — senão abrir o
// exercício e fechar sem responder queimaria uma chance, e ele
// perderia uma tentativa sem ter respondido nada.
//
// O 'tentativas_max' vem do próprio exercício, e o valor 0
// continua querendo dizer "à vontade" — é o que os exercícios
// antigos guardam. A migração de 27/08 troca esses 0 por 2.
// ============================================================
function aluno_limite_de_tentativas(array $ex, array $ctx): array
{
    $stmt = Database::conn()->prepare(
        'SELECT COUNT(*) FROM tentativas
          WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ? AND enviada_em IS NOT NULL'
    );
    $stmt->execute([(int)$ex['id'], $ctx['unidadeId'], $ctx['matricula']]);

    $usadas = (int)$stmt->fetchColumn();
    $maximo = (int)($ex['tentativas_max'] ?? 0);

    return [
        'usadas' => $usadas,
        'maximo' => $maximo,
        // 0 = sem limite (como era antes da regra de 27/08/2026).
        'pode'   => $maximo <= 0 || $usadas < $maximo,
    ];
}


// ------------------------------------------------------------
// A recusa, escrita num lugar só porque DUAS rotas precisam dela
// (abrir e responder) e as duas têm que dizer a mesma coisa.
// ------------------------------------------------------------
function aluno_barrar_se_acabou(array $limite): void
{
    if ($limite['pode']) {
        return;
    }

    // 409 e não 403: não é falta de permissão, é uma condição que
    // ele mesmo criou respondendo. A mensagem conta o número, pra
    // ele não achar que é erro do sistema.
    Http::error(
        'Você já respondeu este exercício ' . $limite['maximo'] . ' vezes, que é o limite. '
        . 'A sua melhor nota continua valendo.',
        409
    );
}


// ------------------------------------------------------------
// GET /aluno/exercicios/{id} — abre o quiz para responder.
// ------------------------------------------------------------
function aluno_abrir_exercicio(int $id): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'exercicio', $id);
    $ex  = aluno_exercicio_permitido($id, $ctx);

    // 🔒 A TRAVA VEM ANTES DE MONTAR AS PERGUNTAS, e isso importa:
    // a linha de baixo, com 'true', ABRE uma tentativa nova no
    // banco quando o exercício é sorteado. Se a conferência viesse
    // depois, quem já estourou o limite deixaria uma prova aberta
    // e sem dono toda vez que tentasse entrar.
    $limite = aluno_limite_de_tentativas($ex, $ctx);
    aluno_barrar_se_acabou($limite);

    $pdo = Database::conn();

    [$ids] = aluno_questoes_da_vez($ex, $ctx, true);

    if (!$ids && (int)($ex['sorteio_qtd'] ?? 0) > 0) {
        Http::error(
            'Este exercício sorteia perguntas do banco do módulo, e o banco ainda está vazio. '
            . 'Avise a coordenação.',
            409
        );
    }

    $lista = aluno_montar_questoes($ids, (int)($ex['embaralhar_alternativas'] ?? 1) === 1);

    // A melhor nota dele até aqui (o número de vezes já veio do
    // $limite, calculado lá em cima).
    $stmt = $pdo->prepare(
        'SELECT MAX(nota) AS melhor
           FROM tentativas
          WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ? AND enviada_em IS NOT NULL'
    );
    $stmt->execute([$id, $ctx['unidadeId'], $ctx['matricula']]);
    $melhor = $stmt->fetchColumn();

    Http::json([
        'id'          => (int)$ex['id'],
        'titulo'      => $ex['titulo'],
        'enunciado'   => $ex['enunciado'],
        'nota_maxima' => (float)$ex['nota_maxima'],
        'modulo'      => ['id' => (int)$ex['mod_id'], 'titulo' => $ex['modulo_titulo']],
        'questoes'    => $lista,
        // Pra tela poder avisar "as perguntas mudam a cada vez" —
        // senão o aluno acha que o sistema perdeu as respostas dele.
        'sorteado'    => (int)($ex['sorteio_qtd'] ?? 0) > 0,
        // 📌 25/11/2026 — é a prova do minicurso? A tela avisa a nota
        // mínima ANTES de ele responder (null = exercício comum).
        'prova'       => !empty($ex['prova'])
            ? ['nota_minima' => Certificados::NOTA_MINIMA, 'modulo_id' => (int)$ex['mod_id']]
            : null,
        'meu_historico' => [
            'tentativas'  => $limite['usadas'],
            'melhor_nota' => $melhor !== null && $melhor !== false ? (float)$melhor : null,
            // ⚠️ Regra da escola desde 27/08/2026: no máximo 2 vezes.
            // A tela usa isto pra avisar "esta é a sua última" ANTES
            // de ele responder — descobrir depois seria cruel.
            'maximo'      => $limite['maximo'],
            // Quantas ainda sobram CONTANDO esta que ele está
            // abrindo agora. Se está abrindo, é porque pode.
            'restantes'   => $limite['maximo'] > 0
                ? max(0, $limite['maximo'] - $limite['usadas'])
                : null,
        ],
    ]);
}


// ------------------------------------------------------------
// POST /aluno/exercicios/{id}/responder — ENVIA E CORRIGE.
//
// Corpo: { "respostas": { "<id da questão>": <id da alternativa> } }
//
// A correção é feita AQUI, no servidor, comparando com o banco.
// Nunca no navegador: se a conta fosse feita lá, bastaria mandar
// "tirei 10" que o sistema acreditaria.
// ------------------------------------------------------------
function aluno_responder_exercicio(int $id): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'exercicio', $id);
    $ex  = aluno_exercicio_permitido($id, $ctx);
    $b   = Http::body();

    $marcadas = $b['respostas'] ?? null;
    if (!is_array($marcadas)) {
        Http::error('Envie as respostas.', 400);
    }

    // 🔒 A TRAVA DE VERDADE DO LIMITE DE TENTATIVAS ESTÁ AQUI.
    //
    // A de abrir o exercício é conforto: ela evita que o aluno
    // responda uma prova inteira pra só no fim descobrir que não
    // valia. Mas quem realmente impede é esta linha, porque é este
    // pedido que grava a nota — e quem souber o endereço chama
    // direto, sem passar pela tela.
    aluno_barrar_se_acabou(aluno_limite_de_tentativas($ex, $ctx));

    $pdo = Database::conn();

    // Quais perguntas cobrar. Em exercício sorteado são as que
    // ESTE aluno recebeu (guardadas quando ele abriu); em lista
    // fixa são as do exercício, como sempre foi.
    [$ids, $tentativaAberta] = aluno_questoes_da_vez($ex, $ctx, false);

    if (!$ids) {
        if ((int)($ex['sorteio_qtd'] ?? 0) > 0) {
            // Passou das horas de prova aberta, ou ele mandou o
            // envio sem ter aberto. Mandar refazer é o certo: se a
            // gente sorteasse agora, ele seria corrigido por
            // perguntas que nunca viu e tiraria zero sem entender.
            Http::error(
                'Esta prova expirou. Abra o exercício de novo para receber as perguntas.',
                409
            );
        }
        Http::error('Este exercício ainda não tem perguntas.', 409);
    }

    // As perguntas com o gabarito — agora pode, estamos corrigindo.
    $vaga = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT q.id AS questao_id, q.enunciado, q.peso,
                a.id AS alternativa_id, a.texto, a.correta
           FROM questoes q
           JOIN alternativas a ON a.questao_id = q.id
          WHERE q.id IN ({$vaga})
          ORDER BY q.ordem, q.id, a.ordem, a.id"
    );
    $stmt->execute($ids);
    $linhas = $stmt->fetchAll();

    if (!$linhas) {
        Http::error('Este exercício ainda não tem perguntas.', 409);
    }

    // Reorganiza por questão.
    $questoes = [];
    foreach ($linhas as $l) {
        $qid = (int)$l['questao_id'];
        if (!isset($questoes[$qid])) {
            $questoes[$qid] = [
                'enunciado'    => $l['enunciado'],
                'peso'         => (float)$l['peso'],
                'correta_id'   => null,
                'correta_texto'=> null,
                'validas'      => [],
            ];
        }
        $aid = (int)$l['alternativa_id'];
        $questoes[$qid]['validas'][$aid] = $l['texto'];
        if ((int)$l['correta'] === 1) {
            $questoes[$qid]['correta_id']    = $aid;
            $questoes[$qid]['correta_texto'] = $l['texto'];
        }
    }

    // --- Corrige ---
    $pesoTotal  = 0.0;
    $pesoAcerto = 0.0;
    $detalhe    = [];
    $guardar    = [];

    // Na ordem em que ELE viu na tela (a do sorteio, ou a do
    // professor), não na ordem que o banco de dados devolveu —
    // senão a devolutiva sai fora de ordem e ele não reconhece
    // qual pergunta é qual.
    foreach ($ids as $qid) {
        if (!isset($questoes[$qid])) {
            continue;
        }
        $q = $questoes[$qid];
        $pesoTotal += $q['peso'];

        // O que ele marcou nesta pergunta (pode não ter marcado).
        $marcada = isset($marcadas[$qid]) ? (int)$marcadas[$qid] : 0;

        // 🔒 A alternativa marcada tem que ser DESTA pergunta. Sem
        // esta checagem, dava pra mandar o id de uma alternativa
        // de outra questão (ou inventado) e bagunçar a correção.
        if ($marcada > 0 && !isset($q['validas'][$marcada])) {
            $marcada = 0;
        }

        $acertou = $marcada > 0 && $marcada === $q['correta_id'];
        if ($acertou) {
            $pesoAcerto += $q['peso'];
        }

        if ($marcada > 0) {
            $guardar[] = [$qid, $marcada];
        }

        // A devolutiva que a escola pediu: mostra onde errou E
        // qual era a certa, porque ele pode refazer e aprender.
        $detalhe[] = [
            'questao_id'         => $qid,
            'enunciado'          => $q['enunciado'],
            'acertou'            => $acertou,
            'marcada_id'         => $marcada > 0 ? $marcada : null,
            'marcada_texto'      => $marcada > 0 ? $q['validas'][$marcada] : null,
            'correta_id'         => $q['correta_id'],
            'correta_texto'      => $q['correta_texto'],
        ];
    }

    $notaMaxima = (float)$ex['nota_maxima'];
    $nota = $pesoTotal > 0 ? round($pesoAcerto / $pesoTotal * $notaMaxima, 2) : 0.0;

    // --- Guarda a tentativa ---
    // O nome vem do crachá (ver o comentário da tabela no schema:
    // é o que faz a lista da turma mostrar gente em vez de número
    // de matrícula).
    $p    = Auth::payload();
    $nome = mb_substr((string)($p['user']['nome'] ?? ''), 0, 120);

    $pdo->beginTransaction();
    try {
        if ($tentativaAberta > 0) {
            // SORTEADO: a linha já nasceu quando ele abriu (é ela
            // que guarda quais perguntas caíram). Aqui só fechamos.
            $stmt = $pdo->prepare('SELECT numero FROM tentativas WHERE id = ?');
            $stmt->execute([$tentativaAberta]);
            $numero = (int)$stmt->fetchColumn();

            $pdo->prepare(
                'UPDATE tentativas
                    SET enviada_em = NOW(), nota = ?, aluno_nome = COALESCE(aluno_nome, ?)
                  WHERE id = ? AND enviada_em IS NULL'
            )->execute([$nota, $nome !== '' ? $nome : null, $tentativaAberta]);

            $tentativaId = $tentativaAberta;

            // Se ele apertar "enviar" duas vezes, a 2ª não encontra
            // mais a linha aberta e as respostas seriam duplicadas.
            $pdo->prepare('DELETE FROM respostas WHERE tentativa_id = ?')->execute([$tentativaId]);
        } else {
            // LISTA FIXA: exatamente como sempre foi.
            $stmt = $pdo->prepare(
                'SELECT COALESCE(MAX(numero), 0) + 1 FROM tentativas
                  WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ?'
            );
            $stmt->execute([$id, $ctx['unidadeId'], $ctx['matricula']]);
            $numero = (int)$stmt->fetchColumn();

            $pdo->prepare(
                'INSERT INTO tentativas
                        (exercicio_id, unidade_id, matricula, aluno_nome, numero, enviada_em, nota)
                 VALUES (?, ?, ?, ?, ?, NOW(), ?)'
            )->execute([$id, $ctx['unidadeId'], $ctx['matricula'], $nome !== '' ? $nome : null, $numero, $nota]);

            $tentativaId = (int)$pdo->lastInsertId();
        }

        $ins = $pdo->prepare(
            'INSERT INTO respostas (tentativa_id, questao_id, alternativa_id) VALUES (?, ?, ?)'
        );
        foreach ($guardar as [$qid, $aid]) {
            $ins->execute([$tentativaId, $qid, $aid]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $acertos = count(array_filter($detalhe, fn($d) => $d['acertou']));

    // ⚠️ Recalculado DEPOIS de gravar, e contando as tentativas
    // enviadas — não usando o $numero desta aqui.
    //
    // 🔑 Por que não usar o $numero: ele é a POSIÇÃO desta
    // tentativa, e posição e quantidade podem se separar (uma prova
    // aberta e abandonada ocupa um número). Contar o que está
    // gravado é a única forma de a tela dizer a mesma coisa que a
    // trava do servidor — e tela dizendo uma coisa e servidor
    // fazendo outra é o pior tipo de bug pro aluno.
    $limite = aluno_limite_de_tentativas($ex, $ctx);

    // 📌 25/11/2026 — PROVA DO MINICURSO: o resultado já diz se
    // aprovou (e o certificado está liberado) ou se reprovou de vez.
    // A conta é a do lib/Certificados.php, com a MELHOR nota — a
    // mesma que vale no resto do sistema.
    $resultadoDaProva = null;
    if (!empty($ex['prova'])) {
        foreach (Trilha::montar($ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']) as $m) {
            if ($m['id'] === (int)$ex['mod_id']) {
                $resultadoDaProva = Certificados::situacao($m, $ctx['unidadeId'], $ctx['matricula']);
                if ($resultadoDaProva !== null) {
                    $resultadoDaProva['modulo_id']   = (int)$ex['mod_id'];
                    $resultadoDaProva['nota_desta']  = Certificados::notaEm10($nota, $notaMaxima);
                }
                break;
            }
        }

        // 🔒 Enquanto ele ainda vai REFAZER a prova, o gabarito não
        // sai: com ele na mão, a 2ª tentativa vira cola. Ele vê onde
        // acertou e onde errou; a resposta certa aparece quando a
        // prova termina (aprovado, ou as 2 tentativas usadas). Tirado
        // AQUI, e não na tela, porque o F12 lê a resposta do servidor.
        if ($resultadoDaProva !== null && $resultadoDaProva['estado'] === 'disponivel') {
            foreach ($detalhe as &$d) {
                $d['correta_id']    = null;
                $d['correta_texto'] = null;
            }
            unset($d);
        }
    }

    Http::json([
        'prova'        => $resultadoDaProva,
        'nota'         => $nota,
        'nota_maxima'  => $notaMaxima,
        'acertos'      => $acertos,
        'total'        => count($detalhe),
        'tentativa'    => $numero,
        // Regra da escola desde 27/08/2026: no máximo 2 vezes.
        'pode_refazer'      => $limite['pode'],
        'tentativas_usadas' => $limite['usadas'],
        'tentativas_max'    => $limite['maximo'],
        'questoes'          => $detalhe,
    ]);
}


// ------------------------------------------------------------
// Todas as aulas ativas deste módulo já foram assistidas?
// ------------------------------------------------------------
function aluno_modulo_concluido(int $moduloId, array $ctx): bool
{
    // 📌 01/09/2026 — ESTA FUNÇÃO TINHA A PRÓPRIA CÓPIA DA REGRA
    // (um COUNT de aulas assistidas). Isso funcionou enquanto
    // "concluir" era só assistir. No dia em que o exercício entrou
    // na conta, a cópia passaria a discordar da Trilha — e o aluno
    // veria a comemoração "Módulo concluído!" com o módulo seguinte
    // ainda trancado. Agora a resposta vem de um lugar só.
    return Trilha::moduloConcluido(
        $moduloId, $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']
    );
}


// ------------------------------------------------------------
// GET /aluno/exercicios — TODOS os exercícios do curso do aluno.
//
// Serve as DUAS abas de baixo, com uma ida só ao servidor:
//   • "Exercícios" → o que ele tem pra fazer (com cadeado no que
//     ainda não abriu);
//   • "Notas"      → como ele foi no que já respondeu.
//
// Por que uma rota só pras duas? Porque é a MESMA lista: muda só
// o que a tela destaca. Duas rotas quase iguais viram duas contas
// de nota diferentes no dia em que uma for alterada e a outra não.
//
// 🔒 O gabarito NÃO sai daqui — nem pergunta, nem alternativa.
// Isto é um índice: título, quantas perguntas, se está liberado e
// a nota que ELE tirou. A pergunta só aparece na rota de abrir o
// exercício, e mesmo lá sem a resposta certa.
// ------------------------------------------------------------
function aluno_exercicios(): void
{
    $ctx = aluno_contexto();

    if ($ctx['cursoId'] <= 0) {
        Http::json(['exercicios' => [], 'resumo' => aluno_resumo_vazio()]);
    }

    // A trilha diz quais módulos estão liberados — a MESMA regra
    // da tela de aulas, sem recalcular nada por fora (duas contas
    // do mesmo cadeado seria pedir pra elas discordarem um dia).
    // 📌 08/12/2026 — os exercícios de TODOS os cursos do aluno.
    $trilha = aluno_trilha_de_todos($ctx);

    $liberadoPorModulo = [];
    $motivoPorModulo   = [];

    // ⚠️ E o cadeado DA AULA, que desde 01/09/2026 é mais apertado
    // que o do módulo: a aula pode estar trancada pelo exercício da
    // aula de cima dentro de um módulo aberto. Sem esta parte, a aba
    // "Exercícios" ofereceria um exercício que o servidor recusa na
    // hora do clique — e o aluno levaria um erro seco no lugar de
    // uma explicação.
    $liberadaPorAula = [];
    $motivoPorAula   = [];

    // ------------------------------------------------------------
    // 📌 03/09/2026 — DE QUAL AULA É CADA EXERCÍCIO.
    //
    // Pedido da direção: "o exercício abaixo de cada aula, para saber
    // de qual exercício é". Esta aba agrupava só por módulo, e o
    // aluno com três exercícios no mesmo módulo não tinha como saber
    // qual era de qual aula.
    //
    // 🔑 O NOME E A ORDEM SAEM DA TRILHA, não de um JOIN novo. É a
    // trilha que já sabe pôr as disciplinas na ordem e as aulas
    // soltas no fim. Se esta rota ordenasse por a.ordem por conta
    // própria, as duas abas discordariam sobre qual exercício vem
    // antes — e a que estivesse errada seria justamente esta, que é
    // a lista do que ele tem pra fazer.
    // ------------------------------------------------------------
    $aulaDoExercicio = [];   // aula_id => o que a tela mostra
    $posicaoDaAula   = [];   // aula_id  => lugar na trilha
    $posicaoDoModulo = [];   // modulo_id => lugar na trilha
    $posicao         = 0;

    // 📌 25/11/2026 — a prova do minicurso tem cadeado próprio
    // (todas as aulas assistidas). modulo_id => liberada?
    $provaLiberada = [];

    foreach ($trilha as $m) {
        $liberadoPorModulo[(int)$m['id']] = (bool)$m['liberado'];
        $motivoPorModulo[(int)$m['id']]   = $m['motivo'] ?? null;
        if (!empty($m['prova'])) {
            $provaLiberada[(int)$m['id']] = !empty($m['prova']['liberada']);
        }
        $posicaoDoModulo[(int)$m['id']]   = count($posicaoDoModulo);

        // A gaveta de cada aula. Lista vazia é o normal do conteúdo
        // antigo (módulo sem disciplina) — e aí fica null, que é o
        // sinal pra tela não escrever nada no lugar.
        $disciplinaDaAula = [];
        foreach ($m['disciplinas'] ?? [] as $d) {
            foreach ($d['aulas'] ?? [] as $a) {
                $disciplinaDaAula[(int)$a['id']] = $d['titulo'];
            }
        }

        foreach ($m['aulas'] as $a) {
            $aulaId = (int)$a['id'];

            $liberadaPorAula[$aulaId] = (bool)$a['liberada'];
            $motivoPorAula[$aulaId]   = $a['motivo'] ?? null;

            $posicaoDaAula[$aulaId]   = $posicao++;
            $aulaDoExercicio[$aulaId] = [
                'id'         => $aulaId,
                'titulo'     => $a['titulo'],
                'disciplina' => $disciplinaDaAula[$aulaId] ?? null,
            ];
        }
    }

    if (!$liberadoPorModulo) {
        Http::json(['exercicios' => [], 'resumo' => aluno_resumo_vazio()]);
    }

    $vaga = implode(',', array_fill(0, count($liberadoPorModulo), '?'));
    $ids  = array_keys($liberadoPorModulo);

    $stmt = Database::conn()->prepare(
        "SELECT e.id, e.titulo, e.enunciado, e.nota_maxima, e.modulo_id, e.aula_id,
                m.numero AS modulo_numero, m.titulo AS modulo_titulo,
                /* Quantas perguntas o aluno vai encontrar. Em
                   exercicio sorteado e o tamanho da PROVA, nao o do
                   banco: anunciar 40 perguntas e cair 10 assustaria
                   ele a toa. */
                (CASE WHEN e.sorteio_qtd > 0 THEN e.sorteio_qtd
                      ELSE (SELECT COUNT(*) FROM questoes q
                             WHERE q.exercicio_id = e.id AND q.ativo = 1) END) AS total_questoes,
                e.sorteio_qtd,
                (SELECT MAX(t.nota) FROM tentativas t
                  WHERE t.exercicio_id = e.id AND t.unidade_id = ? AND t.matricula = ?
                    AND t.enviada_em IS NOT NULL) AS minha_melhor_nota,
                (SELECT COUNT(*) FROM tentativas t
                  WHERE t.exercicio_id = e.id AND t.unidade_id = ? AND t.matricula = ?
                    AND t.enviada_em IS NOT NULL) AS minhas_tentativas,
                /* Quantas vezes ele pode fazer este exercicio.
                   Regra da escola desde 27/08/2026: 2. O valor 0
                   ainda significa sem limite (exercicio antigo que
                   a migracao nao alcancou). */
                e.tentativas_max, e.prova, m.minicurso
           FROM exercicios e
           JOIN modulos m ON m.id = e.modulo_id
          WHERE e.modulo_id IN ({$vaga}) AND e.ativo = 1
          ORDER BY m.ordem, m.id, e.id"
    );
    $stmt->execute(array_merge(
        [$ctx['unidadeId'], $ctx['matricula'], $ctx['unidadeId'], $ctx['matricula']],
        $ids
    ));

    $exercicios = [];
    $respondidos = 0;
    $somaNotas   = 0.0;
    $pendentes   = 0;

    // ------------------------------------------------------------
    // A ORDEM DA TELA: módulo, depois a aula a que o exercício
    // pertence, e a revisão do módulo (a que não é de aula nenhuma)
    // no FIM de cada módulo — é onde ela existe no curso: o aluno
    // assiste tudo e só então revisa o conjunto.
    //
    // ⚠️ O ORDER BY do SQL não dá conta disto: ele ordena por
    // m.ordem e e.id, e o id do exercício não tem relação nenhuma
    // com a ordem das aulas (basta o professor criar o exercício da
    // aula 5 antes do da aula 2).
    // ------------------------------------------------------------
    $linhas = $stmt->fetchAll();

    usort($linhas, function (array $x, array $y) use ($posicaoDoModulo, $posicaoDaAula) {
        $mx = $posicaoDoModulo[(int)$x['modulo_id']] ?? PHP_INT_MAX;
        $my = $posicaoDoModulo[(int)$y['modulo_id']] ?? PHP_INT_MAX;
        if ($mx !== $my) {
            return $mx <=> $my;
        }

        // Sem aula = revisão do módulo: vai pro fim (PHP_INT_MAX).
        $ax = $x['aula_id'] !== null ? ($posicaoDaAula[(int)$x['aula_id']] ?? PHP_INT_MAX) : PHP_INT_MAX;
        $ay = $y['aula_id'] !== null ? ($posicaoDaAula[(int)$y['aula_id']] ?? PHP_INT_MAX) : PHP_INT_MAX;
        if ($ax !== $ay) {
            return $ax <=> $ay;
        }

        // Dois exercícios na MESMA aula continuam na ordem de sempre.
        return (int)$x['id'] <=> (int)$y['id'];
    });

    foreach ($linhas as $e) {
        $moduloId = (int)$e['modulo_id'];
        $aulaDoEx = $e['aula_id'] !== null ? (int)$e['aula_id'] : 0;

        $liberado = $liberadoPorModulo[$moduloId] ?? false;
        $motivo   = $liberado ? null : ($motivoPorModulo[$moduloId] ?? null);

        // Exercício preso a uma aula segue o cadeado DELA. O
        // exercício solto do módulo continua seguindo só o módulo:
        // ele é a revisão do conjunto, não é de aula nenhuma.
        if ($liberado && $aulaDoEx > 0) {
            $liberado = $liberadaPorAula[$aulaDoEx] ?? false;
            $motivo   = $liberado
                ? null
                : ($motivoPorAula[$aulaDoEx] ?? 'Esta aula ainda não abriu.');
        }

        // 📌 25/11/2026 — a prova do minicurso: só com todas as aulas
        // assistidas (a mesma conta da trilha e da rota de abrir).
        $ehProva = !empty($e['prova']) && !empty($e['minicurso']);
        if ($liberado && $ehProva && empty($provaLiberada[$moduloId])) {
            $liberado = false;
            $motivo   = 'Assista todas as aulas do minicurso para liberar a prova.';
        }

        $nota     = $e['minha_melhor_nota'] !== null ? (float)$e['minha_melhor_nota'] : null;

        if ($nota !== null) {
            $respondidos++;
            $somaNotas += $nota;
        } elseif ($liberado) {
            // Só conta como "pra fazer" o que ele JÁ PODE fazer.
            // Cobrar exercício de módulo trancado seria cobrar
            // uma coisa que ele nem consegue abrir.
            $pendentes++;
        }

        $exercicios[] = [
            'id'                => (int)$e['id'],
            'titulo'            => $e['titulo'],
            'enunciado'         => $e['enunciado'],
            'nota_maxima'       => (float)$e['nota_maxima'],
            'total_questoes'    => (int)$e['total_questoes'],
            'sorteado'          => (int)$e['sorteio_qtd'] > 0,
            // 📌 25/11/2026 — a prova do minicurso (vale certificado).
            'prova'             => $ehProva,
            'modulo'            => [
                'id'     => $moduloId,
                'numero' => (int)$e['modulo_numero'],
                'titulo' => $e['modulo_titulo'],
            ],
            'aula_id'           => $aulaDoEx > 0 ? $aulaDoEx : null,
            // A aula por extenso, pra tela poder agrupar por ela.
            // 🔑 Vai SEM número de propósito: na trilha a aula é
            // numerada dentro da disciplina dela, então existem duas
            // "Aula 1" no mesmo módulo. Um número aqui brigaria com o
            // que ele vê na aba Aulas. Null = revisão do módulo.
            'aula'              => $aulaDoEx > 0 ? ($aulaDoExercicio[$aulaDoEx] ?? null) : null,
            'liberado'          => $liberado,
            'motivo'            => $motivo,
            'minha_melhor_nota' => $nota,
            'minhas_tentativas' => (int)$e['minhas_tentativas'],
            // O limite, e se ele ainda pode. A tela usa os dois pra
            // trocar o botão "Refazer" por um aviso — em vez de
            // deixar ele clicar e levar um erro na cara.
            'tentativas_max'    => (int)$e['tentativas_max'],
            'pode_refazer'      => (int)$e['tentativas_max'] <= 0
                || (int)$e['minhas_tentativas'] < (int)$e['tentativas_max'],
        ];
    }

    Http::json([
        'exercicios' => $exercicios,
        'resumo'     => [
            'total'       => count($exercicios),
            'respondidos' => $respondidos,
            'pendentes'   => $pendentes,
            // A média só existe depois da primeira nota. Zero aqui
            // seria mentira: "média 0" é bem diferente de "ainda
            // não respondi nada".
            'media'       => $respondidos > 0 ? round($somaNotas / $respondidos, 1) : null,
        ],
    ]);
}

function aluno_resumo_vazio(): array
{
    return ['total' => 0, 'respondidos' => 0, 'pendentes' => 0, 'media' => null];
}
