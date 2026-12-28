<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EngineerDiagnosisDetail extends Model
{
    //
    use SoftDeletes;

    protected $fillable = [
        'service_request_id',
        'service_request_product_id',
        'assigned_engineer_id',
        'covered_item_id',
        'diagnosis_list',
        'diagnosis_photos',
        'diagnosis_videos',
        'diagnosis_notes',
        'diagnosis_report',
        'after_photos',
        'before_photos',
        'completed_at',
    ];

    /** The checklist as an array of items. */
    public function items(): array
    {
        $list = json_decode((string) $this->diagnosis_list, true);

        return is_array($list) ? array_values($list) : [];
    }

    /** The recorded earthing check in a checklist ("Earthing", "Earthing at Rack"), if any. */
    public static function findEarthing(array $items): ?array
    {
        foreach ($items as $item) {
            if (is_array($item) && stripos((string) ($item['name'] ?? ''), 'earthing') === 0) {
                return $item;
            }
        }

        return null;
    }

    public function earthing(): ?array
    {
        return self::findEarthing($this->items());
    }

    /**
     * A newly submitted checklist replaces the old one. Keep the earthing check that was
     * already recorded unless the new checklist has its own.
     */
    public function keepEarthing(array $newItems): array
    {
        $earthing = $this->earthing();

        return $earthing && ! self::findEarthing($newItems) ? [...$newItems, $earthing] : $newItems;
    }

    /**
     * Get the engineer that is assigned to this diagnosis.
     */
    public function engineer()
    {
        return $this->belongsTo(Staff::class, 'assigned_engineer_id');
    }

    public function assignedEngineer()
    {
        return $this->belongsTo(AssignedEngineer::class, 'assigned_engineer_id');
    }

    public function coveredItem()
    {
        return $this->belongsTo(CoveredItem::class, 'covered_item_id');
    }
}
