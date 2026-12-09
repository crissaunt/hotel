<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMaintenanceRequestRequest;
use App\Http\Requests\UpdateMaintenanceRequestRequest;
use App\Models\MaintenanceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaintenanceRequestController extends Controller
{
    /** Open requests, plus those completed in the last week, newest first. */
    public function index(): JsonResponse
    {
        $requests = MaintenanceRequest::query()
            ->where(fn ($query) => $query->where('status', '!=', 'Completed')->orWhere('completed_at', '>=', now()->subDays(7)))
            ->with(['room:id,number', 'reportedBy:id,name'])
            ->orderByDesc('reported_at')
            ->get();

        return response()->json(['data' => $requests->map(fn (MaintenanceRequest $request) => $this->present($request))]);
    }

    public function store(StoreMaintenanceRequestRequest $request): JsonResponse
    {
        $data = $request->validated();

        // The number is built from the row id, so the row is written first with a placeholder and numbered inside the same transaction.
        $created = DB::transaction(function () use ($request, $data) {
            $maintenance = MaintenanceRequest::create([
                'request_number' => 'PENDING-'.Str::uuid(),
                'room_id' => $data['room_id'] ?? null,
                'area_name' => $data['area_name'] ?? null,
                'category' => $data['category'],
                'priority' => $data['priority'],
                'status' => 'Reported',
                'blocks_room' => $data['blocks_room'],
                'description' => $data['description'],
                'reported_by' => $request->user()->id,
                'reported_at' => now(),
            ]);
            $maintenance->update(['request_number' => sprintf('MR-%06d', $maintenance->id)]);

            return $maintenance;
        });

        return response()->json(['data' => $this->present($created->load(['room:id,number', 'reportedBy:id,name']))], 201);
    }

    public function update(UpdateMaintenanceRequestRequest $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $status = $request->validated('status');
        $maintenanceRequest->update(['status' => $status, 'completed_at' => $status === 'Completed' ? now() : null]);

        return response()->json(['data' => $this->present($maintenanceRequest->load(['room:id,number', 'reportedBy:id,name']))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MaintenanceRequest $request): array
    {
        return [
            'id' => $request->id,
            'request_number' => $request->request_number,
            'room_id' => $request->room_id,
            'room_number' => $request->room?->number,
            'area_name' => $request->area_name,
            'category' => $request->category,
            'priority' => $request->priority,
            'status' => $request->status,
            'blocks_room' => $request->blocks_room,
            'description' => $request->description,
            'reported_at' => $request->reported_at?->toIso8601String(),
            'reported_by' => $request->reportedBy?->name,
            'completed_at' => $request->completed_at?->toIso8601String(),
        ];
    }
}
