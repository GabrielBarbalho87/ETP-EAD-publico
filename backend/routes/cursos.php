<?php
// ============================================================
// cursos.php — OS CURSOS DA UNIDADE.
//
// Um detalhe importante pra entender tudo o que vem depois:
// os cursos NÃO são inventados aqui. Quem manda no catálogo de
// cursos é o Sponte (o sistema da secretaria). Aqui a gente só
// guarda uma CÓPIA da lista, pra poder pendurar módulos e aulas
// em cada curso.
//
// Por que guardar cópia em vez de perguntar ao Sponte toda hora:
// porque o Sponte demora meio segundo pra responder e às vezes
// sai do ar. Se cada tela dependesse dele, o sistema inteiro
// ficaria lento e cairia junto.
//
// Rotas:
//   GET  /cursos            → lista os cursos da unidade
//   POST /cursos/sincronizar → vai no Sponte e atualiza a lista
// ============================================================


// ------------------------------------------------------------
// GET /cursos — a lista que aparece no painel do admin.
// ------------------------------------------------------------
function cursos_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $stmt = Database::conn()->prepare(
        'SELECT c.id,
                c.sponte_curso_id,
                c.nome,
                c.ativo,
                -- Quantos módulos esse curso já tem? É o que diz pro
                -- admin se ele já montou o conteúdo ou nem começou.
                (SELECT COUNT(*) FROM modulos m WHERE m.curso_id = c.id) AS total_modulos
           FROM cursos c
          WHERE c.unidade_id = ?
          ORDER BY c.nome'
    );
    $stmt->execute([$unidade['id']]);

    Http::json([
        'unidade' => $unidade['nome'],
        'cursos'  => array_map(function (array $c) {
            return [
                'id'             => (int)$c['id'],
                'sponte_curso_id'=> (int)$c['sponte_curso_id'],
                'nome'           => $c['nome'],
                'ativo'          => (bool)$c['ativo'],
                'total_modulos'  => (int)$c['total_modulos'],
            ];
        }, $stmt->fetchAll()),
    ]);
}


// ------------------------------------------------------------
// POST /cursos/sincronizar — o botão "↻ Atualizar pelo Sponte".
//
// Vai no Sponte, pega o catálogo de cursos da unidade e põe em dia
// a nossa cópia.
//
// ⚠️ REGRA QUE PARECE DETALHE MAS NÃO É: esta função NUNCA
// desativa um curso sozinha. Ela cria os que faltam e corrige os
// nomes que mudaram — só isso.
//
// Por quê: a coluna "ativo" é a decisão do ADMIN sobre mostrar ou
// esconder o curso no app. Se a sincronização mexesse nela, um
// curso marcado como "Inativo" na secretaria (o que é comum: o
// curso parou de ser VENDIDO) sumiria do app e derrubaria o acesso
// da turma que ainda está estudando. Sincronizar é atualizar a
// lista, não tomar decisão no lugar da pessoa.
// ------------------------------------------------------------
function cursos_sincronizar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    // Pega as credenciais daquela unidade no Sponte.
    $unidades = require __DIR__ . '/../config/unidades.php';
    $cfgU     = $unidades[$unidade['nome']] ?? null;
    if (!$cfgU || (int)$cfgU['codigo_cliente'] === 0) {
        Http::error('Esta unidade ainda não está configurada no sistema.', 503);
    }

    try {
        $sponte = new SponteClient((int)$cfgU['codigo_cliente'], $cfgU['token']);
        $lista  = $sponte->getCursos();
    } catch (Throwable $e) {
        // O Sponte caiu, ou o token venceu. Isso NÃO é culpa do
        // admin, então a mensagem não acusa ninguém — mas o motivo
        // de verdade vai pro log, pra gente conseguir descobrir.
        error_log('[ETP-EAD] Sponte falhou ao listar cursos ('
                . $unidade['nome'] . '): ' . $e->getMessage());
        Http::error('Não foi possível falar com o Sponte agora. Tente novamente em instantes.', 503);
    }

    $pdo = Database::conn();

    // INSERT ... ON DUPLICATE KEY UPDATE = "cadastra; se já existir,
    // só atualiza o nome". Quem decide o que é "já existir" é a
    // chave única (unidade_id + sponte_curso_id) lá do schema.
    // Repare que o "ativo" NÃO aparece no UPDATE — é a regra do
    // comentário grande aí em cima.
    $gravar = $pdo->prepare(
        'INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo)
              VALUES (?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE nome = VALUES(nome)'
    );

    $novos = 0;
    $vistos = 0;

    foreach ($lista as $curso) {
        $sponteId = (int)($curso['CursoID'] ?? 0);
        $nome     = trim((string)($curso['Nome'] ?? ''));

        // Registro sem id ou sem nome não serve pra nada.
        if ($sponteId <= 0 || $nome === '') {
            continue;
        }

        $gravar->execute([$unidade['id'], $sponteId, $nome]);

        // O PDO devolve 1 quando INSERIU e 2 quando ATUALIZOU algo.
        // É assim que a gente sabe quantos cursos são novidade.
        if ($gravar->rowCount() === 1) {
            $novos++;
        }
        $vistos++;
    }

    Http::json([
        'unidade'          => $unidade['nome'],
        'cursos_no_sponte' => $vistos,
        'cursos_novos'     => $novos,
        'mensagem'         => $novos > 0
            ? "Lista atualizada: {$novos} curso(s) novo(s) do Sponte."
            : 'Lista atualizada: nenhum curso novo.',
    ]);
}
