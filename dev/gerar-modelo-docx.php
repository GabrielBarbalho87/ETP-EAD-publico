<?php
// ============================================================
// gerar-modelo-docx.php — CRIA O MODELO DO WORD QUE OS
// PROFESSORES BAIXAM PRA ESCREVER AS QUESTÕES.
//
// COMO RODAR (só quando quiser MUDAR o texto do modelo):
//   C:\xampp\php\php.exe dev\gerar-modelo-docx.php
//
// Ele escreve em: frontend/public/modelo-questoes-etp.docx
// Esse arquivo fica junto do site e é baixado pelo botão
// "Baixar o modelo do Word" na tela do banco de questões.
//
// POR QUE UM SCRIPT, E NÃO UM .DOCX FEITO NO WORD
// -----------------------------------------------
// Porque o texto do modelo vai mudar (a escola vai querer
// ajustar as instruções). Com o script, o modelo nasce do
// mesmo lugar todas as vezes e ninguém precisa lembrar de qual
// era a versão certa. É só mudar o texto aqui e rodar de novo.
//
// POR QUE UM ESCRITOR DE ZIP ESCRITO À MÃO
// ----------------------------------------
// Um .docx é um zip com XMLs dentro. A classe ZipArchive do PHP
// está DESLIGADA no XAMPP desta máquina — e ligar ela exigiria
// mexer no php.ini e reiniciar o Apache. Escrever o zip aqui
// (sem compactar, que é permitido e o Word aceita numa boa)
// resolve sem depender de nada.
// ============================================================

$RAIZ   = dirname(__DIR__);
$DESTINO = $RAIZ . '/frontend/public/modelo-questoes-etp.docx';


// ------------------------------------------------------------
// AS PEÇAS DO DOCUMENTO
// ------------------------------------------------------------

/** Escapa o que vai virar texto dentro do XML. */
function xml(string $t): string
{
    return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Um parágrafo.
 *
 * $pedacos: string simples, ou lista de ['texto' => ..., 'negrito' => bool]
 * $tamanho: em pontos (o Word guarda em meio-ponto, por isso o x2)
 */
function p($pedacos, int $tamanho = 11, bool $negritoTudo = false, int $espacoDepois = 120): string
{
    if (is_string($pedacos)) {
        $pedacos = [['texto' => $pedacos, 'negrito' => $negritoTudo]];
    }

    $runs = '';
    foreach ($pedacos as $pedaco) {
        $rPr = '<w:rPr>';
        if (!empty($pedaco['negrito']) || $negritoTudo) { $rPr .= '<w:b/>'; }
        $rPr .= '<w:sz w:val="' . ($tamanho * 2) . '"/>';
        $rPr .= '</w:rPr>';

        // xml:space="preserve" é o que impede o Word de comer os
        // espaços do começo e do fim de cada pedaço.
        $runs .= '<w:r>' . $rPr
               . '<w:t xml:space="preserve">' . xml($pedaco['texto']) . '</w:t></w:r>';
    }

    return '<w:p><w:pPr><w:spacing w:after="' . $espacoDepois . '"/></w:pPr>' . $runs . '</w:p>';
}

/** Uma linha em branco. */
function vazio(): string
{
    return '<w:p/>';
}


// ------------------------------------------------------------
// O TEXTO DO MODELO
//
// ⚠️ CUIDADO AO MEXER: nenhuma linha de INSTRUÇÃO pode começar
// com número+pontuação ("1)") nem com letra+pontuação ("a)"),
// senão o próprio leitor entenderia a instrução como pergunta.
// Por isso todas começam com palavra.
// ------------------------------------------------------------

$corpo = ''

. p('MODELO PARA SUBIR QUESTÕES — ETP', 16, true, 200)

. p('Escreva as suas questões seguindo o jeito do exemplo lá embaixo, salve o arquivo e '
  . 'suba na plataforma, na tela "Banco de questões" do módulo. Pode apagar tudo isto aqui '
  . 'de cima antes de mandar — ou deixar, tanto faz: o sistema ignora.', 11, false, 200)

. p('COMO ESCREVER', 13, true, 120)

. p([
    ['texto' => 'Cada pergunta começa com um número e um parêntese, assim: ', 'negrito' => false],
    ['texto' => '1)  2)  3)', 'negrito' => true],
  ])

. p([
    ['texto' => 'Cada alternativa começa com uma letra e um parêntese, assim: ', 'negrito' => false],
    ['texto' => 'a)  b)  c)  d)', 'negrito' => true],
  ])

. p('Digite o número e a letra na mão. Não use os botões de lista automática do Word — '
  . 'quando o Word numera sozinho, o número não fica escrito dentro do arquivo e o sistema '
  . 'tem mais trabalho pra achar as perguntas.')

. p('Escreva uma pergunta embaixo da outra. Pode deixar linha em branco entre elas, não atrapalha.')

. vazio()

. p('COMO MARCAR A RESPOSTA CERTA (escolha UM jeito e use ele no arquivo inteiro)', 13, true, 120)

. p([
    ['texto' => 'Jeito 1 — deixe a alternativa certa em ', 'negrito' => false],
    ['texto' => 'negrito', 'negrito' => true],
    ['texto' => '. Sublinhado ou colorido também servem. É o jeito mais seguro: '
              . 'a marca fica do lado da alternativa e não tem como sair do lugar.', 'negrito' => false],
  ])

. p([
    ['texto' => 'Jeito 2 — escreva, na linha logo embaixo da pergunta: ', 'negrito' => false],
    ['texto' => 'Resposta: C', 'negrito' => true],
  ])

. p([
    ['texto' => 'Jeito 3 — deixe uma lista no fim do arquivo, começando com a palavra ', 'negrito' => false],
    ['texto' => 'GABARITO', 'negrito' => true],
    ['texto' => ' numa linha sozinha, e embaixo dela as respostas assim: 1-A, 2-C, 3-B. '
              . 'Se usar este jeito, tome cuidado ao apagar uma pergunta no meio: a lista '
              . 'inteira sai do lugar e o sistema não tem como perceber.', 'negrito' => false],
  ])

. vazio()

. p('DE QUAL AULA SÃO AS PERGUNTAS', 13, true, 120)

. p([
    ['texto' => 'Antes de um grupo de perguntas, escreva numa linha sozinha ', 'negrito' => false],
    ['texto' => 'Aula 1', 'negrito' => true],
    ['texto' => ' (ou Aula 2, Aula 3…). Daí em diante as perguntas ficam sendo daquela aula, '
              . 'até aparecer outra linha dessas.', 'negrito' => false],
  ])

. p('Isso importa de verdade: o exercício preso a uma aula só sorteia as perguntas dela — '
  . 'é o que impede o aluno que acabou de assistir a aula 2 de receber pergunta da aula 5, '
  . 'que ele ainda nem viu.')

. p('Se você não escrever nenhuma linha de aula, todas as perguntas caem na aula que você '
  . 'escolher na hora de subir o arquivo.')

. vazio()

. p('DEPOIS DE SUBIR', 13, true, 120)

. p('O sistema mostra as perguntas na tela pra você conferir. NADA fica salvo até você '
  . 'clicar em "Salvar banco". Confira principalmente as respostas certas.')

. vazio()
. p('— — — daqui pra baixo é o exemplo; apague e escreva as suas — — —', 11, true, 300)
. vazio()

// ---------------- O EXEMPLO ----------------

. p('Aula 1', 12, true, 160)

. p('1) Qual é o aparelho usado para medir a pressão arterial?')
. p([
    ['texto' => 'a) Termômetro', 'negrito' => false],
  ], 11, false, 40)
. p([
    ['texto' => 'b) Esfigmomanômetro', 'negrito' => true],
  ], 11, false, 40)
. p([
    ['texto' => 'c) Oxímetro', 'negrito' => false],
  ], 11, false, 40)
. p([
    ['texto' => 'd) Estetoscópio', 'negrito' => false],
  ], 11, false, 160)

. p('2) A temperatura corporal considerada normal em um adulto saudável fica em torno de:')
. p('a) 34 °C', 11, false, 40)
. p('b) 36,5 °C', 11, false, 40)
. p('c) 38 °C', 11, false, 40)
. p('d) 40 °C', 11, false, 40)
. p([
    ['texto' => 'Resposta: B', 'negrito' => true],
  ], 11, false, 200)

. p('Aula 2', 12, true, 160)

. p('3) A higienização das mãos deve ser feita:')
. p([
    ['texto' => 'a) Antes e depois de todo contato com o paciente', 'negrito' => true],
  ], 11, false, 40)
. p('b) Só quando as mãos estiverem visivelmente sujas', 11, false, 40)
. p('c) Só no início do plantão', 11, false, 40)
. p('d) Só depois de procedimentos com sangue', 11, false, 160)

. p('Perguntas gerais do módulo', 12, true, 160)

. p('4) Escreva aqui as perguntas que servem para o módulo inteiro. Elas só caem no '
  . 'exercício de revisão, nunca num exercício preso a uma aula.')
. p([
    ['texto' => 'a) Entendi', 'negrito' => true],
  ], 11, false, 40)
. p('b) Não entendi', 11, false, 40);


$documento = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    . '<w:body>' . $corpo
    . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
    . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
    . '</w:body></w:document>';

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
    . '</Types>';

$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" '
    . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
    . 'Target="word/document.xml"/>'
    . '</Relationships>';


// ------------------------------------------------------------
// O ESCRITOR DE ZIP (sem compactar — método 0)
// ------------------------------------------------------------
function zipar(array $arquivos): string
{
    $miolo  = '';
    $indice = '';
    $n      = 0;

    // Data fixa (2026-08-21 12:00) no formato antigo do DOS que o
    // zip usa. Fixa de propósito: assim rodar o script duas vezes
    // gera dois arquivos idênticos, e dá pra ver se algo mudou.
    $hora = (12 << 11) | (0 << 5) | 0;
    $data = ((2026 - 1980) << 9) | (8 << 5) | 21;

    foreach ($arquivos as $nome => $conteudo) {
        $crc     = crc32($conteudo);
        $tamanho = strlen($conteudo);
        $onde    = strlen($miolo);

        $miolo .= "PK\x03\x04"
                . pack('v', 20)        // versão necessária
                . pack('v', 0)         // sem sinalizador
                . pack('v', 0)         // método 0 = guardado como está
                . pack('v', $hora) . pack('v', $data)
                . pack('V', $crc)
                . pack('V', $tamanho)  // compactado
                . pack('V', $tamanho)  // e cru: iguais, já que não compacta
                . pack('v', strlen($nome))
                . pack('v', 0)         // sem campo extra
                . $nome
                . $conteudo;

        $indice .= "PK\x01\x02"
                . pack('v', 20) . pack('v', 20)
                . pack('v', 0) . pack('v', 0)
                . pack('v', $hora) . pack('v', $data)
                . pack('V', $crc)
                . pack('V', $tamanho) . pack('V', $tamanho)
                . pack('v', strlen($nome))
                . pack('v', 0) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('V', 0)
                . pack('V', $onde)
                . $nome;

        $n++;
    }

    return $miolo . $indice . "PK\x05\x06"
         . pack('v', 0) . pack('v', 0)
         . pack('v', $n) . pack('v', $n)
         . pack('V', strlen($indice))
         . pack('V', strlen($miolo))
         . pack('v', 0);
}


$docx = zipar([
    // ⚠️ A ORDEM IMPORTA: o "[Content_Types].xml" tem que ser o
    // primeiro do pacote. É a regra do formato, e o Word reclama
    // do arquivo se ela não for seguida.
    '[Content_Types].xml' => $contentTypes,
    '_rels/.rels'         => $rels,
    'word/document.xml'   => $documento,
]);

if (!is_dir(dirname($DESTINO))) {
    mkdir(dirname($DESTINO), 0775, true);
}
file_put_contents($DESTINO, $docx);

echo "Modelo gerado: {$DESTINO}\n";
echo 'Tamanho: ' . number_format(strlen($docx)) . " bytes\n";
echo "Abra no Word pra conferir antes de mandar pros professores.\n";
