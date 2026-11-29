<?php

namespace App\Models;

use App\Models\Concerns\ResolvesImageUrl;
use Illuminate\Database\Eloquent\Model;
class RoomImage extends Model
{
    use ResolvesImageUrl;

    protected $fillable = [
        'room_id',
        'image_path',
        'alt_text',
        'is_primary',
        'sort_order'
    ];

    public function room()
    {
        return $this->belongsTo(Room::class);
    }
}