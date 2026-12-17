<?php
// ============================================================
// usuarios.php — QUEM TEM CONTA NESTE SISTEMA.
//
// ⚠️ ESTE ARQUIVO ENCOLHEU MUITO EM 27/08/2026, e o motivo é bom:
// as contas não moram mais aqui. Quem cadastra gente é o Minhas
// Apostilas, e a pessoa entra no painel de lá. A conta daqui
// virou só o ESPELHO dela — criada sozinha na primeira entrada,
// em auth_conta_espelho() (routes/auth.php).
//
// O QUE SAIU, E POR QUÊ:
//   • criar conta      → criar aqui produziria uma conta que não
//     consegue entrar em lugar nenhum. Botão que não funciona é
//     pior que botão que não existe.
//   • resetar a senha do aluno → o aluno não tem mais senha neste
//     sistema. Ele entra pelo Minhas Apostilas, e a senha dele é
//     resetada lá.
//   • a busca de alunos no Sponte → ela existia só pra chegar no
//     botão de resetar senha. Sem ele, não sobrou o que fazer com
//     a lista.
//
// O QUE FICOU, E POR QUÊ:
//   • ver quem tem conta → é como se confere se o espelhamento
//     funcionou, e quem cadastrou o quê.
//   • trocar a senha de uma conta → é o que mantém viva a CHAVE
//     RESERVA (/admin/login, só pro super). Sem isto, a única
//     forma de mexer na senha da conta reserva seria pelo banco,
//     na mão, pelo cPanel.
//   • apagar uma conta → pra limpar conta antiga que não
//     corresponde mais a ninguém do Minhas Apostilas.
//
// 🔒 TUDO AQUI É SÓ DO SUPER-ADMIN. Antes a coordenação enxergava
// a equipe da unidade dela; agora nem isso — esta tela virou
// ferramenta de manutenção, e manutenção é do super.
// ============================================================


// ------------------------------------------------------------
// GET /usuarios — { equipe: [...] }
//
// A lista das contas que existem neste banco.
// ------------------------------------------------------------
function usuarios_listar(): void
{
    Auth::requireSuper();   // 🔒 só o super-admin

    $pdo = Database::conn();

    // O super vê todo mundo, das três unidades — não existe mais o
    // caminho "coordenação vê só a dela", porque coordenação não
    // entra mais nesta tela.
    $stmt = $pdo->query(
        'SELECT u.id, u.nome, u.usuario, u.role, u.ativo, u.apostilas_admin_id,
                un.nome AS unidade
           FROM usuarios u
           LEFT JOIN unidades un ON un.id = u.unidade_id
          ORDER BY FIELD(u.role, "super", "unidade", "professor"), u.nome'
    );

    $equipe = array_map(fn(array $u) => [
        'id'      => (int)$u['id'],
        'nome'    => $u['nome'],
        'usuario' => $u['usuario'],
        'role'    => $u['role'],
        'unidade' => $u['unidade'],
        'ativo'   => (bool)$u['ativo'],
        // 🔑 A informação nova e mais útil desta tela: esta conta já
        // está ligada a alguém do Minhas Apostilas?
        //
        // 'ligada'  = a pessoa já entrou pelo menos uma vez por lá.
        // 'antiga'  = a conta existe desde antes da mudança e ainda
        //             não foi reencontrada. NÃO é erro: ela só será
        //             adotada na primeira vez que a pessoa entrar
        //             pelo Minhas Apostilas com o mesmo usuário.
        'ligada'  => $u['apostilas_admin_id'] !== null,
    ], $stmt->fetchAll());

    Http::json(['equipe' => $equipe]);
}


// ------------------------------------------------------------
// PUT /usuarios/equipe/{id}/senha — o super-admin põe uma senha
// nova numa conta.
//
// 🔑 O USO DE VERDADE DISTO HOJE: manter a CHAVE RESERVA no ar.
// A chave reserva é o /admin/login escondido, que só abre pra
// super. As contas espelhadas do Minhas Apostilas nascem com uma
// senha sorteada e jogada fora — ninguém no mundo a conhece. Se
// um dia um super precisar entrar pela chave reserva, é por aqui
// que ele ganha uma senha que funciona.
//
// E note que nem o super-admin consegue LER a senha de ninguém —
// ele só troca por outra, e avisa a pessoa.
// ------------------------------------------------------------
function usuarios_trocar_senha(int $id): void
{
    Auth::requireSuper();   // 🔒 só o super-admin
    $b = Http::body();

    $nova = (string)($b['senha'] ?? '');
    // 🔒 8 caracteres pra quem é da escola. Não é frescura: a conta
    // de um coordenador abre o conteúdo de uma unidade inteira, e a
    // de super abre as três.
    if (mb_strlen($nova) < 8) {
        Http::error('A senha da escola precisa ter pelo menos 8 caracteres.', 400);
    }

    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        Http::error('Conta não encontrada.', 404);
    }

    $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
        ->execute([password_hash($nova, PASSWORD_DEFAULT), $id]);

    Http::json(['mensagem' => 'Senha trocada. Avise a pessoa qual é a nova.']);
}


// ------------------------------------------------------------
// DELETE /usuarios/equipe/{id} — apaga uma conta deste banco.
//
// ⚠️ Serve pra limpar conta ANTIGA que não corresponde mais a
// ninguém do Minhas Apostilas. Não serve pra "tirar o acesso de
// alguém": quem entra pelo Minhas Apostilas e tem a conta apagada
// aqui simplesmente ganha uma nova na próxima entrada. Tirar o
// acesso de verdade é desativar a pessoa LÁ.
//
// 🔑 E o conteúdo que a pessoa cadastrou NÃO é apagado junto: a
// ligação criado_por é ON DELETE SET NULL, então a aula continua
// no lugar, só sem autor.
// ------------------------------------------------------------
function usuarios_excluir(int $id): void
{
    $payload = Auth::requireSuper();   // 🔒 só o super-admin

    // ⚠️ Ninguém apaga a própria conta. Não é regra de etiqueta: o
    // super que se apagasse perderia no mesmo clique o acesso a
    // esta tela — e a saída seria mexer no banco na mão, com o
    // sistema no ar.
    if ((int)($payload['adminId'] ?? 0) === $id) {
        Http::error('Você não pode apagar a sua própria conta.', 400);
    }

    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT role FROM usuarios WHERE id = ?');
    $stmt->execute([$id]);
    $role = $stmt->fetchColumn();

    if ($role === false) {
        Http::error('Conta não encontrada.', 404);
    }

    // ⚠️ E não pode sobrar zero super-admin no sistema. Isso ficou
    // MAIS grave depois da mudança de 27/08: sem nenhum super, a
    // chave reserva não abre pra ninguém — e se a ponte com o
    // Minhas Apostilas cair, o painel fica inalcançável.
    if ($role === 'super') {
        $sobram = (int)$pdo->query(
            "SELECT COUNT(*) FROM usuarios WHERE role = 'super' AND ativo = 1"
        )->fetchColumn();
        if ($sobram <= 1) {
            Http::error(
                'Este é o único administrador geral, e é ele que guarda a chave ' .
                'reserva do sistema. Não dá para apagar.',
                400
            );
        }
    }

    $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);

    Http::json(['mensagem' => 'Conta apagada.']);
}
