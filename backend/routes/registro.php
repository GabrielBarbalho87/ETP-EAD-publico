<?php
// ============================================================
// registro.php — 📜 A TELA "HISTÓRICO" DO PAINEL.
//
// 📌 02/10/2026. Quem GRAVA é o lib/Registro.php (na porta do
// sistema); aqui é só a leitura.
//
//   GET /registro?unidade=&pessoa=&de=&ate=&pagina=
//
// 🔒 SÓ O SUPER-ADMIN (escolha dela). E ele vê as TRÊS unidades:
// o filtro de unidade aqui é da tela, não o seletor do painel —
// o histórico é justamente o lugar de olhar a escola inteira.
// ============================================================

const REGISTRO_POR_PAGINA = 50;

function registro_listar(): void
{
    Auth::requireSuper();

    // A faxina de 1 ano também roda aqui: é quando alguém vai
    // OLHAR, e o que passou do prazo não pode aparecer.
    Registro::faxina();

    $onde    = [];
    $valores = [];

    $unidade = trim((string)($_GET['unidade'] ?? ''));
    if (ctype_digit($unidade)) {
        $onde[] = 'unidade_id = ?';
        $valores[] = (int)$unidade;
    }

    $pessoa = trim((string)($_GET['pessoa'] ?? ''));
    if (ctype_digit($pessoa)) {
        $onde[] = 'usuario_id = ?';
        $valores[] = (int)$pessoa;
    }

    // Datas no formato do campo de data do navegador (2026-10-02).
    // 🔑 O "até" vale o DIA INTEIRO: "até 02/10" tem que incluir o
    // que aconteceu às 18h do dia 2.
    $de = (string)($_GET['de'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $de)) {
        $onde[] = 'criado_em >= ?';
        $valores[] = $de . ' 00:00:00';
    }
    $ate = (string)($_GET['ate'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) {
        $onde[] = 'criado_em < (? + INTERVAL 1 DAY)';
        $valores[] = $ate;
    }

    $filtro = $onde ? ' WHERE ' . implode(' AND ', $onde) : '';
    $pdo    = Database::conn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM registro_admin' . $filtro);
    $stmt->execute($valores);
    $total = (int)$stmt->fetchColumn();

    $pagina = max(1, (int)($_GET['pagina'] ?? 1));
    $pulo   = ($pagina - 1) * REGISTRO_POR_PAGINA;

    // LIMIT/OFFSET vão como número já convertido (int), não como
    // valor do prepare: o MariaDB recusa aspas ali.
    $stmt = $pdo->prepare(
        'SELECT id, criado_em, usuario_id, usuario_nome, cargo, unidade_nome,
                acao, item, detalhe
           FROM registro_admin' . $filtro . '
          ORDER BY id DESC
          LIMIT ' . REGISTRO_POR_PAGINA . ' OFFSET ' . (int)$pulo
    );
    $stmt->execute($valores);

    $linhas = array_map(fn(array $r) => [
        'id'      => (int)$r['id'],
        'quando'  => $r['criado_em'],
        'pessoa'  => $r['usuario_nome'],
        'cargo'   => registro_cargo($r['cargo']),
        'unidade' => $r['unidade_nome'],
        'acao'    => $r['acao'],
        'item'    => $r['item'],
        'detalhe' => $r['detalhe'],
    ], $stmt->fetchAll());

    // Quem aparece no histórico — pro filtro "Pessoa". Sai do
    // próprio histórico (e não da tabela de contas) pra incluir
    // quem já teve a conta apagada.
    $pessoas = $pdo->query(
        'SELECT usuario_id AS id, MAX(usuario_nome) AS nome
           FROM registro_admin
          WHERE usuario_id IS NOT NULL
          GROUP BY usuario_id
          ORDER BY nome'
    )->fetchAll();

    Http::json([
        'registros'   => $linhas,
        'total'       => $total,
        'pagina'      => $pagina,
        'por_pagina'  => REGISTRO_POR_PAGINA,
        'pessoas'     => array_map(fn($p) => ['id' => (int)$p['id'], 'nome' => $p['nome']], $pessoas),
        'meses_guardados' => Registro::MESES_GUARDADOS,
    ]);
}

// O cargo como a escola fala.
function registro_cargo(?string $c): string
{
    $nomes = ['super' => 'Super-admin', 'unidade' => 'Coordenação', 'professor' => 'Professor', 'coordenador' => 'Coordenador'];
    return $nomes[$c ?? ''] ?? '—';
}
