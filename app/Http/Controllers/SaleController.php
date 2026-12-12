<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Exports\ProductsExport;
use App\Exports\SalesExport;
use App\Facades\BotMethods;
use App\Facades\UserLog;
use App\Http\Requests\SaleStoreRequest;
use App\Http\Requests\SaleUpdateRequest;
use App\Models\Agent;
use App\Models\PersonalCalendarNote;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use Carbon\Carbon;
use http\Client\Curl\User;
use HttpException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Telegram\Bot\FileUpload\InputFile;
use Throwable;

class SaleController extends Controller
{

    /**
     * Планировщик доставок.
     *
     * view=summary — лёгкая месячная сводка без загрузки моделей сделок;
     * view=day     — постраничный список сделок за выбранную дату;
     * view=agent   — постраничный список сделок выбранного администратора;
     * view=legacy  — прежний формат ответа для обратной совместимости.
     */
    /**
     * Отдельный календарь продаж одного администратора.
     * Не меняет общую сводку планировщика и не смешивает данные других администраторов.
     */
    public function planningAgentCalendar(Request $request)
    {
        $botUser = $request->botUser;
        if (!$botUser) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $validated = $request->validate([
            'agent_id' => ['required', 'integer', 'min:0'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'mode' => ['sometimes', 'in:planned,actual'],
            'view' => ['sometimes', 'in:summary,day'],
            'date' => ['required_if:view,day', 'nullable', 'date'],
            'include_unfinished' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $agentId = (int) $validated['agent_id'];
        $mode = $validated['mode'] ?? 'planned';
        $view = $validated['view'] ?? 'summary';
        $includeUnfinished = $request->boolean('include_unfinished') && $mode === 'planned';
        $dateFrom = Carbon::parse($validated['date_from'])->startOfDay();
        $dateTo = Carbon::parse($validated['date_to'])->endOfDay();
        $dateColumn = 'actual_delivery_date';

        $query = Sale::query()
            ->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, [$dateFrom, $dateTo]);

        if ($mode === 'actual') {
            $query->where('status', 'completed');
        } elseif ($includeUnfinished) {
            $query->whereIn('status', ['planned', 'pending', 'assigned', 'delivered']);
        } else {
            $query->where('status', 'planned');
        }

        if ($agentId === 0) {
            $query->whereNull('agent_id');
        } else {
            $query->where('agent_id', $agentId);
        }

        // Для роли агента сохраняем прежнее ограничение видимости: нельзя запросить
        // календарь чужого администратора, даже если известен его ID.
        if ($botUser->role == RoleEnum::AGENT->value) {
            $ownAgentId = Agent::where('user_id', $botUser->id)->value('id');
            $query->where(function ($q) use ($botUser, $ownAgentId, $agentId) {
                if (!$ownAgentId) {
                    $q->where('created_by_id', $botUser->id);
                } else {
                    $q->where(function ($own) use ($ownAgentId, $botUser) {
                        $own->where('agent_id', $ownAgentId)
                            ->orWhere('created_by_id', $botUser->id);
                    });
                }
                if ($agentId !== 0 && $ownAgentId && $agentId !== (int) $ownAgentId) {
                    $q->whereRaw('1 = 0');
                }
                if ($agentId === 0 && $ownAgentId) {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        if ($view === 'day') {
            $day = Carbon::parse($validated['date'])->toDateString();
            $sales = (clone $query)
                ->with(['product', 'agent', 'customer', 'supplier', 'creator', 'category'])
                ->withCount('comments')
                ->whereDate($dateColumn, $day)
                ->orderBy($dateColumn)
                ->orderBy('id')
                ->paginate(min((int) ($validated['per_page'] ?? 25), 100));

            return response()->json(array_merge($sales->toArray(), [
                'mode' => $mode,
                'agent_id' => $agentId,
                'date' => $day,
                'date_field' => $dateColumn,
            ]));
        }

        $byDate = (clone $query)
            ->selectRaw("DATE({$dateColumn}) as delivery_date, COUNT(*) as count")
            ->groupByRaw("DATE({$dateColumn})")
            ->orderBy('delivery_date')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->delivery_date => (int) $row->count]);

        $overdueByDate = collect();
        if ($includeUnfinished) {
            $overdueRows = (clone $query)
                ->whereIn('status', ['pending', 'assigned', 'delivered'])
                ->whereDate($dateColumn, '<', now()->toDateString())
                ->selectRaw("DATE({$dateColumn}) as delivery_date")
                ->selectRaw("SUM(CASE WHEN DATEDIFF(?, DATE({$dateColumn})) BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as warning_count", [now()->toDateString()])
                ->selectRaw("SUM(CASE WHEN DATEDIFF(?, DATE({$dateColumn})) > 5 THEN 1 ELSE 0 END) as critical_count", [now()->toDateString()])
                ->groupByRaw("DATE({$dateColumn})")
                ->get();

            $overdueByDate = $overdueRows->mapWithKeys(fn ($row) => [
                $row->delivery_date => [
                    'warning' => (int) $row->warning_count,
                    'critical' => (int) $row->critical_count,
                ],
            ]);
        }

        return response()->json([
            'mode' => $mode,
            'agent_id' => $agentId,
            'date_field' => $dateColumn,
            'date_from' => $dateFrom->toDateString(),
            'date_to' => $dateTo->toDateString(),
            'total' => (clone $query)->count(),
            'by_date' => $byDate,
            'overdue_by_date' => $overdueByDate,
        ]);
    }

    /**
     * Планировщик доставок.
     *
     * view=summary — лёгкая месячная сводка без загрузки моделей сделок;
     * view=day     — постраничный список сделок за выбранную дату;
     * view=agent   — постраничный список сделок выбранного администратора;
     * view=legacy  — прежний формат ответа для обратной совместимости.
     */
    public function planning(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован',
            ], 401);
        }

        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'mode' => ['sometimes', 'in:planned,actual'],
            'include_unfinished' => ['sometimes', 'boolean'],
            'view' => ['sometimes', 'in:summary,day,agent,legacy'],
            'date' => ['required_if:view,day', 'nullable', 'date'],
            'agent_id' => ['required_if:view,agent', 'nullable', 'integer', 'min:0'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $mode = $validated['mode'] ?? 'planned';
        $view = $validated['view'] ?? 'summary';
        $includeUnfinished = $request->boolean('include_unfinished') && $mode === 'planned';


        $dateFrom = Carbon::parse($validated['date_from'])->startOfDay();
        $dateTo = Carbon::parse($validated['date_to'])->endOfDay();

// Календарь использует actual_delivery_date для обоих режимов.
        $dateColumn = 'actual_delivery_date';

        $agent = Agent::where('user_id', $botUser->id)->first();


        $baseQuery = Sale::query()
            ->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, [$dateFrom, $dateTo]);

        if ($mode === 'actual') {
            $baseQuery->where('status', 'completed');
        } else {
            // Все планируемые задачи обязательно попадают в выборку.
            if ($includeUnfinished) {
                $baseQuery->whereIn('status', [
                    'planned',
                    'pending',
                    'assigned',
                    'delivered',
                ]);
            } else {
                $baseQuery->where('status', 'planned');
            }
        }


        // Сохраняем прежнюю область видимости агента.
        if ($botUser->role == RoleEnum::AGENT->value) {
            $baseQuery->where(function ($q) use ($botUser, $agent) {
                if (!$agent) {
                    $q->where('created_by_id', $botUser->id);
                } else {
                    $q->where('agent_id', $agent->id)
                        ->orWhere('created_by_id', $botUser->id);
                }
            });
        }

        $perPage = min((int) ($validated['per_page'] ?? 25), 100);

        if ($view === 'day') {
            $date = Carbon::parse($validated['date'])->toDateString();

            $sales = (clone $baseQuery)
                ->with([
                    'product',
                    'agent',
                    'customer',
                    'supplier',
                    'creator',
                    'category',
                ])
                ->withCount('comments')
                ->whereDate($dateColumn, $date)
                ->orderBy($dateColumn)
                ->orderBy('agent_id')
                ->orderBy('id')
                ->paginate($perPage);

            return response()->json(array_merge($sales->toArray(), [
                'mode' => $mode,
                'date' => $date,
                'date_field' => $dateColumn,
            ]));
        }

        if ($view === 'agent') {
            $agentId = (int) $validated['agent_id'];

            $agentQuery = clone $baseQuery;
            if ($agentId === 0) {
                $agentQuery->whereNull('agent_id');
            } else {
                $agentQuery->where('agent_id', $agentId);
            }

            $sales = $agentQuery
                ->with([
                    'product',
                    'agent',
                    'customer',
                    'supplier',
                    'creator',
                    'category',
                ])
                ->withCount('comments')
                ->orderBy($dateColumn)
                ->orderBy('id')
                ->paginate($perPage);

            return response()->json(array_merge($sales->toArray(), [
                'mode' => $mode,
                'agent_id' => $agentId,
                'date_field' => $dateColumn,
            ]));
        }

        if ($view === 'legacy') {
            $sales = (clone $baseQuery)
                ->with([
                    'product',
                    'agent',
                    'customer',
                    'supplier',
                    'creator',
                    'category',
                ])
                ->withCount('comments')
                ->orderBy($dateColumn)
                ->orderBy('agent_id')
                ->get();

            $byDate = $sales->groupBy(function ($sale) use ($dateColumn) {
                return Carbon::parse($sale->{$dateColumn})->format('Y-m-d');
            });

            $byAgent = $sales->groupBy(function ($sale) {
                return $sale->agent_id ?? 'without_agent';
            });

            return response()->json([
                'mode' => $mode,
                'date_field' => $dateColumn,
                'sales' => $sales,
                'by_date' => $byDate,
                'by_agent' => $byAgent->map(function ($items) {
                    $first = $items->first();

                    return [
                        'agent_id' => $first->agent_id,
                        'agent_name' => $first->agent?->name
                                ?? $first->creator?->name
                                ?? 'Без администратора',
                        'count' => $items->count(),
                        'sales' => $items,
                    ];
                })->values(),
                'total' => $sales->count(),
            ]);
        }

        // Сводка строится агрегатными SQL-запросами — сами сделки не загружаются.
        $byDateRows = (clone $baseQuery)
            ->selectRaw("DATE({$dateColumn}) as delivery_date, COUNT(*) as count")
            ->groupByRaw("DATE({$dateColumn})")
            ->orderBy('delivery_date')
            ->get();

        // Просрочка считается по actual_delivery_date относительно сегодняшней даты.
        // В сводку попадают только незавершённые статусы pending / assigned / delivered.
        $overdueByDate = collect();
        if ($includeUnfinished && $mode === 'planned') {
            $overdueRows = (clone $baseQuery)
                ->whereIn('status', ['pending', 'assigned', 'delivered'])
                ->whereDate($dateColumn, '<', now()->toDateString())
                ->selectRaw("DATE({$dateColumn}) as delivery_date")
                ->selectRaw("SUM(CASE WHEN DATEDIFF(?, DATE({$dateColumn})) BETWEEN 1 AND 5 THEN 1 ELSE 0 END) as warning_count", [now()->toDateString()])
                ->selectRaw("SUM(CASE WHEN DATEDIFF(?, DATE({$dateColumn})) > 5 THEN 1 ELSE 0 END) as critical_count", [now()->toDateString()])
                ->groupByRaw("DATE({$dateColumn})")
                ->get();

            $overdueByDate = $overdueRows->mapWithKeys(function ($row) {
                return [
                    $row->delivery_date => [
                        'warning' => (int) $row->warning_count,
                        'critical' => (int) $row->critical_count,
                    ],
                ];
            });
        }

        $agentRows = (clone $baseQuery)
            ->selectRaw('agent_id, COUNT(*) as count')
            ->groupBy('agent_id')
            ->get();

        $agentIds = $agentRows
            ->pluck('agent_id')
            ->filter()
            ->unique()
            ->values();

        $agentsById = $agentIds->isNotEmpty()
            ? Agent::whereIn('id', $agentIds)->get()->keyBy('id')
            : collect();

        $byAgent = $agentRows->map(function ($row) use ($agentsById) {
            $agentId = $row->agent_id ? (int) $row->agent_id : null;
            $agentModel = $agentId ? $agentsById->get($agentId) : null;

            return [
                'agent_id' => $agentId,
                'agent_name' => $agentModel?->name ?? 'Без администратора',
                'count' => (int) $row->count,
            ];
        })->values();

        return response()->json([
            'mode' => $mode,
            'date_field' => $dateColumn,
            'date_from' => $dateFrom->toDateString(),
            'date_to' => $dateTo->toDateString(),
            'total' => (clone $baseQuery)->count(),
            'by_date' => $byDateRows->mapWithKeys(function ($row) {
                return [$row->delivery_date => (int) $row->count];
            }),
            'overdue_by_date' => $overdueByDate,
            'by_agent' => $byAgent,
        ]);
    }

    public function drafts(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        $agent = Agent::where('user_id', $botUser->id)->first();

        $query = Sale::query()
            ->with([
                'product',
                'agent',
                'supplier',
                'customer',
                'creator',
            ])
            ->withCount('comments')
            // Только последние 30 дней
            ->where('created_at', '>=', now()->subDays(30))
            // Условия черновика
            ->where(function ($q) {
                $q->where('status', 'pending')
                    ->orWhereNull('total_price')
                    ->orWhere('total_price', 0);
            });

        // Агент видит только собственные сделки
        if ($botUser->role == RoleEnum::AGENT->value) {
            $query->where(function ($q) use ($botUser, $agent) {
                if (!$agent) {
                    $q->where('created_by_id', $botUser->id);
                } else {
                    $q->where('agent_id', $agent->id)
                        ->orWhere('created_by_id', $botUser->id);
                }
            });
        } else {
            // Руководители видят черновики, связанные с агентами
            $query->where(function ($q) {
                $q->whereNotNull('agent_id')
                    ->orWhereHas('creator', function ($creatorQuery) {
                        $creatorQuery->where(
                            'role',
                            RoleEnum::AGENT->value
                        );
                    });
            });
        }

        $sales = $query
            ->orderBy('created_at', 'desc')
            ->paginate(min((int) $request->get('per_page', 30), 50));

        return response()->json($sales);
    }

    // 🔹 ВАЖНО: Модель Sale должна использовать SoftDeletes,
    //    иначе корзина (trashed) не будет работать.
    //    В модели Sale должно быть:
    //    use Illuminate\Database\Eloquent\SoftDeletes;
    //    class Sale extends Model { use SoftDeletes; }

    /**
     * Поиск дублирующихся сделок за период.
     *
     * Критерии:
     * - одинаковая сумма;
     * - одинаковый агент;
     * - одинаковый поставщик.
     *
     * Период определяется по actual_delivery_date.
     */
    public function findDuplicates(Request $request)
    {
        $botUser = $request->botUser;

        // Проверка авторизации
        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован',
            ], 401);
        }

        // Проверка периода
        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        $dateFrom = Carbon::parse($validated['date_from'])->startOfDay();
        $dateTo = Carbon::parse($validated['date_to'])->endOfDay();

        /*
         * 1. Ищем группы совпадений.
         *
         * Критерии дубля:
         * - одинаковый agent_id;
         * - одинаковый supplier_id;
         * - одинаковый total_price;
         * - одинаковая календарная дата actual_delivery_date.
         *
         * Дата доставки одновременно ограничивается выбранным периодом.
         */

        $duplicateGroups = Sale::query()
            ->without([
                'product',
                'agent',
                'customer',
                'supplier',
                'creator',
                'category',
            ])
            ->select([
                'agent_id',
                'supplier_id',

                'total_price',
            ])
            ->selectRaw('DATE(actual_delivery_date) as delivery_date')
            ->whereNotNull('actual_delivery_date')
            ->whereBetween('actual_delivery_date', [
                $dateFrom,
                $dateTo,
            ])
            ->whereNotNull('total_price')
            ->where("status","!=","planned")
            ->groupBy(
                'agent_id',
                'supplier_id',
                'total_price'
            )
            ->groupByRaw('DATE(actual_delivery_date)')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('agent_id')
            ->orderBy('supplier_id')
            ->orderBy('delivery_date')
            ->get();

        /*
         * 2. Получаем сделки каждой найденной группы.
         */

        $agents = [];

        $groupsCount = 0;
        $duplicatesCount = 0;
        $extraDuplicatesCount = 0;

        foreach ($duplicateGroups as $group) {

            $sales = Sale::query()
                ->with([
                    'product',
                    'agent',
                    'supplier',
                ])
                ->where('agent_id', $group->agent_id)
                ->where('supplier_id', $group->supplier_id)
                ->where('total_price', $group->getRawOriginal('total_price'))
                ->where("status","!=","planned")
                ->whereDate('actual_delivery_date', $group->delivery_date)
                ->whereBetween('actual_delivery_date', [
                    $dateFrom,
                    $dateTo,
                ])
                ->orderBy('id')
                ->get();

            // Дополнительная защита от групп с одной сделкой
            if ($sales->count() < 2) {
                continue;
            }

            $firstSale = $sales->first();

            $agentId = $group->agent_id;
            $supplierId = $group->supplier_id;

            $agentName = $firstSale->agent?->name
                ?? $firstSale->agent?->user?->name
                ?? 'Агент не указан';

            $supplierName = $firstSale->supplier?->name
                ?? 'Поставщик не указан';

            /*
             * 3. Формируем группу дублей.
             */

            $duplicateGroup = [
                'agent_id' => $agentId,
                'agent_name' => $agentName,

                'supplier_id' => $supplierId,
                'supplier_name' => $supplierName,

                'delivery_date' => $group->delivery_date,

                'total_price' => (float) $group->total_price,

                'count' => $sales->count(),

                'sales' => $sales,
            ];

            /*
             * 4. Объединяем группы по агентам.
             */

            $agentKey = $agentId ?? 'null';

            if (!isset($agents[$agentKey])) {
                $agents[$agentKey] = [
                    'agent_id' => $agentId,
                    'agent_name' => $agentName,

                    'groups_count' => 0,
                    'duplicates_count' => 0,

                    'groups' => [],
                ];
            }

            $agents[$agentKey]['groups'][] = $duplicateGroup;

            $agents[$agentKey]['groups_count']++;

            $agents[$agentKey]['duplicates_count'] += $sales->count();

            /*
             * 5. Общая статистика.
             */

            $groupsCount++;

            $duplicatesCount += $sales->count();

            // Лишние сделки: из каждой группы оставляем одну
            $extraDuplicatesCount += $sales->count() - 1;
        }

        /*
         * 6. Возвращаем результат.
         */

        return response()->json([
            'date_from' => $dateFrom->format('Y-m-d'),
            'date_to' => $dateTo->format('Y-m-d'),

            'groups_count' => $groupsCount,

            'duplicates_count' => $duplicatesCount,

            'extra_duplicates_count' => $extraDuplicatesCount,

            'agents' => array_values($agents),
        ]);
    }


    /**
     * Удаление сделки из найденной группы дублей.
     */
    public function destroyDuplicate(Request $request, $id)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        if ($botUser->role < RoleEnum::SUPERADMIN->value) {
            return response()->json([
                'message' => 'Удалять дубли могут только старшие администраторы'
            ], 403);
        }

        $sale = Sale::query()
            ->with(['product', 'agent', 'supplier', 'customer', 'creator', 'category'])
            ->findOrFail($id);

        $saleInfo = $sale->toTelegramText();

        $sale->delete();

        UserLog::logSuper(
            "#удаление_дубля_сделки\n" .
            $saleInfo . "\n" .
            $botUser->getUserTelegramLink()
        );

        return response()->json([
            'message' => "Сделка #{$id} удалена",
            'deleted_id' => (int) $id,
        ]);
    }

    /**
     * Список удалённых (в корзине) сделок.
     */
    public function trashed(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        $sales = Sale::query()
            ->onlyTrashed()
            ->with(['product', 'agent', 'supplier'])
            ->orderBy('deleted_at', 'desc')
            ->paginate($request->get('per_page', 50));

        return response()->json($sales);
    }

    /**
     * Точечное восстановление сделки из корзины.
     */
    public function restoreTrashed(Request $request, $id)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        $sale = Sale::query()
            ->onlyTrashed()
            ->with(['product', 'agent', 'supplier'])
            ->findOrFail($id);

        $sale->restore();

        UserLog::logSuper(
            "#восстановление_сделки\nСделка #{$sale->id} восстановлена из корзины\n" .
            $botUser->getUserTelegramLink()
        );

        return response()->json([
            'message' => "Сделка #{$id} восстановлена",
            'restored_id' => (int) $id,
        ]);
    }

    /**
     * Восстановление всех удалённых сделок.
     */
    public function restoreAllTrashed(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        $count = Sale::query()->onlyTrashed()->count();

        if ($count === 0) {
            return response()->json([
                'message' => 'Корзина уже пуста',
                'restored_count' => 0,
            ]);
        }

        Sale::query()->onlyTrashed()->restore();

        UserLog::logSuper(
            "#массовое_восстановление_сделок\nВосстановлено сделок: <b>{$count}</b>\n" .
            $botUser->getUserTelegramLink()
        );

        return response()->json([
            'message' => "Восстановлено сделок: {$count}",
            'restored_count' => $count,
        ]);
    }

    /**
     * Полное (безвозвратное) удаление сделки из корзины.
     */
    public function forceDeleteTrashed(Request $request, $id)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        if ($botUser->role < RoleEnum::SUPERADMIN->value) {
            return response()->json([
                'message' => 'Полностью удалять сделки могут только старшие администраторы'
            ], 403);
        }

        $sale = Sale::query()
            ->onlyTrashed()
            ->with(['product', 'agent', 'supplier'])
            ->findOrFail($id);

        $saleInfo = $sale->toTelegramText();

        $sale->forceDelete();

        UserLog::logSuper(
            "#полное_удаление_сделки\n" .
            $saleInfo . "\n" .
            $botUser->getUserTelegramLink()
        );

        return response()->json([
            'message' => "Сделка #{$id} удалена безвозвратно",
            'deleted_id' => (int) $id,
        ]);
    }

    /**
     * Полная очистка корзины (безвозвратное удаление всех удалённых сделок).
     */
    public function emptyTrash(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json([
                'message' => 'Пользователь не авторизован'
            ], 401);
        }

        if ($botUser->role < RoleEnum::SUPERADMIN->value) {
            return response()->json([
                'message' => 'Очищать корзину могут только старшие администраторы'
            ], 403);
        }

        $count = Sale::query()->onlyTrashed()->count();

        if ($count === 0) {
            return response()->json([
                'message' => 'Корзина уже пуста',
                'deleted_count' => 0,
            ]);
        }

        Sale::query()->onlyTrashed()->forceDelete();

        UserLog::logSuper(
            "#очистка_корзины\nБезвозвратно удалено сделок: <b>{$count}</b>\n" .
            $botUser->getUserTelegramLink()
        );

        return response()->json([
            'message' => "Корзина очищена, удалено сделок: {$count}",
            'deleted_count' => $count,
        ]);
    }

    public function bulkDelete(Request $request)
    {
        $botUser = $request->botUser;

        // 🔹 Проверяем авторизацию
        if (!$botUser) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        // 🔹 Проверяем права (только старшие админы и выше)
        if ($botUser->role < RoleEnum::SUPERADMIN->value) {
            return response()->json(['message' => 'Недостаточно прав'], 403);
        }

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:sales,id',
        ]);

        $ids = $request->ids;

        // 🔹 Получаем сделки для логирования
        $sales = Sale::query()
            ->with(['product', 'supplier', 'agent'])
            ->whereIn('id', $ids)
            ->get();

        // 🔹 Формируем текст для лога
        $salesInfo = $sales->map(function ($sale) {
            $title = $sale->title ?: "Сделка #{$sale->id}";
            $sum = $sale->total_price ? "{$sale->total_price}₽" : "без суммы";
            return "• #{$sale->id} — {$title} ({$sum})";
        })->implode("\n");

        // 🔹 Удаляем
        Sale::query()->whereIn('id', $ids)->delete();

        // 🔹 Логируем массовое удаление
        $userLink = $botUser->getUserTelegramLink();
        UserLog::logSuper(
            "#массовое_удаление_сделок\n" .
            "Удалено сделок: <b>{$sales->count()}</b>\n\n{$salesInfo}\n\n{$userLink}"
        );

        return response()->json([
            'message' => "Успешно удалено сделок: {$sales->count()}",
            'deleted_count' => $sales->count(),
        ]);
    }

    public function incomplete(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        // 🔹 Критерии незавершённости
        $includeMissingDate  = $request->boolean('include_missing_date', true);
        $includeStatus       = $request->boolean('include_status', true);
        $includeMissingPrice = $request->boolean('include_missing_price', true);

        // 🔹 Фильтр по датам
        $dateFrom = $request->input('date_from');
        $dateTo   = $request->input('date_to');

        // Если ни один фильтр не активен — пустой результат
        if (!$includeMissingDate && !$includeStatus && !$includeMissingPrice) {
            return response()->json([
                'current_page' => 1,
                'data' => [],
                'total' => 0,
                'last_page' => 1,
                'per_page' => 20,
                'from' => null,
                'to' => null,
            ]);
        }

        $agent = Agent::where('user_id', $botUser->id)->first();

        $query = Sale::query()
            ->withCount('comments')
            ->with(['product', 'agent', 'customer', 'supplier', 'creator'])
            ->where(function ($q) use ($includeMissingDate, $includeStatus, $includeMissingPrice) {
                $conditions = [];

                if ($includeMissingDate) {
                    $conditions[] = function($sub) {
                        $sub->whereNull('actual_delivery_date');
                    };
                }
                if ($includeStatus) {
                    $conditions[] = function($sub) {
                        $sub->whereNotIn('status', ['delivered','planned']);
                    };
                }
                if ($includeMissingPrice) {
                    $conditions[] = function($sub) {
                        $sub->where(function($priceQuery) {
                            $priceQuery->whereNull('total_price')
                                ->orWhere('total_price', 0);
                        });
                    };
                }

                // Применяем первое условие без OR
                if (!empty($conditions)) {
                    $first = array_shift($conditions);
                    $q->where($first);

                    // Остальные условия с OR
                    foreach ($conditions as $condition) {
                        $q->orWhere($condition);
                    }
                }
            })
            ->where('status', '!=', 'rejected')
            ->when($dateFrom, function ($q) use ($dateFrom) {
                $q->whereDate('created_at', '>=', $dateFrom);
            })
            ->when($dateTo, function ($q) use ($dateTo) {
                $q->whereDate('created_at', '<=', $dateTo);
            })
            ->where(function ($q) use ($botUser, $agent) {
                if ($botUser->role >= RoleEnum::SUPERADMIN->value) {
                    return;
                }
                if (is_null($agent)) {
                    $q->where('created_by_id', $botUser->id);
                } else {
                    $q->where('agent_id', $agent->id)
                        ->orWhere('created_by_id', $botUser->id);
                }
            })
            ->orderByRaw("CASE
            WHEN status = 'delivered' THEN 1
            WHEN status = 'assigned' THEN 2
            WHEN status = 'pending' THEN 3
            ELSE 4
        END")
            ->orderBy('created_at', 'desc');

        $sales = $query->paginate($request->get('per_page', 20));

        $response = $sales->toArray();
        $response['applied_filters'] = [
            'include_missing_date'  => $includeMissingDate,
            'include_status'        => $includeStatus,
            'include_missing_price' => $includeMissingPrice,
            'date_from'             => $dateFrom,
            'date_to'               => $dateTo,
        ];

        return response()->json($response);
    }

    public function index(Request $request)
    {
        $query = Sale::query()
            ->withCount('comments')
            ->filter($request)
            ->sort($request);

        if ($request->filled('month')) {
            $month = $request->month;

            try {
                $monthDate = \Carbon\Carbon::parse($month . '-01');
            } catch (\Exception $e) {
                return response()->json(['message' => 'Неверный формат месяца'], 422);
            }

            // 🔹 1. ЖЕСТКО ограничиваем статусом "completed"
            $query->where('status', 'completed');

            // 🔹 2. Фильтруем по actual_delivery_date
            $query->whereBetween('actual_delivery_date', [
                $monthDate->startOfMonth()->toDateTimeString(),
                $monthDate->endOfMonth()->toDateTimeString()
            ]);

            $sales = $query->get();

            // 🔹 3. Получаем параметры сортировки (чтобы применить внутри групп)
            $sortField = $request->get('sort_field', 'id');
            $sortDirection = $request->get('sort_direction', 'desc');

            // Группируем по дням
            $byDays = $sales->groupBy(function ($sale) {
                return \Carbon\Carbon::parse($sale->actual_delivery_date)->format('Y-m-d');
            })->map(function ($dayItems, $dayKey) use ($sortField, $sortDirection) {
                // 🔹 4. Сортируем items внутри каждого дня
                if ($sortDirection === 'asc') {
                    $sortedItems = $dayItems->sortBy($sortField)->values();
                } else {
                    $sortedItems = $dayItems->sortByDesc($sortField)->values();
                }

                return [
                    'date' => $dayKey,
                    'count' => $dayItems->count(),
                    'total' => round($dayItems->sum('total_price'), 2),
                    'items' => $sortedItems,
                ];
            })->sortByDesc('date')->values(); // Дни сортируем по дате (новые сверху)

            $daysPerPage = (int) $request->get('days_per_page', 7);
            $currentPage = (int) $request->get('page', 1);
            $totalDays = $byDays->count();
            $totalPages = (int) ceil($totalDays / $daysPerPage);

            $paginatedDays = $byDays->forPage($currentPage, $daysPerPage)->values();

            return response()->json([
                'grouped' => true,
                'month' => $month,
                'month_label' => $month,
                'days' => $paginatedDays,
                'pagination' => [
                    'current_page' => $currentPage,
                    'per_page' => $daysPerPage,
                    'total' => $totalDays,
                    'last_page' => $totalPages,
                    'from' => ($currentPage - 1) * $daysPerPage + 1,
                    'to' => min($currentPage * $daysPerPage, $totalDays),
                ],
                'month_stats' => [
                    'total_sales' => $sales->count(),
                    'total_sum' => round($sales->sum('total_price'), 2),
                    'avg_sum' => $sales->count() > 0 ? round($sales->avg('total_price'), 2) : 0,
                ],
            ]);
        }

        // 🔹 Обычная пагинация (сортировка уже применена через scopeSort)
        $sales = $query->paginate($request->get('per_page', $request->size ?? 10));
        return response()->json($sales);
    }

    public function approve(Request $request, $id)
    {
        $sale = Sale::query()
            ->findOrFail($id);

        $sale->verified_at = Carbon::now();
        $sale->status = 'completed';
        $sale->save();

        $agent = Agent::query()
            ->with(["user"])
            ->where("id", $sale->agent_id)
            ->first();

        UserLog::log("✅ Старший администратор подтвердил оплату по вашей заявке №$sale->id", $agent->user->id);

        return response()->noContent();

    }

    public function decline(Request $request, $id)
    {
        $sale = Sale::query()
            ->findOrFail($id);

        $agent = Agent::query()
            ->with(["user"])
            ->where("id", $sale->agent_id)
            ->first();

        $sale->status = "pending";
        $sale->save();

        UserLog::log(
            "❌ Старший администратор выявил ошибку в вашей заявке №$sale->id ($sale->total_price руб.)",
            $agent->user->id
        );


        return response()->noContent();
    }

    public function notVerified(Request $request)
    {
        $sales = Sale::query()
            ->without([
                "product", "agent", "customer", "category"
            ])
            ->with(['supplier.percentages'])
            ->where("payment_type", 1)
            ->whereNull("verified_at")
            ->whereNotIn('status', ['pending','planned'])
            ->whereNotNull('total_price')
            ->where('total_price', '>', 0);

        if ($request->date_from || $request->date_to) {
            $sales = $sales->whereBetween('actual_delivery_date', [
                    $request->date_from ?? '1900-01-01',
                    $request->date_to ?? now()->toDateTimeString()
            ]);
        }


        if ($request->agent_id) {
            $sales = $sales->where('agent_id', $request->agent_id);
        }

        $sales = $sales
            ->orderBy("actual_delivery_date", "desc")
            ->paginate($request->get('per_page',
                $request->size ?? 50));

        return response()->json($sales);
    }

    public function getBadSales(Request $request)
    {

        $botUser = $request->botUser;

        $agent = Agent::where('user_id', $botUser->id)->first();

        $sales = Sale::query()
            ->where("status", "completed")
            ->where(function ($q) use ($botUser, $agent) {
                if (is_null($agent)) {
                    $q->where('created_by_id', $botUser->id);
                } else {
                    $q->where('agent_id', $agent->id)
                        ->orWhere('created_by_id', $botUser->id);
                }
            })
            ->where(function ($q) {
                $q->orWhereNull("actual_delivery_date");
            })
            ->get();

        return response()->json($sales);
    }

    public function acceptAll(Request $request)
    {
        $request->validate([
            "ids" => "required"
        ]);

        $ids = $request->ids ?? [];


        $sales = Sale::query()
            ->whereIn("id", $ids)
            ->get();

        foreach ($sales as $sale) {
            if (!is_null($sale->agent_id ?? null)) {
                $agent = Agent::query()
                    ->with(["user", "mentor"])
                    ->where("id", $sale->agent_id)
                    ->first();

                if ($agent->in_learning) {
                    $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                    $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                    $sale->save();
                }


            } else {
                $user = \App\Models\User::query()
                    ->find($sale->created_by_id);

                if ($user && $user->role === RoleEnum::AGENT->value) {
                    $agent = Agent::query()
                        ->where("user_id", $user->id)
                        ->first();

                    $sale->agent_id = $agent->id ?? null;
                }

            }

            $sale->actual_delivery_date = is_null($sale->actual_delivery_date) ?
                Carbon::parse($sale->due_date) :
                $sale->actual_delivery_date;
            $sale->sale_date = is_null($sale->sale_date) ?
                Carbon::parse($sale->due_date) :
                $sale->sale_date;
            $sale->status = "completed";
            $sale->save();
        }

        return response()->noContent();
    }

    public function store(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $data = $request->all();


        // Старое поле оставляем в БД для совместимости, но больше не используем.
        unset($data['planned_delivery_date']);

        // 🔹 Валидация обязательных полей
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'total_price' => 'nullable|numeric|min:0',
            'quantity' => 'nullable|numeric|min:0',
            'payment_type' => 'nullable|in:0,1',
            'sale_date' => 'nullable|date',
            'actual_delivery_date' => 'nullable|date',
            'agent_id' => 'nullable|exists:agents,id',
            'customer_id' => 'nullable|exists:customers,id',
            'status' => [
                'sometimes',
                'string',
                Rule::in(['pending', 'planned', 'assigned', 'delivered', 'completed', 'rejected']),
            ],
        ]);


        // 🔹 Обработка файла
        $fileLink = "";
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = uniqid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('uploads', $filename);

            $fileLink = env("APP_URL") . "/storage/app/$path";
            $data["payment_document_name"] = $filename;
        }

        // 🔹 Надёжное преобразование булевых значений
        $needAutomaticNaming = filter_var($data["need_automatic_naming"] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isAlreadyDelivered = filter_var($data["is_already_delivered"] ?? false, FILTER_VALIDATE_BOOLEAN);
        $receiptIsLost = filter_var($data["receipt_is_lost"] ?? false, FILTER_VALIDATE_BOOLEAN);

        unset($data["need_automatic_naming"], $data["receipt_is_lost"], $data["is_already_delivered"], $data["file"]);

        // 🔹 Даты
        $data["due_date"] = Carbon::now("+3")->format('Y-m-d H:i:s');
        if (!empty($data["sale_date"])) {
            $data["sale_date"] = Carbon::parse($data["sale_date"])->format('Y-m-d H:i:s');
        }
        if (!empty($data["actual_delivery_date"])) {
            $data["actual_delivery_date"] = Carbon::parse($data["actual_delivery_date"])->format('Y-m-d H:i:s');
        }


        // Дата хранится только в actual_delivery_date.
        // При создании с датой это планируемая доставка, если явно не отмечена завершённой.
        if ($isAlreadyDelivered) {
            $data["status"] = "completed";
        }


        // 🔹 🔥 ГЛАВНЫЙ ФИКС: безопасная загрузка продукта
        $product = Product::find($data["product_id"]);

        if (!$product) {
            return response()->json(['message' => 'Продукт не найден'], 422);
        }

        $data["quantity"] = ($data["quantity"] ?? 0) == 0 ? 1 : $data["quantity"];
        $data["product_category_id"] = $product->product_category_id;
        $data["created_by_id"] = $botUser->id;
        $data["total_price"] = $data["total_price"] ?? 0;

        // 🔹 Назначение агента
        if ($botUser->role == RoleEnum::AGENT->value) {
            $data["agent_id"] = $data["agent_id"] ?? $botUser->agent?->id ?? null;
        }

        // 🔹 🔥 Автоматическое именование — с защитой от null
        if ($needAutomaticNaming) {
            $supplier = Supplier::find($data["supplier_id"]);

            $productName = $product->name ?? 'товара';
            $supplierName = $supplier?->name ?? 'поставщика';

            $data["title"] = "Доставка {$productName} от {$supplierName}";
            $data["description"] = "Товар {$productName}"
                . ", поставщик {$supplierName}"
                . ", тип оплаты " . (($data["payment_type"] ?? 0) == 0 ? "наличными" : "безналичный расчет")
                . ", кол-во {$data["quantity"]}ед."
                . ", цена {$data["total_price"]}руб. ";
        }

        $sale = Sale::create($data);

        // 🔹 Если агент не назначен — пробуем назначить от ботюзера
        if (is_null($sale->agent_id)) {
            $sale->agent_id = $botUser->agent?->id ?? null;
            $sale->save();
        }

        $saleInfo = $sale->toTelegramText($receiptIsLost);
        $userLink = $botUser->getUserTelegramLink();

        // 🔹 🔥 Обработка агента и ментора — с защитой от null
        if (!is_null($sale->agent_id)) {
            $agent = Agent::query()
                ->with(["user", "mentor"])
                ->find($sale->agent_id);

            if ($agent) {
                // 🔹 Начисление бонуса наставника
                if ($agent->in_learning && $agent->mentor) {
                    $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                    $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                    $sale->save();

                    UserLog::log(
                        "Вам начислен бонус наставника <b>{$sale->mentor_award}</b> руб. ({$mentorPercent}%) по сделке #{$sale->id} (на сумму <b>{$sale->total_price}</b> руб.) за {$agent->name}",
                        $agent->mentor->id
                    );
                }

                // 🔹 Уведомление агенту
                if ($agent->user?->telegram_chat_id) {
                    UserLog::log(
                        "Вам назначена сделка:\n{$saleInfo}",
                        $agent->user->id
                    );
                }
            }
        }

        UserLog::logSuper(
            "#создание_сделки\n{$saleInfo}{$userLink}" .
            (!empty($sale->payment_document_name) ? "<p>Чек к сделке №{$sale->id} <a href='{$fileLink}' target='_blank'>Ссылка на чек</a></p>" : "")
        );

        return response()->json($sale, 201);
    }

    public function show($id)
    {
        $sale = Sale::findOrFail($id);
        return response()->json($sale);
    }

    public function getPaymentDocument(Request $request, $id)
    {
        $sale = Sale::findOrFail($id);
        $user = $request->botUser;

        $fileLinks = "";
        if (!empty($sale->payment_document_name)) {

            /* $slash = env('APP_DEBUG') ? "\\" : "/";
             $basePath = storage_path("app{$slash}uploads{$slash}");*/

            // строка → массив (один или несколько файлов)
            $files = str_contains($sale->payment_document_name, ',')
                ? explode(',', $sale->payment_document_name)
                : [$sale->payment_document_name];

            $total = count($files);
            $index = 1;

            foreach ($files as $filename) {
                $fileLinks .= "<p class='mb-2'><a href='" . env("APP_URL") . "/storage/app/uploads/$filename' target='_blank'>Ссылка на чек</a> </p>";
                $index++;
            }

            UserLog::log(
                "Чек к сделке №" . ($sale->id ?? '-') . ($total > 0 ? $fileLinks : ""),
                $user->id
            );


        } else {

            UserLog::log(
                "Чек к сделке №" . ($sale->id ?? '-') . " — не найден!",
                $user->id
            );
        }

        return response()->noContent();
    }

    public function confirmDeal(Request $request)
    {

        $request->validate([
            "id" => "required",
            "sale_date" => "required",
            "status" => "required",
            "total_price" => "required",
        ]);

        $botUser = $request->botUser ?? null;

        $sale = Sale::findOrFail($request->id);

        $priceIsChange = $sale->total_price != $request->total_price;

        $quantity = $request->quantity ?? 1;

        if ($quantity == 0) {
            $quantity = 1;
            $sale->quantity = $quantity;
        }

        if ($priceIsChange) {
            $supplier = Supplier::query()->where("id", $sale->supplier_id)->first();
            $product = Product::query()->where("id", $sale->product_id)->first();

            if (!is_null($product) && !is_null($supplier)) {
                $sale->title = "Доставка " . ($product->name ?? 'товара') . " от " . ($supplier->name ?? 'поставщика');
                $sale->description = "Товар " . ($product->name ?? 'товара')
                    . ", поставщик " . ($supplier->name ?? 'поставщика')
                    . ", тип оплаты " . ($sale->payment_type == 0 ? "наличными" : "безналичный расчет")
                    . ", кол-во $quantity ед."
                    . ", цена " . ($request->total_price ?? 0) . "руб. ";
            }

        }

        $sale->status = $request->status ?? 'completed';
        $sale->sale_date = Carbon::parse($request->sale_date);
        $sale->save();

        if (!is_null($sale->agent_id ?? null)) {
            $agent = Agent::query()
                ->with(["user", "mentor"])
                ->where("id", $sale->agent_id)
                ->first();

            if ($agent->in_learning) {
                $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                $sale->save();

                if ($priceIsChange) {

                    UserLog::log(
                        "Вам изменен бонус наставника <b> $sale->mentor_award </b> руб. ($mentorPercent %) по сделке #$sale->id (на сумму <b>$sale->total_price </b> руб.) за $agent->name",
                        $agent->mentor->id
                    );

                }
            }
        }

        $saleInfo = $sale->toTelegramText();

        UserLog::logSuper("#обновление_данных_сделки\n$saleInfo" . $botUser->getUserTelegramLink());

        return response()->json($sale);
    }

    public function confirmDealPayment(Request $request)
    {
        $request->validate([
            "id" => "required",
            "payment_type" => "required"
        ]);

        $botUser = $request->botUser ?? null;

        $receiptIsLost = ($request->receipt_is_lost ?? false) == "true";
        $sameSaleDeliveryDate = ($request->same_sale_delivery_date ?? false) == "true";
        $needAdditionalComment = ($request->need_additional_comment ?? false) == "true";

        $sale = Sale::findOrFail($request->id);

        $priceIsChange = $sale->total_price != $request->total_price;

        $price = ($request->total_price ?? 0) == 0 ? $sale->total_price : $request->total_price;

        $sale->total_price = $price;

        $quantity = $request->quantity ?? 1;

        if ($quantity == 0) {
            $quantity = 1;
            $sale->quantity = $quantity;
        }

        if (is_null($sale->agent_id)) {
            $sale->agent_id = $botUser->agent->id ?? null;
        }


        if ($priceIsChange) {

            $supplier = Supplier::query()->where("id", $sale->supplier_id)->first();
            $product = Product::query()->where("id", $sale->product_id)->first();

            if (!is_null($product) && !is_null($supplier)) {
                $sale->title = "Доставка " . ($product->name ?? 'товара') . " от " . ($supplier->name ?? 'поставщика');
                $sale->description = "Товар " . ($product->name ?? 'товара')
                    . ", поставщик " . ($supplier->name ?? 'поставщика')
                    . ", тип оплаты " . ($sale->payment_type == 0 ? "наличными" : "безналичный расчет")
                    . ", кол-во $quantity ед."
                    . ", цена " . ($price ?? 0) . "руб. ";
            }

        }

        if ($needAdditionalComment) {
            $comment = $request->additional_comment ?? '';
            $sale->description .= "\n<b>Комментарий:</b> <em>$comment</em>";
        }

        $hasFile = false;
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                if (!$file->isValid()) {
                    continue;
                }

                $filename = uniqid() . '.' . $file->getClientOriginalExtension();
                $path = $file->storeAs('uploads', $filename);

                $filenames[] = $filename;
            }

            if (!empty($filenames)) {
                // сохраняем строку: file1.jpg,file2.png,file3.pdf
                $sale->payment_document_name = implode(',', $filenames);
                $hasFile = true;
            }
        }

        $sale->status = $request->status ?? 'completed';
        $sale->payment_type = $request->payment_type ?? 0;
        $sale->actual_delivery_date = Carbon::parse($request->actual_delivery_date);

        $sale->sale_date = $sameSaleDeliveryDate ?
            Carbon::parse($request->actual_delivery_date) :
            Carbon::parse($request->sale_date);

        $sale->save();

        if (!is_null($sale->agent_id ?? null)) {
            $agent = Agent::query()
                ->with(["user", "mentor"])
                ->where("id", $sale->agent_id)
                ->first();

            if ($agent->in_learning) {
                $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                $sale->save();

                if ($priceIsChange) {
                    UserLog::log(
                        "Вам изменен бонус наставника <b> $sale->mentor_award </b> руб. ($mentorPercent %) по сделке #$sale->id (на сумму <b>$sale->total_price </b> руб.) за $agent->name",
                        $agent->mentor->id
                    );
                }
            }
        }


        $fileLinks = "";
        if ($hasFile && !empty($sale->payment_document_name)) {

            /*  $slash = env('APP_DEBUG') ? "\\" : "/";
              $basePath = storage_path("app{$slash}uploads{$slash}");*/

            // превращаем строку в массив (1 или несколько файлов)
            $files = str_contains($sale->payment_document_name, ',')
                ? explode(',', $sale->payment_document_name)
                : [$sale->payment_document_name];

            $total = count($files);
            $index = 1;

            foreach ($files as $filename) {

                //  $filePath = $basePath . $filename;

                /*   if (!file_exists($filePath)) {
                       continue; // если файл вдруг не найден — просто пропускаем
                   }*/

                $fileLinks .= "<p><a href='" . env("APP_URL") . "/storage/app/uploads/$filename' target='_blank'>Ссылка на чек</a> </p>";
                /*\App\Facades\BotMethods::bot()->sendDocument(
                    env("TELEGRAM_ADMIN_CHANNEL"),
                    "Чек $index/$total к сделке №" . ($sale->id ?? '-'),
                    InputFile::create($filePath, $filename)
                );*/
                $index++;
                sleep(1);
            }
        }

        $saleInfo = $sale->toTelegramText($receiptIsLost);

        UserLog::logSuper(
            "#обновление_данных_сделки\n$saleInfo" . $botUser->getUserTelegramLink() . ($hasFile && !empty($sale->payment_document_name) ? "\nЧек к сделке №" . ($sale->id ?? '-') . "\n$fileLinks" : "")
        );

        return response()->json($sale);
    }

    public function confirmPayment(Request $request)
    {
        $request->validate([
            "id" => "required",
            "payment_type" => "required"
        ]);

        $botUser = $request->botUser ?? null;

        $receiptIsLost = ($request->receipt_is_lost ?? false) == "true";

        $sale = Sale::findOrFail($request->id);

        $priceIsChange = $sale->total_price != $request->total_price;

        $hasFile = false;
        $fileLink = "";
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = uniqid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('uploads', $filename);
            $sale->payment_document_name = $filename;

            $hasFile = true;

            $fileLink = env("APP_URL") . "/storage/app/$path";
        }

        $sale->status = 'pending';
        $sale->payment_type = $request->payment_type ?? 0;
        $sale->sale_date = Carbon::now();
        $sale->save();

        if (!is_null($sale->agent_id ?? null)) {
            $agent = Agent::query()
                ->with(["user", "mentor"])
                ->where("id", $sale->agent_id)
                ->first();

            if ($agent->in_learning) {
                $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                $sale->save();

                if ($priceIsChange) {

                    UserLog::log(
                        "Вам изменен бонус наставника <b> $sale->mentor_award </b> руб. ($mentorPercent %) по сделке #$sale->id (на сумму <b>$sale->total_price </b> руб.) за $agent->name",
                        $agent->mentor->id
                    );
                }
            }
        }

        $saleInfo = $sale->toTelegramText($receiptIsLost);

        UserLog::logSuper(
            "#обновление_данных_сделки\n$saleInfo" . $botUser->getUserTelegramLink() . ($hasFile ? "\nЧек к сделке №" . ($sale->id ?? '-') .  "<p>Чек к сделке №{$sale->id}<a href='{$fileLink}' target='_blank'>Ссылка на чек</a></p>" : "")

        );

        /* if ($hasFile) {
             $slash = env("APP_DEBUG") ? "\\" : "/";
             \App\Facades\BotMethods::bot()->sendDocument(
                 env("TELEGRAM_ADMIN_CHANNEL"),
                 "Чек к сделке №" . ($sale->id ?? '-'),
                 InputFile::create(storage_path("app" . $slash . "uploads" . $slash) . $sale->payment_document_name,
                     $sale->payment_document_name
                 )
             );

         }*/
        return response()->json($sale);

    }

    public function update(Request $request, $id)
    {
        $data = $request->all();

        // Поле сохранено в таблице для совместимости, но больше не участвует в обновлениях.
        unset($data['planned_delivery_date']);

        $needAutomaticNaming = ($data["need_automatic_naming"] ?? false) == "true"
            || ($data["need_automatic_naming"] ?? false) === true;
        unset($data["need_automatic_naming"]);

        $isAlreadyDelivered = filter_var($data["is_already_delivered"] ?? false, FILTER_VALIDATE_BOOLEAN);

        $botUser = $request->botUser ?? null;

        $data["total_price"] = $data["total_price"] ?? 0;

        if (($data["quantity"] ?? 0) == 0) {
            $data["quantity"] = 1;
        }

        $hasFile = false;
        $fileLink = "";
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = uniqid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('uploads', $filename);
            $data["payment_document_name"] = $filename;
            $data["sale_date"] = Carbon::now();
            $hasFile = true;

            $fileLink = env("APP_URL") . "/storage/app/$path";
        }

        $sale = Sale::findOrFail($id);

        // 🔹 Автоматическое именование — с защитой от null
        if ($needAutomaticNaming) {
            $supplier = !empty($data["supplier_id"])
                ? Supplier::find($data["supplier_id"])
                : null;
            $product = !empty($sale->product_id)
                ? Product::find($sale->product_id)
                : null;

            $productName = $product?->name ?? 'товара';
            $supplierName = $supplier?->name ?? 'поставщика';

            $data["title"] = "Доставка {$productName} от {$supplierName}";
            $data["description"] = "Товар {$productName}"
                . ", поставщик {$supplierName}"
                . ", тип оплаты " . (($data["payment_type"] ?? 0) == 0 ? "наличными" : "безналичный расчет")
                . ", кол-во " . $data["quantity"] . "ед."
                . ", цена " . $data["total_price"] . "руб. ";
        }

        $data["due_date"] = Carbon::parse($data["due_date"] ?? $sale->due_date ?? Carbon::now());
        $data["mentor_award"] = 0;
        $data["payment_type"] = $data["payment_type"] ?? $sale->payment_type ?? 0;

        $priceIsChange = $sale->total_price != $data["total_price"];

        // 🔹 🔥 ГЛАВНЫЙ ФИКС: защита от null при поиске продукта
        $productId = $data["product_id"] ?? $sale->product_id ?? null;
        $product = $productId ? Product::find($productId) : null;

        // 🔹 Используем null-safe оператор
        if ($product && $product->id != $sale->product_id) {
            $data["product_category_id"] = $product->product_category_id ?? null;
        }

        // 🔹 Защита: если у ботюзера нет агента
        if (is_null($sale->agent_id) && $botUser) {
            $sale->agent_id = $botUser->agent?->id ?? null;
        }

        if ($isAlreadyDelivered) {
            $data["status"] = "completed";
        }

        $sale->update($data);

        // 🔹 Защита: проверка всех связей перед использованием
        if (!is_null($sale->agent_id)) {
            $agent = Agent::query()
                ->with(["user", "mentor"])
                ->where("id", $sale->agent_id)
                ->first();

            if ($agent && $agent->in_learning && $agent->mentor) {
                $mentorPercent = $agent->mentor->mentor_percent ?? 0;
                $sale->mentor_award = ($sale->total_price ?? 0) * ($mentorPercent / 100);
                $sale->save();

                if ($priceIsChange) {
                    UserLog::log(
                        "Вам изменен бонус наставника <b>{$sale->mentor_award}</b> руб. ({$mentorPercent}%) по сделке #{$sale->id} (на сумму <b>{$sale->total_price}</b> руб.) за {$agent->name}",
                        $agent->mentor->id
                    );
                }
            }
        }

        // 🔹 Защита: botUser может быть null
        $telegramLink = $botUser ? $botUser->getUserTelegramLink() : '';
        $saleInfo = $sale->toTelegramText();

        UserLog::logSuper(
            "#обновление_данных_сделки\n{$saleInfo}{$telegramLink}" .
            ($hasFile ? "\nЧек к сделке №" . ($sale->id ?? '-') .  "<p>Чек к сделке №{$sale->id}<a href='{$fileLink}' target='_blank'>Ссылка на чек</a></p>" : "")
        );

        $sale->load(["product", "agent", "customer", "supplier", "creator", "category"]);
        return response()->json($sale);
    }

    public function destroy(Request $request, $id)
    {
        $botUser = $request->botUser;

        // Ищем сделку, исключая уже удалённые записи
        $sale = Sale::query()->find($id);

        if (!$sale) {
            return response()->json([
                'message' => 'Сделка не найдена или уже удалена'
            ], 404);
        }

        // Получаем информацию до удаления
        try {
            $saleInfo = $sale->toTelegramText();
        } catch (Throwable $e) {
            Log::error('Ошибка формирования информации о сделке', [
                'sale_id' => $id,
                'error' => $e->getMessage()
            ]);

            $saleInfo = "Сделка #{$id}";
        }

        // Удаляем отдельно от логирования
        try {
            $deleted = $sale->delete();

            if (!$deleted) {
                Log::warning('Sale delete returned false', [
                    'sale_id' => $id
                ]);

                return response()->json([
                    'message' => 'Не удалось удалить сделку'
                ], 500);
            }
        } catch (QueryException $e) {
            Log::error('Ошибка SQL при удалении сделки', [
                'sale_id' => $id,
                'error' => $e->getMessage(),
                'sql_state' => $e->errorInfo[0] ?? null,
                'driver_code' => $e->errorInfo[1] ?? null
            ]);

            return response()->json([
                'message' => 'Не удалось удалить сделку. Возможно, она используется в связанных записях.'
            ], 409);
        }

        // Логирование не должно отменять результат удаления
        try {
            UserLog::logSuper(
                "#удаление_сделки\n{$saleInfo}" .
                ($botUser?->getUserTelegramLink() ?? '')
            );
        } catch (Throwable $e) {
            Log::warning('Сделка удалена, но не удалось записать лог', [
                'sale_id' => $id,
                'error' => $e->getMessage()
            ]);
        }

        return response()->noContent();
    }


    /**
     * @throws HttpException
     */
    public function export(Request $request)
    {
        $user = $request->botUser ?? null;

        if (is_null($user))
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, "Пользователь не авторизован");

        $fileName = "export-sales-" . Carbon::now()->format("Y-m-d-H-i-s") . ".xlsx";

        $report = app(\App\Services\ExportService::class)->saveReport(
            $user,
            "Экспорт истории продаж",
            $fileName,
            new \App\Exports\SalesExport(),
            [],
            'sales_history'
        );

        return response()->json([
            'message' => 'Отчет успешно сформирован',
            'report' => $report
        ]);
    }

    /**
     * Напоминания: предстоящие сделки, архив просроченных незакрытых сделок
     * и личные заметки текущего пользователя.
     */
    public function upcomingReminders(Request $request)
    {
        $botUser = $request->botUser;

        if (!$botUser) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $dateFrom = now()->startOfDay();
        $dateTo = $dateFrom->copy()->addDays(30)->endOfDay();
        $archiveDateFrom = now()->startOfMonth()->startOfDay();
        $archiveDateTo = now()->endOfDay();

        $notes = PersonalCalendarNote::query()
            ->where('user_id', $botUser->id)
            ->whereBetween('note_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->orderBy('note_date')
            ->orderBy('id')
            ->get([
                'id', 'sale_id', 'note_date', 'title', 'body', 'priority', 'is_completed',
            ]);

        $agent = Agent::where('user_id', $botUser->id)->first();

        if (!$agent) {
            return response()->json([
                'agent_id' => null,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'archive_date_from' => $archiveDateFrom->toDateString(),
                'archive_date_to' => $archiveDateTo->toDateString(),
                'count' => 0,
                'notes_count' => $notes->count(),
                'archive_count' => 0,
                'sales' => [],
                'archived_sales' => [],
                'notes' => $notes,
            ]);
        }

        $sales = Sale::query()
            ->where('agent_id', $agent->id)
            ->where('status', 'planned')
            ->whereNotNull('actual_delivery_date')
            ->whereBetween('actual_delivery_date', [$dateFrom, $dateTo])
            ->orderBy('actual_delivery_date')
            ->orderBy('id')
            ->get(['id', 'title', 'status', 'actual_delivery_date', 'agent_id']);

        $archivedSales = Sale::query()
            ->where('agent_id', $agent->id)
            // Закрытые и отклонённые сделки в архив просрочки не попадают.
            ->whereNotIn('status', ['completed', 'rejected'])
            ->whereNotNull('actual_delivery_date')
            ->whereBetween('actual_delivery_date', [$archiveDateFrom, $archiveDateTo])
            // Дата должна быть строго раньше сегодняшнего дня.
            ->whereDate('actual_delivery_date', '<', now()->toDateString())
            ->orderBy('actual_delivery_date')
            ->orderBy('id')
            ->get(['id', 'title', 'status', 'actual_delivery_date', 'agent_id']);

        return response()->json([
            'agent_id' => (int) $agent->id,
            'date_from' => $dateFrom->toDateString(),
            'date_to' => $dateTo->toDateString(),
            'archive_date_from' => $archiveDateFrom->toDateString(),
            'archive_date_to' => $archiveDateTo->toDateString(),
            'count' => $sales->count(),
            'notes_count' => $notes->count(),
            'archive_count' => $archivedSales->count(),
            'sales' => $sales,
            'archived_sales' => $archivedSales,
            'notes' => $notes,
        ]);
    }
}
