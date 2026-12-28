---
id: doc-10
title: 'Plano da escala de folgas 5x2, ciente e diárias'
type: specification
created_date: '2026-12-10 23:12'
---

# Escala de folgas 5x2, ciente e diárias

Planejado com o Fábio em 09 e 10/12/2026, a partir do rascunho à mão dele e das planilhas
"ESCALA 5x2 MG" do RH (uma por unidade por mês). Os mockups aprovados ficaram em
`/tmp/mockup-escala/` (mês, semana, dia, janela do dia, rodízio, Meu Painel e assinatura).
App: **pessoas**. Backend: `api/app/Mg/Escala/`. SQL: `api/database/escala.sql`.

## Fases

| Fase | O que entrega | Situação |
|---|---|---|
| 1 | Grupos de rodízio, horário padrão, escala da semana (mês, semana, dia), confirmação manual da folga | implementada em 10–11/12 |
| 2 | Publicação, alterações com motivo, ciente com assinatura | implementada em 10–11/12 |
| 3 | Minha escala no Meu Painel, script dos usuários | implementada em 10–11/12 (o script dos usuários está escrito, não rodou) |
| 4 | Leitura das batidas dos relógios Henry e conferência da folga pelo relógio | importação mínima em 10/12 (TASK-307); importação agendada e folga confirmada pela batida (TASK-309) |
| 5 | Diárias: lançar, executar, título a pagar, recibo | implementada em 10–11/12 |
| 6 | Ponto completo para desligar o Secullum | planejada em 10–11/12 (seção Ponto, TASK-312) |

## Regras da folga

- **Domingo é folga fixa de todos.** A semana vai de segunda a domingo e conta no mês do
  **sábado** (a semana de 30/11 a 06/12 é de dezembro).
- **A loja tem horário padrão** de segunda a sábado, com turnos como o do colaborador
  (`tblunidadenegociohorario`), e diz se abre todo sábado (`tblunidadenegocio.abresabado`); os
  dois se alteram na tela Horário Padrão (linha Loja). Quem é de unidade fechada folga sábado e
  domingo. O domingo não tem padrão. **Horário da loja numa data** (`tblescalaabertura.horario`),
  na tela do dia: horário diferente do padrão (volta às aulas, Natal até mais tarde) e, no sábado
  fechado e no domingo, a loja aberta naquele dia, com o horário de sábado sugerido. Domingo
  trabalhado é caso a caso, como o feriado (pedido em 11/12, TASK-314).
- **Rodízio por grupo** (`tblescalagrupo`): por exemplo, os dois Caixa Júnior nunca folgam no
  mesmo sábado. O grupo tem os dias de folga (ex.: sábado, quarta e quinta) e a fila. Quem não
  está em grupo fica fora do rodízio e tem a folga posta à mão. O grupo é do setor de quem o
  criou, mas pode ter gente de outro setor e de outra unidade, para quem cobre a folga (pedido em
  11/12): a fila conta o grupo inteiro na montagem de cada unidade. Na semana em que uma unidade
  do grupo abre no sábado e outra não, quem é da fechada folga no sábado, fora do rodízio, e os
  outros revezam entre si; a semana sem rodízio é a de sábado fechado em todas as unidades do
  grupo.
- **A folga gira na ordem dos dias do grupo**, numa fila que continua a ordem da última semana,
  inclusive as trocas: cada um folga, na semana seguinte, no dia que vem depois do dia em que
  folgou. A semana de sábado fechado não tem rodízio (o sábado é folga de todos) e não conta: a
  fila continua da última semana em que a unidade abriu no sábado. Os dias ficam com a mesma
  quantidade de gente (mais gente que dias = dia com dois): dois que folgaram no mesmo dia se
  separam na semana seguinte. Quem entra, ou volta de férias ou afastamento, vai para o dia com
  menos gente (o fim da fila).
- **Ordem do grupo** (`tblescalagrupocolaborador.ordem`, TASK-314, 11/12/2026): a lista do grupo
  tem uma ordem, com setas na janela do grupo; quem é marcado entra no fim. Ela desempata a fila:
  quem ainda não tem folga no rodízio entra nessa ordem.
- **Quantos vêm** (`tblescalagrupo.vem` = `{dia: quantos}`, TASK-314, 11/12/2026): o grupo pode
  dizer, em qualquer dia dele, quantos **vêm** (trabalham) nesse dia; os outros folgam ali. No
  depósito e no administrativo só um vem no sábado (os outros têm o horário de sábado preenchido
  porque às vezes a equipe toda é convocada): segunda e sábado, 1 no sábado. Os dias sem número
  dividem por igual quem sobra, e ao menos um dia fica sem número (é nele que folga quem vem nos
  outros). Salvar recusa número que não fecha com quem está no grupo: vêm no máximo todos menos
  um, e as folgas dos dias com número deixam ao menos um para os dias sem número. Sem número em
  dia nenhum, a fila é a de cima (dia seguinte ao da semana anterior).
  **Com número, as vagas da semana se distribuem de uma vez, pela espera**: cada dia com número
  tem uma vaga por folga (os ativos no dia menos os que vêm), os dias sem número juntos ficam com
  a sobra, e cada vaga vai para quem está há mais tempo sem folgar naquele dia (nos dias sem
  número, em qualquer deles), **a maior espera atendida primeiro**: os pares (pessoa, dia) vão em
  ordem de espera, e o par fica se ainda dá vaga para todo mundo. Não se troca a espera de um pela
  de outro (a soma das esperas trocava: o teste achou a fila pulando quem voltou de atestado). No
  depósito isso é a fila exata: vem no sábado quem veio há mais tempo; a convocação de todos (sem
  a folga do dia útil) não conta, e a fila continua de quem era a vez; a troca põe na frente quem
  cedeu o sábado. Com vários dias todos passam por cada um (teste: segunda a sábado, 3 na segunda
  e 3 no sábado, 5 pessoas, 10 semanas: 1 terça e 1 quarta para cada um, e 4 ou 5 entre segunda e
  sábado).
  Quem vai para os dias sem número folga no que está há mais tempo sem folgar, e esses dias ficam
  com a mesma quantidade de gente. Olha um ano, sem as semanas de sábado fechado. A entrada no
  grupo conta como folga em todos os dias, então quem entra vai para o fim; no empate (o começo
  do grupo), sai primeiro no dia mais disputado quem vem antes na ordem: para continuar a ordem de
  hoje, o gerente põe em 1º quem vem no próximo sábado. Só conta quem está ativo na semana, e no
  dia com número só os ativos no dia: com alguém afastado no sábado (atestado, férias que começam
  no sábado), vem o próximo da fila. A semana em que a pessoa esteve afastada num dia do grupo não
  conta para ela, então a vez dela continua: vem na semana seguinte. Os afastamentos de quem é do
  grupo mas de outra unidade também contam na montagem. Convocação de todos: o gerente marca
  "Trabalha" no sábado de cada um (o horário vem do padrão de sábado).
- **Feriado** (`tblferiado`) conta como folga só se cair no dia do rodízio da pessoa. Para os
  outros é "feriado", que não conta como folga. Mover folga para o feriado é destacado: não se
  queima a folga de todos no feriado.
- **Compensação da convenção do Sintracom**: a folga de uma semana pode ir para outra semana do
  mesmo mês. Não tem cadastro de "período de grande movimento"; o RH responde por isso.
- **Banco de folgas do mês** = devidas − tiradas, zera dentro do mês. Devidas por semana: o
  domingo, se ativo no domingo, e a folga de dia útil, se ativo de segunda a sábado. Tiradas: as
  folgas da escala, menos as marcadas como "não tirou". Faltou folga = destaque.
- **Troca de comum acordo**: gerente ou RH troca a folga de dois colaboradores na semana, com
  motivo. Grava quem autorizou e quando.
- **Trabalho em feriado ou domingo**: o gerente escolhe caso a caso (folga a mais ou pagamento na
  folha); fora do sistema.
- **Afastamentos** aparecem no mapa: férias (`tblferias`) e os demais (`tblafastamento`:
  maternidade, atestado, INSS…).
- **Gerente mexendo na própria folga**: pode, como qualquer alteração (decidido em 10/12). O
  registro de quem alterou e o motivo basta para o RH conferir; ninguém aprova.

## Horário e carga

- **Horário padrão livre por colaborador** (`tblcolaboradorhorario`), não é catálogo: um para
  cada dia de segunda a sábado (`diasemana` 1 a 6; até 11/12/2026 era um para segunda a sexta e
  um para sábado, TASK-314), com N trechos no dia (a mãe que amamenta tem mais dois intervalos).
  Na janela, cada dia tem o botão de copiar do dia anterior. Na montagem, o padrão é copiado para
  cada dia; gerente ou RH troca horário, setor e
  unidade de um dia.
- **Carga semanal no cargo do colaborador** (`tblcolaboradorcargo.cargasemanal`, com o histórico
  do cargo): hoje 42 h (8h24 por dia), vai para 40 h. Diária = semanal ÷ 5.
- **Avisos fixos da CLT**, sem bloquear: almoço menor que 1 h ou maior que 2 h em jornada de mais
  de 6 h, mais de 10 h no dia, menos de 11 h entre jornadas, semana abaixo da carga.
- **Setor** = o do período do RH (`tblperiodocolaborador.codsetor`; semana futura usa o último
  período).

## Montar rascunho

Botão "Montar rascunho" (pedido do Fábio): **só segue a fila de cada grupo**. Pula afastados,
aplica feriado e unidade sem sábado. Furo de cobertura só fica destacado (o gerente resolve). Sem
IA, sem resolvedor, sem mínimo de cobertura. **É por unidade** (botão no card da unidade, nunca
geral no cabeçalho): na semana, refaz a semana em rascunho (pede confirmação se já tem algo); no
mês, da semana do dia escolhido em diante, monta a semana sem escala e refaz a em rascunho
(avisa que o feito à mão se perde). Os dois botões ficam sempre no card. Semana publicada não se
remonta.

**Apagar rascunho** (lixeira, pedido em 11/12, quando o rascunho de dezembro foi montado com semanas
antes do começo da escala): também por unidade, ao lado da varinha. Na semana, apaga o rascunho
daquela semana (a semana fica sem escala); no mês, pede "até o dia" (padrão hoje) e apaga as semanas
em rascunho da tela até a semana desse dia. Semana publicada não se apaga. A primeira semana que
sobra monta sem semana anterior: a fila começa do zero e vale o ponto de partida abaixo.

**Ponto de partida**: o gerente monta a primeira semana à mão, olhando a planilha; ela dá a ordem
da fila.

## Publicação e ciente

- Rascunho → botão **Publicar**, por unidade, no card dela (na semana; no mês, publica as semanas
  em rascunho da unidade).
- Colaborador **só vê semana publicada**; a de rascunho aparece como "Ainda não publicada".
- Publicar pede o ciente de todos da semana. **Alterar semana publicada** grava a alteração
  (antes, depois, motivo, quem e quando) e pede ciente **só de quem mudou**.
- Alteração com **menos de 10 dias** de antecedência fica destacada (a convenção pede 10).
- **Ciente = assinatura desenhada** na tela, gravada com data, hora, aparelho e IP, **com a
  selfie** (TASK-320, Confirmar com selfie as operações delicadas, 14/12): quem tem rosto marcado
  na galeria, com o termo da LGPD em vigor, confirma com a selfie antes de assinar (2 gestos
  sorteados, conferidos pela Human no celular, e o rosto comparado com o da galeria no servidor) e
  não assina sem ela; quem não tem assina só com o desenho. Embaixo da assinatura (na janela e no
  PDF do espelho) vem "Confirmado pelo rosto em dd/mm/aaaa hh:mm" ou "Sem selfie: sem rosto
  marcado". O mesmo vale para o ciente do espelho do ponto.
- **Só o próprio colaborador assina, no login dele** (14/12): no celular dele, ou num computador da
  loja lendo o QR code da selfie com qualquer celular. Saiu a assinatura no aparelho do gerente.
- Pendentes: aviso no Meu Painel e lista de pendentes na escala, só para ver quem falta. Aberto um
  ciente que falta, a janela traz **tudo o que falta àquela pessoa**, uma semana embaixo da outra,
  com os dias e as mudanças, e **uma assinatura só vale para todos** (cada ciente grava a mesma assinatura, hora, aparelho e IP;
  ou assina todos, ou nenhum). Sem caixa para desmarcar nem uma etapa por ciente: ciente é "vi",
  não "concordo" (12/12). Notificação no celular (web push): descartada em 10/12.
- **Quem altera**: gerente (grupo Gerente na filial da unidade) e RH (grupo Recursos Humanos, todas).
  Todos os dois grupos veem tudo.

## Realizado da folga

- Decisão final (10/12): ler as batidas do relógio Henry e olhar só se houve
  batida no dia da folga, sem calcular jornada. Folga sem batida = tirada; com batida = destaque
  para o gerente. Quem não bate ponto (cargo de confiança) é confirmado à mão. **Isso é a fase 4.**
- Depois que o dia passa, a folga aparece "prevista" e tocar nela abre a janela do dia com
  "Tirou" e "Não tirou". A importação agendada (TASK-309, abaixo) confirma como tirada a folga
  sem batida; o gerente corrige qualquer uma à mão.

### Relógios de ponto (TASK-307, importação mínima)

- Os relógios são Henry SuperFácil, um por loja: 192.168.1.60 (Depósito e Administrativo),
  192.168.2.60 (Botânico e Sinopel), 192.168.4.60 (Imperial). Não têm REST: é a página web
  antiga do relógio. O driver (`Mg\Ponto\HenrySuperFacil`) entra com usuário e senha, baixa o
  AFD da Portaria 1510 filtrado por data e sai. O download vem em HTTP/0.9, por isso a conversa
  é por socket.
- `tblrelogioponto`: nome, unidade, modelo (qual driver baixa), endereço, usuário e senha
  (criptografada; nunca sai na resposta). `tblbatida`: relógio, NSR, data e hora, PIS. A batida é
  única pelo conteúdo (NSR, hora e PIS), então importar de novo o mesmo período não duplica; o NSR
  sozinho não serve, porque o relógio repete (TASK-309). O colaborador não é
  gravado: sai do PIS (`tblpessoa.pispasep`) na consulta. Script: `api/database/relogioponto.sql`.
- Importar é manual, por relógio: escolhe o dia de início e baixa dali até agora. A janela já
  vem com o dia da última importação.
- Tela **Relógios de Ponto** (menu Recursos Humanos, só o RH), `/relogio-ponto/:data`:
  - um dia por vez, com setas;
  - resumo: quem bateu, batidas, PIS sem colaborador, folga com batida;
  - um card por relógio, com as batidas de cada pessoa e a escala do dia ao lado; "Folga, mas
    bateu ponto" em vermelho, "PIS sem colaborador" em laranja.

### Folga confirmada pela batida (TASK-309)

- **Importação agendada**: `relogio-ponto:importar`, a cada 15 minutos. Lê cada relógio ativo pelo
  NSR, 100 registros antes do último gravado; o relógio que ainda não tem o cadastro de empregados
  é lido desde o NSR 1, uma vez (em 11/12: 1 a 2 minutos e 3 a 6 MB por relógio; depois, meio
  segundo). Um relógio que não responde não segura os outros. A importação à mão continua por
  data e não pode começar depois do dia da última leitura, para não ficar dia sem batida.
- **O que se aprendeu dos relógios Henry (11/12)**: pelo filtro de data, um intervalo sem nenhum
  registro devolve o arquivo inteiro; pelo NSR, o fim tem que ir preenchido (em branco, devolve
  tudo) e, sem nada novo, ele devolve só o último registro. O Botânico tem 45 NSR repetidos com
  batidas diferentes (2016 e 2017) e já perdeu o último registro (o NSR voltou um). Por isso a
  leitura volta 100 NSR e a batida é única pelo conteúdo. Arquivo cortado (sem a quebra de linha
  do fim) ou com NSR faltando é recusado sem gravar nada; a próxima leitura tenta de novo.
- **Folga confirmada**: depois da leitura, a folga que passou sem nenhuma batida da pessoa vira
  tirada, com o relógio no lugar do usuário (`codusuarioconfirmacao` nulo; a janela do dia diz
  "Confirmado pelo relógio"). Só os dias que todos os relógios ativos cobrem: lidos depois do fim
  do dia e com batida importada desde antes dele. Um relógio parado segura a confirmação até ser
  lido ou inativado. O relógio serve qualquer colaborador de qualquer unidade (decidido em 11/12):
  fica de fora só quem não bate ponto e quem não tem PIS. A folga com batida fica pendente, com
  destaque, para o gerente decidir.
- **Quem não bate ponto**: marcação "Bate ponto no relógio" no colaborador
  (`tblcolaborador.bateponto`, ligada para todos). Desligada, a folga dele é confirmada à mão.
- **Batidas nas telas da escala**: na régua do dia, uma marquinha em cada batida (a régua cresce
  para caber a batida fora do horário); ⚠ no nome de quem tem número ímpar de batidas num dia que
  já passou e de quem bateu ponto na folga. Na janela do dia, a linha das batidas com o relógio e,
  na folga com batida, "Bateu ponto na folga" acima do Tirou / Não tirou. A semana só ganha o ⚠
  da folga com batida.
- **Nome de quem não é colaborador**: sai do cadastro de empregados do relógio, lido do AFD
  (registro tipo 5: inclusão, alteração ou exclusão), em `tblrelogiopontoempregado`, um por PIS
  em cada relógio, com o nome do registro mais novo.
- **Inativar relógio**: sai da importação agendada e da cobertura da confirmação; na tela fica
  no fim, apagado. Script: `api/database/escala_relogio.sql`.
- O Secullum fica fora: nada vai nem volta. O RH lança as folgas no Secullum à mão. O banco de
  horas fica no Secullum até a fase 6.

## Diárias

- Lançada no dia: pessoa, unidade, setor, horário e valor. Diarista sem vínculo é só a pessoa
  (valor digitado). Colaborador tem valor padrão editável (`tblcolaborador.valordiaria`).
- **Realocação × diária avulsa**: colaborador CLT na outra loja dentro da escala dele é
  realocação (a folga continua); diária avulsa é paga e não dá direito a folga. Diária avulsa de
  CLT é paga por título, igual à do diarista (confirmado em 10/12).
- **Previsto × executado**: a diária executada leva o percentual (meia diária, faltou um
  período…) e vira **um título a pagar** por diária; o financeiro liquida no dia seguinte
  (vencimento = dia seguinte à execução).
- Título na filial do **cadastro do colaborador**; diarista sem vínculo, na filial da unidade
  onde trabalhou. Conta contábil "Diárias".
- Diária alterada ou desfeita: o título acompanha enquanto está em aberto; pago, recusa até o
  financeiro estornar.
- **Recibo próprio** da diária em PDF (simples, sem retenção). Diarista sem usuário assina no
  papel e o RH arquiva.
- **Limite de diárias por mês** do diarista sem vínculo: passou = destaque.

## Telas (pessoas)

**Uma tela só para gerente e RH**, uma tabela por unidade, empilhadas. **Navegação em degraus,
sem abas**: abre no dia de hoje (TASK-362); a trilha embaixo do título sobe para a semana e o
mês; no mês, tocar na semana abre a semana; na semana, tocar no dia abre a régua do dia; tocar
na pessoa abre a janela do dia dela. Sem seta de voltar na barra azul; as setinhas do título vão
para o anterior e o seguinte. Cada célula mostra uma coisa só, com ⚠ só no que
foge da regra.

- **Mês** (`/escala/:codunidade/:codperiodo`; desde a TASK-316 o mês é o período do RH, com o
  ponto junto, ver Ponto › Telas): semanas × colaborador, agrupado por setor com quantas folgas o setor
  tem na semana; a célula mostra as folgas da semana ("qua 09 e dom 13"); colunas Folgas (8 de 8)
  e Ciente. Cards: rascunho, ciente pendente, folgas a compensar, diárias no período. **Toda conta e
  todo texto de folga contam o domingo** (11/12/2026): 5x2 são duas folgas por semana, e a
  próxima folga do Minha escala pode ser o domingo.
- **Semana** (`/escala/semana/:inicio`): dias × pessoa, como a planilha do RH. Folga em verde,
  afastamento em roxo, "no Centro" quando realocado, grupo Diárias, linhas Folgam e Trabalham,
  colunas Horas e Ciente.
- **Dia** (`/escala/dia/:data`): régua da primeira entrada à última saída do dia com os trechos
  de cada um e a contagem de quem está na loja em cada hora (no meio da hora); listas de quem
  folga, quem está em outra unidade e quem está afastado. Cards: trabalham, folgam, diárias,
  afastados.
- **Janela do dia**: horário do dia (e o padrão), ⚠ por antecedência, quem alterou e o motivo,
  ciente; alterar o dia, trocar a folga, Tirou/Não tirou.
- **Rodízio**: botão redondo ao lado do nome, no mês, na semana e no horário padrão. Janela com os
  dias de folga do grupo e a fila da próxima semana; botões Fechar e "Abrir o grupo" (ou "Criar
  grupo", para quem não tem). Enxuta desde a TASK-314 (11/12/2026): o resto foi para a tela do
  grupo.
- **Tela do grupo** (`/escalagrupo/:codescalagrupo`, TASK-314, 11/12/2026, sem item no menu: abre
  pela janela do rodízio): cabeçalho com o grupo, o setor e a unidade e o lápis que abre a janela
  do grupo (dias, o Vêm em cada dia, a ordem com setas e quem reveza; só ali se altera o grupo);
  resumo (dias de folga, quantos vêm, no grupo, uma volta); "Como girou", o extrato com até duas
  voltas para trás (desde a primeira semana montada, ou desta) e até duas para frente, as já
  montadas (uma volta = uma semana por pessoa com número, uma por dia do grupo sem; "veio sáb" no
  dia com número em que vêm poucos, até metade do grupo, em azul, em cinza quando foi
  convocação, sem a folga da semana; rascunho em cinza, esta
  semana marcada, troca com ícone, afastamento em roxo; a semana abre a escala dela); a fila da próxima
  semana (pela data da folga, com "vem no sábado" de quem vem no dia em que vêm poucos) e as trocas do
  período. A seta volta para a
  escala do mês, na unidade do grupo.
- **Minha escala** (`/minha-escala`, no menu junto do Meu Painel; desde a TASK-316 é a tela do
  colaborador, a mesma do RH, com o ponto junto: ver Ponto › Telas): aviso "Você tem N cientes para
  assinar" com "Conferir e assinar" (abre a janela com tudo o que falta, inclusive semana que não
  está na tela), cards (próxima folga, folgas no mês, cientes), uma lista por semana com os selos
  "mudou" e "falta assinar", a semana não publicada, e "Meus cientes".

## Modelo de dados (`api/database/escala.sql`)

| Tabela / coluna | Para quê |
|---|---|
| `tblunidadenegocio.abresabado` | a unidade abre todo sábado |
| `tblunidadenegociohorario` | horário padrão da loja: trechos de segunda (1) a sábado (6) (`escala_horario_loja.sql`) |
| `tblescalaabertura` | horário da loja numa data (`horario`); no sábado fechado e no domingo, abre a loja |
| `tblcolaboradorcargo.cargasemanal` | carga semanal em horas, com o histórico do cargo |
| `tblcolaborador.valordiaria` | valor padrão da diária do colaborador |
| `tblcolaboradorhorario` | trechos do horário padrão, por dia (`diasemana` 1 segunda … 6 sábado) |
| `tblafastamento` | afastamentos fora as férias |
| `tblescalagrupo` | grupo de rodízio do setor, os dias de folga e quantos vêm em cada dia (`vem`, `escala_grupo_vem.sql`) |
| `tblescalagrupocolaborador` | quem está no grupo (um grupo por colaborador), na `ordem` do rodízio |
| `tblescalasemana` | a semana de uma unidade: rascunho ou publicada |
| `tblescaladia` | o dia de cada colaborador: trabalha, folga ou feriado; onde, horário, confirmação |
| `tblescalaalteracao` | alteração de semana publicada: antes, depois, motivo, troca |
| `tblescalaciente` | ciente pedido e assinado |
| `tbldiaria` | diária prevista e executada, com o título |

## Usuários dos colaboradores

Todo colaborador ganha usuário, para ver a escala no Meu Painel. Comando
`php artisan escala:usuarios` (`--simular` só lista): cria o usuário de cada colaborador ativo
que ainda não tem. Login = primeiro nome, minúsculo e sem acento; se já existe ou repete,
primeiro.último; se ainda repete, com o codpessoa no fim. Senha inicial (decidida em 10/12): as
duas primeiras letras do primeiro nome, minúsculas e sem acento, mais os 6 primeiros dígitos do
CPF. Quem já tem usuário não é tocado. O colaborador troca a senha no perfil. É comando e não
`.sql` porque o bcrypt sai do PHP: o banco não tem o pgcrypto.

## Cadastros na tela da pessoa

No card do colaborador (RH): **valor da diária avulsa** no formulário, seção **Horário padrão**
(cada dia de segunda a sábado, em trechos) e seção **Afastamentos**. No cargo do colaborador, a
**carga semanal** (padrão 42 h). Na unidade de negócio (Empresas e Setores), **Abre no sábado**.

## Decidido depois da implementação

- Semana parcial (entrou ou saiu no meio, afastamento de parte da semana), decidido em 10/12: a
  folga de dia útil só é devida se ele está ativo de segunda a sábado. O descanso que a lei exige
  é o domingo (CLT art. 67, Lei 605/1949); a segunda folga do 5x2 compensa as horas, e quem
  trabalha 5 dias ou menos não passa da carga.
- Limite de diárias do diarista sem vínculo, decidido em 10/12: 8 por mês
  (`DiariaService::LIMITE_DIARIAS_MES`). Passou, a tela destaca (critério na TASK-308).
- "Montar rascunho" do mês, decidido em 10/12: pede o dia de início (padrão hoje) e monta da
  semana desse dia até o fim do mês; as semanas anteriores ficam como estão (critério na TASK-308).
- Aviso no celular (web push) quando a escala sai ou muda: descartado em 10/12. O colaborador vê
  o aviso ao abrir a Minha escala.

## Ponto (fase 6, TASK-312)

Planejado com o Fábio em 10 e 11/12/2026 na TASK-311 (Planejar o ponto para desligar o Secullum),
onde cada decisão está anotada. O ponto inteiro sai numa task só, a TASK-312 (Controlar o ponto).
Roda um ou dois meses em paralelo com o controle manual do RH antes de desligar o Secullum.

Revisado em 12/12/2026 na TASK-316 (Acertar o ponto antes de desligar o Secullum): o ponto passou a
seguir o período do RH, o banco de horas fecha por colaborador, a convenção virou cadastro e escala e
ponto viraram telas únicas. O que está abaixo já é o resultado dessa revisão.

### O que a Portaria 671 pede

- Os relógios Henry são REP-C. O sistema é o **programa de tratamento** do ponto (PTRP, art. 75, I).
- Tratar é só acrescentar (batida incluída) ou apontar (batida desconsiderada). A batida do relógio
  nunca muda nem é apagada (arts. 74 e 82).
- O programa gera o **espelho de ponto** (art. 84) e o **AEJ** (art. 83, I). O leiaute do AEJ é o
  002, publicado no gov.br: o Anexo VI foi revogado pela Portaria 1.486/2022. O AEJ vai assinado
  com certificado ICP-Brasil, num `.p7s` à parte (arts. 86 e 88).
- A **desenvolvedora** do programa é a **FDF** (dito pelo Fábio em 11/12). Ela aparece no registro 08
  do AEJ e no atestado técnico.
- **Atestado técnico e termo de responsabilidade** (art. 89, modelo do Anexo VII): um PDF com
  assinatura eletrônica qualificada de pessoa física, do responsável técnico e do representante legal
  da empresa que desenvolve o programa. Fica fora do sistema: o PDF é gerado no chat, com o Fábio
  como responsável técnico e como representante legal da FDF, e ele assina com o e-CPF dele.
- O programa não precisa de registro no INPI nem no Ministério. O INPI é só para o REP-P (art. 91).

### A convenção

A convenção é um **cadastro com vigência** (`tblconvencao`, tela Convenção Coletiva, só o RH): vale
a de início mais recente até o dia. Ela dá o percentual da hora extra, do domingo e do feriado, o
prazo da folga a mais, os meses do banco de horas e o nome que sai no relatório. O dia apurado grava
o percentual que valeu, então trocar a convenção não muda período fechado.

A que está cadastrada hoje é a CCT 2025/2027 Sintracom/MT × Fecomércio/MT, registro MT000345/2025,
válida até 28/02/2027:
- hora extra com 60%; no domingo, 110% (cl. 8);
- feriado trabalhado em dobro, ou folga em até 15 dias, à escolha do empregado (cl. 32);
- banco de horas de até 6 meses por acordo individual (cl. 24). É proibido em domingo e feriado,
  para menor de 18 anos e para gestante até 5 meses depois do parto;
- aleitamento em 2 intervalos de 30 min (cl. 26) e os abonos das cl. 27 a 29.

Tolerância, adicional noturno e DSR seguem a lei.

### Quem faz o quê

- O **gerente** (nas unidades da filial dele) e o **RH** veem o ponto e decidem o dia: abono,
  diária, DSR, Paga ou Folga.
- **Só o RH** inclui, exclui e desconsidera batida, fecha e reabre o ponto do período, fecha o banco
  de horas e cuida dos cadastros: convenção, acordo de banco de horas, gestações, atestados, saldo
  inicial e ajuste do banco.
- O **colaborador** vê a escala e o ponto dele, na mesma tela do RH, sem os botões.
- O gerente não bate ponto (art. 62). Se bater, ajusta o próprio e fica gravado quem fez.

### Período do RH

- O ponto segue o **período do RH** (`tblperiodo`), o mesmo da meta: as datas vêm do cadastro,
  nunca do código. O fechamento do ponto fica no próprio período (`pontofechado`,
  `codusuariopontofechamento`), separado do status A/F da meta. Os endereços usam o `codperiodo`.
- O banco recusa período que se sobrepõe a outro (`exc_tblperiodo_sobreposicao`), e o
  processamento de vendas não cria período duplicado.
- **Fechar o ponto** é do RH. Depois de fechado, nada do período muda: batida, abono, DSR e as
  decisões do dia. O RH **reabre** para corrigir, e o relatório sai de novo.
- Fechar e reabrir vão **em ordem**: fechar exige o período anterior fechado; reabrir exige os
  seguintes abertos e o banco de horas desfeito no fim do período.
- O Fechar **recusa**:
  - enquanto houver dia com batida ímpar ou decisão pendente (domingo ou feriado sem Paga ou Folga,
    diária de CLT, DSR), e lista o que falta;
  - enquanto algum relógio ativo não foi lido depois do fim do período, dizendo qual.
- Com o período aberto, a apuração é calculada na hora, a partir das batidas, da escala e dos
  cadastros. Ao fechar, a apuração de cada dia fica gravada (`tblpontodia`); reabrir apaga esse
  registro e o cálculo volta a ser feito na hora. Período fechado sai só do gravado: espelho, AEJ,
  relatório do contador e a lista de pessoas.

### Batidas

- A batida tem uma **origem** (`tblbatida.origem`): **O** lida do relógio (AFD), **I** incluída à
  mão pelo RH, com motivo, e **P** do aparelho da loja, o REP-P (TASK-313).
- A incluída fica ligada ao colaborador (`tblbatida.codcolaborador`), sem depender do PIS. A do
  relógio vai pelo PIS: quem bate ponto sem PIS fica fora da apuração e do AEJ.
- **O dia do ponto é o dia da escala** (`tblescaladia`): o horário fica num lugar só, o mesmo na
  escala e no ponto. Dia sem escala ganha o dia da escala, com o horário padrão, quando chega a
  primeira batida. O RH altera o horário pelo caminho da escala (motivo, antes e depois), e toda
  alteração pede o ciente do colaborador de novo. Dia de período fechado não se altera.
- Arquivo do relógio em formato que o sistema não reconhece é recusado, sem gravar nada.
- As batidas do dia se **ordenam pela hora**, nunca pela ordem de chegada, e formam os pares de
  entrada e saída. A jornada é do dia da primeira entrada: uma saída depois da meia-noite, até as 5h,
  fica no dia anterior.
- **Batida repetida** é a da mesma pessoa a menos de 5 minutos da anterior. Na entrada vale a
  primeira; na saída, a segunda. A outra fica desconsiderada, riscada, com o motivo "Batida
  repetida". O gerente ou o RH pode trocar qual delas vale.
- O gerente ou o RH também desconsidera uma batida à mão, sempre com motivo.

### Apuração do dia

Vale para quem bate ponto (`tblcolaborador.bateponto`) e tem PIS. Quem não bate ponto fica fora
(art. 62).

- **Carga do dia** é a carga semanal do cargo naquela data dividida por 5 (hoje 8h24). Vale em todo
  dia de trabalho da escala e em todo dia sem escala. Folga, feriado não trabalhado, férias,
  afastamento e atestado de dia inteiro têm carga zero.
- **Trabalhado** é a soma dos pares. Dentro do período de amamentação, até 2 × 30 min de ausência
  por dia contam como trabalhados.
- **Saldo do dia** é o trabalhado menos a carga. O horário escalado só serve para o atraso e para a
  tolerância. Um sábado escalado mais curto gera saldo negativo.
- **Tolerância** (art. 58 e Súmula 366): só existe quando o dia tem escala. Se cada batida ficou a
  até 5 min do horário escalado, e a soma do dia não passou de 10 min, o trabalhado é o escalado.
  Passou disso, conta tudo. Sem escala não há tolerância nem atraso: conta só o total do dia.
- **Almoço curto**: menos de 1 h numa jornada de mais de 6 h, ou menos de 15 min numa de 4 a 6 h,
  com 15 min de tolerância nos dois limites (6:15 ainda pede 15 min). O tempo que faltou vai à
  folha como indenização com 50% (art. 71, §4), e a hora trabalhada fica inteira no saldo
  (TASK-379, 28/12/2026).
- **Menos de 11 h entre uma jornada e a seguinte**: o tempo que faltou vai à folha como hora extra
  com 60% (OJ 355), e a hora trabalhada também fica inteira no saldo.
- **Adicional noturno**: as horas entre 22h e 5h, com a hora reduzida de 52min30s (art. 73).
- **Falta** é um dia de trabalho sem nenhuma batida, sem abono e sem atestado. Vai à folha como
  falta, e o banco não muda nesse dia.
- **Domingo e feriado trabalhados** dependem do que o gerente ou o RH marcou na janela do dia da
  escala:
  - **Paga**: todas as horas do dia vão para a coluna de 110% (domingo) ou de dobro (feriado), e
    nada vai ao banco.
  - **Folga**: o dia conta como um dia normal, com carga e saldo, e o ponto espera a folga a mais
    na escala em até 15 dias. Se ela não vier, o ponto destaca.
  - Nos dois casos, o que passar da carga é pago com 110% ou em dobro, porque o banco é proibido
    nesses dias (cl. 24 H).
- **Diária avulsa de CLT com batida no dia**: o gerente ou o RH decide se as horas ficam com a
  diária (fora da apuração) ou se entram no ponto.
- **Abono e atestado**: o período abonado conta como trabalhado, até a carga do dia. No dia
  inteiro, a carga é zero e o dia não é falta. Abono ou atestado de dia inteiro num dia com batida
  completa conta até a carga, sem virar hora extra.

### Banco de horas

- Só tem banco quem tem a marcação **"Tem acordo de banco de horas"** (`tblcolaborador.bancohoras`)
  e não está impedido. A marcação começa desligada para todos, até o RH marcar.
- **Impedidos**:
  - o menor de 18 anos, pela data de nascimento;
  - a gestante, do início da gestação até 5 meses depois do parto (`tblgestacao`).
  - Se houver perda do bebê até a 23ª semana, é aborto: o impedimento vai até 2 semanas depois.
    Da 23ª semana em diante, a perda conta como parto.
- **Sem banco** (sem acordo, ou impedido): o saldo positivo do dia vai à folha do mês como hora
  extra com 60%, e o saldo negativo vai como atraso a descontar. Isso vale também para o dia
  escalado abaixo da carga, como um sábado curto (decidido em 11/12).
- **Com banco**: o saldo do dia entra no banco.
- **Saldo inicial** e **ajuste**: o RH lança, com motivo. O saldo inicial é recusado para quem não
  tem acordo de banco.
- **Fechar o banco** é por colaborador, quando o RH quiser (aqui se fecha mês sim, mês não), no
  último dia de um período com o ponto fechado ou no dia da rescisão:
  - a sobra positiva vai à folha com 60%, e o banco zera;
  - a negativa, o RH decide: desconta na folha ou passa para o banco seguinte.
  - O saldo passa de um período para o outro, por isso fechar e reabrir o ponto vão em ordem.
- O banco aberto há mais que os meses da convenção (hoje 6) ganha um aviso na tela.
- **Rescisão**: a sobra positiva é paga com 60% (cl. 24 G). A negativa não é descontada nem pede
  decisão (cl. 24 I). O relatório da rescisão recusa enquanto houver batida ímpar ou decisão
  pendente até o dia da saída.
- O que não vem do dia vai para `tblbancohoras`, pelo tipo: **I** saldo inicial, **A** ajuste do
  RH, **P** pago na folha, **D** descontado na folha, **S** passado para o banco seguinte, **T**
  trazido do banco anterior e **R** rescisão.

### DSR

A semana com falta ou atraso sem justificativa fica destacada, e o gerente ou o RH decide se
desconta o DSR (`tblpontodsr`).
- A semana do DSR pertence ao **período do domingo**, com os 7 dias.
- O atraso só pede a decisão acima de 2 h no dia.
- A decisão grava quantas faltas e atrasos a semana tinha. Se mudarem depois (DSR decidido no meio
  da semana), a semana volta a pedir a decisão.

### Relatório para o contador

É um PDF por filial (o empregador, `tblcolaborador.codfilial`), com o ponto do período fechado.
O empregador aparece com CPF ou CNPJ, conforme a pessoa. Cada linha é um
colaborador, identificado pelo código na contabilidade (`tblcolaborador.numerocontabilidade`) e pelo
nome. As colunas são:
- hora extra 60% e hora extra 110% (domingo);
- feriado em dobro;
- indenização do intervalo (50%);
- faltas (em dias) e atrasos (em horas, só de quem não tem banco);
- DSR descontados;
- adicional noturno;
- banco pago (60%) e banco descontado.

**Rescisão**: o RH tira o relatório só desse colaborador, do início do período até a data da
rescisão, já com a sobra do banco. O relatório do período não repete quem saiu.

### Espelho e ciente

- O espelho do período de cada colaborador traz o que o art. 84 pede:
  - o empregador, com nome e CPF ou CNPJ, conforme a pessoa;
  - o colaborador, com nome, CPF, data de admissão e cargo;
  - o período e o horário contratual, que é o escalado de cada dia. Num dia sem escala, vai o
    horário padrão do colaborador (`tblcolaboradorhorario`), só no documento: a apuração desse dia
    continua só pela carga;
  - as batidas do relógio e as tratadas (incluídas e desconsideradas, com o motivo);
  - a duração das jornadas, com a hora noturna reduzida.
  - Além disso, os totais do período e o saldo do banco.
- O colaborador vê o espelho do período corrente na **Minha escala**, a qualquer hora.
- Quando o ponto do período fecha, cada colaborador recebe o pedido de **ciente do espelho**, com a
  assinatura desenhada, igual ao ciente da escala (`tblpontociente`). Quem saiu antes do fechamento
  não recebe o pedido. Se o período for reaberto, o pedido que ninguém assinou cai; fechado de novo,
  sai outro pedido de ciente. O espelho em PDF traz a assinatura do último pedido, quando assinado.
- A foto do atestado se anexa a qualquer hora, mesmo com o período fechado. CID, médico e CRM só o
  RH vê.

### AEJ

É um arquivo por filial (o empregador) e por período, no leiaute 002 do gov.br, com o código da
filial no nome do arquivo. Sai do gravado no fechamento. Vai assinado num
`.p7s` com o certificado A1 da **filial empregadora**, o mesmo da NF-e. Isso foi decidido pelo Fábio
em 11/12, sabendo que o art. 86, parágrafo único, II, fala na assinatura do desenvolvedor.
Os registros são:
- 01, o cabeçalho;
- 02, os relógios, com o número de fabricação do REP-C. Toda importação lê esse número da página
  de Configurações do relógio e grava em `tblrelogioponto`. Número diferente do gravado é outro
  aparelho: o relógio antigo fica inativo e a importação cria um novo, com o mesmo nome, unidade,
  endereço e senha, lido desde o NSR 1. O número de fabricação é único entre os relógios ativos, e
  trocar o endereço do relógio pede a senha de novo;
- 03, os colaboradores, com CPF e nome;
- 04, os horários contratuais, que são os escalados; num dia sem escala, o horário padrão. O
  registro tem sempre o segundo par, vazio quando o horário é de um trecho só;
- 05, as batidas: "O" do relógio, "I" incluída e "D" desconsiderada, com o motivo (sem motivo
  gravado, "Batida incluída" ou "Batida desconsiderada");
- 07, DSR, falta, banco de horas e folga compensatória de feriado;
- 08, o programa: MGspa, versão, e o CNPJ e o e-mail da FDF, a desenvolvedora
  (suporte@mgpapelaria.com.br, em `api/database/fdf_email_suporte.sql`). O documento do empregador e
  o da desenvolvedora podem ser alfanuméricos;
- 99, a contagem dos registros.

### Tabelas (`api/database/ponto.sql`)

| Tabela / coluna | Para quê |
|---|---|
| `tblbatida.origem`, `codcolaborador`, `motivo`, `desconsiderada`, `tratamento`, `codusuariotratamento` | origem O do relógio, I incluída à mão, P do REP-P; a incluída e a do REP-P ligadas ao colaborador, sem depender do PIS; desconsiderada: nula = o ponto decide (batida repetida), verdadeiro/falso = o RH decidiu. `codrelogioponto`, `nsr` e `pis` passam a aceitar nulo, para a incluída |
| `tblrelogioponto.numerofabricacao` | número de fabricação do REP-C, para o AEJ; único entre os relógios ativos |
| `tblperiodo.pontofechado`, `codusuariopontofechamento` | o ponto do período do RH fechado e quem fechou, separado do status da meta; o período não se sobrepõe a outro (`api/database/periodo_sem_sobreposicao.sql`) |
| `tblconvencao` | a convenção coletiva com vigência: percentuais, prazo da folga, meses do banco e nome no relatório |
| `tblcolaborador.bancohoras` | tem acordo de banco de horas |
| `tblgestacao` | gestações da colaboradora: início, previsão do parto, parto, perda e semanas na perda |
| `tblatestado` | atestado e os outros abonos. Tipo: atestado médico, amamentação, consulta de filho, vestibular ou outro abono. Período em dias inteiros ou em horas. Do documento: emissão, médico, CRM e CID, se tiver. A foto ou o PDF vão no disco `atestado`, um arquivo por atestado. Abono sem documento leva o motivo |
| `tblescaladia.compensacao` | domingo ou feriado trabalhado: P paga, F folga |
| `tblescaladia.codescaladiacompensada` | na folga a mais, o domingo ou feriado que ela compensa |
| `tbldiaria.ponto` | diária de CLT com batida: D horas na diária, P horas no ponto |
| `tblpontodia` | a apuração gravada no fechamento, por colaborador e dia, com o `codperiodo` e o percentual da convenção que valeu |
| `tblpontodsr` | a decisão do DSR, por colaborador e semana, com as faltas e os atrasos que a semana tinha |
| `tblbancohoras` | os lançamentos do banco que não vêm do dia, pelo tipo: I, A, P, D, S, T e R |
| `tblpontociente` | o ciente do espelho do período (`codperiodo`), com a assinatura |

A `tblpontomes` saiu: o período é o do RH.

### Telas (pessoas)

Escala e ponto são telas únicas (TASK-316), com uma entrada só no menu, **Escala e ponto**. O mês da
escala é o período do RH. Os cientes continuam dois: o da escala da semana e o do espelho do período.

- **O mês**, `/escala/:codunidade/:codperiodo`, é a escala do mês de antes no período do RH:
  - no cabeçalho, as setas de período, os espelhos da unidade e, para o RH, o relatório do
    contador, o AEJ e o fechar (ou reabrir) o ponto do período;
  - as abas das unidades, os cards da escala (rascunho, ciente pendente, folgas a compensar,
    diárias) e os do ponto somados na unidade (falta decidir, banco, hora extra, faltas);
  - na tabela, embaixo das folgas de cada semana, o que o ponto achou (falta, DSR descontado, o que
    falta decidir, atestado), e as colunas Banco, Extra e Faltas. O nome abre o colaborador.
- **O dia**, `/escala/:codunidade/:ano/:mes/:dia/dia`, é a escala do dia com a tabela do Ponto
  Diário: uma régua por pessoa (a escala no fundo, as batidas por cima), Trab., Saldo, Extra e
  Atraso com os totais no cabeçalho, os filtros (batida ímpar, sem batida, fora da carga, falta
  decidir) e a digitação rápida de batidas do RH, que entram como incluídas com o motivo.
- **O colaborador**, `/escala/colaborador/:codcolaborador/:codperiodo`, é a mesma tela para o RH e
  para o colaborador (a **Minha escala**, `/minha-escala`); os botões do RH só aparecem para o RH:
  - os cards da escala (próxima folga, folgas no período, ciente) e os do ponto até ontem
    (trabalhadas, banco, hora extra, faltas);
  - o banco de horas em extrato, com o ajuste e o fechamento do banco, ao lado dos cientes;
  - as semanas em cards, um dia por linha com a régua do dia, as trabalhadas e o saldo;
  - o espelho em PDF.
- **A janela do dia** (tocar no dia, nas três telas) é a janela do dia da escala com o ponto em
  cima: a régua, as contas do dia, as batidas uma por linha com a origem (o RH inclui, exclui e
  desconsidera) e as decisões embaixo (atestado ou abono, DSR, batida ímpar, diária, Paga ou Folga).
  O colaborador vê a mesma janela sem os botões.
- **Convenção Coletiva** (só o RH), `/ponto/convencao`: o cadastro com vigência.
- **Tela da pessoa**, no colaborador, só para o RH: a marcação "Tem acordo de banco de horas", o
  card Atestados (com a foto), o card Gestações e o saldo do banco, que leva à tela do colaborador.
- **Afastamentos**: o atestado sai do afastamento e vai para `tblatestado`. A escala lê os
  atestados e mostra os dias em roxo.

## Fora deste plano, para depois

- Selfie no ciente: feita na TASK-320 (Confirmar com selfie as operações delicadas), ver Publicação
  e ciente.
