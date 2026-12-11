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
| 6 | Ponto completo para desligar o Secullum | depois da fase 4 |

## Regras da folga

- **Domingo é folga fixa de todos.** A semana vai de segunda a domingo e conta no mês do
  **sábado** (a semana de 30/11 a 06/12 é de dezembro).
- **A unidade de negócio diz se abre no sábado** (`tblunidadenegocio.abresabado`). Quem é de
  unidade fechada folga sábado e domingo. **Abertura especial** por unidade e data
  (`tblescalaabertura`): domingo de dezembro, sábado da volta às aulas. Domingo trabalhado é
  caso a caso, como o feriado.
- **Rodízio por grupo dentro do setor** (`tblescalagrupo`): por exemplo, os dois Caixa Júnior
  nunca folgam no mesmo sábado. O grupo tem os dias de folga (ex.: sábado, quarta e quinta) e a
  fila. Quem não está em grupo fica fora do rodízio e tem a folga posta à mão.
- **A folga gira na ordem dos dias do grupo**, numa fila que continua a ordem da última semana,
  inclusive as trocas: cada um folga, na semana seguinte, no dia que vem depois do dia em que
  folgou. Mais gente que dias = dia com dois. Quem entra, ou volta de férias ou afastamento, vai
  para o dia com menos gente (o fim da fila).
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
  segunda a sexta e um para sábado, com N trechos no dia (a mãe que amamenta tem mais dois
  intervalos). Na montagem, o padrão é copiado para cada dia; gerente ou RH troca horário, setor e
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
IA, sem resolvedor, sem mínimo de cobertura. Na semana, refaz a semana em rascunho (pede
confirmação se já tem algo); no mês, monta as semanas do mês que ainda não têm escala. Semana
publicada não se remonta.

**Ponto de partida**: o gerente monta a primeira semana à mão, olhando a planilha; ela dá a ordem
da fila.

## Publicação e ciente

- Rascunho → botão **Publicar** (na semana; no mês, publica as semanas em rascunho).
- Colaborador **só vê semana publicada**; a de rascunho aparece como "Ainda não publicada".
- Publicar pede o ciente de todos da semana. **Alterar semana publicada** grava a alteração
  (antes, depois, motivo, quem e quando) e pede ciente **só de quem mudou**.
- Alteração com **menos de 10 dias** de antecedência fica destacada (a convenção pede 10).
- **Ciente fase 1 = assinatura desenhada** na tela, gravada com data, hora, aparelho e IP. Fase
  futura (TASK-310, Selfie no ciente da escala): selfie com validação própria (foto de referência
  do RH, consentimento LGPD, biblioteca aberta, prova de vida simples).
- Pendentes: aviso no Meu Painel, lista de pendentes na escala e assinatura no celular do gerente
  (o gerente abre o ciente do colaborador e ele assina ali). Notificação no celular (web push):
  descartada em 10/12.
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
sem abas**: abre no mês; tocar na semana abre a semana; tocar no dia abre a régua do dia; tocar
na pessoa abre a janela do dia dela. A seta de voltar na barra azul sobe um degrau; as setinhas
do título vão para o anterior e o seguinte. Cada célula mostra uma coisa só, com ⚠ só no que
foge da regra.

- **Mês** (`/escala/:mes`): semanas × colaborador, agrupado por setor com quantos folgam por
  semana; colunas Folgas (8 de 8) e Ciente. Cards: rascunho, ciente pendente, folgas a
  compensar, diárias no mês.
- **Semana** (`/escala/semana/:inicio`): dias × pessoa, como a planilha do RH. Folga em verde,
  afastamento em roxo, "no Centro" quando realocado, grupo Diárias, linhas Folgam e Trabalham,
  colunas Horas e Ciente.
- **Dia** (`/escala/dia/:data`): régua da primeira entrada à última saída do dia com os trechos
  de cada um e a contagem de quem está na loja em cada hora (no meio da hora); listas de quem
  folga, quem está em outra unidade e quem está afastado. Cards: trabalham, folgam, diárias,
  afastados.
- **Janela do dia**: horário do dia (e o padrão), ⚠ por antecedência, quem alterou e o motivo,
  ciente; alterar o dia, trocar a folga, Tirou/Não tirou.
- **Rodízio**: botão redondo ao lado do nome, no mês e na semana. Janela com os dias de folga do
  grupo, a fila da próxima semana, "Como girou" (últimas semanas) e as trocas autorizadas;
  botões Fechar e "Alterar o grupo".
- **Minha escala** (`/minha-escala`, no menu junto do Meu Painel): aviso com "Conferir e assinar",
  cards (próxima folga, folgas no mês, cientes), uma lista por semana com o selo "mudou", a
  semana não publicada, e "Meus cientes".

## Modelo de dados (`api/database/escala.sql`)

| Tabela / coluna | Para quê |
|---|---|
| `tblunidadenegocio.abresabado` | a unidade abre no sábado |
| `tblescalaabertura` | abertura especial da unidade numa data |
| `tblcolaboradorcargo.cargasemanal` | carga semanal em horas, com o histórico do cargo |
| `tblcolaborador.valordiaria` | valor padrão da diária do colaborador |
| `tblcolaboradorhorario` | trechos do horário padrão (segunda a sexta / sábado) |
| `tblafastamento` | afastamentos fora as férias |
| `tblescalagrupo` | grupo de rodízio do setor e os dias de folga |
| `tblescalagrupocolaborador` | quem está no grupo (um grupo por colaborador) |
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
(segunda a sexta e sábado, em trechos) e seção **Afastamentos**. No cargo do colaborador, a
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

## Fora deste plano, para depois

- Fase 6: ponto completo (tratar e ordenar batidas, batida manual "incluída" com motivo,
  tolerância 5/10 min do art. 58, extras da convenção, intervalo, DSR, abono, banco de horas,
  espelho, AEJ, atestado técnico da Portaria 671, totais para a folha). Roda um ou dois meses em
  paralelo com o controle manual do RH antes de desligar o Secullum. Planejamento na TASK-311
  (Planejar o ponto para desligar o Secullum): o que o contador recebe hoje e as regras da convenção.
- Selfie com validação própria no ciente: TASK-310 (Selfie no ciente da escala).
