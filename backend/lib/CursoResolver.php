<?php
// ============================================================
// CursoResolver.php — Liga o curso do aluno (vindo do Sponte) ao
// curso cadastrado no banco, usando o CURSO_ID DO SPONTE (exato).
// Sem adivinhação por nome.
// ============================================================

class CursoResolver
{
    // Recebe o id da unidade e o CursoID do Sponte; devolve
    // ['id' => ..., 'nome' => ...] do curso no nosso banco, ou null
    // se aquele curso ainda não estiver cadastrado/ativo.
    public static function porSponteId(int $unidadeId, int $sponteCursoId): ?array
    {
        if ($sponteCursoId <= 0) return null;

        $pdo  = Database::conn();
        $stmt = $pdo->prepare(
            'SELECT id, nome
               FROM cursos
              WHERE unidade_id = ? AND sponte_curso_id = ? AND ativo = 1
              LIMIT 1'
        );
        $stmt->execute([$unidadeId, $sponteCursoId]);
        $row = $stmt->fetch();

        return $row ? ['id' => (int)$row['id'], 'nome' => $row['nome']] : null;
    }

    // ------------------------------------------------------------
    // 📌 08/12/2026 — ALUNO COM MAIS DE UM CURSO VIGENTE.
    // Recebe a lista do SponteClient::getCursosVigentes e devolve os
    // cursos que existem aqui, sem repetir, cada um com a sua turma:
    //   [ ['id'=>, 'nome'=>, 'turma_id'=>, 'turma_nome'=>], ... ]
    //
    // 🔑 O PRIMEIRO DA LISTA É O PRINCIPAL: o que tem módulo comum
    // (não-minicurso). É ele que vai pra barrinha de progresso, pro
    // "Continuar" e pro cadastro do aluno. Sem isso, a aluna com
    // Enfermagem + minicurso caía no minicurso só porque o Sponte
    // mandou esse contrato primeiro.
    // ------------------------------------------------------------
    public static function variosPorSponte(int $unidadeId, array $vigentes): array
    {
        $cursos = [];
        foreach ($vigentes as $v) {
            $c = self::porSponteId($unidadeId, (int)($v['curso_id'] ?? 0));
            if (!$c || isset($cursos[$c['id']])) continue;
            $cursos[$c['id']] = $c + [
                'turma_id'   => $v['turma_id']   ?? null,
                'turma_nome' => $v['turma_nome'] ?? null,
            ];
        }
        $cursos = array_values($cursos);
        if (count($cursos) < 2) return $cursos;

        $comModulo = Database::conn()->prepare(
            'SELECT COUNT(*) FROM modulos WHERE curso_id = ? AND ativo = 1 AND minicurso = 0'
        );
        foreach ($cursos as $i => $c) {
            $comModulo->execute([$c['id']]);
            if ((int)$comModulo->fetchColumn() > 0) {
                if ($i > 0) {
                    array_splice($cursos, $i, 1);
                    array_unshift($cursos, $c);
                }
                break;
            }
        }
        return $cursos;
    }
}
