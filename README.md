# TechStore — Laravel, Inertia, React e Tailwind CSS

Prova de conceito de integração para o processo encomenda → reserva de stock → faturação. O projeto disponibiliza três serviços Laravel, com dados isolados por serviço, PostgreSQL e RabbitMQ.

O painel web é uma aplicação React servida pelo Inertia.js. Os assets são compilados com Vite e Tailwind CSS durante o build Docker.

## Funcionalidades implementadas

### Serviços

- **Encomendas** — submissão e consulta de encomendas, total calculado a partir do catálogo, histórico de estados e coordenação do processo.
- **Armazém** — consulta de stock, reserva atómica, prevenção de stock negativo e libertação idempotente de reservas.
- **Faturação** — emissão simulada e idempotente de faturas, com controlos de demonstração para ativar ou desativar uma falha de emissão.
- Cada serviço usa uma base de dados PostgreSQL própria. A variável `SERVICE` seleciona as rotas, migrações e base de dados do contentor.

### Integração

- **Modo híbrido** (`MODE=hybrid`) — a API aceita a encomenda e devolve `202`; os serviços coordenam o processo através dos eventos `OrderCreated`, `StockReserved`, `StockRejected`, `InvoiceIssued` e eventos de compensação.
- **Modo síncrono** (`MODE=sync`) — o serviço de encomendas chama o armazém e a faturação por REST, sequencialmente, e o reconciliador retoma encomendas interrompidas.
- O serviço de faturação só aceita novas emissões REST com o bearer token interno. O serviço de encomendas envia esse token no fluxo síncrono. Repetições de faturas já existentes mantêm-se idempotentes.

### Fiabilidade

- Transactional Outbox com relay, mensagens persistentes e publisher confirms.
- Validação de envelopes e contratos das mensagens, identificadores de correlação e deduplicação por `messageId`.
- `POST /orders` aceita o cabeçalho `Idempotency-Key`: repetir o pedido com a mesma chave devolve a encomenda original; a mesma chave com outro conteúdo devolve `422`. Sem cabeçalho, cada pedido cria uma encomenda.
- Repetição de mensagens com falha e recuperação de publicações pendentes. Mensagens inválidas vão para a dead-letter. Com tentativas esgotadas, a reserva é rejeitada ou a faturação declarada falhada (com compensação); as restantes mensagens continuam a ser reentregues.
- A política de emissão (3 tentativas, 100 ms) é igual nos modos híbrido e síncrono (`config/techstore.php`).
- Reserva e faturação idempotentes; compensação liberta a reserva após falha definitiva de faturação.
- Verificação de saúde dos serviços e do broker através de `/health`.

### Painel web

O painel na porta 3001 permite:

- submeter encomendas e criar dez encomendas em simultâneo;
- acompanhar estados e histórico, stock e faturas;
- simular falhas de emissão e repor os dados de demonstração.

A página está em `resources/js/Pages/Dashboard.jsx`; as rotas web usam Inertia.js e os endpoints REST dos três serviços permanecem disponíveis nas portas 3001–3003.

## Estrutura

- `app/Services/` — regras de encomendas, armazém e faturação.
- `app/Support/` — contratos, RabbitMQ, chamadas REST, outbox e utilitários.
- `app/Console/Commands/` — consumidor RabbitMQ, relay do outbox e reconciliador síncrono.
- `routes/services/` — rotas REST de cada serviço.
- `resources/js/` — aplicação React e páginas Inertia.
- `resources/css/app.css` e `vite.config.js` — Tailwind CSS e build Vite.
- `database/migrations/` — estrutura de dados isolada por serviço.
- `public/router.php` — rotas Laravel e entrega dos assets estáticos compilados.

## Executar com Docker

```bash
docker compose up -d --build
```

O modo híbrido é o padrão. Para iniciar a referência síncrona:

```bash
$env:MODE='sync'; docker compose up -d --build
```

O build instala as dependências fixadas em `composer.lock` e `package-lock.json`, compila React/Tailwind com Vite e cria as imagens dos três serviços.

| Serviço | Endereço |
|---|---|
| Painel e API de encomendas | `http://localhost:3001` |
| API do armazém | `http://localhost:3002` |
| API de faturação | `http://localhost:3003` |
| RabbitMQ Management | `http://localhost:15672` (`guest` / `guest`) |

Define `INTERNAL_API_TOKEN` no ambiente ou no ficheiro `.env` para substituir o token local de desenvolvimento usado pelo Compose.

Para parar os serviços:

```bash
docker compose down
```
