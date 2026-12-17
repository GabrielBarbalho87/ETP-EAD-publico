-- ============================================================
-- 2026-08-27-login-unico.sql — O EAD PASSA A CONHECER AS CONTAS
-- DO MINHAS APOSTILAS.
--
-- É a MESMA migração do arquivo .php de mesmo nome, escrita para
-- o phpMyAdmin — que é como se mexe no banco do servidor, já que
-- lá não existe linha de comando.
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco NÃO tem acesso a essa tabela do
-- sistema (#1044 - Acesso negado). Em troca, esta versão NÃO pode
-- ser rodada duas vezes sem reclamar — ver "SE DER ERRO" no fim.
--
-- 🔑 POR QUE NÃO DÁ PRA APAGAR AS CONTAS ANTIGAS DAQUI:
-- cada aula, cada exercício e cada questão guarda QUEM CADASTROU,
-- apontando para a tabela usuarios. Apagar as contas apagaria a
-- autoria de todo o conteúdo já cadastrado. Por isso a conta
-- continua existindo — ela vira a IDENTIDADE da pessoa aqui
-- dentro — e esta migração só acrescenta um campo dizendo de qual
-- conta do Minhas Apostilas ela é o espelho.
--
-- NÃO apaga nada e NÃO mexe em nenhuma outra tabela.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- 1. apostilas_admin_id — o número da conta lá do outro sistema.
--
-- UNIQUE: duas contas daqui não podem espelhar a mesma conta de
-- lá. Sem essa trava, um tropeço no código criaria contas
-- duplicadas e o histórico ficaria espalhado entre elas.
--
-- Aceita vazio, e é assim que as contas ANTIGAS ficam — inclusive
-- a conta reserva do super. Elas continuam valendo; só ainda não
-- foram ligadas a ninguém do Minhas Apostilas. Vazio NÃO conta
-- para a regra do UNIQUE, então várias contas podem ficar sem
-- ligação ao mesmo tempo sem uma atrapalhar a outra.
-- ------------------------------------------------------------
ALTER TABLE usuarios
  ADD COLUMN apostilas_admin_id INT NULL AFTER role,
  ADD UNIQUE KEY uniq_apostilas_admin (apostilas_admin_id);


-- ------------------------------------------------------------
-- 2. Conferência — tem que aparecer a coluna apostilas_admin_id.
-- ------------------------------------------------------------
SHOW COLUMNS FROM usuarios;


-- ------------------------------------------------------------
-- 3. Quem tem conta hoje neste banco.
--
-- É esta lista que vai ser ADOTADA quando cada pessoa entrar pela
-- primeira vez pelo Minhas Apostilas com o mesmo nome de usuário.
--
-- ⚠️ SE NÃO APARECER NENHUMA LINHA COM cargo = 'super' E
-- situacao = 'ativa', PARE. Sem nenhum super ativo a CHAVE
-- RESERVA (/admin/login) não abre para ninguém — e ela é a única
-- entrada se a ponte falhar.
-- ------------------------------------------------------------
SELECT
  u.usuario,
  u.nome,
  u.role                                        AS cargo,
  IFNULL(un.nome, 'as tres unidades')           AS unidade,
  IF(u.ativo = 1, 'ativa', 'INATIVA')           AS situacao,
  IF(u.apostilas_admin_id IS NULL,
     'ainda nao ligada', 'ja ligada')           AS ligacao
FROM usuarios u
LEFT JOIN unidades un ON un.id = u.unidade_id
ORDER BY FIELD(u.role, 'super', 'unidade', 'professor'), u.usuario;


-- ============================================================
-- SE DER ERRO
--
--   "Duplicate column name 'apostilas_admin_id'"   (erro 1060)
--        → já tinha sido feito antes. Não é problema: apague o
--          comando 1 e rode só a conferência.
--
--   Qualquer outra mensagem → PARE e mostre o texto do erro.
-- ============================================================
