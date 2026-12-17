<?php
// ============================================================
// Registro.php — 📜 O HISTÓRICO DO PAINEL: quem mudou o quê.
//
// 📌 02/10/2026, pedido dela: "um log para cada alteração que o
// usuário de administrador fizer". As escolhas dela:
//   • registra TODOS do painel (super, coordenação, professor);
//   • só o SUPER-ADMIN vê;
//   • cada linha: quem, quando, o quê e onde;
//   • guarda 1 ANO.
//
// 🔑 POR QUE MORA NA PORTA (index.php) E NÃO EM CADA ROTA.
// São ~35 rotas que alteram alguma coisa. Pôr uma linha de
// registro em cada uma deixaria a próxima rota nova SEM registro
// no dia em que alguém esquecesse — e um histórico com buraco é
// pior que nenhum, porque passa a impressão de que está tudo lá.
// Aqui, todo pedido de alteração de quem tem crachá do painel
// passa por um lugar só. Rota nova sem frase na tabela abaixo
// AINDA é registrada, com a frase genérica.
//
// COMO FUNCIONA
//   1. ANTES da rota rodar: lê o crachá, acha a frase da ação e
//      busca o NOME do item (antes, porque depois de um "excluir"
//      o item já não existe mais pra dar o nome).
//   2. DEPOIS da rota (no fim do pedido): se a resposta foi de
//      sucesso (2xx), grava. Pedido recusado não é alteração.
//
// 🔒 O REGISTRO NUNCA DERRUBA O PEDIDO. Qualquer erro aqui vai pro
// log do servidor e o painel segue — a professora não pode perder
// a aula que acabou de salvar porque o histórico engasgou.
// ============================================================

class Registro
{
    // Quanto tempo o histórico guarda (escolha dela).
    public const MESES_GUARDADOS = 12;

    // ------------------------------------------------------------
    // A TABELA DE FRASES.
    //   [método, padrão da rota, frase, de onde vem o nome do item]
    //
    // O "de onde vem o nome" é a tabela do item cujo número está
    // no endereço ({id}), ou 'corpo' quando é um item novo (o nome
    // vem no que a tela mandou), ou null quando não há item.
    //
    // 'ignorar' = pedido que não altera nada (ler o Word e propor
    // perguntas, sair do sistema).
    // ------------------------------------------------------------
    private const ACOES = [
        ['PUT',    '#^/auth/senha$#',                     'Trocou a própria senha',                  null],
        ['POST',   '#^/auth/logout$#',                    'ignorar',                                 null],
        ['DELETE', '#^/usuarios/equipe/(\d+)$#',          'Excluiu a conta',                         'usuario'],
        ['PUT',    '#^/usuarios/equipe/(\d+)/senha$#',    'Trocou a senha da conta',                 'usuario'],
        ['POST',   '#^/cursos/sincronizar$#',             'Atualizou os cursos a partir do Sponte',  null],

        ['POST',   '#^/modulos$#',                        'Criou o módulo',                          'corpo'],
        ['PUT',    '#^/modulos/(\d+)$#',                  'Editou o módulo',                         'modulo'],
        ['DELETE', '#^/modulos/(\d+)$#',                  'Excluiu o módulo',                        'modulo'],
        ['PUT',    '#^/modulos/(\d+)/banco$#',            'Salvou o banco de questões do módulo',    'modulo'],
        ['POST',   '#^/modulos/(\d+)/banco/importar$#',   'ignorar',                                 null],
        ['POST',   '#^/modulos/(\d+)/copiar$#',           'Copiou o módulo para outra unidade',      'modulo'],
        ['PUT',    '#^/modulos/(\d+)/organizar$#',        'Reorganizou a ordem do módulo',           'modulo'],
        ['POST',   '#^/modulos/(\d+)/liberar$#',          'Liberou o módulo para um aluno',          'modulo'],
        ['DELETE', '#^/modulos/(\d+)/liberar$#',          'Tirou a liberação do módulo de um aluno', 'modulo'],
        ['POST',   '#^/modulos/(\d+)/liberar-turma$#',    'Liberou o módulo para uma turma',         'modulo'],
        ['DELETE', '#^/modulos/(\d+)/liberar-turma$#',    'Tirou a liberação do módulo de uma turma','modulo'],

        ['POST',   '#^/alunos/prazo$#',                   'Ajustou o prazo do aluno',                null],
        ['DELETE', '#^/alunos/prazo$#',                   'Tirou o prazo do aluno',                  null],

        ['POST',   '#^/duvidas/(\d+)/mensagens$#',        'Respondeu a dúvida',                      'duvida'],
        ['POST',   '#^/duvidas/(\d+)/fechar$#',           'Encerrou a dúvida',                       'duvida'],
        ['POST',   '#^/duvidas/(\d+)/reabrir$#',          'Reabriu a dúvida',                        'duvida'],

        ['POST',   '#^/disciplinas$#',                    'Criou a disciplina',                      'corpo'],
        ['PUT',    '#^/disciplinas/(\d+)$#',              'Editou a disciplina',                     'disciplina'],
        ['DELETE', '#^/disciplinas/(\d+)$#',              'Excluiu a disciplina',                    'disciplina'],

        ['POST',   '#^/aulas$#',                          'Criou a aula',                            'corpo'],
        ['PUT',    '#^/aulas/(\d+)$#',                    'Editou a aula',                           'aula'],
        ['DELETE', '#^/aulas/(\d+)$#',                    'Excluiu a aula',                          'aula'],
        ['PUT',    '#^/aulas/(\d+)/materiais$#',          'Salvou os links do material da aula',     'aula'],
        ['POST',   '#^/aulas/(\d+)/materiais/arquivo$#',  'Enviou arquivo de material na aula',      'aula'],
        ['DELETE', '#^/materiais/(\d+)$#',                'Removeu material de apoio',               'material'],

        ['POST',   '#^/exercicios$#',                     'Criou o exercício',                       'corpo'],
        ['PUT',    '#^/exercicios/(\d+)$#',               'Editou o exercício',                      'exercicio'],
        ['DELETE', '#^/exercicios/(\d+)$#',               'Excluiu o exercício',                     'exercicio'],
        ['PUT',    '#^/exercicios/(\d+)/questoes$#',      'Salvou as questões do exercício',         'exercicio'],
    ];

    // Onde buscar o nome de cada tipo de item.
    // 🔒 Lista FECHADA: o nome da tabela nunca vem de fora.
    private const NOMES = [
        'usuario'    => 'SELECT nome   FROM usuarios       WHERE id = ?',
        'modulo'     => 'SELECT titulo FROM modulos        WHERE id = ?',
        'disciplina' => 'SELECT titulo FROM disciplinas    WHERE id = ?',
        'aula'       => 'SELECT titulo FROM aulas          WHERE id = ?',
        'exercicio'  => 'SELECT titulo FROM exercicios     WHERE id = ?',
        'material'   => 'SELECT titulo FROM aula_materiais WHERE id = ?',
        'duvida'     => 'SELECT assunto FROM duvidas       WHERE id = ?',
    ];

    // ------------------------------------------------------------
    // Chamada pelo index.php ANTES de a rota rodar.
    // ------------------------------------------------------------
    public static function observar(string $metodo, string $rota): void
    {
        try {
            if (!in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) {
                return;   // ler não é alterar
            }

            // Só quem tem crachá DO PAINEL. Aluno, visitante e
            // crachá vencido ficam de fora — o crachá vencido leva
            // 401 na rota e não alteraria nada mesmo.
            $p = Auth::payload();
            if (!$p || ($p['role'] ?? '') !== 'admin') {
                return;
            }

            [$acao, $tipo, $id] = self::acaoDa($metodo, $rota);
            if ($acao === 'ignorar') {
                return;
            }

            $unidade = self::unidade($p);
            $item    = self::nomeDoItem($tipo, $id);

            $linha = [
                'usuario_id'   => (int)($p['adminId'] ?? 0) ?: null,
                'usuario_nome' => $p['user']['nome'] ?? null,
                'cargo'        => $p['adminRole'] ?? null,
                'unidade'      => $unidade,
                'acao'         => $acao,
                'item'         => $item,
                'detalhe'      => self::detalhe($unidade['id'] ?? null, $item, $tipo),
                'metodo'       => $metodo,
                'rota'         => mb_substr($rota, 0, 200),
            ];

            // Grava NO FIM do pedido, quando já se sabe se deu certo.
            // (As rotas encerram com exit; o PHP ainda roda isto.)
            register_shutdown_function(function () use ($linha) {
                $codigo = http_response_code();
                if (!is_int($codigo) || $codigo < 200 || $codigo >= 300) {
                    return;   // recusado ou quebrou: nada foi alterado
                }
                Registro::gravar($linha);
            });
        } catch (Throwable $e) {
            error_log('[ETP-EAD] historico: nao consegui observar o pedido: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------
    // Grava a linha. Pública só porque a função do fim do pedido
    // precisa chamá-la; ninguém mais usa.
    // ------------------------------------------------------------
    public static function gravar(array $l): void
    {
        try {
            $pdo = Database::conn();
            $pdo->prepare(
                'INSERT INTO registro_admin
                        (usuario_id, usuario_nome, cargo, unidade_id, unidade_nome,
                         acao, item, detalhe, metodo, rota, ip)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $l['usuario_id'],
                self::corta($l['usuario_nome'], 120),
                $l['cargo'],
                $l['unidade']['id'] ?? null,
                $l['unidade']['nome'] ?? null,
                self::corta($l['acao'], 200),
                self::corta($l['item'], 255),
                self::corta($l['detalhe'], 255),
                $l['metodo'],
                $l['rota'],
                self::corta($_SERVER['REMOTE_ADDR'] ?? null, 45),
            ]);

            // A faxina de 1 ano, de vez em quando (1 em cada 50
            // gravações). Rodar sempre seria trabalho à toa; nunca
            // rodar faria o banco crescer sem fim. A tela do
            // histórico também faxina ao abrir.
            if (random_int(1, 50) === 1) {
                self::faxina();
            }
        } catch (Throwable $e) {
            error_log('[ETP-EAD] historico: nao consegui gravar: ' . $e->getMessage());
        }
    }

    // Apaga o que passou do tempo de guarda.
    public static function faxina(): void
    {
        Database::conn()->exec(
            'DELETE FROM registro_admin
              WHERE criado_em < (NOW() - INTERVAL ' . (int)self::MESES_GUARDADOS . ' MONTH)'
        );
    }

    // ------------------------------------------------------------
    // Ajudantes
    // ------------------------------------------------------------

    // [frase, tipo do item, número do item]
    private static function acaoDa(string $metodo, string $rota): array
    {
        foreach (self::ACOES as [$m, $padrao, $frase, $tipo]) {
            if ($m === $metodo && preg_match($padrao, $rota, $achou)) {
                return [$frase, $tipo, isset($achou[1]) ? (int)$achou[1] : null];
            }
        }
        // 🔑 Rota nova que ninguém pôs na tabela: registra assim
        // mesmo, com a frase genérica e o endereço como item. Um
        // histórico que esquece em silêncio não serve pra nada.
        return ['Alteração no painel', null, null];
    }

    // Em qual unidade a pessoa estava mexendo.
    // Super-admin: a escolhida no painel (o X-Unidade-Id que toda
    // chamada leva). Os outros: a da conta.
    private static function unidade(array $p): ?array
    {
        $id = null;
        if (($p['adminRole'] ?? '') === 'super') {
            $h = trim((string)($_SERVER['HTTP_X_UNIDADE_ID'] ?? ''));
            $id = ctype_digit($h) ? (int)$h : null;
        } else {
            $id = isset($p['unidadeId']) ? (int)$p['unidadeId'] : null;
        }
        if (!$id) {
            return null;
        }
        $stmt = Database::conn()->prepare('SELECT id, nome FROM unidades WHERE id = ?');
        $stmt->execute([$id]);
        $u = $stmt->fetch();
        return $u ? ['id' => (int)$u['id'], 'nome' => $u['nome']] : null;
    }

    private static function nomeDoItem(?string $tipo, ?int $id): ?string
    {
        if ($tipo === 'corpo') {
            // Item NOVO: o nome vem no que a tela mandou.
            $b = self::corpo();
            $nome = $b['titulo'] ?? $b['nome'] ?? null;
            return is_string($nome) && trim($nome) !== '' ? trim($nome) : null;
        }
        if ($tipo === null || $id === null || !isset(self::NOMES[$tipo])) {
            return null;
        }
        $stmt = Database::conn()->prepare(self::NOMES[$tipo]);
        $stmt->execute([$id]);
        $nome = $stmt->fetchColumn();
        return $nome !== false && $nome !== null ? (string)$nome : null;
    }

    // O complemento que diz SOBRE QUEM foi a ação, quando o item
    // sozinho não basta ("Liberou o módulo 2" — pra quem?).
    private static function detalhe(?int $unidadeId, ?string $item, ?string $tipo): ?string
    {
        $b     = self::corpo();
        $pdo   = Database::conn();
        $partes = [];

        // Renomeou? O item guardado é o nome de ANTES (é o que se
        // conhecia); o novo vai aqui, senão o histórico diria
        // "Editou a aula 'Aula 1'" e ninguém acharia a aula.
        $novo = $b['titulo'] ?? $b['nome'] ?? null;
        if ($tipo !== 'corpo' && $item !== null && is_string($novo)
            && trim($novo) !== '' && trim($novo) !== $item) {
            $partes[] = 'novo nome: ' . trim($novo);
        }

        // Aluno (liberar módulo, prazo).
        // 🔑 A matrícula só é única DENTRO da unidade.
        $mat = preg_replace('/[^0-9A-Za-z]/', '', (string)($b['matricula'] ?? ''));
        if ($mat !== '') {
            $stmt = $pdo->prepare('SELECT nome FROM alunos WHERE unidade_id = ? AND matricula = ?');
            $stmt->execute([$unidadeId, $mat]);
            $nome = $stmt->fetchColumn();
            $partes[] = 'aluno: ' . ($nome ? $nome . ' (mat. ' . $mat . ')' : 'mat. ' . $mat);
        }

        // Turma (liberar para a turma).
        $turma = (int)($b['turma_id'] ?? 0);
        if ($turma > 0) {
            $stmt = $pdo->prepare(
                'SELECT turma_nome FROM alunos
                  WHERE unidade_id = ? AND turma_id = ? AND turma_nome IS NOT NULL LIMIT 1'
            );
            $stmt->execute([$unidadeId, $turma]);
            $partes[] = 'turma: ' . ($stmt->fetchColumn() ?: 'nº ' . $turma);
        }

        // Para quais unidades (copiar módulo).
        if (!empty($b['destinos']) && is_array($b['destinos'])) {
            $ids = array_values(array_filter(array_map('intval', $b['destinos'])));
            if ($ids) {
                $vaga = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $pdo->prepare("SELECT nome FROM unidades WHERE id IN ({$vaga}) ORDER BY nome");
                $stmt->execute($ids);
                $partes[] = 'para: ' . implode(', ', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
        }

        // Arquivo que subiu (material, anexo de resposta).
        if (!empty($_FILES['arquivo']['name']) && ($_FILES['arquivo']['error'] ?? 4) === UPLOAD_ERR_OK) {
            $partes[] = 'arquivo: ' . str_replace(['/', '\\'], '', (string)$_FILES['arquivo']['name']);
        }

        return $partes ? implode(' · ', $partes) : null;
    }

    // O que a tela mandou: JSON, ou formulário quando tem arquivo.
    private static function corpo(): array
    {
        if (!empty($_POST)) {
            return $_POST;
        }
        return Http::body();
    }

    private static function corta(?string $s, int $max): ?string
    {
        return $s === null ? null : mb_substr($s, 0, $max);
    }
}
