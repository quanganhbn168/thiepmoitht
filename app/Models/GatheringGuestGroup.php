<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GatheringGuestGroup extends Model
{
    protected $guarded = [];

    public function gathering(): BelongsTo
    {
        return $this->belongsTo(Gathering::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(GatheringGuest::class, 'guest_group_id');
    }
}
