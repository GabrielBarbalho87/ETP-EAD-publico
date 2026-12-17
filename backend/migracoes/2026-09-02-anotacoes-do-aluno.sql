-- ============================================================
-- 2026-09-02 — O CADERNO DO ALUNO.
--
-- Pedido dela: *"em cada aula eu quero um espaço de anotação para
-- o aluno, uma caixa para o aluno fazer a anotação da aula"*.
--
-- 🔒 A ANOTAÇÃO É PRIVADA. Só o próprio aluno lê e escreve a
-- dele. Não existe tela de professor nem de coordenação para
-- isto, e é de propósito: caderno que alguém pode ler deixa de
-- ser caderno. O aluno anotaria o que fica bem, não o que ele
-- precisa lembrar — e aí a caixa não serve pra nada.
--
-- ⚠️ Rodar no banco `etp_ead`.
-- ============================================================

CREATE TABLE IF NOT EXISTS aula_anotacoes (
  id            INT AUTO_INCREMENT PRIMARY KEY,

  aula_id       INT          NOT NULL,

  -- 📋 A dupla (unidade, matrícula) é como o aluno é identificado
  -- em TODO o sistema — ele não mora neste banco, mora no Sponte.
  -- É a mesma chave de `aula_progresso` e `tentativas`.
  unidade_id    INT          NOT NULL,
  matricula     VARCHAR(30)  NOT NULL,

  -- MEDIUMTEXT e não TEXT: TEXT para em 64 KB, e um aluno que use
  -- a caixa o semestre inteiro numa aula longa chegaria lá. O
  -- limite de verdade é o do código (ver ALUNO_ANOTACAO_MAX), que
  -- avisa na tela em vez de cortar o texto no meio calado.
  texto         MEDIUMTEXT   NULL,

  criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                             ON UPDATE CURRENT_TIMESTAMP,

  -- 🔑 UMA anotação por aluno por aula. É o que faz o salvar
  -- automático poder ser um INSERT ... ON DUPLICATE KEY UPDATE:
  -- a tela grava a cada pausa na digitação e nunca precisa saber
  -- se já existia linha ou não.
  UNIQUE KEY uniq_anotacao (aula_id, unidade_id, matricula),

  -- ⚠️ CASCADE: apagar a aula leva as anotações junto. É a mesma
  -- regra do progresso e das respostas — não faz sentido guardar
  -- anotação de uma aula que não existe mais, e o professor já é
  -- avisado de quanta coisa some ao apagar uma aula.
  CONSTRAINT fk_anotacao_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
