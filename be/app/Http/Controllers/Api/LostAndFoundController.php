<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLostAndFoundItemRequest;
use App\Models\LostAndFoundItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LostAndFoundController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['Stored', 'Claimed', 'Disposed'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $items = LostAndFoundItem::query()
            ->with('room:id,number')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $term = '%'.$search.'%';
                $query->where(fn ($inner) => $inner
                    ->where('item_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('location', 'like', $term)
                    ->orWhere('storage_location', 'like', $term)
                    ->orWhereHas('room', fn ($room) => $room->where('number', 'like', $term)));
            })
            ->orderByDesc('found_on')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $items->map(fn (LostAndFoundItem $item) => $this->present($item))]);
    }

    public function store(StoreLostAndFoundItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        // The number is built from the row id, so the row is written first with a placeholder and numbered in the same transaction.
        $created = DB::transaction(function () use ($request, $data) {
            $item = LostAndFoundItem::create($data + [
                'item_number' => 'PENDING-'.Str::uuid(),
                'status' => 'Stored',
                'logged_by' => $request->user()->id,
            ]);
            $item->update(['item_number' => sprintf('LF-%06d', $item->id)]);

            return $item;
        });

        return response()->json(['data' => $this->present($created->load('room:id,number'))], 201);
    }

    public function claim(Request $request, LostAndFoundItem $lostAndFoundItem): JsonResponse
    {
        $data = $request->validate([
            'claimed_by' => ['required', 'string', 'max:100'],
            'claim_note' => ['nullable', 'string', 'max:255'],
        ]);

        $item = $this->changeStoredItem($lostAndFoundItem, fn (LostAndFoundItem $item) => $item->update([
            'status' => 'Claimed',
            'claimed_by' => $data['claimed_by'],
            'claim_note' => $data['claim_note'] ?? null,
            'closed_at' => now(),
        ]));

        return response()->json(['data' => $this->present($item->load('room:id,number'))]);
    }

    /** Disposal records why the item was disposed of in claim_note, the same field a claim uses for its note. */
    public function dispose(Request $request, LostAndFoundItem $lostAndFoundItem): JsonResponse
    {
        $data = $request->validate(['claim_note' => ['required', 'string', 'max:255']]);

        $item = $this->changeStoredItem($lostAndFoundItem, fn (LostAndFoundItem $item) => $item->update([
            'status' => 'Disposed',
            'claim_note' => $data['claim_note'],
            'closed_at' => now(),
        ]));

        return response()->json(['data' => $this->present($item->load('room:id,number'))]);
    }

    /**
     * Locks the row, so two desks cannot claim or dispose the same item at once, then applies the change to a stored item only.
     *
     * @param  callable(LostAndFoundItem): void  $change
     */
    private function changeStoredItem(LostAndFoundItem $item, callable $change): LostAndFoundItem
    {
        return DB::transaction(function () use ($item, $change) {
            $locked = LostAndFoundItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($locked->status !== 'Stored') {
                throw new FrontOfficeRuleException("Item {$locked->item_number} is already ".strtolower($locked->status).'.');
            }

            $change($locked);

            return $locked;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function present(LostAndFoundItem $item): array
    {
        return [
            'id' => $item->id,
            'item_number' => $item->item_number,
            'room_id' => $item->room_id,
            'room_number' => $item->room?->number,
            'location' => $item->location,
            'storage_location' => $item->storage_location,
            'category' => $item->category,
            'quantity' => $item->quantity,
            'description' => $item->description,
            'found_on' => $item->found_on->toDateString(),
            'found_by_name' => $item->found_by_name,
            'status' => $item->status,
            'claimed_by' => $item->claimed_by,
            'claim_note' => $item->claim_note,
            'closed_at' => $item->closed_at?->toIso8601String(),
        ];
    }
}
