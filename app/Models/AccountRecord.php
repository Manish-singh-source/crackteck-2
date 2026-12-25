<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Extra accounting details (branch, collector, approval, dispute...) of a record kept in another table. */
class AccountRecord extends Model
{
    protected $fillable = ['record_type', 'record_id', 'branch_id', 'employee_id', 'source', 'category', 'state', 'data'];

    protected $casts = ['data' => 'array'];

    public static function for(string $type, int $id): self
    {
        return static::firstOrNew(['record_type' => $type, 'record_id' => $id]);
    }

    /** Save details; 'data' is merged into what is already stored. */
    public static function put(string $type, int $id, array $values): self
    {
        $record = static::for($type, $id);
        if (isset($values['data'])) {
            $values['data'] = array_merge($record->data ?? [], $values['data']);
        }
        $record->fill($values)->save();

        return $record;
    }
}
