-- ============================================================
-- 2026-08-27-limite-tentativas.sql — O ALUNO FAZ O EXERCÍCIO
-- NO MÁXIMO 2 VEZES.
--
-- Até aqui ele podia refazer à vontade.
--
-- 🔑 O QUE ESTA MIGRAÇÃO FAZ, E O QUE ELA NÃO FAZ:
-- ela NÃO cria coluna nenhuma. A coluna `tentativas_max` já
-- existe na tabela `exercicios` desde o começo do sistema — ela
-- só nunca foi usada, e todo exercício foi criado com o valor 0,
-- que neste sistema quer dizer "à vontade".
--
-- O que ela faz é trocar esses 0 por 2, para que a regra valha
-- também nos exercícios que já estavam cadastrados. Os que forem
-- criados daqui pra frente já nascem com 2 (ver a constante
-- EXERCICIOS_TENTATIVAS em routes/exercicios.php).
--
-- ⚠️ NÃO apaga nada, não mexe em nota, não mexe em tentativa
-- nenhuma que já foi respondida. E PODE ser rodada duas vezes:
-- na segunda ela não acha mais nenhum 0 e não faz nada.
--
-- ⚠️ EFEITO EM QUEM JÁ RESPONDEU MAIS DE 2 VEZES: esse aluno
-- simplesmente não consegue mais refazer. As notas dele ficam
-- todas guardadas e a melhor continua valendo — nada é perdido.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- 1. Antes: quantos exercícios estão sem limite hoje?
--    (guarde este número: é quantos a linha 2 deve mudar)
-- ------------------------------------------------------------
SELECT
  COUNT(*)                                   AS exercicios_no_total,
  SUM(tentativas_max = 0)                    AS sem_limite_hoje,
  SUM(tentativas_max = 2)                    AS ja_com_2
FROM exercicios;


-- ------------------------------------------------------------
-- 2. A mudança.
--
-- O "WHERE tentativas_max = 0" não é enfeite: sem ele, um
-- exercício que um dia tivesse um limite diferente de propósito
-- seria atropelado. Só mexe em quem está sem limite nenhum.
-- ------------------------------------------------------------
UPDATE exercicios
   SET tentativas_max = 2
 WHERE tentativas_max = 0;


-- ------------------------------------------------------------
-- 3. Depois: a conferência.
--    "sem_limite_agora" tem que ser 0.
-- ------------------------------------------------------------
SELECT
  COUNT(*)                                   AS exercicios_no_total,
  SUM(tentativas_max = 0)                    AS sem_limite_agora,
  SUM(tentativas_max = 2)                    AS com_2_tentativas
FROM exercicios;
