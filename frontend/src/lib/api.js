// ============================================================
// api.js — O RECADEIRO.
//
// Toda vez que uma tela precisa falar com o servidor, ela fala
// com este arquivo. Nenhuma tela chama fetch() direto.
//
// Por que centralizar? Porque tem três coisas chatas que
// precisam acontecer em TODO pedido:
//   1. mandar o crachá (o token) junto;
//   2. traduzir o erro do servidor numa frase legível;
//   3. perceber quando o crachá venceu e mandar pro login.
// Se cada tela fizesse isso sozinha, bastaria esquecer numa
// delas pra aparecer um bug esquisito só naquela tela.
// ============================================================

// Onde o crachá fica guardado no navegador.
// localStorage = a gaveta que sobrevive a fechar o navegador.
const CHAVE_TOKEN = 'etp_ead_token'
const CHAVE_USER = 'etp_ead_user'
const CHAVE_UNIDADE = 'etp_ead_unidade'

// ------------------------------------------------------------
// A GAVETA DO CRACHÁ
// ------------------------------------------------------------

export function lerToken() {
  return localStorage.getItem(CHAVE_TOKEN)
}

export function lerUsuario() {
  const cru = localStorage.getItem(CHAVE_USER)
  if (!cru) return null
  try {
    return JSON.parse(cru)
  } catch {
    // Se o que está guardado estiver estragado, é melhor tratar
    // como "ninguém logado" do que quebrar a tela inteira.
    return null
  }
}

export function guardarSessao(token, usuario) {
  localStorage.setItem(CHAVE_TOKEN, token)
  localStorage.setItem(CHAVE_USER, JSON.stringify(usuario))
}

export function limparSessao() {
  localStorage.removeItem(CHAVE_TOKEN)
  localStorage.removeItem(CHAVE_USER)
  localStorage.removeItem(CHAVE_UNIDADE)
}

// ------------------------------------------------------------
// A UNIDADE QUE O SUPER-ADMIN ESTÁ OLHANDO
//
// A ETP tem 3 unidades (Vitória, Candeias, Gravatá). Quem é
// admin DE UMA unidade não escolhe nada: a unidade vem no crachá
// e o servidor ignora qualquer coisa diferente que o navegador
// mandar — é assim que uma unidade não enxerga a outra.
//
// Mas o SUPER-ADMIN atende as três, então ele precisa dizer em
// qual está mexendo. Guardar a escolha aqui e mandar em TODA
// chamada evita ter que lembrar de pôr "?unidade=" no endereço de
// cada tela — e esquecer numa delas seria um erro chato de achar.
//
// ⚠️ O QUE VIAJA É O NÚMERO DA UNIDADE, NÃO O NOME.
// Isto foi um bug de verdade: "Vitória" e "Gravatá" davam
// "Unidade inválida" e Candeias funcionava. O motivo é que
// cabeçalho HTTP não é feito pra acento — o navegador manda o "ó"
// como um byte latin-1 e o banco guarda UTF-8, então os dois
// textos deixam de ser iguais. Número não tem acento nem
// maiúscula: atravessa igual em qualquer navegador.
//
// O nome fica guardado junto só pra escrever na tela.
// ------------------------------------------------------------

export function lerUnidadeEscolhida() {
  const cru = localStorage.getItem(CHAVE_UNIDADE)
  if (!cru) return null
  try {
    const u = JSON.parse(cru)
    return u && u.id ? u : null
  } catch {
    // Guardado estragado (ou no formato antigo, que era só o
    // nome): trata como "ainda não escolheu" e pede de novo.
    return null
  }
}

export function definirUnidadeEscolhida(unidade) {
  if (unidade && unidade.id) {
    localStorage.setItem(CHAVE_UNIDADE, JSON.stringify({ id: unidade.id, nome: unidade.nome }))
  } else {
    localStorage.removeItem(CHAVE_UNIDADE)
  }
}

// ------------------------------------------------------------
// O ERRO QUE AS TELAS RECEBEM
//
// Uma classe própria pra que a tela consiga perguntar
// "qual foi o código?" (404? 423?) e não só ler a frase.
// Isso importa: 423 significa "módulo trancado", e a tela
// precisa mostrar o cadeado em vez de uma mensagem de erro.
// ------------------------------------------------------------
export class ErroApi extends Error {
  constructor(mensagem, status, dados) {
    super(mensagem)
    this.name = 'ErroApi'
    this.status = status
    this.dados = dados
  }
}

// ------------------------------------------------------------
// O QUE FAZER QUANDO O CRACHÁ VENCE
//
// Quem sabe mostrar a tela de login é o App, não este arquivo.
// Então aqui a gente só guarda o aviso que ele deixou.
// ------------------------------------------------------------
let aoExpirar = null

export function definirAoExpirar(funcao) {
  aoExpirar = funcao
}

// ------------------------------------------------------------
// O PEDIDO EM SI
//
// caminho: '/aluno/curso'  (sem o /api — ele é colocado aqui)
// ------------------------------------------------------------
async function pedir(caminho, opcoes = {}) {
  const { metodo = 'GET', corpo, semCracha = false } = opcoes

  const cabecalhos = {}
  let corpoPronto

  // ---- O corpo do pedido ----
  if (corpo instanceof FormData) {
    // Arquivo indo pro servidor (upload de PDF).
    // ⚠️ NÃO definir Content-Type aqui: o navegador precisa
    // escrever esse cabeçalho sozinho, porque ele inclui uma
    // "senha" que separa os pedaços do arquivo. Se a gente
    // escrever na mão, o PHP não consegue ler o arquivo.
    corpoPronto = corpo
  } else if (corpo !== undefined) {
    cabecalhos['Content-Type'] = 'application/json'
    corpoPronto = JSON.stringify(corpo)
  }

  // ---- O crachá ----
  const token = lerToken()
  if (token && !semCracha) {
    cabecalhos['Authorization'] = 'Bearer ' + token
  }

  // ---- A unidade escolhida (só serve pro super-admin) ----
  // Vai o NÚMERO, nunca o nome — ver o aviso lá em cima sobre o
  // acento. Pra admin de unidade o servidor IGNORA isto e usa o
  // crachá, então mandar sempre não abre brecha nenhuma.
  const unidade = lerUnidadeEscolhida()
  if (unidade && !semCracha) {
    cabecalhos['X-Unidade-Id'] = String(unidade.id)
  }

  // ------------------------------------------------------------
  // 🔒 O ENDEREÇO DE LEITURA VAI SEMPRE DIFERENTE.
  //
  // Isto existe por causa de um problema REAL de produção
  // (21/08/2026). O servidor da escola tem um cache na frente da
  // API. Em funcionamento normal ele não atrapalha: toda resposta
  // sai com "não guarde isso" (o Http::semCache do backend).
  //
  // ⚠️ O buraco é justamente quando a API QUEBRA: um erro fatal
  // acontece ANTES de o PHP conseguir escrever cabeçalho nenhum,
  // então a página de erro sai sem o "não guarde isso" — e o
  // cache guarda ELA. A partir daí, o erro continua sendo
  // servido depois de o problema já estar resolvido, e não tem
  // Ctrl+F5 que resolva (quem está guardando é o servidor, não o
  // navegador). Foi o que aconteceu: a tela do banco de questões
  // recebia HTML de erro no lugar do JSON e mostrava
  // "Cannot read properties of null".
  //
  // Com um número diferente no fim, cada leitura é um endereço
  // novo e o cache nunca tem o que devolver. Não se perde nada:
  // a API já pedia pra não ser guardada. Só GET, que é o único
  // que o cache guarda.
  //
  // O backend não vê diferença: ele lê o caminho com
  // parse_url(PHP_URL_PATH), que joga fora tudo depois do "?".
  // ------------------------------------------------------------
  let endereco = '/api' + caminho
  if (metodo === 'GET') {
    endereco += (endereco.includes('?') ? '&' : '?') + '_=' + Date.now()
  }

  // ---- A ida ----
  let resposta
  try {
    resposta = await fetch(endereco, {
      method: metodo,
      headers: cabecalhos,
      body: corpoPronto,
    })
  } catch {
    // Nem chegou no servidor: internet caiu, servidor desligado.
    // Erro de rede não tem código HTTP — por isso o status 0.
    throw new ErroApi(
      'Não consegui falar com o servidor. Confira sua internet e tente de novo.',
      0,
    )
  }

  // ---- A volta ----
  // Algumas respostas não têm conteúdo nenhum (um DELETE, por
  // exemplo). Tentar ler JSON de resposta vazia dá erro, então a
  // gente lê o texto primeiro e só converte se tiver algo.
  const texto = await resposta.text()
  let dados = null
  if (texto) {
    try {
      dados = JSON.parse(texto)
    } catch {
      dados = null
    }
  }

  if (!resposta.ok) {
    // 401 = o crachá venceu ou nunca valeu.
    // Limpa a gaveta e avisa o App pra levar a pessoa de volta ao
    // login, em vez de deixar a tela quebrada mostrando erro.
    if (resposta.status === 401) {
      limparSessao()
      if (aoExpirar) aoExpirar()
    }

    // O servidor manda a explicação no campo "message" (é o que o
    // Http::error do backend escreve). Se por algum motivo não
    // vier nada, a gente inventa uma frase — melhor uma frase
    // vaga do que uma tela em branco sem explicação nenhuma.
    const mensagem =
      (dados && dados.message) || 'Algo deu errado. Tente de novo em instantes.'

    throw new ErroApi(mensagem, resposta.status, dados)
  }

  return dados
}

// ------------------------------------------------------------
// OS ATALHOS QUE AS TELAS USAM
// ------------------------------------------------------------
export const api = {
  get: (caminho) => pedir(caminho),
  post: (caminho, corpo) => pedir(caminho, { metodo: 'POST', corpo }),
  put: (caminho, corpo) => pedir(caminho, { metodo: 'PUT', corpo }),
  delete: (caminho, corpo) => pedir(caminho, { metodo: 'DELETE', corpo }),

  // O login é o único que vai SEM crachá — é ele que traz o crachá.
  login: (corpo) => pedir('/auth/login', { metodo: 'POST', corpo, semCracha: true }),

  // A entrada pelo atalho "Minhas aulas" do Minhas Apostilas.
  // Também vai sem crachá, pelo mesmo motivo do login: é ela que
  // traz o crachá. E vai sem crachá DE PROPÓSITO mesmo quando já
  // existe um guardado — se o computador é compartilhado, quem
  // manda é o passe que acabou de chegar, não a sessão que ficou.
  entrarComPasse: (passe) =>
    pedir('/auth/passe', { metodo: 'POST', corpo: { passe }, semCracha: true }),

  validar: () => pedir('/auth/validate'),

  // "Por onde eu entro?" — o endereço do Minhas Apostilas, que é a
  // porta de entrada do sistema desde 27/08/2026. Quem pergunta é
  // a tela de quem digitou o endereço do EAD direto no navegador,
  // e ela é vista justamente por quem NÃO está logado: vai sem
  // crachá.
  ondeEntrar: () => pedir('/onde-entrar', { semCracha: true }),
}
