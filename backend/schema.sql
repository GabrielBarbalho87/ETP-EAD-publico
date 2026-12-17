-- ============================================================
-- schema.sql — A PLANTA DA CASA (o desenho do banco de dados).
--
-- O que é um banco de dados? Imagina um armário gigante cheio de
-- gavetas. Cada GAVETA guarda um tipo de coisa: uma gaveta só de
-- alunos, outra só de aulas, outra só de notas.
--
-- Em banco de dados a gente chama a gaveta de TABELA.
-- Cada papelzinho dentro da gaveta é uma LINHA.
-- Cada informação do papelzinho é uma COLUNA.
--
-- Este arquivo é a lista de instruções pra montar o armário vazio.
-- Rodar UMA vez, quando o sistema é instalado.
--
-- Como rodar em produção (cPanel):
--   phpMyAdmin -> escolher o banco -> aba SQL -> colar isto -> Executar
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- PARTE 1 — QUEM É QUEM
-- ============================================================

-- ------------------------------------------------------------
-- unidades — as escolas da ETP (Vitória, Candeias, Gravatá).
-- Tudo no sistema pertence a uma unidade. É a divisória do armário:
-- ninguém de uma unidade enxerga a gaveta da outra.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS unidades (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nome   VARCHAR(60)  NOT NULL,
  ativo  TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uniq_unidade_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- usuarios — os ADMINISTRADORES (direção, coordenação, professor).
-- O ALUNO NÃO ENTRA AQUI! O aluno vem do Sponte, não deste banco.
--
-- 🔒 SEGURANÇA: a coluna chama senha_hash, não "senha", de propósito.
-- Nós NUNCA guardamos a senha escrita. Guardamos um embaralhado dela
-- que não tem volta (bcrypt). Se um ladrão roubar o banco inteiro,
-- ele leva um monte de embaralhado que não serve pra fazer login.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  unidade_id  INT          NULL,          -- NULL = super-admin (manda nas 3)
  usuario     VARCHAR(60)  NOT NULL,
  senha_hash  VARCHAR(255) NOT NULL,      -- 🔒 embaralhado, nunca a senha
  nome        VARCHAR(120) NOT NULL,
  role        ENUM('super','unidade','professor','coordenador') NOT NULL DEFAULT 'unidade',
  ativo       TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_usuario (usuario),
  KEY idx_usuario_unidade (unidade_id),
  CONSTRAINT fk_usuario_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- usuario_unidades — 📌 08/12/2026: as unidades de um COORDENADOR
-- (1, 2 ou 3). Pra ele usuarios.unidade_id fica NULL.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuario_unidades (
  usuario_id  INT NOT NULL,
  unidade_id  INT NOT NULL,
  PRIMARY KEY (usuario_id, unidade_id),
  CONSTRAINT fk_uu_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_uu_unidade FOREIGN KEY (unidade_id) REFERENCES unidades(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- aluno_senhas — a senha que o ALUNO escolheu.
--
-- O aluno mora no Sponte (sistema da escola), não aqui. Aqui fica
-- só a senha dele. Se o aluno NÃO tem linha nesta tabela, a senha
-- dele ainda é a padrão (os 6 primeiros números do CPF).
-- Quando ele troca, nasce a linha. Quando o admin "reseta",
-- a gente apaga a linha e ele volta pra padrão.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS aluno_senhas (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  unidade_id  INT          NOT NULL,
  matricula   VARCHAR(30)  NOT NULL,
  senha_hash  VARCHAR(255) NOT NULL,      -- 🔒 embaralhado também
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_aluno_senha (unidade_id, matricula),
  CONSTRAINT fk_alunosenha_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- login_tentativas — o "porteiro que anota quem errou a senha".
--
-- 🔒 SEGURANÇA (proteção contra FORÇA BRUTA):
-- Força bruta é quando um programa tenta 1 milhão de senhas até
-- acertar. Toda vez que alguém erra, anotamos aqui. Se errar demais
-- em pouco tempo, a porta trava por alguns minutos. Aí o programa
-- do atacante levaria anos em vez de minutos.
--
-- Guardamos o IP em EMBARALHADO (hash), não o número em si —
-- IP é dado pessoal e não precisamos saber qual é, só comparar.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_tentativas (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  chave      VARCHAR(120) NOT NULL,       -- quem tentou (unidade+matrícula ou usuário)
  ip_hash    CHAR(64)     NOT NULL,       -- 🔒 de onde tentou, embaralhado
  sucesso    TINYINT(1)   NOT NULL DEFAULT 0,
  criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tentativa_chave (chave, criado_em),
  KEY idx_tentativa_ip (ip_hash, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- PARTE 2 — O CONTEÚDO (curso -> módulo -> aula)
--
-- Pensa numa boneca russa, uma dentro da outra:
--   CURSO   = "Técnico em Enfermagem"
--     MÓDULO  = "Módulo 1 - Anatomia"
--       AULA    = "Aula 3 - O coração"  (o vídeo)
-- ============================================================

-- ------------------------------------------------------------
-- cursos — espelho dos cursos que existem no Sponte.
--
-- sponte_curso_id é o número que o curso tem LÁ no Sponte. É por
-- ele que a gente descobre em qual curso o aluno está matriculado.
--
-- ⚠️ O NOME DESTA COLUNA NÃO PODE MUDAR: a biblioteca
-- lib/CursoResolver.php (que veio testada do Minhas Apostilas)
-- procura exatamente por "sponte_curso_id". Se renomear aqui,
-- o login do aluno para de descobrir o curso dele.
--
-- E por que ligamos pelo NÚMERO e não pelo nome do curso?
-- Porque nome muda ("Enfermagem" vira "Técnico em Enfermagem")
-- e tem acento, espaço e maiúscula pra dar errado. Número não
-- muda e não tem como escrever errado.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cursos (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  unidade_id      INT          NOT NULL,
  sponte_curso_id INT          NOT NULL,
  nome            VARCHAR(160) NOT NULL,
  ativo           TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uniq_curso_sponte (unidade_id, sponte_curso_id),
  CONSTRAINT fk_curso_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- modulos — as "partes" do curso. Módulo 1, Módulo 2...
-- ordem = em que posição aparece na tela (1 vem antes do 2).
--
-- 📌 09/09/2026 — `dias_para_abrir`: EM QUANTOS DIAS ESTE MÓDULO
-- ABRE PARA O ALUNO, contados da DATA DE ENTRADA dele (não do
-- módulo anterior). Módulo 1 → 0, Módulo 2 → 180, Módulo 3 → 200.
-- Mexer no número de um módulo não empurra os outros.
--
-- ⚠️ NULL e 0 são coisas diferentes:
--   • NULL = ninguém digitou → cai no padrão da escola,
--            (posição − 1) × Trilha::DIAS_POR_MODULO;
--   • 0    = abre NA data de entrada do aluno.
-- A regra que lê isto mora em lib/Trilha.php.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modulos (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  curso_id   INT          NOT NULL,
  numero     INT          NOT NULL DEFAULT 1,
  titulo     VARCHAR(160) NOT NULL,
  descricao  TEXT         NULL,
  ordem      INT          NOT NULL DEFAULT 1,
  dias_para_abrir INT     NULL,   -- NULL = o padrão por posição
  -- 📌 17/11/2026 — 1 = MINICURSO: livre (sem prazo, sem anterior),
  -- fora do progresso, e num cartão próprio na tela do aluno.
  minicurso  TINYINT(1)   NOT NULL DEFAULT 0,
  -- 📌 25/11/2026 — horas do minicurso, impressas no certificado.
  carga_horaria SMALLINT  NULL DEFAULT NULL,
  -- 📌 08/12/2026 — quem responde as dúvidas do MINICURSO (aulas sem
  -- disciplina / disciplina sem dono). NULL = a coordenação.
  professor_id  INT       NULL DEFAULT NULL,
  ativo      TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_modulo_curso (curso_id, ordem),
  CONSTRAINT fk_modulo_curso FOREIGN KEY (curso_id)
    REFERENCES cursos(id) ON DELETE CASCADE,
  CONSTRAINT fk_modulo_professor FOREIGN KEY (professor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- disciplinas — a MATÉRIA dentro do módulo (desde 29/08/2026).
--
-- O curso é: Curso → Módulo → Disciplina → Aula.
-- "Anatomia e Fisiologia Humana", "Biossegurança nas ações em
-- Saúde" — são disciplinas do módulo.
--
-- 🔒 `ordem` NÃO É ENFEITE DE TELA: é ela que decide o cadeado.
-- A disciplina 2 só abre para o aluno depois que ele concluir a 1
-- (a regra mora em lib/Trilha.php).
--
-- ⚠️ Módulo SEM disciplina é normal, não é erro: é como está todo
-- o conteúdo cadastrado antes de 29/08/2026, com as aulas soltas
-- dentro do módulo. O sistema trata os dois jeitos.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS disciplinas (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id  INT          NOT NULL,
  titulo     VARCHAR(160) NOT NULL,
  descricao  TEXT         NULL,
  ordem      INT          NOT NULL DEFAULT 1,
  -- 📌 09/09/2026 — QUEM RESPONDE AS DÚVIDAS DESTA DISCIPLINA.
  -- Vazio = a dúvida vai para a coordenação (lib/Duvidas.php).
  professor_id INT        NULL,
  ativo      TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  criado_por INT          NULL,
  KEY idx_disciplina_modulo (modulo_id, ordem),
  CONSTRAINT fk_disciplina_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  -- 🔒 SET NULL: professor apagado devolve a disciplina à
  -- coordenação, em vez de prender as dúvidas numa conta morta.
  CONSTRAINT fk_disciplina_professor FOREIGN KEY (professor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_disciplina_autor FOREIGN KEY (criado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- aulas — o VÍDEO da aula. Esta é a tabela mais importante.
--
-- 🎬 POR QUE DUAS COLUNAS PRO VÍDEO EM VEZ DE UM LINK COLADO?
-- Porque um dia a escola vai sair do YouTube pro serviço pago.
-- Se a gente guardasse o link inteiro
-- ("https://youtube.com/watch?v=ABC123"), no dia da mudança
-- TODOS os links estariam errados e teria que refazer tudo.
--
-- Guardando separado:
--   video_provedor = "youtube"   (a casa onde o vídeo mora)
--   video_id       = "ABC123"    (o número da casa)
-- ...no dia da troca a gente muda a casa e pronto. As notas, os
-- exercícios e o progresso dos alunos continuam intactos.
--
-- 🔒 SEGURANÇA: o video_id só é entregue pro navegador DEPOIS que
-- o aluno faz login E depois que o servidor confere que a aula é
-- do curso dele. Nunca vai numa lista pública.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS aulas (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id       INT          NOT NULL,
  -- Em que disciplina do módulo ela está. VAZIO = "aula solta no
  -- módulo", que é o conteúdo anterior a 29/08/2026 e continua
  -- funcionando normalmente.
  disciplina_id   INT          NULL,
  titulo          VARCHAR(200) NOT NULL,
  descricao       TEXT         NULL,
  ordem           INT          NOT NULL DEFAULT 1,

  -- O vídeo, em duas partes (leia o comentário grande acima)
  video_provedor  ENUM('youtube','vimeo','panda','bunny') NOT NULL DEFAULT 'youtube',
  video_id        VARCHAR(200) NOT NULL,
  duracao_seg     INT          NULL,        -- pra mostrar "12 min" na lista

  -- Material de apoio opcional (PDF, slide). Fica FORA da pasta
  -- pública: só o PHP consegue ler e entregar pra quem tem direito.
  material_arquivo VARCHAR(255) NULL,       -- nome gerado por nós, nunca o do usuário
  material_nome    VARCHAR(255) NULL,       -- nome bonito pra mostrar na tela

  ativo      TINYINT(1) NOT NULL DEFAULT 1,
  criado_em  DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  criado_por INT        NULL,
  KEY idx_aula_modulo (modulo_id, ordem),
  KEY idx_aula_disciplina (disciplina_id, ordem),
  CONSTRAINT fk_aula_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  -- ⚠️ SET NULL e não CASCADE: apagar a disciplina NÃO apaga as
  -- aulas dela — elas voltam a ser aulas soltas do módulo.
  -- Apagar uma caixa não pode apagar o que estava dentro.
  CONSTRAINT fk_aula_disciplina FOREIGN KEY (disciplina_id)
    REFERENCES disciplinas(id) ON DELETE SET NULL,
  CONSTRAINT fk_aula_autor FOREIGN KEY (criado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- aula_materiais — O MATERIAL DE APOIO DA AULA.
--
-- É aquilo que o professor citou na aula e mandou o aluno
-- consultar depois: "segue o link da tabela de referência",
-- "baixem o roteiro da prática". Aparece embaixo do vídeo.
--
-- Cada linha é UM item, e existem dois tipos:
--   tipo 'link'    = endereço de um site → usa a coluna url
--   tipo 'arquivo' = um PDF que o professor subiu → usa arquivo
--
-- Por que uma tabela em vez de duas colunas na tabela aulas:
-- porque o professor pode querer três links e dois PDFs numa
-- aula só, e na ordem que ele escolher. Com colunas fixas
-- caberia um item e pronto.
--
-- 🔒 A COLUNA url É PERIGOSA E TEM REGRA:
-- o servidor só aceita endereço que comece com http:// ou
-- https://. Parece bobagem, mas um endereço pode começar com
-- "javascript:" — e aí o que está guardado aqui vira CÓDIGO
-- rodando no navegador do aluno quando ele clica. Quem confere
-- isso é o Conteudo::urlSegura(), na hora de salvar.
--
-- 🔒 E O ARQUIVO SEGUE A REGRA DOS ENVIOS:
-- "arquivo" guarda um nome inventado por nós (a7f3b2.pdf), nunca
-- o nome que veio do computador do professor. O nome bonito fica
-- em nome_original, que é só texto e nunca vira caminho de pasta.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS aula_materiais (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  aula_id       INT          NOT NULL,
  tipo          ENUM('link','arquivo') NOT NULL DEFAULT 'link',
  titulo        VARCHAR(200) NOT NULL,   -- o nome que o aluno lê
  url           VARCHAR(500) NULL,       -- 🔒 só http:// ou https://
  arquivo       VARCHAR(255) NULL,       -- 🔒 nome gerado por nós
  nome_original VARCHAR(255) NULL,       -- só para mostrar na tela
  tamanho_bytes INT          NULL,
  ordem         INT          NOT NULL DEFAULT 1,
  criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_material_aula (aula_id, ordem),
  CONSTRAINT fk_material_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- aula_progresso — a marquinha de "já assisti esta aula".
-- É o que faz a barrinha de progresso do aluno andar.
-- Uma linha por aluno por aula (por isso a chave única).
--
-- ⏱️ SÃO DOIS TEMPOS DIFERENTES AQUI, e confundir os dois quebra
-- o sistema. Presta atenção:
--
--   segundos_assistidos = QUANTO o aluno assistiu no total.
--       Só cresce, e só cresce com vídeo rodando de verdade. Se
--       ele arrastar a barra do minuto 1 pro minuto 50, ISTO NÃO
--       ANDA. É este número que decide se a aula foi concluída.
--       📌 Desde 01/09/2026 são segundos DE VÍDEO, não de relógio:
--       um minuto assistido em 2x soma 2 minutos aqui. Antes disso
--       quem assistia acelerado nunca conseguia concluir a aula.
--
--   posicao_seg = ONDE o vídeo estava quando ele saiu.
--       Serve pra devolver o aluno no ponto certo ("você parou
--       em 06:41"). Este pode pular pra frente e pra trás à
--       vontade — é só um marcador de página.
--
-- Se a conclusão olhasse a posição em vez do tempo assistido,
-- bastava arrastar a bolinha até o fim pra "concluir" o curso
-- inteiro em dois minutos.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS aula_progresso (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  aula_id            INT         NOT NULL,
  unidade_id         INT         NOT NULL,
  matricula          VARCHAR(30) NOT NULL,
  concluida          TINYINT(1)  NOT NULL DEFAULT 0,
  segundos_assistidos INT        NOT NULL DEFAULT 0,  -- quanto assistiu (só cresce)
  posicao_seg        INT         NOT NULL DEFAULT 0,  -- onde parou (vai e volta)
  atualizado_em      DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_progresso (aula_id, unidade_id, matricula),
  CONSTRAINT fk_progresso_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- aula_anotacoes — O CADERNO DO ALUNO (📌 02/09/2026).
--
-- Uma caixa de texto por aula, onde o aluno anota o que quiser.
-- Salva sozinha enquanto ele digita (decisão dela: quem esquece
-- de clicar em "salvar" perde a anotação e culpa o sistema).
--
-- 🔒 É PRIVADA. Só o próprio aluno lê e escreve a dele — não
-- existe tela de professor nem de coordenação para isto, e é de
-- propósito. Caderno que alguém pode ler deixa de ser caderno: o
-- aluno anotaria o que fica bem, não o que precisa lembrar.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS aula_anotacoes (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  aula_id       INT          NOT NULL,
  unidade_id    INT          NOT NULL,
  matricula     VARCHAR(30)  NOT NULL,
  -- MEDIUMTEXT: TEXT para em 64 KB, e o limite de verdade é o do
  -- código, que avisa na tela em vez de cortar o texto calado.
  texto         MEDIUMTEXT   NULL,
  criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                             ON UPDATE CURRENT_TIMESTAMP,
  -- Uma por aluno por aula: é o que deixa o salvar automático ser
  -- um INSERT ... ON DUPLICATE KEY UPDATE.
  UNIQUE KEY uniq_anotacao (aula_id, unidade_id, matricula),
  CONSTRAINT fk_anotacao_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- modulo_liberacoes — A VÁLVULA DE ESCAPE DA TRAVA DE MÓDULO.
--
-- A regra normal do curso é automática: terminou o Módulo 1, o
-- Módulo 2 abre sozinho, na hora, sem ninguém precisar autorizar.
-- Essa tabela NÃO muda isso e fica vazia na maior parte do tempo.
--
-- Ela existe para os casos da vida real que a regra não cobre:
--   • o aluno entrou na turma no meio do curso;
--   • ele já viu aquele módulo presencialmente;
--   • deu algum problema no vídeo e ele ficou preso.
--
-- Cada linha aqui é a escola dizendo "libera este módulo para
-- ESTE aluno, mesmo sem ele ter terminado o anterior". Guarda
-- QUEM liberou e POR QUÊ — se um dia alguém perguntar "como esse
-- aluno pulou o módulo 2?", a resposta está escrita.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modulo_liberacoes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id    INT          NOT NULL,
  unidade_id   INT          NOT NULL,
  matricula    VARCHAR(30)  NOT NULL,
  motivo       VARCHAR(255) NULL,      -- por que foi liberado na mão
  liberado_por INT          NULL,      -- qual admin fez isso
  criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_liberacao (modulo_id, unidade_id, matricula),
  CONSTRAINT fk_liberacao_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  CONSTRAINT fk_liberacao_admin FOREIGN KEY (liberado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- alunos — QUEM O EAD CONHECE, E O PRAZO DE CADA UM.
--
-- 📌 Criada em 01/09/2026, com a 5ª entrega (o módulo abre por
-- tempo). Ela faz DUAS coisas que andam juntas:
--
-- 1) GUARDA QUEM ENTRA. Até aqui o EAD não tinha cadastro de
--    aluno nenhum: o aluno vem do Minhas Apostilas, o nome dele
--    era usado pra escrever "Olá, Maria" e jogado fora. A
--    secretaria não tinha como escolher um aluno numa lista —
--    só digitar a matrícula de cor, e um dígito errado passava
--    em silêncio. Agora cada entrada grava nome e matrícula.
--
-- 2) GUARDA O PRAZO. `data_entrada` é de onde o relógio conta.
--
--    ⚠️ 09/09/2026 — `dias_por_modulo` SAIU DE USO. O prazo deixou
--    de ser do aluno e passou a ser do MÓDULO (a coluna
--    `modulos.dias_para_abrir`), porque a escola precisava de
--    tempos diferentes para módulos diferentes e um intervalo
--    único por aluno não dava conta. **A coluna continua aqui, com
--    os valores que já estavam, e nenhum código a lê**: é ela que
--    faz o voltar-atrás desta entrega ser só repor os PHP antigos.
--    Não apague sem ler a migração 2026-09-09-modulo-prazo.sql.
--
-- 3) GUARDA A TURMA (📌 01/09/2026b). `turma_id` vem do Sponte, no
--    mesmo pacote de onde já vinha o curso. É por ele que a escola
--    libera um módulo para a turma inteira — ver `turma_liberacoes`.
--
-- 🔥 A DATA DE ENTRADA NASCE SOZINHA, NO PRIMEIRO ACESSO (mudança
-- de 01/09/2026b, pedida pela direção: "assim que o aluno entrasse
-- no EAD ele já entrasse com 180 dias"). Antes ela só existia se a
-- secretaria digitasse.
--
-- ⚠️ E ELA É ESCRITA UMA VEZ SÓ, NA CRIAÇÃO DA LINHA. O login do
-- aluno NUNCA a reescreve. Se reescrevesse, toda entrada dele
-- apagaria a data que a secretaria corrigiu — e o cadeado do curso
-- mudaria sozinho, sem ninguém ter pedido. É por isso, também, que
-- tirar o prazo de um aluno CONTINUA valendo: a linha dele já
-- existe, então o próximo login não põe data nenhuma de volta.
--
-- `prazo_por` vazio quer dizer "esta data nasceu sozinha"; com
-- valor, quer dizer "um humano digitou". A tela mostra os dois
-- diferente, porque a secretaria precisa saber em qual confiar.
--
-- ⚠️ Esta tabela NÃO é a lista de matriculados da escola — quem
-- manda nisso é o Sponte. Aqui só entra quem já abriu as aulas
-- em vídeo pelo menos uma vez, mais quem a secretaria incluiu na
-- mão pra adiantar o prazo.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alunos (
  id              INT          AUTO_INCREMENT PRIMARY KEY,
  unidade_id      INT          NOT NULL,
  matricula       VARCHAR(30)  NOT NULL,

  -- O que o EAD aprendeu sozinho, na entrada do aluno.
  nome            VARCHAR(200) NULL,
  curso_nome      VARCHAR(200) NULL,   -- só pra secretaria se localizar
  curso_id        INT          NULL,   -- o curso no banco DAQUI (não o do Sponte)
  turma_id        INT          NULL,   -- 📌 01/09/2026b — o número da turma no Sponte
  turma_nome      VARCHAR(200) NULL,   -- "Enfermagem 2026.2 Manhã", como a escola chama
  primeiro_acesso DATETIME     NULL,   -- é DELE que sai a data de entrada
  ultimo_acesso   DATETIME     NULL,

  -- O que a escola decidiu. Vazio = sem prazo (regra antiga).
  data_entrada    DATE         NULL,
  dias_por_modulo INT          NULL,   -- ⚠️ SEM USO desde 09/09/2026 (ver acima)
  prazo_por       INT          NULL,   -- qual admin salvou; NULL = nasceu sozinha
  prazo_em        DATETIME     NULL,

  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  UNIQUE KEY uniq_aluno (unidade_id, matricula),
  KEY idx_aluno_nome (unidade_id, nome),
  KEY idx_aluno_turma (unidade_id, turma_id),
  CONSTRAINT fk_aluno_unidade FOREIGN KEY (unidade_id)
    REFERENCES unidades(id) ON DELETE CASCADE,
  CONSTRAINT fk_aluno_prazo_por FOREIGN KEY (prazo_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- turma_liberacoes — LIBERAR UM MÓDULO PARA A TURMA INTEIRA.
--
-- 📌 Criada em 01/09/2026b. É a irmã da `modulo_liberacoes`, que
-- faz o mesmo para UM aluno. As duas existem porque resolvem
-- problemas diferentes:
--
--   modulo_liberacoes → "a Adrielly veio da turma presencial"
--   turma_liberacoes  → "a turma de 2026.1 já pode ir pro módulo 2"
--
-- 🔑 POR QUE ESTA TABELA GUARDA A TURMA, E NÃO A LISTA DE ALUNOS
-- DELA: porque a liberação precisa valer para quem entrar DEPOIS
-- (decisão dela). Se a escola liberasse copiando as matrículas de
-- hoje para a `modulo_liberacoes`, o aluno que abrisse o EAD pela
-- primeira vez amanhã encontraria o módulo fechado — e ninguém
-- ligaria uma coisa na outra. Guardando a TURMA, a regra continua
-- valendo sozinha, sem ninguém ter que voltar aqui.
--
-- `turma_nome` é uma CÓPIA do nome de quando a liberação foi feita,
-- só para a tela conseguir dizer de quem se trata mesmo que o
-- último aluno daquela turma suma da tabela `alunos`. Quem manda
-- de verdade é o `turma_id`.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS turma_liberacoes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id    INT          NOT NULL,
  unidade_id   INT          NOT NULL,
  turma_id     INT          NOT NULL,      -- o número da turma no Sponte
  turma_nome   VARCHAR(200) NULL,          -- cópia, só para a tela
  motivo       VARCHAR(255) NULL,          -- por que foi liberada
  liberado_por INT          NULL,          -- qual admin fez isso
  criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_liberacao_turma (modulo_id, unidade_id, turma_id),
  KEY idx_turma_lib (unidade_id, turma_id),
  CONSTRAINT fk_turma_lib_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  CONSTRAINT fk_turma_lib_admin FOREIGN KEY (liberado_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- PARTE 3 — OS EXERCÍCIOS
--
-- Existem DOIS tipos, e eles funcionam bem diferente:
--
--   tipo 'quiz'  = múltipla escolha. O COMPUTADOR corrige na hora.
--   tipo 'envio' = o aluno manda um arquivo. O PROFESSOR corrige.
-- ============================================================

-- ------------------------------------------------------------
-- exercicios — o cabeçalho do exercício (o "título da prova").
-- Ele pode estar preso a uma aula específica OU ao módulo inteiro.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS exercicios (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  modulo_id      INT          NOT NULL,
  aula_id        INT          NULL,        -- NULL = exercício do módulo todo
  tipo           ENUM('quiz','envio') NOT NULL,
  titulo         VARCHAR(200) NOT NULL,
  enunciado      TEXT         NULL,        -- as instruções pro aluno
  nota_maxima    DECIMAL(5,2) NOT NULL DEFAULT 10.00,
  tentativas_max INT          NOT NULL DEFAULT 1,  -- quantas vezes pode refazer
  prazo          DATETIME     NULL,        -- NULL = sem prazo

  -- 🎲 O SORTEIO (pedido da direção em 19/08/2026)
  -- 0  = lista fixa: usa as perguntas deste exercício, na ordem,
  --      sempre as mesmas (é como o sistema nasceu).
  -- >0 = sorteia esta quantidade do BANCO DE QUESTÕES DO MÓDULO a
  --      cada vez que o aluno abre. Como ele pode refazer à
  --      vontade, sem isso ele decorava as respostas na 2ª vez.
  sorteio_qtd    INT          NOT NULL DEFAULT 0,

  -- Embaralha a ordem de a) b) c) d). Impede decorar "é a letra C"
  -- e impede passar a letra pro colega. Desligue em perguntas onde
  -- a ordem importa ("todas as anteriores", sequência numérica).
  embaralhar_alternativas TINYINT(1) NOT NULL DEFAULT 1,

  -- 📌 25/11/2026 — 1 = a PROVA do minicurso (nota >= 6 dá o
  -- certificado). Só em minicurso, solta do módulo, uma por minicurso.
  prova          TINYINT(1)   NOT NULL DEFAULT 0,

  ativo          TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_exercicio_modulo (modulo_id),
  KEY idx_exercicio_aula (aula_id),
  CONSTRAINT fk_exercicio_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,
  CONSTRAINT fk_exercicio_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- questoes — cada pergunta.
--
-- UMA PERGUNTA TEM UM DONO SÓ, e ele pode ser de dois tipos:
--
--   exercicio_id preenchido  = LISTA FIXA. A pergunta pertence
--     àquele quiz e sempre cai nele. É como o sistema nasceu.
--
--   modulo_id preenchido     = BANCO DE QUESTÕES. A pergunta fica
--     num "monte", e os exercícios com sorteio_qtd > 0 sorteiam
--     dali. Assim o aluno que refaz o exercício pega perguntas
--     diferentes em vez de decorar.
--
-- 🎯 DENTRO DO BANCO, A PERGUNTA É DE UMA AULA (aula_id):
--
--   aula_id preenchido → é daquela aula. Só cai em exercício
--     preso àquela aula (e na revisão do módulo).
--   aula_id NULO       → "geral do módulo": só cai na revisão.
--
-- Por que a aula importa: se o aluno acabou de assistir a aula 2,
-- não pode cair pergunta da aula 5 — que ele nem viu, e que num
-- módulo travado ele nem tinha como ver. Sortear "do módulo
-- inteiro" num exercício de aula cobraria conteúdo trancado.
--
-- (Pedido da direção em 19/08/2026; a divisão por aula veio dela
-- no mesmo dia, ao ver o banco funcionando só por módulo.)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS questoes (
  id            INT          AUTO_INCREMENT PRIMARY KEY,
  exercicio_id  INT          NULL,        -- dono A: um quiz de lista fixa
  modulo_id     INT          NULL,        -- dono B: o banco de questões
  aula_id       INT          NULL,        -- dentro do banco: de qual aula
  ordem         INT          NOT NULL DEFAULT 1,
  enunciado     TEXT         NOT NULL,
  tipo          ENUM('unica','multipla','vf') NOT NULL DEFAULT 'unica',
  assunto       VARCHAR(120) NULL,        -- "Sinais vitais", "Assepsia"...
  peso          DECIMAL(5,2) NOT NULL DEFAULT 1.00,

  -- 📋 APOSENTAR EM VEZ DE APAGAR.
  -- Se o professor apagasse uma pergunta ruim, o ON DELETE CASCADE
  -- levaria junto as respostas dos alunos que já a responderam — e
  -- a nota deles mudaria sozinha, depois de já terem visto. Com
  -- ativo = 0 a pergunta para de ser sorteada e o histórico fica.
  ativo         TINYINT(1)   NOT NULL DEFAULT 1,

  KEY idx_questao_exercicio (exercicio_id, ordem),
  KEY idx_questao_banco (modulo_id, ativo),
  KEY idx_questao_banco_aula (modulo_id, aula_id, ativo),
  CONSTRAINT fk_questao_exercicio FOREIGN KEY (exercicio_id)
    REFERENCES exercicios(id) ON DELETE CASCADE,
  CONSTRAINT fk_questao_modulo FOREIGN KEY (modulo_id)
    REFERENCES modulos(id) ON DELETE CASCADE,

  -- 📋 SET NULL, e NÃO CASCADE, de propósito: apagar uma aula não
  -- pode levar junto as perguntas escritas sobre ela — e, por
  -- tabela, as respostas dos alunos (a nota deles mudaria
  -- sozinha). A aula some; as perguntas viram "gerais do módulo".
  CONSTRAINT fk_questao_aula FOREIGN KEY (aula_id)
    REFERENCES aulas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- alternativas — as opções a) b) c) d) de cada pergunta.
--
-- 🔒🔒 ATENÇÃO, O PONTO MAIS PERIGOSO DO SISTEMA INTEIRO:
-- a coluna "correta" diz qual é a resposta certa.
--
-- Se o servidor mandar essa coluna pro navegador do aluno, ele
-- abre o "inspecionar elemento" (F12) e VÊ o gabarito antes de
-- responder. Não adianta esconder na tela — o dado já chegou lá.
--
-- REGRA ABSOLUTA: a rota que entrega o quiz pro ALUNO tem que
-- montar a lista SEM esta coluna. A correção acontece só no
-- servidor, depois que ele envia. Isso está escrito também no
-- arquivo routes/exercicios.php, onde é obedecido.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alternativas (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  questao_id  INT        NOT NULL,
  ordem       INT        NOT NULL DEFAULT 1,
  texto       TEXT       NOT NULL,
  correta     TINYINT(1) NOT NULL DEFAULT 0,   -- 🔒 NUNCA enviar pro aluno
  KEY idx_alternativa_questao (questao_id, ordem),
  CONSTRAINT fk_alternativa_questao FOREIGN KEY (questao_id)
    REFERENCES questoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- tentativas — cada vez que um aluno RESPONDE um quiz.
-- Se o exercício permite 2 tentativas, ele terá até 2 linhas aqui.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tentativas (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  exercicio_id  INT          NOT NULL,
  unidade_id    INT          NOT NULL,
  matricula     VARCHAR(30)  NOT NULL,

  -- 📋 POR QUE O NOME DO ALUNO ESTÁ COPIADO AQUI:
  -- O aluno não mora neste banco, mora no Sponte. Para a tela de
  -- notas da turma mostrar "Maria da Silva — 8,0" em vez de
  -- "9761 — 8,0", só haveria dois caminhos: ou perguntar o nome
  -- ao Sponte UMA VEZ POR ALUNO toda vez que o professor abre a
  -- lista (30 alunos = 30 idas à internet, a tela demoraria uns
  -- 20 segundos e cairia junto se o Sponte saísse do ar), ou
  -- guardar o nome no momento em que o aluno responde. É o que
  -- fazemos aqui. O nome já veio no crachá dele; é só copiar.
  -- Se o aluno mudar de nome depois, a lista antiga mostra o nome
  -- de antes — o que é até correto, é o registro da época.
  aluno_nome    VARCHAR(120) NULL,

  numero        INT          NOT NULL DEFAULT 1,   -- 1ª, 2ª tentativa...
  iniciada_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviada_em    DATETIME     NULL,                 -- NULL = ainda respondendo
  nota          DECIMAL(5,2) NULL,                 -- preenchida na correção
  UNIQUE KEY uniq_tentativa (exercicio_id, unidade_id, matricula, numero),
  KEY idx_tentativa_aluno (unidade_id, matricula),
  CONSTRAINT fk_tentativa_exercicio FOREIGN KEY (exercicio_id)
    REFERENCES exercicios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- tentativa_questoes — QUAIS PERGUNTAS CAÍRAM nesta tentativa.
--
-- Só existe para exercício com sorteio. Faz três trabalhos:
--
-- 1) IMPEDE A PROVA DE TROCAR NO MEIO. O sorteio acontece quando
--    o aluno ABRE. Se ele atualizar a página, o sistema encontra
--    a tentativa em aberto (enviada_em NULL) e devolve as MESMAS
--    perguntas. Sem isto, ele responderia a prova B com o gabarito
--    da prova A e tiraria zero sem entender por quê.
--
-- 2) DIZ O QUE ELE JÁ VIU, pro próximo sorteio priorizar o
--    inédito — que é o ponto do pedido: fazer ele estudar mais
--    conteúdo, não repetir o mesmo.
--
-- 3) DIZ QUANTOS ALUNOS RECEBERAM cada pergunta, pro "onde a turma
--    errou" ser honesto. Sem isto, uma pergunta que caiu pra 3
--    alunos apareceria lado a lado com uma que caiu pra 30.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tentativa_questoes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  tentativa_id INT NOT NULL,
  questao_id   INT NOT NULL,
  ordem        INT NOT NULL DEFAULT 1,
  UNIQUE KEY uniq_tentativa_questao (tentativa_id, questao_id),
  KEY idx_tq_questao (questao_id),
  CONSTRAINT fk_tq_tentativa FOREIGN KEY (tentativa_id)
    REFERENCES tentativas(id) ON DELETE CASCADE,
  CONSTRAINT fk_tq_questao FOREIGN KEY (questao_id)
    REFERENCES questoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- respostas — qual alternativa o aluno marcou em cada pergunta.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS respostas (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  tentativa_id   INT NOT NULL,
  questao_id     INT NOT NULL,
  alternativa_id INT NOT NULL,
  KEY idx_resposta_tentativa (tentativa_id),
  CONSTRAINT fk_resposta_tentativa FOREIGN KEY (tentativa_id)
    REFERENCES tentativas(id) ON DELETE CASCADE,
  CONSTRAINT fk_resposta_questao FOREIGN KEY (questao_id)
    REFERENCES questoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_resposta_alternativa FOREIGN KEY (alternativa_id)
    REFERENCES alternativas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- envios — o trabalho que o aluno MANDA (exercício do tipo 'envio').
--
-- 🔒 SEGURANÇA DO ARQUIVO ENVIADO — três cuidados:
-- 1) "arquivo" guarda um nome INVENTADO POR NÓS (tipo a7f3b2.pdf).
--    Se guardássemos o nome original, um aluno espertinho poderia
--    mandar um arquivo chamado "../../index.php" e sobrescrever o
--    sistema. Nome inventado = impossível.
-- 2) O nome bonito ("meu trabalho.pdf") fica só em nome_original,
--    que é TEXTO — nunca vira caminho de pasta.
-- 3) O arquivo é salvo em backend/uploads/, que fica FORA da parte
--    pública do site e tem PHP desligado. Mesmo que alguém consiga
--    subir um arquivo perigoso, ele não roda.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS envios (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  exercicio_id   INT          NOT NULL,
  unidade_id     INT          NOT NULL,
  matricula      VARCHAR(30)  NOT NULL,
  arquivo        VARCHAR(255) NOT NULL,   -- 🔒 nome gerado por nós
  nome_original  VARCHAR(255) NOT NULL,   -- só pra mostrar na tela
  tamanho_bytes  INT          NOT NULL,
  mime           VARCHAR(100) NOT NULL,   -- 🔒 tipo REAL, conferido no servidor
  enviado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- Preenchido quando o professor corrige
  nota           DECIMAL(5,2) NULL,
  comentario     TEXT         NULL,
  corrigido_por  INT          NULL,
  corrigido_em   DATETIME     NULL,

  KEY idx_envio_exercicio (exercicio_id),
  KEY idx_envio_aluno (unidade_id, matricula),
  CONSTRAINT fk_envio_exercicio FOREIGN KEY (exercicio_id)
    REFERENCES exercicios(id) ON DELETE CASCADE,
  CONSTRAINT fk_envio_corretor FOREIGN KEY (corrigido_por)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- FIM DA PLANTA.
--
-- Resumindo o caminho que um aluno faz aqui dentro:
--   entra (aluno_senhas) -> o Sponte diz o curso dele (cursos)
--   -> vê os módulos (modulos) -> assiste a aula (aulas)
--   -> marca como vista (aula_progresso)
--   -> responde o quiz (tentativas + respostas)  OU
--      manda o trabalho (envios) e espera a nota do professor.
-- ============================================================


-- ============================================================
-- 💬 O CHAT DE DÚVIDAS DO ALUNO COM O PROFESSOR (09/09/2026)
--
-- O aluno abre a dúvida NA AULA; ela vai para o professor
-- DAQUELA DISCIPLINA (disciplinas.professor_id), e quando a
-- disciplina não tem dono vai para a coordenação. O prazo é de 5
-- dias úteis e a regra mora em lib/Duvidas.php.
-- ============================================================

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
  -- 📌 10/09/2026: é a resposta à mensagem DA VEZ. O aluno
  -- escrevendo de novo depois dela apaga o carimbo e grava um
  -- prazo_em novo (o prazo vale pra cada mensagem nova dele).
  respondida_em  DATETIME     NULL,
  fechada_em     DATETIME     NULL,       -- quando o assunto acabou
  -- 📌 10/09/2026: quem encerrou. NULL antigo = a escola (era a
  -- única que encerrava).
  fechada_por    ENUM('aluno','escola') NULL,
  -- 📌 10/09/2026: 🔔 a última mensagem que existia quando o aluno
  -- abriu a conversa. Mensagem da escola depois dela = resposta nova.
  aluno_leu_ate  INT          NOT NULL DEFAULT 0,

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
  texto      TEXT         NOT NULL,      -- '' quando a mensagem é só o anexo
  -- 📎 O anexo (02/10/2026): 1 por mensagem, NULL quando não tem.
  -- Ver migracoes/2026-10-02-duvidas-anexos.sql.
  anexo_arquivo VARCHAR(64)  NULL,       -- nome sorteado no disco
  anexo_nome    VARCHAR(255) NULL,       -- nome enviado, só pra mostrar
  anexo_tamanho INT          NULL,
  criada_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

  KEY idx_msg_duvida (duvida_id, id),

  CONSTRAINT fk_msg_duvida FOREIGN KEY (duvida_id)
    REFERENCES duvidas(id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_autor FOREIGN KEY (autor_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 📜 O HISTÓRICO DO PAINEL (02/10/2026) — quem mudou o quê.
-- Ver migracoes/2026-10-02b-registro-admin.sql. Sem chave
-- estrangeira de propósito: o histórico sobrevive ao que registra.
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

-- ============================================================
-- certificados — 📌 25/11/2026 (37ª). Um por aluno por minicurso,
-- FOTOGRAFIA tirada na 1ª vez que ele baixa (ver a migração
-- 2026-11-25-prova-e-certificado.sql). Sem FK de propósito: apagar
-- o minicurso não apaga o certificado que o aluno já recebeu.
-- ============================================================
CREATE TABLE IF NOT EXISTS certificados (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  codigo           CHAR(14)     NOT NULL,
  modulo_id        INT          NOT NULL,
  exercicio_id     INT          NOT NULL,
  unidade_id       INT          NOT NULL,
  matricula        VARCHAR(30)  NOT NULL,
  aluno_nome       VARCHAR(160) NOT NULL,
  minicurso_titulo VARCHAR(160) NOT NULL,
  curso_nome       VARCHAR(200) NOT NULL,
  carga_horaria    SMALLINT     NULL,
  nota             DECIMAL(5,2) NOT NULL,
  nota_maxima      DECIMAL(5,2) NOT NULL,
  aprovado_em      DATE         NOT NULL,
  emitido_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_certificado_codigo (codigo),
  UNIQUE KEY uq_certificado_aluno (modulo_id, unidade_id, matricula),
  KEY idx_certificado_unidade (unidade_id, emitido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
