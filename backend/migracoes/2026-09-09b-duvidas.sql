-- ============================================================
-- 2026-09-09b-duvidas.sql — O CHAT DE DÚVIDAS DO ALUNO COM O
-- PROFESSOR.
--
-- 26ª entrega. O aluno abre uma dúvida NA AULA, e ela vai para o
-- PROFESSOR DAQUELA DISCIPLINA responder. A conversa continua
-- dentro da própria dúvida, dos dois lados.
--
-- 🔑 AS TRÊS DECISÕES DELA QUE ESTE SQL CARREGA:
--   1. a dúvida nasce presa à AULA — quem responde já vê de qual
--      curso, módulo, disciplina e aula ela veio, sem o aluno
--      precisar explicar;
--   2. ela é DIRECIONADA ao professor da disciplina, não jogada
--      numa fila única. É por isso que a tabela `disciplinas`
--      ganha um dono;
--   3. o prazo de resposta é de 5 DIAS ÚTEIS, e a data limite é
--      GRAVADA na linha (ver o porquê lá embaixo).
--
-- ⚠️ ESCRITO SEM 'information_schema' DE PROPÓSITO: na hospedagem
-- da ETP o usuário do banco NÃO tem acesso a essa tabela do
-- sistema (#1044 - Acesso negado).
--
-- ⚠️ Roda em qualquer ordem em relação às outras migrações, mas
-- precisa das tabelas `disciplinas`, `aulas`, `usuarios` e
-- `unidades`, que já existem desde sempre.
--
-- ⚠️ RODAR DUAS VEZES: o ALTER dá erro #1060 ("Duplicate column
-- name") e os CREATE não dão nada (têm IF NOT EXISTS). O #1060
-- aqui é inofensivo — quer dizer que já foi rodado.
--
-- COMO RODAR NO cPanel:
--   phpMyAdmin → banco etp_ead → aba SQL → colar tudo → Executar
-- ============================================================


-- ------------------------------------------------------------
-- 1) QUEM RESPONDE POR CADA DISCIPLINA.
--
-- 🔑 Vazio é NORMAL e não é erro: é como toda disciplina nasce, e
-- é como TODAS ficam no minuto seguinte a esta migração. A dúvida
-- de uma disciplina sem professor não some — ela cai na fila da
-- COORDENAÇÃO, que sempre existe. Sem essa saída, a primeira
-- disciplina que alguém esquecesse de preencher engoliria as
-- perguntas dos alunos em silêncio.
--
-- 🔒 ON DELETE SET NULL, e isso importa: quando o professor sai
-- da escola e a conta dele é apagada, as disciplinas dele voltam
-- a ficar sem dono — e as dúvidas voltam para a coordenação em
-- vez de ficarem presas a uma conta que não existe mais.
-- ------------------------------------------------------------
ALTER TABLE disciplinas
  ADD COLUMN professor_id INT NULL AFTER ordem,
  ADD CONSTRAINT fk_disciplina_professor FOREIGN KEY (professor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL;


-- ------------------------------------------------------------
-- 2) A DÚVIDA — uma pergunta aberta pelo aluno, e a conversa
--    inteira que veio depois dela.
--
-- 🔑 POR QUE `disciplina_id`, `modulo_id` E `curso_id` FICAM
-- GRAVADOS AQUI, se dava pra descobrir tudo pela aula:
-- porque o conteúdo MUDA. O professor move a aula de disciplina,
-- desativa um módulo, reorganiza o curso — e a dúvida de três
-- meses atrás passaria a apontar para outro lugar, ou para lugar
-- nenhum. Quem respondeu, respondeu sobre a aula como ela era.
-- Gravar a origem é o que mantém a fila e o histórico honestos.
--
-- 🔑 E `prazo_em` É GRAVADO, não calculado na hora de mostrar.
-- São 5 dias ÚTEIS a partir da abertura: se a conta fosse feita
-- na leitura, mudar a regra um dia (feriado, 3 dias em vez de 5)
-- mudaria RETROATIVAMENTE o prazo de dúvidas antigas, e uma que
-- foi respondida no prazo viraria atrasada no relatório.
--
-- `respondida_em` guarda a PRIMEIRA resposta de quem é da escola.
-- É contra ela que o prazo é medido — o que vem depois é
-- conversa, e conversa não tem prazo.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS duvidas (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  unidade_id     INT          NOT NULL,
  matricula      VARCHAR(30)  NOT NULL,   -- quem perguntou
  aluno_nome     VARCHAR(200) NULL,       -- como estava na hora

  -- De onde a dúvida veio (ver o aviso acima).
  aula_id        INT          NULL,
  disciplina_id  INT          NULL,
  modulo_id      INT          NULL,
  curso_id       INT          NULL,

  -- 🔒 Congelado na abertura: é para ESTE professor que a dúvida
  -- foi endereçada. Trocar o dono da disciplina depois não
  -- reescreve o passado. NULL = foi para a coordenação.
  professor_id   INT          NULL,

  assunto        VARCHAR(200) NOT NULL,
  criada_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  prazo_em       DATE         NOT NULL,   -- 5 dias úteis depois
  respondida_em  DATETIME     NULL,       -- a 1ª resposta da escola
  fechada_em     DATETIME     NULL,       -- quando o assunto acabou

  KEY idx_duvida_fila (unidade_id, fechada_em, respondida_em),
  KEY idx_duvida_aluno (unidade_id, matricula),
  KEY idx_duvida_aula (aula_id),
  KEY idx_duvida_professor (professor_id),

  CONSTRAINT fk_duvida_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE CASCADE,
  -- ⚠️ SET NULL, não CASCADE: apagar uma aula não pode apagar a
  -- pergunta do aluno nem a resposta que o professor escreveu.
  CONSTRAINT fk_duvida_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE SET NULL,
  CONSTRAINT fk_duvida_disciplina FOREIGN KEY (disciplina_id)
    REFERENCES disciplinas(id) ON DELETE SET NULL,
  -- ⚠️ O MÓDULO E O CURSO TAMBÉM COM SET NULL, e não sem chave
  -- nenhuma: sem isto a dúvida ficaria guardando o número de um
  -- curso que não existe mais, e a tela mostraria um caminho
  -- pela metade em vez de dizer honestamente que o conteúdo saiu.
  CONSTRAINT fk_duvida_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE SET NULL,
  CONSTRAINT fk_duvida_curso FOREIGN KEY (curso_id)
    REFERENCES cursos(id) ON DELETE SET NULL,
  CONSTRAINT fk_duvida_professor FOREIGN KEY (professor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- 3) AS MENSAGENS da conversa.
--
-- `autor_tipo` diz de que lado veio: 'aluno' ou 'escola'. Quem é
-- da escola tem `autor_id` apontando para a conta; o aluno não
-- tem conta neste sistema (ele vem do Minhas Apostilas), então
-- fica identificado pela matrícula da própria dúvida.
--
-- 🔑 `autor_nome` é gravado JUNTO, e não buscado na hora de
-- mostrar: o aluno leu "respondido por Prof. Márcia", e é isso
-- que a conversa tem que continuar dizendo daqui a um ano, mesmo
-- que a conta dela seja apagada.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS duvida_mensagens (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  duvida_id  INT          NOT NULL,
  autor_tipo ENUM('aluno','escola') NOT NULL,
  autor_id   INT          NULL,          -- a conta, quando é da escola
  autor_nome VARCHAR(200) NULL,          -- como assinou, congelado
  texto      TEXT         NOT NULL,
  criada_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_msg_duvida (duvida_id, id),

  CONSTRAINT fk_msg_duvida FOREIGN KEY (duvida_id)
    REFERENCES duvidas(id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_autor FOREIGN KEY (autor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ------------------------------------------------------------
-- CONFERIR SE DEU CERTO
-- As três têm que responder. A primeira lista as disciplinas com
-- a coluna nova VAZIA (é o esperado); as outras duas devolvem 0.
-- ------------------------------------------------------------
-- SELECT id, modulo_id, titulo, professor_id FROM disciplinas ORDER BY id;
-- SELECT COUNT(*) AS duvidas FROM duvidas;
-- SELECT COUNT(*) AS mensagens FROM duvida_mensagens;


-- ------------------------------------------------------------
-- 🔥 NO MINUTO SEGUINTE A RODAR ISTO, NADA MUDA PARA NINGUÉM.
-- As duas tabelas nascem vazias e a coluna nova nasce vazia. O
-- chat só aparece quando os arquivos do sistema subirem — e as
-- dúvidas só começam a existir quando um aluno abrir a primeira.
-- ------------------------------------------------------------


-- ------------------------------------------------------------
-- SE PRECISAR DESFAZER
--
-- ⚠️ Isto APAGA as perguntas dos alunos e as respostas dos
-- professores. Não tem volta. Só rode junto com a volta dos
-- arquivos PHP antigos.
-- ------------------------------------------------------------
-- DROP TABLE IF EXISTS duvida_mensagens;
-- DROP TABLE IF EXISTS duvidas;
-- ALTER TABLE disciplinas DROP FOREIGN KEY fk_disciplina_professor;
-- ALTER TABLE disciplinas DROP COLUMN professor_id;
