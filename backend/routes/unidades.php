<?php
// ============================================================
// unidades.php — AS UNIDADES DA ETP (Vitória, Candeias, Gravatá).
//
// Uma rota só, de leitura, para o painel montar o seletor de
// unidade e a tela de cadastro de usuários.
//
// 🔒 POR QUE PEDE LOGIN, se são só três nomes?
// Porque rota pública é rota que qualquer um lê, e ela conta como
// a escola é organizada (quantas unidades existem, como se
// chamam, quantas estão desativadas). Não é segredo de estado,
// mas também não há motivo nenhum pra entregar de graça — quem
// precisa da lista já está logado no painel.
//
// A tela de LOGIN não usa esta rota (ela ainda não tem crachá):
// lá a lista das três é fixa no próprio site.
// ============================================================


// ------------------------------------------------------------
// GET /unidades — as unidades ativas, em ordem.
//
// Devolve o ID junto do nome de propósito: é pelo NÚMERO que o
// painel diz em qual unidade está trabalhando (cabeçalho
// X-Unidade-Id). Nome com acento se corrompe no caminho até o
// servidor; número não. Ver o comentário em Auth::adminUnidade.
// ------------------------------------------------------------
function unidades_listar(): void
{
    $p = Auth::requireAdmin();

    $stmt = Database::conn()->query(
        'SELECT id, nome FROM unidades WHERE ativo = 1 ORDER BY id'
    );

    // 📌 08/12/2026 — o coordenador só vê (e só escolhe) as dele.
    if (($p['adminRole'] ?? '') === 'coordenador') {
        $dele = array_map('intval', (array)($p['unidadeIds'] ?? []));
        $linhas = array_values(array_filter($stmt->fetchAll(), fn($u) => in_array((int)$u['id'], $dele, true)));
        Http::json(['unidades' => array_map(fn(array $u) => [
            'id' => (int)$u['id'], 'nome' => $u['nome'],
        ], $linhas)]);
    }

    Http::json(['unidades' => array_map(fn(array $u) => [
        'id'   => (int)$u['id'],
        'nome' => $u['nome'],
    ], $stmt->fetchAll())]);
}
