<?php
// ============================================================
// Duvidas.php — A REGRA DO CHAT DE DÚVIDAS.
//
// 📌 Nasceu em 09/09/2026 com a 26ª entrega: o aluno tira dúvida
// da aula com o professor, dentro da plataforma.
//
// Este arquivo responde três perguntas, e só elas:
//
//   1. "Até quando esta dúvida tem que ser respondida?"
//   2. "Para QUEM esta dúvida vai?"
//   3. "Quem pode ver esta dúvida?"
//
// O resto — abrir, listar, responder — mora em routes/duvidas.php.
// A regra fica separada porque três telas diferentes dependem
// dela (a do aluno, a fila de quem responde e a conversa), e três
// cópias de uma regra de prazo divergem em um mês.
//
// ------------------------------------------------------------
// 🔑 PARA QUEM A DÚVIDA VAI (decisão dela, 09/09/2026)
//
// Para o PROFESSOR DAQUELA DISCIPLINA — não para uma fila única.
// A disciplina passou a ter dono (`disciplinas.professor_id`).
//
// ⚠️ E A SAÍDA PARA QUANDO NÃO TEM DONO, que é o caso de TODAS as
// disciplinas no dia em que isto entra no ar: a dúvida vai para a
// COORDENAÇÃO. Sem essa saída, a primeira disciplina que alguém
// esquecesse de preencher engoliria as perguntas dos alunos em
// silêncio — sem erro, sem aviso, sem ninguém perceber. Aluno
// esperando resposta que nunca vem é o pior defeito possível
// nesta entrega, porque ele não parece um defeito.
//
// ------------------------------------------------------------
// 🔑 QUEM VÊ O QUÊ
//
//   • ALUNO       → só as dúvidas DELE. A conversa é dele com a
//                   escola, não um fórum: colega nenhum lê.
//   • PROFESSOR   → as dúvidas endereçadas a ele.
//   • COORDENAÇÃO → TODAS as da unidade. É ela que cobra o que
//                   está atrasado, e não dá pra cobrar o que não
//                   se enxerga.
//   • SUPER       → todas, da unidade em que estiver trabalhando.
// ============================================================

class Duvidas
{
    // ------------------------------------------------------------
    // Quantos DIAS ÚTEIS a escola tem para responder.
    //
    // 📌 09/09/2026 — a direção pediu 3 e ela corrigiu para 5
    // antes de ir ao ar. O número mora aqui sozinho: a conta do
    // prazo, o texto que o aluno lê e a marca de atrasada saem
    // todos deste mesmo lugar.
    // ------------------------------------------------------------
    public const DIAS_PARA_RESPONDER = 5;

    // ------------------------------------------------------------
    // prazoDe — a data limite de uma dúvida aberta em tal dia.
    //
    // 🔑 DIAS ÚTEIS: sábado e domingo não contam. Uma pergunta
    // feita na sexta não pode vencer na quarta com o professor
    // tendo tido três dias de trabalho.
    //
    // ⚠️ FERIADO O SISTEMA NÃO CONHECE, e isso é de propósito:
    // feriado municipal muda de cidade pra cidade (são três
    // unidades) e de ano pra ano. Uma tabela de feriados que
    // ninguém atualiza é pior que não ter nenhuma — ela erra em
    // silêncio no ano seguinte. Se um dia a escola quiser, é uma
    // tabela nova e uma linha aqui.
    //
    // 🕒 O "hoje" vem da Trilha, que carrega o fuso da escola. O
    // relógio do servidor de hospedagem está 5 horas à frente, e
    // sem isto uma dúvida aberta às 20h de Pernambuco nasceria
    // com o prazo de um dia a menos.
    // ------------------------------------------------------------
    public static function prazoDe(?string $dia = null): string
    {
        $data = new DateTimeImmutable($dia ?? Trilha::hoje());
        $faltam = self::DIAS_PARA_RESPONDER;

        while ($faltam > 0) {
            $data = $data->modify('+1 day');
            // 6 = sábado, 7 = domingo (ISO-8601).
            if ((int)$data->format('N') <= 5) {
                $faltam--;
            }
        }

        return $data->format('Y-m-d');
    }

    // ------------------------------------------------------------
    // atrasada — o prazo já passou e ninguém respondeu?
    //
    // 📌 10/09/2026: o prazo passou a valer para CADA mensagem nova
    // do aluno, não só para a primeira. Quem liga e desliga o
    // relógio é o duvidas_gravar_mensagem (routes/duvidas.php):
    // resposta da escola carimba `respondida_em`; o aluno voltando
    // a escrever apaga o carimbo e grava um `prazo_em` novo.
    //
    // Por isso a conta aqui não mudou: "sem resposta, aberta e
    // com o prazo vencido". Ela sempre olha a pergunta DA VEZ.
    // ------------------------------------------------------------
    public static function atrasada(array $duvida): bool
    {
        if (!empty($duvida['respondida_em']) || !empty($duvida['fechada_em'])) {
            return false;
        }

        return Trilha::hoje() > (string)$duvida['prazo_em'];
    }

    // ------------------------------------------------------------
    // donoDaDisciplina — quem responde por esta disciplina.
    //
    // Devolve null quando ninguém foi definido, e aí a dúvida vai
    // para a coordenação (ver o aviso no topo do arquivo).
    //
    // 🔒 Confere também se a conta ainda está ATIVA. Um professor
    // desligado costuma ser desativado antes de ser apagado —
    // endereçar dúvida nova a ele seria mandar a pergunta para uma
    // caixa que ninguém abre.
    // ------------------------------------------------------------
    // ------------------------------------------------------------
    // 📌 08/12/2026 — donoDoModulo: quem responde pelo MINICURSO
    // (módulo). Usado quando a aula não tem disciplina, ou a
    // disciplina não tem dono. Mesma regra de conta ATIVA.
    // ------------------------------------------------------------
    public static function donoDoModulo(int $moduloId): ?int
    {
        $stmt = Database::conn()->prepare(
            'SELECT u.id FROM modulos m
               JOIN usuarios u ON u.id = m.professor_id AND u.ativo = 1
              WHERE m.id = ?'
        );
        $stmt->execute([$moduloId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    // 📌 08/12/2026 — esta conta pode responder dúvidas NESTA unidade?
    // (professor/coordenação da unidade, ou coordenador que trabalha nela)
    public static function podeResponder(int $usuarioId, int $unidadeId): bool
    {
        $stmt = Database::conn()->prepare(
            "SELECT id FROM usuarios
              WHERE id = ? AND ativo = 1
                AND (
                      (role IN ('professor', 'unidade') AND (unidade_id = ? OR unidade_id IS NULL))
                   OR (role = 'coordenador' AND EXISTS (SELECT 1 FROM usuario_unidades uu
                                                          WHERE uu.usuario_id = usuarios.id AND uu.unidade_id = ?))
                    )"
        );
        $stmt->execute([$usuarioId, $unidadeId, $unidadeId]);
        return $stmt->fetchColumn() !== false;
    }

    public static function donoDaDisciplina(?int $disciplinaId): ?int
    {
        if ($disciplinaId === null || $disciplinaId <= 0) {
            return null;
        }

        $stmt = Database::conn()->prepare(
            'SELECT u.id
               FROM disciplinas d
               JOIN usuarios u ON u.id = d.professor_id AND u.ativo = 1
              WHERE d.id = ?'
        );
        $stmt->execute([$disciplinaId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    // ------------------------------------------------------------
    // ehSoDoProfessor — este crachá vê SÓ o que é dele?
    //
    // Professor vê as dúvidas endereçadas a ele. Coordenação e
    // super veem a unidade inteira, porque são eles que cobram.
    // ------------------------------------------------------------
    public static function ehSoDoProfessor(array $payload): bool
    {
        // 📌 08/12/2026 — o coordenador também (decisão dela: "só as
        // encaminhadas a ele", como o professor).
        return in_array($payload['adminRole'] ?? '', ['professor', 'coordenador'], true);
    }

    // ------------------------------------------------------------
    // formatar — uma dúvida do jeito que as telas esperam.
    //
    // $paraAluno = true tira o que é de dentro de casa (para quem
    // a dúvida foi endereçada) e acrescenta o que só interessa a
    // ele (o prazo escrito).
    // ------------------------------------------------------------
    public static function formatar(array $d, bool $paraAluno = false): array
    {
        $atrasada = self::atrasada($d);

        $item = [
            'id'            => (int)$d['id'],
            'assunto'       => $d['assunto'],
            'criada_em'     => $d['criada_em'],
            'prazo_em'      => $d['prazo_em'],
            'respondida_em' => $d['respondida_em'],
            'fechada_em'    => $d['fechada_em'],
            // Quem encerrou (10/09/2026). As encerradas antes de a
            // coluna existir vêm vazias — e naquela época só a
            // escola encerrava.
            'fechada_por'   => $d['fechada_em'] === null ? null : ($d['fechada_por'] ?? 'escola'),
            'atrasada'      => $atrasada,

            // De onde ela veio. Vem sempre, e os títulos são os de
            // AGORA — se a aula tiver sido apagada, o campo vem
            // nulo e a tela diz "aula removida" em vez de sumir
            // com a dúvida.
            'curso'         => $d['curso_nome'] ?? null,
            'modulo'        => $d['modulo_titulo'] ?? null,
            'disciplina'    => $d['disciplina_titulo'] ?? null,
            'aula'          => $d['aula_titulo'] ?? null,
            'aula_id'       => $d['aula_id'] !== null ? (int)$d['aula_id'] : null,

            'mensagens'     => (int)($d['total_mensagens'] ?? 0),
        ];

        if ($paraAluno) {
            // O aluno não precisa saber o nome de quem ficou
            // responsável — ele precisa saber se já responderam.
            $item['respondida'] = !empty($d['respondida_em']);
            // 🔔 (10/09/2026) Resposta que ele ainda não abriu: a
            // última mensagem da escola é mais nova que a última
            // que existia quando ele leu a conversa.
            $item['nova_resposta'] =
                (int)($d['ultima_da_escola'] ?? 0) > (int)($d['aluno_leu_ate'] ?? 0);
            return $item;
        }

        $item['aluno']      = $d['aluno_nome'];
        $item['matricula']  = $d['matricula'];
        $item['professor']  = $d['professor_nome'] ?? null;
        // Verdadeiro = ninguém foi definido para a disciplina e
        // ela caiu na coordenação. A fila mostra isso escrito,
        // senão a coordenação não entende por que a dúvida está
        // com ela.
        $item['sem_dono']   = $d['professor_id'] === null;

        return $item;
    }
}
