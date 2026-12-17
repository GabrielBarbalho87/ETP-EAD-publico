# As baterias de teste

Estes arquivos conferem, **contra a API rodando de verdade**, se o sistema faz o
que a gente diz que ele faz. Não é "deve funcionar": cada linha `ok` é uma
conferência que realmente aconteceu.

> Antes ficavam numa pasta temporária e sumiam a cada sessão, então tinham que
> ser reescritos toda vez. Agora moram aqui, junto do projeto.

## Como rodar

**1.** Ligue a API — dentro de `backend/`:

```
C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
```

**2.** Rode a bateria — dentro de `dev/testes/`:

```
C:\xampp\php\php.exe testar-banco-de-questoes.php
C:\xampp\php\php.exe testar-importar-questoes.php
```

No fim cada uma diz quantas passaram e quantas falharam. Se aparecer qualquer
`FALHOU`, a linha diz exatamente o que quebrou.

## O que cada uma cobre

| Arquivo | O que confere |
| --- | --- |
| `testar-banco-de-questoes.php` | O banco de questões do módulo e o sorteio: salvar/editar sem trocar os ids, as recusas do cadastro, o porteiro da unidade, o sorteio priorizando o que o aluno ainda não viu, embaralhar alternativas, a prova não trocar se ele atualizar a página, as fraudes, as notas da turma, aposentar pergunta sem perder histórico, e a **regressão do quiz de lista fixa** (que não pode ter mudado). |
| `testar-importar-questoes.php` | **Subir as questões de um arquivo do Word.** Monta arquivos `.docx` na hora e confere o que o sistema entendeu: os formatos de numeração que professor usa, gabarito no fim, "Resposta: B", negrito/asterisco/(correta), as linhas "Aula 2", texto que vira de linha, e as armadilhas (documento todo em negrito, "Resposta:" que não é gabarito, gabarito caindo na pergunta errada). No fim testa a rota de verdade — inclusive que **importar não grava nada no banco**. |
| `testar-entrada-por-passe.php` | A travessia do Minhas Apostilas para o EAD (o passe de uso único). |
| `testar-duvidas.php` | **O chat de dúvidas do aluno com o professor** (09/09/2026). Existe para pegar dois erros que **não dão tela vermelha**: **privacidade** (um aluno adivinhando o número da dúvida do colega, um professor abrindo a de disciplina que não é dele — os dois levam 404 na lista *e* na conversa) e **sumiço** (disciplina sem dono cai na coordenação; professor apagado devolve a disciplina e não leva a conversa junto; apagar o curso não apaga as perguntas). Também confere o prazo de 5 dias úteis dia a dia — ele nunca cai em sábado ou domingo —, que a 2ª resposta seguida da escola não empurra a data da 1ª, e que dúvida respondida não fica marcada como atrasada. **Desde 10/09/2026** (117 conferências): a seção **5b** cobra que **cada mensagem nova do aluno depois de uma resposta abre um prazo novo** — e que insistir enquanto já espera **não** empurra o prazo; a seção **11** cobra as **bolinhas de aviso** (a do aluno apaga ao abrir a conversa e acende na resposta seguinte; a da escola bate com a fila e só apaga ao **responder**, não ao espiar) e o **aluno encerrando** (a qualquer hora, a fila sabe que foi ele, o colega leva 404, e encerrar/reabrir sem resposta não ganha prazo). |
| `testar-material-de-apoio.php` | O material de apoio da aula (link e arquivo) e, desde 09/09/2026, **ver o PDF antes de baixar**. A seção 7 confere pelos **cabeçalhos** que o servidor manda, porque "abrir em vez de baixar" é exatamente isso: `attachment` sem o `ver=1`, `inline` com ele. E cobra a trava principal — uma **imagem** com o `ver=1` forçado na mão continua baixando, porque só PDF de verdade escapa do `attachment`. |
| `testar-prazo-por-modulo.php` | **Cada módulo diz em quantos dias ele abre** (09/09/2026). Confere que o número mora no módulo e conta da matrícula do aluno — mexer no 3º **não** empurra o 4º; a armadilha de **NULL não é zero** (módulo sem prazo cai no padrão de 180 por posição, e um `(int)` no lugar errado abriria o curso inteiro pra todo mundo); prazo fora de ordem funcionando sem quebrar; que editar só o título **não** apaga o prazo; e que a tela da secretaria mostra a mesma data que o aluno vê. |
| `testar-prazo-por-tempo.php` | O prazo do aluno (01/09/2026) — a data de entrada, o relógio andando, a liberação na mão ganhando de tudo. **Continua valendo inteiro depois de 09/09**, e isso é a prova de que módulo sem prazo digitado se comporta exatamente como antes. Também vigia que o campo antigo "um módulo a cada X dias" não manda mais em nada, e que a tela ANTIGA em cache ainda consegue salvar. |
| `testar-exercicio-embaixo-da-aula.php` | **O exercício aparece embaixo da aula dele** (03/09/2026). Confere que a aba Exercícios sai na ordem da TRILHA e não na dos ids — por isso ela cria os exercícios fora de ordem de propósito; que o nome da aula e o da disciplina vêm na resposta; que a trilha manda `pode_refazer` (sem ele a tela ofereceria um clique que o servidor recusa com 409); e a armadilha da **aula desativada**, cujo exercício não pode sumir da tela nem ser chamado de "revisão do módulo". |
| `testar-prova-e-certificado.php` | **A prova do minicurso e o certificado em PDF** (25/11/2026, 82 conferências). As regras dela: prova só em minicurso, solta, uma por minicurso; **só abre com todas as aulas assistidas** (tela, aba Exercícios E o endereço direto); **6 exato passa**, 2 tentativas, vale a melhor; **reprovado nas 2 é de vez**; o **gabarito não sai** enquanto ainda há tentativa (nem no JSON); o certificado é uma **fotografia** (mesmo código ao baixar de novo, renomear o minicurso não muda o papel); o PDF só sai com **selo** válido e do próprio código; a **conferência pública** não mostra matrícula nem nota; a **assinatura JPEG** entra no PDF (e a de teste é desfeita no fim). Deixa um PDF de exemplo na pasta temporária do Windows. |

## ⚠️ Duas coisas do ambiente que já custaram tempo

1. **Os testes são escritos em PHP de propósito.** O PowerShell 5.1 lê `.ps1`
   sem BOM como ANSI e o parser **quebra** com acento ou emoji dentro do script.
2. **Eles mexem no banco de desenvolvimento** (criam exercícios `TESTE-*` e
   perguntas no banco de um módulo). No fim, o próprio teste diz como apagar.
   Nunca rode isto apontando para o banco de produção.
