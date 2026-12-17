-- ============================================================
-- 2026-08-29-disciplinas.sql — NASCE A DISCIPLINA.
--
-- O curso passa de  Curso → Módulo → Aula
--             para  Curso → Módulo → Disciplina → Aula.
--
-- 🔑 A DECISÃO QUE FAZ ESTA MIGRAÇÃO SER SEGURA:
-- a coluna `aulas.modulo_id` CONTINUA EXISTINDO e continua sendo
-- preenchida. A disciplina entra ao lado dela, não no lugar dela.
--
-- Por que isso importa: hoje o banco de questões, os exercícios,
-- as notas e o progresso todos se penduram no `modulo_id`. Se a
-- aula passasse a pertencer só à disciplina, TODAS essas consultas
-- teriam que mudar de uma vez — e cada uma delas é código que já
-- está no ar e aprovado. Do jeito que está aqui, a mudança é
-- ADITIVA: o que já funciona continua funcionando sozinho.
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco NÃO tem acesso a essa tabela do
-- sistema (#1044 - Acesso negado). Ver "SE DER ERRO" no fim.
--
-- ⚠️ NÃO apaga nada. NÃO mexe em aula nenhuma que já existe: toda
-- aula cadastrada hoje fica com disciplina VAZIA, e vazio quer
-- dizer "aula solta no módulo, como sempre foi".
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- 1. A tabela nova.
--
-- `ordem` é o que decide quem vem antes — e, como a disciplina 2
-- só abre depois de cursada a 1, esta coluna é o que sustenta o
-- cadeado. Não é enfeite de tela.
--
-- ON DELETE CASCADE: apagar o módulo leva as disciplinas junto,
-- igual já acontece com as aulas.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS disciplinas (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id  INT          NOT NULL,
  titulo     VARCHAR(160) NOT NULL,
  descricao  TEXT         NULL,
  ordem      INT          NOT NULL DEFAULT 1,
  ativo      TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  criado_por INT          NULL,
  KEY idx_disciplina_modulo (modulo_id, ordem),
  CONSTRAINT fk_disciplina_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  CONSTRAINT fk_disciplina_autor FOREIGN KEY (criado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- 2. A aula passa a poder morar numa disciplina.
--
-- 🔑 ACEITA VAZIO DE PROPÓSITO, e isso é a rede de segurança da
-- alteração inteira: toda aula que já existe fica com este campo
-- vazio, e o sistema entende vazio como "aula solta no módulo,
-- funcionando como sempre funcionou". Nada precisa ser migrado no
-- dia do deploy, e o conteúdo de Administração e Enfermagem
-- continua no ar sem ninguém tocar nele.
--
-- ON DELETE SET NULL: se a disciplina for apagada, as aulas dela
-- NÃO somem — elas voltam a ser aulas soltas do módulo. Apagar
-- uma caixa não pode apagar o que estava dentro.
-- ------------------------------------------------------------
ALTER TABLE aulas
  ADD COLUMN disciplina_id INT NULL AFTER modulo_id,
  ADD KEY idx_aula_disciplina (disciplina_id, ordem),
  ADD CONSTRAINT fk_aula_disciplina FOREIGN KEY (disciplina_id)
    REFERENCES disciplinas(id) ON DELETE SET NULL;


-- ------------------------------------------------------------
-- 3. Conferência.
--    Na primeira lista tem que aparecer `disciplina_id`.
--    A segunda tem que devolver 0 — nenhuma aula foi mexida.
-- ------------------------------------------------------------
SHOW COLUMNS FROM aulas;

SELECT
  COUNT(*)                                AS aulas_no_total,
  SUM(disciplina_id IS NOT NULL)          AS ja_em_disciplina,
  SUM(disciplina_id IS NULL)              AS soltas_no_modulo
FROM aulas;


-- ============================================================
-- SE DER ERRO
--
--   "Duplicate column name 'disciplina_id'"        (erro 1060)
--        → já tinha sido feito antes. Não é problema: apague o
--          comando 2 e rode só as conferências.
--
--   "Table 'disciplinas' already exists"
--        → não acontece: o comando 1 tem IF NOT EXISTS.
--
--   Qualquer outra mensagem → PARE e mostre o texto do erro.
-- ============================================================
