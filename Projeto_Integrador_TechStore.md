---
capa: sim
uc: Integração de Sistemas
title: "Integração de sistemas empresariais através de uma arquitetura híbrida baseada em APIs e eventos: aplicação ao ecossistema TechStore."
author: Diogo Carlos
numero: al2026139279
date: 9 de dezembro de 2026
---



# 1. Contextualização e definição do problema

O presente Projeto Integrador dá continuidade ao estudo do ecossistema empresarial TechStore desenvolvido nos três primeiros Sprints da unidade curricular de Integração de Sistemas. Este ecossistema compreende aplicações heterogéneas que desempenham funções distintas, mas interdependentes, exigindo a partilha de informação e a coordenação dos processos empresariais.

O projeto incide sobre três sistemas: gestão de encomendas, responsável pelo registo e acompanhamento dos pedidos; gestão de armazém, responsável pela verificação e reserva de stock; e faturação, responsável pela emissão de faturas associadas a encomendas confirmadas. No diagrama do Sprint 1, a gestão de encomendas corresponde à Plataforma Web (registo inicial do pedido) em articulação com o ERP (processamento); o armazém, ao sistema de gestão de armazém; e a faturação, à aplicação de faturação. Para efeitos do projeto, estes papéis são agrupados num serviço de encomendas, num serviço de armazém e num serviço de faturação.

No diagnóstico anterior foram identificados dois problemas relevantes: a inconsistência da informação de stock (PC1) e a emissão de faturas antes da confirmação do armazém (PC3). O segundo constitui o foco do projeto, considerando-se o primeiro na medida em que condiciona a reserva dos produtos. A ausência de uma coordenação adequada pode permitir a faturação de encomendas cuja disponibilidade ainda não foi confirmada, originando cancelamentos, correções manuais e divergências entre sistemas.

Na situação atual, as encomendas são exportadas da Plataforma Web para ficheiros CSV e importadas no ERP, com periodicidade desconhecida, e algumas atualizações são manuais. O caso não evidencia uma comunicação direta entre o armazém e a faturação; assume-se, por isso, que a faturação não dispõe de um sinal fiável de confirmação. A integração por ficheiros introduz atrasos e não permite impor a sequência do processo. A solução SOA proposta no Sprint 3 (ADR-001) trata a consulta de disponibilidade de stock, mas deixou em aberto a reserva e a ordem entre reserva e faturação, que este projeto retoma.

Neste projeto, a «confirmação do armazém» é entendida como a reserva efetiva de stock (evento StockReserved), por ser o primeiro sinal verificável de que a encomenda pode ser satisfeita. A confirmação operacional posterior (separação e expedição) fica fora do âmbito.

As limitações identificadas dizem respeito à sequência das operações, às dependências entre aplicações e à recuperação de processos incompletos. A integração empresarial deve, portanto, garantir não apenas a transferência de dados, mas também o cumprimento das regras do processo de negócio (Hohpe & Woolf, 2003).

Pretende-se estudar uma abordagem que preserve a autonomia dos sistemas e assegure que a faturação apenas ocorre após a confirmação efetiva da reserva. A sua relevância resulta da possibilidade de reduzir erros operacionais e melhorar a capacidade de recuperação perante falhas, sem pressupor antecipadamente a superioridade de uma arquitetura específica.

# 2. Estado da arte

## 2.1. Integração empresarial e orientação a serviços

A integração de aplicações empresariais (Enterprise Application Integration — EAI) permite articular sistemas independentes através de mecanismos de comunicação. Hohpe e Woolf (2003) distinguem quatro estilos de integração: transferência de ficheiros, bases de dados partilhadas, invocação remota e comunicação por mensagens. A transferência de ficheiros é tecnologicamente simples, mas pode introduzir atrasos. A base de dados partilhada facilita o acesso comum à informação, embora aumente a dependência dos sistemas relativamente ao esquema de dados. A invocação remota permite interação direta, enquanto a comunicação por mensagens oferece maior flexibilidade temporal, à custa de complexidade operacional.

A arquitetura orientada a serviços (SOA) promove a disponibilização de funcionalidades mediante interfaces e contratos definidos. Papazoglou et al. (2007) associam a composição de serviços fracamente acoplados à construção de processos empresariais flexíveis que atravessam plataformas e organizações. Contudo, a separação de responsabilidades não elimina as dependências semânticas nem os desafios da evolução dos contratos.

No caso da TechStore, cada aplicação poderá disponibilizar operações de negócio através de serviços independentes, sem exposição direta dos seus modelos internos de persistência.

## 2.2. Comunicação síncrona e assíncrona

Na comunicação síncrona, um consumidor aguarda pela resposta do serviço invocado. Uma API REST pode permitir a consulta imediata do estado de uma encomenda e, através de chamadas sequenciais, assegurar que uma reserva foi confirmada antes da faturação. No entanto, a indisponibilidade de um serviço pode interromper a execução do processo e requerer mecanismos adicionais de recuperação.

Na comunicação assíncrona, o produtor pode prosseguir sem aguardar pela conclusão do processamento. As mensagens persistentes permitem, quando corretamente configuradas, que os consumidores retomem operações após indisponibilidades temporárias. Em contrapartida, o tratamento de duplicados, os atrasos e a gestão do estado distribuído tornam-se preocupações explícitas.

Lercher et al. (2024), através de 17 entrevistas em 11 empresas, identificam REST e a comunicação orientada a eventos como técnicas frequentes em arquiteturas de microsserviços. O estudo destaca também os desafios da evolução dos contratos e da gestão das dependências. A comunicação assíncrona revela-se particularmente pertinente quando não se exige uma resposta imediata e a consistência eventual é aceitável.

Esta análise retoma conclusões dos Sprints anteriores: a comparação entre SOAP/WSDL e REST/OpenAPI (Tópico 3) favoreceu REST/OpenAPI para operações simples de consulta, e o estudo de CORBA e EDI (Tópico 2) conduziu a uma recomendação de arquitetura híbrida, combinando APIs e mensageria. O projeto aplica essa recomendação a um processo concreto da TechStore.

## 2.3. Arquiteturas orientadas a eventos

Numa arquitetura orientada a eventos (Event-Driven Architecture — EDA), os componentes reagem a acontecimentos relevantes do processo. Eugster et al. (2003) caracterizam o paradigma Publish/Subscribe através do desacoplamento entre produtores e consumidores nas dimensões espacial, temporal e de sincronização.

Um intermediário de mensagens (Message Broker) permite distribuir eventos segundo os interesses dos consumidores. Na TechStore, a confirmação da reserva poderá desencadear a faturação sem que o armazém necessite de invocar diretamente o serviço responsável pela emissão da fatura.

Todavia, o desacoplamento técnico não elimina a dependência lógica: a faturação continua subordinada à reserva. A solução necessita de contratos de eventos, identificadores de correlação, controlo da ordem lógica das operações e mecanismos de recuperação. A arquitetura, por si só, não garante consistência.

## 2.4. Consistência e tolerância a falhas

A coordenação entre serviços com persistência independente dificulta a utilização de uma única transação global. Helland (2007) discute os compromissos de desempenho e disponibilidade associados às transações distribuídas de larga escala. Garcia-Molina e Salem (1987) propõem o conceito de Saga, no qual uma sequência de transações pode recorrer a operações compensatórias perante execução incompleta.

Aplicado à TechStore, este princípio permite considerar a libertação de uma reserva quando a faturação falha definitivamente e se confirma que nenhuma fatura foi emitida. Uma falha ambígua, como a perda de uma resposta, não deve desencadear automaticamente essa compensação.

A idempotência permite evitar efeitos repetidos quando uma mensagem é novamente entregue. Os brokers que garantem entrega pelo menos uma vez, como o RabbitMQ com confirmações e *acknowledgements*, podem reentregar mensagens, pelo que a documentação recomenda que os consumidores sejam concebidos para serem idempotentes (Broadcom, n.d.). O padrão Transactional Outbox permite registar a alteração dos dados e a intenção de publicar uma mensagem na mesma transação local, evitando a escrita separada na base de dados e no broker (Richardson, n.d.). A repetição controlada de operações (Retry), a identificação de mensagens problemáticas e a correlação de eventos complementam estes mecanismos (Hohpe & Woolf, 2003). A implementação deverá reconhecer que a entrega repetida de mensagens não implica necessariamente a repetição dos efeitos de negócio.

\newpage
## 2.5. Análise comparativa e síntese crítica

| Dimensão | Integração síncrona | Integração orientada a eventos |
|---|---|---|
| Comunicação | Pedido e resposta | Publicação e consumo |
| Acoplamento temporal | Maior | Menor |
| Resposta imediata | Disponível | Não necessariamente |
| Consistência | Coordenação durante a chamada | Convergência assíncrona |
| Recuperação | Repetição e reconciliação explícitas | Persistência e reentrega configuradas |
| Complexidade | Menor no caso simples | Maior gestão de eventos |
| Observabilidade | Seguimento de chamadas | Correlação entre mensagens |

Table: Análise comparativa síncrona / orientada a eventos

A comunicação síncrona constitui uma alternativa válida quando o processo exige uma resposta imediata. Contudo, a coordenação das etapas de uma encomenda pode beneficiar de comunicação assíncrona, por não exigir que todos os sistemas estejam disponíveis simultaneamente. A contrapartida reside na necessidade de lidar com estados intermédios, duplicação, falhas e evolução de contratos.

Propõe-se, assim, investigar uma arquitetura híbrida: serviços com interfaces síncronas para submissão e consulta de encomendas, complementados por comunicação orientada a eventos na coordenação do processo. Esta revisão narrativa identifica uma oportunidade de avaliação aplicada à TechStore, comparando a adequação das duas configurações em condições equivalentes.

# 3. Questão orientadora e objetivos

**Questão orientadora:** Em que medida uma integração híbrida (interfaces síncronas e comunicação orientada a eventos), face a uma integração exclusivamente síncrona, melhora a consistência do processo encomenda–reserva–faturação e a tolerância a falhas no ecossistema TechStore?

**Objetivo geral:** Conceber, implementar e validar, através de uma prova de conceito, uma integração híbrida que coordene os sistemas de encomendas, armazém e faturação, comparando-a com uma referência síncrona quanto à consistência do processo, ao desacoplamento e à tolerância a falhas.

**Objetivos específicos:**

1. Analisar e comparar abordagens de integração relativamente ao acoplamento, interoperabilidade, consistência e tolerância a falhas.
2. Conceber uma arquitetura baseada em serviços independentes e contratos de comunicação.
3. Implementar uma prova de conceito para coordenar encomendas, reservas e faturação.
4. Validar a solução através de cenários normais e de falha, avaliando a prevenção de operações duplicadas e a recuperação, e comparar os resultados com a referência síncrona.

O âmbito compreende a integração dos três serviços, a reserva de stock, a emissão simulada de faturas e os mecanismos de recuperação. Excluem-se pagamentos reais, gestão de clientes, fornecedores, transportes e faturação fiscal certificada.

# 4. Proposta preliminar de solução

## 4.1. Arquitetura e componentes

A solução proposta combina princípios SOA com comunicação orientada a eventos. O serviço de encomendas disponibiliza uma API para submissão e consulta de pedidos. O armazém mantém a informação de stock e executa reservas. O serviço de faturação emite faturas simuladas exclusivamente após confirmação da reserva. Cada serviço é responsável pelos seus próprios dados.

![[TechStore_Arquitetura.png|Arquitetura conceptual preliminar da TechStore. Fonte: elaboração própria]]

O intermediário de mensagens encaminha os eventos entre os serviços. A monitorização permite correlacionar as operações relativas a cada encomenda. A arquitetura é preliminar e poderá evoluir após a experimentação.

## 4.2. Fluxo de integração e contratos

Após registar uma encomenda pendente, o serviço de encomendas publica OrderCreated. O armazém verifica e reserva os produtos de forma atómica, publicando StockReserved ou StockRejected. A faturação apenas reage à confirmação da reserva; quando concluída, publica InvoiceIssued, permitindo atualizar o estado da encomenda.

| Evento | Produtor | Consumidor |
|---|---|---|
| OrderCreated | Encomendas | Armazém |
| StockReserved | Armazém | Encomendas, faturação |
| StockRejected | Armazém | Encomendas |
| InvoiceIssued | Faturação | Encomendas |
| InvoiceFailed | Faturação | Encomendas |
| StockReleased | Armazém | Encomendas |

Table: Fluxo de integração e contratos

Perante uma falha definitiva, entendida como o esgotamento das tentativas de reentrega com ausência de fatura confirmada, o serviço de encomendas poderá emitir um comando ReleaseStock para o armazém, que publica StockReleased após executar a compensação. Em caso de StockRejected, a encomenda passa ao estado «rejeitada», sem faturação.

O fluxo é predominantemente coreografado, pois a faturação reage a StockReserved sem ser invocada pelo armazém. A orquestração limita-se ao serviço de encomendas, que atualiza o estado da encomenda e decide a compensação. Eventos e comandos terão identificadores únicos, versão de contrato, identificador de correlação e dados específicos. O tratamento dos estados deverá tolerar mensagens fora de ordem e impedir operações duplicadas.

## 4.3. Tecnologias e mecanismos

| Componente     | Tecnologia preliminar                      |
| -------------- | ------------------------------------------ |
| Serviços e API | Laravel / REST                             |
| Middleware     | RabbitMQ                                   |
| Persistência   | PostgreSQL, com dados isolados por serviço |
| Contratos      | OpenAPI, AsyncAPI e JSON Schema            |
| Ambiente       | Docker Compose                             |

Table: Tecnologias

A solução privilegiará o Message Broker, Publish/Subscribe, Idempotent Receiver e Correlation Identifier (Hohpe & Woolf, 2003). Prevê-se ainda a utilização de Transactional Outbox (Richardson, n.d.) e Retry para recuperação de falhas de publicação e processamento. O RabbitMQ disponibiliza confirmações de publicação e *acknowledgements* de consumo (Broadcom, n.d.), e os contratos dos eventos serão descritos segundo a especificação AsyncAPI (AsyncAPI Initiative, 2026). O encaminhamento de mensagens problemáticas e a compensação de reservas serão avaliados segundo a exequibilidade do protótipo. A seleção tecnológica permanece preliminar, subordinada aos requisitos e não à popularidade das ferramentas.

# 5. Metodologia e planeamento

## 5.1. Estratégia experimental

O projeto seguirá uma metodologia de investigação aplicada, com desenvolvimento incremental de uma prova de conceito. Serão comparadas duas configurações: uma integração síncrona baseada em chamadas REST sequenciais, coordenadas pelo serviço de encomendas, e uma integração híbrida baseada em eventos. Ambas utilizarão a mesma lógica de negócio, dados iniciais e regras de reserva e faturação. A referência síncrona será mínima, destinada a servir de termo de comparação, para concentrar o esforço na configuração híbrida.

A comparação utilizará condições equivalentes de execução, incluindo falhas temporárias, pedidos concorrentes e repetição de operações. Os testes específicos do broker serão aplicados apenas à configuração assíncrona. Serão registados os resultados de cada execução através de identificadores de encomenda e marcas temporais.

## 5.2. Cenários e critérios de validação

| Cenário | Resultado esperado |
|---|---|
| Stock suficiente | Uma reserva e uma fatura |
| Stock insuficiente | Rejeição sem faturação |
| Armazém indisponível | Recuperação após reposição |
| Faturação indisponível | Recuperação sem duplicados |
| Mensagens ou pedidos repetidos | Nenhum efeito duplicado |
| Falha definitiva sem emissão | Libertação da reserva |
| Contrato inválido | Rejeição ou isolamento |
| Encomendas concorrentes | Reservas dentro do stock |
| Broker indisponível (EDA) | Recuperação de eventos pendentes |

Table: Cenários e critérios de validação

Hipótese de trabalho: em condições normais, ambas as configurações poderão evitar a faturação prematura; esperam-se diferenças nos cenários de falha, em que a configuração híbrida deverá recuperar sem intervenção manual nem duplicados, enquanto a síncrona exigirá repetição e reconciliação explícitas pelo serviço de encomendas.

Os critérios de sucesso incluem zero ocorrências de faturação prematura, duplicação de faturas e reservas superiores ao stock observado nos testes; conclusão correta de todos os pedidos válidos nos cenários normais; e recuperação após falhas temporárias. Serão ainda medidos o tempo total de processamento, desde a submissão até ao estado terminal, e o tempo de recuperação após reposição dos serviços. As execuções serão repetidas em condições controladas e os tempos apresentados através da mediana e da dispersão. A análise qualitativa considerará a complexidade de implementação, as dependências e a rastreabilidade.

## 5.3. Resultados esperados e planeamento

Espera-se demonstrar a viabilidade da integração proposta e identificar os compromissos entre desacoplamento, fiabilidade e complexidade. Os critérios anteriores constituem metas experimentais, não resultados já obtidos.

| Período | Atividades e entregáveis |
|---|---|
| Até 17 dez | Entrega da Atividade I: problema, estado da arte, objetivos e proposta preliminar |
| 18 dez – 10 jan (Sprint 4) | Conceção detalhada, contratos (OpenAPI, AsyncAPI, JSON Schema), serviços base e referência síncrona mínima |
| 11 – 17 jan (Sprint 5) | Integração assíncrona (broker, idempotência, Outbox) e análise de interoperabilidade e segurança |
| 18 – 24 jan | Mecanismos de recuperação e protótipo integrado para verificação (24 jan) |
| 25 jan – 3 fev | Testes, recolha de resultados, análise crítica, relatório final e demonstração (3 fev) |

Table: Planeamento

O planeamento segue os marcos da unidade curricular e é indicativo. A concretização dos mecanismos complementares (dead-letter e compensação) dependerá dos recursos e do tempo disponível.

\newpage

# Referências bibliográficas

AsyncAPI Initiative. (2026). *AsyncAPI specification* (Version 3.1.0). https://www.asyncapi.com/docs/reference/specification/v3.1.0

Broadcom. (n.d.). *Reliability guide*. RabbitMQ. Obtido em 9 de dezembro de 2026, de https://www.rabbitmq.com/docs/reliability

Eugster, P. T., Felber, P. A., Guerraoui, R., & Kermarrec, A.-M. (2003). The many faces of publish/subscribe. *ACM Computing Surveys, 35*(2), 114–131. https://doi.org/10.1145/857076.857078

Garcia-Molina, H., & Salem, K. (1987). Sagas. *ACM SIGMOD Record, 16*(3), 249–259. https://doi.org/10.1145/38714.38742

Helland, P. (2007). Life beyond distributed transactions: An apostate’s opinion. In *Proceedings of the 3rd Biennial Conference on Innovative Data Systems Research* (pp. 132–141). https://ics.uci.edu/~cs223/papers/cidr07p15.pdf

Hohpe, G., & Woolf, B. (2003). *Enterprise integration patterns: Designing, building, and deploying messaging solutions*. Addison-Wesley Professional.

Lercher, A., Glock, J., Macho, C., & Pinzger, M. (2024). Microservice API evolution in practice: A study on strategies and challenges. *Journal of Systems and Software, 215*, Article 112110. https://doi.org/10.1016/j.jss.2024.112110

Papazoglou, M. P., Traverso, P., Dustdar, S., & Leymann, F. (2007). Service-oriented computing: State of the art and research challenges. *Computer, 40*(11), 38–45. https://doi.org/10.1109/MC.2007.400

Richardson, C. (n.d.). *Pattern: Transactional outbox*. Microservices.io. Obtido em 9 de dezembro de 2026, de https://microservices.io/patterns/data/transactional-outbox

