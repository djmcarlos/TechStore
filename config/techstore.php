<?php

return [
    // encomendas | armazem | faturacao — escolhe rotas, comandos e base de dados do processo
    'service' => env('SERVICE', 'encomendas'),
    // hybrid = API + eventos (RabbitMQ); sync = chamadas REST sequenciais com reconciliação
    'mode' => env('MODE', 'hybrid') === 'sync' ? 'sync' : 'hybrid',
    'amqp_url' => env('AMQP_URL', 'amqp://guest:guest@localhost:5672'),
    'armazem_url' => env('ARMAZEM_URL', 'http://localhost:3002'),
    'faturacao_url' => env('FATURACAO_URL', 'http://localhost:3003'),
    'internal_token' => env('INTERNAL_API_TOKEN', 'techstore-internal-dev-only'),
    // política de emissão de faturas, igual nos dois modos para a comparação ser justa
    'invoice_attempts' => 3,
    'invoice_retry_ms' => 100,
    'catalog' => [
        ['sku' => 'NB-14', 'nome' => 'Portátil 14"', 'preco' => 899.9, 'stock' => 50],
        ['sku' => 'MN-27', 'nome' => 'Monitor 27"', 'preco' => 249.0, 'stock' => 30],
        ['sku' => 'KB-02', 'nome' => 'Teclado mecânico', 'preco' => 79.9, 'stock' => 100],
        ['sku' => 'HD-01', 'nome' => 'SSD 1 TB', 'preco' => 89.5, 'stock' => 80],
        ['sku' => 'MS-01', 'nome' => 'Rato sem fios', 'preco' => 19.9, 'stock' => 200],
    ],
];
