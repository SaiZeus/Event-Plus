<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'location',
        'latitude',
        'longitude',
        'event_date',
        'image',
        'status',
        'creator_name',
        'creator_phone',
        'creator_email',
        'overall_capacity',
        'english_waiver',
        'burmese_waiver',
        'english_race_guide',
        'burmese_race_guide',
        'enabled_fields',
        'tshirt_sizes',
        'enable_tshirt',
        'tshirt_size_chart',
        'tshirt_inventory_mode',
        'enable_bib_number',
        'share_bib_prefix',
        'event_bib_prefix',
        'event_bib_start_number',

        // Extra Person settings
        'extra_person_enabled',
        'extra_person_price',
        'extra_person_allowance',
        'extra_person_counts_overall_capacity',
        'extra_person_counts_category_capacity',
        'extra_person_category_mode',
        'extra_person_enabled_fields',
    ];

    protected $casts = [
        'enabled_fields' => 'array',
        'tshirt_sizes' => 'array',
        'tshirt_size_chart' => 'array',
        'enable_tshirt' => 'boolean',
        'enable_bib_number' => 'boolean',
        'share_bib_prefix' => 'boolean',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',

        // Extra Person casts
        'extra_person_enabled' => 'boolean',
        'extra_person_price' => 'decimal:2',
        'extra_person_allowance' => 'integer',
        'extra_person_counts_overall_capacity' => 'boolean',
        'extra_person_counts_category_capacity' => 'boolean',
        'extra_person_enabled_fields' => 'array',
    ];

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function ticketCategories()
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function promoCodes()
    {
        return $this->hasMany(PromoCode::class);
    }

    public function items()
    {
        return $this->hasMany(EventItem::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function groupBuys()
    {
        return $this->hasMany(EventGroupBuy::class);
    }

    public function tshirtStocks()
    {
        return $this->hasMany(EventTshirtStock::class);
    }
}
