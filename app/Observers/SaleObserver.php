<?php

namespace App\Observers;

use App\Models\Sale;

class SaleObserver
{
    /**
     * Синхронизация статуса и планируемой даты доставки.
     */
    public function saving(Sale $sale): void
    {
        // Если указали или изменили планируемую дату доставки,
        // автоматически переводим сделку в planned.
        if (
            $sale->isDirty('planned_delivery_date') &&
            !empty($sale->planned_delivery_date)
        ) {
            $sale->status = 'planned';

            return;
        }

        // Если сделка была planned, но статус изменили,
        // очищаем планируемую дату доставки.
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
