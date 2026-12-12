<?php

namespace App\Support;

/** Valida e normaliza as linhas de produtos recebidas pelas APIs de encomendas e armazém. */
final class OrderItems
{
    /** Confirma a estrutura comum e, opcionalmente, valida cada SKU contra o catálogo. */
    public static function isValid(mixed $items, ?callable $skuIsAllowed = null): bool
    {
        if (! is_array($items) || $items === [] || ! array_is_list($items)) {
            return false;
        }

        foreach ($items as $item) {
            if (! is_array($item)
                || ! is_string($item['sku'] ?? null)
                || $item['sku'] === ''
                || ! is_int($item['quantity'] ?? null)
                || $item['quantity'] < 1
                || ($skuIsAllowed !== null && ! $skuIsAllowed($item['sku']))) {
                return false;
            }
        }

        return true;
    }

    /** Retira propriedades extra para guardar apenas os campos definidos pelo contrato. */
    public static function normalize(array $items): array
    {
        return array_map(
            static fn (array $item): array => [
                'sku' => $item['sku'],
                'quantity' => $item['quantity'],
            ],
            $items,
        );
    }
}
