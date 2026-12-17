<?php

namespace App\Exceptions;

use RuntimeException;

class PriceChangedException extends RuntimeException
{
    /**
     * @param array<int, array<string, mixed>> $changes
     */
    public function __construct(
        public readonly array $changes,
        string $message = 'Harga beberapa produk telah diperbarui. Periksa ulang total belanja.'
    ) {
        parent::__construct($message);
    }
}
