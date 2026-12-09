<?php

namespace App\Http\Controllers\Api;

use App\Admin\AdminCatalogs;
use App\Admin\Catalogs\Catalog;
use App\Exceptions\FrontOfficeRuleException;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Lists, adds, edits and deletes the records behind each admin portal page. */
class AdminCatalogController extends Controller
{
    public function __construct(private AdminCatalogs $catalogs) {}

    public function index(string $catalog): JsonResponse
    {
        $list = $this->catalogs->for($catalog);

        return response()->json(['data' => $list->query()->get()->map(fn ($record) => $list->present($record))->values()]);
    }

    public function store(Request $request, string $catalog): JsonResponse
    {
        $list = $this->catalogs->for($catalog);
        $payload = $request->json()->all();

        // A JSON array creates many records at once; a single object creates one.
        if ($payload !== [] && array_is_list($payload)) {
            return $this->storeMany($list, $payload);
        }

        $record = $list->save($request->validate($list->rules(null)));

        return response()->json(['data' => $list->present($record)], 201);
    }

    /** Creates every record in the array or none of them: any invalid item rejects the whole batch. */
    private function storeMany(Catalog $list, array $items): JsonResponse
    {
        $rows = [];
        foreach ($items as $index => $item) {
            $validator = Validator::make(is_array($item) ? $item : [], $list->rules(null));
            if ($validator->fails()) {
                $errors = [];
                foreach ($validator->errors()->toArray() as $field => $messages) {
                    $errors["{$index}.{$field}"] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            $rows[] = $validator->validated();
        }

        try {
            $records = DB::transaction(fn () => array_map(fn (array $row) => $list->save($row), $rows));
        } catch (QueryException $e) {
            // Two items in the same batch with the same unique value (for example a repeated room number).
            throw ValidationException::withMessages(['items' => ['Two items in this batch share a unique value such as a code or number.']]);
        }

        return response()->json(['data' => array_map(fn ($record) => $list->present($record), $records)], 201);
    }

    public function update(Request $request, string $catalog, int $id): JsonResponse
    {
        $list = $this->catalogs->for($catalog);
        $record = $list->find($id);

        return response()->json(['data' => $list->present($list->save($request->validate($list->rules($record)), $record))]);
    }

    public function destroy(string $catalog, int $id): Response
    {
        $list = $this->catalogs->for($catalog);
        $record = $list->find($id);
        if ($reason = $list->deletionBlocker($record)) {
            throw new FrontOfficeRuleException($reason);
        }
        $record->delete();

        return response()->noContent();
    }
}
