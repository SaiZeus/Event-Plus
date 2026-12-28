<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LuckyDraw extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'auto_accept' => 'boolean'];

    public function entries() { return $this->hasMany(LuckyDrawEntry::class); }

    public function getStateAttribute(): string
    {
        if (now()->lt($this->starts_at)) return 'upcoming';
        return now()->gt($this->ends_at) ? 'past' : 'live';
    }

    // Rejected entries do not use up a place
    public function isFull(): bool
    {
        return $this->max_entries
            && $this->entries()->where('status', '!=', 'rejected')->count() >= $this->max_entries;
    }
}
