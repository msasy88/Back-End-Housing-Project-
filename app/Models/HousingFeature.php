<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory; // <--- تأكد أن هذا السطر موجود

// ...
class HousingFeature extends Model
{
    use HasFactory;
    protected $fillable = ['housing_id', 'name'];

    public function housing()
    {
        return $this->belongsTo(Housing::class);
    }
}
