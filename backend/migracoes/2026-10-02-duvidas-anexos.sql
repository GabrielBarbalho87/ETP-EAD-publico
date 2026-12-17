-- ============================================================
-- 2026-10-02-duvidas-anexos.sql — ANEXO NO CHAT DE DÚVIDAS.
--
-- Pedido dela: o aluno E o professor poderem mandar um arquivo
-- na conversa (o print do erro, a foto do caderno, o PDF
-- corrigido).
--
-- As escolhas dela:
--   • PDF, Word e foto (JPG/PNG) — a mesma lista do material;
--   • 1 arquivo por mensagem, até 10 MB;
--   • o texto vira opcional QUANDO tem arquivo.
--
-- O anexo mora na própria mensagem (1 por mensagem), então são só
-- três colunas, todas NULL nas mensagens que não têm arquivo:
--   anexo_arquivo  → o nome SORTEADO no disco (a7f3...pdf)
--   anexo_nome     → o nome que a pessoa enviou, só pra mostrar
--   anexo_tamanho  → em bytes, pra tela escrever "1,2 MB"
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco não tem acesso a ela (#1044).
--
-- ⚠️ RODAR DUAS VEZES dá #1060 ("Duplicate column name"): quer
-- dizer que já foi rodado. Inofensivo.
--
-- 🔥 TEM QUE RODAR ANTES DE SUBIR OS PHP. O PHP novo lê essas
-- colunas em TODA conversa; sem elas, o chat inteiro dá erro.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================

ALTER TABLE duvida_mensagens
  ADD COLUMN anexo_arquivo VARCHAR(64)  NULL AFTER texto,
  ADD COLUMN anexo_nome    VARCHAR(255) NULL AFTER anexo_arquivo,
  ADD COLUMN anexo_tamanho INT          NULL AFTER anexo_nome;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO — as três colunas aparecem, vazias.
-- ------------------------------------------------------------
-- SELECT id, texto, anexo_arquivo, anexo_nome, anexo_tamanho FROM duvida_mensagens ORDER BY id DESC LIMIT 5;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER (só junto com a volta dos PHP antigos):
-- ------------------------------------------------------------
-- ALTER TABLE duvida_mensagens DROP COLUMN anexo_tamanho, DROP COLUMN anexo_nome, DROP COLUMN anexo_arquivo;
