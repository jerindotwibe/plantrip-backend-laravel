<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transfer extends Model
{
    protected $fillable = [
        'country_id', 'destination_id', 'slug', 'title', 'from_location', 'to_location',
        'duration', 'price', 'child_price', 'currency', 'image',
        'vehicles', 'vehicle_options', 'features', 'pickup_points',
        'description', 'is_active', 'is_featured',
    ];

    protected $casts = [
        'vehicles'       => 'array',
        'vehicle_options'=> 'array',
        'features'       => 'array',
        'pickup_points'  => 'array',
        'is_active'      => 'boolean',
        'is_featured'    => 'boolean',
        'price'          => 'float',
        'child_price'    => 'float',
    ];

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }
}
