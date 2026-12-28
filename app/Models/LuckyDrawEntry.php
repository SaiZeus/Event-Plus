<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LuckyDrawEntry extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['is_winner']; // never exposed to the public
    protected $casts = ['is_winner' => 'boolean'];
}
