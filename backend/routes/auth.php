<?php
// ============================================================
// routes/auth.php — A PORTARIA do sistema.
//
// É aqui que alguém prova que é quem diz ser e recebe o crachá
// (o token) que vai usar no resto do sistema.
//
// Existem DOIS tipos de gente entrando por esta porta:
//
//   ALUNO  → Unidade + Matrícula + Senha
//            Ele NÃO mora no nosso banco. Ele mora no Sponte
//            (o sistema da secretaria). A gente pergunta pro
//            Sponte "essa matrícula existe e está ativa?".
//            Só a SENHA dele fica com a gente.
//
//   ADMIN  → Usuário + Senha
//            Esse sim mora no nosso banco, na tabela usuarios.
//
// 🔒 Este arquivo é o mais atacado de qualquer sistema. Todo
// cuidado aqui tem um motivo escrito ao lado.
// ============================================================


// ============================================================
// PARTE 1 — O PORTEIRO QUE ANOTA QUEM ERRA A SENHA
//
// Imagina um ladrão testando 10 mil senhas: "1234", "1235",
// "1236"... Um computador faz isso em segundos. Se a gente
// deixar, uma hora ele acerta.
//
// A solução é simples e velha: depois de errar 5 vezes, a porta
// trava por 15 minutos. Pro aluno que esqueceu a senha, é um
// incômodo pequeno. Pro robô, é o fim — ele levaria séculos.
// ============================================================

// Transforma o endereço de quem está chamando (o IP) num código
// embaralhado.
//
// 🔒 Por que embaralhar? Porque IP é dado pessoal. A gente não
// precisa SABER qual é o número — só precisa reconhecer que é o
// mesmo de antes. O embaralhado faz exatamente isso e nada mais.
function auth_ip_hash(): string
{
    $cfg = require __DIR__ . '/../config/config.php';
    $ip  = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    // Usamos a chave secreta como "tempero" do embaralhado, pra
    // ninguém conseguir testar IPs até achar o que bate.
    return hash_hmac('sha256', $ip, $cfg['jwt']['secret']);
}

// Confere se essa pessoa ainda PODE tentar entrar.
// Se já errou demais, o programa PARA aqui mesmo (Http::error
// encerra tudo) e a pessoa recebe "espere alguns minutos".
function auth_verifica_trava(string $chave): void
{
    $cfg = require __DIR__ . '/../config/config.php';
    $pdo = Database::conn();

    $maxConta = (int)$cfg['login_max_tentativas'];      // 5
    $maxIp    = (int)$cfg['login_max_tentativas_ip'];   // 40
    $janela   = (int)$cfg['login_janela_min'];          // 15 minutos

    // Conta quantos ERROS aconteceram nos últimos X minutos,
    // olhando por DOIS caminhos — mas com CONTAS SEPARADAS e
    // limites DIFERENTES:
    //   • pela conta (alguém martelando a matrícula 9761) → 5 erros
    //   • pelo IP (alguém martelando várias matrículas do mesmo
    //     lugar) → um teto bem mais alto
    //
    // 🔒 Só a conta não bastaria: quem tem uma lista de matrículas
    // trocaria de alvo a cada erro e nunca travaria. Por isso o IP
    // também conta.
    //
    // ⚠️ MAS OS DOIS LIMITES NÃO PODEM SER IGUAIS. A escola inteira
    // sai para a internet por UM endereço só (o laboratório de
    // informática, o wi-fi da unidade). Se o limite do IP fosse 5,
    // bastariam 5 alunos distraídos errando a senha para TRANCAR A
    // UNIDADE INTEIRA por 15 minutos — incluindo quem digitou certo.
    // Por isso o teto do IP é alto: ele não atrapalha uma turma
    // inteira entrando ao mesmo tempo, mas ainda barra o robô que
    // dispara centenas de tentativas.
    $sql = 'SELECT
              SUM(chave   = ?) AS erros_conta,
              SUM(ip_hash = ?) AS erros_ip
            FROM login_tentativas
            WHERE sucesso = 0
              AND criado_em > (NOW() - INTERVAL ? MINUTE)
              AND (chave = ? OR ip_hash = ?)';
    $stmt = $pdo->prepare($sql);
    $ipHash = auth_ip_hash();
    $stmt->execute([$chave, $ipHash, $janela, $chave, $ipHash]);
    $linha = $stmt->fetch();

    $errosConta = (int)($linha['erros_conta'] ?? 0);
    $errosIp    = (int)($linha['erros_ip'] ?? 0);

    if ($errosConta >= $maxConta || $errosIp >= $maxIp) {
        // 429 = "calma, você está pedindo demais".
        // 🔒 A mensagem NÃO diz se a matrícula existe ou não —
        // isso entregaria informação pra quem está tentando.
        Http::error(
            'Muitas tentativas seguidas. Aguarde ' . (int)$cfg['login_bloqueio_min'] .
            ' minutos e tente de novo.',
            429
        );
    }
}

// Anota no caderninho o que aconteceu nesta tentativa.
function auth_anota_tentativa(string $chave, bool $sucesso): void
{
    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'INSERT INTO login_tentativas (chave, ip_hash, sucesso) VALUES (?, ?, ?)'
    );
    $stmt->execute([mb_substr($chave, 0, 120), auth_ip_hash(), $sucesso ? 1 : 0]);

    // Limpeza: joga fora as anotações com mais de 1 dia.
    // Sem isso a tabela cresceria pra sempre sem necessidade —
    // e guardar dado que não serve pra nada também é risco.
    // O "rand() < 5" faz a limpeza rodar só de vez em quando
    // (5% das vezes), pra não pesar em todo login.
    if (rand(1, 100) <= 5) {
        $pdo->exec('DELETE FROM login_tentativas WHERE criado_em < (NOW() - INTERVAL 1 DAY)');
    }
}


// ============================================================
// PARTE 2 — A ENTRADA
// POST /auth/login  →  A CHAVE RESERVA. Só isso.
//
// ⚠️ MUDOU EM 27/08/2026, POR DECISÃO DA DIREÇÃO.
//
// Este sistema NÃO TEM MAIS LOGIN PRÓPRIO. Nem pro aluno, nem
// pra coordenação. Todo mundo entra pelo Minhas Apostilas, que é
// onde as contas moram agora — uma senha só pra cada pessoa, em
// vez de duas.
//
// O que sobrou nesta rota é a CHAVE RESERVA: uma porta escondida
// (sem link e sem botão em lugar nenhum do site) que só abre pro
// SUPER-ADMIN.
//
// 🔑 POR QUE ELA EXISTE, se a direção pediu pra tirar o login:
// porque se a ponte com o Minhas Apostilas quebrar — segredo
// errado, o outro servidor fora do ar, arquivo com a permissão
// trocada depois de um upload — NINGUÉM entraria aqui pra
// consertar. Isso não é hipótese: em 21/08/2026 a API ficou 15
// minutos fora por causa de permissão de arquivo. Sem esta porta,
// aquele dia teria virado "o painel inteiro inacessível".
//
// Na prática a direção vê exatamente o que pediu: o administrador
// entra pelo Minhas Apostilas. Esta porta não aparece pra
// ninguém, e mesmo quem descobrir o endereço só entra se for
// super E souber a senha.
// ============================================================
function auth_login(): void
{
    auth_login_reserva(Http::body());
}


// ------------------------------------------------------------
// A CHAVE RESERVA — usuário + senha, só pro super-admin.
// ------------------------------------------------------------
function auth_login_reserva(array $b): void
{
    $usuario = trim((string)($b['usuario'] ?? ''));
    $senha   = (string)($b['senha'] ?? '');

    if ($usuario === '' || $senha === '') {
        Http::error('Informe usuário e senha.', 400);
    }

    // A trava vem ANTES de qualquer consulta ao banco.
    $chave = 'admin:' . mb_strtolower($usuario);
    auth_verifica_trava($chave);

    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE usuario = ? AND ativo = 1');
    $stmt->execute([$usuario]);
    $adm = $stmt->fetch();

    // 🔒 REPARE: a mensagem de erro é a MESMA para "usuário não
    // existe" e para "senha errada". De propósito.
    //
    // Se dissesse "usuário não encontrado", o atacante descobriria
    // quais usuários existem só testando nomes — e aí só faltaria
    // a senha. Mensagem única não entrega nada.
    if (!$adm || !password_verify($senha, $adm['senha_hash'])) {
        auth_anota_tentativa($chave, false);
        Http::error('Usuário ou senha incorretos.', 401);
    }

    // 🔒 A TRAVA QUE FAZ DESTA PORTA UMA CHAVE RESERVA, e não o
    // login de antes: acertar a senha não basta, tem que ser super.
    //
    // Repare que esta conferência vem DEPOIS do password_verify, e
    // isso é de propósito: se viesse antes, a resposta diferente
    // contaria pra qualquer um QUAIS contas são de super — sem
    // precisar acertar senha nenhuma.
    //
    // A mensagem aqui pode ser específica sem risco: quem chegou
    // até esta linha já digitou a senha certa da própria conta, ou
    // seja, já sabe que ela existe. Nada é entregue, e a pessoa
    // descobre por onde deve entrar.
    if (($adm['role'] ?? '') !== 'super') {
        auth_anota_tentativa($chave, false);
        Http::error(
            'Sua conta entra pelo Minhas Apostilas: abra o painel de lá e ' .
            'clique em "Aulas em vídeo".',
            403
        );
    }

    auth_anota_tentativa($chave, true);

    auth_entregar_cracha_admin($adm);
}


// ------------------------------------------------------------
// O CRACHÁ DO ADMINISTRADOR.
//
// Duas portas chegam aqui, e por isso ele mora num lugar só:
//   • a chave reserva, logo acima;
//   • a entrada pelo Minhas Apostilas (auth_login_passe).
// Se fossem duas cópias, um dia alguém arrumaria uma e esqueceria
// da outra. É a mesma razão do auth_entregar_cracha_aluno().
//
// 🔒 O que vai dentro do crachá é escolhido A DEDO.
// Nunca colocar senha_hash nem nada sensível aqui: o conteúdo
// do token é LEGÍVEL por quem o tem (ele é assinado, não
// trancado). A assinatura impede FORJAR, não impede LER.
//
// 🔑 A unidade é descoberta AQUI, a partir da linha do banco, em
// vez de vir por parâmetro de quem chamou. Parece detalhe e não
// é: quem chama pode ter uma ideia diferente da que o banco
// gravou (é o caso da trava do "último super", que recusa um
// rebaixamento). Lendo do próprio registro, o crachá nunca sai
// contando duas versões da mesma pessoa.
// ------------------------------------------------------------
function auth_entregar_cracha_admin(array $adm): void
{
    // O super-admin não tem unidade fixa: manda nas três.
    $unidadeNome = null;
    if ($adm['unidade_id']) {
        $u = Database::conn()->prepare('SELECT nome FROM unidades WHERE id = ?');
        $u->execute([(int)$adm['unidade_id']]);
        $unidadeNome = $u->fetchColumn() ?: null;
    }

    // 📌 08/12/2026 — coordenador: as unidades dele vão no crachá.
    // É essa lista que o Auth::adminUnidade confere a cada pedido.
    $unidades = [];
    if ($adm['role'] === 'coordenador') {
        $st = Database::conn()->prepare(
            'SELECT u.id, u.nome FROM usuario_unidades uu
               JOIN unidades u ON u.id = uu.unidade_id AND u.ativo = 1
              WHERE uu.usuario_id = ? ORDER BY u.id'
        );
        $st->execute([(int)$adm['id']]);
        foreach ($st->fetchAll() as $u) $unidades[] = ['id' => (int)$u['id'], 'nome' => $u['nome']];
        if (!$unidades) Http::error('Sua conta ainda não tem unidade liberada nas aulas em vídeo.', 403);
        $unidadeNome = implode(', ', array_column($unidades, 'nome'));
    }

    $user = [
        'id'        => (int)$adm['id'],
        'nome'      => $adm['nome'],
        'usuario'   => $adm['usuario'],
        'role'      => 'admin',
        'adminRole' => $adm['role'],          // super | unidade | professor | coordenador
        'unidade'   => $unidadeNome,
        'unidades'  => $unidades,             // só do coordenador
    ];

    $token = Jwt::encode([
        'role'       => 'admin',
        'adminId'    => (int)$adm['id'],
        'adminRole'  => $adm['role'],
        'unidadeId'  => $adm['unidade_id'] ? (int)$adm['unidade_id'] : null,
        'unidadeIds' => array_column($unidades, 'id'),
        'user'       => $user,
    ]);

    Http::json(['token' => $token, 'user' => $user]);
}


// ------------------------------------------------------------
// ⚠️ A ENTRADA DO ALUNO POR SENHA FOI REMOVIDA EM 27/08/2026.
//
// O aluno agora entra SÓ pelo Minhas Apostilas, clicando em
// "Minhas aulas" no painel dele — a entrada por passe, mais
// abaixo neste arquivo (auth_login_passe).
//
// 🔑 O QUE ISSO RESOLVEU: o aluno tinha DUAS senhas, uma em cada
// sistema, e ninguém avisava isso na tela. Trocar a de um não
// mexia na do outro. Agora é uma só, a do Minhas Apostilas.
//
// A tabela aluno_senhas continua no banco, com as senhas que os
// alunos já tinham criado aqui — não apagamos nada. Ela só parou
// de ser consultada.
//
// O trecho que ainda importa daquele caminho (perguntar ao Sponte
// quem é o aluno e qual curso ele faz) não se perdeu: ele está
// vivo em auth_entregar_cracha_aluno(), logo abaixo, usado pela
// entrada por passe.
// ------------------------------------------------------------


// ------------------------------------------------------------
// O CRACHÁ DO ALUNO — a parte que descobre o curso dele.
//
// Hoje só uma porta chega aqui (a entrada por passe), mas este
// trecho continua separado porque é ele que carrega a regra mais
// importante do sistema, logo abaixo.
//
// 🔒 ESTE É O DADO MAIS IMPORTANTE DO CRACHÁ: o cursoId, que
// decide quais aulas o aluno pode ver. Ele é descoberto AQUI, no
// servidor, perguntando ao Sponte — nunca é aceito do navegador.
// Se viesse do navegador, qualquer aluno trocaria o número e
// assistiria o curso inteiro de outro sem pagar.
// ------------------------------------------------------------
function auth_entregar_cracha_aluno(
    SponteClient $sponte,
    array $aluno,
    array $unidade,
    int $unidadeId,
    string $matriculaReal
): void {
    // 📌 08/12/2026 — TODOS os cursos vigentes, não só o primeiro.
    // O 1º da lista é o principal (o que tem módulo comum) e segue em
    // 'cursoId' — é ele que o cadastro, a barrinha e o "Continuar"
    // usam. Os outros vão em 'cursoIds' e aparecem na mesma tela.
    $vigentes = $sponte->getCursosVigentes((int)$aluno['AlunoID']);
    $cursos   = CursoResolver::variosPorSponte($unidadeId, $vigentes);
    $curso    = $cursos[0] ?? null;
    // A turma vem do curso principal; sem curso cadastrado aqui, da
    // 1ª matrícula vigente (como era antes).
    $vigente  = $curso ?? ($vigentes[0] ?? null);

    $user = [
        'id'        => (int)$aluno['AlunoID'],
        'nome'      => $aluno['Nome'] ?? '',
        'matricula' => $matriculaReal,
        'role'      => 'aluno',
        'unidade'   => $unidade['nome'],
        'curso'     => $curso['nome'] ?? null,   // null = curso ainda sem aulas cadastradas
    ];

    // 📌 01/09/2026 — O EAD PASSOU A GUARDAR QUEM ENTRA.
    //
    // Até aqui o nome do aluno era usado pra escrever "Olá, Maria"
    // e jogado fora: o EAD não tinha cadastro de aluno nenhum, e a
    // secretaria só conseguia mexer num aluno digitando a matrícula
    // de cor — com um dígito errado passando em silêncio.
    //
    // Isto é o que faz a tela de Alunos existir, e é de onde sai a
    // data de entrada SUGERIDA (o primeiro acesso).
    //
    // 🔒 Registrar NÃO pode impedir o aluno de entrar: se o banco
    // recusar por qualquer motivo, ele entra do mesmo jeito. O
    // cadastro é conveniência da secretaria; a aula é o serviço.
    try {
        aluno_registrar_entrada(
            $unidadeId,
            $matriculaReal,
            (string)($aluno['Nome'] ?? ''),
            $curso['nome'] ?? null,
            $curso['id'] ?? null,
            $vigente['turma_id'] ?? null,
            $vigente['turma_nome'] ?? null
        );
    } catch (Throwable $e) {
        error_log('[ETP-EAD] Nao consegui registrar a entrada do aluno: ' . $e->getMessage());
    }

    $token = Jwt::encode([
        'role'      => 'aluno',
        'unidadeId' => $unidadeId,
        'alunoId'   => (int)$aluno['AlunoID'],
        'matricula' => $matriculaReal,
        'cursoId'   => $curso['id'] ?? null,
        'cursoIds'  => array_column($cursos, 'id'),
        'user'      => $user,
    ]);

    Http::json(['token' => $token, 'user' => $user]);
}


// ------------------------------------------------------------
// aluno_registrar_entrada — anota (ou atualiza) o aluno na tabela
// `alunos`.
//
// 📌 01/09/2026b — É AQUI QUE O PRAZO PASSOU A NASCER SOZINHO.
// A direção pediu que o aluno já entrasse com os 180 dias correndo,
// sem depender de ninguém digitar. Então a linha do aluno nasce
// com `data_entrada` = HOJE.
//
// 🔑 E NASCE SÓ NA CRIAÇÃO — repare que `data_entrada` NÃO aparece
// no ON DUPLICATE KEY UPDATE, de propósito. Duas coisas dependem
// disso, e as duas quebram em silêncio se alguém "consertar":
//
//   1. A secretaria corrigiu a data (o aluno começou em março, não
//      hoje). Se o login reescrevesse, a correção dela sumiria no
//      próximo acesso do aluno e o cadeado mudaria sozinho.
//   2. A secretaria TIROU o prazo daquele aluno de propósito. A
//      linha continua existindo, então o próximo login não devolve
//      data nenhuma — que é justamente o que "tirar o prazo" tem
//      que significar.
//
// ⚠️ `dias_por_modulo` segue intocado pelo mesmo motivo.
//
// A TURMA, ao contrário, é atualizada TODA vez: ela vem do Sponte,
// e um aluno que muda de turma lá tem que mudar aqui — senão ele
// continuaria pegando carona nas liberações da turma antiga.
// ------------------------------------------------------------
function aluno_registrar_entrada(
    int $unidadeId,
    string $matricula,
    string $nome,
    ?string $curso,
    ?int $cursoId = null,
    ?int $turmaId = null,
    ?string $turmaNome = null
): void {
    $nome = trim($nome);

    Database::conn()->prepare(
        // 🕒 A data de entrada vem de `Trilha::hoje()`, NÃO de
        // CURDATE(). Os dois relógios são diferentes: CURDATE()
        // responde pelo fuso do servidor de banco, e a Trilha (que é
        // quem depois compara essa data com "hoje") responde pelo
        // fuso da escola. Misturar os dois abriria módulo um dia
        // antes toda noite. Ver a constante FUSO na Trilha.
        'INSERT INTO alunos (unidade_id, matricula, nome, curso_nome, curso_id,
                             turma_id, turma_nome, data_entrada,
                             primeiro_acesso, ultimo_acesso)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE
              -- O nome e o curso vêm do Sponte a cada entrada: valem
              -- os de agora, que é o que a secretaria vai reconhecer.
              -- Mas nome vazio não apaga o que já estava lá.
              nome          = COALESCE(NULLIF(VALUES(nome), \'\'), nome),
              curso_nome    = COALESCE(VALUES(curso_nome), curso_nome),
              curso_id      = COALESCE(VALUES(curso_id), curso_id),
              -- A turma acompanha o Sponte. Só não deixa um retorno
              -- vazio (matrícula em montagem, Sponte oscilando)
              -- apagar a turma que já estava certa aqui.
              turma_id      = COALESCE(VALUES(turma_id), turma_id),
              turma_nome    = COALESCE(VALUES(turma_nome), turma_nome),
              -- ⚠️ data_entrada NÃO ENTRA AQUI. Ver o bloco acima:
              -- é o que protege a correção da secretaria e o que faz
              -- "tirar o prazo" continuar valendo.
              -- ⚠️ COALESCE, não NOW(): o primeiro acesso é escrito
              -- UMA vez e nunca mais. Mas ele precisa ser escrito
              -- AQUI também — a linha do aluno pode já existir sem
              -- ele, criada pela secretaria ao incluir a matrícula na
              -- mão antes de o aluno entrar pela primeira vez.
              primeiro_acesso = COALESCE(primeiro_acesso, NOW()),
              ultimo_acesso = NOW()'
    )->execute([
        $unidadeId,
        $matricula,
        $nome === '' ? null : mb_substr($nome, 0, 200),
        $curso !== null ? mb_substr($curso, 0, 200) : null,
        $cursoId !== null && $cursoId > 0 ? $cursoId : null,
        $turmaId !== null && $turmaId > 0 ? $turmaId : null,
        $turmaNome !== null && $turmaNome !== '' ? mb_substr($turmaNome, 0, 200) : null,
        Trilha::hoje(),   // 🕒 o dia na escola — ver o comentário no SQL
    ]);
}


// ============================================================
// POST /auth/passe — A ENTRADA PELO MINHAS APOSTILAS.
// Corpo: { passe }
//
// O aluno clicou em "Minhas aulas" lá no Minhas Apostilas e
// chegou aqui trazendo um passe. Ele NÃO digita senha: quem já
// conferiu quem ele é foi o outro sistema.
//
// 🔒 O PONTO QUE FAZ ISSO SER SEGURO: a gente não acredita no
// passe que chegou pelo navegador. A gente liga de volta pro
// Minhas Apostilas, SERVIDOR COM SERVIDOR, e pergunta de quem é
// aquele passe. Quem responde "é do aluno tal" é o outro
// servidor, não o navegador — e um passe só é respondido uma
// vez na vida.
//
// Ou seja: mesmo que alguém copie o endereço inteiro do
// histórico do navegador do laboratório, o passe dali já está
// queimado.
// ============================================================
function auth_login_passe(): void
{
    $b     = Http::body();
    $passe = preg_replace('/[^0-9a-f]/', '', (string)($b['passe'] ?? ''));

    if (strlen($passe) !== 64) {
        Http::error('Link de acesso inválido. Volte ao Minhas Apostilas e clique de novo.', 400);
    }

    $cfg     = require __DIR__ . '/../config/config.php';
    $ap      = $cfg['apostilas'] ?? [];
    $apUrl   = rtrim(trim((string)($ap['url'] ?? '')), '/');
    $segredo = (string)($ap['segredo'] ?? '');

    if ($apUrl === '' || $segredo === '') {
        error_log('[ETP-EAD] Entrada por passe chamada sem o bloco apostilas no config.php');
        Http::error('Esta forma de entrada ainda não está disponível.', 503);
    }

    // --- Pergunta ao Minhas Apostilas de quem é este passe ---
    $ch = curl_init($apUrl . '/api/ead/conferir-passe');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['passe' => $passe]),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'X-EAD-Segredo: ' . $segredo,
        ],
        CURLOPT_RETURNTRANSFER => true,
        // 🔒 Prazos curtos: se o outro sistema estiver fora do ar,
        // o aluno recebe uma resposta rápida em vez de olhar uma
        // tela girando por meio minuto.
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        // 🔒 Confere o certificado do outro lado. Sem isto, alguém
        // no meio do caminho poderia se passar pelo Minhas
        // Apostilas e dizer "esse passe é do aluno tal".
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $resposta = curl_exec($ch);
    $status   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erroCurl = curl_error($ch);
    curl_close($ch);

    if ($resposta === false) {
        error_log('[ETP-EAD] Nao consegui falar com o Minhas Apostilas: ' . $erroCurl);
        Http::error('Não foi possível validar seu acesso agora. Tente novamente em instantes.', 503);
    }

    $dados = json_decode((string)$resposta, true);

    if ($status !== 200 || !is_array($dados)) {
        // Passe vencido, já usado, ou conta desativada. A mensagem
        // diz o que fazer, porque na prática o caso comum é a
        // pessoa ter apertado F5 numa aba antiga.
        $motivo = is_array($dados) ? ($dados['error'] ?? $dados['message'] ?? '') : '';
        error_log('[ETP-EAD] Passe recusado pelo Minhas Apostilas (HTTP ' . $status . '): ' . $motivo);
        Http::error('Este acesso expirou. Volte ao Minhas Apostilas e clique de novo.', 401);
    }

    // ------------------------------------------------------------
    // De que TIPO é este passe? Quem responde é o Minhas Apostilas,
    // servidor com servidor — nunca o navegador.
    //
    // 🔒 É AQUI QUE MORA O RISCO MAIOR DESTA TELA. Se este "tipo"
    // pudesse vir do navegador, qualquer aluno escreveria "admin" no
    // endereço e cairia dentro do painel da escola. Ele vem da
    // resposta do outro SERVIDOR, autenticada pelo segredo
    // combinado, e o navegador nunca chega perto dela.
    //
    // O 'aluno' como padrão é de propósito: se por qualquer motivo o
    // campo não vier (um Minhas Apostilas ainda não atualizado, por
    // exemplo), a pessoa entra com o MENOR poder possível, não com o
    // maior. Na dúvida, sempre pro lado seguro.
    // ------------------------------------------------------------
    if (($dados['tipo'] ?? 'aluno') === 'admin') {
        auth_entrar_como_admin(is_array($dados['admin'] ?? null) ? $dados['admin'] : []);
    }

    if (empty($dados['matricula']) || empty($dados['unidade'])) {
        error_log('[ETP-EAD] Passe de aluno veio sem matricula/unidade do Minhas Apostilas');
        Http::error('Este acesso expirou. Volte ao Minhas Apostilas e clique em "Minhas aulas" de novo.', 401);
    }

    $unidadeNome = (string)$dados['unidade'];
    $matricula   = preg_replace('/[^0-9A-Za-z]/', '', (string)$dados['matricula']);

    // --- Daqui pra baixo é o mesmo caminho do login normal ---

    // 🔑 A unidade vem pelo NOME e é reencontrada AQUI, no banco
    // daqui. Os dois sistemas têm bancos separados e numeram as
    // unidades por conta própria — aceitar o número do outro lado
    // faria o aluno de Vitória cair em Candeias.
    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT id, nome FROM unidades WHERE nome = ? AND ativo = 1');
    $stmt->execute([$unidadeNome]);
    $unidade = $stmt->fetch();
    if (!$unidade) {
        error_log('[ETP-EAD] Passe de unidade desconhecida aqui: ' . $unidadeNome);
        Http::error('Sua unidade ainda não está liberada nas aulas em vídeo.', 403);
    }
    $unidadeId = (int)$unidade['id'];

    $unidades = require __DIR__ . '/../config/unidades.php';
    $cfgU     = $unidades[$unidade['nome']] ?? null;
    if (!$cfgU || (int)$cfgU['codigo_cliente'] === 0) {
        Http::error('Unidade ainda não configurada no sistema.', 503);
    }

    try {
        $sponte = new SponteClient((int)$cfgU['codigo_cliente'], $cfgU['token']);
        $aluno  = $sponte->getAlunoPorMatricula($matricula);
    } catch (Throwable $e) {
        error_log('[ETP-EAD] Sponte indisponivel na entrada por passe: ' . $e->getMessage());
        Http::error('Não foi possível validar seu acesso agora. Tente novamente em instantes.', 503);
    }

    if (!$aluno) {
        Http::error('Não encontramos sua matrícula. Procure a secretaria da ETP.', 404);
    }

    // Aluno trancado ou desistente não entra — a mesma regra do
    // login normal. Quem manda nisso é a secretaria pelo Sponte.
    //
    // 🔓 11/09/2026 — A EXCEÇÃO: o aluno que a escola LIBEROU no
    // painel do Minhas Apostilas, mesmo inativo no Sponte. Quem diz
    // isso é o outro SERVIDOR, na resposta do passe (lida na hora),
    // nunca o navegador. O === true é de propósito: um Minhas
    // Apostilas antigo, que não manda a chave, cai no lado seguro
    // e continua barrando.
    $liberadoPelaEscola = ($dados['liberado'] ?? false) === true;
    if (strcasecmp($aluno['Situacao'] ?? '', 'Ativo') !== 0 && !$liberadoPelaEscola) {
        Http::error('Seu cadastro está inativo. Procure a secretaria da ETP.', 403);
    }

    auth_entregar_cracha_aluno(
        $sponte,
        $aluno,
        $unidade,
        $unidadeId,
        $aluno['NumeroMatricula'] ?? $matricula
    );
}


// ============================================================
// A ENTRADA DO ADMINISTRADOR VINDO DO MINHAS APOSTILAS.
//
// Recebe o que o OUTRO SERVIDOR contou sobre a pessoa:
//   { id, usuario, nome, role: 'super'|'unidade', unidade }
//
// 🔑 A TRADUÇÃO DE NÍVEL, que é o coração desta decisão:
//   super do Minhas Apostilas  →  super daqui   (manda nas 3)
//   unidade do Minhas Apostilas → unidade daqui (coordenação)
//
// O nível 'professor' daqui continua existindo pra quem já é,
// mas ninguém entra COMO professor por esta porta: lá não existe
// esse nível pra traduzir.
// ============================================================
function auth_entrar_como_admin(array $admin): void
{
    $apId    = (int)($admin['id'] ?? 0);
    $usuario = trim((string)($admin['usuario'] ?? ''));
    $nome    = trim((string)($admin['nome'] ?? '')) ?: $usuario;
    $uniNome = trim((string)($admin['unidade'] ?? ''));

    if ($apId <= 0 || $usuario === '') {
        error_log('[ETP-EAD] Passe de admin veio incompleto do Minhas Apostilas');
        Http::error('Este acesso expirou. Volte ao Minhas Apostilas e clique de novo.', 401);
    }

    // 🔒 Só 'super' vira super. Qualquer outra coisa — inclusive um
    // valor estranho ou vazio — cai em 'unidade', o menor poder.
    // Escrito assim de propósito: numa lista de permitidos, o que
    // não está previsto NÃO ganha poder por acidente.
    $role = ((string)($admin['role'] ?? '')) === 'super' ? 'super' : 'unidade';
    // 📌 08/12/2026 — o COORDENADOR é traduzido pelo nome exato, e
    // só ele. Vem com a LISTA de unidades (pelo nome), reencontradas
    // aqui; as que este banco não conhece ficam de fora.
    $coordUnidades = [];
    if (((string)($admin['role'] ?? '')) === 'coordenador') {
        $role = 'coordenador';
        $st = Database::conn()->prepare('SELECT id FROM unidades WHERE nome = ? AND ativo = 1');
        foreach ((array)($admin['unidades'] ?? []) as $n) {
            $st->execute([trim((string)$n)]);
            $id = (int)$st->fetchColumn();
            if ($id > 0) $coordUnidades[$id] = $id;
        }
        if (!$coordUnidades) {
            error_log('[ETP-EAD] Coordenador sem unidade conhecida no passe: ' . $usuario);
            Http::error('Sua conta ainda não tem unidade liberada nas aulas em vídeo.', 403);
        }
    }

    $pdo = Database::conn();

    // A unidade vem pelo NOME e é reencontrada AQUI, no banco daqui
    // — os dois sistemas numeram as unidades por conta própria.
    $unidadeId = null;
    if ($role === 'unidade') {
        if ($uniNome === '') {
            error_log('[ETP-EAD] Admin de unidade sem unidade no passe: ' . $usuario);
            Http::error('Sua conta não está vinculada a uma unidade.', 403);
        }
        $stmt = $pdo->prepare('SELECT id FROM unidades WHERE nome = ? AND ativo = 1');
        $stmt->execute([$uniNome]);
        $unidadeId = (int)$stmt->fetchColumn();
        if ($unidadeId <= 0) {
            error_log('[ETP-EAD] Passe de admin de unidade desconhecida aqui: ' . $uniNome);
            Http::error('Sua unidade ainda não está liberada nas aulas em vídeo.', 403);
        }
    }

    $conta = auth_conta_espelho($pdo, $apId, $usuario, $nome, $role, $unidadeId);

    // 📌 08/12/2026 — as unidades do coordenador ficam iguais às de
    // lá a cada entrada (tirar uma unidade lá já vale aqui). Pra quem
    // não é coordenador a lista fica vazia.
    $pdo->prepare('DELETE FROM usuario_unidades WHERE usuario_id = ?')->execute([(int)$conta['id']]);
    if ($conta['role'] === 'coordenador') {
        $ins = $pdo->prepare('INSERT INTO usuario_unidades (usuario_id, unidade_id) VALUES (?, ?)');
        foreach ($coordUnidades as $uid) $ins->execute([(int)$conta['id'], $uid]);
    }

    auth_entregar_cracha_admin($conta);
}


// ------------------------------------------------------------
// ACHA (ou cria) A CONTA DESTA PESSOA AQUI DENTRO.
//
// 🔑 POR QUE ELA PRECISA DE UMA CONTA AQUI, se quem confere a
// senha é o outro sistema: porque cada aula, exercício e questão
// guarda QUEM CADASTROU, apontando pra tabela usuarios. Sem uma
// conta daqui, o conteúdo ficaria sem autor.
//
// A ordem de procura, e o porquê de cada passo:
//   1. pelo apostilas_admin_id → já entrou antes, é essa
//   2. pelo nome de usuário    → é a MESMA pessoa, que já tinha
//      conta aqui de antes: ADOTA, e o histórico dela é
//      preservado. Sem este passo, quem cadastrou todo o conteúdo
//      até hoje viraria "outra pessoa" da noite pro dia.
//   3. nenhuma das duas        → primeira vez, cria a conta
// ------------------------------------------------------------
function auth_conta_espelho(
    PDO $pdo,
    int $apId,
    string $usuario,
    string $nome,
    string $role,
    ?int $unidadeId
): array {
    // --- 1. Já ligada a esta conta do Minhas Apostilas? ---
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE apostilas_admin_id = ?');
    $stmt->execute([$apId]);
    $conta = $stmt->fetch() ?: null;

    // --- 2. Adoção pelo nome de usuário ---
    if (!$conta) {
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE usuario = ?');
        $stmt->execute([$usuario]);
        $achada = $stmt->fetch() ?: null;

        if ($achada && $achada['apostilas_admin_id'] !== null) {
            // O nome de usuário já é espelho de OUTRA conta de lá.
            // Isso é um empate que o código não tem como desfazer
            // sozinho sem arriscar dar o conteúdo de um pro outro.
            error_log(
                '[ETP-EAD] Conflito de espelho: o usuario "' . $usuario .
                '" ja pertence ao admin ' . $achada['apostilas_admin_id'] .
                ' do Minhas Apostilas, e chegou o admin ' . $apId
            );
            Http::error(
                'Existem duas contas com o mesmo nome de usuário nos dois sistemas. ' .
                'Peça para a coordenação renomear uma delas.',
                409
            );
        }

        // 🔒 A TRAVA DA CHAVE RESERVA.
        // Se a conta daqui é SUPER e a pessoa que chegou não é
        // super lá, adotar rebaixaria a conta — e a chave reserva
        // (que só abre pra super) morreria junto. Pior: daria a
        // conta reserva pra quem não deveria tê-la.
        //
        // Na prática isso nunca deve acontecer: é duas pessoas
        // diferentes com o mesmo nome de usuário nos dois sistemas.
        // Mas o preço de errar aqui é alto demais pra adivinhar.
        if ($achada && $achada['role'] === 'super' && $role !== 'super') {
            error_log(
                '[ETP-EAD] Recusei adotar a conta super "' . $usuario .
                '" para o admin ' . $apId . ', que nao e super la'
            );
            Http::error(
                'O usuário "' . $usuario . '" já existe aqui como super-administrador. ' .
                'Peça para a coordenação renomear uma das duas contas.',
                409
            );
        }

        $conta = $achada;
    }

    // --- 3. Primeira vez: cria a conta ---
    if (!$conta) {
        // 🔒 A senha é sorteada e jogada fora no mesmo instante.
        // A coluna não aceita vazio, e deixar uma senha em branco
        // ou previsível abriria a chave reserva pra essa conta. Do
        // jeito que está, ninguém no mundo sabe esta senha — nem
        // eu, nem quem abrir o banco. Se um dia essa pessoa
        // precisar da chave reserva, a senha é definida na tela
        // "Acessos" pelo super.
        $senhaImpossivel = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        $pdo->prepare(
            'INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo, apostilas_admin_id)
             VALUES (?, ?, ?, ?, ?, 1, ?)'
        )->execute([$unidadeId, $usuario, $senhaImpossivel, $nome, $role, $apId]);

        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
        $stmt->execute([(int)$pdo->lastInsertId()]);
        return $stmt->fetch();
    }

    // --- 4. Mantém a conta em dia com o Minhas Apostilas ---
    //
    // A partir de hoje quem manda em nome, nível e unidade é o
    // Minhas Apostilas: é lá que a secretaria cadastra as pessoas.
    // Deixar esses dados congelados aqui criaria o pior tipo de
    // bug — alguém rebaixado lá continuaria com o poder antigo
    // aqui, e ninguém perceberia.
    $novoRole = $role;

    // ⚠️ MENOS UM CASO: não deixar o sistema ficar SEM NENHUM super.
    // Se a última conta de super for rebaixada, a chave reserva não
    // abre pra mais ninguém e o painel fica inalcançável se a ponte
    // cair. Nesse caso o rebaixamento é recusado e fica no log.
    if ($conta['role'] === 'super' && $role !== 'super') {
        $outros = (int)$pdo->query(
            "SELECT COUNT(*) FROM usuarios WHERE role = 'super' AND ativo = 1"
        )->fetchColumn();
        if ($outros <= 1) {
            error_log(
                '[ETP-EAD] Nao rebaixei "' . $usuario . '": e o ultimo super ativo ' .
                '(a chave reserva ficaria sem dono)'
            );
            $novoRole = 'super';
        }
    }

    $pdo->prepare(
        'UPDATE usuarios
            SET apostilas_admin_id = ?, nome = ?, role = ?, unidade_id = ?, ativo = 1
          WHERE id = ?'
    )->execute([$apId, $nome, $novoRole, $novoRole === 'super' ? null : $unidadeId, (int)$conta['id']]);

    // Lê de volta em vez de remendar o array na mão: assim o crachá
    // sai com o que o banco realmente gravou.
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
    $stmt->execute([(int)$conta['id']]);
    return $stmt->fetch();
}


// ============================================================
// PARTE 3 — O RESTO DA PORTARIA
// ============================================================

// GET /onde-entrar — "por onde eu entro neste sistema?"
//
// Quem pergunta é a tela que aparece pra quem digitou o endereço
// do EAD direto no navegador (um favorito antigo, um link salvo).
// Ela precisa do endereço do Minhas Apostilas pra montar o botão.
//
// 🔑 POR QUE VEM DO SERVIDOR e não fica escrito na tela: assim o
// botão aponta pro lugar certo em cada máquina — o de produção no
// servidor, o localhost no computador de quem desenvolve — sem
// ninguém ter que lembrar de trocar antes de publicar.
//
// Devolve string vazia se a ponte não estiver configurada. A tela
// então só explica a situação, sem oferecer um botão que levaria
// a lugar nenhum.
function auth_onde_entrar(): void
{
    $cfg = require __DIR__ . '/../config/config.php';
    $url = rtrim(trim((string)(($cfg['apostilas'] ?? [])['url'] ?? '')), '/');

    Http::json(['apostilas_url' => $url]);
}

// GET /auth/validate
// O navegador pergunta "meu crachá ainda vale?" toda vez que a
// pessoa abre o site, pra não pedir login de novo à toa.
function auth_validate(): void
{
    $payload = Jwt::decode(Jwt::fromHeader());
    if (!$payload || empty($payload['user'])) {
        Http::error('Sessão expirada. Faça login novamente.', 401);
    }
    Http::json($payload['user']);
}

// POST /auth/logout
// O crachá não é "devolvido" — ele simplesmente vence sozinho.
// Quem apaga o token guardado é o navegador. Esta rota existe só
// pra o site ter um lugar certo pra avisar que saiu.
function auth_logout(): void
{
    Http::json(['success' => true]);
}


// ============================================================
// PUT /auth/senha — troca a senha da PRÓPRIA conta.
// Corpo: { senhaAtual, novaSenha }
//
// ⚠️ SÓ PRO ADMINISTRADOR, desde 27/08/2026.
//
// O ALUNO saiu daqui porque a senha dele não mora mais neste
// sistema: ele entra pelo Minhas Apostilas, e é lá que ele troca
// a senha — uma só, em vez de duas. Deixar o campo aqui seria
// pior que não ter: o aluno trocaria uma senha que não abre mais
// nada e depois reclamaria que "trocou a senha e não entra".
//
// 🔑 E na prática esta rota atende UMA conta: a do super que
// guarda a chave reserva (/admin/login). As contas espelhadas do
// Minhas Apostilas nem têm senha que alguém saiba — elas nascem
// com uma senha sorteada e jogada fora.
// ============================================================
function auth_trocar_senha(): void
{
    $p = Auth::requireAdmin();
    $b = Http::body();

    $atual = (string)($b['senhaAtual'] ?? '');
    $nova  = (string)($b['novaSenha'] ?? '');

    // 🔒 Tamanho mínimo. Não é enfeite: senha de 3 letras um
    // computador quebra em menos de um segundo.
    if (mb_strlen($nova) < 8) {
        Http::error('A nova senha precisa ter pelo menos 8 caracteres.', 400);
    }
    if ($nova === $atual) {
        Http::error('A nova senha precisa ser diferente da atual.', 400);
    }

    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE id = ? AND ativo = 1');
    $stmt->execute([(int)$p['adminId']]);
    $hash = $stmt->fetchColumn();

    // 🔒 Confere a senha ATUAL antes de trocar. Sem isso, quem
    // pegasse o celular desbloqueado de um coordenador trocaria a
    // senha e tomaria a conta.
    if (!$hash || !password_verify($atual, $hash)) {
        Http::error('Senha atual incorreta.', 401);
    }

    $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
        ->execute([password_hash($nova, PASSWORD_DEFAULT), (int)$p['adminId']]);

    Http::json(['success' => true]);
}
