<?php
// ============================================================
// index.php — A PORTA DE ENTRADA ÚNICA da API.
//
// Imagina um prédio com uma recepção só. Não importa se você
// veio ver o dentista do 5º ou o contador do 2º: você entra
// pela mesma porta, fala com o recepcionista, e ele te manda
// pra sala certa.
//
// Este arquivo é o recepcionista. TODO pedido que chega na API
// passa por aqui, e aqui a gente decide qual função atende.
//
// 🔒 Por que uma porta só? Porque assim existe UM lugar onde
// conferir as coisas. Se cada tela tivesse sua própria porta,
// bastaria esquecer a checagem em uma delas pra abrir um buraco.
//
// COMO LIGAR NO SEU COMPUTADOR (dentro da pasta backend/):
//   C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
// Aí a API responde em http://localhost:8000/api/...
// ============================================================


// ------------------------------------------------------------
// Só no seu computador: se o endereço pedido for um arquivo que
// existe de verdade (uma imagem, por exemplo), entrega o arquivo
// e não incomoda o recepcionista. No servidor quem faz isso é o
// Apache, pelo .htaccess.
// ------------------------------------------------------------
if (php_sapi_name() === 'cli-server') {
    $arquivo = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($arquivo)) {
        return false;
    }
}

// ------------------------------------------------------------
// Carrega as ferramentas. A ORDEM IMPORTA: Auth usa Jwt, que usa
// a configuração; então Jwt entra antes de Auth.
// ------------------------------------------------------------
// ------------------------------------------------------------
// ONDE MORA A PARTE PRIVADA (lib, routes, config, uploads).
//
// No seu computador ela fica um nível acima desta pasta:
//     backend/public/  ← aqui
//     backend/lib, routes, config, uploads
//
// No servidor não dá pra ser assim. O cPanel do ServHost obriga
// o endereço do site a apontar para dentro do public_html — e a
// pasta com a senha do banco, a chave dos logins e os tokens do
// Sponte NÃO PODE ficar num lugar alcançável pela internet.
//
// Então lá as duas se separam: só esta pasta (o site e a API)
// vai para o public_html; o resto fica fora, e o caminho até ele
// é escrito num arquivinho chamado caminho-privado.php, que fica
// aqui do lado.
//
// 🔒 Esse arquivinho não guarda segredo nenhum — só um caminho de
// pasta. Mesmo que alguém o abra, não ganha nada.
// ------------------------------------------------------------
$privado = __DIR__ . '/..';

if (is_file(__DIR__ . '/caminho-privado.php')) {
    $configurado = require __DIR__ . '/caminho-privado.php';
    if (is_string($configurado) && is_dir($configurado . '/lib')) {
        $privado = rtrim($configurado, '/\\');
    } else {
        // Falha barulhenta de propósito: se o caminho estiver
        // errado, o site continuaria "quase funcionando" e o erro
        // apareceria só depois, disfarçado de bug do login.
        http_response_code(500);
        exit('Configuração: o caminho-privado.php não aponta para a pasta do sistema.');
    }
}

require $privado . '/lib/Http.php';
require $privado . '/lib/Database.php';
require $privado . '/lib/Jwt.php';
require $privado . '/lib/Auth.php';
require $privado . '/lib/SponteClient.php';
require $privado . '/lib/CursoResolver.php';
require $privado . '/lib/Conteudo.php';
require $privado . '/lib/Trilha.php';
// 💬 A regra do chat de dúvidas: prazo, para quem vai, quem vê.
require $privado . '/lib/Duvidas.php';
require $privado . '/lib/Banco.php';
require $privado . '/lib/Zip.php';
require $privado . '/lib/LeitorDocx.php';
require $privado . '/lib/ImportadorDeQuestoes.php';
// 📜 O histórico do painel: quem mudou o quê (02/10/2026).
require $privado . '/lib/Registro.php';
// 🎓 A prova do minicurso e o certificado em PDF (25/11/2026).
require $privado . '/lib/Certificados.php';

require $privado . '/routes/auth.php';
require $privado . '/routes/unidades.php';
require $privado . '/routes/usuarios.php';
require $privado . '/routes/cursos.php';
require $privado . '/routes/modulos.php';
require $privado . '/routes/alunos.php';
require $privado . '/routes/relatorios.php';
require $privado . '/routes/disciplinas.php';
require $privado . '/routes/aulas.php';
require $privado . '/routes/exercicios.php';
require $privado . '/routes/banco.php';
require $privado . '/routes/materiais.php';
require $privado . '/routes/copia.php';
require $privado . '/routes/duvidas.php';
require $privado . '/routes/aluno.php';
require $privado . '/routes/registro.php';
require $privado . '/routes/certificados.php';

// Libera o site a conversar com a API (e responde o "posso?"
// que o navegador manda antes de certos pedidos).
Http::cors();

// ------------------------------------------------------------
// Descobre O QUE está sendo pedido.
//   $metodo = GET (ler), POST (criar), PUT (mudar), DELETE (apagar)
//   $rota   = o caminho, ex.: /auth/login
// ------------------------------------------------------------
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$rota   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$rota   = preg_replace('#^/api#', '', $rota);   // /api/auth/login -> /auth/login
$rota   = '/' . trim($rota, '/');               // arruma as barras

// ------------------------------------------------------------
// O QUADRO DE HORÁRIOS: cada linha diz "se pediram ISSO, chame
// AQUELA função". A função responde e encerra sozinha.
// ------------------------------------------------------------
try {

    // 📜 O HISTÓRICO DO PAINEL (02/10/2026). Fica ANTES de todas
    // as rotas de propósito: todo pedido de alteração de quem tem
    // crachá do painel passa por aqui, inclusive o de uma rota que
    // ainda vai ser criada. Só grava no fim, e só se deu certo.
    // Ver lib/Registro.php.
    Registro::observar($metodo, $rota);

    // 📌 08/12/2026 — o coordenador só passa nas rotas da lista dele
    // (ver Auth::barrarCoordenador). Os outros crachás nem são olhados.
    Auth::barrarCoordenador($metodo, $rota);

    // Teste de vida. Serve pra saber se a API está no ar.
    // Não pede login de propósito — é só um "oi, estou aqui".
    // 🔒 E não conta NADA sobre o sistema (nem versão, nem banco):
    //     quanto menos um estranho descobre, melhor.
    if ($rota === '/ping') {
        Http::json(['ok' => true]);
    }

    // Onde fica o Minhas Apostilas — a porta de entrada do sistema
    // desde 27/08/2026. Quem pergunta é a tela que aparece pra quem
    // digita o endereço do EAD direto no navegador, pra montar o
    // botão "Ir para o Minhas Apostilas".
    //
    // Não pede login (quem vê essa tela é justamente quem NÃO está
    // logado) e não conta nada que já não seja público: é o
    // endereço de um site que a escola divulga pros alunos.
    if ($rota === '/onde-entrar' && $metodo === 'GET') {
        auth_onde_entrar();
    }

    // ---- Portaria ----
    if ($rota === '/auth/login'    && $metodo === 'POST') { auth_login();        }
    // Entrada pelo atalho "Minhas aulas" do Minhas Apostilas — sem
    // senha, porque quem conferiu o aluno foi o outro sistema.
    if ($rota === '/auth/passe'    && $metodo === 'POST') { auth_login_passe();  }
    if ($rota === '/auth/validate' && $metodo === 'GET')  { auth_validate();     }
    if ($rota === '/auth/logout'   && $metodo === 'POST') { auth_logout();       }
    if ($rota === '/auth/senha'    && $metodo === 'PUT')  { auth_trocar_senha(); }

    // ---- Unidades (o seletor do super-admin) ----
    if ($rota === '/unidades' && $metodo === 'GET') { unidades_listar(); }

    // ---- Quem tem conta aqui (manutenção, só do super-admin) ----
    //
    // ⚠️ Duas rotas foram REMOVIDAS em 27/08/2026, quando as contas
    // passaram a morar no Minhas Apostilas:
    //   • POST /usuarios/equipe          (criar conta)
    //   • POST /usuarios/aluno/reset-senha (senha do aluno)
    // A primeira criaria uma conta incapaz de entrar; a segunda
    // mexeria numa senha que não abre mais nada.
    if ($rota === '/usuarios' && $metodo === 'GET')  { usuarios_listar(); }
    if (preg_match('#^/usuarios/equipe/(\d+)$#', $rota, $m) && $metodo === 'DELETE') {
        usuarios_excluir((int)$m[1]);
    }
    if (preg_match('#^/usuarios/equipe/(\d+)/senha$#', $rota, $m) && $metodo === 'PUT') {
        usuarios_trocar_senha((int)$m[1]);
    }

    // ---- Cursos (a cópia do catálogo do Sponte) ----
    if ($rota === '/cursos'             && $metodo === 'GET')  { cursos_listar();      }
    if ($rota === '/cursos/sincronizar' && $metodo === 'POST') { cursos_sincronizar(); }

    // ---- Módulos ----
    // O "{id}" do endereço vira o número que a função recebe.
    // A expressão (\d+) só aceita DÍGITO: se alguém tentar mandar
    // texto no lugar do número, a rota simplesmente não bate e a
    // resposta vira 404 — o texto estranho nunca chega no banco.
    if ($rota === '/modulos' && $metodo === 'GET')  { modulos_listar(); }
    if ($rota === '/modulos' && $metodo === 'POST') { modulos_criar();  }
    if (preg_match('#^/modulos/(\d+)$#', $rota, $m)) {
        if ($metodo === 'PUT')    { modulos_atualizar((int)$m[1]); }
        if ($metodo === 'DELETE') { modulos_excluir((int)$m[1]);   }
    }
    // A válvula de escape da trava (liberar um módulo na mão).
    // O banco de questões do módulo (de onde os exercícios sorteiam).
    if (preg_match('#^/modulos/(\d+)/banco$#', $rota, $m)) {
        if ($metodo === 'GET') { banco_listar((int)$m[1]); }
        if ($metodo === 'PUT') { banco_salvar((int)$m[1]);  }
    }
    // Ler um arquivo do Word e PROPOR as perguntas dele.
    // 🔒 Só lê e devolve: não grava nada no banco. Quem grava é o
    //    PUT aqui de cima, depois de o professor conferir na tela.
    if (preg_match('#^/modulos/(\d+)/banco/importar$#', $rota, $m) && $metodo === 'POST') {
        banco_importar((int)$m[1]);
    }
    if (preg_match('#^/modulos/(\d+)/liberacoes$#', $rota, $m) && $metodo === 'GET') {
        modulos_liberacoes((int)$m[1]);
    }
    // Copiar o módulo inteiro (disciplinas, aulas, material,
    // exercícios e banco de questões) para as outras unidades.
    // O GET só CONSULTA para onde dá pra copiar; quem cria é o POST.
    if (preg_match('#^/modulos/(\d+)/destinos$#', $rota, $m) && $metodo === 'GET') {
        modulos_destinos((int)$m[1]);
    }
    if (preg_match('#^/modulos/(\d+)/copiar$#', $rota, $m) && $metodo === 'POST') {
        modulos_copiar((int)$m[1]);
    }
    // A ordem inteira do módulo (o arrastar da tela). Mora no
    // routes/disciplinas.php porque é lá que a disciplina vive.
    if (preg_match('#^/modulos/(\d+)/organizar$#', $rota, $m) && $metodo === 'PUT') {
        modulos_organizar((int)$m[1]);
    }
    if (preg_match('#^/modulos/(\d+)/liberar$#', $rota, $m)) {
        if ($metodo === 'POST')   { modulos_liberar((int)$m[1]);           }
        if ($metodo === 'DELETE') { modulos_retirar_liberacao((int)$m[1]); }
    }
    // 📌 01/09/2026b — liberar o módulo para a TURMA inteira.
    // Repare no `$` do padrão de cima: "/liberar" e "/liberar-turma"
    // são endereços diferentes e não se confundem.
    if (preg_match('#^/modulos/(\d+)/liberar-turma$#', $rota, $m)) {
        if ($metodo === 'POST')   { modulos_liberar_turma((int)$m[1]);           }
        if ($metodo === 'DELETE') { modulos_retirar_liberacao_turma((int)$m[1]); }
    }

    // ---- Alunos e o PRAZO de cada um (01/09/2026) ----
    // A tela onde a secretaria diz de quando conta o relógio dos
    // módulos. Desde 01/09/2026b a data nasce sozinha no primeiro
    // acesso; aqui a escola corrige, muda o intervalo ou tira.
    if ($rota === '/alunos' && $metodo === 'GET') { alunos_listar(); }
    if ($rota === '/alunos/prazo') {
        if ($metodo === 'POST')   { alunos_salvar_prazo(); }
        if ($metodo === 'DELETE') { alunos_tirar_prazo();  }
    }
    // Os módulos de UM aluno, com o cadeado de cada um — é a tela
    // de onde a secretaria libera o próximo módulo pra ele.
    // A matrícula pode ter letra, então não é (\d+).
    if (preg_match('#^/alunos/([0-9A-Za-z]+)/modulos$#', $rota, $m) && $metodo === 'GET') {
        alunos_modulos($m[1]);
    }

    // ---- Turmas (📌 01/09/2026b) ----
    // Vêm do Sponte na entrada do aluno; esta rota só lista o que
    // o EAD já conhece, pra secretaria escolher qual vai liberar.
    if ($rota === '/turmas' && $metodo === 'GET') { turmas_listar(); }

    // ---- Relatórios (📌 01/09/2026c) ----
    // O boletim da turma: um aluno por linha, a média de cada
    // módulo e de cada disciplina. É a tela que se imprime.
    if ($rota === '/relatorios/turmas' && $metodo === 'GET') { relatorios_turmas(); }
    if ($rota === '/relatorios/notas'  && $metodo === 'GET') { relatorios_notas();  }
    // 📌 01/09/2026d — o boletim de UM aluno, com a nota de cada
    // exercício. Vertical, feito pra entregar na mão dele.
    if ($rota === '/relatorios/aluno'  && $metodo === 'GET') { relatorios_aluno();  }

    // ---- Disciplinas (dentro do módulo) ----
    // ---- 💬 AS DÚVIDAS, do lado de quem responde (09/09/2026) ----
    if ($rota === '/duvidas' && $metodo === 'GET') { duvidas_fila(); }
    // 🔔 O número da bolinha do menu (10/09/2026).
    if ($rota === '/duvidas/avisos' && $metodo === 'GET') { duvidas_avisos_da_escola(); }
    if (preg_match('#^/duvidas/(\d+)$#', $rota, $m) && $metodo === 'GET') {
        duvidas_conversa((int)$m[1]);
    }
    if (preg_match('#^/duvidas/(\d+)/mensagens$#', $rota, $m) && $metodo === 'POST') {
        duvidas_responder((int)$m[1]);
    }
    if (preg_match('#^/duvidas/(\d+)/fechar$#', $rota, $m) && $metodo === 'POST') {
        duvidas_fechar((int)$m[1]);
    }
    if (preg_match('#^/duvidas/(\d+)/reabrir$#', $rota, $m) && $metodo === 'POST') {
        duvidas_reabrir((int)$m[1]);
    }
    // 📎 O anexo do chat (02/10/2026), dos dois lados. Como o do
    // material, não pede crachá: quem manda é o selo no endereço.
    if (preg_match('#^/duvidas/anexos/(\d+)$#', $rota, $m) && $metodo === 'GET') {
        duvidas_baixar_anexo((int)$m[1]);
    }
    // Quem pode virar dono de uma disciplina.
    if ($rota === '/professores' && $metodo === 'GET') { duvidas_professores(); }

    // ---- 📜 O histórico do painel (02/10/2026), só do super ----
    if ($rota === '/registro' && $metodo === 'GET') { registro_listar(); }

    if ($rota === '/disciplinas' && $metodo === 'GET')  { disciplinas_listar(); }
    if ($rota === '/disciplinas' && $metodo === 'POST') { disciplinas_criar();  }
    if (preg_match('#^/disciplinas/(\d+)$#', $rota, $m)) {
        if ($metodo === 'PUT')    { disciplinas_atualizar((int)$m[1]); }
        if ($metodo === 'DELETE') { disciplinas_excluir((int)$m[1]);   }
    }

    // ---- Aulas ----
    if ($rota === '/aulas' && $metodo === 'GET')  { aulas_listar(); }
    if ($rota === '/aulas' && $metodo === 'POST') { aulas_criar();  }
    if (preg_match('#^/aulas/(\d+)$#', $rota, $m)) {
        if ($metodo === 'GET')    { aulas_obter((int)$m[1]);     }
        if ($metodo === 'PUT')    { aulas_atualizar((int)$m[1]); }
        if ($metodo === 'DELETE') { aulas_excluir((int)$m[1]);   }
    }

    // ---- Material de apoio da aula ----
    if (preg_match('#^/aulas/(\d+)/materiais$#', $rota, $m)) {
        if ($metodo === 'GET') { materiais_listar((int)$m[1]);       }
        if ($metodo === 'PUT') { materiais_salvar_links((int)$m[1]); }
    }
    if (preg_match('#^/aulas/(\d+)/materiais/arquivo$#', $rota, $m) && $metodo === 'POST') {
        materiais_subir_arquivo((int)$m[1]);
    }
    if (preg_match('#^/materiais/(\d+)$#', $rota, $m) && $metodo === 'DELETE') {
        materiais_excluir((int)$m[1]);
    }
    // O download é a única rota que não pede crachá — quem manda é
    // o selo no endereço. Ver o comentário em materiais_baixar().
    if (preg_match('#^/materiais/(\d+)/arquivo$#', $rota, $m) && $metodo === 'GET') {
        materiais_baixar((int)$m[1]);
    }

    // ---- Exercícios / quiz (lado do professor) ----
    if ($rota === '/exercicios' && $metodo === 'GET')  { exercicios_listar(); }
    if ($rota === '/exercicios' && $metodo === 'POST') { exercicios_criar();  }
    if (preg_match('#^/exercicios/(\d+)$#', $rota, $m)) {
        if ($metodo === 'GET')    { exercicios_obter((int)$m[1]);     }
        if ($metodo === 'PUT')    { exercicios_atualizar((int)$m[1]); }
        if ($metodo === 'DELETE') { exercicios_excluir((int)$m[1]);   }
    }
    if (preg_match('#^/exercicios/(\d+)/questoes$#', $rota, $m) && $metodo === 'PUT') {
        exercicios_salvar_questoes((int)$m[1]);
    }
    if (preg_match('#^/exercicios/(\d+)/notas$#', $rota, $m) && $metodo === 'GET') {
        exercicios_notas((int)$m[1]);
    }

    // ---- O lado do ALUNO ----
    // Repare que é um bloco separado: nada aqui compartilha função
    // com as rotas de admin acima. Quem entra como aluno não tem
    // como cair, por engano, numa rota que edita conteúdo.
    if ($rota === '/aluno/curso' && $metodo === 'GET') { aluno_curso(); }

    // O índice de exercícios do aluno. Serve as duas abas de
    // baixo: "Exercícios" (o que fazer) e "Notas" (como foi).
    if ($rota === '/aluno/exercicios' && $metodo === 'GET') { aluno_exercicios(); }

    if (preg_match('#^/aluno/aulas/(\d+)$#', $rota, $m) && $metodo === 'GET') {
        aluno_abrir_aula((int)$m[1]);
    }
    // 📓 O caderno do aluno (02/09/2026). Privado: a matrícula sai
    // do crachá, e a rota passa pela mesma porta da aula.
    if (preg_match('#^/aluno/aulas/(\d+)/anotacao$#', $rota, $m) && $metodo === 'PUT') {
        aluno_salvar_anotacao((int)$m[1]);
    }
    if (preg_match('#^/aluno/aulas/(\d+)/visto$#', $rota, $m) && $metodo === 'POST') {
        aluno_marcar_visto((int)$m[1]);
    }
    if (preg_match('#^/aluno/exercicios/(\d+)$#', $rota, $m) && $metodo === 'GET') {
        aluno_abrir_exercicio((int)$m[1]);
    }
    if (preg_match('#^/aluno/exercicios/(\d+)/responder$#', $rota, $m) && $metodo === 'POST') {
        aluno_responder_exercicio((int)$m[1]);
    }

    // ---- 💬 AS DÚVIDAS DO ALUNO (09/09/2026) ----
    // O chat do aluno com o professor da disciplina. As do aluno
    // ficam AQUI, no bloco dele; as de quem responde estão lá em
    // cima, junto do resto do painel.
    if (preg_match('#^/aluno/aulas/(\d+)/duvidas$#', $rota, $m)) {
        if ($metodo === 'GET')  { duvidas_do_aluno_na_aula((int)$m[1]); }
        if ($metodo === 'POST') { duvidas_abrir((int)$m[1]);            }
    }
    if ($rota === '/aluno/duvidas' && $metodo === 'GET') { duvidas_do_aluno(); }
    if (preg_match('#^/aluno/duvidas/(\d+)$#', $rota, $m) && $metodo === 'GET') {
        duvidas_conversa_do_aluno((int)$m[1]);
    }
    if (preg_match('#^/aluno/duvidas/(\d+)/mensagens$#', $rota, $m) && $metodo === 'POST') {
        duvidas_aluno_responder((int)$m[1]);
    }
    // 📌 10/09/2026 — o aluno encerra, e o número da bolinha dele.
    if (preg_match('#^/aluno/duvidas/(\d+)/encerrar$#', $rota, $m) && $metodo === 'POST') {
        duvidas_aluno_encerrar((int)$m[1]);
    }
    if ($rota === '/aluno/duvidas/avisos' && $metodo === 'GET') { duvidas_avisos_do_aluno(); }

    // ---- 🎓 O CERTIFICADO DO MINICURSO (25/11/2026) ----
    // A regra (nota mínima 6, 2 tentativas) mora no lib/Certificados.php.
    if (preg_match('#^/aluno/minicursos/(\d+)/certificado$#', $rota, $m) && $metodo === 'POST') {
        certificados_do_aluno((int)$m[1]);
    }
    // O PDF (sem crachá: a chave é o selo) e a conferência PÚBLICA
    // do código — é o que a empresa do aluno consulta.
    if (preg_match('#^/certificados/([A-Za-z0-9-]{12,20})/pdf$#', $rota, $m) && $metodo === 'GET') {
        certificados_pdf($m[1]);
    }
    if (preg_match('#^/certificados/conferir/([A-Za-z0-9-]{1,40})$#', $rota, $m) && $metodo === 'GET') {
        certificados_conferir($m[1]);
    }
    // O painel: a lista, reimprimir, e a assinatura da direção.
    if ($rota === '/certificados' && $metodo === 'GET') { certificados_listar(); }
    if ($rota === '/certificados/assinatura') {
        if ($metodo === 'GET')  { certificados_assinatura_ver();    }
        if ($metodo === 'POST') { certificados_assinatura_trocar(); }
    }
    // (GET e não POST: é leitura, e o Histórico do painel só anota
    // alteração — um POST aqui viraria "Alteração no painel".)
    if (preg_match('#^/certificados/([A-Za-z0-9-]{12,20})/link$#', $rota, $m) && $metodo === 'GET') {
        certificados_link_do_painel($m[1]);
    }

    // (As rotas de exercícios entram aqui nas próximas fases.)

    // Se chegou até aqui, ninguém atendeu: o caminho não existe.
    // 🔒 A mensagem repete o caminho pedido, mas não diz quais
    //    caminhos EXISTEM — isso seria entregar o mapa da casa.
    Http::error('Rota não encontrada: ' . $rota, 404);

} catch (Throwable $e) {
    // Deu um erro que ninguém previu.
    //
    // 🔒 Repare que NÃO usamos Http::error com a mensagem do erro.
    // A erroInterno escreve o detalhe no log (que só nós lemos) e
    // mostra pro usuário uma frase genérica. Mensagem detalhada
    // na tela entrega nome de tabela e caminho de pasta pra quem
    // está tentando invadir.
    Http::erroInterno($e);
}
