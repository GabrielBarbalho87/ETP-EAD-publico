<?php
// ============================================================
// SponteClient.php — Cliente da API do Sponte Educacional (SOAP)
// ------------------------------------------------------------
// Fala com o web service WSAPIEdu do Sponte via cURL, montando o
// envelope SOAP à mão (NÃO usa a extensão php-soap, que pode não
// estar ativa no ServHost). A lógica foi validada em 2026-07-13
// contra a conta real da unidade Vitória.
//
// Cada unidade da ETP tem seu próprio CodigoCliente + Token, então
// cria-se um SponteClient por unidade (ver config/unidades.php).
// ============================================================

class SponteClient
{
    // Endpoint único do web service do Sponte (o mesmo para todas as unidades)
    private const URL = 'https://api.sponteeducacional.net.br/WSAPIEdu.asmx';
    // Namespace base usado no SOAPAction e no elemento raiz do corpo
    private const NS  = 'http://api.sponteeducacional.net.br/';

    private int    $codigoCliente; // Identificação numérica da conta no Sponte (ex: 37479)
    private string $token;         // Chave de acesso da conta (ex: "Mzc0Nzk=")

    // Recebe as credenciais da unidade que este cliente vai consultar
    public function __construct(int $codigoCliente, string $token)
    {
        $this->codigoCliente = $codigoCliente;
        $this->token         = $token;
    }

    // ------------------------------------------------------------
    // callGetAlunos — chama o método GetAlunos com um filtro de busca.
    // O Sponte EXIGE ao menos um parâmetro (ex: "NumeroMatricula=1206"
    // ou "Nome=Maria"). Retorna array de alunos (cada um = array assoc).
    // ------------------------------------------------------------
    public function getAlunos(string $parametrosBusca): array
    {
        $xml = $this->soapCall('GetAlunos', [
            'nCodigoCliente'   => $this->codigoCliente,
            'sToken'           => $this->token,
            'sParametrosBusca' => $parametrosBusca,
        ]);
        return $this->parseNodes($xml, 'wsAluno');
    }

    // ------------------------------------------------------------
    // getAlunoPorMatricula — atalho de login: busca UM aluno pela
    // matrícula. A busca específica traz o registro COMPLETO
    // (Nome, CPF, Situacao, AlunoID...). Retorna o array do aluno
    // ou null se não encontrar.
    // ------------------------------------------------------------
    public function getAlunoPorMatricula(string $matricula): ?array
    {
        // Sanitiza para evitar quebrar o XML/injeção no parâmetro de busca
        $matricula = preg_replace('/[^0-9A-Za-z]/', '', $matricula);
        $alunos = $this->getAlunos("NumeroMatricula={$matricula}");

        foreach ($alunos as $a) {
            // Ignora registros de erro (RetornoOperacao começa com código != 01)
            // e confirma que a matrícula bate exatamente
            if (($a['NumeroMatricula'] ?? '') === $matricula) {
                return $a;
            }
        }
        // Se veio 1 registro completo mesmo sem match exato (defensivo), devolve-o
        if (count($alunos) === 1 && !empty($alunos[0]['AlunoID']) && $alunos[0]['AlunoID'] !== '0') {
            return $alunos[0];
        }
        return null;
    }

    // ------------------------------------------------------------
    // getCursos — retorna o catálogo de cursos da unidade. O filtro
    // "Nome=" (vazio, mas presente) traz TODOS os cursos. Cada curso
    // tem Nome, CursoID, Situacao (Ativo/Inativo), NumeroModulos.
    // ------------------------------------------------------------
    public function getCursos(): array
    {
        $xml = $this->soapCall('GetCursos', [
            'nCodigoCliente'   => $this->codigoCliente,
            'sToken'           => $this->token,
            'sParametrosBusca' => 'Nome=',
        ]);
        return $this->parseNodes($xml, 'wsCurso');
    }

    // ------------------------------------------------------------
    // getMatriculas — retorna as matrículas (contratos) de um aluno.
    // É de onde vem o CURSO do aluno (NomeCurso) e a situação da
    // matrícula (Vigente/Rescindido).
    // ------------------------------------------------------------
    public function getMatriculas(int $alunoId): array
    {
        $xml = $this->soapCall('GetMatriculas', [
            'nCodigoCliente'   => $this->codigoCliente,
            'sToken'           => $this->token,
            'sParametrosBusca' => "AlunoID={$alunoId}",
        ]);
        return $this->parseNodes($xml, 'wsMatricula');
    }

    // ------------------------------------------------------------
    // getCursoVigente — devolve o CURSO e a TURMA da matrícula
    // VIGENTE do aluno (a que está em andamento). É o curso usado
    // para liberar as apostilas. Se não houver vigente, cai na
    // matrícula mais recente com curso. Retorna null se nada.
    //
    // Devolve:
    //   ['curso_id' => 34, 'nome' => 'Enfermagem',
    //    'turma_id' => 1154, 'turma_nome' => 'Enfermagem 2026.2 Manhã …']
    //
    // 📌 01/09/2026b — A TURMA PASSOU A VIR JUNTO.
    //
    // 🔑 E ELA NÃO CUSTA NADA: o Sponte já mandava `TurmaID` e
    // `NomeTurma` dentro da MESMA resposta de onde saía o curso —
    // a gente é que jogava fora. Não há consulta nova, nem tempo a
    // mais na entrada do aluno. (Conferido no Sponte em 01/09/2026,
    // com autorização dela: a matrícula 9802 voltou TurmaID=1154 e
    // NomeTurma="Enfermagem 2026.2 Manhã  S/QUA/QUI".)
    //
    // ⚠️ `turma_id` pode voltar 0 e `turma_nome` vazio: nem toda
    // matrícula tem turma no Sponte (aluno avulso, contrato em
    // montagem). Quem chama precisa tratar isso como "sem turma",
    // não como erro — o aluno entra do mesmo jeito, ele só não
    // entra em nenhuma liberação de turma.
    // ------------------------------------------------------------
    // ------------------------------------------------------------
    // getCursosVigentes — TODOS os cursos das matrículas "Vigente",
    // cada um com a sua turma, na ordem do Sponte, sem repetir curso.
    //
    // 📌 08/12/2026 — ALUNO COM MAIS DE UM CURSO.
    // Uma aluna com Enfermagem + "Minicurso Cálculo de Medicamentos"
    // (dois contratos vigentes) só via o minicurso: o getCursoVigente
    // fica com o PRIMEIRO vigente e o resto era jogado fora. Sem
    // nenhum vigente, cai na mesma reserva de antes (a primeira
    // matrícula com curso).
    // ------------------------------------------------------------
    public function getCursosVigentes(int $alunoId): array
    {
        $vigentes = [];
        $reserva  = null;
        foreach ($this->getMatriculas($alunoId) as $m) {
            $cursoId = (int)($m['CursoID'] ?? 0);
            if ($cursoId <= 0) continue;

            $turmaId   = (int)($m['TurmaID'] ?? 0);
            $turmaNome = trim((string)($m['NomeTurma'] ?? ''));
            $dados = [
                'curso_id'   => $cursoId,
                'nome'       => trim($m['NomeCurso'] ?? ''),
                'turma_id'   => $turmaId > 0 ? $turmaId : null,
                'turma_nome' => ($turmaId > 0 && $turmaNome !== '') ? $turmaNome : null,
            ];

            if (strcasecmp($m['Situacao'] ?? '', 'Vigente') === 0) {
                $vigentes[$cursoId] = $vigentes[$cursoId] ?? $dados;
            } elseif ($reserva === null) {
                $reserva = $dados;
            }
        }
        if ($vigentes) return array_values($vigentes);
        return $reserva ? [$reserva] : [];
    }

    public function getCursoVigente(int $alunoId): ?array
    {
        $matriculas = $this->getMatriculas($alunoId);

        $fallback = null;
        foreach ($matriculas as $m) {
            $cursoId = (int)($m['CursoID'] ?? 0);
            if ($cursoId <= 0) continue;

            $turmaId   = (int)($m['TurmaID'] ?? 0);
            $turmaNome = trim((string)($m['NomeTurma'] ?? ''));

            $dados = [
                'curso_id'   => $cursoId,
                'nome'       => trim($m['NomeCurso'] ?? ''),
                'turma_id'   => $turmaId > 0 ? $turmaId : null,
                // Turma sem número não serve pra liberar nada, então
                // o nome dela sozinho só confundiria a tela.
                'turma_nome' => ($turmaId > 0 && $turmaNome !== '') ? $turmaNome : null,
            ];

            // Prioridade: matrícula com situação "Vigente"
            if (strcasecmp($m['Situacao'] ?? '', 'Vigente') === 0) {
                return $dados;
            }
            // Guarda a primeira válida como reserva
            if ($fallback === null) $fallback = $dados;
        }
        return $fallback;
    }

    // ============================================================
    // INTERNOS
    // ============================================================

    // Monta o envelope SOAP, envia via cURL e devolve o XML de resposta.
    private function soapCall(string $operacao, array $params): string
    {
        // Monta os elementos do corpo (<nCodigoCliente>..</...> etc.)
        $corpo = '';
        foreach ($params as $nome => $valor) {
            $corpo .= "<{$nome}>" . $this->xmlEscape((string)$valor) . "</{$nome}>";
        }

        $envelope = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soap:Body>'
            . "<{$operacao} xmlns=\"" . self::NS . "\">{$corpo}</{$operacao}>"
            . '</soap:Body></soap:Envelope>';

        $ch = curl_init(self::URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,          // Retorna o corpo em vez de imprimir
            CURLOPT_POST           => true,          // Método POST
            CURLOPT_POSTFIELDS     => $envelope,     // O XML montado acima
            CURLOPT_HTTPHEADER     => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "' . self::NS . $operacao . '"',
            ],
            CURLOPT_TIMEOUT        => 30,            // Evita travar a requisição do aluno
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $resposta = curl_exec($ch);
        $erro     = curl_error($ch);
        $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resposta === false) {
            throw new RuntimeException("Falha ao contatar o Sponte: {$erro}");
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("Sponte retornou HTTP {$status}");
        }
        return $resposta;
    }

    // Converte o XML de resposta em array de nós ($tag = 'wsAluno' | 'wsMatricula').
    // Lê por local-name porque os nós vêm com namespace default do Sponte.
    private function parseNodes(string $xml, string $tag): array
    {
        $doc = new DOMDocument();
        // Silencia warnings de XML malformado; tratamos pelo retorno vazio
        if (!@$doc->loadXML($xml)) {
            throw new RuntimeException('Resposta do Sponte não é um XML válido');
        }

        $out = [];
        foreach ($doc->getElementsByTagName($tag) as $node) {
            $reg = [];
            foreach ($node->childNodes as $filho) {
                if ($filho->nodeType !== XML_ELEMENT_NODE) continue;
                // localName ignora o prefixo de namespace
                $reg[$filho->localName] = trim($filho->textContent);
            }
            $out[] = $reg;
        }

        return $this->conferirRetorno($out);
    }

    // ------------------------------------------------------------
    // conferirRetorno — LÊ O RECADO QUE O SPONTE MANDOU JUNTO.
    //
    // Toda resposta do Sponte vem com um campo "RetornoOperacao",
    // que é o Sponte dizendo o que aconteceu. Ele começa com um
    // número:
    //     "01 - Operação Realizada com Sucesso."
    //     "43 - Nenhum registro foi encontrado..."
    //     "25 - Token Inválido."
    //
    // ⚠️ POR QUE ISTO EXISTE (não apagar): antes, este arquivo
    // IGNORAVA esse campo. O resultado é que "token inválido" e
    // "aluno não existe" viravam a MESMA coisa — uma lista vazia.
    // Na prática, se o token de uma unidade vencesse, TODO aluno
    // dela receberia "Matrícula ou senha incorretos", a escola
    // acharia que os alunos estavam esquecendo a senha, e ninguém
    // descobriria o motivo de verdade. Agora o problema aparece.
    //
    // Devolve a lista limpa; ou estoura um erro quando o Sponte
    // recusou a consulta.
    // ------------------------------------------------------------
    private function conferirRetorno(array $nos): array
    {
        if (!$nos) {
            return $nos;
        }

        $recado = trim($nos[0]['RetornoOperacao'] ?? '');
        if ($recado === '' || !preg_match('/^(\d+)/', $recado, $m)) {
            // Sem recado: deixa passar, é resposta de um método que
            // não usa esse campo.
            return $nos;
        }

        $codigo = (int)$m[1];

        // 01 = deu certo. Segue o jogo.
        if ($codigo === 1) {
            return $nos;
        }

        // 43 = a busca foi aceita, só não achou ninguém. Isso é
        // NORMAL (aluno digitou matrícula errada). O Sponte devolve
        // um registro fantasma, todo zerado, só pra carregar o
        // recado — a gente joga fora e entrega uma lista vazia.
        if ($codigo === 43) {
            return [];
        }

        // Qualquer outro código é o Sponte RECUSANDO a consulta
        // (token vencido, conta bloqueada, parâmetro inválido...).
        // Estourar aqui é de propósito: quem chama já trata isso
        // como "não deu pra validar agora" e escreve o motivo no
        // log — em vez de mentir pro aluno dizendo que a senha
        // dele está errada.
        throw new RuntimeException("Sponte recusou a consulta: {$recado}");
    }

    // Escapa caracteres especiais para não quebrar o XML do envelope
    private function xmlEscape(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // ------------------------------------------------------------
    // Utilitário estático: extrai só os dígitos de um CPF formatado
    // ("123.456.789-00" -> "12345678900"). Usado no login para
    // comparar os 6 primeiros dígitos digitados pelo aluno.
    // ------------------------------------------------------------
    public static function cpfDigitos(string $cpf): string
    {
        return preg_replace('/\D/', '', $cpf);
    }
}
