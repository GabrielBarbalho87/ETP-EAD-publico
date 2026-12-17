<?php
// ============================================================
// testar-importar-questoes.php
//
// Confere a leitura de questões a partir de um arquivo do WORD
// (pedido da direcao em 21/08/2026): o professor sobe o .docx e
// as perguntas viram questoes da plataforma.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe dev\testes\testar-importar-questoes.php
//
// A maior parte dos testes NAO precisa da API: eles montam um
// .docx na hora e conferem o que o leitor entendeu. So a parte
// final (a rota) precisa do servidor no ar.
//
// 🔒 NENHUM TESTE ESCREVE EM CONTEUDO DE VERDADE. O que fala com
// a API cria o proprio curso ZZ-TESTE-AUTOMATICO e apaga no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Zip.php';
require $RAIZ . '/backend/lib/LeitorDocx.php';
require $RAIZ . '/backend/lib/ImportadorDeQuestoes.php';

const API = 'http://localhost:8000/api';

$ok = 0; $falhas = [];

function checar(string $oQue, bool $passou, string $detalhe = ''): void
{
    global $ok, $falhas;
    if ($passou) {
        $ok++;
        echo "  ok   {$oQue}\n";
    } else {
        $falhas[] = $oQue . ($detalhe !== '' ? "  -> {$detalhe}" : '');
        echo "  FALHOU  {$oQue}" . ($detalhe !== '' ? "  -> {$detalhe}" : '') . "\n";
    }
}

function titulo(string $t): void { echo "\n== {$t}\n"; }


// ------------------------------------------------------------
// FABRICA DE .DOCX — pra montar arquivos de teste na hora.
//
// Cada linha do teste vira um paragrafo. Uma linha pode pedir
// negrito escrevendo "**assim**" no pedaco que interessa; e
// pode pedir a numeracao automatica do Word com o prefixo
// "@lista0 " ou "@lista1 " (o numero e o nivel do recuo).
// ------------------------------------------------------------
function montarDocx(array $linhas): string
{
    $corpo = '';

    foreach ($linhas as $linha) {
        $lista = null;
        if (preg_match('/^@lista(\d)\s(.*)$/', $linha, $m)) {
            $lista = (int)$m[1];
            $linha = $m[2];
        }

        $pPr = '<w:pPr>';
        if ($lista !== null) {
            $pPr .= '<w:numPr><w:ilvl w:val="' . $lista . '"/><w:numId w:val="1"/></w:numPr>';
        }
        $pPr .= '</w:pPr>';

        // Quebra o texto nos ** pra alternar normal/negrito.
        $runs   = '';
        $partes = preg_split('/(\*\*.*?\*\*)/u', $linha, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($partes as $parte) {
            if ($parte === '') { continue; }
            $negrito = str_starts_with($parte, '**') && str_ends_with($parte, '**');
            $texto   = $negrito ? substr($parte, 2, -2) : $parte;
            $rPr     = '<w:rPr>' . ($negrito ? '<w:b/>' : '') . '</w:rPr>';
            $runs   .= '<w:r>' . $rPr . '<w:t xml:space="preserve">'
                     . htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                     . '</w:t></w:r>';
        }

        $corpo .= '<w:p>' . $pPr . $runs . '</w:p>';
    }

    $documento = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $corpo . '</w:body></w:document>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    return ziparParaTeste([
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels'         => $rels,
        'word/document.xml'   => $documento,
    ]);
}

/** O mesmo escritor de zip do dev/gerar-modelo-docx.php. */
function ziparParaTeste(array $arquivos): string
{
    $miolo = ''; $indice = ''; $n = 0;
    $hora = (12 << 11); $data = ((2026 - 1980) << 9) | (8 << 5) | 21;

    foreach ($arquivos as $nome => $conteudo) {
        $crc = crc32($conteudo); $tam = strlen($conteudo); $onde = strlen($miolo);
        $miolo .= "PK\x03\x04" . pack('v', 20) . pack('v', 0) . pack('v', 0)
                . pack('v', $hora) . pack('v', $data) . pack('V', $crc)
                . pack('V', $tam) . pack('V', $tam)
                . pack('v', strlen($nome)) . pack('v', 0) . $nome . $conteudo;
        $indice .= "PK\x01\x02" . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', 0)
                . pack('v', $hora) . pack('v', $data) . pack('V', $crc)
                . pack('V', $tam) . pack('V', $tam)
                . pack('v', strlen($nome)) . pack('v', 0) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('V', 0) . pack('V', $onde) . $nome;
        $n++;
    }

    return $miolo . $indice . "PK\x05\x06" . pack('v', 0) . pack('v', 0)
         . pack('v', $n) . pack('v', $n)
         . pack('V', strlen($indice)) . pack('V', strlen($miolo)) . pack('v', 0);
}

/** Monta o .docx, salva num arquivo temporario e le. */
function ler(array $linhas, array $aulas = [], ?int $aulaPadrao = null): array
{
    $caminho = sys_get_temp_dir() . '/etp-teste-' . bin2hex(random_bytes(6)) . '.docx';
    file_put_contents($caminho, montarDocx($linhas));

    $lidas = LeitorDocx::linhas($caminho);
    @unlink($caminho);

    if ($lidas === null) {
        return ['questoes' => [], 'avisos' => ['NAO CONSEGUI LER O ARQUIVO'], 'resumo' => []];
    }
    return ImportadorDeQuestoes::ler($lidas, $aulas, $aulaPadrao);
}

/** Qual alternativa ficou marcada como certa (texto), ou null. */
function certaDe(array $questao): ?string
{
    foreach ($questao['alternativas'] as $a) {
        if ($a['correta']) { return $a['texto']; }
    }
    return null;
}

/** Algum aviso fala disto? */
function temAviso(array $r, string $pedaco): bool
{
    foreach ($r['avisos'] as $a) {
        if (mb_stripos($a, $pedaco) !== false) { return true; }
    }
    return false;
}


echo "TESTE — SUBIR QUESTOES DE UM ARQUIVO DO WORD\n";
echo str_repeat('=', 62) . "\n";

$AULAS = [
    ['id' => 101, 'ordem' => 1, 'titulo' => 'Sinais vitais'],
    ['id' => 102, 'ordem' => 2, 'titulo' => 'Seguranca do paciente'],
];


// ------------------------------------------------------------
titulo('1. O basico — numero, letras e negrito na certa');
// ------------------------------------------------------------
$r = ler([
    '1) Qual e a capital do Brasil?',
    'a) Sao Paulo',
    '**b) Brasilia**',
    'c) Rio de Janeiro',
], $AULAS, 101);

checar('leu 1 pergunta', count($r['questoes']) === 1, 'leu ' . count($r['questoes']));
checar('pegou o enunciado', ($r['questoes'][0]['enunciado'] ?? '') === 'Qual e a capital do Brasil?',
    $r['questoes'][0]['enunciado'] ?? 'nada');
checar('pegou as 3 alternativas', count($r['questoes'][0]['alternativas'] ?? []) === 3);
checar('a certa e a do negrito', certaDe($r['questoes'][0]) === 'Brasilia',
    'certa=' . var_export(certaDe($r['questoes'][0]), true));
checar('a letra "b)" nao ficou no texto da alternativa',
    !str_contains($r['questoes'][0]['alternativas'][1]['texto'], 'b)'));
checar('sem aviso nenhum', $r['avisos'] === [], json_encode($r['avisos']));
checar('caiu na aula escolhida na tela', $r['questoes'][0]['aula_id'] === 101);


// ------------------------------------------------------------
titulo('2. Os outros formatos de numeracao que professor usa');
// ------------------------------------------------------------
$r = ler([
    'Questao 1 - Quanto e 2 + 2?',
    'a. Tres',
    '**b. Quatro**',
    '2. Quanto e 3 x 3?',
    '(a) Seis',
    '**(b) Nove**',
    'Pergunta 3: Quanto e 10 / 2?',
    'a) Dois',
    '**b) Cinco**',
]);
checar('"Questao 1 -", "2." e "Pergunta 3:" viraram 3 perguntas', count($r['questoes']) === 3,
    'leu ' . count($r['questoes']));
checar('"a." e "(a)" foram entendidos como alternativa',
    count($r['questoes'][0]['alternativas']) === 2 && count($r['questoes'][1]['alternativas']) === 2);
checar('as 3 certas foram achadas',
    certaDe($r['questoes'][0]) === 'Quatro'
    && certaDe($r['questoes'][1]) === 'Nove'
    && certaDe($r['questoes'][2]) === 'Cinco');


// ------------------------------------------------------------
titulo('3. Gabarito no fim do arquivo');
// ------------------------------------------------------------
$r = ler([
    '1) Cor do ceu?',
    'a) Verde',
    'b) Azul',
    '2) Cor da grama?',
    'a) Verde',
    'b) Azul',
    'GABARITO',
    '1-B, 2-A',
]);
checar('leu as 2 perguntas (o gabarito nao virou pergunta)', count($r['questoes']) === 2,
    'leu ' . count($r['questoes']));
checar('gabarito 1-B acertou', certaDe($r['questoes'][0]) === 'Azul', certaDe($r['questoes'][0]) ?? 'null');
checar('gabarito 2-A acertou', certaDe($r['questoes'][1]) === 'Verde', certaDe($r['questoes'][1]) ?? 'null');
checar('nenhuma ficou sem resposta', ($r['resumo']['sem_resposta'] ?? -1) === 0);

// Gabarito na mesma linha do cabecalho.
$r = ler([
    '1) A?', 'a) um', 'b) dois',
    'Gabarito: 1-A',
]);
checar('"Gabarito: 1-A" na mesma linha funciona', certaDe($r['questoes'][0]) === 'um',
    certaDe($r['questoes'][0]) ?? 'null');


// ------------------------------------------------------------
titulo('4. "Resposta: B" embaixo de cada pergunta');
// ------------------------------------------------------------
$r = ler([
    '1) Quanto e 1 + 1?',
    'a) Um',
    'b) Dois',
    'Resposta: B',
    '2) Quanto e 5 - 5?',
    'a) Zero',
    'b) Dez',
    'Resposta: a',
]);
checar('leu as 2 perguntas', count($r['questoes']) === 2, 'leu ' . count($r['questoes']));
checar('"Resposta: B" marcou a b', certaDe($r['questoes'][0]) === 'Dois');
checar('"Resposta: a" (minuscula) marcou a a', certaDe($r['questoes'][1]) === 'Zero');
checar('a linha "Resposta:" nao virou alternativa',
    count($r['questoes'][0]['alternativas']) === 2);


// ------------------------------------------------------------
titulo('5. 🔴 A ARMADILHA: "Resposta:" que NAO e gabarito');
//
// Uma alternativa escrita como "Resposta: a pressao arterial"
// abriria a secao de gabarito e o leitor pararia ali — o
// professor perderia todas as perguntas seguintes SEM SABER.
// ------------------------------------------------------------
$r = ler([
    '1) O que se mede com o esfigmomanometro?',
    'a) A temperatura',
    '**b) A pressao arterial**',
    'Resposta: a pressao arterial do paciente deve ser medida com o braco apoiado',
    '2) E com o termometro?',
    'a) A pressao',
    '**b) A temperatura**',
    '3) E com o oximetro?',
    'a) A saturacao',
    'b) O peso',
    'Resposta: A',
]);
checar('as 3 perguntas sobreviveram (a frase nao abriu o gabarito)',
    count($r['questoes']) === 3, 'leu ' . count($r['questoes']));
checar('a 3a manteve o gabarito de verdade', certaDe($r['questoes'][2]) === 'A saturacao',
    certaDe($r['questoes'][2]) ?? 'null');


// ------------------------------------------------------------
titulo('6. Marcas escritas: asterisco, (X), (correta)');
// ------------------------------------------------------------
$r = ler([
    '1) A?', 'a) errada', 'b) certa*',
    '2) B?', 'a) errada', '(X) b) certa',
    '3) C?', 'a) errada', 'b) certa (correta)',
]);
checar('asterisco no fim marca', certaDe($r['questoes'][0]) === 'certa', certaDe($r['questoes'][0]) ?? 'null');
checar('o asterisco SAIU do texto', certaDe($r['questoes'][0]) === 'certa');
checar('"(correta)" marca e sai do texto', certaDe($r['questoes'][2]) === 'certa',
    certaDe($r['questoes'][2]) ?? 'null');


// ------------------------------------------------------------
titulo('7. 🔴 Documento TODO em negrito nao marca nada');
//
// Muito professor deixa a prova inteira em negrito. Se a gente
// aceitasse, as 4 alternativas de cada pergunta sairiam como
// "certa" — o pior resultado possivel, porque o quiz aceita uma
// so e o servidor recusaria tudo na hora de salvar.
// ------------------------------------------------------------
$r = ler([
    '**1) Pergunta em negrito**',
    '**a) Uma**',
    '**b) Duas**',
    '**c) Tres**',
]);
checar('nenhuma alternativa saiu marcada', certaDe($r['questoes'][0]) === null,
    'certa=' . var_export(certaDe($r['questoes'][0]), true));
checar('e o professor foi avisado', temAviso($r, 'sem resposta certa'), json_encode($r['avisos']));

// A mesma coisa com a letrinha em negrito por estetica.
$r = ler([
    '1) Pergunta',
    '**a)** Uma',
    '**b)** Duas',
]);
checar('letrinha em negrito por estetica nao conta como marca',
    certaDe($r['questoes'][0]) === null, 'certa=' . var_export(certaDe($r['questoes'][0]), true));


// ------------------------------------------------------------
titulo('8. Linhas "Aula N" trocam a aula das perguntas');
// ------------------------------------------------------------
$r = ler([
    'Aula 1',
    '1) Da aula um?', 'a) x', '**b) y**',
    'Aula 2',
    '2) Da aula dois?', 'a) x', '**b) y**',
    'Perguntas gerais do modulo',
    '3) Geral?', 'a) x', '**b) y**',
], $AULAS, 999);   // 999 = a escolha da tela, que as linhas sobrepoem

checar('leu as 3', count($r['questoes']) === 3, 'leu ' . count($r['questoes']));
checar('a 1a foi pra aula 1 (id 101)', $r['questoes'][0]['aula_id'] === 101,
    var_export($r['questoes'][0]['aula_id'], true));
checar('a 2a foi pra aula 2 (id 102)', $r['questoes'][1]['aula_id'] === 102,
    var_export($r['questoes'][1]['aula_id'], true));
checar('a 3a virou geral do modulo (null)', $r['questoes'][2]['aula_id'] === null,
    var_export($r['questoes'][2]['aula_id'], true));

// Aula pelo NOME.
$r = ler([
    'Aula: Seguranca do paciente',
    '1) X?', 'a) x', '**b) y**',
], $AULAS);
checar('"Aula: <nome>" acha a aula pelo titulo', $r['questoes'][0]['aula_id'] === 102,
    var_export($r['questoes'][0]['aula_id'], true));

// Aula que nao existe.
$r = ler([
    'Aula 9',
    '1) X?', 'a) x', '**b) y**',
], $AULAS);
checar('aula que nao existe vira geral E avisa', $r['questoes'][0]['aula_id'] === null
    && temAviso($r, 'Aula 9'), json_encode($r['avisos']));


// ------------------------------------------------------------
titulo('9. 🔴 "Aula" que e comeco de ENUNCIADO nao pode virar marcador');
// ------------------------------------------------------------
$r = ler([
    'Aula 1',
    '1) Aula 2 apresentou o conceito de assepsia. Segundo ela, o correto e?',
    'a) x', '**b) y**',
], $AULAS);
checar('o enunciado que comeca com "Aula 2" ficou inteiro',
    str_contains($r['questoes'][0]['enunciado'], 'assepsia'), $r['questoes'][0]['enunciado'] ?? '');
checar('e a pergunta continuou na aula 1', $r['questoes'][0]['aula_id'] === 101,
    var_export($r['questoes'][0]['aula_id'], true));


// ------------------------------------------------------------
titulo('10. Texto que vira de linha (continuacao)');
// ------------------------------------------------------------
$r = ler([
    '1) Esta pergunta e comprida',
    'e continua na linha de baixo?',
    'a) Uma alternativa comprida',
    'que tambem virou de linha',
    '**b) Curta**',
]);
checar('o enunciado juntou as duas linhas',
    ($r['questoes'][0]['enunciado'] ?? '') === 'Esta pergunta e comprida e continua na linha de baixo?',
    $r['questoes'][0]['enunciado'] ?? '');
checar('a alternativa juntou as duas linhas',
    $r['questoes'][0]['alternativas'][0]['texto'] === 'Uma alternativa comprida que tambem virou de linha',
    $r['questoes'][0]['alternativas'][0]['texto'] ?? '');
checar('continuaram sendo 2 alternativas', count($r['questoes'][0]['alternativas']) === 2);


// ------------------------------------------------------------
titulo('11. Cabecalho e titulo do arquivo sao ignorados');
// ------------------------------------------------------------
$r = ler([
    'ESCOLA TECNICA PAULISTA',
    'Prova de Enfermagem — Modulo 2',
    'Professor: Fulano de Tal',
    'Data: 21/08/2026',
    '1) A pergunta de verdade?',
    'a) x', '**b) y**',
]);
checar('so a pergunta de verdade entrou', count($r['questoes']) === 1, 'leu ' . count($r['questoes']));
checar('o cabecalho nao grudou no enunciado',
    ($r['questoes'][0]['enunciado'] ?? '') === 'A pergunta de verdade?',
    $r['questoes'][0]['enunciado'] ?? '');


// ------------------------------------------------------------
titulo('12. Conflito entre o negrito e o gabarito');
//
// Vale o negrito (esta do lado da alternativa). O gabarito do
// fim sai do lugar inteiro quando o professor apaga uma questao
// no meio — e ninguem percebe.
// ------------------------------------------------------------
$r = ler([
    '1) X?', 'a) primeira', '**b) segunda**',
    'GABARITO', '1-A',
]);
checar('venceu o negrito', certaDe($r['questoes'][0]) === 'segunda', certaDe($r['questoes'][0]) ?? 'null');
checar('e o desacordo foi avisado', temAviso($r, 'desacordo'), json_encode($r['avisos']));


// ------------------------------------------------------------
titulo('13. Os avisos que o professor precisa ler');
// ------------------------------------------------------------
$r = ler([
    '1) Sem resposta marcada?', 'a) x', 'b) y',
]);
checar('avisa "sem resposta certa"', temAviso($r, 'sem resposta certa'));
checar('e conta no resumo', ($r['resumo']['sem_resposta'] ?? 0) === 1);

$r = ler([
    '1) Titulo numerado sem alternativa nenhuma',
    '2) Esta tem?', 'a) x', '**b) y**',
]);
checar('pergunta sem alternativa e descartada com aviso',
    count($r['questoes']) === 1 && temAviso($r, 'não tem alternativa'),
    count($r['questoes']) . ' ' . json_encode($r['avisos']));

$r = ler([
    '1) Duas marcadas?', '**a) uma**', '**b) duas**', 'c) tres',
]);
checar('duas marcadas: fica a primeira e avisa',
    certaDe($r['questoes'][0]) === 'uma' && temAviso($r, 'mais de uma'),
    json_encode($r['avisos']));

$r = ler([
    '1) Repetida?', 'a) x', '**b) y**',
    '2) Repetida?', 'a) x', '**b) y**',
]);
checar('pergunta repetida no arquivo e avisada', temAviso($r, 'igualzinha'), json_encode($r['avisos']));

$r = ler([
    '1) Gabarito de alternativa que nao existe?', 'a) x', 'b) y',
    'GABARITO', '1-D',
]);
checar('gabarito apontando pra alternativa inexistente avisa',
    temAviso($r, 'só tem 2 alternativas'), json_encode($r['avisos']));

$r = ler(['So um texto qualquer, sem pergunta nenhuma aqui dentro.']);
checar('arquivo sem pergunta nenhuma explica o que fazer',
    count($r['questoes']) === 0 && temAviso($r, 'modelo'), json_encode($r['avisos']));


// ------------------------------------------------------------
titulo('14. 🔴 Gabarito nao pode cair na pergunta errada');
//
// O professor pulou do 2 pro 4. Se o leitor usasse a POSICAO
// como plano B, a pergunta 4 receberia o gabarito da 3 — e
// TODAS as seguintes ficariam deslocadas, em silencio.
// ------------------------------------------------------------
$r = ler([
    '1) Primeira?', 'a) certa1', 'b) errada',
    '2) Segunda?', 'a) errada', 'b) certa2',
    '4) Quarta?', 'a) errada', 'b) errada2',
    'GABARITO', '1-A, 2-B, 4-A',
]);
checar('numeracao com buraco: cada gabarito no seu numero',
    certaDe($r['questoes'][0]) === 'certa1'
    && certaDe($r['questoes'][1]) === 'certa2'
    && certaDe($r['questoes'][2]) === 'errada',
    json_encode(array_map('certaDe', $r['questoes'])));

// Numeracao que recomeca (1,2 / 1,2) com um gabarito so.
$r = ler([
    'Aula 1',
    '1) A?', 'a) x', 'b) y',
    '2) B?', 'a) x', 'b) y',
    'Aula 2',
    '1) C?', 'a) x', 'b) y',
    'GABARITO', '1-A, 2-B',
], $AULAS);
checar('numeracao que recomeca no meio e avisada', temAviso($r, 'recomeça'), json_encode($r['avisos']));


// ------------------------------------------------------------
titulo('15. A numeracao automatica do Word (sem numero no texto)');
// ------------------------------------------------------------
$r = ler([
    '@lista0 Pergunta feita com a lista automatica?',
    'a) uma',
    '**b) duas**',
    '@lista0 Segunda pergunta automatica?',
    'a) tres',
    '**b) quatro**',
]);
checar('lista automatica virou 2 perguntas', count($r['questoes']) === 2, 'leu ' . count($r['questoes']));
checar('as certas foram achadas',
    certaDe($r['questoes'][0]) === 'duas' && certaDe($r['questoes'][1]) === 'quatro',
    json_encode(array_map('certaDe', $r['questoes'])));


// ------------------------------------------------------------
titulo('16. Arquivo que NAO e Word');
// ------------------------------------------------------------
$falso = sys_get_temp_dir() . '/etp-teste-falso.docx';
file_put_contents($falso, 'isto aqui e so um texto, nao e um zip');
checar('arquivo de texto renomeado pra .docx e recusado', Zip::ehDocx($falso) === false);
checar('e o leitor devolve null em vez de quebrar', LeitorDocx::linhas($falso) === null);
@unlink($falso);

// Um zip de verdade, mas sem o miolo do Word (ex.: uma planilha).
$zipSemWord = sys_get_temp_dir() . '/etp-teste-semword.docx';
file_put_contents($zipSemWord, ziparParaTeste(['xl/workbook.xml' => '<x/>']));
checar('zip sem "word/document.xml" e recusado', Zip::ehDocx($zipSemWord) === false);
@unlink($zipSemWord);


// ------------------------------------------------------------
titulo('17. O MODELO que a escola entrega aos professores');
//
// O modelo tem que ser lido perfeitamente pelo proprio sistema —
// senao a escola estaria distribuindo um arquivo que nao serve.
// ------------------------------------------------------------
$modelo = $RAIZ . '/frontend/public/modelo-questoes-etp.docx';
checar('o modelo existe em frontend/public/', is_file($modelo), $modelo);

if (is_file($modelo)) {
    $linhas = LeitorDocx::linhas($modelo);
    checar('o modelo abre', $linhas !== null);

    $r = ImportadorDeQuestoes::ler($linhas ?? [], $AULAS, null);
    checar('o modelo devolve as 4 perguntas do exemplo', count($r['questoes']) === 4,
        'leu ' . count($r['questoes']));
    checar('as instrucoes do topo NAO viraram pergunta', count($r['questoes']) === 4);
    checar('o modelo nao gera aviso nenhum', $r['avisos'] === [], json_encode($r['avisos']));
    checar('todas as 4 vieram com a resposta certa', ($r['resumo']['sem_resposta'] ?? -1) === 0);
    checar('o "Jeito 1" (negrito) funcionou',
        certaDe($r['questoes'][0]) === 'Esfigmomanômetro', certaDe($r['questoes'][0]) ?? 'null');
    checar('o "Jeito 2" (Resposta: B) funcionou',
        certaDe($r['questoes'][1]) === '36,5 °C', certaDe($r['questoes'][1]) ?? 'null');
    checar('as linhas "Aula 1"/"Aula 2" distribuiram certo',
        $r['questoes'][0]['aula_id'] === 101 && $r['questoes'][2]['aula_id'] === 102,
        json_encode(array_column($r['questoes'], 'aula_id')));
    checar('"Perguntas gerais do modulo" caiu como geral',
        $r['questoes'][3]['aula_id'] === null);
}


// ------------------------------------------------------------
titulo('18. A ROTA, contra a API de verdade');
// ------------------------------------------------------------
function chamarArquivo(string $rota, string $caminho, array $campos, string $token, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $cabecalhos = ['Authorization: Bearer ' . $token];
    foreach ($cab as $k => $v) { $cabecalhos[] = "{$k}: {$v}"; }

    $corpo = $campos;
    $corpo['arquivo'] = new CURLFile(
        $caminho,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        basename($caminho)
    );

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corpo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

function chamarJson(string $metodo, string $rota, ?array $corpo, ?string $token, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $cabecalhos = ['Content-Type: application/json'];
    if ($token) { $cabecalhos[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $cabecalhos[] = "{$k}: {$v}"; }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 20,
    ]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

[$s, $login] = chamarJson('POST', '/auth/login',
    ['tipo' => 'admin', 'usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE'], null);

if ($s !== 200 || empty($login['token'])) {
    echo "\n  (API fora do ar — os testes da rota foram pulados.)\n";
    echo "  Ligue: C:\\xampp\\php\\php.exe -S localhost:8000 -t public public/index.php\n";
} else {
    $token = $login['token'];
    $cab   = ['X-Unidade-Id' => '1'];
    $pdo   = Database::conn();

    // 🔒 Curso so deste teste. Nada de conteudo de verdade.
    $pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-AUTOMATICO'");
    $pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
        ->execute([999999, 'ZZ-TESTE-AUTOMATICO']);
    $cursoId = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
        ->execute([$cursoId, 'Modulo de teste']);
    $moduloId = (int)$pdo->lastInsertId();

    $aulaIds = [];
    foreach ([1 => 'Aula um', 2 => 'Aula dois'] as $ordem => $tit) {
        $pdo->prepare(
            'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        )->execute([$moduloId, $ordem, $tit, 'youtube', 'M7lc1UVf-VE', 600]);
        $aulaIds[$ordem] = (int)$pdo->lastInsertId();
    }
    echo "  curso {$cursoId} / modulo {$moduloId} — criados so para este teste\n";

    // --- Um .docx de verdade, no disco ---
    $docx = sys_get_temp_dir() . '/etp-teste-rota.docx';
    file_put_contents($docx, montarDocx([
        'Aula 1',
        '1) Pergunta da rota?', 'a) errada', '**b) certa**',
        'Aula 2',
        '2) Segunda da rota?', 'a) errada', 'b) certa2',
        'GABARITO', '2-B',
    ]));

    [$s, $r] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx,
        ['aula_id' => (string)$aulaIds[1]], $token, $cab);

    checar('POST /banco/importar responde 200', $s === 200, "status {$s} " . substr((string)json_encode($r), 0, 200));
    checar('devolveu as 2 perguntas', count($r['questoes'] ?? []) === 2, 'veio ' . count($r['questoes'] ?? []));
    checar('a linha "Aula 2" mandou a 2a pra aula certa',
        ($r['questoes'][1]['aula_id'] ?? 0) === $aulaIds[2],
        var_export($r['questoes'][1]['aula_id'] ?? null, true));
    checar('o recado diz que nada foi salvo',
        str_contains(mb_strtolower($r['mensagem'] ?? ''), 'nada foi salvo'), $r['mensagem'] ?? '');

    // 🔒 O TESTE MAIS IMPORTANTE DESTA ROTA.
    $daBase = (int)$pdo->query("SELECT COUNT(*) FROM questoes WHERE modulo_id = {$moduloId}")->fetchColumn();
    checar('🔒 IMPORTAR NAO GRAVOU NADA NO BANCO', $daBase === 0, "achei {$daBase} questoes no banco");

    // --- Agora sim: salvar o que veio, pelo caminho normal ---
    $paraSalvar = array_map(fn(array $q) => [
        'enunciado'    => $q['enunciado'],
        'assunto'      => $q['assunto'],
        'aula_id'      => $q['aula_id'] ?? 0,
        'peso'         => $q['peso'],
        'alternativas' => $q['alternativas'],
    ], $r['questoes']);

    [$s2, $r2] = chamarJson('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $paraSalvar], $token, $cab);
    checar('o que foi importado salva pelo PUT de sempre', $s2 === 200,
        "status {$s2} " . substr((string)json_encode($r2), 0, 200));
    checar('e virou 2 perguntas prontas pra sortear', ($r2['prontas'] ?? 0) === 2,
        'prontas=' . ($r2['prontas'] ?? '?'));

    [$s3, $r3] = chamarJson('GET', "/modulos/{$moduloId}/banco", null, $token, $cab);
    $primeira = $r3['questoes'][0] ?? [];
    $certaSalva = null;
    foreach ($primeira['alternativas'] ?? [] as $a) {
        if (!empty($a['correta'])) { $certaSalva = $a['texto']; }
    }
    checar('a resposta certa do arquivo chegou inteira no banco', $certaSalva === 'certa',
        var_export($certaSalva, true));

    // ------------------------------------------------------------
    // 🔥 19. O MESMO ARQUIVO DUAS VEZES (02/09/2026)
    //
    // Pedido dela: *"impedir do professor subir o arquivo em word
    // repetido para a mesma aula, para nao dar erro"*.
    //
    // O erro que o aluno via: o banco da aula com 40 perguntas
    // sendo 20 copias, e o SORTEIO entregando a mesma pergunta
    // duas vezes na mesma prova.
    //
    // ⚠️ Neste ponto do teste as 2 perguntas do arquivo JA FORAM
    // SALVAS (pelo PUT ali em cima). Entao reimportar o mesmo
    // arquivo tem que devolver ZERO perguntas novas.
    // ------------------------------------------------------------
    titulo('19. 🔥 O MESMO ARQUIVO, SUBIDO DE NOVO');

    [$sr, $rr] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx,
        ['aula_id' => (string)$aulaIds[1]], $token, $cab);
    checar('a rota aceita o arquivo repetido (nao e erro)', $sr === 200, "status {$sr}");
    checar('🔥 mas NAO devolve pergunta nenhuma pra acrescentar',
        count($rr['questoes'] ?? []) === 0, 'veio ' . count($rr['questoes'] ?? []));
    checar('  e avisa que 2 ja estavam no banco', (int)($rr['repetidas'] ?? 0) === 2,
        'repetidas=' . ($rr['repetidas'] ?? '?'));
    checar('  dizendo QUAIS (senao o professor procura o que sumiu)',
        count($rr['repetidas_quais'] ?? []) === 2);
    // O importador continua LENDO as duas: o resumo e do arquivo,
    // nao do que sobrou. E o que deixa a tela dizer "2 lidas, 0 novas".
    checar('  o resumo continua dizendo que o arquivo tem 2',
        (int)($rr['resumo']['total'] ?? 0) === 2);

    // 🪤 O SEGUNDO JEITO DE DUPLICAR: importar duas vezes SEM
    // salvar no meio. Aqui o banco nao tem nada pra comparar — quem
    // sabe o que ja esta na tela e a TELA, e ela manda junto.
    $docx2 = sys_get_temp_dir() . '/etp-teste-rota2.docx';
    file_put_contents($docx2, montarDocx([
        '1) Pergunta inedita?', 'a) errada', '**b) certa**',
    ]));

    [$sn, $rn] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx2,
        ['aula_id' => (string)$aulaIds[2]], $token, $cab);
    checar('uma pergunta INEDITA entra normalmente', count($rn['questoes'] ?? []) === 1,
        'veio ' . count($rn['questoes'] ?? []));

    [$sn2, $rn2] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx2,
        ['aula_id' => (string)$aulaIds[2],
         // 🔑 vai o enunciado E A AULA: a repeticao e por aula.
         'ja_na_tela' => json_encode([
             ['enunciado' => 'Pergunta inedita?', 'aula_id' => $aulaIds[2]],
         ])], $token, $cab);
    checar('🪤 mas nao entra DE NOVO se ja estiver na tela (sem ter salvado)',
        count($rn2['questoes'] ?? []) === 0 && (int)($rn2['repetidas'] ?? 0) === 1,
        'veio ' . count($rn2['questoes'] ?? []) . ', repetidas=' . ($rn2['repetidas'] ?? '?'));

    // 🪤 O TERCEIRO JEITO: a mesma pergunta DUAS VEZES DENTRO DO
    // MESMO ARQUIVO (o professor colou sem querer).
    $docx3 = sys_get_temp_dir() . '/etp-teste-rota3.docx';
    file_put_contents($docx3, montarDocx([
        '1) Colada duas vezes?', 'a) errada', '**b) certa**',
        '2) Colada duas vezes?', 'a) errada', '**b) certa**',
    ]));
    [$sc, $rc] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx3,
        ['aula_id' => (string)$aulaIds[2]], $token, $cab);
    checar('🪤 pergunta colada 2x DENTRO do arquivo entra uma vez so',
        count($rc['questoes'] ?? []) === 1 && (int)($rc['repetidas'] ?? 0) === 1,
        'veio ' . count($rc['questoes'] ?? []) . ', repetidas=' . ($rc['repetidas'] ?? '?'));

    // 🔑 A COMPARACAO IGNORA ACENTO, MAIUSCULA, ESPACO E A
    // NUMERACAO. E o mesmo texto voltando do Word com outra
    // formatacao — nao uma pergunta nova.
    $docx4 = sys_get_temp_dir() . '/etp-teste-rota4.docx';
    file_put_contents($docx4, montarDocx([
        '7)   PERGUNTA   DA    ROTA ?', 'a) errada', '**b) certa**',
    ]));
    [$sa, $ra] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx4,
        ['aula_id' => (string)$aulaIds[1]], $token, $cab);
    checar('🔑 mesma pergunta com outra numeracao/espaco/caixa e reconhecida',
        count($ra['questoes'] ?? []) === 0 && (int)($ra['repetidas'] ?? 0) === 1,
        'veio ' . count($ra['questoes'] ?? []) . ', repetidas=' . ($ra['repetidas'] ?? '?'));

    // ⚠️ A REPETICAO E POR AULA. A mesma pergunta pode existir de
    // proposito em duas aulas diferentes do modulo (um conceito
    // que volta) — barrar isso seria decidir pela escola.
    //
    // 🪤 Usa o $docx4, que NAO tem linha "Aula N" dentro. Com o
    // $docx nao daria: ele carrega os marcadores "Aula 1" e
    // "Aula 2" no proprio texto, entao trocar o aula_id do envio
    // nao move pergunta nenhuma — elas continuam indo pras aulas
    // que o arquivo manda. (Foi assim que este teste falhou na
    // primeira escrita, e a falha era MINHA, nao do sistema.)
    [$sb, $rb] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx4,
        ['aula_id' => (string)$aulaIds[2]], $token, $cab);
    checar('⚠️ a mesma pergunta em OUTRA aula continua entrando',
        count($rb['questoes'] ?? []) === 1 && (int)($rb['repetidas'] ?? 0) === 0,
        'veio ' . count($rb['questoes'] ?? []) . ', repetidas=' . ($rb['repetidas'] ?? '?'));
    checar('  e ela vai mesmo pra aula 2',
        ($rb['questoes'][0]['aula_id'] ?? 0) === $aulaIds[2]);

    foreach ([$docx2, $docx3, $docx4] as $f) { @unlink($f); }

    // --- Recusas ---
    $naoWord = sys_get_temp_dir() . '/etp-teste-naoword.docx';
    file_put_contents($naoWord, 'nao sou um word');
    [$s4, $r4] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $naoWord, [], $token, $cab);
    checar('arquivo que nao e Word e recusado com 415', $s4 === 415, "status {$s4}");
    checar('e a mensagem explica o que fazer',
        str_contains(mb_strtolower($r4['message'] ?? ''), 'salvar como'), $r4['message'] ?? '');
    @unlink($naoWord);

    [$s5, $r5] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx,
        ['aula_id' => '999999'], $token, $cab);
    checar('🔒 aula de outro modulo e recusada', $s5 === 400, "status {$s5}");

    [$s6] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx, [], 'cracha-invalido', $cab);
    checar('🔒 sem cracha valido nao entra', $s6 === 401, "status {$s6}");

    // 🔒 O porteiro da unidade: admin de Candeias nao le o banco
    // de um modulo de Vitoria so trocando o numero na URL.
    //
    // ⚠️ ATE 27/08/2026 o cracha vinha de um login de verdade. Nao
    // da mais: o EAD perdeu o login proprio, e o que sobrou so abre
    // pro super. Como o que este teste confere e o PORTEIRO DO
    // CONTEUDO (e nao como a pessoa entrou), o cracha e assinado
    // direto, com a mesma chave que a entrada pelo Minhas Apostilas
    // usaria. Pular o teste seria perder uma parede de verdade.
    $qCand = $pdo->prepare(
        "SELECT id, nome, usuario, role, unidade_id FROM usuarios
          WHERE usuario = 'admin_candeias' AND ativo = 1"
    );
    $qCand->execute();
    $cand = $qCand->fetch();

    if ($cand) {
        $tokenCand = Jwt::encode([
            'role'      => 'admin',
            'adminId'   => (int)$cand['id'],
            'adminRole' => $cand['role'],
            'unidadeId' => (int)$cand['unidade_id'],
            'user'      => [
                'id' => (int)$cand['id'], 'nome' => $cand['nome'], 'usuario' => $cand['usuario'],
                'role' => 'admin', 'adminRole' => $cand['role'],
            ],
        ]);
        [$s8] = chamarArquivo("/modulos/{$moduloId}/banco/importar", $docx, [], $tokenCand);
        checar('🔒 admin de outra unidade nao importa neste modulo', $s8 === 403 || $s8 === 404,
            "status {$s8}");
    } else {
        echo "  (pulado: a conta admin_candeias nao existe neste banco)\n";
    }

    @unlink($docx);

    // --- Limpeza ---
    $pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
    $sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-AUTOMATICO'")->fetchColumn();
    echo "\nLimpeza: curso de teste apagado" . ($sobrou === 0 ? ' (conferido).' : ' — ATENCAO, sobrou algo!') . "\n";
    echo "O conteudo de verdade da escola nao foi tocado.\n";
}


// ------------------------------------------------------------
echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSARAM: {$ok}\n";
if ($falhas) {
    echo 'FALHARAM: ' . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
