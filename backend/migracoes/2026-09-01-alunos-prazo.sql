-- ============================================================
-- 2026-09-01-alunos-prazo.sql — O MÓDULO PASSA A ABRIR POR TEMPO.
--
-- 5ª entrega da direção. Até aqui o módulo abria quando o aluno
-- concluía o anterior. Passa a abrir por PRAZO: 180 dias por
-- módulo, contados da data de entrada do aluno, acumulando.
--
-- 🔥 A DECISÃO QUE FAZ ESTA MIGRAÇÃO SER SEGURA:
-- a tabela nasce VAZIA, e aluno SEM data de entrada continua
-- funcionando EXATAMENTE como funciona hoje (o módulo abre
-- concluindo o anterior). Ou seja: no minuto seguinte a rodar
-- este SQL, NADA muda para ninguém. A regra nova só começa a
-- valer, um aluno de cada vez, quando a secretaria digitar a data
-- dele na tela nova de Alunos.
--
-- Sem isso, o deploy trancaria a escola inteira no primeiro
-- minuto — porque no dia D nenhum aluno tem data cadastrada.
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco NÃO tem acesso a essa tabela do
-- sistema (#1044 - Acesso negado).
--
-- ⚠️ NÃO apaga nada e NÃO altera nenhuma tabela existente. Só
-- cria uma tabela nova. Desfazer é um DROP TABLE (no fim).
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- A tabela nova: quem o EAD conhece, e o prazo de cada um.
--
-- Ela faz duas coisas que andam juntas:
--
-- 1) GUARDA QUEM ENTRA. O EAD não tinha cadastro de aluno nenhum
--    (o aluno vem do Minhas Apostilas, e o nome dele era usado
--    pra escrever "Olá, Maria" e jogado fora). Sem isso a
--    secretaria só conseguia mexer num aluno digitando a
--    matrícula de cor — e um dígito errado passava em silêncio.
--    Quem preenche é o próprio sistema, na entrada do aluno.
--
-- 2) GUARDA O PRAZO: `data_entrada` é de onde o relógio conta e
--    `dias_por_modulo` é o intervalo (vazio = o padrão, 180).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alunos (
  id              INT          AUTO_INCREMENT PRIMARY KEY,
  unidade_id      INT          NOT NULL,
  matricula       VARCHAR(30)  NOT NULL,

  -- O que o EAD aprende sozinho, na entrada do aluno.
  nome            VARCHAR(200) NULL,
  curso_nome      VARCHAR(200) NULL,
  primeiro_acesso DATETIME     NULL,   -- vira a data de entrada SUGERIDA
  ultimo_acesso   DATETIME     NULL,

  -- O que a escola decide. VAZIO = sem prazo = regra antiga.
  data_entrada    DATE         NULL,
  dias_por_modulo INT          NULL,
  prazo_por       INT          NULL,
  prazo_em        DATETIME     NULL,

  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uniq_aluno (unidade_id, matricula),
  KEY idx_aluno_nome (unidade_id, nome),
  CONSTRAINT fk_aluno_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE CASCADE,
  CONSTRAINT fk_aluno_prazo_por FOREIGN KEY (prazo_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO
-- Rode isto depois. Tem que devolver uma linha com 0 alunos —
-- a tabela existe e está vazia, que é o esperado.
-- ------------------------------------------------------------
-- SELECT COUNT(*) AS alunos_cadastrados FROM alunos;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER
--
-- ⚠️ Isto apaga as datas que a secretaria já tiver digitado. Com
-- a tabela fora, TODOS os alunos voltam a abrir os módulos
-- concluindo o anterior — que é a regra de antes desta entrega.
--
-- Para tirar o prazo de UM aluno só, não precisa disto: a própria
-- tela tem o botão "tirar prazo".
-- ------------------------------------------------------------
-- DROP TABLE IF EXISTS alunos;
