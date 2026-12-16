<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlayerMascotUnlock extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unlocked_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MascotItem::class, 'mascot_item_id');
    }
}
