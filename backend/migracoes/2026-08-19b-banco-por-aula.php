<?php
/**
 * MIGRAÇÃO — 19/08/2026 (2ª do dia) — O BANCO PASSA A SER POR AULA
 * ================================================================
 *
 * O PROBLEMA QUE ELA LEVANTOU
 * ---------------------------
 * De manhã o banco de questões nasceu preso ao MÓDULO. Ela viu o
 * furo na hora certa (antes de ter conteúdo de verdade dentro):
 *
 *   "esse banco sorteia perguntas no geral, mas eu quero poder
 *    escolher as questões de cada aula que vão ser sorteadas.
 *    Tenho um banco na aula 1, tenho um banco na aula 2."
 *
 * Ela tem razão, e o motivo é pedagógico: se o aluno acabou de
 * assistir a aula 2, não pode cair pergunta da aula 5 — que ele
 * nem viu ainda. Sortear "do módulo" num exercício preso a uma
 * aula cobra conteúdo que ainda está trancado pra ele.
 *
 * O QUE MUDA
 * ----------
 * A pergunta do banco ganha `aula_id`:
 *
 *   aula_id preenchido → a pergunta é DAQUELA AULA. Só cai em
 *     exercício preso àquela aula (e na revisão do módulo).
 *
 *   aula_id NULO → "pergunta geral do módulo". Não é de nenhuma
 *     aula específica; só cai na REVISÃO do módulo.
 *
 * E a regra do sorteio (decisão dela, 19/08/2026):
 *   • exercício preso à aula X  → sorteia só as perguntas da aula X;
 *   • exercício solto no módulo → sorteia de TODAS as aulas dele,
 *     mais as gerais. É a revisão de véspera de prova.
 *
 * ⚠️ O QUE ACONTECE COM O QUE JÁ EXISTE
 * As perguntas cadastradas antes desta migração ficam com
 * aula_id NULO — ou seja, viram "gerais do módulo". É o único
 * palpite honesto: elas foram escritas quando aula nem entrava na
 * conversa, e chutar uma aula pra elas seria inventar. Quem tiver
 * um exercício de aula sorteando vai precisar dizer de qual aula
 * são (a tela do banco mostra isso com aviso e resolve num clique).
 *
 * COMO RODAR:  C:\xampp\php\php.exe backend\migracoes\2026-08-19b-banco-por-aula.php
 * Pode rodar duas vezes: ele confere antes de cada passo.
 */

// 🔒 SÓ RODA NA LINHA DE COMANDO — ver a explicação na migração
// anterior. Este arquivo altera tabelas; navegador nenhum pode
// disparar isso.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script só pode ser executado pela linha de comando.\n");
}

require __DIR__ . '/../lib/Database.php';

$pdo = Database::conn();
echo "Banco: " . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n\n";

function temColuna(PDO $pdo, string $tabela, string $coluna): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $st->execute([$tabela, $coluna]);
    return (int)$st->fetchColumn() > 0;
}

function temIndice(PDO $pdo, string $tabela, string $indice): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.statistics
          WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'
    );
    $st->execute([$tabela, $indice]);
    return (int)$st->fetchColumn() > 0;
}

function passo(string $texto, callable $fn): void
{
    echo str_pad($texto, 58, '.');
    try {
        echo ($fn() === 'pulado' ? " já estava\n" : " OK\n");
    } catch (Throwable $e) {
        echo " ERRO\n   " . $e->getMessage() . "\n";
        exit(1);
    }
}

passo('questoes.aula_id (de qual aula é a pergunta)', function () use ($pdo) {
    if (temColuna($pdo, 'questoes', 'aula_id')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE questoes ADD COLUMN aula_id INT NULL AFTER modulo_id');

    // 📋 ON DELETE SET NULL, e NÃO CASCADE, de propósito.
    //
    // Se fosse CASCADE, apagar uma aula levaria junto todas as
    // perguntas que o professor escreveu sobre ela — e, por
    // tabela, as respostas dos alunos que já as responderam (a
    // nota deles mudaria sozinha). Com SET NULL a aula some e as
    // perguntas sobrevivem viradas "gerais do módulo", à espera
    // de alguém dizer a qual aula elas pertencem agora.
    $pdo->exec(
        'ALTER TABLE questoes
           ADD CONSTRAINT fk_questao_aula FOREIGN KEY (aula_id)
           REFERENCES aulas(id) ON DELETE SET NULL'
    );
    return null;
});

passo('índice do sorteio por aula', function () use ($pdo) {
    if (temIndice($pdo, 'questoes', 'idx_questao_banco_aula')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE questoes ADD KEY idx_questao_banco_aula (modulo_id, aula_id, ativo)');
    return null;
});

// ------------------------------------------------------------
// Conferência final + o aviso que importa
// ------------------------------------------------------------
echo "\n";
$gerais = (int)$pdo->query(
    'SELECT COUNT(*) FROM questoes WHERE modulo_id IS NOT NULL AND aula_id IS NULL AND ativo = 1'
)->fetchColumn();
$deAula = (int)$pdo->query(
    'SELECT COUNT(*) FROM questoes WHERE aula_id IS NOT NULL AND ativo = 1'
)->fetchColumn();

echo "Perguntas gerais do módulo (sem aula): {$gerais}\n";
echo "Perguntas presas a uma aula:           {$deAula}\n";

// Exercícios de aula que sorteiam e agora podem estar sem banco.
$orfaos = $pdo->query(
    'SELECT e.id, e.titulo, e.aula_id, a.titulo AS aula_titulo,
            (SELECT COUNT(*) FROM questoes q
              WHERE q.aula_id = e.aula_id AND q.ativo = 1) AS tem
       FROM exercicios e
       JOIN aulas a ON a.id = e.aula_id
      WHERE e.sorteio_qtd > 0 AND e.ativo = 1 AND e.aula_id IS NOT NULL
     HAVING tem = 0'
)->fetchAll();

if ($orfaos) {
    echo "\n⚠️  ATENÇÃO — estes exercícios sorteiam e a aula deles está sem pergunta:\n";
    foreach ($orfaos as $o) {
        echo "     #{$o['id']} \"{$o['titulo']}\" (aula: {$o['aula_titulo']})\n";
    }
    echo "     Abra o Banco de questões do módulo e diga de qual aula são as perguntas.\n";
} else {
    echo "\nNenhum exercício ficou sem banco.\n";
}
