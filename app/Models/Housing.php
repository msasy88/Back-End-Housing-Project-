<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Housing extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id', 'name', 'address', 'description', 'price', 'status', 'is_available'
    ];

    // علاقة مع المالك (Owner)
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    // علاقة مع المميزات (Features)
    public function features()
    {
        return $this->hasMany(HousingFeature::class);
    }

    // علاقة مع الصور (Images)
    public function images()
    {
        return $this->hasMany(HousingImage::class);
    }

    /**
     * الطلبات المقدمة لهذا السكن
     */
    public function registrations()
    {
        return $this->hasMany(Registration::class, 'housing_id');
    }

    /**
     * تقييمات السكن
     */
    public function ratings()
    {
        return $this->hasMany(Rating::class, 'housing_id');
    }
}