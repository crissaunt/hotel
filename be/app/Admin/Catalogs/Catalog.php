<?php

namespace App\Admin\Catalogs;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One list the admin portal manages (rooms, room types, rates, …).
 *
 * A catalog turns database rows into the flat records the portal's tables and forms use, and back again.
 * The portal sends and receives the same field keys it shows, so each catalog maps those keys to columns.
 *
 * @template TModel of Model
 */
abstract class Catalog
{
    /** @return class-string<TModel> */
    abstract protected function model(): string;

    /**
     * Rows in display order, with whatever `present()` needs loaded.
     *
     * @return Builder<TModel>
     */
    abstract public function query(): Builder;

    /**
     * The record as the portal shows it. Always includes the row `id`.
     *
     * @param  TModel  $record
     * @return array<string, string|int|null>
     */
    abstract public function present(Model $record): array;

    /**
     * Validation rules for the portal's fields. `$record` is null when creating.
     *
     * @param  TModel|null  $record
     * @return array<string, mixed>
     */
    abstract public function rules(?Model $record): array;

    /**
     * Database attributes for validated portal fields.
     *
     * @param  array<string, mixed>  $data
     * @param  TModel|null  $record
     * @return array<string, mixed>
     */
    abstract protected function attributes(array $data, ?Model $record): array;

    /**
     * Why this row cannot be deleted, or null when it can.
     *
     * @param  TModel  $record
     */
    public function deletionBlocker(Model $record): ?string
    {
        return null;
    }

    /** @return TModel */
    public function find(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  TModel|null  $record
     * @return TModel
     */
    public function save(array $data, ?Model $record = null): Model
    {
        $attributes = $this->attributes($data, $record);
        if ($record === null) {
            $record = $this->model()::query()->create($attributes);
        } else {
            $record->update($attributes);
        }

        return $this->find($record->getKey());
    }

    /** Active / Inactive, the way the portal shows an `is_active` flag. */
    protected static function activeLabel(bool $active): string
    {
        return $active ? 'Active' : 'Inactive';
    }
}
