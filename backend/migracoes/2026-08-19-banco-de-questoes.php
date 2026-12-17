<?php
/**
 * MIGRAÇÃO — 19/08/2026 — O BANCO DE QUESTÕES DO MÓDULO
 * ============================================================
 *
 * O PROBLEMA QUE ISTO RESOLVE
 * ---------------------------
 * Até hoje, o quiz tinha uma lista fixa de perguntas. Como o aluno
 * pode refazer quantas vezes quiser (decisão da escola: o quiz é
 * pra aprender, quem vale nota é a prova presencial), na segunda
 * vez ele já sabia as respostas de cor. Virava memória, não estudo.
 *
 * A DIREÇÃO PEDIU (19/08/2026): um BANCO DE PERGUNTAS por módulo.
 * O professor cadastra muitas; o sistema sorteia algumas a cada vez.
 *
 * O QUE MUDA AQUI
 * ---------------
 * 1. "questoes" passa a poder pertencer a um MÓDULO (o banco) em
 *    vez de a um exercício. Quem tem exercicio_id continua sendo
 *    lista fixa e NÃO muda de comportamento — nada quebra.
 * 2. "exercicios" ganha sorteio_qtd (0 = lista fixa, como hoje) e
 *    embaralhar_alternativas.
 * 3. Nasce "tentativa_questoes": a memória de QUAIS perguntas
 *    caíram pra cada aluno em cada tentativa. É ela que faz o
 *    sistema priorizar o que ele ainda não viu, e é ela que impede
 *    a prova de trocar se o aluno atualizar a página no meio.
 *
 * COMO RODAR:  C:\xampp\php\php.exe backend\migracoes\2026-08-19-banco-de-questoes.php
 * Pode rodar duas vezes: ele confere antes de cada passo.
 */

// 🔒 SÓ RODA NA LINHA DE COMANDO.
// Este arquivo ALTERA TABELAS. Se desse pra abrir pelo navegador,
// bastaria alguém descobrir o endereço pra disparar mudanças no
// banco de produção — sem senha, sem login, sem deixar rastro de
// quem foi. A pasta também deve ficar fora do alcance do site,
// mas são duas proteções de propósito: uma sozinha falha no dia
// em que a estrutura de pastas mudar.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script só pode ser executado pela linha de comando.\n");
}

require __DIR__ . '/../lib/Database.php';

$pdo = Database::conn();

$banco = $pdo->query('SELECT DATABASE()')->fetchColumn();
echo "Banco: {$banco}\n\n";

/** A coluna já existe? (para poder rodar de novo sem estourar) */
function temColuna(PDO $pdo, string $tabela, string $coluna): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $st->execute([$tabela, $coluna]);
    return (int)$st->fetchColumn() > 0;
}

function temTabela(PDO $pdo, string $tabela): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
          WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $st->execute([$tabela]);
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
        $resultado = $fn();
        echo ($resultado === 'pulado' ? " já estava\n" : " OK\n");
    } catch (Throwable $e) {
        echo " ERRO\n   " . $e->getMessage() . "\n";
        exit(1);
    }
}

// ------------------------------------------------------------
// 1. questoes — pode morar no banco do módulo
// ------------------------------------------------------------
passo('questoes.exercicio_id aceita NULO', function () use ($pdo) {
    // NULO = a pergunta não é de um quiz específico, é do banco.
    $pdo->exec('ALTER TABLE questoes MODIFY exercicio_id INT NULL');
});

passo('questoes.modulo_id (o dono do banco)', function () use ($pdo) {
    if (temColuna($pdo, 'questoes', 'modulo_id')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE questoes ADD COLUMN modulo_id INT NULL AFTER exercicio_id');
    $pdo->exec(
        'ALTER TABLE questoes
           ADD CONSTRAINT fk_questao_modulo FOREIGN KEY (modulo_id)
           REFERENCES modulos(id) ON DELETE CASCADE'
    );
    return null;
});

passo('questoes.assunto (para agrupar dentro do módulo)', function () use ($pdo) {
    if (temColuna($pdo, 'questoes', 'assunto')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE questoes ADD COLUMN assunto VARCHAR(120) NULL AFTER tipo');
    return null;
});

passo('questoes.ativo (aposentar sem apagar histórico)', function () use ($pdo) {
    if (temColuna($pdo, 'questoes', 'ativo')) { return 'pulado'; }
    // Aposentar em vez de apagar: se apagasse, o CASCADE levaria
    // junto as respostas dos alunos e a nota deles mudaria sozinha.
    $pdo->exec('ALTER TABLE questoes ADD COLUMN ativo TINYINT(1) NOT NULL DEFAULT 1');
    return null;
});

passo('índice do sorteio (modulo_id, ativo)', function () use ($pdo) {
    if (temIndice($pdo, 'questoes', 'idx_questao_banco')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE questoes ADD KEY idx_questao_banco (modulo_id, ativo)');
    return null;
});

// ------------------------------------------------------------
// 2. exercicios — o sorteio
// ------------------------------------------------------------
passo('exercicios.sorteio_qtd (0 = lista fixa, como hoje)', function () use ($pdo) {
    if (temColuna($pdo, 'exercicios', 'sorteio_qtd')) { return 'pulado'; }
    $pdo->exec('ALTER TABLE exercicios ADD COLUMN sorteio_qtd INT NOT NULL DEFAULT 0');
    return null;
});

passo('exercicios.embaralhar_alternativas', function () use ($pdo) {
    if (temColuna($pdo, 'exercicios', 'embaralhar_alternativas')) { return 'pulado'; }
    $pdo->exec(
        'ALTER TABLE exercicios ADD COLUMN embaralhar_alternativas TINYINT(1) NOT NULL DEFAULT 1'
    );
    return null;
});

// ------------------------------------------------------------
// 3. tentativa_questoes — a memória do que caiu
// ------------------------------------------------------------
passo('tabela tentativa_questoes', function () use ($pdo) {
    if (temTabela($pdo, 'tentativa_questoes')) { return 'pulado'; }
    $pdo->exec(
        'CREATE TABLE tentativa_questoes (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            tentativa_id INT NOT NULL,
            questao_id   INT NOT NULL,
            ordem        INT NOT NULL DEFAULT 1,
            UNIQUE KEY uniq_tentativa_questao (tentativa_id, questao_id),
            KEY idx_tq_questao (questao_id),
            CONSTRAINT fk_tq_tentativa FOREIGN KEY (tentativa_id)
              REFERENCES tentativas(id) ON DELETE CASCADE,
            CONSTRAINT fk_tq_questao FOREIGN KEY (questao_id)
              REFERENCES questoes(id) ON DELETE CASCADE
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    return null;
});

// ------------------------------------------------------------
// 4. Conferência final
// ------------------------------------------------------------
echo "\n";
$fixas = (int)$pdo->query('SELECT COUNT(*) FROM questoes WHERE exercicio_id IS NOT NULL')->fetchColumn();
$banco_ = (int)$pdo->query('SELECT COUNT(*) FROM questoes WHERE modulo_id IS NOT NULL')->fetchColumn();
$sorteio = (int)$pdo->query('SELECT COUNT(*) FROM exercicios WHERE sorteio_qtd > 0')->fetchColumn();

echo "Perguntas em lista fixa (como antes): {$fixas}\n";
echo "Perguntas no banco do módulo:         {$banco_}\n";
echo "Exercícios que sorteiam:              {$sorteio}\n";
echo "\nPronto. Nada existente mudou de comportamento.\n";
