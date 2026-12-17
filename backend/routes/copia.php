<?php
// ============================================================
// copia.php — COPIAR UM MÓDULO INTEIRO PARA OUTRA UNIDADE.
//
// O pedido veio de um funcionário (29/08/2026): "são muitas aulas
// e elas se repetem em todas as unidades". Sem isto, quem cadastra
// digita o mesmo módulo TRÊS vezes — três vezes o link de cada
// vídeo, três vezes cada pergunta do banco.
//
// ------------------------------------------------------------
// 🔑 O QUE VAI JUNTO (decidido por ela em 31/08/2026)
//
//   ✓ o módulo            título, número, descrição, ativo
//   ✓ as disciplinas      com a ORDEM — é ela que faz o cadeado
//   ✓ as aulas            vídeo, duração, ordem, dentro da disciplina certa
//   ✓ o material de apoio links e PDFs (o PDF vira arquivo NOVO)
//   ✓ os exercícios       sorteio, tentativas, nota, prazo
//   ✓ o banco de questões perguntas, alternativas e gabarito
//
// 🚫 O QUE NUNCA VAI, e isto é regra e não esquecimento:
//
//   ✗ notas, tentativas e respostas    são do ALUNO, não do professor
//   ✗ progresso ("já assisti")         idem
//   ✗ trabalhos enviados               idem
//   ✗ liberações manuais de módulo     valem para a turma de lá
//
// Copiar nota de aluno para outra unidade inventaria histórico de
// gente que nunca assistiu a aula nenhuma.
//
// ------------------------------------------------------------
// 🔒 AS TRÊS REGRAS DA CÓPIA (as mesmas já aprovadas na cópia de
//    apostilas do Minhas Apostilas — reaproveitadas de propósito,
//    para os dois sistemas se comportarem igual):
//
// 1. QUALQUER ADMIN PODE COPIAR. Quem pediu foi um funcionário; se
//    fosse privilégio de super-admin, ele continuaria digitando
//    três vezes. É seguro porque copiar SÓ CRIA: nunca altera nem
//    apaga nada do que já existe na unidade de destino.
//
// 2. QUEM ESCOLHE O CURSO DE DESTINO É A PESSOA, com o curso de
//    mesmo nome já sugerido. O número do curso no Sponte só
//    coincide entre unidades em 24 de 103 casos (dado real, medido
//    em 29/08/2026): casar automático erraria EM SILÊNCIO e o
//    primeiro a descobrir seria o aluno.
//
// 3. É CÓPIA DE VERDADE, não compartilhamento. Depois de copiado,
//    mexer em Candeias não mexe em Vitória. Palavras dela:
//    "as 3 unidades continuam independentes".
// ============================================================


// ------------------------------------------------------------
// Tira acento e maiúscula para comparar nomes de curso.
// "Enfermagem" e "ENFERMAGEM " têm que ser o mesmo nome.
// (Gêmea da ap_normaliza() do Minhas Apostilas, de propósito.)
// ------------------------------------------------------------
function cp_normaliza(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $de   = ['á','à','â','ã','ä','é','ê','ë','í','ï','ó','ô','õ','ö','ú','ü','ç'];
    $para = ['a','a','a','a','a','e','e','e','i','i','o','o','o','o','u','u','c'];
    $s = str_replace($de, $para, $s);
    return preg_replace('/\s+/', ' ', $s);
}


// ------------------------------------------------------------
// cp_resumo — O QUE TEM DENTRO DESTE MÓDULO.
//
// A tela mostra estes números ANTES de copiar ("3 disciplinas,
// 14 aulas, 40 perguntas"), para a pessoa saber o tamanho do que
// está mandando. Depois da cópia, mostra os mesmos números como
// recibo do que foi criado.
// ------------------------------------------------------------
function cp_resumo(PDO $pdo, int $moduloId): array
{
    $conta = function (string $sql, array $args) use ($pdo): int {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        return (int)$st->fetchColumn();
    };

    return [
        'disciplinas' => $conta(
            'SELECT COUNT(*) FROM disciplinas WHERE modulo_id = ?',
            [$moduloId]
        ),
        'aulas' => $conta(
            'SELECT COUNT(*) FROM aulas WHERE modulo_id = ?',
            [$moduloId]
        ),
        'materiais' => $conta(
            'SELECT COUNT(*) FROM aula_materiais mat
               JOIN aulas a ON a.id = mat.aula_id
              WHERE a.modulo_id = ?',
            [$moduloId]
        ),
        'exercicios' => $conta(
            'SELECT COUNT(*) FROM exercicios WHERE modulo_id = ?',
            [$moduloId]
        ),
        // As perguntas dos dois donos possíveis, somadas: as que
        // pertencem a um exercício de lista fixa e as que estão no
        // banco do módulo. Só as ATIVAS — ver o comentário sobre
        // pergunta aposentada lá embaixo, na cópia das questões.
        'questoes' => $conta(
            'SELECT COUNT(*) FROM questoes q
              WHERE q.ativo = 1
                AND (q.modulo_id = ?
                     OR q.exercicio_id IN (SELECT id FROM exercicios WHERE modulo_id = ?))',
            [$moduloId, $moduloId]
        ),
    ];
}


// ------------------------------------------------------------
// GET /modulos/{id}/destinos — PARA ONDE DÁ PRA COPIAR.
//
// Devolve as OUTRAS unidades, os cursos de cada uma, o curso de
// mesmo nome já sugerido e o aviso de "já existe um módulo com
// este título aí". O aviso vem ANTES para a pessoa não clicar e
// levar um "pulei" na cara depois.
// ------------------------------------------------------------
function modulos_destinos(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    // O nome do curso de ORIGEM é o que guia a sugestão.
    $nomeOrigem = (string)$modulo['curso_nome'];
    $alvo       = cp_normaliza($nomeOrigem);

    $unidades = $pdo->prepare(
        'SELECT id, nome FROM unidades WHERE id <> ? AND ativo = 1 ORDER BY nome'
    );
    $unidades->execute([$unidade['id']]);

    $saida = [];
    foreach ($unidades->fetchAll() as $un) {
        $cursos = $pdo->prepare(
            'SELECT id, nome FROM cursos WHERE unidade_id = ? AND ativo = 1 ORDER BY nome'
        );
        $cursos->execute([(int)$un['id']]);
        $lista = $cursos->fetchAll();

        $sugerido = null;
        foreach ($lista as $c) {
            if (cp_normaliza($c['nome']) === $alvo) {
                $sugerido = (int)$c['id'];
                break;
            }
        }

        // Já existe um módulo com este título nesse curso?
        $jaTem = null;
        if ($sugerido !== null) {
            $jaTem = cp_moduloExistente($pdo, $sugerido, (string)$modulo['titulo']);
        }

        $saida[] = [
            'unidadeId'     => (int)$un['id'],
            'unidade'       => $un['nome'],
            'cursoSugerido' => $sugerido,
            'jaExiste'      => $jaTem,
            'cursos'        => array_map(
                fn(array $c) => ['id' => (int)$c['id'], 'nome' => $c['nome']],
                $lista
            ),
        ];
    }

    Http::json([
        'modulo' => [
            'id'     => (int)$modulo['id'],
            'numero' => (int)$modulo['numero'],
            'titulo' => $modulo['titulo'],
        ],
        'cursoNome' => $nomeOrigem,
        'resumo'    => cp_resumo($pdo, (int)$modulo['id']),
        'destinos'  => $saida,
    ]);
}


// ------------------------------------------------------------
// Existe módulo com este título neste curso? Devolve o id ou null.
// Compara SEM acento e SEM maiúscula: "Módulo 1 - Rotina" e
// "MODULO 1 - ROTINA" são o mesmo módulo para efeito de repetição.
// ------------------------------------------------------------
function cp_moduloExistente(PDO $pdo, int $cursoId, string $titulo): ?int
{
    $st = $pdo->prepare('SELECT id, titulo FROM modulos WHERE curso_id = ?');
    $st->execute([$cursoId]);

    $alvo = cp_normaliza($titulo);
    foreach ($st->fetchAll() as $m) {
        if (cp_normaliza((string)$m['titulo']) === $alvo) {
            return (int)$m['id'];
        }
    }
    return null;
}


// ------------------------------------------------------------
// POST /modulos/{id}/copiar — FAZ A CÓPIA.
//
// Corpo: { "destinos": [ { "unidadeId": 2, "cursoId": 77 } ] }
//
// Cada destino é resolvido SOZINHO, com sua própria transação:
// se Gravatá falhar, Candeias — que já deu certo — continua de pé.
// O contrário (uma transação só para os três) desfaria trabalho
// bom por causa de um problema que não tem nada a ver com ele.
// ------------------------------------------------------------
function modulos_copiar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $destinos = $b['destinos'] ?? null;
    if (!is_array($destinos) || !$destinos) {
        Http::error('Escolha ao menos uma unidade de destino.', 400);
    }

    $pdo    = Database::conn();
    $autor  = (int)($payload['adminId'] ?? 0) ?: null;
    $result = [];

    foreach ($destinos as $d) {
        $unidadeDestino = (int)($d['unidadeId'] ?? 0);
        $cursoDestino   = (int)($d['cursoId'] ?? 0);

        // --- As conferências que valem para qualquer destino ---

        // 🔒 Copiar para a própria unidade duplicaria o módulo na
        // casa da pessoa sem ela pedir. Não é o que "copiar para
        // outras unidades" quer dizer.
        if ($unidadeDestino === $unidade['id']) {
            $result[] = cp_pulado($unidadeDestino, null,
                'Essa é a unidade de origem — nada a copiar.');
            continue;
        }

        $st = $pdo->prepare('SELECT id, nome FROM unidades WHERE id = ? AND ativo = 1');
        $st->execute([$unidadeDestino]);
        $un = $st->fetch();
        if (!$un) {
            $result[] = cp_pulado($unidadeDestino, null, 'Unidade não encontrada.');
            continue;
        }

        // 🔒 O curso escolhido é MESMO daquela unidade? Sem esta
        // conferência, trocar o número na mão publicaria o módulo
        // dentro do curso de outra unidade qualquer.
        $st = $pdo->prepare('SELECT id, nome FROM cursos WHERE id = ? AND unidade_id = ?');
        $st->execute([$cursoDestino, $unidadeDestino]);
        $curso = $st->fetch();
        if (!$curso) {
            $result[] = cp_pulado($unidadeDestino, $un['nome'],
                'Escolha o curso de destino nessa unidade.');
            continue;
        }

        // --- Não cria repetido ---
        $repetido = cp_moduloExistente($pdo, $cursoDestino, (string)$modulo['titulo']);
        if ($repetido !== null) {
            $result[] = cp_pulado($unidadeDestino, $un['nome'],
                'Já existe um módulo com este título em ' . $curso['nome'] . '.');
            continue;
        }

        // --- A cópia de verdade ---
        // Os arquivos copiados para o disco ficam anotados aqui: se
        // a transação cair no meio, o banco volta sozinho mas o
        // arquivo NÃO — teria que ser apagado na mão. Por isso a
        // lista, usada no catch.
        $arquivosCriados = [];

        try {
            $pdo->beginTransaction();

            $novoModuloId = cp_copiarModulo(
                $pdo,
                $modulo,
                $cursoDestino,
                $autor,
                $arquivosCriados
            );

            $pdo->commit();

            $result[] = [
                'unidadeId' => $unidadeDestino,
                'unidade'   => $un['nome'],
                'curso'     => $curso['nome'],
                'criado'    => true,
                'moduloId'  => $novoModuloId,
                'resumo'    => cp_resumo($pdo, $novoModuloId),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Limpa o disco: sem isto, uma cópia que falhou deixaria
            // PDFs órfãos ocupando espaço para sempre, sem nenhuma
            // linha no banco apontando para eles.
            cp_apagarArquivos($arquivosCriados);

            error_log('[ETP-EAD] falha ao copiar modulo ' . $id
                . ' para unidade ' . $unidadeDestino . ': ' . $e->getMessage());

            $result[] = cp_pulado($unidadeDestino, $un['nome'],
                'Não consegui copiar para essa unidade. Nada foi criado lá.');
        }
    }

    // 207 seria o "certinho" para resultado misto, mas nem toda
    // hospedagem trata bem esse código. A tela lê o campo "criado"
    // de cada linha, que é o que importa.
    Http::json(['resultados' => $result]);
}


// ------------------------------------------------------------
// Uma linha de resultado para o destino que NÃO foi copiado.
// Pular não é erro: é resposta normal, com o motivo em português
// para aparecer na tela do jeito que está escrito aqui.
// ------------------------------------------------------------
function cp_pulado(int $unidadeId, ?string $nome, string $motivo): array
{
    return [
        'unidadeId' => $unidadeId,
        'unidade'   => $nome,
        'criado'    => false,
        'motivo'    => $motivo,
    ];
}


// ------------------------------------------------------------
// cp_copiarModulo — O TRABALHO EM SI.
//
// A ordem aqui não é estilo, é obrigação: cada tabela precisa do
// número novo da anterior. A disciplina precisa do módulo novo; a
// aula precisa da disciplina nova; a pergunta precisa do exercício
// novo. Por isso os "mapas" de-para (id velho → id novo).
//
// Devolve o id do módulo criado.
// ------------------------------------------------------------
function cp_copiarModulo(
    PDO $pdo,
    array $modulo,
    int $cursoDestino,
    ?int $autor,
    array &$arquivosCriados
): int {
    // ---------- 1. O MÓDULO ----------
    // O número ("Módulo 2") vem junto porque faz parte do nome que
    // o aluno lê. A ORDEM não: ela é a posição dentro daquele curso
    // de destino, que pode já ter outros módulos.
    $ordem = Conteudo::proximaOrdem('modulos', 'curso_id', $cursoDestino);

    // 📌 09/09/2026 — O PRAZO VEM JUNTO, e vai CRU: se o módulo de
    // origem estava no padrão da escola (NULL), a cópia também
    // fica, e não um número decidido aqui. Copiar módulo entre
    // unidades é copiar o mesmo curso — o calendário dele é parte
    // do conteúdo, tanto quanto as aulas.
    $pdo->prepare(
        'INSERT INTO modulos (curso_id, numero, titulo, descricao, ordem, dias_para_abrir, minicurso, carga_horaria, ativo)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $cursoDestino,
        (int)$modulo['numero'],
        $modulo['titulo'],
        $modulo['descricao'],
        $ordem,
        $modulo['dias_para_abrir'] !== null ? (int)$modulo['dias_para_abrir'] : null,
        // 📌 17/11/2026 — minicurso copiado continua minicurso.
        (int)($modulo['minicurso'] ?? 0),
        // 📌 25/11/2026 — e leva a carga horária do certificado.
        isset($modulo['carga_horaria']) && $modulo['carga_horaria'] !== null ? (int)$modulo['carga_horaria'] : null,
        (int)$modulo['ativo'],
    ]);
    $novoModuloId = (int)$pdo->lastInsertId();

    $moduloOrigem = (int)$modulo['id'];

    // ---------- 2. AS DISCIPLINAS ----------
    // 🔒 A `ordem` é copiada EXATAMENTE como está. Ela não é enfeite
    // de tela: é ela que decide o cadeado (a disciplina 2 só abre
    // depois de concluída a 1). Reordenar aqui mudaria a regra do
    // curso na unidade de destino sem ninguém pedir.
    $deParaDisciplina = [];

    // 📌 09/09/2026 — O DONO DA DISCIPLINA **NÃO** VEM NA CÓPIA, e
    // isso é decisão, não esquecimento: copiar é levar o módulo
    // para OUTRA UNIDADE, e o professor de uma unidade não dá aula
    // na outra. Copiar o dono penduraria as dúvidas dos alunos de
    // lá num professor daqui, que nunca abriria aquela fila.
    //
    // A disciplina copiada nasce sem dono — e dúvida sem dono cai
    // na coordenação da unidade de destino, que é quem sabe a quem
    // repassar (ver lib/Duvidas.php).
    $st = $pdo->prepare(
        'SELECT id, titulo, descricao, ordem, ativo
           FROM disciplinas WHERE modulo_id = ? ORDER BY ordem, id'
    );
    $st->execute([$moduloOrigem]);

    $ins = $pdo->prepare(
        'INSERT INTO disciplinas (modulo_id, titulo, descricao, ordem, ativo, criado_por)
              VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($st->fetchAll() as $d) {
        $ins->execute([
            $novoModuloId,
            $d['titulo'],
            $d['descricao'],
            (int)$d['ordem'],
            (int)$d['ativo'],
            $autor,
        ]);
        $deParaDisciplina[(int)$d['id']] = (int)$pdo->lastInsertId();
    }

    // ---------- 3. AS AULAS ----------
    // O vídeo viaja de graça: guardamos só o identificador dele
    // (o "dQw4w9WgXcQ" do YouTube), não o arquivo. As três unidades
    // apontam para o mesmo vídeo, e isso é o certo — trocar o vídeo
    // de lugar seria trabalho sem ganho nenhum.
    //
    // ⚠️ A aula SEM disciplina continua sem disciplina (é o conteúdo
    // cadastrado antes de 29/08/2026, que funciona solto no módulo).
    // Inventar uma disciplina para ela aqui mudaria o comportamento
    // do curso na cópia.
    $deParaAula = [];

    $st = $pdo->prepare(
        'SELECT id, disciplina_id, titulo, descricao, ordem, video_provedor,
                video_id, duracao_seg, material_arquivo, material_nome, ativo
           FROM aulas WHERE modulo_id = ? ORDER BY ordem, id'
    );
    $st->execute([$moduloOrigem]);

    $ins = $pdo->prepare(
        'INSERT INTO aulas (modulo_id, disciplina_id, titulo, descricao, ordem,
                            video_provedor, video_id, duracao_seg,
                            material_arquivo, material_nome, ativo, criado_por)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($st->fetchAll() as $a) {
        $discOrigem = $a['disciplina_id'] !== null ? (int)$a['disciplina_id'] : null;
        $discNova   = $discOrigem !== null ? ($deParaDisciplina[$discOrigem] ?? null) : null;

        // O anexo antigo da aula (coluna material_arquivo). Hoje o
        // material de apoio mora na tabela aula_materiais, mas a
        // coluna existe e pode ter conteúdo — se tiver, o arquivo é
        // duplicado igual aos outros, nunca compartilhado.
        $arqNovo = null;
        if (!empty($a['material_arquivo'])) {
            $arqNovo = cp_copiarArquivo((string)$a['material_arquivo'], $arquivosCriados);
        }

        $ins->execute([
            $novoModuloId,
            $discNova,
            $a['titulo'],
            $a['descricao'],
            (int)$a['ordem'],
            $a['video_provedor'],
            $a['video_id'],
            $a['duracao_seg'] !== null ? (int)$a['duracao_seg'] : null,
            $arqNovo,
            $arqNovo !== null ? $a['material_nome'] : null,
            (int)$a['ativo'],
            $autor,
        ]);
        $deParaAula[(int)$a['id']] = (int)$pdo->lastInsertId();
    }

    // ---------- 4. O MATERIAL DE APOIO ----------
    // Link é texto: copia direto.
    // PDF é arquivo: vira um arquivo NOVO no disco, com nome novo.
    //
    // 🔑 Por que não apontar os dois para o mesmo PDF: porque a
    // decisão dela foi "as 3 unidades continuam independentes".
    // Se compartilhassem o arquivo, apagar o material em Candeias
    // deixaria a aula de Vitória com um link quebrado — e o
    // primeiro a descobrir seria o aluno.
    if ($deParaAula) {
        $st = $pdo->prepare(
            'SELECT aula_id, tipo, titulo, url, arquivo, nome_original,
                    tamanho_bytes, ordem
               FROM aula_materiais
              WHERE aula_id IN (' . implode(',', array_fill(0, count($deParaAula), '?')) . ')
              ORDER BY aula_id, ordem, id'
        );
        $st->execute(array_keys($deParaAula));

        $ins = $pdo->prepare(
            'INSERT INTO aula_materiais (aula_id, tipo, titulo, url, arquivo,
                                         nome_original, tamanho_bytes, ordem)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($st->fetchAll() as $mat) {
            $novaAula = $deParaAula[(int)$mat['aula_id']] ?? null;
            if ($novaAula === null) {
                continue;
            }

            $arquivoNovo = null;
            if ($mat['tipo'] === 'arquivo' && !empty($mat['arquivo'])) {
                $arquivoNovo = cp_copiarArquivo((string)$mat['arquivo'], $arquivosCriados);
                // O arquivo sumiu do disco na origem? Então não há o
                // que copiar: o item é pulado em vez de criar uma
                // linha apontando para um arquivo que não existe.
                if ($arquivoNovo === null) {
                    continue;
                }
            }

            $ins->execute([
                $novaAula,
                $mat['tipo'],
                $mat['titulo'],
                $mat['url'],
                $arquivoNovo,
                $arquivoNovo !== null ? $mat['nome_original'] : null,
                $arquivoNovo !== null && $mat['tamanho_bytes'] !== null
                    ? (int)$mat['tamanho_bytes'] : null,
                (int)$mat['ordem'],
            ]);
        }
    }

    // ---------- 5. OS EXERCÍCIOS ----------
    // Vão com as regras inteiras: quantas tentativas, se sorteia e
    // quantas, se embaralha as alternativas, a nota máxima.
    //
    // ⚠️ O PRAZO (`prazo`) é copiado como está. Ele é uma data fixa,
    // e uma data que já passou continua tendo passado na outra
    // unidade — mas mexer nela aqui seria eu inventando prazo pela
    // escola. Fica visível na tela de lá para quem quiser ajustar.
    $deParaExercicio = [];

    $st = $pdo->prepare(
        'SELECT id, aula_id, tipo, titulo, enunciado, nota_maxima, tentativas_max,
                prazo, sorteio_qtd, embaralhar_alternativas, prova, ativo
           FROM exercicios WHERE modulo_id = ? ORDER BY id'
    );
    $st->execute([$moduloOrigem]);

    // 📌 25/11/2026 — a prova do minicurso copiada continua prova.
    $ins = $pdo->prepare(
        'INSERT INTO exercicios (modulo_id, aula_id, tipo, titulo, enunciado,
                                 nota_maxima, tentativas_max, prazo, sorteio_qtd,
                                 embaralhar_alternativas, prova, ativo)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($st->fetchAll() as $ex) {
        $aulaOrigem = $ex['aula_id'] !== null ? (int)$ex['aula_id'] : null;
        $aulaNova   = $aulaOrigem !== null ? ($deParaAula[$aulaOrigem] ?? null) : null;

        $ins->execute([
            $novoModuloId,
            $aulaNova,
            $ex['tipo'],
            $ex['titulo'],
            $ex['enunciado'],
            $ex['nota_maxima'],
            (int)$ex['tentativas_max'],
            $ex['prazo'],
            (int)$ex['sorteio_qtd'],
            (int)$ex['embaralhar_alternativas'],
            (int)$ex['prova'],
            (int)$ex['ativo'],
        ]);
        $deParaExercicio[(int)$ex['id']] = (int)$pdo->lastInsertId();
    }

    // ---------- 6. AS PERGUNTAS E AS ALTERNATIVAS ----------
    // Uma pergunta tem UM dono só, e ele pode ser de dois tipos:
    //   exercicio_id → é de um quiz de lista fixa
    //   modulo_id    → está no banco de questões do módulo
    // Os dois casos são tratados no mesmo laço, cada um remapeado
    // para o número novo do seu dono.
    //
    // ⚠️ SÓ AS PERGUNTAS ATIVAS. Pergunta com ativo = 0 é pergunta
    // APOSENTADA: o professor tirou de circulação porque estava
    // errada ou confusa, e ela só continua no banco para não
    // estragar a nota de quem já respondeu. Como na unidade nova
    // não existe nota nenhuma para proteger, copiar pergunta
    // aposentada seria mudar lixo de lugar.
    $questoesOrigem = [];

    if ($deParaExercicio) {
        $marcas = implode(',', array_fill(0, count($deParaExercicio), '?'));
        $st = $pdo->prepare(
            'SELECT id, exercicio_id, modulo_id, aula_id, ordem, enunciado, tipo,
                    assunto, peso
               FROM questoes
              WHERE ativo = 1 AND exercicio_id IN (' . $marcas . ')
              ORDER BY exercicio_id, ordem, id'
        );
        $st->execute(array_keys($deParaExercicio));
        $questoesOrigem = $st->fetchAll();
    }

    $st = $pdo->prepare(
        'SELECT id, exercicio_id, modulo_id, aula_id, ordem, enunciado, tipo,
                assunto, peso
           FROM questoes
          WHERE ativo = 1 AND modulo_id = ?
          ORDER BY aula_id, ordem, id'
    );
    $st->execute([$moduloOrigem]);
    $questoesOrigem = array_merge($questoesOrigem, $st->fetchAll());

    $insQ = $pdo->prepare(
        'INSERT INTO questoes (exercicio_id, modulo_id, aula_id, ordem, enunciado,
                               tipo, assunto, peso, ativo)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $selA = $pdo->prepare(
        'SELECT ordem, texto, correta FROM alternativas WHERE questao_id = ? ORDER BY ordem, id'
    );
    $insA = $pdo->prepare(
        'INSERT INTO alternativas (questao_id, ordem, texto, correta) VALUES (?, ?, ?, ?)'
    );

    foreach ($questoesOrigem as $q) {
        $exOrigem = $q['exercicio_id'] !== null ? (int)$q['exercicio_id'] : null;
        $exNovo   = $exOrigem !== null ? ($deParaExercicio[$exOrigem] ?? null) : null;

        // A pergunta perdeu o dono no meio do caminho? Não grava
        // órfã: sem exercício e sem módulo ela não cairia em lugar
        // nenhum e só ocuparia espaço.
        $modNovo = $q['modulo_id'] !== null ? $novoModuloId : null;
        if ($exNovo === null && $modNovo === null) {
            continue;
        }

        $aulaOrigem = $q['aula_id'] !== null ? (int)$q['aula_id'] : null;
        $aulaNova   = $aulaOrigem !== null ? ($deParaAula[$aulaOrigem] ?? null) : null;

        $insQ->execute([
            $exNovo,
            $modNovo,
            $aulaNova,
            (int)$q['ordem'],
            $q['enunciado'],
            $q['tipo'],
            $q['assunto'],
            $q['peso'],
        ]);
        $novaQuestaoId = (int)$pdo->lastInsertId();

        // 🔒 A coluna `correta` é o gabarito. Ela viaja aqui porque
        // esta é uma cópia servidor-a-servidor, dentro do banco —
        // nunca sai para o navegador. Quem entrega quiz para aluno
        // é o routes/exercicios.php, e lá ela é removida.
        $selA->execute([(int)$q['id']]);
        foreach ($selA->fetchAll() as $alt) {
            $insA->execute([
                $novaQuestaoId,
                (int)$alt['ordem'],
                $alt['texto'],
                (int)$alt['correta'],
            ]);
        }
    }

    return $novoModuloId;
}


// ------------------------------------------------------------
// cp_copiarArquivo — DUPLICA UM PDF DA PASTA DE MATERIAIS.
//
// Devolve o nome do arquivo NOVO, ou null se o original sumiu do
// disco (acontece: banco e disco podem sair de sincronia).
//
// 🔒 basename() no nome que veio do banco: mesmo que houvesse algo
// estranho gravado lá, não há como escapar da pasta de uploads.
// O nome NOVO é sorteado por nós, igual ao do upload original.
// ------------------------------------------------------------
function cp_copiarArquivo(string $nomeOrigem, array &$arquivosCriados): ?string
{
    $cfg   = require __DIR__ . '/../config/config.php';
    $pasta = rtrim($cfg['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR . 'materiais';

    $origem = $pasta . DIRECTORY_SEPARATOR . basename($nomeOrigem);
    if (!is_file($origem)) {
        error_log('[ETP-EAD] copia: arquivo sumido do disco: ' . $origem);
        return null;
    }

    // A extensão vem do arquivo que JÁ passou pela conferência de
    // tipo no upload. Não há entrada de usuário nova aqui.
    $ext  = pathinfo($origem, PATHINFO_EXTENSION);
    $ext  = preg_replace('~[^A-Za-z0-9]~', '', (string)$ext) ?: 'bin';
    $novo = bin2hex(random_bytes(16)) . '.' . $ext;

    if (!@copy($origem, $pasta . DIRECTORY_SEPARATOR . $novo)) {
        error_log('[ETP-EAD] copia: falha ao duplicar ' . $origem);
        // Levanta para a transação inteira daquele destino cair: uma
        // aula com material faltando é pior do que a cópia não ter
        // acontecido, porque ninguém percebe a falta.
        throw new RuntimeException('nao consegui duplicar o material de apoio');
    }

    $arquivosCriados[] = $pasta . DIRECTORY_SEPARATOR . $novo;
    return $novo;
}


// ------------------------------------------------------------
// Apaga os arquivos que a cópia criou antes de dar errado.
// ------------------------------------------------------------
function cp_apagarArquivos(array $caminhos): void
{
    foreach ($caminhos as $c) {
        if (is_file($c)) {
            @unlink($c);
        }
    }
}
