<?php
// ============================================================
// config.example.php — O MODELO do arquivo de configuração.
//
// ⚠️ ESTE ARQUIVO AQUI NÃO TEM SEGREDO NENHUM. Ele é só o molde,
// com os campos em branco. Por isso ele PODE ir pro GitHub.
//
// O arquivo de verdade se chama config.php (sem o ".example") e
// tem a senha do banco e a chave que assina os logins. Esse
// NUNCA vai pro GitHub — ele está bloqueado no .gitignore.
//
// COMO USAR:
//   1. Faça uma cópia deste arquivo com o nome config.php
//   2. Preencha os campos marcados com PREENCHER
//   3. Pronto. O sistema lê o config.php sozinho.
// ============================================================

return [

    // --------------------------------------------------------
    // BANCO DE DADOS — onde ficam guardadas as aulas e as notas.
    //
    // 🔒 O EAD tem banco PRÓPRIO, separado do Minhas Apostilas.
    // Motivo: se um dia um dos dois for invadido, o outro não cai
    // junto. Nunca reaproveitar o mesmo usuário de banco.
    // --------------------------------------------------------
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'PREENCHER_nome_do_banco',   // ex.: etp_ead (produção) / etp_ead_db (seu PC)
        'user' => 'PREENCHER_usuario',
        'pass' => 'PREENCHER_senha',
    ],

    // --------------------------------------------------------
    // JWT — o "crachá" que o usuário recebe quando faz login.
    //
    // Como funciona: ao entrar, o servidor entrega um crachá
    // assinado. A cada pedido, o navegador mostra o crachá e o
    // servidor confere a assinatura. Se a assinatura bate, é
    // porque foi ele mesmo que emitiu.
    //
    // 🔒 'secret' é a CANETA que assina os crachás. Quem tiver
    // essa chave consegue fabricar crachá falso e entrar como
    // qualquer pessoa, inclusive como super-admin. Por isso:
    //   • gerar uma chave ALEATÓRIA (comando abaixo)
    //   • uma chave DIFERENTE da do Minhas Apostilas
    //   • nunca colar em chat, e-mail, print ou GitHub
    //
    // Gerar a chave (no terminal):
    //   php -r "echo bin2hex(random_bytes(32));"
    // --------------------------------------------------------
    'jwt' => [
        'secret' => 'PREENCHER_chave_aleatoria_de_64_caracteres',
        'ttl'    => 28800,   // 🔒 validade do crachá em segundos (8h = 1 dia de aula)
    ],

    // --------------------------------------------------------
    // CORS — a lista de sites que têm permissão de conversar
    // com esta API.
    //
    // 🔒 Isto é uma LISTA FECHADA de propósito. Se estivesse
    // aberto pra todo mundo ("*"), um site falso poderia usar o
    // login do aluno pra puxar as notas dele por trás. Só
    // acrescente endereço aqui se souber exatamente por quê.
    // --------------------------------------------------------
    'cors_origins' => [
        'http://localhost:5173',                      // seu PC, enquanto desenvolve
        'https://minhasaulas.etpeducacional.com.br',        // o site de verdade
    ],

    // --------------------------------------------------------
    // ONDE FICAM OS ARQUIVOS ENVIADOS
    //
    // 🔒 Esta pasta fica FORA da parte pública do site. Ninguém
    // consegue baixar nada digitando o endereço no navegador —
    // só o PHP lê o arquivo do disco e entrega pra quem tem
    // direito. É o que impede um trabalho de aluno de virar
    // link público.
    // --------------------------------------------------------
    // --------------------------------------------------------
    // A LIGAÇÃO COM O MINHAS APOSTILAS
    //
    // O aluno entra no Minhas Apostilas, clica em "Minhas aulas"
    // e chega aqui já logado. Ele traz um "passe", e este sistema
    // liga de volta pro Minhas Apostilas — servidor com servidor —
    // pra perguntar de quem é aquele passe.
    //
    // 🔒 'segredo' é o que prova, pro outro lado, que quem está
    // perguntando é este servidor. Tem que ser EXATAMENTE IGUAL ao
    // 'ead' => 'segredo' do config.php do Minhas Apostilas, e
    // diferente de todas as outras chaves.
    //
    // Em branco = a entrada pelo atalho não funciona, e o login
    // normal continua igual. Nada quebra.
    // --------------------------------------------------------
    'apostilas' => [
        'url'     => 'https://minhasapostilas.etpeducacional.com.br',
        'segredo' => '',     // gerar com o gerar-segredo-ead.bat
    ],

    'uploads_dir'   => __DIR__ . '/../uploads',
    'max_upload_mb' => 20,   // 🔒 tamanho máximo aceito por arquivo

    // 🔒 Tipos de arquivo aceitos no envio de exercício.
    // Lista FECHADA: o que não está aqui é recusado. E o tipo é
    // conferido pelo CONTEÚDO do arquivo, não pela extensão do
    // nome (renomear virus.exe para trabalho.pdf não engana).
    'upload_mimes' => [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],

    // --------------------------------------------------------
    // MODO DO SISTEMA
    //
    // 🔒 'producao' => true faz o sistema ESCONDER os detalhes
    // dos erros. Uma mensagem tipo "erro na tabela usuarios
    // linha 42" ajuda muito quem está atacando: entrega o nome
    // das tabelas e o caminho das pastas. Em produção o usuário
    // vê só "Ocorreu um erro" e o detalhe vai pro log.
    //
    // No seu computador, deixe false pra conseguir enxergar o
    // que deu errado.
    // --------------------------------------------------------
    'producao' => true,

    // --------------------------------------------------------
    // TRAVA CONTRA FORÇA BRUTA no login
    // (força bruta = robô tentando milhares de senhas)
    // --------------------------------------------------------
    //
    // São DOIS limites diferentes, e isso é importante:
    // o do IP precisa ser MUITO maior que o da conta, porque a
    // escola inteira sai para a internet por um endereço só.
    // Com os dois iguais, cinco alunos errando a senha trancariam
    // a unidade inteira, inclusive quem digitou certo.
    'login_max_tentativas'    => 5,    // erros na MESMA conta...
    'login_max_tentativas_ip' => 40,   // ...erros do MESMO endereço
    'login_janela_min'        => 15,   // ...dentro de quantos minutos
    'login_bloqueio_min'      => 15,   // quanto tempo a porta fica travada
];
