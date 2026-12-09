<?php

namespace App\Http\Controllers\Api;

use App\Actions\Folios\MoveFolioEntry;
use App\Actions\Folios\VoidFolioEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\MoveFolioEntryRequest;
use App\Http\Requests\VoidFolioEntryRequest;
use App\Http\Resources\FolioEntryResource;
use App\Models\Folio;
use App\Models\FolioEntry;
use Illuminate\Http\JsonResponse;

class FolioEntryController extends Controller
{
    public function void(VoidFolioEntryRequest $request, FolioEntry $folioEntry, VoidFolioEntry $voidEntry): FolioEntryResource
    {
        return new FolioEntryResource($voidEntry->handle($folioEntry, $request->validated('reason')));
    }

    /** Moves a line to another folio, or part of it when an amount is given. Returns the new line. */
    public function move(MoveFolioEntryRequest $request, FolioEntry $folioEntry, MoveFolioEntry $moveEntry): JsonResponse
    {
        $target = Folio::query()->with('reservation')->findOrFail($request->validated('folio_id'));
        $amount = $request->validated('amount');
        $moved = $moveEntry->handle($folioEntry, $target, $amount === null ? null : (string) $amount, $request->validated('reason'), $request->user());

        return (new FolioEntryResource($moved))->response()->setStatusCode(201);
    }
}
