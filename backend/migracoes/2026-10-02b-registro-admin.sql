-- ============================================================
-- 2026-10-02b-registro-admin.sql — O HISTÓRICO DO PAINEL.
--
-- Pedido dela: "um log para cada alteração que o usuário de
-- administrador fizer". As escolhas dela:
--   • registra TODOS do painel (super, coordenação, professor);
--   • só o SUPER-ADMIN vê (tela "Histórico");
--   • cada linha diz quem, quando, o quê e onde;
--   • guarda 1 ANO — o mais velho é apagado sozinho.
--
-- 🔑 SEM CHAVE ESTRANGEIRA, de propósito: o histórico tem que
-- sobreviver ao que ele registra. "Excluiu o módulo X" perderia o
-- sentido se apagar o módulo apagasse a linha — e apagar a conta
-- de alguém não pode apagar o que essa pessoa fez. Por isso o
-- nome da pessoa, da unidade e do item ficam COPIADOS na linha.
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO (#1044 na
-- hospedagem). Rodar duas vezes não faz nada (IF NOT EXISTS).
--
-- 🔥 RODAR ANTES DE SUBIR OS PHP. Sem a tabela o painel continua
-- funcionando (a gravação do histórico nunca derruba o pedido),
-- mas nada fica registrado e a tela "Histórico" dá erro.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================

CREATE TABLE IF NOT EXISTS registro_admin (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  usuario_id   INT          NULL,          -- a conta (pode ter sido apagada depois)
  usuario_nome VARCHAR(120) NULL,          -- como estava no dia
  cargo        VARCHAR(20)  NULL,          -- super | unidade | professor
  unidade_id   INT          NULL,
  unidade_nome VARCHAR(60)  NULL,
  acao         VARCHAR(200) NOT NULL,      -- "Editou a aula"
  item         VARCHAR(255) NULL,          -- "Sistema circulatório"
  detalhe      VARCHAR(255) NULL,          -- "aluno: Maria (mat. 123)"
  metodo       VARCHAR(10)  NOT NULL,
  rota         VARCHAR(200) NOT NULL,
  ip           VARCHAR(45)  NULL,

  KEY idx_reg_quando  (criado_em),
  KEY idx_reg_quem    (usuario_id, criado_em),
  KEY idx_reg_unidade (unidade_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO — a tabela aparece, vazia.
-- ------------------------------------------------------------
-- SELECT * FROM registro_admin ORDER BY id DESC LIMIT 20;


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER (só junto com a volta dos PHP antigos):
-- ------------------------------------------------------------
-- DROP TABLE registro_admin;
