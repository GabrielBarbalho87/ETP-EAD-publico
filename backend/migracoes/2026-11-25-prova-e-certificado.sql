-- ============================================================
-- 2026-11-25 — PROVA DO MINICURSO + CERTIFICADO (37ª entrega)
--
-- Pedido dela: "nos minicursos colocar provas para o aluno ser
-- aprovado e já receber seu certificado na própria plataforma".
--
-- Decisões dela (25/11/2026):
--   • aprovado = TODAS as aulas do minicurso assistidas E nota da
--     prova >= 6 (de 10). A prova só abre depois de assistir tudo;
--   • 2 tentativas (a regra de todo exercício). Reprovou nas duas
--     = reprovado de vez;
--   • o certificado traz carga horária, código de autenticidade e
--     a assinatura da direção (imagem). A nota NÃO aparece nele;
--   • o aluno baixa em PDF na própria plataforma.
--
-- 🔑 Nada muda para ninguém depois de rodar isto: nenhum exercício
-- vira prova e nenhum minicurso ganha carga horária até alguém
-- marcar no painel.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================

-- A carga horária do minicurso, em horas. Vazio = não informada
-- (o certificado sai sem a frase da carga horária).
ALTER TABLE modulos
  ADD COLUMN carga_horaria SMALLINT NULL DEFAULT NULL AFTER minicurso;

-- A marca "esta é a prova do minicurso". Só vale em módulo
-- minicurso, solta do módulo (sem aula), e uma por minicurso — quem
-- segura isso é o routes/exercicios.php.
ALTER TABLE exercicios
  ADD COLUMN prova TINYINT(1) NOT NULL DEFAULT 0 AFTER embaralhar_alternativas;

-- ------------------------------------------------------------
-- certificados — um por aluno por minicurso.
--
-- 🔑 É uma FOTOGRAFIA tirada na primeira vez que o aluno baixa:
-- nome, minicurso, curso, carga horária e data ficam copiados aqui.
-- Assim baixar de novo daqui a um ano dá o MESMO documento, mesmo
-- que o minicurso mude de nome — e a página pública de conferência
-- mostra exatamente o que está impresso no papel dele.
--
-- 📋 Sem FK de propósito (igual ao registro_admin): apagar o
-- minicurso não pode apagar o certificado que o aluno já recebeu.
-- O código continua conferindo.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS certificados (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  codigo           CHAR(14)     NOT NULL,      -- XXXX-XXXX-XXXX (o de autenticidade)
  modulo_id        INT          NOT NULL,
  exercicio_id     INT          NOT NULL,      -- a prova em que passou
  unidade_id       INT          NOT NULL,
  matricula        VARCHAR(30)  NOT NULL,
  aluno_nome       VARCHAR(160) NOT NULL,
  minicurso_titulo VARCHAR(160) NOT NULL,
  curso_nome       VARCHAR(200) NOT NULL,
  carga_horaria    SMALLINT     NULL,
  nota             DECIMAL(5,2) NOT NULL,      -- guardada, mas não impressa (decisão dela)
  nota_maxima      DECIMAL(5,2) NOT NULL,
  aprovado_em      DATE         NOT NULL,      -- o dia da prova em que passou
  emitido_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_certificado_codigo (codigo),
  UNIQUE KEY uq_certificado_aluno (modulo_id, unidade_id, matricula),
  KEY idx_certificado_unidade (unidade_id, emitido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO
-- As três têm que responder sem erro (a tabela vazia).
-- ------------------------------------------------------------
-- SELECT id, titulo, minicurso, carga_horaria FROM modulos WHERE minicurso = 1;
-- SELECT id, titulo, prova FROM exercicios WHERE prova = 1;
-- SELECT COUNT(*) FROM certificados;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER
-- 🔑 Só junto com a volta dos arquivos PHP antigos: o código
-- desta entrega procura as colunas e quebra sem elas.
-- ⚠️ Apagar a tabela apaga os certificados já emitidos (o aluno
-- baixa de novo, mas com CÓDIGO NOVO — o antigo deixa de conferir).
-- ------------------------------------------------------------
-- DROP TABLE certificados;
-- ALTER TABLE exercicios DROP COLUMN prova;
-- ALTER TABLE modulos DROP COLUMN carga_horaria;
