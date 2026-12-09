<?php

namespace App\Observers;

use App\Models\Sale;

class SaleObserver
{
    /**
     * Перед сохранением проверяем изменение статуса.
     */
    public function saving(Sale $sale): void
    {
        if (
            $sale->exists &&
            $sale->isDirty('status') &&
            $sale->getOriginal('status') === 'planned' &&
            $sale->status !== 'planned'
        ) {
            $sale->planned_delivery_date = null;
        }
    }
}
