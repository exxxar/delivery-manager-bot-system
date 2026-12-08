<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Models\Agent;
use App\Models\PersonalCalendarNote;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PersonalCalendarNoteController extends Controller
{
    /** GET /sales/personal-notes?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD */
    public function index(Request $request)
    {
        $user = $request->botUser;
        if (!$user) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        $notes = PersonalCalendarNote::query()
            ->where('user_id', $user->id)
            ->whereBetween('note_date', [$validated['date_from'], $validated['date_to']])
            ->with(['sale:id,title,status,planned_delivery_date,agent_id'])
            ->orderBy('note_date')
            ->orderByRaw("FIELD(priority, 'urgent', 'important', 'normal')")
            ->orderBy('created_at')
            ->get();

        return response()->json(['notes' => $notes]);
    }

    /** POST /sales/personal-notes */
    public function store(Request $request)
    {
        $user = $request->botUser;
        if (!$user) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $data = $request->validate([
            'note_date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['nullable', 'string'],
            'priority' => ['required', Rule::in(['normal', 'important', 'urgent'])],
            'sale_id' => ['nullable', 'integer', 'exists:sales,id'],
        ]);

        if (!empty($data['sale_id']) && !$this->userCanAccessSale($user, (int) $data['sale_id'])) {
            return response()->json(['message' => 'Нет доступа к выбранной сделке'], 403);
        }

        $note = PersonalCalendarNote::create([
            ...$data,
            'user_id' => $user->id,
            'is_completed' => false,
        ]);

        return response()->json([
            'message' => 'Заметка создана',
            'note' => $note->load('sale:id,title,status,planned_delivery_date,agent_id'),
        ], 201);
    }

    /** PUT /sales/personal-notes/{noteId} */
    public function update(Request $request, int $noteId)
    {
        $user = $request->botUser;
        if (!$user) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $note = PersonalCalendarNote::query()
            ->where('user_id', $user->id)
            ->findOrFail($noteId);

        $data = $request->validate([
            'note_date' => ['sometimes', 'required', 'date'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'body' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'required', Rule::in(['normal', 'important', 'urgent'])],
            'sale_id' => ['sometimes', 'nullable', 'integer', 'exists:sales,id'],
            'is_completed' => ['sometimes', 'boolean'],
        ]);

        if (!empty($data['sale_id']) && !$this->userCanAccessSale($user, (int) $data['sale_id'])) {
            return response()->json(['message' => 'Нет доступа к выбранной сделке'], 403);
        }

        $note->update($data);

        return response()->json([
            'message' => 'Заметка обновлена',
            'note' => $note->fresh()->load('sale:id,title,status,planned_delivery_date,agent_id'),
        ]);
    }

    /** PATCH /sales/personal-notes/{noteId}/complete */
    public function complete(Request $request, int $noteId)
    {
        $user = $request->botUser;
        if (!$user) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $data = $request->validate(['is_completed' => ['required', 'boolean']]);

        $note = PersonalCalendarNote::query()
            ->where('user_id', $user->id)
            ->findOrFail($noteId);

        $note->update(['is_completed' => $data['is_completed']]);

        return response()->json(['message' => 'Статус заметки обновлён', 'note' => $note->fresh()]);
    }

    /** DELETE /sales/personal-notes/{noteId} */
    public function destroy(Request $request, int $noteId)
    {
        $user = $request->botUser;
        if (!$user) {
            return response()->json(['message' => 'Пользователь не авторизован'], 401);
        }

        $note = PersonalCalendarNote::query()
            ->where('user_id', $user->id)
            ->findOrFail($noteId);

        $note->delete();

        return response()->noContent();
    }

    /**
     * Повторяет правило видимости сделок из SaleController::planning:
     * агент видит только назначенные ему сделки и созданные им самим;
     * остальные роли используют общий доступ планировщика.
     */
    private function userCanAccessSale($user, int $saleId): bool
    {
        $query = Sale::query()->whereKey($saleId);

        if ((int) $user->role === (int) RoleEnum::AGENT->value) {
            $agent = Agent::query()->where('user_id', $user->id)->first();

            $query->where(function ($q) use ($user, $agent) {
                if (!$agent) {
                    $q->where('created_by_id', $user->id);
                } else {
                    $q->where('agent_id', $agent->id)
                        ->orWhere('created_by_id', $user->id);
                }
            });
        }

        return $query->exists();
    }
}
