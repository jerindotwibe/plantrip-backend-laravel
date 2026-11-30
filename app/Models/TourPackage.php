<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TourPackage extends Model
{
    protected $fillable = [
        'country_id', 'destination_id', 'slug', 'title', 'subtitle', 'image', 'badge',
        'duration', 'duration_days', 'duration_nights', 'description',
        'price', 'child_price', 'currency',
        'includes', 'highlights', 'inclusions', 'exclusions',
        'itinerary', 'terms', 'is_active', 'is_featured',
    ];

    protected $casts = [
        'includes'    => 'array',
        'highlights'  => 'array',
        'inclusions'  => 'array',
        'exclusions'  => 'array',
        'itinerary'   => 'array',
        'is_active'   => 'boolean',
        'is_featured' => 'boolean',
        'price'       => 'float',
        'child_price' => 'float',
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
        return $this->hasMany(Booking::class, 'package_id');
    }
}
