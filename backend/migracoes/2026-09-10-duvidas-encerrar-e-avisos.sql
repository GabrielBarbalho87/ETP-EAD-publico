-- ============================================================
-- 2026-09-10-duvidas-encerrar-e-avisos.sql — DOIS AJUSTES NO
-- CHAT DE DÚVIDAS, pedidos por ela depois de testar a 26ª.
--
--   1. O ALUNO TAMBÉM ENCERRA a dúvida, não só a escola. A fila
--      precisa saber QUEM encerrou pra escrever "Encerrada pelo
--      aluno" — é por isso que nasce `fechada_por`.
--
--   2. O AVISO DE RESPOSTA NOVA pro aluno (a bolinha no menu). Pra
--      saber o que é "novo", o sistema precisa lembrar até onde ele
--      já leu — é o `aluno_leu_ate`: o número da última mensagem
--      que existia quando ele abriu a conversa.
--
--   (O aviso da ESCOLA não precisa de coluna: ele conta as dúvidas
--    esperando resposta, e isso o banco já sabe.)
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco não tem acesso a ela (#1044).
--
-- ⚠️ RODAR DUAS VEZES dá #1060 ("Duplicate column name"): quer
-- dizer que já foi rodado. Inofensivo.
--
-- 🔥 TEM QUE RODAR ANTES DE SUBIR OS PHP. Os PHP novos gravam
-- nessas colunas; sem elas, encerrar e abrir conversa dão erro.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- `fechada_por`: 'aluno' ou 'escola'. NULL enquanto está aberta.
-- As dúvidas encerradas ANTES disto ficam NULL — e naquela época
-- só a escola encerrava, então o sistema lê NULL como "escola".
--
-- `aluno_leu_ate`: nasce 0 em TODAS as dúvidas, inclusive nas que
-- já existem. 🔑 De propósito: uma resposta que o aluno ainda não
-- abriu TEM que aparecer como nova. Errar pro lado de avisar a
-- mais é melhor que esconder uma resposta.
-- ------------------------------------------------------------
ALTER TABLE duvidas
  ADD COLUMN fechada_por   ENUM('aluno','escola') NULL AFTER fechada_em,
  ADD COLUMN aluno_leu_ate INT NOT NULL DEFAULT 0 AFTER fechada_por;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO — as duas colunas novas aparecem, com
-- fechada_por vazio e aluno_leu_ate 0.
-- ------------------------------------------------------------
-- SELECT id, fechada_em, fechada_por, aluno_leu_ate FROM duvidas ORDER BY id;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER (só junto com a volta dos PHP antigos):
-- ------------------------------------------------------------
-- ALTER TABLE duvidas DROP COLUMN aluno_leu_ate, DROP COLUMN fechada_por;
