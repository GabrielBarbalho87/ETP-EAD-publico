-- ============================================================
-- 2026-09-01b — A TURMA ENTRA NO EAD, E O PRAZO PASSA A NASCER
-- SOZINHO.
--
-- Três mudanças pedidas pela direção, na mesma leva:
--
--  1) O aluno passa a entrar no EAD JÁ COM PRAZO. Antes, a data de
--     entrada só existia se a secretaria digitasse — e enquanto ela
--     não digitasse, o módulo abria concluindo o anterior. Agora a
--     data nasce sozinha no primeiro acesso.
--
--  2) O EAD passa a saber a TURMA do aluno (Enfermagem 2026.2 …).
--     Ela vem do Sponte, no MESMO pacote de onde já vinha o curso
--     dele — nenhuma consulta nova, nenhum campo digitado.
--
--  3) A escola pode liberar um módulo PARA A TURMA INTEIRA, e a
--     liberação continua valendo para quem entrar depois.
--
-- ⚠️ ESTE SQL É O PRIMEIRO PASSO DO DEPLOY. O código novo lê estas
-- colunas e esta tabela; subir o PHP antes derrubaria a API.
--
-- 🔒 Rodar no banco `etp_ead`.
-- ============================================================


-- ------------------------------------------------------------
-- 1. A TURMA E O CURSO DO ALUNO
--
-- `turma_id` é o número da turma no Sponte — é por ele que a
-- liberação da turma funciona. O NOME vai junto por um motivo
-- prático: a secretaria não conhece a turma pelo número, e sem o
-- nome guardado aqui a tela teria que ligar pro Sponte só para
-- escrever "Enfermagem 2026.2" numa lista.
--
-- `curso_id` é o curso no banco DO EAD (não o do Sponte). Ele
-- existe para a tela conseguir listar os módulos daquele aluno
-- quando a secretaria for liberar um módulo pra ele: sem isso,
-- daria pra saber o nome do curso mas não quais módulos são dele.
-- ------------------------------------------------------------
ALTER TABLE alunos
  ADD COLUMN turma_id   INT          NULL AFTER curso_nome,
  ADD COLUMN turma_nome VARCHAR(200) NULL AFTER turma_id,
  ADD COLUMN curso_id   INT          NULL AFTER curso_nome;

ALTER TABLE alunos
  ADD KEY idx_aluno_turma (unidade_id, turma_id);


-- ------------------------------------------------------------
-- 2. O PRAZO RETROATIVO DE QUEM JÁ ENTROU
--
-- Quem já abriu as aulas alguma vez tem `primeiro_acesso` gravado,
-- mas nasceu sem `data_entrada` (na regra antiga, sem data = sem
-- prazo). Como o prazo passou a ser automático, essas pessoas
-- ficariam num limbo: seriam as únicas para sempre sem prazo
-- nenhum, sem ninguém perceber.
--
-- 🔑 `prazo_por` fica NULL de propósito. É ele que a tela usa para
-- dizer "data do primeiro acesso" em vez de "digitada por Fulano":
-- ninguém digitou esta, e a secretaria precisa saber disso para
-- confiar (ou não) na data que está vendo.
--
-- ⚠️ O `WHERE data_entrada IS NULL` é o que torna este UPDATE
-- seguro de rodar: ele não encosta em nenhuma data que a escola
-- já tenha digitado.
-- ------------------------------------------------------------
UPDATE alunos
   SET data_entrada = DATE(primeiro_acesso)
 WHERE data_entrada IS NULL
   AND primeiro_acesso IS NOT NULL;


-- ------------------------------------------------------------
-- 3. turma_liberacoes — LIBERAR UM MÓDULO PARA A TURMA INTEIRA.
--
-- A irmã da `modulo_liberacoes`, que faz o mesmo para UM aluno.
-- As duas existem porque resolvem coisas diferentes:
--
--   modulo_liberacoes → "a Adrielly veio da turma presencial"
--   turma_liberacoes  → "a turma de 2026.1 pode ir pro módulo 2"
--
-- 🔑 POR QUE ESTA TABELA GUARDA A TURMA, E NÃO A LISTA DE ALUNOS
-- DELA: porque a liberação tem que valer para quem entrar DEPOIS.
-- Se a escola liberasse copiando as matrículas de hoje para a
-- `modulo_liberacoes`, o aluno que abrisse o EAD pela primeira vez
-- amanhã encontraria o módulo fechado — e ninguém ligaria uma
-- coisa na outra. Guardando a TURMA, a regra continua valendo
-- sozinha.
--
-- O `turma_nome` é uma CÓPIA do nome de quando a liberação foi
-- feita. Serve para a tela mostrar de quem se trata mesmo que o
-- último aluno daquela turma saia do EAD e o nome suma da tabela
-- `alunos`. Quem manda de verdade é o `turma_id`.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS turma_liberacoes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id    INT          NOT NULL,
  unidade_id   INT          NOT NULL,
  turma_id     INT          NOT NULL,      -- o número da turma no Sponte
  turma_nome   VARCHAR(200) NULL,          -- cópia, só para a tela
  motivo       VARCHAR(255) NULL,          -- por que foi liberada
  liberado_por INT          NULL,          -- qual admin fez isso
  criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_liberacao_turma (modulo_id, unidade_id, turma_id),
  KEY idx_turma_lib (unidade_id, turma_id),
  CONSTRAINT fk_turma_lib_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  CONSTRAINT fk_turma_lib_admin FOREIGN KEY (liberado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
