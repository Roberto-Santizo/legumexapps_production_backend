<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'product_name', 'is_trimmed'])]
class RawMaterial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_trimmed' => 'boolean',
        ];
    }

    public function productRecords()
    {
        return $this->hasMany(WeeklyPlanTaskProductRecord::class);
    }
}
