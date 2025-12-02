<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory; // <--- أضف هذا السطر
use Illuminate\Database\Eloquent\Model;

class Registration extends Model
{
    use HasFactory; // <--- مطلوب للبيئة الحديثة في Laravel

    protected $fillable = [
        'student_id',
        'housing_id',
        'applicant_name',
        'university_number',
        'university_name',
        'major',
        'study_level',
        'phone',
        'city_of_origin',
        'details',
        'status',
        'accepted_at',
    ];

    // ------------------------------------------------------------------
    // العلاقات (Relationships)
    // ------------------------------------------------------------------

    /**
     * العلاقة مع الطالبة مقدمة الطلب
     */
    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function housing()
    {
        return $this->belongsTo(Housing::class, 'housing_id');
    }
}