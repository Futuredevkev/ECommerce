<?php

namespace Webkul\DataTransfer\Helpers\Importers\Product;

interface ExtraColumns
{
    /**
     * The names of the columns a package adds to the product import.
     */
    public function names(): array;

    /**
     * The error message of each of its columns that a row fills in wrong, keyed by column.
     */
    public function errors(array $row): array;

    /**
     * Save its columns for a batch of imported rows, keyed by product id.
     */
    public function save(array $rows): void;
}
