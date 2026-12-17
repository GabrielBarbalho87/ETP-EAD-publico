-- ============================================================
-- 2026-11-17 — MINICURSO (34ª entrega)
--
-- Pedido dela: "faça esse cartão com o nome minicurso para quando
-- lançar o minicurso ele ir para aquele cartão e não se misturar
-- com as aulas do módulo".
--
-- O minicurso é um MÓDULO com uma marca. Por dentro é igual
-- (disciplinas, aulas, material, exercícios), e o que muda é só
-- como a regra trata ele. Decisões dela (17/11/2026):
--   • fica DENTRO de um curso: só os alunos daquele curso veem;
--   • é LIVRE: abre na hora, sem prazo e sem módulo anterior;
--   • NÃO entra na barrinha "Seu progresso" nem no "Continuar";
--   • aparece num cartão próprio, um por minicurso, embaixo dos
--     módulos, com a capa escrita MINICURSO.
--
-- 🔑 Zero pra todos os módulos que já existem: depois de rodar
-- isto, nada muda para nenhum aluno até alguém marcar um módulo
-- como minicurso no painel.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================

ALTER TABLE modulos
  ADD COLUMN minicurso TINYINT(1) NOT NULL DEFAULT 0 AFTER dias_para_abrir;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO
-- Tem que listar todos os módulos com minicurso = 0.
-- ------------------------------------------------------------
-- SELECT id, curso_id, numero, titulo, minicurso FROM modulos ORDER BY curso_id, ordem, id;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER
-- 🔑 Só junto com a volta dos arquivos PHP antigos: o código
-- desta entrega procura a coluna e quebra sem ela. Os minicursos
-- que existirem voltam a aparecer como módulos comuns.
-- ------------------------------------------------------------
-- ALTER TABLE modulos DROP COLUMN minicurso;
