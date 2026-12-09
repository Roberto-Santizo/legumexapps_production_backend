<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['items_per_box', 'sku_id', 'packing_material_id'])]
class SkuPackingMaterial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items_per_box' => 'integer',
        ];
    }

    public function sku()
    {
        return $this->belongsTo(Sku::class, 'sku_id', 'id');
    }

    public function item()
    {
        return $this->belongsTo(PackingMaterial::class, 'packing_material_id', 'id');
    }
}
