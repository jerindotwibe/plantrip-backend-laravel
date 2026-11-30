<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DayTour extends Model
{
    protected $fillable = [
        'country_id', 'destination_id', 'slug', 'title', 'location',
        'image', 'badge', 'duration', 'description', 'features',
        'inclusions', 'exclusions', 'itinerary', 'addons',
        'rating', 'reviews_count', 'price', 'child_price', 'currency',
        'is_active', 'is_featured',
    ];

    protected $casts = [
        'features'      => 'array',
        'inclusions'    => 'array',
        'exclusions'    => 'array',
        'itinerary'     => 'array',
        'addons'        => 'array',
        'is_active'     => 'boolean',
        'is_featured'   => 'boolean',
        'rating'        => 'float',
        'price'         => 'float',
        'child_price'   => 'float',
    ];

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'tour_id');
    }
}
